<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    }
    $data = jsonInput();
    $login = strtolower(trim((string)($data['login'] ?? '')));
    $email = strtolower(trim((string)($data['email'] ?? '')));

    if (!preg_match('/^[a-z][a-z0-9_-]{2,31}$/', $login)) {
        jsonResponse(['success'=>false,'message'=>'Login inválido para hospedagem. Use 3 a 32 caracteres, começando por letra e usando apenas letras minúsculas, números, _ ou -.'],400);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success'=>false,'message'=>'Informe um e-mail válido.'],400);
    }

    $q = db()->prepare('SELECT id,login,email FROM usuarios WHERE login=? OR email=? LIMIT 1');
    $q->execute([$login,$email]);
    if ($q->fetch()) {
        jsonResponse(['success'=>false,'message'=>'Login ou e-mail já cadastrado.'],409);
    }
    jsonResponse(['success'=>true,'message'=>'Login e e-mail disponíveis.']);
} catch (Throwable $e) {
    error_log('[HIOSAKI PRECHECK] '.$e->getMessage());
    jsonResponse(['success'=>false,'message'=>'Erro interno ao verificar cadastro.'],500);
}
