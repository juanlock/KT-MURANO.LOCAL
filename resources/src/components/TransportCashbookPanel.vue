<template>
  <!-- "Caja y clientes" (2026-11-24): AuraSoft's Liquidación Detallada as a board (App\Services\TransportAuraBoards::cashbook):
       cancelled documents, cash expenses, how the customers paid and the customers who buy most. By sale date. -->
  <div>
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <!-- The cards as their arithmetic (user, 2026-12-03: "los números no cuadran... un cuadro con ese valor arriba y dentro
             3 subcuadros"): Ventas = Efectivo + Tarjetas/Yape + En línea; Efectivo − Egresos = queda en caja; anulados and
             companies apart, each with its % and a one-line explanation. -->
        <div v-if="data.totals?.docs" class="cx">
          <div v-if="partial" class="cx-warn"><InfoCircleOutlined /> {{ partial }}</div>
          <div class="cx-row">
            <div class="cx-box cx-sales t-blue">
              <div class="cx-h">{{ tr('Sales', 'Ventas') }} <b>{{ money(t.sales) }}</b>
                <a-tooltip :title="tr('Tickets + parcels + excess + collected at destination. The three boxes add up to it; each says what % of Sales it is.', 'Pasajes + encomiendas + exceso + cobros en destino. Los tres cuadros suman las Ventas; cada uno dice qué % de las Ventas es.')"><InfoCircleOutlined class="cb-i" /></a-tooltip></div>
              <div class="cx-subs">
                <div v-for="(p, i) in payParts" :key="p.key" class="cx-sub" :style="{ background: p.bg, color: p.color }">
                  <span v-if="i" class="cx-op">+</span>
                  <div class="cx-sl">{{ p.label }} <a-tooltip :title="p.help"><InfoCircleOutlined class="cb-i" /></a-tooltip></div>
                  <div class="cx-pct">{{ p.pct }} %</div>
                  <div class="cx-sv">{{ money(p.amount) }}</div>
                </div>
              </div>
            </div>
            <div class="cx-box t-green">
              <div class="cx-h">{{ tr('Cash left in the tills', 'Efectivo que queda en caja') }}
                <a-tooltip :title="tr('The cash received minus what was paid out of the tills (expenses of the agencies and the head office). This is what should have been deposited.', 'El efectivo recibido menos lo que se pagó desde las cajas (egresos de las agencias y de la central). Es lo que debería haberse depositado.')"><InfoCircleOutlined class="cb-i" /></a-tooltip></div>
              <div class="cx-eq">
                <div><span class="cx-l">{{ tr('Cash', 'Efectivo') }}</span><span class="cx-n">{{ money(t.cash) }}</span></div>
                <div><span class="cx-l">− {{ tr('Cash expenses', 'Egresos de caja') }} <span class="cb-mut">({{ t.expense_n || 0 }})</span></span><span class="cx-n neg">{{ money(t.expenses) }}</span></div>
                <div class="cx-tot"><span class="cx-l">= {{ tr('Left in the tills', 'Queda en caja') }}</span><span class="cx-n">{{ money((t.cash || 0) - (t.expenses || 0)) }}</span></div>
              </div>
            </div>
            <div class="cx-col">
              <div class="cx-box cx-small t-red">
                <div class="cx-h">{{ tr('Cancelled', 'Anulados') }}
                  <a-tooltip :title="tr('Documents cancelled in the period. They are NOT in Sales. Who cancelled them is in the list below.', 'Documentos anulados en el período. NO están en Ventas. Quién los anuló está en la lista de abajo.')"><InfoCircleOutlined class="cb-i" /></a-tooltip></div>
                <div class="cx-v">{{ t.cancelled || 0 }} <span class="cb-mut">docs</span> · {{ money(t.cancelled_amount) }}</div>
                <div class="cx-p">{{ t.cancelled_pct || 0 }} % {{ tr('of the', 'de los') }} {{ (t.docs || 0).toLocaleString('es-PE') }} {{ tr('documents', 'documentos') }}</div>
              </div>
              <div class="cx-box cx-small t-purple">
                <div class="cx-h">{{ tr('Companies (RUC)', 'Empresas (RUC)') }}
                  <a-tooltip :title="tr('Part of Sales bought by customers with a RUC (11 digits). The rest are people with a DNI or no document.', 'Parte de las Ventas que compraron clientes con RUC (11 dígitos). El resto son personas con DNI o sin documento.')"><InfoCircleOutlined class="cb-i" /></a-tooltip></div>
                <div class="cx-v">{{ money(t.ruc_amount) }} <span class="cx-p">· {{ pctOf(t.ruc_amount, t.sales) }} % {{ tr('of sales', 'de las ventas') }}</span></div>
                <div class="cx-p">{{ (t.ruc || 0).toLocaleString('es-PE') }} {{ tr('companies', 'empresas') }} · {{ (t.dni || 0).toLocaleString('es-PE') }} {{ tr('people (DNI)', 'personas (DNI)') }}</div>
              </div>
            </div>
          </div>
        </div>
        <a-empty v-if="!data.totals?.docs" :description="emptyText" />
        <div v-else class="cb-grid">
          <!-- How the customers paid -->
          <div class="cb-box t-blue">
            <div class="cb-h">{{ tr('How it was paid', 'Cómo se pagó') }}</div>
            <!-- A donut with the total in the middle and its legend beside it (user, 2026-12-03: bars are out of fashion; soft colours) -->
            <div class="dn">
              <svg viewBox="0 0 120 120" class="dn-svg">
                <circle cx="60" cy="60" r="46" fill="none" stroke="rgba(128,128,128,.1)" stroke-width="18" />
                <circle v-for="s in donut" :key="s.key" cx="60" cy="60" r="46" fill="none" :stroke="s.color" stroke-width="18"
                  :stroke-dasharray="`${s.len} ${DONUT_C - s.len}`" :stroke-dashoffset="-s.off" transform="rotate(-90 60 60)"
                  class="dn-seg" :class="{ dim: hov && hov !== s.key }" @mouseenter="hov = s.key" @mouseleave="hov = null" />
                <text x="60" y="56" text-anchor="middle" class="dn-c1">{{ hovItem ? hovItem.label : tr('Total', 'Total') }}</text>
                <text x="60" y="72" text-anchor="middle" class="dn-c2">{{ hovItem ? hovItem.pct + ' %' : plain(methodsTotal) }}</text>
              </svg>
              <div class="dn-leg">
                <div v-for="m in methods" :key="m.key" class="dn-row" :class="{ dim: hov && hov !== m.key }" @mouseenter="hov = m.key" @mouseleave="hov = null">
                  <span class="dn-dot" :style="{ background: m.color }" /><span class="dn-l">{{ m.label }}</span>
                  <span class="cb-v">{{ plain(m.amount) }}</span><span class="dn-p">{{ m.pct }} %</span>
                </div>
              </div>
            </div>
          </div>
          <!-- Cancellations -->
          <div class="cb-box t-red">
            <div class="cb-h">{{ tr('Cancelled documents by cashier', 'Documentos anulados por cajero') }}
              <a-tooltip :title="tr('A cancellation is normal now and then; many at one cashier is worth a look.', 'Anular de vez en cuando es normal; muchas en un mismo cajero merecen una revisión.')"><InfoCircleOutlined class="cb-i" /></a-tooltip>
            </div>
            <div v-if="!data.cancelled_by?.length" class="cb-mut">{{ tr('None in this period.', 'Ninguno en este período.') }}</div>
            <table v-else class="cb-t">
              <tbody>
                <tr v-for="(c, i) in data.cancelled_by" :key="i">
                  <td class="cb-name">{{ c.cashier }}<span class="cb-mut"> · {{ c.point }}</span></td>
                  <td class="cb-num"><span class="cb-mini" :style="{ width: (c.n / maxCancel) * 60 + 'px' }" />{{ c.n }}</td>
                  <td class="cb-num">{{ plain(c.amount) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <!-- Cash expenses -->
          <div class="cb-box t-amber">
            <div class="cb-h">{{ tr('Cash expenses by point of sale', 'Egresos de caja por punto de venta') }}</div>
            <table class="cb-t">
              <thead><tr><th>{{ tr('Point', 'Punto') }}</th><th>{{ tr('Count', 'Cant.') }}</th><th>S/</th><th>{{ tr('Biggest', 'Mayor') }}</th></tr></thead>
              <tbody>
                <tr v-for="(e, i) in data.expenses_by" :key="i">
                  <td class="cb-name">{{ e.point }}<span class="cb-mut"> · {{ e.branch }}</span></td>
                  <td class="cb-num">{{ e.n }}</td>
                  <td class="cb-num"><b>{{ plain(e.amount) }}</b></td>
                  <td class="cb-num">{{ plain(e.biggest) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <!-- Customers -->
          <div class="cb-box t-teal">
            <div class="cb-h">{{ tr('Customers who buy most', 'Clientes que más compran') }}
              <span class="cb-mut">· {{ data.totals.ruc }} {{ tr('companies (RUC)', 'empresas (RUC)') }}, {{ data.totals.dni }} {{ tr('people (DNI)', 'personas (DNI)') }}</span>
            </div>
            <table class="cb-t">
              <tbody>
                <tr v-for="c in data.clients" :key="c.doc">
                  <td class="cb-name"><span class="cb-tag" :class="c.company ? 'ruc' : 'dni'">{{ c.company ? 'RUC' : 'DNI' }}</span> {{ c.name || c.doc }}</td>
                  <td class="cb-num cb-mut">{{ c.n }} {{ tr('docs', 'docs') }}<template v-if="c.parcels"> · {{ c.parcels }} {{ tr('parc.', 'enc.') }}</template></td>
                  <td class="cb-num"><b>{{ plain(c.amount) }}</b></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </a-spin>
    </a-card>
    <a-empty v-else-if="!loading" :description="tr('Pick a company with Transport in the top bar to see this.', 'Elige una compañía con Transporte en la barra superior para ver esto.')" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import { InfoCircleOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { useTransportCharts } from '../lib/transportCharts';
import { useFormat } from '../composables/useFormat';

const props = defineProps({ range: { type: Array, default: null } });
const { money, tr } = useTransportCharts();
const { date } = useFormat();
const loading = ref(false);
const data = ref({ enabled: false });
const period = () => {
  const today = dayjs().format('YYYY-MM-DD');
  return { from: props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD'), to: props.range?.[1] && props.range[1] < today ? props.range[1] : today };
};
async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/cashbook', period()); } catch (e) { data.value = { enabled: false }; } finally { loading.value = false; }
}
onMounted(load);
watch(() => props.range, load, { deep: true });

const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
const emptyText = computed(() => (data.value.available?.from
  ? tr('No documents in this period.', 'Sin documentos en este período.')
  : tr('Upload AuraSoft\'s "Liquidación Detallada" to see this board.', 'Suba la «Liquidación Detallada» de AuraSoft para ver este tablero.')));
const maxCancel = computed(() => Math.max(1, ...(data.value.cancelled_by || []).map(c => c.n)));

const t = computed(() => data.value.totals || {});
const pctOf = (a, b) => (b ? Math.round((Number(a || 0) / Number(b)) * 1000) / 10 : 0);
// Sales = cash + cards / Yape + online (cash is what is left: AuraSoft has no "cash" line).
const payParts = computed(() => [
  // The three parts in the board's Fluent tones (green / teal / purple) inside the blue Sales box (user, 2026-12-03).
  { key: 'cash', label: tr('Cash', 'Efectivo'), amount: t.value.cash, color: '#389e0d', bg: '#f6ffed',
    help: tr('What is left of Sales after cards / Yape and online: AuraSoft has no cash line of its own.', 'Lo que queda de las Ventas después de tarjetas / Yape y en línea: AuraSoft no tiene una línea propia de efectivo.') },
  { key: 'cards', label: tr('Cards / Yape', 'Tarjetas / Yape'), amount: t.value.cards, color: '#08979c', bg: '#e6fffb',
    help: tr('Paid at the counter with a card or Yape (tickets, parcels and excess). Detail by card in "How it was paid".', 'Cobrado en ventanilla con tarjeta o Yape (pasajes, encomiendas y exceso). El detalle por tarjeta está en «Cómo se pagó».') },
  { key: 'online', label: tr('Online', 'En línea'), amount: t.value.online, color: '#531dab', bg: '#f9f0ff',
    help: tr('Sold outside the counter: the website, RedBus and delivery.', 'Vendido fuera de la ventanilla: la web, RedBus y delivery.') },
].map(p => ({ ...p, pct: pctOf(p.amount, t.value.sales) })));
// The Liquidación Detallada loaded does not cover the whole period: say up to when it goes.
const partial = computed(() => {
  const a = data.value.available?.to, to = data.value.to;
  return a && to && a < to ? tr(`AuraSoft's Liquidación Detallada is loaded up to ${date(a)}: what came after is not in these figures yet.`,
    `La Liquidación Detallada de AuraSoft está cargada hasta el ${date(a)}: lo posterior todavía no está en estas cifras.`) : '';
});
// Soft (low-intensity) tones, the same family as the section colours (user, 2026-12-03: "atenúa un poco los colores").
const COLORS = { cash: '#7aa35a', VISA: '#5aa9ab', 'BCP YAPE': '#a68fcb', MAESTRO: '#c9a75a', MASTERCARD: '#d98a8c', CARD_PARCELS: '#8fb3c9', CARDS: '#5aa9ab',
  WEB: '#6fa6d9', REDBUS: '#d9a066', DELIVERY: '#a3abb8' };
const methodsTotal = computed(() => (data.value.methods || []).reduce((s, m) => s + Number(m.amount || 0), 0));
const methods = computed(() => {
  const list = data.value.methods || [];
  const total = methodsTotal.value || 1;
  const names = { cash: tr('Cash', 'Efectivo'), 'BCP YAPE': 'Yape', CARD_PARCELS: tr('Card (parcels)', 'Tarjeta (encom.)'), CARDS: tr('Cards (Jelaf)', 'Tarjetas (Jelaf)'), REDBUS: 'RedBus', WEB: 'Web' };
  return list.map(m => ({ ...m, label: names[m.key] || m.key.charAt(0) + m.key.slice(1).toLowerCase(),
    pct: Math.round((m.amount / total) * 1000) / 10, color: COLORS[m.key] || '#b4bcc8' }));
});
const DONUT_C = 2 * Math.PI * 46;
const donut = computed(() => {
  let off = 0;
  return methods.value.map(m => { const len = (m.pct / 100) * DONUT_C; const s = { key: m.key, color: m.color, len: Math.max(0, len - 1), off }; off += len; return s; });
});
const hov = ref(null);
const hovItem = computed(() => methods.value.find(m => m.key === hov.value));
</script>

<style scoped>
.cx { margin-bottom: 6px; }
.cx-warn { font-size: 12px; padding: 4px 10px; border-radius: 4px; background: rgba(217, 119, 6, 0.1); color: #b45309; margin-bottom: 6px; }
.cx-row { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(0, 1.1fr) minmax(0, 1fr); gap: 8px; }
.cx-col { display: grid; gap: 8px; }
.cx-box { border: 1px solid rgba(128, 128, 128, 0.18); border-radius: 6px; padding: 6px 10px; min-width: 0; }
.cx-sales { border-color: rgba(58, 79, 196, 0.35); background: rgba(58, 79, 196, 0.04); }
.cx-h { font-size: 12.5px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cx-h b { font-size: 18px; margin-left: 6px; }
/* The Sales total is the board's headline figure (user, 2026-12-03: "ponlo más grande"). */
.cx-box.cx-sales .cx-h { font-size: 18px; padding-top: 8px; padding-bottom: 8px; }
.cx-sales .cx-h b { font-size: 30px; margin-left: 10px; vertical-align: -3px; }
/* The three parts stretch to fill the Sales box: no blank space under them (user, 2026-12-03). */
.cx-box.cx-sales { display: flex; flex-direction: column; padding-bottom: 10px; }
.cx-sales .cx-subs { flex: 1; }
.cx-sales .cx-sub { display: flex; flex-direction: column; justify-content: center; }
.cx-d { font-weight: 400; font-size: 11px; opacity: 0.6; margin-left: 8px; }
/* Every card's content centred (user, 2026-12-03); the subtraction keeps its label / amount columns in a centred block. */
.cx-box { text-align: center; }
.cx-eq { max-width: 300px; margin: 0 auto; text-align: left; }
.cx-subs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.cx-sub { position: relative; border-radius: 6px; padding: 6px 8px; }
.cx-op { position: absolute; left: -12px; top: 26px; font-weight: 700; font-size: 15px; opacity: 0.55; color: #333; }
/* No small text in a card (user, 2026-12-03): 13px is the least; the % is the big figure of each part. */
.cx-sl { font-size: 14px; font-weight: 600; white-space: nowrap; }
.cx-pct { font-size: 26px; font-weight: 700; line-height: 1.15; font-variant-numeric: tabular-nums; }
.cx-sv { font-size: 15px; font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
.cx-l { font-size: 13px; opacity: 0.8; white-space: nowrap; }
.cx-v { font-size: 17px; font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
.cx-p { font-size: 13px; opacity: 0.75; white-space: nowrap; }
.cx-box .cb-mut { font-size: 13px; }
.cx-small .cx-v { font-size: 16px; }
.cx-eq > div { display: flex; justify-content: space-between; gap: 8px; padding: 3px 0; font-size: 13.5px; }
/* "Cómo se pagó": donut + legend */
.dn { display: flex; align-items: center; gap: 14px; }
.dn-svg { width: 150px; height: 150px; flex: none; }
.dn-seg { transition: opacity 0.15s; cursor: default; }
.dn-seg.dim, .dn-row.dim { opacity: 0.35; }
.dn-c1 { font-size: 9px; fill: #666; }
.dn-c2 { font-size: 12px; font-weight: 700; fill: #333; }
.dn-leg { flex: 1; min-width: 0; }
.dn-row { display: grid; grid-template-columns: 12px minmax(0, 1fr) 84px 48px; align-items: center; gap: 6px; font-size: 12.5px; padding: 2px 0; transition: opacity 0.15s; }
.dn-dot { width: 10px; height: 10px; border-radius: 50%; }
.dn-l { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.dn-p { text-align: right; opacity: 0.7; font-variant-numeric: tabular-nums; }
.cx-n { font-variant-numeric: tabular-nums; font-weight: 600; white-space: nowrap; }
.cx-n.neg { color: #c62828; }
.cx-tot { border-top: 1px solid rgba(128, 128, 128, 0.35); margin-top: 2px; } /* the "=" rule of a subtraction, not a card border */
.cx-tot .cx-n { font-size: 16px; color: #15803d; }
@media (max-width: 1100px) { .cx-row { grid-template-columns: 1fr; } }
/* The board standard is the "Ventas" tab's (user, 2026-12-03: "son casi transparentes, ese es el estándar"): the title band in an
   almost transparent tint with the text in that hue's dark tone, the body white, a thin grey border all round (never a coloured
   line on one side). --bg = tint, --hb = text. */
.t-blue { --bg: #e6f4ff; --hb: #0958d9; }
.t-green { --bg: #f6ffed; --hb: #389e0d; }
.t-red { --bg: #fff1f0; --hb: #cf1322; }
.t-purple { --bg: #f9f0ff; --hb: #531dab; }
.t-amber { --bg: #fffbe6; --hb: #ad6800; }
.t-teal { --bg: #e6fffb; --hb: #08979c; }
.cx-box[class*="t-"], .cb-box[class*="t-"] { background: var(--ant-color-bg-container, #fff); border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; box-shadow: none; }
.cx-box[class*="t-"] .cx-h, .cb-box[class*="t-"] .cb-h { background: var(--bg); color: var(--hb); margin: -6px -10px 6px; padding: 5px 10px; border-radius: 8px 8px 0 0; }
.cb-box[class*="t-"] .cb-h { margin: -6px -8px 6px; padding: 5px 8px; }
.cx-box[class*="t-"] .cx-h .cb-mut, .cb-box[class*="t-"] .cb-h .cb-mut, .cx-box[class*="t-"] .cx-h .cb-i, .cb-box[class*="t-"] .cb-h .cb-i { color: var(--hb); opacity: 0.75; }
/* The three parts of Sales: the same almost-transparent tint, the text in the part's colour. */
.cx-sub { border: none !important; }
.cx-sub .cb-i { opacity: 0.7; }
.cb-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: 6px; }
.cb-box { border: 1px solid rgba(128, 128, 128, 0.14); border-radius: 4px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.07); padding: 6px 8px; min-width: 0; max-height: calc(50vh - 120px); min-height: 180px; overflow: auto; }
.cb-h { font-weight: 600; font-size: 12.5px; margin-bottom: 4px; position: sticky; top: 0; background: var(--ant-color-bg-container, transparent); }
.cb-i { opacity: 0.55; margin-left: 4px; cursor: help; }
.cb-bar { display: grid; grid-template-columns: 90px 1fr 84px 44px; align-items: center; gap: 6px; font-size: 12px; margin: 3px 0; }
.cb-track { height: 12px; background: rgba(128, 128, 128, 0.12); border-radius: 3px; overflow: hidden; }
.cb-fill { display: block; height: 100%; border-radius: 0 3px 3px 0; }
.cb-v, .cb-p, .cb-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.cb-p { opacity: 0.6; font-size: 11px; }
.cb-t { width: 100%; border-collapse: collapse; font-size: 12px; }
.cb-t th { font-weight: 500; opacity: 0.6; font-size: 11px; text-align: right; padding: 1px 4px; }
.cb-t th:first-child { text-align: left; }
.cb-t td { padding: 2px 4px; border-top: 1px solid rgba(128, 128, 128, 0.12); }
.cb-name { max-width: 0; width: 60%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cb-mut { opacity: 0.55; font-size: 11px; font-weight: 400; }
.cb-mini { display: inline-block; height: 8px; background: #f0a8a8; border-radius: 4px; margin-right: 6px; vertical-align: middle; }
.cb-tag { font-size: 10px; padding: 0 4px; border-radius: 3px; }
.cb-tag.ruc { background: rgba(58, 79, 196, 0.14); color: #3A4FC4; }
.cb-tag.dni { background: rgba(128, 128, 128, 0.16); }
.cb-note { font-size: 11.5px; opacity: 0.65; margin-top: 6px; }
@media (max-width: 900px) { .cb-grid { grid-template-columns: 1fr; } .cb-box { max-height: none; } }
</style>
