<template>
  <div class="page">
    <!-- IT Admin -> Networks (2026-11-29, from HTD-IT's network diagram): one location in the flow order:
         Internet (ISP lines) -> Firewalls -> Networks -> Network devices (by uplink) -> what is on each network. -->
    <div class="nm-bar">
      <a-select v-if="!embedLocation" v-model:value="locationId" :placeholder="L('Location', 'Ubicación')" :options="locationOptions" style="width: 240px" @change="v => (v ? router.push(`/itadmin/locations/${v}`) : load())" />
      <router-link v-if="locationId && !embedLocation" :to="`/itadmin/locations/${locationId}`">{{ L('Location summary', 'Resumen de la ubicación') }} →</router-link>
      <a-tag v-if="data?.unlinked" color="red">{{ data.unlinked }} {{ L('devices with an IP outside every network', 'equipos con IP fuera de toda red') }}</a-tag>
      <a-button v-if="can.scan && locationId" @click="openFrame(`/itadmin/locations/${locationId}/scan`, { title: L('Scan the whole location', 'Escanear toda la ubicación') })"><ScanOutlined /> {{ L('Scan the whole location', 'Escanear toda la ubicación') }}</a-button>
    </div>

    <a-empty v-if="!locationId" :description="L('Pick a location.', 'Elige una ubicación.')" />
    <a-spin v-else :spinning="loading">
      <div v-if="data" class="nm-flow">
        <div class="nm-col">
          <div class="nm-h"><GlobalOutlined /> {{ L('1 · Internet', '1 · Internet') }}</div>
          <PermLink v-for="i in data.isps" :key="i.id" to="/itadmin/isp" permission="itadmin_view" class="nm-card isp">
            <b>{{ i.name }}</b><a-tag :color="i.role === 'Primary' ? 'blue' : 'orange'" class="nm-tag">{{ i.role }}</a-tag>
            <div class="nm-muted">{{ i.provider || '—' }} · {{ i.connection_type || '' }}</div>
            <div class="nm-muted">{{ i.bandwidth_down || '?' }} / {{ i.bandwidth_up || '?' }} Mbps<span v-if="i.public_ip" class="nm-mono"> · {{ i.public_ip }}</span></div>
          </PermLink>
          <div v-if="!data.isps.length" class="nm-none">{{ L('No ISP line', 'Sin línea ISP') }}</div>
        </div>
        <div class="nm-arrow">→</div>
        <div class="nm-col">
          <div class="nm-h"><SafetyOutlined /> {{ L('Firewalls', 'Firewalls') }}</div>
          <router-link v-for="f in data.firewalls" :key="f.id" :to="`/itadmin/assets?open=${f.id}`" class="nm-card fw">
            <b>{{ f.tag }}</b><div class="nm-muted">{{ f.model || '' }}</div>
            <div class="nm-mono nm-muted">{{ [f.wan, f.ip].filter(Boolean).join(' · ') }}</div>
            <div class="nm-muted">{{ ispsOf(f.id) }}</div>
          </router-link>
          <div v-if="!data.firewalls.length" class="nm-none">{{ L('No firewall', 'Sin firewall') }}</div>
        </div>
        <div class="nm-arrow">→</div>
        <div class="nm-col wide">
          <div class="nm-h"><ApartmentOutlined /> {{ L('Networks', 'Redes') }}</div>
          <div v-for="n in data.networks" :key="n.id" class="nm-card net" :class="'t-' + (n.type || 'LAN')">
            <div><b>{{ n.name }}</b> <a-tag class="nm-tag">{{ n.type }}</a-tag><span v-if="n.vlan" class="nm-muted"> VLAN {{ n.vlan }}</span></div>
            <div class="nm-mono">{{ n.cidr }}<span v-if="n.gateway" class="nm-muted"> · GW {{ n.gateway }}</span></div>
            <div v-if="n.ssids.length" class="nm-muted"><WifiOutlined /> {{ n.ssids.join(' · ') }}</div>
            <div class="nm-chips"><span v-for="(c, t) in n.devices" :key="t" class="nm-chip">{{ c }} {{ t }}</span></div>
          </div>
          <div v-if="!data.networks.length" class="nm-none">{{ L('No network', 'Sin redes') }}</div>
        </div>
        <div class="nm-arrow">→</div>
        <div class="nm-col wide">
          <div class="nm-h"><ClusterOutlined /> {{ L('Network devices', 'Equipos de red') }}</div>
          <div v-for="d in tree" :key="d.id" class="nm-dev" :style="{ marginLeft: d.depth * 18 + 'px' }">
            <span v-if="d.depth" class="nm-muted">└ </span>
            <router-link :to="`/itadmin/assets?open=${d.id}`"><b>{{ d.tag }}</b></router-link>
            <span class="nm-muted"> {{ d.type }}<span v-if="d.ip" class="nm-mono"> · {{ d.ip }}</span><span v-if="d.medium"> · {{ d.medium }}</span></span>
          </div>
          <div v-if="!tree.length" class="nm-none">{{ L('No network devices', 'Sin equipos de red') }}</div>
          <div class="nm-h" style="margin-top: 12px">{{ L('All devices', 'Todos los equipos') }}</div>
          <div class="nm-chips"><span v-for="(c, t) in data.counts" :key="t" class="nm-chip">{{ c }} {{ t }}</span></div>
        </div>
      </div>
    </a-spin>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import { ApartmentOutlined, ClusterOutlined, GlobalOutlined, SafetyOutlined, ScanOutlined, WifiOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useTr } from '../../lib/useTr';
import { openFrame } from './components/frameModal';

const L = useTr();
useBarTitle(() => L('Networks', 'Redes'));
const route = useRoute();
const router = useRouter();
const opts = ref({});
// Embedded in the Location summary's NetMap tab: the location comes as a prop and the selector hides.
const props = defineProps({ embedLocation: { type: Number, default: null } });
const locationId = ref(props.embedLocation || (route.query.location_id ? Number(route.query.location_id) : null));
// HTD-IT: networks?location=X is the location's page (General, NetMap, FloorMap, the 4 areas...) -- open it there.
if (!props.embedLocation && route.query.location_id) router.replace(`/itadmin/locations/${route.query.location_id}`);
const data = ref(null);
const loading = ref(false);
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const ispsOf = fw => (data.value?.isps || []).filter(i => i.firewall_asset_id === fw).map(i => i.name).join(' · ');
/** Network devices as a tree by "connected to" (uplink); the firewall's children first. */
const tree = computed(() => {
  const devs = data.value?.devices || [];
  const ids = new Set(devs.map(d => d.id));
  const out = [];
  const walk = (parent, depth) => devs.filter(d => (parent === null ? !d.uplink || !ids.has(d.uplink) : d.uplink === parent))
    .sort((a, b) => ['Firewall', 'Router', 'Switch', 'Access Point', 'Server'].indexOf(a.type) - ['Firewall', 'Router', 'Switch', 'Access Point', 'Server'].indexOf(b.type))
    .forEach(d => { out.push({ ...d, depth }); if (depth < 8) walk(d.id, depth + 1); });
  walk(null, 0);
  return out;
});
const { dateTime } = useFormat();
const can = computed(() => opts.value.can || {});
const errorOf = e => e?.data?.message || e.message;
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }
async function load() {
  if (!locationId.value) return;
  loading.value = true;
  try { data.value = await http.get('itadmin/network-map', { location_id: locationId.value }); } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
}
onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(e?.data?.message || e.message); }
  // HTD-IT: the menu's Branch Locations (networks, no location) opens the FIRST location's page, not a bare map.
  if (!props.embedLocation && !locationId.value) {
    const first = (opts.value.locations || []).find(x => x.status !== 'Inactive') || opts.value.locations?.[0];
    if (first) { router.replace(`/itadmin/locations/${first.id}`); return; }
  }
  locationId.value ||= opts.value.locations?.[0]?.id || null;
  load();
});
</script>

