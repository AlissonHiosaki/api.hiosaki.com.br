<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/mail-config.php';
try {
    if($_SERVER['REQUEST_METHOD']!=='POST') jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    $data=jsonInput();
    $id=trim((string)($data['identificador']??''));
    if($id==='') jsonResponse(['success'=>false,'message'=>'Informe login ou e-mail.'],400);

    $stmt=db()->prepare("SELECT id,nome,email FROM usuarios WHERE (login=? OR email=?) AND ativo=1 LIMIT 1");
    $stmt->execute([$id,$id]); $u=$stmt->fetch();
    $msg='Se a conta existir, enviaremos as instruções para o e-mail cadastrado.';

    if($u && !empty($u['email'])) {
        db()->prepare("UPDATE password_resets SET usado_em=NOW() WHERE usuario_id=? AND usado_em IS NULL")->execute([(int)$u['id']]);
        $token=bin2hex(random_bytes(32));
        db()->prepare("INSERT INTO password_resets(usuario_id,token_hash,expira_em) VALUES(?,?,?)")
          ->execute([(int)$u['id'],hash('sha256',$token),date('Y-m-d H:i:s',strtotime('+30 minutes'))]);
        enviarReset($u['email'],$u['nome'],RESET_SITE_URL.rawurlencode($token));
    }
    jsonResponse(['success'=>true,'message'=>$msg]);
} catch(Throwable $e) {
    error_log('[HIOSAKI ESQUECI] '.$e->getMessage());
    jsonResponse(['success'=>false,'message'=>'Erro interno na recuperação.'],500);
}
