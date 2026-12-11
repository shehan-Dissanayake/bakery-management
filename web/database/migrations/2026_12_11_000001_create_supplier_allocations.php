<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_line_id')->constrained('customer_order_lines', 'order_line_id');
            $table->foreignId('offer_id')->constrained('supplier_offers', 'offer_id');
            $table->foreignId('purchase_line_id')->nullable()->unique()->constrained('purchase_lines', 'purchase_line_id');
            $table->foreignId('replaces_id')->nullable()->unique()->constrained('supplier_allocations');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('reviewed_cost_minor');
            $table->date('required_on');
            $table->enum('status', ['DRAFT', 'ASSIGNED', 'IN_PRODUCTION', 'RECEIVED', 'CANCELLED'])->default('DRAFT');
            $table->foreignId('changed_by')->constrained('users', 'user_id');
            $table->foreignId('closed_by')->nullable()->constrained('users', 'user_id');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('production_started_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['order_line_id', 'status']);
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE supplier_allocations ADD CONSTRAINT chk_allocation_quantity_cost CHECK (quantity > 0 AND reviewed_cost_minor > 0)');
        }

        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->foreignId('procurement_scheduled_by')->nullable()->constrained('users', 'user_id');
            $table->timestamp('procurement_scheduled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('procurement_scheduled_by');
            $table->dropColumn('procurement_scheduled_at');
        });
        Schema::dropIfExists('supplier_allocations');
    }
};
