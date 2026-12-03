<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The "Proveedores" board of Administración (user, 2026-12-03): its permission, transport_suppliers_board, for Turismo's
 * Director, Manager and IT Admin -- the same people who see Facturación. Safe twice, by name.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('permissions')->where('name', 'transport_suppliers_board')->exists()) {
            DB::table('permissions')->insert(['name' => 'transport_suppliers_board', 'label' => 'transport_suppliers_board', 'created_at' => now(), 'updated_at' => now()]);
        }
        $pid = DB::table('permissions')->where('name', 'transport_suppliers_board')->value('id');
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            foreach (DB::table('roles')->where('company_id', $cid)->whereIn('name', ['Director', 'Manager', 'IT Admin'])->whereNull('deleted_at')->pluck('id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['permission_id' => $pid, 'role_id' => $rid]);
                }
            }
        }
        \App\Support\TranslationKeys::ensure('Perm_Transport_Suppliers_Board', ['es' => 'Tablero: Proveedores']);
        DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', ['Perm_Transport_Suppliers_Board'])
            ->update(['en' => 'Dashboard: Suppliers', 'es' => 'Tablero: Proveedores', 'updated_at' => now()]);
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
        $pid = DB::table('permissions')->where('name', 'transport_suppliers_board')->value('id');
        if ($pid) {
            DB::table('permission_role')->where('permission_id', $pid)->delete();
            DB::table('permissions')->where('id', $pid)->delete();
        }
    }
};
