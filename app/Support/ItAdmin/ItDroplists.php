<?php

namespace App\Support\ItAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin -> Droplists as HTD-IT (Settings -> Droplists, 2026-12-14): the drop lists of the IT Admin forms become editable
 * per company. The options live in `it_droplist_options` (company · list · value · active · area · sort_order); this registry
 * says, per list: the form it belongs to, the record column(s) it fills (a rename updates the records using it), whether its
 * options carry an IT area (providers' service types, services' types) and the values the code relies on (locked: never
 * renamed, removed or switched off). The defaults (the old constants) seed a list the first time a company reads it.
 */
class ItDroplists
{
    /** key => [form, [label en, es], columns (table.column, [] = suggestions only), hasArea, locked values] */
    public static function lists(): array
    {
        return [
            // One Service type list for providers (type + "Also provides") and services (HTD-IT 2026-12-18, unify service types).
            'service_types' => ['Services & Providers', ['Service type', 'Tipo de servicio'], ['it_services.category', 'it_providers.service_type'], true, ['Other']],
            'billing' => ['Services', ['Billing frequency', 'Frecuencia de facturación'], ['it_services.billing_frequency'], false, []],
            'isp_roles' => ['ISP Connections', ['Role', 'Rol'], ['it_isp_connections.role'], false, ['Primary', 'Backup', 'Failover']],
            'connection_types' => ['ISP Connections', ['Connection type', 'Tipo de conexión'], ['it_isp_connections.connection_type'], false, []],
            'app_categories' => ['Applications', ['Category', 'Categoría'], ['it_applications.category'], false, []],
            'license_types' => ['Licenses', ['License type', 'Tipo de licencia'], ['it_licenses.type'], false, []],
            'tunnel_types' => ['VPN tunnels', ['Connection type', 'Tipo de conexión'], ['it_vpn_tunnels.tunnel_type'], false, []],
            'encryption' => ['VPN tunnels', ['Suggestions: encryption', 'Sugerencias: cifrado'], [], false, []],
            'hash' => ['VPN tunnels', ['Suggestions: hash', 'Sugerencias: hash'], [], false, []],
            'dh' => ['VPN tunnels', ['Suggestions: DH group', 'Sugerencias: grupo DH'], [], false, []],
            'lifetime' => ['VPN tunnels', ['Suggestions: lifetime', 'Sugerencias: duración'], [], false, []],
            'uplink_media' => ['Assets', ['Uplink link', 'Enlace de subida'], ['it_assets.uplink_medium'], false, ['Copper', 'Fiber', 'Stack']],
            'home_isp' => ['Home offices', ['Home internet providers (suggestions)', 'Proveedores de internet de casa (sugerencias)'], [], false, []],
        ];
    }

    /** The two old lists, now one (2026-12-18): code and screens may still ask for them by these names. */
    public const ALIASES = ['provider_types' => 'service_types', 'service_categories' => 'service_types'];

    /** The provider's "Also provides" (it_providers.other_service_types): a ", "-joined text of service types. */
    public const ALSO_PROVIDES = 'it_providers.other_service_types';

    /** HTD-IT's unified vocabulary: value => area. */
    public const SERVICE_TYPES = [
        'Internet' => 'internet', 'Internet Air / 5G' => 'internet', 'Private circuit (MPLS / Metro-E)' => 'internet', 'Network / Firewall support' => 'internet',
        'Phone system' => 'telephony', 'Voice / Phone lines' => 'telephony', 'Turrets / Trading voice (ARDs)' => 'telephony',
        'Cell phones / Mobile lines' => 'telephony', 'Video conferencing' => 'telephony',
        'Market data' => 'systems', 'IT support / Managed services' => 'systems', 'Hardware vendor / Supplies' => 'systems', 'Printers / Copiers' => 'systems',
        'Antivirus / Security' => 'systems', 'E-mail / Archiving' => 'systems', 'Cloud / Backup / Storage' => 'systems', 'Software / Licensing' => 'systems',
        'Certificates / SSL / Domains' => 'systems',
        'Cable TV' => 'building', 'Security / Alarm / Access control' => 'building', 'Facilities maintenance (A/C…)' => 'building',
        'Building / Landlord' => 'building', 'Other' => 'building',
    ];

    /** Old value (either old list) => its unified name (only the ones that change). */
    public const SERVICE_TYPE_MAP = [
        'Air conditioning' => 'Facilities maintenance (A/C…)', 'Backup / Storage' => 'Cloud / Backup / Storage', 'Card access' => 'Security / Alarm / Access control',
        'Cell phones' => 'Cell phones / Mobile lines', 'Certificates / Domains' => 'Certificates / SSL / Domains', 'E-mail' => 'E-mail / Archiving',
        'Firewall / Network' => 'Network / Firewall support', 'Hardware support' => 'Hardware vendor / Supplies', 'Internet / Circuits' => 'Internet',
        'VoIP / Phone lines' => 'Voice / Phone lines', 'Software' => 'Software / Licensing', 'Cloud / Hosting' => 'Cloud / Backup / Storage',
        'Antivirus / Security software' => 'Antivirus / Security', 'Cloud / Hosting / Storage' => 'Cloud / Backup / Storage',
        'Copiers / Printers' => 'Printers / Copiers', 'SSL / Domains' => 'Certificates / SSL / Domains',
    ];

