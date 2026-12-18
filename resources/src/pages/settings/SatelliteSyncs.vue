<template>
  <!-- SuperAdmin -> Satellite sync (user, 2026-12-09): one tab per satellite (only when there is more than one), its state
       on top and its syncs in our standard table. 4+ days without syncing = email to the SuperAdmin (the cron, 08:00). -->
  <div class="page">
    <PageHeader :title="tx('Satellite sync', 'Sincronización de satélites')" :breadcrumb="[tx('SuperAdmin', 'SuperAdmin'), tx('Satellite sync', 'Sincronización de satélites')]" />
    <a-spin :spinning="loading && !sats.length">
      <a-empty v-if="!loading && !sats.length" :description="emptyText" />
      <template v-else-if="sel">
        <a-tabs v-if="sats.length > 1" v-model:activeKey="selId" size="small" @change="onTab">
          <a-tab-pane v-for="s in sats" :key="s.key">
            <template #tab><span class="dot" :class="stateOf(s).cls"></span>{{ tabName(s) }}</template>
          </a-tab-pane>
        </a-tabs>
        <h3 v-else class="sec-h one-title"><span class="dot" :class="stateOf(sel).cls"></span>{{ tabName(sel) }}</h3>
        <p v-if="isBridge" class="bridge-note">{{ tx('A Turismo PC that downloads the Jelaf reports our account cannot reach and uploads them to Murano (it is not a copy of Murano: each row is one report and day).', 'PC de Turismo que baja de Jelaf los reportes a los que nuestra cuenta no llega y los sube a Murano (no es una copia de Murano: cada fila es un reporte de un día).') }}</p>

        <!-- State: centred cards in soft tints (convention), each with its helper. -->
        <div class="cards">
          <div class="card" :class="stateOf(sel).cls">
            <div class="lbl">{{ tx('State', 'Estado') }}</div>
            <div class="big">{{ stateOf(sel).label }}</div>
            <div class="hint">{{ tx(`Email to the SuperAdmin after ${staleDays} days without syncing`, `Correo al SuperAdmin a los ${staleDays} días sin sincronizar`) }}</div>
          </div>
          <div class="card" :class="sel.stale ? 't-red' : 't-blue'">
            <div class="lbl">{{ tx('Last sync', 'Última sincronización') }}</div>
            <div class="big">{{ sel.last_sync_at ? ago(sel.last_sync_at) : tx('Never', 'Nunca') }}</div>
            <div class="hint">{{ sel.last_sync_at ? fmt(sel.last_sync_at) : '—' }}</div>
          </div>
          <div class="card" :class="sel.today_errors ? 't-red' : 't-green'">
            <div class="lbl">{{ tx('Last 24 h', 'Últimas 24 h') }}</div>
            <div class="big">{{ sel.today }}</div>
            <div class="hint">{{ sel.today_errors ? tx(`${sel.today_errors} with error`, `${sel.today_errors} con error`) : tx('syncs, none with error', 'sincronizaciones, ninguna con error') }}</div>
          </div>
          <div v-if="isBridge" class="card t-teal">
            <div class="lbl">{{ tx('Rows uploaded, 24 h', 'Filas subidas, 24 h') }}</div>
            <div class="big">{{ (sel.today_rows || 0).toLocaleString() }}</div>
            <div class="hint">{{ tx('rows of the reports it sent', 'filas de los reportes que envió') }}</div>
          </div>
          <div v-else class="card" :class="sel.pending ? 't-amber' : 't-teal'">
            <div class="lbl">{{ tx('Pending to send', 'Pendientes de enviar') }}</div>
            <div class="big">{{ sel.pending }}</div>
            <div class="hint">{{ tx('changes waiting in the satellite (last sync)', 'cambios esperando en el satélite (última sincronización)') }}</div>
          </div>
          <div v-if="isBridge" class="card t-purple">
            <div class="lbl">{{ tx('Version · PC', 'Versión · PC') }}</div>
            <div class="big mono" :title="sel.version ? '' : tx('The PC still runs a bridge script from before it reported its version; it shows once the new one is installed.', 'La PC aún corre un puente anterior a que reportara su versión; aparece al instalar el nuevo.')">{{ sel.version || tx('previous', 'anterior') }}</div>
            <div class="hint">{{ sel.last_pc || '—' }}<template v-if="sel.last_seen_at"> · {{ tx('seen', 'visto') }} {{ ago(sel.last_seen_at) }}</template></div>
          </div>
          <div v-else class="card t-purple">
            <div class="lbl">{{ tx('Version · IP', 'Versión · IP') }}</div>
            <div class="big mono">{{ sel.version || '—' }}</div>
            <div class="hint">{{ sel.last_ip || '—' }}<template v-if="sel.permit_expires_at"> · {{ tx('permit until', 'permiso hasta') }} {{ fmtDay(sel.permit_expires_at) }}</template></div>
          </div>
        </div>

        <DataTable :crud="crud" :columns="columns" compact-toolbar>
          <template #filters>
            <PresetRangeFilter v-model:value="range" value-format="YYYY-MM-DD" allow-all @change="crud.reload" />
            <a-select v-model:value="status" :options="statusOptions" allow-clear :placeholder="tx('Result', 'Resultado')" style="width: 160px" @change="crud.reload" />
          </template>
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'when'">{{ fmt(record.created_at) }}</template>
            <template v-else-if="column.key === 'status'"><a-tag :color="STATUS[record.status]?.[2] || 'default'">{{ statusLabel(record.status) }}</a-tag></template>
            <template v-else-if="column.key === 'errors'"><span :class="{ bad: record.errors }">{{ record.errors }}</span></template>
            <template v-else-if="column.key === 'ms'">{{ secs(record.ms) }}</template>
            <template v-else-if="column.key === 'tables'"><span :title="record.tables_detail || ''">{{ record.tables || 0 }}</span></template>
            <template v-else-if="column.key === 'del'"><span :class="{ bad: record.deleted }">{{ record.deleted || 0 }}</span></template>
            <template v-else-if="column.key === 'day'">{{ fmtDay(record.day) }}</template>
            <template v-else-if="column.key === 'report'"><span :title="record.code">{{ record.report_name }}</span></template>
            <template v-else-if="column.key === 'rows'">{{ (record.rows || 0).toLocaleString() }}</template>
            <template v-else-if="column.key === 'message'"><span :title="record.message">{{ record.message || '—' }}</span></template>
          </template>
        </DataTable>
      </template>
    </a-spin>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import PageHeader from '../../components/PageHeader.vue';
