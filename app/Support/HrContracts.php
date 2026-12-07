<?php

namespace App\Support;

use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * RRHH contracts (2026-12-02, Turismo Cautivo, Mayte's PLANILLA NOV 2026): every contract of a person, the "Personal" board
 * (alerts + contracts about to end), contract models to print, and the import of the monthly payroll Excel.
 */
class HrContracts
{
    public const MODALITIES = ['fixed' => 'Plazo fijo', 'indefinite' => 'Indefinido', 'services' => 'Locación de servicios', 'internship' => 'Prácticas'];

    /** Days ahead that count as "about to end". */
    public const SOON_DAYS = 31;

    // ------------------------------------------------------------------ templates

    /** key => [name, modality, body]: the models every company starts with (placeholders {{...}}). To be reviewed by the company's labour adviser. */
    public static function defaultTemplates(): array
    {
        $head = '<h2 style="text-align:center">{{titulo}}</h2>';
        $parties = '<p>Conste por el presente documento, que se suscribe por duplicado, el contrato que celebran de una parte <b>{{empresa}}</b>, con RUC N° {{ruc}}, con domicilio en {{domicilio}}, debidamente representada por su Gerente General {{representante}}, a quien en adelante se le denominará <b>EL EMPLEADOR</b>; y de la otra parte <b>{{nombre}}</b>, identificado(a) con DNI N° {{dni}}, a quien en adelante se le denominará <b>EL TRABAJADOR</b>, en los términos y condiciones siguientes:</p>';
        $sign = '<p>En señal de conformidad, las partes firman el presente documento en {{ciudad}}, el {{fecha_hoy}}.</p><table style="width:100%;margin-top:70px"><tr><td style="text-align:center;width:50%">______________________________<br>EL EMPLEADOR<br>{{empresa}}</td><td style="text-align:center">______________________________<br>{{rol_firma}}<br>{{nombre}}<br>DNI {{dni}}</td></tr></table>';

        return [
            'necesidades_mercado' => ['Contrato a plazo fijo por necesidades del mercado', 'fixed', $head.$parties
                .'<p><b>PRIMERA: ANTECEDENTES.</b> EL EMPLEADOR es una empresa dedicada al transporte interprovincial de pasajeros y encomiendas que, por variaciones sustanciales de la demanda en el mercado, requiere cubrir temporalmente el puesto de <b>{{cargo}}</b>, al amparo del artículo 58 del Texto Único Ordenado del Decreto Legislativo N° 728 (D.S. N° 003-97-TR).</p>'
                .'<p><b>SEGUNDA: OBJETO.</b> EL EMPLEADOR contrata a EL TRABAJADOR para que preste sus servicios como <b>{{cargo}}</b> en la sede <b>{{sede}}</b>, cumpliendo las funciones propias del puesto y las instrucciones que reciba.</p>'
                .'<p><b>TERCERA: PLAZO.</b> El presente contrato rige desde el <b>{{fecha_inicio}}</b> hasta el <b>{{fecha_fin}}</b> ({{periodo}}), fecha en que concluirá sin necesidad de aviso previo, salvo prórroga por escrito.</p>'
                .'<p><b>CUARTA: REMUNERACIÓN.</b> EL TRABAJADOR percibirá una remuneración mensual de <b>S/ {{sueldo_contrato}}</b>, sujeta a los descuentos y aportes de ley.{{detalle_conceptos}}</p>'
                .'<p><b>QUINTA: JORNADA.</b> La jornada será la establecida por EL EMPLEADOR según las necesidades del servicio, dentro de los límites legales.</p>'
                .'<p><b>SEXTA: PERÍODO DE PRUEBA.</b> Las partes acuerdan el período de prueba que establece la ley, cuando corresponda.</p>'
                .'<p><b>SÉTIMA: OBLIGACIONES.</b> EL TRABAJADOR se obliga a cumplir el Reglamento Interno de Trabajo, las normas de seguridad y salud en el trabajo y las de tránsito y transporte aplicables a su puesto.</p>'
                .'<p><b>OCTAVA: LEGISLACIÓN.</b> En todo lo no previsto se aplicará el D.S. N° 003-97-TR y demás normas laborales vigentes.</p>'.$sign],
            'renovacion' => ['Adenda de prórroga de contrato', 'fixed', $head.$parties
                .'<p><b>PRIMERA: ANTECEDENTES.</b> Las partes mantienen un contrato de trabajo sujeto a modalidad para el puesto de <b>{{cargo}}</b> en la sede <b>{{sede}}</b>, cuyo plazo vence el <b>{{fecha_anterior_fin}}</b>.</p>'
                .'<p><b>SEGUNDA: PRÓRROGA.</b> Por subsistir la causa que motivó la contratación, las partes acuerdan prorrogar dicho contrato desde el <b>{{fecha_inicio}}</b> hasta el <b>{{fecha_fin}}</b> ({{periodo}}).</p>'
                .'<p><b>TERCERA: REMUNERACIÓN.</b> EL TRABAJADOR percibirá una remuneración mensual de <b>S/ {{sueldo_contrato}}</b>.{{detalle_conceptos}}</p>'
                .'<p><b>CUARTA: VIGENCIA DE LAS DEMÁS CLÁUSULAS.</b> Se mantienen todas las demás cláusulas del contrato original que no se opongan a la presente adenda.</p>'.$sign],
            'locacion_servicios' => ['Contrato de locación de servicios', 'services', '<h2 style="text-align:center">{{titulo}}</h2>'
                .'<p>Conste por el presente documento el contrato de locación de servicios que celebran de una parte <b>{{empresa}}</b>, con RUC N° {{ruc}}, con domicilio en {{domicilio}}, representada por su Gerente General {{representante}}, a quien se denominará <b>EL COMITENTE</b>; y de la otra parte <b>{{nombre}}</b>, identificado(a) con DNI N° {{dni}}, a quien se denominará <b>EL LOCADOR</b>, en los términos siguientes:</p>'
                .'<p><b>PRIMERA: OBJETO.</b> EL LOCADOR se obliga a prestar a EL COMITENTE, de manera independiente y sin subordinación, los servicios de <b>{{cargo}}</b>, conforme a los artículos 1764 y siguientes del Código Civil.</p>'
                .'<p><b>SEGUNDA: PLAZO.</b> El servicio se prestará desde el <b>{{fecha_inicio}}</b> hasta el <b>{{fecha_fin}}</b>.</p>'
                .'<p><b>TERCERA: RETRIBUCIÓN.</b> EL COMITENTE pagará a EL LOCADOR una retribución mensual de <b>S/ {{sueldo_contrato}}</b>, contra la emisión de su recibo por honorarios.</p>'
                .'<p><b>CUARTA: NATURALEZA.</b> El presente contrato es de naturaleza civil; no genera vínculo laboral ni los beneficios propios de una relación de trabajo.</p>'
                .'<p><b>QUINTA: RESOLUCIÓN.</b> Cualquiera de las partes podrá resolver el contrato comunicándolo por escrito con 15 días de anticipación.</p>'
                .str_replace('{{rol_firma}}', 'EL LOCADOR', str_replace('EL EMPLEADOR', 'EL COMITENTE', $sign))],
        ];
    }

    public static function templates(int $cid)
    {
        $own = DB::table('hr_contract_templates')->where('company_id', $cid)->whereNull('deleted_at')->get();
        $global = DB::table('hr_contract_templates')->whereNull('company_id')->whereNull('deleted_at')->get()
            ->reject(fn ($g) => $own->contains('key', $g->key));

        return $own->concat($global)->values();
    }

    // ------------------------------------------------------------------ contracts

    /** The contract in force today (or the latest one) per employee id. */
    public static function latestByEmployee(int $cid): array
    {
        $out = [];
        foreach (DB::table('employee_contracts')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('start_date')->orderBy('id')->get() as $c) {
            $out[$c->employee_id] = $c;   // ordered: the last one wins
        }

        return $out;
    }

    /** Pay parts from the employee (falls back to basic_salary as the contract salary). */
    private static function payOf(object $e): array
    {
        $contract = (float) ($e->salary_contract ?? 0) ?: (float) $e->basic_salary;
        $mob = (float) ($e->salary_mobility ?? 0);
        $cond = (float) ($e->salary_condition ?? 0);
        $bono = (float) ($e->salary_bonus ?? 0);

        return ['salary_contract' => $contract, 'mobility' => $mob, 'work_condition' => $cond, 'internal_bonus' => $bono, 'real_salary' => $contract + $mob + $cond + $bono];
    }

    /**
     * The next contract of each employee (one transaction): it starts the day after the current one ends (today when there
     * is none or it is indefinite), lasts $months, and takes today's position, sede and pay. Returns the new ids.
     */
    public static function createNext(int $cid, array $employeeIds, string $templateKey, int $months, ?int $userId): array
    {
        $tpl = self::templates($cid)->firstWhere('key', $templateKey);
        abort_unless($tpl, 422, __('Pick a contract model.'));
        $months = max(1, min(36, $months));
        $latest = self::latestByEmployee($cid);

        return DB::transaction(function () use ($cid, $employeeIds, $tpl, $months, $userId, $latest) {
            $ids = [];
            foreach (DB::table('employees')->where('company_id', $cid)->whereIn('id', $employeeIds)->whereNull('deleted_at')->get() as $e) {
                $prev = $latest[$e->id] ?? null;
                $start = $prev && $prev->end_date ? Carbon::parse($prev->end_date)->addDay() : Carbon::today();
                $end = $start->copy()->addMonthsNoOverflow($months)->subDay();
                $ids[] = DB::table('employee_contracts')->insertGetId(self::payOf($e) + [
                    'company_id' => $cid, 'employee_id' => $e->id, 'modality' => $tpl->modality,
                    'accounting_type' => $prev->accounting_type ?? null, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                    'period_label' => $months.' '.($months === 1 ? 'MES' : 'MESES'), 'position_title' => $e->position_title, 'sede' => $e->sede,
                    'template_key' => $tpl->key, 'source' => 'manual', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $ids;
        });
    }

    /** One printable HTML page per contract (page break between them). $templateKey overrides the contract's own model. */
    /** The {{...}} a template may use (2026-12-07, Plantillas de contratos), with what each one prints. */
    public const PLACEHOLDERS = [
        'titulo' => 'Nombre de la plantilla en mayúsculas', 'empresa' => 'Razón social de la empresa', 'ruc' => 'RUC de la empresa',
        'domicilio' => 'Dirección de la empresa', 'representante' => 'Gerente General (empleado con cargo GERENTE GENERAL)',
        'nombre' => 'Apellidos y nombres del trabajador', 'dni' => 'DNI del trabajador', 'cargo' => 'Cargo del contrato', 'sede' => 'Sede del contrato',
        'fecha_inicio' => 'Inicio del contrato (en letras)', 'fecha_fin' => 'Fin del contrato (o «plazo indeterminado»)', 'periodo' => 'Periodo (ej. 2 MESES)',
        'sueldo_contrato' => 'Sueldo del contrato (S/)', 'detalle_conceptos' => 'Movilidad, condición de trabajo y bono, si tiene',
        'fecha_anterior_fin' => 'Fin del contrato anterior (para prórrogas)', 'fecha_hoy' => 'Fecha de hoy (en letras)', 'ciudad' => 'Ciudad de la firma',
        'rol_firma' => 'EL TRABAJADOR / EL LOCADOR',
    ];

    /**
     * A template's HTML as a user saved it (2026-12-07: templates are now edited on screen): no scripts, frames, forms or
     * event handlers -- it is printed as HTML.
     */
    public static function cleanBody(string $html): string
    {
        $html = preg_replace('#<\s*(script|style|iframe|object|embed|form|input|button|link|meta|base)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
        $html = preg_replace('#<\s*/?\s*(script|style|iframe|object|embed|form|input|button|link|meta|base)\b[^>]*>#is', '', $html);
        $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);

        return preg_replace('#(href|src)\s*=\s*(["\']?)\s*(javascript|data|vbscript):#i', '$1=$2#', $html);
    }

    /** One template's text with one contract's data (null = a sample with blanks), as a printable page. */
    public static function renderBody(int $cid, ?int $contractId, string $name, string $body): string
    {
        $tpl = (object) ['key' => '_preview', 'name' => $name, 'body' => $body];

        return self::render($cid, $contractId ? [$contractId] : [], null, $tpl);
    }

    public static function render(int $cid, array $contractIds, ?string $templateKey = null, ?object $only = null): string
    {
        $s = DB::table('settings')->where('company_id', $cid)->first();
        $legal = $s->legal_name ?? null;
        $company = $legal ?: (stripos((string) $s->CompanyName, 'turismo cautivo') !== false ? 'TURISMO CAUTIVO S.A.C.' : $s->CompanyName);
        $rep = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->where('position_title', 'like', 'GERENTE GENERAL%')->first();
        $repName = $rep ? mb_strtoupper(trim($rep->firstname.' '.$rep->lastname)) : '';
        $tpls = self::templates($cid)->keyBy('key');
        $pages = [];
        $rows = DB::table('employee_contracts as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->where('c.company_id', $cid)
            ->whereIn('c.id', $contractIds)->whereNull('c.deleted_at')->orderBy('e.lastname')->get(['c.*', 'e.firstname', 'e.lastname', 'e.dni', 'e.joining_date']);
        if ($only && $rows->isEmpty()) {   // preview without contracts: the blanks
            $rows = collect([(object) ['employee_id' => 0, 'start_date' => now()->toDateString(), 'end_date' => null, 'firstname' => '', 'lastname' => '', 'dni' => null,
                'position_title' => null, 'sede' => null, 'period_label' => null, 'salary_contract' => 0, 'mobility' => 0, 'work_condition' => 0, 'internal_bonus' => 0]]);
        }
        foreach ($rows as $c) {
            $tpl = $only ?: ($tpls[$templateKey ?: ($c->template_key ?: ($c->modality === 'services' ? 'locacion_servicios' : 'necesidades_mercado'))] ?? $tpls->first());
            $prevEnd = DB::table('employee_contracts')->where('employee_id', $c->employee_id)->whereNull('deleted_at')->where('end_date', '<', $c->start_date)->max('end_date');
            $parts = [];
            foreach (['mobility' => 'movilidad', 'work_condition' => 'condición de trabajo', 'internal_bonus' => 'bono interno'] as $k => $label) {
                if ((float) $c->$k > 0) $parts[] = $label.' S/ '.number_format((float) $c->$k, 2);
            }
            $vars = [
                'titulo' => mb_strtoupper($tpl->name), 'empresa' => $company, 'ruc' => $s->vat_number, 'domicilio' => $s->CompanyAdress,
                'representante' => $repName ?: '____________________', 'nombre' => mb_strtoupper(trim($c->lastname.' '.$c->firstname)),
                'dni' => $c->dni ?: '__________', 'cargo' => $c->position_title ?: '__________', 'sede' => $c->sede ?: '__________',
                'fecha_inicio' => self::longDate($c->start_date), 'fecha_fin' => $c->end_date ? self::longDate($c->end_date) : 'plazo indeterminado',
                'periodo' => $c->period_label ?: '', 'sueldo_contrato' => number_format((float) $c->salary_contract, 2),
                'detalle_conceptos' => $parts ? ' Adicionalmente percibirá: '.implode(', ', $parts).'.' : '',
                'fecha_anterior_fin' => $prevEnd ? self::longDate($prevEnd) : '__________', 'fecha_hoy' => self::longDate(now()->toDateString()),
                'ciudad' => 'Lima', 'rol_firma' => 'EL TRABAJADOR',
            ];
            $body = preg_replace_callback('/\{\{(\w+)\}\}/', fn ($m) => e($vars[$m[1]] ?? ''), $tpl->body);
            // e() above escapes the values; the template itself is trusted HTML (written by us or an IT Admin).
            $pages[] = '<div class="pg">'.$body.'</div>';
        }

        return '<!doctype html><html><head><meta charset="utf-8"><title>Contratos</title><style>body{font-family:Arial,sans-serif;font-size:12.5px;line-height:1.55;color:#111}'
            .'.pg{max-width:720px;margin:0 auto;padding:28px 10px;page-break-after:always}.pg:last-child{page-break-after:auto}h2{font-size:15px;margin-bottom:18px}p{text-align:justify;margin:0 0 10px}'
            .'@page{size:A4;margin:18mm}</style></head><body>'.implode('', $pages).'</body></html>';
    }

    public static function longDate(?string $d): string
    {
        if (! $d) return '';
        $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre'];
        $c = Carbon::parse($d);

        return $c->format('d').' de '.$m[$c->month - 1].' de '.$c->year;
    }

    // ------------------------------------------------------------------ the "Personal" board

    public static function board(int $cid): array
    {
        $today = Carbon::today();
        $soon = $today->copy()->addDays(self::SOON_DAYS)->toDateString();
        $emps = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhere('leaving_date', '>=', $today->toDateString()))
            ->get(['id', 'firstname', 'lastname', 'dni', 'position_title', 'sede', 'staff_type', 'basic_salary', 'salary_contract', 'salary_mobility', 'salary_condition', 'salary_bonus', 'family_allowance', 'joining_date', 'avatar'])
            ->keyBy('id');
        $latest = self::latestByEmployee($cid);
        $alerts = [];
        $expiring = [];
        $byPosition = [];
        $total = 0;
        foreach ($emps as $e) {
            $name = trim($e->lastname.' '.$e->firstname);
            $c = $latest[$e->id] ?? null;
            $real = (float) $e->basic_salary;
            $total += $real;
            $pos = $e->position_title ?: '—';
            $byPosition[$pos] = ['n' => ($byPosition[$pos]['n'] ?? 0) + 1, 'amount' => ($byPosition[$pos]['amount'] ?? 0) + $real];
            $base = ['employee_id' => $e->id, 'name' => $name, 'position' => $e->position_title, 'sede' => $e->sede];
            if (! $c) {
                if ($e->position_title) $alerts[] = $base + ['kind' => 'no_contract', 'detail' => 'Sin contrato registrado'];
                continue;
            }
            $cur = ['contract_id' => $c->id, 'start' => $c->start_date, 'end' => $c->end_date, 'period' => $c->period_label, 'modality' => $c->modality, 'salary' => $real];
            if ($c->end_date && $c->end_date < $today->toDateString()) {
                $alerts[] = $base + $cur + ['kind' => 'expired', 'detail' => 'Contrato vencido el '.Carbon::parse($c->end_date)->format('d-m-Y').' y sin renovar'];
            } elseif ($c->end_date && $c->end_date <= $soon) {
                $expiring[] = $base + $cur + ['days' => $today->diffInDays(Carbon::parse($c->end_date))];
            }
            if ($c->modality === 'indefinite' && $c->end_date) {
                $alerts[] = $base + $cur + ['kind' => 'indefinite_end', 'detail' => 'Figura como indefinido pero tiene fecha de término ('.Carbon::parse($c->end_date)->format('d-m-Y').')'];
            }
            if ($c->salary_contract > 0 && $c->real_salary + 0.005 < $c->salary_contract) {
                $alerts[] = $base + $cur + ['kind' => 'below_contract', 'detail' => 'Sueldo real S/ '.number_format((float) $c->real_salary, 2).' menor al del contrato S/ '.number_format((float) $c->salary_contract, 2)];
            }
            if (preg_match('/PRACTICANTE/i', (string) $e->position_title) && $c->modality !== 'services' && $c->modality !== 'internship') {
                $alerts[] = $base + $cur + ['kind' => 'intern', 'detail' => 'Practicante en planilla como plazo fijo: imprimir su contrato de servicios'];
            }
        }
        usort($expiring, fn ($a, $b) => strcmp($a['end'], $b['end']));
        $order = ['expired' => 0, 'indefinite_end' => 1, 'below_contract' => 2, 'intern' => 3, 'no_contract' => 4];
        usort($alerts, fn ($a, $b) => [$order[$a['kind']], $a['name']] <=> [$order[$b['kind']], $b['name']]);
        arsort($byPosition);
        uasort($byPosition, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        // ---- the indicators (KPI, 2026-12-02: "un tablero de mando ... indicadores del personal", not a list of salaries)
        $area = function ($e) {
            $p = mb_strtoupper((string) $e->position_title);
            if (str_starts_with($p, 'CONDUCTOR')) return 'drivers';
            if (str_contains($p, 'COUNTER') || str_contains($p, 'SUPERVISORA DE S.CLIENTE')) return 'counters';
            if (preg_match('/MECANIC|MANTTO|TALLER|TECNICO|PLANCHADOR|LIMPIEZA DE FLOTA|BODEGA/', $p)) return 'workshop';
            return 'admin';
        };
        $areas = ['drivers' => ['n' => 0, 'amount' => 0], 'counters' => ['n' => 0, 'amount' => 0], 'workshop' => ['n' => 0, 'amount' => 0], 'admin' => ['n' => 0, 'amount' => 0]];
        $hiresByMonth = array_fill(1, 12, 0);
        $tenure = [];
        $newThisYear = 0;
        $under3 = 0;
        foreach ($emps as $e) {
            $a = $area($e);
            $areas[$a]['n']++;
            $areas[$a]['amount'] += (float) $e->basic_salary;
            if ($e->joining_date) {
                $j = Carbon::parse($e->joining_date);
                $tenure[] = $j->diffInDays($today) / 365.25;
                if ($j->year === $today->year) { $newThisYear++; $hiresByMonth[$j->month]++; }
                if ($j->diffInMonths($today) < 3) $under3++;
            }
        }
        // people who left this year, by month (leaving_date; removed records included) -- 0 when nobody left (2026-12-02)
        $exitsByMonth = array_fill(1, 12, 0);
        // only people of the payroll (position_title): the removed system logins (supervisor / admin accounts) are not exits
        foreach (DB::table('employees')->where('company_id', $cid)->whereNotNull('leaving_date')->whereNotNull('position_title')->whereYear('leaving_date', $today->year)
            ->where('leaving_date', '<=', $today->toDateString())->pluck('leaving_date') as $ld) {
            $exitsByMonth[Carbon::parse($ld)->month]++;
        }
        $current = array_filter($latest, fn ($c) => $emps->has($c->employee_id));
        $valid = count(array_filter($current, fn ($c) => ! $c->end_date || $c->end_date >= $today->toDateString()));
        $indef = count(array_filter($current, fn ($c) => $c->modality === 'indefinite'));
        $oneMonth = count(array_filter($current, fn ($c) => preg_match('/^1\s*MES/i', (string) $c->period_label)));
        // the contracts that end in each of the next 8 weeks (Monday to Sunday)
        $weeks = [];
        $mon = $today->copy()->startOfWeek(Carbon::MONDAY);
        for ($i = 0; $i < 8; $i++) {
            $from = $mon->copy()->addWeeks($i);
            $to = $from->copy()->addDays(6);
            // the contracts themselves (2026-12-02: a click on a week opens who they are)
            $inWeek = array_filter($current, fn ($c) => $c->end_date && $c->end_date >= max($from->toDateString(), $today->toDateString()) && $c->end_date <= $to->toDateString());
            $people = [];
            foreach ($inWeek as $c) {
                $e = $emps[$c->employee_id];
                $people[] = ['employee_id' => $e->id, 'name' => trim($e->lastname.' '.$e->firstname), 'position' => $e->position_title, 'sede' => $e->sede,
                    'end' => $c->end_date, 'period' => $c->period_label, 'days' => $today->diffInDays(Carbon::parse($c->end_date))];
            }
            usort($people, fn ($a, $b) => [$a['end'], $a['name']] <=> [$b['end'], $b['name']]);
            $weeks[] = ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'n' => count($people), 'people' => $people];
        }
        $buses = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->count();
        $drivers = $emps->filter(fn ($e) => mb_strtoupper(trim((string) $e->position_title)) === 'CONDUCTOR')->count();
        // payroll against last month's income (the boards' own figure; null when there is none)
        $lastFrom = $today->copy()->subMonthNoOverflow()->startOfMonth();
        $income = null;
        try {
            $income = \Illuminate\Support\Facades\Cache::remember("hr_income_{$cid}_".$lastFrom->format('Ym'), 3600,
                fn () => (float) (\App\Services\TransportProfit::compute($cid, $lastFrom->toDateString(), $lastFrom->copy()->endOfMonth()->toDateString(), null)['totals']['income'] ?? 0));
        } catch (\Throwable $e) {
            $income = null;
        }
        $kpis = [
            'payroll' => round($total, 2), 'people' => $emps->count(), 'avg_salary' => $emps->count() ? round($total / $emps->count(), 2) : 0,
            'drivers' => $drivers, 'buses' => $buses, 'drivers_per_bus' => $buses ? round($drivers / $buses, 1) : null,
            'payroll_vs_income' => $income ? round($total / $income * 100, 1) : null, 'income_month' => $income ? round($income, 2) : null, 'income_label' => $lastFrom->format('m-Y'),
            'valid_pct' => count($current) ? round($valid / count($current) * 100) : 0, 'indefinite' => $indef, 'one_month' => $oneMonth,
            'temporary_pct' => count($current) ? round((count($current) - $indef) / count($current) * 100) : 0,
            'new_this_year' => $newThisYear, 'new_pct' => $emps->count() ? round($newThisYear / $emps->count() * 100) : 0, 'under_3_months' => $under3,
            'tenure_avg' => $tenure ? round(array_sum($tenure) / count($tenure), 1) : null,
        ];

        return [
            'claims' => self::claimsOnTrips($cid),
            'kpis' => $kpis, 'areas' => $areas, 'hires_by_month' => array_values($hiresByMonth), 'exits_by_month' => array_values($exitsByMonth), 'month_now' => $today->month, 'weeks' => $weeks,
            'cards' => ['people' => $emps->count(), 'payroll' => round($total, 2), 'family_allowance' => round((float) $emps->sum('family_allowance'), 2),
                'drivers' => $emps->filter(fn ($e) => preg_match('/^CONDUCTOR/i', (string) $e->position_title))->count(),
                'expiring' => count($expiring), 'expired' => count(array_filter($alerts, fn ($a) => $a['kind'] === 'expired')), 'alerts' => count($alerts)],
            'alerts' => $alerts, 'expiring' => $expiring,
            'positions' => collect($byPosition)->map(fn ($v, $k) => ['position' => $k] + $v)->values(),
            'soon_days' => self::SOON_DAYS,
        ];
    }

    /**
     * Complaints that point at a driver or a trip (2026-12-02, the user: "si hay reclamos que apunten a un chofer o viaje,
     * identificarlo y ponerlo en ese tablero"), last 120 days: the complaint's ticket ("Serie - Número") is found in Jelaf's
     * boarding control (bus, plate, date, time, route); the text mentioning the driver is flagged. The driver himself is
     * named only when the trip has its crew in Murano (AuraSoft / Jelaf do not send it). The complainant is never shown.
     */
    public static function claimsOnTrips(int $cid, int $days = 120): array
    {
        $form = DB::table('forms')->where('company_id', $cid)->whereNull('deleted_at')->where('name', 'like', '%eclam%')->orderBy('id')->first(['id']);
        if (! $form) {
            return [];
        }
        $rows = [];
        $tickets = [];
        foreach (DB::table('form_submissions')->where('form_id', $form->id)->whereNull('deleted_at')->where('created_at', '>=', now()->subDays($days))
            ->orderByDesc('id')->get(['id', 'number', 'data', 'created_at', 'attended_at']) as $s) {
            $d = json_decode((string) $s->data, true) ?: [];
            $text = trim(($d['textarea_1'] ?? '').' '.($d['textarea_2'] ?? ''));
            $driver = (bool) preg_match('/chofer|conductor|piloto|manej|terramoza|tripulaci/i', $text);
            $ticket = strtoupper(trim((string) ($d['text_9'] ?? '')));
            $t = preg_match('/^([A-Z]{1,2}\d{1,4})\s*-\s*0*(\d{1,10})$/', preg_replace('/\s+/', '', $ticket), $m) ? [$m[1], (int) $m[2]] : null;
            if (! $driver && ! $t) {
                continue;
            }
            if ($t) {
                foreach (range(1, 10) as $pad) {
                    $tickets[] = $t[0].'-'.str_pad((string) $t[1], $pad, '0', STR_PAD_LEFT);
                }
            }
            // a short piece of the text around the driver (never the complainant's data)
            $excerpt = '';
            if ($driver && preg_match('/.{0,70}(chofer|conductor|piloto|manej|terramoza|tripulaci).{0,90}/iu', $text, $mm)) {
                $excerpt = trim($mm[0]);
            }
            $rows[] = ['id' => $s->id, 'number' => $s->number, 'date' => $d['date_1'] ?? substr((string) $s->created_at, 0, 10), 'type' => $d['selectlist_1'] ?? null,
                'reason' => $d['selectlist_4'] ?? null, 'origin' => $d['origen'] ?? null, 'destination' => $d['destino'] ?? null,
                'ticket_key' => $t ? $t[0].'|'.$t[1] : null, 'ticket' => $ticket ?: null, 'mentions_driver' => $driver, 'excerpt' => $excerpt, 'attended' => (bool) $s->attended_at];
        }
        if (! $rows) {
            return [];
        }
        // ticket -> trip (Jelaf's boarding control)
        $trips = [];
        if ($tickets) {
            foreach (DB::table('transport_boardings as b')->leftJoin('vehicles as v', 'v.id', '=', 'b.vehicle_id')->where('b.company_id', $cid)
                ->whereIn('b.ticket', array_values(array_unique($tickets)))->get(['b.ticket', 'b.trip_id', 'b.travel_date', 'b.departure_time', 'b.origin', 'b.destination', 'b.plate', 'v.name as bus']) as $b) {
                [$ser, $num] = explode('-', $b->ticket, 2);
                $trips[$ser.'|'.(int) $num] = $b;
            }
        }
        $crew = [];
        $tripIds = array_values(array_filter(array_map(fn ($b) => $b->trip_id, $trips)));
        if ($tripIds) {
            foreach (DB::table('transport_trip_crew as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->whereIn('c.trip_id', $tripIds)
                ->where(fn ($q) => $q->whereNull('c.role')->orWhere('c.role', 'like', '%pilot%'))->get(['c.trip_id', 'e.id', 'e.firstname', 'e.lastname']) as $c) {
                $crew[$c->trip_id][] = ['id' => $c->id, 'name' => trim($c->lastname.' '.$c->firstname)];
            }
        }
        foreach ($rows as &$r) {
            $b = $r['ticket_key'] ? ($trips[$r['ticket_key']] ?? null) : null;
            $r['trip'] = $b ? ['date' => $b->travel_date, 'time' => substr((string) $b->departure_time, 0, 5), 'route' => $b->origin.' → '.$b->destination,
                'bus' => $b->bus ?: $b->plate, 'trip_id' => $b->trip_id] : null;
            $r['drivers'] = $b && $b->trip_id ? ($crew[$b->trip_id] ?? []) : [];
            unset($r['ticket_key']);
        }

        return array_values(array_filter($rows, fn ($r) => $r['trip'] || $r['mentions_driver']));
    }

    // ------------------------------------------------------------------ the payroll import

    /**
     * Mayte's monthly payroll Excel (PLANILLA NOV 2026): each row = a person. Matched to the company's employees by name
     * (surnames first) -- a person not found is created (its login comes from the Employee model). Sets DNI, position,
     * sede (empty = Lima), joining date, salary parts (basic_salary = the real salary) and the salary scale of the
     * drivers; writes the current contract and rebuilds the earlier ones of the year (same length, same pay) so the
     * year is covered from January (or the joining date). Repeatable: contracts from the payroll are replaced.
     */
    public static function importPayroll(int $cid, string $path, bool $dry = false, int $year = 2026): array
    {
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $rows = $book->getActiveSheet()->toArray(null, true, false, false);
        $head = null;
        $col = [];
        $out = ['rows' => 0, 'matched' => 0, 'created' => 0, 'contracts' => 0, 'rebuilt' => 0, 'new_people' => [], 'scales' => []];
        $norm = fn ($s) => preg_replace('/\s+/', ' ', trim(strtr(mb_strtoupper((string) $s), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ü' => 'U'])));
        $emps = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'firstname', 'lastname']);
        $people = [];
        foreach ($rows as $r) {
            $up = array_map(fn ($v) => $norm($v), $r);
            if ($head === null) {
                if (in_array('NOMBRE', $up, true)) {
                    $head = $up;
                    foreach ($up as $i => $h) {
                        $map = ['NOMBRE' => 'name', 'DNI' => 'dni', 'TIPO DE CONTRATO' => 'type', 'CARGO' => 'cargo', 'SEDES' => 'sede', 'INGRESO DE TRABAJO' => 'ingreso',
                            'RENOVACION DE CONTRATO' => 'renov', 'TERMINO DE CONTRATO' => 'fin', 'PERIODO CONTRATO' => 'periodo', 'SUELDO. EN CONTRATO' => 'contract',
                            'MOVILIDAD' => 'mob', 'CONDICION DE TRABAJO' => 'cond', 'BONO INTERNO' => 'bono', 'SUELDO REAL' => 'real', 'A.F.' => 'af', 'CTA CTS' => 'cts',
                            'CONDICION LABORAL' => 'labor'];
                        if (isset($map[$h])) $col[$map[$h]] = $i;
                    }
                }
                continue;
            }
            $name = trim((string) ($r[$col['name']] ?? ''));
            if ($name === '') continue;
            $num = fn ($k) => (float) preg_replace('/[^\d.\-]/', '', str_replace(',', '', (string) ($r[$col[$k]] ?? ''))) ?: 0.0;
            $date = function ($k) use ($r, $col) {
                $v = $r[$col[$k]] ?? null;
                if (is_numeric($v) && $v > 20000) return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($v)->format('Y-m-d');
                if (is_string($v) && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2,4})$#', trim($v), $m)) return Carbon::create(strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3], (int) $m[1], (int) $m[2])->toDateString();
                return null;
            };
            $people[] = ['name' => $name, 'dni' => preg_replace('/\D/', '', (string) ($r[$col['dni']] ?? '')), 'type' => trim((string) ($r[$col['type']] ?? '')),
                'cargo' => trim((string) ($r[$col['cargo']] ?? '')), 'sede' => trim((string) ($r[$col['sede']] ?? '')), 'ingreso' => $date('ingreso'), 'renov' => $date('renov'),
                'fin' => $date('fin'), 'periodo' => trim((string) ($r[$col['periodo']] ?? '')), 'contract' => $num('contract'), 'mob' => $num('mob'), 'cond' => $num('cond'),
                'bono' => $num('bono'), 'real' => $num('real'), 'af' => $num('af'), 'cts' => trim((string) ($r[$col['cts']] ?? '')),
                'labor' => isset($col['labor']) ? trim((string) ($r[$col['labor']] ?? '')) : ''];
        }
        $out['rows'] = count($people);
        if ($dry) {
            return $out;
        }

        DB::transaction(function () use ($cid, $people, $emps, $norm, $year, &$out) {
            // the drivers' scales: one per distinct pay (A = the most common)
            $driverPays = [];
            foreach ($people as $p) {
                if ($norm($p['cargo']) === 'CONDUCTOR') {
                    $k = implode('|', [$p['contract'], $p['mob'], $p['cond'], $p['bono']]);
                    $driverPays[$k] = ($driverPays[$k] ?? 0) + 1;
                }
            }
            arsort($driverPays);
            $scaleIds = [];
            foreach (array_keys($driverPays) as $i => $k) {
                [$c, $m, $co, $b] = array_map('floatval', explode('|', $k));
                $name = 'Conductor tipo '.chr(65 + $i);
                $id = DB::table('salary_scales')->where('company_id', $cid)->where('name', $name)->whereNull('deleted_at')->value('id');
                $row = ['applies_to' => 'CONDUCTOR', 'salary_contract' => $c, 'mobility' => $m, 'work_condition' => $co, 'internal_bonus' => $b, 'updated_at' => now(),
                    'notes' => 'De la planilla de noviembre 2026: '.$driverPays[$k].' conductores'];
                $id ? DB::table('salary_scales')->where('id', $id)->update($row) : $id = DB::table('salary_scales')->insertGetId($row + ['company_id' => $cid, 'name' => $name, 'created_at' => now()]);
                $scaleIds[$k] = $id;
                $out['scales'][] = $name.': S/ '.number_format($c + $m + $co + $b, 2);
            }

            foreach ($people as $p) {
                $full = $norm($p['name']);
                $emp = null;
                // Known names that differ in Murano (2026-12-02): Mayte's login record, and a typo in a surname.
                $alias = ['PANUERA PEREZ MAYTTY' => ['TURISMO', 'MAYTE']][implode(' ', array_slice(explode(' ', $full), 0, 3))] ?? null;
                foreach ($emps as $e) {
                    $ln = $norm($e->lastname);
                    $fn = explode(' ', $norm($e->firstname))[0] ?? '';
                    if ($alias && $ln === $alias[0] && $fn === $alias[1]) { $emp = $e; break; }
                    if ($ln && $fn && str_starts_with($full, $ln) && str_contains($full, $fn)) { $emp = $e; break; }
                    // one letter off in the surnames ("VICHEZ" / "VILCHEZ"), with the first name present
                    $lnFull = implode(' ', array_slice(explode(' ', $full), 0, count(explode(' ', $ln))));
                    if ($ln && $fn && strlen($ln) > 6 && levenshtein($lnFull, $ln) <= 1 && str_contains($full, $fn)) { $emp = $e; break; }
                }
                $isDriver = str_starts_with($norm($p['cargo']), 'CONDUCTOR');
                $sede = $p['sede'] !== '' ? $p['sede'] : 'LIMA';   // the user, 2026-12-02: the drivers' empty sede = Lima
                $data = ['dni' => $p['dni'] ?: null, 'position_title' => $p['cargo'], 'sede' => $sede, 'joining_date' => $p['ingreso'],
                    'salary_contract' => $p['contract'], 'salary_mobility' => $p['mob'], 'salary_condition' => $p['cond'], 'salary_bonus' => $p['bono'],
                    'basic_salary' => $p['real'], 'family_allowance' => $p['af'] ?: null, 'cts_bank' => in_array($p['cts'], ['', '-'], true) ? null : $p['cts'],
                    'salary_scale_id' => $norm($p['cargo']) === 'CONDUCTOR' ? ($scaleIds[implode('|', [$p['contract'], $p['mob'], $p['cond'], $p['bono']])] ?? null) : null,
                    'labor_condition' => $p['labor'] ?: null, 'pay_type' => 'monthly', 'updated_at' => now()];
                if ($emp) {
                    DB::table('employees')->where('id', $emp->id)->update($data);
                    $empId = $emp->id;
                    $out['matched']++;
                } else {
                    // a new person: through the model (its login is provisioned by the created hook)
                    $parts = preg_split('/\s+/', trim($p['name']));
                    $last = implode(' ', array_slice($parts, 0, min(2, count($parts) - 1)));
                    $first = implode(' ', array_slice($parts, min(2, count($parts) - 1)));
                    $staff = $isDriver ? 'pilot' : (preg_match('/MECANIC|MANTTO|TALLER|TECNICO|PLANCHADOR/i', $p['cargo']) ? 'maintenance' : 'administrative');
                    // department / designation (foreign keys): those of a colleague of the same kind, else the company's first
                    $mate = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('department_id')
                        ->orderByRaw('staff_type = ? DESC', [$staff === 'maintenance' ? 'administrative' : $staff])->first(['department_id', 'designation_id']);
                    $dept = $mate->department_id ?? DB::table('departments')->where('company_id', $cid)->whereNull('deleted_at')->value('id');
                    $desig = $mate->designation_id ?? DB::table('designations')->where('department_id', $dept)->whereNull('deleted_at')->value('id');
                    $model = Employee::create(['firstname' => mb_convert_case($first, MB_CASE_TITLE), 'lastname' => mb_convert_case($last, MB_CASE_TITLE), 'company_id' => $cid,
                        'country' => 'Peru', 'gender' => 'male', 'staff_type' => $staff, 'employment_type' => 'full_time',
                        'department_id' => $dept, 'designation_id' => $desig, 'office_shift_id' => DB::table('office_shifts')->where('company_id', $cid)->whereNull('deleted_at')->value('id')]);
                    DB::table('employees')->where('id', $model->id)->update($data);
                    $empId = $model->id;
                    $out['created']++;
                    $out['new_people'][] = $p['name'].' ('.$p['cargo'].')';
                }

                // contracts: the payroll's current one + the earlier ones of the year rebuilt (replaced on every import)
                DB::table('employee_contracts')->where('employee_id', $empId)->whereIn('source', ['planilla', 'rebuilt'])->delete();
                $indef = stripos($p['periodo'], 'INDEF') !== false;
                $modality = preg_match('/PRACTICANTE/i', $p['cargo']) ? 'fixed' : ($indef ? 'indefinite' : 'fixed');
                $pay = ['salary_contract' => $p['contract'], 'mobility' => $p['mob'], 'work_condition' => $p['cond'], 'internal_bonus' => $p['bono'], 'real_salary' => $p['real']];
                $common = $pay + ['company_id' => $cid, 'employee_id' => $empId, 'accounting_type' => $p['type'] ?: null, 'position_title' => $p['cargo'], 'sede' => $sede,
                    'created_at' => now(), 'updated_at' => now()];
                $start = $p['renov'] && (! $p['ingreso'] || $p['renov'] >= $p['ingreso']) ? $p['renov'] : $p['ingreso'];
                if (! $start) continue;
                DB::table('employee_contracts')->insert($common + ['modality' => $modality, 'start_date' => $start, 'end_date' => $p['fin'],
                    'period_label' => $p['periodo'], 'source' => 'planilla', 'notes' => 'Planilla de noviembre 2026']);
                $out['contracts']++;
                // the year before it: same length (indefinite: one contract from the joining date)
                $from = max($p['ingreso'] ?: "$year-01-01", "$year-01-01");
                $months = preg_match('/(\d+)\s*MES/i', $p['periodo'], $m) ? (int) $m[1] : 3;
                $cursor = Carbon::parse($start);
                $guard = 0;
                while ($cursor->toDateString() > $from && $guard++ < 24) {
                    $end = $cursor->copy()->subDay();
                    $begin = $indef ? Carbon::parse($from) : $end->copy()->addDay()->subMonthsNoOverflow($months);
                    if ($begin->toDateString() < $from) $begin = Carbon::parse($from);
                    DB::table('employee_contracts')->insert($common + ['modality' => $indef ? 'indefinite' : 'fixed', 'start_date' => $begin->toDateString(),
                        'end_date' => $indef ? $end->toDateString() : $end->toDateString(), 'period_label' => $indef ? null : $months.' '.($months === 1 ? 'MES' : 'MESES'),
                        'source' => 'rebuilt', 'notes' => 'Reconstruido de la planilla de noviembre 2026 (mismo sueldo y cargo)']);
                    $out['rebuilt']++;
                    $cursor = $begin;
                    if ($indef) break;
                }
            }
        });

        $out['departments'] = self::assignDepartments($cid);

        return $out;
    }

    /**
     * Departments and positions from the payroll's CARGO (user, 2026-12-02): three departments -- Dirección (the general
     * manager only), Operaciones (drivers and ticket offices: CONDUCTOR*, COUNTER*, BOLETERÍA) and Administración (everyone
     * else: accounting, workshop, security, cleaning, interns...). Each CARGO becomes a designation of its department
     * (title-cased), and the employee gets that department and designation (one position). Repeatable.
     */
    public static function assignDepartments(int $cid): array
    {
        $dept = function (string $name) use ($cid) {
            $id = DB::table('departments')->where('company_id', $cid)->whereNull('deleted_at')->where('department', $name)->value('id');

            return $id ?: DB::table('departments')->insertGetId(['company_id' => $cid, 'department' => $name, 'created_at' => now(), 'updated_at' => now()]);
        };
        $ids = ['Dirección' => $dept('Dirección'), 'Administración' => $dept('Administración'), 'Operaciones' => $dept('Operaciones')];
        $count = ['Dirección' => 0, 'Administración' => 0, 'Operaciones' => 0];
        foreach (DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('position_title')->where('position_title', '!=', '')->get(['id', 'position_title']) as $e) {
            $p = mb_strtoupper(trim($e->position_title));
            $d = str_starts_with($p, 'GERENTE GENERAL') || $p === 'DIRECTOR' ? 'Dirección'
                : (str_starts_with($p, 'CONDUCTOR') || str_starts_with($p, 'COUNTER') || str_contains($p, 'BOLETER') ? 'Operaciones' : 'Administración');
            $title = $d === 'Dirección' ? 'Director' : mb_convert_case(mb_strtolower($e->position_title), MB_CASE_TITLE);
            $desig = DB::table('designations')->where('department_id', $ids[$d])->whereNull('deleted_at')->where('designation', $title)->value('id')
                ?: DB::table('designations')->insertGetId(['company_id' => $cid, 'department_id' => $ids[$d], 'designation' => $title, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('employees')->where('id', $e->id)->update(['department_id' => $ids[$d], 'designation_id' => $desig, 'updated_at' => now()]);
            if (\Illuminate\Support\Facades\Schema::hasTable('employee_positions')) {
                DB::table('employee_positions')->where('employee_id', $e->id)->delete();   // one position: the payroll's
            }
            $count[$d]++;
        }

        return $count;
    }
}
