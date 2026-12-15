<template>
  <!-- "Canales" (2026-12-10): Jelaf's Consolidado Pasajes (G08) by sales channel, point of sale, payment type and cashier,
       with the commission of each channel (GX20 + G21). App\Services\TransportJelafBoards::channels. By sale date. -->
  <div>
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <TransportStrip :items="tiles" :toggle="false" />
        <div v-if="coverNote" class="jc-note">{{ coverNote }}<span v-if="data.totals?.tickets && !data.totals?.commission"> · {{ tr('Jelaf shows no commission on these tickets (its GX20 report comes with 0).', 'Jelaf no registra comisión en estos pasajes (su reporte GX20 viene en 0).') }}</span></div>
        <a-empty v-if="!data.totals?.tickets" :description="tr('No Jelaf tickets in this period.', 'Sin pasajes de Jelaf en este período.')" />
        <div v-else class="jc-grid">
          <!-- Live (user's rule "vivo"): every row, bar and card opens its lines in a modal; no scrollbar on the board: the
               first rows, and "Ver todos (N)" opens the whole list. -->
          <div v-for="s in sections" :key="s.key" class="jc-box">
            <h3 class="sec-h">{{ s.title }}</h3>
            <div v-if="s.key === 'channels'" class="jc-bar">
              <a-tooltip v-for="(c, i) in data.channels" :key="c.name" :title="`${c.name}: ${money(c.amount)} (${pct(c.amount)} %) -- ${tr('click to see the detail', 'clic para ver el detalle')}`">
                <span class="jc-seg jc-click" :style="{ width: pct(c.amount) + '%', background: COLORS[i % COLORS.length] }" @click="open(s, c)">{{ pct(c.amount) >= 8 ? `${c.name} ${pct(c.amount)} %` : '' }}</span>
              </a-tooltip>
            </div>
            <a-table :columns="s.cols" :data-source="(s.rows || []).slice(0, TOP)" row-key="name" size="small" :pagination="false" class="jc-table"
              :custom-row="r => ({ onClick: () => open(s, r), class: 'jc-click', title: tr('Click to see the detail', 'Clic para ver el detalle') })" />
            <a v-if="(s.rows || []).length > TOP" class="jc-all" @click="all = s">{{ tr(`See all (${s.rows.length})`, `Ver todos (${s.rows.length})`) }}</a>
          </div>
          <div class="jc-box">
            <h3 class="sec-h">{{ tr('Sales per day', 'Venta por día') }}</h3>
            <div class="jc-days">
              <a-tooltip v-for="d in data.days" :key="d.name" :title="`${date(d.name)}: ${money(d.amount)} · ${d.tickets} ${tr('tickets', 'pasajes')} -- ${tr('click to see the detail', 'clic para ver el detalle')}`">
                <div class="jc-day jc-click" @click="detail = { title: `${tr('Sales of', 'Venta del')} ${date(d.name)}`, params: { code: 'G08', field: 'day', value: d.name } }">
                  <span :style="{ height: dayPct(d.amount) + '%' }" /><small>{{ dayjs(d.name).format('DD') }}</small>
                </div>
              </a-tooltip>
            </div>
          </div>
          <!-- Ventas por internet (2026-12-15, Jelaf G02 Ventas Web): per platform, with how many days ahead people buy. -->
          <div v-if="data.web?.n" class="jc-box">
            <h3 class="sec-h">{{ tr('Online sales', 'Ventas por internet') }} <small>{{ data.web.n }} · {{ money(data.web.amount) }} · {{ tr(`bought ${data.web.ahead} days ahead`, `compran ${data.web.ahead} días antes`) }}</small></h3>
            <a-table :columns="webCols" :data-source="data.web.platforms" row-key="name" size="small" :pagination="false" class="jc-table"
              :custom-row="r => ({ onClick: () => detail = { title: `${tr('Online sales', 'Ventas por internet')}: ${r.name}`, params: { code: 'G02', field: 'channel', value: r.name } }, class: 'jc-click' })" />
            <a class="jc-all" @click="all = { title: tr('Online sales by route', 'Ventas por internet por ruta'), rows: data.web.routes, cols: cols(tr('Route', 'Ruta')), web: true }">{{ tr(`By route (${data.web.routes.length})`, `Por ruta (${data.web.routes.length})`) }}</a>
          </div>
        </div>
        <!-- Alerts (user, 2026-12-10): seats sold with a made-up DNI; they stay in the totals above. -->
        <div v-if="data.blocked?.length" class="jc-alert jc-box" style="--sc: #cf1322">
          <h3 class="sec-h">{{ tr('Alerts: seats with a made-up DNI', 'Alertas: asientos con DNI inventado') }}
            <small>{{ tr(`${blockedTot.tickets} tickets · ${money(blockedTot.amount)} (${pct(blockedTot.amount)} % of the sales) -- counted in the totals above`, `${blockedTot.tickets} pasajes · ${money(blockedTot.amount)} (${pct(blockedTot.amount)} % de la venta) -- incluidos en los totales de arriba`) }}</small></h3>
          <a-table :columns="blkCols" :data-source="data.blocked" row-key="doc" size="small" :pagination="false" class="jc-table"
            :custom-row="r => ({ onClick: () => detail = { title: `DNI ${r.doc}`, params: { code: 'G08', field: 'dni', value: r.doc } }, class: 'jc-click' })" />
        </div>
        <JelafDetailModal v-if="all" :title="all.title" :groups="all.rows" :group-cols="all.cols" @close="all = null" @pick="r => { const s = all; all = null; s.web ? (detail = { title: `${s.title}: ${r.name}`, params: { code: 'G02', field: 'route', value: r.name } }) : open(s, r); }" />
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
  try { data.value = await http.get('transport/jelaf-board/channels', period()); } catch (e) { data.value = { enabled: false }; } finally { loading.value = false; }
}
// Rows on the board per section (no scrollbar); the rest with "Ver todos".
const TOP = 6;
const all = ref(null);
const detail = ref(null);
const sections = computed(() => [
  { key: 'channels', field: 'channel', title: tr('By sales channel', 'Por canal de venta'), rows: data.value.channels, cols: chCols.value },
  { key: 'payments', field: 'pay', title: tr('Payment type', 'Forma de pago'), rows: data.value.payments, cols: cols(tr('Payment', 'Pago')) },
  { key: 'points', field: 'point', title: tr('Points of sale', 'Puntos de venta'), rows: data.value.points, cols: cols(tr('Branch · point', 'Sucursal · punto')) },
  { key: 'cashiers', field: 'cashier', title: tr('Cashiers', 'Cajeros'), rows: data.value.cashiers, cols: cols(tr('Cashier', 'Cajero')) },
  { key: 'services', field: 'service', title: tr('Service', 'Servicio'), rows: data.value.services, cols: cols(tr('Service', 'Servicio')) },
]);
const open = (s, r) => { detail.value = { title: `${s.title}: ${r.name}`, params: { code: 'G08', field: s.field, value: r.name } }; };
const tileOpen = (title, field, code = 'G08') => () => { detail.value = { title, params: { code, field } }; };
onMounted(load);
watch(() => props.range, load, { deep: true });

