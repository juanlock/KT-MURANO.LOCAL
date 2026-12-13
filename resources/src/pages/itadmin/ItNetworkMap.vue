<template>
  <div class="page">
    <!-- IT Admin -> Networks (2026-11-29, from HTD-IT's network diagram): one location in the flow order:
         Internet (ISP lines) -> Firewalls -> Networks -> Network devices (by uplink) -> what is on each network. -->
    <div class="nm-bar">
      <a-select v-if="!embedLocation" v-model:value="locationId" :placeholder="L('Location', 'Ubicación')" :options="locationOptions" style="width: 240px" @change="load" />
      <router-link v-if="locationId && !embedLocation" :to="`/itadmin/locations/${locationId}`">{{ L('Location summary', 'Resumen de la ubicación') }} →</router-link>
      <a-tag v-if="data?.unlinked" color="red">{{ data.unlinked }} {{ L('devices with an IP outside every network', 'equipos con IP fuera de toda red') }}</a-tag>
      <a-button v-if="can.scan && locationId" @click="openScan"><ScanOutlined /> {{ L('Scan the whole location', 'Escanear toda la ubicación') }}</a-button>
    </div>

    <!-- Whole-location scan (from HTD-IT): one cmd line for every office network, or the nightly Windows task. -->
    <a-modal v-model:open="ls.open" :title="L('Scan the whole location', 'Escanear toda la ubicación')" width="760px" :footer="null" @cancel="stopPoll">
      <a-spin :spinning="ls.loading">
        <p class="nm-muted">{{ L('Networks covered:', 'Redes incluidas:') }} <b>{{ (ls.info?.networks || []).map(n => n.name + ' ' + n.cidr).join(' · ') || L('none', 'ninguna') }}</b></p>
        <a-tabs size="small">
          <a-tab-pane key="now" :tab="L('Scan now (one use)', 'Escanear ahora (un uso)')">
            <a-alert v-if="ls.status?.status === 'received'" type="success" show-icon :message="ls.status.result" style="margin-bottom: 8px">
              <template #description><router-link to="/itadmin/scans">{{ L('Review in Scan imports', 'Revisar en Escaneos importados') }}</router-link></template>
            </a-alert>
            <template v-else-if="ls.command">
              <p class="nm-muted">{{ L('Paste it in cmd on a PC that is IN the office: it sweeps every network, uploads by itself and closes its window.', 'Pégalo en cmd en una PC que esté EN la oficina: barre todas las redes, sube solo y cierra su ventana.') }}</p>
              <div class="nm-code"><code>{{ ls.command }}</code><a-button size="small" type="text" @click="copy(ls.command)"><CopyOutlined /></a-button></div>
              <div class="nm-muted" style="margin-top: 8px"><a-spin size="small" /> {{ L('Waiting for the upload (2 hours)…', 'Esperando la subida (2 horas)…') }}</div>
            </template>
            <a-button v-else type="primary" :disabled="!(ls.info?.networks || []).length" @click="startNow">{{ L('Make the command', 'Generar el comando') }}</a-button>
          </a-tab-pane>
          <a-tab-pane key="night" :tab="L('Every night (scheduled task)', 'Cada noche (tarea programada)')">
            <template v-if="ls.info?.agent">
              <p class="nm-muted">{{ L('Last run:', 'Última corrida:') }} {{ ls.info.agent.last_upload_at ? dateTime(ls.info.agent.last_upload_at) : L('never', 'nunca') }}
                <span v-if="ls.info.agent.computer"> · {{ ls.info.agent.computer }}</span></p>
              <p v-if="ls.info.agent.last_result" class="nm-muted">{{ ls.info.agent.last_result }}</p>
            </template>
            <p class="nm-muted">{{ L('Paste it in cmd OPENED AS ADMINISTRATOR on a PC of the office that stays on: it creates the task (every night 02:00), runs it once now, and each night downloads the current list of networks.',
              'Pégalo en cmd ABIERTO COMO ADMINISTRADOR en una PC de la oficina que quede prendida: crea la tarea (cada noche 02:00), la corre una vez ahora y cada noche descarga la lista vigente de redes.') }}</p>
            <div v-if="ls.agentCommand || ls.info?.agent?.command" class="nm-code"><code>{{ ls.agentCommand || ls.info.agent.command }}</code><a-button size="small" type="text" @click="copy(ls.agentCommand || ls.info.agent.command)"><CopyOutlined /></a-button></div>
            <a-space style="margin-top: 8px">
              <a-button type="primary" @click="installAgent">{{ ls.info?.agent ? L('New command (the old one stops)', 'Nuevo comando (el anterior deja de servir)') : L('Make the command', 'Generar el comando') }}</a-button>
              <a-popconfirm v-if="ls.info?.agent" :title="L('Stop the nightly scan?', '¿Detener el escaneo nocturno?')" @confirm="revokeAgent">
                <a-button danger>{{ L('Stop', 'Detener') }}</a-button>
              </a-popconfirm>
            </a-space>
            <p class="nm-muted" style="margin-top: 6px">{{ L('To remove the task from that PC: schtasks /delete /tn ITAdmin-Network-Scan /f', 'Para quitar la tarea de esa PC: schtasks /delete /tn ITAdmin-Network-Scan /f') }}</p>
          </a-tab-pane>
        </a-tabs>
      </a-spin>
    </a-modal>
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
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message } from 'ant-design-vue';
import { ApartmentOutlined, ClusterOutlined, CopyOutlined, GlobalOutlined, SafetyOutlined, ScanOutlined, WifiOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useTr } from '../../lib/useTr';

