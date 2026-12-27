<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));

$allowedOrigins = [
    'https://hiosaki.com.br',
    'https://www.hiosaki.com.br',
    'https://hpanel.hiosaki.com.br',
];

if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Accept, Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}


final class MercadoPagoException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $mercadoPagoStatus = 0
    ) {
        parent::__construct($message);
    }
}


function responseJson(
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


function loadEnv(string $file): array
{
    if (!is_file($file)) {
        throw new RuntimeException(
            'Arquivo de configuração não encontrado: ' . basename($file)
        );
    }

    $lines = file(
        $file,
        FILE_IGNORE_NEW_LINES |
        FILE_SKIP_EMPTY_LINES
    );

    if ($lines === false) {
        throw new RuntimeException(
            'Não foi possível ler a configuração: ' . basename($file)
        );
    }

    $env = [];

    foreach ($lines as $line) {
        $line = trim($line);

        if (
            $line === '' ||
            str_starts_with($line, '#')
        ) {
            continue;
        }

        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);

        $key = trim($key);
        $value = trim(trim($value), "\"'");

        if ($key !== '') {
            $env[$key] = $value;
        }
    }

    return $env;
}


function getBearerToken(): string
{
    $auth =
        $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    if (
        preg_match(
            '/Bearer\s+(.+)/i',
            $auth,
            $match
        )
    ) {
        return trim($match[1]);
    }

    return '';
}


function mercadoPagoEnv(): array
{
    return loadEnv(
        '/home/alisson/.hiosaki-mercadopago.env'
    );
}


function mercadoPagoRequest(
    string $method,
    string $endpoint,
    ?array $payload = null
): array {
    $env = mercadoPagoEnv();

    $token = trim(
        (string)(
            $env['MP_ACCESS_TOKEN']
            ?? ''
        )
    );

    if ($token === '') {
        throw new MercadoPagoException(
            'Access Token não configurado.'
        );
    }

    $ch = curl_init(
        'https://api.mercadopago.com' .
        $endpoint
    );

    if ($ch === false) {
        throw new MercadoPagoException(
            'Não foi possível inicializar a conexão.'
        );
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST   => strtoupper($method),
        CURLOPT_HTTPHEADER      => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: SRV-HIOSAKI/1.0',
        ],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 30,
    ];

    if ($payload !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );
    }

    curl_setopt_array($ch, $options);

    $raw = curl_exec($ch);

    if ($raw === false) {
        throw new MercadoPagoException(
            'Falha ao conectar: ' .
            curl_error($ch)
        );
    }

    $status = (int)curl_getinfo(
        $ch,
        CURLINFO_RESPONSE_CODE
    );

    $json = json_decode(
        (string)$raw,
        true
    );

    if (
        $status < 200 ||
        $status >= 300
    ) {
        error_log(
            '[MERCADO PAGO] HTTP ' .
            $status .
            ' ' .
            (string)$raw
        );

        $message =
            is_array($json)
                ? trim(
                    (string)(
                        $json['message']
                        ?? $json['error']
                        ?? 'Erro no Mercado Pago.'
                    )
                )
                : 'Erro no Mercado Pago.';

        throw new MercadoPagoException(
            $message !== ''
                ? $message
                : 'Erro no Mercado Pago.',
            $status
        );
    }

    if (!is_array($json)) {
        throw new MercadoPagoException(
            'O Mercado Pago retornou uma resposta inválida.',
            $status
        );
    }

    return $json;
}


function mercadoPagoBackUrl(): string
{
    $env = mercadoPagoEnv();

    $backUrl = trim(
        (string)(
            $env['MP_BACK_URL']
            ?? 'https://hiosaki.com.br/assinatura/retorno'
        )
    );

    return $backUrl !== ''
        ? $backUrl
        : 'https://hiosaki.com.br/assinatura/retorno';
}


