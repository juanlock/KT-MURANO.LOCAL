<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\CompanyFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> FloorMap, as HTD-IT (2026-12-13): the floor plans of a location -- desks / rooms / blocks / labels / printers /
 * legend over an optional background picture, each desk linked to its person and devices (what a desk shows is computed live
 * from the catalog, never stored). View = itadmin_view; edit = itadmin_manage; delete = SuperAdmin only (as HTD's Owner).
 */
class ItFloorMapController extends ItAdminController
{
    private const KINDS = ['desk', 'room', 'block', 'label', 'printer', 'legend'];

    private const BG = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private const ICONS = ['Computer' => 'fa-solid fa-desktop', 'Server' => 'fa-solid fa-server', 'Printer' => 'fa-solid fa-print', 'Phone' => 'fa-solid fa-phone',
        'Mobile Phone' => 'fa-solid fa-mobile-screen', 'Tablet' => 'fa-solid fa-tablet-screen-button', 'Firewall' => 'fa-solid fa-shield-halved', 'Router' => 'fa-solid fa-tower-broadcast',
        'Switch' => 'fa-solid fa-network-wired', 'Access Point' => 'fa-solid fa-wifi', 'Monitor' => 'fa-solid fa-display', 'Camera' => 'fa-solid fa-video',
        'Modem' => 'fa-solid fa-ethernet', 'UPS' => 'fa-solid fa-car-battery'];

    private function map(Request $request, int $id): object
    {
        $m = DB::table('it_floor_maps')->where('company_id', $this->company($request))->where('id', $id)->first();
        abort_unless($m, 404);

        return $m;
    }

    private function out(object $m): array
    {
        return ['id' => $m->id, 'location_id' => $m->location_id, 'name' => $m->name, 'width' => (int) $m->width, 'height' => (int) $m->height,
            'opacity' => (int) $m->background_opacity, 'has_background' => (bool) $m->background_path, 'items' => json_decode((string) $m->items, true) ?: [],
            'updated_at' => (string) $m->updated_at];
    }

    /** The location's floors (active), the chosen one (?map=ID, else the first) with its items. */
    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $loc = (int) $request->query('location_id');
        $maps = DB::table('it_floor_maps')->where('company_id', $cid)->where('location_id', $loc)->where('status', '<>', 'Inactive')
            ->orderBy('sort_order')->orderBy('id')->get();
        $map = $maps->firstWhere('id', (int) $request->query('map')) ?: $maps->first();

        return response()->json(['maps' => $maps->map(fn ($m) => ['id' => $m->id, 'name' => $m->name])->values(), 'map' => $map ? $this->out($map) : null,
            'can' => ['manage' => $this->can($request, 'itadmin_manage'), 'delete' => optional($request->user('api'))->type === 'SuperAdmin']]);
    }

    public function store(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['location_id' => 'required|integer', 'name' => 'required|string|max:120']);
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $d['location_id'])->exists(), 422, __('Location not found in this company.'));
        $id = DB::table('it_floor_maps')->insertGetId(['company_id' => $cid, 'location_id' => $d['location_id'], 'name' => trim($d['name']), 'items' => '[]',
            'sort_order' => (int) DB::table('it_floor_maps')->where('company_id', $cid)->where('location_id', $d['location_id'])->max('sort_order') + 1,
            'status' => 'Active', 'created_by' => $request->user('api')->id, 'updated_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['success' => true, 'id' => $id]);
    }

    public function update(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $m = $this->map($request, $id);
        $d = $request->validate(['name' => 'sometimes|required|string|max:120', 'width' => 'sometimes|integer|min:300|max:8000', 'height' => 'sometimes|integer|min:200|max:8000',
            'backgroundOpacity' => 'sometimes|integer|min:0|max:100', 'items' => 'sometimes|nullable|array|max:2000']);
        $row = ['updated_by' => $request->user('api')->id, 'updated_at' => now()];
        foreach (['name' => 'name', 'width' => 'width', 'height' => 'height', 'backgroundOpacity' => 'background_opacity'] as $k => $col) {
            if (array_key_exists($k, $d)) {
                $row[$col] = $k === 'name' ? trim($d[$k]) : $d[$k];
            }
        }
        if (array_key_exists('items', $d)) {
            $row['items'] = json_encode($this->cleanItems($d['items'] ?? []), JSON_UNESCAPED_UNICODE);
        }
        DB::table('it_floor_maps')->where('id', $m->id)->update($row);

        return response()->json(['success' => true, 'updated_at' => (string) $row['updated_at']]);
    }

    /** Background picture: a private company file; an empty map takes the picture's proportions (same width). */
    public function background(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $m = $this->map($request, $id);
        $request->validate(['background' => 'required|file|max:30720|mimes:' . implode(',', self::BG)],
            ['background.mimes' => __('Pictures only (JPG, PNG, WEBP, GIF).'), 'background.max' => __('The picture can be up to 30 MB.')]);
        $file = $request->file('background');
        $size = @getimagesize($file->getRealPath());
        $path = CompanyFiles::putUpload($cid, 'itadmin/floor-maps', $file, true);
        CompanyFiles::protect(public_path(CompanyFiles::dir($cid, 'itadmin', true)));
        $row = ['background_path' => $path, 'updated_by' => $request->user('api')->id, 'updated_at' => now()];
        $items = json_decode((string) $m->items, true) ?: [];
        if ($size && $size[0] > 0 && ! $items) {
            $row['height'] = max(200, min(8000, (int) round($m->width * $size[1] / $size[0])));
        }
        DB::table('it_floor_maps')->where('id', $m->id)->update($row);
        if ($m->background_path && CompanyFiles::owns($m->background_path, $cid, 'itadmin')) {
            @unlink(public_path($m->background_path));
        }

        return response()->json(['success' => true, 'width' => (int) $m->width, 'height' => (int) ($row['height'] ?? $m->height), 'natural' => $size ? [$size[0], $size[1]] : null]);
    }

    public function backgroundRemove(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $m = $this->map($request, $id);
        if ($m->background_path && CompanyFiles::owns($m->background_path, $cid, 'itadmin')) {
            @unlink(public_path($m->background_path));
        }
        DB::table('it_floor_maps')->where('id', $m->id)->update(['background_path' => null, 'updated_by' => $request->user('api')->id, 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    /** The private background, only to whoever may see IT Admin of that company. */
    public function backgroundFile(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $m = $this->map($request, $id);
        abort_unless($m->background_path && CompanyFiles::owns($m->background_path, $cid, 'itadmin'), 404);

        return response()->file(public_path($m->background_path), ['Cache-Control' => 'private, max-age=86400']);
    }

    public function destroy(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        abort_unless(optional($request->user('api'))->type === 'SuperAdmin', 403, __('Only the SuperAdmin can delete a floor map.'));
        $cid = $this->company($request);
        $m = $this->map($request, $id);
        if ($m->background_path && CompanyFiles::owns($m->background_path, $cid, 'itadmin')) {
            @unlink(public_path($m->background_path));
        }
        DB::table('it_floor_maps')->where('id', $m->id)->delete();

        return response()->json(['success' => true]);
    }

    /** The location's active devices (not home offices') and people, with the keys the editor reads. */
    public function catalog(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $m = $this->map($request, $id);
        $info = DB::table('it_employee_info')->pluck('ext', 'employee_id');
        $homeNets = DB::table('it_networks')->where('company_id', $cid)->where('type', 'LAN-HOME')->pluck('id')->all() ?: [0];
        $assets = DB::table('it_assets as a')->leftJoin('employees as e', 'e.id', '=', 'a.employee_id')
            ->where('a.company_id', $cid)->where('a.location_id', $m->location_id)->where(fn ($q) => $q->whereNull('a.status')->orWhere('a.status', '<>', 'Retired'))
            ->where(fn ($q) => $q->whereNull('a.ip_network_id')->orWhereNotIn('a.ip_network_id', $homeNets))
            ->orderBy('a.asset_tag')->get(['a.id', 'a.asset_tag', 'a.type', 'a.manufacturer', 'a.model', 'a.ip_address', 'a.wifi_ip_address', 'a.status', 'a.details', 'a.employee_id',
                DB::raw("TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,''))) as assigned")]);
        // a person's ext: their own (IT data), else their desk phone's
        $phoneExt = [];
        foreach ($assets->where('type', 'Phone') as $p) {
            $x = json_decode((string) $p->details, true)['extension'] ?? null;
            if ($p->employee_id && $x && ! isset($phoneExt[$p->employee_id])) {
                $phoneExt[$p->employee_id] = $x;
            }
        }
        $ext = fn ($eid) => $eid ? ($info[$eid] ?? null) ?: ($phoneExt[$eid] ?? null) : null;
        $rows = $assets->map(function ($a) use ($ext) {
            $d = json_decode((string) $a->details, true) ?: [];
            $icon = self::ICONS[$a->type] ?? 'fa-solid fa-cube';
            if ($a->type === 'Computer' && ($d['subtype'] ?? '') === 'Laptop') {
                $icon = 'fa-solid fa-laptop';
            }

            return ['id' => (int) $a->id, 'assetTag' => $a->asset_tag, 'type' => $a->type, 'icon' => $icon, 'make' => trim(($a->manufacturer ?? '') . ' ' . ($a->model ?? '')),
                'ipAddress' => $a->ip_address ?: $a->wifi_ip_address, 'hostname' => $d['hostname'] ?? null, 'status' => $a->status,
                'employeeID' => $a->employee_id ? (string) $a->employee_id : null, 'assignedTo' => $a->assigned ?: null, 'ext' => $ext($a->employee_id)];
        })->values();
        // people of the location: whose devices are here (Murano's employees have no location)
        $ids = $assets->pluck('employee_id')->filter()->unique()->all() ?: [0];
        $people = DB::table('employees as e')->leftJoin('designations as g', 'g.id', '=', 'e.designation_id')->where('e.company_id', $cid)->whereIn('e.id', $ids)
            ->whereNull('e.deleted_at')->orderBy('e.firstname')->orderBy('e.lastname')
            ->get(['e.id', 'e.firstname', 'e.lastname', 'e.phone', 'g.designation'])
            ->map(fn ($e) => ['employeeID' => (string) $e->id, 'fullName' => trim($e->firstname . ' ' . $e->lastname), 'ext' => $ext($e->id),
                'officePhone' => DB::table('it_employee_info')->where('employee_id', $e->id)->value('did_phone') ?: $e->phone, 'job' => $e->designation])->values();

        return response()->json(['assets' => $rows, 'employees' => $people]);
    }

    /** Only known keys / kinds, numbers clamped, colors as #hex, texts trimmed (as HTD-IT). */
    private function cleanItems(array $items): array
    {
        $out = [];
        $color = fn ($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : ($v === 'transparent' ? 'transparent' : null);
        $text = fn ($v, $max) => is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
        foreach ($items as $i) {
            if (! is_array($i) || ! in_array($i['kind'] ?? null, self::KINDS, true)) {
                continue;
            }
            $out[] = [
                'id' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($i['id'] ?? '')) ?: 's' . substr(md5(uniqid('', true)), 0, 8),
                'kind' => $i['kind'],
                'x' => max(-2000, min(10000, (int) round((float) ($i['x'] ?? 0)))), 'y' => max(-2000, min(10000, (int) round((float) ($i['y'] ?? 0)))),
                'w' => max(10, min(8000, (int) round((float) ($i['w'] ?? 100)))), 'h' => max(10, min(8000, (int) round((float) ($i['h'] ?? 60)))),
                'color' => $color($i['color'] ?? null), 'fill' => $color($i['fill'] ?? null),
                'title' => $text($i['title'] ?? '', 160), 'port' => $text($i['port'] ?? '', 20), 'text' => $text($i['text'] ?? '', 2000),
                'fontSize' => max(8, min(72, (int) ($i['fontSize'] ?? 12))),
                'assetIDs' => array_values(array_unique(array_filter(array_map('intval', (array) ($i['assetIDs'] ?? []))))),
                'employeeID' => isset($i['employeeID']) && $i['employeeID'] !== '' ? $text($i['employeeID'], 40) : null,
            ];
        }

        return $out;
    }
}
