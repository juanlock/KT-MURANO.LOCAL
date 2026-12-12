<template>
  <div class="page">
    <!-- IT Admin -> Passwords (2026-11-29, from HTD-IT's vault): never a password in the list; revealing one is logged. -->
    <a-alert v-if="!loaded || denied" :type="denied ? 'warning' : 'info'" show-icon :message="denied ? L('Only whoever has the passwords vault permission opens it (the company\'s IT Admin).', 'Solo quien tiene el permiso de la bóveda abre esta pantalla (el IT Admin de la compañía).') : L('Loading…', 'Cargando…')" />
    <template v-else>
      <div class="vt-tabs">
        <a class="vt-tab" :class="{ on: tab === 'list' }" @click="tab = 'list'">{{ L('Entries', 'Entradas') }}</a>
        <a class="vt-tab" :class="{ on: tab === 'log' }" @click="openLog">{{ L('Access log', 'Registro de accesos') }}</a>
      </div>
      <a-row v-if="tab === 'list'" :gutter="12">
        <a-col :xs="24" :xl="form.open && !isPhone ? 12 : 24">
          <DataTable :crud="crud" :columns="columns">
            <template #filters>
              <a-select v-model:value="filters.category" allow-clear :placeholder="L('Category', 'Categoría')" :options="catOptions" style="width: 160px" @change="crud.reload()" />
              <a-select v-model:value="filters.location_id" allow-clear :placeholder="L('Location', 'Ubicación')" :options="locOptions" style="width: 160px" @change="crud.reload()" />
              <a-button type="primary" @click="openForm()"><PlusOutlined /> {{ L('Add new', 'Agregar nuevo') }}</a-button>
            </template>
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'name'">
                <a @click="openForm(record)"><b>{{ record.name }}</b></a>
                <div class="vt-muted">{{ record.category }}{{ record.url ? ' · ' + record.url : '' }}</div>
              </template>
              <template v-else-if="column.key === 'username'"><span class="vt-mono">{{ record.username }}</span></template>
              <template v-else-if="column.key === 'secret'">
                <span v-if="shown[record.id]" class="vt-mono vt-shown">{{ shown[record.id].password || '—' }}</span>
                <span v-else class="vt-dots">{{ record.has_password ? '••••••••' : '' }}</span>
                <a-space size="small" style="margin-left: 6px">
                  <a-tooltip :title="L('Reveal (logged)', 'Revelar (queda registrado)')"><a @click="reveal(record)"><EyeOutlined /></a></a-tooltip>
                  <a-tooltip v-if="shown[record.id]?.password" :title="L('Copy', 'Copiar')"><a @click="copy(shown[record.id].password)"><CopyOutlined /></a></a-tooltip>
                </a-space>
                <template v-if="shown[record.id]">
                  <div v-if="shown[record.id].secret" class="vt-mono vt-shown">{{ L('Secret', 'Secreto') }}: {{ shown[record.id].secret }} <a @click="copy(shown[record.id].secret)"><CopyOutlined /></a></div>
                  <div v-for="(x, i) in (shown[record.id].extra || [])" :key="i" class="vt-mono vt-shown">{{ x.label || '—' }}: {{ x.value }} <a @click="copy(x.value)"><CopyOutlined /></a></div>
                </template>
              </template>
              <template v-else-if="column.key === 'linked'">{{ [record.location, record.asset, record.provider, record.employee].filter(Boolean).join(' · ') }}</template>
              <template v-else-if="column.key === 'updated_at'">{{ dateTime(record.updated_at) }}</template>
            </template>
          </DataTable>
        </a-col>

        <DetailPanel v-if="form.open" :open="form.open" :xs="24" :xl="12" @close="form.open = false">
          <div class="vt-panel">
            <div class="vt-ptitle">
              <b>{{ form.id ? form.d.name : L('New entry', 'Nueva entrada') }}</b>
              <a-space>
                <a-button v-if="form.id" size="small" @click="history"><HistoryOutlined /></a-button>
                <a-button v-if="form.id" danger size="small" @click="remove"><DeleteOutlined /></a-button>
                <a-button type="primary" size="small" :loading="form.saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
                <a-button size="small" @click="form.open = false">✕</a-button>
              </a-space>
            </div>
            <a-form layout="vertical" class="vt-form">
              <a-row :gutter="10">
                <a-col :span="12"><a-form-item :label="L('Name', 'Nombre')" required><a-input v-model:value="form.d.name" /></a-form-item></a-col>
                <a-col :span="6"><a-form-item :label="L('Category', 'Categoría')"><a-select v-model:value="form.d.category" allow-clear :options="catOptions" /></a-form-item></a-col>
                <a-col :span="6"><a-form-item :label="L('Status', 'Estado')"><a-select v-model:value="form.d.status" :options="[{ value: 'Active', label: L('Active', 'Activa') }, { value: 'Inactive', label: L('Inactive', 'Inactiva') }]" /></a-form-item></a-col>
                <a-col :span="12"><a-form-item label="URL"><a-input v-model:value="form.d.url" /></a-form-item></a-col>
                <a-col :span="12"><a-form-item :label="L('Username', 'Usuario')"><a-input v-model:value="form.d.username" class="vt-mono" /></a-form-item></a-col>
                <a-col :span="16"><a-form-item :label="L('Password', 'Contraseña')">
                  <a-input-password v-model:value="form.d.password" autocomplete="new-password" :placeholder="form.has.password ? L('(saved — leave empty to keep)', '(guardada — vacío = no cambia)') : ''" />
                </a-form-item></a-col>
                <a-col :span="8"><a-form-item v-if="form.has.password" label=" "><a-checkbox v-model:checked="form.d.clear_password">{{ L('Remove it', 'Quitarla') }}</a-checkbox></a-form-item></a-col>
                <a-col :span="24"><a-form-item :label="L('Secret (2FA seed, recovery codes, PIN...)', 'Secreto (semilla 2FA, códigos de recuperación, PIN...)')">
                  <a-textarea v-model:value="form.d.secret" :rows="2" :placeholder="form.has.secret ? L('(saved — leave empty to keep)', '(guardado — vacío = no cambia)') : ''" />
                  <a-checkbox v-if="form.has.secret" v-model:checked="form.d.clear_secret">{{ L('Remove it', 'Quitarlo') }}</a-checkbox>
                </a-form-item></a-col>
              </a-row>
              <div class="vt-sub">{{ L('Additional passwords', 'Contraseñas adicionales') }} <a @click="form.d.extra.push({ label: '', value: '' })">+</a></div>
              <a-row v-for="(x, i) in form.d.extra" :key="i" :gutter="6" style="margin-bottom: 4px">
                <a-col :span="9"><a-input v-model:value="x.label" :placeholder="L('Label (enable, root...)', 'Etiqueta (enable, root...)')" /></a-col>
                <a-col :span="13"><a-input-password v-model:value="x.value" autocomplete="new-password" :placeholder="L('(empty = keep)', '(vacío = no cambia)')" /></a-col>
                <a-col :span="2"><a @click="form.d.extra.splice(i, 1)">✕</a></a-col>
              </a-row>
              <div class="vt-sub">{{ L('Belongs to', 'Pertenece a') }}</div>
              <a-row :gutter="10">
                <a-col v-for="lk in LINKS" :key="lk.key" :span="8">
                  <a-form-item :label="L(...lk.label)"><a-select v-model:value="form.d[lk.key]" allow-clear show-search option-filter-prop="label" :options="linkOptions(lk.src)" /></a-form-item>
                </a-col>
                <a-col :span="24"><a-form-item :label="L('Notes', 'Notas')"><a-textarea v-model:value="form.d.notes" :rows="2" /></a-form-item></a-col>
              </a-row>
              <template v-if="form.id">
                <div class="vt-sub">{{ L('Files', 'Archivos') }}
                  <a-upload :show-upload-list="false" :before-upload="upload"><a>+</a></a-upload>
                </div>
                <div v-for="f in form.files" :key="f.id" class="vt-file">
                  <a @click="download(f)"><PaperClipOutlined /> {{ f.name }}</a> <span class="vt-muted">{{ Math.round(f.size / 1024) }} KB</span>
                  <a class="vt-x" @click="deleteFile(f)">✕</a>
                </div>
              </template>
            </a-form>
          </div>
        </DetailPanel>
      </a-row>
      <a-table v-else :data-source="log" :columns="logCols" size="small" row-key="created_at" :pagination="{ pageSize: 50 }">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'when'">{{ dateTime(record.created_at) }}</template>
        </template>
      </a-table>
    </template>

    <a-modal v-model:open="hist.open" :title="L('History', 'Historial') + ' · ' + form.d.name" :footer="null" width="720px">
      <div class="vt-sub">{{ L('Previous values', 'Valores anteriores') }}</div>
      <a-table :data-source="hist.history" :columns="histCols" size="small" :pagination="false" row-key="at">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'value'"><span class="vt-mono">{{ record.value }}</span></template>
          <template v-else-if="column.key === 'at'">{{ dateTime(record.at) }}</template>
        </template>
      </a-table>
      <div class="vt-sub" style="margin-top: 10px">{{ L('Accesses', 'Accesos') }}</div>
      <a-table :data-source="hist.logs" :columns="logCols.filter(c => c.key !== 'entry')" size="small" :pagination="{ pageSize: 10 }" row-key="created_at">
        <template #bodyCell="{ column, record }"><template v-if="column.key === 'when'">{{ dateTime(record.created_at) }}</template></template>
      </a-table>
    </a-modal>
  </div>
</template>

<script setup>
/** The passwords vault (itadmin/vault, ItVaultController; permission itadmin_passwords). */
import { computed, onMounted, reactive, ref } from 'vue';
import { message, Modal } from 'ant-design-vue';
import { CopyOutlined, DeleteOutlined, EyeOutlined, HistoryOutlined, PaperClipOutlined, PlusOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import DetailPanel from '../../components/DetailPanel.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useIsPhone } from '../../lib/useIsPhone';
import { getActingCompanyId } from '../../lib/actingCompany';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
useBarTitle(() => L('Passwords', 'Contraseñas'));
const isPhone = useIsPhone();
const { dateTime } = useFormat();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const opts = ref({});
const loaded = ref(false);
const denied = ref(false);
const tab = ref('list');
const filters = reactive({ category: undefined, location_id: undefined });
const crud = useCrudTable('itadmin/vault', { rowsKey: 'rows', sortField: 'name', sortType: 'asc', params: () => ({ ...filters }), onError: () => { denied.value = true; } });
const shown = ref({});
const columns = computed(() => [
  { title: L('Entry', 'Entrada'), key: 'name', dataIndex: 'name', sorter: true }, { title: L('User', 'Usuario'), key: 'username', dataIndex: 'username', sorter: true },
  { title: L('Password', 'Contraseña'), key: 'secret' }, { title: L('Belongs to', 'Pertenece a'), key: 'linked' },
  { title: L('Changed', 'Cambiada'), key: 'updated_at', dataIndex: 'updated_at', sorter: true },
]);
const catOptions = computed(() => (crud.payload.value?.categories || []).map(c => ({ value: c, label: c })));
const locOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const LINKS = [
  { key: 'location_id', label: ['Location', 'Ubicación'], src: 'locations' }, { key: 'asset_id', label: ['Device', 'Equipo'], src: 'devices' },
  { key: 'provider_id', label: ['Provider', 'Proveedor'], src: 'providers' }, { key: 'isp_id', label: ['ISP line', 'Línea ISP'], src: 'isps' },
  { key: 'vpn_id', label: ['VPN tunnel', 'Túnel VPN'], src: 'vpns' }, { key: 'service_id', label: ['IT service', 'Servicio IT'], src: 'services' },
  { key: 'employee_id', label: ['Employee', 'Empleado'], src: 'employees' }, { key: 'application_id', label: ['Application', 'Aplicación'], src: 'applications' },
];
function linkOptions(src) {
  const list = opts.value[src] || [];
  return sortByLabel(list.map(x => ({ value: x.id, label: x.name || x.asset_tag })));
}

const blank = () => ({ name: '', category: null, url: '', username: '', password: '', secret: '', notes: '', status: 'Active', clear_password: false, clear_secret: false,
  extra: [], location_id: null, asset_id: null, provider_id: null, isp_id: null, vpn_id: null, service_id: null, employee_id: null, application_id: null });
const form = reactive({ open: false, id: null, saving: false, d: blank(), has: {}, files: [] });
async function openForm(r) {
  form.id = r?.id || null;
  form.d = blank();
  form.has = {};
  form.files = [];
  if (r) {
    const { row } = await http.get(`itadmin/vault/${r.id}`);
    Object.keys(form.d).forEach(k => { if (row[k] !== undefined && row[k] !== null) form.d[k] = row[k]; });
    form.d.password = '';
    form.d.secret = '';
    form.d.extra = (row.extra_labels || []).map(x => ({ label: x.label, value: '' }));
    form.has = { password: row.has_password, secret: row.has_secret };
    form.files = row.files || [];
  }
  form.open = true;
}
async function save() {
  form.saving = true;
  try {
    const res = form.id ? await http.put(`itadmin/vault/${form.id}`, form.d) : await http.post('itadmin/vault', form.d);
    message.success(L('Saved', 'Guardado'));
    delete shown.value[res.id];
    crud.fetchRows();
    openForm({ id: res.id });
  } catch (e) { message.error(errorOf(e)); } finally { form.saving = false; }
}
function remove() {
  Modal.confirm({ title: L('Delete this entry and its files?', '¿Eliminar esta entrada y sus archivos?'), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
    try { await http.delete(`itadmin/vault/${form.id}`); form.open = false; crud.fetchRows(); } catch (e) { message.error(errorOf(e)); }
  } });
}
async function reveal(r) {
  if (shown.value[r.id]) { delete shown.value[r.id]; return; }
  try {
    shown.value[r.id] = await http.post(`itadmin/vault/${r.id}/reveal`);
    // Hidden again by itself after 30 seconds.
    setTimeout(() => { delete shown.value[r.id]; }, 30000);
  } catch (e) { message.error(errorOf(e)); }
}
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }
const hist = reactive({ open: false, history: [], logs: [] });
async function history() {
  try { Object.assign(hist, await http.get(`itadmin/vault/${form.id}/history`)); hist.open = true; } catch (e) { message.error(errorOf(e)); }
}
const histCols = computed(() => [{ title: L('Field', 'Campo'), dataIndex: 'field', key: 'field' }, { title: L('Old value', 'Valor anterior'), key: 'value' },
  { title: L('Changed by', 'Cambiado por'), dataIndex: 'by', key: 'by' }, { title: L('When', 'Cuándo'), key: 'at' }]);