function createMercadoPagoPlan(
    array $plan
): array {
    if ((float)($plan['preco'] ?? 0) <= 0) {
        throw new MercadoPagoException(
            'O preço deve ser maior que zero para criar o plano de assinatura.'
        );
    }

    return mercadoPagoRequest(
        'POST',
        '/preapproval_plan',
        [
            'reason' =>
                'Plano ' .
                (string)$plan['nome'] .
                ' - SRV-HIOSAKI',

            'external_reference' =>
                'hiosaki-plan-' .
                (string)$plan['slug'],

            'back_url' =>
                mercadoPagoBackUrl(),

            'auto_recurring' => [
                'frequency' => 1,
                'frequency_type' => 'months',
                'transaction_amount' =>
                    (float)$plan['preco'],
                'currency_id' => 'BRL',
            ],
        ]
    );
}


function updateMercadoPagoPlan(
    string $mercadoPagoPlanId,
    array $plan
): array {
    if ((float)($plan['preco'] ?? 0) <= 0) {
        throw new MercadoPagoException(
            'O preço deve ser maior que zero para atualizar o plano de assinatura.'
        );
    }

    return mercadoPagoRequest(
        'PUT',
        '/preapproval_plan/' .
        rawurlencode($mercadoPagoPlanId),
        [
            'reason' =>
                'Plano ' .
                (string)$plan['nome'] .
                ' - SRV-HIOSAKI',

            'back_url' =>
                mercadoPagoBackUrl(),

            'auto_recurring' => [
                'frequency' => 1,
                'frequency_type' => 'months',
                'transaction_amount' =>
                    (float)$plan['preco'],
                'currency_id' => 'BRL',
            ],
        ]
    );
}


function validateMercadoPagoPlanResponse(
    array $mp
): array {
    $id = trim(
        (string)(
            $mp['id']
            ?? ''
        )
    );

    $initPoint = trim(
        (string)(
            $mp['init_point']
            ?? ''
        )
    );

    if ($id === '') {
        throw new MercadoPagoException(
            'O Mercado Pago não retornou o ID do plano.'
        );
    }

    if ($initPoint === '') {
        throw new MercadoPagoException(
            'O Mercado Pago não retornou o link de contratação do plano.'
        );
    }

    return [
        'id' => $id,
        'init_point' => $initPoint,
    ];
}


function requireAdmin(): array
{
    $token = getBearerToken();

    if ($token === '') {
        responseJson([
            'success' => false,
            'message' => 'Token não enviado.'
        ], 401);
    }

    $ch = curl_init(
        'http://10.0.0.210:8080/login/me.php'
    );

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => [
            'Host: api.hiosaki.com.br',
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
            'User-Agent: HIOSAKI-Plans-API/1.0',
        ],
    ]);

    $raw = curl_exec($ch);

    $status = (int)curl_getinfo(
        $ch,
        CURLINFO_RESPONSE_CODE
    );

    if (
        $raw === false ||
        $status < 200 ||
        $status >= 300
    ) {
        responseJson([
            'success' => false,
            'message' => 'Sessão inválida.'
        ], 401);
    }

    $json = json_decode(
        (string)$raw,
        true
    );

    $user =
        $json['user']
        ?? $json['usuario']
        ?? $json['perfil']
        ?? null;

    if (!is_array($user)) {
        responseJson([
            'success' => false,
            'message' => 'Usuário inválido.'
        ], 401);
    }

    if (
        (int)($user['nivel'] ?? 0)
        !== 99
    ) {
        responseJson([
            'success' => false,
            'message' => 'Acesso administrativo necessário.'
        ], 403);
    }

    return $user;
}


function database(): PDO
{
    $env = loadEnv(
        '/home/alisson/web/api.hiosaki.com.br/private/.hiosaki-plans.env'
    );

    return new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $env['DB_HOST'] ?? '127.0.0.1',
            $env['DB_PORT'] ?? '3306',
            $env['DB_NAME'] ?? 'api_planos'
        ),
        $env['DB_USER'] ?? '',
        $env['DB_PASSWORD'] ?? '',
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


function requestBody(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $body = json_decode(
        $raw,
        true
    );

    return is_array($body)
        ? $body
        : [];
}


function slugify(string $value): string
{
    $value = trim($value);

    if (function_exists('iconv')) {
        $converted = iconv(
            'UTF-8',
            'ASCII//TRANSLIT//IGNORE',
            $value
        );

        if ($converted !== false) {
            $value = $converted;
        }
    }

    $value = strtolower($value);

    $value = preg_replace(
        '/[^a-z0-9]+/',
        '-',
        $value
    ) ?? '';

    return trim($value, '-');
}


