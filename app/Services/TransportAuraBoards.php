<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Two dashboard boards from AuraSoft's files (user's yes, 2026-11-24):
 *  - cashbook(): "Caja y clientes", from the Liquidación Detallada (transport_aurasoft_movements, current rows, by sale
 *    date): cancelled documents by point / cashier, cash expenses by point, how the customers paid (cards, Yape), the
 *    customers with DNI / RUC who buy most.
 *  - parcels(): "Encomiendas AuraSoft": the parcels still to be delivered (the latest kardex of each branch,
 *    transport_aurasoft_parcels) by age and status, and what is left to collect at destination: parcels issued "pago
 *    destino" (ENC_PAG) with no "cobro destino" (COB_DES) for the same series-number in the Liquidación Detallada.
 * "Late" = more than LATE_DAYS since it was issued (ours: the customer is told 1 to 3 days).
 */
class TransportAuraBoards
{
    public const LATE_DAYS = 3;

    private const CARD_MODULES = ['VEN_TAR', 'ENC_TAR', 'EXC_TAR'];
    private const SALE_MODULES = ['PAS_ING', 'VEN_ENC', 'VEN_EXE', 'COB_DES'];
    private const EXPENSE_MODULES = ['EGR_CPA', 'EGR_CEN'];

    /** Tickets (tickets + excess) and parcels (sent + collected at destination) apart: counts and amounts. */
    private const SPLIT = "SUM(module = 'PAS_ING' OR module = 'VEN_EXE') tickets, SUM(CASE WHEN module = 'PAS_ING' OR module = 'VEN_EXE' THEN income ELSE 0 END) t_amount,
        SUM(module = 'VEN_ENC' OR module = 'COB_DES') parcels, SUM(CASE WHEN module = 'VEN_ENC' OR module = 'COB_DES' THEN income ELSE 0 END) p_amount";

