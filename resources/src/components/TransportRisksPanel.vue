<template>
  <!-- "Riesgos", rebuilt (user, 2026-12-01: "reconstruirlo por completo... riesgo por ventas, por operación, por reclamos...
       los gráficos de barras están pasados de moda, algo más financiero"): gauges with a 0-100 index per section, the cumulative
       profit curve, a loss heat map, data-quality rings and a complaints treemap. App\Services\TransportRisks. -->
  <div ref="root" class="rk">
    <a-spin :spinning="loading">
      <div class="rk-gauges">
        <div v-for="g in gauges" :key="g.key" class="rk-g" :class="'lv-' + g.level">
          <TransportChartBlock :chart="g.chart" />
          <!-- What the 0-100 number means (user, 2026-12-04): low = risk, high = no risk. -->
          <div class="rk-scale"><i class="s1" /><i class="s2" /><i class="s3" /></div>
          <div class="rk-scl"><span>{{ tr('0–50 risk', '0–50 riesgo') }}</span><span>{{ tr('51–100 no risk', '51–100 sin riesgo') }}</span></div>
          <div v-if="g.tag" class="rk-gtag">{{ g.tag }}</div>
        </div>
      </div>
      <div class="rk-cols">
        <!-- VENTAS -->
        <section class="rk-sec">
          <h3 :class="'lv-' + lv(data.sections?.sales)"><span class="dot" :class="'lv-' + lv(data.sections?.sales)" />{{ tr('Sales risk', 'Riesgo por ventas') }}</h3>
          <div class="rk-kpis">
            <div v-for="k in salesKpis" :key="k.key" class="rk-k" :class="'lv-' + k.level">
              <span class="rk-kl">{{ k.label }}</span><b>{{ k.value }}</b><small v-if="k.note">{{ k.note }}</small>
            </div>
          </div>
          <TransportChartBlock v-if="data.sales?.equity?.length" :chart="equityChart" />
          <TransportChartBlock :chart="heatChart" />
          <div v-if="data.sales?.ahead?.departures" class="rk-ahead" :class="data.sales.ahead.at_risk ? 'lv-warn' : 'lv-ok'">
            <b>{{ tr('Next 7 days', 'Próximos 7 días') }}:</b>
            {{ tr(`${data.sales.ahead.at_risk} of ${data.sales.ahead.departures} departures still under break-even (${data.sales.ahead.missing} tickets missing)`,
              `${data.sales.ahead.at_risk} de ${data.sales.ahead.departures} salidas aún bajo el punto de equilibrio (faltan ${data.sales.ahead.missing} pasajes)`) }}<template v-if="data.sales.ahead.loss != null"> · {{ tr('projected loss', 'pérdida proyectada') }} <b class="neg">S/ {{ money0(Math.abs(data.sales.ahead.loss)) }}</b></template>
          </div>
        </section>
        <!-- OPERACIÓN -->
        <section class="rk-sec">
          <h3 :class="'lv-' + lv(data.sections?.operation)"><span class="dot" :class="'lv-' + lv(data.sections?.operation)" />{{ tr('Operation risk', 'Riesgo por operación') }}</h3>
          <div class="rk-kpis">
            <div v-for="k in opKpis" :key="k.key" class="rk-k" :class="'lv-' + k.level">
              <span class="rk-kl">{{ k.label }}</span><b>{{ k.value }}</b><small v-if="k.note">{{ k.note }}</small>
            </div>
          </div>
          <TransportChartBlock :chart="qualityChart" />
          <div v-if="data.operation?.fuel?.items?.length" class="rk-list">
            <div class="rk-list-h">{{ tr('Fuel loads to check (Repsol)', 'Cargas de combustible a revisar (Repsol)') }}<span v-if="rangeLabel" class="mut rk-per">{{ rangeLabel }}</span></div>
            <div v-for="(x, i) in data.operation.fuel.items" :key="i" class="rk-li rk-li-live" :title="tr('Open in Fuel (Repsol)', 'Abrir en Combustible (Repsol)')" @click="openFuel(x)">
              <span>{{ x.bus }}</span><span class="mut">{{ dt(x.at) }}</span><span>{{ x.gal }} gal</span><b class="neg">S/ {{ money0(x.amount) }}</b>
              <span class="mut">{{ (x.why || []).map(whyName).join(', ') }}</span>
            </div>
          </div>
        </section>
        <!-- RECLAMOS -->
        <section class="rk-sec">
          <h3 :class="'lv-' + lv(data.sections?.claims)"><span class="dot" :class="'lv-' + lv(data.sections?.claims)" />{{ tr('Complaints risk', 'Riesgo por reclamos') }}</h3>
          <template v-if="data.claims?.has_form">
            <div class="rk-kpis">
              <div v-for="k in claimKpis" :key="k.key" class="rk-k" :class="'lv-' + k.level">
                <span class="rk-kl">{{ k.label }}</span><b>{{ k.value }}</b><small v-if="k.note">{{ k.note }}</small>
              </div>
            </div>
            <TransportChartBlock v-if="(data.claims.groups || []).length" :chart="claimsMap" />
            <TransportChartBlock :chart="claimsTrend" />
          </template>
          <a-empty v-else :description="tr('No complaints book form', 'No hay formulario de libro de reclamos')" />
        </section>
      </div>
    </a-spin>
    <!-- The real departures behind a cell of the loss map. -->
    <a-drawer v-model:open="drawer.open" :title="drawer.title" placement="right" :width="420">
      <div v-for="(t, i) in drawer.rows" :key="i" class="rk-dr">
        <span>{{ d2(t.d) }}</span><span class="mut">{{ t.route }}</span>
        <b v-if="t.loss != null" class="neg">S/ {{ money0(t.loss) }}</b>
      </div>
      <a-empty v-if="!drawer.rows.length" :description="tr('No departures', 'Sin salidas')" />
    </a-drawer>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import dayjs from 'dayjs';
import http from '../lib/http';
import TransportChartBlock from './TransportChartBlock.vue';
import { useTransportCharts } from '../lib/transportCharts';

const props = defineProps({ range: { type: Array, default: null } });
const { tr, base, small } = useTransportCharts();
const router = useRouter();
const loading = ref(false);
const data = ref({});

// Drill-down drawer: the real departures behind a cell of the loss map (user, 2026-12-04, "que sea vivo").
const drawer = reactive({ open: false, title: '', rows: [] });
const d2 = v => (v ? dayjs(v).format('DD/MM/YY') : '');
function openHeatCell({ seriesIndex, dataPointIndex, w }) {
  const c = w.config.series[seriesIndex]?.data?.[dataPointIndex];
  if (!c || !(c.trips || []).length) return;
  drawer.title = `${w.config.series[seriesIndex].name} · ${c.x} — ${c.loss} ${tr('departures at a loss', 'salidas en pérdida')}`;
  drawer.rows = c.trips;
  drawer.open = true;
}
// A fuel anomaly row opens the live Repsol fuel board.
function openFuel(x) {
  router.push({ path: '/transport/fuel', query: x?.id ? { load: x.id } : undefined });
}
// Period the fuel anomalies cover (the board's date filter).
const rangeLabel = computed(() => (props.range?.[0] && props.range?.[1] ? `${d2(props.range[0])} – ${d2(props.range[1])}` : ''));
async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/risks', { from: props.range?.[0], to: props.range?.[1] }); } catch (e) { data.value = {}; } finally { loading.value = false; }
}
onMounted(load);
watch(() => props.range, load);

