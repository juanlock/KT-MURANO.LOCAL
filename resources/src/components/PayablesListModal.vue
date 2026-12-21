<template>
  <!-- The supplier invoices behind a card or a bar (2026-12-02), shared by the "Facturación" board and the Factura screen.
       Wide modal, never a horizontal bar, every row one line (user's rules): the long concept is cut with "…". Each row says whether it was paid and when. -->
  <a-modal v-model:open="open" :title="title" :footer="null" width="min(1400px, 96vw)" class="plm">
    <a-spin :spinning="loading">
      <div class="ltop">
        <span>{{ rows.length }}{{ total > rows.length ? ` ${L('of', 'de')} ${total}` : '' }} {{ L('invoices', 'facturas') }}</span>
        <span :title="anyAssumed ? L('Includes dollars converted at an assumed ' + assumedRate + ' (no rate of their own).', 'Incluye dólares convertidos a ' + assumedRate + ' supuesto (sin tipo de cambio propio).') : ''">{{ anyAssumed ? '≈ ' : '' }}S/ {{ m0(sumSoles(r => r.GrandTotal)) }}</span>
        <span class="ok">{{ L('paid', 'pagado') }} S/ {{ m0(sumSoles(r => r.paid_amount)) }}</span>
        <span v-if="rows.some(r => r.left > 0)" class="bad">{{ L('left to pay', 'por pagar') }} S/ {{ m0(sumSoles(r => r.left)) }}</span>
        <a-tooltip :title="L('Status: green = paid (with the date of its last payment), amber = partly paid, blue = to pay, red = overdue. Amounts in each invoice\'s currency; the totals in soles (dollars at the invoice\'s rate). Click a row to open the invoice.', 'Estado: verde = pagada (con la fecha de su último pago), ámbar = pago parcial, azul = por pagar, rojo = vencida. Montos en la moneda de cada factura; los totales en soles (dólares al tipo de cambio de la factura). Clic en una fila para abrir la factura.')">
          <QuestionCircleOutlined class="help" />
        </a-tooltip>
        <a class="go" @click="goList">{{ L('Open in Factura', 'Abrir en Factura') }} ›</a>
      </div>
      <div class="lscroll">
        <table class="t">
          <thead><tr>
            <th>{{ L('Date', 'Fecha') }}</th><th>{{ L('Supplier', 'Proveedor') }}</th><th>{{ L('Concept', 'Concepto') }}</th><th>Bus</th><th>{{ L('Kind', 'Rubro') }}</th>
            <th class="r">{{ L('Amount', 'Monto') }}</th><th class="r">{{ L('Paid', 'Pagado') }}</th><th>{{ L('Paid on', 'Fecha pago') }}</th><th class="r">{{ L('Left', 'Saldo') }}</th><th>{{ L('Due', 'Vence') }}</th><th>{{ L('Status', 'Estado') }}</th>
          </tr></thead>
          <tbody>
            <tr v-for="r in rows" :key="r.id" class="row" :class="split ? (r.left > 0 ? 'tint-open' : 'tint-paid') : ''" @click="pick(r)">
              <td class="nw">{{ date(r.date) }}</td><td class="b nw" :title="r.provider">{{ r.provider }}</td><td class="cc" :title="r.concept">{{ r.concept }}</td><td class="bs nw">{{ r.buses || '' }}</td>
              <td class="nw mut">{{ KINDS[r.expense_kind] || r.expense_kind }}</td>
              <td class="r nw">{{ r.currency === 'USD' ? 'US$' : 'S/' }} {{ m2(r.GrandTotal) }}<a-tooltip v-if="r.currency === 'USD' && (r.exchange_rate_assumed || !Number(r.exchange_rate))" :title="L('No exchange rate of its own: converted to soles at an assumed ' + assumedRate + '.', 'Sin tipo de cambio propio: se convierte a soles a ' + assumedRate + ' supuesto.')"><span class="fx-a"> T.C.?</span></a-tooltip></td>
              <td class="r nw" :class="{ ok: Number(r.paid_amount) > 0 }">{{ Number(r.paid_amount) > 0 ? m2(r.paid_amount) : '—' }}</td>
              <td class="nw">{{ r.paid_on ? date(r.paid_on) : '—' }}</td>
              <td class="r nw" :class="{ bad: r.left > 0 && r.overdue }">{{ r.left > 0 ? m2(r.left) : '—' }}</td>
              <td class="nw" :class="{ bad: r.overdue }">{{ r.due_date ? date(r.due_date) : '—' }}</td>
              <td class="nw"><span class="dot" :class="'s-' + stateOf(r)" />{{ stateName(r) }}</td>
            </tr>
            <tr v-if="!loading && !rows.length"><td colspan="11" class="mut">{{ L('No invoices.', 'Sin facturas.') }}</td></tr>
          </tbody>
        </table>
      </div>
    </a-spin>
  </a-modal>
</template>

<script setup>
import { ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import { QuestionCircleOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';

const emit = defineEmits(['open-invoice']);
const props = defineProps({ inPage: { type: Boolean, default: false } });
const router = useRouter();
const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
const { date } = useFormat();
const m0 = v => Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 0 });
const m2 = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const KINDS = { mantenimiento: 'Mantenimiento', reparacion: 'Reparación', repuestos: 'Repuestos', llantas: 'Llantas', seguros: 'Seguros', combustible: 'Combustible',
  local: 'Locales', servicios: 'Servicios', comisiones: 'Comisiones', publicidad: 'Publicidad', legal: 'Legal', otros: 'Otros' };
const stateOf = r => (r.payment_statut === 'paid' ? 'paid' : r.overdue ? 'late' : r.payment_statut === 'partial' ? 'part' : 'open');
const stateName = r => ({ paid: L('Paid', 'Pagada'), late: L('Overdue', 'Vencida'), part: L('Partial', 'Parcial'), open: L('To pay', 'Por pagar') })[stateOf(r)];
// A dollar invoice without its own rate: an ASSUMED rate, marked (T.C.? and ≈) -- 2026-12-21.
const assumedRate = 3.75;
const soles = (v, r) => Number(v || 0) * (r.currency === 'USD' ? (Number(r.exchange_rate) || assumedRate) : 1);
const anyAssumed = computed(() => rows.value.some(r => r.currency === 'USD' && (r.exchange_rate_assumed || !Number(r.exchange_rate))));

const open = ref(false);
const title = ref('');
const rows = ref([]);
const total = ref(0);
const loading = ref(false);
const split = ref(false);
let lastParams = {};
const sumSoles = f => rows.value.reduce((n, r) => n + soles(f(r), r), 0);

/** Open with the list's filters (status, currency, kind, provider, vehicle, from/to, due_from/due_to...) or with rows already at hand. */
async function show(t, params, given = null) {
  title.value = t;
  open.value = true;
  // _split (the board's "Pagado y por pagar", 2026-12-03): every invoice of the bar, the paid rows in green, the rest in red
  const { _split, ...rest } = params || {};
  split.value = !!_split;
  lastParams = rest;
  if (given) { rows.value = given; total.value = given.length; return; }
  rows.value = [];
  loading.value = true;
  try {
    const r = await http.get('transport/payables', { page: 1, limit: 200, SortField: 'date', SortType: 'desc', status: 'all', ...lastParams });
    rows.value = r.rows || [];
    total.value = r.totalRows || rows.value.length;
  } catch (e) { rows.value = []; } finally { loading.value = false; }
}
function pick(r) {
  open.value = false;
  if (props.inPage) emit('open-invoice', r.id);
  else router.push({ path: '/transport/payables', query: { open: r.id } });
}
function goList() {
  open.value = false;
  const q = Object.fromEntries(Object.entries(lastParams).filter(([, v]) => v !== undefined && v !== null && v !== ''));
  if (props.inPage) emit('open-invoice', null, q);
  else router.push({ path: '/transport/payables', query: q });
}
defineExpose({ show });
</script>

<style scoped>
.fx-a { color: #b45309; font-size: 10px; font-weight: 600; cursor: help; }
.ltop { display: flex; gap: 16px; align-items: center; margin-bottom: 8px; font-size: 13px; font-weight: 600; flex-wrap: wrap; }
.ltop .go { margin-left: auto; font-weight: 400; }
.help { opacity: 0.6; cursor: help; }
.lscroll { max-height: 64vh; overflow-y: auto; overflow-x: hidden; }
.t { width: 100%; border-collapse: collapse; font-size: 12px; }
.t th { text-align: left; font-size: 11.5px; opacity: 0.8; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); white-space: nowrap; }
.t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); vertical-align: top; }
.t tbody tr:nth-child(even) { background: rgba(128, 128, 128, 0.04); }
.row { cursor: pointer; }
.row:hover td { background: rgba(37, 99, 235, 0.07); }
.t tbody tr.tint-paid td { background: rgba(18, 135, 58, 0.09); }
.t tbody tr.tint-open td { background: rgba(198, 40, 40, 0.09); }
.r { text-align: right; font-variant-numeric: tabular-nums; }
.nw { white-space: nowrap; }
.b { font-weight: 600; }
/* Every row ONE line (user's rule; 2026-12-03 "proveedor y concepto en 2 líneas"): the concept takes the room left and is cut
   with "…" (the whole text on hover); the supplier keeps its full name. */
.cc { width: 100%; max-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bs { min-width: 40px; font-size: 11.5px; }
.mut { opacity: 0.65; }
.ok { color: #12873a; }
.bad { color: #c62828; font-weight: 700; }
.dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; }
.s-paid { background: #12873a; } .s-late { background: #c62828; } .s-part { background: #d97706; } .s-open { background: #2563eb; }
</style>
