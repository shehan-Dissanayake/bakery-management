<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('stock_batches', 'batch_id')->restrictOnDelete();
            $table->foreignId('outlet_id')->constrained('outlets', 'outlet_id')->restrictOnDelete();
            $table->foreignId('performed_by')->constrained('users', 'user_id')->restrictOnDelete();
            $table->bigInteger('quantity_change');
            $table->unsignedBigInteger('quantity_before');
            $table->unsignedBigInteger('quantity_after');
            $table->string('reason');
            $table->dateTime('occurred_at', 6);
            $table->uuid('request_key');
            $table->unique(['batch_id', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
