<template>
  <div class="page jelaf">
    <a-alert v-if="info && !info.login_ready" type="warning" show-icon class="mb"
      :message="L('The Jelaf login is not set on this server: the nightly import and Import now cannot run here.', 'El usuario de Jelaf no está configurado en este servidor: la importación nocturna y «Importar ahora» no pueden correr aquí.')" />
    <!-- "Actualizar todo" (the user, 2026-11-27): every report with its card's dates, one after the other, never at once. -->
    <div class="all-bar">
      <a-button type="primary" size="large" :loading="!!allRun" :disabled="!info?.login_ready || !!busy" @click="runAll"><SyncOutlined /> {{ L('Update all', 'Actualizar todo') }}</a-button>
      <span v-if="allRun" class="all-st">{{ L(`Running ${allRun.n} of ${allRun.total}: ${allRun.name}…`, `Corriendo ${allRun.n} de ${allRun.total}: ${allRun.name}…`) }}</span>
      <span v-else class="muted">{{ L('Runs the reports below one after the other, each with its dates.', 'Corre los reportes de abajo uno detrás de otro, cada uno con sus fechas.') }}</span>
    </div>
    <!-- The result of "Actualizar todo" (user, 2026-12-05): one row per report, not a single "OK". -->
    <a-card v-if="allResults.length" size="small" class="mb all-res" :title="L('Update all — result', 'Actualizar todo — resultado')">
      <template #extra><a-button size="small" type="text" @click="allResults = []">{{ L('Close', 'Cerrar') }}</a-button></template>
      <table class="res-t">
        <thead><tr><th>{{ L('Report', 'Reporte') }}</th><th>{{ L('Dates', 'Fechas') }}</th><th>{{ L('Status', 'Estado') }}</th><th class="r">{{ L('Rows', 'Filas') }}</th><th>{{ L('What it brought', 'Qué trajo') }}</th></tr></thead>
        <tbody>
          <tr v-for="x in allResults" :key="x.key">
            <td><b>{{ x.name }}</b></td>
            <td class="nowrap">{{ date(x.from) }} – {{ date(x.to) }}</td>
            <td><span :class="['st', 'st-' + x.status]">{{ statusLabel(x.status) }}</span></td>
            <td class="r">{{ x.status === 'pending' ? '' : num(x.rows) }}</td>
            <td>{{ x.status === 'pending' ? L('waiting…', 'esperando…') : x.detail }}</td>
          </tr>
        </tbody>
      </table>
    </a-card>
    <!-- Jelaf's allowed IPs (2026-12-01, SuperAdmin only): Jelaf accepts only the registered IPs; murano:ip-watch emails a change. -->
    <a-card v-if="info?.ips" size="small" class="mb ips">
      <div class="ips-h">
        <b>{{ L('IPs registered with Jelaf', 'IPs registradas en Jelaf') }}</b>
        <a-tooltip :title="L('Jelaf only accepts these IPs. Every hour production checks its own outgoing IP and DreamHost\'s; if one changes, the SuperAdmin gets an email to coordinate it with Jelaf. Only production syncs with Jelaf.', 'Jelaf solo acepta estas IPs. Cada hora producción revisa su IP de salida y la de DreamHost; si una cambia, el SuperAdmin recibe un correo para coordinarlo con Jelaf. Solo producción sincroniza con Jelaf.')"><InfoCircleOutlined class="i" /></a-tooltip>
        <span class="sp" />
        <a-button size="small" :loading="ipBusy === 'check'" @click="checkIps"><SyncOutlined /> {{ L('Check now', 'Comprobar ahora') }}</a-button>
        <a-button v-if="!ipEdit" size="small" @click="startIpEdit"><EditOutlined /> {{ L('Edit', 'Editar') }}</a-button>
        <template v-else>
          <a-button size="small" type="primary" :loading="ipBusy === 'save'" @click="saveIps">{{ L('Save', 'Guardar') }}</a-button>
          <a-button size="small" @click="ipEdit = null">{{ L('Cancel', 'Cancelar') }}</a-button>
        </template>
      </div>
      <div class="ips-rows">
        <div v-for="s in info.ips.servers" :key="s.key" class="ip-row">
          <span :class="['dot', 'dot-' + s.status]" />
          <span class="ip-srv">{{ s.name }}<span v-if="s.key === 'production'" class="tag">{{ L('main · syncs', 'principal · sincroniza') }}</span><span v-else class="tag tag-2">{{ L('standby', 'respaldo') }}</span></span>
          <span class="ip-lbl">{{ L('Registered', 'Registrada') }}</span>
          <a-input v-if="ipEdit" v-model:value="ipEdit[s.key]" size="small" style="width: 140px" />
          <code v-else>{{ s.allowed || '—' }}</code>
          <span class="ip-lbl">{{ L('Now', 'Actual') }}</span>
          <code :class="{ bad: s.status === 'changed' }">{{ s.ip || '?' }}</code>
          <span class="muted small">{{ s.checked_at ? dateTime(s.checked_at) : L('not checked yet', 'sin comprobar') }}</span>
          <span v-if="s.status === 'changed'" class="err">{{ L('Changed: coordinate it with Jelaf', 'Cambió: coordinarlo con Jelaf') }}</span>
          <span v-else-if="s.error" class="muted small">{{ L('did not answer', 'no respondió') }}</span>
        </div>
      </div>
    </a-card>
    <!-- One tab per report (user, 2026-12-02: "conviértelo en tab cada uno, así no se logra ver bien"): its import and its
         own history; "Actualizar todo" above still runs them all. -->
    <!-- Two sources (user, 2026-12-07: "crea un tab para estos nuevos módulos"): AuraSoft's reports site and Jelaf Programación. -->
    <a-segmented v-if="info?.groups?.length" v-model:value="group" class="grp" :options="groupOptions" @change="onGroup" />
    <!-- Estadísticas (user, 2026-12-15): one row per nightly update; a row opens that night's report in a modal.
         Only the reports that feed a board (the file-only ones are left out for now). -->
    <a-card v-if="group === STATS" size="small" class="stats">
      <template #title>
        <span class="hist-t">{{ L('Statistics — nightly updates', 'Estadísticas — actualizaciones nocturnas') }}</span>
        <a-tooltip :title="L('Only the reports that feed a board (since 2026-12-15 also Web sales, Excess, Cards, Cash reports, Postponed and Bus settlement); the catalog without the codes that came empty (G15, G22, GX17, GX23 are no longer asked for). Click a row to see that night report by report.', 'Solo los reportes que alimentan un tablero (desde el 15-12 también Ventas web, Excesos, Tarjetas, Informes de caja, Postergados y Liquidación de unidades); el catálogo sin los que llegaban vacíos (G15, G22, GX17 y GX23 ya no se piden). Haga clic en una fila para ver esa noche reporte por reporte.')"><InfoCircleOutlined class="i" /></a-tooltip>
      </template>
      <DataTable :crud="stats" :columns="statColumns" compact-toolbar table-key="jelaf-stats" :row-click="openDay">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'weekday'">{{ weekday(record.day) }}</template>
          <template v-else-if="column.key === 'day'">{{ date(record.day) }}</template>
          <template v-else-if="column.key === 'started_at'">{{ hm(record.started_at) }}</template>
          <template v-else-if="column.key === 'finished_at'">{{ hm(record.finished_at) }}</template>
          <template v-else-if="column.key === 'secs'"><span class="n">{{ mmss(record.secs) }}</span></template>
          <template v-else-if="column.key === 'wall_secs'"><span class="n">{{ mmss(record.wall_secs) }}</span></template>
          <template v-else-if="column.key === 'status'">
            <span class="st st-ok">{{ record.ok }}</span>
            <span v-if="record.nodata" class="st st-nodata">{{ record.nodata }}</span>
            <span v-if="record.failed" class="st st-failed">{{ record.failed }}</span>
          </template>
          <template v-else-if="column.key === 'files' || column.key === 'rows'"><span class="n">{{ num(record[column.key]) }}</span></template>
        </template>
      </DataTable>
    </a-card>
    <a-modal v-model:open="dayOpen" :title="L('Nightly update', 'Actualización nocturna') + (dayData ? ' — ' + weekday(dayData.day) + ' ' + date(dayData.day) : '')" :footer="null" width="1000px">
      <a-spin :spinning="dayLoading">
        <table v-if="dayData" class="res-t day-t">
          <thead><tr>
            <th>{{ L('Report', 'Reporte') }}</th><th>{{ L('Dates', 'Fechas') }}</th><th>{{ L('Start', 'Inicio') }}</th><th>{{ L('End', 'Fin') }}</th>
            <th class="r">{{ L('Time', 'Tiempo') }}</th><th class="r">{{ L('Files', 'Archivos') }}</th><th class="r">{{ L('Rows', 'Registros') }}</th><th>{{ L('Status', 'Estado') }}</th>
          </tr></thead>
          <tbody>
            <template v-for="x in dayData.rows" :key="x.id">
              <tr>
                <td><b>{{ x.name }}</b></td>
                <td class="nowrap">{{ date(x.date_from) }} – {{ date(x.date_to) }}</td>
                <td>{{ hm(x.started_at) }}</td><td>{{ hm(x.finished_at) }}</td>
                <td class="r n">{{ mmss(x.secs) }}</td><td class="r n">{{ num(x.files) }}</td><td class="r n">{{ num(x.rows) }}</td>
                <td><a-tooltip :title="x.message"><span :class="['st', 'st-' + x.status]">{{ statusLabel(x.status) }}</span></a-tooltip></td>
              </tr>
              <tr v-for="c in x.codes" :key="x.id + c.code" class="sub">
                <td>{{ c.name }}</td><td /><td /><td /><td class="r muted">{{ L('in the catalog', 'en el catálogo') }}</td>
                <td class="r n">{{ num(c.files) }}</td><td class="r n">{{ num(c.rows) }}</td><td />
              </tr>
            </template>
          </tbody>
          <tfoot><tr>
            <td><b>{{ L('TOTAL', 'TOTAL') }}</b></td><td />
            <td>{{ hm(dayData.total.started_at) }}</td><td>{{ hm(dayData.total.finished_at) }}</td>
            <td class="r n"><b>{{ mmss(dayData.total.secs) }}</b></td><td class="r n"><b>{{ num(dayData.total.files) }}</b></td><td class="r n"><b>{{ num(dayData.total.rows) }}</b></td><td />
          </tr></tfoot>
        </table>
      </a-spin>
    </a-modal>
    <a-tabs v-show="group !== STATS" v-model:activeKey="tab" class="rep-tabs" @change="onTab">
      <a-tab-pane v-for="r in groupReports" :key="r.key">
        <template #tab>
          <span :class="['tdot', 'dot-' + (r.last?.status || 'none')]" />{{ r.name }}
          <a-spin v-if="busy === r.key" size="small" class="tspin" />
        </template>
        <div class="rep-one">
          <div class="rep-h">
            <span class="what">{{ r.what }}</span>
            <span class="night"><ClockCircleOutlined /> <template v-if="r.bridge">{{ L('Turismo PC, daily', 'PC de Turismo, cada día') }} {{ r.at }}</template><template v-else>{{ L('every night', 'cada noche') }} {{ info.night_at }}</template></span>
          </div>
          <!-- Where it comes from in Jelaf (user, 2026-12-05): link, screen (form) and the variables Murano sends. -->
          <!-- Two sections (user, 2026-12-05: "compacto, en 2 secciones, que el historial suba"): where | what it sends. -->
          <div v-if="r.source" class="src">
            <div class="src-c">
              <div><span class="src-l">{{ L('Link', 'Link') }}</span><a v-if="r.site" :href="r.site" target="_blank" rel="noopener">{{ r.site }}</a><span v-else class="muted">{{ L('not set on this server', 'no configurado en este servidor') }}</span></div>
              <div><span class="src-l">{{ L('Form', 'Formulario') }}</span>{{ r.source.screen }}</div>
              <div class="src-api"><span class="src-l">API</span><code :title="r.source.api">{{ r.source.api }}</code></div>
            </div>
            <div class="src-c src-vars"><span class="src-l">{{ L('Variables', 'Variables') }}</span>
              <span v-for="(v, k) in r.source.vars" :key="k" class="src-v"><code>{{ k }}</code> {{ v }}</span>
            </div>
          </div>
        </div>
      </a-tab-pane>
    </a-tabs>

    <!-- History header (user, 2026-12-05): title + the report's last run beside it, its dates and Import now at the far right. -->
    <a-card v-show="group !== STATS" size="small" class="mt hist">
      <template #title>
        <div class="hist-h">
          <span class="hist-t">{{ L('History', 'Historial') + (curName ? ' — ' + curName : '') }}</span>
          <span v-if="cur" class="last">
            <template v-if="cur.last">
              <span class="lbl">{{ L('Last run', 'Última corrida') }}:</span>
              <span :class="['st', 'st-' + cur.last.status]">{{ statusLabel(cur.last.status) }}</span>
              {{ dateTime(cur.last.started_at) }} · {{ trigLabel(cur.last.trigger).toLowerCase() }}
              · {{ date(cur.last.date_from) }} – {{ date(cur.last.date_to) }} · <b>{{ num(cur.last.rows) }}</b> {{ L('rows', 'filas') }}
              <a-tooltip v-if="cur.last.status === 'failed'" :title="cur.last.message"><span class="err"> · {{ L('see error', 'ver error') }}</span></a-tooltip>
            </template>
            <span v-else class="muted">{{ L('Not run yet.', 'Todavía no se ha corrido.') }}</span>
          </span>
          <span v-if="cur && form[cur.key] && !cur.bridge" class="run">
            <template v-if="cur.dated !== false">
              <a-date-picker v-model:value="form[cur.key].from" value-format="YYYY-MM-DD" size="small" :placeholder="L('From', 'Desde')" style="width: 118px" />
              <a-date-picker v-model:value="form[cur.key].to" value-format="YYYY-MM-DD" size="small" :placeholder="L('To', 'Hasta')" style="width: 118px" />
            </template>
            <a-tooltip :title="L(`Up to ${cur.max_days} days at a time. It downloads from Jelaf and imports, like the night.`, `Hasta ${cur.max_days} días por vez. Baja de Jelaf e importa, igual que en la noche.`)">
              <a-button type="primary" size="small" :loading="busy === cur.key" :disabled="!info.login_ready || !!allRun || (!!busy && busy !== cur.key)" @click="runNow(cur)"><CloudDownloadOutlined /> {{ L('Import now', 'Importar ahora') }}</a-button>
            </a-tooltip>
          </span>
        </div>
      </template>
      <DataTable :crud="crud" :columns="columns" compact-toolbar table-key="jelaf-runs">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'started_at'">{{ dateTime(record.started_at) }}</template>
          <template v-else-if="column.key === 'report'">{{ record.report_name }}</template>
          <template v-else-if="column.key === 'trigger'">{{ trigLabel(record.trigger) + (record.trigger === 'manual' && record.user_name ? ' · ' + record.user_name : '') }}</template>
          <template v-else-if="column.key === 'date_from'"><span class="nowrap">{{ date(record.date_from) }} – {{ date(record.date_to) }}</span></template>
          <template v-else-if="column.key === 'status'"><span :class="['st', 'st-' + record.status]">{{ statusLabel(record.status) }}</span></template>
          <template v-else-if="column.key === 'rows'"><span class="n">{{ num(record.rows) }}</span></template>
          <template v-else-if="column.key === 'detail'"><a-tooltip :title="detail(record)"><span class="det">{{ detail(record) }}</span></a-tooltip></template>
          <!-- The Excel Jelaf gave (2026-12-01): one file as it is, several in a .zip. -->
          <template v-else-if="column.key === 'file'">
            <a-tooltip v-if="record.file_count" :title="record.file_count > 1 ? L(`Download the ${record.file_count} Excel files (zip)`, `Descargar los ${record.file_count} Excel (zip)`) : L('Download the Excel', 'Descargar el Excel')">
              <a-button size="small" type="text" :loading="dl === record.id" @click.stop="download(record)"><DownloadOutlined /><span v-if="record.file_count > 1" class="fc">{{ record.file_count }}</span></a-button>
            </a-tooltip>
          </template>
        </template>
      </DataTable>
    </a-card>
  </div>
