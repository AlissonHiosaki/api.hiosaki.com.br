<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$origin = trim(
    (string)($_SERVER['HTTP_ORIGIN'] ?? '')
);

$allowedOrigins = [
    'https://hiosaki.com.br',
    'https://www.hiosaki.com.br',
];

if (
    $origin !== '' &&
    in_array($origin, $allowedOrigins, true)
) {

    header(
        'Access-Control-Allow-Origin: ' .
        $origin
    );

    header('Vary: Origin');

}

header(
    'Access-Control-Allow-Methods: POST, OPTIONS'
);

header(
    'Access-Control-Allow-Headers: Content-Type, Accept'
);


if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET')
    === 'OPTIONS'
) {

    http_response_code(204);
    exit;

}


function respond(
    array $data,
    int $status = 200
): never {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;

}


function loadEnvFile(
    string $file
): array {

    if (!is_file($file)) {

        throw new RuntimeException(
            'Configuração não encontrada.'
        );

    }

    $env = [];

    foreach (
        file(
            $file,
            FILE_IGNORE_NEW_LINES |
            FILE_SKIP_EMPTY_LINES
        ) as $line
    ) {

        $line = trim($line);

        if (
            $line === '' ||
            str_starts_with($line, '#')
        ) {
            continue;
        }

        [$key, $value] =
            array_pad(
                explode('=', $line, 2),
                2,
                ''
            );

        $env[trim($key)] =
            trim(
                trim($value),
                "\"'"
            );

    }

    return $env;

}


function uuidV4(): string
{
    $data =
        random_bytes(16);

    $data[6] =
        chr(
            (ord($data[6]) & 0x0f)
            | 0x40
        );

    $data[8] =
        chr(
            (ord($data[8]) & 0x3f)
            | 0x80
        );

    return vsprintf(
        '%s%s-%s-%s-%s-%s%s%s',
        str_split(
            bin2hex($data),
            4
        )
    );
}


function validCpf(
    string $cpf
): bool {

    $cpf =
        preg_replace(
            '/\D+/',
            '',
            $cpf
        ) ?? '';

    if (
        strlen($cpf) !== 11 ||
        preg_match(
            '/^(\d)\1{10}$/',
            $cpf
        )
    ) {
        return false;
    }


    for (
        $t = 9;
        $t < 11;
        $t++
    ) {

        $sum = 0;

        for (
            $i = 0;
            $i < $t;
            $i++
        ) {

            $sum +=
                ((int)$cpf[$i]) *
                (($t + 1) - $i);

        }

        $digit =
            ((10 * $sum) % 11) % 10;

        if (
            (int)$cpf[$t]
            !== $digit
        ) {
            return false;
        }

    }

    return true;

}


if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET')
    !== 'POST'
) {

    respond([
        'success' => false,
        'message' => 'Método não permitido.'
    ], 405);

}


