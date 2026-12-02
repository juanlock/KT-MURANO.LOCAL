<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The payroll's "CONDICIÓN LABORAL" (PLANILLA / ...), shown in the employees list (user, 2026-12-02: the list with the
 * payroll's columns). Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'labor_condition')) {
            Schema::table('employees', fn (Blueprint $t) => $t->string('labor_condition', 40)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'labor_condition')) {
            Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('labor_condition'));
        }
    }
};
