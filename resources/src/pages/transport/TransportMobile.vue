<template>
  <!-- Tablero móvil (user, 2026-12-01): Julio, Turismo's Director, looks at the business from his phone. An older person:
       six big buttons, big figures, only what matters, nothing to edit; each view can be shared (image or WhatsApp text). -->
  <div class="mv">
    <header class="mv-top">
      <button v-if="view" class="mv-back" @click="view = ''"><LeftOutlined /></button>
      <div class="mv-title">
        <b>{{ view ? VIEWS.find(v => v.key === view).label : tr('Hello', 'Hola') + (firstName ? ', ' + firstName : '') }}</b>
        <span>{{ view ? subtitle : tr('Your business today', 'Su negocio hoy') }}</span>
      </div>
      <button v-if="view" class="mv-share" :disabled="sharing" @click="shareImage"><ShareAltOutlined /></button>
    </header>

    <!-- home: the six buttons -->
    <div v-if="!view" class="mv-home">
      <button v-for="v in VIEWS" :key="v.key" class="mv-btn" :style="{ '--c': v.color }" @click="open(v.key)">
        <component :is="v.icon" class="mv-ic" />
        <span>{{ v.label }}</span>
      </button>
      <a class="mv-full" @click.prevent="goFull">{{ tr('Open the full dashboard', 'Ver el tablero completo') }}</a>
    </div>

    <div v-else ref="sheet" class="mv-sheet">
      <!-- period chips (not on Cobertura / Ventas, which have their own day) -->
      <div v-if="usesPeriod" class="mv-chips">
        <button v-for="p in PERIODS" :key="p.key" :class="{ on: period === p.key }" @click="setPeriod(p.key)">{{ p.label }}</button>
      </div>
      <div v-if="view === 'ventas'" class="mv-day">
        <button :disabled="!sales?.prev" @click="loadSales(sales.prev)"><LeftOutlined /></button>
        <b>{{ dayLabel(salesDate) }}</b>
        <button :disabled="!sales?.next" @click="loadSales(sales.next)"><RightOutlined /></button>
      </div>

      <a-spin :spinning="loading">
        <!-- RESUMEN -->
        <template v-if="view === 'resumen' && prod">
          <div class="mv-big" :class="result >= 0 ? 'pos' : 'neg'">
            <span>{{ result >= 0 ? tr('Profit', 'Ganancia') : tr('Loss', 'Pérdida') }}</span>
            <b>S/ {{ money(Math.abs(result)) }}</b>
          </div>
          <div class="mv-grid">
            <div class="mv-card inc"><span>{{ tr('Income', 'Ingresos') }}</span><b>S/ {{ money(prod.totals.income) }}</b></div>
            <div class="mv-card cost"><span>{{ tr('Expenses', 'Egresos') }}</span><b>S/ {{ money(exp?.total || 0) }}</b></div>
            <div class="mv-card"><span>{{ tr('Passengers', 'Pasajeros') }}</span><b>{{ num(prod.totals.pax) }}</b></div>
            <div class="mv-card"><span>{{ tr('Occupancy', 'Ocupación') }}</span><b>{{ prod.totals.occupancy ?? 0 }} %</b></div>
            <div class="mv-card"><span>{{ tr('Departures', 'Salidas') }}</span><b>{{ num(prod.totals.trips) }}</b></div>
            <div class="mv-card"><span>{{ tr('Complaints', 'Reclamos') }}</span><b>{{ num(claims?.total || 0) }}</b></div>
          </div>
          <div class="mv-list">
            <div class="mv-row"><span>Lima → Chiclayo</span><b>S/ {{ money(prod.totals.lima) }}</b><small>{{ prod.totals.occ_lima ?? '—' }} %</small></div>
            <div class="mv-row"><span>Chiclayo → Lima</span><b>S/ {{ money(prod.totals.chiclayo) }}</b><small>{{ prod.totals.occ_chiclayo ?? '—' }} %</small></div>
          </div>
          <p class="mv-warn">{{ tr('Staff and maintenance costs are still missing: the profit looks higher than it is.', 'Faltan los costos de personal y mantenimiento: la ganancia se ve mayor de lo que es.') }}</p>
        </template>

        <!-- COBERTURA: the coming days, sold seats vs what covers the costs -->
        <template v-if="view === 'cobertura' && out">
          <div class="mv-big" :class="(out.summary?.result || 0) >= 0 ? 'pos' : 'neg'">
            <span>{{ tr('Next 7 days, as sold today', 'Próximos 7 días, con lo vendido hoy') }}</span>
            <b>{{ num(out.summary?.sold) }} / {{ num(out.summary?.seats) }} {{ tr('seats', 'asientos') }}</b>
          </div>
          <div class="mv-list">
            <template v-for="d in coverDays" :key="d.date">
              <div class="mv-row tap" @click="openDay = openDay === d.date ? '' : d.date">
                <span>{{ dayLabel(d.date) }}</span>
                <b>{{ pct(d.sold, d.seats) }} %</b>
                <small :class="d.result >= 0 ? 'pos' : 'neg'">{{ d.result >= 0 ? '+' : '−' }}S/ {{ money(Math.abs(d.result)) }}</small>
              </div>
              <div v-if="openDay === d.date" class="mv-sub">
                <div v-for="r in out.rows.filter(x => x.date === d.date)" :key="r.date + r.time + r.bus + r.side" class="mv-subrow">
                  <span>{{ r.time }} {{ r.side === 'lima' ? 'LIM→CIX' : 'CIX→LIM' }} · {{ busNo(r.bus) }}</span>
                  <b>{{ r.sold }}/{{ r.seats }}</b>
                  <small :class="r.result >= 0 ? 'pos' : 'neg'">{{ r.result >= 0 ? '+' : '−' }}{{ money(Math.abs(r.result)) }}</small>
                </div>
              </div>
            </template>
          </div>
          <p class="mv-note">{{ tr('% = seats sold so far. The amount is the expected result (sold + what usually sells): green profit, red loss. Tap a day to see its departures.', '% = asientos vendidos hasta hoy. El monto es lo que se espera ganar (lo vendido + lo que suele venderse): verde ganancia, rojo pérdida. Toque un día para ver sus salidas.') }}</p>
        </template>

        <!-- VENTAS: one day, Lima and Chiclayo -->
        <template v-if="view === 'ventas' && sales">
          <div class="mv-big inc">
            <span>{{ tr('Sold that day', 'Vendido ese día') }}</span>
            <b>S/ {{ money(salesTotal.amount) }}</b>
          </div>
          <div v-for="side in ['lima', 'chiclayo']" :key="side" class="mv-list">
            <div class="mv-head">{{ side === 'lima' ? 'Lima → Chiclayo' : 'Chiclayo → Lima' }}
              <small>{{ num(sideSum(side).pax) }} {{ tr('pax', 'pas.') }} · S/ {{ money(sideSum(side).amount) }}</small></div>
            <div v-for="b in sales[side] || []" :key="b.id" class="mv-row">
              <span>{{ hour(b.points?.[0]?.at) }} · {{ busNo(b.bus) }}</span>
              <b>{{ b.pax }}/{{ b.seats }}</b>
              <small>S/ {{ money(Number(b.amount || 0) + Number(b.parcels || 0) + Number(b.excess || 0)) }}</small>
            </div>
            <div v-if="!(sales[side] || []).length" class="mv-empty">{{ tr('No departures', 'Sin salidas') }}</div>
          </div>
        </template>

        <!-- GASTOS -->
        <template v-if="view === 'gastos' && exp">
          <div class="mv-big cost">
            <span>{{ tr('Expenses', 'Egresos') }}<template v-if="exp.previous"> · {{ change(exp.total, exp.previous) }}</template></span>
            <b>S/ {{ money(exp.total) }}</b>
          </div>
          <div class="mv-list">
            <div v-for="k in exp.kinds" :key="k.key" class="mv-row bar">
              <span>{{ k.name }}</span><b>S/ {{ money(k.amount) }}</b><small>{{ k.share }} %</small>
              <i :style="{ width: Math.min(100, k.share) + '%' }" />
            </div>
          </div>
          <div class="mv-grid two">
            <div class="mv-card"><span>{{ tr('Per departure', 'Por salida') }}</span><b>S/ {{ money(exp.per_trip) }}</b></div>
            <div class="mv-card"><span>{{ tr('Of income', 'Del ingreso') }}</span><b>{{ exp.of_income ?? '—' }} %</b></div>
          </div>
          <p class="mv-warn">{{ tr('Staff and maintenance are not counted yet.', 'Todavía no se cuentan el personal ni el mantenimiento.') }}</p>
        </template>

        <!-- PRODUCCIÓN: each bus, best first -->
        <template v-if="view === 'produccion' && prod">
          <div class="mv-big" :class="prod.totals.net >= 0 ? 'pos' : 'neg'">
            <span>{{ tr('Income − fuel − tolls', 'Ingreso − combustible − peaje') }}</span>
            <b>S/ {{ money(prod.totals.net) }}</b>
          </div>
          <div class="mv-list">
            <div v-for="b in busesSorted" :key="b.vehicle_id" class="mv-row">
              <span>Bus {{ busNo(b.bus) }} <small class="mut">{{ b.trips }} {{ tr('dep.', 'sal.') }} · {{ b.occupancy ?? 0 }} %</small></span>
              <b :class="b.net >= 0 ? 'pos' : 'neg'">{{ b.net >= 0 ? '' : '−' }}S/ {{ money(Math.abs(b.net)) }}</b>
            </div>
          </div>
        </template>

        <!-- RECLAMOS -->
        <template v-if="view === 'reclamos' && claims">
          <div class="mv-big" :class="claims.total ? 'neg' : 'pos'">
            <span>{{ tr('Complaints', 'Reclamos') }}<template v-if="claims.previous != null"> · {{ tr('before', 'antes') }} {{ claims.previous }}</template></span>
            <b>{{ num(claims.total) }}</b>
          </div>
          <div class="mv-grid two">
            <div class="mv-card"><span>{{ tr('Attended', 'Atendidos') }}</span><b>{{ num(claims.attended) }}</b></div>
            <div class="mv-card"><span>{{ tr('Unread', 'Sin leer') }}</span><b :class="{ neg: claims.unread }">{{ num(claims.unread) }}</b></div>
          </div>
          <div class="mv-list">
            <div class="mv-head">{{ tr('Main reasons', 'Motivos principales') }}</div>
            <div v-for="r in (claims.reasons || []).slice(0, 6)" :key="r.label || r.name" class="mv-row">
              <span>{{ r.label || r.name }}</span><b>{{ r.count ?? r.n ?? r.value }}</b>
            </div>
            <div v-if="!(claims.reasons || []).length" class="mv-empty">{{ tr('None in this period', 'Ninguno en este período') }}</div>
          </div>
        </template>
      </a-spin>
    </div>
  </div>