try {

    $body =
        json_decode(
            file_get_contents(
                'php://input'
            ),
            true
        );


    if (!is_array($body)) {

        respond([
            'success' => false,
            'message' => 'JSON inválido.'
        ], 400);

    }


    $slug =
        trim(
            (string)(
                $body['plano']
                ?? ''
            )
        );


    $email =
        strtolower(
            trim(
                (string)(
                    $body['email']
                    ?? ''
                )
            )
        );


    $cpf =
        preg_replace(
            '/\D+/',
            '',
            (string)(
                $body['cpf']
                ?? ''
            )
        ) ?? '';


    if ($slug === '') {

        respond([
            'success' => false,
            'message' => 'Plano não informado.'
        ], 422);

    }


    if (
        !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
    ) {

        respond([
            'success' => false,
            'message' => 'Informe um e-mail válido.'
        ], 422);

    }


    if (!validCpf($cpf)) {

        respond([
            'success' => false,
            'message' => 'Informe um CPF válido.'
        ], 422);

    }


    /*
    |--------------------------------------------------------------------------
    | BANCO DOS PLANOS
    |--------------------------------------------------------------------------
    */

    $dbEnv =
        loadEnvFile(
            '/home/alisson/web/api.hiosaki.com.br/private/.hiosaki-plans.env'
        );


    $pdo =
        new PDO(

            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',

                $dbEnv['DB_HOST']
                    ?? '127.0.0.1',

                $dbEnv['DB_PORT']
                    ?? '3306',

                $dbEnv['DB_NAME']
                    ?? 'api_planos'
            ),

            $dbEnv['DB_USER']
                ?? '',

            $dbEnv['DB_PASSWORD']
                ?? '',

            [
                PDO::ATTR_ERRMODE =>
                    PDO::ERRMODE_EXCEPTION,

                PDO::ATTR_DEFAULT_FETCH_MODE =>
                    PDO::FETCH_ASSOC,

                PDO::ATTR_EMULATE_PREPARES =>
                    false,
            ]

        );


    /*
    |--------------------------------------------------------------------------
    | BUSCAR PLANO
    |--------------------------------------------------------------------------
    */

    $stmt =
        $pdo->prepare(
            "
            SELECT
                id,
                nome,
                slug,
                preco,
                ativo

            FROM plans

            WHERE slug = :slug

            LIMIT 1
            "
        );


    $stmt->execute([
        'slug' => $slug
    ]);


    $plan =
        $stmt->fetch();


    if (!$plan) {

        respond([
            'success' => false,
            'message' => 'Plano não encontrado.'
        ], 404);

    }


    if (
        (int)$plan['ativo']
        !== 1
    ) {

        respond([
            'success' => false,
            'message' => 'Plano indisponível.'
        ], 409);

    }


    $valor =
        (float)$plan['preco'];


    if ($valor <= 0) {

        respond([
            'success' => false,
            'message' => 'Valor do plano inválido.'
        ], 422);

    }


    /*
    |--------------------------------------------------------------------------
    | MERCADO PAGO
    |--------------------------------------------------------------------------
    */

    $mpEnv =
        loadEnvFile(
            '/home/alisson/.hiosaki-mercadopago.env'
        );


    $token =
        trim(
            (string)(
                $mpEnv['MP_ACCESS_TOKEN']
                ?? ''
            )
        );


    if ($token === '') {

        throw new RuntimeException(
            'Mercado Pago não configurado.'
        );

    }


    $uuid =
        uuidV4();


    $externalReference =
        'hiosaki-pix-' .
        (int)$plan['id'] .
        '-' .
        $uuid;


    /*
     * Pix válido por 1 hora.
     *
     * Mercado Pago permite configurar vencimento
     * entre 30 minutos e 30 dias.
     */

    $expiration =
        (
            new DateTimeImmutable(
                'now',
                new DateTimeZone(
                    'America/Sao_Paulo'
                )
            )
        )
        ->modify('+1 hour')
        ->format(
            'Y-m-d\TH:i:s.vP'
        );


    $payload = [

        'transaction_amount' =>
            $valor,

        'description' =>
            '1 mês - Plano ' .
            $plan['nome'] .
            ' - SRV-HIOSAKI',

        'payment_method_id' =>
            'pix',

        'external_reference' =>
            $externalReference,

        'date_of_expiration' =>
            $expiration,

        'notification_url' =>
            'https://api.hiosaki.com.br/mercadopago/webhook/',

        'metadata' => [

            'tipo' =>
                'pix_avulso',

            'plano_id' =>
                (int)$plan['id'],

            'plano_slug' =>
                (string)$plan['slug'],

        ],

        'payer' => [

            'email' =>
                $email,

            'identification' => [

                'type' =>
                    'CPF',

                'number' =>
                    $cpf,

            ],

        ],

    ];


    /*
    |--------------------------------------------------------------------------
    | CRIAR PIX
    |--------------------------------------------------------------------------
    */

    $ch =
        curl_init(
            'https://api.mercadopago.com/v1/payments'
        );


    curl_setopt_array(
        $ch,
        [

            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_POST =>
                true,

            CURLOPT_HTTPHEADER => [

                'Authorization: Bearer ' .
                    $token,

                'Content-Type: application/json',

                'Accept: application/json',

                'X-Idempotency-Key: ' .
                    $uuid,

                'User-Agent: SRV-HIOSAKI/1.0',

            ],

            CURLOPT_POSTFIELDS =>
                json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES
                ),

            CURLOPT_CONNECTTIMEOUT =>
                5,

            CURLOPT_TIMEOUT =>
                30,

        ]
    );


    $response =
        curl_exec($ch);


    if ($response === false) {

        throw new RuntimeException(
            'Falha ao conectar ao Mercado Pago: ' .
            curl_error($ch)
        );

    }


    $httpStatus =
        (int)curl_getinfo(
            $ch,
            CURLINFO_RESPONSE_CODE
        );


    $mp =
        json_decode(
            (string)$response,
            true
        );


    if (
        $httpStatus < 200 ||
        $httpStatus >= 300
    ) {

        error_log(
            '[PIX MP] HTTP ' .
            $httpStatus .
            ' ' .
            $response
        );


        respond([
            'success' => false,

            'message' =>
                is_array($mp)
                    ? (
                        $mp['message']
                        ?? 'Mercado Pago recusou o pagamento.'
                    )
                    : 'Mercado Pago recusou o pagamento.'

        ], 502);

    }


    if (!is_array($mp)) {

        throw new RuntimeException(
            'Resposta inválida do Mercado Pago.'
        );

    }


    $transaction =
        $mp[
            'point_of_interaction'
        ][
            'transaction_data'
        ]
        ?? [];


    $ticketUrl =
        trim(
            (string)(
                $transaction['ticket_url']
                ?? ''
            )
        );


    $qrCode =
        trim(
            (string)(
                $transaction['qr_code']
                ?? ''
            )
        );


    $qrBase64 =
        trim(
            (string)(
                $transaction['qr_code_base64']
                ?? ''
            )
        );


    if (
        $ticketUrl === '' &&
        $qrCode === ''
    ) {

        throw new RuntimeException(
            'Mercado Pago não retornou os dados do Pix.'
        );

    }


    respond([

        'success' =>
            true,

        'payment_id' =>
            (string)(
                $mp['id']
                ?? ''
            ),

        'status' =>
            (string)(
                $mp['status']
                ?? 'pending'
            ),

        'valor' =>
            $valor,

        'plano' =>
            (string)$plan['nome'],

        'expires_at' =>
            $expiration,

        'ticket_url' =>
            $ticketUrl,

        'qr_code' =>
            $qrCode,

        'qr_code_base64' =>
            $qrBase64,

        'external_reference' =>
            $externalReference,

    ]);


} catch (Throwable $e) {

    error_log(
        '[HIOSAKI PIX] ' .
        $e->getMessage()
    );


    respond([
        'success' => false,
        'message' =>
            'Não foi possível gerar o Pix.'
    ], 500);

}
