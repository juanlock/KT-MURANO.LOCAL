<template>
  <div class="transfers">
    <DataTable :crud="crud" :columns="columns" compact-toolbar table-key="document-transfers" :row-click="openRow" :selected-key="openId">
      <template #filters>
        <a-select v-model:value="kind" allow-clear size="small" style="width: 150px" :placeholder="L('Sends and requests', 'Envíos y solicitudes')" :options="kindOptions" @change="crud.reload" />
        <a-select v-model:value="status" allow-clear size="small" style="width: 130px" :placeholder="L('Any status', 'Cualquier estado')" :options="statusOptions" @change="crud.reload" />
        <PresetRangeFilter v-model:value="range" value-format="YYYY-MM-DD" allow-all :apply-default="false" @change="crud.reload" />
      </template>
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'kind'">
          <a-tag :color="record.kind === 'send' ? 'blue' : 'purple'">{{ record.kind === 'send' ? L('Send', 'Envío') : L('Request', 'Solicitud') }}</a-tag>
        </template>
        <template v-else-if="column.key === 'recipients'">
          {{ record.recipients.length ? record.recipients.join(', ') : L('Anyone with the link', 'Cualquiera con el enlace') }}
        </template>
        <template v-else-if="column.key === 'activity'">
          <span v-if="record.kind === 'send'">{{ record.files }} {{ L('file(s)', 'archivo(s)') }} · {{ record.download_count }}{{ record.max_downloads ? '/' + record.max_downloads : '' }} {{ L('downloads', 'descargas') }}</span>
          <span v-else>{{ record.upload_count }}{{ record.max_files ? '/' + record.max_files : '' }} {{ L('received', 'recibidos') }}</span>
        </template>
        <template v-else-if="column.key === 'security'">
          <a-tooltip v-if="record.has_password" :title="L('Password', 'Contraseña')"><LockOutlined class="sec-ic" /></a-tooltip>
          <a-tooltip v-if="record.require_verification" :title="L('Email code', 'Código por correo')"><MailOutlined class="sec-ic" /></a-tooltip>
        </template>
        <template v-else-if="column.key === 'expires_at'">{{ dateTime(record.expires_at) }}</template>
        <template v-else-if="column.key === 'status'">
          <a-tag :color="statusColor(record.status)">{{ statusLabel(record.status) }}</a-tag>
        </template>
        <template v-else-if="column.key === 'created_at'">{{ dateTime(record.created_at) }}</template>
      </template>
    </DataTable>

    <DetailPanel modal :open="!!detail" :title="detail ? detail.title : ''" :modal-width="760" @close="closeDetail">
      <a-spin :spinning="loadingDetail">
        <template v-if="detail">
          <div class="d-top">
            <a-tag :color="detail.kind === 'send' ? 'blue' : 'purple'">{{ detail.kind === 'send' ? L('Send', 'Envío') : L('Request', 'Solicitud') }}</a-tag>
            <a-tag :color="statusColor(detail.status)">{{ statusLabel(detail.status) }}</a-tag>
            <span class="mut">{{ L('by', 'por') }} {{ detail.created_by_name || '—' }} · {{ dateTime(detail.created_at) }}</span>
          </div>
          <a-input-group compact class="link-row">
            <a-input :value="detail.link" readonly style="width: calc(100% - 110px)" />
            <a-button style="width: 110px" @click="copy(detail.link)"><CopyOutlined /> {{ L('Copy', 'Copiar') }}</a-button>
          </a-input-group>

          <div class="d-grid">
            <div><span class="k">{{ L('Expires', 'Vence') }}</span><span>{{ dateTime(detail.expires_at) }}</span></div>
            <div><span class="k">{{ L('Recipients', 'Destinatarios') }}</span><span>{{ detail.recipients.length ? detail.recipients.join(', ') : L('Anyone with the link', 'Cualquiera con el enlace') }}</span></div>
            <div><span class="k">{{ L('Security', 'Seguridad') }}</span><span>{{ securityText(detail) }}</span></div>
            <div v-if="detail.kind === 'send'"><span class="k">{{ L('Downloads', 'Descargas') }}</span><span>{{ detail.download_count }}{{ detail.max_downloads ? ' / ' + detail.max_downloads : '' }}</span></div>
            <div v-else><span class="k">{{ L('Received', 'Recibidos') }}</span><span>{{ detail.upload_count }}{{ detail.max_files ? ' / ' + detail.max_files : '' }} · {{ detail.folder_name || L('Uncategorised', 'Sin carpeta') }}</span></div>
            <div v-if="detail.message" class="full"><span class="k">{{ L('Message', 'Mensaje') }}</span><span class="pre">{{ detail.message }}</span></div>
          </div>

          <div class="d-actions">
            <a-button v-if="canShare && detail.status === 'active' && detail.recipients.length" :loading="busy === 'resend'" @click="act('resend')"><MailOutlined /> {{ L('Email again', 'Reenviar correo') }}</a-button>
            <a-popover v-if="canShare" trigger="click">
              <template #content>
                <a-input-number v-model:value="extendDays" :min="1" :max="maxDays" style="width: 90px" /> {{ L('days from now', 'días desde hoy') }}
                <a-button type="primary" size="small" style="margin-left: 8px" :loading="busy === 'extend'" @click="act('extend')">OK</a-button>
              </template>
              <a-button><ClockCircleOutlined /> {{ detail.status === 'active' ? L('Extend', 'Extender') : L('Reopen', 'Reabrir') }}</a-button>
            </a-popover>
            <a-popconfirm v-if="canShare && detail.status === 'active'" :title="L('Cancel this link now? Nobody will be able to use it.', '¿Cancelar este enlace ahora? Nadie podrá usarlo.')" @confirm="act('revoke')">
              <a-button danger :loading="busy === 'revoke'"><StopOutlined /> {{ L('Revoke', 'Revocar') }}</a-button>
            </a-popconfirm>
          </div>

          <template v-if="detail.kind === 'send'">
            <h3 class="sec-h">{{ L('Files', 'Archivos') }}</h3>
            <table class="mini">
              <thead><tr><th>{{ L('File', 'Archivo') }}</th><th class="n">{{ L('Size', 'Tamaño') }}</th><th class="n">{{ L('Downloads', 'Descargas') }}</th></tr></thead>
              <tbody>
                <tr v-for="it in detail.items" :key="it.id"><td :class="{ del: it.deleted }">{{ it.title }}<span v-if="it.deleted"> ({{ L('deleted', 'eliminado') }})</span></td><td class="n">{{ size(it.size) }}</td><td class="n">{{ it.download_count }}</td></tr>
              </tbody>
            </table>
          </template>

          <h3 class="sec-h">{{ L('Activity', 'Actividad') }}</h3>
          <table class="mini">
            <thead><tr><th>{{ L('When', 'Cuándo') }}</th><th>{{ L('What', 'Qué') }}</th><th>{{ L('Who', 'Quién') }}</th><th>IP</th></tr></thead>
            <tbody>
              <tr v-for="e in detail.events" :key="e.id">
                <td class="nw">{{ dateTime(e.created_at) }}</td>
                <td>{{ eventLabel(e.event) }}<span v-if="e.document || e.detail" class="mut"> · {{ e.document || e.detail }}</span></td>
                <td>{{ e.name ? e.name + ' ' : '' }}{{ e.email || '' }}</td>
                <td class="nw mut" :title="e.user_agent">{{ e.ip }}</td>
              </tr>
              <tr v-if="!detail.events.length"><td colspan="4" class="mut">{{ L('Nothing yet.', 'Nada todavía.') }}</td></tr>
            </tbody>
          </table>
        </template>
      </a-spin>
    </DetailPanel>
  </div>
