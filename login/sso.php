<?php
declare(strict_types=1);

/**
 * HIOSAKI SSO central
 * URL: https://api.hiosaki.com.br/login/sso.php
 * Ações: authorize, token, userinfo, logout, session
 */
require_once __DIR__ . '/config.php';

const SSO_CODE_TTL = 120;
const SSO_ACCESS_TTL = 3600;
const SSO_SESSION_TTL = 28800;

function ssoStart(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_name('HIOSAKISSO');
    session_set_cookie_params(['lifetime'=>SSO_SESSION_TTL,'path'=>'/login','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
function ssoAction(): string { return strtolower(trim((string)($_GET['action'] ?? $_POST['action'] ?? 'authorize'))); }
function ssoB64url(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }
function ssoJson(array $data, int $code=200): never { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function ssoTables(): void {
    db()->exec("CREATE TABLE IF NOT EXISTS sso_clients (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id VARCHAR(100) NOT NULL UNIQUE, nome VARCHAR(150) NOT NULL, redirect_uri VARCHAR(500) NOT NULL, ativo TINYINT(1) NOT NULL DEFAULT 1, criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS sso_codes (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code_hash CHAR(64) NOT NULL UNIQUE, usuario_id INT NOT NULL, client_id VARCHAR(100) NOT NULL, redirect_uri VARCHAR(500) NOT NULL, code_challenge VARCHAR(128) NOT NULL, expira_em DATETIME NOT NULL, usado_em DATETIME NULL, criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(client_id), INDEX(usuario_id), INDEX(expira_em)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Primeiro cliente oficial. Para novos sites, cadastre outra linha (veja README_SSO.md no hPanel).
    $q=db()->prepare("INSERT IGNORE INTO sso_clients(client_id,nome,redirect_uri,ativo) VALUES(?,?,?,1)");
    $q->execute(['hpanel','HPanel','https://hpanel.hiosaki.com.br/sso.php?action=callback']);
}
function ssoClient(string $id, string $redirect): ?array {
    $q=db()->prepare('SELECT * FROM sso_clients WHERE client_id=? AND redirect_uri=? AND ativo=1 LIMIT 1'); $q->execute([$id,$redirect]); $r=$q->fetch(); return $r ?: null;
}
function ssoSafeUser(array $u): array {
    foreach (['senha_hash','mfa_secret','mfa_backup_codes'] as $k) unset($u[$k]);
    $avatar=trim((string)($u['foto'] ?? '')) ?: trim((string)($u['avatar'] ?? ''));
    $u['foto']=$avatar; $u['avatar']=$avatar;
    $nivel=$u['nivel'] ?? $u['role'] ?? null;
    $u['is_admin'] = !empty($u['is_admin']) || in_array(strtolower((string)$nivel), ['admin','1'], true);
    return $u;
}
function ssoCurrentUser(): ?array {
    ssoStart(); $id=(int)($_SESSION['sso_user_id'] ?? 0); $seen=(int)($_SESSION['sso_seen'] ?? 0);
    if ($id<=0 || $seen<=0 || time()-$seen>SSO_SESSION_TTL) { unset($_SESSION['sso_user_id'],$_SESSION['sso_seen']); return null; }
    $q=db()->prepare('SELECT * FROM usuarios WHERE id=? AND ativo=1 LIMIT 1'); $q->execute([$id]); $u=$q->fetch();
    if(!$u) return null; $_SESSION['sso_seen']=time(); return ssoSafeUser($u);
}
function ssoRedirectError(string $redirect,string $state,string $error): never {
    $sep=str_contains($redirect,'?')?'&':'?'; header('Location: '.$redirect.$sep.http_build_query(['error'=>$error,'state'=>$state], '', '&', PHP_QUERY_RFC3986)); exit;
}
function ssoPage(string $message=''): never {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    $err=$message!==''?'<div class="err">'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</div>':'';
    $mfa=!empty($_SESSION['sso_pending_user']);
    $title=$mfa?'Verificação em duas etapas':'Entrar com HIOSAKI';
    $fields=$mfa
      ? '<label>Código do autenticador</label><input name="codigo" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" required><button>Verificar e continuar</button><button class="ghost" name="cancel_mfa" value="1" formnovalidate>Voltar</button>'
      : '<label>Login</label><input name="login" autocomplete="username" required autofocus><label>Senha</label><input type="password" name="senha" autocomplete="current-password" required><button>Entrar e continuar</button>';
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$title.'</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#020617;color:#e2e8f0;font-family:Inter,system-ui,sans-serif}.card{width:min(390px,calc(100% - 32px));box-sizing:border-box;padding:28px;border:1px solid #1e293b;border-radius:24px;background:#0f172acc;box-shadow:0 24px 80px #0008}h1{font-size:24px;margin:0 0 6px}.sub{color:#94a3b8;margin:0 0 24px}label{display:block;font-size:12px;font-weight:700;color:#94a3b8;margin:14px 0 7px}input{width:100%;box-sizing:border-box;padding:13px 14px;border-radius:13px;border:1px solid #334155;background:#020617;color:#fff;outline:none}input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px #2563eb22}button{width:100%;margin-top:18px;padding:13px;border:0;border-radius:13px;background:#2563eb;color:white;font-weight:800;cursor:pointer}.ghost{margin-top:9px;background:#1e293b}.err{padding:11px 12px;margin:0 0 15px;border-radius:12px;background:#7f1d1d55;color:#fecaca;font-size:13px}.brand{font-size:11px;letter-spacing:.16em;color:#60a5fa;font-weight:900;margin-bottom:10px}</style></head><body><form class="card" method="post"><div class="brand">HIOSAKI ID</div><h1>'.$title.'</h1><p class="sub">Uma conta para acessar seus sistemas HIOSAKI.</p>'.$err.$fields.'</form></body></html>'; exit;
}
function ssoFinishLogin(int $uid): never {
    session_regenerate_id(true); $_SESSION['sso_user_id']=$uid; $_SESSION['sso_seen']=time(); unset($_SESSION['sso_pending_user']);
    $return=(string)($_SESSION['sso_authorize_url'] ?? ''); unset($_SESSION['sso_authorize_url']);
    header('Location: '.($return!==''?$return:'sso.php?action=authorize')); exit;
}

if ($_SERVER['REQUEST_METHOD']==='POST' && ssoAction()==='authorize') {
    ssoTables(); ssoStart();
    if (!empty($_POST['cancel_mfa'])) { unset($_SESSION['sso_pending_user']); ssoPage(); }
    if (!empty($_SESSION['sso_pending_user'])) {
        $uid=(int)$_SESSION['sso_pending_user']; $codigo=strtoupper(trim((string)($_POST['codigo'] ?? '')));
        $q=db()->prepare('SELECT * FROM usuarios WHERE id=? AND ativo=1 LIMIT 1'); $q->execute([$uid]); $u=$q->fetch(); $ok=false;
        if($u && preg_match('/^\d{6}$/',$codigo)) {
            $autoload=dirname(__DIR__).'/vendor/autoload.php'; if(is_file($autoload)) { require_once $autoload; $totp=\OTPHP\TOTP::create((string)$u['mfa_secret']); $ok=$totp->verify($codigo,null,1); }
        }
        if(!$ok && $u) { $arr=json_decode((string)($u['mfa_backup_codes'] ?? ''),true); if(is_array($arr)) foreach($arr as $i=>$hash) if(is_string($hash)&&password_verify($codigo,$hash)){ $ok=true; unset($arr[$i]); db()->prepare('UPDATE usuarios SET mfa_backup_codes=? WHERE id=?')->execute([json_encode(array_values($arr)), $uid]); break; } }
        if($ok) ssoFinishLogin($uid); ssoPage('Código de verificação inválido.');
    }
    $login=trim((string)($_POST['login'] ?? '')); $senha=(string)($_POST['senha'] ?? '');
    $q=db()->prepare('SELECT * FROM usuarios WHERE login=? AND ativo=1 LIMIT 1'); $q->execute([$login]); $u=$q->fetch();
    if(!$u || !password_verify($senha,(string)$u['senha_hash'])) ssoPage('Login ou senha inválidos.');
    if((int)($u['mfa_ativo'] ?? 0)===1) { $_SESSION['sso_pending_user']=(int)$u['id']; ssoPage(); }
    ssoFinishLogin((int)$u['id']);
}

try {
    ssoTables(); ssoStart(); db()->exec('DELETE FROM sso_codes WHERE expira_em < NOW() OR usado_em IS NOT NULL');
    $action=ssoAction();

    if ($action==='authorize') {
        $client=(string)($_GET['client_id'] ?? ''); $redirect=(string)($_GET['redirect_uri'] ?? ''); $state=(string)($_GET['state'] ?? '');
        $challenge=(string)($_GET['code_challenge'] ?? ''); $method=(string)($_GET['code_challenge_method'] ?? '');
        if (!$client || !$redirect || !$state || !$challenge || $method!=='S256' || !ssoClient($client,$redirect)) { http_response_code(400); ssoPage('Solicitação SSO inválida.'); }
        $u=ssoCurrentUser();
        if(!$u) { $_SESSION['sso_authorize_url']=(string)($_SERVER['REQUEST_URI'] ?? ''); ssoPage(); }
        $code=ssoB64url(random_bytes(32)); $hash=hash('sha256',$code); $exp=date('Y-m-d H:i:s',time()+SSO_CODE_TTL);
        $q=db()->prepare('INSERT INTO sso_codes(code_hash,usuario_id,client_id,redirect_uri,code_challenge,expira_em) VALUES(?,?,?,?,?,?)');
        $q->execute([$hash,(int)$u['id'],$client,$redirect,$challenge,$exp]);
        $sep=str_contains($redirect,'?')?'&':'?'; header('Location: '.$redirect.$sep.http_build_query(['code'=>$code,'state'=>$state], '', '&', PHP_QUERY_RFC3986)); exit;
    }

    if ($action==='token') {
        if ($_SERVER['REQUEST_METHOD']!=='POST') ssoJson(['error'=>'method_not_allowed'],405);
        $code=(string)($_POST['code'] ?? ''); $client=(string)($_POST['client_id'] ?? ''); $redirect=(string)($_POST['redirect_uri'] ?? ''); $verifier=(string)($_POST['code_verifier'] ?? '');
        if (!$code || !$client || !$redirect || !$verifier || !ssoClient($client,$redirect)) ssoJson(['error'=>'invalid_request'],400);
        $q=db()->prepare('SELECT * FROM sso_codes WHERE code_hash=? AND client_id=? AND redirect_uri=? AND usado_em IS NULL AND expira_em>NOW() LIMIT 1');
        $q->execute([hash('sha256',$code),$client,$redirect]); $row=$q->fetch();
        $calc=ssoB64url(hash('sha256',$verifier,true));
        if(!$row || !hash_equals((string)$row['code_challenge'],$calc)) ssoJson(['error'=>'invalid_grant'],401);
        db()->prepare('UPDATE sso_codes SET usado_em=NOW() WHERE id=?')->execute([(int)$row['id']]);
        $token=bin2hex(random_bytes(32)); $expToken=date('Y-m-d H:i:s', time()+SSO_ACCESS_TTL);
        db()->prepare('INSERT INTO api_tokens(usuario_id,token,expira_em) VALUES(?,?,?)')->execute([(int)$row['usuario_id'],$token,$expToken]);
        ssoJson(['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>SSO_ACCESS_TTL]);
    }

    if ($action==='userinfo') { ssoJson(usuarioPorToken()); }
    if ($action==='session') { $u=ssoCurrentUser(); ssoJson(['authenticated'=>(bool)$u,'user'=>$u]); }
    if ($action==='logout') {
        $_SESSION=[]; if(ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$p['path'] ?: '/login','secure'=>(bool)$p['secure'],'httponly'=>true,'samesite'=>'Lax']); }
        session_destroy(); $return=(string)($_GET['return'] ?? 'https://hiosaki.com.br');
        if(!filter_var($return,FILTER_VALIDATE_URL) || !str_starts_with($return,'https://')) $return='https://hiosaki.com.br'; header('Location: '.$return); exit;
    }

    ssoJson(['error'=>'not_found'],404);
} catch (Throwable $e) {
    error_log('[HIOSAKI SSO] '.$e->getMessage());
    if (in_array(ssoAction(),['token','userinfo','session'],true)) ssoJson(['error'=>'server_error'],500);
    ssoPage('Não foi possível concluir o acesso agora.');
}

// POST do formulário central (executado antes de nova autorização via redirect interno)
