<template>
  <!-- HTD-IT's <x-net-flow>: ISP connection → Firewall → IP network → Network device, the current step highlighted with a
       short hint. With a record, each step opens (frame modal) ONLY the records linked to it, with its count; without one
       (a new record) a step opens that list of the location. -->
  <div v-if="step" class="nf">
    <span class="nf-steps">
      <template v-for="(s, i) in steps" :key="s.key">
        <button type="button" class="nf-step" :class="{ cur: s.key === step, zero: counts && !counts[s.key]?.length }" :title="s.tip" @click="open(s)">
          <i :class="s.icon" /> {{ s.label }}<span v-if="counts" class="nf-n">{{ counts[s.key]?.length || 0 }}</span>
        </button>
        <i v-if="i < steps.length - 1" class="fa-solid fa-chevron-right nf-arrow" />
      </template>
    </span>
    <span class="nf-hint">{{ steps.find(s => s.key === step)?.hint }}</span>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import http from '../../../lib/http';
import { openFrame } from './frameModal';
import { useTr } from '../../../lib/useTr';

const props = defineProps({
  step: { type: String, default: null },        // isp | firewall | network | device
  recordId: { type: Number, default: null },
  locationId: { type: Number, default: null },
});
const L = useTr();
const counts = ref(null);
const PATHS = { isp: '/itadmin/isp', firewall: '/itadmin/assets/firewalls', network: '/itadmin/networks', device: '/itadmin/assets/network' };
const steps = computed(() => [
  { key: 'isp', icon: 'fa-solid fa-globe', label: L('ISP connection', 'Conexión ISP'), hint: L('Pick the firewall it plugs into.', 'Elige el firewall al que se conecta.') },
  { key: 'firewall', icon: 'fa-solid fa-shield-halved', label: 'Firewall', hint: L('Its ISP connections are in Network below (+ Add ISP).', 'Sus conexiones ISP están en Red, abajo (+ Agregar ISP).') },
  { key: 'network', icon: 'fa-solid fa-sitemap', label: L('IP network', 'Red IP'), hint: L('Pick the firewall that serves it.', 'Elige el firewall que la atiende.') },
  { key: 'device', icon: 'fa-solid fa-network-wired', label: L('Network device', 'Equipo de red'), hint: L('Set "Connected to" (its switch / firewall).', 'Indica "Conectado a" (su switch / firewall).') },
].map(s => ({ ...s, tip: counts.value ? L(`See the ${s.label.toLowerCase()}s linked to this one`, `Ver ${s.label.toLowerCase()} vinculados a este`) : L(`See the ${s.label.toLowerCase()}s of this location`, `Ver ${s.label.toLowerCase()} de esta ubicación`) })));
async function load() {
  counts.value = null;
  if (!props.step || !props.recordId) return;
  try { counts.value = await http.get(`itadmin/netflow/${props.step}/${props.recordId}`); } catch { counts.value = null; }
}
watch(() => [props.step, props.recordId], load, { immediate: true });
function open(s) {
  const q = counts.value ? `linked=${(counts.value[s.key] || []).join(',') || '0'}` : props.locationId ? `location_id=${props.locationId}` : '';
  openFrame(`${PATHS[s.key]}${q ? '?' + q : ''}`, { title: s.label });
}
</script>

<style scoped>
.nf { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 12px; padding: 3px 4px; margin-bottom: 6px; }
.nf-steps { display: flex; flex-wrap: wrap; align-items: center; gap: 2px; }
.nf-step { display: inline-flex; align-items: center; gap: 5px; padding: 1px 8px; border: 0; border-radius: 999px; background: none; color: #605e5c; font-size: 11.5px; font-weight: 600; cursor: pointer; }
.nf-step:hover { background: #eef2ff; color: #5c2d91; }
.nf-step.cur { background: #eef2ff; color: #4338ca; }
.nf-step.zero { opacity: .55; }
.nf-n { margin-left: 2px; padding: 0 6px; border-radius: 999px; background: #e0e7ff; color: #4338ca; font-size: 10.5px; }
.nf-arrow { font-size: 9px; color: #c7d2fe; }
.nf-hint { font-size: 11.5px; color: #605e5c; }
</style>
