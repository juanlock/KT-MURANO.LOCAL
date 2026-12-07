<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * HRM -> "Plantillas de contratos" (user, 2026-12-07: "haz otro formulario en donde le permita al usuario editar los
 * templates"): the menu entry's Spanish name. "Contratos de empleados" now lists the RRHH contracts (hr_contracts).
 * By key, safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['Contract_Templates' => ['Contract Templates', 'Plantillas de contratos']] as $key => [$en, $es]) {
            if (DB::table('translations')->where('key', $key)->exists()) {
                DB::table('translations')->where('key', $key)->update(['en' => $en, 'es' => $es, 'updated_at' => now()]);
            } else {
                DB::table('translations')->insert(['key' => $key, 'is_default' => 1, 'en' => $en, 'es' => $es, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
    }
};
