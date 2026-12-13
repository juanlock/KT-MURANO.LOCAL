<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin VPN tunnels as HTD-IT: the record's Source column (where the data came from). Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('it_vpn_tunnels') && ! Schema::hasColumn('it_vpn_tunnels', 'source_note')) {
            Schema::table('it_vpn_tunnels', fn (Blueprint $t) => $t->text('source_note')->nullable()->after('notes'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('it_vpn_tunnels', 'source_note')) {
            Schema::table('it_vpn_tunnels', fn (Blueprint $t) => $t->dropColumn('source_note'));
        }
    }
};
