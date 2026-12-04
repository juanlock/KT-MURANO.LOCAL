<template>
  <!-- Complaints board (2026-11-05), fitting one screen with no scroll, from the company's complaints-book form
       (App\Services\TransportClaims): counts only, never who complained or what they wrote. -->
  <div ref="root">
    <a-card v-if="data.enabled" class="tc" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <a-empty v-if="!data.has_form" :description="tr('This company has no complaints-book form in Forms.', 'Esta compañía no tiene un formulario de libro de reclamos en Formularios.')" />
        <a-empty v-else-if="!data.total" :description="tr('No complaints on these dates. Pick a longer period above.', 'No hay reclamos en estas fechas. Elige un período mayor en el filtro de arriba.')" />
        <template v-else>
          <!-- Button to the complaints list (user, 2026-12-03), in the board's tools line. -->
          <Teleport to="#bt-tools-slot" defer :disabled="!inBoard">
            <a-button v-if="data.form_ids?.length" size="small" class="no-print" @click="goList"><UnorderedListOutlined /> {{ tr('Complaints list', 'Lista de reclamos') }}</a-button>
          </Teleport>
          <TransportStrip v-model:as-table="asTables" :items="tiles" colored />
          <div class="tc-grid">
            <TransportChartBlock v-for="c in charts.filter(x => x.key === 'trend')" :key="c.key" :chart="c" :as-table="asTables" :class="`tc-${c.key}`" />
            <!-- Squares instead of bars (user, 2026-12-03: bars are the last option): one per item with its count and %,
                 a click lists its complaints. -->
            <div v-for="s in squares" :key="s.key" class="tc-sqbox" :class="`tc-${s.key}`" :style="{ height: (s.key === 'products' ? serviceHeight + BLOCK : tall + BLOCK) + 'px' }">
              <div class="tc-h">{{ s.title }} <a-tooltip :title="s.help"><InfoCircleOutlined class="tc-i" /></a-tooltip></div>
              <!-- A pie (user, 2026-12-03: "prefiero un gráfico tipo pie"): each slice its count and %, a click its complaints. -->
              <apexchart type="donut" :height="(s.key === 'products' ? serviceHeight : tall) + BLOCK - 34" :options="pieOptions(s)" :series="s.items.map(i => i.n)" />
            </div>
          </div>
          <!-- The complaints of the dates picked (user, 2026-12-03), live: a click on a row opens the complaint. -->
          <div class="tc-box">
            <div class="tc-h">{{ tr('Complaints of these dates', 'Reclamos de estas fechas') }} · {{ (data.list || []).length }}
              <span class="tc-mut">{{ fmtDate(data.from) }} – {{ fmtDate(data.to) }} · {{ tr('not attended first; click a row to open it', 'sin atender primero; clic en una fila para abrirlo') }}</span>
              <a v-if="(data.list || []).length > shownList.length" class="tc-all" @click="showList(tr('All the complaints', 'Todos los reclamos'), () => true, true)">{{ tr('See all', 'Ver todos') }} ({{ data.list.length }}) ›</a></div>
            <div>
              <table class="cl-t">
                <thead><tr><th>{{ tr('Date', 'Fecha') }}</th><th>{{ tr('Type', 'Tipo') }}</th><th>{{ tr('Agency', 'Agencia') }}</th><th>{{ tr('Reason', 'Motivo') }}</th>
                  <th class="r">{{ tr('Amount', 'Monto') }}</th><th>{{ tr('Status', 'Estado') }}</th><th>{{ tr('What they wrote', 'Lo que escribió') }}</th><th /></tr></thead>
                <tbody>
                  <tr v-for="r in shownList" :key="r.id" :class="{ unread: !r.read }" @click="openRow(r)">
                    <td class="nw">{{ dayjs(r.at).format('DD-MM-YY HH:mm') }}</td>
                    <td class="nw">{{ TYPE[r.type] ? tr(...TYPE[r.type]) : '—' }}</td>
                    <td class="nw">{{ r.agency || '—' }}</td>
                    <td class="nw el" :title="r.reason">{{ r.reason || '—' }}</td>
                    <td class="nw r">{{ r.amount ? money(r.amount) : '—' }}</td>
                    <td class="nw"><a-tag :color="r.attended ? 'green' : 'orange'">{{ r.attended ? tr('Attended', 'Atendido') : tr('Not attended', 'Sin atender') }}</a-tag></td>
                    <td class="cc" :title="r.text">{{ r.text }}</td>
                    <td class="nw"><a-button size="small" type="primary" ghost @click.stop="openRow(r)"><EditOutlined /> {{ tr('Open', 'Abrir') }}</a-button></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </template>
      </a-spin>
    </a-card>
    <a-empty v-else-if="!loading" :description="tr('Pick a company with Transport in the top bar to see this.', 'Elige una compañía con Transporte en la barra superior para ver esto.')" />

    <!-- A "live" card (2026-12-03): the complaints it counts, every row one line; "Abrir" opens the whole complaint. -->
    <a-modal v-model:open="lst.open" :title="`${lst.title} · ${lst.rows.length}`" :footer="null" width="min(1300px, 96vw)">
      <div class="cl-scroll">
        <table class="cl-t">
          <thead><tr>
            <th>{{ tr('Date', 'Fecha') }}</th><th>{{ tr('Type', 'Tipo') }}</th><th>{{ tr('Agency', 'Agencia') }}</th><th>{{ tr('Reason', 'Motivo') }}</th>
            <th>{{ tr('Service', 'Servicio') }}</th><th class="r">{{ tr('Amount', 'Monto') }}</th><th>{{ tr('Status', 'Estado') }}</th><th>{{ tr('What they wrote', 'Lo que escribió') }}</th><th />
          </tr></thead>
          <tbody>
            <tr v-for="r in lst.rows" :key="r.id" :class="{ unread: !r.read }" @click="openSub(r)">
              <td class="nw">{{ dayjs(r.at).format('DD-MM-YY HH:mm') }}</td>
              <td class="nw">{{ TYPE[r.type] ? tr(...TYPE[r.type]) : '—' }}</td>
              <td class="nw">{{ r.agency || '—' }}</td>
              <td class="nw el" :title="r.reason">{{ r.reason || '—' }}</td>
              <td class="nw">{{ r.product || '—' }}</td>
              <td class="nw r">{{ r.amount ? money(r.amount) : '—' }}</td>
              <td class="nw"><a-tag :color="r.attended ? 'green' : 'orange'">{{ r.attended ? tr('Attended', 'Atendido') : tr('Not attended', 'Sin atender') }}</a-tag></td>
              <td class="cc" :title="r.text">{{ r.text }}</td>
              <td class="nw"><a-button size="small" type="primary" ghost @click.stop="openSub(r)"><EditOutlined /> {{ tr('Open', 'Abrir') }}</a-button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </a-modal>
    <FormSubmissionModal ref="subModal" @changed="onChanged" />
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import dayjs from 'dayjs';
import http from '../lib/http';
import { BLUE, GRAY, ORANGE, useFitHeight, useTransportCharts } from '../lib/transportCharts';
import TransportChartBlock from './TransportChartBlock.vue';
import TransportStrip from './TransportStrip.vue';
import { CLAIM_GROUPS, claimDetailName } from '../lib/transportClaimTopics';
import { reactive } from 'vue';
import { EditOutlined, UnorderedListOutlined, InfoCircleOutlined } from '@ant-design/icons-vue';
import { inject } from 'vue';
import { useRouter } from 'vue-router';
import FormSubmissionModal from './FormSubmissionModal.vue';

