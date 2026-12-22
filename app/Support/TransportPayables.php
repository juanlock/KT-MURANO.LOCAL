<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Facturas de proveedores (2026-12-02, Turismo Cautivo; task #225): the basic Purchases forms for a company that only pays
 * services and parts -- an invoice = a `purchases` row with ONE service line (never stock), its payments in
 * `payment_purchases`. What Mayte's weekly sheet "PAGO DE PROVEEDORES" has: supplier, concept (usually with the bus), amount
 * in soles or dollars, due date, bank; plus the invoice number. An invoice of a bus whose kind is maintenance / repair / parts
 * / tyres / insurance also writes that bus's `vehicle_maintenances` row, which feeds the cost per km of every board.
 */
class TransportPayables
{
    /** kind => [English, Spanish, vehicle_maintenances.type or null] */
    public const KINDS = [
        'mantenimiento' => ['Maintenance', 'Mantenimiento', 'service'],
        'reparacion' => ['Repair', 'Reparación', 'repair'],
        'repuestos' => ['Parts', 'Repuestos', 'repair'],
        'llantas' => ['Tyres', 'Llantas', 'tyres'],
        'seguros' => ['Insurance', 'Seguros', 'insurance'],
        'combustible' => ['Fuel', 'Combustible', null],
        'local' => ['Premises and terminals', 'Locales y terminales', null],
        'servicios' => ['Services (power, internet, GPS, security, systems)', 'Servicios (luz, internet, GPS, vigilancia, sistemas)', null],
        'comisiones' => ['Commissions', 'Comisiones', null],
        'publicidad' => ['Advertising', 'Publicidad', null],
        'legal' => ['Legal and advice', 'Legal y asesoría', null],
        'otros' => ['Other', 'Otros', null],
    ];

    public const USD = 1;

    /**
     * The rate ASSUMED for a dollar invoice without its own exchange rate (2026-12-21, the user: a calculated figure must say
     * so). Every board that uses it shows noRate() beside its totals.
     */
    public const USD_ASSUMED = 3.75;

    /** Soles of p.GrandTotal-like amounts in SQL: the invoice's own rate, else USD_ASSUMED (flagged by noRate()). */
    public static function solesSql(string $alias = 'p'): string
    {
        return "CASE WHEN $alias.currency_id = ".self::USD." THEN COALESCE(NULLIF($alias.exchange_rate, 0), ".self::USD_ASSUMED.') ELSE 1 END';
    }

    /** Dollar invoices of a query with no exchange rate: how many, their dollars and the assumed rate (the boards' warning). */
    public static function noRate($query): array
    {
        $r = (clone $query)->where('p.currency_id', self::USD)->where(fn ($q) => $q->whereNull('p.exchange_rate')->orWhere('p.exchange_rate', 0)->orWhere('p.exchange_rate_assumed', true))
            ->selectRaw('COUNT(*) n, COALESCE(SUM(p.GrandTotal), 0) usd')->first();

        return ['n' => (int) ($r->n ?? 0), 'usd' => round((float) ($r->usd ?? 0), 2), 'rate' => self::USD_ASSUMED];
    }

    public const PEN = 2;

    /**
     * Today's dollar (user, 2026-12-03: "usa el tipo de cambio del día"): SUNAT's selling rate via apis.net.pe v1 (free, no
     * token -- the same source as the RUC lookup), cached for 6 hours; unreachable -> the rate of the latest invoice in dollars.
     */
    public static function todayRate(int $cid): array
    {
        // The day's stored row first (exchange_rates_daily, user 2026-12-22); else asked and stored.
        $today = now('America/Lima')->toDateString();
        if ($row = \App\Support\ExchangeRates::usd($today)) {
            return ['rate' => $row['sell'], 'date' => $row['date'], 'source' => 'SUNAT'];
        }
        $r =\Illuminate\Support\Facades\Cache::remember('sunat_usd_rate', now()->addHours(6), function () {
            try {
                $j = \Illuminate\Support\Facades\Http::timeout(8)->acceptJson()->get('https://api.apis.net.pe/v1/tipo-cambio-sunat')->json();
                if (! empty($j['venta']) && (float) $j['venta'] > 0) {
                    return ['rate' => (float) $j['venta'], 'date' => $j['fecha'] ?? now()->toDateString(), 'source' => 'SUNAT'];
                }
            } catch (\Throwable $e) {
            }

            return null;
        });
        if ($r) {
            return $r;
        }
        \Illuminate\Support\Facades\Cache::forget('sunat_usd_rate');
        $last = DB::table('purchases')->where('company_id', $cid)->whereNull('deleted_at')->where('currency_id', self::USD)
            ->where('exchange_rate', '>', 0)->where('exchange_rate_assumed', false)->orderByDesc('date')->first(['exchange_rate', 'date']);

        return ['rate' => $last ? (float) $last->exchange_rate : self::USD_ASSUMED, 'date' => $last->date ?? null, 'source' => 'invoice'];
    }

    /** The kind from the concept's words (her sheet has no kind column). */
    public static function classify(string $concept, ?int $vehicleId = null): string
    {
        $c = mb_strtoupper($concept);
        $rules = [
            'combustible' => '/COMBUSTIBLE|PAGO DE UREA/',
            'llantas' => '/LLANTA|REENCAUCHE|NEUMATIC/',
            'seguros' => '/POLIZA|SEGURO|SOAT/',
            'comisiones' => '/COMISION/',
            'legal' => '/ABOGADO|LEGAL|ASESORIA|INDECOPI|NOTAR/',
            'publicidad' => '/BANNER|PUBLICIDAD|LETRAS|IMPRESION|VOLANTE/',
            'local' => '/ALQUILER|LOCAL|TERMINAL|EMBARQUE|COUNTER|GASTO COMUN|PARQUEO/',
            'servicios' => '/GPS|INTERNET|ENERGIA|LUZ|VIGILANCIA|SISTEMA|POWER BI|MONITOREO|RECARGA DE AGUA|TELEF|PLATAFORMA|TOTEN|TOTEM/',
            'mantenimiento' => '/MANTTO|MANTENIMIENTO|PREVENTIVO|BALANCEO|GEOMETRIA|LAVADO|EXTINTOR|CALIBRACION|ALINEA/',
            'reparacion' => '/REPARA|REP\.|SERV\.|SERVICIO|SOLDA|TAPIZ|CORTINA|POLARIZ|PINTURA|PINTADO|THINER|THINNER|BICAPA|MASILLA|BARNIZ|PLANCHADO/',
            'repuestos' => '/FILTRO|KIT|REPUESTO|PERNO|SENSOR|FARO|ROTULA|TAMBOR|ZAPATA|VALVULA|TENSOR|BARRA|EMPAQUE|RADIADOR|COMPRESOR|MOTOR|ACEITE|CORREA|BATER|ASIENTO|RESPALD|EMBRAGUE|INTERRUPTOR|SOPORTE|TANQUE|RETEN|MANGUERA|BOCINA|PIN|AIRE|FORRO|TIRANTE|HIDRAUL|ENGINE|FACTOR K/',
        ];
        foreach ($rules as $kind => $re) {
            if (preg_match($re, $c)) {
                return $kind;
            }
        }

        return $vehicleId ? 'repuestos' : 'otros';
    }

    /**
     * Every bus a concept names (user, 2026-12-02: "PAGO DE THINER,BICAPA BUS 230-200-220,MASILLA BARNIZ BUS 270" is for buses
     * 230, 200, 220 and 270): "BUS 330", "BUS330", "BUSES 220 Y 250", "BUS 230-200-220", "BUS N° 300", "B-330"... Only numbers
     * that are buses of the company count. Returns vehicle ids in the order named.
     */
    public static function busesOf(int $cid, string $concept): array
    {
        static $fleet = [];
        if (! isset($fleet[$cid])) {
            $fleet[$cid] = [];
            foreach (DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'name']) as $v) {
                if (preg_match('/(\d{3})/', (string) $v->name, $mm)) {
                    $fleet[$cid][$mm[1]] = (int) $v->id;
                }
            }
        }
        $c = mb_strtoupper($concept);
        // (user, 2026-12-02: "verifica el concepto... 200-220 se refiere a 2 buses") Mayte writes the buses in many ways --
        // "BUS 230-200-220", "300-310-320-330", "GEOMETRIABUS 270-200", "LBUS 170", "RESMABUS 210THINER", "BBS 180",
        // "TALLER, 300-320", "DEL 160 AL 280" -- so every 3-digit number of the concept that is a bus of the fleet counts
        // (not an amount: "S/ 200", "200.50", "200 SOLES / GLN / LT / KG / ML / %"), and "X AL Y" is every bus in between.
        $nums = [];
        if (preg_match_all('/(?<!\d)(\d{3})\s*AL\s*(\d{3})(?!\d)/u', $c, $r, PREG_SET_ORDER)) {
            foreach ($r as $x) {
                foreach (array_keys($fleet[$cid]) as $num) {
                    if ((int) $num >= (int) $x[1] && (int) $num <= (int) $x[2]) {
                        $nums[] = (string) $num;
                    }
                }
            }
        }
        // "380-370,330" is a list (a 3-digit group before the comma), "1,200" or "200.50" an amount.
        if (preg_match_all('/(?:(?<![\d.,])|(?<=\d{3},))(?<!S\/\s)(?<!S\/)(?<!\$\s)(?<!\$)(\d{3})(?![\d%]|[.,]\d{1,2}(?!\d)|\s*(?:SOLES|SOL\b|GLN|GAL|LT|LTS|LITROS|KG|ML|MM|CM|HP|KM|V\b|W\b|%))/u', $c, $m)) {
            $nums = array_merge($nums, $m[1]);
        }
        $ids = [];
        foreach (array_unique($nums) as $num) {
            if (isset($fleet[$cid][$num])) {
                $ids[] = $fleet[$cid][$num];
            }
        }

        return array_values(array_unique($ids));
    }

    /** The bus of a concept when exactly one is named (kept for callers that need one). */
    public static function busOf(int $cid, string $concept): ?int
    {
        $ids = self::busesOf($cid, $concept);

        return count($ids) === 1 ? $ids[0] : null;
    }

    /** The supplier by its name in this company (created when new). */
    public static function providerId(int $cid, string $name, ?string $ruc = null, ?string $address = null): int
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        // The same RUC = the same supplier, whatever name it was saved with (2026-12-02: the RUC lookup of a new invoice).
        if ($ruc && ($byRuc = DB::table('providers')->where('company_id', $cid)->whereNull('deleted_at')->where('tax_number', $ruc)->value('id'))) {
            return (int) $byRuc;
        }
        $id = DB::table('providers')->where('company_id', $cid)->whereNull('deleted_at')->whereRaw('UPPER(TRIM(name)) = ?', [mb_strtoupper($name)])->value('id');
        if ($id) {
            if ($ruc) {
                DB::table('providers')->where('id', $id)->whereNull('tax_number')->update(['tax_number' => $ruc]);
            }

            return (int) $id;
        }
        $code = (int) DB::table('providers')->where('company_id', $cid)->max('code') + 1;

        return (int) DB::table('providers')->insertGetId(['company_id' => $cid, 'name' => mb_substr($name, 0, 190), 'code' => $code, 'tax_number' => $ruc,
            'adresse' => $address ? mb_substr($address, 0, 190) : null, 'country' => 'Peru', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The company's service product of a kind (code CXP-<KIND>): the invoice's only line; never sold, never stock. */
    public static function serviceProduct(int $cid, string $kind): array
    {
        $code = 'CXP-'.strtoupper($kind);
        $p = DB::table('products')->where('company_id', $cid)->where('code', $code)->whereNull('deleted_at')->first(['id', 'unit_id']);
        if ($p) {
            return [(int) $p->id, (int) $p->unit_id];
        }
        $unit = DB::table('units')->where('company_id', $cid)->where('name', 'Servicio')->value('id')
            ?: DB::table('units')->insertGetId(['company_id' => $cid, 'name' => 'Servicio', 'ShortName' => 'serv', 'operator' => '*', 'operator_value' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $cat = DB::table('categories')->where('company_id', $cid)->where('code', 'CXP')->whereNull('deleted_at')->value('id')
            ?: DB::table('categories')->insertGetId(['company_id' => $cid, 'code' => 'CXP', 'name' => 'Facturas de proveedores', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('products')->insertGetId([
            'company_id' => $cid, 'type' => 'is_service', 'code' => $code, 'Type_barcode' => 'CODE128', 'name' => 'Gasto: '.self::KINDS[$kind][1],
            'cost' => 0, 'price' => 0, 'category_id' => $cat, 'unit_id' => $unit, 'unit_sale_id' => $unit, 'unit_purchase_id' => $unit,
            'TaxNet' => 0, 'tax_method' => '1', 'discount_method' => '1', 'image' => 'no-image.png', 'stock_alert' => 0,
            'not_selling' => 1, 'is_active' => 1, 'hide_from_online_store' => 1, 'show_on_booking_form' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [(int) $id, (int) $unit];
    }

    public static function warehouseId(int $cid): int
    {
        return (int) DB::table('warehouses')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('id')->value('id');
    }

    private static function nextRef(int $cid): string
    {
        $prefix = DB::table('settings')->where('company_id', $cid)->value('purchase_prefix') ?: 'PR';
        $max = 0;
        foreach (DB::table('purchases')->where('company_id', $cid)->where('Ref', 'like', $prefix.'\_%')->pluck('Ref') as $ref) {
            $max = max($max, (int) substr($ref, strlen($prefix) + 1));
        }

        return $prefix.'_'.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Create or update an invoice (one transaction): header, its service line and the bus's maintenance row.
     * $d: provider_id, supplier_invoice, date, due_date, currency (PEN|USD), exchange_rate, amount, concept, kind, vehicle_id, notes, source_ref
     */
    public static function save(int $cid, int $userId, array $d, ?int $id = null): int
    {
        return DB::transaction(function () use ($cid, $userId, $d, $id) {
            $kind = isset(self::KINDS[$d['kind'] ?? '']) ? $d['kind'] : 'otros';
            [$productId, $unit] = self::serviceProduct($cid, $kind);
            $amount = round((float) $d['amount'], 2);
            // several buses: vehicle_ids; vehicle_id = the first one (filters, older screens)
            $buses = array_values(array_unique(array_map('intval', array_filter((array) ($d['vehicle_ids'] ?? [])))));
            if (! $buses && ! empty($d['vehicle_id'])) {
                $buses = [(int) $d['vehicle_id']];
            }
            $d['vehicle_id'] = $buses[0] ?? null;
            $row = [
                'provider_id' => (int) $d['provider_id'], 'supplier_invoice' => $d['supplier_invoice'] ?? null, 'date' => $d['date'],
                'due_date' => $d['due_date'] ?? null, 'currency_id' => ($d['currency'] ?? 'PEN') === 'USD' ? self::USD : self::PEN,
                // No rate given: USD_ASSUMED, MARKED as assumed so the boards say so (2026-12-21).
                'exchange_rate' => ($d['currency'] ?? 'PEN') === 'USD' ? (float) (($d['exchange_rate'] ?? null) ?: self::USD_ASSUMED) : 1,
                'exchange_rate_assumed' => ($d['currency'] ?? 'PEN') === 'USD' && empty($d['exchange_rate']),
                'GrandTotal' => $amount, 'concept' => mb_substr((string) ($d['concept'] ?? ''), 0, 255), 'expense_kind' => $kind,
                'vehicle_id' => $d['vehicle_id'], 'vehicle_ids' => $buses ? json_encode($buses) : null, 'notes' => $d['notes'] ?? null, 'updated_at' => now(),
            ];
            if (array_key_exists('import_note', $d)) {
                $row['import_note'] = $d['import_note'] ? mb_substr($d['import_note'], 0, 500) : null;
            }
            if ($id) {
                $cur = DB::table('purchases')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
                abort_unless($cur, 404);
                abort_if($amount < (float) $cur->paid_amount - 0.005, 422, __('The amount cannot be lower than what was already paid.'));
                DB::table('purchases')->where('id', $id)->update($row);
                DB::table('purchase_details')->where('purchase_id', $id)->delete();
            } else {
                $id = (int) DB::table('purchases')->insertGetId($row + [
                    'company_id' => $cid, 'user_id' => $userId, 'Ref' => self::nextRef($cid), 'time' => now()->format('H:i:s'),
                    'warehouse_id' => self::warehouseId($cid), 'tax_rate' => 0, 'TaxNet' => 0, 'discount' => 0, 'shipping' => 0,
                    'paid_amount' => 0, 'statut' => 'received', 'payment_statut' => 'unpaid', 'source_ref' => $d['source_ref'] ?? null, 'created_at' => now(),
                ]);
            }
            DB::table('purchase_details')->insert(['purchase_id' => $id, 'product_id' => $productId, 'purchase_unit_id' => $unit, 'cost' => $amount,
                'TaxNet' => 0, 'tax_method' => '1', 'discount' => 0, 'discount_method' => '1', 'total' => $amount, 'quantity' => 1,
                'created_at' => now(), 'updated_at' => now()]);
            self::refreshStatus($id);
            self::syncMaintenance($id, $userId);

            return $id;
        });
    }

    /** paid_amount / payment_statut from its payments. */
    public static function refreshStatus(int $id): void
    {
        $p = DB::table('purchases')->where('id', $id)->first(['GrandTotal']);
        $paid = round((float) DB::table('payment_purchases')->where('purchase_id', $id)->whereNull('deleted_at')->sum('montant'), 2);
        $total = round((float) $p->GrandTotal, 2);
        DB::table('purchases')->where('id', $id)->update(['paid_amount' => $paid,
            'payment_statut' => $paid <= 0 ? 'unpaid' : ($paid + 0.005 >= $total ? 'paid' : 'partial'), 'updated_at' => now()]);
    }

    /** The buses of an invoice (vehicle_ids, else vehicle_id). */
    public static function busIds(object $p): array
    {
        $ids = $p->vehicle_ids ? (json_decode($p->vehicle_ids, true) ?: []) : [];

        return $ids ?: ($p->vehicle_id ? [(int) $p->vehicle_id] : []);
    }

    /**
     * The buses' maintenance rows of an invoice (kinds with a maintenance type): one per bus, the amount in soles shared equally
     * (the last bus takes the cents); removed when it no longer applies. Rows are found by vehicle_maintenances.purchase_id.
     */
    public static function syncMaintenance(int $id, ?int $userId = null): void
    {
        $p = DB::table('purchases as p')->leftJoin('providers as v', 'v.id', '=', 'p.provider_id')->where('p.id', $id)
            ->first(['p.*', 'v.name as provider_name']);
        $type = self::KINDS[$p->expense_kind ?? '']['2'] ?? null;
        $buses = $p ? self::busIds($p) : [];
        $current = DB::table('vehicle_maintenances')->where('purchase_id', $id)->get(['id', 'vehicle_id'])->keyBy('vehicle_id');
        if (! ($p && ! $p->deleted_at && $buses && $type)) {
            DB::table('vehicle_maintenances')->where('purchase_id', $id)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
            if ($p && $p->maintenance_id) {
                DB::table('purchases')->where('id', $id)->update(['maintenance_id' => null]);
            }

            return;
        }
        $soles = round((float) $p->GrandTotal * ((int) $p->currency_id === self::USD ? (float) ($p->exchange_rate ?: self::USD_ASSUMED) : 1), 2);
        $n = count($buses);
        $share = floor($soles / $n * 100) / 100;
        $first = null;
        foreach ($buses as $i => $vid) {
            $cost = $i === $n - 1 ? round($soles - $share * ($n - 1), 2) : $share;
            $row = ['vehicle_id' => $vid, 'purchase_id' => $id, 'type' => $type, 'title' => mb_substr($p->concept ?: self::KINDS[$p->expense_kind][1], 0, 190),
                'service_date' => $p->date, 'cost' => $cost, 'vendor' => $p->provider_name, 'performed_by' => 'workshop', 'provider_id' => $p->provider_id,
                'status' => 'completed', 'notes' => 'Factura de proveedor '.$p->Ref.($p->supplier_invoice ? ' ('.$p->supplier_invoice.')' : '').($n > 1 ? " -- 1/$n de S/ ".number_format($soles, 2) : ''),
                'deleted_at' => null, 'updated_at' => now()];
            if ($m = $current->get($vid)) {
                DB::table('vehicle_maintenances')->where('id', $m->id)->update($row);
                $mid = $m->id;
            } else {
                $mid = DB::table('vehicle_maintenances')->insertGetId($row + ['created_by' => $userId, 'created_at' => now()]);
            }
            $first ??= $mid;
        }
        DB::table('vehicle_maintenances')->where('purchase_id', $id)->whereNotIn('vehicle_id', $buses)->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
        DB::table('purchases')->where('id', $id)->update(['maintenance_id' => $first]);
    }

    /**
     * Re-read the buses of the company's invoices from their concepts (user, 2026-12-02: the import left the Bus column empty
     * when several buses were named). Only invoices whose buses were not set by hand: those with none, or with the ones a
     * concept gives. Returns how many changed.
     */
    public static function rebus(int $cid): int
    {
        $changed = 0;
        foreach (DB::table('purchases')->where('company_id', $cid)->whereNotNull('expense_kind')->whereNull('deleted_at')
            ->get(['id', 'concept', 'vehicle_id', 'vehicle_ids', 'expense_kind']) as $p) {
            $found = self::busesOf($cid, (string) $p->concept);
            $now = self::busIds($p);
            if (! $found || $found == $now || count($now) > 1) {
                continue;
            }
            $kind = $p->expense_kind;
            if (! $now && in_array($kind, ['otros'], true)) {
                $kind = self::classify((string) $p->concept, $found[0]);
            }
            DB::table('purchases')->where('id', $p->id)->update(['vehicle_id' => $found[0], 'vehicle_ids' => json_encode($found), 'expense_kind' => $kind, 'updated_at' => now()]);
            self::syncMaintenance((int) $p->id);
            $changed++;
        }

        return $changed;
    }

    /**
     * Pay several invoices at once (user, 2026-12-02: "selección múltiple para que haga el pago"): each one for what is left, same
     * date / method / bank / operation. One transaction. Returns [count, by currency].
     */
    public static function payMany(int $cid, int $userId, array $ids, array $d): array
    {
        return DB::transaction(function () use ($cid, $userId, $ids, $d) {
            $out = ['n' => 0, 'PEN' => 0.0, 'USD' => 0.0];
            foreach (DB::table('purchases')->where('company_id', $cid)->whereIn('id', $ids)->whereNull('deleted_at')->whereNotNull('expense_kind')
                ->where('payment_statut', '!=', 'paid')->lockForUpdate()->get() as $p) {
                $left = round((float) $p->GrandTotal - (float) $p->paid_amount, 2);
                if ($left <= 0) {
                    continue;
                }
                self::pay((int) $p->id, $userId, ['amount' => $left] + $d);
                $out['n']++;
                $out[(int) $p->currency_id === self::USD ? 'USD' : 'PEN'] += $left;
            }

            return $out;
        });
    }

    public static function pay(int $id, int $userId, array $d): int
    {
        return DB::transaction(function () use ($id, $userId, $d) {
            $p = DB::table('purchases')->where('id', $id)->lockForUpdate()->first();
            $left = round((float) $p->GrandTotal - (float) $p->paid_amount, 2);
            $amount = round((float) $d['amount'], 2);
            abort_if($amount <= 0 || $amount > $left + 0.005, 422, __('The payment must be between 0 and what is left to pay.'));
            $n = (int) DB::table('payment_purchases')->max('id') + 1;
            $pid = DB::table('payment_purchases')->insertGetId(['user_id' => $userId, 'date' => $d['date'], 'Ref' => 'INV/PR_'.$n, 'purchase_id' => $id,
                'account_id' => null, 'montant' => $amount, 'change' => 0, 'payment_method_id' => $d['method_id'] ?? null,
                'notes' => trim(($d['bank'] ?? '').' '.($d['reference'] ?? '')) ?: null, 'created_at' => now(), 'updated_at' => now()]);
            self::refreshStatus($id);

            return (int) $pid;
        });
    }

    /**
     * Import her weekly sheet pair (the latest "dd-mmSOL" and "dd-mmDOL", or the ones named): each line with a supplier and
     * an amount becomes an unpaid invoice (or paid when "PAGADO"); a line already imported (same supplier, concept, amount,
     * currency) is never repeated.
     */
    public static function import(int $cid, int $userId, string $path, ?array $sheets = null, ?float $rate = null): array
    {
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $names = $reader->listWorksheetNames($path);
        if (! $sheets) {
            $latest = fn (string $cur) => collect($names)->filter(fn ($n) => preg_match('/^\s*(\d{2})-(\d{2})\s*'.$cur.'\s*$/i', $n))
                ->sortBy(fn ($n) => preg_replace('/^\s*(\d{2})-(\d{2}).*/', '$2$1', $n))->last();
            $sheets = array_values(array_filter([$latest('SOL'), $latest('DOL')]));
        }
        abort_unless($sheets, 422, __('No weekly sheet (dd-mmSOL / dd-mmDOL) was found in the file.'));
        $reader->setLoadSheetsOnly($sheets);
        $book = $reader->load($path);
        $out = ['sheets' => $sheets, 'new' => 0, 'paid' => 0, 'same' => 0, 'skipped' => 0, 'providers_new' => 0, 'by_currency' => ['PEN' => 0, 'USD' => 0]];
        $provBefore = DB::table('providers')->where('company_id', $cid)->count();
        foreach ($sheets as $name) {
            $usd = (bool) preg_match('/DOL/i', $name);
            // Formulas -> their value (her amounts are often =A+B): the value Excel saved, else calculated here.
            $rows = [];
            foreach ($book->getSheetByName($name)->getRowIterator() as $rowIt) {
                $line = [];
                foreach ($rowIt->getCellIterator('A', 'P') as $cell) {
                    $v = $cell->getValue();
                    if (is_string($v) && str_starts_with($v, '=')) {
                        $v = $cell->getOldCalculatedValue();
                        if ($v === null) {
                            try { $v = $cell->getCalculatedValue(); } catch (\Throwable $e) { $v = null; }
                        }
                    }
                    $line[] = $v;
                }
                $rows[] = $line;
            }
            $head = null;
            $col = [];
            $seen = [];
            foreach ($rows as $r) {
                $cells = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r);
                if ($head === null) {
                    $up = array_map(fn ($v) => mb_strtoupper((string) $v), $cells);
                    if (in_array('PROVEEDOR', $up, true)) {
                        $head = $up;
                        foreach ($up as $i => $h) {
                            if ($h === 'PROVEEDOR') $col['prov'] = $i;
                            elseif (str_starts_with($h, 'OBERVACION') || str_starts_with($h, 'OBSERVACION') || $h === 'CONCEPTO') $col['concept'] = $i;
                            elseif ($h === 'PAGAR' || str_starts_with($h, 'DEUDA')) $col['amount'] = $i;
                            elseif ($h === 'PAGADO' || $h === 'PAGADAS') $col['paid'] = $i;
                            elseif ($h === 'POR PAGAR') $col['due_amount'] = $i;
                            elseif ($h === 'FECHA' || $h === 'VENCIMIENTO') $col['date'] = $i;
                            elseif ($h === 'BANCO') $col['bank'] = $i;
                            elseif (str_contains($h, 'CUENTA') && ! isset($col['account'])) $col['account'] = $i;
                        }
                    }
                    continue;
                }
                if (preg_grep('/DETRACCION/i', array_map('strval', $cells))) {
                    break;   // the detracciones / income block at the foot
                }
                $prov = trim((string) ($cells[$col['prov']] ?? ''));
                $concept = trim((string) ($cells[$col['concept'] ?? -1] ?? ''));
                $amount = self::num($cells[$col['amount'] ?? -1] ?? null) ?: self::num($cells[$col['due_amount'] ?? -1] ?? null);
                if ($prov === '' || $amount <= 0) {
                    $out['skipped'] += $prov !== '' ? 1 : 0;
                    continue;
                }
                $paidCell = $cells[$col['paid'] ?? -1] ?? null;
                $isPaid = (is_string($paidCell) && preg_match('/PAGAD/i', $paidCell)) || self::num($paidCell) > 0;
                // The same line twice in one sheet = two invoices (UREA S/ 2,100 twice on 02-12): the occurrence is part of the key.
                $key = $cid.'|'.($usd ? 'USD' : 'PEN').'|'.mb_strtoupper($prov).'|'.mb_strtoupper($concept).'|'.number_format($amount, 2, '.', '');
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                $ref = sha1($key.'|'.$seen[$key]);
                $existing = DB::table('purchases')->where('company_id', $cid)->where('source_ref', $ref)->whereNull('deleted_at')->first(['id', 'payment_statut', 'GrandTotal', 'paid_amount']);
                $due = self::date($cells[$col['date'] ?? -1] ?? null);
                $ruc = preg_match('/RUC:?\s*(\d{11})/', (string) ($cells[$col['account'] ?? -1] ?? ''), $m) ? $m[1] : null;
                if ($existing) {
                    if ($isPaid && $existing->payment_statut !== 'paid') {
                        self::pay((int) $existing->id, $userId, ['amount' => (float) $existing->GrandTotal - (float) $existing->paid_amount, 'date' => $due ?: now()->toDateString(), 'method_id' => 6, 'bank' => 'Hoja semanal']);
                        $out['paid']++;
                    } else {
                        $out['same']++;
                    }
                    continue;
                }
                $buses = self::busesOf($cid, $concept);
                $id = self::save($cid, $userId, [
                    'provider_id' => self::providerId($cid, $prov, $ruc), 'supplier_invoice' => null, 'date' => $due ?: now()->toDateString(), 'due_date' => $due,
                    'currency' => $usd ? 'USD' : 'PEN', 'exchange_rate' => $rate, 'amount' => $amount, 'concept' => $concept,
                    'kind' => self::classify($concept, $buses[0] ?? null), 'vehicle_ids' => $buses, 'notes' => null,
                    'import_note' => trim('Importado de la hoja '.$name.'. '.(($b = $cells[$col['bank'] ?? -1] ?? null) ? 'Banco: '.$b.'. ' : '').(($a = $cells[$col['account'] ?? -1] ?? null) ? 'Cuenta: '.$a : '')),
                    'source_ref' => $ref,
                ]);
                if ($isPaid) {
                    self::pay($id, $userId, ['amount' => $amount, 'date' => $due ?: now()->toDateString(), 'method_id' => 6, 'bank' => 'Hoja semanal']);
                }
                $out['new']++;
                $out['by_currency'][$usd ? 'USD' : 'PEN'] += $amount;
            }
        }
        $out['providers_new'] = DB::table('providers')->where('company_id', $cid)->count() - $provBefore;

        return $out;
    }

    /** One weekly sheet's lines: [prov, concept, amount, usd, paid, due, ruc, bank, account, key] ("key" includes the occurrence). */
    private static function sheetLines(int $cid, $sheet, string $name): array
    {
        $usd = (bool) preg_match('/DOL/i', $name);
        $rows = [];
        foreach ($sheet->getRowIterator() as $rowIt) {
            $line = [];
            foreach ($rowIt->getCellIterator('A', 'P') as $cell) {
                $v = $cell->getValue();
                if (is_string($v) && str_starts_with($v, '=')) {
                    $v = $cell->getOldCalculatedValue();
                    if ($v === null) {
                        try { $v = $cell->getCalculatedValue(); } catch (\Throwable $e) { $v = null; }
                    }
                }
                $line[] = $v;
            }
            $rows[] = $line;
        }
        $head = null;
        $col = [];
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            $cells = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r);
            if ($head === null) {
                $up = array_map(fn ($v) => mb_strtoupper((string) $v), $cells);
                if (in_array('PROVEEDOR', $up, true)) {
                    $head = $up;
                    foreach ($up as $i => $h) {
                        if ($h === 'PROVEEDOR') $col['prov'] = $i;
                        elseif (str_starts_with($h, 'OBERVACION') || str_starts_with($h, 'OBSERVACION') || $h === 'CONCEPTO') $col['concept'] = $i;
                        elseif ($h === 'PAGAR' || str_starts_with($h, 'DEUDA')) $col['amount'] = $i;
                        elseif ($h === 'PAGADO' || $h === 'PAGADAS') $col['paid'] = $i;
                        elseif ($h === 'POR PAGAR') $col['due_amount'] = $i;
                        elseif ($h === 'FECHA' || $h === 'VENCIMIENTO') $col['date'] = $i;
                        elseif ($h === 'BANCO') $col['bank'] = $i;
                        elseif (str_contains($h, 'CUENTA') && ! isset($col['account'])) $col['account'] = $i;
                    }
                }
                continue;
            }
            if (preg_grep('/DETRACCION/i', array_map('strval', $cells))) {
                break;
            }
            $prov = trim((string) ($cells[$col['prov'] ?? -1] ?? ''));
            $concept = trim((string) ($cells[$col['concept'] ?? -1] ?? ''));
            $amount = self::num($cells[$col['amount'] ?? -1] ?? null) ?: self::num($cells[$col['due_amount'] ?? -1] ?? null);
            if ($prov === '' || $amount <= 0) {
                continue;
            }
            $paidCell = $cells[$col['paid'] ?? -1] ?? null;
            $key = $cid.'|'.($usd ? 'USD' : 'PEN').'|'.mb_strtoupper($prov).'|'.mb_strtoupper($concept).'|'.number_format($amount, 2, '.', '');
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $out[] = ['prov' => $prov, 'concept' => $concept, 'amount' => $amount, 'usd' => $usd,
                'paid' => (is_string($paidCell) && preg_match('/PAGAD/i', $paidCell)) || self::num($paidCell) > 0,
                'due' => self::date($cells[$col['date'] ?? -1] ?? null),
                'ruc' => preg_match('/RUC:?\s*(\d{11})/', (string) ($cells[$col['account'] ?? -1] ?? ''), $m) ? $m[1] : null,
                'bank' => $cells[$col['bank'] ?? -1] ?? null, 'account' => $cells[$col['account'] ?? -1] ?? null,
                'ref' => sha1($key.'|'.$seen[$key])];
        }

        return $out;
    }

    /**
     * The WHOLE year of her weekly sheets (user, 2026-12-02: "sí, importar las facturas"): each line becomes ONE invoice,
     * dated the week it first appears; one that stops appearing is PAID on the date of the first sheet without it (it
     * left her list); the ones still on the last sheet stay to pay (or paid when marked PAGADO). Sheets are read in
     * batches (the file has ~100 of them). Repeatable: an invoice already imported (same line) is never repeated.
     */
    public static function importYear(int $cid, int $userId, string $path, int $year = 2026, ?float $rate = null): array
    {
        @set_time_limit(1800);
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $names = collect($reader->listWorksheetNames($path))->filter(fn ($n) => preg_match('/^\s*(\d{2})-(\d{2})\s*(SOL|DOL)\s*$/i', $n))
            ->sortBy(fn ($n) => preg_replace('/^\s*(\d{2})-(\d{2}).*/', '$2$1', $n).(stripos($n, 'DOL') !== false ? 'b' : 'a'))->values();
        $dateOf = fn ($n) => preg_match('/^\s*(\d{2})-(\d{2})/', $n, $m) ? sprintf('%04d-%02d-%02d', $year, $m[2], $m[1]) : null;
        // every line: first and last sheet where it appears, per currency
        $lines = [];
        $sheetsByCur = ['PEN' => [], 'USD' => []];
        foreach ($names->chunk(8) as $chunk) {
            $reader->setLoadSheetsOnly($chunk->values()->all());
            $book = $reader->load($path);
            foreach ($chunk as $name) {
                $cur = stripos($name, 'DOL') !== false ? 'USD' : 'PEN';
                $d = $dateOf($name);
                $sheetsByCur[$cur][] = $d;
                foreach (self::sheetLines($cid, $book->getSheetByName($name), $name) as $l) {
                    if (! isset($lines[$l['ref']])) {
                        $lines[$l['ref']] = $l + ['first' => $d, 'last' => $d, 'sheet' => $name, 'paid_mark' => null];
                    }
                    $lines[$l['ref']]['last'] = $d;
                    if ($l['paid'] && ! $lines[$l['ref']]['paid_mark']) {
                        $lines[$l['ref']]['paid_mark'] = $d;
                    }
                }
            }
            $book->disconnectWorksheets();
            unset($book);
            gc_collect_cycles();
        }
        $lastSheet = ['PEN' => end($sheetsByCur['PEN']) ?: null, 'USD' => end($sheetsByCur['USD']) ?: null];
        $nextSheet = function (string $cur, string $d) use ($sheetsByCur) {
            foreach ($sheetsByCur[$cur] as $s) {
                if ($s > $d) return $s;
            }

            return null;
        };
        $out = ['sheets' => $names->count(), 'lines' => count($lines), 'new' => 0, 'same' => 0, 'paid' => 0, 'open' => 0, 'providers_new' => 0];
        $provBefore = DB::table('providers')->where('company_id', $cid)->count();
        foreach ($lines as $ref => $l) {
            $cur = $l['usd'] ? 'USD' : 'PEN';
            $existing = DB::table('purchases')->where('company_id', $cid)->where('source_ref', $ref)->whereNull('deleted_at')->first(['id', 'payment_statut', 'GrandTotal', 'paid_amount']);
            $id = $existing->id ?? null;
            if (! $id) {
                $buses = self::busesOf($cid, $l['concept']);
                $id = self::save($cid, $userId, [
                    'provider_id' => self::providerId($cid, $l['prov'], $l['ruc']), 'supplier_invoice' => null, 'date' => $l['first'], 'due_date' => $l['due'],
                    'currency' => $cur, 'exchange_rate' => $rate, 'amount' => $l['amount'], 'concept' => $l['concept'],
                    'kind' => self::classify($l['concept'], $buses[0] ?? null), 'vehicle_ids' => $buses, 'notes' => null,
                    'import_note' => trim('Importado de las hojas semanales ('.$l['sheet'].' a '.$l['last'].'). '.($l['bank'] ? 'Banco: '.$l['bank'].'. ' : '').($l['account'] ? 'Cuenta: '.$l['account'] : '')),
                    'source_ref' => $ref,
                ]);
                $out['new']++;
                $existing = (object) ['payment_statut' => 'unpaid', 'GrandTotal' => $l['amount'], 'paid_amount' => 0];
            } else {
                $out['same']++;
            }
            // paid: marked PAGADO, or gone from the list before the last sheet (paid the week it left)
            $gone = $l['last'] !== $lastSheet[$cur];
            $paidOn = $l['paid_mark'] ?: ($gone ? ($nextSheet($cur, $l['last']) ?: $l['last']) : null);
            if ($paidOn && $existing->payment_statut !== 'paid') {
                self::pay((int) $id, $userId, ['amount' => (float) $existing->GrandTotal - (float) $existing->paid_amount, 'date' => $paidOn, 'method_id' => 6,
                    'bank' => 'Hoja semanal', 'reference' => $l['paid_mark'] ? 'marcada PAGADO' : 'salió de la lista']);
                $out['paid']++;
            } elseif (! $paidOn) {
                $out['open']++;
            }
        }
        $out['providers_new'] = DB::table('providers')->where('company_id', $cid)->count() - $provBefore;

        return $out;
    }

    /**
     * Every weekly sheet of the file kept as it is (user, 2026-12-07): the "Programación de pagos" modal shows each sheet like
     * the Excel -- item, bank, account, supplier, concept, PAGAR / PAGADO / POR PAGAR, date, origin, bank -- one tab in soles
     * and one in dollars. A sheet already kept is replaced (the file is the truth). Returns the sheets kept.
     */
    public static function snapshotSheets(int $cid, string $path, ?int $year = null): int
    {
        @set_time_limit(1800);
        $year ??= (int) now()->year;
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $names = collect($reader->listWorksheetNames($path))->filter(fn ($n) => preg_match('/^\s*(\d{2})-(\d{2})\s*(SOL|DOL)\s*$/i', $n))->values();
        $kept = 0;
        foreach ($names->chunk(8) as $chunk) {
            $reader->setLoadSheetsOnly($chunk->values()->all());
            $book = $reader->load($path);
            foreach ($chunk as $name) {
                preg_match('/^\s*(\d{2})-(\d{2})/', $name, $m);
                $date = sprintf('%04d-%02d-%02d', $year, $m[2], $m[1]);
                $usd = (bool) preg_match('/DOL/i', $name);
                $rows = self::sheetRows($cid, $book->getSheetByName($name), $usd);
                $refs = DB::table('purchases')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('source_ref', array_column($rows, 'ref') ?: ['-'])->pluck('id', 'source_ref');
                $now = now();
                DB::transaction(function () use ($cid, $date, $usd, $name, $rows, $refs, $now) {
                    DB::table('transport_payable_sheet_lines')->where('company_id', $cid)->where('sheet_date', $date)->where('currency', $usd ? 'USD' : 'PEN')->delete();
                    foreach (array_chunk($rows, 200) as $part) {
                        DB::table('transport_payable_sheet_lines')->insert(array_map(fn ($r) => array_diff_key($r, ['ref' => 1]) + [
                            'company_id' => $cid, 'sheet_date' => $date, 'currency' => $usd ? 'USD' : 'PEN', 'sheet_name' => mb_substr(trim($name), 0, 20),
                            'purchase_id' => $refs[$r['ref']] ?? null, 'created_at' => $now, 'updated_at' => $now,
                        ], $part));
                    }
                });
                $kept++;
            }
            $book->disconnectWorksheets();
            unset($book);
            gc_collect_cycles();
        }

        return $kept;
    }

    /** A weekly sheet's lines as columns of the snapshot table (+ 'ref', the invoice's source_ref, as sheetLines builds it). */
    private static function sheetRows(int $cid, $sheet, bool $usd): array
    {
        $head = null;
        $col = [];
        $seen = [];
        $out = [];
        $n = 0;
        foreach ($sheet->getRowIterator() as $rowIt) {
            $cells = [];
            foreach ($rowIt->getCellIterator('A', 'P') as $cell) {
                $v = $cell->getValue();
                if (is_string($v) && str_starts_with($v, '=')) {
                    $v = $cell->getOldCalculatedValue();
                    if ($v === null) {
                        try { $v = $cell->getCalculatedValue(); } catch (\Throwable $e) { $v = null; }
                    }
                }
                $cells[] = is_string($v) ? trim($v) : $v;
            }
            if ($head === null) {
                $up = array_map(fn ($v) => mb_strtoupper((string) $v), $cells);
                if (in_array('PROVEEDOR', $up, true)) {
                    $head = $up;
                    foreach ($up as $i => $h) {
                        if ($h === 'ITEM') $col['item'] = $i;
                        elseif ($h === 'TIPO DE BANCO') $col['bank_type'] = $i;
                        elseif (str_contains($h, 'CUENTA') && ! str_starts_with($h, 'ORIGEN') && ! isset($col['account'])) $col['account'] = $i;
                        elseif ($h === 'PROVEEDOR') $col['provider'] = $i;
                        elseif (str_starts_with($h, 'OBERVACION') || str_starts_with($h, 'OBSERVACION') || $h === 'CONCEPTO') $col['concept'] = $i;
                        elseif ($h === 'PAGAR' || str_starts_with($h, 'DEUDA')) $col['to_pay'] = $i;
                        elseif ($h === 'PAGADO' || $h === 'PAGADAS') $col['paid'] = $i;
                        elseif ($h === 'POR PAGAR') $col['owed'] = $i;
                        elseif ($h === 'FECHA' || $h === 'VENCIMIENTO') $col['due'] = $i;
                        elseif (str_starts_with($h, 'ORIGEN')) $col['origin'] = $i;
                        elseif ($h === 'BANCO') $col['bank'] = $i;
                    }
                }
                continue;
            }
            if (preg_grep('/DETRACCION/i', array_map('strval', $cells))) {
                break;
            }
            $get = fn ($k) => isset($col[$k]) ? ($cells[$col[$k]] ?? null) : null;
            $prov = trim((string) $get('provider'));
            $toPay = self::num($get('to_pay'));
            $owed = self::num($get('owed'));
            if ($prov === '' || ($toPay <= 0 && $owed <= 0)) {
                continue;
            }
            $concept = trim((string) $get('concept'));
            $paidCell = $get('paid');
            $amount = $toPay ?: $owed;
            $key = $cid.'|'.($usd ? 'USD' : 'PEN').'|'.mb_strtoupper($prov).'|'.mb_strtoupper($concept).'|'.number_format($amount, 2, '.', '');
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $str = fn ($k, $len) => ($v = $get($k)) === null || $v === '' ? null : mb_substr(trim((string) $v), 0, $len);
            $out[] = [
                'line' => ++$n, 'item' => $str('item', 20), 'bank_type' => $str('bank_type', 60), 'account' => $str('account', 120),
                'provider' => mb_substr($prov, 0, 190), 'concept' => mb_substr($concept, 0, 500),
                'to_pay' => $toPay ?: null, 'paid' => is_numeric($paidCell) ? (float) $paidCell : null,
                'paid_text' => is_string($paidCell) && $paidCell !== '' ? mb_substr($paidCell, 0, 40) : null,
                'owed' => $owed ?: null, 'due_date' => self::date($get('due')), 'origin' => $str('origin', 60), 'bank' => $str('bank', 60),
                'ref' => sha1($key.'|'.$seen[$key]),
            ];
        }

        return $out;
    }

    private static function num($v): float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.,\-]/', '', (string) $v);
        if ($s === '' || $s === '-') {
            return 0.0;
        }

        return (float) str_replace(',', '', $s);
    }

    /** Her dates: an Excel serial, or "7-Dec" (no year: the nearest one to today). */
    private static function date($v): ?string
    {
        if (is_numeric($v) && $v > 20000) {
            return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($v)->format('Y-m-d');
        }
        $s = trim((string) $v);
        if ($s === '' || ! preg_match('/^(\d{1,2})[-\/ ]([A-Za-z]{3})/', $s, $m)) {
            return null;
        }
        $mon = ['JAN' => 1, 'ENE' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'ABR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'AGO' => 8, 'SEP' => 9, 'SET' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12, 'DIC' => 12][strtoupper($m[2])] ?? null;
        if (! $mon) {
            return null;
        }
        $best = null;
        foreach ([now()->year - 1, now()->year, now()->year + 1] as $y) {
            if (! checkdate($mon, (int) $m[1], $y)) continue;
            $d = \Carbon\Carbon::create($y, $mon, (int) $m[1]);
            if (! $best || abs($d->diffInDays(now(), false)) < abs($best->diffInDays(now(), false))) $best = $d;
        }

        return $best?->toDateString();
    }
}
