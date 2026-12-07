<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$checkout = $argv[1] ?? '';
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'local' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_URL')
    || !is_string($db) || !str_starts_with($db, '/') || !is_file($db)
    || !preg_match('/^tabo-load-[a-z-]+[.]sqlite$/D', basename($db))
    || !is_file($checkout.'/backend/bootstrap/app.php')) {
    fwrite(STDERR, "Use a local checkout and isolated synthetic SQLite fixture.\n");
    exit(1);
}

chdir($checkout.'/backend');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $db
    || config('database.connections.sqlite.url')) {
    fwrite(STDERR, "Application database does not match the fixture.\n");
    exit(1);
}
$request = Request::create('http://127.0.0.1/api/v1/catalog', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
if ($response->getStatusCode() !== 200) {
    fwrite(STDERR, "Catalog did not return 200.\n");
    exit(1);
}
echo json_encode([
    'bytes' => strlen($response->getContent()),
    'php_peak_allocated_bytes' => memory_get_peak_usage(true),
], JSON_THROW_ON_ERROR)."\n";
