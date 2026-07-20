<?php

declare(strict_types=1);

$testingEnvironment = [
    'APP_ENV' => 'testing',
    'APP_CONFIG_CACHE' => '/tmp/decor-license-server-testing-config.php',
    'BCRYPT_ROUNDS' => '4',
    'CACHE_STORE' => 'array',
    'DB_CONNECTION' => 'mysql',
    'DB_DATABASE' => 'decor_license_server_testing',
    'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
];

foreach ($testingEnvironment as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

require dirname(__DIR__).'/vendor/autoload.php';