const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
const pct = v => (data.value.totals?.amount ? Math.round((v / data.value.totals.amount) * 1000) / 10 : 0);
const dayMax = computed(() => Math.max(1, ...(data.value.days || []).map(d => d.amount)));
const dayPct = v => Math.round((v / dayMax.value) * 100);
// Red band (user, 2026-12-10): the Jelaf data loaded does not cover the whole period picked (e.g. the year).
const gapNote = computed(() => {
  const a = data.value.available;
  const today = dayjs().format('YYYY-MM-DD');
  const from = props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD');
  const to = props.range?.[1] && props.range[1] < today ? props.range[1] : dayjs().subtract(1, 'day').format('YYYY-MM-DD');
  if (!a?.from) return tr('There is no Jelaf data for this board yet.', 'Todavía no hay datos de Jelaf para este tablero.');
  if (a.from <= from && a.to >= to) return '';
  if (a.from === a.to) return tr(`Incomplete information: we only have Jelaf data for ONE day, ${date(a.from)}, not the whole period (${date(from)} to ${date(to)}).`, `Información incompleta: solo tenemos datos de Jelaf de 1 día, el ${date(a.from)}, no de todo el período (${date(from)} al ${date(to)}).`);
  return tr(`Incomplete information: Jelaf data only from ${date(a.from)} to ${date(a.to)}, not the whole period (${date(from)} to ${date(to)}).`,
    `Información incompleta: solo hay datos de Jelaf del ${date(a.from)} al ${date(a.to)}, no de todo el período (${date(from)} al ${date(to)}).`);
});
const coverNote = computed(() => {
  const a = data.value.available;
  return a?.from ? tr(`Jelaf data loaded from ${date(a.from)} to ${date(a.to)}.`, `Datos de Jelaf cargados del ${date(a.from)} al ${date(a.to)}.`) : '';
});

