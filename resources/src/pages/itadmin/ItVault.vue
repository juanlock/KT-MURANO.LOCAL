<template>
  <div class="page">
    <!-- IT Admin -> Passwords (2026-11-29, from HTD-IT's vault): never a password in the list; revealing one is logged. -->
    <a-alert v-if="!loaded || denied" :type="denied ? 'warning' : 'info'" show-icon :message="denied ? L('Only whoever has the passwords vault permission opens it (the company\'s IT Admin).', 'Solo quien tiene el permiso de la bóveda abre esta pantalla (el IT Admin de la compañía).') : L('Loading…', 'Cargando…')" />
    <template v-else>
      <div class="vt-tabs">
        <a class="vt-tab" :class="{ on: tab === 'list' }" @click="tab = 'list'">{{ L('Entries', 'Entradas') }}</a>
        <a class="vt-tab" :class="{ on: tab === 'log' }" @click="openLog">{{ L('Access log', 'Registro de accesos') }}</a>
      </div>
      <!-- HTD-IT's list (passwords/index): Status · Actions · Name · Category · Application · Location · Provider · Device · Employee ·
           Username · Phone linked · URL · Updated; never a password (Actions -> reveal, logged). -->
      <div v-if="tab === 'list'" class="vt-note"><i class="fa-solid fa-lock" /> {{ L('Passwords are stored encrypted and never shown in this list. Use', 'Las contraseñas se guardan cifradas y nunca se muestran en esta lista. Usa') }}
        <EyeOutlined /> {{ L('to show one — every view is logged.', 'para ver una — cada vista queda registrada.') }}</div>
      <ItTable v-if="tab === 'list'" ref="tbl" endpoint="itadmin/vault" inline-url="itadmin/vault/:id/inline" storage-id="vault" :title="L('Passwords', 'Contraseñas')" :columns="columns"
        :params="tableParams" :status-toggle="toggleStatus" :quick-view="r => openForm(r)" :actions-width="96" :export-name="L('Passwords', 'Contraseñas')">
        <template #add>
          <button class="itl-btn itl-btn--primary" @click="openForm()"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
        </template>
        <template #toolbar>
          <a-select v-model:value="filters.category" allow-clear size="small" :placeholder="L('Category', 'Categoría')" :options="catOptions" style="width: 150px" @change="reloadTable" />
          <a-select v-model:value="filters.location_id" allow-clear size="small" :placeholder="L('Location', 'Ubicación')" :options="locOptions" style="width: 160px"
            :dropdown-style="{ minWidth: '260px' }" @change="reloadTable" />
        </template>
        <template #actions="{ record }">
          <a :title="L('Reveal (logged)', 'Revelar (queda registrado)')" @click="reveal(record)"><EyeOutlined /></a>
          <a class="vt-act" :title="L('Edit', 'Editar')" @click="openForm(record)"><i class="fa fa-pen" /></a>
        </template>
        <template #delete="{ record }">
          <a class="vt-act vt-del" :title="L('Delete', 'Eliminar')" @click="remove(record)"><i class="fa fa-trash" /></a>
        </template>
      </ItTable>

      <!-- The revealed secrets (HTD-IT _reveal): hidden again after 30 s. -->
      <a-modal v-model:open="rev.open" :title="rev.name" :footer="null" width="520px" destroy-on-close>
        <div class="vt-rev"><span>{{ L('Username', 'Usuario') }}</span><b class="vt-mono">{{ rev.d.username || '—' }}</b><a v-if="rev.d.username" @click="copy(rev.d.username)"><CopyOutlined /></a></div>
        <div class="vt-rev"><span>{{ L('Password', 'Contraseña') }}</span><b class="vt-mono vt-shown">{{ rev.d.password || '—' }}</b><a v-if="rev.d.password" @click="copy(rev.d.password)"><CopyOutlined /></a></div>
        <div v-for="(x, i) in (rev.d.extra || [])" :key="i" class="vt-rev"><span>{{ x.label || '—' }}</span><b class="vt-mono vt-shown">{{ x.value }}</b><a @click="copy(x.value)"><CopyOutlined /></a></div>
        <div v-if="rev.d.secret" class="vt-rev"><span>{{ L('PINs / secrets', 'PINs / secretos') }}</span><b class="vt-mono vt-shown vt-pre">{{ rev.d.secret }}</b><a @click="copy(rev.d.secret)"><CopyOutlined /></a></div>
        <div class="vt-muted">{{ L('This view was logged. It hides itself in 30 seconds.', 'Esta vista quedó registrada. Se oculta sola en 30 segundos.') }}</div>
      </a-modal>

      <!-- The entry, in HTD-IT's sections: Location · Linked to · Login · Notes · Password history · Access log. -->
      <a-modal v-model:open="form.open" :width="isPhone ? '100%' : 920" :footer="null" :closable="false" destroy-on-close :body-style="{ padding: 0 }">
        <div class="vt-panel">
          <div class="vt-ptitle">
            <b>{{ form.id ? form.d.name : L('New password', 'Nueva contraseña') }}</b>
            <a-space>
              <a-button v-if="form.id" size="small" :title="L('Merge a duplicate into this record', 'Fusionar un duplicado en este registro')" @click="mg.open = true"><i class="fa-solid fa-code-merge" /> {{ L('Merge', 'Fusionar') }}</a-button>
              <a-button v-if="form.id" danger size="small" @click="remove()"><DeleteOutlined /></a-button>
              <a-button type="primary" size="small" :loading="form.saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
              <a-button size="small" @click="closeForm">✕</a-button>
            </a-space>
          </div>
          <a-form layout="vertical" class="vt-form">
            <section v-if="!form.ctx" class="it-sec" style="--c: #107c10">
              <h3><i class="fa-solid fa-location-dot" /> {{ L('Location', 'Ubicación') }}</h3>
              <a-row :gutter="10"><a-col :xs="24" :md="8"><a-form-item :label="L('Location', 'Ubicación')">
                <a-select v-model:value="form.d.location_id" allow-clear show-search option-filter-prop="label" :options="linkOptions('locations')" :dropdown-style="{ minWidth: '260px' }" />
              </a-form-item></a-col></a-row>
            </section>
            <section v-if="!form.ctx" class="it-sec" style="--c: #8764b8">
              <h3><i class="fa-solid fa-link" /> {{ L('Linked to', 'Vinculada a') }}</h3>
              <a-row :gutter="10">
                <a-col v-for="lk in LINKS" :key="lk.key" :xs="24" :md="8">
                  <a-form-item :label="L(...lk.label)"><a-select v-model:value="form.d[lk.key]" allow-clear show-search option-filter-prop="label" :options="linkOptions(lk.src)" :dropdown-style="{ minWidth: '260px' }" /></a-form-item>
                </a-col>
              </a-row>
            </section>
            <section class="it-sec" style="--c: #0078d4">
              <h3><i class="fa-solid fa-user-lock" /> {{ L('Login', 'Acceso') }} <small>{{ L('Password and secrets are stored encrypted', 'La contraseña y los secretos se guardan cifrados') }}</small></h3>
              <a-row :gutter="10">
                <a-col :xs="24" :md="12"><a-form-item :label="L('Name', 'Nombre')" required><a-input v-model:value="form.d.name" /></a-form-item></a-col>
                <a-col :xs="12" :md="6"><a-form-item :label="L('Category', 'Categoría')"><a-select v-model:value="form.d.category" allow-clear :options="catOptions" /></a-form-item></a-col>
                <a-col :xs="12" :md="6"><a-form-item :label="L('Status', 'Estado')"><a-select v-model:value="form.d.status" :options="[{ value: 'Active', label: L('Active', 'Activa') }, { value: 'Inactive', label: L('Inactive', 'Inactiva') }]" /></a-form-item></a-col>
                <!-- Username and Password side by side (HTD-IT). -->
                <a-col :xs="24" :md="12"><a-form-item :label="L('Username', 'Usuario')"><a-input v-model:value="form.d.username" class="vt-mono" autocomplete="off" /></a-form-item></a-col>
                <a-col :xs="24" :md="12"><a-form-item :label="L('Password', 'Contraseña')">
                  <a-input-password v-model:value="form.d.password" autocomplete="new-password" :placeholder="form.has.password ? L('(saved — leave empty to keep)', '(guardada — vacío = no cambia)') : ''" />
                  <a-checkbox v-if="form.has.password" v-model:checked="form.d.clear_password">{{ L('Remove it', 'Quitarla') }}</a-checkbox>
                </a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Phone linked (where its codes arrive)', 'Teléfono vinculado (donde llegan sus códigos)')"><PhoneInput v-model:value="form.d.phone" /></a-form-item></a-col>
                <a-col :xs="24" :md="16"><a-form-item :label="L('URL / host', 'URL / host')"><a-input v-model:value="form.d.url" /></a-form-item></a-col>
              </a-row>
              <div class="vt-sub">{{ L('More passwords', 'Más contraseñas') }} <a @click="form.d.extra.push({ label: '', value: '' })">+</a></div>
              <a-row v-for="(x, i) in form.d.extra" :key="i" :gutter="6" style="margin-bottom: 4px">
                <a-col :span="9"><a-input v-model:value="x.label" :placeholder="L('Label (enable, root...)', 'Etiqueta (enable, root...)')" /></a-col>
                <a-col :span="13"><a-input-password v-model:value="x.value" autocomplete="new-password" :placeholder="L('(empty = keep)', '(vacío = no cambia)')" /></a-col>
                <a-col :span="2"><a @click="form.d.extra.splice(i, 1)">✕</a></a-col>
              </a-row>
              <a-form-item :label="L('PINs / secret answers / other', 'PINs / respuestas secretas / otros')">
                <a-textarea v-model:value="form.d.secret" :rows="2" :placeholder="form.has.secret ? L('(saved — leave empty to keep)', '(guardado — vacío = no cambia)') : ''" />
                <a-checkbox v-if="form.has.secret" v-model:checked="form.d.clear_secret">{{ L('Remove it', 'Quitarlo') }}</a-checkbox>
              </a-form-item>
              <template v-if="form.id">
                <div class="vt-sub">{{ L('Files', 'Archivos') }} <a-upload :show-upload-list="false" :before-upload="upload"><a>+</a></a-upload></div>
                <div v-for="f in form.files" :key="f.id" class="vt-file">
                  <a @click="download(f)"><PaperClipOutlined /> {{ f.name }}</a> <span class="vt-muted">{{ Math.round(f.size / 1024) }} KB</span>
                  <a class="vt-x" @click="deleteFile(f)">✕</a>
                </div>
              </template>
            </section>
            <section class="it-sec" style="--c: #475569">
              <h3><i class="fa-regular fa-note-sticky" /> {{ L('Notes', 'Notas') }} <small>{{ L('NOT encrypted — never a password here', 'NO se cifran — nunca una contraseña aquí') }}</small></h3>
              <a-textarea v-model:value="form.d.notes" :rows="2" />
            </section>
            <template v-if="form.id">
              <section class="it-sec" style="--c: #ca5010">
                <h3><i class="fa-solid fa-key" /> {{ L('Password history', 'Historial de contraseñas') }} <small>{{ hist.history.length }} {{ L('previous value(s)', 'valor(es) anterior(es)') }}</small></h3>
                <a-table class="it-tbl" :data-source="hist.history" :columns="histCols" size="small" :pagination="false" row-key="at">
                  <template #bodyCell="{ column, record }"><template v-if="column.key === 'value'"><span class="vt-mono">{{ record.value }}</span></template>
                    <template v-else-if="column.key === 'at'">{{ dateTime(record.at) }}</template></template>
                </a-table>
              </section>
              <section class="it-sec" style="--c: #038387">
                <h3><i class="fa-solid fa-clock-rotate-left" /> {{ L('Access log', 'Registro de accesos') }} <small>{{ L('last 15', 'últimos 15') }}</small></h3>
                <a-table class="it-tbl" :data-source="hist.logs.slice(0, 15)" :columns="logCols.filter(c => c.key !== 'entry')" size="small" :pagination="false" row-key="created_at">
                  <template #bodyCell="{ column, record }"><template v-if="column.key === 'when'">{{ dateTime(record.created_at) }}</template></template>
                </a-table>
              </section>
            </template>
          </a-form>
        </div>
      </a-modal>
      <a-table class="it-tbl" v-if="tab === 'log'" :data-source="log" :columns="logCols" size="small" row-key="created_at" :pagination="{ pageSize: 50 }">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'when'">{{ dateTime(record.created_at) }}</template>
        </template>
      </a-table>
    </template>

  </div>
    <ItMergeModal v-model:open="mg.open" kind="passwords" :id="form.id || null" @merged="() => { form.open = false; reloadTable(); }" />
</template>

<script setup>
import './itLook.css';
/** The passwords vault (itadmin/vault, ItVaultController; permission itadmin_passwords). */
import '@fortawesome/fontawesome-free/css/all.min.css';
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import { CopyOutlined, DeleteOutlined, EyeOutlined, PaperClipOutlined } from '@ant-design/icons-vue';
import ItTable from './components/ItTable.vue';
import ItMergeModal from './components/ItMergeModal.vue';
import { inFrame, markFrameSaved } from './components/frameModal';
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
const route = useRoute();
const tbl = ref(null);
const tableParams = () => ({ itt: 1, ...filters });
const reloadTable = () => tbl.value?.reload();
const mg = reactive({ open: false });
const toggleStatus = (r, on) => http.post(`itadmin/vault/${r.id}/status`, { active: on ? 1 : 0 });
const CATEGORIES = ['Application', 'Cloud / Hosting', 'Domain / DNS', 'E-mail', 'Firewall', 'ISP / Router', 'Network device', 'Phone system', 'Printer', 'Server',
  'Software license', 'VPN', 'VPN client', 'Portal', 'Website', 'Wi-Fi', 'Other'];
const lk = (field, src) => ({ field, type: 'select', raw: '_' + field, options: linkOptions(src) });
const columns = computed(() => [
  { key: 'name', title: L('Name', 'Nombre'), core: true, editable: { field: 'name' } },
  { key: 'category', title: L('Category', 'Categoría'), editable: { field: 'category', type: 'select', options: catOptions.value } },
  { key: 'application', title: L('Application', 'Aplicación'), editable: lk('application_id', 'applications') },
  { key: 'location', title: L('Location', 'Ubicación'), editable: lk('location_id', 'locations') },
  { key: 'provider', title: L('Provider', 'Proveedor'), editable: lk('provider_id', 'providers') }, { key: 'asset', title: L('Device', 'Equipo'), editable: lk('asset_id', 'devices') },
  { key: 'employee', title: L('Employee', 'Empleado') },
  { key: 'username', title: L('Username', 'Usuario'), code: true, editable: { field: 'username' } },
  { key: 'phone', title: L('Phone linked', 'Teléfono vinculado'), editable: { field: 'phone' } }, { key: 'url', title: 'URL', code: true, href: r => (/^https?:\/\//i.test(r.url) ? r.url : `https://${r.url}`), editable: { field: 'url' } },
  { key: 'updated_at', title: L('Updated', 'Actualizada'), type: 'date', code: true, format: r => (r.updated_at ? dateTime(r.updated_at).slice(0, 10) : '') },
  { key: 'isp', title: L('ISP connection', 'Conexión ISP'), hidden: true }, { key: 'vpn', title: L('VPN tunnel', 'Túnel VPN'), hidden: true },
  { key: 'service', title: L('Service', 'Servicio'), hidden: true }, { key: 'notes', title: L('Notes', 'Notas'), hidden: true },
  { key: 'source_note', title: L('Source', 'Origen'), hidden: true }, { key: 'created_by_name', title: L('Created by', 'Creada por'), hidden: true },
  { key: 'updated_by_name', title: L('Updated by', 'Actualizada por'), hidden: true },
  { key: 'created_at', title: L('Created', 'Creada'), hidden: true, type: 'date', code: true, format: r => (r.created_at ? dateTime(r.created_at) : '') },
]);
const catOptions = computed(() => CATEGORIES.map(c => ({ value: c, label: c })));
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

const blank = () => ({ name: '', category: null, url: '', username: '', phone: '', password: '', secret: '', notes: '', status: 'Active', clear_password: false, clear_secret: false,
  extra: [], location_id: null, asset_id: null, provider_id: null, isp_id: null, vpn_id: null, service_id: null, employee_id: null, application_id: null });
const form = reactive({ open: false, id: null, saving: false, d: blank(), has: {}, files: [], ctx: false });
const hist = reactive({ history: [], logs: [] });
async function openForm(r, prefill = null) {
  form.id = r?.id || null;
  form.d = { ...blank(), ...(prefill || {}) };
  form.has = {};
  form.files = [];
  hist.history = []; hist.logs = [];
  if (r) {
    const { row } = await http.get(`itadmin/vault/${r.id}`);
    Object.keys(form.d).forEach(k => { if (row[k] !== undefined && row[k] !== null) form.d[k] = row[k]; });
    form.d.password = '';
    form.d.secret = '';
    form.d.extra = (row.extra_labels || []).map(x => ({ label: x.label, value: '' }));
    form.has = { password: row.has_password, secret: row.has_secret };
    form.files = row.files || [];
    try { Object.assign(hist, await http.get(`itadmin/vault/${r.id}/history`)); } catch (e) { /* only the form */ }
  }
  form.open = true;
}
function closeForm() {
  form.open = false;
  // Opened from a record (?ctx=1) inside the frame modal: closing the form closes the frame.
  if (form.ctx && inFrame()) window.top.__itFrame?.close();
}
async function save() {
  form.saving = true;
  try {
    const res = form.id ? await http.put(`itadmin/vault/${form.id}`, form.d) : await http.post('itadmin/vault', form.d);
    message.success(L('Saved', 'Guardado'));
    markFrameSaved();
    reloadTable();
    openForm({ id: res.id });
  } catch (e) { message.error(errorOf(e)); } finally { form.saving = false; }
}
function remove(r) {
  const id = r?.id || form.id;
  Modal.confirm({ title: L('Delete this entry and its files?', '¿Eliminar esta entrada y sus archivos?'), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
    try { await http.delete(`itadmin/vault/${id}`); form.open = false; markFrameSaved(); reloadTable(); } catch (e) { message.error(errorOf(e)); }
  } });
}
const rev = reactive({ open: false, name: '', d: {} });
let revTimer = null;
async function reveal(r) {
  try {
    rev.d = await http.post(`itadmin/vault/${r.id}/reveal`);
    rev.name = r.name;
    rev.open = true;
    // Hidden again by itself after 30 seconds.
    clearTimeout(revTimer);
    revTimer = setTimeout(() => { rev.open = false; rev.d = {}; }, 30000);
  } catch (e) { message.error(errorOf(e)); }
}
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }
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
  // Opened from a record (HTD-IT ?ctx=1, e.g. a home office's internet line): a new entry with its links already set,
  // without the Location / Linked to sections ("don't ask what comes from the record").
  if (!denied.value && (route.query.ctx === '1' || Number(route.query.open))) {
    const pre = {};
    ['location_id', 'asset_id', 'provider_id', 'isp_id', 'vpn_id', 'service_id', 'employee_id', 'application_id'].forEach(k => { if (route.query[k]) pre[k] = Number(route.query[k]); });
    ['name', 'category', 'username', 'url'].forEach(k => { if (route.query[k]) pre[k] = String(route.query[k]); });
    form.ctx = route.query.ctx === '1';
    openForm(Number(route.query.open) ? { id: Number(route.query.open) } : null, pre);
  }
});
</script>

<style scoped>
.vt-note { margin: 4px 0 8px; padding: 10px 14px; border: 1px solid #b3d7f2; border-radius: 6px; background: #eff7fd; color: #0f4c81; font-size: 13px; }
.vt-url { color: #0078d4; font-weight: 600; }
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
.vt-act { margin-left: 8px; }
.vt-del { color: #d13438; }
.vt-rev { display: grid; grid-template-columns: 130px 1fr 20px; gap: 8px; align-items: start; padding: 4px 0; border-bottom: 1px solid #f1f5f9; }
.vt-rev span { color: #64748b; }
.vt-pre { white-space: pre-wrap; }
.it-sec { border-left: 3px solid var(--c); padding: 2px 0 4px 10px; margin: 6px 0 10px; }
.it-sec h3 { font-size: 14px; font-weight: 700; color: var(--c); margin: 0 0 6px; display: flex; align-items: center; gap: 6px; }
.it-sec h3 small { font-weight: 400; color: #64748b; }
</style>
