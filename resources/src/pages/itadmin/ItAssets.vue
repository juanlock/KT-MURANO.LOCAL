<template>
  <div class="page">
    <!-- IT Admin -> Assets (2026-11-28, from HTD-IT): every device by category, in the network flow order; the record opens on the right. -->
    <div class="as-cats">
      <router-link v-for="c in cats" :key="c.key" :to="c.key ? `/itadmin/assets/${c.key}` : '/itadmin/assets'" class="as-cat" :class="{ on: (category || '') === c.key }">
        {{ c.label }} <b>{{ c.count }}</b>
      </router-link>
    </div>
    <!-- HTD-IT table standard: Status (Active <-> Retired) + Actions, every field a column, the type's details as d_{key}. -->
    <ItTable v-if="opts.types" ref="tbl" :inline-url="opts.can?.manage ? 'itadmin/assets/:id/inline' : ''" :key="category" endpoint="itadmin/assets" :storage-id="`assets-${category || 'all'}`" :title="title" :columns="columns"
      :params="tableParams" :status-toggle="null" :quick-view="r => openForm(r)" @loaded="p => (payload = p)">
      <template #add>
        <button v-if="opts.can?.manage" class="itl-btn itl-btn--primary" @click="openForm()"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
        <!-- HTD-IT's endpoint imports (antivirus:import-sep, computers:import-goto), from the screen: checked first, then imported. -->
        <a-dropdown v-if="opts.can?.manage && ['', 'computers', 'devices'].includes(category || '')" :trigger="['click']">
          <button class="itl-btn"><i class="fa-solid fa-file-import" /> {{ L('Import', 'Importar') }} ▾</button>
          <template #overlay>
            <a-menu @click="({ key }) => Object.assign(ep, { open: true, tool: key, res: null })">
              <a-menu-item key="sep"><i class="fa-solid fa-shield-halved" /> {{ L('Antivirus — SEP devices (CSV)', 'Antivirus — equipos de SEP (CSV)') }}</a-menu-item>
              <a-menu-item key="goto"><i class="fa-solid fa-headset" /> {{ L('Remote access — GoTo devices (xlsx / CSV)', 'Acceso remoto — equipos de GoTo (xlsx / CSV)') }}</a-menu-item>
            </a-menu>
          </template>
        </a-dropdown>
      </template>
      <template #toolbar>
        <a-select v-model:value="filters.location_id" allow-clear size="small" :placeholder="L('Location', 'Ubicación')" :options="locationOptions"
          style="width: 170px" :dropdown-style="{ minWidth: '260px' }" @change="reloadTable" />
      </template>
      <template #actions="{ record }">
        <a :title="L('Edit', 'Editar')" @click="openForm(record)"><i class="fa fa-pen" /></a>
      </template>
      <!-- HTD-IT's Status cell: what the device is doing now (Online / Spare / In Storage / In Repair / Deactivated); Spare and
           In Storage show the room where it is kept ("no room yet"); a click changes it. -->
      <template #status="{ record }">
        <a-popover trigger="click" placement="left" :open="cond.id === record.id" @open-change="v => (v ? openCond(record) : (cond.id = null))">
          <button type="button" class="as-cond" :style="{ '--k': COND[record.status]?.[1] || '#107c10' }" :disabled="!opts.can?.manage">
            <span>{{ condLabel(record.status) }}</span>
            <small v-if="['Spare', 'In Storage'].includes(record.status)">{{ record.room || L('no room yet', 'sin sala aún') }}</small>
          </button>
          <template #content>
            <div class="as-cond-pop">
              <a-radio-group v-model:value="cond.status" size="small" button-style="solid">
                <a-radio-button v-for="(v, k) in COND" :key="k" :value="k">{{ condLabel(k) }}</a-radio-button>
              </a-radio-group>
              <div v-if="['Spare', 'In Storage'].includes(cond.status)" style="margin-top: 8px">
                <a-select v-model:value="cond.room_id" allow-clear size="small" style="width: 100%" :placeholder="L('Room where it is kept', 'Sala donde se guarda')"
                  :options="condRooms" :dropdown-style="{ minWidth: '260px' }" />
              </div>
              <div style="text-align: right; margin-top: 8px"><a-button type="primary" size="small" :loading="cond.saving" @click="saveCond">{{ L('Save', 'Guardar') }}</a-button></div>
            </div>
          </template>
        </a-popover>
      </template>
      <template #delete="{ record }">
        <a v-if="opts.can?.manage" class="as-del" :title="L('Delete', 'Eliminar')" @click="remove(record)"><i class="fa fa-trash" /></a>
      </template>
      <template #cell="{ column, record }">
        <span v-if="column.key === 'ip_address'" class="itl-cell" :class="{ 'as-dup': record.duplicate_ip }">{{ record.ip_address || (record.no_ip ? L('no IP', 'sin IP') : '') }}</span>
        <span v-else-if="column.key === 'duplicate_ip'" class="itl-cell" :class="{ 'as-dup': record.duplicate_ip }">{{ record.duplicate_ip ? L('Yes', 'Sí') : '' }}</span>
        <span v-else class="itl-cell" :class="{ 'itl-first': column.key === 'asset_tag' }" :title="cellText(record, column)"
          @click="column.key === 'asset_tag' && openForm(record)">{{ cellText(record, column) }}</span>
      </template>
    </ItTable>

    <a-modal v-model:open="form.open" :width="isPhone ? '100%' : 1000" :footer="null" :closable="false" destroy-on-close>
      <div class="as-panel">
        <div class="as-ptitle">
          <b>{{ form.id ? form.d.asset_tag : L('New device', 'Nuevo equipo') }}</b>
          <a-space>
            <a-button v-if="form.id && opts.can?.manage" danger size="small" @click="remove()"><DeleteOutlined /></a-button>
            <a-button v-if="opts.can?.manage" type="primary" size="small" :loading="form.saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
            <a-button size="small" @click="form.open = false">✕</a-button>
          </a-space>
        </div>
        <!-- HTD-IT (assets/edit): the network flow follows the type -- Firewall = firewall step, router / switch / AP = device step. -->
        <ItNetFlow :step="form.d.type === 'Firewall' ? 'firewall' : ['Router', 'Switch', 'Access Point'].includes(form.d.type) ? 'device' : null"
          :record-id="form.id || null" :location-id="form.d.location_id || null" />
        <ItTabs id="asset" :tabs="assetTabs">
        <template #files><ItAssetPhotos v-if="form.id" :asset-id="form.id" :location-id="form.d.location_id" :can-manage="!!opts.can?.manage" /></template>
        <template #details>
        <a-form layout="vertical" class="as-form" :disabled="!opts.can?.manage">
          <a-row :gutter="10">
            <a-col :span="8"><a-form-item :label="L('Asset tag', 'Etiqueta')" required><a-input v-model:value="form.d.asset_tag" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Type', 'Tipo')" required><a-select v-model:value="form.d.type" show-search :options="typeOptions" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Status', 'Estado')"><a-select v-model:value="form.d.status" :options="statusOptions" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Location', 'Ubicación')" required><a-select v-model:value="form.d.location_id" :options="locationOptions" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Manufacturer', 'Fabricante')"><a-input v-model:value="form.d.manufacturer" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Model', 'Modelo')"><a-input v-model:value="form.d.model" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Serial number', 'N.º de serie')"><a-input v-model:value="form.d.serial_number" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Assigned to', 'Asignado a')"><a-select v-model:value="form.d.employee_id" allow-clear show-search option-filter-prop="label" :options="employeeOptions" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Work mode', 'Modalidad')"><a-select v-model:value="form.d.work_mode" :options="(opts.work_modes || []).map(v => ({ value: v, label: v }))" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Room', 'Sala')"><a-select v-model:value="form.d.room_id" allow-clear :options="roomOptions" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Provider', 'Proveedor')"><a-select v-model:value="form.d.provider_id" allow-clear show-search option-filter-prop="label" :options="providerOptions.slice(1)" :dropdown-style="{ minWidth: '260px' }" /></a-form-item></a-col>
          </a-row>

          <div class="as-sub">{{ L('Network', 'Red') }}</div>
          <a-row v-for="r in IPROWS" :key="r.ip" :gutter="10" align="bottom">
            <a-col :span="5"><div class="as-iflabel">{{ r.label }}</div></a-col>
            <a-col :span="9"><a-form-item :label="r.ip === 'ip_address' ? 'IP' : ''"><a-input v-model:value="form.d[r.ip]" class="as-mono" :placeholder="r.ip === 'ip_address' && form.d.no_ip ? L('no IP', 'sin IP') : ''" /></a-form-item></a-col>
            <a-col :span="10"><a-form-item :label="r.ip === 'ip_address' ? L('Network (empty = found by the IP)', 'Red (vacío = la de la IP)') : ''">
              <a-select v-model:value="form.d[r.net]" allow-clear :options="networkOptions(r.kind)" /></a-form-item></a-col>
          </a-row>
          <a-row :gutter="10">
            <a-col :span="8"><a-checkbox v-model:checked="form.d.no_ip">{{ L('Has no IP (e.g. an unmanaged switch)', 'No tiene IP (ej. switch no administrable)') }}</a-checkbox></a-col>
            <a-col :span="8"><a-form-item :label="L('Connected to (uplink)', 'Conectado a (uplink)')"><a-select v-model:value="form.d.uplink_asset_id" allow-clear show-search option-filter-prop="label" :options="uplinkOptions" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Uplink medium', 'Medio del uplink')"><a-select v-model:value="form.d.uplink_medium" allow-clear :options="(opts.uplink_media || []).map(v => ({ value: v, label: v }))" /></a-form-item></a-col>
          </a-row>

          <div class="as-sub">MAC <a v-if="opts.can?.manage" @click="form.d.macs.push({ mac: '', label: '' })">+</a></div>
          <a-row v-for="(m, i) in form.d.macs" :key="'m' + i" :gutter="10">
            <a-col :span="10"><a-input v-model:value="m.mac" class="as-mono" placeholder="AA-BB-CC-DD-EE-FF" /></a-col>
            <a-col :span="10"><a-auto-complete v-model:value="m.label" :options="['LAN', 'Wi-Fi', 'MGMT', 'Ethernet'].map(v => ({ value: v }))" :placeholder="L('Label', 'Etiqueta')" style="width: 100%" /></a-col>
            <a-col :span="4"><a @click="form.d.macs.splice(i, 1)">✕</a></a-col>
          </a-row>
          <div class="as-sub">{{ L('Additional IPs', 'IPs adicionales') }} <a v-if="opts.can?.manage" @click="form.d.extra_ips.push({ ip_address: '', network_id: null, label: '' })">+</a></div>
          <a-row v-for="(x, i) in form.d.extra_ips" :key="'x' + i" :gutter="10">
            <a-col :span="7"><a-input v-model:value="x.ip_address" class="as-mono" /></a-col>
            <a-col :span="8"><a-select v-model:value="x.network_id" allow-clear :options="networkOptions()" style="width: 100%" /></a-col>
            <a-col :span="7"><a-input v-model:value="x.label" :placeholder="L('Label', 'Etiqueta')" /></a-col>
            <a-col :span="2"><a @click="form.d.extra_ips.splice(i, 1)">✕</a></a-col>
          </a-row>

          <template v-if="typeFields.length">
            <div class="as-sub">{{ form.d.type }}</div>
            <a-row :gutter="10">
              <a-col v-for="f in typeFields" :key="f.key" :span="8">
                <a-form-item :label="f.label">
                  <a-select v-if="f.type === 'select'" v-model:value="form.d.details[f.key]" allow-clear :options="f.options.map(o => ({ value: o, label: o }))" />
                  <a-input-number v-else-if="f.type === 'number'" v-model:value="form.d.details[f.key]" style="width: 100%" />
                  <a-date-picker v-else-if="f.type === 'date'" v-model:value="form.d.details[f.key]" value-format="YYYY-MM-DD" style="width: 100%" />
                  <a-input v-else v-model:value="form.d.details[f.key]" />
                </a-form-item>
              </a-col>
            </a-row>
          </template>

          <a-row :gutter="10">
            <a-col :span="8"><a-form-item :label="L('Purchase date', 'Fecha de compra')"><a-date-picker v-model:value="form.d.purchase_date" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Warranty until', 'Garantía hasta')"><a-date-picker v-model:value="form.d.warranty_end" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item></a-col>
            <a-col :span="8"><a-form-item :label="L('Assigned note', 'Nota de asignación')"><a-input v-model:value="form.d.assigned_note" /></a-form-item></a-col>
            <a-col :span="24"><a-form-item :label="L('Notes', 'Notas')"><a-textarea v-model:value="form.d.notes" :rows="2" /></a-form-item></a-col>
          </a-row>
          <div v-if="form.source" class="as-source"><div class="as-sub">{{ L('Source of the changes', 'Origen de los cambios') }}</div><pre>{{ form.source }}</pre></div>
        </a-form>
        </template>
        <template #monitoring><ItMonitoring v-if="form.id" :asset-id="form.id" /></template>
        <!-- HTD-IT (assets/edit): read-only, refreshed by Import -> Antivirus / Remote access. -->
        <template #antivirus>
          <div v-if="form.av" class="as-ro">
            <div class="as-ro-head">
              <span class="as-pill" :class="form.av.security_status === 'SECURE' ? 'as-pill--ok' : 'as-pill--bad'">{{ (form.av.security_status || '').replace('_', ' ') }}</span>
              <span class="as-pill" :class="form.av.connection_status === 'ONLINE' ? 'as-pill--ok' : 'as-pill--off'">{{ (form.av.connection_status || '').toLowerCase() }}</span>
            </div>
            <div class="as-ro-grid">
              <div v-for="[k, v] in avRows" :key="k"><span>{{ k }}</span><div>{{ v || '—' }}</div></div>
            </div>
          </div>
        </template>
        <template #remote>
          <div v-for="ra in form.remote" :key="ra.id" class="as-ro">
            <div class="as-ro-head">{{ ra.tool }} <span class="as-pill" :class="ra.status === 'ONLINE' ? 'as-pill--ok' : 'as-pill--off'">{{ (ra.status || '').toLowerCase() }}</span></div>
            <div class="as-ro-grid">
              <div v-for="[k, v] in raRows(ra)" :key="k"><span>{{ k }}</span><div>{{ v || '—' }}</div></div>
            </div>
          </div>
        </template>
        </ItTabs>
      </div>
    </a-modal>

    <a-modal v-model:open="ep.open" :title="ep.tool === 'sep' ? L('Import the SEP devices export', 'Importar el export de equipos de SEP') : L('Import the GoTo devices export', 'Importar el export de equipos de GoTo')"
      :footer="null" :width="600" destroy-on-close>
      <p class="as-muted">{{ ep.tool === 'sep'
        ? L('Symantec Endpoint Protection → Devices → export the CSV. Each row is matched to a device by its SEP id, a MAC address or its hostname; the device gets its Antivirus tab.', 'Symantec Endpoint Protection → Dispositivos → exporta el CSV. Cada fila se empareja con un equipo por su id de SEP, una MAC o su hostname; el equipo recibe su pestaña Antivirus.')
        : L('GoTo Resolve → Devices → export. Each row is matched to a device by its hostname; PINs and passwords in the labels are never stored.', 'GoTo Resolve → Dispositivos → exportar. Cada fila se empareja con un equipo por su hostname; los PIN y contraseñas de las etiquetas nunca se guardan.') }}</p>
      <a-upload :show-upload-list="false" :accept="ep.tool === 'sep' ? '.csv,text/csv' : '.xlsx,.xls,.csv'" :before-upload="epCheck">
        <a-button :loading="ep.busy"><i class="fa-solid fa-file-arrow-up" />&nbsp;{{ L('Choose the file', 'Elegir el archivo') }}</a-button>
      </a-upload>
      <div v-if="ep.res" class="as-epres">
        <b>{{ ep.res.name }}</b>: {{ ep.res.rows }} {{ L('rows', 'filas') }} · {{ ep.res.matched }} {{ L('matched to a device', 'emparejadas con un equipo') }} ·
        {{ ep.res.unmatched.length }} {{ L('without a device', 'sin equipo') }}
        <div v-if="ep.res.unmatched.length" class="as-epun">
          <div class="as-muted">{{ L('Not imported (add the device or fix its hostname / MAC, then import again):', 'No se importan (agrega el equipo o corrige su hostname / MAC y vuelve a importar):') }}</div>
          <div v-for="(u, i) in ep.res.unmatched" :key="i">{{ u.name || '—' }} <span class="as-muted">· {{ u.hostname || '—' }}</span></div>
        </div>
      </div>
      <div style="text-align: right; margin-top: 12px">
        <a-button type="primary" :disabled="!ep.res?.matched" :loading="ep.busy" @click="epRun"><i class="fa-solid fa-file-import" />&nbsp;{{ L('Import', 'Importar') }}</a-button>
      </div>
    </a-modal>
  </div>
