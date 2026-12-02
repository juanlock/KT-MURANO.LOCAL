<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The ID card's code (user, 2026-12-02: "el código de barras debe ser un número largo, se usará como método de
 * autenticación único: una clave alfanumérica sin símbolos"): employees.badge_code, 14 characters from an alphabet
 * without look-alikes (no 0/O, 1/I/L), unique install-wide, made when the card is first printed (App\Support\Badges).
 * Never shown as text -- only as the card's barcode. Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'badge_code')) {
            Schema::table('employees', function (Blueprint $t) {
                $t->string('badge_code', 20)->nullable()->unique();
                $t->timestamp('badge_issued_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'badge_code')) {
            Schema::table('employees', function (Blueprint $t) {
                $t->dropUnique(['badge_code']);
                $t->dropColumn(['badge_code', 'badge_issued_at']);
            });
        }
    }
};
