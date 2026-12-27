<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/login/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse([
        'success' => false,
        'message' => 'Método não permitido.'
    ], 405);
}

function pcLoadEnv(string $file): array
{
    if (!is_readable($file)) {
        throw new RuntimeException('Arquivo de configuração não encontrado.');
    }

    $env = [];
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    if ($lines === false) {
        throw new RuntimeException('Não foi possível ler a configuração.');
    }

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
        $key = trim($key);

        if ($key === '') {
            continue;
        }

        $env[$key] = trim(trim($value), "\"'");
    }

    return $env;
}

function pcPlansDb(): PDO
{
    $env = pcLoadEnv('/home/alisson/web/api.hiosaki.com.br/private/.hiosaki-plans.env');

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
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function pcDecodeResources(mixed $value): array
{
    if (is_array($value)) {
        return array_values(array_map('strval', $value));
    }

    $decoded = json_decode((string)$value, true);

    if (!is_array($decoded)) {
        return [];
    }

    return array_values(array_map('strval', $decoded));
}

function pcPublicPlan(array $row): array
{
    return [
        'id' => (int)($row['id'] ?? 0),
        'nome' => (string)($row['nome'] ?? ''),
        'slug' => (string)($row['slug'] ?? ''),
        'descricao' => (string)($row['descricao'] ?? ''),
        'preco' => (float)($row['preco'] ?? 0),
        'mensal' => (string)($row['mensal'] ?? ''),
        'recursos' => pcDecodeResources($row['recursos'] ?? '[]'),
        'mercadopago_plan_id' => (string)($row['mercadopago_plan_id'] ?? ''),
        'mercadopago_init_point' => (string)($row['mercadopago_init_point'] ?? ''),
    ];
}

function pcMpGet(string $endpoint, string $token): array
{
    $ch = curl_init('https://api.mercadopago.com' . $endpoint);

    if ($ch === false) {
        return [
            'ok' => false,
            'status' => 0,
            'data' => null,
            'error' => 'Não foi possível iniciar a conexão.'
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
            'User-Agent: SRV-HIOSAKI-PlanClient/1.0',
        ],
    ]);

    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_errno($ch) ? curl_error($ch) : '';
    curl_close($ch);

    if ($raw === false || $curlError !== '') {
        return [
            'ok' => false,
            'status' => $status,
            'data' => null,
            'error' => $curlError !== '' ? $curlError : 'Falha de comunicação.'
        ];
    }

    $data = json_decode((string)$raw, true);

    if ($status < 200 || $status >= 300 || !is_array($data)) {
        return [
            'ok' => false,
            'status' => $status,
            'data' => is_array($data) ? $data : null,
            'error' => is_array($data)
                ? (string)($data['message'] ?? $data['error'] ?? ('HTTP ' . $status))
                : ('HTTP ' . $status)
        ];
    }

    return [
        'ok' => true,
        'status' => $status,
        'data' => $data,
        'error' => ''
    ];
}

function pcStatusLabel(string $status): string
{
    return match (strtolower($status)) {
        'authorized' => 'Ativa',
        'paused' => 'Pausada',
        'pending' => 'Pendente',
        'canceled' => 'Cancelada',
        'local' => 'Ativo no HPanel',
        default => $status !== '' ? ucfirst($status) : 'Desconhecido',
    };
}

function pcTimestamp(array $subscription): int
{
    foreach (['last_modified', 'date_created', 'next_payment_date'] as $key) {
        $value = trim((string)($subscription[$key] ?? ''));

        if ($value === '') {
            continue;
        }

        $time = strtotime($value);
        if ($time !== false) {
            return $time;
        }
    }

    return 0;
}

