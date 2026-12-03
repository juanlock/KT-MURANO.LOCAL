<?php

use App\Support\AuraSoftImport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AuraSoft "Reporte producción por bus" (2026-12-03, Mayte: "tengo 7 buses programados y ustedes 10"): a file is the whole truth
 * of its days. The import keeps the ids of the earlier rows it made stop counting (superseded) so removing it puts them back, and
 * the rows already imported get the same rule (AuraSoftImport::supersedeStale): the phantom departures of 26-11, 27-11, 02-12...
 * leave the boards and show in Ventas -> "Por verificar". Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transport_aurasoft_imports')) {
            return;
        }
        if (! Schema::hasColumn('transport_aurasoft_imports', 'superseded')) {
            Schema::table('transport_aurasoft_imports', fn (Blueprint $t) => $t->json('superseded')->nullable());
        }
        foreach (DB::table('transport_aurasoft_rows')->distinct()->pluck('company_id') as $cid) {
            AuraSoftImport::supersedeStale((int) $cid);
        }
    }

    public function down(): void
    {
    }
};
