<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * SuperAdmin -> Logins Empresas (user, 2026-12-11): every company's access logins, their password and role. Its
 * permission (the SuperAdmin's role gets it through SuperAdminAccess::sync after every migrate), the entry in the
 * SuperAdmin group of every company's saved menu (before Satellite sync; the group is shown in alphabetical order), and
 * the texts. Safe to run twice.
 */
return new class extends Migration
{
    private const KEY = '/app/settings/company_access_logins';

    private const BEFORE = '/app/settings/satellite_syncs';

    private const TEXTS = [
        'Company_Access_Logins' => ['Company logins', 'Logins Empresas'],
        'company_access_logins_view' => ['Company logins (SuperAdmin)', 'Logins Empresas (SuperAdmin)'],
    ];

    public function up(): void
    {
        if (! DB::table('permissions')->where('name', 'company_access_logins_view')->exists()) {
            DB::table('permissions')->insert(['name' => 'company_access_logins_view', 'label' => 'Company logins', 'created_at' => now(), 'updated_at' => now()]);
        }

        if (Schema::hasTable('menu_positions')) {
            foreach (DB::table('menu_positions')->where('item_key', self::BEFORE)->get(['company_id', 'parent_key', 'sort_order', 'location']) as $ref) {
                if (DB::table('menu_positions')->where('company_id', $ref->company_id)->where('item_key', self::KEY)->exists()) {
                    continue;
                }
                $same = fn ($q) => $ref->parent_key === null ? $q->whereNull('parent_key') : $q->where('parent_key', $ref->parent_key);
                DB::table('menu_positions')->where('company_id', $ref->company_id)->where($same)->where('sort_order', '>=', $ref->sort_order)->increment('sort_order');
                DB::table('menu_positions')->insert([
                    'company_id' => $ref->company_id, 'item_key' => self::KEY, 'parent_key' => $ref->parent_key, 'sort_order' => $ref->sort_order,
                    'external' => 0, 'is_custom' => 0, 'hidden' => 0, 'location' => $ref->location ?: 'sidebar',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        foreach (self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            foreach (['en' => $en, 'es' => $es] as $col => $text) {
                DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])
                    ->where(fn ($q) => $q->whereNull($col)->orWhere($col, '')->orWhere($col, $key))
                    ->update([$col => $text, 'updated_at' => now()]);
            }
        }
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
        DB::table('menu_positions')->where('item_key', self::KEY)->delete();
    }
};
