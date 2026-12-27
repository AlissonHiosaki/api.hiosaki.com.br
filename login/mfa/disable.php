<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use OTPHP\TOTP;

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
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
            'message' => 'Não autorizado.'
        ], 401);
    }

    $input = $_POST;

    if (empty($input)) {
        $json = json_decode(
            file_get_contents('php://input') ?: '',
            true
        );

        if (is_array($json)) {
            $input = $json;
        }
    }

    $codigo = preg_replace(
        '/\D+/',
        '',
        (string)($input['codigo'] ?? '')
    );

    if (!preg_match('/^\d{6}$/', $codigo)) {
        jsonResponse([
            'success' => false,
            'message' => 'Informe o código de 6 dígitos.'
        ], 422);
    }

    $stmt = db()->prepare('
        SELECT
            id,
            mfa_ativo,
            mfa_secret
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

    if ((int)($u['mfa_ativo'] ?? 0) !== 1) {
        jsonResponse([
            'success' => false,
            'message' => 'A autenticação em duas etapas já está desativada.'
        ], 409);
    }

    $secret = trim((string)($u['mfa_secret'] ?? ''));

    if ($secret === '') {
        jsonResponse([
            'success' => false,
            'message' => 'Configuração MFA inválida.'
        ], 409);
    }

    $totp = TOTP::create($secret);

    if (!$totp->verify($codigo, null, 1)) {
        jsonResponse([
            'success' => false,
            'message' => 'Código inválido ou expirado.'
        ], 401);
    }

    $stmt = db()->prepare('
        UPDATE usuarios SET
            mfa_ativo = 0,
            mfa_secret = NULL,
            mfa_backup_codes = NULL,
            mfa_ativado_em = NULL
        WHERE id = ?
    ');

    $stmt->execute([$id]);

    jsonResponse([
        'success' => true,
        'message' => 'Autenticação em duas etapas desativada.'
    ]);

} catch (Throwable $e) {
    error_log(
        '[HIOSAKI MFA DISABLE] ' .
        $e->getMessage()
    );

    jsonResponse([
        'success' => false,
        'message' => 'Erro interno ao desativar MFA.'
    ], 500);
}
