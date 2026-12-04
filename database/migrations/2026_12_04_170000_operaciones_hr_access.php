<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "Operaciones" role (Turismo) gets the Personal board tab and the employees form (user, 2026-12-04).
 * By name, idempotent: hr_board (Personal tab) + view/add/edit_employee (the employees form).
 */
return new class extends Migration
{
    private array $perms = ['hr_board', 'view_employee', 'add_employee', 'edit_employee'];

    public function up(): void
    {
        $roleIds = DB::table('roles')->where('name', 'Operaciones')->pluck('id');
        $hasTimestamps = Schema::hasColumn('permission_role', 'created_at');
        foreach ($roleIds as $rid) {
            foreach ($this->perms as $name) {
                $pid = DB::table('permissions')->where('name', $name)->value('id');
                if (! $pid) {
                    continue;
                }
                $exists = DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists();
                if (! $exists) {
                    DB::table('permission_role')->insert(array_merge(
                        ['role_id' => $rid, 'permission_id' => $pid],
                        $hasTimestamps ? ['created_at' => now(), 'updated_at' => now()] : []
                    ));
                }
            }
        }
    }

    public function down(): void
    {
        $roleIds = DB::table('roles')->where('name', 'Operaciones')->pluck('id');
        $pids = DB::table('permissions')->whereIn('name', $this->perms)->pluck('id');
        DB::table('permission_role')->whereIn('role_id', $roleIds)->whereIn('permission_id', $pids)->delete();
    }
};
