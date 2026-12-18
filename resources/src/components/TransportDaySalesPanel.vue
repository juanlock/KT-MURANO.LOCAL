<template>
  <!-- "Reporte del día de ventas" (2026-11-23): Mayte's daily report as a board -- one day, Lima's and Chiclayo's departures
       side by side, as on her sheet (App\Services\TransportProduction::daySales). -->
  <div ref="rootEl">
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <!-- The period comes from the filter above (2026-11-29, a range again): the board shows one day of it -- the last --,
             ‹ › move within the period; the Excel brings one sheet per day of the period. -->
        <div class="ds-day">
          <!-- ONE date filter (user, 2026-12-02: "¿por qué 2 filtros?"): the board shows the day of the filter above (the last
               day of its range); the day is moved with the filter's own "Día" control and its ‹ ›. -->
          <!-- A period in the filter (2026-12-02: "escogí el mes pasado"): the period day by day; a day opens its detail. -->
          <template v-if="periodMode">
            <b class="ds-date">{{ tr('Period', 'Período') }} {{ fmtDate(props.range[0]) }} – {{ fmtDate(periodEnd) }}</b>
            <span class="ds-per">{{ periodRows.length }} {{ tr('days with departures · click a day to see its departures', 'días con salidas · haga clic en un día para ver sus salidas') }}</span>
            <span v-if="period.ahead?.loaded_at" class="ds-per">· {{ tr('Information updated to', 'Información actualizada hasta el') }} {{ dayjs(period.ahead.loaded_at).format('DD-MM-YYYY') }} {{ tr('at', 'hora') }} {{ dayjs(period.ahead.loaded_at).format('HH:mm') }}</span>
            <span v-if="slowNote" class="ds-slow">{{ slowNote }}</span>
          </template>
          <template v-else>
            <a-button v-if="multiDay" size="small" @click="backToPeriod"><LeftOutlined /> {{ tr('Back to the period', 'Volver al período') }}</a-button>
            <b v-if="data.date" class="ds-date">{{ longDate(data.date) }}</b>
          </template>
          <!-- The board's buttons go to the Dashboard's tools line, beside direction / PDF / size (user's rule, 2026-12-01);
               the PDF is the tools line's (no second one here). Outside the Dashboard they stay here. -->
          <Teleport to="#bt-tools-slot" defer :disabled="!inBoard">
            <span v-if="!boardTab || inBoard" class="ds-tools no-print">
              <!-- No upload on a board (user, 2026-11-29): AuraSoft's files are uploaded in Integración -> Producción AuraSoft. -->
              <a-button v-if="canFuel" size="small" @click="openComplete()"><EditOutlined /> {{ tr('Complete', 'Completar') }}</a-button>
              <a-tooltip :title="tr('One sheet per day of the period in the filter above', 'Una hoja por día del período del filtro de arriba')">
                <ExcelOptionsButton board="transport_daysales" :options="XLSX_OPTIONS" :layouts="XLSX_LAYOUTS" :loading="exporting === 'xlsx'" @export="o => exportFile('xlsx', o)" />
              </a-tooltip>
              <a-button v-if="!boardTab" size="small" :loading="exporting === 'pdf'" @click="exportFile('pdf')"><FilePdfOutlined /> PDF</a-button>
            </span>
          </Teleport>
        </div>
        <!-- The PERIOD: its totals per direction, then one row per day (both directions side by side). -->
        <template v-if="periodMode">
          <div class="ds-tiles" :class="{ single: periodSides.length === 1 }">
            <div v-for="s in periodSides" :key="s" class="ds-tside">
              <div class="ds-tside-h" :class="'side-' + s">{{ s === 'lima' ? 'LIMA → CHICLAYO' : 'CHICLAYO → LIMA' }}</div>
              <TransportStrip :items="periodTiles(period.totals?.[s])" :toggle="false" />
            </div>
          </div>
          <!-- Sales trend (user, 2026-12-04): the period's income day by day. -->
          <div v-if="trend" class="ds-trend">
            <div class="ds-trend-h">{{ tr('Income per day', 'Ingresos por día') }}
</div>
            <apexchart type="area" height="190" :options="trend.options" :series="trend.series" />
          </div>
          <!-- ONE table (user, 2026-12-09): one row per date, an Origen column; "Ambos" adds both directions in the same row. -->
          <div class="ds-grid single">
            <div class="ds-half">
              <div class="ds-head" :class="periodSides.length === 1 ? 'ds-' + periodSides[0] : ''">{{ periodOrigin }}
                <span>{{ periodRows.length }} {{ tr('days', 'días') }}</span></div>
              <div class="ds-pscroll">
                <table class="ds-table ds-period">
                  <thead>
                    <tr>
                      <th>{{ tr('Date', 'Fecha') }}</th><th>{{ tr('Origin', 'Origen') }}</th>
                      <th class="r">{{ tr('Dep.', 'Salidas') }}</th><th class="r">{{ tr('Passengers', 'Pasajeros') }}</th><th class="r">{{ tr('Occ.', 'Ocup.') }}</th>
                      <th class="r">{{ tr('Tickets sold (S/)', 'Pasajes vendidos (S/)') }}</th><th class="r">{{ tr('Parcels + excess', 'Encomienda + exceso') }}</th><th class="r">{{ tr('Total income', 'Total ingreso') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(r, i) in periodRows" :key="r.date" class="ds-prow" :class="{ tint: i % 2 === 0, 'ds-ahead': r.ahead }" @click="!r.ahead && go(r.date)">
                      <td class="nw"><b>{{ shortDay(r.date) }}</b></td>
                      <td class="nw">{{ r.ahead ? tr('To travel (may change)', 'Por viajar (puede cambiar)') : periodOrigin }}</td>
                      <td class="r">{{ r.departures }}</td><td class="r">{{ r.pax }}</td><td class="r">{{ r.ahead ? '—' : pct(r.pax, r.seats) }}</td>
                      <td class="r">{{ plain(r.tickets) }}</td><td class="r">{{ r.ahead ? '—' : plain(r.parcels) }}</td><td class="r"><b>{{ plain(r.tickets + (r.parcels || 0)) }}</b></td>
                    </tr>
                    <tr v-if="!periodRows.length"><td colspan="8" class="mut">{{ tr('No departures in this period.', 'Sin salidas en este período.') }}</td></tr>
                  </tbody>
                  <tfoot v-if="periodRows.length">
                    <tr><td colspan="2"><b>Total</b></td>
                      <td class="r"><b>{{ periodTotal.departures }}</b></td><td class="r"><b>{{ periodTotal.pax }}</b></td><td class="r"><b>{{ pct(periodTotal.pax, periodTotal.seats) }}</b></td>
                      <td class="r"><b>{{ plain(periodTotal.tickets) }}</b></td><td class="r"><b>{{ plain(periodTotal.parcels) }}</b></td><td class="r"><b>{{ plain(periodTotal.tickets + periodTotal.parcels) }}</b></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
          </div>
        </template>
        <template v-else>
        <!-- The day's figures split by direction, side by side with a vertical line between them (the user, 2026-11-27). -->
        <div class="ds-tiles" :class="{ single: halves.length === 1 }">
          <div v-for="h in halves" :key="h.key" class="ds-tside">
            <div class="ds-tside-h" :class="'side-' + h.key">{{ h.key === 'lima' ? 'LIMA → CHICLAYO' : 'CHICLAYO → LIMA' }}</div>
            <TransportStrip :items="halfTiles(h)" :toggle="false" />
          </div>
        </div>
        <div class="ds-grid" :class="{ single: halves.length === 1 }">
          <div v-for="h in halves" :key="h.key" class="ds-half">
            <div class="ds-head" :class="'ds-' + h.key">{{ h.title }} <span>{{ h.rows.length }} {{ tr('departures', 'salidas') }}</span></div>
            <a-empty v-if="!h.rows.length" :description="tr('No departures.', 'Sin salidas.')" />
            <table v-else class="ds-table" :class="'side-' + h.key">
              <colgroup><col v-for="(w, k) in colWidths(h)" :key="k" :style="{ width: w + '%' }" /></colgroup>
              <thead>
                <tr>
                  <th>Bus</th><th>{{ tr('Boarding and time', 'Embarque y horario') }}</th><th class="r wrap" :title="tr('Passengers / seats of the bus', 'Pasajeros / asientos del bus')">{{ tr('Passengers/', 'Pasajeros/') }}<wbr />{{ tr('Seats', 'Asientos') }}</th><th class="r" :title="tr('Free seats', 'Asientos libres')">{{ tr('Free', 'Lib.') }}</th>
                  <!-- Full names and a Total column (user, 2026-12-18: "cambia Monto por Pasajes... Encomiendas, Exceso (no lo cortes) y agrega la columna Total") -->
                  <th class="r nw">{{ tr('Tickets', 'Pasajes') }}</th><th class="r nw">{{ tr('Parcels', 'Encomiendas') }}</th><th class="r nw">{{ tr('Excess', 'Exceso') }}</th><th class="r nw">{{ tr('Total', 'Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, i) in h.rows" :key="r.id" :class="{ tint: i % 2 === 0 }">
                  <td class="nw" :title="r.category || ''"><b>{{ busName(r.bus) }}</b> <span v-if="r.category" class="svc">{{ String(r.category).slice(0, 3).toUpperCase() }}</span></td>
                  <!-- One line per bus (the user, 2026-11-27: the figures are the bus's total, so its boarding points go side by side). -->
                  <td class="nw pts" :class="{ est: r.points_timetable }" :title="r.points_timetable ? tr('From the timetable (the last same departure)', 'Del horario (la última salida igual)') : ''">
                    <span v-for="(p, k) in r.points" :key="k"><span v-if="k" class="mut"> › </span><a-tooltip :title="pointName(p.name)"><span class="ini">{{ pointShort(p.name) }}</span></a-tooltip> <span class="mut">{{ hm(p.at) }}</span></span></td>
                  <td class="r"><a class="pax-link" :title="tr('See passengers, tickets and boarding', 'Ver pasajeros, boletos y embarque')" @click="openPax(r)">{{ r.pax }}<span v-if="r.seats" class="mut">/{{ r.seats }}</span></a></td>
                  <td class="r">{{ r.free ?? '—' }}</td>
                  <td class="r"><b :class="{ low: r.amount < lowAmount }">{{ plain(r.amount) }}</b></td>
                  <td class="r">{{ r.parcels ? plain(r.parcels) : '—' }}</td>
                  <td class="r">{{ r.excess ? plain(r.excess) : '—' }}</td>
                  <td class="r"><b>{{ plain(rowTotal(r)) }}</b></td>
                </tr>
              </tbody>
            </table>
            <div v-if="h.channels.length" class="ds-chips">
              <span class="mut">{{ tr('Seats by seller', 'Pasajes por vendedor') }}:</span>
              <span v-for="c in h.channels" :key="c[0]" class="chip">{{ c[0] }} <b>{{ c[1] }}</b></span>
            </div>
            <!-- The totals at the bottom of both halves, on the same line (user, 2026-11-23). -->
            <div class="ds-fill" />
            <table v-if="h.rows.length" class="ds-table ds-foot" :class="'side-' + h.key">
              <colgroup><col v-for="(w, k) in colWidths(h)" :key="k" :style="{ width: w + '%' }" /></colgroup>
              <tfoot>
                <tr>
                  <td colspan="2"><b>{{ tr('Total', 'Total') }}</b></td>
                  <td class="r"><b>{{ sum(h.rows, 'pax') }}</b></td><td class="r"><b>{{ sum(h.rows, 'free') }}</b></td>
                  <td class="r"><b>{{ plain(sum(h.rows, 'amount')) }}</b></td><td class="r"><b>{{ plain(sum(h.rows, 'parcels')) }}</b></td>
                  <td class="r"><b>{{ plain(sum(h.rows, 'excess')) }}</b></td>
                  <td class="r"><b>{{ plain(sum(h.rows, 'amount') + sum(h.rows, 'parcels') + sum(h.rows, 'excess')) }}</b></td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
        <!-- "Por verificar" (2026-12-03, Mayte: 7 buses, not 10): departures NOT counted above, shown apart so nobody takes
             them for real ones (TransportProduction::toVerify). -->
        <div v-if="checkRows.length" class="ds-check">
          <div class="ds-check-h"><WarningOutlined /> {{ tr('To verify', 'Por verificar') }} <span>{{ checkRows.length }} · {{ tr('not counted in the day\'s figures above', 'no se cuentan en las cifras del día de arriba') }}</span></div>
          <table class="ds-table">
            <thead><tr>
              <th>{{ tr('Direction', 'Sentido') }}</th><th>Bus</th><th>{{ tr('Time', 'Hora') }}</th><th class="r">{{ tr('Passengers', 'Pasajeros') }}</th><th class="r">{{ tr('Tickets', 'Pasajes') }}</th><th>{{ tr('Why', 'Motivo') }}</th>
            </tr></thead>
            <tbody>
              <tr v-for="(c, i) in checkRows" :key="i" :class="{ tint: i % 2 === 0 }">
                <td class="nw">{{ c.side === 'lima' ? 'Lima → Chiclayo' : 'Chiclayo → Lima' }}</td>
                <td class="nw"><b>{{ busName(c.bus) }}</b></td>
                <td class="nw">{{ hm(c.at) }}</td>
                <td class="r">{{ c.pax }}</td>
                <td class="r">{{ plain(c.amount) }}</td>
                <td class="nw why" :title="checkWhy(c)">{{ checkWhy(c) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        </template>
      </a-spin>
    </a-card>
    <a-empty v-else-if="!loading" :description="tr('Pick a company with Transport in the top bar to see this.', 'Elige una compañía con Transporte en la barra superior para ver esto.')" />

    <!-- A departure's passengers (2026-12-03): Jelaf's boarding control -- person, ticket, seller, boarding. -->
    <a-modal v-model:open="pax.open" width="96vw" :style="{ top: '16px', maxWidth: '1280px' }" :footer="null"
      :title="pax.data ? `${tr('Passengers', 'Pasajeros')} · ${busName(pax.data.bus)} · ${dtm(pax.data.at)}` : tr('Passengers', 'Pasajeros')">
      <a-spin :spinning="pax.loading">
        <template v-if="pax.data">
          <div class="px-sum">
            <span>{{ tr('Tickets', 'Boletos') }} <b>{{ pax.data.rows.length }}</b></span>
            <span>{{ tr('Boarded', 'Embarcados') }} <b>{{ pax.data.boarded }}</b></span>
            <span v-if="pax.data.seats">{{ tr('Seats', 'Asientos') }} <b>{{ pax.data.seats }}</b></span>
            <span>{{ tr('Amount', 'Monto') }} <b>S/ {{ plain(pax.data.amount) }}</b></span>
            <span>AuraSoft <b>{{ pax.data.aurasoft }}</b></span>
            <span v-if="pax.data.programacion" class="mut">{{ tr('Programming no.', 'Nº programación') }} {{ pax.data.programacion }}</span>
          </div>
          <a-empty v-if="!pax.data.rows.length" :description="tr('Jelaf\'s boarding control has no passengers for this departure yet.', 'El control de embarque de Jelaf aún no tiene pasajeros de esta salida.')" />
          <div v-else class="cm-scroll">
            <table class="ds-table px-table">
              <thead><tr>
                <th class="r">{{ tr('Seat', 'Asiento') }}</th><th>{{ tr('Passenger', 'Pasajero') }}</th><th>{{ tr('Ticket', 'Boleto') }}</th><th class="r">{{ tr('Amount', 'Monto') }}</th>
                <th>{{ tr('Sold by', 'Vendedor') }}</th><th>{{ tr('Sold on', 'Vendido') }}</th><th>{{ tr('From → to', 'Origen → destino') }}</th>
                <th>{{ tr('Boards at', 'Embarca en') }}</th><th>{{ tr('Gets off at', 'Baja en') }}</th><th>{{ tr('Boarded', 'Embarcó') }}</th>
              </tr></thead>
              <tbody>
                <tr v-for="(p, i) in pax.data.rows" :key="i" :class="{ tint: i % 2 === 0 }">
                  <td class="r">{{ p.seat }}</td>
                  <td class="nw">{{ personName(p.passenger) }}</td>
                  <td class="nw">{{ p.ticket }}</td>
                  <td class="r">{{ plain(p.amount) }}</td>
                  <td class="nw">{{ p.seller }}</td>
                  <td class="nw">{{ dtm(p.sold_at) }}</td>
                  <td class="nw">{{ p.pax_origin }} → {{ p.pax_destination }}</td>
                  <td class="nw">{{ p.boarding_point }}</td>
                  <td class="nw">{{ p.alighting_point }}</td>
                  <td :class="p.boarded ? 'px-yes' : 'px-no'">{{ p.boarded ? tr('Yes', 'Sí') : 'No' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </a-spin>
    </a-modal>

    <!-- "Completar el reporte": the period's round trips and their fuel. -->
    <a-modal v-model:open="cmp.open" width="96vw" :style="{ top: '16px', maxWidth: '1180px' }" :title="tr('Complete the report', 'Completar el reporte')"
      :ok-text="tr('Save', 'Guardar')" :cancel-text="tr('Close', 'Cerrar')" :confirm-loading="cmp.saving" :ok-button-props="{ disabled: !changedCount }" @ok="saveComplete">
      <div class="cm-bar">
        <span>{{ tr('Period', 'Período') }}</span>
        <PresetRangeFilter v-model:value="cmp.range" compact @change="loadPending" />
        <a-checkbox v-model:checked="cmp.onlyMissing">{{ tr('Only missing fuel', 'Solo sin combustible') }} ({{ cmp.data.missing || 0 }})</a-checkbox>
        <span class="cm-help">{{ tr('Type the round trip\'s fuel (Lima departure + return); it is shared half and half. Then Save.', 'Escriba el combustible de la vuelta (salida de Lima + retorno); se reparte mitad y mitad. Luego Guardar.') }}</span>
      </div>
      <a-spin :spinning="cmp.loading">
        <a-empty v-if="!cmpRows.length && !cmp.loading" :description="cmp.onlyMissing ? tr('Nothing missing in this period.', 'Nada pendiente en este período.') : tr('No departures in this period.', 'Sin salidas en este período.')" />
        <div v-else class="cm-scroll">
          <table class="ds-table cm-table">
            <thead>
              <tr>
                <th>Bus</th><th>{{ tr('Departure from Lima', 'Salida de Lima') }}</th><th class="r">{{ tr('Passengers', 'Pasajeros') }}</th>
                <th>{{ tr('Return from Chiclayo', 'Retorno de Chiclayo') }}</th><th class="r">{{ tr('Passengers', 'Pasajeros') }}</th>
                <th class="r">{{ tr('Round trip income', 'Ingreso vuelta') }}</th><th class="r">{{ tr('Toll', 'Peaje') }}</th><th class="r">{{ tr('Fuel', 'Combustible') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(r, i) in cmpRows" :key="r.trip_ids.join('-')" :class="{ tint: i % 2 === 0 }">
                <td><b>{{ r.bus }}</b> <span class="mut">{{ r.plate }}</span></td>
                <td>{{ r.out ? dtm(r.out.at) : '—' }}</td><td class="r">{{ r.out?.pax ?? '' }}</td>
                <td>{{ r.back ? dtm(r.back.at) : '—' }}</td><td class="r">{{ r.back?.pax ?? '' }}</td>
                <td class="r">{{ plain(r.income) }}</td>
                <td class="r" :class="{ est: r.toll_est }">{{ plain(r.toll) }}</td>
                <td v-if="r.fuel_val" class="r fuel-ok" :title="fuelTip('validated')">{{ plain(r.fuel) }}</td>
                <td v-else class="r">
                  <a-input-number v-model:value="r.edit" size="small" :min="0" :step="10" :precision="2" :controls="false" placeholder="0.00"
                    :class="['cm-fuel', { 'cm-miss': r.fuel_missing && r.edit == null }]" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </a-spin>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, inject, onMounted, reactive, ref, watch } from 'vue';
import { EditOutlined, WarningOutlined } from '@ant-design/icons-vue';
import { useAuthStore } from '../stores/auth';
import PresetRangeFilter from './PresetRangeFilter.vue';
import dayjs from 'dayjs';
import 'dayjs/locale/es';
import { LeftOutlined, RightOutlined, InfoCircleOutlined, FileExcelOutlined, FilePdfOutlined } from '@ant-design/icons-vue';
import ExcelOptionsButton from './ExcelOptionsButton.vue';
import { showSide } from '../lib/boardDirection';
import { screenPdf } from '../lib/screenPdf';
import { message } from 'ant-design-vue';
import http from '../lib/http';
import { getActingCompanyId } from '../lib/actingCompany';
import { useTransportCharts, BLUE } from '../lib/transportCharts';
import { useFormat } from '../composables/useFormat';
import TransportStrip from './TransportStrip.vue';
import { fuelTip } from '../lib/fuelSource';

// fullRange (2026-12-09): the range the user picked; `range` is cut at the last day with production.
const props = defineProps({ range: { type: Array, default: null }, fullRange: { type: Array, default: null } });
const { money, tr, ui, base, short, small } = useTransportCharts();
const { date: fmtDate } = useFormat();
const lowAmount = 2000; // as Reporte de salidas (TransportDepartures::LOW_AMOUNT)

const loading = ref(false);
const rootEl = ref(null);
// On the Dashboard (2026-12-01): its open board decides whether this board's buttons are on the tools line.
const boardTab = inject('boardTab', null);
// The slow-range line of the boards (Dashboard), shown here beside the period text (2026-12-02).
const slowNote = inject('boardSlowNote', computed(() => ''));
const inBoard = computed(() => !!boardTab && boardTab.value === 'transport_daysales');
const day = ref(null);
const data = ref({ enabled: false, lima: [], chiclayo: [], channels: {} });
// A period in the filter shows the period (one row per day); a day picked in it shows that day (2026-12-02).
const period = ref({ days: [], totals: {} });
const periodMode = computed(() => !!(props.range?.[0] && props.range?.[1] && props.range[0] !== props.range[1]) && !day.value);
async function load() {
  loading.value = true;
  try {
    const today = dayjs().format('YYYY-MM-DD');
    if (periodMode.value) {
      const to = props.range[1] < today ? props.range[1] : today;
      const aheadTo = props.fullRange?.[1] > to ? props.fullRange[1] : undefined;
      period.value = await http.get('transport/day-sales/period', { from: props.range[0], to, ahead_to: aheadTo });
      data.value = { enabled: period.value.enabled !== false, lima: [], chiclayo: [], channels: {} };
      return;
    }
    const end = day.value || (props.range?.[1] && props.range[1] < today ? props.range[1] : today);
    data.value = await http.get('transport/day-sales', { date: end });
  } catch (e) { data.value = { enabled: false, lima: [], chiclayo: [], channels: {} }; } finally { loading.value = false; }
}
function go(d) { day.value = d; load(); }
function backToPeriod() { day.value = null; load(); }
const periodSides = computed(() => ['lima', 'chiclayo'].filter(s => showSide(s)));
const pct = (a, b) => (b ? `${Math.round((a / b) * 100)} %` : '—');
const shortDay = d => dayjs(d).locale(String(ui.locale || 'es').startsWith('es') ? 'es' : 'en').format('ddd DD-MM');
const periodTiles = t => (!t ? [] : [
  { label: tr('Departures', 'Salidas'), value: t.departures },
  { label: tr('Passengers', 'Pasajeros'), value: t.pax },
  { label: tr('Occupancy', 'Ocupación'), value: pct(t.pax, t.seats) },
  // One box: Income on top, its parts (tickets + parcels/excess) below (Caja convention).
  { label: tr('Income', 'Ingresos'), value: soles(t.tickets + t.parcels), parts: [
    { label: tr('Tickets', 'Pasajes'), value: soles(t.tickets) },
    { label: tr('Parcels + excess', 'Encom. + exceso'), value: soles(t.parcels) },
  ] },
]);

// The period table (user, 2026-12-09): one row per date, the chosen directions added together.
const FIELDS = ['departures', 'pax', 'seats', 'tickets', 'parcels'];
const addSides = src => Object.fromEntries(FIELDS.map(f => [f, periodSides.value.reduce((s, k) => s + Number(src?.[k]?.[f] || 0), 0)]));
// Days after the last production day (2026-12-09): what Jelaf says is sold so far, whole company (no direction split,
// no seats, no parcels yet) -- italic rows.
const aheadRows = computed(() => (periodSides.value.length < 2 ? [] : period.value?.ahead?.days || []).map(a => ({ date: a.date, ahead: true, departures: a.departures, pax: a.pax, seats: 0, tickets: a.tickets, parcels: null })));
const periodRows = computed(() => [...(period.value?.days || []).map(d => ({ date: d.date, ...addSides(d) })), ...aheadRows.value]);
const periodTotal = computed(() => {
  const t = addSides(period.value?.totals);
  aheadRows.value.forEach(a => { t.departures += a.departures; t.pax += a.pax; t.tickets += a.tickets; });
  return t;
});
const periodEnd = computed(() => (props.fullRange?.[1] > props.range[1] ? props.fullRange[1] : props.range[1]));
const periodOrigin = computed(() => (periodSides.value.length === 1
  ? (periodSides.value[0] === 'lima' ? 'LIMA → CHICLAYO' : 'CHICLAYO → LIMA')
  : tr('Both (Lima + Chiclayo)', 'Ambos (Lima + Chiclayo)')));

// Sales trend over the period (user, 2026-12-04): the day-by-day income as an area line.
const trend = computed(() => {
  const days = period.value.days || [];
  // The future part (user, 2026-12-09): today + coming days with what Jelaf says is sold so far (dashed line).
  const ahead = period.value.ahead?.days || [];
  if (days.length + ahead.length < 2) return null;
  const cats = [...days, ...ahead].map(d => shortDay(d.date));
  const incOf = (d, k) => Number(d[k]?.tickets || 0) + Number(d[k]?.parcels || 0);
  const sides = periodSides.value;
  const real = days.map(d => sides.reduce((s, k) => s + incOf(d, k), 0));
  // Both lines are income (user, 2026-12-09): blue = already travelled (fixed), orange = sold for trips still to
  // come (it still changes). The orange one starts on the last real day so the two lines join.
  const series = [{ name: tr('Income · travelled (final)', 'Ingresos · ya viajados (fijo)'), data: [...real, ...ahead.map(() => null)] }];
  if (ahead.length) {
    // No joining point on the last real day (user, 2026-12-09): the tooltip of a travelled day shows no "por viajar".
    const lead = days.map(() => null);
    series.push({ name: tr('Income · to travel (sold so far, may change)', 'Ingresos · por viajar (vendido, puede cambiar)'), data: [...lead, ...ahead.map(a => a.tickets)] });
  }
  // Break-even points (user, 2026-12-09): the day's costs = the minimum income for a gain. Whole company, so only with
  // both directions; days to come use the average cost per departure (estimated).
  const be = period.value.break_even || {};
  const allDays = [...days, ...ahead];
  const withBe = sides.length === 2 && allDays.some(d => be[d.date]);
  if (withBe) series.push({ name: tr('Minimum for a gain (costs)', 'Mínimo para ganancia (costos)'), type: 'line', data: allDays.map(d => be[d.date]?.cost ?? null) });
  series.forEach((s, i) => { if (i < 2) s.type = 'area'; });
  const n = series.length;
  const o = base('area');
  return {
    series,
    options: {
      ...o,
      colors: withBe && n === 2 ? [BLUE, '#cf1322'] : [BLUE, '#fa8c16', '#cf1322'],
      stroke: { curve: 'smooth', width: series.map(s => (s.type === 'line' ? 0 : 2.4)), dashArray: series.map((s, i) => (i === 1 && s.type === 'area' ? 5 : 0)) },
      fill: { type: series.map(s => (s.type === 'line' ? 'solid' : 'gradient')), gradient: { shadeIntensity: 0.3, opacityFrom: 0.3, opacityTo: 0.05 } },
      // Only the break-even series shows points: a red dot per day; the tooltip marks the estimated ones.
      markers: { size: series.map(s => (s.type === 'line' ? 5 : 0)), strokeWidth: 1, strokeColors: '#fff', hover: { size: 6 } },
      // Own tooltip box (user, 2026-12-09): two lines only -- the day's income (travelled, or sold so far for days to
      // come) and the minimum for a gain.
      tooltip: { shared: true, custom: ({ dataPointIndex: i }) => {
        const d = allDays[i];
        if (!d) return '';
        const fut = i >= days.length;
        const inc = fut ? ahead[i - days.length]?.tickets : real[i];
        const min = be[d.date];
        const line = (c, l, v) => `<div style="display:flex;gap:8px;align-items:center;padding:2px 0"><span style="width:8px;height:8px;border-radius:50%;background:${c}"></span>${l}: <b>${v == null ? '—' : 'S/ ' + plain(v)}</b></div>`;
        return `<div style="padding:6px 10px;font-size:12px"><div style="font-weight:700;margin-bottom:4px">${cats[i]}</div>`
          + line(fut ? '#fa8c16' : BLUE, fut ? tr('Income sold (so far)', 'Ingresos vendidos (hasta el momento)') : tr('Income sold', 'Ingresos vendidos'), inc)
          + (withBe ? line('#cf1322', tr('Minimum for a gain', 'Mínimo para ganancia') + (min?.estimated ? ' ' + tr('(estimated)', '(estimado)') : ''), min?.cost) : '')
          + '</div>';
      } },
      xaxis: { categories: cats, labels: { style: small, rotate: 0, hideOverlappingLabels: true }, axisBorder: { show: false }, axisTicks: { show: false } },
      yaxis: { labels: { style: small, formatter: v => short(v) } },
      legend: { ...o.legend, show: n > 1 },
    },
  };
});

// ---- complete the report: the round trips' fuel (2026-11-24, for Mayte). AuraSoft's files are uploaded in Integración.
const auth = useAuthStore();
const canFuel = computed(() => auth.can('transport_departures_manage'));
const cmp = reactive({ open: false, range: [], onlyMissing: true, loading: false, saving: false, data: { rows: [], missing: 0 } });
function openComplete() {
  const shown = data.value.date || dayjs().format('YYYY-MM-DD');
  cmp.range = props.range?.[0] ? [props.range[0], props.range[1]] : [shown, shown];
  cmp.onlyMissing = true;
  cmp.open = true;
  loadPending();
}
async function loadPending() {
  cmp.loading = true;
  try {
    const [from, to] = cmp.range?.length ? cmp.range : [];
    const d = await http.get('transport/production/pending', { from, to });
    d.rows.forEach(r => { r.edit = r.fuel; });
    cmp.data = d;
  } catch (e) { cmp.data = { rows: [], missing: 0 }; message.error(e?.data?.message || tr('It could not be loaded.', 'No se pudo cargar.')); } finally { cmp.loading = false; }
}
const cmpRows = computed(() => (cmp.data.rows || []).filter(r => !cmp.onlyMissing || r.fuel_missing));
const changed = computed(() => (cmp.data.rows || []).filter(r => (r.edit ?? null) !== (r.fuel ?? null)));
const changedCount = computed(() => changed.value.length);
async function saveComplete() {
  cmp.saving = true;
  try {
    await http.post('transport/production/fuel', { items: changed.value.map(r => ({ trip_ids: r.trip_ids, amount: r.edit ?? null })) });
    message.success(tr(`${changedCount.value} round trips saved`, `${changedCount.value} vueltas guardadas`));
    await loadPending();
    load();
  } catch (e) { message.error(e?.data?.message || tr('It could not be saved.', 'No se pudo guardar.')); } finally { cmp.saving = false; }
}
const dtm = d => (d ? `${fmtDate(d)} ${dayjs(d).format('hh:mm A')}` : '');

const exporting = ref('');
// A period of several days in the filter: the day shown moves inside it.
const multiDay = computed(() => !!(props.range?.[0] && props.range?.[1] && props.range[0] !== props.range[1]));
const prevInRange = computed(() => multiDay.value && data.value.prev && data.value.prev >= props.range[0]);
const nextInRange = computed(() => multiDay.value && data.value.next && data.value.next <= props.range[1]);
// The Excel's options (2026-12-01): like the board (header / colour / cards, saved per user) or Mayte's own sheet.
const XLSX_OPTIONS = computed(() => [{ key: 'header', label: tr('Header (title and date)', 'Cabecera (título y fecha)') },
  { key: 'color', label: tr('Colours', 'Colores') }, { key: 'cards', label: tr('Cards (key figures)', 'Tarjetas (cifras clave)') }]);
const XLSX_LAYOUTS = computed(() => [{ value: 'board', label: tr('Like the board', 'Como el tablero') }, { value: 'mayte', label: tr("Mayte's sheet", 'Planilla de Mayte') }]);
async function exportFile(format, opts = {}) {
  exporting.value = format;
  try {
    const today = dayjs().format('YYYY-MM-DD');
    const shown = data.value.date || today;
    // PDF = a print screen of the board as it is (user's rule, 2026-12-01).
    if (format === 'pdf') {
      await screenPdf(rootEl.value, { fileName: `Ventas del dia ${dayjs(shown).format('DD-MM-YYYY')}.pdf`, title: tr('Day sales', 'Ventas del día'), subtitle: longDate(shown) });
      return;
    }
    // Excel: the filter's period, one sheet per day (the day shown when there is none).
    const from = props.range?.[0] ? props.range[0] : shown;
    const to = props.range?.[1] ? (props.range[1] < today ? props.range[1] : today) : shown;
    const cid = getActingCompanyId();
    const b = v => (v === false ? '0' : '1');
    const q = new URLSearchParams({ kind: 'daysales', format, from, to, date: shown, layout: opts.layout || 'board', header: b(opts.header), color: b(opts.color), cards: b(opts.cards), ...(cid ? { company_id: cid } : {}) });
    const name = `${opts.layout === 'mayte' ? 'REPORTE DEL DIA VENTAS' : 'VENTAS DEL DIA'} ${dayjs(from).format('DD-MM-YYYY')}_al_${dayjs(to).format('DD-MM-YYYY')}.xlsx`;
    await http.download(`transport/production/export?${q}`, name);
  } catch (e) { message.error(tr('The file could not be made.', 'No se pudo generar el archivo.')); } finally { exporting.value = ''; }
}
onMounted(load);
watch(() => [props.range?.[0], props.range?.[1], props.fullRange?.[1]], () => { day.value = null; load(); });
// Each boarding code with its full name on hover (the user, 2026-11-27); codes as in the client's report.
const POINT_NAMES = { CV: 'Terminal Cavassa (La Victoria, Lima)', PN: 'Terminal Plaza Lima Norte (Independencia, Lima)', TOLIVOS: 'Terminal Los Olivos (Lima)',
  OLIVOS: 'Terminal Los Olivos (Lima)', CIX: 'Terminal Chiclayo', TCIX: 'Terminal Chiclayo', CHEPEN: 'Agencia Chepén', TRUX: 'Agencia Trujillo',
  TRUJILLO: 'Agencia Trujillo', LAMBAYEQUE: 'Agencia Lambayeque', LAMB: 'Agencia Lambayeque', SERVCIXTRUX: 'Servicio Chiclayo – Trujillo' };
// Long names shortened on the row (the full one in the helper).
const SHORT_POINTS = { LAMBAYEQUE: 'LAMB', CHEPEN: 'CHEP', TOLIVOS: 'T.OLI', OLIVOS: 'T.OLI', TRUJILLO: 'TRUX', SERVCIXTRUX: 'CIX-TRUX' };
const pointShort = n => SHORT_POINTS[String(n || '').toUpperCase().replace(/[^A-Z]/g, '')] || n || '—';
const pointName = n => POINT_NAMES[String(n || '').toUpperCase().replace(/[^A-Z]/g, '')] || n || '';const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
const busName = n => String(n).replace(/^Bus\s+/i, '');
const hm = d => (d ? dayjs(d).format('h:mm') + (dayjs(d).hour() < 12 ? 'a' : 'p') : '');
const sum = (rows, k) => rows.reduce((s, r) => s + Number(r[k] || 0), 0);
const longDate = d => `${dayjs(d).locale(String(ui.locale || 'en').startsWith('es') ? 'es' : 'en').format('dddd')} ${fmtDate(d)}`;
const sourceLabel = s => ({ aurasoft: tr('Figures from AuraSoft', 'Cifras de AuraSoft'), report: tr("From the client's daily report", 'Del reporte del día del cliente') }[s] || s);

// A departure's passengers from Jelaf (2026-12-03).
const pax = reactive({ open: false, loading: false, data: null });
async function openPax(r) {
  pax.open = true; pax.loading = true; pax.data = null;
  try { pax.data = await http.get('transport/day-sales/passengers', { trip_id: r.id }); } catch (e) { message.error(e?.data?.message || tr('It could not be loaded.', 'No se pudo cargar.')); pax.open = false; } finally { pax.loading = false; }
}
// Jelaf writes "NAMES,SURNAME1,SURNAME2".
const personName = s => { const p = String(s || '').split(','); return p.length > 1 ? `${p.slice(1).join(' ')} ${p[0]}`.trim() : s; };
const checkRows = computed(() => (data.value.check || []).filter(c => showSide(c.side)));
const checkWhy = c => (c.reason === 'jelaf'
  ? tr("AuraSoft brings passengers, Jelaf's boarding control has none for this bus at this time", 'AuraSoft trae pasajeros, pero el control de embarque de Jelaf no tiene ninguno en este bus a esta hora')
  : tr(`In an earlier AuraSoft file${c.file_at ? ' (' + dayjs(c.file_at).format('DD-MM HH:mm') + ')' : ''}; the latest file no longer brings it (re-programmed)`,
    `Estaba en un archivo anterior de AuraSoft${c.file_at ? ' (' + dayjs(c.file_at).format('DD-MM HH:mm') + ')' : ''}; el último archivo ya no la trae (reprogramada)`));

// The same column widths for the rows and the totals table below them.
// Ventas has no cost columns (user, 2026-12-04: tolls / fuel belong in Profit, not Sales).
const colWidths = () => [10, 21, 13, 6, 11, 15, 10, 14];
// A departure's income: tickets + parcels + excess baggage (the Total column, 2026-12-18).
const rowTotal = r => Number(r.amount || 0) + Number(r.parcels || 0) + Number(r.excess || 0);
const chans = k => Object.entries(data.value.channels?.[k] || {}).filter(([, n]) => n > 0).sort((a, b) => b[1] - a[1]);
const halves = computed(() => [
  { key: 'lima', title: tr('Departures from Lima', 'Salidas de Lima'), rows: data.value.lima || [], channels: chans('lima') },
  { key: 'chiclayo', title: tr('Departures from Chiclayo', 'Salidas de Chiclayo'), rows: data.value.chiclayo || [], channels: chans('chiclayo') },
].filter(h => showSide(h.key)));
// One set of cards per direction (2026-11-27).
const soles = v => `S/ ${Math.round(Number(v || 0)).toLocaleString('es-PE')}`;
const halfTiles = h => {
  const r = h.rows;
  const seats = sum(r, 'seats');
  const tickets = sum(r, 'amount');
  const extra = sum(r, 'parcels') + sum(r, 'excess');
  return [
    { label: tr('Departures', 'Salidas'), value: r.length },
    { label: tr('Passengers', 'Pasajeros'), value: sum(r, 'pax') },
    { label: tr('Occupancy', 'Ocupación'), value: seats ? `${Math.round((sum(r, 'pax') / seats) * 100)} %` : '—' },
    // One box: the day's income on top, its parts (tickets + parcels/excess) below (Caja convention).
    { label: tr("Day's income", 'Ingreso del día'), value: soles(tickets + extra), parts: [
      { label: tr('Tickets', 'Pasajes'), value: soles(tickets) },
      { label: tr('Parcels + excess', 'Encom. + exceso'), value: soles(extra) },
    ] },
  ];
};
const tiles = computed(() => {
  const all = [...(data.value.lima || []), ...(data.value.chiclayo || [])];
  const lima = sum(data.value.lima || [], 'amount');
  const chi = sum(data.value.chiclayo || [], 'amount');
  const extra = sum(all, 'parcels') + sum(all, 'excess');
  const seats = sum(all, 'seats');
  return [
    { label: tr('Departures', 'Salidas'), value: all.length },
    { label: tr('Passengers', 'Pasajeros'), value: sum(all, 'pax') },
    { label: tr('Occupancy', 'Ocupación'), value: seats ? `${Math.round((sum(all, 'pax') / seats) * 100)} %` : '—' },
    // One box: the day's income on top, its parts (Lima + Chiclayo + parcels/excess) below (Caja convention).
    { label: tr("Day's income", 'Ingreso del día'), value: money(lima + chi + extra), parts: [
      { label: tr('Lima', 'Lima'), value: money(lima) },
      { label: tr('Chiclayo', 'Chiclayo'), value: money(chi) },
      { label: tr('Parcels + excess', 'Encom. + exceso'), value: money(extra) },
    ] },
  ];
});
</script>

<style scoped>
.ds-per { font-size: 12px; opacity: 0.65; text-transform: none; }
.ds-slow { margin-left: 10px; padding: 2px 10px; border-radius: 4px; background: #c62828; color: #fff; font-size: 12px; font-weight: 600; text-transform: none; }
.ds-day { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; font-size: 14px; text-transform: capitalize; }
.ds-i { opacity: 0.6; cursor: help; }
.ds-tools { margin-left: auto; display: inline-flex; gap: 6px; text-transform: none; }
.ds-table td.est { opacity: 0.5; font-style: italic; }
.cm-imp { font-size: 12.5px; padding: 6px 8px; margin-bottom: 8px; border-radius: 6px; background: rgba(21, 128, 61, 0.08); }
.cm-ok { color: #15803d; margin-right: 4px; }
.cm-plain { background: transparent; padding: 0; }
.svc { font-size: 9.5px; opacity: 0.6; line-height: 1.1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cm-link { padding: 0 4px; height: auto; }
.cm-same { margin-top: 4px; color: #6b7280; }
.cm-changes { margin-top: 6px; max-height: 180px; overflow: auto; background: rgba(180, 83, 9, 0.06); padding: 4px 6px; border-radius: 4px; }
.was { opacity: 0.5; text-decoration: line-through; margin-right: 4px; font-size: 11px; }
.c-new { color: #15803d; }
.c-upd { color: #b45309; }
.cm-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; margin-bottom: 8px; font-size: 12.5px; }
.cm-help { opacity: 0.6; font-size: 11.5px; }
.cm-scroll { max-height: calc(100vh - 260px); overflow: auto; }
.cm-table th { position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); z-index: 1; }
.cm-table td { vertical-align: middle; }
.cm-fuel { width: 100px; }
.cm-fuel :deep(input) { text-align: right; height: 22px; padding: 0 6px; font-variant-numeric: tabular-nums; }
.cm-miss { border-color: #d97706; background: rgba(217, 119, 6, 0.08); }
.ds-grid { display: grid; gap: 10px; grid-template-columns: 1fr; }
@media (min-width: 1100px) { .ds-grid { grid-template-columns: 1fr 1fr; } }
.ds-half { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; overflow: hidden; min-width: 0; display: flex; flex-direction: column; }
.ds-fill { flex: 1 1 auto; }
.ds-foot td { overflow: visible !important; text-overflow: clip !important; }
.ds-table { table-layout: fixed; }
.ds-table td, .ds-table th { overflow: hidden; text-overflow: ellipsis; }
.ds-head { padding: 5px 10px; font-weight: 600; font-size: 13px; }
.ds-head span { font-weight: 400; opacity: 0.75; font-size: 12px; margin-left: 6px; }
/* Each direction its own theme colour (theme.css convention): Lima→Chiclayo = --kt-lima, Chiclayo→Lima = --kt-chiclayo. */
.ds-lima { background: color-mix(in srgb, var(--kt-lima) 24%, #fff); color: color-mix(in srgb, var(--kt-lima) 72%, #000); }
.ds-chiclayo { background: color-mix(in srgb, var(--kt-chiclayo) 24%, #fff); color: color-mix(in srgb, var(--kt-chiclayo) 72%, #000); }
.ds-table { width: 100%; border-collapse: collapse; font-size: 12.5px; font-variant-numeric: tabular-nums; }
.ds-table th { font-size: 11.5px; font-weight: 600; padding: 3px 5px; text-align: left; border-bottom: 1px solid rgba(128, 128, 128, 0.25); white-space: nowrap; }
/* Each direction's table carries its own theme colour on its header (Producción convention + theme.css). */
.ds-table.side-lima thead th { background: color-mix(in srgb, var(--kt-lima) 16%, #fff); color: color-mix(in srgb, var(--kt-lima) 72%, #000); border-bottom-color: color-mix(in srgb, var(--kt-lima) 38%, #fff); }
.ds-table.side-chiclayo thead th { background: color-mix(in srgb, var(--kt-chiclayo) 16%, #fff); color: color-mix(in srgb, var(--kt-chiclayo) 72%, #000); border-bottom-color: color-mix(in srgb, var(--kt-chiclayo) 38%, #fff); }
.ds-table.side-lima tr.tint td { background: color-mix(in srgb, var(--kt-lima) 7%, #fff); }
.ds-table.side-chiclayo tr.tint td { background: color-mix(in srgb, var(--kt-chiclayo) 7%, #fff); }
.ds-table.side-lima.ds-foot tfoot td { background: color-mix(in srgb, var(--kt-lima) 18%, #fff); }
.ds-table.side-chiclayo.ds-foot tfoot td { background: color-mix(in srgb, var(--kt-chiclayo) 18%, #fff); }
/* Period tables (one per direction): the totals row tinted with the direction colour. */
.ds-period.side-lima tfoot td { background: color-mix(in srgb, var(--kt-lima) 18%, #fff) !important; }
.ds-period.side-chiclayo tfoot td { background: color-mix(in srgb, var(--kt-chiclayo) 18%, #fff) !important; }
.ds-table td { padding: 2px 5px; vertical-align: top; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, 0.1); }
.ds-table .r { text-align: right; }
.ds-table tr.tint td { background: color-mix(in srgb, var(--kt-primary) 6%, #fff); }
.ds-table tfoot td { background: color-mix(in srgb, var(--kt-primary) 12%, #fff); border-top: 1px solid rgba(128, 128, 128, 0.3); border-bottom: none; }
.ds-table .ln + .ln { border-top: 1px dashed rgba(128, 128, 128, 0.25); }
.mut { opacity: 0.55; font-size: 11px; }
.low { color: #d03b3b; }
.ds-src { font-size: 9px; margin-left: 3px; padding: 0 3px; border-radius: 3px; background: rgba(128, 128, 128, 0.15); vertical-align: super; cursor: help; }
.ds-chips { display: flex; flex-wrap: wrap; gap: 4px 6px; align-items: center; padding: 6px 8px; font-size: 12px; }
.chip { padding: 1px 7px; border-radius: 10px; background: rgba(128, 128, 128, 0.12); }
.ds-table td.nw { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ds-table td.pts { font-size: 11.5px; }
.ds-table .ini { cursor: help; border-bottom: 1px dotted #98a2b3; }
.ds-foot td { font-size: 11.5px; padding-left: 2px !important; padding-right: 3px !important; white-space: nowrap; }
.ds-table td.fuel-est { color: #d64550; font-style: italic; cursor: help; }
.fuel-h { cursor: help; border-bottom: 1px dotted #98a2b3; }
.ds-tiles { display: grid; grid-template-columns: 1fr; gap: 10px; margin-bottom: 8px; }
@media (min-width: 1100px) { .ds-tiles { grid-template-columns: 1fr 1fr; gap: 0; } .ds-tside + .ds-tside { padding-left: 10px; margin-left: 10px; } }
.ds-tside { min-width: 0; }
/* One direction picked (2026-12-01): it takes the whole width. */
.ds-grid.single, .ds-tiles.single { grid-template-columns: 1fr !important; }
/* The period (2026-12-02): one row per day, the table scrolls inside so the board fits the screen; a row opens its day. */
.ds-pscroll { max-height: calc(100vh - 470px); min-height: 220px; overflow: auto; margin-top: 8px; }
.ds-period { table-layout: auto; }
.ds-period thead th { position: sticky; top: 0; z-index: 1; background: var(--ant-color-bg-container, #fff); }
.ds-period thead tr:nth-child(2) th { top: 22px; }
.ds-prow { cursor: pointer; }
.ds-prow:hover td { background: color-mix(in srgb, var(--kt-primary) 9%, #fff); }
.ds-period tfoot td { border-top: 2px solid rgba(128, 128, 128, 0.35); }
.nw { white-space: nowrap; }
.pax-link { color: inherit; cursor: pointer; border-bottom: 1px dotted #1677ff; }
.pax-link:hover { color: #1677ff; }
.px-sum { display: flex; flex-wrap: wrap; gap: 6px 18px; align-items: baseline; margin-bottom: 8px; font-size: 13px; }
.px-table th { position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); z-index: 1; }
.px-yes { color: #15803d; }
.px-no { color: #c62828; font-weight: 600; }
.ds-table th.wrap { white-space: normal; line-height: 1.15; }
.ds-check { margin-top: 10px; border: 1px dashed #d97706; border-radius: 8px; overflow: hidden; }
.ds-check-h { padding: 5px 10px; font-weight: 600; font-size: 13px; background: rgba(217, 119, 6, 0.1); color: #b45309; }
.ds-check-h span { font-weight: 400; opacity: 0.8; font-size: 12px; margin-left: 6px; }
.ds-check .why { font-size: 11.5px; opacity: 0.8; max-width: 520px; }
.ds-tside-h { font-size: 12px; font-weight: 800; letter-spacing: .1em; color: var(--kt-primary); text-align: center; margin-bottom: 4px; }
.ds-tside-h.side-lima { color: color-mix(in srgb, var(--kt-lima) 72%, #000); }
.ds-tside-h.side-chiclayo { color: color-mix(in srgb, var(--kt-chiclayo) 72%, #000); }
/* Sales trend chart (user, 2026-12-04). */
.ds-trend { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; padding: 6px 8px 2px; margin-bottom: 10px; }
.ds-trend-h { font-size: 12.5px; font-weight: 700; color: var(--kt-primary); margin-bottom: 2px; }
.ds-ahead td { font-style: italic; color: #ad6800; cursor: default; }
.ds-trend-at { font-weight: 400; font-size: 11.5px; color: #8c8c8c; }
.ds-tside :deep(.ts) { margin-bottom: 0; gap: 6px; }
/* The stat cards (Salidas, Pasajeros, Ocupación) are small; the Income card takes the rest and is the headline
   (user, 2026-12-04). Numbers as big as the other tabs, labels readable (no 25%-wide crush). */
.ds-tside :deep(.ts-item) { padding: 6px 8px; }
.ds-tside :deep(.ts-item:not(.ts-grouped)) { flex: 1 1 62px; }
.ds-tside :deep(.ts-grouped) { flex: 4 1 230px; }
.ds-tside :deep(.ts-name) { font-size: 11.5px; }
.ds-tside :deep(.ts-value) { font-size: 19px; }
.ds-tside :deep(.ts-grouped .ts-value) { font-size: 26px; }
</style>
