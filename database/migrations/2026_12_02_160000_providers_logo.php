<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A supplier's logo (user, 2026-12-02: the supplier's card as a modal from Proveedores -- "editar su información general
 * como teléfono, contacto, dirección, RUC y logo"). Path relative to public/ (files/company_{id}/suppliers/...). Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('providers', 'logo')) {
            Schema::table('providers', fn (Blueprint $t) => $t->string('logo', 255)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('providers', 'logo')) {
            Schema::table('providers', fn (Blueprint $t) => $t->dropColumn('logo'));
        }
    }
};
