<?php

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = Illuminate\Support\Facades\DB::connection('mysql');
$settings = $connection->getConfig();
$database = 'pertiwi_test_'.bin2hex(random_bytes(6));
$created = false;
$exitCode = 1;
try {
    $connection->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    echo "Running full suite against an isolated MySQL test database.\n";
    $environment = array_merge(getenv(), [
        'APP_ENV' => 'testing',
        'APP_CONFIG_CACHE' => '/tmp/'.$database.'-config.php',
        'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => $database,
        'DB_HOST' => (string) $settings['host'],
        'DB_PORT' => (string) $settings['port'],
        'DB_USERNAME' => (string) $settings['username'],
        'DB_PASSWORD' => (string) $settings['password'],
        'DB_SOCKET' => (string) ($settings['unix_socket'] ?? ''),
        'DB_URL' => '',
    ]);
    $process = proc_open([PHP_BINARY, 'artisan', 'test'], [0 => ['file', '/dev/null', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $root, $environment);
    if (! is_resource($process)) {
        throw new RuntimeException('Could not start MySQL test runner.');
    }
    $exitCode = proc_close($process);
} finally {
    if ($created) {
        $connection->statement("DROP DATABASE `{$database}`");
        echo "Isolated MySQL test database removed. Operational database was not migrated or cleared.\n";
    }
}
exit($exitCode);
