<template>
  <!-- "Devoluciones" (2026-12-10): Jelaf's credit notes (G12), refunds (G17), open-date tickets (G07 / G18), documents to
       collect (G10) and parcel detractions (GX29). App\Services\TransportJelafBoards::refunds. By the report's day. -->
  <div>
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <TransportStrip :items="tiles" :toggle="false" />
        <div v-if="coverNote" class="jr-note">{{ coverNote }}</div>
        <div class="jr-grid">
          <div class="jr-box">
            <h3 class="sec-h">{{ tr('Refunds by reason', 'Reintegros por motivo') }}</h3>
            <a-table :columns="sumCols(tr('Reason', 'Motivo'))" :data-source="data.refund_reasons" row-key="name" size="small" :pagination="false" class="jr-table" :locale="{ emptyText: none }" />
          </div>
          <div class="jr-box">
            <h3 class="sec-h">{{ tr('Refunds by point of sale', 'Reintegros por punto de venta') }}</h3>
            <a-table :columns="sumCols(tr('Point of sale', 'Punto de venta'))" :data-source="data.refund_points" row-key="name" size="small" :pagination="false" class="jr-table" :locale="{ emptyText: none }" />
          </div>
          <div class="jr-box">
            <h3 class="sec-h">{{ tr('To collect, by payment', 'Por cobrar, por forma de pago') }}</h3>
            <a-table :columns="sumCols(tr('Payment', 'Pago'))" :data-source="data.collect_types" row-key="name" size="small" :pagination="false" class="jr-table" :locale="{ emptyText: none }" />
          </div>
          <div class="jr-box jr-wide">
            <a-tabs size="small">
              <a-tab-pane key="refunds" :tab="`${tr('Refunds', 'Reintegros')} (${data.totals?.refund?.n || 0})`">
                <a-table :columns="listCols" :data-source="data.refunds" :row-key="r => r.doc + r.day" size="small" :pagination="false" class="jr-table" :scroll="{ y: 230 }" :locale="{ emptyText: none }" />
              </a-tab-pane>
              <a-tab-pane key="credits" :tab="`${tr('Credit notes', 'Notas de crédito')} (${data.totals?.credit?.n || 0})`">
                <a-table :columns="listCols" :data-source="data.credits" :row-key="r => r.doc + r.day" size="small" :pagination="false" class="jr-table" :scroll="{ y: 230 }" :locale="{ emptyText: none }" />
              </a-tab-pane>
              <a-tab-pane key="open" :tab="`${tr('Open date', 'Fecha abierta')} (${data.totals?.open?.n || 0})`">
                <a-table :columns="listCols" :data-source="data.open" :row-key="r => r.doc + r.day" size="small" :pagination="false" class="jr-table" :scroll="{ y: 230 }" :locale="{ emptyText: none }" />
              </a-tab-pane>
              <a-tab-pane key="pending" :tab="`${tr('Not paid yet', 'Sin pagar')} (${data.totals?.pending?.n || 0})`">
                <a-table :columns="listCols" :data-source="data.pending" :row-key="r => r.doc + r.day" size="small" :pagination="false" class="jr-table" :scroll="{ y: 230 }" :locale="{ emptyText: none }" />
              </a-tab-pane>
            </a-tabs>
          </div>
        </div>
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

const props = defineProps({ range: { type: Array, default: null } });
const { money, tr } = useTransportCharts();
const { date } = useFormat();

const loading = ref(false);
const data = ref({ enabled: false });
async function load() {
  loading.value = true;
  const today = dayjs().format('YYYY-MM-DD');
  const from = props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD');
  const to = props.range?.[1] && props.range[1] < today ? props.range[1] : today;
  try { data.value = await http.get('transport/jelaf-board/refunds', { from, to }); } catch (e) { data.value = { enabled: false }; } finally { loading.value = false; }
}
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
    { label: tr('Credit notes', 'Notas de crédito'), value: two(t.credit), help: tr('Money returned with a credit note (Jelaf G12).', 'Dinero devuelto con nota de crédito (Jelaf G12).') },
    { label: tr('Refunds', 'Reintegros'), value: two(t.refund), help: tr('Ticket changes charged or returned (Jelaf G17).', 'Cambios de boleto cobrados o devueltos (Jelaf G17).') },
    { label: tr('Open-date tickets sold', 'Vendidos con fecha abierta'), value: two(t.open), help: tr('Paid tickets still without a travel date (Jelaf G07).', 'Boletos pagados aún sin fecha de viaje (Jelaf G07).') },
    { label: tr('Open-date tickets used', 'Fecha abierta usados'), value: two(t.open_used), help: tr('Open-date tickets that got a trip (Jelaf G18).', 'Boletos de fecha abierta que ya tomaron un viaje (Jelaf G18).') },
    { label: tr('Documents to collect', 'Documentos por cobrar'), value: two(t.collect), help: tr('Parcels paid at destination or on credit (Jelaf G10).', 'Encomiendas con pago en destino o a crédito (Jelaf G10).') },
    { label: tr('Not paid yet', 'Aún sin pagar'), value: two(t.pending) },
    { label: tr('Detractions', 'Detracciones'), value: `${money(t.detraction?.amount || 0)} · ${t.detraction?.n || 0}`, help: tr('SUNAT detraction on parcels (Jelaf GX29).', 'Detracción SUNAT de encomiendas (Jelaf GX29).') },
  ];
});
</script>

<style scoped>
.j-red-band { margin: 8px 0 0; padding: 7px 12px; border-radius: 6px; background: #cf1322; color: #fff; font-size: 13px; font-weight: 600; text-align: center; }
.jr-note { font-size: 11.5px; opacity: 0.65; margin: 4px 0; }
.jr-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 6px; }
.jr-box { min-width: 0; }
.jr-wide { grid-column: span 3; }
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
</style>
