<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table): void {
            $table->bigIncrements('dining_table_id');
            $table->unsignedBigInteger('outlet_id');
            $table->string('table_label', 80);
            $table->unsignedSmallInteger('seating_capacity');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['outlet_id', 'table_label'], 'uq_dining_tables_outlet_label');
            $table->foreign('outlet_id')
                ->references('outlet_id')
                ->on('outlets')
                ->restrictOnDelete();
        });

        Schema::create('dine_in_bookings', function (Blueprint $table): void {
            $table->bigIncrements('booking_id');
            $table->unsignedBigInteger('outlet_id');
            $table->unsignedBigInteger('dining_table_id')->nullable();
            $table->string('party_name', 150);
            $table->unsignedSmallInteger('party_size');
            $table->string('status', 20);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('seated_by')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('seated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['outlet_id', 'status', 'created_at'], 'ix_dine_in_bookings_waitlist');
            $table->index(['dining_table_id', 'status'], 'ix_dine_in_bookings_occupancy');
            $table->foreign('outlet_id')
                ->references('outlet_id')
                ->on('outlets')
                ->restrictOnDelete();
            $table->foreign('dining_table_id')
                ->references('dining_table_id')
                ->on('dining_tables')
                ->restrictOnDelete();
            $table->foreign('created_by')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('seated_by')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('completed_by')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('cancelled_by')->references('user_id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dine_in_bookings');
        Schema::dropIfExists('dining_tables');
    }
};