const num = (key, title, w = 90) => ({ title, key, dataIndex: key, align: 'right', width: w, customRender: ({ value }) => (key === 'tickets' ? value : plain(value)) });
const cols = first => [
  { title: first, key: 'name', dataIndex: 'name', ellipsis: true },
  num('tickets', tr('Tickets', 'Pasajes'), 70),
  num('amount', tr('Sales', 'Venta')),
];
const chCols = computed(() => [
  { title: tr('Channel', 'Canal'), key: 'name', dataIndex: 'name' },
  num('tickets', tr('Tickets', 'Pasajes'), 80), num('amount', tr('Sales', 'Venta')),
  num('commission', tr('Commission', 'Comisión')), num('net', tr('Net', 'Neto')),
  { title: '%', key: 'pct', align: 'right', width: 60, customRender: ({ record }) => `${pct(record.amount)} %` },
]);

const webCols = computed(() => [
  { title: tr('Platform', 'Plataforma'), key: 'name', dataIndex: 'name', ellipsis: true },
  { title: tr('Tickets', 'Pasajes'), key: 'n', dataIndex: 'n', align: 'right', width: 70 },
  num('amount', tr('Sales', 'Venta')),
  num('avg', tr('Avg.', 'Prom.'), 70),
  { title: tr('Days ahead', 'Días antes'), key: 'ahead', dataIndex: 'ahead', align: 'right', width: 80 },
]);
const blockedTot = computed(() => (data.value.blocked || []).reduce((a, b) => ({ tickets: a.tickets + b.tickets, amount: a.amount + b.amount }), { tickets: 0, amount: 0 }));
const blkCols = computed(() => [
  { title: 'DNI', key: 'doc', dataIndex: 'doc', width: 100 },
  { title: tr('Name in Jelaf', 'Nombre en Jelaf'), key: 'names', dataIndex: 'names', ellipsis: true },
  num('tickets', tr('Tickets', 'Pasajes'), 75), num('amount', tr('Amount', 'Importe')),
  { title: tr('From', 'Desde'), key: 'first', dataIndex: 'first', width: 95, customRender: ({ value }) => date(value) },
  { title: tr('To', 'Hasta'), key: 'last', dataIndex: 'last', width: 95, customRender: ({ value }) => date(value) },
  { title: tr('Point of sale (user)', 'Punto de venta (usuario)'), key: 'points', ellipsis: true, customRender: ({ record }) => record.points + (record.points_n > 4 ? ` +${record.points_n - 4}` : '') },
]);
const tiles = computed(() => {
  const t = data.value.totals || {};
  return [
    { label: tr('Tickets sold', 'Pasajes vendidos'), value: t.tickets ?? 0, onClick: tileOpen(tr('Tickets sold', 'Pasajes vendidos'), 'all') },
    { label: tr('Sales', 'Venta'), value: money(t.amount || 0), onClick: tileOpen(tr('Sales', 'Venta'), 'all') },
    { label: tr('Average ticket', 'Precio promedio'), value: money(t.avg || 0), onClick: tileOpen(tr('Tickets sold', 'Pasajes vendidos'), 'all') },
    { label: tr('Commissions', 'Comisiones'), value: money(t.commission || 0), help: tr('What agencies and online sellers keep (Jelaf GX20).', 'Lo que se quedan las agencias y vendedores en línea (Jelaf GX20).'), onClick: tileOpen(tr('Tickets with commission', 'Pasajes con comisión'), 'commission', 'GX20') },
    { label: tr('Net', 'Neto'), value: money(t.net || 0), help: tr('Sales - commissions.', 'Venta - comisiones.'), onClick: tileOpen(tr('Sales', 'Venta'), 'all') },
    { label: tr('Paid by card', 'Pagado con tarjeta'), value: money(t.card || 0), onClick: tileOpen(tr('Paid by card', 'Pagado con tarjeta'), 'card') },
    { label: tr('Voided', 'Anulados'), value: t.voided ?? 0, onClick: tileOpen(tr('Voided tickets', 'Pasajes anulados'), 'voided') },
  ];
});
</script>

