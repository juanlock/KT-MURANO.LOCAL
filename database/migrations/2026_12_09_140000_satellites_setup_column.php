<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Satellite installation wizard (Companies -> SATÉLITE, user's request 2026-12-09): what was chosen for the company's
 * PC -- web server (xampp / wamp / iis), its name, IP and folder, which database server -- kept so the guide, the
 * config files and the commands come out the same next time. Never a password (those stay in db_pass_enc / nowhere).
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('satellites') && ! Schema::hasColumn('satellites', 'setup')) {
            Schema::table('satellites', function (Blueprint $t) {
                $t->text('setup')->nullable()->after('db_pass_enc');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('satellites') && Schema::hasColumn('satellites', 'setup')) {
            Schema::table('satellites', fn (Blueprint $t) => $t->dropColumn('setup'));
        }
    }
};
