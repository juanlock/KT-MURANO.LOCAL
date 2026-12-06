<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * Operaciones (Turismo) sees Back Office -> RRHH -> Empleados (user, 2026-12-05). Since 2026_12_02_151000 RRHH lives inside
 * Back Office, and Operaciones had the whole group hidden (menu_hide:custom_tc_backoffice). The group is opened, and every
 * other item of it is hidden one by one, so the role sees only RRHH there (nothing else it did not see before).
 * By name, idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if (! $cid) {
            return;
        }
        $roles = DB::table('roles')->where('company_id', $cid)->where('name', 'Operaciones')->whereNull('deleted_at')->pluck('id');
        if ($roles->isEmpty()) {
            return;
        }
        $now = now();
        $siblings = DB::table('menu_positions')->where('company_id', $cid)->where('parent_key', 'custom_tc_backoffice')
            ->where('item_key', '!=', 'hrm')->pluck('item_key');
        foreach ($siblings as $key) {
            $perm = 'menu_hide:'.$key;
            if (! DB::table('permissions')->where('name', $perm)->exists()) {
                DB::table('permissions')->insert(['name' => $perm, 'label' => $perm, 'created_at' => $now, 'updated_at' => $now]);
            }
            $pid = DB::table('permissions')->where('name', $perm)->value('id');
            foreach ($roles as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $pid]);
                }
            }
        }
        // The RRHH screens the user named (2026-12-05): employees (with their contracts), attendance, designation, office
        // shift, leave requests and leave types (both under "leave"). Salary / bank tabs are left out.
        $grant = ['view_employee', 'add_employee', 'edit_employee', 'hr_contracts',
            'employee_tab_general_view', 'employee_tab_general_edit', 'employee_tab_basic_view', 'employee_tab_basic_edit',
            'employee_tab_company_view', 'employee_tab_company_edit', 'employee_tab_contracts_view', 'employee_tab_contracts_edit',
            'attendance', 'attendance_sheet', 'designation', 'office_shift', 'leave'];
        foreach (DB::table('permissions')->whereIn('name', $grant)->pluck('id') as $pid) {
            foreach ($roles as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $pid]);
                }
            }
        }
        $hide = DB::table('permissions')->whereIn('name', ['menu_hide:custom_tc_backoffice', 'menu_hide:hrm'])->pluck('id');
        DB::table('permission_role')->whereIn('role_id', $roles)->whereIn('permission_id', $hide)->delete();
    }

    public function down(): void
    {
        // Access asked by the user; not taken back automatically.
    }
};