// "Live" cards (2026-12-03): a click lists the complaints behind the figure; "Abrir" shows / edits the whole complaint.
const TYPE = { claim: ['Claim', 'Reclamo'], complaint: ['Complaint', 'Queja'], other: ['No type', 'Sin tipo'] };
const lst = reactive({ open: false, title: '', rows: [] });
const subModal = ref(null);
function showList(title, keep, pendingFirst = false) {
  const rows = (data.value.list || []).filter(keep);
  lst.rows = pendingFirst ? [...rows].sort((a, b) => a.attended - b.attended) : rows;
  lst.title = title;
  lst.open = true;
}
const openSub = r => subModal.value.show(r.id, lst.rows.map(x => x.id));
const openRow = r => subModal.value.show(r.id, (data.value.list || []).map(x => x.id));
const router = useRouter();
const boardTab = inject('boardTab', null);
const inBoard = computed(() => !!boardTab && boardTab.value === 'transport_claims');
const goList = () => router.push(`/forms/${data.value.form_ids[0]}/submissions`);
// Keep the list and the cards in step with what was done in the window (read / attended).
function onChanged(s) {
  const r = (data.value.list || []).find(x => x.id === s.id);
  if (!r) return;
  const was = { read: r.read, attended: r.attended };
  r.read = !!s.is_read;
  r.attended = !!s.attended_at;
  if (was.read !== r.read) data.value.unread += r.read ? -1 : 1;
  if (was.attended !== r.attended) data.value.attended += r.attended ? 1 : -1;
}

