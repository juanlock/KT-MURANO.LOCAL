<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin Firewall VPN users as HTD-IT: the user's password is a Passwords-vault entry (category "VPN client"). Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('it_vpn_users') && ! Schema::hasColumn('it_vpn_users', 'credential_id')) {
            Schema::table('it_vpn_users', fn (Blueprint $t) => $t->unsignedBigInteger('credential_id')->nullable()->after('ip_address'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('it_vpn_users', 'credential_id')) {
            Schema::table('it_vpn_users', fn (Blueprint $t) => $t->dropColumn('credential_id'));
        }
    }
};
