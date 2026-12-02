<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Turismo Cautivo (user, 2026-12-02: "sí, escóndelo"): RRHH -> Nómina leaves its menu until a Peruvian monthly payroll
 * exists (the current one is weekly: hours / commission / per trip / a week's share of the salary, no AFP / ONP, EsSalud,
 * gratificaciones or CTS). The screen stays in the code. By keys, safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            DB::table('menu_positions')->where('company_id', $cid)->where('item_key', '/app/hrm/payrolls')->update(['hidden' => 1, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            DB::table('menu_positions')->where('company_id', $cid)->where('item_key', '/app/hrm/payrolls')->update(['hidden' => 0]);
        }
    }
};
