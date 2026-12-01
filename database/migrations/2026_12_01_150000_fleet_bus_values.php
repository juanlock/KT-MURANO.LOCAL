<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Flota -> "Valor y depreciación de buses" (user, 2026-12-01: "en los menús debe haber un form, dentro de Flota, que te
 * permita agregar el valor y la fecha de compra"): one screen with every bus's purchase date, value, residual and useful
 * life, and its depreciation. Menu item in every company whose menu has the fleet group (Turismo: "Flota y Logística").
 * Safe twice.
 */
return new class extends Migration
{
    private const ITEM = '/app/fleet/values';

    private const TEXTS = ['Fleet_Values' => ['Bus value & depreciation', 'Valor y depreciación de buses']];

    public function up(): void
    {
        $now = now();
        foreach (DB::table('menu_positions')->where('item_key', '/app/fleet/vehicles')->get(['company_id', 'parent_key', 'sort_order']) as $v) {
            if (! DB::table('menu_positions')->where('company_id', $v->company_id)->where('item_key', self::ITEM)->exists()) {
                DB::table('menu_positions')->insert(['company_id' => $v->company_id, 'item_key' => self::ITEM, 'parent_key' => $v->parent_key,
                    'sort_order' => $v->sort_order, 'external' => 0, 'is_custom' => 0, 'hidden' => 0, 'location' => 'sidebar', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach (self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            foreach (['en' => $en, 'es' => $es] as $col => $text) {
                DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])
                    ->where(fn ($q) => $q->whereNull($col)->orWhere($col, '')->orWhere($col, $key))->update([$col => $text, 'updated_at' => now()]);
            }
        }
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
        DB::table('menu_positions')->where('item_key', self::ITEM)->delete();
    }
};
