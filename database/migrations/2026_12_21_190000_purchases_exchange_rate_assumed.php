<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Dollar supplier invoices whose exchange rate was ASSUMED (2026-12-21, the user: a calculated figure must say so -- "su
 * reporte dice 100 y tu tablero 103"). The payables import and the invoice form stored 3.75 when no rate came: all of
 * Turismo's dollar invoices of 2026 hold exactly 3.75. purchases.exchange_rate_assumed marks them, so the boards warn that
 * their soles are converted at an assumed rate. Only a flag: no amount or rate changes. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('purchases')) {
            return;
        }
        if (! Schema::hasColumn('purchases', 'exchange_rate_assumed')) {
            Schema::table('purchases', function (Blueprint $t) {
                $t->boolean('exchange_rate_assumed')->default(false)->after('exchange_rate');
            });
        }
        // Supplier invoices of the transport payables (expense_kind) in dollars at exactly the assumed rate.
        DB::table('purchases')->whereNotNull('expense_kind')->where('currency_id', 1)->where('exchange_rate', 3.75)
            ->where('exchange_rate_assumed', false)->update(['exchange_rate_assumed' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('purchases', 'exchange_rate_assumed')) {
            Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('exchange_rate_assumed'));
        }
    }
};
