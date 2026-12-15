<template>
  <!-- Caja: cobros y gastos de Jelaf (2026-12-15) -- cash expenses / income (G09), card charges of parcels and excess (G04,
       with the card code and time, to match the POS vouchers) and excess baggage (G03). Below the Caja board.
       App\Services\TransportJelafBoards::cashExtras. By the report's day. Live: every tile and row opens its lines. -->
  <div v-if="data.enabled" class="jx">
    <a-spin :spinning="loading">
      <h3 class="sec-h jx-h">{{ tr('Collections and expenses (Jelaf)', 'Cobros y gastos (Jelaf)') }}<small v-if="coverNote"> · {{ coverNote }}</small></h3>
      <TransportStrip :items="tiles" :toggle="false" />
      <div class="jx-grid">
        <div v-for="s in sections" :key="s.key" class="jx-box">
          <h3 class="sec-h">{{ s.title }}</h3>
          <a-table :columns="sumCols(s.first)" :data-source="(s.rows || []).slice(0, TOP)" row-key="name" size="small" :pagination="false" class="jx-table" :locale="{ emptyText: none }"
            :custom-row="r => ({ onClick: () => open(s, r), class: 'jx-click', title: tr('Click to see the detail', 'Clic para ver el detalle') })" />
          <a v-if="(s.rows || []).length > TOP" class="jx-all" @click="all = s">{{ tr(`See all (${s.rows.length})`, `Ver todos (${s.rows.length})`) }}</a>
        </div>
      </div>
      <JelafDetailModal v-if="all" :title="all.title" :groups="all.rows" :group-cols="sumCols(all.first)" @close="all = null" @pick="r => { const s = all; all = null; open(s, r); }" />
      <JelafDetailModal v-if="detail" :title="detail.title" :params="{ ...period(), ...detail.params }" @close="detail = null" />
    </a-spin>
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
  try { data.value = await http.get('transport/jelaf-board/cash-extras', period()); } catch (e) { data.value = { enabled: false }; } finally { loading.value = false; }
}
onMounted(load);
watch(() => props.range, load, { deep: true });

