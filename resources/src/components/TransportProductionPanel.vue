<template>
  <!-- "Producción por bus" (2026-11-23): Mayte's report as a board -- per bus, Lima and Chiclayo, income, fuel, toll and
       what is left; a bus opens its round trips (App\Services\TransportProduction). -->
  <div ref="rootEl">
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <TransportStrip :items="tiles" :toggle="false" />
        <!-- By service type (2026-11-24, user: "confort o premium u otro nos da una diferencia"): per departure, best first. -->
        <div v-if="services.length > 1" class="pb-svc">
          <div v-for="s in services" :key="s.service" class="pb-svc-c">
            <div class="pb-svc-t">{{ s.service }} <span>{{ s.buses }} {{ s.buses === 1 ? 'bus' : 'buses' }} · {{ s.trips }} {{ tr('dep.', 'sal.') }}</span></div>
            <div class="pb-svc-v">
              <span><b>{{ s.occupancy != null ? s.occupancy + ' %' : '—' }}</b> {{ tr('occ.', 'ocup.') }}</span>
              <a-tooltip :title="tr('Income per departure', 'Ingreso por salida')"><span><b>{{ money(s.income_trip) }}</b> /{{ tr('dep.', 'sal.') }}</span></a-tooltip>
              <a-tooltip :title="tr('Total per departure = Income − (Fuel + Toll)', 'Total por salida = Ingreso − (Combustible + Peaje)')"><span :class="s.net_trip < 0 ? 'pb-neg' : 'pb-pos'"><b>{{ money(s.net_trip) }}</b> {{ tr('net', 'neto') }}</span></a-tooltip>
              <a-tooltip :title="tr('Average ticket', 'Pasaje promedio')"><span>{{ s.ticket_avg != null ? money(s.ticket_avg) : '—' }} {{ tr('ticket', 'pasaje') }}</span></a-tooltip>
            </div>
          </div>
        </div>
        <!-- Her own file, in her own layout (2026-11-24): the summary and one sheet per bus. -->
        <div class="pb-tools no-print">
          <!-- The buttons go to the Dashboard's tools line (user's rule, 2026-12-01); its PDF is the only one there. The hint
               rides there as an (i) tooltip, not a whole row (user, 2026-12-04). -->
          <Teleport to="#bt-tools-slot" defer :disabled="!inBoard">
            <span v-if="!boardTab || inBoard" class="pb-btns">
              <a-tooltip :title="tr('Click a bus to see its round trips and type the fuel.', 'Clic en un bus para ver sus vueltas y escribir el combustible.')"><InfoCircleOutlined class="pb-i" /></a-tooltip>
              <a-button size="small" :loading="exporting === 'xlsx'" @click="exportFile('xlsx')"><FileExcelOutlined /> Excel</a-button>
              <a-button v-if="!boardTab" size="small" :loading="exporting === 'pdf'" @click="exportFile('pdf')"><FilePdfOutlined /> PDF</a-button>
              <!-- "Por Origen" (user, 2026-11-29): the same figures split into departures from Lima, from Chiclayo, and both. -->
              <a-button size="small" :type="byOrigin ? 'primary' : 'default'" @click="byOrigin = !byOrigin"><SwapOutlined /> {{ tr('By origin', 'Por Origen') }}</a-button>
            </span>
          </Teleport>
        </div>
        <a-empty v-if="!buses.length" :description="tr('No departures in this period.', 'Sin salidas en este período.')" />
        <!-- Laid out like the Ventas board (user, 2026-11-29): Lima | Chiclayo side by side, then the two together
             underneath, same colours (Lima blue, Chiclayo purple); the board's cards stay on top as always. -->
        <div v-else-if="byOrigin">
          <div class="ds-grid">
            <div v-for="s in originSections" :key="s.key" class="ds-half" :class="{ 'ds-wide': s.key === 'both' || s.wide }">
              <div class="ds-head" :class="'ds-' + s.key">{{ s.title }} <span>{{ s.rows.length }} buses · {{ s.totals.trips }} {{ tr('departures', 'salidas') }}<template v-if="s.key === 'both'"> · {{ tr('income', 'ingresos') }} {{ money(s.totals.total) }} · {{ tr('net', 'neto') }} {{ money(s.totals.net) }}</template></span></div>
              <a-empty v-if="!s.rows.length" :description="tr('No departures.', 'Sin salidas.')" />
              <table v-else class="ds-table">
                <thead>
                  <tr>
                    <th>Bus</th><th class="r" :title="tr('Departures', 'Salidas')">{{ tr('Dep.', 'Sal.') }}</th><th class="r">Pax</th><th class="r">{{ tr('Occ.', 'Ocup.') }}</th>
                    <th class="r ds-in">{{ tr('Tickets', 'Pasajes') }}</th><th class="r ds-in">{{ tr('Parcels', 'Encom.') }}</th><th class="r ds-in">{{ tr('Excess', 'Exc.') }}</th><th class="r ds-in">{{ tr('Income', 'Ingresos') }}</th>
                    <th class="r ds-out">{{ tr('Toll', 'Peaje') }}</th><th class="r ds-out">{{ tr('Fuel', 'Comb.') }}</th>
                    <th class="r"><a-tooltip :title="tr('Total = Income − (Fuel + Toll)', 'Total = Ingreso − (Combustible + Peaje)')"><span class="fuel-h">{{ tr('Total', 'Total') }}</span></a-tooltip></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(r, i) in s.rows" :key="r.vehicle_id" :class="{ tint: i % 2 === 0, unreg: r.unregistered, click: !r.unregistered }" @click="!r.unregistered && openBus(r)">
                    <td class="nw" :title="r.category || ''"><b>{{ r.unregistered ? r.plate : busName(r.bus) }}</b> <span class="svc">{{ r.unregistered ? tr('not registered', 'no registrado') : String(r.category || '').slice(0, 3).toUpperCase() }}</span></td>
                    <td class="r">{{ r.trips }}</td>
                    <td class="r">{{ Number(r.pax || 0).toLocaleString('en-US') }}</td>
                    <td class="r">{{ r.occupancy != null ? r.occupancy + '%' : '—' }}</td>
                    <td class="r">{{ plain(r.tickets) }}</td>
                    <td class="r">{{ r.parcels ? plain(r.parcels) : '—' }}</td>
                    <td class="r">{{ r.excess ? plain(r.excess) : '—' }}</td>
                    <td class="r"><b>{{ plain(r.total) }}</b></td>
                    <td class="r">{{ plain(r.toll) }}</td>
                    <td class="r" :class="[fuelSumCls(r.fuel_val, r.fuel), { 'pb-help': r.fuel_loads }]" :title="busFuelTip(r)">{{ plain(r.fuel) }}<a-tooltip v-if="r.missing_fuel" :title="tr(`${r.missing_fuel} departures without fuel recorded`, `${r.missing_fuel} salidas sin combustible registrado`)"><span class="pb-warn">*</span></a-tooltip></td>
                    <td class="r"><b :class="r.net < 0 ? 'pb-neg' : 'pb-pos'">{{ plain(r.net) }}</b></td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr>
                    <td><b>{{ tr('Total', 'Total') }}</b></td>
                    <td class="r"><b>{{ s.totals.trips }}</b></td>
                    <td class="r"><b>{{ Number(s.totals.pax || 0).toLocaleString('en-US') }}</b></td>
                    <td class="r"><b>{{ s.totals.occupancy != null ? s.totals.occupancy + '%' : '' }}</b></td>
                    <td class="r"><b>{{ plain(s.totals.tickets) }}</b></td>
                    <td class="r"><b>{{ plain(s.totals.parcels) }}</b></td>
                    <td class="r"><b>{{ plain(s.totals.excess) }}</b></td>
                    <td class="r"><b>{{ plain(s.totals.total) }}</b></td>
                    <td class="r"><b>{{ plain(s.totals.toll) }}</b></td>
                    <td class="r" :class="fuelSumCls(s.totals.fuel_val, s.totals.fuel)"><b>{{ plain(s.totals.fuel) }}</b></td>
                    <td class="r"><b :class="s.totals.net < 0 ? 'pb-neg' : 'pb-pos'">{{ plain(s.totals.net) }}</b></td>
                  </tr>
                </tfoot>
              </table>
              <FuelLegend />
            </div>
          </div>
        </div>
        <div v-else class="pb-box">
          <a-table class="pb-table" :columns="columns" :data-source="buses" row-key="vehicle_id" size="small" :pagination="false" bordered
            :scroll="{ x: 'max-content' }" :custom-row="r => (r.unregistered ? {} : { onClick: () => openBus(r), style: 'cursor: pointer' })"
            :row-class-name="(r, i) => (r.unregistered ? 'pb-unreg' : (i % 2 ? '' : 'pb-tint'))">
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'bus' && record.unregistered">
                <a-tooltip :title="tr('This plate sells in Jelaf but is not a bus of Murano: asked to Operaciones. Its departures are not in the other boards yet.', 'Esta placa vende en Jelaf pero no es un bus de Murano: consultado a Operaciones. Sus salidas aún no están en los otros tableros.')">
                  <b>{{ record.plate }}</b> <span class="pb-cat">{{ tr('Bus not registered', 'Bus no registrado') }}</span>
                </a-tooltip>
              </template>
              <template v-else-if="column.key === 'bus'"><b>{{ busName(record.bus) }}</b> <span class="pb-cat">{{ record.category }}</span></template>
              <template v-else-if="column.key === 'occupancy'">{{ record.occupancy != null ? record.occupancy + ' %' : '—' }}</template>
              <template v-else-if="column.key === 'net'"><b :class="record.net < 0 ? 'pb-neg' : 'pb-pos'">{{ plain(record.net) }}</b></template>
              <template v-else-if="column.key === 'fuel'">
                <span :class="[fuelSumCls(record.fuel_val, record.fuel), { 'pb-help': record.fuel_loads }]" :title="busFuelTip(record)">{{ plain(record.fuel) }}</span><a-tooltip v-if="record.missing_fuel" :title="tr(`${record.missing_fuel} departures without fuel recorded`, `${record.missing_fuel} salidas sin combustible registrado`)"><span class="pb-warn"> *</span></a-tooltip>
              </template>
              <template v-else-if="column.money">{{ plain(get(record, column.dataIndex)) }}</template>
            </template>
            <template #summary>
              <a-table-summary fixed>
                <a-table-summary-row class="pb-total">
                  <a-table-summary-cell :index="0"><b>{{ tr('Total', 'Total') }}</b></a-table-summary-cell>
                  <a-table-summary-cell v-for="(c, i) in leafCols.slice(1)" :key="c.key" :index="i + 1" :align="c.align">
                    <b :class="c.key === 'fuel' ? fuelSumCls(data.totals?.fuel_val, data.totals?.fuel) : ''">{{ totalOf(c) }}</b>
                  </a-table-summary-cell>
                </a-table-summary-row>
              </a-table-summary>
            </template>
          </a-table>
          <FuelLegend />
        </div>
      </a-spin>
    </a-card>
    <a-empty v-else-if="!loading" :description="tr('Pick a company with Transport in the top bar to see this.', 'Elige una compañía con Transporte en la barra superior para ver esto.')" />

    <!-- One bus: its round trips, as on the client's sheet per bus. -->
    <a-modal v-model:open="busOpen" :footer="null" width="96vw" :style="{ top: '16px', maxWidth: '1400px' }"
      :title="bus ? `${bus.bus} · ${bus.plate} · ${bus.category}${bus.seats ? ' · ' + bus.seats + ' ' + tr('seats', 'asientos') : ''}` : ''">
      <a-spin :spinning="busLoading">
        <a-table v-if="bus" class="pb-table" :columns="tripColumns" :data-source="bus.rows" :row-key="(r, i) => i" size="small" :pagination="false" bordered :scroll="{ y: 'calc(100vh - 220px)' }">
          <template #bodyCell="{ column, record }">
            <!-- Where the departure's figures come from (2026-11-25): only AuraSoft's production report brings parcels and excess. -->
            <template v-if="column.key === 'out_at' || column.key === 'back_at'">
              <template v-if="record[column.key === 'out_at' ? 'out' : 'back']">
                {{ dt(record[column.key === 'out_at' ? 'out' : 'back'].at) }}
                <a-tooltip :title="srcHelp(record[column.key === 'out_at' ? 'out' : 'back'].source)">
                  <span :class="['pb-src', 'pb-src-' + srcKey(record[column.key === 'out_at' ? 'out' : 'back'].source)]">{{ srcShort(record[column.key === 'out_at' ? 'out' : 'back'].source) }}</span>
                </a-tooltip>
              </template>
              <template v-else>—</template>
            </template>
            <template v-else-if="column.key === 'net'"><b :class="record.net < 0 ? 'pb-neg' : 'pb-pos'">{{ plain(record.net) }}</b></template>
            <!-- The round trip's fuel, typed by whoever runs the departures (2026-11-24: the one figure AuraSoft lacks). -->
            <template v-else-if="column.key === 'fuel'">
              <!-- Repsol's real loads of the round trip (2026-12-21): blue, not typed; the popup lists them + the per-km reference. -->
              <span v-if="record.fuel_val" class="fuel-ok pb-help" :title="fuelLoadsTip(record)">{{ plain(record.fuel) }}</span>
              <a-input-number v-else-if="canFuel" :value="record.fuel || null" size="small" :min="0" :step="10" :precision="2" :controls="false"
                :class="['pb-fuel', { 'pb-fuel-miss': record.fuel_missing, 'fuel-calc': record.fuel && !record.fuel_val }]" :placeholder="tr('fuel', 'comb.')"
                @blur="e => saveFuel(record, e.target.value)" @press-enter="e => e.target.blur()" />
              <template v-else><span :class="record.fuel ? 'fuel-calc' : ''">{{ plain(record.fuel) }}</span><span v-if="record.fuel_missing" class="pb-warn"> *</span></template>
            </template>
            <template v-else-if="column.key === 'toll'">
              <a-tooltip v-if="record.toll_est" :title="tr('No toll recorded: the route\'s toll.', 'Sin peaje registrado: el peaje de la ruta.')"><span class="pb-est">{{ plain(record.toll) }}</span></a-tooltip>
              <template v-else>{{ plain(record.toll) }}</template>
            </template>
            <template v-else-if="column.money">{{ get(record, column.dataIndex) != null ? plain(get(record, column.dataIndex)) : '—' }}</template>
            <template v-else-if="column.num">{{ get(record, column.dataIndex) ?? '—' }}</template>
          </template>
          <template #summary>
            <a-table-summary fixed>
              <a-table-summary-row class="pb-total">
                <a-table-summary-cell v-for="(c, i) in tripLeaf" :key="c.key" :index="i" :align="c.align"><b>{{ i === 0 ? tr('Total', 'Total') : tripTotal(c) }}</b></a-table-summary-cell>
              </a-table-summary-row>
            </a-table-summary>
          </template>
        </a-table>
        <div class="pb-note">{{ canFuel
          ? tr('Type the round trip\'s fuel and press Enter; it is shared half and half between the departure from Lima and the return. Orange = fuel missing; grey toll = the route\'s.', 'Escriba el combustible de la vuelta y presione Enter; se reparte mitad y mitad entre la salida de Lima y el retorno. Naranja = falta combustible; peaje en gris = el de la ruta.')
          : tr('* fuel not recorded for one of the trips. Fuel and toll of a round trip are shared half and half between the departure from Lima and the return.', '* combustible no registrado en uno de los viajes. El combustible y el peaje de una vuelta se reparten mitad y mitad entre la salida de Lima y el retorno.') }}</div>
        <FuelLegend />
      </a-spin>
    </a-modal>
  </div>
