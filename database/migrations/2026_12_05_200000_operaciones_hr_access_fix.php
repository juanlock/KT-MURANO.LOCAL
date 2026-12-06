<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fix of 2026_12_04_170000_operaciones_hr_access (user, 2026-12-05: "en producción no lo está"). The permissions were
 * given, but Operaciones still did not see either screen:
 *  - the Personal tab: roles.dashboard_tabs (the role's own tab list) did not include transport_hr;
 *  - the employees form: menu_hide:hrm (2026_11_28_110000) still hid the RRHH menu group from the role.
 * By name, idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roles = DB::table('roles')->where('name', 'Operaciones')->whereNull('deleted_at')->get(['id', 'dashboard_tabs']);
        $hasTabs = Schema::hasColumn('roles', 'dashboard_tabs');
        foreach ($roles as $role) {
            if ($hasTabs) {
                $tabs = json_decode((string) $role->dashboard_tabs, true);
                if (is_array($tabs) && $tabs && ! in_array('transport_hr', $tabs, true)) {
                    $tabs[] = 'transport_hr';
                    DB::table('roles')->where('id', $role->id)->update(['dashboard_tabs' => json_encode($tabs)]);
                }
            }
        }
        $hide = DB::table('permissions')->where('name', 'menu_hide:hrm')->pluck('id');
        DB::table('permission_role')->whereIn('role_id', $roles->pluck('id'))->whereIn('permission_id', $hide)->delete();
    }

    public function down(): void
    {
        // Access asked by the user; not taken back automatically.
    }
};
