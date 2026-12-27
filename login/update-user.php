<?php

require_once __DIR__ . '/auth.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

$id = (int)($_POST['id'] ?? 0);
$login = trim($_POST['login'] ?? '');
$nome = trim($_POST['nome'] ?? '');
$senha = $_POST['senha'] ?? '';
$ativo = !empty($_POST['ativo']) ? 1 : 0;

$nivel = trim($_POST['nivel'] ?? '');
$info = trim($_POST['info'] ?? '');

if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID inválido']);
    exit;
}

if ($login === '') {
    echo json_encode(['success' => false, 'message' => 'Informe login']);
    exit;
}

if ($nome === '') {
    echo json_encode(['success' => false, 'message' => 'Informe nome']);
    exit;
}

try {

    $check = db()->prepare("
        SELECT id FROM usuarios
        WHERE login = ?
        AND id != ?
        LIMIT 1
    ");

    $check->execute([$login, $id]);

    if ($check->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Login já existe']);
        exit;
    }

    $fotoUrl = null;

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {

        $permitidos = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $permitidos)) {
            echo json_encode([
                'success' => false,
                'message' => 'Formato de imagem inválido'
            ]);
            exit;
        }

        $uploadDir = __DIR__ . '/uploads/usuarios/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $nomeFoto = 'user_' . $id . '_' . uniqid() . '.' . $ext;

        $destino = $uploadDir . $nomeFoto;

        if (!move_uploaded_file($_FILES['foto']['tmp_name'], $destino)) {
            echo json_encode([
                'success' => false,
                'message' => 'Erro ao salvar imagem'
            ]);
            exit;
        }

        $fotoUrl = 'https://api.hiosaki.com.br/uploads/usuarios/' . $nomeFoto;
    }

    $campos = [
        'login = ?',
        'nome = ?',
        'ativo = ?',
        'nivel = ?',
        'info = ?'
    ];

    $params = [
        $login,
        $nome,
        $ativo,
        $nivel,
        $info
    ];

    if ($senha !== '') {
        $campos[] = 'senha_hash = ?';
        $params[] = password_hash($senha, PASSWORD_BCRYPT);
    }

    if ($fotoUrl !== null) {
        $campos[] = 'foto = ?';
        $params[] = $fotoUrl;
    }

    $params[] = $id;

    $sql = "
        UPDATE usuarios
        SET " . implode(', ', $campos) . "
        WHERE id = ?
    ";

    $stmt = db()->prepare($sql);

    $ok = $stmt->execute($params);

    echo json_encode([
        'success' => $ok,
        'message' => $ok ? 'Usuário atualizado' : 'Erro ao atualizar',
        'foto' => $fotoUrl
    ]);

} catch (Throwable $e) {

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);

}