</template>

<script setup>
/**
 * /transport/movil -- the Director's phone board (2026-12-01). Read only; it reuses the boards' endpoints (transport/production,
 * expenses, claims, programming/outlook, day-sales), so it shows the same figures as the full dashboard. On a phone, the
 * dashboard route sends a role with transport_mobile_board here (router); "Ver el tablero completo" opens the full one.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import dayjs from 'dayjs';
import { LeftOutlined, RightOutlined, ShareAltOutlined, DashboardOutlined, CalendarOutlined, ShoppingCartOutlined,
  WalletOutlined, CarOutlined, AlertOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { useAuthStore } from '../../stores/auth';

const tr = useTr();
const router = useRouter();
const auth = useAuthStore();
const firstName = computed(() => String(auth.user?.firstname || auth.user?.name || '').split(' ')[0]);

const VIEWS = [
  { key: 'resumen', label: tr('Summary', 'Resumen'), icon: DashboardOutlined, color: '#0b3d80' },
  { key: 'cobertura', label: tr('Coverage', 'Cobertura'), icon: CalendarOutlined, color: '#0f766e' },
  { key: 'ventas', label: tr('Sales', 'Ventas'), icon: ShoppingCartOutlined, color: '#12873a' },
  { key: 'gastos', label: tr('Expenses', 'Gastos'), icon: WalletOutlined, color: '#c2410c' },
  { key: 'produccion', label: tr('Production', 'Producción'), icon: CarOutlined, color: '#6d28d9' },
  { key: 'reclamos', label: tr('Complaints', 'Reclamos'), icon: AlertOutlined, color: '#be185d' },
];
const PERIODS = [
  { key: 'today', label: tr('Today', 'Hoy') }, { key: 'yesterday', label: tr('Yesterday', 'Ayer') },
  { key: 'week', label: tr('7 days', '7 días') }, { key: 'month', label: tr('This month', 'Este mes') },
  { key: 'last', label: tr('Last month', 'Mes pasado') },
];
const view = ref('');
const period = ref('week'); // the 1st of the month 'this month' is empty
const loading = ref(false);
const sharing = ref(false);
const sheet = ref(null);
const prod = ref(null);
const exp = ref(null);
const claims = ref(null);
const out = ref(null);
const sales = ref(null);
const salesDate = ref(dayjs().format('YYYY-MM-DD'));
const openDay = ref('');

const money = v => Math.round(Number(v || 0)).toLocaleString('es-PE');
const num = v => Number(v || 0).toLocaleString('es-PE');
const busNo = s => (s ? String(s).replace(/^Bus\s+/i, '') : '—');
const pct = (a, b) => (Number(b) ? Math.round((Number(a) / Number(b)) * 100) : 0);
const hour = s => (s ? dayjs(s).format('h:mm A') : '');
const DOW = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
const MON = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];
const dayLabel = d => { const x = dayjs(d); return `${DOW[x.day()]} ${x.date()} ${MON[x.month()]}`; };
const change = (a, b) => { const c = Math.round(((Number(a) - Number(b)) / Number(b)) * 100); return `${c >= 0 ? '▲' : '▼'} ${Math.abs(c)} %`; };

function range() {
  const t = dayjs();
  switch (period.value) {
    case 'today': return [t, t];
    case 'yesterday': return [t.subtract(1, 'day'), t.subtract(1, 'day')];
    case 'week': return [t.subtract(6, 'day'), t];
    case 'last': return [t.subtract(1, 'month').startOf('month'), t.subtract(1, 'month').endOf('month')];
    default: return [t.startOf('month'), t];
  }
}
const q = () => { const [a, b] = range(); return { from: a.format('YYYY-MM-DD'), to: b.format('YYYY-MM-DD') }; };
const usesPeriod = computed(() => ['resumen', 'gastos', 'produccion', 'reclamos'].includes(view.value));
const subtitle = computed(() => {
  if (view.value === 'cobertura') return tr('Next 7 days', 'Próximos 7 días');
  if (view.value === 'ventas') return dayLabel(salesDate.value);
  return PERIODS.find(p => p.key === period.value).label;
});
const result = computed(() => Number(prod.value?.totals?.income || 0) - Number(exp.value?.total || 0));
const busesSorted = computed(() => [...(prod.value?.buses || [])].filter(b => b.trips).sort((a, b) => b.net - a.net));
const coverDays = computed(() => (out.value?.daily || []).filter(d => !d.gone || d.date === dayjs().format('YYYY-MM-DD')).slice(0, 7));
const sideSum = side => (sales.value?.[side] || []).reduce((s, b) => ({ pax: s.pax + Number(b.pax || 0), amount: s.amount + Number(b.amount || 0) + Number(b.parcels || 0) + Number(b.excess || 0) }), { pax: 0, amount: 0 });
const salesTotal = computed(() => { const a = sideSum('lima'); const b = sideSum('chiclayo'); return { pax: a.pax + b.pax, amount: a.amount + b.amount }; });

async function safe(fn) { try { return await fn(); } catch (e) { return null; } }
async function load() {
  loading.value = true;
  try {
    const p = q();
    if (view.value === 'resumen') {
      [prod.value, exp.value, claims.value] = await Promise.all([safe(() => http.get('transport/production', p)), safe(() => http.get('transport/expenses', p)), safe(() => http.get('transport/claims', p))]);
    } else if (view.value === 'produccion') prod.value = await safe(() => http.get('transport/production', p));
    else if (view.value === 'gastos') exp.value = await safe(() => http.get('transport/expenses', p));
    else if (view.value === 'reclamos') claims.value = await safe(() => http.get('transport/claims', p));
    else if (view.value === 'cobertura') out.value = await safe(() => http.get('transport/programming/outlook', { days: 7, from: dayjs().format('YYYY-MM-DD') }));
    else if (view.value === 'ventas') await loadSales(salesDate.value, true);
  } finally { loading.value = false; }
}
async function loadSales(date, inner = false) {
  if (!inner) loading.value = true;
  try {
    sales.value = await safe(() => http.get('transport/day-sales', { date }));
    salesDate.value = sales.value?.date || date;
  } finally { if (!inner) loading.value = false; }
}
function open(k) { view.value = k; openDay.value = ''; load(); }
function setPeriod(k) { period.value = k; load(); }
function goFull() { router.push({ path: '/dashboard', query: { full: 1 } }); }

// Share what is on screen as an image (WhatsApp takes it from the phone's share sheet); a computer downloads it.
async function shareImage() {
  if (!sheet.value) return;
  sharing.value = true;
  try {
    const { captureEl } = await import('../../lib/screenPdf');
    const canvas = await captureEl(sheet.value);
    const blob = await new Promise(r => canvas.toBlob(r, 'image/png'));
    const name = `${VIEWS.find(v => v.key === view.value).label} ${subtitle.value}.png`.replace(/[\\/:*?"<>|]/g, '-');
    const file = new File([blob], name, { type: 'image/png' });
    if (navigator.canShare && navigator.canShare({ files: [file] })) {
      await navigator.share({ files: [file], title: name });
    } else {
      const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; a.click();
    }
  } catch (e) {
    if (e?.name !== 'AbortError') message.error(tr('It could not be shared.', 'No se pudo compartir.'));
  } finally { sharing.value = false; }
}
</script>

<style scoped>
.mv { max-width: 560px; margin: 0 auto; padding: 0 2px 24px; font-size: 16px; color: #1f2937; }
.mv-top { display: flex; align-items: center; gap: 10px; padding: 8px 4px 12px; }
.mv-title { flex: 1; display: flex; flex-direction: column; line-height: 1.2; }
.mv-title b { font-size: 22px; color: #0b3d80; }
.mv-title span { font-size: 14px; color: #6b7280; }
.mv-back, .mv-share { width: 44px; height: 44px; border: none; border-radius: 12px; background: #eef3fb; color: #0b3d80; font-size: 20px; display: flex; align-items: center; justify-content: center; cursor: pointer; }
.mv-home { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.mv-btn { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; height: 120px; border: none; border-radius: 18px;
  background: var(--c); color: #fff; font-size: 19px; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12); }
.mv-ic { font-size: 34px; }
.mv-full { grid-column: 1 / -1; text-align: center; margin-top: 8px; font-size: 14px; color: #6b7280; }
.mv-sheet { background: #f5f7fb; border-radius: 14px; padding: 10px; }
.mv-chips { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 8px; }
.mv-chips button { flex: none; border: none; border-radius: 18px; padding: 8px 14px; font-size: 15px; background: #fff; color: #374151; }
.mv-chips button.on { background: #0b3d80; color: #fff; font-weight: 600; }
.mv-day { display: flex; align-items: center; justify-content: space-between; padding-bottom: 8px; font-size: 18px; }
.mv-day button { width: 44px; height: 40px; border: none; border-radius: 10px; background: #fff; font-size: 18px; }
.mv-day button:disabled { opacity: 0.35; }
.mv-big { border-radius: 14px; padding: 14px 16px; margin-bottom: 10px; color: #fff; background: #1d4ed8; display: flex; flex-direction: column; }
.mv-big span { font-size: 14px; opacity: 0.92; }
.mv-big b { font-size: 32px; line-height: 1.15; font-variant-numeric: tabular-nums; }
.mv-big.pos, .mv-big.inc { background: #12873a; color: #fff !important; }
.mv-big.neg { background: #c62828; color: #fff !important; }
.mv-big.cost { background: #c2410c; }
.mv-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 10px; }
.mv-card { background: #fff; border-radius: 12px; padding: 10px 12px; display: flex; flex-direction: column; }
.mv-card span { font-size: 13px; color: #6b7280; }
.mv-card b { font-size: 21px; color: #1d4ed8; font-variant-numeric: tabular-nums; }
.mv-card.inc b { color: #12873a; }
.mv-card.cost b { color: #c2410c; }
.mv-list { background: #fff; border-radius: 12px; padding: 4px 12px; margin-bottom: 10px; }
.mv-head { font-weight: 700; color: #0b3d80; padding: 8px 0 4px; display: flex; justify-content: space-between; align-items: baseline; }
.mv-head small { font-weight: 400; color: #6b7280; font-size: 13px; }
.mv-row { position: relative; display: grid; grid-template-columns: 1fr auto auto; gap: 10px; align-items: baseline; padding: 10px 0; border-bottom: 1px solid #eef1f5; font-variant-numeric: tabular-nums; }
.mv-row:last-child { border-bottom: none; }
.mv-row b { font-size: 17px; }
.mv-row small { font-size: 13px; color: #6b7280; min-width: 64px; text-align: right; }
.mv-row.tap { cursor: pointer; }
.mv-row.bar i { position: absolute; left: 0; bottom: 3px; height: 4px; border-radius: 2px; background: #fdba74; }
.mv-sub { background: #f8fafc; border-radius: 8px; padding: 2px 8px; margin-bottom: 6px; }
.mv-subrow { display: grid; grid-template-columns: 1fr auto auto; gap: 8px; font-size: 14px; padding: 6px 0; font-variant-numeric: tabular-nums; }
.mv-subrow small { min-width: 56px; text-align: right; }
.pos { color: #12873a !important; }
.neg { color: #c62828 !important; }
.mut { color: #6b7280; font-size: 12px; font-weight: 400; }
.mv-empty { color: #9ca3af; padding: 10px 0; font-size: 14px; }
.mv-note { font-size: 13px; color: #6b7280; margin: 4px 2px 0; }
.mv-warn { font-size: 13px; color: #fff; background: #c62828; border-radius: 8px; padding: 6px 10px; margin: 4px 0 0; }
</style>
