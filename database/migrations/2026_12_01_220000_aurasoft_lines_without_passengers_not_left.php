<?php

use App\Support\AuraSoftTrips;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * AuraSoft lines without passengers nor ticket income (only excess / parcels) are not departures (user, 2026-12-01: Bus 170
 * 30-11 22:00 showed 0/60 sold and a loss with S/ 1,543 of Repsol fuel taken from its real departure). They become
 * "cancelled" with a note -- no fuel, toll or loss -- until the client says which bus carried that parcel. Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('transport_trips')->whereNull('deleted_at')->where('source', 'aurasoft')->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNull('reported_passengers')->orWhere('reported_passengers', 0))
            ->where(fn ($q) => $q->whereNull('reported_income')->orWhere('reported_income', 0))
            ->where(fn ($q) => $q->where('reported_excess_income', '>', 0)->orWhere('reported_parcel_income', '>', 0))
            ->whereNotExists(fn ($q) => $q->from('transport_tickets')->whereColumn('transport_tickets.trip_id', 'transport_trips.id'))
            ->update(['status' => 'cancelled', 'notes' => AuraSoftTrips::NOT_LEFT, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('transport_trips')->where('status', 'cancelled')->where('notes', AuraSoftTrips::NOT_LEFT)
            ->update(['status' => 'completed', 'notes' => 'AuraSoft', 'updated_at' => now()]);
    }
};