import PresetRangeFilter from '../../components/PresetRangeFilter.vue';
import DataTable from '../../components/DataTable.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useListState } from '../../composables/useListState';
import { useUiStore } from '../../stores/ui';
import { useAuthStore } from '../../stores/auth';
import { sortByLabel } from '../../lib/filterOptions';

const ui = useUiStore();
const auth = useAuthStore();
const tx = (en, es) => (ui.locale === 'es' ? es : en);
const dayFmt = computed(() => auth.user?.date_format || 'DD-MM-YYYY');
const fmt = v => (v ? dayjs(v).format(dayFmt.value + ' HH:mm') : '');
const fmtDay = v => (v ? dayjs(v).format(dayFmt.value) : '');
const secs = ms => (ms >= 1000 ? (ms / 1000).toFixed(1) + ' s' : (ms || 0) + ' ms');
function ago(v) {
  const m = dayjs().diff(dayjs(v), 'minute');
  if (m < 60) return tx(`${m} min ago`, `hace ${m} min`);
  const h = Math.floor(m / 60);
  if (h < 48) return tx(`${h} h ago`, `hace ${h} h`);
  return tx(`${Math.floor(h / 24)} days ago`, `hace ${Math.floor(h / 24)} días`);
}

const sats = ref([]);
const staleDays = ref(4);
const loading = ref(false);
const selId = ref(null);
const sel = computed(() => sats.value.find(s => s.key === selId.value) || null);
// Satellites (a copy of Murano) and, since 2026-12-18, Turismo's Jelaf bridge PCs -- one tab each.
const isBridge = computed(() => sel.value?.kind === 'bridge');
const tabName = s => (s.kind === 'bridge' ? `${s.company_name} · ${tx('Jelaf bridge', 'Puente Jelaf')}: ${s.name}` : s.company_name);
// Every satellite, whatever company is picked in the top bar (user, 2026-12-09).
const emptyText = computed(() => tx('No local servers (satellites) yet: Companies → Local server.', 'Aún no hay servidores locales (satélites): Compañías → Servidor local.'));

