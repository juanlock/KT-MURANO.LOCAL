<template>
  <!-- Mando operativo on Jelaf's data (the user, 2026-11-26): today and the next 2 days, both directions, what each departure
       has sold by channel, the passengers expected, its projected income, its expenses and the possible profit or loss.
       App\Services\TransportProgramming::outlook. -->
  <div class="md">
    <a-spin :spinning="loading">
      <!-- Which week and which direction (the user, 2026-11-27, for Julio): a date in an earlier week shows that week as it went;
           Lima → Chiclayo and Chiclayo → Lima apart, never only together. -->
      <!-- On the Dashboard these go to its tools line with the others (user's rule, 2026-12-01); the direction is the tools
           line's (no second one here). Outside the Dashboard they stay here with their own direction. -->
      <!-- On the Dashboard the period comes from the date filter (today onwards, user 2026-12-01: "Cobertura" with the same
           structure as the other boards); the week arrows remain only outside it. -->
      <Teleport to="#bt-tools-slot" defer :disabled="true">
        <div v-if="!boardTab" class="md-bar no-print">
          <!-- The arrows say what they do (the user, 2026-11-27). -->
          <a-button size="small" @click="shift(-7)"><LeftOutlined /> {{ L('See last week', 'Ver semana pasada') }}</a-button>
          <a-date-picker v-model:value="pick" size="small" value-format="YYYY-MM-DD" :allow-clear="false" class="md-date" @change="load" />
          <a-button size="small" :disabled="!data.past" @click="shift(7)">{{ L('See next week', 'Ver siguiente semana') }} <RightOutlined /></a-button>
          <span class="md-period">{{ data.past ? L(`Week ${dm(data.from)} – ${dm(data.to)} · as it went`, `Semana ${dm(data.from)} – ${dm(data.to)} · cómo le fue`) : L('Today and the next 2 days', 'Hoy y los próximos 2 días') }}</span>
          <a-button v-if="data.past" size="small" type="link" @click="pick = today; load()">{{ L('Back to today', 'Volver a hoy') }}</a-button>
          <a-segmented v-if="!boardTab" v-model:value="dir" size="small" :options="dirOptions" class="md-dir" />
        </div>
      </Teleport>
      <!-- KPI cards (user, 2026-12-04): the shared TransportStrip, so they look identical to Resumen / Rentabilidad
           (same soft per-metric tint and colour, by label). -->
      <TransportStrip v-if="cards.length" :items="cards" :toggle="false" />
      <!-- The three weeks: today's, the next and the one after -- or, for an earlier date, its week and the two before it.
           Each one per direction; a click opens that week. -->
      <!-- The three weeks as ONE table, full words, beside the projection chart (user, 2026-12-01: "las 3 tablas de arriba
           júntalas... tipo tabla y no uses diminutivos... un gráfico con proyección, dado que es un tablero predictivo"). -->
      <div class="md-top">
        <table class="md-wk">
          <thead>
            <tr>
              <th rowspan="2">{{ L('Week', 'Semana') }}</th>
              <th rowspan="2">{{ L('Dates', 'Fechas') }}</th>
              <th v-for="sd in shownSides" :key="sd.key" :colspan="data.money ? 3 : 2" class="c md-wk-side" :class="'side-' + sd.key">{{ L(sd.en, sd.es) }}</th>
              <th v-if="data.money" rowspan="2" class="r">{{ L('Total result', 'Resultado total') }}</th>
              <th rowspan="2" class="r">{{ L('Sold', 'Vendidos') }}</th>
            </tr>
            <tr>
              <template v-for="sd in shownSides" :key="sd.key + 'h'">
                <th class="r">{{ L('Departures', 'Salidas') }}</th>
                <th class="r">{{ L('At a loss', 'En pérdida') }}</th>
                <th v-if="data.money" class="r">{{ L('Result', 'Resultado') }}</th>
              </template>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(w, i) in data.weeks || []" :key="w.from">
              <td><b>{{ weekName(w, i) }}</b></td>
              <td class="md-wk-d">{{ dm(w.from) }} – {{ dm(w.to) }}</td>
              <template v-for="sd in shownSides" :key="sd.key + w.from">
                <td class="r">{{ w.sides?.[sd.key]?.departures || 0 }}</td>
                <!-- A click shows where the loss is (2026-12-01). -->
                <td class="r" :class="{ 'md-bad': w.sides?.[sd.key]?.loss, 'md-click': w.sides?.[sd.key]?.loss }" @click="w.sides?.[sd.key]?.loss && openLoss(w, i, sd)">{{ w.sides?.[sd.key]?.loss || 0 }}</td>
                <td v-if="data.money" class="r"><b :class="(w.sides?.[sd.key]?.result || 0) < 0 ? 'md-bad' : 'md-good'">{{ signed(w.sides?.[sd.key]?.result || 0) }}</b></td>
              </template>
              <td v-if="data.money" class="r"><b :class="w.result < 0 ? 'md-bad' : 'md-good'">{{ signed(w.result) }}</b></td>
              <td class="r">{{ w.sold }}</td>
            </tr>
          </tbody>
        </table>
        <div class="md-chart"><TransportChartBlock :chart="projChart" /></div>
      </div>
      <!-- Where the loss is (2026-12-01): the departures at a loss of that week and direction. -->
      <a-modal v-model:open="loss.open" :title="loss.title" :footer="null" width="980px">
        <table class="md-wk md-loss-t">
          <thead><tr><th>{{ L('Day', 'Día') }}</th><th>{{ L('Time', 'Hora') }}</th><th>Bus</th><th>{{ L('Service', 'Servicio') }}</th>
            <th class="r">{{ L('Seats', 'Asientos') }}</th><th class="r">{{ L('Sold', 'Vendidos') }}</th><th class="r">{{ L('Expected', 'Esperados') }}</th>
            <th class="r">{{ L('Still to sell', 'Faltan vender') }}</th>
            <template v-if="data.money"><th class="r">{{ L('Income', 'Ingreso') }}</th><th class="r">{{ L('Expenses', 'Egreso') }}</th><th class="r">{{ L('Loss', 'Pérdida') }}</th></template></tr></thead>
          <tbody>
            <tr v-for="(x, k) in loss.rows" :key="k">
              <td>{{ x.day }}</td><td>{{ ampm(x.time) }}</td><td>{{ x.bus || '—' }}</td><td class="md-wk-d">{{ x.tag || '' }}</td>
              <td class="r">{{ x.seats || '—' }}</td><td class="r">{{ x.sold }}</td><td class="r">{{ x.forecast }}</td>
              <td class="r" :class="{ 'md-bad': x.missing > 0 }">{{ x.gone ? L('left', 'ya salió') : (x.missing ?? '—') }}</td>
              <template v-if="data.money"><td class="r">{{ money0(x.income) }}</td><td class="r">{{ money0(x.cost) }}</td><td class="r"><b class="md-bad">−{{ money0(Math.abs(x.result || 0)) }}</b></td></template>
            </tr>
          </tbody>
          <tfoot v-if="data.money"><tr><td colspan="8"><b>Total</b></td><td class="r">{{ money0(loss.rows.reduce((n, x) => n + Number(x.income || 0), 0)) }}</td>
            <td class="r">{{ money0(loss.rows.reduce((n, x) => n + Number(x.cost || 0), 0)) }}</td>
            <td class="r"><b class="md-bad">−{{ money0(Math.abs(loss.rows.reduce((n, x) => n + Number(x.result || 0), 0))) }}</b></td></tr></tfoot>
        </table>
        <div class="md-loss-n">{{ L('Expected = passengers expected when the bus leaves; "still to sell" = tickets missing to cover its expenses.', 'Esperados = pasajeros que se esperan al salir el bus; «faltan vender» = pasajes que faltan para cubrir sus egresos.') }}</div>
      </a-modal>
      <!-- One tab per day (2026-12-01: "que cada día sea un tab, con el nombre del día y su número"). -->
      <div v-if="groups.length > 1" class="md-days">
        <button v-for="g in groups" :key="g.date" type="button" class="md-dtab" :class="{ on: g.date === curDay }" @click="dayPick = g.date">
          {{ g.label }}<span class="md-dtab-n" :class="{ bad: g.sides.some(s => s.loss) }">{{ g.count }}</span>
        </button>
      </div>
      <!-- The table (the user, 2026-11-27): soft Power BI colours (navy / orange only on the tabs), seats centred, "Pasajes
           vendidos por medio" and "Egresos" as groups with their columns, the estimated profit / loss last, a loss row on 10 % red. -->
      <div class="md-wrap">
        <table class="md-t">
          <thead>
            <tr>
              <th rowspan="2">{{ L('Time', 'Hora') }}</th>
              <th rowspan="2">Bus</th>
              <th rowspan="2" class="c">{{ L('Seats', 'Asien.') }}</th>
              <th :colspan="channelKeys.length + 1" class="c md-g-sold">{{ L('Tickets sold by channel', 'Pasajes vendidos por medio') }}</th>
              <!-- The two columns follow the day shown (user, 2026-12-03): a day gone = "Se esperaba" vs "Viajaron"; today and
                   ahead = "Se espera" and "Faltan vender". Each number with its occupancy (% of the bus's seats). -->
              <th rowspan="2" class="c" :title="dayPast ? L('The usual passengers of that weekday and hour (the base of the projection), up to the bus\'s seats; the % is of its seats.', 'Los pasajeros habituales de ese día de la semana y esa hora (la base de la proyección), hasta los asientos del bus; el % es de sus asientos.') : L('Passengers expected when it leaves (what is sold + the 2026 sales curve), up to the bus\'s seats; the % is of its seats.', 'Pasajeros que se esperan al salir (lo vendido + la curva de ventas de 2026), hasta los asientos del bus; el % es de sus asientos.')">{{ dayPast ? L('Was expected', 'Se esperaba') : L('Expected', 'Se espera') }}</th>
              <th rowspan="2" class="c" :title="dayPast ? L('Passengers who travelled; the % is of its seats; green = as expected or more, red = fewer.', 'Pasajeros que viajaron; el % es de sus asientos; verde = lo esperado o más, rojo = menos.') : L('Tickets still to sell to cover its expenses', 'Pasajes que faltan vender para cubrir sus egresos')">{{ dayPast ? L('Travelled', 'Viajaron') : L('To sell', 'Faltan vender') }}</th>
              <template v-if="data.money">
                <!-- The standard money groups (2026-11-27, lib/moneyColumns.js): Ingresos then Egresos. -->
                <th :colspan="INCOME_COLS.length + 1" class="c md-g-inc" :title="data.past ? '' : L('Projected: expected passengers × its ticket price; parcels and excess are not projected', 'Proyectado: esperados × el precio de su pasaje; encomiendas y excesos no se proyectan')">{{ L('Income', 'Ingresos') }}</th>
                <th :colspan="costCols.length + 1" class="c md-g-cost" :title="L('What this trip will spend: the average of its route over the last 30 days', 'Lo que gastará este viaje: el promedio de su ruta en los últimos 30 días')">{{ L('Expenses', 'Egresos') }}</th>
                <th rowspan="2" class="r md-res" :title="L('Estimated: income − expenses', 'Estimada: ingresos − egresos')">{{ L('Profit /', 'Ganancia /') }}<br>{{ L('Loss', 'Pérdida') }}</th>
              </template>
            </tr>
            <tr>
              <th v-for="k in channelKeys" :key="k" class="c md-sub md-g-sold">{{ chName(k) }}</th>
              <th class="c md-sub md-g-sold">Total</th>
              <template v-if="data.money">
                <th v-for="c in INCOME_COLS" :key="c.key" class="r md-sub md-g-inc" :title="L(c.en, c.es)">{{ L(c.en, c.short || c.es) }}</th>
                <th class="r md-sub md-g-inc">Total</th>
                <th v-for="k in costCols" :key="k.key" class="r md-sub md-g-cost">
                  <!-- Fuel is typed by hand (the user, 2026-11-27): AuraSoft has no fuel, only Mayte's own Excel. -->
                  <a-tooltip v-if="k.key === 'fuel'" :title="FUEL_HELP"><span>{{ L(k.en, k.es) }} <InfoCircleOutlined /></span></a-tooltip>
                  <!-- No real data for this kind yet (2026-11-27): 0 with what is missing. -->
                  <a-tooltip v-else-if="colEmpty(k)" :title="noDataHelp(k.key, es)"><span class="md-nodata">{{ L(k.en, k.es) }}</span></a-tooltip>
                  <template v-else>{{ L(k.en, k.es) }}</template>
                </th>
                <th class="r md-sub md-g-cost">Total</th>
              </template>
            </tr>
          </thead>
          <tbody>
            <template v-for="g in groups.filter(x => groups.length < 2 || x.date === curDay)" :key="g.date">
              <tr v-if="groups.length < 2" class="md-day"><td :colspan="colCount">{{ g.label }} <small>· {{ g.count }} {{ L('departures', 'salidas') }}</small></td></tr>
              <template v-for="sg in g.sides" :key="g.date + sg.key">
              <!-- Each direction of the day with its own result (the user, 2026-11-27: Julio sees each route apart). -->
              <!-- Each direction apart: a space, then its shaded heading (user, 2026-12-01: "no es digerible en uno"). -->
              <tr v-if="dir === 'all' && sg.key !== g.sides[0].key" class="md-gap"><td :colspan="colCount" /></tr>
              <tr v-if="dir === 'all'" class="md-side" :class="'side-' + sg.key"><td :colspan="colCount - (data.money ? 1 : 0)">{{ L(sideOf(sg.key).en, sideOf(sg.key).es) }} <small>· {{ sg.rows.length }} {{ L('departures', 'salidas') }} · {{ sg.loss }} {{ L('at a loss', 'en pérdida') }}</small></td>
                <td v-if="data.money" class="r"><b :class="sg.result < 0 ? 'md-neg' : 'md-pos'">{{ signed(sg.result, false) }}</b></td></tr>
              <tr v-for="r in sg.rows" :key="g.date + r.time + r.side + r.route" :class="{ 'md-loss': r.result != null && r.result < 0 }">
                <td class="md-time">{{ ampm(r.time) }}</td>
                <td><span :class="{ 'md-tent': r.bus_from === 'base' }">{{ r.bus || '—' }}</span> <small v-if="r.tag" class="md-tag">{{ r.tag }}</small></td>
                <td class="c">{{ r.seats || '—' }}</td>
                <td v-for="k in channelKeys" :key="k" class="c md-ch">{{ r.channels?.[k]?.n || '' }}</td>
                <td class="c"><b>{{ r.sold }}</b></td>
                <!-- a day gone: what was expected, and who travelled (green = as expected or more, red = fewer) -->
                <template v-if="dayPast">
                  <td class="c nw">{{ r.expected_was ?? '—' }}<small v-if="r.seats && r.expected_was != null" class="md-pct">{{ pct(r.expected_was, r.seats) }}</small></td>
                  <td class="c nw" :class="r.expected_was == null ? '' : (r.sold >= r.expected_was ? 'md-real' : 'md-short')"
                    :title="L(`${r.sold} travelled on ${r.seats || '?'} seats`, `Viajaron ${r.sold} en ${r.seats || '?'} asientos`)">{{ r.sold }}<small v-if="r.seats" class="md-pct">{{ pct(r.sold, r.seats) }}</small></td>
                </template>
                <!-- today and ahead: what is expected and the tickets missing to cover its expenses (a departure of today already
                     gone shows who travelled, in green) -->
                <template v-else>
                  <td class="c nw" :class="{ 'md-real': r.gone }" :title="r.gone ? L(`Already left: ${r.forecast} travelled on ${r.seats || '?'} seats`, `Ya salió: viajaron ${r.forecast} en ${r.seats || '?'} asientos`) : L(`Expected ${r.forecast} on ${r.seats || '?'} seats`, `Se esperan ${r.forecast} en ${r.seats || '?'} asientos`)">{{ r.forecast }}<small v-if="r.seats" class="md-pct">{{ pct(r.forecast, r.seats) }}</small><span v-if="r.over" class="md-over" :title="L(`About ${r.over} more passengers than seats: reinforce`, `Unos ${r.over} pasajeros más que asientos: reforzar`)">↑{{ r.over }}</span></td>
                  <td class="c" :class="{ 'md-miss': r.missing > 0 }">{{ r.gone ? '—' : (r.missing == null ? '—' : (r.missing || '✓')) }}</td>
                </template>
                <template v-if="data.money">
                  <td v-for="c in INCOME_COLS" :key="c.key" class="r md-cost">{{ r.income == null ? '—' : money0(r.income_parts?.[c.key]) }}</td>
                  <td class="r md-cost-t">{{ r.income == null ? '—' : money0(r.income) }}</td>
                  <td v-for="k in costCols" :key="k.key" class="r md-cost" :class="k.key === 'fuel' && r.costs ? fuelCls(r.fuel_src || 'estimated') : ''" :title="k.key === 'fuel' && r.costs ? fuelTip(r.fuel_src || 'estimated') : ''">{{ costOf(r, k) }}</td>
                  <td class="r md-cost-t">{{ r.cost == null ? '—' : money0(r.cost) }}</td>
                  <td class="r"><b v-if="r.result != null" :class="r.result < 0 ? 'md-neg' : 'md-pos'">{{ r.result < 0 ? '−' : '+' }}{{ money0(Math.abs(r.result)) }}</b><span v-else>—</span></td>
                </template>
              </tr>
              </template>
            </template>
            <tr v-if="!rows.length"><td :colspan="colCount" class="md-empty">{{ L('No departures in these days yet.', 'Aún no hay salidas en estos días.') }}</td></tr>
          </tbody>
          <tfoot v-if="rows.length">
            <tr>
              <td colspan="2">Total</td>
              <td class="c">{{ s.seats }}</td>
              <td v-for="k in channelKeys" :key="k" class="c">{{ s.channels?.[k] || 0 }}</td>
              <td class="c">{{ s.sold }}</td>
              <td class="c">{{ dayPast ? dayTot.expected : s.forecast }}</td>
              <td class="c">{{ dayPast ? dayTot.sold : s.missing }}</td>
              <template v-if="data.money">
                <td v-for="c in INCOME_COLS" :key="c.key" class="r">{{ money0(rows.reduce((n, r) => n + Number(r.income_parts?.[c.key] || 0), 0)) }}</td>
                <td class="r">{{ money0(s.income) }}</td>
                <td v-for="k in costCols" :key="k.key" class="r" :class="k.key === 'fuel' ? fuelKmSumCls(fuelValRows, rows.reduce((n, r) => n + costRaw(r, k), 0)) : ''">{{ money0(rows.reduce((n, r) => n + costRaw(r, k), 0)) }}</td>
                <td class="r">{{ money0(s.cost) }}</td>
                <td class="r"><b :class="s.result < 0 ? 'md-neg' : 'md-pos'">{{ signed(s.result) }}</b></td>
              </template>
            </tr>
          </tfoot>
        </table>
      </div>
      <FuelLegend toggle v-if="data.money" />
    </a-spin>
  </div>
</template>

<script setup>
import { computed, inject, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import { LeftOutlined, RightOutlined, InfoCircleOutlined } from '@ant-design/icons-vue';
import TransportChartBlock from './TransportChartBlock.vue';
import TransportStrip from './TransportStrip.vue';
import { BLUE, GRAY, useTransportCharts } from '../lib/transportCharts';
import { noDataHelp } from '../lib/transportNoData';
import { INCOME_COLS } from '../lib/moneyColumns';
import { fuelCls, fuelTip, fuelKmSumCls } from '../lib/fuelSource';
import FuelLegend from './FuelLegend.vue';
import http from '../lib/http';
import { fuelMode, fuelParam } from '../lib/fuelMode';
import { useUiStore } from '../stores/ui';

const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (e, s) => (es.value ? s : e);
const props = defineProps({ range: { type: Array, default: null } });
const data = ref({ rows: [], summary: {}, money: false, daily: [] });
const loading = ref(false);
const today = dayjs().format('YYYY-MM-DD');
// The date asked for: in this week or later = today and the next days; in an earlier week = that week as it went.
const pick = ref(today);
// On the Dashboard the table is the filter's period, never before today (Cobertura's own periods, 2026-12-01).
// From this week's Monday at the earliest (2026-12-02: "Esta semana" = Monday to Sunday, earlier days as they went).
const thisMonday = dayjs().subtract((dayjs().day() + 6) % 7, 'day').format('YYYY-MM-DD');
const filterFrom = computed(() => (props.range?.[0] && props.range[0] >= thisMonday ? props.range[0] : today));
const filterDays = computed(() => {
  const to = props.range?.[1];
  if (!to || to < today) return 3;
  return Math.max(1, Math.min(35, dayjs(to).diff(dayjs(filterFrom.value), 'day') + 1));
});
watch(fuelMode, () => load());
async function load() {
  loading.value = true;
  const q = boardTab ? { days: filterDays.value, from: filterFrom.value } : { days: 3, ...(pick.value < today ? { start: pick.value } : {}) };
  try { data.value = await http.get('transport/programming/outlook', { ...q, ...fuelParam() }); } catch (e) { /* the board shows empty */ }
  loading.value = false;
}
// The day tab shown (the first day of the period until another is picked).
const dayPick = ref(null);
// Today's tab first when the period includes it (2026-12-02), else the period's first day.
const curDay = computed(() => (groups.value.some(g => g.date === dayPick.value) ? dayPick.value
  : (groups.value.some(g => g.date === today) ? today : groups.value[0]?.date)));
// The departures at a loss of a week and direction (the modal).
const loss = ref({ open: false, title: '', rows: [] });
function openLoss(w, i, sd) {
  loss.value = { open: true, rows: w.sides?.[sd.key]?.losses || [],
    title: `${L('Departures at a loss', 'Salidas en pérdida')} · ${weekName(w, i)} (${dm(w.from)} – ${dm(w.to)}) · ${L(sd.en, sd.es)}` };
}
onMounted(load);
watch(() => props.range, () => { if (boardTab) load(); });
// ‹ › a week at a time, from the week shown (never past the current one).
function shift(n) {
  const base = data.value.past ? data.value.from : today;
  const d = dayjs(base).add(n, 'day').format('YYYY-MM-DD');
  pick.value = d > today ? today : d;
  load();
}
function openWeek(w) {
  if (w.from > today) return;
  pick.value = w.from <= today && w.to >= today ? today : w.from;
  load();
}

// The direction (2026-11-27): both, each one under its own heading with its result, or only one.
import { boardDir } from '../lib/boardDirection';
const SIDES = [{ key: 'lima', en: 'Lima → Chiclayo', es: 'Lima → Chiclayo' }, { key: 'chiclayo', en: 'Chiclayo → Lima', es: 'Chiclayo → Lima' }];
const sideOf = k => SIDES.find(x => x.key === k) || SIDES[0];
// The direction is the boards' shared one (lib/boardDirection, 2026-12-01): picked here or in the tab bar.
const dir = boardDir;
// On the Dashboard (2026-12-01): its open board decides whether the week buttons are on the tools line.
const boardTab = inject('boardTab', null);
const inBoard = computed(() => !!boardTab && boardTab.value === 'transport_outlook');
const dirOptions = computed(() => [{ value: 'all', label: L('Both', 'Ambas') }, ...SIDES.map(x => ({ value: x.key, label: L(x.en, x.es) }))]);
const weekName = (w, i) => {
  if (!data.value.past) return [L('This week', 'Esta semana'), L('Next week', 'Próxima semana'), L('The week after', 'Subsiguiente')][i];
  return w.from === data.value.from ? L('Chosen week', 'Semana elegida') : (i === 0 ? L('Two weeks before', 'Dos semanas antes') : L('Week before', 'Semana anterior'));
};
// The week table's direction columns follow the direction picked (2026-12-01).
const shownSides = computed(() => SIDES.filter(x => dir.value === 'all' || dir.value === x.key));
// Projection (2026-12-01, "es un tablero predictivo"): day by day over the three weeks, the seats sold so far, the passengers
// expected when each day's buses leave (the 2026 sales curve) and the seats offered. One axis: passengers.
const { base, small, tr: trc } = useTransportCharts();
const DOW = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
const projChart = computed(() => {
  const ds = (data.value.daily || []).map(d => (dir.value === 'all' ? d : { ...d, ...(d.sides?.[dir.value] || { sold: 0, forecast: 0, seats: 0 }) }));
  const o = base('bar');
  return {
    title: trc('Passengers: sold so far and expected', 'Pasajeros: vendidos a hoy y esperados'),
    help: trc('Each day of the three weeks: dark = seats sold so far; light = passengers expected when the buses leave (how 2026 sold); line = seats offered. Where the light bar stays far under the line, that day needs a push (price, marketing) or fewer buses.',
      'Cada día de las tres semanas: oscuro = asientos vendidos a hoy; claro = pasajeros que se esperan cuando salgan los buses (cómo vendió 2026); línea = asientos ofrecidos. Donde la barra clara queda muy por debajo de la línea, ese día necesita empuje (precio, marketing) o menos buses.'),
    type: 'line', height: 190,
    series: [
      { name: trc('Sold so far', 'Vendidos a hoy'), type: 'column', data: ds.map(d => d.sold) },
      { name: trc('Expected', 'Esperados'), type: 'column', data: ds.map(d => Math.max(0, d.forecast - d.sold)) },
      { name: trc('Seats offered', 'Asientos ofrecidos'), type: 'line', data: ds.map(d => d.seats) },
    ],
    options: { ...o, chart: { ...(o.chart || {}), stacked: true }, colors: [BLUE, '#9cc3f5', GRAY], stroke: { width: [0, 0, 2], dashArray: [0, 0, 4] }, markers: { size: 0 },
      plotOptions: { bar: { columnWidth: '70%', borderRadius: 2 } }, legend: { show: true, position: 'top', fontSize: '11px' },
      xaxis: { categories: ds.map(d => [DOW[dayjs(d.date).day()], dayjs(d.date).format('DD/MM')]), labels: { style: small, rotate: 0, hideOverlappingLabels: true }, axisTicks: { show: false } },
      yaxis: { labels: { style: small } },
      tooltip: { ...o.tooltip, shared: true, intersect: false } },
    table: { cols: [trc('Day', 'Día'), trc('Sold', 'Vendidos'), trc('Expected', 'Esperados'), trc('Seats', 'Asientos')],
      rows: ds.map(d => [dayjs(d.date).format('DD/MM'), d.sold, d.forecast, d.seats]) },
  };
});
const signed = (v, cur = true) => `${Number(v || 0) < 0 ? '−' : '+'}${cur ? 'S/ ' : ''}${money0(Math.abs(Number(v || 0)))}`;

// KPI cards of the period shown (user, 2026-12-04): all from the outlook data, in the board theme.
const cards = computed(() => {
  const sm = s.value || {};
  const occ = sm.seats ? Math.round(((dayPast.value ? dayTot.value.sold : sm.forecast) / sm.seats) * 100) : null;
  const lossN = rows.value.filter(r => r.result != null && r.result < 0).length;
  const out = [
    { label: L('Departures', 'Salidas'), value: rows.value.length },
    { label: L('Sold so far', 'Vendidos a hoy'), value: sm.sold ?? 0 },
    { label: dayPast.value ? L('Travelled', 'Viajaron') : L('Expected', 'Esperados'), value: (dayPast.value ? dayTot.value.sold : sm.forecast) ?? 0 },
    { label: L('Expected occupancy', 'Ocupación esperada'), value: occ == null ? '—' : `${occ} %`, level: occ == null ? null : (occ < 60 ? 'warn' : 'ok') },
  ];
  if (data.value.money) {
    out.push({ label: L('At a loss', 'En pérdida'), value: lossN, level: lossN ? 'bad' : 'ok', note: `${L('of', 'de')} ${rows.value.length}` });
    out.push({ label: L('Projected result', 'Resultado proyectado'), value: signed(sm.result || 0), level: (sm.result || 0) < 0 ? 'bad' : 'ok' });
  } else {
    out.push({ label: L('To sell', 'Faltan vender'), value: sm.missing ?? 0 });
  }
  return out;
});

const rows = computed(() => (data.value.rows || []).filter(r => dir.value === 'all' || r.side === dir.value));
const s = computed(() => (dir.value === 'all' ? data.value.summary : data.value.summary?.sides?.[dir.value]) || {});
// Agency first, then the online channels. PeruBus is not a sales channel (Daniel, 2026-12-01: another interprovincial
// company whose terminal Turismo used to board at): shown only if some sale ever comes with that name.
const CH = { Agencia: ['Agency', 'Agencia'], Web: ['Web', 'Web'], RedBus: ['RedBus', 'RedBus'], Kupos: ['Kupos', 'Kupos'], PeruBus: ['PeruBus', 'PeruBus'], Kiosco: ['Kiosk', 'Kiosco'], Carritoc: ['Carritoc', 'Carritoc'] };
const chName = k => L(...(CH[k] || [k, k]));
// "CHICLAYO → LIMA" -> "CIX → LIM" so the table fits one screen (the full name on hover).
const CODES = { LIMA: 'LIM', CHICLAYO: 'CIX', TRUJILLO: 'TRU', CHEPEN: 'CHE', 'CHEPÉN': 'CHE' };
const shortRoute = r => String(r || '').split('→').map(x => CODES[x.trim()] || x.trim().slice(0, 3)).join(' → ');
const channelKeys = computed(() => {
  const seen = new Set(Object.keys(s.value.channels || {}));
  return Object.keys(CH).filter(k => seen.has(k) || ['Agencia', 'Web'].includes(k));
});
// The expenses of a departure by kind (TransportProfit's, averaged per route); the small ones together in "Otros".
const costCols = [
  { key: 'fuel', en: 'Fuel', es: 'Comb.', keys: ['fuel'] },
  { key: 'tolls', en: 'Tolls', es: 'Peajes', keys: ['tolls'] },
  { key: 'payroll', en: 'Staff', es: 'Personal', keys: ['payroll', 'staff'] },
  { key: 'depreciation', en: 'Deprec.', es: 'Deprec.', keys: ['depreciation'] },
  { key: 'other', en: 'Other', es: 'Otros', keys: ['maintenance', 'agency', 'meals'] },
];
const FUEL_HELP = computed(() => L('Fuel: blue = validated with Repsol\'s fleet card loads of the bus (Integración -> Combustible Repsol); red = typed by hand or calculated: a departure without loads uses its bus\'s cost per km × the route\'s km, and the coming days the route\'s average of the last 30 days.',
  'Combustible: azul = validado con las cargas de la tarjeta Repsol del bus (Integración -> Combustible Repsol); rojo = digitado a mano o calculado: una salida sin cargas usa el costo por km de su bus × los km de la ruta, y los próximos días el promedio de la ruta en los últimos 30 días.'));
// A cost column with nothing in any row = no data for it yet (shown 0 with its helper).
const colEmpty = k => !rows.value.some(r => costRaw(r, k) > 0);
const costRaw = (r, k) => k.keys.reduce((n, x) => n + Number(r.costs?.[x] || 0), 0);
const costOf = (r, k) => (r.costs ? money0(costRaw(r, k)) : '—');
// Fuel validated with Repsol (blue) or typed / projected (red), 2026-11-30.
const fuelValRows = computed(() => rows.value.reduce((n, r) => n + (r.fuel_src === 'per_km' ? Number(r.costs?.fuel || 0) : 0), 0));
// The day on screen is already gone (a past week picked, or a day before today): "Se esperaba / Viajaron" (2026-12-03).
const dayPast = computed(() => !!data.value.past || (!!curDay.value && !!data.value.today && curDay.value < data.value.today));
const dayTot = computed(() => rows.value.filter(r => r.date === curDay.value)
  .reduce((t, r) => ({ expected: t.expected + Number(r.expected_was || 0), sold: t.sold + Number(r.sold || 0) }), { expected: 0, sold: 0 }));
// Hora, Bus, Asien., the channels + Total, and the day's two columns (Se esperaba / Viajaron or Se espera / Faltan vender)
const colCount = computed(() => 6 + channelKeys.value.length + (data.value.money ? 3 + INCOME_COLS.length + costCols.length : 0));
// Per day, and inside each day per direction (Lima → Chiclayo first) with its subtotal.
const groups = computed(() => {
  const out = [];
  for (const r of rows.value) {
    let g = out.find(x => x.date === r.date);
    if (!g) { g = { date: r.date, label: r.day, count: 0, sides: [] }; out.push(g); }
    let sg = g.sides.find(x => x.key === r.side);
    if (!sg) { sg = { key: r.side, rows: [], loss: 0, result: 0 }; g.sides.push(sg); }
    sg.rows.push(r);
    sg.loss += r.result != null && r.result < 0 ? 1 : 0;
    sg.result += Number(r.result || 0);
    g.count++;
  }
  out.forEach(g => g.sides.sort((a, b) => (a.key === 'lima' ? 0 : 1) - (b.key === 'lima' ? 0 : 1)));
  return out;
});
const ampm = t => (t ? dayjs(`2000-01-01 ${t}`).format('h:mm A') : '');
const pct = (a, b) => (b ? `${Math.round((a / b) * 100)} %` : '');
const dm = d => dayjs(d).format('DD/MM');
const money0 = v => Number(v || 0).toLocaleString('es-PE', { maximumFractionDigits: 0 });

</script>

<style scoped>
/* Power BI-like soft colours (2026-11-27: navy and orange only on the tabs). */
/* The week table + projection chart (2026-12-01). */
.md-top { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 10px; margin-bottom: 8px; align-items: start; }
.md-top .md-wk { width: auto; }
@media (max-width: 1100px) { .md-top { grid-template-columns: 1fr; } }
.md-wk { width: 100%; border-collapse: collapse; font-size: 12px; font-variant-numeric: tabular-nums; border: 1px solid #e1e4e8; }
.md-wk th { background: #f3f4f6; font-weight: 700; padding: 3px 6px; text-align: left; white-space: nowrap; border-bottom: 1px solid #e1e4e8; }
.md-wk th.md-wk-side { background: #e8eef8; color: #12239e; text-align: center; }
.md-wk td { padding: 3px 6px; border-bottom: 1px solid #f0f1f3; white-space: nowrap; }
.md-wk th.r, .md-wk td.r { text-align: right; }
.md-wk-d { color: #667085; }
.md-chart { border: 1px solid #e1e4e8; border-radius: 8px; padding: 2px 6px; min-width: 0; }
.md-click { cursor: pointer; text-decoration: underline dotted; font-weight: 700; }
.md-click:hover { background: #fde8e9; }
.md-loss-t { width: 100%; }
.md-loss-t tfoot td { background: #f3f2f1; padding: 4px 6px; }
.md-loss-n { font-size: 11.5px; color: #605e5c; margin-top: 6px; }
/* Day tabs, Power BI style (2026-12-01): light grey strip, the open day white with a blue line. */
.md-days { display: flex; gap: 2px; flex-wrap: nowrap; overflow-x: auto; background: #f3f2f1; border: 1px solid #e1dfdd; border-bottom: 0; border-radius: 8px 8px 0 0; padding: 4px 4px 0; }
.md-dtab { flex: none; white-space: nowrap; border: 0; background: transparent; padding: 5px 12px; font-size: 12.5px; color: #605e5c; cursor: pointer; border-radius: 6px 6px 0 0; font-weight: 600; }
.md-dtab:hover { background: #e9e7e5; color: #252423; }
.md-dtab.on { background: #fff; color: #118dff; box-shadow: inset 0 -3px 0 #118dff; }
.md-dtab-n { margin-left: 6px; font-size: 10.5px; padding: 0 6px; border-radius: 8px; background: #e1dfdd; color: #252423; }
.md-dtab-n.bad { background: #d64550; color: #fff; }
.md-days + .md-wrap { border-radius: 0 0 8px 8px; }
/* Power BI theme colours on the table groups (2026-12-01). */
/* Sober palette (user, 2026-12-01: "sigue sin agradarme la combinación de colores"): navy header with white text, light-grey
   sub-header, the group's colour only as a thin line; white rows with a soft zebra; a loss marked on its figure, not the row. */
/* Colours by what the figure is (user, 2026-12-01): blue = normal, green = profit / income, red = loss / expenses;
   no vertical lines anywhere. */
.md-t thead th { background: #d6e4f7 !important; color: #0b3d80 !important; font-size: 13px !important; padding: 6px 5px !important; border: 0 !important; }
.md-t thead tr:nth-child(2) th { top: 33px !important; font-size: 12px !important; font-weight: 600 !important; background: #e8f0fb !important; }
.md-t th.md-g-inc, .md-t thead tr:nth-child(2) th.md-g-inc { background: #d4efdc !important; color: #11692d !important; }
.md-t th.md-g-cost, .md-t thead tr:nth-child(2) th.md-g-cost { background: #f9dcdc !important; color: #a42121 !important; }
.md-t td { color: #1d3f72; }
.md-t tbody tr:nth-child(even) td { background: #f7faff; }
.md-t tbody tr.md-loss td { background: transparent !important; }
.md-t tbody tr:hover td { background: #eaf2fd !important; }
.md-t .md-pos { color: #12873a !important; }
.md-t .md-neg { color: #c62828 !important; }
.md-side td { background: #e3ecf9 !important; color: #0b3d80 !important; border: 0; }
.md-days { background: #e8f0fb !important; }
.md-dtab.on { color: #0b3d80 !important; box-shadow: inset 0 -3px 0 #1f6fd1 !important; }
.md-wk th, .md-wk thead tr:nth-child(2) th { background: #d6e4f7 !important; color: #0b3d80 !important; border: 0 !important; }
.md-wk th.md-wk-side { background: #c3d7f2 !important; color: #0b3d80 !important; border-left: 0 !important; }
.md-wk td { color: #1d3f72; }
.md-wk td.md-bad, .md-wk .md-bad, .md-t .md-bad, .md-t .md-miss { color: #c62828 !important; }
.md-wk .md-good { color: #12873a !important; }
.md-wk th { background: #f3f2f1; color: #252423; }
.md-wk th.md-wk-side { background: #e6f1fc; color: #12239e; }
.md-wrap { overflow: auto; max-height: calc(100vh - 330px); border: 1px solid #e1e4e8; border-radius: 8px; }
.md-t { width: 100%; border-collapse: collapse; font-size: 11.5px; color: #252423; }
.md-t thead th { position: sticky; top: 0; background: #f3f4f6; color: #252423; font-weight: 600; font-size: 12px; font-weight: 700; padding: 5px 3px; text-align: left; white-space: nowrap; z-index: 1; border-bottom: 1px solid #e1e4e8; }
.md-t thead tr:nth-child(2) th { top: 29px; font-weight: 500; font-size: 11px; }
.md-t th.r, .md-t td.r { text-align: right; }
.md-t th.c, .md-t td.c { text-align: center; }
.md-t th.md-g-sold { background: #e8f2fe; color: #0b5cad; }
.md-t th.md-g-cost { background: #fdeee8; color: #a5401a; }
.md-t th.md-g-inc { background: #eaf7ee; color: #1f7a45; }
.md-t td { padding: 1px 3px; border-bottom: 1px solid #f0f1f3; white-space: nowrap; font-variant-numeric: tabular-nums; line-height: 1.35; }
/* Each direction apart (2026-12-01): a space, then a shaded heading. */
.md-gap td { height: 8px; padding: 0; background: #fff !important; border: 0; }
.md-side td { background: #dfe7f5 !important; color: #12239e; font-weight: 700; padding: 3px 8px; border-top: 1px solid #c3d0e8; }
.md-side small { color: #5b6b82; font-weight: 500; }
.md-t tbody tr:hover td { background: #f5f8fc; }
.md-t tbody tr.md-loss td { background: rgba(214, 69, 80, 0.1); }
.md-t tbody tr.md-loss:hover td { background: rgba(214, 69, 80, 0.16); }
.md-day td { background: #f3f6fb !important; color: #12239e; font-weight: 700; padding: 6px 8px; }
.md-day small { color: #8a94a6; font-weight: 500; }
.md-time { font-weight: 700; color: #252423; }
.md-route { font-size: 11.5px; }
.md-tent { color: #8a94a6; font-style: italic; }
.md-tag { color: #8a94a6; font-size: 11px; }
.md-ch { color: #605e5c; }
.md-cost { color: #605e5c; }
.md-cost-t { font-weight: 600; }
.md-pct { color: #98a2b3; font-size: 11px; margin-left: 5px; }
/* a departure already gone: the passengers who travelled, not a forecast (2026-12-03) */
.md-real { color: #12873a; font-weight: 600; }
.md-short { color: #c62828; font-weight: 600; }
.nw { white-space: nowrap; }
.md-over { margin-left: 5px; color: #e66c37; font-weight: 700; font-size: 11px; cursor: help; }
.md-miss { color: #d64550; font-weight: 700; }
.md-neg { color: #d64550; }
.md-pos { color: #1aab40; }
.md-t tfoot td { position: sticky; bottom: 0; background: #eef1f5; font-weight: 700; padding: 6px 8px; border-top: 2px solid #d0d5dd; }
.md-empty { text-align: center; color: #98a2b3; padding: 24px; }
.md-weeks { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-bottom: 8px; }
.md-week { border: 1px solid #e1e4e8; border-radius: 8px; padding: 6px 10px; background: #fbfcfe; }
.md-week-h { font-size: 12.5px; color: #12239e; }
.md-week-h span { color: #8a94a6; margin-left: 4px; }
.md-week-b { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 12px; color: #475467; margin-top: 2px; }
.md-week-n { font-size: 10.5px; color: #98a2b3; margin-top: 2px; }
.md-bad { color: #d64550; }
.md-good { color: #1aab40; }
@media (max-width: 900px) { .md-weeks { grid-template-columns: 1fr; } }.md-bar { display: flex; align-items: center; gap: 6px; margin-bottom: 8px; flex-wrap: wrap; }
.md-date { width: 130px; }
.md-period { font-size: 12.5px; color: #12239e; font-weight: 600; margin-left: 6px; }
.md-dir { margin-left: auto; }
.md-week { cursor: pointer; }
.md-week.on { border-color: #118dff; background: #eef5ff; }
.md-week-t { color: #605e5c; font-size: 11.5px; margin-left: 6px; }
.md-week-s { display: flex; gap: 10px; font-size: 12px; color: #475467; align-items: baseline; }
.md-week-s.dim { opacity: .35; }
.md-week-r { font-weight: 600; color: #252423; min-width: 108px; }
.md-week-s b { margin-left: auto; }
.md-side td { background: #fafbfc !important; color: #252423; font-weight: 700; font-size: 11.5px; padding: 4px 8px 4px 16px; border-bottom: 1px solid #e1e4e8; }
.md-side small { color: #8a94a6; font-weight: 500; }
.md-t .md-hand { color: #d64550 !important; font-weight: 600; }
.md-t th.md-hand { cursor: help; }
.md-nodata { cursor: help; color: #98a2b3; border-bottom: 1px dotted #98a2b3; }

/* KPI cards: now the shared TransportStrip (same look as Resumen / Rentabilidad); no local card styles. */

/* Board theme palette for Cobertura (user, 2026-12-04): same --kt colours as Resumen / Rentabilidad / Indicadores.
   Appended last so it overrides the earlier hard-coded blues without touching each one. */
/* Same money-group palette as Rentabilidad (pp-std) (user, 2026-12-04): neutral header, Ingresos blue, Egresos red.
   In Rentabilidad: Ingresos = --kt-primary-soft 28% / #1d4e9e, Egresos = --kt-danger 16% / #8a2a2e. */
.md-t thead th { background: #fff !important; color: #252423 !important; }
.md-t thead tr:nth-child(2) th { background: #fff !important; color: #252423 !important; border-bottom: 2px solid #e1e4e8 !important; }
.md-t th.md-g-inc, .md-t thead tr:nth-child(2) th.md-g-inc { background: color-mix(in srgb, var(--kt-primary-soft) 28%, #fff) !important; color: #1d4e9e !important; }
.md-t th.md-g-cost, .md-t thead tr:nth-child(2) th.md-g-cost { background: color-mix(in srgb, var(--kt-danger) 16%, #fff) !important; color: #8a2a2e !important; }
/* "Pasajes vendidos por medio" (user, 2026-12-04): group header dark at 70%, its columns the same colour at 45%. */
.md-t thead tr:first-child th.md-g-sold { background: color-mix(in srgb, var(--kt-primary) 70%, #fff) !important; color: #fff !important; }
.md-t thead tr:nth-child(2) th.md-g-sold { background: color-mix(in srgb, var(--kt-primary) 45%, #fff) !important; color: color-mix(in srgb, var(--kt-primary) 82%, #000) !important; }
.md-wk th { background: color-mix(in srgb, var(--kt-primary) 12%, #fff) !important; color: var(--kt-primary) !important; }
/* Each travel direction keeps its own theme colour (theme.css convention): Lima→Chiclayo and Chiclayo→Lima. */
.md-wk th.md-wk-side.side-lima { background: color-mix(in srgb, var(--kt-lima) 39%, #fff) !important; color: color-mix(in srgb, var(--kt-lima) 72%, #000) !important; }
.md-wk th.md-wk-side.side-chiclayo { background: color-mix(in srgb, var(--kt-chiclayo) 39%, #fff) !important; color: color-mix(in srgb, var(--kt-chiclayo) 72%, #000) !important; }
.md-side.side-lima td { background: color-mix(in srgb, var(--kt-lima) 29%, #fff) !important; color: color-mix(in srgb, var(--kt-lima) 72%, #000) !important; }
.md-side.side-chiclayo td { background: color-mix(in srgb, var(--kt-chiclayo) 29%, #fff) !important; color: color-mix(in srgb, var(--kt-chiclayo) 72%, #000) !important; }
/* The "· N salidas · N en pérdida" note was too small to read (user, 2026-12-04). */
.md-side td { font-size: 13px !important; }
.md-side small { font-size: 12px !important; font-weight: 600 !important; color: inherit !important; opacity: 0.82; }
.md-day td { background: color-mix(in srgb, var(--kt-primary) 7%, #fff) !important; color: var(--kt-primary) !important; }
.md-days { background: color-mix(in srgb, var(--kt-primary) 7%, #fff) !important; }
.md-dtab.on { color: var(--kt-primary) !important; box-shadow: inset 0 -3px 0 var(--kt-primary) !important; background: #fff !important; }
</style>