</template>

<script setup>
/** IT assets (itadmin/assets, ItAdminController): categories, the list and the record on the right (type fields, IP rows, MACs, additional IPs). */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import { DeleteOutlined } from '@ant-design/icons-vue';
import ItTable from './components/ItTable.vue';
import ItNetFlow from './components/ItNetFlow.vue';
import ItTabs from './components/ItTabs.vue';
import ItMonitoring from './ItMonitoring.vue';
import ItAssetPhotos from './components/ItAssetPhotos.vue';
import { markFrameSaved } from './components/frameModal';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useIsPhone } from '../../lib/useIsPhone';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
const isPhone = useIsPhone();
const { date, dateTime } = useFormat();
const route = useRoute();
const router = useRouter();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const category = computed(() => route.params.category || '');
const CAT_ES = { firewalls: 'Firewalls', network: 'Equipos de red', servers: 'Servidores', computers: 'Computadoras', printers: 'Impresoras', phones: 'Teléfonos', mobiles: 'Móviles', devices: 'Otros equipos' };
useBarTitle(() => (category.value ? L((opts.value.categories || []).find(c => c.key === category.value)?.label || '', CAT_ES[category.value]) : L('Assets', 'Equipos')));

const opts = ref({});
const networks = computed(() => opts.value.networks || []);
// Links from the IT Dashboard come filtered: ?location_id, ?warranty=expired, ?linked=ids (exactly those devices).
const filters = reactive({ location_id: route.query.location_id ? Number(route.query.location_id) : undefined, status: undefined });
let linkedPurchase = false;
const urlFilter = { warranty: route.query.warranty || undefined, linked: route.query.linked || undefined };
const tbl = ref(null);
const payload = ref({});
const tableParams = () => ({ itt: 1, ...filters, ...urlFilter, category: category.value || undefined });
const reloadTable = () => tbl.value?.reload();
const COND = { Active: ['Online', '#107c10'], Spare: ['Spare', '#ca5010'], 'In Storage': ['In Storage', '#0891b2'], 'In Repair': ['In Repair', '#c2410c'], Retired: ['Deactivated', '#64748b'] };
const COND_ES = { Online: 'En línea', Spare: 'De repuesto', 'In Storage': 'En almacén', 'In Repair': 'En reparación', Deactivated: 'Desactivado' };
const condLabel = st => { const en = COND[st]?.[0] || st || 'Online'; return L(en, COND_ES[en] || en); };
const cond = reactive({ id: null, status: 'Active', room_id: null, location_id: null, saving: false });
const condRooms = computed(() => sortByLabel((opts.value.rooms || []).filter(r => r.location_id === cond.location_id).map(r => ({ value: r.id, label: r.name }))));
function openCond(r) { if (!opts.value.can?.manage) return; Object.assign(cond, { id: r.id, status: r.status || 'Active', room_id: r.room_id || null, location_id: r.location_id, saving: false }); }
async function saveCond() {
  cond.saving = true;
  try { await http.post(`itadmin/assets/${cond.id}/condition`, { status: cond.status, room_id: cond.room_id }); message.success(L('Saved', 'Guardado')); cond.id = null; reloadTable(); }
  catch (e) { message.error(errorOf(e)); } finally { cond.saving = false; }
}
const allAssets = ref([]);
const title = computed(() => (category.value ? L((opts.value.categories || []).find(c => c.key === category.value)?.label || '', CAT_ES[category.value]) : L('Assets', 'Equipos')));

