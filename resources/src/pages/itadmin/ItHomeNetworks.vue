<template>
  <div class="page">
    <!-- IT Admin -> Home Networks as HTD-IT (home-offices/index, 2026-12-13): Person · Location · Address · Home network ·
         Router IP · Router · Internet · # Devices · Devices · VPN user; every other field hidden. A row opens the Home office form. -->
    <ItTable v-if="opts.locations" ref="tbl" endpoint="itadmin/home-offices" storage-id="home-offices" :title="L('Home Networks', 'Redes de casa')"
      :columns="columns" :params="tableParams" :status-toggle="opts.can?.manage ? toggleStatus : null" :quick-view="openHome" :actions-width="70">
      <template #add>
        <button v-if="opts.can?.manage" class="itl-btn itl-btn--primary" @click="openHome()"><i class="fa fa-plus" /> {{ L('Home network', 'Red de casa') }}</button>
      </template>
      <template #toolbar>
        <a-select v-model:value="filters.location_id" allow-clear size="small" :placeholder="L('Location', 'Ubicación')" :options="locationOptions"
          style="width: 170px" :dropdown-style="{ minWidth: '260px' }" @change="reloadTable" />
      </template>
      <template #actions="{ record }">
        <a :title="L('Edit this home network (address, router, devices, VPN)', 'Editar esta red de casa (dirección, router, equipos, VPN)')" @click="openHome(record)"><i class="fa fa-pen" /></a>
      </template>
      <template #delete="{ record }">
        <a v-if="opts.can?.manage" class="it-act it-del" :title="L('Delete', 'Eliminar')" @click="remove(record)"><i class="fa fa-trash" /></a>
      </template>
    </ItTable>
  </div>
</template>

<script setup>
import '@fortawesome/fontawesome-free/css/all.min.css';
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import ItTable from './components/ItTable.vue';
import { openFrame } from './components/frameModal';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
const { dateTime } = useFormat();
const route = useRoute();
useBarTitle(() => L('Home Networks', 'Redes de casa'));
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };

const opts = ref({});
const filters = reactive({ location_id: route.query.location_id ? Number(route.query.location_id) : undefined });
const tbl = ref(null);
const tableParams = () => ({ itt: 1, ...filters });
const reloadTable = () => tbl.value?.reload();
const toggleStatus = (r, on) => http.put(`itadmin/networks/${r.id}/status`, { active: on ? 1 : 0 });
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));

const columns = computed(() => [
  { key: 'person', title: L('Person', 'Persona'), core: true, format: r => [r.person, r.city && `(${r.city})`].filter(Boolean).join(' ') },
  { key: 'location', title: L('Location', 'Ubicación') },
  { key: 'home_address', title: L('Address', 'Dirección') },
  { key: 'range', title: L('Home network', 'Red de casa'), code: true },
  { key: 'gateway', title: L('Router IP', 'IP del router'), code: true },
  { key: 'router', title: 'Router', format: r => r.router || L('not set', 'sin definir') },
  { key: 'isp', title: 'Internet' },
  { key: 'devices_count', title: L('# Devices', '# Equipos'), type: 'num' },
  { key: 'devices', title: L('Devices', 'Equipos'), sorter: false },
  { key: 'vpn', title: L('VPN user', 'Usuario VPN'), sorter: false },
  { key: 'name', title: L('Network name', 'Nombre de la red'), hidden: true },
  { key: 'home_phone', title: L('Home office phone', 'Teléfono de la casa'), hidden: true },
  { key: 'home_billing_address', title: L('Billing address', 'Dirección de facturación'), hidden: true },
  { key: 'notes', title: L('Notes', 'Notas'), hidden: true },
  { key: 'source_note', title: L('Source', 'Origen'), hidden: true },
  { key: 'created_at', title: L('Created', 'Creado'), hidden: true, type: 'date', code: true, format: r => (r.created_at ? dateTime(r.created_at) : '') },
]);

function openHome(r) {
  openFrame(`/itadmin/home-offices/${r ? r.id : 'new'}${!r && filters.location_id ? `?location_id=${filters.location_id}` : ''}`,
    { title: r ? `${L('Home office', 'Trabajo en casa')} — ${r.person || r.name}` : L('New home office', 'Nuevo trabajo en casa'), form: true, onSaved: reloadTable });
}
function remove(r) {
  Modal.confirm({
    title: L('Delete this home network?', '¿Eliminar esta red de casa?'),
    content: L('Its devices stay, without this network.', 'Sus equipos se quedan, sin esta red.'),
    okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'),
    async onOk() { try { await http.delete(`itadmin/home-offices/${r.id}`); reloadTable(); } catch (e) { message.error(errorOf(e)); } },
  });
}
onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(errorOf(e)); }
  if (Number(route.query.open)) openHome({ id: Number(route.query.open) });
});
</script>

<style scoped>
.it-act { margin-left: 8px; }
.it-del { color: #d13438; }
</style>
