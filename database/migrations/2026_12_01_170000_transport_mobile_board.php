<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Turismo Cautivo, Julio (Director) on his phone (user, 2026-12-01): "una versión del tablero para Julio para verla desde
 * su celular ... con botones: resumen, cobertura, ventas, gastos, producción y reclamos, lo más compacto y amigable;
 * entra con un link de WhatsApp que ya tenga su clave y registre su teléfono".
 *  - transport_mobile_board: the phone board /transport/movil (on a phone, the dashboard opens it) -- Director, Manager, IT Admin;
 *  - login_link_admin: an ADMIN login of that role may have a one-device WhatsApp link (App\Support\LoginLinks) -- Director only.
 * By names, safe twice.
 */
return new class extends Migration
{
    private const PERMS = [
        'transport_mobile_board' => ['Director', 'Manager', 'IT Admin'],
        'login_link_admin' => ['Director'],
    ];

    private const TEXTS = [
        'Transport_MobileBoard' => ['Phone board', 'Tablero móvil'],
        'Perm_Transport_Mobile' => ['Phone board: summary, coverage, sales, expenses, production and complaints', 'Tablero móvil: resumen, cobertura, ventas, gastos, producción y reclamos'],
        'Perm_Login_Link_Admin' => ['Admin login may enter with a one-device WhatsApp link', 'El login admin puede entrar con un link de WhatsApp (un solo equipo)'],
    ];

    public function up(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        foreach (self::PERMS as $perm => $roleNames) {
            if (! DB::table('permissions')->where('name', $perm)->exists()) {
                DB::table('permissions')->insert(['name' => $perm, 'label' => $perm, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (! $cid) {
                continue;
            }
            $pid = DB::table('permissions')->where('name', $perm)->value('id');
            foreach (DB::table('roles')->where('company_id', $cid)->whereIn('name', $roleNames)->whereNull('deleted_at')->pluck('id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['permission_id' => $pid, 'role_id' => $rid]);
                }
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
        foreach (array_keys(self::PERMS) as $perm) {
            $pid = DB::table('permissions')->where('name', $perm)->value('id');
            if ($pid) {
                DB::table('permission_role')->where('permission_id', $pid)->delete();
                DB::table('permissions')->where('id', $pid)->delete();
            }
        }
    }
};