const TOP = 5;
const all = ref(null);
const detail = ref(null);
const sections = computed(() => [
  { key: 'exp_points', code: 'G09G', field: 'point_only', title: tr('Cash expenses by point of sale', 'Gastos de caja por punto de venta'), first: tr('Point of sale', 'Punto de venta'), rows: data.value.expense_points },
  { key: 'exp_concepts', code: 'G09G', field: 'channel', title: tr('Cash expenses by concept', 'Gastos de caja por concepto'), first: tr('Concept', 'Concepto'), rows: data.value.expense_concepts },
  { key: 'cards', code: 'G04', field: 'point_only', title: tr('Card charges by point of sale', 'Cobros con tarjeta por punto de venta'), first: tr('Point of sale', 'Punto de venta'), rows: data.value.card_points },
  { key: 'excess', code: 'G03', field: 'channel', title: tr('Excess baggage by payment', 'Exceso de equipaje por forma de pago'), first: tr('Payment', 'Pago'), rows: data.value.excess_pay },
]);
const open = (s, r) => { detail.value = { title: `${s.title}: ${r.name}`, params: { code: s.code, field: s.field, value: r.name } }; };
const tileOpen = (title, code) => () => { detail.value = { title, params: { code, field: 'all' } }; };
const none = computed(() => tr('Nothing in this period', 'Nada en este período'));
const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
const sumCols = first => [
  { title: first, key: 'name', dataIndex: 'name', ellipsis: true },
  { title: tr('No.', 'Cant.'), key: 'n', dataIndex: 'n', align: 'right', width: 60 },
  { title: tr('Amount', 'Importe'), key: 'amount', dataIndex: 'amount', align: 'right', width: 90, customRender: ({ value }) => plain(value) },
];
const coverNote = computed(() => {
  const a = data.value.available;
  return a?.from ? tr(`Jelaf data from ${date(a.from)} to ${date(a.to)}`, `datos de Jelaf del ${date(a.from)} al ${date(a.to)}`) : '';
});
const tiles = computed(() => {
  const t = data.value.totals || {};
  const two = x => `${money(x?.amount || 0)} · ${x?.n || 0}`;
  return [
    { label: tr('Cash expenses', 'Gastos de caja'), value: two(t.expenses), onClick: tileOpen(tr('Cash expenses', 'Gastos de caja'), 'G09G'), help: tr('Every voucher paid out of a till: concept, who receives, who authorizes (Jelaf G09).', 'Cada vale pagado de una caja: concepto, quién recibe y quién autoriza (Jelaf G09).') },
    { label: tr('Other cash income', 'Otros ingresos de caja'), value: two(t.income), onClick: tileOpen(tr('Other cash income', 'Otros ingresos de caja'), 'G09I'), help: tr('Money in that is not a sale: penalties, custody... (Jelaf G09).', 'Dinero que entra y no es venta: penalidades, custodia... (Jelaf G09).') },
    { label: tr('Parcels by card', 'Encomiendas con tarjeta'), value: two(t.cards_parcels), onClick: tileOpen(tr('Parcels by card', 'Encomiendas con tarjeta'), 'G04E'), help: tr('Each card charge with its card code and time, to match the POS vouchers (Jelaf G04).', 'Cada cobro con tarjeta con su código y hora, para cuadrar con los vouchers del POS (Jelaf G04).') },
    { label: tr('Excess by card', 'Exceso con tarjeta'), value: two(t.cards_excess), onClick: tileOpen(tr('Excess by card', 'Exceso con tarjeta'), 'G04X'), help: tr('Excess baggage charged by card (Jelaf G04).', 'Exceso de equipaje cobrado con tarjeta (Jelaf G04).') },
    { label: tr('Excess baggage', 'Exceso de equipaje'), value: two(t.excess), onClick: tileOpen(tr('Excess baggage', 'Exceso de equipaje'), 'G03'), help: tr('Every excess and custody charge: point of sale, cashier, customer and payment (Jelaf G03).', 'Cada cobro de exceso y custodia: punto de venta, cajero, cliente y forma de pago (Jelaf G03).') },
  ];
});
</script>

<style scoped>
.jx { margin-top: 10px; }
.jx-h { margin: 0 0 6px; }
.jx-h small { font-weight: 400; opacity: .75; }
.jx-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-top: 6px; }
.jx-box { min-width: 0; background: color-mix(in srgb, var(--sc) 6%, #fff); border: 1px solid color-mix(in srgb, var(--sc) 35%, #fff); border-top: 4px solid var(--sc); border-radius: 10px; padding: 6px 8px 8px; box-shadow: 0 2px 8px rgba(30, 40, 90, 0.07); }
.jx-box > .sec-h { color: #fff !important; background: var(--sc) !important; border: none !important; margin: -6px -8px 6px; padding: 5px 9px; border-radius: 6px 6px 0 0; font-weight: 700; }
.jx-box:nth-child(4n+1) { --sc: #d9365e; } .jx-box:nth-child(4n+2) { --sc: #e8891c; } .jx-box:nth-child(4n+3) { --sc: #2f7fe0; } .jx-box:nth-child(4n+4) { --sc: #12a594; }
.jx-table :deep(.ant-table) { background: transparent; }
.jx-table :deep(.ant-table-thead > tr > th) { padding: 3px 5px !important; font-size: 11.5px; background: color-mix(in srgb, var(--sc) 22%, #fff) !important; color: var(--sc) !important; }
.jx-table :deep(.ant-table-tbody > tr > td) { padding: 2px 5px !important; font-size: 12.5px; white-space: nowrap; font-variant-numeric: tabular-nums; }
.jx-click { cursor: pointer; }
.jx-table :deep(tr.jx-click:hover > td) { background: color-mix(in srgb, var(--sc) 16%, #fff) !important; }
.jx-all { display: inline-block; margin-top: 4px; font-size: 12px; font-weight: 600; color: var(--sc); }
</style>
