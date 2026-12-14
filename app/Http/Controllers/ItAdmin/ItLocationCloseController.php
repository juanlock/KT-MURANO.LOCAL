<?php

namespace App\Http\Controllers\ItAdmin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * IT Admin: closing a location without losing its data, as HTD-IT's OfficeTransfer (2026-12-14). Before a location is
 * switched OFF or DELETED the admin says where each kind of record goes: devices, IP networks, ISP lines, providers (home
 * location), services, licenses, passwords, provider location tabs (and, when deleting, its gallery photos).
 *  - mode off: only ACTIVE records are asked about; each kind: Move to another location · Keep (stays with the switched-off
 *    location, as history) · Deactivate.
 *  - mode delete: EVERY record must move to another location; then its rooms, floor maps, scans and monitoring go with it.
 * One transaction; each moved record gets a line in its Source (source_note).
 * GET itadmin/locations/{id}/close?mode= -> sections + targets; POST -> apply {mode, choice[key] = keep | off | location id}.
 */
class ItLocationCloseController extends ItAdminController
{
    /** key => [label en, label es, table, title column, can be switched off] */
    private const SECTIONS = [
        'assets' => ['Devices (assets)', 'Equipos', 'it_assets', "CONCAT_WS(' · ', asset_tag, type)", true],
        'networks' => ['Networks IP', 'Redes IP', 'it_networks', "COALESCE(name, network_address)", true],
        'isp' => ['ISP connections', 'Conexiones ISP', 'it_isp_connections', 'name', true],
        'providers' => ['Providers', 'Proveedores', 'it_providers', 'name', true],
        'services' => ['Services', 'Servicios', 'it_services', 'name', true],
        'licenses' => ['Licenses', 'Licencias', 'it_licenses', "COALESCE(product, license_code)", true],
        'credentials' => ['Passwords (vault)', 'Contraseñas (bóveda)', 'it_credentials', 'name', true],
        'tabs' => ['Provider location tabs', 'Pestañas de ubicación de proveedores', 'it_provider_branches', null, false],
        'gallery' => ['Gallery photos', 'Fotos de la galería', 'it_photos', 'file_name', false],
    ];

    public function show(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $loc = $this->location($cid, $id);
        $mode = $this->mode($request, $loc);

        return response()->json(['location' => $loc->name, 'mode' => $mode, 'sections' => array_values($this->sections($request, $cid, $id, $mode)),
            'targets' => $this->targets($cid, $id)->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values()]);
    }

