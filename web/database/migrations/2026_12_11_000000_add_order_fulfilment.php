<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('price_minor');
            $table->boolean('is_active')->default(false);
        });
        Schema::create('delivery_method_variants', function (Blueprint $table): void {
            $table->foreignId('delivery_method_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants', 'variant_id')->cascadeOnDelete();
            $table->primary(['delivery_method_id', 'variant_id']);
        });
        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->string('fulfilment_method', 16)->nullable();
            $table->date('requested_fulfilment_date')->nullable();
            $table->json('delivery_address')->nullable();
            $table->foreignId('delivery_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('delivery_method_name', 120)->nullable();
            $table->unsignedInteger('delivery_charge_minor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_method_id');
            $table->dropColumn(['fulfilment_method', 'requested_fulfilment_date', 'delivery_address', 'delivery_method_name', 'delivery_charge_minor']);
        });
        Schema::dropIfExists('delivery_method_variants');
        Schema::dropIfExists('delivery_methods');
    }
};
