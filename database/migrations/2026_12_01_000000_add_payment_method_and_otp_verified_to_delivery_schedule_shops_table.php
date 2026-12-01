<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App 2.4 complete-delivery support. The 'delivered' status value was
 * already added by 2026_11_25_000000_add_delivered_to_delivery_schedule_shops_status_enum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_schedule_shops', function (Blueprint $table) {
            if (! Schema::hasColumn('delivery_schedule_shops', 'payment_method')) {
                // How the customer actually paid a COD order (payment_type is what was expected)
                $table->enum('payment_method', ['Cash', 'Card', 'UPI'])->nullable()->after('amount');
            }

            if (! Schema::hasColumn('delivery_schedule_shops', 'otp_verified')) {
                // Whether the customer's OTP was checked when the delivery was completed
                $table->boolean('otp_verified')->default(false)->after('otp');
            }
        });
    }

    public function down(): void
    {
        Schema::table('delivery_schedule_shops', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'otp_verified']);
        });
    }
};
