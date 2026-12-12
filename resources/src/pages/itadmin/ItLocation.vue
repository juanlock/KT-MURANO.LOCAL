<template>
  <!-- IT Admin -> Location summary (2026-12-12, HTD-IT's admin/locations/_summary): General · NetMap · 1 Internet ·
       2 Telephony · 3 Network & Systems · 4 Services/Providers · Employees. FloorMap / Home Networks / Alerts come with
       their own sections of the migration (docs/itadmin-htd-migration.md). -->
  <div class="itl">
    <a-spin :spinning="loading">
      <div v-if="d" class="itl-head">
        <h2>{{ d.location.name }} <small v-if="d.location.code">{{ d.location.code }}</small></h2>
        <a @click="goBack(router, '/itadmin/network-map')">← {{ L('Back', 'Volver') }}</a>
      </div>
      <ItTabs v-if="d" id="ls" :tabs="tabs">
        <template #general>
          <div class="itl-grid">
            <div><b>{{ L('Office', 'Oficina') }}</b>{{ d.location.name }}</div>
            <div><b>{{ L('Manager', 'Encargado') }}</b>{{ d.location.manager || '—' }}</div>
            <div><b>{{ L('Phone', 'Teléfono') }}</b>{{ d.location.phone || '—' }}</div>
            <div><b>{{ L('Address', 'Dirección') }}</b>{{ d.location.address || '—' }}
              <a v-if="d.location.address" :href="`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(d.location.address)}`" target="_blank" rel="noopener">Maps</a></div>
          </div>
          <div class="itl-tiles">
            <div v-for="t in tiles" :key="t[0]" class="itl-tile"><span>{{ t[1] }}</span>{{ t[0] }}</div>
          </div>
          <h3 class="sec-h">{{ L('Who to call when something fails', 'A quién llamar cuando algo falla') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.services.providers" :columns="provCols" />
        </template>
        <template #netmap>
          <a @click="router.push({ path: '/itadmin/network-map', query: { location_id: d.location.id } })">{{ L('Open the network map', 'Abrir el mapa de red') }} →</a>
        </template>
        <template #internet>
          <h3 class="sec-h">{{ L('Internet lines', 'Líneas de Internet') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.internet.isps" :columns="ispCols" />
          <h3 class="sec-h">{{ L('Devices', 'Equipos') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.internet.devices" :columns="devCols" />
          <h3 class="sec-h">{{ L('Services', 'Servicios') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.internet.services" :columns="svcCols" />
        </template>
        <template #telephony>
          <h3 class="sec-h">{{ L('Phones', 'Teléfonos') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.telephony.devices" :columns="devCols" />
          <h3 class="sec-h">{{ L('Services', 'Servicios') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.telephony.services" :columns="svcCols" />
        </template>
        <template #systems>
          <h3 class="sec-h">{{ L('Networks', 'Redes') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.systems.networks" :columns="netCols" />
          <h3 class="sec-h">{{ L('Devices', 'Equipos') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.systems.devices" :columns="devCols" />
          <h3 class="sec-h">{{ L('Services', 'Servicios') }}</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.systems.services" :columns="svcCols" />
        </template>
        <template #services>
          <h3 class="sec-h">{{ L('Services', 'Servicios') }} ({{ d.areas.services.services.length }})</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.services.services" :columns="svcCols" />
          <h3 class="sec-h">{{ L('Providers', 'Proveedores') }} ({{ d.areas.services.providers.length }})</h3>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.areas.services.providers" :columns="provCols" />
        </template>
        <template #employees>
          <a-table size="small" :pagination="false" row-key="id" :data-source="d.employees" :columns="empCols" />
        </template>
      </ItTabs>
    </a-spin>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useBarTitle } from '../../composables/useBarTitle';
import { useTr } from '../../lib/useTr';
import { goBack } from '../../lib/goBack';
import ItTabs from './components/ItTabs.vue';

const L = useTr();
const route = useRoute();
const router = useRouter();
const d = ref(null);
const loading = ref(false);
useBarTitle(() => d.value?.location?.name || L('Location', 'Ubicación'));

const tabs = computed(() => [
  { key: 'general', label: L('General', 'General'), icon: 'fa-solid fa-building', color: '#0078d4' },
  { key: 'netmap', label: 'NetMap', icon: 'fa-solid fa-diagram-project', color: '#038387' },
  { key: 'internet', label: L('1·Internet', '1·Internet'), icon: 'fa-solid fa-globe', color: '#0078d4' },
  { key: 'telephony', label: L('2·Telephony', '2·Telefonía'), icon: 'fa-solid fa-phone', color: '#107c10' },
  { key: 'systems', label: L('3·Network & Systems', '3·Red y sistemas'), icon: 'fa-solid fa-network-wired', color: '#ca5010' },
  { key: 'services', label: L('4·Services/Providers', '4·Servicios/Proveedores'), icon: 'fa-solid fa-handshake', color: '#8764b8' },
  { key: 'employees', label: L('Employees', 'Empleados'), icon: 'fa-solid fa-users', color: '#d13438', badge: d.value?.employees?.length },
]);
// Overview first, then A→Z with its count (HTD-IT's tiles).
const tiles = computed(() => Object.entries(d.value?.tiles || {}).sort((a, b) => a[0].localeCompare(b[0])));

const devCols = [
  { title: L('Tag', 'Etiqueta'), dataIndex: 'asset_tag' }, { title: L('Type', 'Tipo'), dataIndex: 'type' },
  { title: L('Model', 'Modelo'), dataIndex: 'model' }, { title: 'IP', dataIndex: 'ip_address' }, { title: L('Assigned to', 'Asignado a'), dataIndex: 'employee' },
];
const ispCols = [
  { title: L('Line', 'Línea'), dataIndex: 'name' }, { title: L('Role', 'Rol'), dataIndex: 'role' }, { title: L('Provider', 'Proveedor'), dataIndex: 'provider' },
  { title: L('Type', 'Tipo'), dataIndex: 'connection_type' }, { title: L('Down/Up', 'Bajada/Subida'), customRender: ({ record }) => `${record.bandwidth_down ?? '—'}/${record.bandwidth_up ?? '—'}` },
  { title: L('Public IP', 'IP pública'), dataIndex: 'public_ip' }, { title: L('Account', 'Cuenta'), dataIndex: 'account_number' },
];
const svcCols = [
  { title: L('Service', 'Servicio'), dataIndex: 'name' }, { title: L('Category', 'Categoría'), dataIndex: 'category' },
  { title: L('Provider', 'Proveedor'), dataIndex: 'provider' }, { title: L('Support', 'Soporte'), dataIndex: 'support_phone' }, { title: L('Account', 'Cuenta'), dataIndex: 'account_number' },
];
const provCols = [
  { title: L('Provider', 'Proveedor'), dataIndex: 'name' }, { title: L('Service', 'Servicio'), dataIndex: 'service_type' },
  { title: L('Phone', 'Teléfono'), dataIndex: 'phone' }, { title: 'Email', dataIndex: 'email' }, { title: L('Account', 'Cuenta'), dataIndex: 'account_number' },
];
const netCols = [
  { title: L('Network', 'Red'), dataIndex: 'name' }, { title: L('Type', 'Tipo'), dataIndex: 'type' },
  { title: 'CIDR', customRender: ({ record }) => `${record.network_address}/${record.cidr}` }, { title: 'VLAN', dataIndex: 'vlan' }, { title: 'Gateway', dataIndex: 'gateway' },
];
const empCols = [
  { title: L('Employee', 'Empleado'), dataIndex: 'name' }, { title: L('Devices', 'Equipos'), customRender: ({ record }) => record.devices.join(', ') },
];

onMounted(async () => {
  loading.value = true;
  try { d.value = await http.get(`itadmin/locations/${route.params.id}/summary`); } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
});
</script>

<style scoped>
.itl-head { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 8px; }
.itl-head h2 { margin: 0; } .itl-head small { color: #888; font-weight: 400; margin-left: 6px; }
.itl-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 24px; margin-bottom: 12px; }
.itl-grid b { display: inline-block; min-width: 90px; color: #555; }
.itl-tiles { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
.itl-tile { border: 1px solid #e5e5e5; border-radius: 6px; padding: 6px 12px; min-width: 110px; }
.itl-tile span { display: block; font-size: 20px; font-weight: 600; color: #0078d4; }
</style>