const cats = computed(() => {
  const counts = payload.value?.counts || {};
  return [{ key: '', label: L('All', 'Todos'), count: Object.values(counts).reduce((s, n) => s + n, 0) },
    ...(opts.value.categories || []).map(c => ({ key: c.key, label: L(c.label, CAT_ES[c.key]), count: counts[c.key] || 0 }))];
});
// The category's types' detail fields, once each (= the server's ItAssetTypes::detailColumns); OS ones shown, the rest hidden.
const DETAIL_SHOWN = ['os', 'os_build', 'firmware_os'];
const detailCols = computed(() => {
  const cat = (opts.value.categories || []).find(c => c.key === category.value);
  const listed = (opts.value.categories || []).filter(c => c.key !== 'devices').flatMap(c => c.types || []);
  const types = (opts.value.types || []).filter(t => !cat || (cat.key === 'devices' ? !listed.includes(t.type) : (cat.types || []).includes(t.type)));
  const out = new Map();
  types.forEach(t => (t.fields || []).forEach(f => { if (f.key !== 'hostname' && !out.has(f.key)) out.set(f.key, f); }));
  return [...out.values()].map(f => ({ key: 'd_' + f.key, title: f.label, hidden: !DETAIL_SHOWN.includes(f.key), core: !!cat && cat.key !== 'devices',
    type: f.type === 'date' ? 'date' : f.type === 'number' ? 'num' : 'text', code: f.type === 'date', format: f.type === 'date' ? r => (r['d_' + f.key] ? date(r['d_' + f.key]) : '') : undefined }));
});
const columns = computed(() => {
  const c = category.value;
  const fmtDate = k => r => (r[k] ? date(r[k]) : '');
  return [
    { key: 'asset_tag', title: L('Asset Tag', 'Etiqueta'), core: true, editable: { field: 'asset_tag' } },
    { key: 'hostname', title: 'Hostname', core: true, code: true },
    { key: 'type', title: L('Type', 'Tipo'), editable: { field: 'type', type: 'select', options: typeOptions.value } },
    { key: 'manufacturer', title: L('Manufacturer', 'Fabricante'), editable: { field: 'manufacturer' } },
    { key: 'model', title: L('Model', 'Modelo'), editable: { field: 'model' } },
    { key: 'serial_number', title: L('Serial #', 'N.º de serie'), code: true, editable: { field: 'serial_number' } },
    { key: 'ip_address', title: L('LAN IP', 'IP LAN'), code: true },
    { key: 'duplicate_ip', title: L('Duplicate IP', 'IP duplicada'), filter: false, sorter: false },
    ...detailCols.value,
    ...(c === 'computers' ? [{ key: 'work_mode', title: L('Workplace', 'Lugar de trabajo'), editable: { field: 'work_mode', type: 'select', options: (opts.value.work_modes || []).map(v => ({ value: v, label: v })) } }] : []),
    ...(['firewalls', 'network'].includes(c) ? [] : [{ key: 'wifi_ip_address', title: 'Wi-Fi IP', code: true }, { key: 'wan_ip_address', title: L('ISP IP', 'IP del ISP'), code: true }]),
    { key: 'macs_text', title: L('MAC address(es)', 'Dirección(es) MAC'), code: true },
    { key: 'location', title: L('Location', 'Ubicación') },
    // the device's provider (HTD-IT 2026-12-18): shown for firewalls / network devices, editable in the row
    { key: 'provider', title: L('Provider', 'Proveedor'), hidden: !['firewalls', 'network'].includes(c), editable: { field: 'provider_id', type: 'select', options: providerOptions.value } },
    { key: 'employee', title: L('Assigned to', 'Asignado a'), core: true, editable: { field: 'employee_id', type: 'select', options: employeeOptions.value } },
    { key: 'purchase_date', title: L('Purchased', 'Comprado'), type: 'date', code: true, format: fmtDate('purchase_date'), editable: { field: 'purchase_date', type: 'date' } },
    { key: 'warranty_end', title: L('Warranty end', 'Fin de garantía'), type: 'date', code: true, format: fmtDate('warranty_end'), editable: { field: 'warranty_end', type: 'date' } },
    { key: 'mgmt_ip_address', title: 'Mgmt IP', hidden: true, code: true },
    { key: 'no_ip', title: L('No IP', 'Sin IP'), hidden: true, type: 'bool' },
    { key: 'uplink', title: 'Uplink', hidden: true },
    { key: 'uplink_medium', title: L('Uplink link', 'Medio del uplink'), hidden: true },
    { key: 'room', title: L('Room', 'Sala'), hidden: true },
    { key: 'assigned_note', title: L('Assigned (note)', 'Asignado (nota)'), hidden: true },
    { key: 'notes', title: L('Notes', 'Notas'), hidden: true },
    { key: 'source_note', title: L('Source', 'Origen'), hidden: true },
    { key: 'created_at', title: L('Created', 'Creado'), hidden: true, type: 'date', code: true, format: fmtDate('created_at') },
  ];
});
function cellText(r, c) {
  const v = c.format ? c.format(r) : r[c.key];
  if (v === null || v === undefined || v === '') return '';
  if (c.type === 'bool') return v && v !== '0' ? L('Yes', 'Sí') : L('No', 'No');
  return String(v);
}
const assetTabs = computed(() => [
  { key: 'details', label: L('Details', 'Detalles'), icon: 'fa fa-pen-to-square', color: '#8764b8' },
  { key: 'files', label: L('Photos & files', 'Fotos y archivos'), icon: 'fa fa-images', color: '#e3008c', hidden: !form.id },
  { key: 'monitoring', label: L('Monitoring', 'Monitoreo'), icon: 'fa-solid fa-heart-pulse', color: '#d13438', hidden: !form.id },
  { key: 'antivirus', label: 'Antivirus', icon: 'fa-solid fa-shield-halved', color: '#107c10', hidden: !form.av },
  { key: 'remote', label: L('Remote access', 'Acceso remoto'), icon: 'fa-solid fa-headset', color: '#0063b1', hidden: !form.remote?.length },
]);
const dt = v => (v ? dateTime(v) : '');
const avRows = computed(() => {
  const a = form.av || {};
  return [[L('Product', 'Producto'), `${a.product || ''} ${a.agent_version || ''}`.trim()], [L('Status reason', 'Motivo del estado'), a.status_reason],
    [L('Last seen', 'Visto por última vez'), dt(a.last_seen_at)], [L('Definitions', 'Definiciones'), a.content_version], [L('Policy group', 'Grupo de políticas'), a.device_group],
    [L('SEP device name', 'Nombre en SEP'), a.device_name], [L('Logged-on user', 'Usuario conectado'), a.logon_user], ['OS', `${a.os || ''} ${a.os_version || ''}`.trim()],
    [L('IP(s) reported', 'IP(s) reportadas'), a.ip_addresses], [L('Enrolled', 'Inscrito'), dt(a.enrolled_at)], [L('ESA version', 'Versión ESA'), a.esa_version], [L('Source', 'Origen'), a.source_file]];
});
const raRows = ra => [[L(`Name in ${ra.tool}`, `Nombre en ${ra.tool}`), ra.device_name], [L('Status', 'Estado'), ra.status_text], [L('Last seen (approx.)', 'Visto por última vez (aprox.)'), dt(ra.last_seen_at)],
  [L('Agent version', 'Versión del agente'), ra.agent_version], ['OS', `${ra.os || ''} ${ra.os_version || ''}`.trim()], [L('IP(s) reported', 'IP(s) reportadas'), ra.ip_addresses]];