const L = useTr();
useBarTitle(() => L('Networks', 'Redes'));
const route = useRoute();
const opts = ref({});
// Embedded in the Location summary's NetMap tab: the location comes as a prop and the selector hides.
const props = defineProps({ embedLocation: { type: Number, default: null } });
const locationId = ref(props.embedLocation || (route.query.location_id ? Number(route.query.location_id) : null));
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
const ls = reactive({ open: false, loading: false, info: null, command: '', id: null, status: null, agentCommand: '' });
let poll = null;
function stopPoll() { if (poll) { clearInterval(poll); poll = null; } }
async function openScan() {
  Object.assign(ls, { open: true, loading: true, info: null, command: '', id: null, status: null, agentCommand: '' });
  try { ls.info = await http.get(`itadmin/locations/${locationId.value}/scan`); } catch (e) { message.error(errorOf(e)); } finally { ls.loading = false; }
}
async function startNow() {
  try {
    const r = await http.post(`itadmin/locations/${locationId.value}/scan`);
    ls.command = r.command;
    ls.id = r.id;
    stopPoll();
    poll = setInterval(async () => {
      try {
        ls.status = await http.get(`itadmin/location-scans/${ls.id}/status`);
        if (ls.status.status !== 'waiting' || ls.status.expired) { stopPoll(); load(); }
      } catch (e) { /* keep waiting */ }
    }, 5000);
  } catch (e) { message.error(errorOf(e)); }
}
async function installAgent() {
  try { ls.agentCommand = (await http.post(`itadmin/locations/${locationId.value}/agent`)).command; ls.info = await http.get(`itadmin/locations/${locationId.value}/scan`); } catch (e) { message.error(errorOf(e)); }
}
async function revokeAgent() {
  try { await http.post(`itadmin/locations/${locationId.value}/agent-revoke`); ls.agentCommand = ''; ls.info = await http.get(`itadmin/locations/${locationId.value}/scan`); } catch (e) { message.error(errorOf(e)); }
}
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }
onUnmounted(stopPoll);
async function load() {
  if (!locationId.value) return;
  loading.value = true;
  try { data.value = await http.get('itadmin/network-map', { location_id: locationId.value }); } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
}
onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(e?.data?.message || e.message); }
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
.nm-card.fw { border-left-color: #dc2626; }
.nm-card.net.t-LAN { border-left-color: #038387; }
.nm-card.net.t-WAN { border-left-color: #0063b1; }
.nm-card.net.t-GUEST { border-left-color: #ca8a04; }
.nm-card.net.t-VPN { border-left-color: #7c3aed; }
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
