<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * drivers.updated_at changes on any profile/KYC edit, so it cannot tell the
 * admin when the app last reported a position. location_updated_at is set
 * only by the location endpoints and drives the "last seen" on live tracking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->timestamp('location_updated_at')->nullable()->after('longitude');
        });

        Schema::table('driver_locations', function (Blueprint $table) {
            $table->index(['driver_id', 'created_at'], 'driver_locations_driver_created_index');
        });

        // Backfill from the history we already have (never later than now).
        // "now" comes from Laravel (app timezone), not MySQL's session clock.
        $now = now()->format('Y-m-d H:i:s');
        DB::table('drivers')->update([
            'location_updated_at' => DB::raw(
                "(SELECT LEAST(MAX(dl.created_at), '{$now}') FROM driver_locations dl WHERE dl.driver_id = drivers.id)"
            ),
        ]);
    }

    public function down(): void
    {
        Schema::table('driver_locations', function (Blueprint $table) {
            $table->dropIndex('driver_locations_driver_created_index');
        });

        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn('location_updated_at');
        });
    }
};
