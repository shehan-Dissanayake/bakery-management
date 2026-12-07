<?php

use Illuminate\Contracts\Console\Kernel;

$webRoot = dirname(__DIR__, 2);

require $webRoot.'/vendor/autoload.php';

$application = require $webRoot.'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

$testDatabase = 'bakery_inventory_concurrency_test';
$defaultDatabase = (string) config('database.connections.mysql.database');
$dotenvDatabase = readDotenvValue($webRoot.'/.env', 'DB_DATABASE')
    ?? readDotenvValue($webRoot.'/.env.example', 'DB_DATABASE');
$forbiddenDatabases = ['bakery_app_dev', 'bakery_dev'];

foreach ([$defaultDatabase, $dotenvDatabase] as $applicationDatabase) {
    if (
        $applicationDatabase !== null
        && strcasecmp($testDatabase, $applicationDatabase) === 0
    ) {
        fwrite(STDERR, "Refusing to initialize the MySQL concurrency test schema: unsafe database configuration.\n");
        exit(1);
    }
}

if (in_array(strtolower($testDatabase), $forbiddenDatabases, true)) {
    fwrite(STDERR, "Refusing to use a protected application database for MySQL concurrency tests.\n");
    exit(1);
}

if (config('database.connections.mysql.url')) {
    fwrite(STDERR, "Unset DB_URL before preparing the isolated MySQL concurrency database.\n");
    exit(1);
}

$baselinePath = $webRoot.'/database/bakery-baseline.sql';
$baseline = file_get_contents($baselinePath);

if (
    $baseline === false
    || preg_match('/^\s*(?:USE|CREATE\s+DATABASE|DROP\s+DATABASE)\b/im', $baseline) === 1
) {
    fwrite(STDERR, "The baseline is missing or contains a database-switching statement; refusing to import it.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_OFF);
$connection = @new mysqli(
    (string) config('database.connections.mysql.host'),
    (string) config('database.connections.mysql.username'),
    (string) config('database.connections.mysql.password'),
    '',
    (int) config('database.connections.mysql.port'),
);

if ($connection->connect_errno !== 0) {
    fwrite(STDERR, "Could not connect to MySQL using the configured application server settings.\n");
    exit(1);
}

$connection->set_charset('utf8mb4');

$databaseResult = $connection->query("SHOW DATABASES LIKE '{$testDatabase}'");
if (! $databaseResult) {
    fwrite(STDERR, "Could not check for the isolated MySQL concurrency test database.\n");
    exit(1);
}
$databaseExists = $databaseResult->num_rows > 0;
$databaseResult->free();

if (
    ! $databaseExists
    && ! $connection->query(
        "CREATE DATABASE `{$testDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci",
    )
) {
    fwrite(STDERR, "The configured MySQL account cannot create the isolated test database; create it in Workbench and rerun this script.\n");
    exit(1);
}

if (! $connection->select_db($testDatabase)) {
    fwrite(STDERR, "Could not select the isolated MySQL concurrency test database.\n");
    exit(1);
}

$selectedDatabase = $connection->query('SELECT DATABASE()')->fetch_row()[0] ?? null;

if ($selectedDatabase !== $testDatabase) {
    fwrite(STDERR, "The selected MySQL database did not match the isolated test database.\n");
    exit(1);
}

if (! $connection->multi_query($baseline)) {
    fwrite(STDERR, "Could not initialize the isolated MySQL database from bakery-baseline.sql.\n");
    exit(1);
}

do {
    $result = $connection->store_result();

    if ($result instanceof mysqli_result) {
        $result->free();
    }

    if ($connection->errno !== 0) {
        fwrite(STDERR, "An error occurred while importing bakery-baseline.sql into the isolated database.\n");
        exit(1);
    }
} while ($connection->more_results() && $connection->next_result());

$requiredTables = [
    'customer_orders',
    'customer_order_lines',
    'outlets',
    'pos_item_mappings',
    'pos_sale_imports',
    'pos_sale_lines',
    'pos_sales',
    'products',
    'product_variants',
    'purchase_lines',
    'purchases',
    'stock_batches',
    'stock_movements',
    'stock_reservations',
    'supplier_offers',
    'suppliers',
    'users',
];
$tableResult = $connection->query(
    'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()',
);
$engines = [];

while ($table = $tableResult->fetch_assoc()) {
    $engines[$table['TABLE_NAME']] = $table['ENGINE'];
}

foreach ($requiredTables as $tableName) {
    if (($engines[$tableName] ?? null) !== 'InnoDB') {
        fwrite(STDERR, "The baseline is missing a required InnoDB table: {$tableName}.\n");
        exit(1);
    }
}

$connection->close();
fwrite(STDOUT, "Initialized {$testDatabase} from bakery-baseline.sql (InnoDB verified).\n");

function readDotenvValue(string $path, string $name): ?string
{
    if (! is_file($path)) {
        return null;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^\s*'.preg_quote($name, '/').'\s*=\s*(.*?)\s*$/', $line, $matches) === 1) {
            $value = trim($matches[1], " \t\n\r\0\x0B\"'");

            return $value === '' ? null : $value;
        }
    }

    return null;
}