    public function apply(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $loc = $this->location($cid, $id);
        $mode = $this->mode($request, $loc);
        $deleting = $mode === 'delete';
        $sections = $this->sections($request, $cid, $id, $mode);
        $targets = $this->targets($cid, $id)->keyBy('id');
        $choices = (array) $request->input('choice', []);
        $errors = [];
        foreach ($sections as $key => $s) {
            $c = (string) ($choices[$key] ?? '');
            $ok = ($c === 'keep' && $s['can_keep']) || ($c === 'off' && $s['can_off']) || (ctype_digit($c) && $targets->has((int) $c));
            if (! $ok) {
                $errors["choice.$key"] = [$s['label'] . ': ' . __('choose where they go.')];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $user = $request->user('api');
        $why = now()->format('Y-m-d') . ': ' . __('location :l :what -- moved here from it (:u).',
            ['l' => $loc->name, 'what' => $deleting ? __('deleted') : __('switched off'), 'u' => $user->username ?? $user->name ?? 'admin']);
        $log = [];

        DB::transaction(function () use ($cid, $id, $loc, $deleting, $sections, $choices, $targets, $why, &$log) {
            foreach ($sections as $key => $s) {
                $c = (string) $choices[$key];
                if ($c === 'keep') {
                    $log[] = "{$s['label']}: {$s['count']} " . __('kept');
                    continue;
                }
                $ids = $this->query($cid, $id, $key, $deleting)->pluck('id');
                $table = self::SECTIONS[$key][2];
                if ($c === 'off') {
                    $this->stamp($table, $ids, str_replace(__('moved here from it'), __('deactivated with it'), $why));
                    DB::table($table)->whereIn('id', $ids)->update(['status' => $key === 'assets' ? 'Retired' : 'Inactive', 'updated_at' => now()]);
                    $log[] = "{$s['label']}: " . $ids->count() . ' ' . __('deactivated');
                    continue;
                }
                $to = (int) $c;
                match ($key) {
                    'providers' => $ids->each(fn ($pid) => $this->moveProviderHome($pid, $id, $to, $deleting)),
                    'tabs' => $ids->each(fn ($tid) => $this->moveTab($tid, $to)),
                    'gallery' => DB::table('it_photos')->whereIn('id', $ids)->update(['location_id' => $to, 'room_id' => null, 'asset_id' => null, 'updated_at' => now()]),
                    'assets' => $ids->each(function ($aid) use ($to) {
                        // a device kept in a room goes to the same kind of room there (Main / IT / Storage)
                        $room = DB::table('it_assets')->where('id', $aid)->value('room_id');
                        $kind = $room ? DB::table('it_rooms')->where('id', $room)->value('kind') : null;
                        DB::table('it_assets')->where('id', $aid)->update(['location_id' => $to, 'updated_at' => now(),
                            'room_id' => $kind ? DB::table('it_rooms')->where('location_id', $to)->where('kind', $kind)->value('id') : null]);
                    }),
                    default => DB::table($table)->whereIn('id', $ids)->update(['location_id' => $to, 'updated_at' => now()]),
                };
                if (! in_array($key, ['tabs', 'gallery'], true)) {
                    $this->stamp($table, $ids, $why);
                }
                $log[] = "{$s['label']}: " . $ids->count() . ' ' . __('moved to :l', ['l' => $targets[$to]->name]);
            }

            if ($deleting) {
                DB::table('it_assets')->whereIn('room_id', DB::table('it_rooms')->where('location_id', $id)->pluck('id'))->update(['room_id' => null]);
                foreach (['it_rooms', 'it_floor_maps', 'it_location_scans', 'it_monitor_agents', 'it_monitor_checks', 'it_monitor_events'] as $t) {
                    DB::table($t)->where('location_id', $id)->delete();
                }
                DB::table('it_vpn_tunnels')->where('a_location_id', $id)->update(['a_location_id' => null]);
                DB::table('it_vpn_tunnels')->where('b_location_id', $id)->update(['b_location_id' => null]);
                DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->delete();
                $log[] = __(':l deleted', ['l' => $loc->name]);
            } else {
                DB::table('it_locations')->where('id', $id)->update(['status' => 'Inactive', 'updated_at' => now()]);
                $log[] = __(':l switched off', ['l' => $loc->name]);
            }
        });

        return response()->json(['message' => implode("\n", $log), 'log' => $log]);
    }

    // ------------------------------------------------------------------------------------------------

    private function location(int $cid, int $id): object
    {
        return DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->first() ?? abort(404);
    }

    private function mode(Request $request, object $loc): string
    {
        $mode = $request->input('mode') === 'delete' ? 'delete' : 'off';
        abort_if($mode === 'off' && $loc->status === 'Inactive', 422, __('This location is already off.'));

        return $mode;
    }

    /** Other locations (active) of the company the records can go to. */
    private function targets(int $cid, int $id)
    {
        return DB::table('it_locations')->where('company_id', $cid)->where('id', '<>', $id)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 'Inactive'))->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
    }

    private function query(int $cid, int $id, string $key, bool $deleting)
    {
        [, , $table] = self::SECTIONS[$key];
        if ($key === 'tabs') {
            return DB::table('it_provider_branches as b')->join('it_providers as p', 'p.id', '=', 'b.provider_id')
                ->where('p.company_id', $cid)->where('b.location_id', $id)->select('b.id', 'p.name as title');
        }
        $q = DB::table($table)->where('company_id', $cid)->where('location_id', $id);
        if (! $deleting && $key !== 'gallery') {
            $q->where(fn ($w) => $w->whereNull('status')->orWhereNotIn('status', $key === 'assets' ? ['Retired', 'Inactive'] : ['Inactive']));
        }

        return $q;
    }

    private function sections(Request $request, int $cid, int $id, string $mode): array
    {
        $deleting = $mode === 'delete';
        $es = str_starts_with((string) app()->getLocale(), 'es');
        $out = [];
        foreach (self::SECTIONS as $key => [$en, $esLabel, $table, $title, $canOff]) {
            if ($key === 'gallery' && ! $deleting) {
                continue; // a switched-off location keeps its photos
            }
            if ($key === 'credentials' && ! $this->can($request, 'itadmin_passwords') && ! $deleting) {
                continue;
            }
            $q = $this->query($cid, $id, $key, $deleting);
            $n = (clone $q)->count();
            if (! $n) {
                continue;
            }
            $sample = $key === 'tabs' ? (clone $q)->limit(6)->pluck('title') : (clone $q)->limit(6)->pluck(DB::raw($title));
            $out[$key] = ['key' => $key, 'label' => $es ? $esLabel : $en, 'count' => $n, 'sample' => $sample->filter()->values(),
                'can_off' => ! $deleting && $canOff, 'can_keep' => ! $deleting];
        }

        return $out;
    }