const ep = reactive({ open: false, tool: 'sep', busy: false, res: null });
async function epCheck(file) {
  ep.busy = true;
  try { const fd = new FormData(); fd.append('file', file); ep.res = await http.postForm(`itadmin/endpoint-import/${ep.tool}/check`, fd); } catch (e) { ep.res = null; message.error(e?.data?.message || e.message); } finally { ep.busy = false; }
  return false;
}
async function epRun() {
  ep.busy = true;
  try {
    const r = await http.post(`itadmin/endpoint-import/${ep.tool}/run`, { token: ep.res.token });
    message.success(L(`Imported: ${r.matched} devices updated · ${r.unmatched.length} without a device`, `Importado: ${r.matched} equipos actualizados · ${r.unmatched.length} sin equipo`));
    ep.open = false; reloadTable();
  } catch (e) { message.error(e?.data?.message || e.message); } finally { ep.busy = false; }
}
const ST_ES = { Active: 'Activo', Spare: 'De repuesto', 'In Storage': 'En almacén', 'In Repair': 'En reparación', Retired: 'Retirado' };
const statusName = s => L(s, ST_ES[s] || s);
const statusOptions = computed(() => (opts.value.statuses || []).map(s => ({ value: s, label: statusName(s) })));
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const providerOptions = computed(() => [{ value: null, label: L('— None —', '— Ninguno —') }, ...sortByLabel((opts.value.providers || []).filter(p => p.status !== 'Inactive').map(p => ({ value: p.id, label: p.service_type ? `${p.name} · ${p.service_type}` : p.name })))]);
const employeeOptions = computed(() => sortByLabel((opts.value.employees || []).map(e => ({ value: e.id, label: e.name }))));
const typeOptions = computed(() => (opts.value.types || []).map(t => ({ value: t.type, label: t.type })));
const roomOptions = computed(() => sortByLabel((opts.value.rooms || []).filter(r => r.location_id === form.d.location_id).map(r => ({ value: r.id, label: r.name }))));
const typeFields = computed(() => (opts.value.types || []).find(t => t.type === form.d.type)?.fields || []);
const IPROWS = [{ ip: 'ip_address', net: 'ip_network_id', label: 'LAN', kind: 'lan' }, { ip: 'wifi_ip_address', net: 'wifi_network_id', label: 'Wi-Fi', kind: 'wifi' },
  { ip: 'wan_ip_address', net: 'wan_network_id', label: 'WAN / ISP', kind: 'wan' }, { ip: 'mgmt_ip_address', net: 'mgmt_network_id', label: 'MGMT', kind: 'lan' }];
