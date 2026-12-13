<template>
  <div class="page">
    <!-- IP Address (HTD-IT ip-networks/addresses.blade.php, 2026-12-08): "which device has this IP". A location, one folder tab
         per network of it, the table = every host IP of the open network (free ones too), one row per device using it. -->
    <div class="ipa-title">
      <span class="ipa-name"><i class="fa fa-location-crosshairs" /> {{ L('IP Address', 'Direcciones IP') }}</span>
      <span class="ipa-count">({{ shownRows.length }})</span>
      <a-select v-model:value="locationId" allow-clear size="small" :placeholder="L('All locations', 'Todas las ubicaciones')" :options="locationOptions"
        style="width: 200px" :dropdown-style="{ minWidth: '260px' }" />
    </div>

    <div v-if="!nets.length" class="ipa-muted">{{ L('No network at this location yet.', 'Todavía no hay redes en esta ubicación.') }}</div>
    <ItTabs v-else id="ipa" v-model="netKey" class="ipa-tabs" :tabs="tabs" />

    <div v-if="current" class="ipa-toolbar">
      <button v-if="opts.can?.manage" class="ipa-btn ipa-btn--primary" :title="L('Assign an IP of this network to a device', 'Asignar una IP de esta red a un equipo')" @click="openAssign()">
        <i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
      <!-- says what its next click does (like Show / Hide inactive): red "Hide free" while the free IPs show, orange "Show free" -->
      <button class="ipa-btn" :class="hideFree ? 'ipa-btn--orange' : 'ipa-btn--red'" @click="hideFree = !hideFree">
        <i class="fa" :class="hideFree ? 'fa-eye' : 'fa-eye-slash'" /> {{ hideFree ? L('Show free', 'Mostrar libres') : L('Hide free', 'Ocultar libres') }}</button>
      <button class="ipa-btn" :title="L('The scans made of this network', 'Los escaneos de esta red')" @click="openFrame(`/itadmin/scans?network_id=${current.id}`, { title: L('Scans', 'Escaneos') + ' — ' + current.name })">
        <i class="fa fa-satellite-dish" /> {{ L('Scans', 'Escaneos') }}</button>
      <a-input v-model:value="search" size="small" allow-clear :placeholder="L('Find: IP, device, hostname…', 'Buscar: IP, equipo, hostname…')" style="width: 230px; margin-left: auto" />
    </div>

    <a-table v-if="current" class="ipa-table it-tbl" size="small" :columns="columns" :data-source="shownRows" :loading="loading" row-key="key"
      :pagination="{ pageSize: 100, size: 'small', showSizeChanger: true, pageSizeOptions: ['50', '100', '256', '500'] }" :row-class-name="r => 'ipa-' + r.state">
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'actions'">
          <a v-if="!record.tag && opts.can?.manage" :title="L('Assign', 'Asignar')" @click="openAssign(record.ip)"><i class="fa fa-link" /></a>
          <a v-if="record.tag && opts.can?.manage" class="ipa-del" :title="L('Remove', 'Quitar')" @click="unassign(record)"><i class="fa fa-link-slash" /></a>
          <a v-if="record.has_history" class="ipa-act" :title="L('History', 'Historial')" @click="history(record)"><i class="fa fa-clock-rotate-left" /></a>
        </template>
        <span v-else-if="column.key === 'ip'" class="ipa-mono"><b>{{ record.ip }}</b></span>
        <span v-else-if="column.key === 'state'" class="ipa-state" :style="{ '--c': STATE[record.state][1] }">{{ L(...STATE[record.state][0]) }}</span>
        <a v-else-if="column.key === 'device' && record.tag" class="ipa-dev" @click="openFrame(`/itadmin/assets?open=${record.asset_id}`, { title: record.tag, form: true, onSaved: load })">{{ record.tag }}</a>
        <span v-else-if="column.key === 'modified'">{{ record.modified ? dateTime(record.modified) : '' }}</span>
        <span v-else-if="column.key === 'iface'">{{ IFACE[record.iface] || record.iface }}</span>
        <span v-else-if="['mask', 'gateway'].includes(column.key)" class="ipa-mono">{{ record[column.key] }}</span>
      </template>
    </a-table>

    <!-- Assign: IP · device (find box + the location's devices) · interface -->
    <a-modal v-model:open="dlg.open" :title="L('Assign IP', 'Asignar IP')" :ok-text="L('Assign', 'Asignar')" :cancel-text="L('Cancel', 'Cancelar')" :confirm-loading="dlg.saving" @ok="assign">
      <div class="ipa-muted">{{ current?.name }} · {{ current?.network_address }}/{{ current?.cidr }}</div>
      <a-form layout="vertical">
        <a-form-item :label="L('IP address', 'Dirección IP')"><a-input v-model:value="dlg.ip" class="ipa-mono" /></a-form-item>
        <a-form-item :label="L('Device', 'Equipo')">
          <a-select v-model:value="dlg.asset_id" show-search option-filter-prop="label" :options="deviceOptions" :placeholder="L('Find: tag, hostname, type, IP…', 'Buscar: etiqueta, hostname, tipo, IP…')" :dropdown-style="{ minWidth: '260px' }" />
        </a-form-item>
        <a-form-item :label="L('Interface', 'Interfaz')"><a-select v-model:value="dlg.iface" :options="ifaceOptions" /></a-form-item>
      </a-form>
    </a-modal>

    <a-modal v-model:open="hist.open" :title="L('History of ', 'Historial de ') + hist.ip" :footer="null" width="760px">
      <a-table class="it-tbl" :data-source="hist.rows" :columns="histCols" size="small" :pagination="false" row-key="first_at">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'when'">{{ dateTime(record.last_at) }}<span v-if="record.times_seen > 1" class="ipa-muted"> · {{ record.times_seen }}×</span></template>
        </template>
      </a-table>
    </a-modal>
  </div>
</template>

<script setup>
import './itLook.css';
/** IP Address (itadmin/ip-addresses): the IPs of each network of a location and who has them; same source as a network's IP list. */
import '@fortawesome/fontawesome-free/css/all.min.css';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import ItTabs from './components/ItTabs.vue';
import { openFrame } from './components/frameModal';

const L = useTr();
const { dateTime } = useFormat();
const route = useRoute();
useBarTitle(() => L('IP Address', 'Direcciones IP'));
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };

