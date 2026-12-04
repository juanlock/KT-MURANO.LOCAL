<template>
  <!-- Contáctenos board (user, 2026-12-04): the website's contact messages -- what people ask most (the topic they picked
       and what their message really asks for), who is still waiting, and the automatic reply of each topic. Everything
       is live: a card, a slice or a point opens the messages behind it; "Abrir" opens the message (attend, reply, PDF). -->
  <div ref="root">
    <a-card v-if="data.enabled" class="ct" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <a-empty v-if="!data.has_form" :description="tr('This company has no contact form in Forms.', 'Esta compañía no tiene un formulario de contacto en Formularios.')" />
        <template v-else>
          <Teleport to="#bt-tools-slot" defer :disabled="!inBoard">
            <a-button size="small" class="no-print" @click="openReplies()"><ThunderboltOutlined /> {{ tr('Automatic replies', 'Respuestas automáticas') }}</a-button>
            <a-button size="small" class="no-print" @click="goList"><UnorderedListOutlined /> {{ tr('Messages list', 'Lista de mensajes') }}</a-button>
          </Teleport>
          <a-empty v-if="!data.total" :description="tr('No messages on these dates. Pick a longer period above.', 'No hay mensajes en estas fechas. Elige un período mayor en el filtro de arriba.')" />
          <template v-else>
            <TransportStrip :items="tiles" colored />
            <div class="ct-grid" :style="{ height: chartsH + 'px' }">
              <div class="ct-sec t-blue">
                <div class="ct-h">{{ tr('Messages over time', 'Mensajes en el tiempo') }}
                  <a-tooltip :title="tr('Messages and how many of them are attended. Click a point for its messages.', 'Mensajes y cuántos de ellos están atendidos. Clic en un punto para ver sus mensajes.')"><InfoCircleOutlined class="ct-i" /></a-tooltip></div>
                <apexchart type="area" :height="chartsH - 40" :options="trendOptions" :series="trendSeries" />
              </div>
              <div class="ct-sec t-purple">
                <div class="ct-h">{{ tr('Why they write (topic)', 'Por qué escriben (motivo)') }}
                  <a-tooltip :title="tr('The topic the person picked in the form. Click a slice for its messages.', 'El motivo que eligió la persona en el formulario. Clic en una parte para ver sus mensajes.')"><InfoCircleOutlined class="ct-i" /></a-tooltip></div>
                <apexchart type="donut" :height="chartsH - 40" :options="pieOptions(topicItems, tr('Topic', 'Motivo'))" :series="topicItems.map(i => i.n)" />
              </div>
              <div class="ct-sec t-teal">
                <div class="ct-h">{{ tr('What they ask for', 'Qué piden en el mensaje') }}
                  <a-tooltip :title="tr('Read from the words of each message (a failed payment or a ticket that did not arrive weighs more than the topic picked). Click a slice for its messages.', 'Leído de las palabras de cada mensaje (un pago que falló o un boleto que no llegó pesa más que el motivo elegido). Clic en una parte para ver sus mensajes.')"><InfoCircleOutlined class="ct-i" /></a-tooltip></div>
                <apexchart type="donut" :height="chartsH - 40" :options="pieOptions(askItems, tr('Request', 'Pedido'))" :series="askItems.map(i => i.n)" />
              </div>
            </div>
            <div class="ct-low" :style="lowH ? { height: lowH + 'px' } : null">
              <!-- The messages, waiting first (one line each, the rows that fit; the rest with "Ver todos"). -->
              <div class="ct-sec t-amber">
                <div class="ct-h">{{ tr('Messages', 'Mensajes') }} · {{ data.list.length }}
                  <span class="ct-mut">{{ tr('not attended first; click a row to open it', 'sin atender primero; clic en una fila para abrirlo') }}</span>
                  <a v-if="data.list.length > shownList.length" class="ct-all" @click="showList(tr('All the messages', 'Todos los mensajes'), () => true, true)">{{ tr('See all', 'Ver todos') }} ({{ data.list.length }}) ›</a></div>
                <table class="cl-t">
                  <thead><tr><th>{{ tr('Date', 'Fecha') }}</th><th>{{ tr('Name', 'Nombre') }}</th><th>{{ tr('Topic', 'Motivo') }}</th><th>{{ tr('Asks for', 'Pide') }}</th>
                    <th>{{ tr('Status', 'Estado') }}</th><th>{{ tr('Message', 'Mensaje') }}</th><th /></tr></thead>
                  <tbody>
                    <tr v-for="r in shownList" :key="r.id" :class="{ unread: !r.read }" @click="openRow(r, data.list)">
                      <td class="nw">{{ dayjs(r.at).format('DD-MM-YY HH:mm') }}</td>
                      <td class="nw el" :title="r.name">{{ r.name || '—' }}</td>
                      <td class="nw el" :title="r.topic">{{ r.topic || '—' }}</td>
                      <td class="nw">{{ askName(r.ask) }}</td>
                      <td class="nw"><a-tag :color="r.attended ? 'green' : 'orange'">{{ r.attended ? tr('Attended', 'Atendido') : tr('Waiting', 'Sin atender') }}</a-tag><a-tag v-if="r.auto" color="blue">{{ tr('Auto', 'Auto') }}</a-tag></td>
                      <td class="cc" :title="r.text">{{ r.text }}</td>
                      <td class="nw"><a-button size="small" type="primary" ghost @click.stop="openRow(r, data.list)"><EditOutlined /> {{ tr('Open', 'Abrir') }}</a-button></td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <!-- Each topic's automatic reply (user: "la opción de autoresponder o asignar autorespuesta a las preguntas"). -->
              <div class="ct-sec t-green">
                <div class="ct-h">{{ tr('Automatic reply by topic', 'Respuesta automática por motivo') }}
                  <a-tooltip :title="tr('Active = it goes by itself, by email, to whoever writes about that topic. Suggested = written but not sent yet: open it, check the text and turn it on.', 'Activa = se envía sola, por correo, a quien escribe por ese motivo. Sugerida = escrita pero aún no se envía: ábrela, revisa el texto y actívala.')"><InfoCircleOutlined class="ct-i" /></a-tooltip>
                  <a v-if="allReplyRows.length > replyRows.length" class="ct-all" @click="openReplies()">{{ tr('See all', 'Ver todos') }} ({{ allReplyRows.length }}) ›</a></div>
                <table class="cl-t">
                  <thead><tr><th>{{ tr('Topic', 'Motivo') }}</th><th class="r">{{ tr('Msgs', 'Msjs') }}</th><th>{{ tr('Reply', 'Respuesta') }}</th><th /></tr></thead>
                  <tbody>
                    <tr v-for="t in replyRows" :key="t.name" @click="t.reply ? openReplies(t.name) : null">
                      <td class="nw el" :title="t.name">{{ t.name }}</td>
                      <td class="r">{{ t.n }}</td>
                      <td class="nw"><a-tag v-if="t.reply" :color="t.reply === 'active' ? 'green' : 'gold'">{{ t.reply === 'active' ? tr('Active', 'Activa') : tr('Suggested', 'Sugerida') }}</a-tag><span v-else class="ct-mut">—</span></td>
                      <td class="nw"><a-button v-if="t.reply" size="small" type="link" @click.stop="openReplies(t.name)">{{ t.reply === 'active' ? tr('Edit', 'Editar') : tr('Review', 'Revisar') }}</a-button></td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </template>
        </template>
      </a-spin>
    </a-card>
    <a-empty v-else-if="!loading" :description="tr('Pick a company with Forms in the top bar to see this.', 'Elige una compañía con Formularios en la barra superior para ver esto.')" />

    <!-- A live card / slice / point: the messages it counts, one line each; "Abrir" opens the whole message. -->
    <a-modal v-model:open="lst.open" :title="`${lst.title} · ${lst.rows.length}`" :footer="null" width="min(1300px, 96vw)">
      <div class="cl-scroll">
        <table class="cl-t">
          <thead><tr><th>{{ tr('Date', 'Fecha') }}</th><th>{{ tr('Name', 'Nombre') }}</th><th>{{ tr('Phone', 'Teléfono') }}</th><th>{{ tr('Topic', 'Motivo') }}</th><th>{{ tr('Asks for', 'Pide') }}</th>
            <th>{{ tr('Status', 'Estado') }}</th><th class="r">{{ tr('Hours', 'Horas') }}</th><th>{{ tr('Message', 'Mensaje') }}</th><th /></tr></thead>
          <tbody>
            <tr v-for="r in lst.rows" :key="r.id" :class="{ unread: !r.read }" @click="openRow(r, lst.rows)">
              <td class="nw">{{ dayjs(r.at).format('DD-MM-YY HH:mm') }}</td>
              <td class="nw el" :title="r.name">{{ r.name || '—' }}</td>
              <td class="nw">{{ r.phone || '—' }}</td>
              <td class="nw el" :title="r.topic">{{ r.topic || '—' }}</td>
              <td class="nw">{{ askName(r.ask) }}</td>
              <td class="nw"><a-tag :color="r.attended ? 'green' : 'orange'">{{ r.attended ? tr('Attended', 'Atendido') : tr('Waiting', 'Sin atender') }}</a-tag><a-tag v-if="r.auto" color="blue">{{ tr('Auto', 'Auto') }}</a-tag></td>
              <td class="nw r">{{ r.hours ?? '—' }}</td>
              <td class="cc" :title="r.text">{{ r.text }}</td>
              <td class="nw"><a-button size="small" type="primary" ghost @click.stop="openRow(r, lst.rows)"><EditOutlined /> {{ tr('Open', 'Abrir') }}</a-button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </a-modal>
    <FormSubmissionModal ref="subModal" @changed="onChanged" />
    <FormTopicReplies v-model:open="rp.open" :form="rp.form" :initial-topic="rp.topic" @saved="onReplySaved" />
  </div>
