<template>
  <!-- Tablero "Facturación" (2026-12-02): the supplier invoices at a glance -- what came in and was paid in the period, what
       is owed and overdue, the monthly spend split into fuel / maintenance / services, what falls due week by week, the
       suppliers and the maintenance by bus. Every bar opens its invoices. Amounts in soles (dollars at each invoice's rate). -->
  <div class="pb">
    <a-spin :spinning="loading">
      <div class="cards">
        <div class="card c-navy"><span>{{ L('Invoices received', 'Facturas recibidas') }}</span><b>{{ num(c.received) }}</b><small>{{ num(c.providers) }} {{ L('suppliers', 'proveedores') }}</small></div>
        <div class="card c-purple"><span>{{ L('Billed', 'Total facturado') }}</span><b>S/ {{ m0(c.billed) }}</b><small>{{ L('avg.', 'prom.') }} S/ {{ m0(c.avg) }} {{ L('per invoice', 'por factura') }}</small></div>
        <div class="card c-green"><span>{{ L('Paid in the period', 'Pagado en el período') }}</span><b>S/ {{ m0(c.paid) }}</b><small>{{ c.billed ? Math.round(c.paid / c.billed * 100) : 0 }} % {{ L('of the billed', 'de lo facturado') }}</small></div>
        <div class="card c-blue click" @click="openList(L('To pay', 'Por pagar'), { status: 'open' })"><span>{{ L('To pay today', 'Por pagar hoy') }}</span><b>S/ {{ m0(c.open?.PEN?.amount) }}</b><small>US$ {{ m0(c.open?.USD?.amount) }} · {{ num(Number(c.open?.PEN?.n || 0) + Number(c.open?.USD?.n || 0)) }} {{ L('invoices', 'facturas') }}</small></div>
        <div class="card c-red click" @click="openWeek(weeks.find(w => w.key === 'overdue'))"><span>{{ L('Overdue', 'Vencido') }}</span><b>S/ {{ m0(c.open?.PEN?.overdue) }}</b><small>US$ {{ m0(c.open?.USD?.overdue) }} · {{ num(Number(c.open?.PEN?.n_overdue || 0) + Number(c.open?.USD?.n_overdue || 0)) }} {{ L('invoices', 'facturas') }}</small></div>
        <div class="card c-orange click" @click="openWeek(weeks.find(w => w.key === 'w0'))"><span>{{ L('Due this week', 'Vence esta semana') }}</span><b>S/ {{ m0(c.due_week) }}</b><small>{{ L('in soles, dollars converted', 'en soles, dólares convertidos') }}</small></div>
      </div>

      <div class="grid">
        <!-- Monthly spend, stacked: fuel / maintenance / services -->
        <a-card size="small" class="blk">
          <template #title>{{ L('Monthly spend', 'Gasto mensual') }}</template>
          <template #extra>
            <span v-for="g in GROUPS" :key="g.key" class="lg"><i :style="{ background: g.color }" />{{ L(g.en, g.es) }} <b>S/ {{ m0(d.by_group?.[g.key]) }}</b> <small>{{ pctOf(d.by_group?.[g.key]) }}</small></span>
          </template>
          <div class="cols">
            <div v-for="mo in d.monthly || []" :key="mo.month" class="col" :title="monthTip(mo)" @click="openList(`${L('Invoices of', 'Facturas de')} ${monthName(mo.month)}`, monthRange(mo.month))">
              <span class="cv">{{ k0(mo.fuel + mo.maintenance + mo.services) }}</span>
              <div class="stack" :style="{ height: barH(mo.fuel + mo.maintenance + mo.services, maxMonth) }">
                <i v-for="g in GROUPS" :key="g.key" :style="{ height: (mo[g.key] / Math.max(1, mo.fuel + mo.maintenance + mo.services) * 100) + '%', background: g.color }" />
              </div>
              <span class="cl">{{ monthShort(mo.month) }}</span>
            </div>
            <div v-if="!(d.monthly || []).length" class="mut">{{ L('No invoices in the period.', 'Sin facturas en el período.') }}</div>
          </div>
        </a-card>

        <!-- What falls due, week by week -->
        <a-card size="small" class="blk">
          <template #title>{{ L('Due, week by week', 'Facturas por vencer, por semana') }}</template>
          <template #extra><a-tooltip :title="L('What is left to pay of the invoices that fall due each week (Monday to Sunday), the overdue ones and those without a due date. Click a bar for its invoices.', 'Lo que falta pagar de las facturas que vencen cada semana (lunes a domingo), las vencidas y las que no tienen fecha. Clic en una barra para ver sus facturas.')"><InfoCircleOutlined class="i" /></a-tooltip></template>
          <div class="cols">
            <div v-for="w in weeks" :key="w.key" class="col" :class="{ click: w.n }" @click="w.n && openWeek(w)">
              <span class="cv">{{ w.n ? k0(w.amount) : '' }}</span>
              <span class="cb" :class="{ late: w.key === 'overdue', none: w.key === 'nodate' }" :style="{ height: barH(w.amount, maxWeek) }" />
              <span class="cl">{{ weekLabel(w) }}</span>
              <span class="cn">{{ w.n }} {{ L('inv.', 'fact.') }}</span>
            </div>
          </div>
        </a-card>

        <!-- By supplier -->
        <a-card size="small" class="blk">
          <template #title>{{ L('By supplier', 'Por proveedor') }}</template>
          <template #extra><span class="mut">{{ L('click: its invoices', 'clic: sus facturas') }}</span></template>
          <div class="hbars">
            <div v-for="p in d.providers || []" :key="p.provider_id" class="hb click" @click="openList(p.name, { provider: p.provider_id })">
              <span class="hl" :title="p.name">{{ p.name }} <small>{{ p.n }}</small></span>
              <span class="ht"><span class="hf" :style="{ width: (Number(p.amount) / maxProv * 100) + '%' }" /><span v-if="Number(p.open_amount) > 0" class="ho" :style="{ width: (Number(p.open_amount) / maxProv * 100) + '%' }" /></span>
              <span class="hv">S/ {{ m0(p.amount) }}<small v-if="Number(p.open_amount) > 0" class="bad">{{ L('owes', 'debe') }} {{ m0(p.open_amount) }}</small></span>
            </div>
          </div>
        </a-card>

        <!-- Maintenance by bus -->
        <a-card size="small" class="blk">
          <template #title>{{ L('Maintenance by bus', 'Mantenimiento por bus') }}</template>
          <template #extra><a-tooltip :title="L('Invoices of maintenance, repairs, parts and tyres with their bus, in the period. They also count in the boards\' profit (cost per km of each bus).', 'Facturas de mantenimiento, reparación, repuestos y llantas con su bus, en el período. También cuentan en la ganancia de los tableros (costo por km de cada bus).')"><InfoCircleOutlined class="i" /></a-tooltip></template>
          <div class="hbars">
            <div v-for="b in d.buses || []" :key="b.id" class="hb click" @click="openList(`${L('Maintenance of', 'Mantenimiento del')} ${b.name}`, { vehicle: b.id })">
              <span class="hl">{{ b.name }} <small>{{ b.n }}</small></span>
              <span class="ht"><span class="hf mnt" :style="{ width: (Number(b.amount) / maxBus * 100) + '%' }" /></span>
              <span class="hv">S/ {{ m0(b.amount) }}</span>
            </div>
            <div v-if="!(d.buses || []).length" class="mut">{{ L('No maintenance invoices with a bus.', 'Sin facturas de mantenimiento con bus.') }}</div>
          </div>
        </a-card>
      </div>
    </a-spin>

    <!-- The invoices behind a card / bar -->
    <a-modal v-model:open="list.open" :title="list.title" :footer="null" width="1000px">
      <a-spin :spinning="list.loading">
        <div class="ltop"><span>{{ list.rows.length }} {{ L('invoices', 'facturas') }}</span><span>S/ {{ m0(list.rows.reduce((n, r) => n + soles(r.GrandTotal, r), 0)) }}</span>
          <span v-if="list.rows.some(r => r.left > 0)" class="bad">{{ L('left to pay', 'por pagar') }} S/ {{ m0(list.rows.reduce((n, r) => n + soles(r.left, r), 0)) }}</span>
          <PermLink to="/transport/payables" permission="transport_payables" class="go">{{ L('Open Supplier invoices', 'Abrir Facturas de proveedores') }} ›</PermLink></div>
        <div class="lscroll">
          <table class="t">
            <thead><tr><th>{{ L('Date', 'Fecha') }}</th><th>{{ L('Supplier', 'Proveedor') }}</th><th>{{ L('Concept', 'Concepto') }}</th><th>Bus</th><th>{{ L('Kind', 'Rubro') }}</th><th class="r">{{ L('Amount', 'Monto') }}</th><th class="r">{{ L('Left', 'Saldo') }}</th><th>{{ L('Due', 'Vence') }}</th></tr></thead>
            <tbody>
              <tr v-for="r in list.rows" :key="r.id">
                <td class="nw">{{ date(r.date) }}</td><td class="nw b">{{ r.provider }}</td><td class="cc" :title="r.concept">{{ r.concept }}</td><td>{{ (r.bus || '').replace(/^Bus\s+/i, '') }}</td>
                <td class="nw mut">{{ KINDS[r.expense_kind] || r.expense_kind }}</td>
                <td class="r nw">{{ r.currency === 'USD' ? 'US$' : 'S/' }} {{ m2(r.GrandTotal) }}</td>
                <td class="r nw" :class="{ bad: r.left > 0 }">{{ r.left > 0 ? m2(r.left) : '—' }}</td>
                <td class="nw" :class="{ bad: r.left > 0 && r.due_date && r.due_date < today }">{{ r.due_date ? date(r.due_date) : '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </a-spin>
    </a-modal>
  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import dayjs from 'dayjs';
import { InfoCircleOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';

const props = defineProps({ range: { type: Array, default: null } });
const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
const { date } = useFormat();
const num = v => Number(v || 0).toLocaleString('en-US');
const m0 = v => Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 0 });
const m2 = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const k0 = v => (Number(v) >= 1000000 ? `${(v / 1000000).toFixed(1)}M` : Number(v) >= 1000 ? `${Math.round(v / 1000)}k` : m0(v));
const today = dayjs().format('YYYY-MM-DD');
const GROUPS = [
  { key: 'fuel', en: 'Fuel', es: 'Combustible', color: '#1e3a8a' },
  { key: 'maintenance', en: 'Maintenance', es: 'Mantenimiento', color: '#d97706' },
  { key: 'services', en: 'Services and others', es: 'Servicios y otros', color: '#0f766e' },
];
const KINDS = { mantenimiento: 'Mantenimiento', reparacion: 'Reparación', repuestos: 'Repuestos', llantas: 'Llantas', seguros: 'Seguros', combustible: 'Combustible',
  local: 'Locales', servicios: 'Servicios', comisiones: 'Comisiones', publicidad: 'Publicidad', legal: 'Legal', otros: 'Otros' };
const MES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Set', 'Oct', 'Nov', 'Dic'];
const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const monthShort = m => (es.value ? MES : MON)[Number(m.slice(5, 7)) - 1] + ' ' + m.slice(2, 4);
const monthName = m => monthShort(m);
const monthRange = m => ({ from: `${m}-01`, to: dayjs(`${m}-01`).endOf('month').format('YYYY-MM-DD') });
const monthTip = mo => GROUPS.map(g => `${L(g.en, g.es)}: S/ ${m0(mo[g.key])}`).join(' · ');

const d = ref({});
const c = computed(() => d.value.cards || {});
const weeks = computed(() => d.value.weeks || []);
const loading = ref(false);
async function load() {
  loading.value = true;
  try { d.value = await http.get('transport/payables/board', { from: props.range?.[0], to: props.range?.[1] }); } catch (e) { d.value = {}; } finally { loading.value = false; }
}
onMounted(load);
watch(() => [props.range?.[0], props.range?.[1]], load);

const maxMonth = computed(() => Math.max(1, ...(d.value.monthly || []).map(mo => mo.fuel + mo.maintenance + mo.services)));
const maxWeek = computed(() => Math.max(1, ...weeks.value.map(w => w.amount)));
const maxProv = computed(() => Math.max(1, ...(d.value.providers || []).map(p => Number(p.amount))));
const maxBus = computed(() => Math.max(1, ...(d.value.buses || []).map(b => Number(b.amount))));
const barH = (v, max) => `${Math.max(v ? 4 : 0, Math.round((v / max) * 100))}%`;
const pctOf = v => { const t = Object.values(d.value.by_group || {}).reduce((a, b) => a + b, 0); return t ? `${Math.round(v / t * 100)} %` : ''; };
const weekLabel = w => (w.key === 'overdue' ? L('Overdue', 'Vencido') : w.key === 'nodate' ? L('No date', 'Sin fecha') : dayjs(w.from).format('DD-MM'));
const soles = (v, r) => Number(v || 0) * (r.currency === 'USD' ? (Number(r.exchange_rate) || 3.75) : 1);

// The invoices of a card / bar: a week's come with the board; the rest are asked for (supplier, bus, month, to pay).
const list = reactive({ open: false, title: '', rows: [], loading: false });
function openWeek(w) {
  if (!w) return;
  list.title = w.key === 'overdue' ? L('Overdue invoices', 'Facturas vencidas') : w.key === 'nodate' ? L('To pay, without a due date', 'Por pagar sin fecha de vencimiento')
    : `${L('Due', 'Vencen del')} ${date(w.from)} ${L('to', 'al')} ${date(w.to)}`;
  list.rows = w.items || [];
  list.open = true;
}
async function openList(title, params) {
  list.title = title;
  list.rows = [];
  list.open = true;
  list.loading = true;
  try {
    const period = params.from ? {} : { from: props.range?.[0], to: props.range?.[1] };
    const r = await http.get('transport/payables', { page: 1, limit: 200, SortField: 'date', SortType: 'desc', status: params.status || 'all', ...period, ...params });
    list.rows = r.rows || [];
  } catch (e) { list.rows = []; } finally { list.loading = false; }
}
</script>

<style scoped>
.pb { display: flex; flex-direction: column; gap: 10px; }
.cards { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 8px; }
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
.c-orange { background: rgba(217, 119, 6, 0.1); color: #b45309; }
.grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 10px; }
.blk :deep(.ant-card-body) { height: calc((100vh - 400px) / 2); min-height: 170px; overflow: auto; }
.i { opacity: 0.6; cursor: help; }
.mut { opacity: 0.6; font-size: 11.5px; }
.bad { color: #c62828; font-weight: 700; }
.lg { font-size: 11px; margin-left: 10px; white-space: nowrap; }
.lg i { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 3px; vertical-align: -1px; }
.lg small { opacity: 0.65; }
/* vertical bars */
.cols { display: flex; align-items: flex-end; gap: 6px; height: 100%; min-height: 150px; }
.col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; min-width: 0; }
.col:hover .stack, .col.click:hover .cb { filter: brightness(1.12); }
.stack { width: 72%; display: flex; flex-direction: column-reverse; border-radius: 4px 4px 0 0; overflow: hidden; cursor: pointer; }
.stack i { display: block; width: 100%; }
.cb { width: 66%; border-radius: 4px 4px 0 0; background: #d97706; }
.cb.late { background: #c62828; }
.cb.none { background: #9ca3af; }
.cv { font-size: 10.5px; font-weight: 700; margin-bottom: 2px; white-space: nowrap; }
.cl { font-size: 10.5px; opacity: 0.75; margin-top: 3px; white-space: nowrap; }
.cn { font-size: 10px; opacity: 0.55; white-space: nowrap; }
/* horizontal bars */
.hbars { display: flex; flex-direction: column; gap: 4px; }
.hb { display: grid; grid-template-columns: 190px 1fr 120px; gap: 8px; align-items: center; font-size: 12px; padding: 1px 2px; border-radius: 4px; }
.hb:hover { background: rgba(37, 99, 235, 0.06); }
.hl { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.hl small, .hv small { opacity: 0.6; margin-left: 4px; }
.hv small { display: block; margin: 0; font-size: 10.5px; }
.ht { position: relative; height: 12px; border-radius: 6px; background: rgba(128, 128, 128, 0.12); overflow: hidden; }
.hf { position: absolute; inset: 0 auto 0 0; background: #5c2e91; border-radius: 6px; }
.hf.mnt { background: #d97706; }
.ho { position: absolute; inset: 0 auto 0 0; background: rgba(198, 40, 40, 0.75); border-radius: 6px; }
.hv { text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
/* list modal */
.ltop { display: flex; gap: 16px; align-items: center; margin-bottom: 8px; font-size: 13px; font-weight: 600; }
.ltop .go { margin-left: auto; font-weight: 400; }
.lscroll { max-height: 62vh; overflow: auto; }
.t { width: 100%; border-collapse: collapse; font-size: 12px; }
.t th { text-align: left; font-size: 11.5px; opacity: 0.75; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); }
.t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); }
.t tbody tr:nth-child(even) { background: rgba(128, 128, 128, 0.04); }
.r { text-align: right; font-variant-numeric: tabular-nums; }
.nw { white-space: nowrap; }
.b { font-weight: 600; }
.cc { max-width: 320px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (max-width: 1100px) { .cards { grid-template-columns: repeat(3, minmax(0, 1fr)); } .grid { grid-template-columns: 1fr; } }
</style>