    public static function cashbook(int $cid, string $from, string $to): array
    {
        $base = fn () => DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)->whereBetween('sale_date', [$from, $to]);
        $active = fn () => $base()->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'ANULADO'));
        $available = DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)->selectRaw('MIN(sale_date) d1, MAX(sale_date) d2')->first();

        $cancel = $base()->where('status', 'ANULADO');
        $cancelTotals = (clone $cancel)->selectRaw('COUNT(*) n, COALESCE(SUM(ABS(total)),0) amount')->first();
        $cancelBy = (clone $cancel)->groupBy('branch', 'point', 'cashier')
            ->selectRaw('branch, point, cashier, COUNT(*) n, SUM(ABS(total)) amount')->orderByDesc('n')->limit(12)->get();
        $docs = (int) $base()->count();

        $exp = $active()->whereIn('module', self::EXPENSE_MODULES);
        $expTotals = (clone $exp)->selectRaw('COUNT(*) n, COALESCE(SUM(ABS(total)),0) amount')->first();
        $expBy = (clone $exp)->groupBy('branch', 'point')->selectRaw('branch, point, COUNT(*) n, SUM(ABS(total)) amount, MAX(ABS(total)) biggest')
            ->orderByDesc('amount')->limit(12)->get();

        $sales = (float) $active()->whereIn('module', self::SALE_MODULES)->sum('income');
        // The card / Yape totals are the *_TAR rows; the card's kind is only on the ticket rows (PAS_ING), so parcels and
        // excess paid by card show as one line.
        $cards = (float) $active()->whereIn('module', self::CARD_MODULES)->selectRaw('COALESCE(SUM(ABS(total)),0) s')->value('s');
        $pay = $active()->where('module', 'PAS_ING')->whereNotNull('card_type')->where('card_type', '!=', '')->groupBy('card_type')
            ->selectRaw('card_type card, COUNT(*) n, SUM(income) amount')->orderByDesc('amount')->get();
        $otherCards = max(0.0, $cards - (float) $pay->sum('amount'));
        if ($otherCards > 0.005) {
            $pay->push((object) ['card' => 'CARD_PARCELS', 'n' => null, 'amount' => $otherCards]);
        }
        $online = $active()->whereIn('module', ['WEB_EMI', 'RED_BUS', 'DEL_EMI'])->groupBy('module')->selectRaw('module, SUM(ABS(total)) amount')->pluck('amount', 'module');
        $onlineSum = (float) $online->sum();
        $cash = max(0.0, $sales - $cards - $onlineSum);
        $methods = array_values(array_filter([
            ['key' => 'cash', 'amount' => round($cash, 2)],
            ...$pay->map(fn ($p) => ['key' => $p->card, 'amount' => round((float) $p->amount, 2), 'n' => (int) $p->n])->all(),
            ['key' => 'WEB', 'amount' => round((float) ($online['WEB_EMI'] ?? 0), 2)],
            ['key' => 'REDBUS', 'amount' => round((float) ($online['RED_BUS'] ?? 0), 2)],
            ['key' => 'DELIVERY', 'amount' => round((float) ($online['DEL_EMI'] ?? 0), 2)],
        ], fn ($m) => $m['amount'] > 0));

        $clients = $active()->whereIn('module', self::SALE_MODULES)->whereNotNull('client_doc')->where('client_doc', '!=', '')
            ->groupBy('client_doc')->selectRaw('client_doc, MAX(client) client, COUNT(*) n, SUM(income) amount, SUM(module = \'VEN_ENC\' OR module = \'COB_DES\') parcels')
            ->orderByDesc('amount')->limit(15)->get();
        // The passenger base's name (SUNAT's for a RUC, else the one the documents carry most often).
        $names = DB::table('transport_passengers')->where('company_id', $cid)->whereIn('doc', $clients->pluck('client_doc')->all() ?: ['-'])
            ->pluck(DB::raw('COALESCE(sunat_name, name)'), 'doc');
        $clients = $clients
            ->map(fn ($c) => ['doc' => $c->client_doc, 'name' => $names[$c->client_doc] ?? \App\Support\AuraSoftPassengers::name((string) $c->client), 'company' => strlen($c->client_doc) === 11,
                'n' => (int) $c->n, 'parcels' => (int) $c->parcels, 'amount' => round((float) $c->amount, 2)]);
        $kinds = $active()->whereIn('module', self::SALE_MODULES)->whereNotNull('client_doc')->where('client_doc', '!=', '')
            ->selectRaw('COUNT(DISTINCT CASE WHEN LENGTH(client_doc) = 11 THEN client_doc END) ruc, COUNT(DISTINCT CASE WHEN LENGTH(client_doc) = 8 THEN client_doc END) dni,
                SUM(CASE WHEN LENGTH(client_doc) = 11 THEN income ELSE 0 END) ruc_amount')->first();

        $out = [
            'enabled' => true, 'from' => $from, 'to' => $to, 'available' => ['from' => $available->d1, 'to' => $available->d2],
            'totals' => [
                'docs' => $docs, 'cancelled' => (int) $cancelTotals->n, 'cancelled_amount' => round((float) $cancelTotals->amount, 2),
                'cancelled_pct' => $docs ? round($cancelTotals->n * 100 / $docs, 1) : 0,
                'expenses' => round((float) $expTotals->amount, 2), 'expense_n' => (int) $expTotals->n,
                'sales' => round($sales, 2), 'cards' => round($cards, 2), 'cash' => round($cash, 2), 'online' => round($onlineSum, 2),
                'ruc' => (int) ($kinds->ruc ?? 0), 'dni' => (int) ($kinds->dni ?? 0), 'ruc_amount' => round((float) ($kinds->ruc_amount ?? 0), 2),
            ],
            'cancelled_by' => $cancelBy->map(fn ($r) => ['branch' => $r->branch, 'point' => $r->point, 'cashier' => $r->cashier, 'n' => (int) $r->n, 'amount' => round((float) $r->amount, 2)]),
            'expenses_by' => $expBy->map(fn ($r) => ['branch' => $r->branch, 'point' => $r->point, 'n' => (int) $r->n, 'amount' => round((float) $r->amount, 2), 'biggest' => round((float) $r->biggest, 2)]),
            'methods' => $methods,
            'clients' => $clients,
        ];

        return self::addJelafCash($out, $cid, $from, $to, $available->d1, $available->d2);
    }

    /**
     * The days after the Liquidación Detallada (uploaded by hand, 2026-12-09: only to 24-11) come from Jelaf's Punto de Venta
     * and Anulados reports (transport_jelaf_cash, JelafSync 'cash'), added to the same figures. They carry no customer
     * documents, so the Clientes part stays on the Liquidación's days.
     */
    private static function addJelafCash(array $out, int $cid, string $from, string $to, ?string $liqStart, ?string $liqEnd): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('transport_jelaf_cash')) {
            return $out;
        }
        // Jelaf fills every day the Liquidación does not hold (2026-12-09: the whole year, before and after it).
        $q = fn (string $kind) => DB::table('transport_jelaf_cash')->where('company_id', $cid)->where('kind', $kind)->whereBetween('day', [$from, $to])
            ->when($liqStart && $liqEnd, fn ($w) => $w->whereNotBetween('day', [$liqStart, $liqEnd]));
        $range = DB::table('transport_jelaf_cash')->where('company_id', $cid)->selectRaw('MIN(day) d1, MAX(day) d2')->first();
        if ($range && $range->d2) {
            if (! $out['available']['to'] || $range->d2 > $out['available']['to']) {
                $out['available']['to'] = $range->d2;
            }
            if (! $out['available']['from'] || $range->d1 < $out['available']['from']) {
                $out['available']['from'] = $range->d1;
            }
        }
        $start = $from;
        $p = $q('point')->selectRaw('SUM(tickets_n) n, SUM(tickets + parcels + excess) sales, SUM(cash) cash, SUM(yape) yape, SUM(cards) cards,
            SUM(CASE WHEN UPPER(channel) <> \'AURA SOFT\' THEN tickets + parcels + excess ELSE 0 END) online, SUM(cash_out) cash_out')->first();
        if (! $p || $p->sales === null) {
            return $out;
        }
        $cancel = $q('cancel')->selectRaw('COUNT(*) n, COALESCE(SUM(amount), 0) amount')->first();
        $t = &$out['totals'];
        $t['docs'] += (int) $p->n + (int) $cancel->n;
        $t['cancelled'] += (int) $cancel->n;
        $t['cancelled_amount'] = round($t['cancelled_amount'] + (float) $cancel->amount, 2);
        $t['cancelled_pct'] = $t['docs'] ? round($t['cancelled'] * 100 / $t['docs'], 1) : 0;
        $t['expenses'] = round($t['expenses'] + (float) $p->cash_out, 2);
        $t['sales'] = round($t['sales'] + (float) $p->sales, 2);
        $t['cards'] = round($t['cards'] + (float) $p->cards + (float) $p->yape, 2);
        $t['cash'] = round($t['cash'] + (float) $p->cash, 2);
        $t['online'] = round($t['online'] + (float) $p->online, 2);
        unset($t);
        // Payment methods: cash, Yape, cards, online (keys the board already knows).
        $add = ['cash' => (float) $p->cash, 'BCP YAPE' => (float) $p->yape, 'CARDS' => (float) $p->cards, 'WEB' => (float) $p->online];
        $methods = collect($out['methods'])->keyBy('key')->all();
        foreach ($add as $k => $v) {
            if ($v > 0) {
                $methods[$k] = ['key' => $k, 'amount' => round(($methods[$k]['amount'] ?? 0) + $v, 2)] + array_diff_key($methods[$k] ?? [], ['key' => 1, 'amount' => 1]);
            }
        }
        $out['methods'] = array_values($methods);
        // Cancelled by point / cashier and cash expenses by point, merged with the Liquidación's.
        $cb = collect($out['cancelled_by'])->map(fn ($r) => (array) $r)
            ->concat($q('cancel')->groupBy('point', 'cashier')->selectRaw('point, cashier, COUNT(*) n, SUM(amount) amount')->get()
                ->map(fn ($r) => ['branch' => null, 'point' => $r->point, 'cashier' => $r->cashier, 'n' => (int) $r->n, 'amount' => round((float) $r->amount, 2)]))
            ->groupBy(fn ($r) => $r['point'].'|'.$r['cashier'])
            ->map(fn ($g) => ['branch' => $g->first()['branch'], 'point' => $g->first()['point'], 'cashier' => $g->first()['cashier'], 'n' => $g->sum('n'), 'amount' => round($g->sum('amount'), 2)])
            ->sortByDesc('n')->take(12)->values();
        $out['cancelled_by'] = $cb;
        $eb = collect($out['expenses_by'])->map(fn ($r) => (array) $r)
            ->concat($q('point')->where('cash_out', '>', 0)->groupBy('branch', 'point')->selectRaw('branch, point, COUNT(*) n, SUM(cash_out) amount, MAX(cash_out) biggest')->get()
                ->map(fn ($r) => ['branch' => $r->branch, 'point' => $r->point, 'n' => (int) $r->n, 'amount' => round((float) $r->amount, 2), 'biggest' => round((float) $r->biggest, 2)]))
            ->groupBy(fn ($r) => $r['branch'].'|'.$r['point'])
            ->map(fn ($g) => ['branch' => $g->first()['branch'], 'point' => $g->first()['point'], 'n' => $g->sum('n'), 'amount' => round($g->sum('amount'), 2), 'biggest' => round($g->max('biggest'), 2)])
            ->sortByDesc('amount')->take(12)->values();
        $out['expenses_by'] = $eb;
        $out['jelaf_from'] = $start;

        return $out;
    }

    /**
     * "Clientes" (2026-11-24): who buys, from the Liquidación Detallada's DNI / RUC (the customers of type Pasajero).
     * In the period: active customers, new ones (first purchase ever in the period) and returning ones, people vs
     * companies, how often they buy, the best customers, new vs returning by week, and the good customers who stopped
     * buying (3+ purchases before, none in the last 30 days up to the period's end) -- the ones to win back.
     */
    public static function customers(int $cid, string $from, string $to): array
    {
        // The hand-uploaded Liquidación Detallada, carried on after its last day by Jelaf's Consolidado Pasajes (G08: DNI and
        // name of every ticket; user 2026-12-10: "Pasajeros filtrado por este mes no sale nada"). Tickets only from Jelaf.
        $movEnd = DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)->max('sale_date');
        $src = DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)
            ->select(['sale_date', 'client_doc', 'client', 'income', 'module', 'status']);
        if (\Illuminate\Support\Facades\Schema::hasTable('transport_jelaf_items')) {
            $src->unionAll(DB::table('transport_jelaf_items')->where('company_id', $cid)->where('code', 'G08')
                ->when($movEnd, fn ($q) => $q->where('day', '>', $movEnd))
                ->selectRaw("day AS sale_date, JSON_UNQUOTE(JSON_EXTRACT(data, '$.DOCUMENTO')) AS client_doc, JSON_UNQUOTE(JSON_EXTRACT(data, '$.NOMBRE')) AS client,
                    amount AS income, 'PAS_ING' AS module, CASE WHEN status = 'ACTIVO' THEN NULL ELSE 'ANULADO' END AS status"));
        }
        // Speed (user, 2026-12-10: Pasajeros took 12 s for a month): the sales are read ONCE and summed here, instead of
        // the same union being run by five queries.
        $rows = DB::query()->fromSub($src, 's')
            ->whereIn('module', self::SALE_MODULES)->whereNotNull('client_doc')->where('client_doc', '!=', '')
            // Seats blocked by the offices with a made-up DNI (11111111 "UBICACION MODELO BUS... NO VENDER", 22222222,
            // 12121212...): not passengers (2026-12-10).
            ->whereRaw("client_doc NOT REGEXP '^(0+|1+|2+|3+|4+|5+|6+|7+|8+|9+|(12)+)$'")
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'ANULADO'))
            ->get(['sale_date', 'client_doc', 'client', 'income', 'module']);
        $isTicket = fn ($m) => $m === 'PAS_ING' || $m === 'VEN_EXE';
        $add = function (array &$g, $r) use ($isTicket) {
            $d = substr((string) $r->sale_date, 0, 10);
            $g[$r->client_doc] ??= (object) ['client_doc' => $r->client_doc, 'n' => 0, 'amount' => 0.0, 'last' => $d, 'first' => $d, 'client' => $r->client,
                'tickets' => 0, 't_amount' => 0.0, 'parcels' => 0, 'p_amount' => 0.0];
            $c = $g[$r->client_doc];
            $c->n++;
            $c->amount += (float) $r->income;
            $c->last = max($c->last, $d);
            $c->first = min($c->first, $d);
            $c->client = max((string) $c->client, (string) $r->client);
            if ($isTicket($r->module)) {
                $c->tickets++;
                $c->t_amount += (float) $r->income;
            } else {
                $c->parcels++;
                $c->p_amount += (float) $r->income;
            }
        };
        $firstEver = [];
        $inRange = [];
        $upTo = [];
        foreach ($rows as $r) {
            $d = substr((string) $r->sale_date, 0, 10);
            $firstEver[$r->client_doc] = isset($firstEver[$r->client_doc]) ? min($firstEver[$r->client_doc], $d) : $d;
            if ($d >= $from && $d <= $to) {
                $add($inRange, $r);
            }
            if ($d <= $to) {
                $add($upTo, $r);
            }
        }
        $available = (object) ['d1' => $rows->min('sale_date'), 'd2' => $rows->max('sale_date')];
        $per = collect($inRange)->map(function ($c) use ($firstEver) {
            $c->first = $firstEver[$c->client_doc];

            return $c;
        })->values();
        $tot = ['active' => 0, 'new' => 0, 'returning' => 0, 'people' => 0, 'companies' => 0, 'amount' => 0.0, 'company_amount' => 0.0];
        $freq = ['1' => 0, '2' => 0, '3-5' => 0, '6-10' => 0, '11+' => 0];
        foreach ($per as $c) {
            $tot['active']++;
            $isNew = $c->first >= $from;
            $tot[$isNew ? 'new' : 'returning']++;
            $co = strlen($c->client_doc) === 11;
            $tot[$co ? 'companies' : 'people']++;
            $tot['amount'] += (float) $c->amount;
            if ($co) {
                $tot['company_amount'] += (float) $c->amount;
            }
            $n = (int) $c->n;
            $freq[$n === 1 ? '1' : ($n === 2 ? '2' : ($n <= 5 ? '3-5' : ($n <= 10 ? '6-10' : '11+')))]++;
        }
        // The name each DNI / RUC carries most often (a typed-over name must not show twice): from the passenger base.
        $baseNames = DB::table('transport_passengers')->where('company_id', $cid)->whereNotNull('doc')->pluck(DB::raw('COALESCE(sunat_name, name)'), 'doc');
        $row = fn ($c) => ['doc' => $c->client_doc, 'name' => $baseNames[$c->client_doc] ?? \App\Support\AuraSoftPassengers::name((string) $c->client), 'company' => strlen($c->client_doc) === 11,
            'n' => (int) $c->n, 'parcels' => (int) ($c->parcels ?? 0), 'amount' => round((float) $c->amount, 2), 'last' => $c->last, 'first' => $c->first ?? null,
            // Tickets and parcels apart (user, 2026-11-24: "pasajes / encomiendas, no las juntes").
            'tickets' => (int) ($c->tickets ?? 0), 't_amount' => round((float) ($c->t_amount ?? 0), 2), 'p_amount' => round((float) ($c->p_amount ?? 0), 2)];
        $top = $per->sortByDesc('amount')->take(15)->map($row)->values();
        $topCompanies = $per->filter(fn ($c) => strlen($c->client_doc) === 11)->sortByDesc('amount')->take(10)->map($row)->values();

        // New vs returning by week (Monday), inside the period.
        $weeks = [];
        $firstOf = $per->pluck('first', 'client_doc');
        $seenWeek = [];
        foreach ($rows as $r) {
            $d = substr((string) $r->sale_date, 0, 10);
            if ($d < $from || $d > $to) {
                continue;
            }
            $wk = date('Y-m-d', strtotime('monday this week', strtotime($d)));
            if (isset($seenWeek[$wk][$r->client_doc])) {
                continue;
            }
            $seenWeek[$wk][$r->client_doc] = true;
            $weeks[$wk] ??= ['week' => $wk, 'new' => 0, 'returning' => 0];
            $f = $firstOf[$r->client_doc] ?? null;
            $isNewThatWeek = $f && date('Y-m-d', strtotime('monday this week', strtotime($f))) === $wk;
            $weeks[$wk][$isNewThatWeek ? 'new' : 'returning']++;
        }
        ksort($weeks);

        // Good customers who stopped: 3+ purchases up to 30 days before the end, none since.
        $cut = date('Y-m-d', strtotime($to.' -30 days'));
        $lost = collect($upTo)->filter(fn ($c) => $c->n >= 3 && $c->last < $cut)->sortByDesc('amount');
        $lostCount = $lost->count();
        $lostTop = $lost->take(12)->map($row)->values();
        $phones = DB::table('transport_passengers')->where('company_id', $cid)
            ->whereIn('doc', $top->pluck('doc')->merge($lostTop->pluck('doc'))->merge($topCompanies->pluck('doc'))->unique()->values())->pluck('phone', 'doc');
        $withPhone = fn ($list) => $list->map(fn ($r) => $r + ['phone' => $phones[$r['doc']] ?? null])->values();
        [$top, $lostTop, $topCompanies] = [$withPhone($top), $withPhone($lostTop), $withPhone($topCompanies)];

        return [
            'enabled' => true, 'from' => $from, 'to' => $to, 'available' => ['from' => $available->d1 ?? null, 'to' => $available->d2 ?? null],
            'totals' => ['amount' => round($tot['amount'], 2), 'company_amount' => round($tot['company_amount'], 2), 'lost' => $lostCount,
                'avg' => $tot['active'] ? round($tot['amount'] / $tot['active'], 2) : 0] + array_intersect_key($tot, array_flip(['active', 'new', 'returning', 'people', 'companies'])),
            'passengers' => (int) DB::table('transport_passengers')->where('company_id', $cid)->count(),
            'with_phone' => (int) DB::table('transport_passengers')->where('company_id', $cid)->whereNotNull('phone')->count(),
            'kinds' => DB::table('transport_passengers')->where('company_id', $cid)->groupBy('kind')->pluck(DB::raw('COUNT(*)'), 'kind'),
            'frequency' => $freq, 'weeks' => array_values($weeks), 'top' => $top, 'top_companies' => $topCompanies, 'lost' => $lostTop,
        ];
    }

    public static function parcels(int $cid): array
    {
        $today = now()->toDateString();
        $cur = fn () => DB::table('transport_aurasoft_parcels')->where('company_id', $cid)->where('is_current', 1);
        $rows = $cur()->get(['branch', 'origin', 'emitted_on', 'document', 'consignee', 'detail', 'amount', 'pay', 'sender', 'point', 'status']);
        $files = DB::table('transport_aurasoft_imports')->where('company_id', $cid)->where('kind', 'parcels')
            ->whereIn('id', $cur()->distinct()->pluck('import_id'))->get(['id', 'created_at', 'period_to']);
        $buckets = ['0-1' => 0, '2-3' => 0, '4-7' => 0, '8-15' => 0, '16+' => 0];
        $byBranch = []; $statuses = []; $late = []; $amount = 0.0; $toCollect = 0; $toCollectAmount = 0.0;
        foreach ($rows as $r) {
            $age = $r->emitted_on ? (int) floor((strtotime($today) - strtotime($r->emitted_on)) / 86400) : null;
            $b = $age === null ? '16+' : ($age <= 1 ? '0-1' : ($age <= 3 ? '2-3' : ($age <= 7 ? '4-7' : ($age <= 15 ? '8-15' : '16+'))));
            $buckets[$b]++;
            $key = $r->branch ?: '—';
            $byBranch[$key] ??= ['branch' => $key, 'n' => 0, 'late' => 0, 'amount' => 0.0, 'statuses' => []];
            $byBranch[$key]['n']++;
            $byBranch[$key]['amount'] += (float) $r->amount;
            $st = $r->status ?: '—';
            $byBranch[$key]['statuses'][$st] = ($byBranch[$key]['statuses'][$st] ?? 0) + 1;
            $statuses[$st] = ($statuses[$st] ?? 0) + 1;
            $amount += (float) $r->amount;
            if ($r->pay === 'PD') {
                $toCollect++;
                $toCollectAmount += (float) $r->amount;
            }
            if ($age !== null && $age > self::LATE_DAYS) {
                $byBranch[$key]['late']++;
                $late[] = ['branch' => $r->branch, 'emitted_on' => $r->emitted_on, 'days' => $age, 'document' => $r->document, 'consignee' => $r->consignee,
                    'detail' => $r->detail, 'amount' => (float) $r->amount, 'pay' => $r->pay, 'point' => $r->point, 'status' => $r->status];
            }
        }
        usort($late, fn ($a, $b) => $b['days'] <=> $a['days']);
        arsort($statuses);

        return [
            'enabled' => true, 'late_days' => self::LATE_DAYS,
            'files' => $files->map(fn ($f) => ['id' => $f->id, 'at' => (string) $f->created_at, 'to' => $f->period_to])->values(),
            'totals' => ['n' => $rows->count(), 'amount' => round($amount, 2), 'late' => count($late), 'to_collect' => $toCollect, 'to_collect_amount' => round($toCollectAmount, 2)],
            'ages' => $buckets, 'statuses' => $statuses,
            'branches' => array_values(array_map(fn ($b) => ['amount' => round($b['amount'], 2)] + $b, $byBranch)),
            'late' => array_slice($late, 0, 60),
            'receivable' => self::receivable($cid),
        ];
    }

    /** Parcels issued "pago destino" (ENC_PAG) without their "cobro destino" (COB_DES) in the Liquidación Detallada. */
    private static function receivable(int $cid): array
    {
        $base = fn () => DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'ANULADO'));
        $range = DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)->selectRaw('MIN(sale_date) d1, MAX(sale_date) d2')->first();
        if (! $range || ! $range->d2) {
            return ['available' => false];
        }
        $paid = $base()->where('module', 'COB_DES')->selectRaw("CONCAT(series,'-',number) k")->pluck('k')->flip();
        $open = [];
        foreach ($base()->where('module', 'ENC_PAG')->orderBy('sale_date')->get(['sale_date', 'branch', 'point', 'series', 'number', 'client', 'client_doc', 'total']) as $r) {
            if (! isset($paid[$r->series.'-'.$r->number])) {
                $open[] = $r;
            }
        }
        $ref = $range->d2;
        $buckets = ['0-3' => [0, 0.0], '4-7' => [0, 0.0], '8-15' => [0, 0.0], '16-30' => [0, 0.0], '31+' => [0, 0.0]];
        $byPoint = []; $total = 0.0; $list = [];
        foreach ($open as $r) {
            $amt = abs((float) $r->total);
            $age = (int) floor((strtotime($ref) - strtotime($r->sale_date)) / 86400);
            $b = $age <= 3 ? '0-3' : ($age <= 7 ? '4-7' : ($age <= 15 ? '8-15' : ($age <= 30 ? '16-30' : '31+')));
            $buckets[$b][0]++;
            $buckets[$b][1] += $amt;
            $k = ($r->branch ?: '—').' · '.($r->point ?: '—');
            $byPoint[$k] ??= ['branch' => $r->branch, 'point' => $r->point, 'n' => 0, 'amount' => 0.0, 'oldest' => $r->sale_date];
            $byPoint[$k]['n']++;
            $byPoint[$k]['amount'] += $amt;
            $total += $amt;
            $list[] = ['date' => $r->sale_date, 'days' => $age, 'doc' => $r->series.'-'.$r->number, 'branch' => $r->branch, 'point' => $r->point,
                'client' => trim(str_replace(',', ' ', (string) $r->client)), 'client_doc' => $r->client_doc, 'amount' => round($amt, 2)];
        }
        usort($byPoint, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        usort($list, fn ($a, $b) => $b['days'] <=> $a['days']);

        return [
            'available' => true, 'from' => $range->d1, 'to' => $range->d2, 'n' => count($open), 'amount' => round($total, 2),
            'issued' => (int) $base()->where('module', 'ENC_PAG')->count(),
            'ages' => array_map(fn ($b) => ['n' => $b[0], 'amount' => round($b[1], 2)], $buckets),
            'by_point' => array_map(fn ($p) => ['amount' => round($p['amount'], 2)] + $p, array_slice($byPoint, 0, 12)),
            'oldest' => array_slice($list, 0, 40),
        ];
    }
}