// The dashboard's own date filter: [from, to], null = its "All" (all the history here).
// endpoint: "Mi agencia" (2026-11-11) reads transport/agency/claims, the complaints of the supervisor's agency.
const props = defineProps({ range: { type: Array, default: null }, endpoint: { type: String, default: 'transport/claims' } });

const { ui, money, tr, small, base, hbar } = useTransportCharts();
const root = ref(null);
const { fit, measure } = useFitHeight(root);
// Card padding + the strip, and what a block adds around its chart.
const CHROME = 16 + 58;
const BLOCK = 36;
// Trend above service on the left; reasons and agencies the full height.
// The charts take ~55 % and the complaints table the rest (user, 2026-12-03: a board never scrolls).
const chartsH = computed(() => (fit.value ? Math.max(260, Math.round((fit.value - CHROME) * 0.55)) : 320));
const tall = computed(() => chartsH.value - BLOCK);
// Rows that fit in the table's room (26 px each, header + title ~64 px); the rest via 'Ver todos'.
const tableRows = computed(() => (fit.value ? Math.max(3, Math.floor((fit.value - CHROME - chartsH.value - 8 - 64) / 26)) : 8));
const shownList = computed(() => [...(data.value.list || [])].sort((a, b) => (a.attended - b.attended) || String(b.at).localeCompare(String(a.at))).slice(0, tableRows.value));
const serviceHeight = computed(() => (fit.value ? 90 : 130));
const trendHeight = computed(() => (fit.value ? tall.value - BLOCK - 8 - serviceHeight.value : 240));

const asTables = ref(false);
const loading = ref(false);
const data = ref({ enabled: false });

onMounted(async () => {
  loading.value = true;
  try {
    // list (2026-12-03): each complaint, so a card opens the ones it counts.
    data.value = await http.get(props.endpoint, { from: props.range?.[0], to: props.range?.[1], list: 1, limit: 2000 });
  } catch (e) {
    data.value = { enabled: false };
  } finally {
    loading.value = false;
    nextTick(measure);
  }
});