function normalizePlan(
    array $data
): array {
    $nome = trim(
        (string)($data['nome'] ?? '')
    );

    if ($nome === '') {
        responseJson([
            'success' => false,
            'message' => 'Informe o nome do plano.'
        ], 422);
    }

    $slug = trim(
        (string)($data['slug'] ?? '')
    );

    if ($slug === '') {
        $slug = slugify($nome);
    }

    if ($slug === '') {
        responseJson([
            'success' => false,
            'message' => 'Slug inválido.'
        ], 422);
    }

    $preco = (float)(
        $data['preco']
        ?? 0
    );

    if ($preco <= 0) {
        responseJson([
            'success' => false,
            'message' => 'O preço deve ser maior que zero.'
        ], 422);
    }

    $recursos =
        $data['recursos']
        ?? [];

    if (is_string($recursos)) {
        $recursos = preg_split(
            '/\r\n|\r|\n/',
            $recursos
        ) ?: [];
    }

    if (!is_array($recursos)) {
        $recursos = [];
    }

    $recursos = array_values(
        array_filter(
            array_map(
                static fn($item) =>
                    trim((string)$item),
                $recursos
            ),
            static fn($item) =>
                $item !== ''
        )
    );

    $mensal = trim(
        (string)(
            $data['mensal']
            ?? ''
        )
    );

    if ($mensal === '') {
        $mensal =
            'R$ ' .
            number_format(
                $preco,
                2,
                ',',
                '.'
            ) .
            '/mês';
    }

    return [
        'nome' => $nome,
        'slug' => $slug,
        'descricao' => trim(
            (string)(
                $data['descricao']
                ?? ''
            )
        ),
        'preco' => $preco,
        'mensal' => $mensal,
        'recursos' => json_encode(
            $recursos,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        ),
        'ativo' =>
            !empty($data['ativo'])
                ? 1
                : 0,
    ];
}


function rollbackIfNeeded(?PDO $pdo): void
{
    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }
}


$pdo = null;

