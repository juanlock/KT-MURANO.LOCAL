<template>
  <!-- Tablero "Proveedores" (user, 2026-12-03; Director, Manager, IT Admin): the suppliers at a glance -- cards, the most used,
       who is owed the most, the spend per day / week / month (by the filter) and suppliers vs types of service. Amounts in soles
       (dollars at each invoice's rate); what is owed is as of today. Every bar opens its invoices. -->
  <div class="sb">
    <a-spin :spinning="loading">
      <div class="cards">
        <div class="card c-navy click" @click="openList(L('Invoices of the period', 'Facturas del período'), {})"><span>{{ L('Suppliers used', 'Proveedores con compras') }}</span><b>{{ num(c.providers) }}</b><small>{{ num(c.invoices) }} {{ L('invoices', 'facturas') }}</small></div>
        <div class="card c-purple click" @click="openList(L('Invoices of the period', 'Facturas del período'), {})"><span>{{ L('Spent', 'Consumo total') }}</span><b>S/ {{ m0(c.amount) }}</b><small>{{ L('avg.', 'prom.') }} S/ {{ m0(c.avg) }} {{ L('per supplier', 'por proveedor') }}</small></div>
        <div class="card c-green"><span>{{ L('New suppliers', 'Proveedores nuevos') }}</span><b>{{ num(c.new) }}</b><small>{{ L('first invoice in the period', 'primera factura en el período') }}</small></div>
        <div class="card c-blue click" @click="openList(L('To pay', 'Por pagar'), { status: 'open' })"><span>{{ L('Owed today', 'Se debe hoy') }}</span><b>S/ {{ m0(c.owed) }}</b><small>{{ num(c.owed_n) }} {{ L('suppliers', 'proveedores') }}</small></div>
        <div class="card c-red click" @click="openList(L('Overdue invoices', 'Facturas vencidas'), { status: 'overdue' })"><span>{{ L('Overdue', 'Vencido') }}</span><b>S/ {{ m0(c.late) }}</b><small>{{ num(c.late_n) }} {{ L('suppliers', 'proveedores') }}</small></div>
      </div>
      <!-- Dollars converted at an ASSUMED rate (2026-12-21, the user's rule: a calculated figure must say so). -->
      <div v-if="d.no_rate?.n" class="fx-warn">⚠ {{ L(`${d.no_rate.n} dollar invoices of the period (US$ ${m0(d.no_rate.usd)}) have no exchange rate of their own: the soles above convert them at an assumed ${d.no_rate.rate}.`,
        `${d.no_rate.n} facturas en dólares del período (US$ ${m0(d.no_rate.usd)}) no tienen tipo de cambio propio: los soles de arriba las convierten a ${d.no_rate.rate} supuesto.`) }}</div>

      <div class="grid">
        <!-- The most used suppliers (the period) -->
        <a-card size="small" class="blk h-purple">
          <template #title>{{ L('Most used suppliers', 'Proveedores más consumidos') }}</template>
          <template #extra><span class="mut">{{ L('top 10 of the period · click: its invoices', 'top 10 del período · clic: sus facturas') }}</span></template>
          <div class="hbars">
            <div v-for="(p, i) in d.top || []" :key="p.provider_id" class="hb click" @click="openList(p.name, { provider: p.provider_id })">
              <span class="hl" :title="p.name"><small class="rk">{{ i + 1 }}</small>{{ p.name }} <small>{{ p.n }}</small></span>
              <span class="ht"><span class="hf" :style="{ width: pct(p.amount, maxTop) }" /></span>
              <span class="hv">S/ {{ m0(p.amount) }} <small>{{ share(p.amount, c.amount) }}</small></span>
            </div>
            <div v-if="!(d.top || []).length" class="mut">{{ L('No invoices in the period.', 'Sin facturas en el período.') }}</div>
          </div>
        </a-card>

        <!-- Who is owed the most (today) -->
        <a-card size="small" class="blk h-red">
          <template #title>{{ L('Owed the most', 'A quién más se le debe') }}</template>
          <template #extra>
            <span class="lg"><i class="sw-late" />{{ L('overdue', 'vencido') }}</span><span class="lg"><i class="sw-open" />{{ L('not due yet', 'por vencer') }}</span>
            <span class="mut">{{ L('today', 'hoy') }}</span>
          </template>
          <div class="hbars">
            <div v-for="p in d.debt || []" :key="p.provider_id" class="hb click" @click="openList(`${L('To pay', 'Por pagar')} · ${p.name}`, { provider: p.provider_id, status: 'open' })">
              <span class="hl" :title="p.name">{{ p.name }} <small>{{ p.n }}</small></span>
              <span class="ht"><span class="hf open" :style="{ width: pct(p.amount, maxDebt) }" /><span v-if="Number(p.late) > 0" class="hf late" :style="{ width: pct(p.late, maxDebt) }" /></span>
              <span class="hv">S/ {{ m0(p.amount) }}<small v-if="Number(p.late) > 0" class="bad">{{ L('overdue', 'vencido') }} {{ m0(p.late) }}</small></span>
            </div>
            <div v-if="!(d.debt || []).length" class="mut">{{ L('Nothing owed.', 'No se debe nada.') }}</div>
          </div>
        </a-card>

        <!-- Spend per day / week / month, by the filter -->
        <a-card size="small" class="blk h-navy">
          <template #title>{{ spendTitle }}</template>
          <template #extra><span class="mut">{{ L('on top: amount · below: suppliers', 'arriba: monto · abajo: proveedores') }}</span></template>
          <div class="cols">
            <div v-for="s in d.series || []" :key="s.m" class="col click" :title="`S/ ${m0(s.amount)} · ${s.providers} ${L('suppliers', 'proveedores')} · ${s.n} ${L('invoices', 'facturas')}`"
              @click="openList(`${L('Invoices of', 'Facturas de')} ${bucketName(s.m)}`, bucketRange(s.m))">
              <span class="cv">{{ k0(s.amount) }}</span>
              <span class="cb" :style="{ height: barH(s.amount) }" />
              <span class="cl">{{ bucketShort(s.m) }}</span>
              <span class="cn">{{ s.providers }} {{ L('sup.', 'prov.') }}</span>
            </div>
            <div v-if="!(d.series || []).length" class="mut">{{ L('No invoices in the period.', 'Sin facturas en el período.') }}</div>
          </div>
        </a-card>

        <!-- Suppliers vs types of service -->
        <a-card size="small" class="blk h-teal">
          <template #title>{{ L('Suppliers vs services', 'Proveedores vs servicios') }}</template>
          <template #extra><a-tooltip :title="L('Per type of service: how many suppliers it has, how much it cost in the period and its main supplier with its share. A high share means the service depends on one supplier.', 'Por tipo de servicio: cuántos proveedores tiene, cuánto costó en el período y su proveedor principal con su porcentaje. Un porcentaje alto indica que el servicio depende de un solo proveedor.')"><InfoCircleOutlined class="i" /></a-tooltip></template>
          <table class="kt">
            <thead><tr><th>{{ L('Service', 'Servicio') }}</th><th class="r">{{ L('Sup.', 'Prov.') }}</th><th class="r">S/</th><th>{{ L('Main supplier', 'Proveedor principal') }}</th><th class="r">%</th></tr></thead>
            <tbody>
              <tr v-for="t in d.kinds || []" :key="t.kind" class="click" @click="openList(kindLabel(t.kind), { kind: t.kind })">
                <td class="b nw">{{ kindLabel(t.kind) }}</td>
                <td class="r">{{ t.providers }}</td>
                <td class="r nw">{{ m0(t.amount) }}</td>
                <td class="one" :title="t.main">{{ t.main }}</td>
                <td class="r"><span class="dep" :class="{ hi: t.main_share >= 70 }">{{ t.main_share }}%</span></td>
              </tr>
              <tr v-if="!(d.kinds || []).length"><td colspan="5" class="mut">{{ L('No invoices in the period.', 'Sin facturas en el período.') }}</td></tr>
            </tbody>
          </table>
        </a-card>
      </div>
    </a-spin>
    <PayablesListModal ref="listModal" />
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import dayjs from 'dayjs';
import { InfoCircleOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import PayablesListModal from './PayablesListModal.vue';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';

const props = defineProps({ range: { type: Array, default: null } });
const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
const { date } = useFormat();
const num = v => Number(v || 0).toLocaleString('en-US');
const m0 = v => Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 0 });
const k0 = v => (Number(v) >= 1000000 ? `${(v / 1000000).toFixed(1)}M` : Number(v) >= 1000 ? `${Math.round(v / 1000)}k` : m0(v));
const KINDS = {
  mantenimiento: ['Maintenance', 'Mantenimiento'], reparacion: ['Repairs', 'Reparación'], repuestos: ['Parts', 'Repuestos'], llantas: ['Tyres', 'Llantas'],
  seguros: ['Insurance', 'Seguros'], combustible: ['Fuel', 'Combustible'], local: ['Premises', 'Locales'], servicios: ['Services', 'Servicios'],
  comisiones: ['Commissions', 'Comisiones'], publicidad: ['Advertising', 'Publicidad'], legal: ['Legal', 'Legal'], otros: ['Others', 'Otros'],
};
const kindLabel = k => (KINDS[k] ? L(...KINDS[k]) : k || L('No type', 'Sin tipo'));
const MES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Set', 'Oct', 'Nov', 'Dic'];
const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const d = ref({});
const c = computed(() => d.value.cards || {});
const loading = ref(false);
async function load() {
  loading.value = true;
  try { d.value = await http.get('transport/payables/suppliers-board', { from: props.range?.[0], to: props.range?.[1] }); } catch (e) { d.value = {}; } finally { loading.value = false; }
}
onMounted(load);
watch(() => [props.range?.[0], props.range?.[1]], load);

const maxTop = computed(() => Math.max(1, ...(d.value.top || []).map(p => Number(p.amount))));
const maxDebt = computed(() => Math.max(1, ...(d.value.debt || []).map(p => Number(p.amount))));
const maxSeries = computed(() => Math.max(1, ...(d.value.series || []).map(s => Number(s.amount))));
const pct = (v, max) => `${Number(v) / max * 100}%`;
const share = (v, tot) => (Number(tot) ? `${Math.round(Number(v) / Number(tot) * 100)}%` : '');
const barH = v => `${Math.max(Number(v) ? 4 : 0, Math.round(Number(v) / maxSeries.value * 100))}%`;

// the spend chart's bar follows the filter: a week -> days, a month -> weeks (from Monday), longer -> months
const unit = computed(() => d.value.unit || 'month');
const spendTitle = computed(() => ({ day: L('Spend per day', 'Consumo por día'), week: L('Spend per week', 'Consumo por semana') }[unit.value] || L('Monthly spend', 'Consumo mensual')));
const monthShort = m => (es.value ? MES : MON)[Number(m.slice(5, 7)) - 1] + ' ' + m.slice(2, 4);
const bucketShort = k => (unit.value === 'day' ? dayjs(k).format('DD-MM') : unit.value === 'week' ? `${L('Wk', 'Sem')} ${dayjs(k).format('DD-MM')}` : monthShort(k));
const bucketName = k => (unit.value === 'day' ? date(k) : unit.value === 'week' ? `${L('the week of', 'la semana del')} ${date(k)}` : monthShort(k));
const bucketRange = k => (unit.value === 'day' ? { from: k, to: k } : unit.value === 'week' ? { from: k, to: dayjs(k).add(6, 'day').format('YYYY-MM-DD') }
  : { from: `${k}-01`, to: dayjs(`${k}-01`).endOf('month').format('YYYY-MM-DD') });

// the invoices behind a card / bar: what was bought follows the date filter; what is owed today does not
const listModal = ref(null);
function openList(title, params) {
  const owed = ['open', 'overdue'].includes(params.status);
  const period = owed || 'from' in params ? {} : { from: props.range?.[0], to: props.range?.[1] };
  const clean = Object.fromEntries(Object.entries({ ...period, ...params }).filter(([, v]) => v !== undefined && v !== null));
  listModal.value?.show(title, clean);
}
</script>

<style scoped>
.fx-warn { margin: 6px 0; padding: 4px 10px; border-radius: 6px; font-size: 12px; color: #92400e; background: rgba(245, 158, 11, 0.12); }
.sb { display: flex; flex-direction: column; gap: 10px; }
.cards { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 8px; margin-bottom: 10px; padding-bottom: 12px; border-bottom: 1px solid rgba(128, 128, 128, 0.18); }
.card { border-radius: 8px; padding: 8px; text-align: center; display: flex; flex-direction: column; gap: 2px; }
.card span { font-size: 12px; font-weight: 600; }
.card b { font-size: 20px; font-variant-numeric: tabular-nums; }
.card small { font-size: 11px; opacity: 0.85; }
.click { cursor: pointer; }
.card.click:hover { filter: brightness(0.96); }
.c-navy { background: rgba(30, 58, 138, 0.08); color: #1e3a8a; }
.c-purple { background: rgba(92, 46, 145, 0.08); color: #5c2e91; }
.c-green { background: rgba(18, 135, 58, 0.09); color: #12873a; }
.c-blue { background: rgba(37, 99, 235, 0.08); color: #1d4ed8; }
.c-red { background: rgba(198, 40, 40, 0.08); color: #c62828; }
.grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.blk :deep(.ant-card-body) { height: calc((100vh - 400px) / 2); min-height: 170px; overflow: auto; }
.blk :deep(.ant-card-head) { min-height: 34px; border-radius: 8px 8px 0 0; }
.blk :deep(.ant-card-head-title) { font-weight: 700; }
.h-navy :deep(.ant-card-head) { background: rgba(30, 58, 138, 0.1); color: #1e3a8a; }
.h-purple :deep(.ant-card-head) { background: rgba(92, 46, 145, 0.1); color: #5c2e91; }
.h-red :deep(.ant-card-head) { background: rgba(198, 40, 40, 0.1); color: #c62828; }
.h-teal :deep(.ant-card-head) { background: rgba(15, 118, 110, 0.1); color: #0f766e; }
.i { opacity: 0.6; cursor: help; }
.mut { opacity: 0.6; font-size: 11.5px; }
.bad { color: #c62828; font-weight: 700; }
.b { font-weight: 600; }
.nw { white-space: nowrap; }
.lg { font-size: 11px; margin-right: 10px; white-space: nowrap; }
.lg i { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 3px; vertical-align: -1px; }
.sw-late { background: #c62828; }
.sw-open { background: #f59e0b; }
/* horizontal bars */
.hbars { display: flex; flex-direction: column; gap: 4px; }
.hb { display: grid; grid-template-columns: 230px 1fr 130px; gap: 8px; align-items: center; font-size: 12px; padding: 1px 2px; border-radius: 4px; }
.hb:hover { background: rgba(37, 99, 235, 0.06); }
.hl { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.hl small, .hv small { opacity: 0.6; margin-left: 4px; }
.hl .rk { display: inline-block; width: 16px; margin: 0; opacity: 0.5; }
.hv small.bad { display: block; margin: 0; font-size: 10.5px; opacity: 1; }
.ht { position: relative; height: 12px; border-radius: 6px; background: rgba(128, 128, 128, 0.12); overflow: hidden; }
.hf { position: absolute; inset: 0 auto 0 0; background: #5c2e91; border-radius: 6px; }
.hf.open { background: #f59e0b; }
.hf.late { background: #c62828; }
.hv { text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
/* vertical bars */
.cols { display: flex; align-items: flex-end; gap: 6px; height: 100%; min-height: 150px; }
.col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; min-width: 0; }
.col:hover .cb { filter: brightness(1.12); }
.cb { width: 66%; border-radius: 4px 4px 0 0; background: #1e3a8a; }
.cv { font-size: 10.5px; font-weight: 700; margin-bottom: 2px; white-space: nowrap; }
.cl { font-size: 10.5px; opacity: 0.75; margin-top: 3px; white-space: nowrap; }
.cn { font-size: 10px; opacity: 0.55; white-space: nowrap; }
/* suppliers vs services */
.kt { width: 100%; border-collapse: collapse; font-size: 12.5px; table-layout: fixed; }
.kt th { font-size: 11.5px; opacity: 0.75; font-weight: 600; text-align: left; padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); }
.kt th:nth-child(1) { width: 26%; } .kt th:nth-child(2) { width: 10%; } .kt th:nth-child(3) { width: 18%; } .kt th:nth-child(5) { width: 12%; }
.kt td { padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); font-variant-numeric: tabular-nums; }
.kt tbody tr.click:hover { background: rgba(37, 99, 235, 0.06); }
.r { text-align: right !important; }
.one { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.dep { display: inline-block; min-width: 38px; padding: 0 5px; border-radius: 8px; background: rgba(15, 118, 110, 0.12); color: #0f766e; font-weight: 700; text-align: center; }
.dep.hi { background: rgba(217, 119, 6, 0.15); color: #b45309; }
@media (max-width: 1100px) { .cards { grid-template-columns: repeat(3, minmax(0, 1fr)); } .grid { grid-template-columns: 1fr; } }
</style>
