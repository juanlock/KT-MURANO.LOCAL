<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\CompanyFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> Passwords (2026-11-29, from HTD-IT's credentials vault). Its own permission itadmin_passwords (HTD-IT: Super
 * Admin only; here the company's IT Admin -- the SuperAdmin always). The list never carries a password or a secret; reveal()
 * returns one entry's secrets and logs it; every create / change / delete / file is logged too (it_credential_logs). The form
 * never pre-fills secrets: blank = keep, typed = replace (the old value goes to it_credential_history, encrypted), "clear" =
 * remove. Attached files are private (files/company_{id}/itadmin/vault/), served only here.
 *
 *  GET itadmin/vault   GET itadmin/vault/{id}   POST / PUT / DELETE itadmin/vault[/{id}]   POST itadmin/vault/{id}/reveal
 *  GET itadmin/vault/{id}/history   GET itadmin/vault-log   POST itadmin/vault/{id}/files   GET / DELETE itadmin/vault/files/{fid}
 */
class ItVaultController extends ItAdminController
{
    public const CATEGORIES = ['Application', 'Branch email default', 'Cloud / Hosting', 'Domain / DNS', 'E-mail', 'Firewall', 'ISP / Router', 'Network device', 'Phone system',
        'Printer', 'Server', 'Software license', 'VPN', 'VPN client', 'Portal', 'Website', 'Wi-Fi', 'Other'];

    private const LINKS = ['location_id' => 'it_locations', 'provider_id' => 'it_providers', 'asset_id' => 'it_assets', 'isp_id' => 'it_isp_connections',
        'vpn_id' => 'it_vpn_tunnels', 'service_id' => 'it_services', 'employee_id' => 'employees', 'application_id' => 'it_applications'];

    private function log(Request $request, int $cid, ?object $c, string $action): void
    {
        DB::table('it_credential_logs')->insert(['company_id' => $cid, 'credential_id' => $c->id ?? null, 'credential_name' => $c->name ?? null,
            'user_id' => $request->user('api')->id, 'action' => mb_substr($action, 0, 255), 'ip' => $request->ip(), 'created_at' => now()]);
    }

    private function entry(Request $request, int $id): array
    {
        $this->allow($request, 'itadmin_passwords');
        $cid = $this->company($request);
        $c = DB::table('it_credentials')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($c, 404);

        return [$cid, $c];
    }

    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_passwords');
        $cid = $this->company($request);
        $q = DB::table('it_credentials as c')->leftJoin('it_locations as l', 'l.id', '=', 'c.location_id')->leftJoin('it_providers as p', 'p.id', '=', 'c.provider_id')
            ->leftJoin('it_assets as a', 'a.id', '=', 'c.asset_id')->leftJoin('employees as e', 'e.id', '=', 'c.employee_id')->where('c.company_id', $cid)
            ->when($request->filled('category'), fn ($q) => $q->where('c.category', $request->category))
            ->when($request->filled('location_id'), fn ($q) => $q->where('c.location_id', (int) $request->location_id))
            ->when($request->filled('status'), fn ($q) => $q->where('c.status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('c.name', 'like', "%{$request->search}%")->orWhere('c.username', 'like', "%{$request->search}%")
                ->orWhere('c.url', 'like', "%{$request->search}%")->orWhere('p.name', 'like', "%{$request->search}%")->orWhere('a.asset_tag', 'like', "%{$request->search}%")));
        if ($request->filled('itt') || $request->has('colFilters') || $request->filled('_colValues')) {
            // HTD-IT's list (passwords/index): Name · Category · Application · Location · Provider · Device · Employee · Username ·
            // Phone linked · URL · Updated; ISP connection, VPN tunnel, Service, Notes, Source, Created by / Updated by, Created hidden.
            // Never a password or secret.
            $sub = fn ($t, $col, $fk) => "(SELECT x.$col FROM $t x WHERE x.id = c.$fk)";
            $usr = fn ($fk) => "(SELECT u.username FROM users u WHERE u.id = c.$fk)";
            $cols = ['name' => ['sql' => 'c.name'], 'category' => ['sql' => 'c.category'], 'application' => ['sql' => $sub('it_applications', 'name', 'application_id')],
                'location' => ['sql' => 'l.name'], 'provider' => ['sql' => 'p.name'], 'asset' => ['sql' => 'a.asset_tag'],
                'employee' => ['sql' => "TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,'')))"], 'username' => ['sql' => 'c.username'],
                'phone' => ['sql' => 'c.phone'], 'url' => ['sql' => 'c.url'], 'updated_at' => ['sql' => 'c.updated_at', 'type' => 'date'],
                'isp' => ['sql' => $sub('it_isp_connections', 'name', 'isp_id')], 'vpn' => ['sql' => $sub('it_vpn_tunnels', 'name', 'vpn_id')],
                'service' => ['sql' => $sub('it_services', 'name', 'service_id')], 'notes' => ['sql' => 'c.notes'], 'source_note' => ['sql' => 'c.source_note'],
                'created_by_name' => ['sql' => $usr('created_by')], 'updated_by_name' => ['sql' => $usr('updated_by')],
                'created_at' => ['sql' => 'c.created_at', 'type' => 'date'], 'id' => ['sql' => 'c.id', 'type' => 'num']];
            $select = ['c.id', 'c.status', ...array_map(fn ($f) => "c.$f as _$f", array_keys(self::LINKS)), DB::raw('c.password IS NOT NULL as has_password'), DB::raw('c.secret IS NOT NULL as has_secret')];
            foreach ($cols as $k => $c) {
                if ($k !== 'id') {
                    $select[] = DB::raw("{$c['sql']} as `$k`");
                }
            }

            return \App\Support\ItAdmin\ItTable::respond($request, $q, $cols, ['select' => $select, 'countKey' => 'c.id', 'status' => "c.status = 'Active'",
                'defaultSort' => ['name', 'asc'], 'extra' => ['categories' => self::CATEGORIES]]);
        }
        $total = (clone $q)->count();
        $limit = (int) ($request->limit ?: 20);
        $sort = in_array($request->SortField, ['name', 'category', 'username', 'updated_at'], true) ? 'c.' . $request->SortField : 'c.name';
        // Never a password / secret here: only whether there is one.
        $rows = $q->orderBy($sort, $request->SortType === 'desc' ? 'desc' : 'asc')->offset(max(0, ((int) $request->page - 1) * $limit))->limit($limit > 0 ? $limit : 100000)
            ->get(['c.id', 'c.name', 'c.category', 'c.url', 'c.username', 'c.status', 'c.updated_at', 'c.location_id', 'l.name as location', 'p.name as provider',
                'a.asset_tag as asset', DB::raw("TRIM(CONCAT(e.firstname, ' ', COALESCE(e.lastname, ''))) as employee"),
                DB::raw('c.password IS NOT NULL as has_password'), DB::raw('c.secret IS NOT NULL as has_secret'), DB::raw('c.extra_passwords IS NOT NULL as has_extra')]);

        return response()->json(['rows' => $rows, 'totalRows' => $total, 'categories' => self::CATEGORIES]);
    }

    /** The entry without its secrets (the edit form) + its files. */
    public function show(Request $request, int $id)
    {
        [, $c] = $this->entry($request, $id);
        $extra = $c->extra_passwords ? (json_decode(rescue(fn () => Crypt::decryptString($c->extra_passwords), '[]', false), true) ?: []) : [];

        return response()->json(['row' => collect((array) $c)->except(['password', 'secret', 'extra_passwords'])->all() + [
            'has_password' => (bool) $c->password, 'has_secret' => (bool) $c->secret,
            'extra_labels' => array_map(fn ($x) => ['label' => $x['label'] ?? ''], $extra),
            'files' => DB::table('it_credential_files')->where('credential_id', $c->id)->orderBy('id')->get(['id', 'name', 'size', 'created_at']),
        ]]);
    }

    /** One entry's secrets, logged. */
    public function reveal(Request $request, int $id)
    {
        [$cid, $c] = $this->entry($request, $id);
        $this->log($request, $cid, $c, 'Revealed');
        $dec = fn ($v) => $v ? rescue(fn () => Crypt::decryptString($v), null, false) : null;

        return response()->json(['username' => $c->username, 'password' => $dec($c->password), 'secret' => $dec($c->secret),
            'extra' => $c->extra_passwords ? (json_decode((string) $dec($c->extra_passwords), true) ?: []) : []]);
    }

    public function history(Request $request, int $id)
    {
        [$cid, $c] = $this->entry($request, $id);
        $this->log($request, $cid, $c, 'Viewed the password history');
        $rows = DB::table('it_credential_history as h')->leftJoin('users as u', 'u.id', '=', 'h.changed_by')->where('h.credential_id', $c->id)->orderByDesc('h.id')->limit(50)
            ->get(['h.field', 'h.value', 'h.created_at', 'u.username'])
            ->map(fn ($h) => ['field' => $h->field, 'value' => rescue(fn () => Crypt::decryptString($h->value), null, false), 'at' => $h->created_at, 'by' => $h->username]);
        $logs = DB::table('it_credential_logs as g')->leftJoin('users as u', 'u.id', '=', 'g.user_id')->where('g.credential_id', $c->id)->orderByDesc('g.id')->limit(100)
            ->get(['g.action', 'g.ip', 'g.created_at', 'u.username']);

        return response()->json(['history' => $rows, 'logs' => $logs]);
    }

    public function log_(Request $request)
    {
        $this->allow($request, 'itadmin_passwords');
        $cid = $this->company($request);

        return response()->json(['rows' => DB::table('it_credential_logs as g')->leftJoin('users as u', 'u.id', '=', 'g.user_id')->where('g.company_id', $cid)
            ->orderByDesc('g.id')->limit(300)->get(['g.credential_id', 'g.credential_name', 'g.action', 'g.ip', 'g.created_at', 'u.username'])]);
    }

    /** HTD-IT's inline editing of the passwords list: never a password or a secret; logged as every change. POST itadmin/vault/{id}/inline */
    public function inline(Request $request, int $id)
    {
        [$cid, $c] = $this->entry($request, $id);
        $rules = ['name' => 'required|string|max:191', 'category' => 'nullable|string|max:50', 'url' => 'nullable|string|max:255',
            'username' => 'nullable|string|max:191', 'phone' => 'nullable|string|max:60'];
        $refs = [];
        foreach (self::LINKS as $f => $t) {
            $rules[$f] = 'nullable|integer';
            $refs[$f] = $t;
        }
        [$field] = \App\Support\ItAdmin\ItInline::apply($request, $cid, 'it_credentials', $c->id, $rules, $refs);
        $this->log($request, $cid, $c, 'Edited ' . $field . ' (inline)');

        return response()->json(['success' => true, 'message' => __('Saved')]);
    }

    public function save(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_passwords');
        $cid = $this->company($request);
        $rules = ['name' => 'required|string|max:191', 'category' => 'nullable|string|max:50', 'url' => 'nullable|string|max:255', 'username' => 'nullable|string|max:191',
            'phone' => 'nullable|string|max:60', 'password' => 'nullable|string|max:1000', 'secret' => 'nullable|string|max:5000', 'notes' => 'nullable|string', 'status' => 'nullable|in:Active,Inactive',
            'extra' => 'nullable|array|max:20', 'extra.*.label' => 'nullable|string|max:100', 'extra.*.value' => 'nullable|string|max:1000',
            'clear_password' => 'boolean', 'clear_secret' => 'boolean'];
        foreach (self::LINKS as $f => $t) {
            $rules[$f] = 'nullable|integer';
        }
        $d = $request->validate($rules);
        foreach (self::LINKS as $f => $t) {
            if (! empty($d[$f]) && ! DB::table($t)->where('company_id', $cid)->where('id', $d[$f])->exists()) {
                abort(422, __('Not found in this company.'));
            }
        }
        $old = $id ? DB::table('it_credentials')->where('company_id', $cid)->where('id', $id)->first() : null;
        abort_if($id && ! $old, 404);
        $uid = $request->user('api')->id;
        $row = collect($d)->only(array_merge(['name', 'category', 'url', 'username', 'phone', 'notes'], array_keys(self::LINKS)))->all()
            + ['status' => $d['status'] ?? 'Active', 'updated_by' => $uid, 'updated_at' => now()];
        $changed = [];
        foreach (['password', 'secret'] as $f) {
            $v = $d[$f] ?? null;
            if ($v !== null && $v !== '') {
                $row[$f] = Crypt::encryptString($v);
                $changed[] = $f;
            } elseif (! empty($d["clear_$f"])) {
                $row[$f] = null;
                $changed[] = "$f removed";
            }
        }
        // Additional passwords: a row with a label and no value keeps its stored value (same label).
        if (array_key_exists('extra', $d)) {
            $prev = $old && $old->extra_passwords ? collect(json_decode(rescue(fn () => Crypt::decryptString($old->extra_passwords), '[]', false), true) ?: [])->keyBy('label') : collect();
            $list = [];
            foreach ((array) $d['extra'] as $x) {
                $label = trim((string) ($x['label'] ?? ''));
                $value = (string) ($x['value'] ?? '');
                if ($label === '' && $value === '') {
                    continue;
                }
                $list[] = ['label' => $label, 'value' => $value !== '' ? $value : (string) ($prev[$label]['value'] ?? '')];
            }
            $row['extra_passwords'] = $list ? Crypt::encryptString(json_encode($list, JSON_UNESCAPED_UNICODE)) : null;
        }

        $id = DB::transaction(function () use ($id, $row, $old, $cid, $uid, $request) {
            if ($id) {
                foreach (['password', 'secret'] as $f) {
                    if (array_key_exists($f, $row) && $old->$f) {
                        DB::table('it_credential_history')->insert(['credential_id' => $id, 'field' => $f, 'value' => $old->$f, 'changed_by' => $uid, 'created_at' => now()]);
                    }
                }
                DB::table('it_credentials')->where('id', $id)->update($row);
            } else {
                $id = DB::table('it_credentials')->insertGetId($row + ['company_id' => $cid, 'created_by' => $uid, 'created_at' => now()]);
            }

            return $id;
        });
        $this->log($request, $cid, (object) ['id' => $id, 'name' => $row['name']], $old ? 'Updated' . ($changed ? ' (' . implode(', ', $changed) . ')' : '') : 'Created');

        return response()->json(['success' => true, 'id' => $id]);
    }

    public function destroy(Request $request, int $id)
    {
        [$cid, $c] = $this->entry($request, $id);
        DB::transaction(function () use ($c, $cid) {
            foreach (DB::table('it_credential_files')->where('credential_id', $c->id)->get() as $f) {
                if (CompanyFiles::owns($f->path, $cid, 'itadmin')) {
                    @unlink(public_path($f->path));
                }
            }
            DB::table('it_credential_files')->where('credential_id', $c->id)->delete();
            DB::table('it_credential_history')->where('credential_id', $c->id)->delete();
            DB::table('it_credentials')->where('id', $c->id)->delete();
        });
        $this->log($request, $cid, $c, 'Deleted');

        return response()->json(['success' => true]);
    }

    public function uploadFile(Request $request, int $id)
    {
        [$cid, $c] = $this->entry($request, $id);
        $request->validate(['file' => 'required|file|max:20480']);
        $f = $request->file('file');
        $path = CompanyFiles::putUpload($cid, 'itadmin/vault', $f, true);
        CompanyFiles::protect(public_path(CompanyFiles::dir($cid, 'itadmin', true)));
        DB::table('it_credential_files')->insert(['credential_id' => $c->id, 'name' => mb_substr($f->getClientOriginalName(), 0, 255), 'path' => $path,
            'mime' => $f->getClientMimeType(), 'size' => (int) filesize(public_path($path)), 'uploaded_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->log($request, $cid, $c, 'File attached: ' . $f->getClientOriginalName());

        return response()->json(['success' => true]);
    }

    private function file(Request $request, int $fid): array
    {
        $this->allow($request, 'itadmin_passwords');
        $cid = $this->company($request);
        $f = DB::table('it_credential_files as f')->join('it_credentials as c', 'c.id', '=', 'f.credential_id')->where('c.company_id', $cid)->where('f.id', $fid)
            ->first(['f.*', 'c.name as credential_name']);
        abort_unless($f && CompanyFiles::owns($f->path, $cid, 'itadmin'), 404);

        return [$cid, $f];
    }

    public function downloadFile(Request $request, int $fid)
    {
        [$cid, $f] = $this->file($request, $fid);
        $this->log($request, $cid, (object) ['id' => $f->credential_id, 'name' => $f->credential_name], 'File downloaded: ' . $f->name);

        return CompanyFiles::download($f->path, $f->name);
    }

    public function deleteFile(Request $request, int $fid)
    {
        [$cid, $f] = $this->file($request, $fid);
        @unlink(public_path($f->path));
        DB::table('it_credential_files')->where('id', $f->id)->delete();
        $this->log($request, $cid, (object) ['id' => $f->credential_id, 'name' => $f->credential_name], 'File removed: ' . $f->name);

        return response()->json(['success' => true]);
    }

    /** The Status switch of the list (HTD-IT table standard); logged like every change. */
    public function status(Request $request, int $id)
    {
        [$cid, $c] = $this->entry($request, $id);
        $on = $request->boolean('active');
        DB::table('it_credentials')->where('id', $c->id)->update(['status' => $on ? 'Active' : 'Inactive', 'updated_by' => $request->user('api')->id, 'updated_at' => now()]);
        $this->log($request, $cid, $c, $on ? 'Switched on' : 'Switched off');

        return response()->json(['success' => true]);
    }

    /**
     * WIFI of a location, as HTD-IT (2026-12-13, tile of the location's General): each Wi-Fi network with its SSID per band
     * and password, then the vault's Wi-Fi entries of that location. Passwords only to who has the vault permission; each
     * vault entry shown is written to its access log as viewed.
     */
    public function wifi(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $loc = DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->first(['id', 'name', 'code']);
        abort_unless($loc, 404);
        $see = $this->can($request, 'itadmin_passwords');
        $dec = fn ($v) => $v ? rescue(fn () => Crypt::decryptString($v), null, false) : null;
        $nets = self::wifiNetworks($cid, $id);
        // Broadcast by: the access points / routers on that network (by IP or Wi-Fi); a Wi-Fi network none sits on
        // (a guest SSID) is broadcast by every access point of the location.
        $aps = DB::table('it_assets')->where('company_id', $cid)->where('location_id', $id)->whereIn('type', ['Access Point', 'Router'])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 'Retired'))->orderBy('asset_tag')->get(['type', 'asset_tag', 'ip_network_id', 'wifi_network_id']);
        $casters = $nets->mapWithKeys(function ($n) use ($aps) {
            $on = $aps->filter(fn ($a) => in_array($n->id, [$a->ip_network_id, $a->wifi_network_id]));
            $ap = $on->where('type', 'Access Point');

            return [$n->id => ($ap->isNotEmpty() ? $ap : ($on->isNotEmpty() ? $on : $aps->where('type', 'Access Point')))->values()];
        });
        $rows = $nets->map(fn ($n) => [
            'id' => $n->id, 'name' => $n->name, 'range' => "{$n->network_address}/{$n->cidr}",
            'bands' => collect(['24' => '2.4 GHz', '5' => '5 GHz', '6' => '6 GHz'])->filter(fn ($l, $b) => trim((string) $n->{"wifi{$b}_ssid"}) !== '')
                ->map(fn ($l, $b) => ['band' => $l, 'ssid' => $n->{"wifi{$b}_ssid"}, 'enabled' => (bool) $n->{"wifi{$b}_enabled"},
                    'has_password' => (bool) $n->{"wifi{$b}_password"}, 'password' => $see ? $dec($n->{"wifi{$b}_password"}) : null])->values(),
            'broadcast_by' => ($casters[$n->id] ?? collect())->pluck('asset_tag')->implode(', '),
        ])->values();
        $vault = DB::table('it_credentials')->where('company_id', $cid)->where('category', 'Wi-Fi')->where('location_id', $id)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'Active'))->orderBy('name')->get(['id', 'name', 'username', 'password', 'notes']);
        if ($see) {
            foreach ($vault as $c) {
                $this->log($request, $cid, $c, 'viewed (location WIFI)');
            }
        }

        return response()->json(['location' => $loc, 'can_see' => $see, 'networks' => $rows,
            'vault' => $vault->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'username' => $c->username, 'has_password' => (bool) $c->password,
                'password' => $see ? $dec($c->password) : null, 'notes' => $c->notes])]);
    }

    /** The location's active office Wi-Fi networks (no home networks): Wi-Fi medium or an SSID on any band. */
    public static function wifiNetworks(int $cid, int $locationId)
    {
        return DB::table('it_networks')->where('company_id', $cid)->where('location_id', $locationId)->where('type', '<>', 'LAN-HOME')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'Active'))
            ->where(fn ($q) => $q->where('is_wifi', 1)->orWhereNotNull('wifi24_ssid')->orWhereNotNull('wifi5_ssid')->orWhereNotNull('wifi6_ssid'))
            ->orderBy('name')->get();
    }
}