const fmtDate = d => dayjs(d).format('DD/MM/YYYY');
const tiles = computed(() => {
  const d = data.value;
  const diff = d.total - d.previous;
  const period = `${d.forms.join(', ')}: ${fmtDate(d.from)} – ${fmtDate(d.to)}.`;
  // Each card opens the complaints it counts (2026-12-03), when the list came with the data.
  const on = (title, keep) => (d.list ? () => showList(title, keep) : undefined);
  return [
    { label: tr('Total', 'Total'), value: d.total, onClick: on(tr('All the complaints', 'Todos los reclamos'), () => true), note: d.previous === null ? null : `${diff > 0 ? '+' : ''}${diff}`,
      help: d.previous === null ? `${period} ${tr('The whole history.', 'Toda la historia.')}` : `${period} ${d.previous} ${tr('in the same number of days before.', 'en la misma cantidad de días anteriores.')}` },
    { label: tr('Claims', 'Reclamos'), value: d.types.claim, onClick: on(tr('Claims', 'Reclamos'), r => r.type === 'claim') },
    { label: tr('Complaints', 'Quejas'), value: d.types.complaint, onClick: on(tr('Complaints', 'Quejas'), r => r.type === 'complaint'), help: d.types.other ? `${d.types.other} ${tr('with no type', 'sin tipo')}` : null },
    { label: tr('Typical amount', 'Monto típico'), value: d.amount.median != null ? money(d.amount.median) : '—', onClick: on(tr('With an amount', 'Con monto'), r => r.amount > 0), help: `${tr('Median of the', 'Mediana de los')} ${d.amount.count} ${tr('with an amount: the field holds typing errors, which would swamp a sum.', 'con monto: el campo tiene errores de digitación que distorsionarían una suma.')}` },
    { label: tr('Attended', 'Atendidos'), value: `${d.attended} / ${d.total}`, warn: !d.attended, onClick: on(tr('Not attended first', 'Sin atender primero'), () => true, true),
      help: d.attended
        ? (d.avg_hours != null ? `${d.avg_hours} h ${tr('on average', 'en promedio')}` : null)
        : tr('None is marked as attended, so response times cannot be measured. Each one is marked from Forms -> Submissions -> Attended.', 'Ninguno está marcado como atendido, así que no se puede medir el tiempo de respuesta. Se marca cada uno desde Formularios -> Envíos -> Atendido.') },
    { label: tr('Unread', 'Sin leer'), value: d.unread, onClick: on(tr('Unread', 'Sin leer'), r => !r.read) },
  ];
});

const named = n => (n === null ? tr('All the rest', 'Todos los demás') : (n === '' ? tr('Not specified', 'Sin especificar') : n));
function ranked(key, rows, title, help, height, labelWidth) {
  const total = data.value.total;
  const names = rows.map(r => named(r.name));
  return {
    key, type: 'bar', height, title, help,
    series: [{ name: tr('Complaints', 'Reclamos'), data: rows.map(r => r.n) }],
    options: hbar(names, [{ data: rows.map(r => r.n) }], { colors: [BLUE], labels: v => v, tooltip: v => v, offset: 16, labelWidth, height }),
    table: { cols: [title, tr('Number', 'Cantidad'), '%'], rows: rows.map((r, i) => [names[i], r.n, `${Math.round((r.n / total) * 100)} %`]) },
  };
}

// The reasons in a few groups (2026-11-09: the list was too long, and "Otros reclamos" said nothing). The server sorts
// each "Otros reclamos" into a topic by the words of its detail; the text itself never reaches the screen.
const GROUPS = CLAIM_GROUPS;
const detailName = n => claimDetailName(n, tr);
const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
function grouped(groups, height) {
  const total = data.value.total;
  const names = groups.map(g => (GROUPS[g.key] ? tr(...GROUPS[g.key]) : g.key));
  const options = hbar(names, [{ data: groups.map(g => g.n) }], { colors: [BLUE], labels: v => v, tooltip: v => v, offset: 16, labelWidth: 170, height });
  options.tooltip = { ...options.tooltip, custom: ({ dataPointIndex }) => {
    const g = groups[dataPointIndex];
    const rows = g.details.map(x => `<div style="display:flex;justify-content:space-between;gap:12px"><span>${esc(detailName(x.name))}</span><b>${x.n}</b></div>`).join('');
    return `<div style="padding:6px 8px;max-width:340px;font-size:11px"><div style="font-weight:600;margin-bottom:4px">${esc(names[dataPointIndex])}: ${g.n}</div>${rows}</div>`;
  } };
  return {
    key: 'reasons', type: 'bar', height,
    title: tr('Why they complain', 'Por qué reclaman'),
    help: tr('The reasons in groups; hover a bar for its detail. "Other complaints" are sorted by the words of what the customer wrote.', 'Los motivos agrupados; pasa el mouse por una barra para ver su detalle. Los "Otros reclamos" se clasifican por las palabras de lo que escribió el cliente.'),
    series: [{ name: tr('Complaints', 'Reclamos'), data: groups.map(g => g.n) }],
    options,
    table: { cols: [tr('Group', 'Grupo'), tr('Reason', 'Motivo'), tr('Number', 'Cantidad'), '%'],
      rows: groups.flatMap((g, i) => g.details.map((x, j) => [j ? '' : `${names[i]} (${g.n})`, detailName(x.name), x.n, `${Math.round((x.n / total) * 100)} %`])) },
  };
}

