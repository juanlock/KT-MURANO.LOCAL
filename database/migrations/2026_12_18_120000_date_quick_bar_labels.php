<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The standard date bar (user's rule, 2026-12-18): Todo / Este año / Este mes | Año pasado / Mes pasado / Semana pasada /
 * Ayer | HOY | Mañana / Sig. semana / Resto del mes | Rango. The new buttons' texts. By key; safe to run twice.
 */
return new class extends Migration
{
    private const TEXTS = [
        'DP_Yesterday' => ['Yesterday', 'Ayer'],
        'DP_PastWeek' => ['Past week', 'Semana pasada'],
        'DP_Tomorrow' => ['Tomorrow', 'Mañana'],
        'DP_NextWeek' => ['Next week', 'Sig. semana'],
        'DP_RestMonth' => ['Rest of month', 'Resto del mes'],
    ];

    public function up(): void
    {
        foreach (self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])->update(['es' => $es, 'updated_at' => now()]);
            DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])
                ->where(fn ($q) => $q->whereNull('en')->orWhere('en', '')->orWhere('en', $key))->update(['en' => $en]);
        }
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
    }
};