// ok | warning | error | refused (SatelliteSync), with the tag colour.
const STATUS = { ok: ['Correct', 'Correcta', 'green'], warning: ['With warnings', 'Con avisos', 'orange'], error: ['Error', 'Error', 'red'], refused: ['Refused', 'Rechazada', 'red'], failed: ['Failed', 'Falló', 'red'] };
const statusLabel = s => (STATUS[s] ? tx(STATUS[s][0], STATUS[s][1]) : s);
const statusOptions = computed(() => sortByLabel((isBridge.value ? ['ok', 'failed'] : ['ok', 'warning', 'error', 'refused']).map(k => ({ value: k, label: statusLabel(k) }))));
function stateOf(s) {
  if (s.status === 'revoked') return { cls: 't-grey', label: tx('Revoked', 'Revocado') };
  if (s.status !== 'active') return { cls: 't-grey', label: tx('Not active yet', 'Aún no activo') };
  if (s.stale) return { cls: 't-red', label: tx(`${s.days} days without syncing`, `${s.days} días sin sincronizar`) };
  if (['error', 'refused'].includes(s.last_status)) return { cls: 't-amber', label: tx('Last sync with error', 'Última con error') };
  return { cls: 't-green', label: tx('Up to date', 'Al día') };
}

const range = ref([dayjs().subtract(6, 'day').format('YYYY-MM-DD'), dayjs().format('YYYY-MM-DD')]);
const status = ref(undefined);
const crud = useCrudTable(() => (isBridge.value ? `satellite-syncs/bridge/${sel.value.id}` : `satellite-syncs/${sel.value?.id || 0}`), {
  rowsKey: 'rows',
  limit: 50,
  sortField: 'created_at',
  params: () => ({ from: range.value?.[0] || '', to: range.value?.[1] || '', ...(status.value ? { status: status.value } : {}) }),
});
useListState('satellite-syncs', { range, status, selId }, crud);

