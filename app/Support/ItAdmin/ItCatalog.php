<?php

namespace App\Support\ItAdmin;

/**
 * IT Admin's record kinds that are a list + a form (phase 2, 2026-11-29, from HTD-IT): table, fields with their validation,
 * the references that must be of the same company, what the search looks at, the labels joined for the list and the child
 * rows edited inside the form. ItCatalogController serves them all; the screen (ItCatalog.vue) has the matching config.
 * Field rule strings are Laravel validation rules; 'ref:{table}' = an id that must exist in the acting company.
 */
class ItCatalog
{
    /** The 4 areas of HTD-IT (IT Admins' meeting 2026-11-20): every IT service belongs to one, from its category. */
    public const AREAS = ['internet' => '1 · Internet Access', 'telephony' => '2 · Telephony', 'systems' => '3 · Network & Systems', 'building' => '4 · Services / Providers'];

    public const SERVICE_CATEGORIES = [
        'Internet / Circuits' => 'internet', 'Firewall / Network' => 'internet',
        'Phone system' => 'telephony', 'VoIP / Phone lines' => 'telephony', 'Cell phones' => 'telephony', 'Video conferencing' => 'telephony',
        'Antivirus / Security' => 'systems', 'E-mail' => 'systems', 'Market data' => 'systems', 'Backup / Storage' => 'systems', 'Certificates / Domains' => 'systems',
        'Printers / Copiers' => 'systems', 'Hardware support' => 'systems', 'Software' => 'systems', 'Cloud / Hosting' => 'systems',
        'Air conditioning' => 'building', 'Card access' => 'building', 'Cable TV' => 'building', 'Building / Landlord' => 'building', 'Other' => 'building',
    ];

    public const PROVIDER_TYPES = ['Internet', 'Internet Air / 5G', 'Private circuit (MPLS / Metro-E)', 'Network / Firewall support', 'Voice / Phone lines', 'Phone system',
        'Cell phones / Mobile lines', 'Video conferencing', 'IT support / Managed services', 'Hardware vendor / Supplies', 'Software / Licensing',
        'Antivirus / Security software', 'E-mail / Archiving', 'Cloud / Hosting / Storage', 'SSL / Domains', 'Copiers / Printers', 'Building / Landlord',
        'Facilities maintenance (A/C…)', 'Security / Alarm / Access control', 'Cable TV', 'Other'];

    /** A provider's IT area from its service type (HTD-IT ItAreas). */
    public const PROVIDER_AREAS = [
        'Internet' => 'internet', 'Internet Air / 5G' => 'internet', 'Private circuit (MPLS / Metro-E)' => 'internet', 'Network / Firewall support' => 'internet',
        'Voice / Phone lines' => 'telephony', 'Phone system' => 'telephony', 'Cell phones / Mobile lines' => 'telephony', 'Video conferencing' => 'telephony',
        'IT support / Managed services' => 'systems', 'Hardware vendor / Supplies' => 'systems', 'Software / Licensing' => 'systems', 'Antivirus / Security software' => 'systems',
        'E-mail / Archiving' => 'systems', 'Cloud / Hosting / Storage' => 'systems', 'SSL / Domains' => 'systems', 'Copiers / Printers' => 'systems',
    ];

    public const LISTS = [
        'connection_types' => ['Fiber', 'Cable', 'DSL', '5G', 'LTE', 'T-1', 'Other'],
        'isp_roles' => ['Primary', 'Backup', 'Failover'],
        'billing' => ['Monthly', 'Quarterly', 'Annual', 'One-time', 'Per use'],
        'room_kinds' => ['main', 'it', 'storage', 'other'],
        'tunnel_types' => ['IPsec IKEv2 — route-based (VTI)', 'IPsec IKEv2 — policy-based', 'IPsec IKEv1 — route-based (VTI)', 'IPsec IKEv1 — policy-based', 'GRE over IPsec', 'SSL / other'],
        // HTD-IT VpnTunnel::SUGGEST: both hash namings ("SHA2-256" Cisco FTD / WatchGuard, "SHA-256" others); lifetimes in seconds and hours.
        'encryption' => ['AES-256-GCM', 'AES-256', 'AES-192', 'AES-128-GCM', 'AES-128', '3DES'],
        'hash' => ['SHA2-512', 'SHA2-384', 'SHA2-256', 'SHA-512', 'SHA-384', 'SHA-256', 'SHA-1', 'MD5'],
        'dh' => ['Group 21', 'Group 20', 'Group 19', 'Group 16', 'Group 15', 'Group 14', 'Group 5', 'Group 2', 'None'],
        'lifetime' => ['86400 s', '28800 s', '27000 s', '14400 s', '3600 s', '24 h', '8 h', '4 h', '1 h'],
        'home_isp' => ['Movistar', 'Claro', 'Entel', 'Bitel', 'WIN', 'Comcast Xfinity', 'Spectrum', 'Verizon Fios', 'AT&T', 'Other'],
    ];