// The squares: shade by share (more complaints = deeper blue).
const shade = p => `rgba(17, 141, 255, ${0.1 + Math.min(0.55, p / 100 * 1.6)})`;
const squares = computed(() => {
  const d = data.value;
  const total = d.total || 1;
  const mk = (n, name, keep, tip = '') => { const pct = Math.round((n / total) * 100); return { n, name, keep, tip: tip || `${name}: ${n} (${pct} %)`, pct, bg: shade(pct) }; };
  const out = [];
  if (d.products?.length) out.push({ key: 'products', title: tr('About which service', 'Sobre qué servicio'), help: tr('Tickets, parcels or not specified. Click a square for its complaints.', 'Pasajes, encomiendas o sin especificar. Clic en un cuadro para ver sus reclamos.'),
    items: d.products.map(r => mk(r.n, named(r.name), x => (r.name === null ? true : (x.product || '') === r.name))) });
  if (d.groups?.length) out.push({ key: 'reasons', title: tr('Why they complain', 'Por qué reclaman'), help: tr('The reasons in groups; hover for the detail, click for the complaints.', 'Los motivos agrupados; pasa el mouse para el detalle, clic para ver los reclamos.'),
    items: d.groups.map(g => { const nm = GROUPS[g.key] ? tr(...GROUPS[g.key]) : g.key;
      return mk(g.n, nm, x => x.group === g.key, `${nm}: ${g.details.map(x => `${detailName(x.name)} ${x.n}`).join(' · ')}`); }) });
  else if (d.reasons?.length) out.push({ key: 'reasons', title: tr('Why they complain', 'Por qué reclaman'), help: tr('The reason the customer picked.', 'El motivo que eligió el cliente.'),
    items: d.reasons.map(r => mk(r.n, named(r.name), x => (x.reason || '') === (r.name || ''))) });
  if (d.agencies?.length) out.push({ key: 'agencies', title: tr('In which agency', 'En qué agencia'), help: tr('The agency the customer picked. Click for its complaints.', 'La agencia que eligió el cliente. Clic para ver sus reclamos.'),
    items: d.agencies.map(r => mk(r.n, named(r.name), x => (r.name === null ? true : (x.agency || '') === (r.name || '')))) });
  return out;
});
const PIE = ['#118DFF', '#12239E', '#E66C37', '#6B007B', '#E044A7', '#744EC2', '#D9B300', '#D64550', '#1AAB40', '#15C6F4', '#9aa0a6'];
function pieOptions(s) {
  const small = s.key === 'products';
  return {
    chart: { fontFamily: 'inherit', events: { dataPointSelection: (e, c, cfg) => { const it = s.items[cfg.dataPointIndex]; if (it) showList(`${s.title}: ${it.name}`, it.keep, true); } } },
    labels: s.items.map(i => i.name), colors: PIE, states: { active: { filter: { type: 'none' } } },
    // The figures go OUTSIDE the pie, in the legend (user, 2026-12-04: with a year's data the inside labels overlap and the
    // chart is useless). Each legend line: name, count and its share. Nothing is written inside the slices.
    legend: { show: true, position: 'right', fontSize: '13px', horizontalAlign: 'left', itemMargin: { vertical: 1 },
      formatter: (n, o) => { const v = Number(o.w.globals.series[o.seriesIndex] || 0); const tot = o.w.globals.series.reduce((a, b) => a + Number(b || 0), 0) || 1; return `${n}: ${v} (${Math.round((v / tot) * 100)} %)`; } },
    dataLabels: { enabled: false },
    plotOptions: { pie: { donut: { size: small ? '45%' : '50%', labels: { show: !small, total: { show: true, label: tr('Total', 'Total'), fontSize: '14px', formatter: () => data.value.total } } } } },
    tooltip: { y: { formatter: v => `${v} (${Math.round((v / (data.value.total || 1)) * 100)} %) · ${tr('click for its complaints', 'clic para ver sus reclamos')}` } },
    stroke: { width: 1 },
  };
}
const charts = computed(() => {
  const d = data.value;
  const out = [];
  const points = d.trend?.points || [];
  if (points.length) {
    const label = p => (d.trend.unit === 'month' ? dayjs(p.date).format('MM/YY') : dayjs(p.date).format('DD/MM'));
    const unit = { day: ['By day', 'Por día'], week: ['By week (Monday)', 'Por semana (lunes)'], month: ['By month', 'Por mes'] }[d.trend.unit];
    // Bars = how many complaints; line = complaints per 1,000 passengers (2026-11-26: the stacked bars alone "no me dicen
    // mucho"): the line says whether the service got worse or there were just more travellers.
    const o = base('line');
    const hasRate = points.some(p => p.rate != null);
    const total = p => p.claim + p.complaint + p.other;
    const series = [{ name: tr('Complaints', 'Reclamos'), type: 'column', data: points.map(total) }];
    if (hasRate) series.push({ name: tr('Per 1,000 passengers', 'Por cada 1,000 pasajeros'), type: 'line', data: points.map(p => p.rate) });
    out.push({
      key: 'trend', type: 'line', height: trendHeight.value,
      title: tr('Complaints and their rate', 'Reclamos y su tasa'),
      help: `${tr(...unit)}. ${hasRate ? tr('Bars: complaints. Line: complaints per 1,000 passengers (Jelaf boarding), so a busy month is not mistaken for a worse service.', 'Barras: reclamos. Línea: reclamos por cada 1,000 pasajeros (embarque de Jelaf), para no confundir un mes con más viajeros con un peor servicio.') : ''}`,
      series,
      options: { ...o, chart: { ...o.chart, type: 'line', stacked: false }, colors: ['#152d4a', '#f28c13'],
        plotOptions: { bar: { columnWidth: points.length > 24 ? '70%' : (points.length > 6 ? '50%' : '28%'), borderRadius: 3 } },
        stroke: { width: [0, 3], curve: 'smooth' }, markers: { size: [0, 4], strokeWidth: 0 },
        dataLabels: { enabled: points.length <= 14, enabledOnSeries: [0], style: { fontSize: '10px' }, offsetY: -4 },
        xaxis: { categories: points.map(label), labels: { rotate: 0, hideOverlappingLabels: true, style: small }, axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false } },
        yaxis: [
          { seriesName: tr('Complaints', 'Reclamos'), labels: { formatter: v => Math.round(v), style: small }, forceNiceScale: true },
          ...(hasRate ? [{ seriesName: tr('Per 1,000 passengers', 'Por cada 1,000 pasajeros'), opposite: true, labels: { formatter: v => (v == null ? '' : v.toFixed(1)), style: small }, min: 0 }] : []),
        ],
        legend: { show: hasRate, position: 'top', fontSize: '11px' },
        tooltip: { theme: ui.dark ? 'dark' : 'light', shared: true, intersect: false,
          y: { formatter: (v, { seriesIndex, dataPointIndex }) => (seriesIndex === 1 ? `${v ?? '—'} (${(points[dataPointIndex].pax || 0).toLocaleString()} ${tr('passengers', 'pasajeros')})` : v) } } },
      table: { cols: [tr('Date', 'Fecha'), tr('Claims', 'Reclamos'), tr('Complaints', 'Quejas'), tr('Passengers', 'Pasajeros'), tr('Per 1,000', 'Por 1,000')],
        rows: points.map(p => [label(p), p.claim, p.complaint, (p.pax || 0).toLocaleString(), p.rate ?? '—']) },
    });
  }
  if (d.products?.length) out.push(ranked('products', d.products, tr('About which service', 'Sobre qué servicio'), tr('Tickets, parcels or not specified.', 'Pasajes, encomiendas o sin especificar.'), serviceHeight.value, 110));
  if (d.groups?.length) out.push(grouped(d.groups, tall.value));
  else if (d.reasons?.length) out.push(ranked('reasons', d.reasons, tr('Why they complain', 'Por qué reclaman'), tr('The reason the customer picked.', 'El motivo que eligió el cliente.'), tall.value, 190));
  if (d.agencies?.length) out.push(ranked('agencies', d.agencies, tr('In which agency', 'En qué agencia'), tr('The agency the customer picked.', 'La agencia que eligió el cliente.'), tall.value, 110));
  return out;
});
</script>

