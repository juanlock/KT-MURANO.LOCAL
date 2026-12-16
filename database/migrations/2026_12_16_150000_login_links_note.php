<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sign-in links (user, 2026-12-16): a reference text per link, typed when it is made in Company logins, to know which
 * phone or tablet uses it ("Celular de Julio", "Tablet counter Chiclayo"). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('login_links') && ! Schema::hasColumn('login_links', 'note')) {
            Schema::table('login_links', function (Blueprint $t) {
                $t->string('note', 80)->nullable()->after('kind');
            });
        }
    }

    public function down(): void {}
};
