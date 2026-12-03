<template>
  <!-- "Gastos" (user's request, 2026-11-11): what the business spends, by kind, in the dashboard's period, one screen.
       App\Services\TransportExpenses: the trips' costs (same as Profit by route) and the services paid (Accounting -> Expenses). -->
  <div ref="root">
    <a-card v-if="data.enabled" class="te" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <a-empty v-if="!data.total" :description="tr('No expenses on these dates.', 'No hay gastos en estas fechas.')" />
        <template v-else>
          <TransportStrip :items="tiles" :toggle="false" />
          <div class="te-grid">
            <TransportChartBlock :chart="donutChart" class="te-donut" />
            <TransportChartBlock :chart="trendChart" class="te-trend" />
            <div class="te-box te-table">
              <div class="te-title">{{ tr('By kind', 'Por rubro') }}</div>
              <div class="te-wrap" :style="{ maxHeight: `${tall}px` }">
                <table>
                  <thead>
                    <tr><th>{{ tr('Kind', 'Rubro') }}</th><th class="num">S/</th><th class="num">%</th><th class="num" :title="tr('Against the same number of days just before', 'Frente a los mismos días justo antes')">{{ tr('vs prev.', 'vs ant.') }}</th></tr>
                  </thead>
                  <tbody>
                    <!-- A click opens where the amount comes from (2026-12-01). -->
                    <tr v-for="k in data.kinds" :key="k.key" class="te-click" @click="openDetail(k.key, k.name)">
                      <td><i class="te-dot" :style="{ background: colorOf(k.key) }" /><span class="te-link">{{ k.name }}</span><span v-if="k.group === 'services'" class="te-tag">{{ tr('service', 'servicio') }}</span><span v-else-if="k.group === 'invoices'" class="te-tag">{{ tr('invoice', 'factura') }}</span></td>
                      <td class="num" :class="k.key === 'fuel' ? fuelSumCls(k.validated, k.amount) : ''" :title="k.key === 'fuel' ? fuelSumTip(k.validated, k.amount) : ''">{{ whole(k.amount) }}</td>
                      <td class="num">{{ k.share }}</td>
                      <td class="num" :class="k.change > 0 ? 'up' : k.change < 0 ? 'down' : ''">{{ k.change === null ? '—' : (k.change > 0 ? '+' : '') + k.change + ' %' }}</td>
                    </tr>
                    <!-- Kinds without real data yet (2026-11-27): listed with 0 and what is missing. -->
                    <tr v-for="k in missingKinds" :key="'no-' + k.key" class="te-nodata te-click" @click="openDetail(k.key, k.name)">
                      <td><i class="te-dot" style="background: #d0d5dd" /><span class="te-link">{{ k.name }}</span>
                        <a-tooltip :title="noDataHelp(k.key, isEs)"><InfoCircleOutlined class="te-ni" /></a-tooltip></td>
                      <td class="num">0</td><td class="num">0</td><td class="num">—</td>
                    </tr>
                  </tbody>
                </table>
                <FuelLegend v-if="data.kinds.some(k => k.key === 'fuel')" />
              </div>
            </div>
          </div>
        </template>
      </a-spin>
    </a-card>
    <!-- Where a kind's amount comes from (user, 2026-12-01). -->
    <a-modal v-model:open="det.open" :title="det.title" :footer="null" width="1000px">
      <a-spin :spinning="det.loading">
        <div v-if="det.data" class="td">
          <div class="td-total">{{ tr('Total of the period', 'Total del período') }}: <b>S/ {{ whole(det.data.total) }}</b> <span class="mut">{{ det.data.from }} – {{ det.data.to }}</span></div>
          <!-- Tolls: the rows recorded by place, and the departures with the route's fixed toll. -->
          <template v-if="det.kind === 'tolls'">
            <div class="td-h">{{ tr('Where each toll comes from', 'De dónde sale cada peaje') }}</div>
            <table class="td-t"><thead><tr><th>{{ tr('Place / source', 'Lugar / origen') }}</th><th class="num">{{ tr('Tolls', 'Peajes') }}</th><th class="num">S/</th></tr></thead>
              <tbody>
                <tr v-for="p in det.data.places" :key="p.name"><td>{{ p.name }}</td><td class="num">{{ p.n }}</td><td class="num">{{ whole(p.amount) }}</td></tr>
                <tr v-if="det.data.estimated?.departures"><td>{{ tr("The route's fixed toll (estimate: nothing recorded)", 'Peaje fijo de la ruta (estimado: no hay registro)') }}</td><td class="num">{{ det.data.estimated.departures }}</td><td class="num">{{ whole(det.data.estimated.amount) }}</td></tr>
              </tbody></table>
            <div v-if="det.data.route_tolls?.length" class="mut td-n">{{ tr('Fixed toll per route', 'Peaje fijo por ruta') }}: {{ det.data.route_tolls.map(r => `${r.route} S/ ${r.toll_cost}`).join(' · ') }}</div>
          </template>
          <!-- Payroll: the staff loaded; salary 0 until it is typed. -->
          <template v-if="det.kind === 'payroll'">
            <div class="td-h">{{ tr('Staff loaded', 'Personal cargado') }} ({{ det.data.staff?.length || 0 }})</div>
            <div class="td-scroll"><table class="td-t"><thead><tr><th>{{ tr('Name', 'Nombre') }}</th><th>{{ tr('Position', 'Cargo') }}</th><th>{{ tr('Type', 'Tipo') }}</th><th class="num">{{ tr('Salary', 'Sueldo') }}</th></tr></thead>
              <tbody><tr v-for="s in det.data.staff" :key="s.id"><td>{{ s.name }}</td><td>{{ s.position || '—' }}</td><td>{{ s.staff_type || '—' }}</td><td class="num" :class="{ neg: !Number(s.basic_salary) }">{{ whole(s.basic_salary || 0) }}</td></tr></tbody></table></div>
            <div class="td-warn">{{ tr('No salaries loaded: the payroll counts 0. Type them in HR → Employees (or send the November payroll).', 'Sin sueldos cargados: la planilla cuenta 0. Escríbalos en RRHH → Empleados (o envíe la planilla de noviembre).') }}</div>
          </template>
          <!-- Depreciation / maintenance: each bus's value and its cost per km. -->
          <template v-if="det.kind === 'depreciation' || det.kind === 'maintenance'">
            <div class="td-h">{{ tr('Buses', 'Buses') }}</div>
            <!-- The depreciation itself (user, 2026-12-01: "ahí debiste poner ya el monto de depreciación"): the period's, per km
                 (what the boards subtract), and the yearly one / book value by the purchase date. -->
            <div class="td-scroll"><table class="td-t"><thead><tr><th>Bus</th><th>{{ tr('Bought', 'Compra') }}</th><th class="num">{{ tr('Value', 'Valor') }} S/</th><th class="num">{{ tr('Value today', 'Valor hoy') }} S/</th>
                <th class="num">{{ tr('Per year', 'Por año') }} S/</th><th class="num">S/ / km</th><th class="num">{{ tr('Km in period', 'Km del período') }}</th><th class="num">{{ tr('Depreciation in period', 'Depreciación del período') }} S/</th><th></th></tr></thead>
              <tbody><tr v-for="b in det.data.buses" :key="b.id"><td>{{ b.name }} <span class="mut">{{ b.model || '' }}</span></td>
                <td>{{ b.purchase_date || '—' }}<span v-if="b.age != null" class="mut"> ({{ b.age }} {{ tr('yrs', 'años') }})</span></td>
                <td class="num">{{ b.purchase_price == null ? '—' : whole(b.purchase_price) }}</td><td class="num">{{ b.book_value == null ? '—' : whole(b.book_value) }}</td>
                <td class="num">{{ b.yearly == null ? '—' : whole(b.yearly) }}</td><td class="num">{{ b.per_km ?? '—' }}</td><td class="num">{{ whole(b.km_period || 0) }}</td>
                <td class="num"><b>{{ whole(b.dep_period || 0) }}</b></td>
                <!-- A board only shows (user, 2026-12-01): values are corrected in Flota -> Valor y depreciación de buses. -->
                <td><span v-if="b.estimated" class="td-est">{{ tr('estimate', 'estimado') }}</span></td></tr></tbody>
              <tfoot><tr><td colspan="7"><b>Total</b></td><td class="num"><b>{{ whole(det.data.buses.reduce((n, b) => n + Number(b.dep_period || 0), 0)) }}</b></td><td /></tr></tfoot></table></div>
          </template>
          <div class="td-two">
            <div><div class="td-h">{{ tr('By route', 'Por ruta') }}</div>
              <table class="td-t"><thead><tr><th>{{ tr('Route', 'Ruta') }}</th><th class="num">{{ tr('Departures', 'Salidas') }}</th><th class="num">km</th><th class="num">{{ tr('Per departure', 'Por salida') }}</th><th class="num">S/</th></tr></thead>
                <tbody><tr v-for="r in det.data.by_route" :key="r.name"><td>{{ r.name }}</td><td class="num">{{ r.departures }}</td><td class="num">{{ whole(r.km) }}</td><td class="num">{{ whole(r.per_departure) }}</td><td class="num"><b>{{ whole(r.amount) }}</b></td></tr></tbody></table></div>
            <div><div class="td-h">{{ tr('By bus', 'Por bus') }}</div>
              <div class="td-scroll"><table class="td-t"><thead><tr><th>Bus</th><th class="num">{{ tr('Departures', 'Salidas') }}</th><th class="num">km</th><th class="num">{{ tr('Per departure', 'Por salida') }}</th><th class="num">S/</th></tr></thead>
                <tbody><tr v-for="r in det.data.by_bus" :key="r.name"><td>{{ r.name }}</td><td class="num">{{ r.departures }}</td><td class="num">{{ whole(r.km) }}</td><td class="num">{{ whole(r.per_departure) }}</td><td class="num"><b>{{ whole(r.amount) }}</b></td></tr></tbody></table></div></div>
          </div>
        </div>
      </a-spin>
    </a-modal>
  </div>
</template>

<script setup>
import { InfoCircleOutlined } from '@ant-design/icons-vue';
import { noDataHelp, COST_KINDS_ALWAYS } from '../lib/transportNoData';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import { useRouter } from 'vue-router';
import http from '../lib/http';
import { useFitHeight, useTransportCharts } from '../lib/transportCharts';
import { useFormat } from '../composables/useFormat';
import TransportChartBlock from './TransportChartBlock.vue';
import TransportStrip from './TransportStrip.vue';
import FuelLegend from './FuelLegend.vue';
import { fuelSumCls, fuelSumTip } from '../lib/fuelSource';

// The dashboard's own date filter: [from, to], null = this month.
const props = defineProps({ range: { type: Array, default: null } });
const router = useRouter();

const { money, tr, short, small, base } = useTransportCharts();
const { dayMonth } = useFormat();
// Whole soles in the table: the cents only widen it.
const whole = v => Math.round(v).toLocaleString('es-PE');
const root = ref(null);
const { fit, measure } = useFitHeight(root);
const tall = computed(() => (fit.value ? fit.value - 16 - 58 - 36 : 300));

const loading = ref(false);
const data = ref({ enabled: false });
async function load() {
  loading.value = true;
  try {
    data.value = await http.get('transport/expenses', { from: props.range?.[0], to: props.range?.[1] });
  } catch (e) {
    data.value = { enabled: false };
  } finally {
    loading.value = false;
    nextTick(measure);
  }
}
onMounted(load);
watch(() => props.range, load);
// The detail of a kind (2026-12-01).
const det = ref({ open: false, loading: false, kind: '', title: '', data: null });
async function openDetail(kind, name) {
  // A supplier-invoice kind (2026-12-02) opens its invoices in Factura, same period.
  if (String(kind).startsWith('inv:')) {
    router.push({ path: '/transport/payables', query: { kind: kind.slice(4), from: props.range?.[0], to: props.range?.[1] } });
    return;
  }
  det.value = { open: true, loading: true, kind, title: `${tr('Where it comes from', 'De dónde sale')}: ${name}`, data: null };
  try { det.value.data = await http.get('transport/expenses/detail', { kind, from: props.range?.[0], to: props.range?.[1] }); } catch (e) { det.value.data = null; } finally { det.value.loading = false; }
}

// One colour per kind, the same in the ring, the trend and the table.
// Turismo's cost kinds with no real data yet (2026-11-27): always listed, with 0 and the helper.
const KIND_NAMES = { payroll: ['Payroll', 'Planilla'], depreciation: ['Depreciation', 'Depreciación'], maintenance: ['Maintenance', 'Mantenimiento'], agency: ['Agencies (daily cost)', 'Agencias (costo diario)'] };
const isEs = computed(() => tr('en', 'es') === 'es');
const missingKinds = computed(() => (data.value.kinds ? COST_KINDS_ALWAYS.filter(k => !(data.value.kinds || []).some(x => x.key === k && Number(x.amount) > 0))
  .map(k => ({ key: k, name: tr(...KIND_NAMES[k]) })) : []));// Power BI's palette (2026-11-23); past 8 kinds the rest fold into "Otros" (gray), never a made-up hue.
const PALETTE = ['#118DFF', '#3A4FC4', '#E66C37', '#8E2C9E', '#E044A7', '#744EC2', '#B08F00', '#D64550'];
// Never a repeated hue: past the 8th kind, gray (it is in "Otros" on the chart anyway).
const colorOf = (key) => { const i = Math.max(0, (data.value.kinds || []).findIndex(k => k.key === key)); return i < PALETTE.length ? PALETTE[i] : '#9aa0a6'; };

const tiles = computed(() => {
  const d = data.value;
  // Only against a comparable period (with 'All' the days before hold almost nothing).
  const change = d.previous >= d.total * 0.2 ? Math.round((d.total - d.previous) / d.previous * 100) : null;
  const top = (d.kinds || [])[0];
  return [
    { label: tr('Expenses', 'Gastos'), value: money(d.total), note: change === null ? '' : `${change > 0 ? '+' : ''}${change} % ${tr('vs before', 'vs anterior')}`,
      help: tr('The trips run (crew, payroll, fuel, maintenance, depreciation, tolls, agencies, meals) , the services paid in Accounting -> Expenses and the supplier invoices not counted yet (premises, services, insurance...; fuel and bus repairs are already in the trips). Compared with the same number of days just before.', 'Los viajes realizados (tripulación, planilla, combustible, mantenimiento, depreciación, peajes, agencias, refrigerios), los servicios pagados en Contabilidad -> Gastos y las facturas de proveedores que no estaban contadas (locales, servicios, seguros...; el combustible y las reparaciones de buses ya están en los viajes). Comparado con los mismos días justo antes.') },
    { label: tr('Of the income', 'De los ingresos'), value: d.of_income === null ? '—' : `${d.of_income} %`, note: money(d.income) },
    { label: tr('Per trip', 'Por viaje'), value: d.per_trip === null ? '—' : money(d.per_trip), note: `${d.trips} ${tr('trips', 'viajes')}` },
    { label: tr('Largest', 'Mayor rubro'), value: top ? top.name : '—', note: top ? `${top.share} %` : '' },
  ];
});

// Where the money goes (2026-11-23: a treemap instead of the ring, Power BI style): each kind a box sized by its amount,
// with its name, share and amount inside; the small ones together in Others.
const donutChart = computed(() => {
  const ks = data.value.kinds || [];
  const main = ks.filter(k => k.share >= 2);
  const rest = ks.filter(k => k.share < 2);
  const total = data.value.total || 1;
  const items = [...main.map(k => ({ name: k.name, value: k.amount, color: colorOf(k.key) })),
    ...(rest.length ? [{ name: tr('Others', 'Otros'), value: rest.reduce((s, k) => s + k.amount, 0), color: '#9aa0a6' }] : [])];
  const o = base('treemap');
  return {
    key: 'donut', title: tr('Where the money goes', 'En qué se va el dinero'), type: 'treemap', height: tall.value,
    help: tr('Each box is a kind, sized by what it cost in the period. Kinds under 2 % go together in Others.', 'Cada recuadro es un rubro, del tamaño de lo que costó en el periodo. Los rubros de menos del 2 % van juntos en Otros.'),
    series: [{ data: items.map(i => ({ x: i.name, y: Math.round(i.value) })) }],
    options: { ...o, legend: { show: false }, colors: items.map(i => i.color),
      plotOptions: { treemap: { distributed: true, enableShades: false, borderRadius: 3 } },
      dataLabels: { enabled: true, style: { fontSize: '11px', fontWeight: 600 }, offsetY: -2,
        formatter: (text, op) => [text, `${Math.round((op.value / total) * 100)} % · ${short(op.value)}`] },
      stroke: { width: 2, colors: ['#ffffff'] },
      tooltip: { ...o.tooltip, y: { formatter: v => `${money(v)} (${Math.round((v / total) * 100)} %)` } } },
    table: { cols: [tr('Kind', 'Rubro'), 'S/'], rows: items.map(i => [i.name, money(i.value)]) },
  };
});

// The trend: stacked by kind (the 6 largest, the rest together), per day / week / month.
const trendChart = computed(() => {
  const d = data.value;
  const ks = d.kinds || [];
  const top = ks.slice(0, 6);
  const rest = ks.slice(6);
  const points = d.trend || [];
  const series = [
    ...top.map(k => ({ name: k.name, data: points.map(p => Math.round(p.values[k.key] || 0)) })),
    ...(rest.length ? [{ name: tr('Others', 'Otros'), data: points.map(p => Math.round(rest.reduce((s, k) => s + (p.values[k.key] || 0), 0))) }] : []),
  ];
  const label = p => (d.unit === 'month' ? dayjs(p.date).format('MM-YY') : dayMonth(p.date));
  // Stacked areas (2026-11-23, instead of stacked bars): the whole band is the total spend, each layer a kind.
  const o = base('area');
  return {
    key: 'trend', title: tr('Trend', 'Tendencia') + ` · ${d.unit === 'day' ? tr('per day', 'por día') : d.unit === 'week' ? tr('per week', 'por semana') : tr('per month', 'por mes')}`,
    type: 'area', height: tall.value,
    help: tr('Expenses of each period, stacked by kind (the 6 largest; the rest in Others): the top edge is the total.', 'Gastos de cada periodo, apilados por rubro (los 6 mayores; el resto en Otros): el borde de arriba es el total.'),
    series,
    options: { ...o, chart: { ...o.chart, stacked: true }, colors: [...top.map(k => colorOf(k.key)), '#9aa0a6'],
      stroke: { width: 1.5, curve: 'smooth' }, fill: { type: 'solid', opacity: 0.72 }, markers: { size: 0 },
      xaxis: { categories: points.map(label), labels: { style: small, rotate: -45, hideOverlappingLabels: true }, axisTicks: { show: false } },
      yaxis: { labels: { style: small, formatter: v => short(v) } },
      tooltip: { ...o.tooltip, shared: true, intersect: false } },
    table: { cols: [tr('Period', 'Periodo'), ...series.map(s => s.name)], rows: points.map((p, i) => [label(p), ...series.map(s => money(s.data[i]))]) },
  };
});
</script>

<style scoped>
.te { margin-bottom: 0; }
.te-grid { display: grid; gap: 8px; grid-template-columns: 1fr; margin-top: 8px; }
.te-box { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; padding: 6px 8px; min-width: 0; }
.te-title { font-weight: 600; font-size: 13px; line-height: 20px; margin-bottom: 4px; }
.te-wrap { overflow: auto; }
.te-table table { width: 100%; border-collapse: collapse; font-size: 12px; font-variant-numeric: tabular-nums; }
.te-table th { text-align: left; font-weight: 400; opacity: 0.7; font-size: 11px; padding: 2px 6px; white-space: nowrap; }
.te-table td { padding: 3px 5px; border-top: 1px solid rgba(128, 128, 128, 0.15); white-space: nowrap; }
.te-table td:first-child { white-space: normal; }
.te-table .num { text-align: right; }
.te-table .up { color: #dc2626; }
.te-table .down { color: #16a34a; }
.te-dot { display: inline-block; width: 8px; height: 8px; border-radius: 2px; margin-right: 6px; }
.te-tag { margin-left: 6px; font-size: 10px; padding: 0 5px; border-radius: 6px; background: rgba(128, 128, 128, 0.15); opacity: 0.8; }
@media (min-width: 900px) {
  .te-grid { grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.4fr) minmax(0, 1fr); }
}
.te-nodata td { color: #98a2b3; }
.te-ni { margin-left: 4px; cursor: help; }
.te-click { cursor: pointer; }
.te-click:hover td { background: #eef4fb; }
.te-link { text-decoration: underline dotted; }
.td-total { font-size: 14px; margin-bottom: 8px; }
.td-h { font-weight: 700; color: #0b3d80; margin: 8px 0 4px; }
.td-t { width: 100%; border-collapse: collapse; font-size: 12.5px; font-variant-numeric: tabular-nums; }
.td-t th { background: #d6e4f7; color: #0b3d80; text-align: left; padding: 4px 6px; }
.td-t td { padding: 3px 6px; border-bottom: 1px solid #eef1f5; }
.td-t .num { text-align: right; }
.td-scroll { max-height: 260px; overflow: auto; }
.td-two { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.td-warn { margin-top: 6px; padding: 5px 10px; border-radius: 6px; background: #c62828; color: #fff; font-weight: 600; font-size: 12.5px; }
.td-n { font-size: 12px; margin-top: 4px; }
.td-est { margin-left: 6px; font-size: 11px; padding: 0 6px; border-radius: 8px; background: #fff3cd; color: #8a5a00; }
.mut { color: #6b7280; }
.neg { color: #c62828; }
</style>
