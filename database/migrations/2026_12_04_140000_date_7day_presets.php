<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Two more date-filter buttons (user's request, 2026-12-04): "7 días atrás" and "7 días adelante" (a window from today),
 * anchorable with the ★ like the others. By key; safe to run twice.
 */
return new class extends Migration
{
    private const TEXTS = [
        'Last_7_Days' => ['Last 7 days', '7 días atrás'],
        'Next_7_Days' => ['Next 7 days', '7 días adelante'],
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

    public function down(): void {}
};
