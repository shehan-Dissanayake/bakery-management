<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_profiles', function (Blueprint $table): void {
            $table->bigIncrements('customer_profile_id');
            $table->string('name', 150);
            $table->string('phone', 32);
            $table->string('normalized_phone', 16);
            $table->unsignedBigInteger('user_id')->nullable()->unique('uq_customer_profiles_user');
            $table->timestamps();

            $table->unique('normalized_phone', 'uq_customer_profiles_normalized_phone');
            $table->foreign('user_id', 'fk_customer_profiles_user')
                ->references('user_id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_profile_id')->nullable();
            $table->index('customer_profile_id', 'ix_customer_orders_customer_profile');
            $table->foreign('customer_profile_id', 'fk_customer_orders_customer_profile')
                ->references('customer_profile_id')
                ->on('customer_profiles')
                ->restrictOnDelete();
        });

        Schema::table('dine_in_bookings', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_profile_id')->nullable();
            $table->index('customer_profile_id', 'ix_dine_in_bookings_customer_profile');
            $table->foreign('customer_profile_id', 'fk_dine_in_bookings_customer_profile')
                ->references('customer_profile_id')
                ->on('customer_profiles')
                ->restrictOnDelete();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            $this->setCustomerRoleConstraint(true);
        }
    }

    public function down(): void
    {
        if (
            DB::table('customer_profiles')->exists()
            || DB::table('users')->where('role', 'CUSTOMER')->exists()
        ) {
            throw new RuntimeException('Customer profiles or accounts exist; migrate data before rolling back their schema.');
        }

        Schema::table('dine_in_bookings', function (Blueprint $table): void {
            $table->dropForeign('fk_dine_in_bookings_customer_profile');
            $table->dropIndex('ix_dine_in_bookings_customer_profile');
            $table->dropColumn('customer_profile_id');
        });

        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->dropForeign('fk_customer_orders_customer_profile');
            $table->dropIndex('ix_customer_orders_customer_profile');
            $table->dropColumn('customer_profile_id');
        });

        Schema::dropIfExists('customer_profiles');

        if (DB::connection()->getDriverName() === 'mysql') {
            $this->setCustomerRoleConstraint(false);
        }
    }

    private function setCustomerRoleConstraint(bool $includeCustomer): void
    {
        DB::statement('ALTER TABLE `users` DROP CHECK `chk_user_assignment_v2`');

        $roles = $includeCustomer
            ? "'SUPPLIER','PURCHASING_STAFF','OUTLET_STAFF','BUSINESS_OWNER','CUSTOMER'"
            : "'SUPPLIER','PURCHASING_STAFF','OUTLET_STAFF','BUSINESS_OWNER'";
        DB::statement("ALTER TABLE `users` MODIFY `role` ENUM({$roles}) NOT NULL");

        $customerAssignment = $includeCustomer
            ? " OR (`role` = 'CUSTOMER' AND `supplier_id` IS NULL AND `outlet_id` IS NULL)"
            : '';
        DB::statement(
            'ALTER TABLE `users` ADD CONSTRAINT `chk_user_assignment_v2` CHECK ('.
            "(`role` = 'SUPPLIER' AND `supplier_id` IS NOT NULL AND `outlet_id` IS NULL) OR ".
            "(`role` = 'OUTLET_STAFF' AND `outlet_id` IS NOT NULL AND `supplier_id` IS NULL) OR ".
            "(`role` IN ('PURCHASING_STAFF','BUSINESS_OWNER') AND `supplier_id` IS NULL AND `outlet_id` IS NULL)".
            $customerAssignment.
            ')',
        );
    }
};
