<template>
  <div class="page">
    <!-- IT Admin -> Locations (2026-11-28, from HTD-IT's locations + offices): where the networks and the devices are. -->
    <!-- HTD-IT's list (locations/index): Status · Actions · Name · Slug · Order · Manager · Main phone · Service address · counts · Created. -->
    <ItTable ref="tbl" endpoint="itadmin/locations" storage-id="locations" :title="L('Locations list', 'Lista de ubicaciones')" :columns="columns"
      :params="() => ({ itt: 1 })" :status-toggle="can.manage ? toggleStatus : null" :quick-view="r => router.push(`/itadmin/locations/${r.id}`)"
      :export-name="L('Locations', 'Ubicaciones')" :inline-url="can.manage ? 'itadmin/locations/:id/inline' : ''">
      <template #add>
        <button v-if="can.manage" class="itl-btn itl-btn--primary" @click="openForm()"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
      </template>
      <template #actions="{ record }">
        <a :title="L('Open', 'Abrir')" @click="router.push(`/itadmin/locations/${record.id}`)"><i class="fa fa-eye" /></a>
        <a v-if="can.manage" class="lo-act" :title="L('Edit', 'Editar')" @click="editRow(record)"><i class="fa fa-pen" /></a>
      </template>
      <template #delete="{ record }">
        <a v-if="can.manage" class="lo-del" :title="L('Delete', 'Eliminar')" @click="remove(record)"><i class="fa fa-trash" /></a>
      </template>
    </ItTable>

    <a-modal v-model:open="form.open" :title="form.id ? L('Edit location', 'Editar ubicación') : L('New location', 'Nueva ubicación')" :ok-text="L('Save', 'Guardar')" :confirm-loading="form.saving" @ok="save">
      <a-form layout="vertical">
        <a-row :gutter="10">
          <a-col :span="16"><a-form-item :label="L('Name', 'Nombre')" required><a-input v-model:value="form.d.name" /></a-form-item></a-col>
          <a-col :span="8"><a-form-item :label="L('Short code', 'Código corto')"><a-input v-model:value="form.d.code" :placeholder="L('e.g. Lima (scan files)', 'ej. Lima (archivos de escaneo)')" /></a-form-item></a-col>
          <a-col :span="24"><a-form-item :label="L('Address', 'Dirección')"><a-textarea v-model:value="form.d.address" :rows="2" /></a-form-item></a-col>
          <a-col :span="24"><a-form-item :label="L('Billing address', 'Dirección de facturación')"><a-textarea v-model:value="form.d.billing_address" :rows="2" /></a-form-item></a-col>
          <a-col :span="12"><a-form-item :label="L('Main phone', 'Teléfono principal')"><PhoneInput v-model:value="form.d.main_phone" /></a-form-item></a-col>
          <a-col :span="12"><a-form-item :label="L('Other phone', 'Otro teléfono')"><PhoneInput v-model:value="form.d.phone" /></a-form-item></a-col>
          <a-col :span="12"><a-form-item :label="L('Manager', 'Responsable')"><a-select v-model:value="form.d.manager_employee_id" allow-clear show-search option-filter-prop="label" :options="employeeOptions" /></a-form-item></a-col>
          <a-col :span="12"><a-form-item :label="L('Murano location (optional)', 'Local de Murano (opcional)')"><a-select v-model:value="form.d.warehouse_id" allow-clear :options="warehouseOptions" /></a-form-item></a-col>
          <a-col :span="6"><a-form-item :label="L('Order', 'Orden')"><a-input-number v-model:value="form.d.sort_order" :min="0" style="width: 100%" /></a-form-item></a-col>
          <a-col :span="6"><a-form-item :label="L('Status', 'Estado')"><a-select v-model:value="form.d.status" :options="[{ value: 'Active', label: L('Active', 'Activa') }, { value: 'Inactive', label: L('Inactive', 'Inactiva') }]" /></a-form-item></a-col>
          <a-col :span="24"><a-form-item :label="L('Notes', 'Notas')"><a-textarea v-model:value="form.d.notes" :rows="2" /></a-form-item></a-col>
        </a-row>
      </a-form>
    </a-modal>
    <ItLocationClose :open="closing.open" :location-id="closing.id" :mode="closing.mode" @close="closeDone" />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { message, Modal } from 'ant-design-vue';
import ItTable from './components/ItTable.vue';
import ItLocationClose from './components/ItLocationClose.vue';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';
import { useRoute, useRouter } from 'vue-router';
import { useTr } from '../../lib/useTr';

const L = useTr();
const route = useRoute();
useBarTitle(() => L('Locations', 'Ubicaciones'));
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const router = useRouter();
const tbl = ref(null);
const { dateTime } = useFormat();
const opts = ref({});
const can = computed(() => opts.value.can || {});
// HTD-IT: each count opens its records of the location; a 0 is "+ Add" (a new one of that location), for who may add.
const LIST = { assets_count: ['assets', ''], printers_count: ['assets/printers', 'Printer'], servers_count: ['assets/servers', 'Server'], phones_count: ['assets/phones', 'Phone'],
  licenses_count: ['licenses'], providers_count: ['providers'], isp_count: ['isp'], networks_count: ['networks'], passwords_count: ['passwords'] };
const countTo = (key, r) => {
  const [list, type] = LIST[key];
  if (r[key] || !can.value.manage) return `/itadmin/${list}?location_id=${r.id}`;
  if (list === 'passwords') return `/itadmin/passwords?ctx=1&location_id=${r.id}`;
  return `/itadmin/${list.split('/')[0]}?new=1&location_id=${r.id}${type ? '&type=' + encodeURIComponent(type) : ''}`;
};
const n = (key, en, es) => ({ key, title: L(en, es), type: 'num', align: 'center',
  ...(LIST[key] ? { to: r => countTo(key, r), format: r => (r[key] ? r[key] : can.value.manage ? '+ ' + L('Add', 'Agregar') : '0'),
    cellClass: r => (r[key] ? '' : 'lo-add') } : {}) });
const columns = computed(() => [
  { key: 'name', title: L('Name', 'Nombre'), core: true, editable: { field: 'name' } }, { key: 'code', title: L('Slug', 'Código'), editable: { field: 'code' } },
  { key: 'sort_order', title: L('Order', 'Orden'), type: 'num', editable: { field: 'sort_order' } },
  { key: 'manager', title: L('Manager', 'Responsable'), editable: { field: 'manager_employee_id', type: 'select', options: employeeOptions.value } },
  { key: 'main_phone', title: L('Main phone', 'Teléfono principal'), editable: { field: 'main_phone' } },
  { key: 'address', title: L('Service address', 'Dirección de servicio'), editable: { field: 'address', type: 'textarea' } },
  n('employees_count', 'Employees', 'Empleados'), n('assets_count', 'Assets #', 'Equipos #'), n('printers_count', 'Printers', 'Impresoras'),
  n('servers_count', 'Servers', 'Servidores'), n('phones_count', 'Phones', 'Teléfonos'), n('licenses_count', 'Licenses #', 'Licencias #'),
  n('providers_count', 'Providers #', 'Proveedores #'), n('isp_count', 'ISP', 'ISP'), n('networks_count', 'IP networks', 'Redes IP'),
  ...(can.value.passwords ? [n('passwords_count', 'Passwords', 'Contraseñas')] : []),
  { key: 'created_at', title: L('Created', 'Creada'), type: 'date', code: true, format: r => (r.created_at ? dateTime(r.created_at) : '') },
  { key: 'billing_address', title: L('Billing address', 'Dirección de facturación'), hidden: true },
  { key: 'phone', title: L('Other phone', 'Otro teléfono'), hidden: true },
]);
// HTD-IT: switching a location off / deleting it first asks where each kind of its records goes (ItLocationClose).
const closing = reactive({ open: false, id: null, mode: 'off', done: null });
const askClose = (r, mode) => new Promise(resolve => Object.assign(closing, { open: true, id: r.id, mode, done: resolve }));
function closeDone(ok) { closing.open = false; closing.done?.(ok); closing.done = null; if (ok) tbl.value?.reload(); }
const toggleStatus = (r, on) => (on ? http.post(`itadmin/locations/${r.id}/status`, { active: 1 }) : askClose(r, 'off'));
async function editRow(r) {
  const { locations } = await http.get('itadmin/locations');
  openForm((locations || []).find(x => x.id === r.id) || r);
}
function remove(r) { askClose(r, 'delete'); }

const employeeOptions = computed(() => sortByLabel((opts.value.employees || []).map(e => ({ value: e.id, label: e.name }))));
const warehouseOptions = computed(() => sortByLabel((opts.value.warehouses || []).map(w => ({ value: w.id, label: w.name }))));
const blank = () => ({ name: '', code: '', address: '', billing_address: '', main_phone: '', phone: '', manager_employee_id: null, warehouse_id: null, sort_order: 100, status: 'Active', notes: '' });
const form = reactive({ open: false, id: null, saving: false, d: blank() });
function openForm(r) {
  form.id = r?.id || null;
  form.d = blank();
  if (r) Object.keys(form.d).forEach(k => { if (r[k] !== undefined && r[k] !== null) form.d[k] = r[k]; });
  form.open = true;
}
async function save() {
  form.saving = true;
  try {
    if (form.id) await http.put(`itadmin/locations/${form.id}`, form.d); else await http.post('itadmin/locations', form.d);
    message.success(L('Saved', 'Guardado'));
    form.open = false;
    tbl.value?.reload();
  } catch (e) { message.error(errorOf(e)); } finally { form.saving = false; }
}
onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(errorOf(e)); }
  // ?open=<id>: the Location summary's [Edit] opens the form straight away (HTD's frame form).
  const want = Number(route.query.open);
  if (want) editRow({ id: want });
});
</script>

<style scoped>
.lo-act { margin-left: 8px; }
.lo-del { color: #d13438; }
:deep(.lo-add) { color: #107c10 !important; font-weight: 600; font-size: 12px; }
</style>