try {
    // Identidade vem exclusivamente do Bearer token da API Login.
    $user = usuarioPorToken();

    $userId = (int)($user['id'] ?? 0);
    $email = strtolower(trim((string)($user['email'] ?? '')));
    $nivel = (int)($user['nivel'] ?? 0);

    if ($userId <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'Usuário inválido.'
        ], 401);
    }

    $pdo = pcPlansDb();
    $rows = $pdo->query(
        'SELECT * FROM plans WHERE ativo = 1 ORDER BY preco ASC, id ASC'
    )->fetchAll();

    $plans = [];
    $plansByMpId = [];
    $plansBySlug = [];

    foreach ($rows as $row) {
        $plan = pcPublicPlan($row);
        $plans[] = $plan;

        if ($plan['mercadopago_plan_id'] !== '') {
            $plansByMpId[$plan['mercadopago_plan_id']] = $plan;
        }

        if ($plan['slug'] !== '') {
            $plansBySlug[$plan['slug']] = $plan;
        }
    }

    $source = 'none';
    $warning = '';
    $subscription = null;
    $currentPlan = null;
    $history = [];

    // Administrador não precisa de uma assinatura para possuir acesso total.
    if ($nivel === 99) {
        $source = 'admin';
    } else {
        $mpEnv = [];

        try {
            $mpEnv = pcLoadEnv('/home/alisson/web/api.hiosaki.com.br/private/.hiosaki-mercadopago.env');
        } catch (Throwable $e) {
            $warning = 'Mercado Pago indisponível para consulta no momento.';
            error_log('[PLANO CLIENTE] ' . $e->getMessage());
        }

        $mpToken = trim((string)($mpEnv['MP_ACCESS_TOKEN'] ?? ''));

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && $mpToken !== '') {
            $query = http_build_query([
                'payer_email' => $email,
                'limit' => 100,
                'offset' => 0,
            ]);

            $mp = pcMpGet('/preapproval/search?' . $query, $mpToken);

            if (!empty($mp['ok'])) {
                $results = $mp['data']['results'] ?? [];
                $matched = [];

                if (is_array($results)) {
                    foreach ($results as $item) {
                        if (!is_array($item)) {
                            continue;
                        }

                        $mpPlanId = trim((string)($item['preapproval_plan_id'] ?? ''));
                        $matchedPlan = $plansByMpId[$mpPlanId] ?? null;

                        if (!is_array($matchedPlan)) {
                            continue;
                        }

                        $status = strtolower(trim((string)($item['status'] ?? '')));

                        $history[] = [
                            'id' => (string)($item['id'] ?? ''),
                            'status' => $status,
                            'status_label' => pcStatusLabel($status),
                            'plan_id' => (int)$matchedPlan['id'],
                            'plan_slug' => (string)$matchedPlan['slug'],
                            'plan_nome' => (string)$matchedPlan['nome'],
                            'valor' => (float)(
                                $item['auto_recurring']['transaction_amount']
                                ?? $matchedPlan['preco']
                                ?? 0
                            ),
                            'date_created' => (string)($item['date_created'] ?? ''),
                            'last_modified' => (string)($item['last_modified'] ?? ''),
                            'next_payment_date' => (string)(
                                $item['next_payment_date']
                                ?? $item['auto_recurring']['next_payment_date']
                                ?? ''
                            ),
                        ];

                        if (in_array($status, ['authorized', 'paused', 'pending'], true)) {
                            $matched[] = [
                                'item' => $item,
                                'plan' => $matchedPlan,
                                'rank' => match ($status) {
                                    'authorized' => 0,
                                    'paused' => 1,
                                    default => 2,
                                },
                                'time' => pcTimestamp($item),
                            ];
                        }
                    }
                }

                usort($history, static function (array $a, array $b): int {
                    $ta = strtotime((string)($a['last_modified'] ?: $a['date_created'])) ?: 0;
                    $tb = strtotime((string)($b['last_modified'] ?: $b['date_created'])) ?: 0;
                    return $tb <=> $ta;
                });
                $history = array_slice($history, 0, 6);

                if ($matched !== []) {
                    usort($matched, static function (array $a, array $b): int {
                        $rank = $a['rank'] <=> $b['rank'];
                        return $rank !== 0 ? $rank : ($b['time'] <=> $a['time']);
                    });

                    $selected = $matched[0];
                    $item = $selected['item'];
                    $currentPlan = $selected['plan'];
                    $status = strtolower(trim((string)($item['status'] ?? '')));

                    $subscription = [
                        'id' => (string)($item['id'] ?? ''),
                        'status' => $status,
                        'status_label' => pcStatusLabel($status),
                        'plan_id' => (int)$currentPlan['id'],
                        'plan_slug' => (string)$currentPlan['slug'],
                        'plan_nome' => (string)$currentPlan['nome'],
                        'valor' => (float)(
                            $item['auto_recurring']['transaction_amount']
                            ?? $currentPlan['preco']
                            ?? 0
                        ),
                        'payment_method_id' => (string)($item['payment_method_id'] ?? ''),
                        'next_payment_date' => (string)(
                            $item['next_payment_date']
                            ?? $item['auto_recurring']['next_payment_date']
                            ?? ''
                        ),
                        'date_created' => (string)($item['date_created'] ?? ''),
                        'last_modified' => (string)($item['last_modified'] ?? ''),
                        'external_reference' => (string)($item['external_reference'] ?? ''),
                    ];

                    $source = 'mercadopago';
                }
            } else {
                $warning = 'Não foi possível consultar sua assinatura no Mercado Pago agora.';
                error_log(
                    '[PLANO CLIENTE] Mercado Pago HTTP=' . (int)($mp['status'] ?? 0) .
                    ' ERROR=' . (string)($mp['error'] ?? '')
                );
            }
        } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $warning = 'A conta ainda não possui um e-mail válido para consultar a assinatura.';
        }

        // Fallback local: mantém a tela útil mesmo se o Mercado Pago estiver indisponível.
        if ($currentPlan === null) {
            $fallbackSlug = match ($nivel) {
                2 => 'basico',
                3 => 'profissional',
                4 => 'premium',
                default => '',
            };

            if ($fallbackSlug !== '' && isset($plansBySlug[$fallbackSlug])) {
                $currentPlan = $plansBySlug[$fallbackSlug];
                $source = 'nivel';

                $subscription = [
                    'id' => '',
                    'status' => 'local',
                    'status_label' => pcStatusLabel('local'),
                    'plan_id' => (int)$currentPlan['id'],
                    'plan_slug' => (string)$currentPlan['slug'],
                    'plan_nome' => (string)$currentPlan['nome'],
                    'valor' => (float)$currentPlan['preco'],
                    'payment_method_id' => '',
                    'next_payment_date' => '',
                    'date_created' => '',
                    'last_modified' => '',
                    'external_reference' => '',
                ];
            }
        }
    }

    $upgrades = [];
    $downgrades = [];

    if ($source !== 'admin') {
        if ($currentPlan === null) {
            $upgrades = $plans;
        } else {
            $currentPrice = (float)$currentPlan['preco'];

            foreach ($plans as $plan) {
                if ((int)$plan['id'] === (int)$currentPlan['id']) {
                    continue;
                }

                if ((float)$plan['preco'] > $currentPrice) {
                    $upgrades[] = $plan;
                } elseif ((float)$plan['preco'] < $currentPrice) {
                    $downgrades[] = $plan;
                }
            }
        }
    }

    jsonResponse([
        'success' => true,
        'source' => $source,
        'warning' => $warning,
        'user' => [
            'id' => $userId,
            'nome' => (string)($user['nome'] ?? ''),
            'login' => (string)($user['login'] ?? ''),
            'email' => $email,
            'nivel' => $nivel,
        ],
        'assinatura' => $subscription,
        'plano_atual' => $currentPlan,
        'plans' => $plans,
        'upgrades' => $upgrades,
        'downgrades' => $downgrades,
        'historico' => $history,
    ]);

} catch (PDOException $e) {
    error_log('[PLANO CLIENTE PDO] ' . $e->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Não foi possível consultar os planos.'
    ], 500);

} catch (Throwable $e) {
    error_log('[PLANO CLIENTE] ' . $e->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Não foi possível carregar seu plano.'
    ], 500);
}
