<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Satellite wizard (user's rule, 2026-12-09): the database server's root password is kept too, encrypted like the
 * user's (db_pass_enc), because support needs it later. Only the SuperAdmin's satellite screen shows it. Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('satellites') && ! Schema::hasColumn('satellites', 'root_pass_enc')) {
            Schema::table('satellites', fn (Blueprint $t) => $t->text('root_pass_enc')->nullable()->after('db_pass_enc'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('satellites') && Schema::hasColumn('satellites', 'root_pass_enc')) {
            Schema::table('satellites', fn (Blueprint $t) => $t->dropColumn('root_pass_enc'));
        }
    }
};
