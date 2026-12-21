<?php

use App\Support\TransportFuel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Turismo's accounting reports with Repsol's real loads (2026-12-21, Mayte: bus C0P967 loaded S/ 2,886.63 on 18-12 and
 * Producción said S/ 3,045.62, the per-km figure; the user: "si te dan un valor obtenido por un reporte ese es el que prima"):
 *  - transport_trips.fuel_repsol (+ _gal): the Repsol loads really put in that departure (TransportFuel::allocateReal);
 *  - transport_fuel_loads.trip_id: the departure each load went to.
 * Then every company with loads is allocated again. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transport_trips') || ! Schema::hasTable('transport_fuel_loads')) {
            return;
        }
        if (! Schema::hasColumn('transport_trips', 'fuel_repsol')) {
            Schema::table('transport_trips', function (Blueprint $t) {
                $t->decimal('fuel_repsol', 12, 2)->nullable()->after('fuel_validated_gal');
                $t->decimal('fuel_repsol_gal', 10, 3)->nullable()->after('fuel_repsol');
            });
        }
        if (! Schema::hasColumn('transport_fuel_loads', 'trip_id')) {
            Schema::table('transport_fuel_loads', function (Blueprint $t) {
                $t->unsignedBigInteger('trip_id')->nullable()->after('vehicle_id')->index('tfl_trip');
            });
        }
        foreach (DB::table('transport_fuel_loads')->distinct()->pluck('company_id') as $cid) {
            TransportFuel::allocate((int) $cid);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('transport_fuel_loads', 'trip_id')) {
            Schema::table('transport_fuel_loads', function (Blueprint $t) {
                $t->dropIndex('tfl_trip');
                $t->dropColumn('trip_id');
            });
        }
        if (Schema::hasColumn('transport_trips', 'fuel_repsol')) {
            Schema::table('transport_trips', fn (Blueprint $t) => $t->dropColumn(['fuel_repsol', 'fuel_repsol_gal']));
        }
    }
};