</template>

<script setup>
/**
 * Document Archive -> Transfers list (2026-12-23): every send / request of the company with its status, downloads /
 * uploads and the full activity (who opened, downloaded or uploaded what, when, from which IP). Revoke, extend, email again.
 */
import { ref, computed, onMounted } from 'vue';
import { message } from 'ant-design-vue';
import { LockOutlined, MailOutlined, CopyOutlined, ClockCircleOutlined, StopOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import DetailPanel from '../../components/DetailPanel.vue';
import PresetRangeFilter from '../../components/PresetRangeFilter.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useAuthStore } from '../../stores/auth';
import { useUiStore } from '../../stores/ui';
import { useSystemContext } from '../../lib/systemContext';
import http from '../../lib/http';

const ui = useUiStore();
const L = (en, es) => (String(ui.locale || 'en').startsWith('es') ? es : en);
const auth = useAuthStore();
const canShare = computed(() => auth.can('documents_share'));
const { dateTime } = useFormat();
const { isSystem } = useSystemContext();

const kind = ref(undefined);
const status = ref(undefined);
const range = ref(null);
const maxDays = ref(30);

const kindOptions = computed(() => [{ value: 'request', label: L('Requests', 'Solicitudes') }, { value: 'send', label: L('Sends', 'Envíos') }]);
const statusOptions = computed(() => [{ value: 'active', label: L('Active', 'Activos') }, { value: 'closed', label: L('Closed', 'Cerrados') }]);

const crud = useCrudTable('documents/shares', {
  rowsKey: 'shares',
  sortField: 'created_at',
  sortType: 'desc',
  params: () => ({ kind: kind.value || '', status: status.value || '', start_date: range.value?.[0] || '', end_date: range.value?.[1] || '' }),
  select: (p) => { if (p?.rules?.max_days) maxDays.value = p.rules.max_days; return { rows: p.shares || [], total: p.totalRows || 0 }; },
});

const columns = computed(() => [
  { title: L('Type', 'Tipo'), key: 'kind', dataIndex: 'kind', width: 100, sorter: true },
  { title: L('Title', 'Título'), key: 'title', dataIndex: 'title', sorter: true, ellipsis: true },
  { title: L('Recipients', 'Destinatarios'), key: 'recipients', ellipsis: true },
  { title: L('Activity', 'Actividad'), key: 'activity', width: 200 },
  { title: '', key: 'security', width: 60 },
  { title: L('Expires', 'Vence'), key: 'expires_at', dataIndex: 'expires_at', width: 150, sorter: true },
  { title: L('Status', 'Estado'), key: 'status', width: 110 },
  { title: L('Created', 'Creado'), key: 'created_at', dataIndex: 'created_at', width: 150, sorter: true },
  ...(isSystem.value ? [{ title: L('Company', 'Compañía'), key: 'company_id', dataIndex: 'company_id', width: 90 }] : []),
]);

const STATUS = { active: ['green', 'Active', 'Activo'], expired: ['default', 'Expired', 'Vencido'], revoked: ['red', 'Revoked', 'Revocado'], used_up: ['orange', 'Limit reached', 'Límite alcanzado'] };
const statusColor = s => (STATUS[s] || STATUS.expired)[0];
const statusLabel = s => { const x = STATUS[s] || STATUS.expired; return L(x[1], x[2]); };

const EVENTS = {
  created: ['Created', 'Creado'], email_sent: ['Link emailed', 'Enlace enviado por correo'], opened: ['Opened', 'Abierto'],
  password_ok: ['Right password', 'Contraseña correcta'], password_failed: ['Wrong password', 'Contraseña incorrecta'],
  code_sent: ['Code sent', 'Código enviado'], code_refused: ['Code asked by an address not on the list', 'Código pedido por un correo que no está en la lista'],
  code_failed: ['Wrong / expired code', 'Código incorrecto / vencido'], verified: ['Email verified', 'Correo verificado'],
  downloaded: ['Downloaded', 'Descargó'], downloaded_zip: ['Downloaded all (zip)', 'Descargó todo (zip)'], uploaded: ['Uploaded', 'Subió'],
  revoked: ['Revoked', 'Revocado'], extended: ['Extended', 'Extendido'], expired_visit: ['Visited after expiry', 'Visitado ya vencido'],
};
const eventLabel = e => { const x = EVENTS[e]; return x ? L(x[0], x[1]) : e; };

function securityText(d) {
  const parts = [];
  if (d.has_password) parts.push(L('password', 'contraseña'));
  if (d.require_verification) parts.push(L('email code', 'código por correo'));
  return parts.length ? parts.join(' + ') : L('link only', 'solo el enlace');
}
function size(b) {
  const u = ['B', 'KB', 'MB', 'GB']; let i = 0; let n = Number(b) || 0;
  while (n >= 1024 && i < 3) { n /= 1024; i++; }
  return `${n.toFixed(i ? 1 : 0)} ${u[i]}`;
}
async function copy(text) {
  try { await navigator.clipboard.writeText(text); message.success(L('Link copied', 'Enlace copiado')); } catch (e) { /* manual */ }
}

const openId = ref(null);
const detail = ref(null);
const loadingDetail = ref(false);
const busy = ref('');
const extendDays = ref(7);

async function load(id) {
  loadingDetail.value = true;
  try { detail.value = (await http.get(`documents/shares/${id}`)).share; } finally { loadingDetail.value = false; }
}
function openRow(r) { openId.value = r.id; load(r.id); }
function closeDetail() { detail.value = null; openId.value = null; }

async function act(what) {
  busy.value = what;
  try {
    const id = detail.value.id;
    const r = await http.post(`documents/shares/${id}/${what}`, what === 'extend' ? { days: extendDays.value } : {});
    if (what === 'resend') message.success(L(`Emailed to ${r.emails} recipient(s).`, `Enviado a ${r.emails} destinatario(s).`));
    else message.success(L('Done.', 'Listo.'));
    await load(id);
    crud.fetchRows();
  } catch (e) {
    message.error(e?.response?.data?.message || L('Could not do it.', 'No se pudo.'));
  } finally { busy.value = ''; }
}

defineExpose({ reload: () => crud.fetchRows() });
onMounted(() => crud.fetchRows());
</script>

<style scoped>
.sec-ic { margin-right: 6px; color: #0958d9; }
.d-top { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; }
.mut { color: rgba(0, 0, 0, 0.5); }
.link-row { display: flex; margin-bottom: 12px; }
.d-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 18px; margin-bottom: 12px; }
.d-grid > div { display: flex; flex-direction: column; min-width: 0; }
.d-grid .full { grid-column: 1 / -1; }
.d-grid .k { font-size: 13px; color: rgba(0, 0, 0, 0.5); }
.pre { white-space: pre-line; }
.d-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
.sec-h { margin: 14px 0 8px; }
.mini { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.mini th, .mini td { padding: 5px 8px; border-bottom: 1px solid #f0f0f0; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 260px; }
.mini th { font-weight: 600; background: #fafafa; }
.mini .n { text-align: right; }
.mini .nw { white-space: nowrap; }
.mini .del { text-decoration: line-through; color: rgba(0, 0, 0, 0.45); }
@media (max-width: 640px) { .d-grid { grid-template-columns: 1fr; } }
</style>
