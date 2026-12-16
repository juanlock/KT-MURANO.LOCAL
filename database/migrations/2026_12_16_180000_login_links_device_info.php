<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the Company logins info modal shows about the device that claimed a link (user, 2026-12-16: "la IP, nombre de la
 * PC o iPad o más información"): the device's details (system and version, browser, model, screen, language, time zone)
 * and the IP of its latest use. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('login_links')) {
            return;
        }
        Schema::table('login_links', function (Blueprint $t) {
            if (! Schema::hasColumn('login_links', 'device_info')) {
                $t->text('device_info')->nullable()->after('device_name');
            }
            if (! Schema::hasColumn('login_links', 'last_ip')) {
                $t->string('last_ip', 45)->nullable()->after('last_used_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('login_links', function (Blueprint $t) {
            foreach (['device_info', 'last_ip'] as $c) {
                if (Schema::hasColumn('login_links', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
