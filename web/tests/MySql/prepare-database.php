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

if (! $connection->query('DROP TABLE IF EXISTS supplier_offer_prices, supplier_allocations, stock_adjustments')) {
    fwrite(STDERR, "Could not reset supplier allocations and stock adjustment history in the isolated MySQL test database.\n");
    exit(1);
}

if (! resetCustomerProfileSchema($connection)) {
    fwrite(STDERR, "Could not reset customer profile changes in the isolated MySQL test database.\n");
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

    function resetCustomerProfileSchema(mysqli $connection): bool
    {
        foreach ([
            ['customer_orders', 'fk_customer_orders_customer_profile', 'ix_customer_orders_customer_profile'],
            ['dine_in_bookings', 'fk_dine_in_bookings_customer_profile', 'ix_dine_in_bookings_customer_profile'],
        ] as [$table, $foreignKey, $index]) {
            $columnResult = $connection->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND COLUMN_NAME = 'customer_profile_id'",
            );

            if (! $columnResult || (int) $columnResult->fetch_row()[0] === 0) {
                continue;
            }

            $foreignKeyResult = $connection->query(
                "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND CONSTRAINT_NAME = '{$foreignKey}'",
            );
            if (! $foreignKeyResult) {
                return false;
            }

            if (
                (int) $foreignKeyResult->fetch_row()[0] > 0
                && ! $connection->query("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$foreignKey}`")
            ) {
                return false;
            }

            $indexResult = $connection->query(
                "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND INDEX_NAME = '{$index}'",
            );
            if (! $indexResult) {
                return false;
            }

            if (
                (int) $indexResult->fetch_row()[0] > 0
                && ! $connection->query("ALTER TABLE `{$table}` DROP INDEX `{$index}`")
            ) {
                return false;
            }

            if (! $connection->query("ALTER TABLE `{$table}` DROP COLUMN `customer_profile_id`")) {
                return false;
            }
        }

        $profileTableResult = $connection->query(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_profiles'",
        );
        if (! $profileTableResult) {
            return false;
        }

        if (
            (int) $profileTableResult->fetch_row()[0] > 0
            && ! $connection->query('DROP TABLE `customer_profiles`')
        ) {
            return false;
        }

        $roleResult = $connection->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'",
        );
        if (! $roleResult) {
            return false;
        }

        $role = $roleResult->fetch_row()[0] ?? '';

        if (str_contains(strtolower((string) $role), "'customer'")) {
            $constraintResult = $connection->query(
                "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND CONSTRAINT_NAME = 'chk_user_assignment_v2' AND CONSTRAINT_TYPE = 'CHECK'",
            );
            if (! $constraintResult) {
                return false;
            }

            if (
                (int) $constraintResult->fetch_row()[0] > 0
                && ! $connection->query('ALTER TABLE `users` DROP CHECK `chk_user_assignment_v2`')
            ) {
                return false;
            }

            if (
                ! $connection->query(
                    "ALTER TABLE `users` MODIFY `role` ENUM('SUPPLIER','PURCHASING_STAFF','OUTLET_STAFF','BUSINESS_OWNER') NOT NULL",
                )
                || ! $connection->query(
                    'ALTER TABLE `users` ADD CONSTRAINT `chk_user_assignment_v2` CHECK ('.
                    "(`role` = 'SUPPLIER' AND `supplier_id` IS NOT NULL AND `outlet_id` IS NULL) OR ".
                    "(`role` = 'OUTLET_STAFF' AND `outlet_id` IS NOT NULL AND `supplier_id` IS NULL) OR ".
                    "(`role` IN ('PURCHASING_STAFF','BUSINESS_OWNER') AND `supplier_id` IS NULL AND `outlet_id` IS NULL))",
                )
            ) {
                return false;
            }
        }

        return true;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^\s*'.preg_quote($name, '/').'\s*=\s*(.*?)\s*$/', $line, $matches) === 1) {
            $value = trim($matches[1], " \t\n\r\0\x0B\"'");

            return $value === '' ? null : $value;
        }
    }

    return null;
}
