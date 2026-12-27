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
    $email = trim((string)($usuario['email'] ?? ''));
    $login = trim((string)($usuario['login'] ?? ''));

    if ($id <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'Usuário inválido.'
        ], 401);
    }

    /*
     * Busca diretamente no banco para não confiar
     * somente nos dados presentes no token.
     */
    $stmt = db()->prepare('
        SELECT id, login, nome, email, mfa_ativo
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

    if ((int)($u['mfa_ativo'] ?? 0) === 1) {
        jsonResponse([
            'success' => false,
            'message' => 'A autenticação em duas etapas já está ativada.'
        ], 409);
    }

    /*
     * Cria TOTP compatível com Google Authenticator.
     */
    $totp = TOTP::create();

    $totp->setLabel(
        trim((string)($u['email'] ?? '')) !== ''
            ? (string)$u['email']
            : (string)$u['login']
    );

    $totp->setIssuer('HIOSAKI');

    $secret = $totp->getSecret();

    /*
     * Guarda o segredo ainda com MFA DESATIVADO.
     *
     * O MFA somente será ativado depois que confirm.php
     * validar o primeiro código de 6 dígitos.
     */
    $update = db()->prepare('
        UPDATE usuarios
        SET
            mfa_secret = ?,
            mfa_ativo = 0,
            mfa_backup_codes = NULL,
            mfa_ativado_em = NULL
        WHERE id = ?
    ');

    $update->execute([
        $secret,
        $id
    ]);

    /*
     * URI padrão otpauth:// usada por:
     * - Google Authenticator
     * - Microsoft Authenticator
     * - 1Password
     * - outros apps TOTP
     */
    $provisioningUri = $totp->getProvisioningUri();

    jsonResponse([
        'success' => true,
        'message' => 'Configuração MFA criada.',
        'mfa' => [
            'issuer' => 'HIOSAKI',
            'account' => trim((string)($u['email'] ?? '')) !== ''
                ? (string)$u['email']
                : (string)$u['login'],

            /*
             * Estes dois valores só aparecem durante
             * a configuração inicial.
             */
            'secret' => $secret,
            'otpauth_uri' => $provisioningUri,

            'digits' => 6,
            'period' => 30
        ]
    ]);

} catch (Throwable $e) {
    error_log('[HIOSAKI MFA SETUP] ' . $e->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Erro interno ao iniciar configuração MFA.'
    ], 500);
}
