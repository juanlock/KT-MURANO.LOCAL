<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Board groups by role (user, 2026-12-05): Turismo Cautivo's roles see whole groups of boards, the current ones and any
 * added later (App\Support\BoardGroups): Director every board, Manager (= Administración) the Administración group,
 * Operaciones the Operaciones group + Personal. Safe to run twice; by name.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->value('id');
        if (! $cid) {
            return;
        }
        $set = [
            'Director' => ['group:all'],
            'Manager' => ['group:admin'],
            'Operaciones' => ['group:ops', 'transport_hr'],
        ];
        foreach ($set as $name => $tabs) {
            DB::table('roles')->where('company_id', $cid)->where('name', $name)->whereNull('deleted_at')
                ->update(['dashboard_tabs' => json_encode($tabs)]);
        }
    }

    public function down(): void {}
};
