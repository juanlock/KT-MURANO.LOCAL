<template>
  <!-- Tablero "Facturación" (2026-12-02): the supplier invoices at a glance -- what came in and was paid in the period, what
       is owed and overdue, the monthly spend split into fuel / maintenance / services, what falls due week by week, the
       suppliers and the maintenance by bus. Every bar opens its invoices. Amounts in soles (dollars at each invoice's rate). -->
  <div class="pb">
    <a-spin :spinning="loading">
      <div class="cards">
        <div class="card c-navy click" @click="openList(L('Invoices received in the period', 'Facturas recibidas en el período'), {})"><span>{{ L('Invoices received', 'Facturas recibidas') }}</span><b>{{ num(c.received) }}</b><small>{{ num(c.providers) }} {{ L('suppliers', 'proveedores') }}</small></div>
        <div class="card c-purple click" @click="openList(L('Invoices received in the period', 'Facturas recibidas en el período'), {})"><span>{{ L('Billed', 'Total facturado') }}</span><b>S/ {{ m0(c.billed) }}</b><small>{{ L('avg.', 'prom.') }} S/ {{ m0(c.avg) }} {{ L('per invoice', 'por factura') }}</small></div>
        <div class="card c-green click" @click="openList(L('Invoices paid in the period', 'Facturas pagadas en el período'), { paid_from: range?.[0], paid_to: range?.[1], from: undefined, to: undefined })"><span>{{ L('Paid in the period', 'Pagado en el período') }}</span><b>S/ {{ m0(c.paid) }}</b><small>{{ c.billed ? Math.round(c.paid / c.billed * 100) : 0 }} % {{ L('of the billed', 'de lo facturado') }}</small></div>
        <div class="card c-blue click" @click="openList(L('To pay', 'Por pagar'), { status: 'open' })"><span>{{ L('To pay today', 'Por pagar hoy') }}</span><b>S/ {{ m0(c.open?.PEN?.amount) }}</b><small>US$ {{ m0(c.open?.USD?.amount) }} · {{ num(Number(c.open?.PEN?.n || 0) + Number(c.open?.USD?.n || 0)) }} {{ L('invoices', 'facturas') }}</small></div>
        <div class="card c-red click" @click="openWeek(weeks.find(w => w.key === 'overdue'))"><span>{{ L('Overdue', 'Vencido') }}</span><b>S/ {{ m0(c.open?.PEN?.overdue) }}</b><small>US$ {{ m0(c.open?.USD?.overdue) }} · {{ num(Number(c.open?.PEN?.n_overdue || 0) + Number(c.open?.USD?.n_overdue || 0)) }} {{ L('invoices', 'facturas') }}</small></div>
        <div class="card c-orange click" @click="openWeek(weeks.find(w => w.key === 'w0'))"><span>{{ L('Due this week', 'Vence esta semana') }}</span><b>S/ {{ m0(c.due_week) }}</b><small>{{ L('in soles, dollars converted', 'en soles, dólares convertidos') }}</small></div>
      </div>
      <!-- Dollars converted at an ASSUMED rate (2026-12-21, the user's rule: a calculated figure must say so). -->
      <div v-if="d.no_rate?.n" class="fx-warn">⚠ {{ L(`${d.no_rate.n} dollar invoices of the period (US$ ${m0(d.no_rate.usd)}) have no exchange rate of their own: the soles above convert them at an assumed ${d.no_rate.rate}. Type each invoice's rate to make them exact.`,
        `${d.no_rate.n} facturas en dólares del período (US$ ${m0(d.no_rate.usd)}) no tienen tipo de cambio propio: los soles de arriba las convierten a ${d.no_rate.rate} supuesto. Escriba el tipo de cambio de cada factura para que sean exactos.`) }}</div>

      <div class="grid">
        <!-- Monthly spend, stacked: fuel / maintenance / services -->
        <a-card size="small" class="blk h-navy">
          <template #title>{{ spendTitle }}</template>
          <template #extra>
            <span v-for="g in GROUPS" :key="g.key" class="lg"><i :style="{ background: g.color }" />{{ L(g.en, g.es) }} <b>S/ {{ m0(d.by_group?.[g.key]) }}</b> <small>{{ pctOf(d.by_group?.[g.key]) }}</small></span>
          </template>
          <div class="cols">
            <div v-for="mo in d.monthly || []" :key="mo.month" class="col" :title="monthTip(mo)" @click="openList(`${L('Invoices of', 'Facturas de')} ${bucketName(mo.month)}`, bucketRange(mo.month))">
              <span class="cv">{{ k0(mo.fuel + mo.maintenance + mo.services) }}</span>
              <div class="stack" :style="{ height: barH(mo.fuel + mo.maintenance + mo.services, maxMonth) }">
                <i v-for="g in GROUPS" :key="g.key" :style="{ height: (mo[g.key] / Math.max(1, mo.fuel + mo.maintenance + mo.services) * 100) + '%', background: g.color }" />
              </div>
              <span class="cl">{{ bucketShort(mo.month) }}</span>
            </div>
            <div v-if="!(d.monthly || []).length" class="mut">{{ L('No invoices in the period.', 'Sin facturas en el período.') }}</div>
          </div>
        </a-card>

        <!-- Paid and still to pay of what was billed, per bar of the filter (user, 2026-12-03) -->
        <a-card size="small" class="blk h-green">
          <template #title>{{ L('Paid and to pay', 'Pagado y por pagar') }}</template>
          <template #extra>
            <span class="lg"><i class="sw-paid" />{{ L('Paid', 'Pagado') }} <b>S/ {{ m0(splitTot.paid) }}</b> <small>{{ splitPct(splitTot.paid) }}</small></span>
            <span class="lg"><i class="sw-open" />{{ L('To pay', 'Por pagar') }} <b>S/ {{ m0(splitTot.open) }}</b> <small>{{ splitPct(splitTot.open) }}</small></span>
          </template>
          <div class="cols">
            <!-- a click anywhere on the bar: all its invoices, paid in green and to pay in red (user, 2026-12-03) -->
            <div v-for="s in d.paid_split || []" :key="s.key" class="col click" :title="`${L('Paid', 'Pagado')}: S/ ${m0(s.paid)} · ${L('To pay', 'Por pagar')}: S/ ${m0(s.open)} (${s.n_open} ${L('inv.', 'fact.')})`"
              @click="openList(`${L('Paid and to pay', 'Pagado y por pagar')} · ${bucketName(s.key)}`, { ...bucketRange(s.key), _split: true })">
              <span class="cv" :class="{ bad: s.open > 0 }">{{ s.open > 0 ? k0(s.open) : '✓' }}</span>
              <div class="stack" :style="{ height: barH(s.paid + s.open, maxSplit) }">
                <i class="s-paid" :style="{ height: (s.paid / Math.max(1, s.paid + s.open) * 100) + '%' }" />
                <i class="s-open" :style="{ height: (s.open / Math.max(1, s.paid + s.open) * 100) + '%' }" />
              </div>
              <span class="cl">{{ bucketShort(s.key) }}</span>
            </div>
            <div v-if="!(d.paid_split || []).length" class="mut">{{ L('No invoices in the period.', 'Sin facturas en el período.') }}</div>
          </div>
        </a-card>

        <!-- What falls due, week by week -->
        <a-card size="small" class="blk h-orange">
          <template #title>{{ L('To pay, by due week', 'Por pagar, según vencimiento') }}</template>
          <template #extra>
            <span class="lg rate" :title="rateTip">{{ L('Rate', 'T.C.') }} {{ rate.source === 'SUNAT' ? 'SUNAT' : L('last invoice', 'última factura') }} {{ Number(rate.rate || 0).toFixed(3) }}<small v-if="rate.date"> ({{ date(rate.date) }})</small></span>
          </template>
          <!-- A table, not bars (user, 2026-12-03: "el de barras no me explica"): one row per moment -- overdue, this week, next
               week... , without a date --, its invoices, soles, dollars, both in soles at the day's rate, and a bar of its share. -->
          <div class="due-note">{{ L('What is still unpaid, from today on (it does not follow the date filter). A row opens its invoices.', 'Lo que falta pagar, desde hoy (no depende del filtro de fechas). Clic en una fila para ver sus facturas.') }}</div>
          <table class="dt">
            <thead><tr>
              <th>{{ L('When', 'Cuándo vence') }}</th><th class="r">{{ L('Inv.', 'Fact.') }}</th><th class="r">S/</th><th class="r">US$</th>
              <th class="r">{{ L('Total ≈ S/', 'Total ≈ S/') }}</th><th class="bar-h" />
            </tr></thead>
            <tbody>
              <tr v-for="w in weeks" :key="w.key" :class="{ click: w.n, late: w.key === 'overdue' && w.n, mutd: !w.n }" @click="w.n && openWeek(w)">
                <td class="nw"><b>{{ dueName(w) }}</b> <small v-if="w.from" class="mut">{{ dayjs(w.from).format('DD-MM') }} {{ L('to', 'al') }} {{ dayjs(w.to).format('DD-MM') }}</small></td>
                <td class="r">{{ w.n || '—' }}</td>
                <td class="r">{{ Number(w.pen) ? m0(w.pen) : '—' }}</td>
                <td class="r">{{ Number(w.usd) ? m0(w.usd) : '—' }}</td>
                <td class="r b">{{ w.n ? m0(w.amount) : '—' }}</td>
                <td class="bar-c"><span class="ht"><span class="hf" :class="{ lt: w.key === 'overdue', nd: w.key === 'nodate' }" :style="{ width: (Number(w.amount) / maxWeek * 100) + '%' }" /></span></td>
              </tr>
            </tbody>
            <tfoot><tr>
              <td><b>{{ L('Total to pay', 'Total por pagar') }}</b></td><td class="r b">{{ dueTot.n }}</td><td class="r b">{{ m0(dueTot.pen) }}</td>
              <td class="r b">{{ m0(dueTot.usd) }}</td><td class="r b">{{ m0(dueTot.amount) }}</td><td />
            </tr></tfoot>
          </table>
        </a-card>

        <!-- By supplier -->
        <a-card size="small" class="blk h-purple">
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
        <a-card size="small" class="blk h-teal">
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

        <!-- By type of service (user, 2026-12-03): every kind of invoice, what is still owed in red -->
        <a-card size="small" class="blk h-green">
          <template #title>{{ L('By type of service', 'Por tipo de servicio') }}</template>
          <template #extra><span class="mut">{{ L('click: its invoices', 'clic: sus facturas') }}</span></template>
          <div class="hbars">
            <div v-for="t in d.kinds || []" :key="t.kind" class="hb click" @click="openList(kindLabel(t.kind), { kind: t.kind })">
              <span class="hl" :title="kindLabel(t.kind)">{{ kindLabel(t.kind) }} <small>{{ t.n }}</small></span>
              <span class="ht"><span class="hf knd" :style="{ width: (Number(t.amount) / maxKind * 100) + '%' }" /><span v-if="Number(t.open_amount) > 0" class="ho" :style="{ width: (Number(t.open_amount) / maxKind * 100) + '%' }" /></span>
              <span class="hv">S/ {{ m0(t.amount) }}<small v-if="Number(t.open_amount) > 0" class="bad">{{ L('owed', 'debe') }} {{ m0(t.open_amount) }}</small></span>
            </div>
            <div v-if="!(d.kinds || []).length" class="mut">{{ L('No invoices in the period.', 'Sin facturas en el período.') }}</div>
          </div>
        </a-card>
      </div>
    </a-spin>

    <!-- The invoices behind a card / bar: paid or not, and when -->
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
// the spend chart's bar follows the filter (2026-12-03): a week -> days, a month -> weeks (from Monday), longer -> months
const unit = computed(() => d.value.unit || 'month');
const spendTitle = computed(() => ({ day: L('Spend per day', 'Gasto por día'), week: L('Spend per week', 'Gasto por semana') }[unit.value] || L('Monthly spend', 'Gasto mensual')));
const bucketShort = k => (unit.value === 'day' ? dayjs(k).format('DD-MM') : unit.value === 'week' ? `${L('Wk', 'Sem')} ${dayjs(k).format('DD-MM')}` : monthShort(k));
const bucketName = k => (unit.value === 'day' ? date(k) : unit.value === 'week' ? `${L('the week of', 'la semana del')} ${date(k)}` : monthName(k));
const bucketRange = k => (unit.value === 'day' ? { from: k, to: k } : unit.value === 'week' ? { from: k, to: dayjs(k).add(6, 'day').format('YYYY-MM-DD') } : monthRange(k));
// the day's dollar (SUNAT selling rate; the latest invoice's when SUNAT does not answer)
const rate = computed(() => d.value.rate || {});
const rateVal = computed(() => Number(rate.value.rate) || 3.75);
const rateTip = computed(() => (rate.value.source === 'SUNAT'
  ? L('SUNAT selling rate of the day, used to add dollars and soles in this chart.', 'Tipo de cambio venta SUNAT del día, usado para sumar dólares y soles en este gráfico.')
  : L('SUNAT did not answer: the rate of the latest invoice in dollars is used.', 'SUNAT no respondió: se usa el tipo de cambio de la última factura en dólares.')));
// "Pagado y por pagar": totals of the period and the tallest bar
const splitTot = computed(() => (d.value.paid_split || []).reduce((t, s) => ({ paid: t.paid + s.paid, open: t.open + s.open }), { paid: 0, open: 0 }));
const splitPct = v => { const t = splitTot.value.paid + splitTot.value.open; return t ? `${Math.round(v / t * 100)} %` : ''; };
const maxSplit = computed(() => Math.max(1, ...(d.value.paid_split || []).map(s => s.paid + s.open)));
// rows of "Por pagar, según vencimiento" in words
const dueName = w => ({ overdue: L('Overdue', 'Vencidas'), nodate: L('No due date', 'Sin fecha de vencimiento'), w0: L('This week', 'Esta semana'), w1: L('Next week', 'Próxima semana') }[w.key]
  || `${L('In', 'En')} ${Number(w.key.slice(1))} ${L('weeks', 'semanas')}`);
const dueTot = computed(() => weeks.value.reduce((t, w) => ({ n: t.n + w.n, pen: t.pen + Number(w.pen || 0), usd: t.usd + Number(w.usd || 0), amount: t.amount + Number(w.amount || 0) }), { n: 0, pen: 0, usd: 0, amount: 0 }));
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
const maxKind = computed(() => Math.max(1, ...(d.value.kinds || []).map(t => Number(t.amount))));
const KINDS_EN = { mantenimiento: 'Maintenance', reparacion: 'Repairs', repuestos: 'Parts', llantas: 'Tyres', seguros: 'Insurance', combustible: 'Fuel',
  local: 'Premises', servicios: 'Services', comisiones: 'Commissions', publicidad: 'Advertising', legal: 'Legal', otros: 'Others' };
const kindLabel = k => (es.value ? KINDS[k] : KINDS_EN[k]) || k || L('No type', 'Sin tipo');
const maxBus = computed(() => Math.max(1, ...(d.value.buses || []).map(b => Number(b.amount))));
const barH = (v, max) => `${Math.max(v ? 4 : 0, Math.round((v / max) * 100))}%`;
const pctOf = v => { const t = Object.values(d.value.by_group || {}).reduce((a, b) => a + b, 0); return t ? `${Math.round(v / t * 100)} %` : ''; };
const weekLabel = w => (w.key === 'overdue' ? L('Overdue', 'Vencido') : w.key === 'nodate' ? L('No date', 'Sin fecha') : dayjs(w.from).format('DD-MM'));
const soles = (v, r) => Number(v || 0) * (r.currency === 'USD' ? (Number(r.exchange_rate) || 3.75) : 1);

// The invoices of a card / bar (PayablesListModal): what came in the period follows the date filter; what is owed today
// (to pay, overdue, the weeks ahead) does not.
const listModal = ref(null);
function openWeek(w) {
  if (!w) return;
  const title = w.key === 'overdue' ? L('Overdue invoices', 'Facturas vencidas') : w.key === 'nodate' ? L('To pay, without a due date', 'Por pagar sin fecha de vencimiento')
    : `${L('Due', 'Vencen del')} ${date(w.from)} ${L('to', 'al')} ${date(w.to)}`;
  const params = w.key === 'overdue' ? { status: 'overdue' } : w.key === 'nodate' ? { status: 'nodate' } : { status: 'open', due_from: w.from, due_to: w.to };
  listModal.value?.show(title, params);
}
function openList(title, params) {
  const owed = ['open', 'overdue', 'nodate'].includes(params.status);
  const period = owed || 'from' in params ? {} : { from: props.range?.[0], to: props.range?.[1] };
  const clean = Object.fromEntries(Object.entries({ ...period, ...params }).filter(([, v]) => v !== undefined && v !== null));
  listModal.value?.show(title, clean);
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
/* 3 charts on top (spend, paid / to pay, due) and 3 lists below (supplier, bus, type of service) -- 2026-12-03 */
.grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
.grid .hb { grid-template-columns: 130px 1fr 100px; }
/* a clear gap between the cards and the charts (user, 2026-12-03: they looked like one block) */
.cards { margin-bottom: 10px; padding-bottom: 12px; border-bottom: 1px solid rgba(128, 128, 128, 0.18); }
.s-paid, .sw-paid { background: #12873a; }
.s-open, .sw-open { background: #c62828; }
.stack i.s-paid, .stack i.s-open { cursor: pointer; }
.blk :deep(.ant-card-body) { height: calc((100vh - 400px) / 2); min-height: 170px; overflow: auto; }
.i { opacity: 0.6; cursor: help; }
/* Each section's header in its own soft colour (user, 2026-12-02), like the cards. */
.blk :deep(.ant-card-head) { min-height: 34px; border-radius: 8px 8px 0 0; }
.blk :deep(.ant-card-head-title) { font-weight: 700; }
.h-navy :deep(.ant-card-head) { background: rgba(30, 58, 138, 0.1); color: #1e3a8a; }
.h-orange :deep(.ant-card-head) { background: rgba(217, 119, 6, 0.12); color: #b45309; }
.h-purple :deep(.ant-card-head) { background: rgba(92, 46, 145, 0.1); color: #5c2e91; }
.h-teal :deep(.ant-card-head) { background: rgba(15, 118, 110, 0.1); color: #0f766e; }
.h-green :deep(.ant-card-head) { background: rgba(18, 135, 58, 0.1); color: #12873a; }
.mut { opacity: 0.6; font-size: 11.5px; }
.bad { color: #c62828; font-weight: 700; }
.lg { font-size: 11px; margin-left: 10px; white-space: nowrap; }
.lg i { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 3px; vertical-align: -1px; }
.lg small { opacity: 0.65; }
/* vertical bars */
.cols { display: flex; align-items: flex-end; gap: 6px; height: 100%; min-height: 150px; }
.col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; min-width: 0; }
.col:hover .stack { filter: brightness(1.12); }
.stack { width: 72%; display: flex; flex-direction: column-reverse; border-radius: 4px 4px 0 0; overflow: hidden; cursor: pointer; }
.stack i { display: block; width: 100%; }
/* "Por pagar, según vencimiento": a table with a share bar per row (2026-12-03) */
.due-note { font-size: 11.5px; opacity: 0.7; margin-bottom: 4px; }
.dt { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.dt th { font-size: 11.5px; opacity: 0.75; font-weight: 600; text-align: left; padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); }
.dt td { padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); font-variant-numeric: tabular-nums; }
.dt tbody tr.click:hover { background: rgba(37, 99, 235, 0.06); }
.dt tr.late td { color: #c62828; }
.dt tr.mutd td { opacity: 0.45; }
.dt tfoot td { border-top: 2px solid rgba(128, 128, 128, 0.35); border-bottom: 0; }
.dt .bar-h, .dt .bar-c { width: 16%; }
.dt td, .dt th { white-space: nowrap; }
.dt .bar-c .ht { display: block; }
.hf.lt { background: #c62828; }
.hf.nd { background: #9ca3af; }
.dt .hf { background: #d97706; }
.dt .hf.lt { background: #c62828; }
.dt .hf.nd { background: #9ca3af; }
/* due chart: soles + dollars stacked; overdue in reds, without a date in greys */
.stack.due { width: 66%; cursor: inherit; }
.s-pen, .sw-pen { background: #d97706; }
.s-usd, .sw-usd { background: #1d4ed8; }
.fx-warn { margin: 6px 0; padding: 4px 10px; border-radius: 6px; font-size: 12px; color: #92400e; background: rgba(245, 158, 11, 0.12); }
.col.late .s-pen { background: #c62828; }
.col.late .s-usd { background: #7f1d1d; }
.col.none .s-pen { background: #9ca3af; }
.col.none .s-usd { background: #4b5563; }
.col.late .cl { color: #c62828; }
.cur { opacity: 0.8; font-weight: 600; font-variant-numeric: tabular-nums; }
.rate { font-weight: 600; }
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
.hf.knd { background: #12873a; }
.ho { position: absolute; inset: 0 auto 0 0; background: rgba(198, 40, 40, 0.75); border-radius: 6px; }
.hv { text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
/* list modal */
.ltop { display: flex; gap: 16px; align-items: center; margin-bottom: 8px; font-size: 13px; font-weight: 600; }
.ltop .go { margin-left: auto; font-weight: 400; }
/* never a horizontal bar in a table (user's rule, 2026-12-02): the modal is wide, the long concept wraps */
.lscroll { max-height: 62vh; overflow-y: auto; overflow-x: hidden; }
.t { width: 100%; border-collapse: collapse; font-size: 12px; }
.t th { text-align: left; font-size: 11.5px; opacity: 0.75; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); }
.t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); }
.t tbody tr:nth-child(even) { background: rgba(128, 128, 128, 0.04); }
.r { text-align: right; font-variant-numeric: tabular-nums; }
.nw { white-space: nowrap; }
.b { font-weight: 600; }
.cc { white-space: normal; word-break: break-word; }
@media (max-width: 1100px) { .cards { grid-template-columns: repeat(3, minmax(0, 1fr)); } .grid { grid-template-columns: 1fr; } }
</style>
