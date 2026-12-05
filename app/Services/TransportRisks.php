<?php

namespace App\Services;

use App\Http\Controllers\FleetVehicleController;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The "Riesgos" board, rebuilt (user, 2026-12-01: "reconstruirlo por completo con otro tipo de gráficos y con la
 * información que ya poseemos: riesgo por ventas, por operación, por reclamos... algo más financiero"). Three sections,
 * each with a 0-100 index (100 = no risk) from the data Murano already holds:
 *  - ventas: margin, departures at a loss, tickets sold over break-even, income concentration, the cumulative profit curve,
 *    the loss map (weekday x direction) and the next 7 days below break-even (TransportProfit / TransportProgramming);
 *  - operación: the fleet's overdue / due maintenance, Repsol fuel anomalies and fuel of non-bus vehicles, departures with
 *    costs not recorded, crew data (pilots) -- TransportFuelBoard, fleet alerts;
 *  - reclamos: complaints per 1,000 passengers, unread / unanswered, by group and agency, the trend (TransportClaims).
 * The thresholds are ours (LIMITS), shown in the board's help.
 */
class TransportRisks
{
    public const LIMITS = [
        'margin' => ['warn' => 10, 'bad' => 0],          // profit over income, %
        'loss_trips' => ['warn' => 25, 'bad' => 50],     // departures at a loss, %
        'coverage' => ['warn' => 110, 'bad' => 100],     // sold over break-even, %
        'concentration' => ['warn' => 50, 'bad' => 70],  // income of the top route, %
        'claims_rate' => ['warn' => 1.0, 'bad' => 2.0],  // complaints per 1,000 passengers
        'estimated' => ['warn' => 30, 'bad' => 60],      // departures with a cost not recorded, %
    ];

    private const SCORE = ['ok' => 100, 'warn' => 55, 'bad' => 15];

    private const DOW = [1 => 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

    /** @param array<int>|null $warehouses */
    public static function compute(int $cid, string $from, string $to, ?array $warehouses, bool $money = true): array
    {
        $profit = TransportProfit::compute($cid, $from, $to, $warehouses);
        $t = $profit['totals'];
        $run = collect($profit['routes'])->flatMap(fn ($r) => $r['trips'])->where('result', '!=', 'pending')->values();
        $sales = self::sales($cid, $t, $run, collect($profit['routes']), $money);
        $operation = self::operation($cid, $from, $to, $warehouses, $run, $profit['missing'] ?? []);
        $claims = self::claims($cid, $from, $to, (int) $run->sum('sold'));
        $sections = ['sales' => $sales['score'], 'operation' => $operation['score'], 'claims' => $claims['score']];
        // The four headline risks shown as the top gauges (user, 2026-12-04): loss from low
        // occupancy, downward trend, rising fuel price and falling parcel income -- all from real data.
        $risks = self::risks($cid, $from, $to, $sales);
        $score = (int) round(array_sum(array_column($risks, 'score')) / max(1, count($risks)));

        return ['enabled' => true, 'from' => $profit['from'], 'to' => $profit['to'], 'money' => $money,
            'score' => $score, 'sections' => $sections, 'risks' => $risks,
            'sales' => $sales, 'operation' => $operation, 'claims' => $claims, 'limits' => self::LIMITS];
    }

    /**
     * The four headline risks (top gauges), each a 0-100 index (100 = no risk):
     *  - occupancy: how far departures are from break-even (sold vs needed, departures at a loss, next 7 days);
     *  - trend: forward momentum -- income of the last 14 days against the 14 before (up to today, NOT the date filter);
     *  - fuel: the Repsol price per gallon rising within the period;
     *  - parcels: the parcel income falling against the previous period of the same length.
     *
     * A risk tab looks at now and what is coming, so trend ignores the picked range and its
     * "próximos 7 días" (occupancy) is always ahead; fuel and parcels follow the range. Each
     * carries a `basis` for the board to label (period / recent / mixed) (user, 2026-12-04).
     */
    private static function risks(int $cid, string $from, string $to, array $sales): array
    {
        // 1) Occupancy: the break-even side of sales (coverage, departures at a loss, the next 7 days).
        $occ = [];
        foreach (['coverage', 'loss_trips'] as $k) {
            if (isset($sales['kpi'][$k])) {
                $occ[] = $sales['kpi'][$k]['level'];
            }
        }
        if (($sales['ahead']['departures'] ?? 0) > 0) {
            $share = $sales['ahead']['at_risk'] / $sales['ahead']['departures'] * 100;
            $occ[] = $share >= 50 ? 'bad' : ($share >= 25 ? 'warn' : 'ok');
        }
        $occupancy = ['score' => self::score($occ), 'basis' => 'mixed',
            'coverage' => $sales['kpi']['coverage']['value'] ?? null,
            'loss_trips' => $sales['kpi']['loss_trips']['value'] ?? null];

        // 2) Trend (forward momentum): reported income of the last 14 days vs the 14 before, up to
        // today -- NOT the picked range, because a risk is about where things are heading.
        $win = 14;
        $today = Carbon::today();
        $incomeIn = fn ($f, $t) => (float) DB::table('transport_trips')->where('company_id', $cid)
            ->whereNull('deleted_at')->whereBetween('departure_at', [$f.' 00:00:00', $t.' 23:59:59'])
            ->sum('reported_income');
        $recent = round($incomeIn($today->copy()->subDays($win - 1)->toDateString(), $today->toDateString()), 2);
        $before = round($incomeIn($today->copy()->subDays($win * 2 - 1)->toDateString(), $today->copy()->subDays($win)->toDateString()), 2);
        $trend = ['score' => 100, 'change' => null, 'basis' => 'recent', 'window' => $win, 'recent' => $recent, 'before' => $before];
        if ($before > 0) {
            $change = round(($recent - $before) / $before * 100, 1);
            $lvl = $change <= -25 ? 'bad' : ($change < -5 ? 'warn' : 'ok');
            $trend = ['score' => self::SCORE[$lvl], 'change' => $change, 'basis' => 'recent', 'window' => $win, 'recent' => $recent, 'before' => $before];
        }

        // 3) Fuel price: Repsol price per gallon, late half vs early half of the period.
        $fuel = ['score' => 100, 'change' => null, 'basis' => 'period', 'early' => null, 'late' => null];
        $mid = Carbon::parse($from)->addDays(intdiv(Carbon::parse($from)->diffInDays(Carbon::parse($to)), 2))->toDateString();
        $rows = DB::table('transport_fuel_loads')->where('company_id', $cid)
            ->whereBetween('loaded_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->where('unit_price', '>', 0)->get(['loaded_at', 'unit_price', 'gallons']);
        if ($rows->count() >= 2) {
            $early = $rows->filter(fn ($r) => substr((string) $r->loaded_at, 0, 10) <= $mid);
            $late = $rows->filter(fn ($r) => substr((string) $r->loaded_at, 0, 10) > $mid);
            $avg = fn ($c) => $c->sum('gallons') > 0 ? $c->sum(fn ($r) => $r->unit_price * $r->gallons) / $c->sum('gallons') : (float) $c->avg('unit_price');
            if ($early->count() && $late->count()) {
                $ea = round($avg($early), 2);
                $la = round($avg($late), 2);
                $change = $ea > 0 ? round(($la - $ea) / $ea * 100, 1) : 0.0;
                $lvl = $change >= 5 ? 'bad' : ($change >= 2 ? 'warn' : 'ok');
                $fuel = ['score' => self::SCORE[$lvl], 'change' => $change, 'basis' => 'period', 'early' => $ea, 'late' => $la];
            }
        }

        // 4) Parcels: parcel income this period vs the previous period of the same length.
        $len = max(1, Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1);
        $prevTo = Carbon::parse($from)->subDay()->toDateString();
        $prevFrom = Carbon::parse($from)->subDays($len)->toDateString();
        $parcelIncome = fn ($f, $t) => (float) DB::table('transport_trips')->where('company_id', $cid)
            ->whereNull('deleted_at')->whereBetween('departure_at', [$f.' 00:00:00', $t.' 23:59:59'])
            ->sum('reported_parcel_income');
        $cur = round($parcelIncome($from, $to), 2);
        $prev = round($parcelIncome($prevFrom, $prevTo), 2);
        $parcels = ['score' => 100, 'change' => null, 'basis' => 'period', 'cur' => $cur, 'prev' => $prev];
        if ($prev > 0) {
            $change = round(($cur - $prev) / $prev * 100, 1);
            $lvl = $change <= -25 ? 'bad' : ($change < -10 ? 'warn' : 'ok');
            $parcels = ['score' => self::SCORE[$lvl], 'change' => $change, 'basis' => 'period', 'cur' => $cur, 'prev' => $prev];
        }

        return ['occupancy' => $occupancy, 'trend' => $trend, 'fuel' => $fuel, 'parcels' => $parcels];
    }

    private static function level(float $v, array $l, bool $lowIsBad): string
    {
        return $lowIsBad ? ($v < $l['bad'] ? 'bad' : ($v < $l['warn'] ? 'warn' : 'ok')) : ($v >= $l['bad'] ? 'bad' : ($v >= $l['warn'] ? 'warn' : 'ok'));
    }

    private static function score(array $levels): int
    {
        return $levels ? (int) round(array_sum(array_map(fn ($l) => self::SCORE[$l], $levels)) / count($levels)) : 100;
    }

    private static function sales(int $cid, array $t, $run, $routes, bool $money): array
    {
        $L = self::LIMITS;
        $kpi = [];
        $trips = $run->count();
        if ($t['income'] > 0) {
            $v = round($t['profit'] / $t['income'] * 100, 1);
            $kpi['margin'] = ['value' => $v, 'level' => self::level($v, $L['margin'], true)];
        }
        if ($trips) {
            $v = round($run->filter(fn ($r) => $r['result'] === 'loss')->count() / $trips * 100, 1);
            $kpi['loss_trips'] = ['value' => $v, 'count' => $run->filter(fn ($r) => $r['result'] === 'loss')->count(), 'of' => $trips,
                'level' => self::level($v, $L['loss_trips'], false)];
        }
        $priced = $run->whereNotNull('break_even_seats');
        if ($priced->sum('break_even_seats') > 0) {
            $v = (int) round($priced->avg('sold') / $priced->avg('break_even_seats') * 100);
            $kpi['coverage'] = ['value' => $v, 'sold' => round($priced->avg('sold'), 1), 'needed' => round($priced->avg('break_even_seats'), 1),
                'level' => self::level($v, $L['coverage'], true)];
        }
        if ($t['income'] > 0 && $routes->count()) {
            $top = $routes->sortByDesc('income')->first();
            $v = (int) round($top['income'] / $t['income'] * 100);
            $kpi['concentration'] = ['value' => $v, 'route' => $top['route'], 'level' => self::level($v, $L['concentration'], false)];
        }
        // The cumulative profit, day by day (an "equity curve"): where the period gained and where it gave back.
        $equity = [];
        $cum = 0;
        foreach ($run->groupBy(fn ($r) => substr($r['departure_at'], 0, 10))->sortKeys() as $day => $g) {
            $p = round($g->sum(fn ($r) => $r['income']['total'] - $r['costs']['total']), 2);
            $cum += $p;
            $equity[] = ['date' => $day, 'profit' => $p, 'cum' => round($cum, 2)];
        }
        // Where the losses are: weekday x direction, % of departures at a loss (and how many departures).
        $heat = [];
        foreach ($run as $r) {
            $side = str_starts_with(mb_strtoupper((string) ($r['origin'] ?? $r['route'] ?? '')), 'LIMA') ? 'Lima → Chiclayo' : 'Chiclayo → Lima';
            $dow = self::DOW[Carbon::parse($r['departure_at'])->isoWeekday()];
            $c = &$heat[$side][$dow];
            $c ??= ['n' => 0, 'loss' => 0, 'trips' => []];
            $c['n']++;
            if ($r['result'] === 'loss') {
                $c['loss']++;
                // The actual loss departures of the cell, for the "vivo" drill-down (user, 2026-12-04).
                $c['trips'][] = ['d' => substr((string) $r['departure_at'], 0, 10), 'route' => $r['route'] ?? $side,
                    'loss' => $money ? round((float) $r['costs']['total'] - (float) $r['income']['total'], 2) : null];
            }
            unset($c);
        }
        $heatRows = [];
        foreach (['Lima → Chiclayo', 'Chiclayo → Lima'] as $side) {
            $heatRows[] = ['name' => $side, 'data' => array_map(fn ($d) => [
                'x' => $d,
                'y' => isset($heat[$side][$d]) ? (int) round($heat[$side][$d]['loss'] / $heat[$side][$d]['n'] * 100) : null,
                'n' => $heat[$side][$d]['n'] ?? 0,
                'loss' => $heat[$side][$d]['loss'] ?? 0,
                'trips' => $heat[$side][$d]['trips'] ?? [],
            ], array_values(self::DOW))];
        }
        // The next 7 days: departures still below break-even and their projected loss.
        $ahead = ['departures' => 0, 'at_risk' => 0, 'missing' => 0, 'loss' => 0.0];
        try {
            $o = TransportProgramming::outlook($cid, 7, 14);
            foreach ($o['rows'] as $r) {
                $ahead['departures']++;
                if (($r['missing'] ?? 0) > 0) {
                    $ahead['at_risk']++;
                    $ahead['missing'] += (int) $r['missing'];
                }
                if (($r['result'] ?? 0) < 0) {
                    $ahead['loss'] += (float) $r['result'];
                }
            }
            $ahead['loss'] = round($ahead['loss'], 2);
        } catch (\Throwable $e) {
            // no programming: the block says so
        }
        // Costs with nothing recorded in the period: the margin looks better than it is (2026-12-01: Personal at 0).
        $gaps = [];
        foreach (['payroll' => ['payroll', 'staff'], 'maintenance' => ['maintenance'], 'depreciation' => ['depreciation'], 'agency' => ['agency']] as $k => $keys) {
            if (array_sum(array_map(fn ($x) => (float) ($t[$x] ?? 0), $keys)) <= 0) {
                $gaps[] = $k;
            }
        }
        $kpi['cost_gaps'] = ['value' => count($gaps), 'kinds' => $gaps, 'level' => count($gaps) >= 2 ? 'bad' : (count($gaps) ? 'warn' : 'ok')];
        $levels = array_column($kpi, 'level');
        if ($ahead['departures']) {
            $share = $ahead['at_risk'] / $ahead['departures'] * 100;
            $levels[] = $share >= 50 ? 'bad' : ($share >= 25 ? 'warn' : 'ok');
        }

        return ['score' => self::score($levels), 'kpi' => $kpi, 'equity' => $money ? $equity : [], 'heat' => $heatRows,
            'ahead' => $money ? $ahead : array_diff_key($ahead, ['loss' => 1]),
            'totals' => $money ? ['income' => $t['income'], 'profit' => $t['profit']] : null];
    }

    private static function operation(int $cid, string $from, string $to, ?array $warehouses, $run, array $missing): array
    {
        $L = self::LIMITS;
        $levels = [];
        // Fleet: maintenance and papers overdue / due in 30 days (today's state).
        $buses = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->pluck('id')->all();
        $fleet = ['overdue' => 0, 'soon' => 0, 'items' => []];
        try {
            foreach (app(FleetVehicleController::class)->alerts(Carbon::today(), Carbon::today()->addDays(30), $buses) as $a) {
                $fleet[$a['days'] < 0 ? 'overdue' : 'soon']++;
                $fleet['items'][] = ['bus' => (string) $a['vehicle_name'], 'what' => (string) ($a['title'] ?? $a['type'] ?? ''), 'days' => (int) $a['days']];
            }
        } catch (\Throwable $e) {
        }
        usort($fleet['items'], fn ($a, $b) => $a['days'] <=> $b['days']);
        $fleet['items'] = array_slice($fleet['items'], 0, 8);
        $fleet['buses'] = count($buses);
        $levels[] = $fleet['overdue'] ? 'bad' : ($fleet['soon'] ? 'warn' : 'ok');
        // Fuel: Repsol anomalies (two loads close together, too big, loads that fed no departure) and non-bus vehicles.
        $fuel = ['anomalies' => 0, 'idle_amount' => 0, 'others_amount' => 0, 'km_gal' => null, 'validated_pct' => null, 'items' => []];
        try {
            $f = TransportFuelBoard::compute($cid, $from, $to, $warehouses);
            $fuel = ['anomalies' => count($f['anomalies'] ?? []), 'idle_amount' => round((float) ($f['totals']['idle_amount'] ?? 0), 2),
                'others_amount' => round((float) ($f['totals']['others_amount'] ?? 0), 2), 'km_gal' => $f['totals']['km_gal'] ?? null,
                'validated_pct' => $f['totals']['validated_pct'] ?? null,
                'items' => array_slice(array_map(fn ($a) => ['id' => $a['id'] ?? null, 'bus' => $a['bus'], 'at' => $a['at'], 'gal' => $a['gal'], 'amount' => $a['amount'], 'why' => $a['why']], $f['anomalies'] ?? []), 0, 6)];
            $levels[] = $fuel['anomalies'] >= 5 ? 'bad' : ($fuel['anomalies'] ? 'warn' : 'ok');
        } catch (\Throwable $e) {
        }
        // Costs not recorded (fuel / tolls estimated) and crew: the data the risk can't see.
        $trips = $run->count();
        $estimated = $trips ? round($run->filter(fn ($r) => ! empty($r['estimated']))->count() / $trips * 100, 1) : 0;
        $levels[] = self::level($estimated, $L['estimated'], false);
        $ids = $run->pluck('id')->all();
        $crew = $ids ? DB::table('transport_trip_crew')->whereIn('trip_id', $ids)->distinct()->count('trip_id') : 0;
        $crewPct = $trips ? round($crew / $trips * 100, 1) : 0;
        $levels[] = $crewPct >= 80 ? 'ok' : 'warn';
        // Incidents reported from My trip (breakdown, accident, delay...).
        $incidents = $ids ? DB::table('transport_trip_reports')->whereIn('trip_id', $ids)->selectRaw('kind, count(*) n')->groupBy('kind')->pluck('n', 'kind')->all() : [];

        return ['score' => self::score($levels), 'fleet' => $fleet, 'fuel' => $fuel, 'estimated' => $estimated,
            'crew_pct' => $crewPct, 'incidents' => $incidents, 'trips' => $trips];
    }

    private static function claims(int $cid, string $from, string $to, int $pax): array
    {
        $L = self::LIMITS;
        $c = TransportClaims::compute($cid, $from, $to);
        if (empty($c['has_form'])) {
            return ['score' => 100, 'has_form' => false];
        }
        $rate = $pax ? round($c['total'] / $pax * 1000, 2) : 0;
        $levels = [self::level($rate, $L['claims_rate'], false), $c['unread'] ? 'warn' : 'ok'];

        return ['score' => self::score($levels), 'has_form' => true, 'total' => $c['total'], 'previous' => $c['previous'],
            'rate' => $rate, 'pax' => $pax, 'unread' => $c['unread'], 'attended' => $c['attended'], 'avg_hours' => $c['avg_hours'],
            'groups' => $c['groups'], 'agencies' => $c['agencies'], 'trend' => $c['trend'], 'types' => $c['types']];
    }
}
