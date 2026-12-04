<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sign-in links per device (user's request, 2026-12-04, Julio uses a phone and a tablet): a login can have MORE than one
 * live link, each bound to its own device, split into phone and tablet. The `kind` column tells them apart. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('login_links') && ! Schema::hasColumn('login_links', 'kind')) {
            Schema::table('login_links', function (Blueprint $t) {
                $t->string('kind', 10)->default('phone')->after('user_id');   // phone | tablet
            });
        }
    }

    public function down(): void {}
};
