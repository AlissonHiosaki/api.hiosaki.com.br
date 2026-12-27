<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        jsonResponse([
            'success' => false,
            'message' => 'Método não permitido.'
        ], 405);
    }

    $usuario = usuarioPorToken();
    $id = (int)($usuario['id'] ?? 0);

    if ($id <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'Usuário inválido.'
        ], 401);
    }

    $stmt = db()->prepare('
        SELECT
            mfa_ativo,
            mfa_ativado_em
        FROM usuarios
        WHERE id = ?
        LIMIT 1
    ');

    $stmt->execute([$id]);

    $u = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$u) {
        jsonResponse([
            'success' => false,
            'message' => 'Usuário não encontrado.'
        ], 404);
    }

    jsonResponse([
        'success' => true,
        'mfa' => [
            'ativo' => (bool)($u['mfa_ativo'] ?? false),
            'ativado_em' => $u['mfa_ativado_em'] ?? null,
            'tipo' => 'totp',
            'issuer' => 'HIOSAKI'
        ]
    ]);

} catch (Throwable $e) {
    error_log(
        '[HIOSAKI MFA STATUS] ' .
        $e->getMessage()
    );

    jsonResponse([
        'success' => false,
        'message' => 'Erro interno ao consultar MFA.'
    ], 500);
}
