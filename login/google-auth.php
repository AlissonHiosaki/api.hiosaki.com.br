<?php
declare(strict_types=1);

function googleApiEnv(): array
{
    $file = '/home/alisson/.hiosaki-google-api.env';

    if (!is_readable($file)) {
        throw new RuntimeException('Configuração Google da API indisponível.');
    }

    $env = [];

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
        $env[trim($key)] = trim(trim($value), "\"'");
    }

    if (empty($env['GOOGLE_CLIENT_ID'])) {
        throw new RuntimeException('GOOGLE_CLIENT_ID ausente.');
    }

    return $env;
}

function validarGoogleIdToken(string $idToken): array
{
    $idToken = trim($idToken);

    if ($idToken === '' || strlen($idToken) > 10000) {
        throw new RuntimeException('ID Token Google inválido.');
    }

    $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' .
        rawurlencode($idToken);

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'User-Agent: HIOSAKI-Auth-API/1.0'
        ]
    ]);

    $body = curl_exec($ch);

    if ($body === false) {
        throw new RuntimeException('Não foi possível validar a identidade Google.');
    }

    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = json_decode($body, true);

    if ($status !== 200 || !is_array($data)) {
        throw new RuntimeException('O Google recusou a identidade apresentada.');
    }

    $env = googleApiEnv();

    /*
     * O token obrigatoriamente precisa ter sido emitido
     * para o OAuth Client do HIOSAKI.
     */
    if (
        empty($data['aud']) ||
        !hash_equals(
            (string)$env['GOOGLE_CLIENT_ID'],
            (string)$data['aud']
        )
    ) {
        throw new RuntimeException('Audience Google inválida.');
    }

    $issuer = (string)($data['iss'] ?? '');

    if (!in_array($issuer, [
        'accounts.google.com',
        'https://accounts.google.com'
    ], true)) {
        throw new RuntimeException('Emissor Google inválido.');
    }

    $exp = (int)($data['exp'] ?? 0);

    if ($exp <= time()) {
        throw new RuntimeException('ID Token Google expirado.');
    }

    $sub = trim((string)($data['sub'] ?? ''));
    $email = strtolower(trim((string)($data['email'] ?? '')));

    $emailVerified = filter_var(
        $data['email_verified'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    );

    if (
        $sub === '' ||
        strlen($sub) > 255 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !$emailVerified
    ) {
        throw new RuntimeException('Identidade Google incompleta.');
    }

    return [
        'sub' => $sub,
        'email' => $email,
        'email_verified' => true,
        'name' => trim((string)($data['name'] ?? '')),
        'picture' => trim((string)($data['picture'] ?? '')),
    ];
}
