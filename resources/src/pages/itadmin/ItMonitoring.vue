<template>
  <!-- IT Admin -> Monitoring (2026-12-13): Murano's own Nagios-like monitor (it does not read a Nagios server). Location pills,
       Status tiles, Services, Alerts, Charts and Setup (checks, the local agent). New hard alerts pop up with a beep.
       Embedded in the location (locationId) and in a device (assetId). -->
  <div class="mon">
    <div v-if="!locationId && !assetId" class="mon-pills">
      <a :class="['pill', { on: !loc }]" @click="loc = null">{{ L('All locations', 'Todas las ubicaciones') }}</a>
      <a v-for="l in data?.locations || []" :key="l.id" :class="['pill', { on: loc === l.id }]" @click="loc = l.id">
        {{ l.name }}
        <span v-if="l.critical" class="b crit">{{ l.critical }}</span><span v-if="l.warning" class="b warn">{{ l.warning }}</span>
        <span v-if="l.unknown" class="b unk">{{ l.unknown }}</span>
      </a>
      <span class="mon-upd">{{ L('Updated', 'Actualizado') }} {{ updatedAt }} · <a @click="load">{{ L('Refresh', 'Actualizar') }}</a></span>
    </div>

    <ItTabs id="mon" v-model="tab" :tabs="tabs" sub>
      <template #status>
        <div class="tiles">
          <div v-for="t in tiles" :key="t.k" class="tile" :style="{ borderTopColor: t.c }" @click="t.state !== undefined && openServices(t.state)">
            <div class="n" :style="{ color: t.c }">{{ data?.tiles?.[t.k] ?? 0 }}</div>
            <div class="l">{{ t.l }}</div>
          </div>
        </div>
        <h3 class="sec-h">{{ L('Current problems', 'Problemas actuales') }}</h3>
        <a-table class="it-tbl" size="small" :data-source="problems" :columns="svcCols" :pagination="false" row-key="id" :loading="loading"
                 :locale="{ emptyText: L('No problems: everything is OK', 'Sin problemas: todo está OK') }">
          <template #bodyCell="{ column, record }"><component :is="cell(column, record)" /></template>
        </a-table>
      </template>

      <template #services>
        <div class="bar">
          <a-select v-model:value="stateFilter" style="width: 180px" :options="stateOpts" />
          <a-input v-model:value="search" :placeholder="L('Search check, target, device', 'Buscar chequeo, destino, equipo')" allow-clear style="width: 260px" />
          <a-button v-if="can.manage" type="primary" @click="edit(null)">+ {{ L('Add check', 'Agregar chequeo') }}</a-button>
        </div>
        <a-table class="it-tbl" size="small" :data-source="services" :columns="svcCols" :pagination="{ pageSize: 50, size: 'small' }" row-key="id" :loading="loading"
                 :locale="{ emptyText: L('No checks yet: add one or create them from the devices (Setup)', 'Aún no hay chequeos: agrega uno o créalos desde los equipos (Configuración)') }">
          <template #bodyCell="{ column, record }"><component :is="cell(column, record)" /></template>
        </a-table>
      </template>

      <template #alerts>
        <div class="bar">
          <DateRangePicker v-model:value="range" value-format="YYYY-MM-DD" :allow-clear="false" @change="loadEvents" />
          <a-select v-model:value="kind" style="width: 170px" :options="kindOpts" @change="loadEvents" />
        </div>
        <a-table class="it-tbl" size="small" :data-source="events" :columns="evCols" :pagination="{ pageSize: 50, size: 'small' }" row-key="id" :loading="evLoading">
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'when'">{{ dateTime(record.created_at) }}</template>
            <template v-else-if="column.key === 'kind'"><span :class="['kind', record.kind]">{{ kindLabel(record.kind) }}</span></template>
            <template v-else-if="column.key === 'state'"><span :class="['st', 's' + record.state]">{{ stName(record.state) }}</span>
              <span v-if="record.prev_state !== null && record.kind !== 'ack' && record.kind !== 'downtime'" class="muted"> ← {{ stName(record.prev_state) }}</span></template>
            <template v-else-if="column.key === 'check'"><a @click="showChart(record.check_id)">{{ record.check_name }}</a></template>
            <template v-else-if="column.key === 'notified'">{{ record.notified ? '✉' : '' }}</template>
          </template>
        </a-table>
      </template>

      <template #charts>
        <div class="bar">
          <a-select v-model:value="chartId" show-search option-filter-prop="label" style="width: 360px" :options="checkOpts" :placeholder="L('Pick a check', 'Elige un chequeo')" @change="loadChart" />
          <a-radio-group v-model:value="chartDays" size="small" @change="loadChart">
            <a-radio-button :value="1">24 h</a-radio-button><a-radio-button :value="7">7 {{ L('days', 'días') }}</a-radio-button><a-radio-button :value="30">30 {{ L('days', 'días') }}</a-radio-button>
          </a-radio-group>
        </div>
        <div v-if="chart" class="chart-sum">
          <span><b>{{ chart.summary.availability ?? '—' }}%</b> {{ L('available', 'disponible') }}</span>
          <span>{{ L('Average', 'Promedio') }} <b>{{ chart.summary.avg_ms ?? '—' }} ms</b></span>
          <span>{{ L('Max', 'Máx') }} <b>{{ chart.summary.max_ms ?? '—' }} ms</b></span>
          <span>{{ chart.summary.checks }} {{ L('results', 'resultados') }}</span>
          <span class="st s1">{{ chart.summary.warning }} WARNING</span><span class="st s2">{{ chart.summary.critical }} CRITICAL</span>
        </div>
        <svg v-if="chart && chart.points.length" class="chart" :viewBox="`0 0 ${CW} ${CH}`" preserveAspectRatio="none">
          <line v-for="g in grid" :key="g.y" x1="40" :x2="CW" :y1="g.y" :y2="g.y" stroke="#e5e7eb" />
          <text v-for="g in grid" :key="'t' + g.y" x="2" :y="g.y + 4" font-size="11" fill="#64748b">{{ g.v }}</text>
          <polyline :points="line" fill="none" stroke="#0078d4" stroke-width="1.5" />
          <rect v-for="(b, i) in bands" :key="i" :x="b.x" :y="CH - 8" :width="b.w" height="8" :fill="b.c" />
        </svg>
        <div v-else-if="chartId" class="muted">{{ L('No results in this period yet.', 'Aún no hay resultados en este período.') }}</div>
      </template>

      <template #setup>
        <h3 class="sec-h">{{ L('Local agent', 'Agente local') }}</h3>
        <p class="muted">{{ L('The agent is a task on a PC of the location (runs as SYSTEM, no window, also with the screen locked): every few minutes it runs the checks of that location -- ping, ports, web pages of the LAN -- and sends the results. The server checks public targets (web, SSL, DNS, ports) every 10 minutes.',
          'El agente es una tarea en una PC de la ubicación (corre como SYSTEM, sin ventana, también con la pantalla bloqueada): cada pocos minutos corre los chequeos de esa ubicación -- ping, puertos, páginas web de la red local -- y envía los resultados. El servidor revisa lo público (web, SSL, DNS, puertos) cada 10 minutos.') }}</p>
        <div v-if="!agentLoc" class="muted">{{ L('Pick a location above.', 'Elige una ubicación arriba.') }}</div>
        <template v-else>
          <div v-if="agent" class="agent-on">
            ✓ {{ L('Agent active', 'Agente activo') }}: {{ L('every', 'cada') }} {{ agent.every_min }} min ·
            {{ agent.computer || L('not reported yet', 'aún no reporta') }}{{ agent.last_seen_at ? ' · ' + L('last report', 'último reporte') + ' ' + dateTime(agent.last_seen_at) : '' }}
            <a v-if="can.manage" class="danger" @click="revoke">{{ L('Stop the agent', 'Detener el agente') }}</a>
          </div>
          <div v-if="can.manage" class="bar">
            <span>{{ L('Run every', 'Correr cada') }}</span>
            <a-select v-model:value="every" style="width: 110px" :options="[1, 2, 3, 5, 10, 15].map(v => ({ value: v, label: v + ' min' }))" />
            <a-button type="primary" @click="install">{{ agent ? L('New install command', 'Nuevo comando de instalación') : L('Install the agent', 'Instalar el agente') }}</a-button>
          </div>
          <div v-if="command" class="cmd">
            <p>{{ L('Paste it in cmd opened AS ADMINISTRATOR on a PC of this location that stays on:', 'Pégalo en cmd abierto COMO ADMINISTRADOR en una PC de esta ubicación que quede prendida:') }}</p>
            <pre>{{ command }}</pre>
            <a-button size="small" @click="copy(command)">{{ L('Copy', 'Copiar') }}</a-button>
          </div>
          <h3 class="sec-h">{{ L('Checks from the devices', 'Chequeos desde los equipos') }}</h3>
          <p class="muted">{{ L('A ping check (by the agent) for every active firewall, router, switch, access point, server and printer of the location with an IP that has no check yet.',
            'Un chequeo de ping (por el agente) para cada firewall, router, switch, access point, servidor e impresora activo de la ubicación con IP que aún no tiene chequeo.') }}</p>
          <a-button v-if="can.manage" @click="seed">{{ L('Create ping checks', 'Crear chequeos de ping') }}</a-button>
        </template>
      </template>
    </ItTabs>

    <a-modal v-model:open="formOpen" :title="form.id ? L('Edit check', 'Editar chequeo') : L('Add check', 'Agregar chequeo')" :ok-text="L('Save', 'Guardar')" :cancel-text="L('Cancel', 'Cancelar')" width="640px" @ok="save">
      <div class="frm">
        <label>{{ L('Name', 'Nombre') }}</label><a-input v-model:value="form.name" />
        <label>{{ L('Type', 'Tipo') }}</label><a-select v-model:value="form.type" :options="typeOpts" @change="onType" />
        <label>{{ L('Target', 'Destino') }}</label><a-input v-model:value="form.target" :placeholder="targetHint" />
        <template v-if="form.type === 'tcp' || form.type === 'ssl'"><label>{{ L('Port', 'Puerto') }}</label><a-input-number v-model:value="form.port" :min="1" :max="65535" /></template>
        <template v-if="form.type === 'http' || form.type === 'dns'"><label>{{ form.type === 'http' ? L('Text that must be in the page', 'Texto que debe estar en la página') : L('Expected IP', 'IP esperada') }}</label><a-input v-model:value="form.expect" /></template>
        <template v-if="form.type !== 'ssl' && form.type !== 'dns'"><label>{{ L('Warning / critical at', 'Warning / crítico desde') }}</label>
          <div><a-input-number v-model:value="form.warn_ms" :min="1" /> / <a-input-number v-model:value="form.crit_ms" :min="1" /> ms</div></template>
        <template v-if="form.type === 'ssl'"><label>{{ L('Warn days before expiry', 'Avisar días antes de vencer') }}</label><a-input-number v-model:value="form.ssl_warn_days" :min="1" :max="365" /></template>
        <label>{{ L('Run by', 'Lo corre') }}</label>
        <a-radio-group v-model:value="form.runner"><a-radio value="agent">{{ L('Local agent', 'Agente local') }}</a-radio><a-radio value="server" :disabled="form.type === 'ping'">{{ L('Server (public targets)', 'Servidor (destinos públicos)') }}</a-radio></a-radio-group>
        <label>{{ L('Location', 'Ubicación') }}</label><a-select v-model:value="form.location_id" allow-clear :options="locOpts" @change="loadAssets" />
        <label>{{ L('Device', 'Equipo') }}</label><a-select v-model:value="form.asset_id" allow-clear show-search option-filter-prop="label" :options="assetOpts" />
        <label>{{ L('Every', 'Cada') }}</label><div><a-input-number v-model:value="form.interval_min" :min="1" :max="1440" /> min · {{ L('alert after', 'alerta tras') }} <a-input-number v-model:value="form.max_attempts" :min="1" :max="10" /> {{ L('failed checks in a row', 'fallas seguidas') }}</div>
        <label>{{ L('Active', 'Activo') }}</label><div><a-switch v-model:checked="form.enabled" /> &nbsp; {{ L('E-mail alerts', 'Correo de alertas') }} <a-switch v-model:checked="form.notify" /></div>
      </div>
    </a-modal>

    <a-modal v-model:open="dtOpen" :title="L('Scheduled downtime', 'Mantenimiento programado')" :ok-text="L('Save', 'Guardar')" :cancel-text="L('Cancel', 'Cancelar')" @ok="saveDowntime">
      <p class="muted">{{ L('During the downtime the check keeps running, but its alerts send no e-mail.', 'Durante el mantenimiento el chequeo sigue corriendo, pero sus alertas no envían correo.') }}</p>
      <div class="frm">
        <label>{{ L('Hours', 'Horas') }}</label><a-input-number v-model:value="dt.hours" :min="0" :max="720" />
        <label>{{ L('Note', 'Nota') }}</label><a-input v-model:value="dt.note" />
      </div>
    </a-modal>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, h, onMounted, onUnmounted, ref, watch } from 'vue';
