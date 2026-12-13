<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin locations as HTD-IT (2026-12-12): Main phone (the number support calls) and Billing address. Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('it_locations', function (Blueprint $t) {
            if (! Schema::hasColumn('it_locations', 'main_phone')) {
                $t->string('main_phone', 40)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('it_locations', 'billing_address')) {
                $t->text('billing_address')->nullable()->after('address');
            }
        });
    }

    public function down(): void
    {
    }
};
