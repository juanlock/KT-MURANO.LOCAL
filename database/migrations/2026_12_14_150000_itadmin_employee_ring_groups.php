<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin employees as HTD-IT (2026-12-14): the phone ring groups a person belongs to ("Group", ';'-separated). Safe twice. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('it_employee_info') && ! Schema::hasColumn('it_employee_info', 'ring_groups')) {
            Schema::table('it_employee_info', fn (Blueprint $t) => $t->string('ring_groups', 2000)->nullable()->after('ext'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('it_employee_info', 'ring_groups')) {
            Schema::table('it_employee_info', fn (Blueprint $t) => $t->dropColumn('ring_groups'));
        }
    }
};