</template>

<script setup>
/**
 * Integración -> Jelaf automático (2026-11-26, Turismo Cautivo): the Jelaf / AuraSoft reports Murano imports by itself every
 * night at 22:00 on the server, each one's last run, "Importar ahora" for a date range (the same import), and the history.
 * Server: TransportJelafController / App\Services\JelafSync.
 */
import { computed, onMounted, reactive, ref } from 'vue';
import { message } from 'ant-design-vue';
import dayjs from 'dayjs';
import { ClockCircleOutlined, CloudDownloadOutlined, DownloadOutlined, EditOutlined, InfoCircleOutlined, SyncOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useUiStore } from '../../stores/ui';
import http from '../../lib/http';

const ui = useUiStore();
const L = (en, es) => (String(ui.locale || 'en').startsWith('es') ? es : en);
const { date, dateTime } = useFormat();
const num = v => Number(v || 0).toLocaleString('en-US');
useBarTitle(L('Jelaf automatic', 'Jelaf automático'));

const info = ref(null);
const busy = ref('');
const yesterday = dayjs().subtract(1, 'day').format('YYYY-MM-DD');
const today = dayjs().format('YYYY-MM-DD');
const form = reactive({ production: { from: dayjs().subtract(2, 'day').format('YYYY-MM-DD'), to: today }, boarding: { from: yesterday, to: today },
  ahead: { from: today, to: dayjs().add(13, 'day').format('YYYY-MM-DD') },   // two weeks, today included
  passengers: { from: dayjs().subtract(2, 'day').format('YYYY-MM-DD'), to: dayjs().add(14, 'day').format('YYYY-MM-DD') },
  roster: { from: dayjs().subtract(7, 'day').format('YYYY-MM-DD'), to: dayjs().add(14, 'day').format('YYYY-MM-DD') },
  times: { from: today, to: today } });

