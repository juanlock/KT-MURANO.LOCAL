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
            'provider_types' => ['Providers', ['Service type', 'Tipo de servicio'], ['it_providers.service_type'], true, []],
            'service_categories' => ['Services', ['Type', 'Tipo'], ['it_services.category'], true, []],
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

    /** The old constants: value => area (or null). */
    public static function defaults(string $key): array
    {
        $plain = fn (array $v) => array_fill_keys($v, null);

        return match ($key) {
            'provider_types' => collect(ItCatalog::PROVIDER_TYPES)->mapWithKeys(fn ($t) => [$t => ItCatalog::PROVIDER_AREAS[$t] ?? 'building'])->all(),
            'service_categories' => ItCatalog::SERVICE_CATEGORIES,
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

        return $out;
    }

    /** How many records use a value. */
    public static function usage(int $cid, string $key, string $value): int
    {
        $n = 0;
        foreach (self::lists()[$key][2] ?? [] as $col) {
            [$t, $c] = explode('.', $col);
            if (Schema::hasColumn($t, $c)) {
                $n += DB::table($t)->where('company_id', $cid)->where($c, $value)->count();
            }
        }

        return $n;
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
