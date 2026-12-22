<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * SUNAT's real dollar for Turismo's supplier invoices of 2026 whose rate was ASSUMED (2026-12-21, the user: "sí, llena el tipo
 * de cambio SUNAT", done first in dev): all 409 dollar invoices held 3.75; SUNAT's SELLING rate of each invoice date (a supplier
 * invoice is a liability), looked up once on apis.net.pe by 	ransport:payables-sunat-rates and written here so the deploy
 * does not depend on the service. In dev: US$ 845,639.07 -> S/ 3,171,146.51 at 3.75, S/ 2,884,990.52 at SUNAT (- S/ 286,156).
 * Only rows still marked assumed on these dates change; a note is added to each. Safe to run twice. Other dates: run the
 * command (it looks them up).
 */
return new class extends Migration
{
    private const SELL = [
        '2026-01-06' => 3.372,
        '2026-01-14' => 3.361,
        '2026-01-21' => 3.363,
        '2026-01-28' => 3.352,
        '2026-02-04' => 3.365,
        '2026-02-11' => 3.362,
        '2026-02-18' => 3.348,
        '2026-02-25' => 3.363,
        '2026-03-04' => 3.408,
        '2026-03-11' => 3.451,
        '2026-03-18' => 3.417,
        '2026-03-25' => 3.464,
        '2026-04-01' => 3.495,
        '2026-04-08' => 3.438,
        '2026-04-15' => 3.39,
        '2026-04-22' => 3.442,
        '2026-04-29' => 3.519,
        '2026-05-06' => 3.498,
        '2026-05-13' => 3.434,
        '2026-05-20' => 3.431,
        '2026-05-27' => 3.42,
        '2026-06-03' => 3.414,
        '2026-06-10' => 3.375,
        '2026-06-17' => 3.382,
        '2026-06-24' => 3.41,
        '2026-07-01' => 3.415,
        '2026-07-08' => 3.409,
        '2026-07-15' => 3.397,
        '2026-07-22' => 3.403,
        '2026-07-29' => 3.411,
        '2026-08-05' => 3.394,
        '2026-08-12' => 3.372,
        '2026-08-19' => 3.362,
        '2026-08-26' => 3.35,
        '2026-09-02' => 3.368,
        '2026-09-09' => 3.36,
        '2026-09-16' => 3.379,
        '2026-09-23' => 3.362,
        '2026-09-30' => 3.45,
        '2026-10-07' => 3.437,
        '2026-10-14' => 3.439,
        '2026-10-21' => 3.436,
        '2026-10-28' => 3.452,
        '2026-11-04' => 3.466,
        '2026-11-11' => 3.421,
        '2026-11-18' => 3.415,
        '2026-11-25' => 3.479,
        '2026-12-02' => 3.476,
    ];

    public function up(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('purchases', 'exchange_rate_assumed')) {
            return;
        }
        foreach (self::SELL as $date => $rate) {
            foreach (DB::table('purchases')->whereNull('deleted_at')->whereNotNull('expense_kind')->where('currency_id', 1)
                ->where('exchange_rate_assumed', true)->whereDate('date', $date)->get(['id', 'exchange_rate', 'import_note']) as $p) {
                $note = trim(((string) $p->import_note).' | T.C. SUNAT venta '.$date.': '.$rate.' (antes '.((float) $p->exchange_rate ?: 3.75).' supuesto)', ' |');
                DB::table('purchases')->where('id', $p->id)->update(['exchange_rate' => $rate, 'exchange_rate_assumed' => false,
                    'import_note' => mb_substr($note, 0, 500), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
    }
};