// dataIndex = the column the server sorts by (SatelliteSyncsController::SORTABLE).
// "Nuevos / Cambiados / Borrados / Tablas" (user, 2026-12-18): what each sync brought; Tablas shows which on hover.
const BRIDGE_COLUMNS = () => [
  { title: tx('When', 'Fecha'), key: 'when', dataIndex: 'created_at', width: 140, sorter: true },
  { title: tx('Result', 'Resultado'), key: 'status', dataIndex: 'status', width: 120, sorter: true },
  { title: tx('Report', 'Reporte'), key: 'report', dataIndex: 'report', width: 240, sorter: true },
  { title: tx('Day', 'Día'), key: 'day', dataIndex: 'day', width: 110, sorter: true },
  { title: tx('Rows', 'Filas'), key: 'rows', dataIndex: 'rows', width: 90, sorter: true, align: 'right' },
  { title: tx('Files', 'Archivos'), dataIndex: 'files', width: 90, sorter: true, align: 'right' },
  { title: tx('Message', 'Mensaje'), key: 'message', dataIndex: 'message', ellipsis: true },
];
const columns = computed(() => isBridge.value ? BRIDGE_COLUMNS() : [
  { title: tx('When', 'Fecha'), key: 'when', dataIndex: 'created_at', width: 140, sorter: true },
  { title: tx('Result', 'Resultado'), key: 'status', dataIndex: 'status', width: 120, sorter: true },
  { title: tx('Received', 'Recibidos'), dataIndex: 'received', width: 90, sorter: true, align: 'right' },
  { title: tx('New', 'Nuevos'), dataIndex: 'inserted', width: 80, sorter: true, align: 'right' },
  { title: tx('Changed', 'Cambiados'), dataIndex: 'updated', width: 95, sorter: true, align: 'right' },
  { title: tx('Deleted', 'Borrados'), key: 'del', dataIndex: 'deleted', width: 90, sorter: true, align: 'right' },
  { title: tx('Tables', 'Tablas'), key: 'tables', dataIndex: 'tables', width: 75, sorter: true, align: 'right' },
  { title: tx('Applied', 'Aplicados'), dataIndex: 'applied', width: 90, sorter: true, align: 'right' },
  { title: tx('Skipped', 'Omitidos'), dataIndex: 'skipped', width: 90, sorter: true, align: 'right' },
  { title: tx('Errors', 'Errores'), key: 'errors', dataIndex: 'errors', width: 80, sorter: true, align: 'right' },
  { title: tx('Pending', 'Pendientes'), dataIndex: 'pending', width: 95, sorter: true, align: 'right' },
  { title: tx('Duration', 'Duración'), key: 'ms', dataIndex: 'ms', width: 90, sorter: true, align: 'right' },
  { title: 'IP', dataIndex: 'ip', width: 130, sorter: true },
  { title: tx('Version', 'Versión'), dataIndex: 'version', width: 100, sorter: true },
  { title: tx('Message', 'Mensaje'), key: 'message', dataIndex: 'message', ellipsis: true },
]);

async function load() {
  loading.value = true;
  try {
    const data = (await http.get('satellite-syncs')) || {};   // http.get answers the payload itself
    sats.value = [...(data.satellites || []), ...(data.bridges || [])];
    staleDays.value = data.stale_days || 4;
    if (!sats.value.some(s => s.key === selId.value)) selId.value = sats.value[0]?.key ?? null;
    if (selId.value) crud.reload();
  } catch (e) {
    // Never an empty screen that hides an error (2026-12-09: "no local servers" was really a failed load).
    message.error(e?.data?.message || tx('Could not load the satellites.', 'No se pudieron cargar los satélites.'));
  } finally {
    loading.value = false;
  }
}
function onTab() { status.value = undefined; crud.reload(); }
onMounted(load);
</script>

<style scoped>
.one-title { display: flex; align-items: center; gap: 8px; }
.dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-inline-end: 6px; background: #bfbfbf; }
.dot.t-green { background: #52c41a; } .dot.t-red { background: #f5222d; } .dot.t-amber { background: #faad14; }
.cards { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin: 4px 0 12px; }
@media (max-width: 900px) { .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.card { border: 1px solid #f0f0f0; border-radius: 8px; padding: 10px 12px; text-align: center; min-width: 0; }
.lbl { font-size: 13px; font-weight: 600; }
.big { font-size: 22px; font-weight: 700; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.big.mono { font-family: SFMono-Regular, Consolas, monospace; font-size: 18px; }
.hint { font-size: 13px; opacity: 0.8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
/* The "Ventas" tab tints: almost transparent, the text in the hue's dark tone, no side lines. */
.t-green { background: #f6ffed; color: #389e0d; } .t-red { background: #fff1f0; color: #cf1322; }
.t-amber { background: #fffbe6; color: #ad6800; } .t-blue { background: #e6f4ff; color: #0958d9; }
.t-teal { background: #e6fffb; color: #08979c; } .t-purple { background: #f9f0ff; color: #531dab; }
.t-grey { background: #fafafa; color: #595959; }
.bad { color: #cf1322; font-weight: 600; }
.bridge-note { margin: -4px 0 8px; font-size: 13px; opacity: 0.8; }
</style>
