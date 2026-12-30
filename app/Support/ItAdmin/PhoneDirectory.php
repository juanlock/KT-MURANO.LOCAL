<?php

namespace App\Support\ItAdmin;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> Phone Directory (2026-12-29, from HTD-IT's App\Support\PhoneDirectory): every phone of ONE company -- employees,
 * locations, providers (+ branches, contacts), services (+ contacts) and home offices -- one row per person / entity, each number
 * in its typed column: Main · Phone · Support · Mobile · Fax · All others. Read only, active records only.
 */
class PhoneDirectory
{
    public const COLUMNS = ['main', 'phone', 'support', 'mobile', 'fax', 'others'];

    /** code => [English, Spanish] */
    public const CATEGORIES = ['employee' => ['Employee', 'Empleado'], 'location' => ['Location', 'Ubicación'], 'provider' => ['Provider', 'Proveedor'],
        'contact' => ['Contact', 'Contacto'], 'service' => ['Service', 'Servicio'], 'home' => ['Home office', 'Trabajo en casa']];

    /** Label of a number: key => [English, Spanish, column] */
    private const LABELS = ['main' => ['Main', 'Principal', 'main'], 'phone' => ['Phone', 'Teléfono', 'phone'], 'did' => ['DID External', 'DID externo', 'phone'],
        'support' => ['Support', 'Soporte', 'support'], 'mobile' => ['Mobile', 'Celular', 'mobile'], 'ext' => ['Ext', 'Anexo', 'others'],
        'home' => ['Home', 'Casa', 'others'], 'emergency' => ['Emergency', 'Emergencia', 'others'], 'billing' => ['Billing', 'Facturación', 'others'],
        'rep' => ['Account rep', 'Ejecutivo de cuenta', 'others'], 'account' => ['Account', 'Cuenta', 'others'], 'homeoffice' => ['Home office', 'Trabajo en casa', 'others']];

    private array $owners = [];

    private int $lang;

    public function __construct(private int $cid)
    {
        $this->lang = str_starts_with((string) app()->getLocale(), 'es') ? 1 : 0;
    }

    private function add(string $key, array $owner, ?string $value, string $label, string $prefix = ''): void
    {
        foreach (array_filter(array_map('trim', preg_split('/[,;\n]+/', (string) $value))) as $one) {
            if (! self::looksLikePhone($one, $label !== 'ext')) {
                continue;   // a note or an IP typed in a phone field
            }
            $this->owners[$key] ??= $owner + ['seen' => [], 'phones' => []];
            $digits = preg_replace('/\D/', '', $one);
            if (isset($this->owners[$key]['seen'][$digits])) {
                continue;
            }
            $this->owners[$key]['seen'][$digits] = true;
            [$en, $es, $col] = self::LABELS[$label];
            $this->owners[$key]['phones'][$col][] = ['label' => trim($prefix . ' ' . ($this->lang ? $es : $en)), 'value' => $one, 'plain' => $prefix === '' && $label === $col];
        }
    }

    /** 7-15 digits (an extension: 2-15) and not an IPv4 address. */
    public static function looksLikePhone(string $v, bool $full = true): bool
    {
        if (preg_match('/\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}/', $v)) {
            return false;
        }
        $n = strlen(preg_replace('/\D/', '', $v));

        return $n >= ($full ? 7 : 2) && $n <= 15;
    }

    public function rows(): Collection
    {
        $cid = $this->cid;
        $all = $this->lang ? 'Todas las ubicaciones' : 'All locations';
        $live = fn ($q, $col = 'status') => $q->where(fn ($w) => $w->whereNull($col)->orWhereNotIn($col, ['Inactive', 'Retired']));
        $locs = DB::table('it_locations')->where('company_id', $cid)->get()->keyBy('id');
        $loc = fn ($id) => (string) ($locs[$id]->name ?? '');

        // Employees: their office = the location of their devices (desk phone first), as the Employees list.
        $devices = DB::table('it_assets')->where('company_id', $cid)->whereNotNull('employee_id')->orderByRaw("(type = 'Phone') DESC")->orderBy('id')
            ->get(['employee_id', 'location_id', 'type', 'details'])->groupBy('employee_id');
        foreach (DB::table('employees as e')->leftJoin('it_employee_info as i', 'i.employee_id', '=', 'e.id')->leftJoin('designations as g', 'g.id', '=', 'e.designation_id')
            ->leftJoin('departments as d', 'd.id', '=', 'e.department_id')->where('e.company_id', $cid)->whereNull('e.deleted_at')
            ->where(fn ($q) => $q->whereNull('e.leaving_date')->orWhere('e.leaving_date', '>', now()->toDateString()))
            ->get(['e.id', 'e.firstname', 'e.lastname', 'e.phone', 'g.designation', 'd.department', 'i.ext', 'i.did_phone', 'i.home_phone', 'i.emergency_phone']) as $e) {
            $mine = $devices[$e->id] ?? collect();
            $ext = $e->ext ?: $mine->where('type', 'Phone')->map(fn ($a) => json_decode((string) $a->details, true)['extension'] ?? null)->filter()->first();
            $o = ['name' => trim("$e->firstname $e->lastname"), 'category' => 'employee', 'detail' => implode(' · ', array_filter([$e->designation, $e->department])),
                'branch' => $loc($mine->pluck('location_id')->filter()->first()), 'open' => "/itadmin/employees/$e->id", 'form' => false];
            foreach (['ext' => $ext, 'did' => $e->did_phone, 'mobile' => $e->phone, 'home' => $e->home_phone, 'emergency' => $e->emergency_phone] as $label => $v) {
                $this->add("emp:$e->id", $o, $v, $label);
            }
        }

        foreach ($locs as $l) {
            if ($l->status === 'Inactive') {
                continue;
            }
            $o = ['name' => $l->name, 'category' => 'location', 'detail' => (string) $l->address, 'branch' => $l->name, 'open' => "/itadmin/locations/$l->id", 'form' => false];
            $this->add("loc:$l->id", $o, $l->main_phone, 'main');
            $this->add("loc:$l->id", $o, $l->phone, 'phone');
        }

        $providers = $live(DB::table('it_providers')->where('company_id', $cid))->get()->keyBy('id');
        $provOwner = fn ($p) => ['name' => $p->name, 'category' => 'provider', 'detail' => (string) $p->service_type,
            'branch' => $p->all_locations || ! $p->location_id ? $all : $loc($p->location_id), 'open' => "/itadmin/providers?open=$p->id", 'form' => true];
        foreach ($providers as $p) {
            foreach (['main' => $p->main_phone, 'phone' => $p->phone, 'support' => $p->support_phone, 'billing' => $p->billing_phone, 'rep' => $p->rep_phone] as $label => $v) {
                $this->add("prov:$p->id", $provOwner($p), $v, $label);
            }
        }
        $ids = $providers->keys()->all() ?: [0];
        foreach (DB::table('it_provider_branches')->whereIn('provider_id', $ids)->get() as $b) {
            $this->add("prov:$b->provider_id", $provOwner($providers[$b->provider_id]), $b->support_phone, 'support', (string) ($locs[$b->location_id]->code ?? '') ?: $loc($b->location_id));
        }
        foreach (DB::table('it_provider_contacts')->whereIn('provider_id', $ids)->get() as $c) {
            $p = $providers[$c->provider_id];
            $o = ['name' => $c->name ?: $p->name, 'category' => 'contact', 'detail' => implode(' · ', array_filter([$p->name, $c->role])),
                'branch' => $loc($c->location_id) ?: $all, 'open' => "/itadmin/providers?open=$p->id", 'form' => true];
            foreach (['phone' => $c->phone, 'mobile' => $c->mobile, 'ext' => $c->ext] as $label => $v) {
                $this->add("pc:$c->id", $o, $v, $label);
            }
        }

        $services = $live(DB::table('it_services')->where('company_id', $cid))->get()->keyBy('id');
        foreach ($services as $s) {
            $o = ['name' => $s->name, 'category' => 'service', 'detail' => implode(' · ', array_filter([$s->category, $providers[$s->provider_id]->name ?? null])),
                'branch' => $loc($s->location_id) ?: $all, 'open' => "/itadmin/services?open=$s->id", 'form' => true];
            $this->add("svc:$s->id", $o, $s->support_phone, 'support');
            $this->add("svc:$s->id", $o, $s->account_phone, 'account');
        }
        foreach (DB::table('it_service_contacts')->whereIn('service_id', $services->keys()->all() ?: [0])->get() as $c) {
            $s = $services[$c->service_id];
            $this->add("sc:$c->id", ['name' => $c->name ?: $s->name, 'category' => 'contact', 'detail' => implode(' · ', array_filter([$s->name, $c->role, $c->ivr ? "IVR $c->ivr" : null])),
                'branch' => $loc($s->location_id) ?: $all, 'open' => "/itadmin/services?open=$s->id", 'form' => true], $c->phone, 'phone');
        }

        foreach ($live(DB::table('it_networks')->where('company_id', $cid)->where('type', 'LAN-HOME'))->get(['id', 'name', 'location_id', 'home_address', 'home_phone']) as $n) {
            $this->add("home:$n->id", ['name' => $n->name, 'category' => 'home', 'detail' => (string) $n->home_address, 'branch' => $loc($n->location_id),
                'open' => "/itadmin/home-offices/$n->id", 'form' => true], $n->home_phone, 'homeoffice');
        }

        // One row each; the same service / contact registered once per location (same name, detail and numbers) is one row with its locations.
        $out = [];
        foreach ($this->owners as $key => $o) {
            $row = ['id' => $key, 'name' => $o['name'], 'kind' => $o['category'], 'category' => self::CATEGORIES[$o['category']][$this->lang], 'detail' => $o['detail'],
                'branch' => $o['branch'], 'open' => $o['open'], 'form' => $o['form'], 'phones' => $o['phones']];
            foreach (self::COLUMNS as $c) {
                $row[$c] = implode(', ', array_map(fn ($p) => $p['plain'] ? $p['value'] : $p['label'] . ' ' . $p['value'], $o['phones'][$c] ?? []));
            }
            $sig = mb_strtolower(json_encode([$row['name'], $row['kind'], $row['detail'], array_keys($o['seen'])]));
            if (isset($out[$sig])) {
                $out[$sig]['branch'] = implode(', ', array_unique(array_filter([...explode(', ', $out[$sig]['branch']), $row['branch']])));
                continue;
            }
            $out[$sig] = $row;
        }

        return collect(array_values($out));
    }
}
