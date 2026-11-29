<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * IT Admin, phase 2 (2026-11-29, from HTD-IT): ISP connections (with their public IPs), VPN tunnels and client-VPN users,
 * IT services by area (1 Internet, 2 Telephony, 3 Network & Systems, 4 Services / Providers) with their contacts, rooms,
 * the gallery of each location (private photos), home networks (it_networks of type LAN-HOME + the person and address), and
 * a basic providers table the ISP lines and services point to (branches / contacts come with phase 3). Safe to run twice.
 */
return new class extends Migration
{
    private const TEXTS = [
        'IT_Providers' => ['Providers', 'Proveedores'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('it_providers')) {
            Schema::create('it_providers', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 191);
                $t->string('service_type', 100)->nullable();
                $t->string('phone', 60)->nullable();
                $t->string('email', 191)->nullable();
                $t->string('website', 255)->nullable();
                $t->string('support_phone', 100)->nullable();
                $t->string('support_email', 191)->nullable();
                $t->string('account_number', 191)->nullable();
                $t->text('address')->nullable();
                $t->text('notes')->nullable();
                $t->string('status', 20)->default('Active');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_isp_connections')) {
            Schema::create('it_isp_connections', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->nullable()->index();
                $t->unsignedBigInteger('provider_id')->nullable();
                $t->unsignedBigInteger('firewall_asset_id')->nullable();
                $t->unsignedBigInteger('router_asset_id')->nullable();
                $t->string('handoff_mode', 10)->nullable();                 // direct | router (modem / router of the ISP before the firewall)
                $t->string('name', 191);
                $t->string('role', 20)->default('Primary');                 // Primary | Backup | Failover
                $t->string('connection_type', 30)->nullable();
                $t->string('account_number', 191)->nullable();
                $t->string('account_email', 191)->nullable();
                $t->string('account_phone', 60)->nullable();
                $t->string('circuit_id', 191)->nullable();
                $t->unsignedInteger('bandwidth_down')->nullable();          // Mbps
                $t->unsignedInteger('bandwidth_up')->nullable();
                $t->boolean('dynamic_ip')->default(false);
                $t->string('wan_ip', 45)->nullable();
                $t->unsignedTinyInteger('wan_cidr')->nullable();
                $t->string('public_ip', 45)->nullable();
                $t->string('wan_gateway', 45)->nullable();
                $t->string('static_block', 45)->nullable();
                $t->unsignedTinyInteger('static_block_cidr')->nullable();
                $t->string('dns1', 45)->nullable();
                $t->string('dns2', 45)->nullable();
                $t->string('portal_url', 255)->nullable();
                $t->date('install_date')->nullable();
                $t->string('contract_term', 100)->nullable();
                $t->date('contract_end')->nullable();
                $t->decimal('monthly_cost', 10, 2)->nullable();
                $t->string('status', 20)->default('Active');
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_isp_ips')) {
            Schema::create('it_isp_ips', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('isp_id')->index();
                $t->string('ip', 45);
                $t->string('label', 150)->nullable();
                $t->unsignedBigInteger('asset_id')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_vpn_tunnels')) {
            Schema::create('it_vpn_tunnels', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 191);
                $t->string('status', 20)->default('Active');
                $t->string('tunnel_type', 60)->nullable();
                foreach (['a', 'b'] as $s) {
                    $t->unsignedBigInteger("{$s}_location_id")->nullable();
                    $t->unsignedBigInteger("{$s}_firewall_asset_id")->nullable();
                    $t->unsignedBigInteger("{$s}_isp_id")->nullable();
                    $t->string("{$s}_public_ip", 45)->nullable();
                    $t->string("{$s}_label", 191)->nullable();              // the other end when it is not ours (a partner / provider)
                    $t->text("{$s}_network_ids")->nullable();               // JSON: it_networks ids behind that end
                    $t->text("{$s}_networks_text")->nullable();             // free text for an end that is not ours
                }
                foreach (['p1_encryption', 'p1_hash', 'p1_dh_group', 'p1_lifetime', 'p2_encryption', 'p2_hash', 'p2_pfs', 'p2_lifetime'] as $c) {
                    $t->string($c, 60)->nullable();
                }
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_vpn_users')) {
            Schema::create('it_vpn_users', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('firewall_asset_id');
                $t->unsignedInteger('employee_id')->nullable();
                $t->string('name', 191)->nullable();
                $t->string('username', 191);
                $t->string('ip_mode', 10)->default('dhcp');                 // dhcp | static
                $t->string('ip_address', 45)->nullable();
                $t->string('status', 20)->default('Active');
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_services')) {
            Schema::create('it_services', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->nullable();          // null = the whole company
                $t->unsignedBigInteger('provider_id')->nullable();
                $t->string('name', 191);
                $t->string('category', 60)->nullable();
                $t->string('area', 12)->nullable();                         // internet | telephony | systems | building (from the category)
                $t->text('description')->nullable();
                $t->string('support_phone', 191)->nullable();
                $t->string('support_email', 191)->nullable();
                $t->string('ticket_url', 255)->nullable();
                $t->string('portal_url', 255)->nullable();
                $t->string('account_number', 191)->nullable();
                $t->decimal('cost', 12, 2)->nullable();
                $t->string('billing_frequency', 30)->nullable();
                $t->date('contract_start')->nullable();
                $t->date('contract_end')->nullable();
                $t->string('contract_term', 60)->nullable();
                $t->boolean('auto_renew')->default(false);
                $t->string('cancellation_notice', 100)->nullable();
                $t->string('contract_number', 191)->nullable();
                $t->text('notes')->nullable();
                $t->string('status', 20)->default('Active');
                $t->timestamps();
                $t->index(['company_id', 'area']);
            });
        }
        if (! Schema::hasTable('it_service_contacts')) {
            Schema::create('it_service_contacts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('service_id')->index();
                $t->string('name', 191)->nullable();
                $t->string('role', 100)->nullable();
                $t->string('phone', 100)->nullable();
                $t->string('ivr', 191)->nullable();
                $t->string('email', 191)->nullable();
                $t->unsignedSmallInteger('sort_order')->default(0);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_rooms')) {
            Schema::create('it_rooms', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->index();
                $t->string('name', 120);
                $t->string('kind', 10)->default('other');                   // main | it | storage | other
                $t->string('status', 10)->default('Active');
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_photos')) {
            Schema::create('it_photos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->index();
                $t->unsignedBigInteger('room_id')->nullable();
                $t->unsignedBigInteger('asset_id')->nullable();
                $t->string('path', 255);                                    // files/company_{id}/itadmin/gallery/... (private)
                $t->string('caption', 191)->nullable();
                $t->string('hash', 40)->nullable();
                $t->unsignedInteger('uploaded_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasColumn('it_assets', 'room_id')) {
            Schema::table('it_assets', fn (Blueprint $t) => $t->unsignedBigInteger('room_id')->nullable()->after('location_id'));
        }
        Schema::table('it_networks', function (Blueprint $t) {
            if (! Schema::hasColumn('it_networks', 'isp_id')) {
                $t->unsignedBigInteger('isp_id')->nullable()->after('linked_asset_id');     // a WAN segment rides on an ISP line
            }
            if (! Schema::hasColumn('it_networks', 'home_employee_id')) {
                $t->unsignedInteger('home_employee_id')->nullable()->after('isp_id');      // LAN-HOME: whose home network
                $t->text('home_address')->nullable()->after('home_employee_id');
                $t->string('home_phone', 60)->nullable()->after('home_address');
                $t->string('home_isp', 100)->nullable()->after('home_phone');
            }
        });

        foreach (self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
        }
    }

    public function down(): void
    {
        foreach (['it_photos', 'it_rooms', 'it_service_contacts', 'it_services', 'it_vpn_users', 'it_vpn_tunnels', 'it_isp_ips', 'it_isp_connections', 'it_providers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
