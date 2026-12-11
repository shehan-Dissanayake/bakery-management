# MySQL inventory concurrency suite

The normal `php artisan test` suite remains SQLite-based. The concurrency suite is separate and runs only with:

```powershell
php tests\MySql\prepare-database.php
$env:DB_DATABASE = 'bakery_inventory_concurrency_test'
vendor\bin\phpunit -c phpunit.mysql.xml
```

The preparation script creates or reinitializes only `bakery_inventory_concurrency_test` from `database/bakery-baseline.sql`. It refuses to proceed if that name matches the configured default application database, and the test suite independently refuses `bakery_app_dev`, `bakery_dev`, the default application database, or any database other than the fixed test database. Do not point the suite at a database containing data you need.

Each scenario starts independent PHP worker processes and holds the contested row in a parent transaction. An independent connection confirms that row is locked. Workers synchronize immediately before their relevant `SELECT ... FOR UPDATE` queries; the suite releases them together and verifies that both locking queries remain outstanding while the blocker is held. This uses per-worker execution markers rather than requiring the MySQL `PROCESS` privilege to inspect `INNODB_TRX`. The worker requests call the same Laravel controller actions as the owner UI and POS import.

The suite creates the dine-in tables from the corresponding Laravel migration after confirming that the active connection is the isolated test database. It races two outlet-staff requests to seat separate waiting parties at one table.

The procurement scenarios install the allocation migration on the same guarded database and race supplier-plan confirmation, receiving, production start, reassignment, cancellation, customer confirmation, and unrelated POS sales.