<style scoped>
.nm-bar { display: flex; gap: 8px; align-items: center; margin-bottom: 10px; flex-wrap: wrap; }
.nm-flow { display: flex; gap: 8px; align-items: flex-start; overflow-x: auto; padding-bottom: 6px; }
.nm-col { min-width: 200px; flex: 1; display: flex; flex-direction: column; gap: 6px; }
.nm-col.wide { min-width: 260px; flex: 1.4; }
.nm-arrow { font-size: 22px; color: #9ca3af; padding-top: 30px; }
.nm-h { font-weight: 700; font-size: 13px; color: #374151; margin-bottom: 2px; }
.nm-card { display: block; border: 1px solid #e5e7eb; border-left: 4px solid #94a3b8; border-radius: 8px; padding: 6px 8px; background: #fff; color: #111827; }
.nm-card.isp { border-left-color: #0063b1; }
.nm-card.fw { border-left-color: #d13438; }
.nm-card.net.t-LAN { border-left-color: #038387; }
.nm-card.net.t-WAN { border-left-color: #0063b1; }
.nm-card.net.t-GUEST { border-left-color: #ca8a04; }
.nm-card.net.t-VPN { border-left-color: #8764b8; }
.nm-tag { font-size: 10px; line-height: 16px; margin-left: 4px; }
.nm-muted { color: #6b7280; font-size: 12px; }
.nm-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }
.nm-chips { display: flex; gap: 4px; flex-wrap: wrap; margin-top: 3px; }
.nm-chip { background: #f3f4f6; border-radius: 10px; padding: 0 7px; font-size: 11px; }
.nm-dev { font-size: 12px; padding: 2px 0; }
.nm-none { color: #9ca3af; font-size: 12px; font-style: italic; }
.nm-code { display: flex; align-items: flex-start; gap: 4px; background: #0f172a; color: #e2e8f0; border-radius: 6px; padding: 6px 8px; }
.nm-code code { flex: 1; font-size: 11px; word-break: break-all; white-space: pre-wrap; max-height: 150px; overflow-y: auto; }
.nm-code .ant-btn { color: #e2e8f0; }
</style>
