<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/google-auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonResponse(['success'=>false,'message'=>'Método não permitido.'], 405);
}

try {
    $data = jsonInput();

    $senha = (string)($data['senha'] ?? '');

    if ($senha === '') {
        jsonResponse([
            'success'=>false,
            'message'=>'Informe sua senha HIOSAKI.'
        ], 400);
    }

    /*
     * sub/email vêm exclusivamente do token validado.
     */
    $google = validarGoogleIdToken(
        (string)($data['id_token'] ?? '')
    );

    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT id
        FROM usuarios
        WHERE google_sub = ?
        LIMIT 1
    ");

    $stmt->execute([$google['sub']]);

    if ($stmt->fetch()) {
        jsonResponse([
            'success'=>false,
            'message'=>'Esta Conta Google já está vinculada.'
        ], 409);
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM usuarios
        WHERE LOWER(email) = ?
          AND ativo = 1
        LIMIT 1
    ");

    $stmt->execute([$google['email']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$usuario ||
        !password_verify(
            $senha,
            (string)$usuario['senha_hash']
        )
    ) {
        jsonResponse([
            'success'=>false,
            'message'=>'Senha HIOSAKI incorreta.'
        ], 401);
    }

    $stmt = $pdo->prepare("
        UPDATE usuarios
        SET google_sub = ?,
            google_vinculado_em = NOW(),
            atualizado_em = NOW()
        WHERE id = ?
          AND google_sub IS NULL
    ");

    $stmt->execute([
        $google['sub'],
        (int)$usuario['id']
    ]);

    if ($stmt->rowCount() !== 1) {
        jsonResponse([
            'success'=>false,
            'message'=>'Não foi possível vincular a Conta Google.'
        ], 409);
    }

    jsonResponse([
        'success'=>true,
        'linked'=>true,
        'message'=>'Conta Google vinculada com sucesso.'
    ]);

} catch (Throwable $e) {
    error_log('[GOOGLE LINK API] '.$e->getMessage());

    jsonResponse([
        'success'=>false,
        'message'=>'Não foi possível vincular a Conta Google.'
    ], 401);
}
