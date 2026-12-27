<?php
require_once __DIR__.'/config.php';
try {
    if($_SERVER['REQUEST_METHOD']!=='POST') jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    $data=jsonInput(); $token=trim((string)($data['token']??'')); $senha=(string)($data['senha']??'');
    if($token==='') jsonResponse(['success'=>false,'message'=>'Token não informado.'],400);
    if(strlen($senha)<8) jsonResponse(['success'=>false,'message'=>'Senha mínima 8 caracteres.'],400);

    $q=db()->prepare("SELECT id,usuario_id FROM password_resets WHERE token_hash=? AND expira_em>NOW() AND usado_em IS NULL LIMIT 1");
    $q->execute([hash('sha256',$token)]); $r=$q->fetch();
    if(!$r) jsonResponse(['success'=>false,'message'=>'Link inválido, expirado ou já utilizado.'],400);

    db()->beginTransaction();
    try {
        db()->prepare("UPDATE usuarios SET senha_hash=? WHERE id=?")->execute([password_hash($senha,PASSWORD_DEFAULT),(int)$r['usuario_id']]);
        db()->prepare("UPDATE password_resets SET usado_em=NOW() WHERE id=?")->execute([(int)$r['id']]);
        db()->prepare("DELETE FROM api_tokens WHERE usuario_id=?")->execute([(int)$r['usuario_id']]);
        db()->commit();
    } catch(Throwable $e) { db()->rollBack(); throw $e; }

    jsonResponse(['success'=>true,'message'=>'Senha alterada com sucesso. Faça login novamente.']);
} catch(Throwable $e) {
    error_log('[HIOSAKI REDEFINIR] '.$e->getMessage());
    jsonResponse(['success'=>false,'message'=>'Erro interno ao redefinir senha.'],500);
}
