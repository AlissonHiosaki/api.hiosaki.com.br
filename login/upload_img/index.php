<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        jsonResponse(['success' => false, 'message' => 'Método não permitido'], 405);
    }

    $usuario = usuarioPorToken();
    $id = (int)($usuario['id'] ?? 0);
    $login = strtolower(trim((string)($usuario['login'] ?? '')));

    if ($id <= 0 || $login === '' || !preg_match('/^[a-z0-9._-]{1,64}$/', $login)) {
        jsonResponse(['success' => false, 'message' => 'Usuário inválido'], 401);
    }

    $modo = trim((string)($_POST['modo'] ?? 'upload'));
    $avatarUrl = '';

    if ($modo === 'upload' || $modo === 'avatar') {
        if (!isset($_FILES['avatar']) || !is_array($_FILES['avatar'])) {
            jsonResponse(['success' => false, 'message' => 'Selecione uma imagem'], 400);
        }

        $f = $_FILES['avatar'];
        $error = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            jsonResponse(['success' => false, 'message' => 'Falha no upload da imagem', 'upload_error' => $error], 400);
        }

        $size = (int)($f['size'] ?? 0);
        if ($size <= 0 || $size > 4 * 1024 * 1024) {
            jsonResponse(['success' => false, 'message' => 'A imagem deve ter no máximo 4 MB'], 400);
        }

        $tmp = (string)($f['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            jsonResponse(['success' => false, 'message' => 'Upload inválido'], 400);
        }

        $info = @getimagesize($tmp);
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        $ext = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ][$mime] ?? '';

        if ($ext === '') {
            jsonResponse(['success' => false, 'message' => 'Use uma imagem JPG, PNG ou WEBP'], 400);
        }

        $dir = __DIR__ . '/img';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            jsonResponse(['success' => false, 'message' => 'Não foi possível preparar a pasta de imagens'], 500);
        }

        // Um arquivo por usuário. Remove extensões antigas caso o formato mude.
        foreach (['jpg', 'png', 'webp'] as $oldExt) {
            $old = $dir . '/' . $login . '.' . $oldExt;
            if ($oldExt !== $ext && is_file($old)) {
                @unlink($old);
            }
        }

        $filename = $login . '.' . $ext;
        $dest = $dir . '/' . $filename;
        if (!move_uploaded_file($tmp, $dest)) {
            jsonResponse(['success' => false, 'message' => 'Não foi possível salvar a imagem'], 500);
        }
        @chmod($dest, 0644);

        // Query de versão evita cache antigo sem perder o nome amigável alisson.png.
        $avatarUrl = 'https://api.hiosaki.com.br/login/upload_img/img/'
            . rawurlencode($filename) . '?v=' . time();

    } elseif ($modo === 'url') {
        $avatarUrl = trim((string)($_POST['avatar_url'] ?? ''));

        if (
            $avatarUrl === '' ||
            mb_strlen($avatarUrl) > 500 ||
            !filter_var($avatarUrl, FILTER_VALIDATE_URL) ||
            !preg_match('~^https://~i', $avatarUrl)
        ) {
            jsonResponse(['success' => false, 'message' => 'A foto por link deve usar uma URL HTTPS válida'], 400);
        }
    } else {
        jsonResponse(['success' => false, 'message' => 'Modo inválido'], 400);
    }

    $stmt = db()->prepare(
        'UPDATE usuarios SET avatar = ?, foto = ?, atualizado_em = NOW() WHERE id = ?'
    );
    $stmt->execute([$avatarUrl, $avatarUrl, $id]);

    $stmt = db()->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    if (!$u) {
        jsonResponse(['success' => false, 'message' => 'Usuário não encontrado'], 404);
    }

    unset($u['senha_hash']);
    $u['avatar'] = $avatarUrl;
    $u['foto'] = $avatarUrl;

    jsonResponse([
        'success' => true,
        'message' => 'Foto de perfil atualizada com sucesso.',
        'avatar' => $avatarUrl,
        'foto' => $avatarUrl,
        'user' => $u,
    ]);

} catch (Throwable $e) {
    error_log('[HIOSAKI UPLOAD IMG] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Erro interno ao salvar a foto'], 500);
}