    public static function kinds(): array
    {
        $status = 'nullable|in:Active,Inactive';

        return [
            'providers' => [
                // As HTD-IT ProvidersController: Code PRV-#### (given on save when empty), its home location + other locations (branches).
                'table' => 'it_providers', 'search' => ['provider_code', 'name', 'service_type', 'email', 'phone', 'account_number', 'account_rep'], 'order' => 'provider_code',
                'fields' => ['provider_code' => 'nullable|string|max:20', 'location_id' => 'nullable|ref:it_locations', 'other_service_types' => 'nullable|string|max:255',
                    'bandwidth' => 'nullable|string|max:100', 'circuit_id' => 'nullable|string|max:191', 'static_ip_block' => 'nullable|string|max:100',
                    'contract_status' => 'nullable|string|max:30', 'billing_address' => 'nullable|string', 'billing_phone' => 'nullable|string|max:100',
                    'billing_email' => 'nullable|email|max:191', 'name' => 'required|string|max:191', 'service_type' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:60', 'main_phone' => 'nullable|string|max:60',
                    'email' => 'nullable|email|max:191', 'website' => 'nullable|string|max:255', 'support_phone' => 'nullable|string|max:100',
                    'support_email' => 'nullable|email|max:191', 'account_number' => 'nullable|string|max:191', 'address' => 'nullable|string',
                    'notes' => 'nullable|string', 'status' => $status,
                    // Phase 3: the contract and the account rep (HTD-IT's providers).
                    'all_locations' => 'boolean', 'service_description' => 'nullable|string', 'account_rep' => 'nullable|string|max:191', 'rep_phone' => 'nullable|string|max:191',
                    'sla' => 'nullable|string|max:191', 'portal_url' => 'nullable|string|max:191', 'monthly_cost' => 'nullable|numeric|min:0',
                    'contract_start' => 'nullable|date', 'contract_end' => 'nullable|date', 'auto_renew' => 'boolean'],
                'children' => [
                    'branches' => ['table' => 'it_provider_branches', 'fk' => 'provider_id', 'fields' => ['location_id' => 'nullable|ref:it_locations',
                        'account_number' => 'nullable|string|max:191', 'circuit_id' => 'nullable|string|max:191', 'bandwidth' => 'nullable|string|max:100',
                        'monthly_cost' => 'nullable|numeric|min:0', 'contract_end' => 'nullable|date', 'support_phone' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:255']],
                    'contacts' => ['table' => 'it_provider_contacts', 'fk' => 'provider_id', 'fields' => ['location_id' => 'nullable|ref:it_locations',
                        'name' => 'nullable|string|max:191', 'role' => 'nullable|string|max:191', 'phone' => 'nullable|string|max:100', 'ext' => 'nullable|string|max:30',
                        'mobile' => 'nullable|string|max:100', 'email' => 'nullable|email|max:191', 'notes' => 'nullable|string|max:255']],
                ],
            ],
            'licenses' => [
                // As HTD-IT LicensesController: License ID LIC-#### (given on save when empty), statuses Active / Available / Inactive.
                'table' => 'it_licenses', 'search' => ['license_code', 'product', 'type', 'account', 'notes'], 'order' => 'license_code',
                'fields' => ['license_code' => 'nullable|string|max:20', 'product' => 'nullable|string|max:191', 'type' => 'required|string|max:100', 'location_id' => 'nullable|ref:it_locations',
                    'application_id' => 'nullable|ref:it_applications',
                    'provider_id' => 'nullable|ref:it_providers', 'account' => 'nullable|string|max:191', 'serial_number' => 'nullable|string|max:2000',
                    'date_added' => 'nullable|date', 'expiration_date' => 'nullable|date', 'cancel_by' => 'nullable|date',
                    'monthly_cost' => 'nullable|numeric|min:0', 'auto_renew' => 'boolean', 'status' => 'nullable|in:Active,Available,Inactive', 'notes' => 'nullable|string'],
                // The key is encrypted at rest, never in a list, shown in the form to whoever may edit; blank on an edit keeps it.
                'encrypted' => ['serial_number'],
                'children' => ['people' => ['table' => 'it_license_people', 'fk' => 'license_id', 'fields' => ['employee_id' => 'nullable|ref:employees',
                    'asset_id' => 'nullable|ref:it_assets', 'assigned_on' => 'nullable|date']]],
            ],
            'applications' => [
                'table' => 'it_applications', 'search' => ['name', 'category', 'used_by', 'description', 'url'], 'order' => 'sort_order',
                'fields' => ['name' => 'required|string|max:191', 'category' => 'nullable|string|max:50', 'used_by' => 'nullable|string|max:191',
                    'provider_id' => 'nullable|ref:it_providers', 'sort_order' => 'nullable|integer|min:0', 'url' => 'nullable|string|max:255',
                    'description' => 'nullable|string', 'support_phone' => 'nullable|string|max:100', 'support_email' => 'nullable|email|max:191',
                    'support_url' => 'nullable|string|max:255', 'notes' => 'nullable|string', 'status' => $status,
                    // HTD-IT 2026-12-17: the logo's background (white / black / transparent) and size in its tile (40-300 %).
                    'logo_bg' => 'nullable|in:white,black,transparent', 'logo_scale' => 'nullable|integer|min:40|max:300'],
                // Links kept as JSON rows on the record [{label, url}].
                'jsonrows' => ['links' => ['label' => 'nullable|string|max:100', 'url' => 'nullable|string|max:255']],
                'children' => ['contacts' => ['table' => 'it_application_contacts', 'fk' => 'application_id', 'fields' => ['kind' => 'nullable|in:Support,Sales,Account',
                    'name' => 'nullable|string|max:191', 'role' => 'nullable|string|max:191', 'phone' => 'nullable|string|max:191', 'ivr' => 'nullable|string|max:191',
                    'email' => 'nullable|email|max:191']]],
            ],
            'purchases' => [
                'table' => 'it_purchases', 'search' => ['title', 'order_id', 'brand', 'model', 'part_number', 'buyer'], 'order' => 'order_date',
                'fields' => ['title' => 'required|string|max:2000', 'provider_id' => 'nullable|ref:it_providers', 'order_date' => 'nullable|date', 'order_id' => 'nullable|string|max:60',
                    'brand' => 'nullable|string|max:120', 'model' => 'nullable|string|max:120', 'part_number' => 'nullable|string|max:120', 'category' => 'nullable|string|max:120', 'asin' => 'nullable|string|max:20', 'class' => 'nullable|string|max:120',
                    'is_device' => 'boolean', 'quantity' => 'nullable|integer|min:1', 'unit_price' => 'nullable|numeric|min:0', 'total' => 'nullable|numeric|min:0',
                    'buyer' => 'nullable|string|max:120', 'received_date' => 'nullable|date', 'state' => 'nullable|in:pending,assets,non_inventory', 'notes' => 'nullable|string'],
                // The devices it bought: linking one fills its purchase date / provider when empty and notes the order in its Source.
                'children' => ['assets' => ['table' => 'it_purchase_assets', 'fk' => 'purchase_id', 'fields' => ['asset_id' => 'required|ref:it_assets']]],
            ],
            'rooms' => [
                'table' => 'it_rooms', 'search' => ['name', 'notes'], 'order' => 'name',
                'fields' => ['location_id' => 'required|ref:it_locations', 'name' => 'required|string|max:120', 'kind' => 'nullable|in:main,it,storage,other',
                    'status' => $status, 'notes' => 'nullable|string'],
            ],
            'isp' => [
                'table' => 'it_isp_connections', 'search' => ['name', 'account_number', 'circuit_id', 'public_ip', 'wan_ip'], 'order' => 'name',
                'fields' => ['location_id' => 'required|ref:it_locations', 'provider_id' => 'nullable|ref:it_providers', 'firewall_asset_id' => 'nullable|ref:it_assets',
                    'router_asset_id' => 'nullable|ref:it_assets', 'handoff_mode' => 'nullable|in:direct,router', 'name' => 'required|string|max:191',
                    'role' => 'nullable|in:Primary,Backup,Failover', 'connection_type' => 'nullable|string|max:30', 'account_number' => 'nullable|string|max:191',
                    'account_email' => 'nullable|email|max:191', 'account_phone' => 'nullable|string|max:60', 'circuit_id' => 'nullable|string|max:191',
                    'bandwidth_down' => 'nullable|integer|min:0', 'bandwidth_up' => 'nullable|integer|min:0', 'dynamic_ip' => 'boolean',
                    'wan_ip' => 'nullable|ipv4', 'wan_cidr' => 'nullable|integer|min:0|max:32', 'public_ip' => 'nullable|ipv4', 'wan_gateway' => 'nullable|ipv4',
                    'static_block' => 'nullable|ipv4', 'static_block_cidr' => 'nullable|integer|min:0|max:32', 'dns1' => 'nullable|ipv4', 'dns2' => 'nullable|ipv4',
                    'portal_url' => 'nullable|string|max:255', 'install_date' => 'nullable|date', 'contract_term' => 'nullable|string|max:100',
                    'contract_end' => 'nullable|date', 'monthly_cost' => 'nullable|numeric|min:0', 'status' => $status, 'notes' => 'nullable|string'],
                'children' => ['ips' => ['table' => 'it_isp_ips', 'fk' => 'isp_id', 'fields' => ['ip' => 'required|ipv4', 'label' => 'nullable|string|max:150', 'asset_id' => 'nullable|ref:it_assets']]],
            ],
            'vpn' => [
                'table' => 'it_vpn_tunnels', 'search' => ['name', 'tunnel_type', 'a_public_ip', 'b_public_ip'], 'order' => 'name',
                // As HTD-IT: each side = firewall · ISP connection · public IP · protected networks; its location comes from the firewall
                // (save), the pre-shared key lives in the Passwords vault (it_credentials.vpn_id).
                'fields' => ['name' => 'required|string|max:191', 'status' => $status, 'tunnel_type' => 'nullable|string|max:60',
                    'a_firewall_asset_id' => 'required|ref:it_assets', 'a_isp_id' => 'nullable|ref:it_isp_connections',
                    'a_public_ip' => 'nullable|ipv4', 'a_network_ids' => 'nullable|array',
                    'b_firewall_asset_id' => 'nullable|ref:it_assets', 'b_isp_id' => 'nullable|ref:it_isp_connections',
                    'b_public_ip' => 'nullable|ipv4', 'b_network_ids' => 'nullable|array',
                    'p1_encryption' => 'nullable|string|max:60', 'p1_hash' => 'nullable|string|max:60', 'p1_dh_group' => 'nullable|string|max:60', 'p1_lifetime' => 'nullable|string|max:60',
                    'p2_encryption' => 'nullable|string|max:60', 'p2_hash' => 'nullable|string|max:60', 'p2_pfs' => 'nullable|string|max:60', 'p2_lifetime' => 'nullable|string|max:60',
                    'notes' => 'nullable|string'],
                'json' => ['a_network_ids', 'b_network_ids'],
            ],
            'vpn-users' => [
                'table' => 'it_vpn_users', 'search' => ['name', 'username', 'ip_address'], 'order' => 'username',
                'fields' => ['firewall_asset_id' => 'required|ref:it_assets', 'employee_id' => 'nullable|ref:employees', 'name' => 'nullable|string|max:191',
                    'username' => 'required|string|max:191', 'ip_mode' => 'required|in:dhcp,static', 'ip_address' => 'nullable|required_if:ip_mode,static|ipv4', 'status' => $status, 'notes' => 'nullable|string'],
                'encrypted' => [], // the password: Passwords vault (it_credentials, category "VPN client"), saved by ItCatalogController::vpnUserPassword
            ],
            'services' => [
                'table' => 'it_services', 'search' => ['name', 'category', 'account_number', 'contract_number', 'support_phone'], 'order' => 'name',
                'fields' => ['location_id' => 'nullable|ref:it_locations', 'provider_id' => 'nullable|ref:it_providers', 'name' => 'required|string|max:191',
                    'category' => 'nullable|string|max:60', 'description' => 'nullable|string', 'support_phone' => 'nullable|string|max:191',
                    'support_email' => 'nullable|email|max:191', 'ticket_url' => 'nullable|string|max:255', 'portal_url' => 'nullable|string|max:255',
                    'account_number' => 'nullable|string|max:191', 'account_phone' => 'nullable|string|max:100', 'cost' => 'nullable|numeric|min:0', 'billing_frequency' => 'nullable|string|max:30',
                    'contract_start' => 'nullable|date', 'contract_end' => 'nullable|date', 'contract_term' => 'nullable|string|max:60', 'auto_renew' => 'boolean',
                    'cancellation_notice' => 'nullable|string|max:100', 'contract_number' => 'nullable|string|max:191', 'notes' => 'nullable|string', 'status' => $status],
                'children' => ['contacts' => ['table' => 'it_service_contacts', 'fk' => 'service_id', 'fields' => ['name' => 'nullable|string|max:191',
                    'role' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:100', 'ivr' => 'nullable|string|max:191', 'email' => 'nullable|email|max:191']]],
            ],
        ];
    }

    public static function areaOf(?string $category, ?int $providerId = null, ?int $cid = null): string
    {
        return ($cid ? ItDroplists::areas($cid, 'service_categories') : self::SERVICE_CATEGORIES)[$category] ?? 'building';
    }
}