<style scoped>
.j-red-band { margin: 8px 0 0; padding: 7px 12px; border-radius: 6px; background: #cf1322; color: #fff; font-size: 13px; font-weight: 600; text-align: center; }
.jc-alert { margin-top: 10px; }
.jc-alert .sec-h small { font-weight: 400; color: #cf1322; margin-left: 8px; }
.jc-note { font-size: 11.5px; opacity: 0.65; margin: 4px 0; }
.jc-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 6px; }
.jc-box { min-width: 0; }
.jc-wide { grid-column: span 4; }
.jc-bar { display: flex; height: 20px; border-radius: 4px; overflow: hidden; margin-bottom: 6px; }
.jc-seg { color: #fff; font-size: 11px; line-height: 20px; text-align: center; white-space: nowrap; overflow: hidden; border-right: 2px solid #fff; }
.jc-table :deep(.ant-table-thead > tr > th) { padding: 3px 5px !important; font-size: 11.5px; background: color-mix(in srgb, var(--kt-primary) 12%, #fff) !important; color: var(--kt-primary) !important; }
.jc-table :deep(.ant-table-tbody > tr > td) { padding: 2px 5px !important; font-size: 12.5px; white-space: nowrap; font-variant-numeric: tabular-nums; }
.jc-days { display: flex; align-items: flex-end; gap: 3px; height: 230px; }
.jc-day { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; }
.jc-day span { width: 100%; background: var(--kt-primary); border-radius: 3px 3px 0 0; min-height: 2px; }
.jc-day small { font-size: 10px; opacity: 0.6; }
/* Lively sections (user, 2026-12-10: "las secciones ponlas vivas"): each one a card with its own colour. */
.jc-box { background: color-mix(in srgb, var(--sc) 6%, #fff); border: 1px solid color-mix(in srgb, var(--sc) 35%, #fff); border-top: 4px solid var(--sc); border-radius: 10px; padding: 6px 8px 8px; box-shadow: 0 2px 8px rgba(30, 40, 90, 0.07); }
.jc-box > .sec-h, .jc-box :deep(.sec-h) { color: #fff !important; background: var(--sc) !important; border: none !important; margin: -6px -8px 6px; padding: 5px 9px; border-radius: 6px 6px 0 0; font-weight: 700; }
.jc-box :deep(.ant-table-thead > tr > th) { background: color-mix(in srgb, var(--sc) 22%, #fff) !important; color: var(--sc) !important; }
.jc-box:nth-child(6n+1) { --sc: #4B49AC; } .jc-box:nth-child(6n+2) { --sc: #12a594; } .jc-box:nth-child(6n+3) { --sc: #e8891c; }
.jc-box:nth-child(6n+4) { --sc: #d9365e; } .jc-box:nth-child(6n+5) { --sc: #2f7fe0; } .jc-box:nth-child(6n+6) { --sc: #7a4fd6; }
.jc-box .sec-h small { color: #fff !important; opacity: .9; }
.jc-box :deep(.ant-table) { background: transparent; }
.jc-box :deep(.ant-table-tbody > tr:nth-child(even) > td) { background: color-mix(in srgb, var(--sc) 5%, #fff); }
.jc-click { cursor: pointer; }
.jc-table :deep(tr.jc-click:hover > td) { background: color-mix(in srgb, var(--sc, #4B49AC) 16%, #fff) !important; }
.jc-day.jc-click:hover span { filter: brightness(1.25); }
.jc-all { display: inline-block; margin-top: 4px; font-size: 12px; font-weight: 600; color: var(--sc, #4B49AC); }
</style>
