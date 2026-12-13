<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin <- HTD-IT (2026-12-12): an IP network's fields HTD-IT has and Murano lacked. linked_asset_id = the Firewall
 * (HTD's linkedAssetID); managed_by_asset_id = "Device linked" (who configures it, empty = the firewall); the DHCP server
 * and its options; Internet access through the firewall (all its ISPs / one = isp_id / none); where the record came from.
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('it_networks', function (Blueprint $t) {
            if (! Schema::hasColumn('it_networks', 'managed_by_asset_id')) {
                $t->unsignedBigInteger('managed_by_asset_id')->nullable()->after('linked_asset_id');
            }
            if (! Schema::hasColumn('it_networks', 'dhcp_server_asset_id')) {
                $t->unsignedBigInteger('dhcp_server_asset_id')->nullable()->after('dhcp_end');
            }
            if (! Schema::hasColumn('it_networks', 'dhcp_options')) {
                $t->string('dhcp_options', 255)->nullable()->after('dhcp_end');
            }
            if (! Schema::hasColumn('it_networks', 'isp_mode')) {
                $t->string('isp_mode', 10)->nullable()->after('isp_id');            // all | one | none
            }
            if (! Schema::hasColumn('it_networks', 'source_note')) {
                $t->text('source_note')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('it_networks', function (Blueprint $t) {
            foreach (['managed_by_asset_id', 'dhcp_server_asset_id', 'dhcp_options', 'isp_mode', 'source_note'] as $c) {
                if (Schema::hasColumn('it_networks', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
