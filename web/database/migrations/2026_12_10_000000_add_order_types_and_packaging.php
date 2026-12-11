<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packaging_options', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 16);
            $table->unsignedInteger('price_minor');
            $table->unsignedSmallInteger('capacity');
            $table->boolean('is_active');
        });
        Schema::create('packaging_variants', function (Blueprint $table): void {
            $table->foreignId('packaging_option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants', 'variant_id')->cascadeOnDelete();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->primary(['packaging_option_id', 'variant_id']);
        });
        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->string('order_type', 16)->default('STANDARD');
            $table->unsignedBigInteger('product_subtotal_minor')->nullable();
            $table->unsignedBigInteger('packaging_total_minor')->nullable();
            $table->unsignedBigInteger('grand_total_minor')->nullable();
        });
        Schema::table('customer_order_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('packaging_option_id')->nullable();
            $table->string('packaging_name', 120)->nullable();
            $table->string('packaging_kind', 16)->nullable();
            $table->unsignedSmallInteger('packaging_capacity')->nullable();
            $table->unsignedSmallInteger('packaging_boxes')->default(0);
            $table->unsignedInteger('packaging_unit_minor')->default(0);
            $table->unsignedBigInteger('packaging_charge_minor')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('customer_order_lines', fn (Blueprint $table) => $table->dropColumn([
            'packaging_option_id', 'packaging_name', 'packaging_kind', 'packaging_capacity',
            'packaging_boxes', 'packaging_unit_minor', 'packaging_charge_minor',
        ]));
        Schema::table('customer_orders', fn (Blueprint $table) => $table->dropColumn([
            'order_type', 'product_subtotal_minor', 'packaging_total_minor', 'grand_total_minor',
        ]));
        Schema::dropIfExists('packaging_variants');
        Schema::dropIfExists('packaging_options');
    }
};