const statusLabel = s => ({ ok: L('OK', 'Correcto'), nodata: L('No data', 'Sin datos'), failed: L('Failed', 'Falló'), running: L('Running', 'Corriendo'), pending: L('Pending', 'Pendiente') }[s] || s);
const detail = r => {
  const s = (typeof r.summary === 'string' ? (() => { try { return JSON.parse(r.summary); } catch (e) { return {}; } })() : r.summary) || {};
  if (r.status === 'failed') return r.message || '';
  // A catalog file's tab (2026-12-15): what each day brought.
  if (String(r.report).startsWith('catalog:')) return Object.entries(s).map(([d, v]) => `${d.length === 10 ? date(d) : d}: ${v}`).join(' · ');
  if (r.report === 'production') return L(`new ${s.new ?? 0}, changed ${s.changed ?? 0}, same ${s.same ?? 0}`, `nuevas ${s.new ?? 0}, cambiadas ${s.changed ?? 0}, iguales ${s.same ?? 0}`);
  if (r.report === 'passengers') return L(`${num(s.rows)} tickets with their document (new ${num(s.new)})`, `${num(s.rows)} pasajes con su documento (nuevos ${num(s.new)})`);
  if (r.report === 'ahead') return L(`${s.days ?? 0} days, ${num(s.tickets)} tickets sold so far, ${s.departures ?? 0} departures`, `${s.days ?? 0} días, ${num(s.tickets)} pasajes vendidos a hoy, ${s.departures ?? 0} salidas`);
  if (r.report === 'roster') return L(`${num(s.departures)} departures, ${s.buses ?? 0} buses (new ${s.new ?? 0}, changed ${s.changed ?? 0}, removed ${s.removed ?? 0}), ${s.no_driver ?? 0} without pilot`,
    `${num(s.departures)} salidas, ${s.buses ?? 0} buses (nuevas ${s.new ?? 0}, cambiadas ${s.changed ?? 0}, quitadas ${s.removed ?? 0}), ${s.no_driver ?? 0} sin piloto`);
  if (r.report === 'times') return L(`${s.routes ?? 0} routes (new ${s.new ?? 0}, changed ${s.changed ?? 0})`, `${s.routes ?? 0} rutas (nuevas ${s.new ?? 0}, cambiadas ${s.changed ?? 0})`);
  if (r.report === 'boarding') return L(`${s.days ?? 0} days, ${s.departures ?? 0} departures, ${s.no_show ?? 0} not boarded, S/ ${num(s.amount)}`,
    `${s.days ?? 0} días, ${s.departures ?? 0} salidas, ${s.no_show ?? 0} no embarcados, S/ ${num(s.amount)}`);
  return r.message || '';
};

