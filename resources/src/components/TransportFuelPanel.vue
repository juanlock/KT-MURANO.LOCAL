<template>
  <!-- "Combustible" (user's request, 2026-11-30; administración and dirección). Repsol's fleet card loads (Integración ->
       Combustible Repsol) against the departures: what the fuel costs, how the gallon's price moves the profit, each bus's
       loading rhythm and its anomalies, the cost per route and per passenger, and each bus's km per gallon.
       App\Services\TransportFuelBoard. One screen. -->
  <div ref="root">
    <a-card v-if="data.enabled" class="tf" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <a-empty v-if="data.empty" :description="tr('No Repsol loads uploaded yet: Integración -> Combustible Repsol.', 'Aún no se subieron cargas de Repsol: Integración -> Combustible Repsol.')" />
        <template v-else>
          <TransportStrip :items="tiles" :toggle="false" />
          <div class="tf-grid">
            <!-- 1. How the gallon's price moves the profit -->
            <TransportChartBlock :chart="priceChart" />

            <!-- 2. Each bus's loading rhythm: one dot per load; red = anomaly -->
            <div class="tf-box tf-rhythm">
              <div class="tf-head">
                <span class="tf-title">{{ tr('Each bus: loading rhythm and km per gallon', 'Cada bus: ritmo de carga y km por galón') }}</span>
                <a-tooltip :title="rhythmHelp"><InfoCircleOutlined class="tf-info" /></a-tooltip>
                <a-segmented v-model:value="rhythmView" size="small" class="tf-seg" :options="[{ value: 'bars', label: tr('Per bus', 'Por bus') }, { value: 'dots', label: tr('Timeline', 'Línea de tiempo') }, { value: 'list', label: tr(`Alerts (${data.anomalies.length})`, `Alertas (${data.anomalies.length})`) }]" />
              </div>
              <!-- Per bus (2026-12-03, the client didn't understand the dots): one bar per bus = its gallons, blue OK and red
                   to check, and in words how many loads and every how many days. A click opens the bus's loads. -->
              <!-- The rhythm IS the axis (user, 2026-12-03): days between loads; dashed line = the usual (every 2 days). -->
              <!-- A grid of squares (user, 2026-12-03: the bars were not readable): one per bus, its average days between
                   loads in the dates picked. Red = it has loads to check. A click opens its loads. -->
              <div v-if="rhythmView === 'bars'" class="tf-pb" :style="{ height: full + 'px' }">
                <div class="tf-pb-key">{{ tr('Average days between loads', 'Promedio de días entre cargas') }}, {{ fmtDay(data.from) }} – {{ fmtDay(data.to) }}
                  · <i class="bad" /> {{ tr('has loads to check', 'tiene cargas a revisar') }}</div>
                <div class="tf-sq-grid" :style="{ gridTemplateColumns: `repeat(${sqCols}, minmax(0, 1fr))` }">
                  <div v-for="b in busBars" :key="b.vehicle_id" class="tf-sq" :class="{ bad: b.badN }" :title="statusTip(b)" @click="openBus(b)">
                    <div class="tf-sq-bus">Bus {{ busName(b.bus) }}</div>
                    <div class="tf-sq-val"><template v-if="b.avg != null">{{ b.avg }} <small>{{ tr('days', 'días') }}</small></template><template v-else>—</template></div>
                    <div class="tf-sq-k" :class="{ low: b.lowYield }">{{ b.kmGal != null ? b.kmGal.toFixed(1) + ' km/gal' : '— km/gal' }}</div>
                    <div class="tf-sq-n">{{ b.n }} {{ tr('loads', 'cargas') }}</div>
                    <div class="tf-sq-d" :title="tr('Departures Lima → Chiclayo', 'Salidas Lima → Chiclayo')">LIM-CHI <b>{{ b.trips_down || 0 }}</b></div>
                    <div class="tf-sq-d" :title="tr('Departures Chiclayo → Lima', 'Salidas Chiclayo → Lima')">CHI-LIM <b>{{ b.trips_up || 0 }}</b></div>
                    
                  </div>
                </div>
              </div>
              <div v-else-if="rhythmView === 'dots'" class="tf-rh" :style="{ maxHeight: full + 'px' }">
                <div v-for="b in data.rhythm" :key="b.vehicle_id" class="tf-rh-row">
                  <span class="tf-rh-bus" :title="b.plate">{{ busName(b.bus) }}</span>
                  <div class="tf-rh-line">
                    <a-tooltip v-for="(l, i) in b.loads" :key="i" :title="dotTip(l)">
                      <i class="tf-dot" :class="{ bad: l.why.length }" :style="{ left: xOf(l.at) + '%', width: dotSize(l) + 'px', height: dotSize(l) + 'px' }" />
                    </a-tooltip>
                  </div>
                  <span class="tf-rh-n">{{ b.n }} · {{ b.gap != null ? b.gap + tr(' d', ' d') : '—' }}</span>
                  <a-tooltip :title="statusTip(b)"><span class="tf-st" :class="b.status">{{ statusName(b.status) }}</span></a-tooltip>
                </div>
                <div class="tf-rh-axis"><span>{{ fmtDay(data.from) }}</span><span>{{ fmtDay(data.to) }}</span></div>
              </div>
              <div v-else class="tf-list" :style="{ maxHeight: full + 'px' }">
                <a-empty v-if="!data.anomalies.length" :description="tr('No anomalies in the period.', 'Sin anomalías en el período.')" />
                <table v-else>
                  <thead><tr><th>Bus</th><th>{{ tr('Date', 'Fecha') }}</th><th>{{ tr('Place', 'Lugar') }}</th><th class="r">Gal</th><th class="r">S/</th><th>{{ tr('Why', 'Motivo') }}</th></tr></thead>
                  <tbody>
                    <tr v-for="(a, i) in data.anomalies" :key="i">
                      <td><b>{{ busName(a.bus) }}</b></td><td>{{ dateTime(a.at) }}</td><td>{{ a.city }}</td>
                      <td class="r">{{ a.gal }}</td><td class="r">{{ whole(a.amount) }}</td>
                      <td class="tf-why">{{ a.why.map(w => whyName(w, a)).join(' · ') }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 3. Fuel per route: per departure, per passenger, share of the tickets -->
            <div class="tf-box">
              <div class="tf-head">
                <span class="tf-title">{{ tr('Fuel per route and per ticket', 'Combustible por tramo y por pasaje') }}</span>
                <a-tooltip :title="tr('Each route in the order of the line: its departures run, the fuel of each one, the gallons, what the fuel takes of every passenger and of the tickets\' income.', 'Cada ruta en el orden de la línea: sus salidas realizadas, el combustible de cada una, los galones, lo que el combustible se lleva de cada pasajero y del ingreso por pasajes.')"><InfoCircleOutlined class="tf-info" /></a-tooltip>
              </div>
              <div class="tf-list" :style="{ maxHeight: half + 'px' }">
                <table>
                  <thead>
                    <tr><th>{{ tr('Route', 'Ruta') }}</th><th class="r">{{ tr('Dep.', 'Sal.') }}</th><th class="r">{{ tr('Fuel', 'Combustible') }}</th>
                      <th class="r">{{ tr('Per dep.', 'Por salida') }}</th><th class="r">{{ tr('Gal/dep.', 'Gal/salida') }}</th><th class="r">{{ tr('Per pax', 'Por pasaje') }}</th><th class="r">{{ tr('Of tickets', 'De pasajes') }}</th></tr>
                  </thead>
                  <tbody>
                    <tr v-for="r in data.routes" :key="r.route">
                      <td><b>{{ r.route }}</b> <small class="tf-mut">{{ r.km ? r.km + ' km' : '' }}</small></td>
                      <td class="r">{{ r.trips }}</td>
                      <td class="r" :class="fuelKmSumCls(r.validated, r.fuel)" :title="fuelKmSumTip(r.validated, r.fuel)">{{ whole(r.fuel) }}</td>
                      <td class="r"><b>{{ whole(r.per_trip) }}</b></td>
                      <td class="r">{{ r.gal_trip ?? '—' }}</td>
                      <td class="r"><b>{{ r.per_pax != null ? 'S/ ' + r.per_pax.toFixed(2) : '—' }}</b></td>
                      <td class="r">{{ r.of_tickets != null ? r.of_tickets + ' %' : '—' }}</td>
                    </tr>
                  </tbody>
                </table>
                <FuelLegend toggle />
                <!-- Repsol's "Centro Costo" (the user, 2026-11-30): CAMIONETAS / OMNIBUS are administrative or cargo vehicles,
                     not passenger buses; they never go into the departures' cost. -->
                <div v-if="data.others.length" class="tf-others">
                  <b>{{ tr('Other vehicles, by Repsol cost center (not in the departures\' cost)', 'Otros vehículos, por centro de costo de Repsol (no entran al costo de las salidas)') }}:</b>
                  <span v-for="g in othersByCenter" :key="g.center">
                    <b>{{ g.center }}</b> S/ {{ whole(g.amount) }}
                    <small class="tf-mut">({{ g.plates.join(', ') }})</small>
                  </span>
                </div>
              </div>
            </div>

          </div>
          <!-- How we count the fuel (user, 2026-12-04): a footer so anyone reading the cost center / boards understands it. -->
          <div class="tf-method">
            <b>{{ tr('How we count the fuel', 'Cómo calculamos el combustible') }}:</b>
            {{ tr(
              `each departure = its route's km × the bus's cost per km. The cost per km comes from the bus's real Repsol loads (soles and gallons loaded ÷ the km it drove); a bus with little data of its own uses the fleet average. So the fuel is counted by the distance driven and carries over between trips — a bus may rest days and still only pays the km it runs. Nothing is doubled on a round trip: the outbound and the return each pay their own km.`,
              `cada salida = los km de su ruta × el costo por km del bus. El costo por km sale de los tanqueos reales de Repsol del bus (soles y galones cargados ÷ los km que recorrió); un bus con pocos datos propios usa el promedio de la flota. Así el combustible se cuenta por el recorrido y se arrastra entre viajes — un bus puede descansar días y aun así solo paga los km que hace. No se duplica en un ida y vuelta: la ida y el regreso pagan cada uno sus propios km.`) }}
            <template v-if="data.totals && data.totals.km_gal != null"> {{ tr('Fleet', 'Flota') }}: <b>{{ data.totals.km_gal.toFixed(1) }} km/gal</b> · <b>S/ {{ data.totals.per_km }} {{ tr('per km', 'por km') }}</b>.</template>
          </div>
        </template>
      </a-spin>
    </a-card>
    <!-- A bus's loads (live bar, always a modal). -->
    <a-modal v-model:open="bus.open" :title="bus.title" :footer="null" width="min(820px, 96vw)">
      <div class="tf-list" style="max-height: 60vh">
        <table class="tf-mt">
          <thead><tr><th>{{ tr('Date', 'Fecha') }}</th><th>{{ tr('Place', 'Lugar') }}</th><th class="r">Gal</th><th class="r">S/</th><th>{{ tr('Status', 'Estado') }}</th></tr></thead>
          <tbody><tr v-for="(l, i) in bus.loads" :key="i">
            <td>{{ dateTime(l.at) }}</td><td>{{ l.city || '—' }}</td><td class="r">{{ l.gal }}</td><td class="r">{{ whole(l.amount) }}</td>
            <td :class="l.why.length ? 'tf-why' : 'tf-okc'">{{ l.why.length ? l.why.map(w => whyName(w, l)).join(' · ') : tr('Normal', 'Normal') }}</td></tr></tbody>
        </table>
      </div>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import { InfoCircleOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { fuelMode, fuelParam } from '../lib/fuelMode';
import { BAD, BLUE, GRAY, useFitHeight, useTransportCharts } from '../lib/transportCharts';
import { useFormat } from '../composables/useFormat';
import { fuelKmSumCls, fuelKmSumTip } from '../lib/fuelSource';
import TransportChartBlock from './TransportChartBlock.vue';
import TransportStrip from './TransportStrip.vue';
import FuelLegend from './FuelLegend.vue';

const props = defineProps({ range: { type: Array, default: null } });
const { money, tr, short, small, base, hbar } = useTransportCharts();
const { date: fmtDate } = useFormat();
const root = ref(null);
const { fit, measure } = useFitHeight(root);
// Two rows of blocks under the strip.
// The merged bus block takes both rows (2026-12-03).
const full = computed(() => half.value * 2 + 8 + 34);
const half = computed(() => (fit.value ? Math.max(220, Math.floor((fit.value - 16 - 70 - 16) / 2) - 34) : 300));

const loading = ref(false);
const data = ref({ enabled: false, rhythm: [], anomalies: [], routes: [], yields: [], months: [], others: [], totals: {} });
watch(fuelMode, () => load());
async function load() {
  loading.value = true;
  try {
    const r = await http.get('transport/fuel/board', { from: props.range?.[0], to: props.range?.[1], ...fuelParam() });
    data.value = { rhythm: [], anomalies: [], routes: [], yields: [], months: [], others: [], totals: {}, ...r };
  } catch (e) {
    data.value = { enabled: false, rhythm: [], anomalies: [], routes: [], yields: [], months: [], others: [], totals: {} };
  } finally {
    loading.value = false;
    nextTick(measure);
  }
}
onMounted(load);
watch(() => props.range, load);

const whole = v => Math.round(Number(v || 0)).toLocaleString('es-PE');
const busName = n => String(n || '').replace(/^Bus\s+/i, '');
const fmtDay = d => (d ? fmtDate(d) : '');
const dateTime = d => (d ? `${fmtDate(d)} ${dayjs(d).format('HH:mm')}` : '');
const L = data;

const tiles = computed(() => {
  const t = data.value.totals || {};
  return [
    { label: tr('Fuel', 'Combustible'), value: money(t.fuel), help: `${fuelKmSumTip(t.validated, t.fuel)}. ${t.trips || 0} ${tr('departures run', 'salidas realizadas')}` },
    { label: tr('Gallons', 'Galones'), value: Number(t.gallons || 0).toLocaleString('es-PE', { maximumFractionDigits: 0 }), help: tr(`${t.loads || 0} loads of the buses in the period (Repsol)`, `${t.loads || 0} cargas de los buses en el período (Repsol)`) },
    { label: tr('Price per gallon', 'Precio por galón'), value: t.price != null ? `S/ ${t.price.toFixed(2)}` : '—', help: tr(`Every S/ 1 more per gallon costs about S/ ${whole(t.per_sol_gallon)} a month (gallons of the last 3 months).`, `Cada S/ 1 más por galón cuesta unos S/ ${whole(t.per_sol_gallon)} al mes (galones de los últimos 3 meses).`) },
    { label: tr('km per gallon', 'Km por galón'), value: t.km_gal != null ? t.km_gal.toFixed(2) : '—', help: tr(`The fleet: the routes' km of the departures with Repsol loads ÷ their gallons. S/ ${t.per_km ?? '—'} per km.`, `La flota: km de ruta de las salidas con cargas de Repsol ÷ sus galones. S/ ${t.per_km ?? '—'} por km.`) },
    { label: tr('Per passenger', 'Por pasajero'), value: t.per_pax != null ? `S/ ${t.per_pax.toFixed(2)}` : '—', help: tr(`${(t.pax || 0).toLocaleString()} passengers carried`, `${(t.pax || 0).toLocaleString()} pasajeros transportados`) },
    { label: tr('Of the tickets', 'De los pasajes'), value: t.of_tickets != null ? `${t.of_tickets} %` : '—', help: tr(`${t.of_income ?? '—'} % of all the income (tickets, parcels, excess)`, `${t.of_income ?? '—'} % de todos los ingresos (pasajes, encomiendas, excesos)`) },
    { label: tr('Alerts', 'Alertas'), value: t.anomalies || 0, level: t.anomalies ? 'warn' : 'ok',
      help: tr(`Loads to check: see the Alerts tab of the rhythm. ${t.idle_loads || 0} loads fed no departure (S/ ${whole(t.idle_amount)}). Other vehicles: S/ ${whole(t.others_amount)} in ${t.others_loads || 0} loads.`,
        `Cargas para revisar: ver la pestaña Alertas del ritmo. ${t.idle_loads || 0} cargas no alimentaron ninguna salida (S/ ${whole(t.idle_amount)}). Otros vehículos: S/ ${whole(t.others_amount)} en ${t.others_loads || 0} cargas.`) },
  ];
});

// ---- 1. the gallon's price and the profit, month by month (one axis: soles)
const MONTHS_ES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];
const monthName = k => { const d = dayjs(k + '-01'); return tr(d.format('MMM'), MONTHS_ES[d.month()]) + ' ' + d.format('YY'); };
const priceChart = computed(() => {
  const ms = data.value.months || [];
  const first = ms[0];
  const o = base('line');
  return {
    title: tr('The gallon\'s price and the profit', 'El precio del galón y la ganancia'),
    help: first ? tr(`Bars: the real profit of each month. Line: what it would have been with the gallon at S/ ${first.price.toFixed(2)} (${monthName(first.month)}), the same gallons. The gap is what the price rise took. Under each month, its price per gallon.`,
      `Barras: la ganancia real de cada mes. Línea: la que habría sido con el galón a S/ ${first.price.toFixed(2)} (${monthName(first.month)}), con los mismos galones. La distancia es lo que se llevó la subida del precio. Bajo cada mes, su precio por galón.`) : '',
    type: 'line', height: half.value,
    series: [
      { name: tr('Real profit', 'Ganancia real'), type: 'column', data: ms.map(m => Math.round(m.profit)) },
      { name: first ? tr(`Profit at S/ ${first.price.toFixed(2)}/gal`, `Ganancia a S/ ${first.price.toFixed(2)}/gal`) : '', type: 'line', data: ms.map(m => Math.round(m.profit_base)) },
    ],
    options: { ...o, colors: [BLUE, GRAY], stroke: { width: [0, 2], dashArray: [0, 5] }, markers: { size: [0, 3] },
      plotOptions: { bar: { columnWidth: '55%', borderRadius: 3 } },
      xaxis: { categories: ms.map(m => [monthName(m.month), `S/ ${m.price.toFixed(2)}`]), labels: { style: small }, axisTicks: { show: false } },
      yaxis: { labels: { style: small, formatter: v => short(v) } },
      tooltip: { ...o.tooltip, shared: true, intersect: false,
        custom: ({ dataPointIndex: i }) => { const m = ms[i]; if (!m) return ''; return `<div style="padding:6px 8px;font-size:12px"><b>${monthName(m.month)}</b> · S/ ${m.price.toFixed(2)} ${tr('per gallon', 'por galón')}<br>${tr('Real profit', 'Ganancia real')}: ${money(m.profit)}<br>${tr('At the first price', 'Al primer precio')}: ${money(m.profit_base)}<br>${tr('The price took', 'El precio se llevó')}: <b>${money(m.profit_base - m.profit)}</b><br>${tr('Fuel', 'Combustible')}: ${money(m.fuel)} · ${whole(m.gallons)} gal</div>`; } } },
    table: { cols: [tr('Month', 'Mes'), tr('Price/gal', 'Precio/gal'), tr('Real profit', 'Ganancia real'), tr('At the first price', 'Al primer precio')],
      rows: ms.map(m => [monthName(m.month), `S/ ${m.price.toFixed(2)}`, money(m.profit), money(m.profit_base)]) },
  };
});

// Other vehicles grouped by Repsol's cost center: BUSES here = a bus plate not registered in Murano.
const othersByCenter = computed(() => {
  const g = {};
  for (const o of data.value.others || []) {
    const raw = String(o.center || '').trim();
    const c = !raw || /^\d+$/.test(raw) ? tr('No cost center', 'Sin centro de costo') : raw === 'BUSES' ? tr('BUSES (not in Murano)', 'BUSES (no registrados en Murano)') : raw;
    g[c] ??= { center: c, amount: 0, plates: [] };
    g[c].amount += Number(o.amount || 0);
    g[c].plates.push(o.plate);
  }
  return Object.values(g).sort((a, b) => b.amount - a.amount);
});

// ---- 2. rhythm
const rhythmView = ref('bars');
// Per bus: gallons OK vs to check, scaled to the bus that loaded most.
const busBars = computed(() => {
  const rows = (data.value.rhythm || []).filter(b => b.n).map(b => {
    const bad = (b.loads || []).filter(l => l.why.length);
    const badGal = bad.reduce((n, l) => n + Number(l.gal || 0), 0);
    const gal = (b.loads || []).reduce((n, l) => n + Number(l.gal || 0), 0);
    // Average days between loads in the range: (last - first) / (loads - 1).
    const ts = (b.loads || []).map(l => dayjs(l.at).valueOf()).sort((x, y) => x - y);
    const avg = ts.length > 1 ? Math.round(((ts[ts.length - 1] - ts[0]) / 86400000 / (ts.length - 1)) * 10) / 10 : null;
    // km per gallon of the bus (merged here, 2026-12-03) and whether it is under the fleet's by more than the limit.
    const y = (data.value.yields || []).find(v => v.bus === b.bus || (b.plate && v.plate === b.plate));
    const fleet = data.value.totals?.km_gal;
    const kmGal = y?.km_gal != null ? Number(y.km_gal) : null;
    return { ...b, gal, badGal, badN: bad.length, avg, kmGal, lowYield: kmGal != null && fleet ? kmGal < fleet * (1 - (lim.value.low_yield || 10) / 100) : false };
  });
  const max = Math.max(1, ...rows.map(r => r.gal));
  return rows.map(r => ({ ...r, wOk: ((r.gal - r.badGal) / max) * 100, wBad: (r.badGal / max) * 100 }));
});
// Horizontal bars on a days axis: each bus every how many days it loads (median), red when it has loads to check.
const gapChart = computed(() => {
  const rows = busBars.value.filter(b => b.gap != null);
  const o = base('bar');
  return {
    series: [{ name: tr('Days between loads', 'Días entre cargas'), data: rows.map(b => ({ x: busName(b.bus), y: b.gap, fillColor: b.badN || b.status === 'anomaly' ? '#d64550' : '#4B49AC' })) }],
    options: { ...o, chart: { ...o.chart, events: { dataPointSelection: (e, c, cfg) => { const b = rows[cfg.dataPointIndex]; if (b) openBus(b); } } },
      states: { active: { filter: { type: 'none' } } },
      plotOptions: { bar: { horizontal: true, barHeight: '70%', borderRadius: 3, dataLabels: { position: 'top' } } },
      dataLabels: { enabled: true, offsetX: 22, style: { fontSize: '14px', fontWeight: 700, colors: ['#252423'] }, formatter: v => `${v} d` },
      xaxis: { title: { text: tr('Every how many days it loads', 'Cada cuántos días carga'), style: { fontSize: '14px', fontWeight: 600 } },
        labels: { style: { fontSize: '14px' }, formatter: v => `${Math.round(v)}` }, min: 0 },
      yaxis: { labels: { style: { fontSize: '14px', fontWeight: 700 } } },
      annotations: { xaxis: [{ x: 2, borderColor: '#15803d', strokeDashArray: 5, label: { text: tr('usual: 2 days', 'lo normal: 2 días'), style: { fontSize: '14px', color: '#fff', background: '#15803d' } } }] },
      grid: { ...(o.grid || {}), padding: { right: 30 } }, legend: { show: false },
      tooltip: { ...o.tooltip, custom: ({ dataPointIndex: i }) => { const b = rows[i]; return b ? `<div style="padding:6px 8px;font-size:14px"><b>Bus ${busName(b.bus)}</b> ${b.plate || ''}<br>${tr('every', 'cada')} ${b.gap} ${tr('days', 'días')} · ${b.n} ${tr('loads', 'cargas')} · ${whole(b.gal)} gal${b.badN ? `<br><b style="color:#b91c1c">${b.badN} ${tr('to check', 'a revisar')}</b>` : ''}<br>${tr('click to see its loads', 'clic para ver sus cargas')}</div>` : ''; } } },
  };
});
// As many columns as needed so every square gets at least 62 px of height (3 lines of 14 px) in the block: no cut text, no scroll.
const sqCols = computed(() => { const rows = Math.max(1, Math.floor((full.value - 30) / 132)); return Math.max(3, Math.ceil(busBars.value.length / rows)); });
const bus = ref({ open: false, title: '', loads: [] });
const openBus = b => { bus.value = { open: true, title: `${tr('Loads of bus', 'Cargas del bus')} ${busName(b.bus)} ${b.plate ? '· ' + b.plate : ''} (${b.n} · ${whole(b.gal)} gal)`, loads: b.loads || [] }; };
const span = computed(() => Math.max(1, dayjs(data.value.to).endOf('day').diff(dayjs(data.value.from).startOf('day'), 'minute')));
const xOf = at => Math.max(0, Math.min(100, (dayjs(at).diff(dayjs(data.value.from).startOf('day'), 'minute') / span.value) * 100));
const dotSize = l => Math.max(6, Math.min(12, Math.round(l.gal / 14)));
const lim = computed(() => data.value.limits || { close_hours: 20, big_gallons: 170, low_yield: 10 });
const whyName = (w, a) => ({
  close: tr(`${a?.hours ?? ''} h after the one before (under ${lim.value.close_hours} h)`, `${a?.hours ?? ''} h después de la anterior (menos de ${lim.value.close_hours} h)`),
  big: tr(`more than ${lim.value.big_gallons} gal`, `más de ${lim.value.big_gallons} gal`),
  idle: tr('fed no departure', 'no alimentó ninguna salida'),
}[w] || w);
const dotTip = l => `${dateTime(l.at)} · ${l.city || ''} · ${l.gal} gal · S/ ${whole(l.amount)}${l.why.length ? ' · ' + l.why.map(w => whyName(w)).join(', ') : ''}`;
const statusName = s => ({ normal: tr('Normal', 'Normal'), anomaly: tr('Check', 'Revisar'), none: tr('No loads', 'Sin cargas') }[s] || s);
const statusTip = b => (b.status === 'none' ? tr('No Repsol loads in the period', 'Sin cargas de Repsol en el período')
  : [b.flags ? tr(`${b.flags} odd loads`, `${b.flags} cargas raras`) : null, b.low_yield ? tr(`burns more: under the fleet's km/gal by more than ${lim.value.low_yield} %`, `consume más: menos km/gal que la flota en más de ${lim.value.low_yield} %`) : null,
    tr(`${b.n} loads, every ${b.gap ?? '—'} days (median), ${whole(b.gallons)} gal`, `${b.n} cargas, cada ${b.gap ?? '—'} días (mediana), ${whole(b.gallons)} gal`)].filter(Boolean).join(' · '));
const rhythmHelp = computed(() => tr(`Each row a bus, each dot a load of Repsol in the period (bigger = more gallons). A bus loads about every 2 days, once per round trip. Red = to check: a load less than ${lim.value.close_hours} h after the one before, more than ${lim.value.big_gallons} gallons, or a load that fed no departure. "Check" also marks a bus that runs fewer km per gallon than the fleet (more than ${lim.value.low_yield} % under). On the right: loads and days between them.`,
  `Cada fila un bus, cada punto una carga de Repsol del período (más grande = más galones). Un bus carga cada 2 días aprox., una vez por vuelta. Rojo = revisar: una carga a menos de ${lim.value.close_hours} h de la anterior, más de ${lim.value.big_gallons} galones, o una carga que no alimentó ninguna salida. "Revisar" también marca un bus que hace menos km por galón que la flota (más de ${lim.value.low_yield} % por debajo). A la derecha: cargas y días entre ellas.`));

// ---- 4. km per gallon (the bus that runs most on its fuel first)
const yieldChart = computed(() => {
  const ys = data.value.yields || [];
  const fleet = data.value.totals?.km_gal;
  const o = hbar(ys.map(y => busName(y.bus)), [{ name: tr('km per gallon', 'km por galón'), data: ys.map(y => y.km_gal) }],
    { colors: [BLUE], labels: v => Number(v).toFixed(1), tooltip: v => `${Number(v).toFixed(2)} km/gal`, height: half.value, labelWidth: 60, offset: 18,
      ranges: fleet ? [{ from: 0, to: fleet * (1 - (lim.value.low_yield || 10) / 100), color: BAD }] : undefined });
  return {
    title: tr('km per gallon of each bus', 'Km por galón de cada bus'),
    help: tr(`The routes' km of each bus's departures ÷ the gallons Repsol loaded for them. More km per gallon = more road for the same fuel. Fleet: ${fleet ?? '—'} km/gal; red = more than ${lim.value.low_yield} % under the fleet.`,
      `Km de ruta de las salidas de cada bus ÷ los galones que Repsol le cargó para ellas. Más km por galón = más camino con el mismo combustible. Flota: ${fleet ?? '—'} km/gal; rojo = más de ${lim.value.low_yield} % por debajo de la flota.`),
    type: 'bar', height: half.value, series: [{ name: tr('km per gallon', 'km por galón'), data: ys.map(y => y.km_gal) }],
    options: { ...o, xaxis: { ...o.xaxis, min: 0 },
      tooltip: { ...o.tooltip, custom: ({ dataPointIndex: i }) => { const y = ys[i]; return y ? `<div style="padding:6px 8px;font-size:12px"><b>${y.bus}</b> · ${y.plate}<br>${y.km_gal} km/gal · ${whole(y.km)} km · ${whole(y.gal)} gal<br>${y.trips} ${tr('departures', 'salidas')} · S/ ${y.per_km} ${tr('per km', 'por km')}</div>` : ''; } } },
    table: { cols: ['Bus', 'km/gal', 'km', 'gal', tr('S/ per km', 'S/ por km')], rows: ys.map(y => [busName(y.bus), y.km_gal, whole(y.km), whole(y.gal), y.per_km]) },
  };
});
void L;
</script>

<style scoped>
.tf { margin-bottom: 0; }
.tf-grid { display: grid; gap: 8px; grid-template-columns: 1fr; margin-top: 8px; }
@media (min-width: 900px) { .tf-grid { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
.tf-box { border: 1px solid rgba(128, 128, 128, 0.14); border-radius: 4px; padding: 6px 10px 4px; min-width: 0; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.07); }
/* Section header as a themed bar (board convention, user 2026-12-04). */
.tf-head { display: flex; align-items: center; gap: 6px; line-height: 22px; margin: -6px -10px 6px; padding: 4px 10px; background: color-mix(in srgb, var(--kt-primary) 10%, #fff); border-radius: 4px 4px 0 0; }
.tf-title { font-weight: 700; font-size: 13px; color: var(--kt-primary); }
.tf-info { opacity: 0.45; font-size: 12px; cursor: help; }
.tf-seg { margin-left: auto; }
.tf-mut { opacity: 0.6; }
.tf-rh { overflow: auto; font-size: 11.5px; }
.tf-rh-row { display: grid; grid-template-columns: 34px 1fr 62px 58px; align-items: center; gap: 6px; height: 16px; }
.tf-rh-bus { font-weight: 600; font-variant-numeric: tabular-nums; }
.tf-rh-line { position: relative; height: 12px; border-bottom: 1px dashed rgba(128, 128, 128, 0.25); }
.tf-dot { position: absolute; top: 50%; transform: translate(-50%, -50%); border-radius: 50%; background: var(--kt-primary); opacity: 0.85; border: 1px solid #fff; }
.tf-dot.bad { background: #d64550; opacity: 1; z-index: 1; }
.tf-rh-n { text-align: right; opacity: 0.7; font-variant-numeric: tabular-nums; white-space: nowrap; }
.tf-st { font-size: 10.5px; padding: 0 6px; border-radius: 8px; text-align: center; cursor: help; white-space: nowrap; }
.tf-st.normal { background: rgba(26, 171, 64, 0.14); color: #15803d; }
.tf-st.anomaly { background: rgba(214, 69, 80, 0.14); color: #b91c1c; }
.tf-st.none { background: rgba(128, 128, 128, 0.12); color: #6b7280; }
.tf-rh-axis { display: flex; justify-content: space-between; margin: 2px 64px 0 40px; font-size: 10.5px; opacity: 0.6; }
.tf-pb { overflow: hidden; font-size: 14px; display: flex; flex-direction: column; }
.tf-pb-key { display: flex; align-items: center; gap: 6px; font-size: 13px; color: #667085; margin-bottom: 4px; }
.tf-pb-key i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; margin-left: 8px; }
.tf-pb-row { display: grid; grid-template-columns: 44px minmax(80px, 1fr) auto; align-items: center; gap: 8px; padding: 2px 4px; cursor: pointer; border-radius: 4px; }
.tf-pb-row:hover { background: color-mix(in srgb, var(--kt-primary) 9%, #fff); }
.tf-pb-bus { font-weight: 700; font-variant-numeric: tabular-nums; }
.tf-pb-track { display: flex; height: 16px; background: #f1f3f6; border-radius: 4px; overflow: hidden; }
.tf-pb-txt { white-space: nowrap; font-variant-numeric: tabular-nums; }
.tf-pb-red { color: #b91c1c; }
.tf-pb i.ok, .tf-pb-key i.ok { background: var(--kt-primary); }
.tf-pb i.bad, .tf-pb-key i.bad { background: #d64550; }
.tf-pb-track i { display: block; height: 100%; }
.tf-mt { font-size: 14px !important; }
.tf-sq-d { font-size: 14px; white-space: nowrap; }
.tf-sq-k { font-size: 14px; font-weight: 700; white-space: nowrap; }
.tf-sq-k.low { color: #b91c1c; text-decoration: underline; }
@media (min-width: 900px) { .tf-rhythm { grid-column: 2; grid-row: 1 / span 2; } }
.tf-sq-grid { flex: 1; min-height: 0; display: grid; grid-auto-rows: 1fr; gap: 4px; }
.tf-sq-warn { position: absolute; top: 1px; right: 4px; font-size: 14px; font-weight: 700; }
.tf-sq { position: relative; border-radius: 6px; padding: 2px 4px; min-width: 0; min-height: 128px; padding: 0 0 2px; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; text-align: center; background: color-mix(in srgb, var(--kt-primary) 10%, #fff); color: var(--kt-primary); cursor: pointer; }
.tf-sq:hover { box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15); }
.tf-sq.bad { background: #fde8ea; color: #b91c1c; }
.tf-sq-bus { font-size: 14px; font-weight: 700; background: var(--kt-primary); color: #fff; border-radius: 6px 6px 0 0; padding: 1px 0; margin-bottom: 2px; }
.tf-sq.bad .tf-sq-bus { background: #d64550; }
.tf-sq-val { font-size: 18px; font-weight: 800; line-height: 22px; white-space: nowrap; }
.tf-sq-val small { font-size: 14px; font-weight: 600; }
.tf-sq-n { font-size: 14px; opacity: 0.8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tf-okc { color: #15803d; }
.tf-list { overflow: auto; }
.tf-list table { width: 100%; border-collapse: collapse; font-size: 12px; font-variant-numeric: tabular-nums; }
.tf-list th { text-align: left; font-weight: 600; color: var(--kt-primary); font-size: 11px; padding: 3px 6px; white-space: nowrap; border-bottom: 1px solid color-mix(in srgb, var(--kt-primary) 30%, #fff); }
.tf-list td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); white-space: nowrap; }
.tf-list .r { text-align: right; }
.tf-why { white-space: normal !important; color: #b91c1c; }
.tf-others { margin-top: 6px; font-size: 11.5px; display: flex; flex-wrap: wrap; gap: 4px 12px; opacity: 0.85; }
/* The method footer (user, 2026-12-04): a soft tint, no side line (convention). */
.tf-method { margin-top: 8px; padding: 6px 10px; border-radius: 8px; background: rgba(75, 73, 172, 0.07); font-size: 11.5px; line-height: 1.45; color: #475467; }
.tf-method b { color: var(--kt-primary); }
</style>
