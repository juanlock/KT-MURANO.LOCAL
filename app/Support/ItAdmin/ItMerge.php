<?php

namespace App\Support\ItAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HTD-IT's record merge (RecordMerge, 2026-12-13): two records of the same thing become one. The form's [Merge] picks the
 * other record and, per differing field, which value stays; everything linked to the other one moves to the kept one
 * (KINDS[kind]['links']; a row that would repeat a pair in a link table is dropped), notes are joined, "Merged with …"
 * goes to Source and the other is deleted. Secrets (passwords) are never shown nor compared: the kept record's stay.
 */
class ItMerge
{
    public const KINDS = [
        'providers' => ['table' => 'it_providers', 'title' => 'name', 'search' => ['name', 'provider_code', 'account_number', 'service_type', 'support_phone'],
            'sub' => ['service_type', 'account_number'],
            'links' => [['it_purchases', 'provider_id'], ['it_services', 'provider_id'], ['it_provider_contacts', 'provider_id'], ['it_provider_branches', 'provider_id'],
                ['it_isp_connections', 'provider_id'], ['it_assets', 'provider_id'], ['it_licenses', 'provider_id'], ['it_credentials', 'provider_id'], ['it_applications', 'provider_id']]],
        'isp' => ['table' => 'it_isp_connections', 'title' => 'name', 'search' => ['name', 'account_number', 'connection_type'], 'sub' => ['role', 'account_number'],
            'links' => [['it_networks', 'isp_id'], ['it_isp_ips', 'isp_id'], ['it_credentials', 'isp_id'], ['it_vpn_tunnels', 'a_isp_id'], ['it_vpn_tunnels', 'b_isp_id'],
                ['it_monitor_checks', 'isp_connection_id']]],
        'networks' => ['table' => 'it_networks', 'title' => 'name', 'search' => ['name', 'network_address', 'gateway', 'vlan'], 'sub' => ['type', 'network_address'],
            'links' => [['it_assets', 'ip_network_id'], ['it_assets', 'wifi_network_id'], ['it_assets', 'wan_network_id'], ['it_assets', 'mgmt_network_id'],
                ['it_network_scans', 'network_id'], ['it_asset_extra_ips', 'network_id'], ['it_ip_history', 'network_id'], ['it_photos', 'network_id']]],
        'licenses' => ['table' => 'it_licenses', 'title' => 'product', 'search' => ['product', 'license_code', 'account', 'serial_number'], 'sub' => ['license_code', 'account'],
            'links' => [['it_license_people', 'license_id']]],
        'applications' => ['table' => 'it_applications', 'title' => 'name', 'search' => ['name', 'category', 'url'], 'sub' => ['category', 'url'],
            'links' => [['it_credentials', 'application_id'], ['it_licenses', 'application_id'], ['it_kb_articles', 'application_id'],
                ['it_kb_article_applications', 'application_id'], ['it_application_contacts', 'application_id']]],
        'passwords' => ['table' => 'it_credentials', 'title' => 'name', 'search' => ['name', 'username', 'url', 'category'], 'sub' => ['category', 'username'],
            'links' => [['it_credential_files', 'credential_id'], ['it_credential_logs', 'credential_id'], ['it_credential_history', 'credential_id'], ['it_vpn_users', 'credential_id']]],
        'services' => ['table' => 'it_services', 'title' => 'name', 'search' => ['name', 'category', 'account_number', 'support_phone'], 'sub' => ['category', 'account_number'],
            'links' => []],
    ];

    /** Never compared field by field. */
    private const SKIP = ['id', 'company_id', 'notes', 'source_note', 'source', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at', 'logo',
        'password', 'extra_passwords', 'secret', 'psk'];

    /** A foreign key shown by name: column => [table, name column]. */
    private const NAMES = ['location_id' => ['it_locations', 'name'], 'provider_id' => ['it_providers', 'name'], 'application_id' => ['it_applications', 'name'],
        'isp_id' => ['it_isp_connections', 'name'], 'firewall_asset_id' => ['it_assets', 'asset_tag'], 'router_asset_id' => ['it_assets', 'asset_tag'],
        'linked_asset_id' => ['it_assets', 'asset_tag']];

    public static function kind(string $kind): array
    {
        abort_unless(isset(self::KINDS[$kind]), 404);

        return self::KINDS[$kind];
    }

    public static function row(int $cid, string $kind, int $id): object
    {
        $row = DB::table(self::kind($kind)['table'])->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($row, 404);

        return $row;
    }

    private static function label(array $k, object $r): array
    {
        $sub = implode(' · ', array_filter(array_map(fn ($c) => (string) ($r->{$c} ?? ''), $k['sub'])));

        return ['id' => $r->id, 'title' => (string) ($r->{$k['title']} ?? "#{$r->id}"), 'sub' => $sub];
    }

