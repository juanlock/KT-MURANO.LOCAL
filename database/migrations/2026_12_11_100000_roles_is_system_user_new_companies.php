<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 2026-12-11: companies created after 2026-12-08 got their IT Admin / Manager roles without
 * roles.is_system_user, so their IT Admin could not sign in with the email (Guimac Garden
 * Services, Guimac Transporte). Same rule as 2026_12_08_200000; safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->whereIn('name', ['SuperAdmin', 'IT Admin', 'Manager', 'Director', 'Operaciones', 'Supervisor Call Center'])
            ->whereNull('deleted_at')->where('is_system_user', 0)->update(['is_system_user' => 1]);
    }

    public function down(): void
    {
    }
};
