<?php

use App\Http\Controllers\DineInBookingController;
use App\Http\Controllers\OwnerPosSaleImportController;
use App\Http\Controllers\OwnerSessionController;
use App\Http\Controllers\StockAdjustmentController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

$webRoot = dirname(__DIR__, 2);

require $webRoot.'/vendor/autoload.php';

$application = require $webRoot.'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

$directory = (string) getenv('MYSQL_INVENTORY_BARRIER_DIRECTORY');
$name = (string) getenv('MYSQL_INVENTORY_WORKER_NAME');
$resultPath = $directory.DIRECTORY_SEPARATOR.$name.'.result';

try {
    $testDatabase = (string) getenv('MYSQL_INVENTORY_TEST_DATABASE');
    $defaultApplicationDatabase = (string) getenv('MYSQL_INVENTORY_DEFAULT_APPLICATION_DATABASE');
    $database = (string) DB::selectOne('SELECT DATABASE() AS database_name')->database_name;

    if (
        DB::connection()->getDriverName() !== 'mysql'
        || $testDatabase !== 'bakery_inventory_concurrency_test'
        || $database !== $testDatabase
        || $defaultApplicationDatabase === ''
        || strcasecmp($database, $defaultApplicationDatabase) === 0
        || in_array(strtolower($database), ['bakery_app_dev', 'bakery_dev'], true)
        || ! app()->environment('testing')
    ) {
        throw new RuntimeException('Concurrency worker refused an unsafe database or runtime configuration.');
    }

    $actor = User::query()->findOrFail((int) getenv('MYSQL_INVENTORY_WORKER_USER_ID'));
    if (
        ! $actor->is_active
        || ! in_array($actor->role, ['BUSINESS_OWNER', 'OUTLET_STAFF', 'SUPPLIER'], true)
        || (
            $actor->role === 'OUTLET_STAFF'
            && (
                $actor->outlet_id === null
                || ! DB::table('outlets')
                    ->where('outlet_id', $actor->outlet_id)
                    ->where('is_active', true)
                    ->exists()
            )
        )
    ) {
        throw new RuntimeException('Concurrency worker requires an active owner or assigned outlet staff fixture.');
    }

    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;
    file_put_contents(
        $directory.DIRECTORY_SEPARATOR.$name.'.ready',
        json_encode([
            'connection_id' => $connectionId,
            'process_id' => getmypid(),
        ], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );

    $deadline = microtime(true) + 60;
    while (! is_file($directory.DIRECTORY_SEPARATOR.'start')) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Concurrency worker timed out waiting for the start barrier.');
        }

        usleep(10000);
    }

    $input = json_decode((string) getenv('MYSQL_INVENTORY_WORKER_INPUT'), true, 512, JSON_THROW_ON_ERROR);
    $request = Request::create('/', 'POST', $input);
    $request->setUserResolver(static fn () => $actor);
    $action = (string) getenv('MYSQL_INVENTORY_WORKER_ACTION');
    $connectionIdBeforeAction = (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;
    file_put_contents(
        $directory.DIRECTORY_SEPARATOR.$name.'.started',
        json_encode([
            'action' => $action,
            'connection_id' => $connectionIdBeforeAction,
            'process_id' => getmypid(),
        ], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );
    $contentionTables = json_decode(
        (string) getenv('MYSQL_INVENTORY_CONTENTION_TABLES'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
    $matchingLockTable = static function (string $sql) use ($contentionTables): ?string {
        if (preg_match('/\bFOR\s+UPDATE\b/i', $sql) !== 1) {
            return null;
        }

        foreach ($contentionTables as $table) {
            $tablePattern = '/\b(?:FROM|JOIN)\s+[`"]?'.preg_quote($table, '/').'[`"]?(?:\s|$)/i';
            if (preg_match($tablePattern, $sql) === 1) {
                return $table;
            }
        }

        return null;
    };
    $lockQueriesStarted = 0;
    $lockQueriesCompleted = 0;
    DB::connection()->beforeExecuting(function (string $sql) use (
        &$lockQueriesStarted,
        $connectionIdBeforeAction,
        $directory,
        $matchingLockTable,
        $name,
    ): void {
        $table = $matchingLockTable($sql);
        if ($table === null) {
            return;
        }

        $sequence = ++$lockQueriesStarted;
        file_put_contents(
            $directory.DIRECTORY_SEPARATOR.$name.'.lock-query-'.$sequence.'.started',
            json_encode([
                'table' => $table,
                'connection_id' => $connectionIdBeforeAction,
                'started_at' => microtime(true),
            ], JSON_THROW_ON_ERROR),
            LOCK_EX,
        );

        if ($sequence === 1) {
            $deadline = microtime(true) + 60;
            while (! is_file($directory.DIRECTORY_SEPARATOR.'release-lock-queries')) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Timed out waiting at the competing lock-query barrier.');
                }

                usleep(10000);
            }
        }
    });
    DB::listen(static function (QueryExecuted $query) use (
        &$lockQueriesCompleted,
        $connectionIdBeforeAction,
        $directory,
        $matchingLockTable,
        $name,
    ): void {
        $table = $matchingLockTable($query->sql);
        if ($table === null) {
            return;
        }

        $sequence = ++$lockQueriesCompleted;
        file_put_contents(
            $directory.DIRECTORY_SEPARATOR.$name.'.lock-query-'.$sequence.'.completed',
            json_encode([
                'table' => $table,
                'connection_id' => $connectionIdBeforeAction,
                'completed_at' => microtime(true),
            ], JSON_THROW_ON_ERROR),
            LOCK_EX,
        );
    });

    $sessionController = $application->make(OwnerSessionController::class);

    switch ($action) {
        case 'supplier-price':
            $application->make(\App\Http\Controllers\SupplierOfferController::class)->store($request);
            break;
        case 'allocation-confirm':
        case 'allocation-receive':
        case 'allocation-start':
        case 'allocation-replace':
            $controller = $application->make(\App\Http\Controllers\SupplierAllocationController::class);
            $reference = (string) getenv('MYSQL_INVENTORY_WORKER_REFERENCE');
            match ($action) {
                'allocation-confirm' => $controller->confirm($request, $reference),
                'allocation-receive' => $controller->receive($request, $reference, (int) $input['allocation_id'], $application->make(\App\Services\PurchaseReceiving::class)),
                'allocation-start' => $controller->start($request, (int) $input['allocation_id']),
                'allocation-replace' => $controller->replace($request, $reference, (int) $input['allocation_id']),
            };
            break;
        case 'cancel':
            $sessionController->cancelOrder($request, (string) getenv('MYSQL_INVENTORY_WORKER_REFERENCE'));
            break;
        case 'confirm':
            $sessionController->confirmOrder($request, (string) getenv('MYSQL_INVENTORY_WORKER_REFERENCE'));
            break;
        case 'adjust':
            $application->make(StockAdjustmentController::class)->store($request, (int) $input['batch_id']);
            break;
        case 'receive':
            $sessionController->receiveReplenishmentStock(
                $request,
                (int) getenv('MYSQL_INVENTORY_WORKER_PURCHASE_LINE_ID'),
            );
            break;
        case 'fulfill':
            $sessionController->fulfillOrder($request, (string) getenv('MYSQL_INVENTORY_WORKER_REFERENCE'));
            break;
        case 'pos':
            $application->call([$application->make(OwnerPosSaleImportController::class), 'store'], ['request' => $request]);
            break;
        case 'seat-waiting':
            $application->make(DineInBookingController::class)->seatWaiting(
                $request,
                (int) getenv('MYSQL_INVENTORY_WORKER_BOOKING_ID'),
            );
            break;
        case 'create-customer-profile':
            $barrierBatchId = (int) ($input['barrier_batch_id'] ?? 0);
            $barrierBatch = DB::table('stock_batches')
                ->where('batch_id', $barrierBatchId)
                ->lockForUpdate()
                ->first(['batch_id']);

            if ($barrierBatch === null) {
                throw new RuntimeException('Customer profile concurrency worker could not acquire its test barrier.');
            }

            DB::table('customer_profiles')->insert([
                'name' => $input['name'],
                'phone' => $input['phone'],
                'normalized_phone' => $input['normalized_phone'],
                'user_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            break;
        default:
            throw new RuntimeException('Unknown concurrency worker action.');
    }

    file_put_contents(
        $resultPath,
        json_encode([
            'status' => 'success',
            'connection_id_before_action' => $connectionIdBeforeAction,
            'connection_id_after_action' => (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id,
        ], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );
} catch (UniqueConstraintViolationException) {
    file_put_contents(
        $resultPath,
        json_encode([
            'status' => 'duplicate',
            'connection_id_before_action' => $connectionIdBeforeAction,
            'connection_id_after_action' => (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id,
        ], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );
} catch (ValidationException $exception) {
    file_put_contents(
        $resultPath,
        json_encode([
            'status' => 'validation',
            'error_fields' => array_keys($exception->errors()),
            'connection_id_before_action' => $connectionIdBeforeAction,
            'connection_id_after_action' => (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id,
        ], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).PHP_EOL);
    file_put_contents(
        $resultPath,
        json_encode([
            'status' => 'exception',
            'exception_class' => get_class($exception),
        ], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );
    exit(1);
}