const GREEN = '#12873a';
const AMBER = '#d48806';
const RED = '#c62828';
const BLUE = '#1f6fd1';
const lv = s => (s == null ? 'ok' : s >= 75 ? 'ok' : s >= 50 ? 'warn' : 'bad');
const colorOf = s => ({ ok: GREEN, warn: AMBER, bad: RED }[lv(s)]);
const money0 = v => Number(v || 0).toLocaleString('es-PE', { maximumFractionDigits: 0 });
const dt = v => (v ? dayjs(v).format('DD/MM HH:mm') : '');
const whyName = w => ({ close: tr('two loads close', 'dos cargas seguidas'), big: tr('too big', 'carga muy grande'), idle: tr('fed no departure', 'sin salida') }[w] || w);

// The gauges: overall index and one per section (100 = no risk).
const gauge = (key, title, value, help, big = false) => {
  const o = base('radialBar');
  return { key, level: lv(value), chart: { title, help, type: 'radialBar', height: 125, series: [value ?? 0],
    options: { ...o, colors: [colorOf(value)], plotOptions: { radialBar: { startAngle: -110, endAngle: 110, hollow: { size: '58%' },
      track: { background: '#eef2f7', strokeWidth: '100%' },
      dataLabels: { name: { show: false }, value: { offsetY: -2, fontSize: big ? '26px' : '22px', fontWeight: 700, color: colorOf(value), formatter: v => `${Math.round(v)}` } } } },
    stroke: { lineCap: 'round' }, labels: [title] } } };
};
// The four headline risks (user, 2026-12-04), each a 0-100 index (100 = no risk);
// the help spells out, in real numbers, what moved it.
const pct = v => (v == null ? '' : `${v > 0 ? '+' : ''}${v} %`);
const gauges = computed(() => {
  const d = data.value;
  const rk = d.risks || {};
  const occ = rk.occupancy || {};
  const tnd = rk.trend || {};
  const fu = rk.fuel || {};
  const pc = rk.parcels || {};
  const PERIOD = tr('of the period', 'del período');
  const RECENT = tr('last 14 days', 'últimos 14 días');
  const MIXED = tr('period + next 7 days', 'período + próximos 7 días');
  return [
    { ...gauge('all', tr('Risk index', 'Índice de riesgo'), d.score, tr('0 to 100: 100 = no risk. The average of the four risks. Green 75 or more, amber 50-74, red under 50.', 'De 0 a 100: 100 = sin riesgo. Promedio de los cuatro riesgos. Verde desde 75, ámbar 50-74, rojo debajo de 50.'), true), tag: tr('average', 'promedio') },
    { ...gauge('occupancy', tr('Low occupancy', 'Poca ocupación'),
      occ.score,
      tr(`Loss from empty seats: tickets sold against break-even${occ.coverage != null ? ` (${occ.coverage} %)` : ''}, departures at a loss${occ.loss_trips != null ? ` (${occ.loss_trips} %)` : ''} and the next 7 days.`,
        `Pérdida por asientos vacíos: pasajes vendidos frente al punto de equilibrio${occ.coverage != null ? ` (${occ.coverage} %)` : ''}, salidas en pérdida${occ.loss_trips != null ? ` (${occ.loss_trips} %)` : ''} y los próximos 7 días.`)), tag: MIXED },
    { ...gauge('trend', tr('Downward trend', 'Tendencia a la baja'),
      tnd.score,
      tnd.change == null
        ? tr('Forward momentum: income of the last 14 days against the 14 before (up to today, not the date filter). Not enough history yet.', 'Momentum: ingreso de los últimos 14 días contra los 14 previos (hasta hoy, no el filtro de fecha). Aún no hay historia suficiente.')
        : tr(`Forward momentum: income of the last 14 days is ${pct(tnd.change)} against the 14 before (up to today, not the date filter). Falling = risk.`,
          `Momentum: el ingreso de los últimos 14 días va ${pct(tnd.change)} contra los 14 previos (hasta hoy, no el filtro de fecha). A la baja = riesgo.`)), tag: RECENT },
    { ...gauge('fuel', tr('Fuel going up', 'Alza de gasolina'),
      fu.score,
      fu.change == null
        ? tr('Repsol price per gallon, late against early in the period. No fuel loads to compare.', 'Precio por galón de Repsol, final contra inicio del período. Sin cargas que comparar.')
        : tr(`Repsol price per gallon: ${pct(fu.change)} (S/ ${fu.early} → S/ ${fu.late}). Rising = risk.`,
          `Precio por galón de Repsol: ${pct(fu.change)} (S/ ${fu.early} → S/ ${fu.late}). Al alza = riesgo.`)), tag: PERIOD },
    { ...gauge('parcels', tr('Parcels falling', 'Caída de encomiendas'),
      pc.score,
      pc.change == null
        ? tr('Parcel income against the previous period of the same length. No earlier income to compare.', 'Ingreso por encomiendas frente al período anterior de igual duración. Sin ingreso anterior que comparar.')
        : tr(`Parcel income ${pct(pc.change)} vs the previous period (S/ ${money0(pc.prev)} → S/ ${money0(pc.cur)}). Falling = risk.`,
          `Ingreso por encomiendas ${pct(pc.change)} vs el período anterior (S/ ${money0(pc.prev)} → S/ ${money0(pc.cur)}). A la baja = riesgo.`)), tag: PERIOD },
  ];
});

