<template>
  <!-- IT Admin -> FloorMap, as HTD-IT (2026-12-13): the floors of a location as pills + the editor (floorMap/floorMapEditor.js).
       A tab of the location page (prop locationId) or its own screen (/itadmin/floor-maps?location_id=). -->
  <div class="hfm-page" :class="{ 'is-embed': !!props.locationId }">
    <div class="hfm-top">
      <span class="hfm-title"><i class="fa-solid fa-map-location-dot"></i> FloorMap</span>
      <a-select v-if="!props.locationId" v-model:value="loc" :placeholder="L('— Location —', '— Ubicación —')" :options="locOptions" style="width: 220px" @change="pick(null)" />
      <div v-if="loc" class="hfm-pills">
        <a v-for="m in maps" :key="m.id" class="hfm-pill" :class="{ 'is-on': map && map.id === m.id }" @click="pick(m.id)">{{ m.name }}</a>
        <button v-if="can.manage" type="button" class="hfm-pill hfm-pill-add" @click="addFloor"><i class="fa-solid fa-plus"></i> {{ L('Floor', 'Piso') }}</button>
      </div>
      <div class="hfm-top-tools"></div>
    </div>
    <div v-if="!loc" class="hfm-empty"><i class="fa-solid fa-map-location-dot"></i><p>{{ L('Pick a location to see its floor maps.', 'Elige una ubicación para ver sus planos.') }}</p></div>
    <div v-else-if="!loading && !map" class="hfm-empty">
      <i class="fa-solid fa-map-location-dot"></i>
      <p>{{ L('This location has no floor map yet.', 'Esta ubicación aún no tiene planos.') }}</p>
      <button v-if="can.manage" type="button" class="hfm-btn hfm-btn-green" @click="addFloor"><i class="fa-solid fa-plus"></i> {{ L('New floor map', 'Nuevo plano') }}</button>
    </div>
    <div v-show="map" ref="host" class="hfm"></div>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { getActingCompanyId } from '../../lib/actingCompany';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useTr } from '../../lib/useTr';
import { useUiStore } from '../../stores/ui';
import { openFrame } from './components/frameModal';
import { createFloorMap } from './floorMap/floorMapEditor';
import './floorMap/floorMap.css';

const props = defineProps({ locationId: { type: Number, default: null } });
const L = useTr();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();
if (!props.locationId) useBarTitle(() => 'FloorMap');
const loc = ref(props.locationId || Number(route.query.location_id) || null);
const locations = ref([]);
const locOptions = computed(() => sortByLabel(locations.value.map(l => ({ value: l.id, label: l.name }))));
const maps = ref([]);
const map = ref(null);
const can = ref({});
const loading = ref(false);
const host = ref(null);
let editor = null;
let bgUrl = null;
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const cq = () => { const c = getActingCompanyId(); return c ? `?company_id=${c}` : ''; };
const fail = e => Promise.reject(new Error(errorOf(e)));

async function blobOf(id) {
  if (bgUrl) URL.revokeObjectURL(bgUrl);
  bgUrl = null;
  try { bgUrl = URL.createObjectURL(await http.blob(`itadmin/floor-maps/${id}/background${cq()}${cq() ? '&' : '?'}v=${Date.now()}`, true)); } catch (e) { /* no picture */ }
  return bgUrl;
}

function mount(m) {
  if (editor) { editor.destroy(); editor = null; }
  if (!m || !host.value) return;
  host.value.innerHTML = '';
  editor = createFloorMap(host.value, {
    id: m.id, name: m.name, width: m.width, height: m.height, opacity: m.opacity, items: m.items, background: m._bg || null,
    canDelete: !!can.value.delete, canEdit: !!can.value.manage, lang: ui.locale === 'es' ? 'es' : 'en',
    toast: (msg, type) => (type === 'error' ? message.error(msg) : message.success(msg)),
    openAsset: (id, title) => openFrame(`/itadmin/assets?open=${id}`, { title, form: true }),
    openEmployee: (id, title) => openFrame(`/itadmin/employees/${id}`, { title }),
    onDeleted: () => pick(null),
    onRenamed: name => { const x = maps.value.find(p => p.id === m.id); if (x) x.name = name; },
    api: {
      update: body => http.post(`itadmin/floor-maps/${m.id}`, body).catch(fail),
      catalog: () => http.get(`itadmin/floor-maps/${m.id}/catalog`).catch(fail),
      destroy: () => http.delete(`itadmin/floor-maps/${m.id}`).catch(fail),
      background: async file => {
        const fd = new FormData();
        fd.append('background', file);
        const r = await http.postForm(`itadmin/floor-maps/${m.id}/background`, fd).catch(fail);
        return { ...r, url: await blobOf(m.id) };
      },
      backgroundRemove: () => http.post(`itadmin/floor-maps/${m.id}/background/remove`).catch(fail),
    },
  });
}

async function load() {
  if (!loc.value) { maps.value = []; map.value = null; mount(null); return; }
  loading.value = true;
  try {
    const r = await http.get('itadmin/floor-maps', { location_id: loc.value, map: route.query.map || undefined });
    maps.value = r.maps; can.value = r.can || {};
    if (r.map) r.map._bg = r.map.has_background ? await blobOf(r.map.id) : null;
    map.value = r.map;
    await nextTick();
    mount(r.map);
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}
function pick(id) {
  if (editor?.isDirty() && !window.confirm(L('You have unsaved changes on this floor map. Leave without saving?', 'Tienes cambios sin guardar en este plano. ¿Salir sin guardar?'))) return;
  router.replace({ hash: route.hash, query: { ...route.query, location_id: props.locationId ? route.query.location_id : loc.value || undefined, map: id || undefined } });
}
async function addFloor() {
  const name = window.prompt(L('Name of the floor map (e.g. "Floor 15")', 'Nombre del plano (p. ej. "Piso 15")'), '');
  if (!name || !name.trim()) return;
  try { const r = await http.post('itadmin/floor-maps', { location_id: loc.value, name: name.trim() }); pick(r.id); } catch (e) { message.error(errorOf(e)); }
}
watch(() => [route.query.map, route.query.location_id], () => { if (!props.locationId) loc.value = Number(route.query.location_id) || loc.value; load(); });
onMounted(async () => {
  if (!props.locationId) { try { locations.value = (await http.get('itadmin/options')).locations || []; } catch (e) { /* none */ } }
  load();
});
onUnmounted(() => { if (editor) editor.destroy(); if (bgUrl) URL.revokeObjectURL(bgUrl); });
</script>
