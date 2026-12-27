<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
set_exception_handler(static function (Throwable $e): void {
    error_log('[HIOSAKI API] ' . $e->getMessage());
    jsonResponse(['success'=>false,'message'=>'Erro interno.'],500);
});
date_default_timezone_set('America/Sao_Paulo');
// Variáveis do PHP-FPM têm precedência. Em Hestia, /public_html/login
// fica dois níveis abaixo da pasta do domínio, ao lado de /private.
$envPath = getenv('HIOSAKI_API_ENV_FILE');
if ($envPath === false || $envPath === '') {
    $envPath = dirname(__DIR__, 2) . '/private/api-login.env';
}
if (@is_file($envPath) && @is_readable($envPath)) {
    $envLines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($envLines)) {
        foreach ($envLines as $line) {
            if (!preg_match('/^(HIOSAKI_[A-Z0-9_]+)=(.*)$/D', $line, $m)) continue;
            $existing = getenv($m[1]);
            if ($existing !== false && $existing !== '') continue;
            putenv($m[1] . '=' . trim($m[2]));
        }
    }
} elseif (!getenv('HIOSAKI_DB_PASS')) {
    error_log('[HIOSAKI API] Arquivo privado api-login.env ausente, inacessivel ou bloqueado por open_basedir.');
}

define('DB_HOST', getenv('HIOSAKI_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('HIOSAKI_DB_NAME') ?: 'api_login');
define('DB_USER', getenv('HIOSAKI_DB_USER') ?: 'admin');
define('DB_PASS', getenv('HIOSAKI_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        if (DB_PASS === '') throw new RuntimeException('DB password not configured');
        $dsn = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset='.DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]);
    }
    return $pdo;
}

function jsonResponse(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function jsonInput(): array {
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if (strlen((string)$raw) > 65536) jsonResponse(['success'=>false,'message'=>'Requisição muito grande.'],413);
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        jsonResponse(['success'=>false,'message'=>'JSON inválido.'],400);
    }
    return $data;
}

function salvarToken(int $usuarioId): string {
    $token = bin2hex(random_bytes(32));
    $expira = date('Y-m-d H:i:s', strtotime('+30 days'));
    db()->prepare("INSERT INTO api_tokens (usuario_id,token,expira_em) VALUES (?,?,?)")
        ->execute([$usuarioId,hash('sha256',$token),$expira]);
    return $token;
}

function bearerToken(): string {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i',trim((string)$auth),$m)) {
        jsonResponse(['success'=>false,'message'=>'Token não enviado'],401);
    }
    return trim($m[1]);
}

function usuarioPorToken(): array {
    $token = bearerToken();
    $stmt = db()->prepare("
        SELECT u.*
        FROM api_tokens t
        INNER JOIN usuarios u ON u.id=t.usuario_id
        WHERE t.token=? AND t.expira_em>NOW() AND u.ativo=1
          AND NOT EXISTS (SELECT 1 FROM security_sso_tokens x LEFT JOIN sso_sessions s ON s.id=x.sso_id WHERE BINARY x.token_hash=BINARY t.token AND (s.id IS NULL OR s.revogado_em IS NOT NULL OR s.expira_em<=NOW()))
        LIMIT 1
    ");
    $stmt->execute([hash('sha256',$token)]);
    $usuario=$stmt->fetch();
    if(!$usuario) jsonResponse(['success'=>false,'message'=>'Token inválido ou expirado'],401);
    unset($usuario['senha_hash'], $usuario['mfa_secret'], $usuario['mfa_backup_codes']);
    $foto = trim((string)($usuario['foto'] ?? ''));
    $avatar = trim((string)($usuario['avatar'] ?? ''));
    $finalAvatar = $foto !== '' ? $foto : $avatar;
    $usuario['foto'] = $finalAvatar;
    $usuario['avatar'] = $finalAvatar;
    return $usuario;
}


function requireAdminApi(array $user): void {
    if ((int)($user['nivel'] ?? 0) !== 99) jsonResponse(['success'=>false,'message'=>'Acesso negado.'],403);
}
function requireMethod(string $method): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) jsonResponse(['success'=>false,'message'=>'Método não permitido.'],405);
}
function securityAudit(string $event, string $subject = ''): void {
    // Sem senhas, tokens, e-mail ou dados de formulário.
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $subjectHash=hash('sha256',strtolower($subject));
    error_log('[HIOSAKI SECURITY] '.json_encode(['event'=>$event,'subject_hash'=>$subjectHash,'ip'=>$ip], JSON_INVALID_UTF8_SUBSTITUTE));
    try {
        db()->prepare('INSERT INTO security_events(event_type,subject_hash,source_ip) VALUES (?,?,?)')->execute([substr($event,0,100),$subjectHash,substr($ip,0,45)]);
    } catch (Throwable $e) { error_log('[HIOSAKI SECURITY] Falha ao persistir evento.'); }
}
function rateLimit(string $scope, string $subject, int $limit, int $seconds): void {
    $key = hash('sha256',$scope."\0".strtolower(substr($subject,0,256)));
    $window = intdiv(time(),$seconds)*$seconds;
    $pdo = db();
    $q = $pdo->prepare('INSERT INTO security_rate_limits (bucket, window_start, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits=hits+1');
    $q->execute([$key,$window]);
    $q = $pdo->prepare('SELECT hits FROM security_rate_limits WHERE bucket=? AND window_start=?');
    $q->execute([$key,$window]);
    if ((int)$q->fetchColumn() > $limit) {
        securityAudit('rate_limited:'.$scope,$subject);
        header('Retry-After: '.max(1,$window+$seconds-time()));
        jsonResponse(['success'=>false,'message'=>'Muitas tentativas. Tente novamente mais tarde.'],429);
    }
}
function rateIp(string $scope, int $limit, int $seconds=300): void {
    rateLimit($scope.':ip',(string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),$limit,$seconds);
}
function validateNewPassword(string $password): void {
    if (strlen($password)<8 || strlen($password)>72 || str_contains($password,"\0")) jsonResponse(['success'=>false,'message'=>'Senha deve ter de 8 a 72 bytes.'],400);
}
function revokeUserSessions(int $id): void {
    db()->prepare('DELETE FROM api_tokens WHERE usuario_id=?')->execute([$id]);
    db()->prepare('UPDATE sso_sessions SET revogado_em=NOW() WHERE usuario_id=? AND revogado_em IS NULL')->execute([$id]);
    db()->prepare('DELETE FROM mfa_challenges WHERE usuario_id=?')->execute([$id]);
    db()->prepare('DELETE FROM sso_codes WHERE usuario_id=?')->execute([$id]);
}