const COST = { payroll: tr('staff', 'personal'), maintenance: tr('maintenance', 'mantenimiento'), depreciation: tr('depreciation', 'depreciación'), agency: tr('agencies', 'agencias') };
const salesKpis = computed(() => {
  const k = data.value.sales?.kpi || {};
  const out = [];
  if (k.margin) out.push({ key: 'margin', label: tr('Margin', 'Margen'), value: `${k.margin.value} %`, level: k.margin.level, note: k.cost_gaps?.value ? tr('looks higher: costs missing', 'se ve mayor: faltan costos') : '' });
  if (k.loss_trips) out.push({ key: 'loss', label: tr('Departures at a loss', 'Salidas en pérdida'), value: `${k.loss_trips.value} %`, level: k.loss_trips.level, note: `${k.loss_trips.count} ${tr('of', 'de')} ${k.loss_trips.of}` });
  if (k.coverage) out.push({ key: 'cov', label: tr('Sold over break-even', 'Vendido sobre equilibrio'), value: `${k.coverage.value} %`, level: k.coverage.level, note: `${k.coverage.sold} / ${k.coverage.needed} ${tr('tickets', 'pasajes')}` });
  if (k.concentration) out.push({ key: 'conc', label: tr('Income in one route', 'Ingreso en una ruta'), value: `${k.concentration.value} %`, level: k.concentration.level, note: k.concentration.route });
  if (k.cost_gaps) out.push({ key: 'gaps', label: tr('Costs not recorded', 'Costos sin registrar'), value: k.cost_gaps.value, level: k.cost_gaps.level, note: (k.cost_gaps.kinds || []).map(x => COST[x] || x).join(', ') || tr('none', 'ninguno') });
  return out;
});
const opKpis = computed(() => {
  const o = data.value.operation || {};
  const f = o.fleet || {};
  const fu = o.fuel || {};
  return [
    { key: 'fleet', label: tr('Fleet: overdue / due', 'Flota: vencido / por vencer'), value: `${f.overdue ?? 0} / ${f.soon ?? 0}`, level: f.overdue ? 'bad' : (f.soon ? 'warn' : 'ok'), note: `${f.buses ?? 0} ${tr('buses', 'buses')}` },
    { key: 'anom', label: tr('Fuel anomalies', 'Anomalías de combustible'), value: fu.anomalies ?? 0, level: fu.anomalies >= 5 ? 'bad' : (fu.anomalies ? 'warn' : 'ok'), note: fu.idle_amount ? `S/ ${money0(fu.idle_amount)} ${tr('with no departure', 'sin salida')}` : '' },
    { key: 'others', label: tr('Fuel of other vehicles', 'Combustible de otros vehículos'), value: `S/ ${money0(fu.others_amount)}`, level: fu.others_amount > 0 ? 'warn' : 'ok', note: tr('vans and plates not in Murano', 'camionetas y placas fuera de Murano') },
    { key: 'est', label: tr('Departures with estimated cost', 'Salidas con costo estimado'), value: `${o.estimated ?? 0} %`, level: o.estimated >= 60 ? 'bad' : (o.estimated >= 30 ? 'warn' : 'ok'), note: tr('fuel or toll not recorded', 'combustible o peaje sin registrar') },
    { key: 'crew', label: tr('Departures with pilot', 'Salidas con piloto'), value: `${o.crew_pct ?? 0} %`, level: o.crew_pct >= 80 ? 'ok' : 'warn', note: o.crew_pct ? '' : tr('AuraSoft does not send the crew', 'AuraSoft no envía la tripulación') },
  ];
});
const claimKpis = computed(() => {
  const c = data.value.claims || {};
  const delta = c.previous != null ? c.total - c.previous : null;
  return [
    { key: 'total', label: tr('Complaints', 'Reclamos'), value: c.total ?? 0, level: 'ok', note: delta == null ? '' : `${delta > 0 ? '▲' : delta < 0 ? '▼' : '='} ${Math.abs(delta)} ${tr('vs the period before', 'vs el período anterior')}` },
    { key: 'rate', label: tr('Per 1,000 passengers', 'Por cada 1,000 pasajeros'), value: c.rate ?? 0, level: c.rate >= 2 ? 'bad' : (c.rate >= 1 ? 'warn' : 'ok'), note: `${money0(c.pax)} ${tr('passengers', 'pasajeros')}` },
    { key: 'unread', label: tr('Unread', 'Sin leer'), value: c.unread ?? 0, level: c.unread ? 'warn' : 'ok', note: c.avg_hours != null ? `${c.avg_hours} h ${tr('to answer', 'para responder')}` : tr('no answer recorded', 'sin respuesta registrada') },
  ];
});