function networkOptions(kind) {
  return networks.value.filter(n => !form.d.location_id || n.location_id === form.d.location_id)
    .filter(n => !kind || (kind === 'wan' ? n.type === 'WAN' : kind === 'wifi' ? n.is_wifi : n.type !== 'WAN' && n.is_wired))
    .map(n => ({ value: n.id, label: `${n.name} · ${n.network_address}/${n.cidr}` }));
}
const uplinkOptions = computed(() => sortByLabel(allAssets.value.filter(a => a.id !== form.id && (!form.d.location_id || a.location_id === form.d.location_id))
  .filter(a => ['Firewall', 'Router', 'Switch'].includes(a.type)).map(a => ({ value: a.id, label: `${a.asset_tag} (${a.type})` }))));

const blank = () => ({ asset_tag: '', type: (opts.value.categories || []).find(c => c.key === category.value)?.types?.[0] || 'Computer', status: 'Active',
  location_id: filters.location_id, manufacturer: '', model: '', serial_number: '', employee_id: null, provider_id: null, work_mode: 'Office',
  ip_address: '', ip_network_id: null, wifi_ip_address: '', wifi_network_id: null, wan_ip_address: '', wan_network_id: null, mgmt_ip_address: '', mgmt_network_id: null,
  no_ip: false, uplink_asset_id: null, uplink_medium: null, room_id: null, purchase_date: null, warranty_end: null, assigned_note: '', notes: '', details: {}, macs: [], extra_ips: [] });