</template>

<script setup>
import { computed, inject, nextTick, onMounted, reactive, ref } from 'vue';
import dayjs from 'dayjs';
import { useRouter } from 'vue-router';
import { EditOutlined, InfoCircleOutlined, ThunderboltOutlined, UnorderedListOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { useFitHeight, useTransportCharts } from '../lib/transportCharts';
import TransportStrip from './TransportStrip.vue';
import FormSubmissionModal from './FormSubmissionModal.vue';
import FormTopicReplies from './FormTopicReplies.vue';

const props = defineProps({ range: { type: Array, default: null } });
const { ui, tr, small } = useTransportCharts();
const router = useRouter();
const boardTab = inject('boardTab', null);
const inBoard = computed(() => !!boardTab && boardTab.value === 'transport_contacts');

const root = ref(null);
const { fit, measure } = useFitHeight(root);
// Card padding + the strip; the charts take ~50 % of what is left, the messages and the replies the rest.
const CHROME = 16 + 58;
const chartsH = computed(() => (fit.value ? Math.max(185, Math.round((fit.value - CHROME) * 0.5)) : 300));
// The low row gets exactly the rest; both tables show the rows that fit (title + header ~60 px, 26 px a row).
const lowH = computed(() => (fit.value ? Math.max(120, fit.value - CHROME - chartsH.value - 16) : null));
const tableRows = computed(() => (lowH.value ? Math.max(2, Math.floor((lowH.value - 66) / 31)) : 8));
// Legend lines (14 px, ~27 px each) that fit beside a donut; the smallest slices go to "Otros" beyond that.
const pieSlots = computed(() => Math.max(3, Math.floor((chartsH.value - 70) / 27)));

const loading = ref(false);
const data = ref({ enabled: false });
async function load() {
  loading.value = true;
  try {
    data.value = await http.get('transport/contacts', { from: props.range?.[0], to: props.range?.[1] });
  } catch (e) {
    data.value = { enabled: false };
  } finally {
    loading.value = false;
    nextTick(measure);
  }
}
onMounted(load);

// What a message asks for (server: TransportContacts::ASKS).
const ASKS = {
  buy: ['Buy a ticket', 'Comprar pasaje'], price: ['Prices', 'Precios'], schedule: ['Schedules', 'Horarios'],
  change: ['Change date / passenger', 'Cambio de fecha / pasajero'], refund: ['Refund / cancel', 'Devolución / anular'],
  ticket: ['Ticket: copy / did not arrive / confirm', 'Boleto: copia / no llegó / confirmar'], payment: ['Payment (card / Yape / how to pay)', 'Pago (tarjeta / Yape / cómo pagar)'],
  parcel: ['Parcels', 'Encomiendas'], lost: ['Lost item', 'Objeto olvidado'], spam: ['Advertising / spam', 'Publicidad / spam'], other: ['Other', 'Otro'],
};
const askName = k => tr(...(ASKS[k] || ASKS.other));

// The live modal: the messages behind a figure, waiting first.
const lst = reactive({ open: false, title: '', rows: [] });
function showList(title, keep, waitingFirst = true) {
  const rows = (data.value.list || []).filter(keep);
  lst.rows = waitingFirst ? [...rows].sort((a, b) => (a.attended - b.attended) || String(b.at).localeCompare(String(a.at))) : rows;
  lst.title = title;
  lst.open = true;
}
const subModal = ref(null);
const openRow = (r, rows) => subModal.value.show(r.id, rows.map(x => x.id));
function onChanged(s) {
  const r = (data.value.list || []).find(x => x.id === s.id);
  if (!r) return;
  const was = { read: r.read, attended: r.attended };
  r.read = !!s.is_read;
  r.attended = !!s.attended_at;
  if (was.read !== r.read) data.value.unread += r.read ? -1 : 1;
  if (was.attended !== r.attended) data.value.attended += r.attended ? 1 : -1;
}
const shownList = computed(() => [...(data.value.list || [])].sort((a, b) => (a.attended - b.attended) || String(b.at).localeCompare(String(a.at))).slice(0, tableRows.value));
const goList = () => data.value.forms?.length && router.push(`/forms/${data.value.forms[0].id}/submissions`);

// Automatic replies: the forms' window (FormTopicReplies), opened on a topic.
const rp = reactive({ open: false, form: null, topic: null });
function openReplies(topic = null) {
  const t = (data.value.topics || []).find(x => x.name === topic);
  const id = t?.form_id || data.value.forms?.[0]?.id;
  rp.form = (data.value.forms || []).find(f => f.id === id) || data.value.forms?.[0] || null;
  rp.topic = topic;
  rp.open = !!rp.form;
}
function onReplySaved(r) {
  const t = (data.value.topics || []).find(x => x.name === r.topic);
  if (!t) return;
  const was = t.reply === 'active';
  t.reply = r.active ? 'active' : 'draft';
  if (was !== r.active) data.value.replies_active += r.active ? 1 : -1;
}
const allReplyRows = computed(() => (data.value.topics || []).filter(t => t.n || t.reply));
const replyRows = computed(() => allReplyRows.value.slice(0, tableRows.value));

const fmtH = h => (h == null ? '—' : (h < 24 ? `${h} h` : `${Math.round((h / 24) * 10) / 10} ${tr('days', 'días')}`));
const tiles = computed(() => {
  const d = data.value;
  const diff = d.previous == null ? null : d.total - d.previous;
  const waiting = d.total - d.attended;
  return [
    { label: tr('Messages', 'Mensajes'), value: d.total, note: diff == null ? null : `${diff > 0 ? '+' : ''}${diff}`, onClick: () => showList(tr('All the messages', 'Todos los mensajes'), () => true),
      help: d.previous == null ? tr('The whole history.', 'Toda la historia.') : `${d.previous} ${tr('in the same number of days before.', 'en la misma cantidad de días anteriores.')}` },
    { label: tr('Waiting', 'Sin atender'), value: waiting, warn: waiting > 0, onClick: () => showList(tr('Waiting', 'Sin atender'), r => !r.attended),
      help: tr('Not marked as attended yet. Open one, answer it and mark it attended.', 'Aún no marcados como atendidos. Ábrelo, respóndelo y márcalo atendido.') },
    { label: tr('Attended', 'Atendidos'), value: `${d.total ? Math.round((d.attended / d.total) * 100) : 0} %`, onClick: () => showList(tr('Attended', 'Atendidos'), r => r.attended),
      help: `${d.attended} ${tr('of', 'de')} ${d.total}` },
    { label: tr('Typical answer time', 'Tiempo típico de respuesta'), value: fmtH(d.median_hours), onClick: () => showList(tr('Attended, with the hours it took', 'Atendidos, con las horas que tomó'), r => r.attended),
      help: tr('Median of the hours from the message to "attended".', 'Mediana de las horas desde el mensaje hasta "atendido".') },
    { label: tr('Unread', 'Sin leer'), value: d.unread, onClick: () => showList(tr('Unread', 'Sin leer'), r => !r.read) },
    { label: tr('Automatic replies', 'Respuestas automáticas'), value: `${d.replies_active} / ${d.replies_total}`, warn: !d.replies_active, onClick: () => openReplies(),
      help: `${tr('Topics with their reply on. Sent by itself so far:', 'Motivos con su respuesta activa. Enviadas solas hasta ahora:')} ${d.auto}` },
  ];
});

const named = n => (n === '' ? tr('Not specified', 'Sin especificar') : n);
// The biggest slices that fit the legend; the rest as one "Otros (n)" slice that lists what it groups.
function fitSlices(items) {
  if (items.length <= pieSlots.value) return items;
  const head = items.slice(0, pieSlots.value - 1);
  const rest = items.slice(pieSlots.value - 1);
  return [...head, { n: rest.reduce((s, i) => s + i.n, 0), name: `${tr('Others', 'Otros')} (${rest.length})`, keep: r => rest.some(i => i.keep(r)) }];
}
const topicItems = computed(() => fitSlices((data.value.topics || []).filter(t => t.n).map(t => ({ n: t.n, name: named(t.name), keep: r => (r.topic || '') === t.name }))));
const askItems = computed(() => fitSlices((data.value.asks || []).map(a => ({ n: a.n, name: askName(a.key), keep: r => r.ask === a.key }))));
const PIE = ['#118DFF', '#12239E', '#E66C37', '#6B007B', '#E044A7', '#744EC2', '#D9B300', '#D64550', '#1AAB40', '#15C6F4', '#9aa0a6'];
function pieOptions(items, title) {
  return {
    chart: { fontFamily: 'inherit', events: { dataPointSelection: (e, c, cfg) => { const it = items[cfg.dataPointIndex]; if (it) showList(`${title}: ${it.name}`, it.keep); } } },
    labels: items.map(i => i.name), colors: PIE, states: { active: { filter: { type: 'none' } } },
    legend: { show: true, position: 'right', fontSize: '14px', formatter: (n, o) => `${n}: ${o.w.globals.series[o.seriesIndex]}`, onItemClick: { toggleDataSeries: false } },
    // 14 px or nothing: a thin slice keeps its figures in the tooltip.
    dataLabels: { enabled: true, style: { fontSize: '14px', fontWeight: 700 }, dropShadow: { enabled: false }, formatter: v => (v < 7 ? '' : `${Math.round(v)} %`) },
    plotOptions: { pie: { donut: { size: '52%', labels: { show: true, total: { show: true, label: tr('Total', 'Total'), fontSize: '14px', formatter: () => data.value.total } } } } },
    tooltip: { y: { formatter: v => `${v} (${Math.round((v / (data.value.total || 1)) * 100)} %) · ${tr('click for its messages', 'clic para ver sus mensajes')}` } },
    stroke: { width: 1 },
  };
}

const points = computed(() => data.value.trend?.points || []);
const pointLabel = p => (data.value.trend?.unit === 'month' ? dayjs(p.date).format('MM/YY') : dayjs(p.date).format('DD/MM'));
const inPoint = (p, i) => {
  const next = points.value[i + 1]?.date;
  return r => r.at.slice(0, 10) >= p.date && (!next || r.at.slice(0, 10) < next);
};
const trendSeries = computed(() => [
  { name: tr('Messages', 'Mensajes'), data: points.value.map(p => p.n) },
  { name: tr('Attended', 'Atendidos'), data: points.value.map(p => p.attended) },
]);
const trendOptions = computed(() => ({
  chart: { type: 'area', background: 'transparent', fontFamily: 'inherit', toolbar: { show: false }, animations: { enabled: false }, parentHeightOffset: 0,
    events: { click: (e, c, cfg) => { const i = cfg.dataPointIndex; const p = points.value[i]; if (p && p.n) showList(`${tr('Messages', 'Mensajes')} ${pointLabel(p)}`, inPoint(p, i)); } } },
  colors: ['#118DFF', '#1AAB40'], stroke: { width: 2, curve: 'smooth' }, fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } },
  markers: { size: points.value.length <= 45 ? 3 : 0, strokeWidth: 0 }, dataLabels: { enabled: false },
  grid: { borderColor: ui.dark ? '#2c2c2a' : '#e1e0d9', padding: { top: -10, bottom: -4, left: 4, right: 8 } },
  xaxis: { categories: points.value.map(pointLabel), labels: { rotate: 0, hideOverlappingLabels: true, style: small }, axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false } },
  yaxis: { labels: { formatter: v => Math.round(v), style: small }, min: 0, forceNiceScale: true },
  legend: { position: 'top', horizontalAlign: 'left', fontSize: '13px', onItemClick: { toggleDataSeries: false } },
  tooltip: { theme: ui.dark ? 'dark' : 'light', shared: true, intersect: false },
}));
</script>