// The cumulative profit of the period (an equity curve): green while it grows; a day that gives back shows as a dip.
const equityChart = computed(() => {
  const e = data.value.sales?.equity || [];
  const o = base('area');
  return { title: tr('Cumulative profit', 'Ganancia acumulada'),
    help: tr('The profit of the period added up day by day. A flat or falling stretch = days that lost money.', 'La ganancia del período sumada día a día. Un tramo plano o que baja = días que perdieron plata.'),
    type: 'area', height: 120, series: [{ name: tr('Cumulative', 'Acumulada'), data: e.map(x => Math.round(x.cum)) }],
    options: { ...o, colors: [GREEN], stroke: { width: 2, curve: 'smooth' }, dataLabels: { enabled: false },
      fill: { type: 'gradient', gradient: { shadeIntensity: 0.3, opacityFrom: 0.45, opacityTo: 0.05 } },
      xaxis: { categories: e.map(x => dayjs(x.date).format('DD/MM')), labels: { style: small, rotate: 0, hideOverlappingLabels: true }, axisTicks: { show: false } },
      yaxis: { labels: { style: small, formatter: v => `S/ ${Math.round(v / 1000)}k` } }, grid: { borderColor: '#eef2f7' },
      tooltip: { ...o.tooltip, y: { formatter: v => `S/ ${money0(v)}` } } },
    table: { cols: [tr('Day', 'Día'), tr('Profit', 'Ganancia'), tr('Cumulative', 'Acumulada')], rows: e.map(x => [x.date, money0(x.profit), money0(x.cum)]) } };
});
// Where the losses are: weekday x direction, % of departures at a loss.
const heatChart = computed(() => {
  const h = data.value.sales?.heat || [];
  const o = base('heatmap');
  return { title: tr('Where the losses are', 'Dónde están las pérdidas'),
    help: tr('The number of departures that lost money by weekday and direction. The colour is the % of that day\'s departures. Click a cell to see those departures.', 'El número de salidas que perdieron plata por día de la semana y dirección. El color es el % de salidas de ese día. Haz clic en una celda para ver esas salidas.'),
    type: 'heatmap', height: 105, series: h.map(r => ({ name: r.name, data: r.data.map(c => ({ x: c.x, y: c.y ?? 0, n: c.n, loss: c.loss ?? 0, trips: c.trips || [] })) })),
    options: { ...o, chart: { ...o.chart, events: { dataPointSelection: (e, ctx, cfg) => openHeatCell(cfg) } },
      dataLabels: { enabled: true, style: { fontSize: '11px', colors: ['#1b2430'] },
        formatter: (v, { seriesIndex, dataPointIndex, w }) => { const c = w.config.series[seriesIndex]?.data?.[dataPointIndex]; return c && c.n && c.loss ? String(c.loss) : ''; } },
      plotOptions: { heatmap: { radius: 3, enableShades: false, colorScale: { ranges: [
        { from: 0, to: 0, color: '#d4efdc' }, { from: 1, to: 24, color: '#fff1c2' }, { from: 25, to: 49, color: '#fbc9a2' }, { from: 50, to: 100, color: '#f19a9a' }] } } },
      tooltip: { ...o.tooltip, custom: ({ seriesIndex, dataPointIndex, w }) => {
        const c = w.config.series[seriesIndex]?.data?.[dataPointIndex];
        if (!c || !c.n) return `<div class="rk-tt">${tr('No departures', 'Sin salidas')}</div>`;
        return `<div class="rk-tt"><b>${w.config.series[seriesIndex].name} · ${c.x}</b><br>${c.loss} ${tr('of', 'de')} ${c.n} ${tr('departures at a loss', 'salidas en pérdida')} (${c.y} %)<br><small>${tr('click to see them', 'clic para verlas')}</small></div>`; } },
      xaxis: { labels: { style: small } }, yaxis: { labels: { style: small } }, legend: { show: false }, stroke: { width: 2, colors: ['#fff'] }, states: { active: { filter: { type: 'none' } } } },
    table: { cols: [tr('Direction', 'Dirección'), ...(h[0]?.data || []).map(c => c.x)], rows: h.map(r => [r.name, ...r.data.map(c => (c.y == null ? '—' : `${c.y}%`))]) } };
});
// Data quality rings: how much of what the board shows is real.
const qualityChart = computed(() => {
  const o = data.value.operation || {};
  const vals = [Number(o.fuel?.validated_pct ?? 0), Math.max(0, 100 - Number(o.estimated ?? 0)), Number(o.crew_pct ?? 0)];
  const base0 = base('radialBar');
  return { title: tr('How real the data is', 'Qué tan real es la información'),
    help: tr('Outer ring: fuel backed by the bus\'s Repsol loads (calculated per km, not the load of each day). Middle: departures with their real costs. Inner: departures with their pilot recorded.', 'Anillo exterior: combustible respaldado por las cargas Repsol del bus (calculado por km, no la carga de cada día). Medio: salidas con sus costos reales. Interior: salidas con su piloto registrado.'),
    type: 'radialBar', height: 165, series: vals.map(v => Math.round(v)),
    options: { ...base0, colors: [BLUE, GREEN, AMBER], labels: [tr('Fuel with Repsol data', 'Combustible con datos Repsol'), tr('Real costs', 'Costos reales'), tr('With pilot', 'Con piloto')],
      plotOptions: { radialBar: { hollow: { size: '30%' }, track: { background: '#eef2f7' }, dataLabels: { name: { fontSize: '11px' }, value: { fontSize: '14px', formatter: v => `${Math.round(v)} %` },
        total: { show: false } } } }, legend: { show: true, position: 'right', fontSize: '11px', formatter: (n, x) => `${n}: ${x.w.globals.series[x.seriesIndex]} %` }, stroke: { lineCap: 'round' } } };
});
const GROUPS = { bus: tr('The bus', 'El bus'), schedule: tr('Schedule', 'Horario'), service: tr('Service', 'Atención'), sales: tr('Sales', 'Ventas'), luggage: tr('Luggage / parcels', 'Equipaje / encomiendas'), boarding: tr('Boarding', 'Embarque'), safety: tr('Safety', 'Seguridad'), other: tr('Other', 'Otros') };
const claimsMap = computed(() => {
  const g = (data.value.claims?.groups || []).filter(x => x.key !== 'other' || x.n);
  const o = base('treemap');
  return { title: tr('What they complain about', 'De qué reclaman'), help: tr('Each block = a group of complaints; the bigger, the more complaints.', 'Cada bloque = un grupo de reclamos; más grande, más reclamos.'),
    type: 'treemap', height: 120, series: [{ data: g.map(x => ({ x: `${GROUPS[x.key] || x.key} (${x.n})`, y: x.n })) }],
    options: { ...o, colors: [RED, AMBER, BLUE, '#6b7280', '#7c3aed', '#0e7490'], plotOptions: { treemap: { distributed: true, enableShades: false } }, legend: { show: false },
      dataLabels: { enabled: true, style: { fontSize: '12px' } } } };
});
const claimsTrend = computed(() => {
  const p = data.value.claims?.trend?.points || [];
  const o = base('area');
  return { title: tr('Complaints per 1,000 passengers', 'Reclamos por cada 1,000 pasajeros'), type: 'area', height: 100,
    series: [{ name: tr('Rate', 'Tasa'), data: p.map(x => Number(x.rate || 0)) }],
    options: { ...o, colors: [RED], stroke: { width: 2, curve: 'smooth' }, dataLabels: { enabled: false }, fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.03 } },
      xaxis: { categories: p.map(x => dayjs(x.date).format('DD/MM')), labels: { style: small, rotate: 0, hideOverlappingLabels: true }, axisTicks: { show: false } },
      yaxis: { labels: { style: small } }, grid: { borderColor: '#eef2f7' } } };
});
</script>