const STATE = { gateway: [['Gateway', 'Gateway'], '#0078d4'], used: [['In use', 'En uso'], '#107c10'], dup: [['Duplicate', 'Duplicada'], '#d13438'],
  dhcp: [['DHCP pool', 'Rango DHCP'], '#8764b8'], free: [['Free', 'Libre'], '#64748b'] };
const IFACE = { lan: 'LAN', wifi: 'Wi-Fi', wan: 'WAN / ISP', mgmt: 'MGMT', extra: L('Additional', 'Adicional') };

const opts = ref({});
const assets = ref([]);
const locationId = ref(route.query.location_id ? Number(route.query.location_id) : Number(localStorage.getItem('itCurrentLocation')) || undefined);
const netKey = ref('');
const data = ref(null);
const loading = ref(false);
const hideFree = ref(false);
const search = ref('');

const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const locName = id => (opts.value.locations || []).find(l => l.id === id)?.name || '';
// Networks of the location (every location: each tab says its location); the IP list goes up to /20.
const nets = computed(() => (opts.value.networks || [])
  .filter(n => n.status !== 'Inactive' && n.type !== 'LAN-HOME' && n.cidr >= 20 && (!locationId.value || n.location_id === locationId.value))
  .sort((a, b) => locName(a.location_id).localeCompare(locName(b.location_id)) || a.name.localeCompare(b.name)));
