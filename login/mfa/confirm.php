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
            'message' => 'Usuário inválido.'
        ], 401);
    }

    /*
     * Aceita:
     * codigo=123456
     *
     * Também aceita JSON:
     * {"codigo":"123456"}
     */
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
        ], 400);
    }

    /*
     * Busca MFA diretamente do banco.
     */
    $stmt = db()->prepare('
        SELECT
            id,
            login,
            email,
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

    if ((int)($u['mfa_ativo'] ?? 0) === 1) {
        jsonResponse([
            'success' => false,
            'message' => 'A autenticação em duas etapas já está ativada.'
        ], 409);
    }

    $secret = trim((string)($u['mfa_secret'] ?? ''));

    if ($secret === '') {
        jsonResponse([
            'success' => false,
            'message' => 'Inicie a configuração MFA antes de confirmar.'
        ], 400);
    }

    /*
     * Recria o TOTP usando o segredo gerado no setup.php.
     */
    $totp = TOTP::create($secret);

    /*
     * Janela de tolerância pequena para diferença de relógio.
     *
     * Código TOTP normalmente muda a cada 30 segundos.
     */
    $valido = $totp->verify(
        $codigo,
        null,
        1
    );

    if (!$valido) {
        jsonResponse([
            'success' => false,
            'message' => 'Código inválido ou expirado.'
        ], 401);
    }

    /*
     * Gera 8 códigos de recuperação.
     *
     * O usuário verá os códigos originais somente uma vez.
     * No banco ficam apenas hashes.
     */
    $backupCodes = [];
    $backupHashes = [];

    for ($i = 0; $i < 8; $i++) {
        $parte1 = strtoupper(bin2hex(random_bytes(2)));
        $parte2 = strtoupper(bin2hex(random_bytes(2)));

        $code = $parte1 . '-' . $parte2;

        $backupCodes[] = $code;
        $backupHashes[] = password_hash(
            str_replace('-', '', $code),
            PASSWORD_DEFAULT
        );
    }

    $backupJson = json_encode(
        $backupHashes,
        JSON_UNESCAPED_SLASHES
    );

    if ($backupJson === false) {
        throw new RuntimeException(
            'Falha ao gerar códigos de recuperação.'
        );
    }

    /*
     * Agora sim ativa o MFA.
     */
    $update = db()->prepare('
        UPDATE usuarios
        SET
            mfa_ativo = 1,
            mfa_backup_codes = ?,
            mfa_ativado_em = NOW()
        WHERE id = ?
    ');

    $update->execute([
        $backupJson,
        $id
    ]);

    jsonResponse([
        'success' => true,
        'message' => 'Autenticação em duas etapas ativada com sucesso.',
        'mfa' => [
            'ativo' => true,
            'backup_codes' => $backupCodes
        ]
    ]);

} catch (Throwable $e) {
    error_log(
        '[HIOSAKI MFA CONFIRM] ' .
        $e->getMessage()
    );

    jsonResponse([
        'success' => false,
        'message' => 'Erro interno ao confirmar MFA.'
    ], 500);
}
