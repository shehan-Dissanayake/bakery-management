<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_sales', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_profile_id')->nullable()->after('order_id');
            $table->unsignedBigInteger('dine_in_booking_id')->nullable()->after('customer_profile_id');
            $table->index('customer_profile_id', 'ix_pos_sales_customer_profile');
            $table->index('dine_in_booking_id', 'ix_pos_sales_dine_in_booking');
            $table->foreign('customer_profile_id', 'fk_pos_sales_customer_profile')
                ->references('customer_profile_id')
                ->on('customer_profiles')
                ->restrictOnDelete();
            $table->foreign('dine_in_booking_id', 'fk_pos_sales_dine_in_booking')
                ->references('booking_id')
                ->on('dine_in_bookings')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pos_sales', function (Blueprint $table): void {
            $table->dropForeign('fk_pos_sales_customer_profile');
            $table->dropForeign('fk_pos_sales_dine_in_booking');
            $table->dropIndex('ix_pos_sales_customer_profile');
            $table->dropIndex('ix_pos_sales_dine_in_booking');
            $table->dropColumn(['customer_profile_id', 'dine_in_booking_id']);
        });
    }
};