const form = reactive({ open: false, id: null, saving: false, d: blank(), source: '', av: null, remote: [] });
async function openForm(r, prefill = null) {
  form.id = r?.id || null;
  form.d = blank();
  form.source = '';
  form.av = null; form.remote = [];
  if (r) {
    const { asset: a } = await http.get(`itadmin/assets/${r.id}`);
    Object.keys(form.d).forEach(k => { if (a[k] !== undefined && a[k] !== null) form.d[k] = a[k]; });
    form.d.no_ip = !!a.no_ip;
    form.d.details = { ...(a.details || {}) };
    form.d.macs = (a.macs || []).map(m => ({ mac: m.mac, label: m.label }));
    form.d.extra_ips = (a.extra_ips || []).map(x => ({ ip_address: x.ip_address, network_id: x.network_id, label: x.label }));
    form.source = a.source_note || '';
    form.av = a.antivirus || null;
    form.remote = a.remote_access || [];
  }
  if (prefill) Object.entries(prefill).forEach(([k, v]) => { if (v !== undefined && v !== '') form.d[k] = v; });
  form.open = true;
}
async function save() {
  form.saving = true;
  try {
    const body = { ...form.d, macs: form.d.macs.filter(m => m.mac), extra_ips: form.d.extra_ips.filter(x => x.ip_address) };
    const res = form.id ? await http.put(`itadmin/assets/${form.id}`, body) : await http.post('itadmin/assets', body);
    message.success(L('Saved', 'Guardado'));
    form.id = res.id;
    // ＋ Asset from a purchase line (Purchases, HTD-IT): the new device is linked to it (purchase date / provider / Source).
    if (route.query.purchase && !linkedPurchase) { linkedPurchase = true; await http.post(`itadmin/purchases/${route.query.purchase}/link`, { asset_id: res.id }).catch(() => {}); }
    markFrameSaved();
    reloadTable();
    loadAll();
  } catch (e) { message.error(errorOf(e)); } finally { form.saving = false; }
}
function remove(r) {
  const id = r?.id || form.id;
  const tag = r?.asset_tag || form.d.asset_tag;
  Modal.confirm({ title: L(`Delete ${tag}?`, `¿Eliminar ${tag}?`), content: L('Its IPs stay in the IP history.', 'Sus IPs quedan en el historial de IPs.'),
    okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
      try { await http.delete(`itadmin/assets/${id}`); if (form.id === id) form.open = false; reloadTable(); loadAll(); } catch (e) { message.error(errorOf(e)); }
    } });
}
async function loadAll() { try { allAssets.value = (await http.get('itadmin/assets', { limit: -1 })).assets || []; } catch (e) { /* lists only */ } }

onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(errorOf(e)); }
  loadAll();
  // From a scan's review: "Create device" with what the scan saw.
  if (route.query.create) {
    const net = networks.value.find(n => n.id === Number(route.query.network_id));
    openForm(null, { ip_address: route.query.ip || '', ip_network_id: net?.id || null, location_id: net?.location_id,
      macs: route.query.mac ? [{ mac: route.query.mac, label: 'LAN' }] : [], details: route.query.hostname ? { hostname: route.query.hostname } : {},
      manufacturer: route.query.vendor || '', model: route.query.model || '', type: route.query.type || undefined, asset_tag: route.query.hostname ? String(route.query.hostname).split('.')[0].toUpperCase() : '' });
    router.replace({ query: {} });
  } else if (route.query.open) {
    openForm({ id: Number(route.query.open) });
  } else if (route.query.new) {
    // "+ Add" from another screen (HTD-IT, e.g. a location's empty count): a new device of that location / type.
    // From a home office (HTD-IT v357): the person and their home network come filled in.
    const homeNet = Number(route.query.home_network_id) || null;
    openForm(null, { location_id: Number(route.query.location_id) || undefined, type: route.query.type || (homeNet ? 'Computer' : undefined),
      ...(Number(route.query.employee_id) ? { employee_id: Number(route.query.employee_id) } : {}), ...(homeNet ? { ip_network_id: homeNet, work_mode: 'Home' } : {}) });
  }
});
</script>

