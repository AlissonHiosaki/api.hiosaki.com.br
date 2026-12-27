<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    $u=usuarioPorToken(); $id=(int)($u['id']??0); $data=jsonInput();
    $codigo=preg_replace('/\D+/','',(string)($data['codigo']??'')); $senha=(string)($data['senha']??''); $confirmar=(string)($data['confirmar_senha']??'');
    if(!preg_match('/^\d{6}$/',$codigo)) jsonResponse(['success'=>false,'message'=>'Informe o código de 6 dígitos.'],400);
    if(strlen($senha)<8) jsonResponse(['success'=>false,'message'=>'A nova senha deve ter pelo menos 8 caracteres.'],400);
    if($senha!==$confirmar) jsonResponse(['success'=>false,'message'=>'As senhas não coincidem.'],400);
    $q=db()->prepare("SELECT id FROM password_resets WHERE usuario_id=? AND token_hash=? AND expira_em>NOW() AND usado_em IS NULL ORDER BY id DESC LIMIT 1");
    $q->execute([$id,hash('sha256',$codigo)]); $r=$q->fetch();
    if(!$r) jsonResponse(['success'=>false,'message'=>'Código inválido ou expirado. Solicite um novo código.'],400);
    db()->beginTransaction();
    try {
        db()->prepare("UPDATE usuarios SET senha_hash=? WHERE id=?")->execute([password_hash($senha,PASSWORD_DEFAULT),$id]);
        db()->prepare("UPDATE password_resets SET usado_em=NOW() WHERE usuario_id=? AND usado_em IS NULL")->execute([$id]);
        $token=bearerToken();
        db()->prepare("DELETE FROM api_tokens WHERE usuario_id=? AND token<>?")->execute([$id,$token]);
        db()->commit();
    } catch(Throwable $e){ db()->rollBack(); throw $e; }
    jsonResponse(['success'=>true,'message'=>'Senha alterada com sucesso.']);
} catch(Throwable $e){ error_log('[HIOSAKI CONFIRMAR SENHA] '.$e->getMessage()); jsonResponse(['success'=>false,'message'=>'Erro interno ao alterar a senha.'],500); }
