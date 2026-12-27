<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse([
            'success' => false,
            'message' => 'Método não permitido.'
        ], 405);
    }

    // O usuário é identificado exclusivamente pelo Bearer token da sessão HIOSAKI.
    $usuario = usuarioPorToken();
    $usuarioId = (int)($usuario['id'] ?? 0);

    if ($usuarioId <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'Usuário inválido.'
        ], 401);
    }

    $googleSub = trim((string)($usuario['google_sub'] ?? ''));

    // Idempotente: se já estiver desconectada, continua sendo sucesso.
    if ($googleSub === '') {
        jsonResponse([
            'success' => true,
            'google_vinculado' => false,
            'message' => 'A Conta Google já estava desconectada.'
        ]);
    }

    $stmt = db()->prepare("\n        UPDATE usuarios\n        SET\n            google_sub = NULL,\n            google_vinculado_em = NULL,\n            atualizado_em = NOW()\n        WHERE id = ?\n        LIMIT 1\n    ");
    $stmt->execute([$usuarioId]);

    jsonResponse([
        'success' => true,
        'google_vinculado' => false,
        'message' => 'Conta Google desconectada com sucesso.'
    ]);

} catch (Throwable $e) {
    error_log('[GOOGLE UNLINK API] ' . $e->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Não foi possível desconectar a Conta Google.'
    ], 500);
}