</template>

<script setup>
import FuelLegend from './FuelLegend.vue';
import { fuelSumCls, fuelSumTip, fuelLoadsTip } from '../lib/fuelSource';
// A bus's fuel popup (2026-12-21): validated or not, then its Repsol loads and the per-km reference (never added).
const busFuelTip = r => [fuelSumTip(r.fuel_val, r.fuel), r.fuel_loads ? fuelLoadsTip(r, false) : ''].filter(Boolean).join('\n\n');
import { computed, inject, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import { FileExcelOutlined, FilePdfOutlined, SwapOutlined, InfoCircleOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { useTransportCharts } from '../lib/transportCharts';
import { useAuthStore } from '../stores/auth';
import { getActingCompanyId } from '../lib/actingCompany';
import TransportStrip from './TransportStrip.vue';
import { boardDir } from '../lib/boardDirection';

const props = defineProps({ range: { type: Array, default: null } });
const { money, tr } = useTransportCharts();
const auth = useAuthStore();
const canFuel = computed(() => auth.can('transport_departures_manage'));

// Excel / PDF of the period (2026-11-24): her "PRODUCCION POR BUS" file.
const exporting = ref('');
const rootEl = ref(null);
const boardTab = inject('boardTab', null);
const inBoard = computed(() => !!boardTab && boardTab.value === 'transport_production');
async function exportFile(format) {
  exporting.value = format;
  try {
    const p = period();
    // PDF = a print screen of the board as it is (user's rule, 2026-12-01).
    if (format === 'pdf') {
      const { screenPdf } = await import('../lib/screenPdf');
      await screenPdf(rootEl.value, { fileName: `Produccion por bus ${dayjs(p.from).format('DD-MM-YYYY')}_al_${dayjs(p.to).format('DD-MM-YYYY')}.pdf`,
        title: tr('Production per bus', 'Producción por bus'), subtitle: `${dayjs(p.from).format('DD-MM-YYYY')} – ${dayjs(p.to).format('DD-MM-YYYY')}` });
      return;
    }
    const cid = getActingCompanyId();
    const q = new URLSearchParams({ kind: 'production', format, from: p.from, to: p.to, ...(cid ? { company_id: cid } : {}) });
    const stamp = `${dayjs(p.from).format('DD-MM-YYYY')}_al_${dayjs(p.to).format('DD-MM-YYYY')}`;
    await http.download(`transport/production/export?${q}`, `PRODUCCION POR BUS ${stamp}.${format}`);
  } catch (e) { message.error(tr('The file could not be made.', 'No se pudo generar el archivo.')); } finally { exporting.value = ''; }
}

// A round trip's fuel: saved when the field is left (Enter blurs it), then the bus and the board reload.
async function saveFuel(row, raw) {
  const value = raw === '' || raw == null ? null : Number(String(raw).replace(/,/g, ''));
  if ((value ?? 0) === (Number(row.fuel) || 0) && !(value === null && row.fuel)) return;
  const ids = [row.out?.id, row.back?.id].filter(Boolean);
  try {
    await http.post('transport/production/fuel', { trip_ids: ids, amount: value });
    message.success(tr('Fuel saved', 'Combustible guardado'), 1.5);
    const keep = bus.value?.vehicle_id;
    load();
    if (keep) bus.value = await http.get('transport/production', { ...period(), vehicle_id: keep });
  } catch (e) { message.error(e?.data?.message || tr('It could not be saved.', 'No se pudo guardar.')); }
}

const loading = ref(false);
const data = ref({ enabled: false, buses: [], totals: {} });
const buses = computed(() => data.value.buses || []);
const services = computed(() => data.value.by_service || []);
const period = () => {
  const today = dayjs().format('YYYY-MM-DD');
  return { from: props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD'), to: props.range?.[1] && props.range[1] < today ? props.range[1] : today };
};
async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/production', period()); } catch (e) { data.value = { enabled: false, buses: [], totals: {} }; } finally { loading.value = false; }
}
onMounted(load);
watch(() => props.range, load, { deep: true });

const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
const busName = n => String(n).replace(/^Bus\s+/i, '');
const get = (o, path) => (Array.isArray(path) ? path.reduce((x, k) => (x == null ? x : x[k]), o) : o[path]);
const dt = d => dayjs(d).format('DD/MM hh:mm A');

// The totals of one origin (Lima / Chiclayo), summed from the buses, with its occupancy.
const originTotals = computed(() => {
  const tot = data.value.totals || {};
  const side = key => addUp(buses.value.filter(b => b[key]?.trips).map(b => flat(b, b[key])));
  const lima = { ...side('lima'), occupancy: tot.occ_lima };
  const chiclayo = { ...side('chiclayo'), occupancy: tot.occ_chiclayo };
  return { lima, chiclayo };
});
// Cards with the Caja convention (user, 2026-12-04): Salidas joins its number and its money in one box; the Result box
// carries the net on top and its deducted costs (fuel + toll) below. They follow the direction button (user, 2026-12-04:
// "las tarjetas deben cambiar de acuerdo a por origen"): one direction -> that origin's figures; "all" -> the two together.
const tiles = computed(() => {
  const t = data.value.totals || {};
  const dir = boardDir.value;
  const resultHelp = tr("Like the client's sheet; the other costs are in Profit by route.", 'Como la hoja del cliente; los demás costos están en Rentabilidad.');
  if (dir === 'lima' || dir === 'chiclayo') {
    const s = originTotals.value[dir];
    const name = dir === 'lima' ? 'Lima → Chiclayo' : 'Chiclayo → Lima';
    return [
      { label: tr('Departures', 'Salidas'), value: s.trips ?? 0, note: name, parts: [
        { label: tr('Tickets', 'Pasajes'), value: money(s.tickets || 0) },
        { label: tr('Parcels + excess', 'Encom. + exceso'), value: money((s.parcels || 0) + (s.excess || 0)) },
      ] },
      { label: tr('Passengers', 'Pasajeros'), value: Number(s.pax || 0).toLocaleString('en-US') },
      { label: tr('Occupancy', 'Ocupación'), value: s.occupancy != null ? `${s.occupancy} %` : '—' },
      { label: tr('Income', 'Ingresos'), value: money(s.total || 0), help: tr('Tickets + parcels + excess luggage.', 'Pasajes + encomiendas + exceso de equipaje.') },
      { label: tr('Result = Income − (Fuel + Toll)', 'Resultado = Ingreso − (Combustible + Peaje)'), value: money(s.net || 0), help: resultHelp,
        parts: [
          { label: tr('Fuel', 'Combustible'), value: money(s.fuel || 0), help: fuelSumTip(s.fuel_val, s.fuel) },
          { label: tr('Tolls', 'Peaje'), value: money(s.toll || 0) },
        ] },
    ];
  }
  return [
    { label: tr('Departures', 'Salidas'), value: t.trips ?? 0, parts: [
      { label: tr('From Lima', 'Salidas Lima'), value: money(t.lima || 0) },
      { label: tr('From Chiclayo', 'Salidas Chiclayo'), value: money(t.chiclayo || 0) },
    ] },
    { label: tr('Passengers', 'Pasajeros'), value: Number(t.pax || 0).toLocaleString('en-US') },
    { label: tr('Occupancy', 'Ocupación'), value: t.occupancy != null ? `${t.occupancy} %` : '—' },
    { label: tr('Income', 'Ingresos'), value: money(t.income || 0), help: tr('Tickets + parcels + excess luggage.', 'Pasajes + encomiendas + exceso de equipaje.') },
    { label: tr('Result = Income − (Fuel + Toll)', 'Resultado = Ingreso − (Combustible + Peaje)'), value: money(t.net || 0), help: resultHelp,
      parts: [
        { label: tr('Fuel', 'Combustible'), value: money(t.fuel || 0), help: fuelSumTip(t.fuel_val, t.fuel) + (t.missing_fuel ? tr(`. ${t.missing_fuel} departures without fuel recorded.`, `. ${t.missing_fuel} salidas sin combustible registrado.`) : '') },
        { label: tr('Tolls', 'Peaje'), value: money(t.toll || 0) },
      ] },
  ];
});

const side = (key, title) => ({
  title, children: [
    { title: 'Pax', key: key + 'pax', dataIndex: [key, 'pax'], align: 'right', width: 46, num: true },
    { title: tr('Tickets', 'Pasajes'), key: key + 'tickets', dataIndex: [key, 'tickets'], align: 'right', width: 76, money: true },
    { title: tr('Parcels', 'Encom.'), key: key + 'parcels', dataIndex: [key, 'parcels'], align: 'right', width: 66, money: true },
    { title: tr('Excess', 'Exceso'), key: key + 'excess', dataIndex: [key, 'excess'], align: 'right', width: 56, money: true },
    { title: 'Total', key: key + 'total', dataIndex: [key, 'total'], align: 'right', width: 80, money: true },
  ],
});
const columns = computed(() => [
  { title: tr('Bus / service', 'Bus / servicio'), key: 'bus', dataIndex: 'bus', width: 118, ellipsis: true },
  side('lima', tr('Departures from Lima', 'Salidas de Lima')),
  side('chiclayo', tr('Departures from Chiclayo', 'Salidas de Chiclayo')),
  { title: tr('Total income', 'Total ingresos'), key: 'income', dataIndex: 'income', align: 'right', width: 86, money: true },
  { title: tr('Fuel', 'Combustible'), key: 'fuel', dataIndex: 'fuel', align: 'right', width: 84, money: true },
  { title: tr('Tolls', 'Peaje'), key: 'toll', dataIndex: 'toll', align: 'right', width: 68, money: true },
  { title: tr('Total', 'Total'), key: 'net', dataIndex: 'net', align: 'right', width: 88, money: true },
  { title: tr('Occ.', 'Ocup.'), key: 'occupancy', dataIndex: 'occupancy', align: 'right', width: 46 },
]);
const leafCols = computed(() => columns.value.flatMap(c => c.children || [c]));
function totalOf(c) {
  if (c.key === 'occupancy') return data.value.totals?.occupancy != null ? `${data.value.totals.occupancy} %` : '';
  const s = buses.value.reduce((a, b) => a + Number(get(b, c.dataIndex) || 0), 0);
  return c.money ? plain(s) : s.toLocaleString('en-US');
}

// ---- "Por Origen" (user, 2026-11-29): departures from Lima, from Chiclayo, and the two together, each with its total.
// Each departure keeps its own fuel and toll (a round trip's are shared half and half), so every side has its net.
// Opens separated by direction (user, 2026-12-04: "sepáralos por lima-chi chic-lima"): one block per sentido, then both.
const byOrigin = ref(true);
const NUM_KEYS = ['trips', 'pax', 'seats', 'tickets', 'parcels', 'excess', 'total', 'fuel', 'fuel_val', 'toll', 'net', 'missing_fuel'];
const flat = (b, s) => ({ vehicle_id: b.vehicle_id, bus: b.bus, plate: b.plate, category: b.category, unregistered: b.unregistered, ...s, egresos: Number(s.fuel || 0) + Number(s.toll || 0) });
const addUp = rows => {
  const t = Object.fromEntries(NUM_KEYS.map(k => [k, rows.reduce((a, r) => a + Number(r[k] || 0), 0)]));
  t.egresos = t.fuel + t.toll;
  return t;
};
const originSections = computed(() => {
  const tot = data.value.totals || {};
  const side = key => buses.value.filter(b => b[key]?.trips).map(b => flat(b, b[key]));
  const lima = side('lima');
  const cix = side('chiclayo');
  const both = buses.value.map(b => {
    const s = Object.fromEntries(NUM_KEYS.map(k => [k, Number(b.lima?.[k] || 0) + Number(b.chiclayo?.[k] || 0)]));
    return flat(b, { ...s, occupancy: b.occupancy });
  });
  const all = [
    { key: 'lima', title: tr('Lima → Chiclayo', 'Lima → Chiclayo'), rows: lima, totals: { ...addUp(lima), occupancy: tot.occ_lima } },
    { key: 'chiclayo', title: tr('Chiclayo → Lima', 'Chiclayo → Lima'), rows: cix, totals: { ...addUp(cix), occupancy: tot.occ_chiclayo } },
    { key: 'both', title: tr('Total Lima + Chiclayo', 'Total Lima + Chiclayo'), rows: both, totals: { ...addUp(both), occupancy: tot.occupancy } },
  ];
  // The board's direction button (lib/boardDirection): one direction = only its section, full width, no Total.
  return boardDir.value === 'all' ? all : all.filter(s => s.key === boardDir.value).map(s => ({ ...s, wide: true }));
});

// ---- one bus
const busOpen = ref(false);
const busLoading = ref(false);
const bus = ref(null);
async function openBus(r) {
  busOpen.value = true;
  busLoading.value = true;
  bus.value = null;
  try { bus.value = await http.get('transport/production', { ...period(), vehicle_id: r.vehicle_id }); } finally { busLoading.value = false; }
}
const leg = (key, title) => ({
  title, children: [
    { title: tr('Date / time', 'Fecha / hora'), key: key + '_at', dataIndex: [key, 'at'], width: 108 },
    { title: 'Pax', key: key + 'pax', dataIndex: [key, 'pax'], align: 'right', width: 40, num: true },
    { title: tr('Tickets', 'Pasajes'), key: key + 'tickets', dataIndex: [key, 'tickets'], align: 'right', width: 74, money: true },
    { title: tr('Parcels', 'Encom.'), key: key + 'parcels', dataIndex: [key, 'parcels'], align: 'right', width: 66, money: true },
    { title: tr('Excess', 'Exceso'), key: key + 'excess', dataIndex: [key, 'excess'], align: 'right', width: 58, money: true },
    { title: tr('Income', 'Ingreso'), key: key + 'total', dataIndex: [key, 'total'], align: 'right', width: 80, money: true },
  ],
});
const tripColumns = computed(() => [
  leg('out', tr('Departure from Lima', 'Salida de Lima')),
  leg('back', tr('Return from Chiclayo', 'Retorno de Chiclayo')),
  { title: tr('Round trip income', 'Ingreso vuelta'), key: 'income', dataIndex: 'income', align: 'right', width: 88, money: true },
  { title: tr('Fuel', 'Combustible'), key: 'fuel', dataIndex: 'fuel', align: 'right', width: 86, money: true },
  { title: tr('Tolls', 'Peaje'), key: 'toll', dataIndex: 'toll', align: 'right', width: 70, money: true },
  { title: tr('Total', 'Total'), key: 'net', dataIndex: 'net', align: 'right', width: 90, money: true },
]);
const srcKey = s => (s === 'aurasoft' ? 'a' : s === 'report' ? 'r' : 'm');
const srcShort = s => ({ a: 'AS', r: 'RD', m: 'M' })[srcKey(s)];
const srcHelp = s => ({
  a: tr('From AuraSoft\'s "Production per bus" report: passengers, tickets, parcels and excess.', 'Del «Reporte producción por bus» de AuraSoft: pasajeros, pasajes, encomiendas y exceso.'),
  r: tr('From the client\'s daily report: passengers and amount only, no parcels or excess. Upload AuraSoft\'s production report for these dates to complete it.', 'Del reporte del día del cliente: solo pasajeros y monto, sin encomiendas ni exceso. Suba el «Reporte producción por bus» de AuraSoft de esas fechas para completarlo.'),
  m: tr('Registered in Murano (POS / daily departures).', 'Registrada en Murano (POS / salidas del día).'),
})[srcKey(s)];
const tripLeaf = computed(() => tripColumns.value.flatMap(c => c.children || [c]));
function tripTotal(c) {
  if (String(c.key).endsWith('_at')) return '';
  const s = (bus.value?.rows || []).reduce((a, r) => a + Number(get(r, c.dataIndex) || 0), 0);
  return c.money ? plain(s) : s.toLocaleString('en-US');
}
</script>

<style scoped>
.pb-box { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; overflow: hidden; }
.pb-table :deep(.ant-table-thead > tr > th) { padding: 3px 5px !important; font-size: 11.5px; line-height: 1.25; text-align: center; }
.pb-table :deep(.ant-table-tbody > tr > td), .pb-table :deep(.ant-table-summary td) { padding: 2px 5px !important; font-size: 12.5px; white-space: nowrap; font-variant-numeric: tabular-nums; }
.pb-table :deep(tr.pb-tint > td) { background: rgba(42, 120, 214, 0.07); }
/* A plate of Jelaf that is not a bus of Murano (2026-11-26): in red until Operaciones confirms it. */
.pb-table :deep(tr.pb-unreg > td) { background: rgba(207, 19, 34, 0.10) !important; color: #cf1322; }
.pb-table :deep(tr.pb-unreg > td b) { color: #cf1322; }
.pb-table :deep(.pb-total td) { background: rgba(42, 120, 214, 0.14) !important; }
.pb-pos { color: #15803d; }
.pb-cat { font-size: 10.5px; opacity: 0.6; margin-left: 4px; }
.pb-neg { color: #d03b3b; }
.pb-src { display: inline-block; margin-left: 4px; padding: 0 4px; border-radius: 4px; font-size: 10px; line-height: 15px; font-weight: 600; cursor: help; }
.pb-src-a { background: #e6f4ff; color: #0958d9; }
.pb-src-r { background: #fff7e6; color: #d46b08; }
.pb-src-m { background: #f0f0f0; color: #595959; }
.pb-warn { color: #d97706; font-weight: 700; cursor: help; }
.pb-note { font-size: 11.5px; opacity: 0.7; margin-top: 6px; }
.pb-svc { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 6px; margin: 6px 0; }
.pb-svc-c { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 6px; padding: 4px 8px; min-width: 0; }
.pb-svc-t { font-weight: 600; font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pb-svc-t span { font-weight: 400; opacity: 0.6; font-size: 11px; margin-left: 4px; }
.pb-svc-v { display: flex; flex-wrap: wrap; gap: 0 10px; font-size: 11.5px; font-variant-numeric: tabular-nums; }
.pb-tools { display: flex; align-items: center; justify-content: flex-end; gap: 6px; margin: 6px 0; }
.pb-tools:empty { margin: 0; }
.pb-btns { display: inline-flex; align-items: center; gap: 6px; }
.pb-i { opacity: 0.5; cursor: help; }
.pb-est { opacity: 0.5; cursor: help; }
/* "Por Origen": the Ventas board's layout and colours (TransportDaySalesPanel). */
.ds-grid { display: grid; gap: 10px; grid-template-columns: 1fr; }
@media (min-width: 1100px) { .ds-grid { grid-template-columns: 1fr 1fr; } .ds-wide { grid-column: 1 / -1; } }
.ds-half { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; overflow: auto; min-width: 0; }
.ds-head { padding: 5px 10px; font-weight: 600; font-size: 13px; }
.ds-head span { font-weight: 400; opacity: 0.75; font-size: 12px; margin-left: 6px; }
.ds-lima { background: #e6f4ff; color: #0958d9; }
.ds-chiclayo { background: #f9f0ff; color: #531dab; }
.ds-both { background: #f6ffed; color: #237804; }
.ds-table { width: 100%; border-collapse: collapse; font-size: 12.5px; font-variant-numeric: tabular-nums; }
.ds-table th { font-size: 11.5px; font-weight: 600; padding: 3px 5px; text-align: left; border-bottom: 1px solid rgba(128, 128, 128, 0.25); white-space: nowrap; }
.ds-table th.ds-in { color: #157a26; }
.ds-table th.ds-out { color: #a35a05; }
.ds-table td { padding: 2px 5px; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, 0.1); }
.ds-table .r { text-align: right; }
.ds-table tr.tint td { background: rgba(42, 120, 214, 0.06); }
.ds-table tr.click { cursor: pointer; }
.ds-table tr.click:hover td { background: rgba(42, 120, 214, 0.14); }
.ds-table tr.unreg td { background: rgba(207, 19, 34, 0.10); color: #cf1322; }
.ds-table tfoot td { background: rgba(42, 120, 214, 0.12); border-top: 1px solid rgba(128, 128, 128, 0.3); border-bottom: none; }
.ds-table td.nw { overflow: hidden; text-overflow: ellipsis; max-width: 120px; }
.svc { font-size: 9.5px; opacity: 0.6; }
.fuel-h { cursor: help; border-bottom: 1px dotted #98a2b3; }
.pb-fuel { width: 92px; }
.pb-help { cursor: help; border-bottom: 1px dotted currentColor; }
.pb-fuel :deep(input) { text-align: right; padding: 0 6px; height: 22px; font-variant-numeric: tabular-nums; }
.pb-fuel-miss { border-color: #d97706; background: rgba(217, 119, 6, 0.08); }
</style>
