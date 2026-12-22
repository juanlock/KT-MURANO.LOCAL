<template>
  <!-- Was each route worth it? (2026-11-04): income minus costs by route and, opening a route,
       by trip. A trip still to leave is "pending", not a loss, and stays out of the totals. -->
  <div ref="root">
  <a-card v-if="data.enabled" class="pp" :bordered="false" :body-style="{ padding: '8px' }">
    <a-spin :spinning="loading">
      <TransportStrip :items="tiles" :toggle="false" />
      <div class="pp-grid">
      <div class="pp-main">
      <!-- The standard money table (the user, 2026-11-27; lib/moneyColumns.js): Ingresos (Pasajes, Encomiendas, Excesos, Total),
           Egresos (Combustible, Peajes, Personal, Depreciación, Otros, Total), Ganancia. A route is one line; a click opens its
           departures below, one line each, same columns. No side scroll. -->
      <!-- By direction, like Producción (user, 2026-12-04): Lima → Chiclayo, Chiclayo → Lima, then the Total of both; the board's
           direction button (lib/boardDirection) leaves only the picked one. Each section's band has its direction's colour. -->
      <div class="pp-secs" :style="tableScroll ? { maxHeight: tableScroll.y + 40 + 'px' } : null">
      <div v-for="sec in sections" :key="sec.key" class="pp-sec">
      <div class="pp-sec-h" :class="'side-' + sec.key">{{ sec.title }}
        <span>{{ sec.t.trips_run }} {{ es ? 'salidas' : 'departures' }} · {{ es ? 'ingresos' : 'income' }} {{ money(sec.t.income) }} · {{ es ? 'ganancia' : 'profit' }} {{ money(sec.t.profit) }}</span></div>
      <div v-if="!sec.rows.length" class="pp-none">{{ es ? 'Sin salidas en este sentido.' : 'No departures this way.' }}</div>
      <div v-else class="pp-wrap">
        <table class="pp-std">
          <!-- Fixed widths (user, 2026-12-04: a table NEVER gets a horizontal bar): the route column a fixed share, the
               figures share the rest, a long text is cut with "…" and its full value on hover. -->
          <colgroup><col class="cg-first"><col v-for="n in INCOME_COLS.length + EXPENSE_COLS.length + 4" :key="n"><col class="cg-dot"></colgroup>
          <thead>
            <tr>
              <th rowspan="2" class="pp-first">{{ es ? 'Ruta / salida · bus' : 'Route / departure · bus' }}</th>
              <th rowspan="2" class="r">{{ es ? 'Pasajes' : 'Tickets' }}<br><small>{{ es ? 'ocup.' : 'occ.' }}</small></th>
              <th :colspan="INCOME_COLS.length + 1" class="c pp-gi">{{ es ? 'Ingresos' : 'Income' }}</th>
              <th :colspan="EXPENSE_COLS.length + 1" class="c pp-ge">{{ es ? 'Egresos' : 'Expenses' }}</th>
              <!-- Over the profit AND the result-dot column: one green cell, no white gap after it (user, 2026-12-04). -->
              <th rowspan="2" colspan="2" class="c pp-gp">{{ es ? 'Ganancia' : 'Profit' }}</th>
            </tr>
            <tr>
              <th v-for="c in INCOME_COLS" :key="c.key" class="r pp-gi pp-sub" :title="es ? c.es : c.en">{{ es ? (c.short || c.es) : c.en }}</th>
              <th class="r pp-gi pp-sub">Total</th>
              <th v-for="c in EXPENSE_COLS" :key="c.key" class="r pp-ge pp-sub">
                <a-tooltip v-if="noDataCol(c)" :title="noDataHelp(c.key === 'other' ? 'other' : c.key === 'staff' ? 'payroll' : c.key, es)"><span class="pp-dot">{{ es ? (c.short || c.es) : c.en }}</span></a-tooltip>
                <a-tooltip v-else-if="c.key === 'fuel'" :title="fuelLegend()"><span class="pp-dot">{{ es ? (c.short || c.es) : c.en }}</span></a-tooltip>
                <template v-else>{{ es ? (c.short || c.es) : c.en }}</template>
              </th>
              <th class="r pp-ge pp-sub">Total</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="r in sec.rows" :key="r.route_id">
              <tr class="pp-route" @click="toggle(r.route_id)">
                <td class="pp-first" :title="r.route"><span class="pp-tg">{{ open[r.route_id] ? '−' : '+' }}</span> <b>{{ r.route }}</b>
                  <span class="pp-muted"> · <span class="pos">{{ r.gain_trips }}</span>/<span class="neg">{{ r.loss_trips }}</span><template v-if="r.trips_pending"> · {{ r.trips_pending }} {{ es ? 'por salir' : 'to leave' }}</template></span></td>
                <td class="r">{{ r.sold.toLocaleString() }} <span class="pp-muted">{{ r.occupancy != null ? r.occupancy + ' %' : '' }}</span></td>
                <td v-for="c in INCOME_COLS" :key="c.key" class="r">{{ whole(incomeOf(r.m.income, c.key)) }}</td>
                <td class="r pp-tot">{{ whole(r.m.income.total) }}</td>
                <td v-for="c in EXPENSE_COLS" :key="c.key" class="r" :class="c.key === 'fuel' ? fuelKmSumCls(r.fuel_validated, expenseOf(r.m.costs, c)) : ''"
                  :title="c.key === 'fuel' ? fuelKmSumTip(r.fuel_validated, expenseOf(r.m.costs, c)) : ''">{{ whole(expenseOf(r.m.costs, c)) }}</td>
                <td class="r pp-tot">{{ whole(r.costs) }}</td>
                <td class="r"><b :class="r.profit >= 0 ? 'pos' : 'neg'">{{ r.trips_run ? whole(r.profit) : '—' }}</b></td>
                <td></td>
              </tr>
              <template v-if="open[r.route_id]">
                <tr v-for="t in r.trips" :key="t.id" class="pp-trip">
                  <td class="pp-first ell">{{ fmt(t.departure_at) }} <span class="pp-muted">· {{ String(t.vehicle || '').replace(/^Bus\s+/i, '') }}</span></td>
                  <td class="r" :title="t.break_even_seats != null ? (es ? `Se paga con ${t.break_even_seats} pasajes` : `Covered at ${t.break_even_seats} tickets`) : ''">{{ t.sold }} <span class="pp-muted">{{ t.occupancy != null ? t.occupancy + ' %' : '' }}</span></td>
                  <td v-for="c in INCOME_COLS" :key="c.key" class="r">{{ whole(incomeOf(t.income, c.key)) }}</td>
                  <td class="r pp-tot">{{ whole(t.income.total) }}</td>
                  <td v-for="c in EXPENSE_COLS" :key="c.key" class="r" :class="[c.key === 'fuel' ? fuelCls(t.fuel_src) : '', { 'pp-muted': c.key === 'tolls' && t.estimated.includes('tolls') }]"
                    :title="c.key === 'fuel' ? fuelTip(t.fuel_src) : ''">{{ whole(expenseOf(t.costs, c)) }}</td>
                  <td class="r pp-tot">{{ whole(t.costs.total) }}</td>
                  <td class="r"><b :class="t.result === 'pending' ? '' : (t.profit >= 0 ? 'pos' : 'neg')">{{ t.result === 'pending' ? '—' : whole(t.profit) }}</b></td>
                  <td class="c"><a-tooltip :title="es ? RESULT[t.result].es : RESULT[t.result].en"><i class="pp-res" :class="t.result" /></a-tooltip></td>
                </tr>
              </template>
            </template>
          </tbody>
          <tfoot v-if="sec.rows.length > 1">
            <tr>
              <td class="pp-first"><b>{{ es ? 'Total' : 'Total' }} {{ sec.title }}</b></td>
              <td class="r">{{ (sec.t.tickets || 0).toLocaleString() }} <span class="pp-muted">{{ sec.t.occupancy != null ? sec.t.occupancy + ' %' : '' }}</span></td>
              <td v-for="c in INCOME_COLS" :key="c.key" class="r">{{ whole(sec.t[c.key + '_income']) }}</td>
              <td class="r pp-tot">{{ whole(sec.t.income) }}</td>
              <td v-for="c in EXPENSE_COLS" :key="c.key" class="r">{{ whole(expenseOf(sec.t, c)) }}</td>
              <td class="r pp-tot">{{ whole(sec.t.costs) }}</td>
              <td class="r"><b :class="sec.t.profit >= 0 ? 'pos' : 'neg'">{{ whole(sec.t.profit) }}</b></td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
      </div>
      <!-- Both directions together: one line per direction, the days with no trip (agencies / payroll that belong to no
           direction), and the board's total -- the same figures as the cards. -->
      <div v-if="bothSec" class="pp-sec">
        <div class="pp-sec-h side-both">{{ es ? 'Total Lima + Chiclayo' : 'Total Lima + Chiclayo' }}
          <span>{{ totals.trips_run || 0 }} {{ es ? 'salidas' : 'departures' }} · {{ es ? 'ingresos' : 'income' }} {{ money(totals.income) }} · {{ es ? 'ganancia' : 'profit' }} {{ money(totals.profit) }}</span></div>
        <div class="pp-wrap">
          <table class="pp-std">
            <colgroup><col class="cg-first"><col v-for="n in INCOME_COLS.length + EXPENSE_COLS.length + 4" :key="n"><col class="cg-dot"></colgroup>
            <thead>
              <tr>
                <th class="pp-first">{{ es ? 'Sentido' : 'Direction' }}</th>
                <th class="r">{{ es ? 'Pasajes' : 'Tickets' }}</th>
                <th v-for="c in INCOME_COLS" :key="c.key" class="r pp-gi">{{ es ? (c.short || c.es) : c.en }}</th>
                <th class="r pp-gi">{{ es ? 'Ingresos' : 'Income' }}</th>
                <th v-for="c in EXPENSE_COLS" :key="c.key" class="r pp-ge">{{ es ? (c.short || c.es) : c.en }}</th>
                <th class="r pp-ge">{{ es ? 'Egresos' : 'Expenses' }}</th>
                <th colspan="2" class="c pp-gp">{{ es ? 'Ganancia' : 'Profit' }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="b in bothSec.lines" :key="b.key">
                <td class="pp-first"><i v-if="b.side" class="pp-sw" :class="'side-' + b.side" /> {{ b.title }}</td>
                <td class="r">{{ b.t.tickets != null ? b.t.tickets.toLocaleString() : '' }} <span class="pp-muted">{{ b.t.occupancy != null ? b.t.occupancy + ' %' : '' }}</span></td>
                <td v-for="c in INCOME_COLS" :key="c.key" class="r">{{ whole(b.t[c.key + '_income']) }}</td>
                <td class="r pp-tot">{{ whole(b.t.income) }}</td>
                <td v-for="c in EXPENSE_COLS" :key="c.key" class="r">{{ whole(expenseOf(b.t, c)) }}</td>
                <td class="r pp-tot">{{ whole(b.t.costs) }}</td>
                <td class="r"><b :class="b.t.profit >= 0 ? 'pos' : 'neg'">{{ whole(b.t.profit) }}</b></td>
                <td></td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <td class="pp-first"><b>Total</b></td>
                <td class="r">{{ (totals.tickets || 0).toLocaleString() }} <span class="pp-muted">{{ totals.occupancy != null ? totals.occupancy + ' %' : '' }}</span></td>
                <td v-for="c in INCOME_COLS" :key="c.key" class="r">{{ whole(totals[c.key + '_income']) }}</td>
                <td class="r pp-tot">{{ whole(totals.income) }}</td>
                <td v-for="c in EXPENSE_COLS" :key="c.key" class="r">{{ whole(expenseOf(totals, c)) }}</td>
                <td class="r pp-tot">{{ whole(totals.costs) }}</td>
                <td class="r"><b :class="totals.profit >= 0 ? 'pos' : 'neg'">{{ whole(totals.profit) }}</b></td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
      </div>
      <FuelLegend toggle />

      </div>
      <!-- The period at a glance, Power BI style (2026-11-23): how the income turns into profit (waterfall), where each route
           stands (bubbles: occupancy x profit, size = tickets) and what each stretch brings in (treemap). One at a time. -->
      <div v-if="totals.income" class="pp-side" :style="sideHeight ? { height: sideHeight + 'px' } : null">
        <!-- Real tabs (the user, 2026-11-27: "Cascada / Rutas no se ve como un tab") and charts read at a glance. -->
        <a-tabs v-model:active-key="view" size="small" class="pp-tabs">
          <a-tab-pane v-for="o in viewOptions" :key="o.value" :tab="o.label" />
        </a-tabs>
        <div class="pp-hint">{{ view === 'waterfall'
          ? (es ? 'De lo que entra, cuánto se va en cada egreso y cuánto queda (el % es sobre los ingresos).' : 'Of what comes in, how much each cost takes and what is left (% of income).')
          : view === 'bubbles' ? (es ? 'Cada ruta: lo que ingresó, lo que gastó y lo que ganó.' : 'Each route: income, costs and profit.') : '' }}</div>
        <!-- Plain bars (2026-11-27): readable in a narrow column. -->
        <div v-if="view === 'waterfall'" class="pp-bars">
          <div v-for="b in flowBars" :key="b.label" class="pp-bar-row pp-live" @click="openFlow(b)">
            <div class="pp-bar-l"><span>{{ b.label }}</span><b :class="b.cls">{{ b.sign }}{{ short(b.value) }}</b> <small>{{ b.pct }} %</small></div>
            <div class="pp-bar-t"><i :style="{ width: Math.min(100, b.pct) + '%', background: b.color }" /></div>
          </div>
        </div>
        <div v-else-if="view === 'bubbles'" class="pp-bars">
          <div v-for="r in routeBars" :key="r.route" class="pp-rb pp-live" @click="openRoute(r.route)">
            <div class="pp-rb-h" :class="routeSide(r.route)">{{ r.route }}</div>
            <div v-for="b in r.bars" :key="b.label" class="pp-bar-row">
              <div class="pp-bar-l"><span>{{ b.label }}</span><b :class="b.cls">{{ short(b.value) }}</b></div>
              <div class="pp-bar-t"><i :style="{ width: b.w + '%', background: b.color }" /></div>
            </div>
          </div>
        </div>
        <apexchart v-else-if="data.legs?.length" :key="`l${chartH}`" class="pp-tm" type="treemap" :height="chartH" :options="legsMap.options" :series="legsMap.series" />
      </div>
      </div>
    </a-spin>
  </a-card>
  <!-- Live board (user, 2026-12-03): every bar, route, stretch and card opens its detail here, always a modal. -->
  <a-modal v-model:open="lv.open" :title="lv.title" :footer="null" width="min(900px, 96vw)">
    <div v-if="lv.note" class="lv-note">{{ lv.note }}</div>
    <!-- A text answer (user, 2026-12-04: "Faltan datos" is a text, not a table): one paragraph per point. -->
    <div v-if="lv.text" class="lv-text">
      <p v-for="(l, n) in lv.text" :key="n"><b>{{ l.head }}</b> {{ l.body }}</p>
    </div>
    <div v-else class="lv-scroll"><table class="lv-t">
      <thead><tr><th v-for="(h, i) in lv.cols" :key="i" :class="{ r: i > 0 }">{{ h }}</th></tr></thead>
      <tbody><tr v-for="(row, n) in lv.rows" :key="n" :class="{ 'pp-live': !!lv.onRow }" @click="lv.onRow && lv.onRow(n)">
        <td v-for="(v, i) in row" :key="i" :class="{ r: i > 0 }" :title="String(v ?? '')">{{ v }}</td></tr></tbody>
      <tfoot v-if="lv.foot"><tr><td v-for="(v, i) in lv.foot" :key="i" :class="{ r: i > 0 }"><b>{{ v }}</b></td></tr></tfoot>
    </table></div>
  </a-modal>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import http from '../lib/http';
import { fuelMode, fuelParam } from '../lib/fuelMode';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';
import { useFitHeight, useTransportCharts } from '../lib/transportCharts';
import { METRIC_PALETTE as P } from '../lib/metricColors';
import { boardDir, showSide } from '../lib/boardDirection';
import TransportStrip from './TransportStrip.vue';
import FuelLegend from './FuelLegend.vue';
import { INCOME_COLS, EXPENSE_COLS, incomeOf, expenseOf, sumMoney } from '../lib/moneyColumns';
import { noDataHelp } from '../lib/transportNoData';
import { fuelCls, fuelKmSumCls, fuelTip, fuelKmSumTip, fuelLegend } from '../lib/fuelSource';

// The dashboard's own date filter (2026-11-04): [from, to], null = its "All" before it has dates.
const props = defineProps({ range: { type: Array, default: null } });
const root = ref(null);
// Turismo palette (theme.css / lib/metricColors, user's convention 2026-12-04): income green, expenses red, profit primary,
// a loss red. The treemap's stretches take the rest of the list (never the two direction colours).
// Toned down (user, 2026-12-04): income soft blue, expenses the palette's soft red, profit green (like its header).
const BLUE = P.softblue, ORANGE = P.danger, GOOD = P.green, BAD = P.danger, GRAY = P.softblue;
const POWERBI = [P.primary, P.softblue, P.info, P.teal, P.purple, P.cyan, P.violet];
// A route's direction owns its colour: Lima → Chiclayo / Chiclayo → Lima (section header of each route).
const routeSide = name => (/^\s*lima/i.test(name || '') ? 'side-lima' : /^\s*(chiclayo|cix)/i.test(name || '') ? 'side-chiclayo' : '');
const { fit, measure } = useFitHeight(root);
// One screen: what doesn't fit (a route opened to its trips) scrolls inside the table.
const sideHeight = computed(() => (fit.value ? fit.value - 16 - 58 : null));
const tableScroll = computed(() => (fit.value ? { y: fit.value - 16 - 58 - 40 } : undefined));

const { money } = useFormat();
const es = computed(() => useUiStore().locale === 'es');
const RESULT = {
  gain: { color: 'green', en: 'Profit', es: 'Ganancia' },
  loss: { color: 'red', en: 'Loss', es: 'Pérdida' },
  pending: { color: 'blue', en: 'To leave', es: 'Por salir' },
};
const fmt = d => (d ? dayjs(d).format('DD/MM HH:mm') : '');

const loading = ref(false);
const data = ref({ enabled: false, routes: [], totals: {}, missing: {} });
// The board's direction (lib/boardDirection, the tab bar's button): 'all' = the server's totals (days with no trip included);
// one direction = the totals of its routes, so the cards and the side charts follow the button.
const totals = computed(() => (boardDir.value === 'all' ? (data.value.totals || {}) : (sideTotals.value[boardDir.value] || {})));
const sideOf = name => (/^\s*lima/i.test(name || '') ? 'lima' : 'chiclayo');
const SIDE_TITLE = { lima: 'Lima → Chiclayo', chiclayo: 'Chiclayo → Lima' };
// A set of routes added up in the shape of the server's totals.
function totalsOf(rows) {
  const all = rows.flatMap(r => r.trips || []);
  const run = all.filter(t => t.result !== 'pending');
  const m = sumMoney(run);
  const sum = f => run.reduce((n, t) => n + Number(f(t) || 0), 0);
  const seat = sum(t => t.seat_km);
  const c = k => Number(m.costs[k] || 0);
  return {
    income: m.income.total, tickets_income: m.income.tickets, parcels_income: m.income.parcels, excess_income: m.income.excess,
    costs: c('total'), staff: c('staff'), payroll: c('payroll'), fuel: c('fuel'), maintenance: c('maintenance'), depreciation: c('depreciation'),
    tolls: c('tolls'), agency: c('agency'), meals: c('meals'), fuel_validated: sum(t => (t.fuel_src === 'per_km' ? t.costs?.fuel : 0)),
    profit: sum(t => t.profit), trips_run: run.length, trips_pending: all.length - run.length,
    gain_trips: run.filter(t => t.result === 'gain').length, loss_trips: run.filter(t => t.result === 'loss').length,
    occupancy: seat ? Math.round((sum(t => t.pax_km) / seat) * 100) : null, tickets: sum(t => t.sold), vip: sum(t => t.vip),
  };
}
const bySide = computed(() => {
  const by = { lima: [], chiclayo: [] };
  routeRows.value.forEach(r => by[sideOf(r.route)].push(r));
  return by;
});
const sideTotals = computed(() => ({ lima: totalsOf(bySide.value.lima), chiclayo: totalsOf(bySide.value.chiclayo) }));
const sections = computed(() => ['lima', 'chiclayo'].filter(showSide)
  .map(k => ({ key: k, title: SIDE_TITLE[k], rows: bySide.value[k], t: sideTotals.value[k] })));
// "Total Lima + Chiclayo" (only with both directions): a line per direction, the days with no trip, the board's total.
const bothSec = computed(() => {
  if (boardDir.value !== 'all' || !routeRows.value.length) return null;
  const t = data.value.totals || {};
  const lines = ['lima', 'chiclayo'].map(k => ({ key: k, side: k, title: SIDE_TITLE[k], t: sideTotals.value[k] }));
  const agency = Number(t.agency_idle || 0), payroll = Number(t.payroll_idle || 0);
  if (agency + payroll > 0) {
    lines.push({ key: 'idle', title: es.value ? 'Días sin viaje (agencias, planilla)' : 'Days with no trip (agencies, payroll)',
      t: { tickets: null, occupancy: null, income: 0, costs: agency + payroll, agency, payroll, profit: -(agency + payroll) } });
  }
  return { lines };
});

watch(fuelMode, () => load());
async function load() {
  loading.value = true;
  try {
    const res = await http.get('transport/profit', { from: props.range?.[0], to: props.range?.[1], ...fuelParam() });
    data.value = { routes: [], totals: {}, missing: {}, ...res };
  } catch (e) {
    data.value = { enabled: false, routes: [], totals: {}, missing: {} };
  } finally {
    loading.value = false;
    nextTick(measure);
  }
}
onMounted(load);

const missingLines = computed(() => {
  const m = data.value.missing || {};
  const line = (list, en, sp) => (list?.length ? `${es.value ? sp : en}: ${list.join(', ')}` : null);
  return [
    line(m.seats, 'Buses without seats (Fleet › Vehicles)', 'Buses sin asientos (Flota › Vehículos)'),
    line(m.depreciation, 'Buses without price or useful life: no depreciation counted', 'Buses sin precio o vida útil: no se cuenta depreciación'),
    line(m.fuel, 'Buses without fuel records: no fuel counted', 'Buses sin registros de combustible: no se cuenta combustible'),
    line(m.tolls, 'Routes without tolls: none counted', 'Rutas sin peajes: no se cuentan'),
    line(m.distance, 'Routes without distance', 'Rutas sin distancia'),
  ].filter(Boolean);
});

const tiles = computed(() => {
  const t = totals.value;
  const out = [
    { onClick: () => openFlow(flowBars.value[flowBars.value.length - 1]), label: es.value ? 'Ganancia' : 'Profit', value: money(t.profit), level: t.profit < 0 ? 'bad' : 'ok', help: `${t.trips_run || 0} ${es.value ? 'viajes realizados' : 'trips run'}${t.trips_pending ? ` · ${t.trips_pending} ${es.value ? 'por salir' : 'to leave'}` : ''}` },
    { onClick: () => openFlow(flowBars.value[0]), label: es.value ? 'Ingresos' : 'Income', value: money(t.income), help: `${es.value ? 'Pasajes' : 'Tickets'} ${money(t.tickets_income)} · ${es.value ? 'Encomiendas' : 'Parcels'} ${money(t.parcels_income)}` },
    { onClick: () => show(es.value ? 'Egresos por rubro (S/)' : 'Expenses by kind (S/)', [es.value ? 'Rubro' : 'Kind', 'S/', es.value ? '% de los ingresos' : '% of income'], flowBars.value.filter(b => b.col).map(b => [b.label.replace(/^−\s*/, ''), whole(b.value), b.pct + ' %']), { onRow: n => openFlow(flowBars.value.filter(b => b.col)[n]), note: es.value ? 'Clic en un rubro para verlo por ruta.' : 'Click a kind to see it by route.' }), label: es.value ? 'Egresos' : 'Expenses', value: money(t.costs), help: `${es.value ? 'Por viaje' : 'Per trip'} ${money(t.staff)} · ${es.value ? 'Planilla' : 'Payroll'} ${money(t.payroll)} · ${es.value ? 'Combustible' : 'Fuel'} ${money(t.fuel)} (${fuelKmSumTip(t.fuel_validated, t.fuel)}) · ${es.value ? 'Mant.' : 'Maint.'} ${money(t.maintenance)} · Deprec. ${money(t.depreciation)} · ${es.value ? 'Peajes' : 'Tolls'} ${money(t.tolls)} · ${es.value ? 'Agencias' : 'Agencies'} ${money(t.agency)} · ${es.value ? 'Snack y bebida' : 'Snack and drink'} ${money(t.meals)}` },
    { onClick: () => openTrips('loss'), label: es.value ? 'Viajes +/-' : 'Trips +/-', value: `${t.gain_trips || 0} / ${t.loss_trips || 0}`, help: es.value ? 'Con ganancia / con pérdida.' : 'With profit / with loss.' },
    { onClick: () => show(es.value ? 'Ocupación por ruta' : 'Occupancy by route', [es.value ? 'Ruta' : 'Route', es.value ? 'Salidas' : 'Departures', es.value ? 'Pasajes' : 'Tickets', es.value ? 'Ocupación' : 'Occupancy'], ranRoutes().map(r => [r.route, r.trips_run, r.sold, r.occupancy != null ? r.occupancy + ' %' : '—']), { onRow: n => openRoute(ranRoutes()[n].route) }), label: es.value ? 'Ocupación' : 'Occupancy', value: t.occupancy != null ? `${t.occupancy} %` : '—', help: `${t.tickets || 0} ${es.value ? 'boletos' : 'tickets'} · ${t.vip || 0} VIP` },
  ];
  if (missingLines.value.length) {
    out.push({ onClick: showMissing, label: es.value ? 'Faltan datos' : 'Data missing', value: missingLines.value.length, level: 'warn', warn: true, help: missingLines.value.join(' · ') });
  }
  return out;
});

// ---- the side charts (2026-11-23)
const { base, short } = useTransportCharts();
const ui = useUiStore();
const view = ref('waterfall');
const viewOptions = computed(() => [
  { value: 'waterfall', label: es.value ? 'Resultado' : 'Result' },
  { value: 'bubbles', label: es.value ? 'Por ruta' : 'By route' },
  // Stretches are counted over both directions: only with the two of them.
  ...(data.value.legs?.length && boardDir.value === 'all' ? [{ value: 'legs', label: es.value ? 'Tramos' : 'Stretches' }] : []),
]);
watch(boardDir, v => { if (v !== 'all' && view.value === 'legs') view.value = 'waterfall'; });
const chartH = computed(() => (sideHeight.value ? Math.max(220, Math.min(380, sideHeight.value - 80)) : 300));
const COST_KINDS = [['staff', 'Pay per trip', 'Pago por viaje'], ['payroll', 'Payroll', 'Planilla'], ['fuel', 'Fuel', 'Combustible'],
  ['maintenance', 'Maintenance', 'Mantenimiento'], ['depreciation', 'Depreciation', 'Depreciación'], ['tolls', 'Tolls', 'Peajes'],
  ['agency', 'Agencies', 'Agencias'], ['meals', 'Snack and drink', 'Snack y bebida']];
// "From income to profit" (2026-11-27, the user: the waterfall was hard to read): one horizontal bar per line -- income,
// each cost with data, profit -- the amount and its share of the income at the end of the bar.
const waterfall = computed(() => {
  const t = totals.value;
  const inc = Number(t.income || 0);
  const rows = [{ x: es.value ? 'Ingresos' : 'Income', y: Math.round(inc), fillColor: BLUE }];
  COST_KINDS.forEach(([k, en, sp]) => {
    const c = Number(t[k] || 0);
    if (c > 0) rows.push({ x: `− ${es.value ? sp : en}`, y: Math.round(c), fillColor: ORANGE });
  });
  const p = Math.round(t.profit || 0);
  rows.push({ x: `= ${es.value ? 'Ganancia' : 'Profit'}`, y: Math.abs(p), fillColor: p >= 0 ? GOOD : BAD, neg: p < 0 });
  const o = base('bar');
  return {
    series: [{ name: 'S/', data: rows }],
    options: { ...o, colors: rows.map(r => r.fillColor), plotOptions: { bar: { horizontal: true, barHeight: '62%', borderRadius: 3, distributed: true, dataLabels: { position: 'top' } } },
      xaxis: { labels: { formatter: v => short(v), style: { fontSize: '10px' } } },
      yaxis: { labels: { style: { fontSize: '10.5px', fontWeight: 600 }, maxWidth: 82 } },
      grid: { ...(o.grid || {}), padding: { right: 70 } },
      dataLabels: { enabled: true, offsetX: 60, textAnchor: 'end', style: { fontSize: '11px', fontWeight: 600, colors: [ui.dark ? '#f0efec' : '#252423'] },
        formatter: (v, op) => { const r = rows[op.dataPointIndex]; return `${r.neg ? '−' : ''}${short(v)}${inc ? ` · ${Math.round((v / inc) * 100)} %` : ''}`; } },
      tooltip: { ...o.tooltip, custom: ({ dataPointIndex }) => { const d = rows[dataPointIndex]; return `<div style="padding:6px 8px"><b>${d.x}</b><br>${d.neg ? '−' : ''}${money(d.y)}${inc ? ` (${Math.round((d.y / inc) * 100)} % ${es.value ? 'de los ingresos' : 'of income'})` : ''}</div>`; } },
      legend: { show: false } },
  };
});
// Routes: each route's income, costs and profit side by side.
const bubbles = computed(() => {
  const rows = (data.value.routes || []).filter(r => r.trips_run);
  const o = base('bar');
  return {
    series: [
      { name: es.value ? 'Ingresos' : 'Income', data: rows.map(r => Math.round(r.income || 0)) },
      { name: es.value ? 'Egresos' : 'Expenses', data: rows.map(r => Math.round(r.costs || 0)) },
      { name: es.value ? 'Ganancia' : 'Profit', data: rows.map(r => Math.round(r.profit || 0)) },
    ],
    options: { ...o, colors: [BLUE, ORANGE, GOOD], plotOptions: { bar: { horizontal: true, barHeight: '70%', borderRadius: 2 } },
      xaxis: { categories: rows.map(r => r.route), labels: { formatter: v => short(v), style: { fontSize: '10px' } } },
      yaxis: { labels: { style: { fontSize: '11px', fontWeight: 600 }, maxWidth: 130 } },
      dataLabels: { enabled: true, formatter: v => short(v), style: { fontSize: '10px' } },
      tooltip: { ...o.tooltip, y: { formatter: v => money(v) } },
      legend: { show: true, position: 'top', fontSize: '11px' } },
  };
});
// The side bars (2026-11-27): from income to profit, each line its share of the income; and each route.
const flowBars = computed(() => {
  const t = totals.value;
  const inc = Number(t.income || 0);
  const pct = v => (inc ? Math.round((v / inc) * 100) : 0);
  const out = [{ key: 'income', label: es.value ? 'Ingresos' : 'Income', value: inc, pct: 100, color: BLUE, sign: '' }];
  EXPENSE_COLS.forEach(c => {
    const v = expenseOf(t, c);
    if (v > 0) out.push({ col: c, label: `− ${es.value ? c.es : c.en}`, value: v, pct: pct(v), color: ORANGE, sign: '' });
  });
  const p = Number(t.profit || 0);
  out.push({ key: 'profit', label: `= ${es.value ? 'Ganancia' : 'Profit'}`, value: Math.abs(p), pct: pct(Math.abs(p)), color: p >= 0 ? GOOD : BAD, sign: p < 0 ? '−' : '', cls: p >= 0 ? 'pos' : 'neg' });
  return out;
});
const routeBars = computed(() => {
  const rows = (data.value.routes || []).filter(r => r.trips_run && showSide(sideOf(r.route)));
  const max = Math.max(1, ...rows.map(r => Number(r.income || 0)));
  return rows.map(r => ({ route: r.route, bars: [
    { label: es.value ? 'Ingresos' : 'Income', value: r.income, w: (r.income / max) * 100, color: BLUE },
    { label: es.value ? 'Egresos' : 'Expenses', value: r.costs, w: (r.costs / max) * 100, color: ORANGE },
    { label: es.value ? 'Ganancia' : 'Profit', value: r.profit, w: (Math.abs(r.profit) / max) * 100, color: r.profit >= 0 ? GOOD : BAD, cls: r.profit >= 0 ? 'pos' : 'neg' },
  ] }));
});// The standard money table (2026-11-27).
const open = ref({});
const toggle = id => { open.value = { ...open.value, [id]: !open.value[id] }; };
const routeRows = computed(() => (data.value.routes || []).map(r => {
  const run = (r.trips || []).filter(t => t.result !== 'pending');
  return { ...r, m: sumMoney(run), sold: run.reduce((n, t) => n + Number(t.sold || 0), 0) };
}));
// A cost column empty on every route = no data for it yet: its helper says what is missing.
const noDataCol = c => c.key !== 'fuel' && c.key !== 'tolls' && !routeRows.value.some(r => expenseOf(r.m.costs, c) > 0);// The trips' small costs together (2026-11-27): payroll, crew, maintenance, depreciation, agency, meals.
const OTHER_KEYS = ['staff', 'payroll', 'maintenance', 'depreciation', 'agency', 'meals'];
const otherOf = t => OTHER_KEYS.reduce((n, k) => n + Number(t.costs?.[k] || 0), 0);
const otherHelp = computed(() => (es.value ? 'Planilla, pago por viaje, mantenimiento, depreciación, agencia y refrigerios. Hoy sin datos: se muestran en 0.' : 'Payroll, crew pay, maintenance, depreciation, agency and meals. No data yet: shown as 0.'));
const whole = v => Math.round(Number(v || 0)).toLocaleString('es-PE');
// ---- Live board (user, 2026-12-03): every part opens its detail in a modal.
const lv = ref({ open: false, title: '', note: '', cols: [], rows: [], foot: null, onRow: null });
const show = (title, cols, rows, extra = {}) => { lv.value = { open: true, title, note: '', foot: null, onRow: null, text: null, cols, rows, ...extra }; };
// "Faltan datos" as text: each line "What is missing: A, B" -> the label in bold and the list after it.
const showMissing = () => show(es.value ? 'Faltan datos' : 'Data missing', [], [], {
  note: es.value ? 'Mientras falten, esos costos no se cuentan y la ganancia sale más alta de lo real.' : 'While they are missing those costs are not counted and the profit shows higher than it is.',
  text: missingLines.value.map(l => { const i = l.indexOf(': '); return i < 0 ? { head: l, body: '' } : { head: l.slice(0, i + 1), body: l.slice(i + 2) }; }),
});
const ranRoutes = () => routeRows.value.filter(r => r.trips_run && showSide(sideOf(r.route)));
// A line of "Resultado" (income, a cost, profit): its amount route by route.
function openFlow(b) {
  const val = r => (b.key === 'income' ? r.m.income.total : b.key === 'profit' ? r.profit : expenseOf(r.m.costs, b.col));
  const rs = ranRoutes();
  const tot = rs.reduce((n, r) => n + Number(val(r) || 0), 0);
  show(`${b.label.replace(/^[−=]\s*/, '')} ${es.value ? 'por ruta' : 'by route'} (S/)`,
    [es.value ? 'Ruta' : 'Route', es.value ? 'Salidas' : 'Departures', 'S/', '%'],
    rs.map(r => [r.route, r.trips_run, whole(val(r)), tot ? `${Math.round((val(r) / tot) * 100)} %` : '—']),
    { foot: ['Total', rs.reduce((n, r) => n + r.trips_run, 0), whole(tot), ''], note: es.value ? 'Clic en una ruta para ver sus salidas.' : 'Click a route to see its departures.',
      onRow: n => openRoute(rs[n].route) });
}
// A route: its departures, one line each.
function openRoute(name) {
  const r = routeRows.value.find(x => x.route === name);
  if (!r) return;
  const ts = (r.trips || []).filter(t => t.result !== 'pending');
  show(`${name} — ${es.value ? 'salidas' : 'departures'} (S/)`,
    [es.value ? 'Salida · bus' : 'Departure · bus', es.value ? 'Pasajes' : 'Tickets', es.value ? 'Ingresos' : 'Income', es.value ? 'Egresos' : 'Expenses', es.value ? 'Ganancia' : 'Profit'],
    ts.map(t => [`${fmt(t.departure_at)} · ${String(t.vehicle || '').replace(/^Bus\s+/i, '')}`, `${t.sold}${t.occupancy != null ? ` (${t.occupancy} %)` : ''}`, whole(t.income.total), whole(t.costs.total), whole(t.profit)]),
    { foot: ['Total', r.sold, whole(r.m.income.total), whole(r.costs), whole(r.profit)] });
}
// Stretches, or every stretch from a card.
function openLegs(only = null) {
  const legs = (data.value.legs || []).filter(l => !only || l.leg === only);
  const tot = (data.value.legs || []).reduce((n, l) => n + Number(l.income || 0), 0) || 1;
  show(`${es.value ? 'Tramos' : 'Stretches'} (S/)`, [es.value ? 'Tramo' : 'Stretch', es.value ? 'Pasajes' : 'Tickets', 'S/', '%', es.value ? 'Por pasaje' : 'Per ticket'],
    legs.map(l => [l.leg, l.tickets, whole(l.income), `${Math.round((l.income / tot) * 100)} %`, l.tickets ? whole(l.income / l.tickets) : '—']));
}
// Trips with profit / with loss.
function openTrips(kind) {
  const rows = [];
  routeRows.value.forEach(r => (r.trips || []).filter(t => !kind || t.result === kind).forEach(t => rows.push([r.route, `${fmt(t.departure_at)} · ${String(t.vehicle || '').replace(/^Bus\s+/i, '')}`, `${t.sold}${t.occupancy != null ? ` (${t.occupancy} %)` : ''}`, whole(t.income.total), whole(t.costs.total), t.result === 'pending' ? '—' : whole(t.profit)])));
  show(kind === 'loss' ? (es.value ? 'Salidas con pérdida (S/)' : 'Departures at a loss (S/)') : kind === 'gain' ? (es.value ? 'Salidas con ganancia (S/)' : 'Departures with profit (S/)') : (es.value ? 'Salidas (S/)' : 'Departures (S/)'),
    [es.value ? 'Ruta' : 'Route', es.value ? 'Salida · bus' : 'Departure · bus', es.value ? 'Pasajes' : 'Tickets', es.value ? 'Ingresos' : 'Income', es.value ? 'Egresos' : 'Expenses', es.value ? 'Ganancia' : 'Profit'], rows);
}
// Stretches: a treemap of what each one brings in.
const legsMap = computed(() => {
  const legs = data.value.legs || [];
  const total = legs.reduce((s, l) => s + (l.income || 0), 0) || 1;
  const o = base('treemap');
  return {
    series: [{ data: legs.map(l => ({ x: l.leg, y: Math.round(l.income || 0) })) }],
    options: { ...o, chart: { ...o.chart, events: { dataPointSelection: (e, ctx, cfg) => { const l = legs[cfg.dataPointIndex]; if (l) openLegs(l.leg); } } },
      states: { active: { filter: { type: 'none' } } }, legend: { show: false }, colors: legs.map((_, i) => (i < POWERBI.length ? POWERBI[i] : GRAY)),
      plotOptions: { treemap: { distributed: true, enableShades: false, borderRadius: 3 } }, stroke: { width: 2, colors: ['#ffffff'] },
      // 14 px or nothing (convention 2026-12-03): a small box keeps its data in the tooltip.
      dataLabels: { enabled: true, style: { fontSize: '15px', fontWeight: 700 }, formatter: (text, op) => {
        const pct = (op.value / total) * 100;
        return pct < 14 ? [`${Math.round(pct)} %`, `S/ ${short(op.value)}`] : [text, `${Math.round(pct)} %`, `S/ ${short(op.value)}`];
      } },
      tooltip: { ...o.tooltip, y: { formatter: v => `S/ ${whole(v)} (${Math.round((v / total) * 100)} %) · ${es.value ? 'clic para el detalle' : 'click for the detail'}` } } },
  };
});

const columns = computed(() => [
  { title: es.value ? 'Ruta' : 'Route', key: 'route' },
  { title: es.value ? 'Viajes +/-' : 'Trips +/-', key: 'trips' },
  { title: es.value ? 'Ocupación' : 'Occupancy', key: 'occupancy', align: 'right' },
  { title: es.value ? 'Ingresos' : 'Income', key: 'income', align: 'right' },
  { title: es.value ? 'Gastos' : 'Costs', key: 'costs', align: 'right' },
  { title: es.value ? 'Ganancia' : 'Profit', key: 'profit', align: 'right' },
]);
const tripColumns = computed(() => [
  { title: es.value ? 'Salida' : 'Departure', key: 'departure' },
  { title: es.value ? 'Boletos' : 'Tickets', key: 'seats' },
  { title: es.value ? 'Ingresos' : 'Income', key: 'income', align: 'right' },
  { title: es.value ? 'Pago por viaje' : 'Pay per trip', key: 'staff', align: 'right' },
  { title: es.value ? 'Planilla' : 'Payroll', key: 'payroll', align: 'right' },
  { title: es.value ? 'Combustible' : 'Fuel', key: 'fuel', align: 'right' },
  { title: es.value ? 'Mantenimiento' : 'Maintenance', key: 'maintenance', align: 'right' },
  { title: es.value ? 'Depreciación' : 'Depreciation', key: 'depreciation', align: 'right' },
  { title: es.value ? 'Peajes' : 'Tolls', key: 'tolls', align: 'right' },
  { title: es.value ? 'Agencia' : 'Agency', key: 'agency', align: 'right' },
  { title: es.value ? 'Snack y bebida' : 'Snack and drink', key: 'meals', align: 'right' },
  { title: es.value ? 'Ganancia' : 'Profit', key: 'profit', align: 'right' },
  { title: '', key: 'result' },
]);
</script>

<style scoped>
.pp { margin-bottom: 0; }
.pp-grid { display: grid; gap: 8px; grid-template-columns: 1fr; }
.pp-main, .pp-side { min-width: 0; }
.pp-main :deep(.ant-table-thead > tr > th) { padding: 3px 6px !important; white-space: nowrap; font-size: 11.5px; }
.pp-main :deep(.ant-table-tbody > tr > td) { padding: 2px 6px !important; font-size: 12px; }
.pp-side { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; padding: 6px 8px; overflow: hidden; }
.pp-seg { margin-bottom: 4px; }
.pp-sub-title { font-weight: 600; font-size: 13px; margin-bottom: 2px; }
.pp-legs { font-size: 11.5px; }
.pp-leg { display: flex; align-items: baseline; gap: 6px; border-top: 1px solid rgba(128, 128, 128, 0.15); padding: 2px 0; }
.pp-leg-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pp-muted { font-size: 11.5px; opacity: 0.68; font-weight: 400; }
/* Figures: the palette's green / red darkened for text, readable and not loud. */
.pos { color: color-mix(in srgb, var(--kt-success) 55%, #000); }
.neg { color: color-mix(in srgb, var(--kt-danger) 70%, #000); }
.pp-tabs :deep(.ant-tabs-nav) { margin-bottom: 2px; }
.pp-tabs :deep(.ant-tabs-tab) { padding: 4px 2px; font-size: 12.5px; }
.pp-hint { font-size: 12.5px; color: #8a94a6; margin-bottom: 2px; }
.pp-trips { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 11.5px; font-variant-numeric: tabular-nums; }
.pp-trips th { font-weight: 600; color: #605e5c; padding: 3px 5px; border-bottom: 1px solid #e1e4e8; white-space: nowrap; text-align: left; }
.pp-trips td { padding: 2px 5px; border-bottom: 1px solid #f0f1f3; white-space: nowrap; }
.pp-trips .r { text-align: right; }
.pp-trips .c { text-align: center; }
.pp-trips .ell { overflow: hidden; text-overflow: ellipsis; }
.pp-est { color: var(--kt-danger); font-style: italic; }
.pp-nowrap { white-space: nowrap; }
.pp-main :deep(.ant-table-tbody > tr > td) { white-space: nowrap; }
.pp-dot { cursor: help; border-bottom: 1px dotted #98a2b3; }
.pp-res { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #98a2b3; }
.pp-res.gain { background: var(--kt-success); }
.pp-res.loss { background: var(--kt-danger); }
.pp-res.pending { background: var(--kt-neutral); }
@media (min-width: 900px) {
  .pp-grid { grid-template-columns: minmax(0, 3.6fr) minmax(0, 1fr); }
}
.pp-secs { overflow: auto; display: flex; flex-direction: column; gap: 8px; }
.pp-sec { border: 1px solid #e1e4e8; border-radius: 8px; overflow: hidden; flex-shrink: 0; }
/* A section's band: SOLID, white text, its direction's colour (palette, theme.css); the Total band is primary. */
.pp-sec-h { padding: 6px 12px; font-weight: 700; font-size: 15.5px; color: var(--kt-on-color); background: var(--kt-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pp-sec-h span { font-weight: 500; opacity: 0.95; font-size: 14px; margin-left: 10px; }
.pp-sec-h.side-both { background: color-mix(in srgb, var(--kt-primary) 14%, #fff); color: #2b2a5e; }
.pp-res.gain { background: color-mix(in srgb, var(--kt-success) 75%, #000); }
.pp-sec-h.side-lima, .pp-sw.side-lima { background: var(--kt-lima); }
.pp-sec-h.side-chiclayo, .pp-sw.side-chiclayo { background: var(--kt-chiclayo); }
.pp-sw { display: inline-block; width: 9px; height: 9px; border-radius: 2px; vertical-align: middle; }
.pp-none { padding: 8px 10px; color: #8a94a6; font-size: 12px; }
.pp-wrap { overflow: hidden; }
.pp-secs { overflow-x: hidden; }
/* Never a horizontal bar: fixed layout, the cells cut with "…". */
.pp-std { table-layout: fixed; }
.pp-std .cg-first { width: 19%; }
.pp-std .cg-dot { width: 18px; }
.pp-std th, .pp-std td { overflow: hidden; text-overflow: ellipsis; }
.lv-text p { margin: 0 0 8px; font-size: 14px; line-height: 1.5; }
.lv-scroll { overflow-x: hidden; }
.lv-t { table-layout: fixed; }
.lv-t th, .lv-t td { overflow: hidden; text-overflow: ellipsis; }
.pp-std tfoot td { background: #f3f4f6; font-weight: 600; border-top: 1px solid #e1e4e8; border-bottom: none; }
.pp-std { width: 100%; border-collapse: collapse; font-size: 12px; font-variant-numeric: tabular-nums; color: #252423; }
/* Headers never smaller than the figures (12px; user, 2026-12-04). */
.pp-std th { position: sticky; top: 0; background: #fff; font-weight: 700; font-size: 13px; padding: 4px 4px; white-space: nowrap; border-bottom: 1px solid #e1e4e8; z-index: 1; }
.pp-std thead tr:nth-child(2) th { top: 28px; font-weight: 600; font-size: 12.5px; }
/* Header (user's palette, 2026-12-04): the top row is a SOLID band with white text -- Ingresos green, Egresos red,
   Ganancia and the rest primary; the second row (the columns of each group) stays plain. */
/* Toned down (user, 2026-12-04: "no demasiado colores vivos"): the header is a light SOLID tint of the palette colour
   (mixed with white, not transparent) with dark text; only the section bands carry the full colour. */
/* "Ruta / salida · bus", "Pasajes": plain white (user, 2026-12-04: a tint behind them dimmed the text); only the money groups get one. */
.pp-std thead tr:first-child th { background: #fff; color: #252423; }
/* Ingresos soft blue, Egresos red, Ganancia GREEN (user, 2026-12-04: not the Total band's colour). */
.pp-std thead tr:first-child th.pp-gi { background: color-mix(in srgb, var(--kt-primary-soft) 28%, #fff); color: #1d4e9e; }
.pp-std thead tr:first-child th.pp-ge { background: color-mix(in srgb, var(--kt-danger) 16%, #fff); color: #8a2a2e; }
.pp-std thead tr:first-child th.pp-gp { background: color-mix(in srgb, var(--kt-success) 14%, #fff); color: #1f5f1f; }
.pp-std th small { font-weight: 400; font-size: 12px; color: #667085; }
.pp-std thead tr:nth-child(2) th { background: #fff; color: #252423; border-bottom: 2px solid #e1e4e8; }
.pp-std td { padding: 3px 4px; border-bottom: 1px solid #f0f1f3; white-space: nowrap; }
.pp-std .r { text-align: right; }
.pp-std .c { text-align: center; }
.pp-std .pp-first { text-align: left; max-width: 200px; overflow: hidden; text-overflow: ellipsis; }
.pp-std .pp-tot { font-weight: 600; }
.pp-route { cursor: pointer; background: #fafbfc; }
.pp-route:hover td { background: #f0f5fc; }
.pp-tg { display: inline-block; width: 14px; text-align: center; color: var(--kt-primary); font-weight: 700; }
.pp-trip td.pp-first { padding-left: 22px; }
.pp-live { cursor: pointer; border-radius: 4px; }
.pp-live:hover { background: #eef4fb; }
.pp-tm :deep(.apexcharts-treemap-rect) { cursor: pointer; }
.lv-note { color: #667085; margin-bottom: 6px; }
.lv-scroll { max-height: 60vh; overflow-y: auto; overflow-x: hidden; }
.lv-t { width: 100%; border-collapse: collapse; font-size: 14px; font-variant-numeric: tabular-nums; }
.lv-t th { background: color-mix(in srgb, var(--kt-primary) 12%, #fff); color: #2b2a5e; text-align: left; padding: 4px 8px; position: sticky; top: 0; white-space: nowrap; }
.lv-t td { padding: 3px 8px; border-bottom: 1px solid #eef1f5; white-space: nowrap; }
.lv-t .r { text-align: right; }
.pp-bars { display: flex; flex-direction: column; gap: 8px; padding: 4px 2px; }
.pp-bar-l { display: flex; align-items: baseline; gap: 6px; font-size: 14px; }
.pp-bar-l span { flex: 1; color: #475467; font-weight: 600; }
.pp-bar-l b { font-variant-numeric: tabular-nums; }
.pp-bar-l small { color: #8a94a6; min-width: 34px; text-align: right; }
.pp-bar-t { height: 8px; background: #eef1f5; border-radius: 4px; overflow: hidden; margin-top: 2px; }
.pp-bar-t i { display: block; height: 100%; border-radius: 4px; }
.pp-rb { border-top: 1px solid #eef1f5; padding-top: 6px; }
.pp-rb:first-child { border-top: none; padding-top: 0; }
/* Each route's title: a solid band in its direction's colour (Lima → Chiclayo / Chiclayo → Lima), primary otherwise. */
.pp-rb-h { font-size: 13.5px; font-weight: 700; color: var(--kt-primary); margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pp-rb-h.side-lima { color: color-mix(in srgb, var(--kt-lima) 70%, #000); }
.pp-rb-h.side-chiclayo { color: var(--kt-chiclayo); }
</style>
