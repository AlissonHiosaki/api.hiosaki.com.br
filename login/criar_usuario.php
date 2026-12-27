<?php

require_once __DIR__ . '/auth.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    jsonResponse([
        'success' => false,
        'message' => 'JSON inválido.'
    ], 400);
}

$login = trim($data['login'] ?? '');
$nome  = trim($data['nome'] ?? '');
$senha = $data['senha'] ?? '';
$ativo = isset($data['ativo']) ? 1 : 0;
$nivel = (int)($data['nivel'] ?? 1);

if (!in_array($nivel, [1, 2, 3], true)) {
    $nivel = 1;
}

if ($login === '') {
    jsonResponse(['success' => false, 'message' => 'Informe o login.'], 400);
}

if (strlen($login) < 3) {
    jsonResponse(['success' => false, 'message' => 'Login mínimo 3 caracteres.'], 400);
}

if ($nome === '') {
    jsonResponse(['success' => false, 'message' => 'Informe o nome.'], 400);
}

if (strlen($senha) < 4) {
    jsonResponse(['success' => false, 'message' => 'Senha mínima 4 caracteres.'], 400);
}

$check = db()->prepare("SELECT id FROM usuarios WHERE login = ? LIMIT 1");
$check->execute([$login]);

if ($check->fetch()) {
    jsonResponse(['success' => false, 'message' => 'Login já existe.'], 400);
}

$hash = password_hash($senha, PASSWORD_DEFAULT);

$stmt = db()->prepare("
    INSERT INTO usuarios
    (
        login,
        nome,
        senha_hash,
        ativo,
        nivel
    )
    VALUES
    (
        ?,
        ?,
        ?,
        ?,
        ?
    )
");

$ok = $stmt->execute([
    $login,
    $nome,
    $hash,
    $ativo,
    $nivel
]);

if (!$ok) {
    jsonResponse(['success' => false, 'message' => 'Erro ao criar usuário.'], 500);
}

jsonResponse([
    'success' => true,
    'message' => 'Usuário criado com sucesso.',
    'user' => [
        'id' => (int)db()->lastInsertId(),
        'login' => $login,
        'nome' => $nome,
        'ativo' => $ativo,
        'nivel' => $nivel
    ]
]);