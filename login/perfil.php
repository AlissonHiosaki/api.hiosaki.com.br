<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function cleanText(mixed $value, int $max): string
{
    $value = trim((string)$value);
    return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        jsonResponse(['success' => false, 'message' => 'Método não permitido.'], 405);
    }

    // O usuário é sempre identificado pelo Bearer token.
    $usuario = usuarioPorToken();
    $id = (int)($usuario['id'] ?? 0);

    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'Usuário inválido.'], 401);
    }

    $nome             = cleanText($_POST['nome'] ?? '', 150);
    $email            = strtolower(cleanText($_POST['email'] ?? '', 190));
    $emailRecuperacao = strtolower(cleanText($_POST['email_recuperacao'] ?? '', 190));
    $telefone         = cleanText($_POST['telefone'] ?? '', 30);
    $cep              = cleanText($_POST['cep'] ?? '', 10);
    $endereco         = cleanText($_POST['endereco'] ?? '', 180);
    $numero           = cleanText($_POST['numero'] ?? '', 20);
    $complemento      = cleanText($_POST['complemento'] ?? '', 100);
    $bairro           = cleanText($_POST['bairro'] ?? '', 100);
    $cidade           = cleanText($_POST['cidade'] ?? '', 100);
    $empresa          = cleanText($_POST['empresa'] ?? '', 180);
    $cpf              = cleanText($_POST['cpf'] ?? '', 20);
    $estado           = strtoupper(cleanText($_POST['estado'] ?? '', 2));
    $avatarUrl        = cleanText($_POST['avatar_url'] ?? '', 500);

    if ($nome === '') {
        jsonResponse(['success' => false, 'message' => 'Informe o nome.'], 400);
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Informe um e-mail válido.'], 400);
    }

    if ($emailRecuperacao !== '' && !filter_var($emailRecuperacao, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Informe um e-mail de recuperação válido.'], 400);
    }

    if ($emailRecuperacao !== '' && strcasecmp($emailRecuperacao, $email) === 0) {
        jsonResponse(['success' => false, 'message' => 'O e-mail de recuperação deve ser diferente do e-mail principal.'], 400);
    }

    if ($estado !== '' && !preg_match('/^[A-Z]{2}$/', $estado)) {
        jsonResponse(['success' => false, 'message' => 'Estado inválido. Use a UF com 2 letras.'], 400);
    }

    if ($cpf !== '') {
        $documento = preg_replace('/\D+/', '', $cpf) ?? '';
        if (!in_array(strlen($documento), [11, 14], true)) {
            jsonResponse(['success' => false, 'message' => 'Informe um CPF ou CNPJ válido.'], 400);
        }
    }

    if ($avatarUrl !== '') {
        if (!filter_var($avatarUrl, FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $avatarUrl)) {
            jsonResponse(['success' => false, 'message' => 'A foto por link deve usar uma URL HTTPS válida.'], 400);
        }
    }

    // E-mail principal deve continuar único.
    $dup = db()->prepare('SELECT id FROM usuarios WHERE email = ? AND id <> ? LIMIT 1');
    $dup->execute([$email, $id]);

    if ($dup->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Este e-mail já está sendo usado por outra conta.'], 409);
    }

    // Atualiza o perfil. MFA e senha NÃO são alterados por este endpoint.
    $sql = '
        UPDATE usuarios SET
            nome = ?,
            email = ?,
            email_recuperacao = ?,
            telefone = ?,
            cep = ?,
            endereco = ?,
            numero = ?,
            complemento = ?,
            bairro = ?,
            cidade = ?,
            empresa = ?,
            cpf = ?,
            estado = ?
    ';

    $params = [
        $nome,
        $email,
        $emailRecuperacao,
        $telefone,
        $cep,
        $endereco,
        $numero,
        $complemento,
        $bairro,
        $cidade,
        $empresa,
        $cpf,
        $estado,
    ];

    // Só altera avatar/foto quando o HPanel enviar avatar_url.
    if ($avatarUrl !== '') {
        $sql .= ', avatar = ?, foto = ?';
        $params[] = $avatarUrl;
        $params[] = $avatarUrl;
    }

    $sql .= ', atualizado_em = NOW() WHERE id = ?';
    $params[] = $id;

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $stmt = db()->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    if (!$u) {
        jsonResponse(['success' => false, 'message' => 'Usuário não encontrado.'], 404);
    }

    // Nunca devolve credenciais/segredos para o HPanel.
    unset($u['senha_hash'], $u['mfa_secret']);

    $foto = trim((string)($u['foto'] ?? ''));
    $avatar = trim((string)($u['avatar'] ?? ''));
    $finalAvatar = $foto !== '' ? $foto : $avatar;

    $u['foto'] = $finalAvatar;
    $u['avatar'] = $finalAvatar;

    if (array_key_exists('mfa_ativo', $u)) {
        $u['mfa_ativo'] = (int)$u['mfa_ativo'];
    }

    jsonResponse([
        'success' => true,
        'message' => 'Perfil atualizado com sucesso.',
        'user' => $u,
    ]);

} catch (PDOException $e) {
    error_log('[HIOSAKI PERFIL DB] ' . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'Não foi possível atualizar o perfil. Verifique se a migration do perfil foi aplicada.'
    ], 500);

} catch (Throwable $e) {
    error_log('[HIOSAKI PERFIL] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Erro interno ao atualizar perfil.'], 500);
}