// The tab = the report whose import and history are shown (remembered in this browser).
const TAB_KEY = 'jelaf_tab';
const tab = ref((() => { try { return localStorage.getItem(TAB_KEY) || 'production'; } catch (e) { return 'production'; } })());
const GROUP_KEY = 'jelaf_group';
const group = ref((() => { try { return localStorage.getItem(GROUP_KEY) || 'aurasoft'; } catch (e) { return 'aurasoft'; } })());
const groupOf = k => (info.value?.groups || []).find(g => g.reports.includes(k))?.key;
const groupReports = computed(() => {
  const g = (info.value?.groups || []).find(x => x.key === group.value);
  return (info.value?.reports || []).filter(r => !g || g.reports.includes(r.key));
});
// The Estadísticas tab (2026-12-15) sits beside the two sources in the same bar.
const STATS = 'stats';
const groupOptions = computed(() => [...(info.value?.groups || []).map(g => ({ value: g.key, label: g.name })), { value: STATS, label: L('Statistics', 'Estadísticas') }]);
const stats = useCrudTable('transport/jelaf/stats', { rowsKey: 'rows', sortField: 'day', sortType: 'desc', limit: 20 });
const statColumns = computed(() => [
  { title: L('Day', 'Día'), key: 'weekday', width: 100 },
  { title: L('Date', 'Fecha'), key: 'day', dataIndex: 'day', sorter: true, width: 110 },
  { title: L('Start', 'Inicio'), key: 'started_at', width: 80 },
  { title: L('End', 'Fin'), key: 'finished_at', width: 80 },
  { title: L('Import time', 'Tiempo de importación'), key: 'secs', dataIndex: 'secs', sorter: true, width: 160, align: 'right' },
  { title: L('Start to end', 'De inicio a fin'), key: 'wall_secs', dataIndex: 'wall_secs', sorter: true, width: 130, align: 'right' },
  { title: L('Reports', 'Reportes'), key: 'reports', dataIndex: 'reports', width: 90, align: 'right' },
  { title: L('OK / no data / failed', 'Correctos / sin datos / fallos'), key: 'status', width: 210 },
  { title: L('Files', 'Archivos'), key: 'files', dataIndex: 'files', sorter: true, width: 90, align: 'right' },
  { title: L('Rows', 'Registros'), key: 'rows', dataIndex: 'rows', sorter: true, width: 110, align: 'right' },
]);
const WD = { en: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], es: ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'] };
const weekday = d => (d ? L(WD.en, WD.es)[dayjs(d).day()] : '');
const hm = t => (t ? String(t).slice(11, 16) : '');
const mmss = s => { s = Number(s || 0); const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0'); };
const dayOpen = ref(false);
const dayLoading = ref(false);
const dayData = ref(null);
async function openDay(r) {
  dayOpen.value = true; dayLoading.value = true; dayData.value = null;
  try { dayData.value = await http.get(`transport/jelaf/stats/${r.day}`); } catch (e) { message.error(L('Could not load.', 'No se pudo cargar.')); } finally { dayLoading.value = false; }
}
function onGroup(g) {
  try { localStorage.setItem(GROUP_KEY, g); } catch (e) { /* storage off */ }
  if (g === STATS) { stats.fetchRows(); return; }
  const first = groupReports.value[0]?.key;
  if (first && groupOf(tab.value) !== g) { tab.value = first; onTab(first); }
}
const cur = computed(() => (info.value?.reports || []).find(r => r.key === tab.value) || null);
const curName = computed(() => cur.value?.name || '');
function onTab(k) {
  try { localStorage.setItem(TAB_KEY, k); } catch (e) { /* storage off */ }
  crud.reload();
}
const crud = useCrudTable('transport/jelaf/runs', { rowsKey: 'rows', sortField: 'started_at', sortType: 'desc', limit: 20, params: () => ({ report: tab.value }) });
const columns = computed(() => [
  { title: L('When', 'Cuándo'), key: 'started_at', dataIndex: 'started_at', sorter: true, width: 140 },
  { title: L('Report', 'Reporte'), key: 'report', dataIndex: 'report', sorter: true, width: 220 },
  { title: L('How', 'Cómo'), key: 'trigger', dataIndex: 'trigger', width: 190, ellipsis: { showTitle: true } },
  { title: L('Dates', 'Fechas'), key: 'date_from', dataIndex: 'date_from', sorter: true, width: 180 },
  { title: L('Status', 'Estado'), key: 'status', dataIndex: 'status', sorter: true, width: 100 },
  { title: L('Rows', 'Filas'), key: 'rows', dataIndex: 'rows', sorter: true, width: 80, align: 'right' },
  { title: L('What it brought', 'Qué trajo'), key: 'detail', dataIndex: 'summary', ellipsis: { showTitle: false } },
  { title: 'Excel', key: 'file', width: 70, align: 'center' },
]);
const dl = ref(null);
async function download(r) {
  dl.value = r.id;
  try {
    const name = r.file_count > 1 ? `Jelaf ${r.report_name} ${r.date_from}_${r.date_to}.zip` : `Jelaf ${r.report_name} ${r.date_from}_${r.date_to}.${String(r.report).startsWith('bridge:') ? 'json' : 'xlsx'}`;
    await http.download(`transport/jelaf/runs/${r.id}/download?report=${encodeURIComponent(r.report)}`, name);
  } catch (e) { message.error(L('The file could not be downloaded.', 'No se pudo descargar el archivo.')); } finally { dl.value = null; }
}

// How a run started: by hand, the nightly import, or Turismo's PC (Puente Jelaf, 2026-12-16).
function trigLabel(t) { return t === 'manual' ? L('By hand', 'A mano') : t === 'bridge' ? L('Turismo PC', 'PC Turismo') : L('Night', 'Noche'); }

async function load() {
  info.value = await http.get('transport/jelaf');
  // Every report can be imported by hand (2026-12-15): the ones without their own default take yesterday and today.
  (info.value?.reports || []).forEach(r => { if (!form[r.key]) form[r.key] = { from: yesterday, to: today }; });
  if (group.value !== STATS) group.value = groupOf(tab.value) || group.value;   // the group of the remembered report
}
async function runNow(r) {
  const f = form[r.key];
  if (!f.from || !f.to) { message.warning(L('Pick the dates.', 'Elija las fechas.')); return; }
  busy.value = r.key;
  try {
    const res = await http.post('transport/jelaf/run', { report: r.key, from: f.from, to: f.to });
    const run = res.run || {};
    run.status === 'failed' ? message.error(run.message || L('Failed.', 'Falló.')) : message.success(L(`Done: ${num(run.rows)} rows.`, `Listo: ${num(run.rows)} filas.`));
    await load();
    crud.reload();
  } catch (e) {
    message.error(e?.data?.message || L('Could not run.', 'No se pudo correr.'));
  } finally { busy.value = ''; }
}
// Every report, one after the other (each waits for the one before; the server also refuses two Jelaf imports at once).
const allRun = ref(null);
const allResults = ref([]);
async function runAll() {
  const reps = (info.value?.reports || []).filter(r => !r.bridge);   // the Puente's come only from Turismo's PC
  const results = [];
  allResults.value = reps.map(r => ({ key: r.key, name: r.name, from: form[r.key]?.from, to: form[r.key]?.to, status: 'pending', rows: 0, detail: '' }));
  for (let i = 0; i < reps.length; i++) {
    const r = reps[i];
    const f = form[r.key];
    const row = allResults.value[i];
    if (!f?.from || !f?.to) { Object.assign(row, { status: 'failed', detail: L('No dates.', 'Sin fechas.') }); continue; }
    allRun.value = { n: i + 1, total: reps.length, name: r.name };
    row.status = 'running';
    busy.value = r.key;
    tab.value = r.key;   // follow the report that is running
    group.value = groupOf(r.key) || group.value;
    try {
      const run = (await http.post('transport/jelaf/run', { report: r.key, from: f.from, to: f.to })).run || {};
      results.push([r.name, run.status, run.rows]);
      Object.assign(row, { status: run.status || 'ok', rows: run.rows || 0, detail: detail({ ...run, report: r.key }) });
    } catch (e) {
      results.push([r.name, 'failed', 0]);
      Object.assign(row, { status: 'failed', detail: e?.data?.message || L('could not run.', 'no se pudo correr.') });
    }
    await load();
    crud.reload();
  }
  busy.value = '';
  allRun.value = null;
  const bad = results.filter(x => x[1] === 'failed').length;
  (bad ? message.warning : message.success)(L(`Update all finished: ${results.length - bad} of ${results.length} reports OK.`,
    `Actualizar todo terminó: ${results.length - bad} de ${results.length} reportes correctos.`), 6);
}
// Jelaf's allowed IPs (SuperAdmin).
const ipBusy = ref('');
const ipEdit = ref(null);
function startIpEdit() {
  ipEdit.value = Object.fromEntries((info.value?.ips?.servers || []).map(s => [s.key, s.allowed || '']));
}
async function checkIps() {
  ipBusy.value = 'check';
  try { info.value.ips = (await http.post('transport/jelaf/ips/check')).ips; } catch (e) { message.error(e?.data?.message || L('Could not check.', 'No se pudo comprobar.')); } finally { ipBusy.value = ''; }
}
async function saveIps() {
  ipBusy.value = 'save';
  try {
    info.value.ips = (await http.put('transport/jelaf/ips', { production: ipEdit.value.production || null, secondary: ipEdit.value.secondary || null })).ips;
    ipEdit.value = null;
    message.success(L('Saved.', 'Guardado.'));
  } catch (e) { message.error(e?.data?.message || L('Could not save.', 'No se pudo guardar.')); } finally { ipBusy.value = ''; }
}
onMounted(() => { load(); crud.fetchRows(); if (group.value === STATS) stats.fetchRows(); });
</script>

<style scoped>
.mb { margin-bottom: 10px; }
.mt { margin-top: 12px; }
.cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(420px, 1fr)); gap: 10px; }
.rep-h { display: flex; justify-content: space-between; align-items: baseline; }
.hist-h { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; font-weight: normal; }
.hist-t { font-weight: 600; }
.hist-h .last { font-size: 12px; color: #475467; white-space: normal; }
.hist-h .run { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; }
.src { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr); gap: 4px 16px; margin: 4px 0 6px; padding: 4px 10px; border-radius: 6px; background: color-mix(in srgb, var(--kt-primary) 6%, #fff); font-size: 11.5px; line-height: 1.5; }
@media (max-width: 900px) { .src { grid-template-columns: 1fr; } }
.src-c { min-width: 0; }
.src-c > div { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.src-l { display: inline-block; min-width: 70px; font-weight: 700; color: var(--kt-primary); }
.src-vars { display: flex; flex-wrap: wrap; align-items: baseline; column-gap: 10px; }
.src-vars .src-l { min-width: 0; margin-right: 2px; }
.src-v { white-space: nowrap; }
.src code { font-size: 11px; }
.res-t { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.res-t th { text-align: left; font-size: 11px; color: var(--kt-primary); padding: 4px 8px; border-bottom: 1px solid #e1e4e8; }
.res-t td { padding: 4px 8px; border-bottom: 1px solid #f0f1f3; }
.res-t .r { text-align: right; }
.night { font-size: 12px; color: var(--ant-color-text-secondary, #888); }
.what { font-size: 12px; color: var(--ant-color-text-secondary, #666); margin: 4px 0 8px; }
.last { font-size: 12.5px; margin-bottom: 8px; }
.muted { color: var(--ant-color-text-tertiary, #aaa); }
.err { color: #cf1322; font-size: 12px; margin-top: 2px; }
.run { display: flex; gap: 6px; align-items: center; flex-wrap: nowrap; margin-top: auto; }
.i { color: var(--ant-color-text-secondary, #888); cursor: help; }
.st { display: inline-block; padding: 0 6px; border-radius: 3px; font-size: 11.5px; font-weight: 600; margin-right: 4px; }
.st-ok { background: #f6ffed; color: #389e0d; }
.st-nodata { background: #fffbe6; color: #d48806; }
.st-failed { background: #fff1f0; color: #cf1322; }
.st-running { background: #e6f4ff; color: #1677ff; }
.n { font-variant-numeric: tabular-nums; }
.nowrap { white-space: nowrap; }
.det { font-size: 12px; }
.all-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
.all-st { font-weight: 600; color: #1677ff; }
.rep { display: flex; flex-direction: column; }
.ips-h { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
.ips-h .sp { flex: 1; }
.ips-rows { display: flex; flex-direction: column; gap: 4px; font-size: 12.5px; }
.ip-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.ip-srv { min-width: 260px; font-weight: 600; }
.ip-lbl { color: var(--ant-color-text-secondary, #888); }
.tag { margin-left: 6px; font-size: 11px; font-weight: 600; padding: 0 6px; border-radius: 3px; background: #e6f4ff; color: #1677ff; }
.tag-2 { background: #f5f5f5; color: #8c8c8c; }
.dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
.dot-ok { background: #52c41a; }
.dot-changed { background: #cf1322; }
.dot-unknown { background: #d9d9d9; }
code.bad { color: #cf1322; font-weight: 700; }
.small { font-size: 11.5px; }
.rep-tabs :deep(.ant-tabs-nav) { margin-bottom: 8px; }
/* Every report tab visible, wrapping to a second row instead of the "..." menu (user, 2026-12-10). */
.rep-tabs :deep(.ant-tabs-nav-wrap) { overflow: visible !important; white-space: normal; }
.rep-tabs :deep(.ant-tabs-nav-list) { flex-wrap: wrap; transform: none !important; row-gap: 2px; }
.rep-tabs :deep(.ant-tabs-nav-list .ant-tabs-tab) { margin: 0 14px 0 0 !important; }
.rep-tabs :deep(.ant-tabs-nav-operations) { display: none !important; }
.rep-tabs :deep(.ant-tabs-ink-bar) { display: none; }
.rep-tabs :deep(.ant-tabs-tab-active) { border-bottom: 2px solid var(--kt-primary); }
.grp { margin-bottom: 6px; font-weight: 600; }
/* Every row on ONE line (the user's convention, 2026-12-02): a long text ends in "…", whole on hover. */
:deep(.ant-table-tbody > tr > td), :deep(.ant-table-thead > tr > th) { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.rep-one { padding: 10px 12px; border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; background: var(--ant-color-bg-container, #fff); }
.rep-one .rep-h { gap: 12px; }
.rep-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 6px; }
.rep-row .last { margin-bottom: 0; }
.lbl { color: var(--ant-color-text-secondary, #888); margin-right: 4px; }
.tdot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 6px; vertical-align: middle; background: #d9d9d9; }
.tdot.dot-ok { background: #52c41a; }
.tdot.dot-nodata { background: #faad14; }
.tdot.dot-failed { background: #cf1322; }
.tdot.dot-running { background: #1677ff; }
.tspin { margin-left: 6px; }
.stats .i { margin-left: 6px; }
.day-t td, .day-t th { white-space: nowrap; }
.day-t tr.sub td { font-size: 11.5px; color: #667085; padding-left: 22px; }
.day-t tfoot td { border-top: 2px solid #d0d5dd; background: #fffbe6; }
</style>
