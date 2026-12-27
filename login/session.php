<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

const HIOSAKI_SSO_TTL = 2592000; // 30 dias

function ssoBearer(): string
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', trim((string)$auth), $m)) {
        jsonResponse(['success' => false, 'message' => 'Token SSO não enviado.'], 401);
    }
    return trim($m[1]);
}

function ensureSsoSessionsTable(): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS sso_sessions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expira_em DATETIME NOT NULL,
        ultima_atividade DATETIME NULL,
        revogado_em DATETIME NULL,
        ip_criacao VARCHAR(45) NULL,
        user_agent VARCHAR(255) NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_sso_token_hash (token_hash),
        KEY idx_sso_usuario (usuario_id),
        KEY idx_sso_expira (expira_em)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function cleanUser(array $u): array
{
    unset($u['senha_hash'], $u['mfa_secret'], $u['mfa_backup_codes']);
    $foto = trim((string)($u['foto'] ?? ''));
    $avatar = trim((string)($u['avatar'] ?? ''));
    $final = $foto !== '' ? $foto : $avatar;
    $u['foto'] = $final;
    $u['avatar'] = $final;
    return $u;
}

try {
    ensureSsoSessionsTable();
    db()->exec("DELETE FROM sso_sessions WHERE expira_em <= NOW() OR (revogado_em IS NOT NULL AND revogado_em < DATE_SUB(NOW(), INTERVAL 7 DAY))");

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    // Emite uma sessão global a partir de um api_token já autenticado.
    if ($method === 'POST') {
        $usuario = usuarioPorToken();
        $uid = (int)($usuario['id'] ?? 0);
        if ($uid <= 0) {
            jsonResponse(['success' => false, 'message' => 'Usuário inválido.'], 401);
        }

        $token = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $hash = hash('sha256', $token);
        $exp = date('Y-m-d H:i:s', time() + HIOSAKI_SSO_TTL);
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        db()->prepare('INSERT INTO sso_sessions (usuario_id, token_hash, expira_em, ultima_atividade, ip_criacao, user_agent) VALUES (?,?,?,NOW(),?,?)')
            ->execute([$uid, $hash, $exp, $ip, $ua]);

        jsonResponse([
            'success' => true,
            'message' => 'Sessão global criada.',
            'sso_token' => $token,
            'expires_in' => HIOSAKI_SSO_TTL,
            'expires_at' => $exp,
            'user' => cleanUser($usuario),
        ]);
    }

    // Valida o token global e devolve o perfil atual.
    if ($method === 'GET') {
        $token = ssoBearer();
        $hash = hash('sha256', $token);
        $q = db()->prepare('SELECT s.id AS sso_id, u.* FROM sso_sessions s INNER JOIN usuarios u ON u.id=s.usuario_id WHERE s.token_hash=? AND s.revogado_em IS NULL AND s.expira_em>NOW() AND u.ativo=1 LIMIT 1');
        $q->execute([$hash]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            jsonResponse(['success' => false, 'authenticated' => false, 'message' => 'Sessão global inválida ou expirada.'], 401);
        }
        $ssoId = (int)$u['sso_id'];
        unset($u['sso_id']);
        db()->prepare('UPDATE sso_sessions SET ultima_atividade=NOW() WHERE id=?')->execute([$ssoId]);
        jsonResponse(['success' => true, 'authenticated' => true, 'user' => cleanUser($u)]);
    }

    // Revoga somente a sessão global apresentada.
    if ($method === 'DELETE') {
        $token = ssoBearer();
        $hash = hash('sha256', $token);
        db()->prepare('UPDATE sso_sessions SET revogado_em=NOW() WHERE token_hash=? AND revogado_em IS NULL')->execute([$hash]);
        jsonResponse(['success' => true, 'message' => 'Sessão global encerrada.']);
    }

    jsonResponse(['success' => false, 'message' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    error_log('[HIOSAKI GLOBAL SSO] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Erro interno na sessão global.'], 500);
}
