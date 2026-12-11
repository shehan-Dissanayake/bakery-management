<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use App\Queries\CurrentCatalogVariants;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('bakery:demo-delivery', function () {
    $db = DB::connection();
    if (! app()->environment('local') || $db->getDriverName() !== 'mysql'
        || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
        || $db->selectOne('SELECT DATABASE() AS name')->name !== 'bakery_app_dev') {
        $this->error('The delivery demo is restricted to local bakery_app_dev.');

        return 1;
    }

    $variants = [];
    foreach ([['Plain Bun', 60], ['Classic White Bun', 80]] as [$name, $weight]) {
        $matches = CurrentCatalogVariants::menu()->where('p.name', $name)->where('v.weight_grams', $weight)->get();
        if ($matches->count() !== 1) {
            $this->error("Expected exactly one active, priced menu variant for {$name} {$weight} g. No changes were made.");

            return 1;
        }
        $variants[] = $matches->first()->variant_id;
    }

    DB::transaction(function () use ($variants): void {
        foreach ([
            ['Standard delivery', 'Fixed-charge delivery for compatible ordinary bakery products.', 50000],
            ['Temperature-controlled delivery', 'Temperature-controlled transport for compatible bakery products.', 150000],
        ] as [$name, $description, $price]) {
            $created = DB::table('delivery_methods')->insertOrIgnore([
                'name' => $name, 'description' => $description, 'price_minor' => $price, 'is_active' => true,
            ]);
            if ($created === 0) {
                $this->line("Preserved existing {$name} and its assignments.");
                continue;
            }
            $id = DB::table('delivery_methods')->where('name', $name)->value('id');
            DB::table('delivery_method_variants')->insert(array_map(fn ($variant) => [
                'delivery_method_id' => $id, 'variant_id' => $variant,
            ], $variants));
            $this->info("Created {$name} and assigned both demonstration bun variants.");
        }
    }, 3);

    return 0;
})->purpose('Opt in to temporary delivery demo rates in local bakery_app_dev');