import { message, notification } from 'ant-design-vue';
import { useRoute } from 'vue-router';
import dayjs from 'dayjs';
import http from '../../lib/http';
import { useBarTitle } from '../../composables/useBarTitle';
import { useFormat } from '../../composables/useFormat';
import { useTr } from '../../lib/useTr';
import { sortByLabel } from '../../lib/filterOptions';
import DateRangePicker from '../../components/DateRangePicker.vue';
import ItTabs from './components/ItTabs.vue';

const props = defineProps({ locationId: { type: Number, default: null }, assetId: { type: Number, default: null } });
const L = useTr();
const { dateTime } = useFormat();
if (!props.locationId && !props.assetId) useBarTitle(() => L('Monitoring', 'Monitoreo'));

const data = ref(null);
const loading = ref(false);
const loc = ref(props.locationId || Number(useRoute().query.location_id) || null);
const tab = ref(!props.locationId && !props.assetId && useRoute().query.src === 'services' ? 'services' : 'status');
const can = computed(() => data.value?.can || {});
const updatedAt = ref('');
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
function copy(t) { navigator.clipboard?.writeText(t); message.success(L('Copied', 'Copiado')); }

const ST = { 0: 'OK', 1: 'WARNING', 2: 'CRITICAL', 3: 'UNKNOWN' };
const stName = s => (s === null || s === undefined ? 'PENDING' : ST[s]);
const tabs = computed(() => [
  { key: 'status', label: L('Status', 'Estado'), icon: 'fa-solid fa-heart-pulse', color: '#d13438' },
  { key: 'services', label: L('Services', 'Servicios'), icon: 'fa-solid fa-list-check', color: '#0078d4' },
  { key: 'alerts', label: L('Alerts', 'Alertas'), icon: 'fa-solid fa-bell', color: '#ca5010' },
  { key: 'charts', label: L('Charts', 'Gráficos'), icon: 'fa-solid fa-chart-line', color: '#038387' },
  { key: 'setup', label: L('Setup', 'Configuración'), icon: 'fa-solid fa-gear', color: '#475569', hidden: !!props.assetId },
]);
const tiles = computed(() => [
  { k: 'hosts_up', l: L('Hosts up', 'Hosts arriba'), c: '#107c10' },
  { k: 'hosts_down', l: L('Hosts down', 'Hosts caídos'), c: '#a4262c' },
  { k: 'ok', l: 'OK', c: '#107c10', state: '0' },
  { k: 'warning', l: 'WARNING', c: '#ca5010', state: '1' },
  { k: 'critical', l: 'CRITICAL', c: '#a4262c', state: '2' },
  { k: 'unknown', l: 'UNKNOWN', c: '#6b21a8', state: '3' },
  { k: 'pending', l: L('Pending', 'Pendientes'), c: '#64748b', state: 'p' },
  { k: 'acked', l: L('Acknowledged', 'Reconocidos'), c: '#0e7490', state: 'ack' },
  { k: 'downtime', l: L('In downtime', 'En mantenimiento'), c: '#475569', state: 'dt' },
]);

