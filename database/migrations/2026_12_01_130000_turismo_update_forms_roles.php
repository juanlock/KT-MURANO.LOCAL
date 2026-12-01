<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Turismo Cautivo's update forms (user, 2026-12-01: "IT Admin, Director, Administrador y Operaciones pueden ejecutar los
 * formularios de actualización, solo esos roles"): Integración -> Jelaf automático / Producción AuraSoft
 * (transport_aurasoft_import) and Combustible Repsol (transport_fuel_import) for the roles IT Admin, Director, Manager
 * (Mayte, Administración) and Operaciones of the company; taken away from any other role of it. By names; safe twice.
 */
return new class extends Migration
{
    private const PERMS = ['transport_aurasoft_import', 'transport_fuel_import'];

    private const ROLES = ['IT Admin', 'Director', 'Manager', 'Operaciones'];

    public function up(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if (! $cid) {
            return;
        }
        $perms = DB::table('permissions')->whereIn('name', self::PERMS)->pluck('id');
        $roles = DB::table('roles')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'name']);
        foreach ($roles as $r) {
            if (in_array($r->name, self::ROLES, true)) {
                foreach ($perms as $pid) {
                    // permission_role has no unique key: insert only when missing, and leave a single row.
                    $ids = DB::table('permission_role')->where('role_id', $r->id)->where('permission_id', $pid)->orderBy('id')->pluck('id');
                    if ($ids->isEmpty()) {
                        DB::table('permission_role')->insert(['permission_id' => $pid, 'role_id' => $r->id]);
                    } elseif ($ids->count() > 1) {
                        DB::table('permission_role')->whereIn('id', $ids->slice(1)->all())->delete();
                    }
                }
            } else {
                DB::table('permission_role')->where('role_id', $r->id)->whereIn('permission_id', $perms)->delete();
            }
        }
    }

    public function down(): void
    {
        // Nothing: the permissions before were IT Admin / Manager (both) and Director (fuel only).
    }
};