    public static function key(string $key): string
    {
        return self::ALIASES[$key] ?? $key;
    }

    /** "A, B" -> ['A', 'B'] (the "Also provides" text). */
    public static function splitTypes(?string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\s*[,;]\s*/', (string) $text)))));
    }

    /** The old constants: value => area (or null). */
    public static function defaults(string $key): array
    {
        $plain = fn (array $v) => array_fill_keys($v, null);

        return match (self::key($key)) {
            'service_types' => self::SERVICE_TYPES,
            'app_categories' => $plain(['Accounting', 'Communication', 'CRM', 'E-mail', 'ERP', 'Market data', 'Office', 'Security', 'Storage / Backup', 'Trading', 'Other']),
            'license_types' => $plain(['Office License', 'Operating system', 'Antivirus', 'Software subscription', 'Cloud / SaaS', 'Market data terminal', 'Other']),
            'uplink_media' => $plain(ItAssetTypes::UPLINK_MEDIA),
            'home_isp' => $plain(array_values(array_unique(array_merge(ItCatalog::LISTS['home_isp'], \App\Http\Controllers\ItAdmin\ItHomeOfficeController::HOME_ISPS)))),
            default => $plain(ItCatalog::LISTS[$key] ?? []),
        };
    }

    private static array $cache = [];

    /** Every option (active and not), in the list's order: [value => ['id', 'active', 'area', 'locked']]. */
    public static function all(int $cid, string $key): array
    {
        $key = self::key($key);
        if (isset(self::$cache["$cid|$key"])) {
            return self::$cache["$cid|$key"];
        }
        $def = self::lists()[$key] ?? null;
        if (! $def) {
            return [];
        }
        if (! Schema::hasTable('it_droplist_options')) {
            return collect(self::defaults($key))->map(fn ($a) => ['id' => null, 'active' => true, 'area' => $a, 'locked' => false])->all();
        }
        $q = fn () => DB::table('it_droplist_options')->where('company_id', $cid)->where('list', $key)->orderBy('sort_order')->orderBy('id')->get();
        $rows = $q();
        if ($rows->isEmpty()) {
            $i = 0;
            foreach (self::defaults($key) as $v => $area) {
                DB::table('it_droplist_options')->insertOrIgnore(['company_id' => $cid, 'list' => $key, 'value' => $v, 'area' => $area,
                    'active' => 1, 'sort_order' => ++$i, 'created_at' => now(), 'updated_at' => now()]);
            }
            $rows = $q();
        }
        $out = [];
        foreach ($rows as $r) {
            $out[$r->value] = ['id' => $r->id, 'active' => (bool) $r->active, 'area' => $r->area, 'locked' => in_array($r->value, $def[4], true)];
        }

        return self::$cache["$cid|$key"] = $out;
    }

    /** The ACTIVE values (the forms; a record keeps showing its own switched-off value). */
    public static function values(int $cid, string $key): array
    {
        return array_map('strval', array_keys(array_filter(self::all($cid, $key), fn ($o) => $o['active'])));
    }

    /** value => area of a list with areas (active and not: a record's area never depends on the switch). */
    public static function areas(int $cid, string $key): array
    {
        return collect(self::all($cid, $key))->map(fn ($o) => $o['area'] ?: 'building')->all();
    }

    /** Every list for the forms (options endpoint): area lists as value => area, the others as [values]. */
    public static function forScreen(int $cid): array
    {
        $out = [];
        foreach (self::lists() as $key => $def) {
            $out[$key] = $def[3]
                ? collect(self::all($cid, $key))->filter(fn ($o) => $o['active'])->map(fn ($o) => $o['area'] ?: 'building')->all()
                : self::values($cid, $key);
        }
        foreach (self::ALIASES as $old => $new) { // the screens still read the old names
            $out[$old] = $out[$new];
        }

        return $out;
    }

    /** How many records use a value. */
    public static function usage(int $cid, string $key, string $value): int
    {
        $key = self::key($key);
        $n = 0;
        if ($key === 'service_types') {
            [$t, $c] = explode('.', self::ALSO_PROVIDES);
            if (Schema::hasColumn($t, $c)) {
                $n += DB::table($t)->where('company_id', $cid)->where($c, 'like', '%' . $value . '%')->pluck($c)
                    ->filter(fn ($txt) => in_array($value, self::splitTypes($txt), true))->count();
            }
        }
        foreach (self::lists()[$key][2] ?? [] as $col) {
            [$t, $c] = explode('.', $col);
            if (Schema::hasColumn($t, $c)) {
                $n += DB::table($t)->where('company_id', $cid)->where($c, $value)->count();
            }
        }

        return $n;
    }

    /** A service type renamed: the providers' "Also provides" texts follow it. Returns the providers changed. */
    public static function renameAlsoProvides(int $cid, string $old, string $new): int
    {
        [$t, $c] = explode('.', self::ALSO_PROVIDES);
        $n = 0;
        foreach (DB::table($t)->where('company_id', $cid)->where($c, 'like', '%' . $old . '%')->get(['id', $c]) as $r) {
            $types = self::splitTypes($r->$c);
            if (in_array($old, $types, true)) {
                $types = array_values(array_unique(array_map(fn ($x) => $x === $old ? $new : $x, $types)));
                DB::table($t)->where('id', $r->id)->update([$c => implode(', ', $types)]);
                $n++;
            }
        }

        return $n;
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
