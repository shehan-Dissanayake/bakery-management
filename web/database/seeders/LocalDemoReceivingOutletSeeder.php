<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalDemoReceivingOutletSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('This demo seeder can only run in the local environment.');
        }

        DB::transaction(function (): void {
            $outlet = DB::table('outlets')
                ->where('outlet_name', 'Demo Receiving Outlet')
                ->first(['outlet_id']);

            if ($outlet === null) {
                DB::table('outlets')->insert([
                    'outlet_name' => 'Demo Receiving Outlet',
                    'address' => 'Local demo receiving outlet',
                    'is_active' => true,
                ]);

                return;
            }

            DB::table('outlets')
                ->where('outlet_id', $outlet->outlet_id)
                ->update([
                    'address' => 'Local demo receiving outlet',
                    'is_active' => true,
                ]);
        });
    }
}
