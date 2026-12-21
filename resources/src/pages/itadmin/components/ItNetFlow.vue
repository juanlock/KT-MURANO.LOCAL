<template>
  <!-- HTD-IT's <x-net-flow>: ISP connection → Firewall → IP network → Network device, the current step highlighted with a
       short hint. With a record, each step shows how many records are linked to it. Informational only (HTD-IT 2026-12-18). -->
  <div v-if="step" class="nf">
    <span class="nf-steps">
      <template v-for="(s, i) in steps" :key="s.key">
        <!-- informational only (HTD-IT 2026-12-18): the flow + counts; no modal, no navigation (records are viewed from their menu) -->
        <span class="nf-step" :class="{ cur: s.key === step, zero: counts && !counts[s.key]?.length }" :title="s.tip">
          <i :class="s.icon" /> {{ s.label }}<span v-if="counts" class="nf-n">{{ counts[s.key]?.length || 0 }}</span>
        </span>
        <i v-if="i < steps.length - 1" class="fa-solid fa-chevron-right nf-arrow" />
      </template>
    </span>
    <span class="nf-hint">{{ steps.find(s => s.key === step)?.hint }}</span>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const props = defineProps({
  step: { type: String, default: null },        // isp | firewall | network | device
  recordId: { type: Number, default: null },
  locationId: { type: Number, default: null },
});
const L = useTr();
const counts = ref(null);
const steps = computed(() => [
  { key: 'isp', icon: 'fa-solid fa-globe', label: L('ISP connection', 'Conexión ISP'), hint: L('Pick the firewall it plugs into.', 'Elige el firewall al que se conecta.') },
  { key: 'firewall', icon: 'fa-solid fa-shield-halved', label: 'Firewall', hint: L('Its ISP connections are in Network below (+ Add ISP).', 'Sus conexiones ISP están en Red, abajo (+ Agregar ISP).') },
  { key: 'network', icon: 'fa-solid fa-sitemap', label: L('IP network', 'Red IP'), hint: L('Pick the firewall that serves it.', 'Elige el firewall que la atiende.') },
  { key: 'device', icon: 'fa-solid fa-network-wired', label: L('Network device', 'Equipo de red'), hint: L('Set "Connected to" (its switch / firewall).', 'Indica "Conectado a" (su switch / firewall).') },
].map(s => ({ ...s, tip: counts.value ? L(`${counts.value[s.key]?.length || 0} linked -- managed in the Network section below`, `${counts.value[s.key]?.length || 0} vinculados -- se gestionan en la sección Red, abajo`) : s.label })));
async function load() {
  counts.value = null;
  if (!props.step || !props.recordId) return;
  try { counts.value = await http.get(`itadmin/netflow/${props.step}/${props.recordId}`); } catch { counts.value = null; }
}
watch(() => [props.step, props.recordId], load, { immediate: true });
</script>

<style scoped>
.nf { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 12px; padding: 3px 4px; margin-bottom: 6px; }
.nf-steps { display: flex; flex-wrap: wrap; align-items: center; gap: 2px; }
.nf-step { display: inline-flex; align-items: center; gap: 5px; padding: 1px 8px; border: 0; border-radius: 999px; background: none; color: #605e5c; font-size: 11.5px; font-weight: 600; cursor: default; }
.nf-step.cur { background: #eef2ff; color: #4338ca; }
.nf-step.zero { opacity: .55; }
.nf-n { margin-left: 2px; padding: 0 6px; border-radius: 999px; background: #e0e7ff; color: #4338ca; font-size: 10.5px; }
.nf-arrow { font-size: 9px; color: #c7d2fe; }
.nf-hint { font-size: 11.5px; color: #605e5c; }
</style>
