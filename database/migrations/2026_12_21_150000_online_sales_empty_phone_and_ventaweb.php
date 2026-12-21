<?php

use App\Services\JelafBridge;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Turismo's online sales (2026-12-21, user: "todo lo que sume como data es importante"):
 *  1. transport_online_sales.phone NULL -> '' : its unique key ignored NULLs, so a sale without a phone was stored again on
 *     every import. UPDATE IGNORE: a NULL row whose '' twin already exists stays as it is (nothing is deleted).
 *  2. The Puente's VENTAWEB days kept in the archive go into transport_online_sales and the passengers get their phones
 *     (JelafBridge::replayWebSales). Safe to run twice: rows never double.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transport_online_sales')) {
            return;
        }
        DB::statement("UPDATE IGNORE transport_online_sales SET phone = '' WHERE phone IS NULL");
        $cid = (int) DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            @set_time_limit(0);
            JelafBridge::replayWebSales($cid);
        }
    }

    public function down(): void {}
};
