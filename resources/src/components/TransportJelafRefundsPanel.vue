<template>
  <!-- "Devoluciones" (2026-12-10; postergados G13 since 2026-12-15): Jelaf's credit notes (G12), refunds (G17), open-date tickets (G07 / G18), documents to
       collect (G10) and parcel detractions (GX29). App\Services\TransportJelafBoards::refunds. By the report's day. -->
  <div>
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <TransportStrip :items="tiles" :toggle="false" />
        <div v-if="coverNote" class="jr-note">{{ coverNote }}</div>
        <div class="jr-grid">
          <!-- Live (user's rule "vivo"): every row and card opens its lines in a modal; no scrollbar on the board. -->
          <div v-for="s in sections" :key="s.key" class="jr-box">
            <h3 class="sec-h">{{ s.title }}</h3>
            <a-table :columns="sumCols(s.first)" :data-source="(s.rows || []).slice(0, TOP)" row-key="name" size="small" :pagination="false" class="jr-table" :locale="{ emptyText: none }"
              :custom-row="r => ({ onClick: () => open(s, r), class: 'jr-click', title: tr('Click to see the detail', 'Clic para ver el detalle') })" />
            <a v-if="(s.rows || []).length > TOP" class="jr-all" @click="all = s">{{ tr(`See all (${s.rows.length})`, `Ver todos (${s.rows.length})`) }}</a>
          </div>
          <div class="jr-box jr-wide">
            <a-tabs size="small">
              <a-tab-pane v-for="l in lists" :key="l.key" :tab="`${l.title} (${l.n})`">
                <a-table :columns="listCols" :data-source="(l.rows || []).slice(0, TOP)" :row-key="r => r.doc + r.day" size="small" :pagination="false" class="jr-table" :locale="{ emptyText: none }"
                  :custom-row="() => ({ onClick: () => detail = { title: l.title, params: l.params }, class: 'jr-click' })" />
                <a v-if="l.n > TOP" class="jr-all" @click="detail = { title: l.title, params: l.params }">{{ tr(`See all (${l.n})`, `Ver todos (${l.n})`) }}</a>
              </a-tab-pane>
            </a-tabs>
          </div>
        </div>
        <JelafDetailModal v-if="all" :title="all.title" :groups="all.rows" :group-cols="sumCols(all.first)" @close="all = null" @pick="r => { const s = all; all = null; open(s, r); }" />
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

const loading = ref(false);
const data = ref({ enabled: false });
function period() {
  const today = dayjs().format('YYYY-MM-DD');
  return { from: props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD'), to: props.range?.[1] && props.range[1] < today ? props.range[1] : today };
}
async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/jelaf-board/refunds', period()); } catch (e) { data.value = { enabled: false }; } finally { loading.value = false; }
}
// Rows on the board per section (no scrollbar); the rest with "Ver todos".
const TOP = 6;
const all = ref(null);
const detail = ref(null);
const sections = computed(() => [
  { key: 'reasons', code: 'G17', field: 'channel', title: tr('Refunds by reason', 'Reintegros por motivo'), first: tr('Reason', 'Motivo'), rows: data.value.refund_reasons },
  { key: 'points', code: 'G17', field: 'point_only', title: tr('Refunds by point of sale', 'Reintegros por punto de venta'), first: tr('Point of sale', 'Punto de venta'), rows: data.value.refund_points },
  { key: 'collect', code: 'G10', field: 'channel', title: tr('To collect, by payment', 'Por cobrar, por forma de pago'), first: tr('Payment', 'Pago'), rows: data.value.collect_types },
  // Postergados (2026-12-15, Jelaf G13): tickets whose travel date was changed.
  { key: 'postponed', code: 'G13', field: 'point_only', title: tr('Postponed, by point of sale', 'Postergados por punto de venta'), first: tr('Point of sale', 'Punto de venta'), rows: data.value.postponed_points },
]);
const open = (s, r) => { detail.value = { title: `${s.title}: ${r.name}`, params: { code: s.code, field: s.field, value: r.name } }; };
const tileOpen = (title, code, field = 'all') => () => { detail.value = { title, params: { code, field } }; };
const lists = computed(() => {
  const t = data.value.totals || {};
  return [
    { key: 'refunds', title: tr('Refunds', 'Reintegros'), n: t.refund?.n || 0, rows: data.value.refunds, params: { code: 'G17', field: 'all' } },
    { key: 'credits', title: tr('Credit notes', 'Notas de crédito'), n: t.credit?.n || 0, rows: data.value.credits, params: { code: 'G12', field: 'all' } },
    { key: 'open', title: tr('Open date', 'Fecha abierta'), n: t.open?.n || 0, rows: data.value.open, params: { code: 'G07', field: 'all' } },
    { key: 'pending', title: tr('Not paid yet', 'Sin pagar'), n: t.pending?.n || 0, rows: data.value.pending, params: { code: 'G10', field: 'pending' } },
    { key: 'postponed', title: tr('Postponed', 'Postergados'), n: data.value.postponed?.n || 0, rows: data.value.postponed_list, params: { code: 'G13', field: 'all' } },
  ];
});
onMounted(load);
watch(() => props.range, load, { deep: true });

const none = computed(() => tr('Nothing in this period', 'Nada en este período'));
const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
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
const sumCols = first => [
  { title: first, key: 'name', dataIndex: 'name', ellipsis: true },
  { title: tr('No.', 'Cant.'), key: 'n', dataIndex: 'n', align: 'right', width: 60 },
  { title: tr('Amount', 'Importe'), key: 'amount', dataIndex: 'amount', align: 'right', width: 90, customRender: ({ value }) => plain(value) },
];
const listCols = computed(() => [
  { title: tr('Date', 'Fecha'), key: 'day', dataIndex: 'day', width: 95, customRender: ({ value }) => date(value) },
  { title: tr('Document', 'Documento'), key: 'doc', dataIndex: 'doc', width: 140 },
  { title: tr('Customer', 'Cliente'), key: 'name', dataIndex: 'name', ellipsis: true },
  { title: tr('Route', 'Ruta'), key: 'route', dataIndex: 'route', width: 150, ellipsis: true },
  { title: tr('Point / reason', 'Punto / motivo'), key: 'channel', ellipsis: true, width: 170, customRender: ({ record }) => [record.point, record.channel].filter(Boolean).join(' · ') },
  { title: tr('User', 'Usuario'), key: 'cashier', dataIndex: 'cashier', ellipsis: true, width: 170 },
  { title: tr('Amount', 'Importe'), key: 'amount', dataIndex: 'amount', align: 'right', width: 90, customRender: ({ value }) => plain(value) },
]);

const tiles = computed(() => {
  const t = data.value.totals || {};
  const two = x => `${money(x?.amount || 0)} · ${x?.n || 0}`;
  return [
    { label: tr('Credit notes', 'Notas de crédito'), value: two(t.credit), onClick: tileOpen(tr('Credit notes', 'Notas de crédito'), 'G12'), help: tr('Money returned with a credit note (Jelaf G12).', 'Dinero devuelto con nota de crédito (Jelaf G12).') },
    { label: tr('Refunds', 'Reintegros'), value: two(t.refund), onClick: tileOpen(tr('Refunds', 'Reintegros'), 'G17'), help: tr('Ticket changes charged or returned (Jelaf G17).', 'Cambios de boleto cobrados o devueltos (Jelaf G17).') },
    { label: tr('Open-date tickets sold', 'Vendidos con fecha abierta'), value: two(t.open), onClick: tileOpen(tr('Open-date tickets sold', 'Vendidos con fecha abierta'), 'G07'), help: tr('Paid tickets still without a travel date (Jelaf G07).', 'Boletos pagados aún sin fecha de viaje (Jelaf G07).') },
    { label: tr('Open-date tickets used', 'Fecha abierta usados'), value: two(t.open_used), onClick: tileOpen(tr('Open-date tickets used', 'Fecha abierta usados'), 'G18'), help: tr('Open-date tickets that got a trip (Jelaf G18).', 'Boletos de fecha abierta que ya tomaron un viaje (Jelaf G18).') },
    { label: tr('Documents to collect', 'Documentos por cobrar'), value: two(t.collect), onClick: tileOpen(tr('Documents to collect', 'Documentos por cobrar'), 'G10'), help: tr('Parcels paid at destination or on credit (Jelaf G10).', 'Encomiendas con pago en destino o a crédito (Jelaf G10).') },
    { label: tr('Not paid yet', 'Aún sin pagar'), value: two(t.pending), onClick: tileOpen(tr('Not paid yet', 'Aún sin pagar'), 'G10', 'pending') },
    { label: tr('Postponed', 'Postergados'), value: `${(data.value.postponed?.n || 0).toLocaleString('en-US')}${data.value.postponed?.pct == null ? '' : ` · ${data.value.postponed.pct}%`}`, onClick: tileOpen(tr('Postponed', 'Postergados'), 'G13'), help: tr('Tickets whose travel date was changed, and their share of the tickets sold (Jelaf G13).', 'Boletos a los que se les cambió la fecha de viaje, y su parte de los pasajes vendidos (Jelaf G13).') },
    { label: tr('Detractions', 'Detracciones'), value: `${money(t.detraction?.amount || 0)} · ${t.detraction?.n || 0}`, onClick: tileOpen(tr('Detractions', 'Detracciones'), 'GX29'), help: tr('SUNAT detraction on parcels (Jelaf GX29).', 'Detracción SUNAT de encomiendas (Jelaf GX29).') },
  ];
});
</script>

<style scoped>
.j-red-band { margin: 8px 0 0; padding: 7px 12px; border-radius: 6px; background: #cf1322; color: #fff; font-size: 13px; font-weight: 600; text-align: center; }
.jr-note { font-size: 11.5px; opacity: 0.65; margin: 4px 0; }
.jr-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-top: 6px; }
.jr-box { min-width: 0; }
.jr-wide { grid-column: span 4; }
.jr-table :deep(.ant-table-thead > tr > th) { padding: 3px 5px !important; font-size: 11.5px; background: color-mix(in srgb, var(--kt-primary) 12%, #fff) !important; color: var(--kt-primary) !important; }
.jr-table :deep(.ant-table-tbody > tr > td) { padding: 2px 5px !important; font-size: 12.5px; white-space: nowrap; font-variant-numeric: tabular-nums; }
/* Lively sections (user, 2026-12-10: "las secciones ponlas vivas"): each one a card with its own colour. */
.jr-box { background: color-mix(in srgb, var(--sc) 6%, #fff); border: 1px solid color-mix(in srgb, var(--sc) 35%, #fff); border-top: 4px solid var(--sc); border-radius: 10px; padding: 6px 8px 8px; box-shadow: 0 2px 8px rgba(30, 40, 90, 0.07); }
.jr-box > .sec-h, .jr-box :deep(.sec-h) { color: #fff !important; background: var(--sc) !important; border: none !important; margin: -6px -8px 6px; padding: 5px 9px; border-radius: 6px 6px 0 0; font-weight: 700; }
.jr-box :deep(.ant-table-thead > tr > th) { background: color-mix(in srgb, var(--sc) 22%, #fff) !important; color: var(--sc) !important; }
.jr-box:nth-child(6n+1) { --sc: #4B49AC; } .jr-box:nth-child(6n+2) { --sc: #12a594; } .jr-box:nth-child(6n+3) { --sc: #e8891c; }
.jr-box:nth-child(6n+4) { --sc: #d9365e; } .jr-box:nth-child(6n+5) { --sc: #2f7fe0; } .jr-box:nth-child(6n+6) { --sc: #7a4fd6; }
.jr-box .sec-h small { color: #fff !important; opacity: .9; }
.jr-box :deep(.ant-table) { background: transparent; }
.jr-box :deep(.ant-table-tbody > tr:nth-child(even) > td) { background: color-mix(in srgb, var(--sc) 5%, #fff); }
.jr-click { cursor: pointer; }
.jr-table :deep(tr.jr-click:hover > td) { background: color-mix(in srgb, var(--sc, #4B49AC) 16%, #fff) !important; }
.jr-all { display: inline-block; margin-top: 4px; font-size: 12px; font-weight: 600; color: var(--sc, #4B49AC); }
</style>
