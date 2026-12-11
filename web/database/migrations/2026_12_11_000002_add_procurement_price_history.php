<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_allocations', function (Blueprint $table): void {
            $table->enum('pricing_method', ['REGULAR', 'NEGOTIATED'])->default('REGULAR');
            $table->decimal('negotiated_unit_cost', 12, 2)->nullable();
            $table->string('negotiation_note', 500)->nullable();
            $table->index(['pricing_method', 'confirmed_at'], 'allocation_price_history_index');
        });

        Schema::table('retail_prices', function (Blueprint $table): void {
            $table->dateTime('recorded_at', 6)->nullable();
        });

        Schema::create('supplier_offer_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('supplier_offers', 'offer_id');
            $table->decimal('unit_cost', 12, 2)->unsigned();
            $table->dateTime('effective_from', 6);
            $table->dateTime('recorded_at', 6);
            $table->foreignId('recorded_by')->nullable()->constrained('users', 'user_id');
            $table->string('source', 32);
            $table->unique(['offer_id', 'effective_from']);
            $table->index('effective_from');
        });

        $timestamp = now()->format('Y-m-d H:i:s.u');
        DB::table('supplier_offer_prices')->insertUsing(
            ['offer_id', 'unit_cost', 'effective_from', 'recorded_at', 'source'],
            DB::table('supplier_offers')->select('offer_id', 'unit_cost')->selectRaw('?, ?, ?', [$timestamp, $timestamp, 'BASELINE']),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_offer_prices');
        Schema::table('retail_prices', fn (Blueprint $table) => $table->dropColumn('recorded_at'));
        Schema::table('supplier_allocations', function (Blueprint $table): void {
            $table->dropIndex('allocation_price_history_index');
            $table->dropColumn(['pricing_method', 'negotiated_unit_cost', 'negotiation_note']);
        });
    }
};