const params = () => ({ location_id: loc.value || undefined, asset_id: props.assetId || undefined });
async function load() {
  loading.value = true;
  try {
    data.value = await http.get('itadmin/monitoring', params());
    updatedAt.value = dayjs().format('HH:mm:ss');
    if (lastEvent === null) lastEvent = data.value.last_event_id;
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}
watch(loc, () => { command.value = ''; load(); if (tab.value === 'alerts') loadEvents(); });

// ---- services
const stateFilter = ref('all');
const search = ref('');
const stateOpts = computed(() => [{ value: 'all', label: L('All states', 'Todos los estados') }, { value: 'problems', label: L('Problems only', 'Solo problemas') },
  { value: '0', label: 'OK' }, { value: '1', label: 'WARNING' }, { value: '2', label: 'CRITICAL' }, { value: '3', label: 'UNKNOWN' }, { value: 'p', label: L('Pending', 'Pendientes') },
  { value: 'ack', label: L('Acknowledged', 'Reconocidos') }, { value: 'dt', label: L('In downtime', 'En mantenimiento') }, { value: 'off', label: L('Disabled', 'Desactivados') }]);
function openServices(s) { stateFilter.value = s; tab.value = 'services'; }
const checks = computed(() => data.value?.checks || []);
const problems = computed(() => checks.value.filter(c => c.enabled && c.state > 0));
const services = computed(() => {
  const q = search.value.trim().toLowerCase();
  return checks.value.filter(c => {
    const f = stateFilter.value;
    if (f === 'problems' && !(c.state > 0)) return false;
    if (['0', '1', '2', '3'].includes(f) && String(c.state) !== f) return false;
    if (f === 'p' && c.state !== null) return false;
    if (f === 'ack' && !c.acked) return false;
    if (f === 'dt' && !c.in_downtime) return false;
    if (f === 'off' && c.enabled) return false;
    return !q || [c.name, c.target, c.asset, c.location, c.last_output].some(v => (v || '').toLowerCase().includes(q));
  });
});
function since(t) {
  if (!t) return '';
  const m = dayjs().diff(dayjs(t), 'minute');
  if (m < 60) return `${m}m`;
  if (m < 1440) return `${Math.floor(m / 60)}h ${m % 60}m`;
  return `${Math.floor(m / 1440)}d ${Math.floor((m % 1440) / 60)}h`;
}
const svcCols = computed(() => [
  { key: 'state', title: L('State', 'Estado'), width: 110 },
  ...(props.locationId || props.assetId ? [] : [{ key: 'location', title: L('Location', 'Ubicación'), dataIndex: 'location', width: 140, ellipsis: true }]),
  { key: 'name', title: L('Check', 'Chequeo'), width: 220, ellipsis: true },
  { key: 'target', title: L('Target', 'Destino'), width: 190, ellipsis: true },
  { key: 'last', title: L('Last check', 'Último chequeo'), width: 140 },
  { key: 'dur', title: L('Duration', 'Duración'), width: 90 },
  { key: 'att', title: L('Attempt', 'Intento'), width: 80 },
  { key: 'out', title: L('Status information', 'Información'), ellipsis: true },
  { key: 'act', title: '', width: 190 },
]);
function cell(col, r) {
  switch (col.key) {
    case 'state': return () => h('span', [h('span', { class: ['st', r.enabled ? 's' + (r.state ?? 'p') : 'soff'] }, r.enabled ? stName(r.state) : L('OFF', 'APAGADO')),
      r.acked ? h('span', { class: 'ico', title: L('Acknowledged', 'Reconocido') + (r.ack_note ? ': ' + r.ack_note : '') }, ' ✔') : null,
      r.in_downtime ? h('span', { class: 'ico', title: L('Downtime until', 'Mantenimiento hasta') + ' ' + dateTime(r.downtime_until) }, ' ⏸') : null]);
    case 'location': return () => r.location || '';
    case 'name': return () => h('span', [h('a', { onClick: () => showChart(r.id) }, r.name), r.asset ? h('span', { class: 'muted' }, ' · ' + r.asset) : null]);
    case 'target': return () => h('span', [h('span', { class: 'ty' }, r.type.toUpperCase()), ' ', r.target + (r.port ? ':' + r.port : ''), r.runner === 'server' ? h('span', { class: 'muted', title: L('Run by the server', 'Lo corre el servidor') }, ' ☁') : null]);
    case 'last': return () => (r.last_check_at ? dateTime(r.last_check_at) : '—');
    case 'dur': return () => since(r.last_change_at);
    case 'att': return () => (r.state ? `${r.attempt}/${r.max_attempts}${r.state_type === 'soft' ? ' (soft)' : ''}` : '');
    case 'out': return () => h('span', { title: r.last_output }, r.last_output || '');
    case 'act': return () => h('span', { class: 'acts' }, [
      can.value.monitor && r.state > 0 && !r.acked ? h('a', { onClick: () => ack(r) }, L('Ack', 'Reconocer')) : null,
      can.value.monitor && r.acked ? h('a', { onClick: () => act(r, 'unack') }, L('Un-ack', 'Quitar')) : null,
      can.value.monitor ? h('a', { onClick: () => openDowntime(r) }, r.in_downtime ? '⏸ ' + L('End', 'Fin') : '⏸') : null,
      can.value.monitor && r.runner === 'server' ? h('a', { onClick: () => act(r, 'run'), title: L('Check now', 'Chequear ahora') }, '↻') : null,
      can.value.manage ? h('a', { onClick: () => edit(r) }, '✎') : null,
      can.value.manage ? h('a', { class: 'danger', onClick: () => remove(r) }, '🗑') : null]);
  }
  return () => '';
}
async function act(r, action, body = {}) {
  try { const x = await http.post(`itadmin/monitoring/checks/${r.id}/${action}`, body); if (x?.message) message.info(x.message); await load(); } catch (e) { message.error(errorOf(e)); }
}
function ack(r) {
  const note = window.prompt(L('Acknowledge: a note (who is on it, what is being done)', 'Reconocer: una nota (quién lo atiende, qué se hace)'), '');
  if (note !== null) act(r, 'ack', { note });
}
const dtOpen = ref(false);
const dt = ref({ hours: 2, note: '' });
let dtRow = null;
function openDowntime(r) {
  if (r.in_downtime) { act(r, 'downtime', { hours: 0 }); return; }
  dtRow = r; dt.value = { hours: 2, note: '' }; dtOpen.value = true;
}
async function saveDowntime() { await act(dtRow, 'downtime', dt.value); dtOpen.value = false; }
async function remove(r) {
  if (!window.confirm(L(`Delete the check "${r.name}" and its history?`, `¿Eliminar el chequeo "${r.name}" y su historial?`))) return;
  try { await http.delete(`itadmin/monitoring/checks/${r.id}`); await load(); } catch (e) { message.error(errorOf(e)); }
}

// ---- add / edit
const formOpen = ref(false);
const form = ref({});
const assets = ref([]);
const typeOpts = [{ value: 'ping', label: 'PING' }, { value: 'tcp', label: L('TCP port', 'Puerto TCP') }, { value: 'http', label: 'HTTP / HTTPS' },
  { value: 'ssl', label: L('SSL certificate', 'Certificado SSL') }, { value: 'dns', label: 'DNS' }];
const targetHint = computed(() => ({ ping: '192.168.1.1', tcp: '192.168.1.10', http: 'https://www.example.com', ssl: 'www.example.com', dns: 'www.example.com' }[form.value.type] || ''));
const locOpts = computed(() => sortByLabel((data.value?.locations || []).map(l => ({ value: l.id, label: l.name }))));
const assetOpts = computed(() => sortByLabel(assets.value.map(a => ({ value: a.id, label: `${a.asset_tag || a.id} · ${a.type}${a.ip_address ? ' · ' + a.ip_address : ''}` }))));
async function loadAssets() {
  assets.value = [];
  if (!form.value.location_id) return;
  try { assets.value = (await http.get('itadmin/monitoring/assets', { location_id: form.value.location_id })).rows; } catch (e) { /* the list stays empty */ }
}
function onType(t) {
  if (t === 'ping') form.value.runner = 'agent';
  if (t === 'ssl' && !form.value.port) form.value.port = 443;
  if (['ssl', 'dns', 'http'].includes(t) && !form.value.id && !form.value.location_id) form.value.runner = 'server';
}
function edit(r) {
  form.value = r ? { ...r, enabled: !!r.enabled, notify: !!r.notify }
    : { id: null, name: '', type: 'ping', target: '', port: null, expect: '', warn_ms: 100, crit_ms: 500, ssl_warn_days: 21, runner: 'agent', interval_min: 5, max_attempts: 3,
      enabled: true, notify: true, location_id: loc.value || props.locationId || null, asset_id: props.assetId || null };
  formOpen.value = true;
  loadAssets();
}
async function save() {
  const f = form.value;
  const body = { name: f.name, type: f.type, target: f.target, port: f.port || null, expect: f.expect || null, warn_ms: f.warn_ms || null, crit_ms: f.crit_ms || null,
    ssl_warn_days: f.ssl_warn_days || 21, runner: f.runner, interval_min: f.interval_min, max_attempts: f.max_attempts, enabled: !!f.enabled, notify: !!f.notify,
    location_id: f.location_id || null, asset_id: f.asset_id || null };
  try {
    await (f.id ? http.post(`itadmin/monitoring/checks/${f.id}`, body) : http.post('itadmin/monitoring/checks', body));
    formOpen.value = false; message.success(L('Check saved', 'Chequeo guardado')); await load();
  } catch (e) { message.error(errorOf(e)); }
}

// ---- alerts
const range = ref([dayjs().subtract(6, 'day').format('YYYY-MM-DD'), dayjs().format('YYYY-MM-DD')]);
const kind = ref('');
const events = ref([]);
const evLoading = ref(false);
const kindOpts = computed(() => [{ value: '', label: L('Every event', 'Todos los eventos') }, { value: 'alert', label: L('Problems', 'Problemas') },
  { value: 'recovery', label: L('Recoveries', 'Recuperaciones') }, { value: 'ack', label: L('Acknowledged', 'Reconocidos') }, { value: 'downtime', label: L('Downtimes', 'Mantenimientos') }]);
const kindLabel = k => ({ alert: L('Problem', 'Problema'), recovery: L('Recovery', 'Recuperación'), ack: L('Acknowledged', 'Reconocido'), downtime: L('Downtime', 'Mantenimiento') }[k] || k);
const evCols = computed(() => [
  { key: 'when', title: L('Time', 'Hora'), width: 150 }, { key: 'kind', title: L('Event', 'Evento'), width: 120 }, { key: 'state', title: L('State', 'Estado'), width: 190 },
  ...(props.locationId || props.assetId ? [] : [{ key: 'location', title: L('Location', 'Ubicación'), dataIndex: 'location', width: 140, ellipsis: true }]),
  { key: 'check', title: L('Check', 'Chequeo'), width: 220, ellipsis: true }, { key: 'output', title: L('Information', 'Información'), dataIndex: 'output', ellipsis: true },
  { key: 'user', title: L('User', 'Usuario'), dataIndex: 'user', width: 110 }, { key: 'notified', title: '✉', width: 40 },
]);
async function loadEvents() {
  evLoading.value = true;
  try { events.value = (await http.get('itadmin/monitoring/events', { ...params(), from: range.value?.[0], to: range.value?.[1], kind: kind.value || undefined })).rows; }
  catch (e) { message.error(errorOf(e)); } finally { evLoading.value = false; }
}
watch(tab, t => { if (t === 'alerts') loadEvents(); if (t === 'charts' && chartId.value && !chart.value) loadChart(); });

// ---- charts
const CW = 1000;
const CH = 260;
const chartId = ref(null);
const chartDays = ref(1);
const chart = ref(null);
const checkOpts = computed(() => sortByLabel(checks.value.map(c => ({ value: c.id, label: `${c.name} (${c.type.toUpperCase()} ${c.target})` }))));
function showChart(id) { chartId.value = id; tab.value = 'charts'; loadChart(); }
async function loadChart() {
  if (!chartId.value) return;
  try { chart.value = await http.get(`itadmin/monitoring/checks/${chartId.value}/chart`, { days: chartDays.value }); } catch (e) { message.error(errorOf(e)); }
}
const maxMs = computed(() => Math.max(10, ...(chart.value?.points || []).map(p => Number(p.ms) || 0)));
const grid = computed(() => [0, 0.25, 0.5, 0.75, 1].map(f => ({ y: 10 + (CH - 30) * (1 - f), v: Math.round(maxMs.value * f) + ' ms' })));
const xs = computed(() => {
  const p = chart.value?.points || [];
  const t0 = dayjs().subtract(chartDays.value, 'day').valueOf();
  const span = dayjs().valueOf() - t0;
  return p.map(x => 40 + ((dayjs(x.t).valueOf() - t0) / span) * (CW - 40));
});
const line = computed(() => (chart.value?.points || []).filter(p => p.ms !== null)
  .map(p => `${(40 + ((dayjs(p.t).valueOf() - dayjs().subtract(chartDays.value, 'day').valueOf()) / (chartDays.value * 86400000)) * (CW - 40)).toFixed(1)},${(10 + (CH - 30) * (1 - (Number(p.ms) || 0) / maxMs.value)).toFixed(1)}`).join(' '));
const bands = computed(() => {
  const p = chart.value?.points || [];
  const C = { 0: '#107c10', 1: '#ca5010', 2: '#d13438', 3: '#a855f7' };
  return p.map((x, i) => ({ x: xs.value[i], w: Math.max(1, (xs.value[i + 1] ?? CW) - xs.value[i]), c: C[x.state] || '#cbd5e1' }));
});

// ---- setup: agent + seed
const every = ref(5);
const command = ref('');
const agentLoc = computed(() => loc.value || props.locationId);
const agent = computed(() => (data.value?.agents || []).find(a => a.location_id === agentLoc.value));
async function install() {
  try { const r = await http.post(`itadmin/monitoring/agents/${agentLoc.value}/install`, { every: every.value }); command.value = r.command; await load(); } catch (e) { message.error(errorOf(e)); }
}
async function revoke() {
  if (!window.confirm(L('Stop the agent of this location? On its next run the PC removes its task.', '¿Detener el agente de esta ubicación? En su próxima corrida la PC borra su tarea.'))) return;
  try { await http.post(`itadmin/monitoring/agents/${agentLoc.value}/revoke`); command.value = ''; await load(); } catch (e) { message.error(errorOf(e)); }
}
async function seed() {
  try { const r = await http.post('itadmin/monitoring/seed', { location_id: agentLoc.value }); message.success(L(`${r.created} checks created`, `${r.created} chequeos creados`)); await load(); } catch (e) { message.error(errorOf(e)); }
}

// ---- new hard alerts: popup + beep; the page refreshes every 60 s
let lastEvent = null;
function beep(high) {
  try {
    const a = new (window.AudioContext || window.webkitAudioContext)();
    [0, 0.25].forEach(t => { const o = a.createOscillator(); const g = a.createGain(); o.frequency.value = high ? 880 : 520; o.connect(g); g.connect(a.destination); g.gain.value = 0.15; o.start(a.currentTime + t); o.stop(a.currentTime + t + 0.15); });
  } catch (e) { /* no sound */ }
}
async function pollEvents() {
  if (lastEvent === null || document.hidden) return;
  try {
    const r = await http.get('itadmin/monitoring/poll', { since: lastEvent, location_id: loc.value || undefined });
    lastEvent = r.last_event_id;
    if (!r.rows.length) return;
    r.rows.forEach(e => notification[e.kind === 'recovery' ? 'success' : e.state === 2 ? 'error' : 'warning']({
      message: `${e.kind === 'recovery' ? L('RECOVERY', 'RECUPERADO') : stName(e.state)}: ${e.check_name}`,
      description: `${e.location ? e.location + ' · ' : ''}${e.output || ''}`, duration: 0, placement: 'bottomRight' }));
    beep(r.rows.some(e => e.kind === 'alert'));
    load();
  } catch (e) { /* keeps trying */ }
}
let t1 = null;
let t2 = null;
onMounted(() => { load(); t1 = setInterval(load, 60000); t2 = setInterval(pollEvents, 30000); });
onUnmounted(() => { clearInterval(t1); clearInterval(t2); });
</script>

<style scoped>
.mon-pills { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 10px; }
.pill { padding: 3px 12px; border: 1px solid #cbd5e1; border-radius: 14px; color: #334155; white-space: nowrap; }
.pill.on { background: #0078d4; border-color: #0078d4; color: #fff; }
.b { display: inline-block; min-width: 18px; padding: 0 5px; margin-left: 4px; border-radius: 9px; font-size: 11px; color: #fff; text-align: center; }
.b.crit { background: #d13438; } .b.warn { background: #ca5010; } .b.unk { background: #9333ea; }
.mon-upd { margin-left: auto; color: #64748b; font-size: 12px; }
.tiles { display: grid; grid-template-columns: repeat(9, minmax(90px, 1fr)); gap: 8px; margin-bottom: 14px; }
.tile { border: 1px solid #e2e8f0; border-top: 4px solid; border-radius: 6px; padding: 8px 10px; background: #fff; cursor: pointer; }
.tile .n { font-size: 26px; font-weight: 700; line-height: 1.1; }
.tile .l { font-size: 12px; color: #475569; white-space: nowrap; }
.bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; }
:deep(.st) { display: inline-block; padding: 0 7px; border-radius: 3px; font-size: 11px; font-weight: 700; color: #fff; white-space: nowrap; }
:deep(.s0) { background: #107c10; } :deep(.s1) { background: #ca5010; } :deep(.s2) { background: #d13438; } :deep(.s3) { background: #9333ea; } :deep(.sp) { background: #94a3b8; } :deep(.soff) { background: #cbd5e1; color: #334155; }
:deep(.ty) { font-size: 10px; font-weight: 700; color: #0369a1; background: #e0f2fe; padding: 0 4px; border-radius: 3px; }
:deep(.muted), .muted { color: #64748b; }
:deep(.acts) { display: flex; gap: 10px; white-space: nowrap; }
:deep(.danger), .danger { color: #d13438; }
.kind { font-weight: 600; } .kind.alert { color: #d13438; } .kind.recovery { color: #107c10; } .kind.ack { color: #0e7490; } .kind.downtime { color: #475569; }
.chart-sum { display: flex; gap: 18px; flex-wrap: wrap; align-items: center; margin-bottom: 6px; }
.chart { width: 100%; height: 280px; border: 1px solid #e2e8f0; border-radius: 6px; background: #fff; }
.agent-on { padding: 8px 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; margin-bottom: 10px; display: flex; gap: 12px; flex-wrap: wrap; }
.cmd pre { white-space: pre-wrap; word-break: break-all; background: #0f172a; color: #e2e8f0; padding: 10px; border-radius: 6px; font-size: 12px; max-height: 160px; overflow: auto; }
.frm { display: grid; grid-template-columns: 210px 1fr; gap: 8px 12px; align-items: center; }
.frm label { white-space: nowrap; color: #334155; }
</style>