const tabs = computed(() => nets.value.map(n => ({ key: String(n.id), label: (locationId.value ? '' : locName(n.location_id) + ' · ') + n.name,
  title: `${n.network_address}/${n.cidr}`, color: n.type === 'WAN' ? '#d13438' : n.is_wifi && !n.is_wired ? '#ca5010' : '#038387' })));
const current = computed(() => nets.value.find(n => String(n.id) === netKey.value) || null);
watch(nets, list => { if (!list.some(n => String(n.id) === netKey.value)) netKey.value = list[0] ? String(list[0].id) : ''; }, { immediate: true });
watch(locationId, v => { if (v) localStorage.setItem('itCurrentLocation', v); });

async function load() {
  if (!current.value) { data.value = null; return; }
  loading.value = true;
  try { data.value = await http.get(`itadmin/networks/${current.value.id}/ips`); } catch (e) { message.error(errorOf(e)); data.value = null; } finally { loading.value = false; }
}
watch(netKey, load);

// One row per device using an IP; a free IP is one row too.
const rows = computed(() => {
  const d = data.value;
  if (!d) return [];
  const out = [];
  for (const r of d.rows) {
    const base = { ip: r.ip, mask: d.network.mask, gateway: d.network.gateway, has_history: r.has_history };
    if (!r.holders.length) {
      out.push({ ...base, key: r.ip, state: r.gateway ? 'gateway' : r.dhcp ? 'dhcp' : 'free' });
    } else {
      r.holders.forEach((h, i) => out.push({ ...base, key: `${r.ip}#${i}`, asset_id: h.asset_id, tag: h.tag, type: h.type, host: h.hostname, iface: h.iface,
        modified: h.modified, notes: h.notes, state: r.holders.length > 1 ? 'dup' : r.gateway ? 'gateway' : 'used' }));
    }
  }
  return out;
});
const shownRows = computed(() => {
  const s = search.value.trim().toLowerCase();
  return rows.value.filter(r => (!hideFree.value || r.tag || r.state === 'gateway')
    && (!s || [r.ip, r.tag, r.host, r.type].some(v => v && String(v).toLowerCase().includes(s))));
});
const columns = computed(() => [
  { key: 'actions', title: L('Actions', 'Acciones'), width: 80 },
  { key: 'ip', title: L('IP address', 'Dirección IP'), width: 140 },
  { key: 'mask', title: L('Mask', 'Máscara'), width: 130 },
  { key: 'gateway', title: 'Gateway', width: 120 },
  { key: 'state', title: L('State', 'Estado'), width: 110 },
  { key: 'device', title: L('Device', 'Equipo'), dataIndex: 'tag' },
  { key: 'type', title: L('Type', 'Tipo'), dataIndex: 'type' },
  { key: 'host', title: 'Hostname', dataIndex: 'host' },
  { key: 'iface', title: L('Interface', 'Interfaz') },
  { key: 'modified', title: L('Date modified', 'Fecha de modificación'), width: 150 },
  { key: 'notes', title: L('Notes', 'Notas'), dataIndex: 'notes', ellipsis: true },
]);

// Assign: the first free IP proposed.
const dlg = reactive({ open: false, saving: false, ip: '', asset_id: null, iface: 'lan' });
const deviceOptions = computed(() => sortByLabel(assets.value.filter(a => a.location_id === current.value?.location_id)
  .map(a => ({ value: a.id, label: [a.asset_tag, a.type, a.details?.hostname, a.ip_address].filter(Boolean).join(' · ') }))));