try {
    $pdo = database();

    $method =
        $_SERVER['REQUEST_METHOD']
        ?? 'GET';

    /*
    |--------------------------------------------------------------------------
    | GET
    |--------------------------------------------------------------------------
    */

    if ($method === 'GET') {
        $manage =
            ($_GET['manage'] ?? '')
            === '1';

        if ($manage) {
            requireAdmin();
        }

        $sql =
            $manage
                ? "
                    SELECT *
                    FROM plans
                    ORDER BY preco ASC, id ASC
                  "
                : "
                    SELECT *
                    FROM plans
                    WHERE ativo = 1
                    ORDER BY preco ASC, id ASC
                  ";

        $rows =
            $pdo
                ->query($sql)
                ->fetchAll();

        foreach ($rows as &$row) {
            $row['id'] =
                (int)$row['id'];

            $row['preco'] =
                (float)$row['preco'];

            $row['ativo'] =
                (bool)$row['ativo'];

            $decoded = json_decode(
                (string)(
                    $row['recursos']
                    ?? '[]'
                ),
                true
            );

            $row['recursos'] =
                is_array($decoded)
                    ? $decoded
                    : [];
        }
        unset($row);

        responseJson([
            'success' => true,
            'count'   => count($rows),
            'plans'   => $rows
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | DAQUI PARA BAIXO É ADMIN
    |--------------------------------------------------------------------------
    */

    requireAdmin();

    /*
    |--------------------------------------------------------------------------
    | POST — ADICIONAR
    |--------------------------------------------------------------------------
    */

    if ($method === 'POST') {
        $plan = normalizePlan(
            requestBody()
        );

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "
            INSERT INTO plans
            (
                nome,
                slug,
                descricao,
                preco,
                mensal,
                recursos,
                ativo
            )
            VALUES
            (
                :nome,
                :slug,
                :descricao,
                :preco,
                :mensal,
                :recursos,
                :ativo
            )
            "
        );

        $stmt->execute($plan);

        /*
         * IMPORTANTE:
         * o ID precisa ser salvo logo após o INSERT.
         */
        $id = (int)$pdo->lastInsertId();

        $mp = validateMercadoPagoPlanResponse(
            createMercadoPagoPlan($plan)
        );

        $update = $pdo->prepare(
            "
            UPDATE plans
            SET
                mercadopago_plan_id = :mp_id,
                mercadopago_init_point = :mp_url
            WHERE id = :id
            "
        );

        $update->execute([
            'mp_id' => $mp['id'],
            'mp_url' => $mp['init_point'],
            'id' => $id,
        ]);

        $pdo->commit();

        responseJson([
            'success' => true,
            'message' =>
                'Plano criado e sincronizado com o Mercado Pago.',
            'id' => $id,
            'mercadopago_synced' => true,
            'mercadopago_plan_id' => $mp['id'],
            'mercadopago_init_point' => $mp['init_point'],
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | PUT — EDITAR
    |--------------------------------------------------------------------------
    */

    if ($method === 'PUT') {
        $body = requestBody();

        $id = (int)(
            $body['id']
            ?? 0
        );

        if ($id <= 0) {
            responseJson([
                'success' => false,
                'message' => 'ID inválido.'
            ], 422);
        }

        $plan = normalizePlan($body);

        $find = $pdo->prepare(
            "
            SELECT
                id,
                mercadopago_plan_id,
                mercadopago_init_point
            FROM plans
            WHERE id = ?
            LIMIT 1
            "
        );

        $find->execute([$id]);

        $current = $find->fetch();

        if (!$current) {
            responseJson([
                'success' => false,
                'message' => 'Plano não encontrado.'
            ], 404);
        }

        $pdo->beginTransaction();

        /*
         * Primeiro prepara a alteração local.
         * Se a sincronização com o Mercado Pago falhar,
         * a transação é revertida no catch.
         */
        $localPlan = $plan;
        $localPlan['id'] = $id;

        $stmt = $pdo->prepare(
            "
            UPDATE plans SET
                nome = :nome,
                slug = :slug,
                descricao = :descricao,
                preco = :preco,
                mensal = :mensal,
                recursos = :recursos,
                ativo = :ativo
            WHERE id = :id
            "
        );

        $stmt->execute($localPlan);

        $mpPlanId = trim(
            (string)(
                $current['mercadopago_plan_id']
                ?? ''
            )
        );

        if ($mpPlanId !== '') {
            /*
             * Plano já existe no Mercado Pago:
             * atualiza nome/descrição exibida, preço,
             * recorrência e URL de retorno.
             */
            $mpRaw = updateMercadoPagoPlan(
                $mpPlanId,
                $plan
            );

            $returnedId = trim(
                (string)(
                    $mpRaw['id']
                    ?? $mpPlanId
                )
            );

            $newInitPoint = trim(
                (string)(
                    $mpRaw['init_point']
                    ?? $current['mercadopago_init_point']
                    ?? ''
                )
            );

            if ($returnedId === '') {
                throw new MercadoPagoException(
                    'O Mercado Pago não retornou o ID do plano atualizado.'
                );
            }

            $sync = $pdo->prepare(
                "
                UPDATE plans
                SET
                    mercadopago_plan_id = :mp_id,
                    mercadopago_init_point = :mp_url
                WHERE id = :id
                "
            );

            $sync->execute([
                'mp_id' => $returnedId,
                'mp_url' =>
                    $newInitPoint !== ''
                        ? $newInitPoint
                        : null,
                'id' => $id,
            ]);

            $mp = [
                'id' => $returnedId,
                'init_point' => $newInitPoint,
            ];
        } else {
            /*
             * Plano antigo/local sem vínculo com Mercado Pago:
             * cria automaticamente e grava o vínculo.
             */
            $mp = validateMercadoPagoPlanResponse(
                createMercadoPagoPlan($plan)
            );

            $sync = $pdo->prepare(
                "
                UPDATE plans
                SET
                    mercadopago_plan_id = :mp_id,
                    mercadopago_init_point = :mp_url
                WHERE id = :id
                "
            );

            $sync->execute([
                'mp_id' => $mp['id'],
                'mp_url' => $mp['init_point'],
                'id' => $id,
            ]);
        }

        $pdo->commit();

        responseJson([
            'success' => true,
            'message' =>
                'Plano atualizado e sincronizado com o Mercado Pago.',
            'id' => $id,
            'mercadopago_synced' => true,
            'mercadopago_plan_id' => $mp['id'],
            'mercadopago_init_point' => $mp['init_point'],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | PATCH — ATIVAR / DESATIVAR
    |--------------------------------------------------------------------------
    |
    | O campo "ativo" é controle local do HIOSAKI.
    | Ele define se o plano aparece no site.
    | O endpoint de atualização de preapproval_plan não documenta
    | "status" como campo editável do plano.
    |
    */

    if ($method === 'PATCH') {
        $body = requestBody();

        $id = (int)(
            $body['id']
            ?? 0
        );

        if ($id <= 0) {
            responseJson([
                'success' => false,
                'message' => 'ID inválido.'
            ], 422);
        }

        $ativo =
            !empty($body['ativo'])
                ? 1
                : 0;

        $stmt = $pdo->prepare(
            "
            UPDATE plans
            SET ativo = ?
            WHERE id = ?
            "
        );

        $stmt->execute([
            $ativo,
            $id
        ]);

        if ($stmt->rowCount() === 0) {
            $exists = $pdo->prepare(
                'SELECT id FROM plans WHERE id = ? LIMIT 1'
            );
            $exists->execute([$id]);

            if (!$exists->fetch()) {
                responseJson([
                    'success' => false,
                    'message' => 'Plano não encontrado.'
                ], 404);
            }
        }

        responseJson([
            'success' => true,
            'message' =>
                $ativo
                    ? 'Plano ativado no HIOSAKI.'
                    : 'Plano desativado no HIOSAKI.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | DELETE — EXCLUIR
    |--------------------------------------------------------------------------
    |
    | Remove do HIOSAKI. O plano remoto do Mercado Pago NÃO é removido
    | automaticamente, para evitar afetar assinaturas já associadas.
    |
    */

    if ($method === 'DELETE') {
        $body = requestBody();

        $id = (int)(
            $body['id']
            ?? $_GET['id']
            ?? 0
        );

        if ($id <= 0) {
            responseJson([
                'success' => false,
                'message' => 'ID inválido.'
            ], 422);
        }

        $find = $pdo->prepare(
            "
            SELECT
                id,
                mercadopago_plan_id
            FROM plans
            WHERE id = ?
            LIMIT 1
            "
        );

        $find->execute([$id]);
        $current = $find->fetch();

        if (!$current) {
            responseJson([
                'success' => false,
                'message' => 'Plano não encontrado.'
            ], 404);
        }

        $stmt = $pdo->prepare(
            "
            DELETE FROM plans
            WHERE id = ?
            LIMIT 1
            "
        );

        $stmt->execute([$id]);

        responseJson([
            'success' => true,
            'message' =>
                'Plano excluído do HIOSAKI. O plano do Mercado Pago foi preservado.',
            'mercadopago_plan_id' =>
                $current['mercadopago_plan_id']
                ?? null,
        ]);
    }

    responseJson([
        'success' => false,
        'message' => 'Método não permitido.'
    ], 405);


} catch (MercadoPagoException $e) {
    rollbackIfNeeded($pdo);

    error_log(
        '[API PLANOS MERCADO PAGO] ' .
        'HTTP ' .
        $e->mercadoPagoStatus .
        ' - ' .
        $e->getMessage()
    );

    responseJson([
        'success' => false,
        'message' =>
            'Falha ao sincronizar com o Mercado Pago: ' .
            $e->getMessage()
    ], 502);


} catch (PDOException $e) {
    rollbackIfNeeded($pdo);

    error_log(
        '[API PLANOS PDO] ' .
        $e->getMessage()
    );

    if (
        (string)$e->getCode()
        === '23000'
    ) {
        responseJson([
            'success' => false,
            'message' =>
                'Já existe um plano usando esse slug.'
        ], 409);
    }

    responseJson([
        'success' => false,
        'message' => 'Erro no banco de dados.'
    ], 500);


} catch (Throwable $e) {
    rollbackIfNeeded($pdo);

    error_log(
        '[API PLANOS] ' .
        $e->getMessage()
    );

    responseJson([
        'success' => false,
        'message' => 'Erro interno da API.'
    ], 500);
}
