<?php

use App\Support\AuraSoftTrips;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * After 2026_12_03_150000 (2026-12-03): the departures of the days that had phantom AuraSoft rows are synced again, so a real
 * row left on a phantom's departure takes its own time and figures (02-12: Bus 200 showed 16:30 / 61 pax instead of 17:02 / 38).
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transport_aurasoft_imports', 'superseded')) {
            return;
        }
        foreach (DB::table('transport_aurasoft_imports')->whereNotNull('superseded')->get(['company_id', 'superseded']) as $imp) {
            $ids = json_decode((string) $imp->superseded, true) ?: [];
            $days = DB::table('transport_aurasoft_rows')->whereIn('id', $ids ?: [0])->distinct()->pluck('trip_date')->all();
            $keys = DB::table('transport_aurasoft_rows')->where('company_id', $imp->company_id)->where('is_current', 1)->whereIn('trip_date', $days ?: ['-'])
                ->pluck('departure_key')->unique()->values()->all();
            if ($keys) {
                AuraSoftTrips::sync((int) $imp->company_id, $keys);
            }
        }
    }

    public function down(): void
    {
    }
};