const ifaceOptions = computed(() => (data.value?.network.kinds || ['lan']).map(k => ({ value: k, label: IFACE[k] || k })));
function openAssign(ip) {
  const free = rows.value.find(r => r.state === 'free');
  Object.assign(dlg, { open: true, ip: ip || free?.ip || '', asset_id: null, iface: (data.value?.network.kinds || ['lan'])[0] || 'lan' });
}
async function assign() {
  dlg.saving = true;
  try {
    await http.post(`itadmin/networks/${current.value.id}/ips/assign`, { ip: dlg.ip, asset_id: dlg.asset_id, iface: dlg.iface });
    dlg.open = false;
    message.success(L('Assigned', 'Asignada'));
    load();
  } catch (e) { message.error(errorOf(e)); } finally { dlg.saving = false; }
}
function unassign(r) {
  Modal.confirm({ title: L(`Take ${r.tag} off ${r.ip}?`, `¿Quitar ${r.tag} de ${r.ip}?`), okText: L('Yes', 'Sí'), cancelText: L('No', 'No'), async onOk() {
    try { await http.post(`itadmin/networks/${current.value.id}/ips/unassign`, { ip: r.ip, asset_id: r.asset_id }); load(); } catch (e) { message.error(errorOf(e)); }
  } });
}
const hist = reactive({ open: false, ip: '', rows: [] });
async function history(r) {
  hist.ip = r.ip;
  hist.rows = (await http.get(`itadmin/networks/${current.value.id}/ips/history`, { ip: r.ip })).rows || [];
  hist.open = true;
}
const histCols = computed(() => [
  { title: L('Event', 'Evento'), dataIndex: 'event', key: 'event', width: 100 }, { title: L('Device', 'Equipo'), dataIndex: 'asset_tag', key: 'tag' },
  { title: 'Hostname', dataIndex: 'hostname', key: 'host' }, { title: 'MAC', dataIndex: 'mac', key: 'mac' },
  { title: L('Source', 'Origen'), dataIndex: 'source', key: 'src' }, { title: L('When', 'Cuándo'), key: 'when', width: 170 },
]);

onMounted(async () => {
  try {
    opts.value = await http.get('itadmin/options');
    assets.value = (await http.get('itadmin/assets', { limit: -1 })).assets || [];
  } catch (e) { message.error(errorOf(e)); }
  if (route.query.network_id) netKey.value = String(route.query.network_id);
  load();
});
</script>

<style scoped>
.ipa-title { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
.ipa-name { font-size: 18px; font-weight: 600; color: #0f172a; }
.ipa-count { color: #64748b; margin-right: 8px; }
.ipa-muted { color: #64748b; font-size: 12.5px; margin-bottom: 6px; }
.ipa-toolbar { display: flex; align-items: center; gap: 6px; margin: 8px 0 6px; }
.ipa-btn { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #d0d7de; background: #fff; color: #1f2937; border-radius: 4px; padding: 3px 10px; font-size: 12.5px; cursor: pointer; }
.ipa-btn:hover { border-color: #0078d4; color: #0078d4; }
.ipa-btn--primary { background: #0078d4; border-color: #0078d4; color: #fff; }
.ipa-btn--primary:hover { background: #106ebe; color: #fff; }
.ipa-btn--red { border-color: #d13438; color: #d13438; }
.ipa-btn--orange { border-color: #ca5010; color: #ca5010; }
.ipa-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.ipa-state { color: var(--c); background: color-mix(in srgb, var(--c) 12%, transparent); border: 1px solid color-mix(in srgb, var(--c) 35%, transparent);
  border-radius: 6px; padding: 0 8px; font-size: 11.5px; font-weight: 700; line-height: 20px; white-space: nowrap; }
.ipa-dev { color: #0078d4; font-weight: 600; }
.ipa-del { color: #d13438; }
.ipa-act { margin-left: 8px; }
.ipa-table :deep(td) { white-space: nowrap; padding-top: 3px !important; padding-bottom: 3px !important; }
.ipa-table :deep(.ant-table-thead > tr > th) { background: #1e293b !important; color: #fff !important; white-space: nowrap; }
.ipa-tabs :deep(.itt-body) { display: none; }
.ipa-table :deep(tr.ipa-free td) { color: #94a3b8; }
.ipa-table :deep(tr.ipa-dup td) { background: color-mix(in srgb, #d13438 7%, #fff); }
</style>