<style scoped>
.rk-gauges { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 8px; margin-bottom: 8px; }
.rk-g :deep(.ant-card-body), .rk-g :deep(> div) { padding-top: 0 !important; padding-bottom: 0 !important; }
.rk-g { border: 1px solid #e3e8ef; border-radius: 10px; background: #fff; padding: 0 6px 5px; }
/* What each gauge is based on (user, 2026-12-04): period / recent / mixed. */
.rk-gtag { text-align: center; font-size: 10px; color: #6b7280; margin-top: 2px; text-transform: lowercase; }
/* 0-100 scale legend under each gauge: red (risk) -> amber -> green (no risk). */
.rk-scale { display: flex; height: 5px; border-radius: 3px; overflow: hidden; margin: 2px 6px 0; }
.rk-scale i { display: block; height: 100%; }
.rk-scale .s1 { flex: 50; background: #c62828; } .rk-scale .s2 { flex: 24; background: #d48806; } .rk-scale .s3 { flex: 26; background: #12873a; }
.rk-scl { display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; margin: 1px 6px 0; }
.rk-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
@media (max-width: 1100px) { .rk-cols, .rk-gauges { grid-template-columns: 1fr; } }
.rk-sec { border: 1px solid #e3e8ef; border-radius: 10px; padding: 8px 10px; background: #fff; min-width: 0; overflow: hidden; }
/* Solid themed header, same as Resumen / Rentabilidad / Indicadores (user, 2026-12-04):
   the Turismo board palette, white text; the risk level stays in the dot. */
.rk-sec h3 { margin: -8px -10px 8px; padding: 7px 10px; font-size: 14px; font-weight: 700; color: var(--kt-on-color); background: var(--kt-primary); display: flex; align-items: center; gap: 6px; }
.rk-sec h3 .dot { box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.7); }
.dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
.dot.lv-ok { background: #12873a; } .dot.lv-warn { background: #d48806; } .dot.lv-bad { background: #c62828; }
.rk-kpis { display: grid; grid-template-columns: 1fr 1fr; gap: 5px; margin-bottom: 5px; }
.rk-k { border-radius: 8px; padding: 3px 8px; background: #f5f8fc; display: flex; flex-direction: column; }
.rk-k.lv-ok { background: #eef8f1; } .rk-k.lv-warn { background: #fff7e6; } .rk-k.lv-bad { background: #fdecec; }
.rk-kl { font-size: 11px; color: #4b5563; }
.rk-k b { font-size: 16px; line-height: 1.2; font-variant-numeric: tabular-nums; }
.rk-k.lv-ok b { color: #12873a; } .rk-k.lv-warn b { color: #b26a00; } .rk-k.lv-bad b { color: #c62828; }
.rk-k small { font-size: 10.5px; color: #6b7280; }
.rk-ahead { margin-top: 6px; font-size: 12px; padding: 6px 8px; border-radius: 8px; }
.rk-ahead.lv-warn { background: #fff7e6; } .rk-ahead.lv-ok { background: #eef8f1; }
.neg { color: #c62828; }
.mut { color: #6b7280; }
.rk-list { margin-top: 4px; font-size: 12px; }
.rk-list-h { font-weight: 700; color: #0b3d80; margin-bottom: 2px; }
.rk-li { display: grid; grid-template-columns: 70px 90px 70px 80px 1fr; gap: 4px; padding: 2px 0; border-bottom: 1px solid #f0f2f5; }
.rk-li-live { cursor: pointer; border-radius: 4px; }
.rk-li-live:hover { background: #eef4ff; }
.rk-per { margin-left: 8px; font-weight: 400; font-size: 11px; }
/* Loss-map drill-down drawer rows. */
.rk-dr { display: grid; grid-template-columns: 80px 1fr auto; gap: 8px; align-items: center; padding: 5px 2px; border-bottom: 1px solid #f0f2f5; font-size: 13px; }
:deep(.rk-tt) { padding: 6px 9px; font-size: 12px; line-height: 1.35; }
</style>