<style scoped>
.ct { margin-bottom: 0; }
.ct-grid { display: grid; gap: 8px; grid-template-columns: 1.2fr 1fr 1fr; margin-top: 8px; }
.ct-low { display: grid; gap: 8px; grid-template-columns: 2.3fr 1fr; margin-top: 8px; }
/* Sections: the "Ventas" tab standard -- a tinted title band, white body, thin grey border (frontend.md). */
.ct-sec { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; overflow: hidden; min-width: 0; background: var(--ant-color-bg-container, #fff); }
.ct-h { font-weight: 700; font-size: 14px; padding: 5px 10px; margin-bottom: 4px; }
.t-blue .ct-h { background: #e6f4ff; color: #0958d9; }
.t-purple .ct-h { background: #f9f0ff; color: #531dab; }
.t-teal .ct-h { background: #e6fffb; color: #08979c; }
.t-amber .ct-h { background: #fffbe6; color: #ad6800; }
.t-green .ct-h { background: #f6ffed; color: #389e0d; }
.ct-i { opacity: 0.55; font-size: 13px; cursor: help; }
.ct-mut { font-weight: 400; color: #667085; margin-left: 8px; font-size: 13px; }
.ct-all { float: right; font-weight: 600; }
.ct-sec .cl-t { margin: 0 4px 4px; width: calc(100% - 8px); }
.ct-sec .cl-t td { height: 26px; white-space: nowrap; }
.cl-scroll { max-height: 66vh; overflow-y: auto; overflow-x: hidden; }
.cl-t { width: 100%; border-collapse: collapse; font-size: 13px; }
.cl-t th { text-align: left; font-size: 12px; opacity: 0.8; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); white-space: nowrap; z-index: 1; }
.cl-t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); }
.cl-t tbody tr { cursor: pointer; }
.cl-t tbody tr:hover td { background: rgba(37, 99, 235, 0.07); }
.cl-t tr.unread td { font-weight: 600; }
.cl-t .r { text-align: right; font-variant-numeric: tabular-nums; }
.nw { white-space: nowrap; }
.el { max-width: 170px; overflow: hidden; text-overflow: ellipsis; }
/* One line per row: the message takes the room left, cut with "…" (whole text on hover). */
.cc { width: 100%; max-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (max-width: 899px) {
  .ct-grid, .ct-low { grid-template-columns: 1fr; height: auto !important; }
}
</style>
