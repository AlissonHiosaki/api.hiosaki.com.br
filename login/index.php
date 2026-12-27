<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$stage = 'request';
try {

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        jsonResponse([
            'success' => false,
            'api' => 'SRV-HIOSAKI.API',
            'version' => '2026-09',
            'endpoint' => '/login',
            'method' => 'POST',
            'content_type' => 'application/json',
            'message' => 'Endpoint de autenticação. Envie login e senha em JSON.',

            'example_request' => [
                'login' => 'username',
                'senha' => 'password'
            ],

            'endpoints' => [
                'POST /login/' => 'Autentica usuário',
                'POST /login/mfa/verify.php' => 'Valida o segundo fator',
                'POST /login/registrar.php' => 'Cadastro público',
                'POST /login/esqueci-senha.php' => 'Solicita recuperação',
                'POST /login/redefinir-senha.php' => 'Redefine a senha',
                'GET /login/me.php' => 'Retorna usuário autenticado',
                'POST /login/logout.php' => 'Revoga o token atual',
                'POST|GET|DELETE /login/session.php' => 'Emite, valida e revoga a sessão global HIOSAKI'
            ]
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse([
            'success' => false,
            'message' => 'Método não permitido'
        ], 405);
    }

    $data = jsonInput();

    $login = trim((string)($data['login'] ?? ''));
    $senha = (string)($data['senha'] ?? '');
    $stage = 'database';
    db();
    $stage = 'rate_limit';
    rateIp('login',120);
    rateLimit('login:account',$login,10,300);
    if (strlen($senha)>72 || str_contains($senha,"\0")) jsonResponse(['success'=>false,'message'=>'Credenciais inválidas'],401);

    if ($login === '' || $senha === '') {
        jsonResponse([
            'success' => false,
            'message' => 'Informe login e senha'
        ], 400);
    }

    $stage = 'user_lookup';
    $stmt = db()->prepare("
        SELECT *
        FROM usuarios
        WHERE login = ?
          AND ativo = 1
        LIMIT 1
    ");

    $stmt->execute([$login]);

    $usuario = $stmt->fetch();

    if (
        !$usuario ||
        !password_verify($senha, (string)$usuario['senha_hash'])
    ) {
        securityAudit('login_failed',$login);
        jsonResponse([
            'success' => false,
            'message' => 'Credenciais inválidas'
        ], 401);
    }

    /*
     * ============================================================
     * MFA
     * ============================================================
     */

    $mfaAtivo = (int)($usuario['mfa_ativo'] ?? 0) === 1;
    $mfaSecret = trim((string)($usuario['mfa_secret'] ?? ''));

    if ($mfaAtivo) {
        $stage = 'mfa_challenge';

        /*
         * Estado inconsistente:
         * MFA está marcado como ativo mas não existe secret.
         *
         * Não fazemos fallback para login sem MFA.
         */
        if ($mfaSecret === '') {
            error_log(
                '[HIOSAKI LOGIN] MFA ativo sem secret. Usuario ID: ' .
                (int)$usuario['id']
            );

            jsonResponse([
                'success' => false,
                'message' => 'Não foi possível validar a autenticação em duas etapas.'
            ], 500);
        }

        /*
         * Remove challenges antigos desse usuário.
         */
        db()->prepare("
            DELETE FROM mfa_challenges
            WHERE usuario_id = ?
               OR expira_em <= NOW()
        ")->execute([
            (int)$usuario['id']
        ]);

        /*
         * O challenge real é enviado ao cliente.
         * No banco fica somente SHA-256.
         */
        $challenge = bin2hex(random_bytes(32));

        $challengeHash = hash(
            'sha256',
            $challenge
        );

        $expira = date(
            'Y-m-d H:i:s',
            time() + 300
        );

        $stmt = db()->prepare("
            INSERT INTO mfa_challenges
                (
                    usuario_id,
                    challenge_hash,
                    tentativas,
                    expira_em
                )
            VALUES (?, ?, 0, ?)
        ");

        $stmt->execute([
            (int)$usuario['id'],
            $challengeHash,
            $expira
        ]);

        /*
         * MUITO IMPORTANTE:
         *
         * salvarToken() NÃO é executado aqui.
         */
        jsonResponse([
            'success' => false,
            'mfa_required' => true,
            'challenge' => $challenge,
            'expires_in' => 300,
            'message' => 'Verificação em duas etapas necessária.'
        ], 200);
    }

    /*
     * ============================================================
     * LOGIN NORMAL — conta sem MFA
     * ============================================================
     */

    $stage = 'token_issue';
    $token = salvarToken(
        (int)$usuario['id']
    );
    securityAudit('login_success',(string)$usuario['id']);

    unset(
        $usuario['senha_hash'],
        $usuario['mfa_secret'],
        $usuario['mfa_backup_codes']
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
        'message' => 'Login realizado com sucesso',
        'token' => $token,
        'user' => $usuario
    ]);

} catch (Throwable $e) {

    $reference = bin2hex(random_bytes(8));
    $dbCode = $e instanceof PDOException ? (string)($e->errorInfo[1] ?? $e->getCode()) : '-';
    $reason = $e instanceof RuntimeException && $e->getMessage() === 'DB password not configured'
        ? 'DB password not configured' : get_class($e);
    error_log('[HIOSAKI LOGIN] ref=' . $reference . ' stage=' . $stage . ' reason=' . $reason . ' db_code=' . $dbCode);

    jsonResponse([
        'success' => false,
        'message' => 'Erro interno no login (ref: ' . $reference . ')'
    ], 500);
}