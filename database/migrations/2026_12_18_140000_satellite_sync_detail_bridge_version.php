<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * SuperAdmin -> Satellite sync (user, 2026-12-18): each sync says how many records came new / changed / deleted and in
 * which tables; and Turismo's Jelaf bridge PC reports the version of its script (shown in its own tab). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('satellite_syncs', function (Blueprint $t) {
            if (! Schema::hasColumn('satellite_syncs', 'inserted')) {
                $t->unsignedInteger('inserted')->default(0)->after('received');
                $t->unsignedInteger('updated')->default(0)->after('inserted');
                $t->unsignedInteger('deleted')->default(0)->after('updated');
                $t->unsignedSmallInteger('tables')->default(0)->after('deleted');
                $t->string('tables_detail', 1000)->nullable()->after('tables');
            }
        });
        Schema::table('transport_jelaf_bridges', function (Blueprint $t) {
            if (! Schema::hasColumn('transport_jelaf_bridges', 'version')) {
                $t->string('version', 40)->nullable()->after('last_pc');
            }
        });
    }

    public function down(): void
    {
    }
};
