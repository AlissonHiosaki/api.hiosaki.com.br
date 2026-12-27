<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/google-auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonResponse(['success'=>false,'message'=>'Método não permitido.'], 405);
}

try {
    $data = jsonInput();

    $google = validarGoogleIdToken(
        (string)($data['id_token'] ?? '')
    );

    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT *
        FROM usuarios
        WHERE google_sub = ?
          AND ativo = 1
        LIMIT 1
    ");

    $stmt->execute([$google['sub']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM usuarios
            WHERE LOWER(email) = ?
              AND ativo = 1
            LIMIT 1
        ");

        $stmt->execute([$google['email']]);

        if ($stmt->fetch()) {
            jsonResponse([
                'success' => false,
                'google_link_required' => true,
                'message' => 'Confirme sua senha HIOSAKI para vincular sua Conta Google.'
            ]);
        }

        jsonResponse([
            'success' => false,
            'google_account_not_found' => true,
            'message' => 'Nenhuma conta HIOSAKI corresponde a esta Conta Google.'
        ], 404);
    }

    /*
     * Mantemos o MFA HIOSAKI mesmo depois da autenticação Google.
     */
    if ((int)($usuario['mfa_ativo'] ?? 0) === 1) {

        if (empty($usuario['mfa_secret'])) {
            throw new RuntimeException('MFA ativo sem secret.');
        }

        $pdo->prepare("
            DELETE FROM mfa_challenges
            WHERE usuario_id = ?
               OR expira_em < NOW()
        ")->execute([(int)$usuario['id']]);

        $challenge = bin2hex(random_bytes(32));

        $pdo->prepare("
            INSERT INTO mfa_challenges
                (usuario_id, challenge_hash, tentativas, expira_em)
            VALUES (?, ?, 0, ?)
        ")->execute([
            (int)$usuario['id'],
            hash('sha256', $challenge),
            date('Y-m-d H:i:s', time() + 300)
        ]);

        jsonResponse([
            'success' => false,
            'mfa_required' => true,
            'challenge' => $challenge,
            'expires_in' => 300,
            'message' => 'Verificação em duas etapas necessária.'
        ]);
    }

    $token = salvarToken((int)$usuario['id']);

    unset(
        $usuario['senha_hash'],
        $usuario['mfa_secret'],
        $usuario['mfa_backup_codes']
    );

    jsonResponse([
        'success' => true,
        'google_authenticated' => true,
        'token' => $token,
        'user' => $usuario
    ]);

} catch (Throwable $e) {
    error_log('[GOOGLE LOGIN API] '.$e->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Não foi possível validar o login Google.'
    ], 401);
}
