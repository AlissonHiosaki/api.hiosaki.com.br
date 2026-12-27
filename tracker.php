<?php

/**
 * Hiosaki Monitor - Tracker
 *
 * Cliente simples para incluir nos seus outros sites.
 *
 * Exemplos:
 *
 * hiosaki_page_view('Agendamentos');
 *
 * hiosaki_page_view(
 *     'Agendamentos',
 *     [
 *         'username' => $_SESSION['usuario'] ?? null,
 *         'user_id' => $_SESSION['user_id'] ?? null,
 *     ]
 * );
 *
 * hiosaki_login_attempt('admin', true);
 *
 * hiosaki_action('agendamento_cancelado', [
 *     'username' => $_SESSION['usuario'] ?? null,
 * ]);
 */


/* ============================================================
   CONFIGURAÇÕES
============================================================ */

if (!defined('MONITOR_URL')) {
    define(
        'MONITOR_URL',
        'https://monitor.hiosaki.com.br/api/event.php'
    );
}

if (!defined('MONITOR_TOKEN')) {
    define(
        'MONITOR_TOKEN',
        'TROQUE-ESTE-TOKEN-HIOSAKI-2026'
    );
}

if (!defined('MONITOR_SITE')) {
    define(
        'MONITOR_SITE',
        $_SERVER['HTTP_HOST'] ?? 'site'
    );
}


/* ============================================================
   IP DO VISITANTE
============================================================ */

function hiosaki_client_ip(): string
{
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'REMOTE_ADDR',
    ];

    foreach ($headers as $header) {

        if (empty($_SERVER[$header])) {
            continue;
        }

        $value = trim(
            (string) $_SERVER[$header]
        );

        /*
         * X-Forwarded-For pode conter:
         *
         * 177.10.20.30, 172.70.x.x
         */

        if (
            $header === 'HTTP_X_FORWARDED_FOR'
            && str_contains($value, ',')
        ) {

            $parts = explode(',', $value);

            $value = trim(
                $parts[0]
            );
        }

        if (
            filter_var(
                $value,
                FILTER_VALIDATE_IP
            )
        ) {
            return $value;
        }
    }

    return '';
}


/* ============================================================
   URL ATUAL
============================================================ */

function hiosaki_current_url(): string
{
    $scheme =
        $_SERVER['HTTP_X_FORWARDED_PROTO']
        ?? $_SERVER['REQUEST_SCHEME']
        ?? null;

    if (!$scheme) {

        $https =
            $_SERVER['HTTPS']
            ?? '';

        $scheme =
            (
                $https !== ''
                && strtolower($https) !== 'off'
            )
            ? 'https'
            : 'http';
    }

    /*
     * Cloudflare / proxy pode enviar:
     *
     * https,http
     */

    if (str_contains($scheme, ',')) {

        $parts =
            explode(',', $scheme);

        $scheme =
            trim($parts[0]);
    }

    $host =
        $_SERVER['HTTP_HOST']
        ?? '';

    $uri =
        $_SERVER['REQUEST_URI']
        ?? '/';

    return
        $scheme
        . '://'
        . $host
        . $uri;
}


/* ============================================================
   ENVIAR EVENTO PARA O MONITOR
============================================================ */

function hiosaki_monitor_send(
    array $event
): bool {

    if (!function_exists('curl_init')) {
        return false;
    }

    $payload = array_merge(
        [
            'site_key' =>
                MONITOR_SITE,

            'event_type' =>
                'page_view',

            'page_url' =>
                hiosaki_current_url(),

            'referrer' =>
                $_SERVER['HTTP_REFERER']
                ?? null,

            'http_method' =>
                $_SERVER['REQUEST_METHOD']
                ?? null,

            'user_agent' =>
                $_SERVER['HTTP_USER_AGENT']
                ?? '',

            'ip_address' =>
                hiosaki_client_ip(),
        ],
        $event
    );


    $json = json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );


    if ($json === false) {
        return false;
    }


    $ch =
        curl_init(
            MONITOR_URL
        );


    curl_setopt_array(
        $ch,
        [
            CURLOPT_POST =>
                true,

            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_CONNECTTIMEOUT =>
                1,

            CURLOPT_TIMEOUT =>
                2,

            CURLOPT_HTTPHEADER =>
                [
                    'Content-Type: application/json',

                    'Accept: application/json',

                    'User-Agent: Hiosaki-Monitor-Tracker/1.0',

                    'X-Hiosaki-Token: '
                    . MONITOR_TOKEN,
                ],

            CURLOPT_POSTFIELDS =>
                $json,

            CURLOPT_SSL_VERIFYPEER =>
                true,

            CURLOPT_SSL_VERIFYHOST =>
                2,
        ]
    );


    curl_exec($ch);


    $curlError =
        curl_errno($ch);


    $httpCode =
        (int) curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );


    curl_close($ch);


    return
        $curlError === 0
        && $httpCode >= 200
        && $httpCode < 400;
}


/* ============================================================
   ACESSO À PÁGINA
============================================================ */

/**
 * Exemplos:
 *
 * hiosaki_page_view();
 *
 * hiosaki_page_view('Página Inicial');
 *
 * hiosaki_page_view(
 *     'Agendamentos',
 *     [
 *         'username' => 'admin'
 *     ]
 * );
 *
 * Compatibilidade:
 *
 * hiosaki_page_view([
 *     'username' => 'admin'
 * ]);
 */

function hiosaki_page_view(
    string|array|null $title = null,
    array $extra = []
): bool {

    /*
     * Mantém compatibilidade com:
     *
     * hiosaki_page_view([
     *     ...
     * ]);
     */

    if (is_array($title)) {

        $extra = $title;

        $title = null;
    }


    $data = [
        'event_type' =>
            'page_view',
    ];


    if (
        $title !== null
        && trim($title) !== ''
    ) {

        $title =
            trim($title);


        $data['event_name'] =
            $title;


        $data['page_title'] =
            $title;
    }


    return hiosaki_monitor_send(
        array_merge(
            $data,
            $extra
        )
    );
}


/* ============================================================
   TENTATIVA DE LOGIN
============================================================ */

function hiosaki_login_attempt(
    string $username,
    bool $success,
    array $extra = []
): bool {

    return hiosaki_monitor_send(
        array_merge(
            [
                'event_type' =>
                    'login',

                'event_name' =>
                    'login_attempt',

                'username' =>
                    $username,

                'success' =>
                    $success,
            ],
            $extra
        )
    );
}


/* ============================================================
   AÇÃO DO USUÁRIO
============================================================ */

function hiosaki_action(
    string $name,
    array $extra = []
): bool {

    return hiosaki_monitor_send(
        array_merge(
            [
                'event_type' =>
                    'action',

                'event_name' =>
                    $name,
            ],
            $extra
        )
    );
}