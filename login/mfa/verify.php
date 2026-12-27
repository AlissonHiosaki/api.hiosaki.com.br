<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use OTPHP\TOTP;

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse([
            'success' => false,
            'message' => 'Método não permitido'
        ], 405);
    }

    $data = jsonInput();

    $challenge = trim(
        (string)($data['challenge'] ?? '')
    );

    $codigo = strtoupper(
        trim((string)($data['codigo'] ?? ''))
    );

    if ($challenge === '' || $codigo === '') {
        jsonResponse([
            'success' => false,
            'message' => 'Informe o challenge e o código de verificação.'
        ], 400);
    }

    /*
     * Challenge criado por random_bytes(32) + bin2hex()
     * = exatamente 64 caracteres hexadecimais.
     */
    if (
        strlen($challenge) !== 64 ||
        !ctype_xdigit($challenge)
    ) {
        jsonResponse([
            'success' => false,
            'message' => 'Desafio de autenticação inválido.'
        ], 401);
    }

    $challengeHash = hash(
        'sha256',
        $challenge
    );

    /*
     * Limpeza oportunista.
     */
    db()->prepare("
        DELETE FROM mfa_challenges
        WHERE expira_em <= NOW()
    ")->execute();

    $stmt = db()->prepare("
        SELECT
            c.id AS challenge_id,
            c.usuario_id,
            c.tentativas,
            c.expira_em,

            u.*
        FROM mfa_challenges c

        INNER JOIN usuarios u
            ON u.id = c.usuario_id

        WHERE c.challenge_hash = ?
          AND c.expira_em > NOW()
          AND u.ativo = 1

        LIMIT 1
    ");

    $stmt->execute([
        $challengeHash
    ]);

    $usuario = $stmt->fetch();

    if (!$usuario) {
        jsonResponse([
            'success' => false,
            'message' => 'Desafio expirado ou inválido.'
        ], 401);
    }

    $challengeId = (int)$usuario['challenge_id'];

    /*
     * Máximo 5 tentativas.
     */
    if ((int)$usuario['tentativas'] >= 5) {

        db()->prepare("
            DELETE FROM mfa_challenges
            WHERE id = ?
        ")->execute([
            $challengeId
        ]);

        jsonResponse([
            'success' => false,
            'message' => 'Limite de tentativas excedido. Faça login novamente.'
        ], 429);
    }

    $secret = trim(
        (string)($usuario['mfa_secret'] ?? '')
    );

    if (
        (int)($usuario['mfa_ativo'] ?? 0) !== 1 ||
        $secret === ''
    ) {
        db()->prepare("
            DELETE FROM mfa_challenges
            WHERE id = ?
        ")->execute([
            $challengeId
        ]);

        jsonResponse([
            'success' => false,
            'message' => 'MFA não está disponível para esta conta.'
        ], 401);
    }

    $codigoValido = false;
    $usouBackup = false;
    $backupIndex = null;
    $backupHashes = [];

    /*
     * ============================================================
     * TOTP — Google/Microsoft Authenticator etc.
     * ============================================================
     */

    if (preg_match('/^\d{6}$/', $codigo)) {

        $totp = TOTP::create($secret);

        $codigoValido = $totp->verify(
            $codigo,
            null,
            1
        );
    }

    /*
     * ============================================================
     * CÓDIGO DE RECUPERAÇÃO
     * ============================================================
     */

    if (!$codigoValido) {

        $storedBackup = trim(
            (string)($usuario['mfa_backup_codes'] ?? '')
        );

        if ($storedBackup !== '') {

            $decoded = json_decode(
                $storedBackup,
                true
            );

            if (is_array($decoded)) {

                $backupHashes = array_values(
                    array_filter(
                        $decoded,
                        'is_string'
                    )
                );

                foreach ($backupHashes as $index => $hash) {

                    if (
                        $hash !== '' &&
                        password_verify($codigo, $hash)
                    ) {
                        $codigoValido = true;
                        $usouBackup = true;
                        $backupIndex = $index;
                        break;
                    }
                }
            }
        }
    }

    /*
     * Código incorreto.
     */
    if (!$codigoValido) {

        db()->prepare("
            UPDATE mfa_challenges
            SET tentativas = tentativas + 1
            WHERE id = ?
        ")->execute([
            $challengeId
        ]);

        jsonResponse([
            'success' => false,
            'message' => 'Código de verificação inválido.'
        ], 401);
    }

    /*
     * ============================================================
     * MFA CORRETO
     * ============================================================
     *
     * Transação:
     * - consome challenge
     * - consome backup code se usado
     * - cria token normal
     */

    db()->beginTransaction();

    try {

        /*
         * Challenge é uso único.
         */
        $delete = db()->prepare("
            DELETE FROM mfa_challenges
            WHERE id = ?
        ");

        $delete->execute([
            $challengeId
        ]);

        if ($delete->rowCount() !== 1) {
            throw new RuntimeException(
                'Challenge já utilizado.'
            );
        }

        /*
         * Se foi recovery code, removemos o hash correspondente.
         */
        if (
            $usouBackup &&
            $backupIndex !== null
        ) {

            unset(
                $backupHashes[$backupIndex]
            );

            $backupHashes = array_values(
                $backupHashes
            );

            db()->prepare("
                UPDATE usuarios
                SET mfa_backup_codes = ?
                WHERE id = ?
            ")->execute([
                json_encode(
                    $backupHashes,
                    JSON_UNESCAPED_UNICODE
                ),
                (int)$usuario['usuario_id']
            ]);
        }

        /*
         * Somente AGORA nasce o token normal.
         */
        $token = salvarToken(
            (int)$usuario['usuario_id']
        );

        db()->commit();

    } catch (Throwable $e) {

        if (db()->inTransaction()) {
            db()->rollBack();
        }

        throw $e;
    }

    unset(
        $usuario['senha_hash'],
        $usuario['mfa_secret'],
        $usuario['mfa_backup_codes'],
        $usuario['challenge_hash'],
        $usuario['challenge_id'],
        $usuario['usuario_id'],
        $usuario['tentativas'],
        $usuario['expira_em']
    );

    $foto = trim(
        (string)($usuario['foto'] ?? '')
    );

    $avatar = trim(
        (string)($usuario['avatar'] ?? '')
    );

    $finalAvatar = $foto !== ''
        ? $foto
        : $avatar;

    $usuario['foto'] = $finalAvatar;
    $usuario['avatar'] = $finalAvatar;

    jsonResponse([
        'success' => true,
        'mfa_verified' => true,
        'message' => 'Autenticação em duas etapas concluída.',
        'token' => $token,
        'user' => $usuario
    ]);

} catch (Throwable $e) {

    if (db()->inTransaction()) {
        db()->rollBack();
    }

    error_log(
        '[HIOSAKI MFA LOGIN] ' .
        $e->getMessage()
    );

    jsonResponse([
        'success' => false,
        'message' => 'Erro interno na verificação MFA.'
    ], 500);
}
