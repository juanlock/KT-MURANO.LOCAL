<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Turismo Cautivo (user, 2026-12-02: "si ese formulario está repetido bórralo"): "Personal activo" (/transport/staff)
 * repeats RRHH -> Empleados and the new dashboard board "Personal", so it leaves Turismo's menu. The screen stays in the
 * code (the transport module of other companies). By keys, safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            DB::table('menu_positions')->where('company_id', $cid)->where('item_key', '/app/transport/staff')->update(['hidden' => 1, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            DB::table('menu_positions')->where('company_id', $cid)->where('item_key', '/app/transport/staff')->update(['hidden' => 0]);
        }
    }
};
