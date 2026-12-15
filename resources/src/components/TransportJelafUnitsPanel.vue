<template>
  <!-- "Liquidación por bus" (2026-12-15): Jelaf's Liquidación de Unidades por boleto (GX34) -- per plate the departures,
       tickets and parcels, the gross, the commission and the net. App\Services\TransportJelafBoards::units. By departure
       date. Live (user's rule "vivo"): every tile and row opens its tickets in a modal; no scrollbar on the board. -->
  <div>
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <TransportStrip :items="tiles" :toggle="false" />
        <div v-if="coverNote" class="ju-note">{{ coverNote }}</div>
        <a-empty v-if="!Number(data.totals?.net)" :description="tr('No Jelaf settlement in this period.', 'Sin liquidación de Jelaf en este período.')" />
        <div v-else class="ju-grid">
          <div class="ju-box ju-wide">
            <h3 class="sec-h">{{ tr('By bus', 'Por bus') }} <small>{{ tr('click a bus to see its tickets', 'clic en un bus para ver sus boletos') }}</small></h3>
            <div class="ju-bar">
              <a-tooltip v-for="(b, i) in data.buses" :key="b.name" :title="`${b.name}: ${money(b.net)} (${pct(b.net)} %)`">
                <span class="ju-seg ju-click" :style="{ width: pct(b.net) + '%', background: COLORS[i % COLORS.length] }" @click="openBus(b)">{{ pct(b.net) >= 6 ? b.name : '' }}</span>
              </a-tooltip>
            </div>
            <a-table :columns="busCols" :data-source="(data.buses || []).slice(0, TOP)" row-key="name" size="small" :pagination="false" class="ju-table"
              :custom-row="r => ({ onClick: () => openBus(r), class: 'ju-click', title: tr('Click to see the detail', 'Clic para ver el detalle') })" />
            <a v-if="(data.buses || []).length > TOP" class="ju-all" @click="all = { title: tr('By bus', 'Por bus'), rows: data.buses, cols: busCols, field: 'channel' }">{{ tr(`See all (${data.buses.length})`, `Ver todos (${data.buses.length})`) }}</a>
          </div>
          <div class="ju-box">
            <h3 class="sec-h">{{ tr('By destination', 'Por destino') }}</h3>
            <a-table :columns="destCols" :data-source="(data.destinations || []).slice(0, 8)" row-key="name" size="small" :pagination="false" class="ju-table"
              :custom-row="r => ({ onClick: () => detail = { title: `${tr('Destination', 'Destino')}: ${r.name}`, params: { code: 'GX34', field: 'branch', value: r.name } }, class: 'ju-click' })" />
          </div>
          <div class="ju-box">
            <h3 class="sec-h">{{ tr('Net per day', 'Neto por día') }}</h3>
            <div class="ju-days">
              <a-tooltip v-for="d in data.days" :key="d.name" :title="`${date(d.name)}: ${money(d.net)} · ${d.departures} ${tr('departures', 'salidas')}`">
                <div class="ju-day ju-click" @click="detail = { title: `${tr('Settlement of', 'Liquidación del')} ${date(d.name)}`, params: { code: 'GX34', field: 'day', value: d.name } }">
                  <span :style="{ height: dayPct(d.net) + '%' }" /><small v-if="(data.days || []).length <= 31">{{ dayjs(d.name).format('DD') }}</small>
                </div>
              </a-tooltip>
            </div>
          </div>
        </div>
        <div class="ju-note">{{ tr('Jelaf\'s cash expenses (G09) carry no bus (their BUS column is empty), so they are not taken off per bus here; the costs per bus are in Profit and Fuel.',
          'Los gastos de caja de Jelaf (G09) no traen el bus (su columna BUS viene vacía), por eso aquí no se restan por bus; los costos por bus están en Rentabilidad y Combustible.') }}</div>
        <JelafDetailModal v-if="all" :title="all.title" :groups="all.rows" :group-cols="all.cols" @close="all = null" @pick="r => { all = null; openBus(r); }" />
        <JelafDetailModal v-if="detail" :title="detail.title" :params="{ ...period(), ...detail.params }" @close="detail = null" />
        <div v-if="gapNote" class="j-red-band">{{ gapNote }}</div>
      </a-spin>
    </a-card>
    <a-empty v-else-if="!loading" :description="tr('Pick a company with Transport in the top bar to see this.', 'Elige una compañía con Transporte en la barra superior para ver esto.')" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import http from '../lib/http';
import { useTransportCharts } from '../lib/transportCharts';
import { useFormat } from '../composables/useFormat';
import TransportStrip from './TransportStrip.vue';
import JelafDetailModal from './JelafDetailModal.vue';

const props = defineProps({ range: { type: Array, default: null } });
const { money, tr } = useTransportCharts();
const { date } = useFormat();
const COLORS = ['#4B49AC', '#1BCFB4', '#FFB64D', '#FE7C96', '#3F8EF7', '#8F5FE8', '#7DA0FA', '#98BDFF'];

const loading = ref(false);
const data = ref({ enabled: false });
function period() {
  const today = dayjs().format('YYYY-MM-DD');
  return { from: props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD'), to: props.range?.[1] && props.range[1] < today ? props.range[1] : today };
}
async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/jelaf-board/units', period()); } catch (e) { data.value = { enabled: false }; } finally { loading.value = false; }
}
onMounted(load);
watch(() => props.range, load, { deep: true });

const TOP = 8;
const all = ref(null);
const detail = ref(null);
const openBus = b => { detail.value = { title: `${tr('Bus', 'Bus')} ${b.name}`, params: { code: 'GX34', field: 'channel', value: b.name } }; };
const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
const net = computed(() => Number(data.value.totals?.net || 0));
const pct = v => (net.value ? Math.round((Number(v) / net.value) * 1000) / 10 : 0);
const dayMax = computed(() => Math.max(1, ...(data.value.days || []).map(d => Number(d.net))));
const dayPct = v => Math.round((Number(v) / dayMax.value) * 100);
const n = (key, title, w = 90, isMoney = true) => ({ title, key, dataIndex: key, align: 'right', width: w, customRender: ({ value }) => (isMoney ? plain(value) : Number(value || 0).toLocaleString('en-US')) });
const busCols = computed(() => [
  { title: tr('Plate', 'Placa'), key: 'name', dataIndex: 'name', width: 90 },
  n('departures', tr('Departures', 'Salidas'), 70, false), n('tickets', tr('Tickets', 'Boletos'), 70, false), n('parcels', tr('Parcels', 'Encom.'), 65, false),
  n('psj_gross', tr('Tickets gross', 'Pasajes bruto'), 100), n('psj_comm', tr('Commission', 'Comisión'), 90), n('psj_net', tr('Tickets net', 'Pasajes neto'), 100),
  n('enc_net', tr('Parcels net', 'Encom. neto'), 95), n('net', tr('Total net', 'Neto total'), 100),
  { title: tr('Net / departure', 'Neto / salida'), key: 'per', align: 'right', width: 100, customRender: ({ record }) => plain(record.departures ? record.net / record.departures : 0) },
  { title: '%', key: 'pct', align: 'right', width: 55, customRender: ({ record }) => `${pct(record.net)} %` },
]);
const destCols = computed(() => [
  { title: tr('Destination', 'Destino'), key: 'name', dataIndex: 'name', ellipsis: true },
  n('departures', tr('Dep.', 'Sal.'), 50, false), n('net', tr('Net', 'Neto'), 95),
]);
const coverNote = computed(() => {
  const a = data.value.available;
  return a?.from ? tr(`Jelaf data loaded from ${date(a.from)} to ${date(a.to)} (Liquidación de Unidades, by ticket).`, `Datos de Jelaf cargados del ${date(a.from)} al ${date(a.to)} (Liquidación de Unidades, por boleto).`) : '';
});
const gapNote = computed(() => {
  const a = data.value.available;
  const today = dayjs().format('YYYY-MM-DD');
  const from = props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD');
  const to = props.range?.[1] && props.range[1] < today ? props.range[1] : dayjs().subtract(1, 'day').format('YYYY-MM-DD');
  if (!a?.from) return tr('There is no Jelaf data for this board yet.', 'Todavía no hay datos de Jelaf para este tablero.');
  if (a.from <= from && a.to >= to) return '';
  return tr(`Incomplete information: Jelaf data only from ${date(a.from)} to ${date(a.to)}, not the whole period (${date(from)} to ${date(to)}).`,
    `Información incompleta: solo hay datos de Jelaf del ${date(a.from)} al ${date(a.to)}, no de todo el período (${date(from)} al ${date(to)}).`);
});
const tiles = computed(() => {
  const t = data.value.totals || {};
  const all = (title, field = 'all') => () => { detail.value = { title, params: { code: 'GX34', field } }; };
  return [
    { label: tr('Total net', 'Neto total'), value: money(t.net || 0), onClick: all(tr('Settlement', 'Liquidación')), help: tr('Tickets net + parcels net, after commission and the parcels\' IGV (Jelaf GX34).', 'Pasajes neto + encomiendas neto, después de la comisión y del IGV de encomiendas (Jelaf GX34).') },
    { label: tr('Tickets gross', 'Pasajes bruto'), value: money(t.psj_gross || 0), onClick: all(tr('Settlement', 'Liquidación')) },
    { label: tr('Commission', 'Comisión'), value: `${money(t.commission || 0)} (${t.comm_pct || 0} %)`, onClick: all(tr('Tickets with commission', 'Boletos con comisión'), 'commission'), help: tr('What Jelaf takes off each ticket in the bus settlement.', 'Lo que Jelaf descuenta de cada boleto en la liquidación del bus.') },
    { label: tr('Parcels net', 'Encomiendas neto'), value: money(t.enc_net || 0), onClick: all(tr('Settlement', 'Liquidación')), help: tr('Parcels gross minus IGV.', 'Encomiendas bruto menos IGV.') },
    { label: tr('Buses', 'Buses'), value: t.buses || 0 },
    { label: tr('Departures', 'Salidas'), value: t.departures || 0 },
    { label: tr('Net per departure', 'Neto por salida'), value: money(t.per_departure || 0) },
    { label: tr('Average per bus', 'Promedio por bus'), value: money(t.avg_bus || 0) },
  ];
});
</script>

<style scoped>
.j-red-band { margin: 8px 0 0; padding: 7px 12px; border-radius: 6px; background: #cf1322; color: #fff; font-size: 13px; font-weight: 600; text-align: center; }
.ju-note { font-size: 11.5px; opacity: 0.65; margin: 4px 0; }
.ju-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 6px; }
.ju-wide { grid-column: span 2; }
.ju-box { min-width: 0; background: color-mix(in srgb, var(--sc) 6%, #fff); border: 1px solid color-mix(in srgb, var(--sc) 35%, #fff); border-top: 4px solid var(--sc); border-radius: 10px; padding: 6px 8px 8px; box-shadow: 0 2px 8px rgba(30, 40, 90, 0.07); }
.ju-box > .sec-h { color: #fff !important; background: var(--sc) !important; border: none !important; margin: -6px -8px 6px; padding: 5px 9px; border-radius: 6px 6px 0 0; font-weight: 700; }
.ju-box .sec-h small { color: #fff; opacity: .85; font-weight: 400; }
.ju-box:nth-child(3n+1) { --sc: #4B49AC; } .ju-box:nth-child(3n+2) { --sc: #12a594; } .ju-box:nth-child(3n+3) { --sc: #e8891c; }
.ju-table :deep(.ant-table) { background: transparent; }
.ju-table :deep(.ant-table-thead > tr > th) { padding: 3px 5px !important; font-size: 11.5px; background: color-mix(in srgb, var(--sc) 22%, #fff) !important; color: var(--sc) !important; }
.ju-table :deep(.ant-table-tbody > tr > td) { padding: 2px 5px !important; font-size: 12.5px; white-space: nowrap; font-variant-numeric: tabular-nums; }
.ju-click { cursor: pointer; }
.ju-table :deep(tr.ju-click:hover > td) { background: color-mix(in srgb, var(--sc) 16%, #fff) !important; }
.ju-all { display: inline-block; margin-top: 4px; font-size: 12px; font-weight: 600; color: var(--sc); }
.ju-bar { display: flex; height: 22px; border-radius: 6px; overflow: hidden; margin-bottom: 6px; gap: 2px; }
.ju-seg { color: #fff; font-size: 11px; font-weight: 600; line-height: 22px; text-align: center; overflow: hidden; white-space: nowrap; }
.ju-days { display: flex; align-items: flex-end; gap: 2px; height: 150px; }
.ju-day { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; min-width: 2px; }
.ju-day span { width: 100%; background: var(--sc); border-radius: 3px 3px 0 0; min-height: 2px; }
.ju-day small { font-size: 9.5px; opacity: .7; }
</style>
