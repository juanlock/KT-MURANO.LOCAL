<template>
  <!-- A provider's quick view (HTD-IT v317/v321, 2026-12-21): /itadmin/provider-summary?id=&location_id=, opened in the frame
       modal from a branch's Services / Providers, Providers & Services, the ISP form. General + one tab per location it serves
       + Logins. Opened from a location: it starts on that location's tab and the others hide behind "All locations (N)";
       without a location every tab shows and it opens on General. Edit = the provider form, scoped to the same location. -->
  <div class="pvs-page">
    <a-spin :spinning="loading">
      <template v-if="s">
        <ItTabs id="pvs" v-model="tab" :tabs="tabs" :start="start">
          <template v-for="t in tabs" :key="t.key" #[t.key]>
            <ItProviderPane v-if="t.key !== 'reveal'" :s="s" :section="t.key" @edit="edit" @saved="load" />
          </template>
          <template #reveal><span /></template>
        </ItTabs>
      </template>
      <p v-else-if="!loading" class="pvs-muted">{{ L('Provider not found.', 'No se encontró el proveedor.') }}</p>
    </a-spin>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import ItTabs from './components/ItTabs.vue';
import ItProviderPane from './components/ItProviderPane.vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
const route = useRoute();
const router = useRouter();
const s = ref(null);
const loading = ref(false);
const revealed = ref(false);
const focus = computed(() => Number(route.query.location_id) || null); // only an explicit location scopes it (ctxLocation is added to every frame)
const focusKey = computed(() => (focus.value && s.value?.locations.some(l => l.location_id === focus.value) ? `loc${focus.value}` : null));
const scoped = computed(() => !!focusKey.value && !revealed.value);
const start = computed(() => focusKey.value || 'general');

const tabs = computed(() => {
  if (!s.value) return [];
  const locs = s.value.locations;
  const out = [{ key: 'general', label: L('General', 'General'), icon: 'fa-solid fa-building', color: '#5c2d91' }];
  for (const l of locs) {
    out.push({ key: l.key, label: l.name, icon: 'fa-solid fa-location-dot', color: '#0063b1', hidden: scoped.value && l.key !== focusKey.value,
      badge: l.services.length || null });
  }
  if (scoped.value && locs.length > 1) {
    out.push({ key: 'reveal', label: `${L('All locations', 'Todas las ubicaciones')} (${locs.length - 1})`, icon: 'fa-solid fa-layer-group', color: '#475569', reveal: true,
      title: L('Show every location of this provider', 'Mostrar todas las ubicaciones de este proveedor') });
  }
  if (s.value.logins !== null) out.push({ key: 'logins', label: L('Logins', 'Accesos'), icon: 'fa-solid fa-key', color: '#b45309', badge: s.value.logins.length });
  return out;
});

async function load() {
  const id = Number(route.query.id);
  if (!id) return;
  loading.value = true;
  try { s.value = await http.get(`itadmin/providers/${id}/summary`); } catch (e) { message.error(e?.data?.message || e.message); s.value = null; } finally { loading.value = false; }
}
// the "All locations (N)" tab is a button: picking it reveals the hidden tabs and stays on the location being looked at
const tab = ref('');
watch(tab, v => { if (v === 'reveal') { revealed.value = true; tab.value = focusKey.value || 'general'; } });
function edit(locationId) {
  const q = { open: s.value.provider.id };
  const lid = locationId || focus.value;
  if (lid) q.location_id = lid;
  router.push({ path: '/itadmin/providers', query: { ...q, embed: route.query.embed } });
}
onMounted(load);
watch(() => route.query.id, load);
</script>

<style scoped>
.pvs-page { padding: 4px 2px; }
.pvs-muted { color: #64748b; }
</style>