<style scoped>
.as-cond { display: inline-flex; flex-direction: column; align-items: flex-start; padding: 1px 8px; border: 1px solid var(--k); border-radius: 6px; background: #fff; color: var(--k); font-size: 12px; font-weight: 600; line-height: 1.25; cursor: pointer; }
.as-cond small { font-weight: 400; font-size: 10.5px; }
.as-cond:disabled { cursor: default; }
.as-cond-pop { width: 330px; }
.as-ro { margin-bottom: 12px; }
.as-ro-head { display: flex; align-items: center; gap: 6px; font-weight: 600; margin-bottom: 8px; }
.as-ro-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px 16px; }
.as-ro-grid span { display: block; font-size: 11.5px; color: #605e5c; }
.as-ro-grid div > div { font-size: 13px; word-break: break-word; }
.as-pill { padding: 0 8px; border-radius: 10px; font-size: 12px; font-weight: 600; text-transform: capitalize; }
.as-pill--ok { background: #dff6dd; color: #107c10; }
.as-pill--bad { background: #fde7e9; color: #a4262c; }
.as-pill--off { background: #edebe9; color: #605e5c; }
.as-muted { color: #605e5c; font-size: 12px; }
.as-epres { margin-top: 12px; padding: 8px 10px; border: 1px solid #edebe9; border-radius: 8px; font-size: 13px; }
.as-epun { margin-top: 6px; max-height: 220px; overflow: auto; }
.as-cats { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px; }
.as-cat { border: 1px solid #e5e7eb; border-radius: 16px; padding: 3px 12px; font-size: 12px; color: #374151; background: #fff; }
.as-cat b { margin-left: 4px; color: #6b7280; }
.as-cat.on { border-color: #1677ff; background: #e6f4ff; color: #0958d9; }
.as-muted { color: #6b7280; font-size: 12px; }
.as-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.as-del { margin-left: 8px; color: #d13438; }
.as-dup { color: #d13438; font-weight: 700; }
.as-panel { max-height: calc(100vh - 160px); overflow-y: auto; }
.as-ptitle { display: flex; justify-content: space-between; align-items: center; font-size: 16px; margin-bottom: 8px; }
.as-sub { font-weight: 700; margin: 6px 0 4px; font-size: 13px; }
.as-sub a { margin-left: 6px; }
.as-iflabel { font-size: 12px; color: #4b5563; padding-bottom: 14px; }
.as-form :deep(.ant-form-item) { margin-bottom: 8px; }
.as-source pre { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 6px; font-size: 11px; white-space: pre-wrap; }
</style>