    /** The other records the user can merge into this one: by text, or (no text) the ones that look the same first. */
    public static function search(int $cid, string $kind, int $id, string $q): array
    {
        $k = self::kind($kind);
        $me = self::row($cid, $kind, $id);
        $qb = DB::table($k['table'])->where('company_id', $cid)->where('id', '!=', $id);
        $q = trim($q);
        if ($q === '') {
            $q = (string) ($me->{$k['title']} ?? '');
            $q = mb_substr(preg_split('/[\s\-_.·,]+/u', $q)[0] ?? '', 0, 20);
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $qb->where(function ($w) use ($k, $like) {
                foreach ($k['search'] as $c) {
                    $w->orWhere($c, 'like', $like);
                }
            });
        }

        return $qb->orderBy($k['title'])->limit(30)->get()->map(fn ($r) => self::label($k, $r))->all();
    }

    private static function shown(string $col, $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        if (isset(self::NAMES[$col])) {
            [$t, $n] = self::NAMES[$col];
            $name = DB::table($t)->where('id', $v)->value($n);

            return $name !== null ? (string) $name : "#{$v}";
        }

        return (string) $v;
    }

    /** Field by field: the fields whose values differ (the kept one's value is the default). */
    public static function preview(int $cid, string $kind, int $id, int $other): array
    {
        abort_if($id === $other, 422, __('Pick another record.'));
        $k = self::kind($kind);
        $a = self::row($cid, $kind, $id);
        $b = self::row($cid, $kind, $other);
        $fields = [];
        foreach (Schema::getColumnListing($k['table']) as $c) {
            if (in_array($c, self::SKIP, true) || str_ends_with($c, '_key')) {
                continue;
            }
            $va = $a->{$c} ?? null;
            $vb = $b->{$c} ?? null;
            if ((string) $va === (string) $vb || $vb === null || $vb === '') {
                continue;
            }
            $fields[] = ['field' => $c, 'keep' => self::shown($c, $va), 'other' => self::shown($c, $vb), 'default' => ($va === null || $va === '') ? 'other' : 'keep'];
        }
        $links = [];
        foreach ($k['links'] as [$t, $col]) {
            if (Schema::hasTable($t) && Schema::hasColumn($t, $col)) {
                $n = DB::table($t)->where($col, $other)->count();
                if ($n) {
                    $links[] = ['table' => preg_replace('/^it_/', '', $t), 'count' => $n];
                }
            }
        }

        return ['keep' => self::label($k, $a), 'other' => self::label($k, $b), 'fields' => $fields, 'links' => $links];
    }

    /** Merges $other into $id: the fields named in $take come from the other one; links move; the other is deleted. */
    public static function merge(int $cid, string $kind, int $id, int $other, array $take, string $user): array
    {
        $k = self::kind($kind);
        $p = self::preview($cid, $kind, $id, $other);
        $allowed = array_column($p['fields'], 'field');
        $a = self::row($cid, $kind, $id);
        $b = self::row($cid, $kind, $other);
        $cols = Schema::getColumnListing($k['table']);

        DB::transaction(function () use ($k, $id, $other, $take, $allowed, $a, $b, $cols, $user) {
            $set = [];
            foreach ($take as $f) {
                if (in_array($f, $allowed, true)) {
                    $set[$f] = $b->{$f};
                }
            }
            if (in_array('notes', $cols, true) && trim((string) ($b->notes ?? '')) !== '') {
                $set['notes'] = trim(trim((string) ($a->notes ?? '')) . "\n" . trim((string) $b->notes));
            }
            if (in_array('source_note', $cols, true)) {
                $set['source_note'] = trim(trim((string) ($a->source_note ?? '')) . ' · ' . 'Merged with #' . $b->id . ' "' . ($b->{$k['title']} ?? '') . '" by ' . $user . ' ' . now()->format('Y-m-d'), ' ·');
            }
            if (in_array('updated_at', $cols, true)) {
                $set['updated_at'] = now();
            }
            // unique columns (a name, a code): free the other's value first so the kept one can take it
            $tmp = [];
            foreach ($set as $f => $v) {
                if ($v !== null && in_array($f, ['name', 'code', 'provider_code', 'license_code', 'asset_tag'], true)) {
                    $tmp[$f] = $b->{$f} . ' (merged ' . $b->id . ')';
                }
            }
            if ($tmp) {
                DB::table($k['table'])->where('id', $other)->update($tmp);
            }
            if ($set) {
                DB::table($k['table'])->where('id', $id)->update($set);
            }
            foreach ($k['links'] as [$t, $col]) {
                if (! Schema::hasTable($t) || ! Schema::hasColumn($t, $col)) {
                    continue;
                }
                // a pair already linked to the kept record is dropped, the rest moves
                DB::statement("UPDATE IGNORE `{$t}` SET `{$col}` = ? WHERE `{$col}` = ?", [$id, $other]);
                DB::table($t)->where($col, $other)->delete();
            }
            DB::table($k['table'])->where('id', $other)->delete();
        });

        return self::label($k, self::row($cid, $kind, $id));
    }
}
