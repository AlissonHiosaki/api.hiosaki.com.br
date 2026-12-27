<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
require_once __DIR__.'/mail-config.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    $u=usuarioPorToken(); $id=(int)($u['id']??0); $email=trim((string)($u['email']??''));
    if($id<=0 || $email==='' || !filter_var($email,FILTER_VALIDATE_EMAIL)) jsonResponse(['success'=>false,'message'=>'Sua conta não possui um e-mail válido.'],400);
    db()->prepare("UPDATE password_resets SET usado_em=NOW() WHERE usuario_id=? AND usado_em IS NULL")->execute([$id]);
    $codigo=(string)random_int(100000,999999);
    db()->prepare("INSERT INTO password_resets(usuario_id,token_hash,expira_em) VALUES(?,?,?)")
      ->execute([$id,hash('sha256',$codigo),date('Y-m-d H:i:s',strtotime('+10 minutes'))]);
    if(!enviarCodigoTrocaSenha($email,(string)($u['nome']??$u['login']??'Usuário'),$codigo)) {
        db()->prepare("UPDATE password_resets SET usado_em=NOW() WHERE usuario_id=? AND usado_em IS NULL")->execute([$id]);
        jsonResponse(['success'=>false,'message'=>'Não foi possível enviar o código de confirmação.'],502);
    }
    $mask=preg_replace('/(^.).*(@.*$)/','$1***$2',$email);
    jsonResponse(['success'=>true,'message'=>'Código enviado para '.$mask.'.','expires_in'=>600]);
} catch(Throwable $e){ error_log('[HIOSAKI SOLICITAR SENHA] '.$e->getMessage()); jsonResponse(['success'=>false,'message'=>'Erro interno ao solicitar o código.'],500); }
