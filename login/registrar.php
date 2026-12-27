<?php
require_once __DIR__ . '/config.php';
try {
    if($_SERVER['REQUEST_METHOD']!=='POST') jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    $data=jsonInput();
    $nome=trim((string)($data['nome']??''));
    $login=strtolower(trim((string)($data['login']??'')));
    $email=trim((string)($data['email']??''));
    $senha=(string)($data['senha']??'');

    if($nome==='') jsonResponse(['success'=>false,'message'=>'Informe o nome.'],400);
    if(!preg_match('/^[a-z][a-z0-9_-]{2,31}$/',$login)) jsonResponse(['success'=>false,'message'=>'Login inválido para hospedagem. Use 3 a 32 caracteres, começando por letra e usando apenas letras minúsculas, números, _ ou -.'],400);
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)) jsonResponse(['success'=>false,'message'=>'Informe um e-mail válido.'],400);
    if(strlen($senha)<8) jsonResponse(['success'=>false,'message'=>'Senha mínima 8 caracteres.'],400);

    $q=db()->prepare("SELECT id FROM usuarios WHERE login=? OR email=? LIMIT 1");
    $q->execute([$login,$email]);
    if($q->fetch()) jsonResponse(['success'=>false,'message'=>'Login ou e-mail já cadastrado.'],409);

    db()->prepare("INSERT INTO usuarios(login,nome,email,senha_hash,ativo,nivel) VALUES(?,?,?,?,1,1)")
        ->execute([$login,$nome,$email,password_hash($senha,PASSWORD_DEFAULT)]);

    jsonResponse([
        'success'=>true,'message'=>'Conta criada com sucesso.',
        'user'=>['id'=>(int)db()->lastInsertId(),'login'=>$login,'nome'=>$nome,'email'=>$email,'ativo'=>1,'nivel'=>1]
    ],201);
} catch(Throwable $e) {
    error_log('[HIOSAKI REGISTRO] '.$e->getMessage());
    jsonResponse(['success'=>false,'message'=>'Erro interno ao criar conta.'],500);
}
