<?php

declare(strict_types=1);

use App\Core\Env;

return [
    'nome'      => 'SGMC — Gestão de Microcrédito',
    'env'       => (string) Env::get('APP_ENV', 'production'),
    'debug'     => (bool) Env::get('APP_DEBUG', false),
    'url'       => rtrim((string) Env::get('APP_URL', ''), '/'),
    'timezone'  => (string) Env::get('APP_TIMEZONE', 'Africa/Maputo'),
    'moeda_padrao' => 'MZN',

    'db' => [
        'host' => (string) Env::get('DB_HOST', 'localhost'),
        'port' => (int) Env::get('DB_PORT', 3306),
        'name' => (string) Env::get('DB_NAME', ''),
        'user' => (string) Env::get('DB_USER', ''),
        'pass' => (string) Env::get('DB_PASS', ''),
    ],

    'session' => [
        'name'           => 'SGMCSESS',
        'path'           => BASE_PATH . '/storage/sessions',
        'idle_minutes'   => (int) Env::get('SESSION_IDLE_MINUTES', 120),
        'absolute_hours' => 12,
    ],

    'login' => [
        'max_tentativas'  => 5,
        'janela_minutos'  => 15,
    ],

    // Token para chamar /cron/diario por HTTP (alternativa ao cron por linha de comandos). Vazio = desativado.
    'cron_token' => (string) Env::get('CRON_TOKEN', ''),

    'mail' => [
        'driver'       => (string) Env::get('MAIL_DRIVER', 'mail'), // mail | smtp
        'host'         => (string) Env::get('MAIL_HOST', ''),
        'port'         => (int) Env::get('MAIL_PORT', 587),
        'user'         => (string) Env::get('MAIL_USER', ''),
        'pass'         => (string) Env::get('MAIL_PASS', ''),
        'encryption'   => (string) Env::get('MAIL_ENCRYPTION', 'tls'), // tls | ssl | (vazio)
        'from_address' => (string) Env::get('MAIL_FROM', ''),
        'from_name'    => (string) Env::get('MAIL_FROM_NAME', 'Microcrédito'),
    ],
];
