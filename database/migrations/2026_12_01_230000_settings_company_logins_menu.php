<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Settings -> "Logins de la compañía" (user, 2026-12-01: "agrégale a todas las compañías ese menú dentro de configuraciones
 * que solo tenga acceso el IT Admin y el SuperAdmin"): the company-logins screen (web link, mobile link) as a page. Placed
 * right after Users in every company's saved menu; the permission company_logins_view stays with IT Admin (and the
 * SuperAdmin's Owner role, by SuperAdminAccess::sync). Safe twice.
 */
return new class extends Migration
{
    private const ITEM = '/app/settings/company_logins';

    public function up(): void
    {
        $now = now();
        foreach (DB::table('menu_positions')->where('item_key', '/app/User_Management/Users')->get(['company_id', 'parent_key', 'sort_order', 'location']) as $u) {
            if (! DB::table('menu_positions')->where('company_id', $u->company_id)->where('item_key', self::ITEM)->exists()) {
                DB::table('menu_positions')->insert(['company_id' => $u->company_id, 'item_key' => self::ITEM, 'parent_key' => $u->parent_key,
                    'sort_order' => $u->sort_order, 'external' => 0, 'is_custom' => 0, 'hidden' => 0, 'location' => $u->location ?? 'sidebar',
                    'created_at' => $now, 'updated_at' => $now]);
            }
        }
        // The IT Admin role of every company has the permission (standard since 2026-10-25); the Manager never does.
        $perm = DB::table('permissions')->where('name', 'company_logins_view')->value('id');
        if ($perm) {
            foreach (DB::table('roles')->where('name', 'IT Admin')->whereNull('deleted_at')->pluck('id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $perm)->exists()) {
                    DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $perm]);
                }
            }
        }
        TranslationKeys::ensure('Company_Logins', ['es' => 'Logins de la compañía']);
        foreach (['en' => 'Company logins', 'es' => 'Logins de la compañía'] as $col => $text) {
            DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', ['Company_Logins'])
                ->where(fn ($q) => $q->whereNull($col)->orWhere($col, '')->orWhere($col, 'Company_Logins'))->update([$col => $text, 'updated_at' => now()]);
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