const log = ref([]);
async function openLog() { tab.value = 'log'; try { log.value = (await http.get('itadmin/vault-log')).rows || []; } catch (e) { message.error(errorOf(e)); } }
const logCols = computed(() => [{ title: L('Entry', 'Entrada'), dataIndex: 'credential_name', key: 'entry' }, { title: L('Action', 'Acción'), dataIndex: 'action', key: 'action' },
  { title: L('User', 'Usuario'), dataIndex: 'username', key: 'user' }, { title: 'IP', dataIndex: 'ip', key: 'ip' }, { title: L('When', 'Cuándo'), key: 'when' }]);
async function upload(file) {
  try {
    const fd = new FormData();
    fd.append('file', file);
    await http.postForm(`itadmin/vault/${form.id}/files`, fd);
    openForm({ id: form.id });
  } catch (e) { message.error(errorOf(e)); }
  return false;
}
async function download(f) {
  const c = getActingCompanyId();
  try { await http.download(`itadmin/vault/files/${f.id}${c ? `?company_id=${c}` : ''}`, f.name); } catch (e) { message.error(L('The file could not be downloaded.', 'No se pudo descargar el archivo.')); }
}
async function deleteFile(f) {
  try { await http.delete(`itadmin/vault/files/${f.id}`); openForm({ id: form.id }); } catch (e) { message.error(errorOf(e)); }
}
onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { /* lists only */ }
  denied.value = !opts.value.can?.passwords;
  loaded.value = true;
  if (!denied.value) crud.fetchRows();
});
</script>

<style scoped>
.vt-tabs { display: flex; gap: 6px; margin-bottom: 8px; }
.vt-tab { border: 1px solid #e5e7eb; border-radius: 16px; padding: 3px 12px; font-size: 12px; color: #374151; background: #fff; }
.vt-tab.on { border-color: #1677ff; background: #e6f4ff; color: #0958d9; }
.vt-muted { color: #6b7280; font-size: 12px; }
.vt-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.vt-dots { color: #9ca3af; letter-spacing: 1px; }
.vt-shown { background: #fef3c7; padding: 0 4px; border-radius: 3px; }
.vt-panel { padding: 10px 12px; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; max-height: calc(100vh - 150px); overflow-y: auto; }
.vt-ptitle { display: flex; justify-content: space-between; align-items: center; font-size: 16px; margin-bottom: 8px; }
.vt-sub { font-weight: 700; margin: 6px 0 4px; font-size: 13px; }
.vt-sub a { margin-left: 6px; }
.vt-file { font-size: 12px; padding: 2px 0; }
.vt-x { margin-left: 8px; color: #9ca3af; }
.vt-form :deep(.ant-form-item) { margin-bottom: 8px; }
</style>
