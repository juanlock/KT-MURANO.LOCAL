<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * System users (user's rule, 2026-12-08): a role marked "Usuario de sistema" (the people who run Murano: SuperAdmin,
 * IT Admin, Manager, Director...) signs in with its username OR its email; every other role (employees, pilots,
 * customers, suppliers, sales agents, online store, info / website / helpdesk) signs in with the username only and uses
 * the email for "forgot password". Safe to run twice; by role name, never by id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('roles', 'is_system_user')) {
            Schema::table('roles', function ($t) {
                $t->boolean('is_system_user')->default(false)->after('dashboard_tabs');
            });
        }
        DB::table('roles')->whereIn('name', ['SuperAdmin', 'IT Admin', 'Manager', 'Director', 'Operaciones', 'Supervisor Call Center'])
            ->where('is_system_user', 0)->update(['is_system_user' => 1]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('roles', 'is_system_user')) {
            Schema::table('roles', fn ($t) => $t->dropColumn('is_system_user'));
        }
    }
};
