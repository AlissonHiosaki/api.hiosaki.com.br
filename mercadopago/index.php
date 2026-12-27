<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

header('Access-Control-Allow-Origin: https://hiosaki.com.br');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET')
    === 'OPTIONS'
) {
    http_response_code(204);
    exit;
}


function jsonResponse(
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


function loadEnv(
    string $file
): array {

    if (!is_file($file)) {
        throw new RuntimeException(
            'Arquivo de configuração não encontrado.'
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
            str_starts_with(
                $line,
                '#'
            )
        ) {
            continue;
        }


        [$key, $value] =
            array_pad(
                explode(
                    '=',
                    $line,
                    2
                ),
                2,
                ''
            );


        $env[
            trim($key)
        ] =
            trim(
                trim($value),
                "\"'"
            );

    }

    return $env;
}


function plansDatabase(): PDO
{
    $env =
        loadEnv(
            '/home/alisson/web/api.hiosaki.com.br/private/.hiosaki-plans.env'
        );


    return new PDO(

        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $env['DB_HOST']
                ?? '127.0.0.1',

            $env['DB_PORT']
                ?? '3306',

            $env['DB_NAME']
                ?? 'api_planos'
        ),

        $env['DB_USER']
            ?? '',

        $env['DB_PASSWORD']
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
}


function mercadoPagoRequest(
    string $url,
    string $token,
    array $payload
): array {

    $ch =
        curl_init($url);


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
                20,

        ]
    );


    $response =
        curl_exec($ch);


    if ($response === false) {

        throw new RuntimeException(
            'Erro ao conectar com o Mercado Pago: ' .
            curl_error($ch)
        );

    }


    $status =
        (int)curl_getinfo(
            $ch,
            CURLINFO_RESPONSE_CODE
        );


    $json =
        json_decode(
            (string)$response,
            true
        );


    if (
        $status < 200 ||
        $status >= 300
    ) {

        error_log(
            '[MERCADO PAGO] HTTP ' .
            $status .
            ' - ' .
            $response
        );


        throw new RuntimeException(
            $json['message']
                ?? 'Mercado Pago recusou a solicitação.'
        );

    }


    if (!is_array($json)) {

        throw new RuntimeException(
            'Resposta inválida do Mercado Pago.'
        );

    }


    return $json;
}


if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET')
    !== 'POST'
) {

    jsonResponse(
        [
            'success' => false,
            'message' =>
                'Método não permitido.'
        ],
        405
    );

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

        jsonResponse(
            [
                'success' => false,
                'message' =>
                    'JSON inválido.'
            ],
            400
        );

    }


    $slug =
        trim(
            (string)(
                $body['plano']
                ?? ''
            )
        );


    $email =
        trim(
            (string)(
                $body['email']
                ?? ''
            )
        );


    if ($slug === '') {

        jsonResponse(
            [
                'success' => false,
                'message' =>
                    'Informe o plano.'
            ],
            422
        );

    }


    if (
        !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
    ) {

        jsonResponse(
            [
                'success' => false,
                'message' =>
                    'Informe um e-mail válido.'
            ],
            422
        );

    }


    $pdo =
        plansDatabase();


    $stmt =
        $pdo->prepare(
            "
            SELECT
                id,
                nome,
                slug,
                preco,
                ativo,
                mercadopago_plan_id

            FROM plans

            WHERE slug = :slug

            LIMIT 1
            "
        );


    $stmt->execute([
        'slug' =>
            $slug
    ]);


    $plan =
        $stmt->fetch();


    if (!$plan) {

        jsonResponse(
            [
                'success' => false,
                'message' =>
                    'Plano não encontrado.'
            ],
            404
        );

    }


    if (
        (int)$plan['ativo']
        !== 1
    ) {

        jsonResponse(
            [
                'success' => false,
                'message' =>
                    'Esse plano está indisponível.'
            ],
            409
        );

    }


    if (
        empty(
            $plan['mercadopago_plan_id']
        )
    ) {

        jsonResponse(
            [
                'success' => false,
                'message' =>
                    'Esse plano ainda não está vinculado ao Mercado Pago.'
            ],
            409
        );

    }


    $mpEnv =
        loadEnv(
            '/home/alisson/.hiosaki-mercadopago.env'
        );


    $token =
        trim(
            (string)(
                $mpEnv['MP_ACCESS_TOKEN']
                ?? ''
            )
        );


    $backUrl =
        trim(
            (string)(
                $mpEnv['MP_BACK_URL']
                ?? 'https://hiosaki.com.br/'
            )
        );


    if ($token === '') {

        throw new RuntimeException(
            'Access Token do Mercado Pago não configurado.'
        );

    }


    /*
     * Criamos a assinatura associada ao plano existente.
     *
     * O Mercado Pago utiliza /preapproval para isso.
     */

    $externalReference =
        sprintf(
            'HIOSAKI-PLAN-%d-%s',
            (int)$plan['id'],
            bin2hex(
                random_bytes(6)
            )
        );


    $payload = [

        'preapproval_plan_id' =>
            (string)$plan[
                'mercadopago_plan_id'
            ],

        'reason' =>
            'Plano ' .
            $plan['nome'] .
            ' - SRV-HIOSAKI',

        'external_reference' =>
            $externalReference,

        'payer_email' =>
            $email,

        'back_url' =>
            $backUrl,

    ];


    $mp =
        mercadoPagoRequest(
            'https://api.mercadopago.com/preapproval',
            $token,
            $payload
        );


    $subscriptionId =
        trim(
            (string)(
                $mp['id']
                ?? ''
            )
        );


    $checkoutUrl =
        trim(
            (string)(
                $mp['init_point']
                ?? ''
            )
        );


    if ($checkoutUrl === '') {

        throw new RuntimeException(
            'Mercado Pago não retornou o checkout.'
        );

    }


    /*
     * Registra assinatura pendente.
     */

    $insert =
        $pdo->prepare(
            "
            INSERT INTO assinaturas
            (
                plano_id,
                email,
                mercadopago_preapproval_id,
                status,
                valor
            )
            VALUES
            (
                :plano_id,
                :email,
                :preapproval_id,
                :status,
                :valor
            )
            "
        );


    $insert->execute([

        'plano_id' =>
            (int)$plan['id'],

        'email' =>
            $email,

        'preapproval_id' =>
            $subscriptionId !== ''
                ? $subscriptionId
                : null,

        'status' =>
            (string)(
                $mp['status']
                ?? 'pending'
            ),

        'valor' =>
            (float)$plan['preco'],

    ]);


    jsonResponse([
        'success' =>
            true,

        'checkout_url' =>
            $checkoutUrl,

        'subscription_id' =>
            $subscriptionId,

        'external_reference' =>
            $externalReference,
    ]);


} catch (Throwable $e) {

    error_log(
        '[HIOSAKI ASSINATURA] ' .
        $e->getMessage()
    );


    jsonResponse(
        [
            'success' => false,
            'message' =>
                'Não foi possível iniciar a assinatura.'
        ],
        500
    );

}