<style scoped>
.tc { margin-bottom: 0; }
.tc-box { margin-top: 8px; border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; padding: 6px 8px; }
.tc-h { font-weight: 700; font-size: 14px; margin-bottom: 4px; }
.tc-sqbox { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; padding: 6px 8px; overflow: hidden; min-width: 0; }
.tc-i { opacity: 0.45; font-size: 13px; cursor: help; }
.tc-sq-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(112px, 1fr)); gap: 5px; }
.tc-sq-grid.row { grid-template-columns: repeat(auto-fit, minmax(90px, 1fr)); }
.tc-sq { border-radius: 6px; padding: 4px 6px; cursor: pointer; color: #0b2545; text-align: center; }
.tc-sq:hover { box-shadow: 0 2px 8px rgba(0, 0, 0, 0.18); }
.tc-sq-n { font-size: 20px; font-weight: 800; line-height: 24px; }
.tc-sq-n small { font-size: 14px; font-weight: 600; opacity: 0.8; }
.tc-sq-name { font-size: 14px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tc-all { float: right; font-weight: 600; }
.tc-box .cl-t td { height: 26px; white-space: nowrap; }
.tc-mut { font-weight: 400; color: #667085; margin-left: 8px; }
.tc-box .cl-t tbody tr { cursor: pointer; }
.tc-box .cl-t tbody tr:hover td { background: #eef4fb; }
.tc-grid { display: grid; gap: 8px; grid-template-columns: 1fr; }
.cl-scroll { max-height: 66vh; overflow-y: auto; overflow-x: hidden; }
.cl-t { width: 100%; border-collapse: collapse; font-size: 13px; }
.cl-t th { text-align: left; font-size: 12px; opacity: 0.8; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); white-space: nowrap; z-index: 1; }
.cl-t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); }
.cl-t tbody tr { cursor: pointer; }
.cl-t tbody tr:hover td { background: rgba(37, 99, 235, 0.07); }
.cl-t tr.unread td { font-weight: 600; }
.cl-t .r { text-align: right; font-variant-numeric: tabular-nums; }
.nw { white-space: nowrap; }
.el { max-width: 220px; overflow: hidden; text-overflow: ellipsis; }
/* One line per row: what they wrote takes the room left, cut with "…" (whole text on hover). */
.cc { width: 100%; max-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (min-width: 900px) {
  .tc-grid { grid-template-columns: 1.15fr 1.25fr 0.8fr; grid-template-rows: auto auto; grid-template-areas: "trend reasons agencies" "products reasons agencies"; }
  .tc-trend { grid-area: trend; }
  .tc-products { grid-area: products; }
  .tc-reasons { grid-area: reasons; }
  .tc-agencies { grid-area: agencies; }
}
</style>