    /** Provenance in Source. */
    private function stamp(string $table, $ids, string $line): void
    {
        if ($ids->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasColumn($table, 'source_note')) {
            DB::table($table)->whereIn('id', $ids)->update(['source_note' => DB::raw('TRIM(CONCAT(COALESCE(source_note, \'\'), \'\n\', ' . DB::getPdo()->quote($line) . '))')]);
        }
    }

    /**
     * A provider changes its home location: its own per-location columns are the OLD location's -- they become that location's
     * tab (or, when it is being deleted, text in the notes), and the tab it already had at the new location becomes its own.
     */
    private function moveProviderHome(int $pid, int $from, int $to, bool $deleting): void
    {
        $fields = ['account_number', 'circuit_id', 'bandwidth', 'support_phone'];
        $p = DB::table('it_providers')->where('id', $pid)->first();
        $old = collect($fields)->mapWithKeys(fn ($f) => [$f => $p->{$f} ?? null])->all();
        $tab = DB::table('it_provider_branches')->where('provider_id', $pid)->where('location_id', $to)->first();
        $upd = ['location_id' => $to, 'updated_at' => now()];
        foreach ($fields as $f) {
            $upd[$f] = $tab->{$f} ?? null;
        }
        if ($tab) {
            DB::table('it_provider_branches')->where('id', $tab->id)->delete();
        }
        if (array_filter($old, fn ($v) => $v !== null && $v !== '')) {
            if ($deleting) {
                $upd['notes'] = trim(trim((string) $p->notes) . "\n" . $this->tabText(DB::table('it_locations')->where('id', $from)->value('name'), $old));
            } else {
                DB::table('it_provider_branches')->updateOrInsert(['provider_id' => $pid, 'location_id' => $from], $old + ['updated_at' => now(), 'created_at' => now()]);
            }
        }
        DB::table('it_providers')->where('id', $pid)->update($upd);
    }

    /** A provider's tab of the closed location -> the other location's tab (only empty fields are filled there). */
    private function moveTab(int $tid, int $to): void
    {
        $tab = DB::table('it_provider_branches')->where('id', $tid)->first();
        $fields = ['account_number', 'circuit_id', 'bandwidth', 'monthly_cost', 'contract_end', 'support_phone'];
        $values = collect($fields)->mapWithKeys(fn ($f) => [$f => $tab->{$f}])->all();
        $from = DB::table('it_locations')->where('id', $tab->location_id)->value('name');
        $p = DB::table('it_providers')->where('id', $tab->provider_id)->first();
        if ((int) $p->location_id === $to) { // the new location is the provider's home: its own columns win, the rest to its notes
            DB::table('it_providers')->where('id', $p->id)->update(['notes' => trim(trim((string) $p->notes) . "\n" . $this->tabText($from, $values))]);
            DB::table('it_provider_branches')->where('id', $tid)->delete();

            return;
        }
        $there = DB::table('it_provider_branches')->where('provider_id', $tab->provider_id)->where('location_id', $to)->first();
        if (! $there) {
            DB::table('it_provider_branches')->where('id', $tid)->update(['location_id' => $to, 'updated_at' => now()]);

            return;
        }
        $upd = ['notes' => trim(trim((string) $there->notes) . "\n" . $this->tabText($from, $values) . "\n" . (string) $tab->notes), 'updated_at' => now()];
        foreach ($values as $f => $v) {
            if (($there->{$f} === null || $there->{$f} === '') && $v !== null && $v !== '') {
                $upd[$f] = $v;
            }
        }
        DB::table('it_provider_branches')->where('id', $there->id)->update($upd);
        DB::table('it_provider_branches')->where('id', $tid)->delete();
    }

    private function tabText(?string $location, array $values): string
    {
        $parts = [];
        foreach ($values as $f => $v) {
            if ($v !== null && $v !== '') {
                $parts[] = "$f: $v";
            }
        }

        return __('Values of :l', ['l' => $location ?: __('the closed location')]) . ' (' . now()->format('Y-m-d') . '): ' . implode(' · ', $parts);
    }
}
