<?php

require __DIR__ . '/../vendor/autoload.php';

// Laravel RefreshDatabase retains this process-local PDO connection between
// tests. This avoids slow filesystem syncs without using the local site DB.
$database = ':memory:';

foreach ([
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $database,
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'DEBUGBAR_ENABLED' => 'false',
] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
