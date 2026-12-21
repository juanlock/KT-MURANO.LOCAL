<?php

namespace App\Services\DemoData\Modules;

use App\Services\DemoData\DemoContext;
use App\Services\DemoData\DemoModule;
use App\Support\ItAdmin\MacVendor;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin examples (user's request 2026-11-29: "agrega un demo a este módulo"): a small company network in two locations --
 * the main office and a branch -- with everything the module shows: providers, ISP lines (primary + backup), networks (LAN,
 * VoIP VLAN, guest Wi-Fi, WAN, a home network), devices with MACs / IPs / uplinks, rooms, a site-to-site VPN and VPN users,
 * IT services in the 4 areas, licenses, purchases, vault entries (obviously fake passwords "Demo-..."), knowledge-base articles,
 * applications and one uploaded network scan waiting for review. Texts in the company's language. Every row is tagged
 * (Demo Data -> reset removes it).
 */
class ItAdminModule extends DemoModule
{
    private DemoContext $ctx;

    private bool $es = false;

    public function key(): string
    {
        return 'itadmin';
    }

    public function label(): string
    {
        return 'IT Admin';
    }

    public function dataTables(): array
    {
        return ['it_locations', 'it_networks', 'it_assets'];
    }

    public function requiredTables(): array
    {
        return ['it_locations', 'it_networks', 'it_assets', 'it_asset_macs', 'it_isp_connections', 'it_services', 'it_credentials', 'it_kb_articles', 'it_applications'];
    }

    private function t(string $en, string $es): string
    {
        return $this->es ? $es : $en;
    }

    private function ins(string $table, array $row): int
    {
        return $this->ctx->insert($table, $row);
    }

    public function generate(DemoContext $ctx): array
    {
        $this->ctx = $ctx;
        $this->es = (string) DB::table('settings')->where('company_id', $ctx->companyId)->whereNull('deleted_at')->value('default_language') !== 'en';
        $now = Carbon::now();
        $employees = DB::table('employees')->where('company_id', $ctx->companyId)->whereNull('deleted_at')->orderBy('id')->limit(12)->pluck('id')->all();
        $emp = fn ($i) => $employees ? $employees[$i % count($employees)] : null;
        $enc = fn ($v) => Crypt::encryptString($v);

        // ---- locations and rooms
        $main = $this->ins('it_locations', ['name' => $this->t('Main office', 'Oficina principal'), 'code' => 'Main', 'address' => $this->t('100 Main St, 3rd floor', 'Av. Principal 100, piso 3'),
            'phone' => '+51 1 6000000', 'manager_employee_id' => $emp(0), 'sort_order' => 10, 'status' => 'Active']);
        $north = $this->ins('it_locations', ['name' => $this->t('North branch', 'Sucursal Norte'), 'code' => 'North', 'address' => $this->t('25 North Ave', 'Calle Norte 25'),
            'phone' => '+51 1 6000100', 'manager_employee_id' => $emp(1), 'sort_order' => 20, 'status' => 'Active']);
        $rooms = [];
        foreach ([[$main, $this->t('IT room', 'Cuarto de TI'), 'it'], [$main, $this->t('Reception', 'Recepción'), 'main'], [$main, $this->t('Storage', 'Almacén'), 'storage'],
            [$north, $this->t('Rack closet', 'Gabinete de rack'), 'it']] as [$loc, $name, $kind]) {
            $rooms[$name] = $this->ins('it_rooms', ['location_id' => $loc, 'name' => $name, 'kind' => $kind, 'status' => 'Active']);
        }
        $itRoom = $rooms[$this->t('IT room', 'Cuarto de TI')];

        // ---- providers (every area, HTD-IT's unified Service type list; "Also provides"; MultiBranch = every location)
        $prov = [];
        $code = 0;
        foreach ([
            // key, name, type, phone, mail, also provides, multibranch
            ['isp1', $this->t('FiberNet', 'FibraNet'), 'Internet', '0800-11111', 'soporte@fibranet.example', 'Voice / Phone lines, Cable TV', true],
            ['isp2', $this->t('MobileAir 4G', 'MóvilAire 4G'), 'Internet Air / 5G', '0800-22222', 'empresas@movilaire.example', 'Cell phones / Mobile lines', true],
            ['mpls', 'MetroLink Carrier', 'Private circuit (MPLS / Metro-E)', '0800-24680', 'noc@metrolink.example', null, false],
            ['ms', 'Microsoft', 'Software / Licensing', '0800-33333', 'partner@microsoft.example', 'E-mail / Archiving, Cloud / Backup / Storage', true],
            ['net', $this->t('SecureNet Partners', 'Redes Seguras SAC'), 'Network / Firewall support', '01-4440000', 'noc@redesseguras.example', 'Antivirus / Security, Hardware vendor / Supplies', true],
            ['voip', $this->t('VoiceCloud', 'VozNube'), 'Phone system', '01-5550000', 'ayuda@voznube.example', 'Voice / Phone lines, Video conferencing', true],
            ['ac', $this->t('CoolAir Services', 'Clima Frío EIRL'), 'Facilities maintenance (A/C…)', '987654321', 'servicio@climafrio.example', null, false],
            ['msp', $this->t('HelpDesk Pro', 'Soporte Total SAC'), 'IT support / Managed services', '01-7071000', 'mesa@soportetotal.example', 'Hardware vendor / Supplies', true],
            ['dell', 'Dell Technologies', 'Hardware vendor / Supplies', '0800-50505', 'ventas@dell.example', null, true],
            ['print', $this->t('PrintSmart', 'ImprimeYa'), 'Printers / Copiers', '01-6162000', 'servicio@imprimeya.example', 'Hardware vendor / Supplies', true],
            ['eset', 'ESET', 'Antivirus / Security', '0800-37380', 'soporte@eset.example', null, true],
            ['cloud', 'BackupVault', 'Cloud / Backup / Storage', '0800-90901', 'help@backupvault.example', null, true],
            ['ssl', 'DomainHub', 'Certificates / SSL / Domains', '0800-77700', 'billing@domainhub.example', null, true],
            ['zoom', 'MeetNow', 'Video conferencing', '0800-66600', 'support@meetnow.example', null, true],
            ['market', 'MarketFeed', 'Market data', '0800-44400', 'clients@marketfeed.example', null, false],
            ['alarm', $this->t('Guardian Security', 'Guardián Seguridad'), 'Security / Alarm / Access control', '01-3303300', 'central@guardian.example', 'Cable TV', false],
            ['tv', $this->t('CityCable', 'CableCiudad'), 'Cable TV', '0800-12121', 'clientes@cableciudad.example', 'Internet', false],
            ['land', $this->t('Plaza Norte Building', 'Edificio Plaza Norte'), 'Building / Landlord', '01-2202200', 'administracion@plazanorte.example', null, false],
        ] as [$k, $name, $type, $phone, $mail, $also, $multi]) {
            $prov[$k] = $this->ins('it_providers', ['provider_code' => sprintf('PRV-%04d', ++$code), 'name' => $name, 'service_type' => $type, 'other_service_types' => $also,
                'phone' => $phone, 'main_phone' => $phone, 'support_phone' => $phone, 'support_email' => $mail, 'email' => $mail,
                'website' => 'https://www.' . explode('@', $mail)[1], 'account_number' => 'AC-' . (40100 + $code * 7),
                'account_rep' => $this->t('Account manager', 'Ejecutivo de cuenta'), 'rep_phone' => '+51 9' . (76000000 + $code * 1311),
                'sla' => in_array($k, ['isp1', 'mpls', 'net', 'msp'], true) ? '4 h' : null, 'status' => 'Active', 'all_locations' => $multi,
                'location_id' => $multi ? null : ($k === 'land' ? $north : $main),
                'monthly_cost' => [ 'isp1' => 320, 'isp2' => 45, 'mpls' => 610, 'msp' => 950, 'cloud' => 60, 'alarm' => 75, 'tv' => 40, 'land' => 2800 ][$k] ?? null,
                'contract_start' => $now->copy()->subMonths(8 + $code)->toDateString(),
                'contract_end' => in_array($k, ['isp1', 'net', 'msp', 'mpls', 'land'], true) ? $now->copy()->addMonths(3 + $code)->toDateString() : null,
                'auto_renew' => $code % 2 === 0, 'source_note' => 'Demo']);
        }
        foreach ([['isp1', $this->t('NOC 24x7', 'Centro de soporte 24x7'), '0800-11111', 'noc@fibranet.example'], ['net', 'Carlos Vega', '+51 987 100 200', 'cvega@redesseguras.example'],
            ['msp', $this->t('Service desk', 'Mesa de servicio'), '01-7071000', 'mesa@soportetotal.example'], ['voip', 'Ana Torres', '+51 987 300 400', 'atorres@voznube.example'],
            ['print', $this->t('Technician', 'Técnico'), '01-6162001', 'tecnico@imprimeya.example']] as [$k, $cn, $cp, $ce]) {
            $this->ins('it_provider_contacts', ['provider_id' => $prov[$k], 'location_id' => $main, 'name' => $cn, 'phone' => $cp, 'email' => $ce]);
        }
        $this->ins('it_provider_branches', ['provider_id' => $prov['isp1'], 'location_id' => $north, 'account_number' => 'FN-20931', 'bandwidth' => '200 Mbps', 'monthly_cost' => 180]);

        // ---- devices (a firewall, switches, APs, servers, computers, printers, phones, mobiles)
        $devices = [];
        $mac = function (string $prefix, int $n) {
            return MacVendor::normalize($prefix . str_pad(dechex($n), 6, '0', STR_PAD_LEFT));
        };
        $dev = function (string $tag, string $type, int $loc, array $extra = [], ?string $macPrefix = null, string $label = 'LAN') use (&$devices, $mac, $now) {
            static $n = 1;
            $details = $extra['_details'] ?? null;
            unset($extra['_details']);
            $id = $this->ins('it_assets', $extra + ['asset_tag' => $tag, 'type' => $type, 'location_id' => $loc, 'status' => 'Active', 'work_mode' => 'Office',
                'details' => json_encode($details ?? [], JSON_UNESCAPED_UNICODE), 'purchase_date' => $now->copy()->subMonths(10 + $n % 20)->toDateString(),
                'warranty_end' => $now->copy()->addMonths(($n % 5 === 0) ? -2 : 14 + $n % 12)->toDateString(), 'source_note' => 'Demo']);
            if ($macPrefix) {
                $this->ins('it_asset_macs', ['asset_id' => $id, 'mac' => $mac($macPrefix, 0x100 + $n), 'label' => $label]);
            }
            $n++;
            $devices[$tag] = $id;

            return $id;
        };

        // networks first (devices point to them)
        $nets = [];
        $net = function (string $key, int $loc, array $row) use (&$nets) {
            $nets[$key] = $this->ins('it_networks', $row + ['location_id' => $loc, 'status' => 'Active', 'is_wired' => true, 'is_wifi' => false, 'dhcp_enabled' => false]);

            return $nets[$key];
        };
        $net('lan', $main, ['name' => 'LAN ' . $this->t('Main', 'Principal'), 'network_address' => '192.168.10.0', 'cidr' => 24, 'type' => 'LAN', 'vlan' => '10',
            'gateway' => '192.168.10.1', 'dns1' => '192.168.10.10', 'dns2' => '1.1.1.1', 'dhcp_enabled' => true, 'dhcp_start' => '192.168.10.100', 'dhcp_end' => '192.168.10.200',
            'is_wifi' => true, 'wifi24_enabled' => true, 'wifi24_ssid' => 'OFICINA', 'wifi24_password' => Crypt::encryptString('Demo-Wifi-2026'),
            'wifi5_enabled' => true, 'wifi5_ssid' => 'OFICINA-5G', 'wifi5_password' => Crypt::encryptString('Demo-Wifi-2026')]);
        $net('voip', $main, ['name' => 'VoIP', 'network_address' => '192.168.20.0', 'cidr' => 24, 'type' => 'LAN', 'vlan' => '20', 'gateway' => '192.168.20.1', 'dhcp_enabled' => true,
            'dhcp_start' => '192.168.20.50', 'dhcp_end' => '192.168.20.150']);
        $net('guest', $main, ['name' => $this->t('Guest Wi-Fi', 'Wi-Fi Invitados'), 'network_address' => '10.10.50.0', 'cidr' => 24, 'type' => 'GUEST', 'vlan' => '50',
            'gateway' => '10.10.50.1', 'is_wired' => false, 'is_wifi' => true, 'dhcp_enabled' => true, 'dhcp_start' => '10.10.50.10', 'dhcp_end' => '10.10.50.250',
            'wifi24_enabled' => true, 'wifi24_ssid' => $this->t('GUESTS', 'INVITADOS'), 'wifi24_password' => Crypt::encryptString('Demo-Guest')]);
        $net('wan', $main, ['name' => 'WAN ' . $this->t('FiberNet', 'FibraNet'), 'network_address' => '200.48.10.8', 'cidr' => 29, 'type' => 'WAN', 'gateway' => '200.48.10.9']);
        $net('lan2', $north, ['name' => 'LAN ' . $this->t('North', 'Norte'), 'network_address' => '192.168.30.0', 'cidr' => 24, 'type' => 'LAN', 'gateway' => '192.168.30.1',
            'dhcp_enabled' => true, 'dhcp_start' => '192.168.30.100', 'dhcp_end' => '192.168.30.200', 'is_wifi' => true, 'wifi24_enabled' => true, 'wifi24_ssid' => 'NORTE',
            'wifi24_password' => Crypt::encryptString('Demo-Wifi-Norte')]);
        $net('home', $main, ['name' => $this->t('Home — remote accountant', 'Casa — contadora remota'), 'network_address' => '192.168.1.0', 'cidr' => 24, 'type' => 'LAN-HOME',
            'gateway' => '192.168.1.1', 'is_wifi' => true, 'home_employee_id' => $emp(2), 'home_address' => $this->t('12 Garden St', 'Jr. Los Jardines 12'), 'home_isp' => $this->t('Comcast Xfinity', 'Movistar')]);

        $fw = $dev('FW-MAIN', 'Firewall', $main, ['manufacturer' => 'Fortinet', 'model' => 'FortiGate 60F', 'serial_number' => 'FGT60F-DEMO001', 'ip_address' => '192.168.10.1',
            'ip_network_id' => $nets['lan'], 'wan_ip_address' => '200.48.10.10', 'wan_network_id' => $nets['wan'], 'room_id' => $itRoom, 'provider_id' => $prov['net'],
            '_details' => ['hostname' => 'fw-main', 'firmware_os' => 'FortiOS 7.4']], '00090F');
        $fw2 = $dev('FW-NORTH', 'Firewall', $north, ['manufacturer' => 'Fortinet', 'model' => 'FortiGate 40F', 'ip_address' => '192.168.30.1', 'ip_network_id' => $nets['lan2']], '00090F');
        DB::table('it_networks')->whereIn('id', [$nets['lan'], $nets['voip'], $nets['guest']])->update(['linked_asset_id' => $fw]);
        DB::table('it_networks')->where('id', $nets['lan2'])->update(['linked_asset_id' => $fw2]);
        $sw = $dev('SW-CORE', 'Switch', $main, ['manufacturer' => 'Aruba', 'model' => '2930F 48G PoE', 'mgmt_ip_address' => '192.168.10.2', 'mgmt_network_id' => $nets['lan'],
            'uplink_asset_id' => $fw, 'uplink_medium' => 'Copper', 'room_id' => $itRoom, 'details' => json_encode(['eth_ports' => 48, 'fx_ports' => 4])], '000B86', 'MGMT');
        DB::table('it_assets')->where('id', $sw)->update(['details' => json_encode(['hostname' => 'sw-core', 'eth_ports' => 48, 'fx_ports' => 4])]);
        foreach ([1, 2] as $i) {
            $dev("AP-0$i", 'Access Point', $main, ['manufacturer' => 'Ubiquiti', 'model' => 'U6 Pro', 'ip_address' => "192.168.10.1$i", 'ip_network_id' => $nets['lan'],
                'uplink_asset_id' => $sw, 'uplink_medium' => 'Copper'], '245A4C');
        }
        $dev('SW-NORTH', 'Switch', $north, ['manufacturer' => 'TP-Link', 'model' => 'TL-SG1016', 'no_ip' => true, 'uplink_asset_id' => $fw2, 'uplink_medium' => 'Copper']);
        $srv = $dev('SRV-01', 'Server', $main, ['manufacturer' => 'Dell', 'model' => 'PowerEdge T350', 'ip_address' => '192.168.10.10', 'ip_network_id' => $nets['lan'],
            'uplink_asset_id' => $sw, 'room_id' => $itRoom], '14187D');
        DB::table('it_assets')->where('id', $srv)->update(['details' => json_encode(['hostname' => 'srv-01', 'firmware_os' => 'Windows Server 2022'])]);
        $dev('NAS-01', 'Server', $main, ['manufacturer' => 'Synology', 'model' => 'DS923+', 'ip_address' => '192.168.10.11', 'ip_network_id' => $nets['lan'], 'uplink_asset_id' => $sw, 'room_id' => $itRoom], '001132');
        $pcs = [];
        foreach (range(1, 8) as $i) {
            $loc = $i <= 6 ? $main : $north;
            $id = $dev(sprintf('PC-%02d', $i), 'Computer', $loc, ['manufacturer' => $i % 2 ? 'Dell' : 'HP', 'model' => $i % 2 ? 'OptiPlex 7010' : 'EliteBook 840 G9',
                'serial_number' => 'SN' . (73400 + $i), 'ip_address' => ($loc === $main ? '192.168.10.' : '192.168.30.') . (20 + $i), 'ip_network_id' => $loc === $main ? $nets['lan'] : $nets['lan2'],
                'employee_id' => $emp($i), 'work_mode' => $i === 8 ? 'Home' : 'Office'], $i % 2 ? 'B8CEF6' : '3C5282');
            DB::table('it_assets')->where('id', $id)->update(['details' => json_encode(['subtype' => $i % 2 ? 'Desktop' : 'Laptop', 'hostname' => strtolower(sprintf('pc-%02d', $i)),
                'cpu' => 'Intel Core i5', 'ram_gb' => 16, 'os' => 'Windows 11 Pro', 'ip_type' => 'DHCP', 'antivirus' => 'ESET'])]);
            $pcs[] = $id;
        }
        // Two devices with the same IP: the IP list and the dashboard show it as a duplicate.
        DB::table('it_assets')->where('id', $pcs[5])->update(['ip_address' => '192.168.10.25']);
        $dev('PRN-01', 'Printer', $main, ['manufacturer' => 'HP', 'model' => 'LaserJet Pro M404', 'ip_address' => '192.168.10.40', 'ip_network_id' => $nets['lan'], 'room_id' => $rooms[$this->t('Reception', 'Recepción')]], '3C2AF4');
        foreach ([1, 2, 3] as $i) {
            $id = $dev("TEL-0$i", 'Phone', $main, ['manufacturer' => 'Yealink', 'model' => 'T43U', 'ip_address' => '192.168.20.' . (60 + $i), 'ip_network_id' => $nets['voip'], 'employee_id' => $emp($i)], '805EC0', 'Phone');
            DB::table('it_assets')->where('id', $id)->update(['details' => json_encode(['extension' => (string) (100 + $i)])]);
        }
        foreach ([1, 2] as $i) {
            $id = $dev("MOB-0$i", 'Mobile Phone', $main, ['manufacturer' => 'Samsung', 'model' => 'Galaxy A55', 'employee_id' => $emp($i + 3), 'work_mode' => 'Mobile']);
            DB::table('it_assets')->where('id', $id)->update(['details' => json_encode(['phone_number' => '+51 9' . (87000000 + $i), 'carrier' => $this->t('MobileAir', 'MóvilAire')])]);
        }
        $dev('TV-SALA', 'TV / Display', $main, ['manufacturer' => 'LG', 'model' => '55UR8750', 'details' => json_encode(['display_use' => $this->t('Meeting room', 'Sala de reuniones')])]);
        // A device on the home network.
        $dev('PC-HOME', 'Computer', $main, ['manufacturer' => 'Lenovo', 'model' => 'ThinkPad E14', 'ip_address' => '192.168.1.20', 'ip_network_id' => $nets['home'], 'work_mode' => 'Home', 'employee_id' => $emp(2)]);

        // IP history: every IP given above starts as "assigned" by the demo.
        foreach (DB::table('it_assets')->whereIn('id', array_values($devices))->get() as $a) {
            foreach (['lan' => ['ip_address', 'ip_network_id'], 'wifi' => ['wifi_ip_address', 'wifi_network_id'], 'wan' => ['wan_ip_address', 'wan_network_id'], 'mgmt' => ['mgmt_ip_address', 'mgmt_network_id']] as $iface => [$ipc, $nc]) {
                if ($a->$ipc) {
                    $this->ins('it_ip_history', ['ip' => $a->$ipc, 'network_id' => $a->$nc, 'asset_id' => $a->id, 'asset_tag' => $a->asset_tag, 'event' => 'assigned', 'interface' => $iface,
                        'source' => 'Demo', 'first_at' => $a->purchase_date ?: $now, 'last_at' => $a->purchase_date ?: $now, 'times_seen' => 1]);
                }
            }
        }

        // ---- the devices' providers (who sold / supports them): firewalls, servers, printers, PCs, phones
        $cidQ = fn () => DB::table('it_assets')->where('company_id', $this->ctx->companyId)->whereNull('provider_id');
        $cidQ()->where('type', 'Firewall')->update(['provider_id' => $prov['net']]);
        $cidQ()->where('type', 'Server')->update(['provider_id' => $prov['dell']]);
        $cidQ()->where('type', 'Printer')->update(['provider_id' => $prov['print']]);
        $cidQ()->where('type', 'Computer')->where('manufacturer', 'Dell')->update(['provider_id' => $prov['dell']]);
        $cidQ()->where('type', 'Phone')->update(['provider_id' => $prov['voip']]);
        $cidQ()->whereIn('type', ['Switch', 'Access Point'])->update(['provider_id' => $prov['msp']]);

        // ---- ISP lines, VPN
        $isp1 = $this->ins('it_isp_connections', ['location_id' => $main, 'provider_id' => $prov['isp1'], 'firewall_asset_id' => $fw, 'handoff_mode' => 'direct',
            'name' => $this->t('FiberNet 500', 'FibraNet 500'), 'role' => 'Primary', 'connection_type' => 'Fiber', 'account_number' => 'FN-10220', 'circuit_id' => 'CIR-88412',
            'bandwidth_down' => 500, 'bandwidth_up' => 500, 'wan_ip' => '200.48.10.10', 'wan_cidr' => 29, 'public_ip' => '200.48.10.10', 'wan_gateway' => '200.48.10.9',
            'static_block' => '200.48.10.8', 'static_block_cidr' => 29, 'install_date' => $now->copy()->subYears(2)->toDateString(), 'contract_term' => $this->t('36 months', '36 meses'),
            'contract_end' => $now->copy()->addMonths(4)->toDateString(), 'monthly_cost' => 320, 'status' => 'Active']);
        $this->ins('it_isp_ips', ['isp_id' => $isp1, 'ip' => '200.48.10.11', 'label' => 'VPN', 'asset_id' => $fw]);
        DB::table('it_networks')->where('id', $nets['wan'])->update(['isp_id' => $isp1]);
        $this->ins('it_isp_connections', ['location_id' => $main, 'provider_id' => $prov['isp2'], 'firewall_asset_id' => $fw, 'name' => $this->t('MobileAir 4G backup', 'MóvilAire 4G respaldo'),
            'role' => 'Backup', 'connection_type' => 'LTE', 'bandwidth_down' => 50, 'bandwidth_up' => 20, 'dynamic_ip' => true, 'monthly_cost' => 45, 'status' => 'Active']);
        $isp3 = $this->ins('it_isp_connections', ['location_id' => $north, 'provider_id' => $prov['isp1'], 'firewall_asset_id' => $fw2, 'name' => $this->t('FiberNet 200', 'FibraNet 200'),
            'role' => 'Primary', 'connection_type' => 'Fiber', 'bandwidth_down' => 200, 'bandwidth_up' => 200, 'public_ip' => '190.12.40.5', 'monthly_cost' => 180,
            'contract_end' => $now->copy()->addMonths(9)->toDateString(), 'status' => 'Active']);
        $vpn = $this->ins('it_vpn_tunnels', ['name' => $this->t('Main ⇄ North', 'Principal ⇄ Norte'), 'status' => 'Active', 'tunnel_type' => 'IPsec IKEv2 — route-based (VTI)',
            'a_location_id' => $main, 'a_firewall_asset_id' => $fw, 'a_isp_id' => $isp1, 'a_public_ip' => '200.48.10.10', 'a_network_ids' => json_encode([$nets['lan'], $nets['voip']]),
            'b_location_id' => $north, 'b_firewall_asset_id' => $fw2, 'b_isp_id' => $isp3, 'b_public_ip' => '190.12.40.5', 'b_network_ids' => json_encode([$nets['lan2']]),
            'p1_encryption' => 'AES-256', 'p1_hash' => 'SHA-256', 'p1_dh_group' => 'Group 14', 'p1_lifetime' => '28800',
            'p2_encryption' => 'AES-256', 'p2_hash' => 'SHA-256', 'p2_pfs' => 'Group 14', 'p2_lifetime' => '3600']);
        foreach ([[1, 'jperez'], [8, 'mramos']] as [$i, $user]) {
            $this->ins('it_vpn_users', ['firewall_asset_id' => $fw, 'employee_id' => $emp($i), 'username' => $user, 'ip_mode' => 'dhcp', 'status' => 'Active']);
        }

        // ---- more branches (HTD's shape: ~8 locations), each with its LAN, firewall, switch, AP, PCs, printer, ISP line and a VPN to Main
        $branches = [
            ['South', $this->t('South branch', 'Sucursal Sur'), 40, 'Fiber', 300],
            ['East', $this->t('East branch', 'Sucursal Este'), 50, 'Cable', 200],
            ['West', $this->t('West branch', 'Sucursal Oeste'), 60, 'Fiber', 300],
            ['WH', $this->t('Warehouse', 'Almacén central'), 70, 'Cable', 100],
            ['Lab', $this->t('Service lab', 'Laboratorio de servicio'), 80, 'Fiber', 500],
            ['DT', $this->t('Downtown store', 'Tienda Centro'), 90, 'Air / 5G', 150],
        ];
        $extraLocs = 0;
        foreach ($branches as $b => [$code, $name, $oct, $ctype, $bw]) {
            $loc = $this->ins('it_locations', ['name' => $name, 'code' => $code, 'address' => (100 + $b * 37) . ' ' . $this->ctx->street(), 'phone' => $this->ctx->phone(),
                'manager_employee_id' => $emp(3 + $b), 'sort_order' => 30 + $b * 10, 'status' => 'Active']);
            $extraLocs++;
            $rack = $this->ins('it_rooms', ['location_id' => $loc, 'name' => $this->t('Rack closet', 'Gabinete de rack'), 'kind' => 'it', 'status' => 'Active']);
            $lan = $net("lan-$code", $loc, ['name' => "LAN $code", 'network_address' => "192.168.$oct.0", 'cidr' => 24, 'type' => 'LAN', 'gateway' => "192.168.$oct.1",
                'dns1' => '192.168.10.10', 'dhcp_enabled' => true, 'dhcp_start' => "192.168.$oct.100", 'dhcp_end' => "192.168.$oct.200", 'is_wifi' => true,
                'wifi24_enabled' => true, 'wifi24_ssid' => strtoupper($code), 'wifi24_password' => $enc("Demo-Wifi-$code")]);
            $bfw = $dev("FW-$code", 'Firewall', $loc, ['manufacturer' => 'Fortinet', 'model' => 'FortiGate 40F', 'ip_address' => "192.168.$oct.1", 'ip_network_id' => $lan,
                'room_id' => $rack, 'provider_id' => $prov['net'], '_details' => ['hostname' => strtolower("fw-$code"), 'firmware_os' => 'FortiOS 7.4']], '00090F');
            DB::table('it_networks')->where('id', $lan)->update(['linked_asset_id' => $bfw]);
            $bsw = $dev("SW-$code", 'Switch', $loc, ['manufacturer' => 'Aruba', 'model' => '1930 24G PoE', 'mgmt_ip_address' => "192.168.$oct.2", 'mgmt_network_id' => $lan,
                'uplink_asset_id' => $bfw, 'uplink_medium' => 'Copper', 'room_id' => $rack, '_details' => ['hostname' => strtolower("sw-$code"), 'eth_ports' => 24]], '000B86', 'MGMT');
            $dev("AP-$code", 'Access Point', $loc, ['manufacturer' => 'Ubiquiti', 'model' => 'U6 Lite', 'ip_address' => "192.168.$oct.5", 'ip_network_id' => $lan,
                'uplink_asset_id' => $bsw, 'uplink_medium' => 'Copper'], '245A4C');
            foreach (range(1, 3) as $k) {
                $dev("PC-$code-0$k", 'Computer', $loc, ['manufacturer' => $k % 2 ? 'Dell' : 'Lenovo', 'model' => $k % 2 ? 'OptiPlex 3000' : 'ThinkCentre M70q',
                    'serial_number' => 'SN' . (81000 + $b * 10 + $k), 'ip_address' => "192.168.$oct." . (20 + $k), 'ip_network_id' => $lan, 'employee_id' => $emp($b * 3 + $k),
                    'uplink_asset_id' => $bsw, '_details' => ['subtype' => 'Desktop', 'hostname' => strtolower("pc-$code-0$k"), 'cpu' => 'Intel Core i5', 'ram_gb' => 16,
                        'os' => 'Windows 11 Pro', 'ip_type' => 'DHCP', 'antivirus' => 'ESET']], $k % 2 ? 'B8CEF6' : '6C4B90');
            }
            $dev("PRN-$code", 'Printer', $loc, ['manufacturer' => 'Brother', 'model' => 'HL-L5100DN', 'ip_address' => "192.168.$oct.40", 'ip_network_id' => $lan], '3C2AF4');
            $bisp = $this->ins('it_isp_connections', ['location_id' => $loc, 'provider_id' => $ctype === 'Air / 5G' ? $prov['isp2'] : $prov['isp1'], 'firewall_asset_id' => $bfw,
                'name' => ($ctype === 'Air / 5G' ? $this->t('MobileAir', 'MóvilAire') : $this->t('FiberNet', 'FibraNet')) . " $bw", 'role' => 'Primary', 'connection_type' => $ctype,
                'account_number' => 'FN-3' . str_pad((string) ($b + 1), 4, '0', STR_PAD_LEFT), 'bandwidth_down' => $bw, 'bandwidth_up' => $ctype === 'Cable' ? 20 : $bw,
                'public_ip' => '190.12.' . (41 + $b) . '.5', 'dynamic_ip' => $ctype === 'Air / 5G', 'monthly_cost' => 90 + $bw / 5,
                'contract_end' => $now->copy()->addMonths(2 + $b * 3)->toDateString(), 'status' => 'Active']);
            $this->ins('it_vpn_tunnels', ['name' => $this->t('Main', 'Principal') . " ⇄ $code", 'status' => 'Active', 'tunnel_type' => 'IPsec IKEv2 — route-based (VTI)',
                'a_location_id' => $main, 'a_firewall_asset_id' => $fw, 'a_isp_id' => $isp1, 'a_public_ip' => '200.48.10.10', 'a_network_ids' => json_encode([$nets['lan']]),
                'b_location_id' => $loc, 'b_firewall_asset_id' => $bfw, 'b_isp_id' => $bisp, 'b_public_ip' => '190.12.' . (41 + $b) . '.5', 'b_network_ids' => json_encode([$lan]),
                'p1_encryption' => 'AES-256', 'p1_hash' => 'SHA-256', 'p1_dh_group' => 'Group 14', 'p1_lifetime' => '28800',
                'p2_encryption' => 'AES-256', 'p2_hash' => 'SHA-256', 'p2_pfs' => 'Group 14', 'p2_lifetime' => '3600']);
            $this->ins('it_provider_branches', ['provider_id' => $ctype === 'Air / 5G' ? $prov['isp2'] : $prov['isp1'], 'location_id' => $loc,
                'account_number' => 'FN-3' . str_pad((string) ($b + 1), 4, '0', STR_PAD_LEFT), 'bandwidth' => "$bw Mbps", 'monthly_cost' => 90 + $bw / 5]);
        }
        // IP history of the branch devices (the main / north ones are written above).
        foreach (DB::table('it_assets')->whereIn('id', array_values($devices))->whereNotIn('id', DB::table('it_ip_history')->whereNotNull('asset_id')->pluck('asset_id'))->get() as $a) {
            foreach (['lan' => ['ip_address', 'ip_network_id'], 'mgmt' => ['mgmt_ip_address', 'mgmt_network_id']] as $iface => [$ipc, $nc]) {
                if ($a->$ipc) {
                    $this->ins('it_ip_history', ['ip' => $a->$ipc, 'network_id' => $a->$nc, 'asset_id' => $a->id, 'asset_tag' => $a->asset_tag, 'event' => 'assigned', 'interface' => $iface,
                        'source' => 'Demo', 'first_at' => $a->purchase_date ?: $now, 'last_at' => $a->purchase_date ?: $now, 'times_seen' => 1]);
                }
            }
        }

        // ---- IT services in the 4 areas (unified Service types)
        $svc = [
            // name, type, area, provider, cost, billing, location (null = every location)
            [$this->t('Cloud PBX', 'Central telefónica en la nube'), 'Phone system', 'telephony', 'voip', 150, 'Monthly', null],
            [$this->t('SIP trunk 20 channels', 'Troncal SIP 20 canales'), 'Voice / Phone lines', 'telephony', 'voip', 95, 'Monthly', $main],
            [$this->t('Company mobile lines', 'Líneas móviles de la empresa'), 'Cell phones / Mobile lines', 'telephony', 'isp2', 90, 'Monthly', null],
            [$this->t('Video meetings (25 hosts)', 'Videollamadas (25 anfitriones)'), 'Video conferencing', 'telephony', 'zoom', 300, 'Annual', null],
            ['Microsoft 365 / Exchange', 'E-mail / Archiving', 'systems', 'ms', 1200, 'Annual', null],
            [$this->t('Cloud backup', 'Respaldo en la nube'), 'Cloud / Backup / Storage', 'systems', 'cloud', 60, 'Monthly', null],
            [$this->t('Managed IT support', 'Soporte de TI administrado'), 'IT support / Managed services', 'systems', 'msp', 950, 'Monthly', null],
            [$this->t('Endpoint antivirus', 'Antivirus de equipos'), 'Antivirus / Security', 'systems', 'eset', 480, 'Annual', null],
            [$this->t('Printer lease + toner', 'Alquiler de impresoras + tóner'), 'Printers / Copiers', 'systems', 'print', 210, 'Monthly', null],
            [$this->t('Domain + SSL certificate', 'Dominio + certificado SSL'), 'Certificates / SSL / Domains', 'systems', 'ssl', 120, 'Annual', null],
            [$this->t('Market data terminal', 'Terminal de datos de mercado'), 'Market data', 'systems', 'market', 400, 'Monthly', $main],
            [$this->t('Hardware warranty (ProSupport)', 'Garantía de equipos (ProSupport)'), 'Hardware vendor / Supplies', 'systems', 'dell', 650, 'Annual', null],
            [$this->t('Firewall support', 'Soporte de firewall'), 'Network / Firewall support', 'internet', 'net', 80, 'Monthly', null],
            [$this->t('MPLS link Main ⇄ North', 'Enlace MPLS Principal ⇄ Norte'), 'Private circuit (MPLS / Metro-E)', 'internet', 'mpls', 610, 'Monthly', $north],
            [$this->t('A/C maintenance', 'Mantenimiento de aire acondicionado'), 'Facilities maintenance (A/C…)', 'building', 'ac', 300, 'Quarterly', $main],
            [$this->t('Alarm monitoring + card access', 'Monitoreo de alarma + control de acceso'), 'Security / Alarm / Access control', 'building', 'alarm', 75, 'Monthly', $main],
            [$this->t('Cable TV lobby', 'Cable TV recepción'), 'Cable TV', 'building', 'tv', 40, 'Monthly', $main],
            [$this->t('Office rent North', 'Alquiler oficina Norte'), 'Building / Landlord', 'building', 'land', 2800, 'Monthly', $north],
        ];
        foreach ($svc as $i => [$name, $cat, $area, $p, $cost, $bill, $loc]) {
            $sid = $this->ins('it_services', ['name' => $name, 'category' => $cat, 'area' => $area, 'provider_id' => $prov[$p], 'location_id' => $loc,
                'support_phone' => DB::table('it_providers')->where('id', $prov[$p])->value('support_phone'), 'account_number' => 'SV-' . (7000 + $i * 13),
                'cost' => $cost, 'billing_frequency' => $bill, 'contract_start' => $now->copy()->subMonths(6 + $i)->toDateString(),
                'contract_end' => $now->copy()->addMonths(1 + ($i * 2) % 14)->toDateString(), 'auto_renew' => $i % 2 === 0, 'status' => $i === 16 ? 'Inactive' : 'Active', 'source_note' => 'Demo']);
            if (in_array($i, [0, 6, 12], true)) {
                $this->ins('it_service_contacts', ['service_id' => $sid, 'name' => $this->t('Help desk', 'Mesa de ayuda'), 'phone' => DB::table('it_providers')->where('id', $prov[$p])->value('support_phone'), 'ivr' => '2', 'sort_order' => 0]);
            }
        }

        // ---- applications, licenses, purchases
        $apps = [];
        // the first three keep their index (licenses / KB / passwords point to them)
        foreach ([['Microsoft 365', 'Office', 'https://portal.office.com', 'ms', '#d83b01'], ['Murano ERP', 'ERP', 'https://murano.kcoltech.com', null, '#5c2e91'],
            [$this->t('Antivirus console', 'Consola antivirus'), 'Security', 'https://protect.eset.example', 'eset', '#0096a0'],
            [$this->t('Firewall manager', 'Gestor de firewalls'), 'Security', 'https://cloud.fortinet.example', 'net', '#c8102e'],
            [$this->t('Cloud PBX portal', 'Portal de la central'), 'Communication', 'https://portal.voznube.example', 'voip', '#0078d4'],
            ['MeetNow', 'Communication', 'https://meetnow.example', 'zoom', '#2d8cff'],
            ['BackupVault', 'Storage / Backup', 'https://app.backupvault.example', 'cloud', '#107c10'],
            [$this->t('Service desk portal', 'Portal de mesa de servicio'), 'Other', 'https://mesa.soportetotal.example', 'msp', '#8764b8'],
            ['MarketFeed Terminal', 'Market data', 'https://terminal.marketfeed.example', 'market', '#00188f'],
            [$this->t('Printer fleet portal', 'Portal de impresoras'), 'Other', 'https://flota.imprimeya.example', 'print', '#ca5010'],
            ['DomainHub', 'Other', 'https://panel.domainhub.example', 'ssl', '#038387'],
            [$this->t('Accounting', 'Contabilidad'), 'Accounting', 'https://conta.example', null, '#498205'],
        ] as $i => [$name, $cat, $url, $p, $bg]) {
            $apps[$i] = $this->ins('it_applications', ['name' => $name, 'category' => $cat, 'url' => $url, 'provider_id' => $p ? $prov[$p] : null, 'sort_order' => $i,
                'logo_bg' => $bg, 'used_by' => $i < 3 ? $this->t('Everyone', 'Todos') : $this->t('IT team', 'Equipo de TI'),
                'support_phone' => $p ? DB::table('it_providers')->where('id', $prov[$p])->value('support_phone') : null,
                'support_url' => $url, 'description' => $this->t("$name: sign in with your company account.", "$name: ingresa con tu cuenta de la empresa."),
                'links' => json_encode([['label' => $this->t('Admin portal', 'Portal de administración'), 'url' => $url]]), 'status' => 'Active', 'source_note' => 'Demo']);
        }
        $lic = $this->ins('it_licenses', ['product' => 'Microsoft 365 Business Standard', 'type' => 'Software subscription', 'provider_id' => $prov['ms'], 'application_id' => $apps[0],
            'account' => 'admin@empresa.example', 'seats' => 10, 'date_added' => $now->copy()->subYear()->toDateString(), 'expiration_date' => $now->copy()->addMonths(3)->toDateString(),
            'monthly_cost' => 125, 'auto_renew' => true, 'status' => 'Active']);
        foreach (array_slice($pcs, 0, 6) as $pc) {
            $this->ins('it_license_people', ['license_id' => $lic, 'asset_id' => $pc, 'assigned_on' => $now->copy()->subMonths(6)->toDateString()]);
        }
        $this->ins('it_licenses', ['product' => 'ESET Protect Entry', 'type' => 'Antivirus', 'provider_id' => $prov['eset'], 'application_id' => $apps[2], 'seats' => 15,
            'serial_number' => $enc('DEMO-ESET-1234-5678'), 'expiration_date' => $now->copy()->addMonths(7)->toDateString(), 'monthly_cost' => 40, 'status' => 'Active']);
        $this->ins('it_licenses', ['product' => 'Windows Server 2022 Standard', 'type' => 'Operating system', 'serial_number' => $enc('DEMO-XXXXX-XXXXX-XXXXX'), 'seats' => 1, 'status' => 'Active']);
        $pur = $this->ins('it_purchases', ['provider_id' => $prov['net'], 'order_date' => $now->copy()->subMonths(10)->toDateString(), 'order_id' => 'OC-2025-041',
            'title' => 'FortiGate 60F + FortiCare 3Y', 'brand' => 'Fortinet', 'model' => 'FG-60F', 'is_device' => true, 'quantity' => 1, 'unit_price' => 1450, 'total' => 1450, 'state' => 'assets']);
        $this->ins('it_purchase_assets', ['purchase_id' => $pur, 'asset_id' => $fw]);
        $this->ins('it_purchases', ['order_date' => $now->copy()->subDays(12)->toDateString(), 'order_id' => 'OC-2026-118', 'title' => $this->t('2 x Dell OptiPlex 7010 (not yet registered)', '2 x Dell OptiPlex 7010 (aún sin registrar)'),
            'brand' => 'Dell', 'model' => 'OptiPlex 7010', 'is_device' => true, 'quantity' => 2, 'unit_price' => 780, 'total' => 1560, 'state' => 'pending']);
        $this->ins('it_purchases', ['order_date' => $now->copy()->subDays(5)->toDateString(), 'title' => $this->t('Patch cables Cat6 (box)', 'Cables de red Cat6 (caja)'), 'is_device' => false,
            'quantity' => 1, 'total' => 85, 'state' => 'non_inventory']);

        // ---- passwords vault (obviously fake)
        foreach ([
            [$this->t('Firewall admin (main)', 'Administrador del firewall (principal)'), 'Firewall', 'https://192.168.10.1', 'admin', 'Demo-Fw-2026!', ['asset_id' => $fw]],
            [$this->t('Office Wi-Fi', 'Wi-Fi de la oficina'), 'Wi-Fi', null, 'OFICINA', 'Demo-Wifi-2026', ['location_id' => $main]],
            ['Microsoft 365 global admin', 'Cloud / Hosting', 'https://admin.microsoft.com', 'admin@empresa.example', 'Demo-M365-Admin', ['application_id' => $apps[0], 'provider_id' => $prov['ms']]],
            [$this->t('FiberNet customer portal', 'Portal de clientes FibraNet'), 'ISP / Router', 'https://clientes.fibranet.example', 'FN-10220', 'Demo-Isp-Portal', ['isp_id' => $isp1]],
        ] as [$name, $cat, $url, $user, $pw, $links]) {
            $cr = $this->ins('it_credentials', $links + ['name' => $name, 'category' => $cat, 'url' => $url, 'username' => $user, 'password' => $enc($pw), 'status' => 'Active',
                'created_by' => $ctx->userId, 'updated_by' => $ctx->userId]);
            $this->ins('it_credential_logs', ['credential_id' => $cr, 'credential_name' => $name, 'user_id' => $ctx->userId, 'action' => 'Created (demo)', 'created_at' => $now]);
        }

        // ---- knowledge base (as HTD-IT, 2026-12-13): UPPERCASE groups; FIREWALL / PCS / SERVERS have 5+ so they are main groups in
        // the picker, the rest go to "Other". Steps take basic HTML; a password is a [[kb-secret:N]] code (shown as ******).
        $S = fn (string $en, string $es, ?string $nen = null, ?string $nes = null) => [$this->t($en, $es), $nen ? $this->t($nen, $nes) : null];
        $articles = [
            ['FIREWALL', $this->t('Restart the main firewall', 'Reiniciar el firewall principal'), $this->t('Downtime 5 minutes', 'Corte de 5 minutos'), $this->t('As needed', 'Cuando se necesite'), 'red', [], [
                $S('Tell everyone the internet will be down for <b>5 minutes</b>.', 'Avisa a todos que el internet se cortará <b>5 minutos</b>.'),
                $S('Open https://192.168.10.1 and sign in as <b>admin</b> / [[secret]].', 'Abre https://192.168.10.1 e ingresa como <b>admin</b> / [[secret]].'),
                $S('System &gt; Reboot. Wait until the WAN light is green.', 'Sistema &gt; Reiniciar. Espera a que la luz WAN esté verde.', 'If it takes over 10 minutes call SecureNet.', 'Si tarda más de 10 minutos llama a Redes Seguras.'),
            ]],
            ['FIREWALL', $this->t('Add a VPN user', 'Agregar un usuario VPN'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('IT Admin &gt; Firewall VPN users &gt; Add: firewall, person, username.', 'IT Admin &gt; Usuarios VPN del firewall &gt; Agregar: firewall, persona, usuario.'),
                $S('Give the next free IP of the VPN pool.', 'Asigna la siguiente IP libre del pool VPN.'),
                $S('Send the user the client installer and the steps.', 'Envía al usuario el instalador del cliente y los pasos.'),
            ]],
            ['FIREWALL', $this->t('Block a website for everyone', 'Bloquear un sitio web para todos'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('Web filter &gt; Blocked domains &gt; Add the domain.', 'Filtro web &gt; Dominios bloqueados &gt; Agrega el dominio.'),
                $S('Apply and test from a PC.', 'Aplica y prueba desde una PC.'),
            ]],
            ['FIREWALL', $this->t('Firmware update', 'Actualizar el firmware'), $this->t('Only after hours', 'Solo fuera de horario'), $this->t('Quarterly', 'Trimestral'), 'red', [], [
                $S('Download the backup of the configuration first.', 'Descarga primero el respaldo de la configuración.'),
                $S('System &gt; Firmware &gt; Upload and install.', 'Sistema &gt; Firmware &gt; Subir e instalar.'),
                $S('Check the VPN tunnels come back up.', 'Revisa que los túneles VPN vuelvan a levantar.'),
            ]],
            ['FIREWALL', $this->t('Open a port to a server', 'Abrir un puerto hacia un servidor'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('NAT &gt; Port forward: public port, inside IP, inside port.', 'NAT &gt; Port forward: puerto público, IP interna, puerto interno.'),
                $S('Add the matching rule on WAN, only from the allowed IPs.', 'Agrega la regla en WAN, solo desde las IPs permitidas.'),
            ]],
            ['PCS', $this->t('New employee: computer and accounts', 'Empleado nuevo: computadora y cuentas'), null, $this->t('As needed', 'Cuando se necesite'), 'green', [0], [
                $S('Create the Microsoft 365 user and assign a license.', 'Crea el usuario de Microsoft 365 y asígnale una licencia.'),
                $S('Prepare a PC: Windows updates, antivirus, printer.', 'Prepara una PC: actualizaciones de Windows, antivirus, impresora.'),
                $S('Register the PC in IT Admin &gt; Assets and assign it.', 'Registra la PC en IT Admin &gt; Equipos y asígnala.'),
            ]],
            ['PCS', $this->t('Join a PC to the domain', 'Unir una PC al dominio'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('System &gt; About &gt; Rename this PC (advanced) &gt; Domain.', 'Sistema &gt; Acerca de &gt; Cambiar nombre (avanzado) &gt; Dominio.'),
                $S('Sign in with the domain admin account.', 'Ingresa con la cuenta de administrador del dominio.', 'Restart after joining.', 'Reinicia al terminar.'),
            ]],
            ['PCS', $this->t('Install the antivirus agent', 'Instalar el agente antivirus'), null, $this->t('As needed', 'Cuando se necesite'), null, [2], [
                $S('Download the agent from the antivirus console.', 'Descarga el agente desde la consola antivirus.'),
                $S('Run it as administrator and check it shows in the console.', 'Ejecútalo como administrador y revisa que aparezca en la consola.'),
            ]],
            ['PCS', $this->t('Map the shared drives', 'Mapear las unidades compartidas'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('Open \\\\nas01 and map <b>Shared</b> as S: and <b>Scans</b> as T:.', 'Abre \\\\nas01 y mapea <b>Shared</b> como S: y <b>Scans</b> como T:.'),
            ]],
            ['PCS', $this->t('Retire an old computer', 'Dar de baja una computadora'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('Copy the user files to the NAS.', 'Copia los archivos del usuario al NAS.'),
                $S('Wipe the disk and set the asset to Retired.', 'Borra el disco y pon el equipo como Retirado.'),
            ]],
            ['SERVERS', $this->t('Monthly backup check', 'Revisión mensual de respaldos'), null, $this->t('Monthly', 'Mensual'), null, [], [
                $S('Open the NAS (192.168.10.11) and check the last backup job.', 'Abre el NAS (192.168.10.11) y revisa el último respaldo.'),
                $S('Restore one test file to confirm it works.', 'Restaura un archivo de prueba para confirmar que funciona.'),
            ]],
            ['SERVERS', $this->t('Restart the file server', 'Reiniciar el servidor de archivos'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('Check nobody has files open (Computer Management &gt; Shared Folders).', 'Revisa que nadie tenga archivos abiertos (Administración de equipos &gt; Carpetas compartidas).'),
                $S('Restart and check the shares again.', 'Reinicia y revisa de nuevo los recursos compartidos.'),
            ]],
            ['SERVERS', $this->t('Windows updates on the servers', 'Actualizaciones de Windows en los servidores'), null, $this->t('Monthly', 'Mensual'), null, [], [
                $S('Second Tuesday, after 8 pm.', 'Segundo martes, después de las 8 pm.'),
                $S('One server at a time; check its services after the restart.', 'Un servidor a la vez; revisa sus servicios después del reinicio.'),
            ]],
            ['SERVERS', $this->t('Add disk space to a virtual machine', 'Ampliar el disco de una máquina virtual'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('Grow the virtual disk in the hypervisor.', 'Amplía el disco virtual en el hipervisor.'),
                $S('Disk Management &gt; Extend volume.', 'Administración de discos &gt; Extender volumen.'),
            ]],
            ['SERVERS', $this->t('ERP database backup', 'Respaldo de la base del ERP'), null, $this->t('Daily', 'Diario'), null, [1], [
                $S('The scheduled job runs at 11 pm; check the e-mail it sends.', 'La tarea programada corre a las 11 pm; revisa el correo que envía.'),
            ]],
            ['PRINTERS', $this->t('Add the office printer', 'Agregar la impresora de la oficina'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('Settings &gt; Printers &gt; Add &gt; by IP 192.168.10.30.', 'Configuración &gt; Impresoras &gt; Agregar &gt; por IP 192.168.10.30.'),
            ]],
            ['PHONES', $this->t('Reset a voicemail PIN', 'Restablecer el PIN del buzón de voz'), null, $this->t('As needed', 'Cuando se necesite'), null, [], [
                $S('Phone system admin &gt; Users &gt; Voicemail &gt; Reset PIN.', 'Administración de la central &gt; Usuarios &gt; Buzón &gt; Restablecer PIN.'),
            ]],
        ];
        foreach ($articles as $i => [$cat, $title, $sub, $freq, $hl, $appIdx, $steps]) {
            $aid = $this->ins('it_kb_articles', ['number' => $i + 1, 'title' => $title, 'subtitle' => $sub, 'category' => $cat, 'frequency' => $freq, 'highlight' => $hl,
                'last_reviewed' => $now->copy()->subDays(20 + $i * 9)->toDateString(), 'application_id' => $appIdx ? $apps[$appIdx[0]] : null, 'status' => 'Active',
                'source' => 'Demo', 'created_by' => $ctx->userId]);
            foreach ($appIdx as $ax) {
                DB::table('it_kb_article_applications')->insertOrIgnore(['article_id' => $aid, 'application_id' => $apps[$ax]]);
            }
            $sec = $i === 0 ? $this->ins('it_kb_secrets', ['article_id' => $aid, 'label' => $this->t('Firewall admin', 'Administrador del firewall'), 'secret' => $enc('Demo-4321')]) : null;
            foreach ($steps as $k => [$desc, $note]) {
                $this->ins('it_kb_steps', ['article_id' => $aid, 'sort_order' => $k, 'description' => str_replace('[[secret]]', "[[kb-secret:$sec]]", $desc), 'notes' => $note]);
            }
        }

        // ---- one uploaded scan of the main LAN, waiting for review
        $at = $now->copy()->subHours(3);
        $scan = $this->ins('it_network_scans', ['network_id' => $nets['lan'], 'created_by' => $ctx->userId, 'status' => 'uploaded', 'scanner_computer' => 'PC-01',
            'scanner_ip' => '200.48.10.10', 'scanner_local_ip' => '192.168.10.21', 'directly_connected' => true, 'hosts_scanned' => 254, 'scanned_at' => $at, 'uploaded_at' => $at]);
        $fwMac = DB::table('it_asset_macs')->where('asset_id', $fw)->value('mac');
        $pc1Mac = DB::table('it_asset_macs')->where('asset_id', $pcs[0])->value('mac');
        $found = [
            ['192.168.10.1', $fwMac, 'fw-main'],                                   // OK
            ['192.168.10.21', $pc1Mac, 'pc-01'],                                   // OK
            ['192.168.10.22', 'B8-CE-F6-AA-BB-01', 'pc-02'],                       // a different MAC on PC-02's IP: conflict
            ['192.168.10.40', '3C-2A-F4-00-01-77', 'npi-printer'],                 // printer with a MAC not registered: changed
            ['192.168.10.150', 'F0-9F-C2-12-34-56', 'unifi-camera'],               // not registered: new
            ['192.168.10.151', '9C-B6-D0-65-43-21', 'android-tv'],                 // not registered: new
        ];
        foreach ($found as [$ip, $m, $host]) {
            $this->ins('it_network_scan_results', ['scan_id' => $scan, 'ip' => $ip, 'mac' => $m, 'hostname' => $host, 'vendor' => MacVendor::name($m), 'method' => 'arp']);
            $this->ins('it_ip_history', ['ip' => $ip, 'network_id' => $nets['lan'], 'hostname' => $host, 'mac' => $m, 'event' => 'seen', 'source' => "Network scan #$scan",
                'scan_id' => $scan, 'first_at' => $at, 'last_at' => $at, 'times_seen' => 1]);
        }
        DB::table('it_network_scans')->where('id', $scan)->update(['found_count' => count($found)]);

        // ---- FloorMap of the main office (as HTD-IT): 6 desks with their PC, phone and person, the IT room, a printer, a label, the legend
        $fm = [];
        $phoneOf = DB::table('it_assets')->where('company_id', $ctx->companyId)->where('type', 'Phone')->whereNotNull('employee_id')->pluck('id', 'employee_id');
        foreach (array_slice($pcs, 0, 6) as $i => $pc) {
            $who = DB::table('it_assets')->where('id', $pc)->value('employee_id');
            $fm[] = ['id' => 'd' . ($i + 1), 'kind' => 'desk', 'x' => 60 + ($i % 3) * 170, 'y' => 80 + intdiv($i, 3) * 130, 'w' => 150, 'h' => 100, 'color' => '#0078d4',
                'fill' => '#fdf3dc', 'title' => '', 'port' => (string) (20 + $i), 'text' => '', 'fontSize' => 12,
                'assetIDs' => array_values(array_filter([$pc, $who ? ($phoneOf[$who] ?? null) : null])), 'employeeID' => $who ? (string) $who : null];
        }
        $fm[] = ['id' => 'r1', 'kind' => 'room', 'x' => 640, 'y' => 70, 'w' => 300, 'h' => 240, 'color' => '#0078d4', 'fill' => '#ffffff', 'title' => $this->t('IT room', 'Cuarto de TI'),
            'port' => '', 'text' => '', 'fontSize' => 13, 'assetIDs' => array_values(array_filter([$fw])), 'employeeID' => null];
        $prn = DB::table('it_assets')->where('company_id', $ctx->companyId)->where('location_id', $main)->where('type', 'Printer')->value('id');
        $fm[] = ['id' => 'p1', 'kind' => 'printer', 'x' => 60, 'y' => 360, 'w' => 180, 'h' => 70, 'color' => '#8764b8', 'fill' => '#efe8f8', 'title' => '', 'port' => '40',
            'text' => '', 'fontSize' => 12, 'assetIDs' => $prn ? [$prn] : [], 'employeeID' => null];
        $fm[] = ['id' => 'l1', 'kind' => 'label', 'x' => 300, 'y' => 470, 'w' => 200, 'h' => 30, 'color' => '#0078d4', 'fill' => 'transparent',
            'title' => $this->t('Main Entrance', 'Entrada principal'), 'port' => '', 'text' => '', 'fontSize' => 16, 'assetIDs' => [], 'employeeID' => null];
        $fm[] = ['id' => 'g1', 'kind' => 'legend', 'x' => 980, 'y' => 70, 'w' => 210, 'h' => 170, 'color' => '#475569', 'fill' => '#ffffff', 'title' => $this->t('Legend', 'Leyenda'),
            'port' => '', 'text' => '', 'fontSize' => 12, 'assetIDs' => [], 'employeeID' => null];
        $this->ins('it_floor_maps', ['location_id' => $main, 'name' => $this->t('Floor 3', 'Piso 3'), 'width' => 1300, 'height' => 560, 'items' => json_encode($fm),
            'sort_order' => 1, 'status' => 'Active', 'created_by' => $ctx->userId]);

        // ---- Monitoring (2026-12-13, Murano's own Nagios-like monitor): ping of the main office's network devices by the agent,
        // the website by the server; 24 h of results every 15 minutes; AP-02 down now (hard CRITICAL), the printer slow (WARNING).
        $this->ins('it_monitor_agents', ['location_id' => $main, 'every_min' => 5, 'status' => 'active', 'computer' => 'ALT-SRV01', 'last_ip' => '203.0.113.10',
            'last_seen_at' => now()->subMinutes(2), 'created_by' => $ctx->userId]);
        $monAssets = DB::table('it_assets')->where('company_id', $ctx->companyId)->where('location_id', $main)->whereNotNull('ip_address')
            ->whereIn('type', ['Firewall', 'Switch', 'Access Point', 'Server', 'Printer'])->orderBy('asset_tag')->get(['id', 'asset_tag', 'type', 'ip_address']);
        $monChecks = [];
        foreach ($monAssets as $a) {
            $monChecks[] = ['asset' => $a, 'id' => $this->ins('it_monitor_checks', ['location_id' => $main, 'asset_id' => $a->id, 'name' => $a->asset_tag . ' - PING', 'type' => 'ping',
                'target' => $a->ip_address, 'warn_ms' => 100, 'crit_ms' => 500, 'runner' => 'agent', 'interval_min' => 5, 'max_attempts' => 3, 'enabled' => 1, 'notify' => 0, 'created_by' => $ctx->userId])];
        }
        $monChecks[] = ['asset' => null, 'id' => $this->ins('it_monitor_checks', ['location_id' => $main, 'name' => $this->t('Website', 'Sitio web'), 'type' => 'http',
            'target' => 'https://www.example.com', 'warn_ms' => 1500, 'crit_ms' => 5000, 'runner' => 'server', 'interval_min' => 10, 'max_attempts' => 2, 'enabled' => 1, 'notify' => 0, 'created_by' => $ctx->userId])];
        $rows = [];
        foreach ($monChecks as $k => $mc) {
            $a = $mc['asset'];
            $down = $a && $a->type === 'Access Point' && str_ends_with((string) $a->asset_tag, '02');
            $slow = $a && $a->type === 'Printer';
            $base = $a ? ($a->type === 'Printer' ? 40 : 2 + $k) : 320;
            for ($m = 24 * 60; $m >= 0; $m -= 15) {
                $at = now()->subMinutes($m);
                $isDown = $down && $m <= 50;
                $ms = $isDown ? null : ($slow && $m <= 90 ? 140 + ($m % 7) * 9 : $base + ($m % 11));
                $st = $isDown ? 2 : ($slow && $m <= 90 ? 1 : 0);
                $rows[] = ['check_id' => $mc['id'], 'checked_at' => $at, 'state' => $st, 'ms' => $ms];
            }
            $last = end($rows);
            $u = ['state' => $last['state'], 'hard_state' => $last['state'], 'state_type' => 'hard', 'attempt' => $last['state'] ? 3 : 0, 'last_check_at' => $last['checked_at'], 'last_ms' => $last['ms'],
                'last_output' => $down ? "PING CRITICAL - {$a->ip_address} no answer (3/3 lost)" : ($slow ? "PING WARNING - {$a->ip_address} rta {$last['ms']} ms, lost 0/3"
                    : ($a ? "PING OK - {$a->ip_address} rta {$last['ms']} ms, lost 0/3" : "HTTP 200 OK - 1256 bytes in {$last['ms']} ms")),
                'last_change_at' => $down ? now()->subMinutes(50) : ($slow ? now()->subMinutes(90) : now()->subDay())];
            DB::table('it_monitor_checks')->where('id', $mc['id'])->update($u);
            if ($down || $slow) {
                $this->ins('it_monitor_events', ['check_id' => $mc['id'], 'location_id' => $main, 'state' => $u['state'], 'prev_state' => 0, 'state_type' => 'hard', 'kind' => 'alert',
                    'output' => $u['last_output'], 'notified' => 0, 'created_at' => $u['last_change_at']]);
            }
            if ($a && $a->type === 'Firewall') {   // last night's short outage of the firewall, recovered
                $this->ins('it_monitor_events', ['check_id' => $mc['id'], 'location_id' => $main, 'state' => 2, 'prev_state' => 0, 'state_type' => 'hard', 'kind' => 'alert',
                    'output' => "PING CRITICAL - {$a->ip_address} no answer (3/3 lost)", 'notified' => 0, 'created_at' => now()->subHours(9)]);
                $this->ins('it_monitor_events', ['check_id' => $mc['id'], 'location_id' => $main, 'state' => 0, 'prev_state' => 2, 'state_type' => 'hard', 'kind' => 'recovery',
                    'output' => "PING OK - {$a->ip_address} rta 3 ms, lost 0/3", 'notified' => 0, 'created_at' => now()->subHours(8)->subMinutes(40)]);
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('it_monitor_results')->insert($chunk);
        }

        // ---- the secondary tabs, so every screen of the module shows something (2026-12-20)
        $cid = $ctx->companyId;
        // applications: support contacts
        foreach ($apps as $i => $appId) {
            $this->ins('it_application_contacts', ['application_id' => $appId, 'kind' => 'support', 'name' => $this->t('Support line', 'Línea de soporte'), 'role' => $this->t('Help desk', 'Mesa de ayuda'),
                'phone' => '0800-' . (40000 + $i * 111), 'ivr' => (string) (1 + $i % 3), 'email' => 'soporte' . ($i + 1) . '@apps.example', 'sort_order' => 0]);
            if ($i < 4) {
                $this->ins('it_application_contacts', ['application_id' => $appId, 'kind' => 'account', 'name' => $this->t('Account manager', 'Ejecutivo de cuenta'), 'role' => $this->t('Sales', 'Ventas'),
                    'phone' => '+51 9' . (81000000 + $i * 717), 'email' => 'cuentas' . ($i + 1) . '@apps.example', 'sort_order' => 1]);
            }
        }
        // computers and servers: antivirus console + remote access tool imports
        $pcRows = DB::table('it_assets')->where('company_id', $cid)->whereIn('type', ['Computer', 'Server'])->orderBy('id')->get(['id', 'asset_tag', 'ip_address', 'details', 'type']);
        foreach ($pcRows as $k => $a) {
            $host = strtoupper((string) (json_decode((string) $a->details, true)['hostname'] ?? $a->asset_tag));
            $os = $a->type === 'Server' ? 'Windows Server 2022' : 'Windows 11 Pro';
            $this->ins('it_asset_antivirus', ['asset_id' => $a->id, 'product' => 'ESET Protect', 'device_id' => 'ESET-' . (5000 + $k), 'device_name' => $host,
                'logon_user' => $this->t('DEMO\\user', 'DEMO\\usuario') . ($k + 1), 'device_group' => $a->type === 'Server' ? 'Servers' : 'Workstations',
                'security_status' => $k % 9 === 4 ? 'Attention required' : 'Protected', 'status_reason' => $k % 9 === 4 ? $this->t('Restart required after update', 'Requiere reinicio tras actualizar') : null,
                'connection_status' => $k % 11 === 7 ? 'Offline' : 'Online', 'last_seen_at' => $now->copy()->subMinutes(5 + $k * 13), 'enrolled_at' => $now->copy()->subMonths(6),
                'agent_version' => '11.1.2039', 'os' => $os, 'os_version' => $a->type === 'Server' ? '10.0.20348' : '10.0.22631', 'ip_addresses' => $a->ip_address, 'domain' => 'demo.local', 'source_file' => 'Demo']);
            $this->ins('it_asset_remote_access', ['asset_id' => $a->id, 'tool' => $k % 2 ? 'AnyDesk' : 'TeamViewer', 'device_name' => $host, 'hostname' => $host,
                'status' => $k % 11 === 7 ? 'offline' : 'online', 'status_text' => $k % 11 === 7 ? 'Offline' : 'Online', 'last_seen_at' => $now->copy()->subMinutes(3 + $k * 7),
                'agent_version' => $k % 2 ? '8.0.14' : '15.52.3', 'os' => $os, 'ip_addresses' => $a->ip_address, 'source_file' => 'Demo']);
        }
        // employees: extension, ring group, DID, AD user
        foreach ($employees as $k => $eid) {
            $this->ins('it_employee_info', ['employee_id' => $eid, 'ext' => (string) (101 + $k), 'ring_groups' => $k < 4 ? $this->t('Sales', 'Ventas') : ($k < 8 ? 'IT' : $this->t('Reception', 'Recepción')),
                'did_phone' => '+51 1 60001' . str_pad((string) (10 + $k), 2, '0', STR_PAD_LEFT), 'emergency_phone' => '+51 9' . (90000000 + $k * 4321), 'ad_username' => 'demo.user' . ($k + 1)]);
        }
        // the server's second card (backup network) as an extra IP
        $this->ins('it_asset_extra_ips', ['asset_id' => $srv, 'network_id' => $nets['lan'], 'ip_address' => '192.168.10.12', 'label' => $this->t('Backup NIC', 'Tarjeta de respaldo')]);
        // passwords: two more entries and a change history
        foreach ([[$this->t('Switch core admin', 'Administrador del switch core'), 'Network', 'https://192.168.10.2', 'admin', 'Demo-Sw-2026', ['asset_id' => $sw]],
            [$this->t('Cloud PBX admin', 'Administrador de la central'), 'Phone system', 'https://portal.voznube.example', 'admin@empresa.example', 'Demo-Pbx-2026', ['provider_id' => $prov['voip']]]] as [$name, $cat, $url, $user, $pw, $links]) {
            $cr = $this->ins('it_credentials', $links + ['name' => $name, 'category' => $cat, 'url' => $url, 'username' => $user, 'password' => $enc($pw), 'status' => 'Active',
                'created_by' => $ctx->userId, 'updated_by' => $ctx->userId]);
            $this->ins('it_credential_logs', ['credential_id' => $cr, 'credential_name' => $name, 'user_id' => $ctx->userId, 'action' => 'Created (demo)', 'created_at' => $now]);
        }
        foreach (DB::table('it_credentials')->where('company_id', $cid)->orderBy('id')->limit(3)->get(['id', 'name']) as $k => $c) {
            DB::table('it_credential_history')->insert(['credential_id' => $c->id, 'field' => 'password', 'value' => $enc('Old-Demo-' . (2024 + $k)), 'changed_by' => $ctx->userId, 'created_at' => $now->copy()->subMonths(3 + $k)]);
            $this->ins('it_credential_logs', ['credential_id' => $c->id, 'credential_name' => $c->name, 'user_id' => $ctx->userId, 'action' => 'Password changed (demo)', 'created_at' => $now->copy()->subMonths(3 + $k)]);
        }
        // licenses: a few more products
        foreach ([['Adobe Acrobat Pro', 'Software subscription', 'ms', 5, 90], ['MeetNow Business', 'Cloud / SaaS', 'zoom', 25, 300], ['MarketFeed Terminal', 'Market data terminal', 'market', 2, 400],
            ['Windows 11 Pro (OEM)', 'Operating system', 'dell', 20, null]] as $k => [$prod, $type, $p, $seats, $cost]) {
            $this->ins('it_licenses', ['product' => $prod, 'type' => $type, 'provider_id' => $prov[$p], 'seats' => $seats, 'monthly_cost' => $cost, 'auto_renew' => $cost !== null,
                'date_added' => $now->copy()->subMonths(4 + $k)->toDateString(), 'expiration_date' => $cost ? $now->copy()->addMonths(2 + $k * 3)->toDateString() : null, 'status' => 'Active']);
        }
        // purchases: more orders, from the providers
        foreach ([['print', 'OC-2026-090', $this->t('Toner HP 58A x 6', 'Tóner HP 58A x 6'), false, 6, 95, 'non_inventory'], ['dell', 'OC-2026-101', 'Dell Latitude 5440', true, 1, 1150, 'pending'],
            ['net', 'OC-2026-110', 'Ubiquiti U6 Lite x 2', true, 2, 129, 'pending'], ['msp', 'OC-2026-115', $this->t('UPS 1500 VA', 'UPS 1500 VA'), true, 1, 420, 'pending']] as $k => [$p, $oid, $title, $isDev, $q, $unit, $state]) {
            $this->ins('it_purchases', ['provider_id' => $prov[$p], 'order_date' => $now->copy()->subDays(20 + $k * 9)->toDateString(), 'order_id' => $oid, 'title' => $title,
                'is_device' => $isDev, 'quantity' => $q, 'unit_price' => $unit, 'total' => $unit * $q, 'state' => $state]);
        }
        // location scans: each office has its weekly scan scheduled (the token is random, unusable)
        foreach (DB::table('it_locations')->where('company_id', $cid)->orderBy('id')->get(['id', 'code']) as $k => $l) {
            $tok = bin2hex(random_bytes(16));
            $this->ins('it_location_scans', ['location_id' => $l->id, 'kind' => 'weekly', 'schedule_day' => 'Sunday', 'schedule_time' => '02:00', 'token_hash' => hash('sha256', $tok),
                'token_enc' => $enc($tok), 'expires_at' => $now->copy()->addYear(), 'status' => 'active', 'created_by' => $ctx->userId, 'computer' => 'PC-' . $l->code . '-01',
                'last_seen_at' => $now->copy()->subDays(($k % 6) + 1), 'last_upload_at' => $now->copy()->subDays(($k % 6) + 1), 'last_result' => $this->t('OK, ', 'OK, ') . (18 + $k * 3) . ' hosts']);
        }
        // monitor settings (own engine; demo SNMP community)
        if (! DB::table('it_monitor_settings')->where('company_id', $cid)->exists()) {
            $this->ins('it_monitor_settings', ['mode' => 'murano', 'snmp_community_enc' => $enc('demo-public'), 'snmp_version' => 1, 'nsclient_port' => 12489, 'updated_by' => $ctx->userId]);
        }

        return [
            'Locations' => 2 + $extraLocs, 'Networks' => count($nets), 'Devices' => count($devices), 'Providers' => count($prov), 'ISP lines' => 3 + $extraLocs,'IT services' => count($svc),
            'Licenses' => 7, 'Purchases' => 7, 'Vault entries' => 6, 'Knowledge base' => count($articles), 'Applications' => count($apps), 'Scans to review' => 1, 'Floor maps' => 1, 'Monitoring checks' => count($monChecks),
        ];
    }

    /** SuperAdmin "Delete real data" (test companies): every IT Admin row of the company, children first. */
    public function wipePlan(): array
    {
        return [
            ['table' => 'it_asset_antivirus'], ['table' => 'it_asset_remote_access'], ['table' => 'it_employee_info'], ['table' => 'it_monitor_settings'],
            ['table' => 'it_network_scan_results', 'parent' => ['scan_id', 'it_network_scans']], ['table' => 'it_network_scans'], ['table' => 'it_location_scans'],
            ['table' => 'it_ip_history'], ['table' => 'it_asset_macs', 'parent' => ['asset_id', 'it_assets']], ['table' => 'it_asset_extra_ips', 'parent' => ['asset_id', 'it_assets']],
            ['table' => 'it_purchase_assets', 'parent' => ['purchase_id', 'it_purchases']], ['table' => 'it_purchases'],
            ['table' => 'it_license_people', 'parent' => ['license_id', 'it_licenses']], ['table' => 'it_licenses'],
            ['table' => 'it_credential_history', 'parent' => ['credential_id', 'it_credentials']], ['table' => 'it_credential_files', 'parent' => ['credential_id', 'it_credentials']],
            ['table' => 'it_credential_logs'], ['table' => 'it_credentials'],
            ['table' => 'it_kb_article_applications', 'parent' => ['article_id', 'it_kb_articles']], ['table' => 'it_kb_steps', 'parent' => ['article_id', 'it_kb_articles']], ['table' => 'it_kb_files', 'parent' => ['article_id', 'it_kb_articles']],
            ['table' => 'it_kb_secrets', 'parent' => ['article_id', 'it_kb_articles']], ['table' => 'it_kb_articles'],
            ['table' => 'it_application_contacts', 'parent' => ['application_id', 'it_applications']], ['table' => 'it_applications'],
            ['table' => 'it_service_contacts', 'parent' => ['service_id', 'it_services']], ['table' => 'it_services'],
            ['table' => 'it_vpn_users'], ['table' => 'it_vpn_tunnels'], ['table' => 'it_isp_ips', 'parent' => ['isp_id', 'it_isp_connections']], ['table' => 'it_isp_connections'],
            ['table' => 'it_monitor_results', 'parent' => ['check_id', 'it_monitor_checks']], ['table' => 'it_monitor_events'], ['table' => 'it_monitor_checks'], ['table' => 'it_monitor_agents'],
            ['table' => 'it_floor_maps'], ['table' => 'it_photos'], ['table' => 'it_assets'], ['table' => 'it_networks'], ['table' => 'it_rooms'],
            ['table' => 'it_provider_contacts', 'parent' => ['provider_id', 'it_providers']], ['table' => 'it_provider_branches', 'parent' => ['provider_id', 'it_providers']],
            ['table' => 'it_providers'], ['table' => 'it_locations'],
        ];
    }
}
