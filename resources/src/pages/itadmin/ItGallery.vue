<template>
  <div class="page">
    <!-- IT Admin -> Gallery (2026-11-29, from HTD-IT): photos of each location (racks, cabling, rooms). Private: served only through the API. -->
    <div class="ga-bar">
      <a-select v-model:value="locationId" :placeholder="L('Location', 'Ubicación')" :options="locationOptions" style="width: 220px" @change="load" />
      <a-select v-model:value="roomId" allow-clear :placeholder="L('Room', 'Sala')" :options="roomOptions" style="width: 180px" @change="load" />
      <a-upload v-if="opts.can?.manage && locationId" multiple accept="image/*" :show-upload-list="false" :before-upload="queue" :disabled="uploading">
        <a-button type="primary" :loading="uploading"><UploadOutlined /> {{ L('Upload photos', 'Subir fotos') }}</a-button>
      </a-upload>
      <span class="ga-muted">{{ photos.length }} {{ L('photos', 'fotos') }}</span>
    </div>
    <a-empty v-if="!locationId" :description="L('Pick a location.', 'Elige una ubicación.')" />
    <a-spin v-else :spinning="loading">
      <div class="ga-grid">
        <div v-for="p in photos" :key="p.id" class="ga-card">
          <img :src="urls[p.id]" :alt="p.caption || ''" @click="preview = p" />
          <div class="ga-cap">
            <a-input v-if="opts.can?.manage" v-model:value="p.caption" size="small" :placeholder="L('Caption', 'Descripción')" @blur="saveMeta(p)" />
            <span v-else>{{ p.caption }}</span>
            <div class="ga-muted">{{ p.room || '' }}{{ p.asset ? ' · ' + p.asset : '' }} · {{ date(p.created_at) }}</div>
            <a-space size="small">
              <a-select v-if="opts.can?.manage" v-model:value="p.room_id" size="small" allow-clear :placeholder="L('Room', 'Sala')" :options="roomOptions" style="width: 120px" @change="saveMeta(p)" />
              <a-button v-if="opts.can?.manage" size="small" danger type="text" @click="remove(p)"><DeleteOutlined /></a-button>
            </a-space>
          </div>
        </div>
      </div>
    </a-spin>
    <a-modal :open="!!preview" :footer="null" width="90vw" @cancel="preview = null">
      <img v-if="preview" :src="urls[preview.id]" style="width: 100%" />
      <div v-if="preview" class="ga-muted">{{ preview.caption }}</div>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { message, Modal } from 'ant-design-vue';
import { DeleteOutlined, UploadOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { getActingCompanyId } from '../../lib/actingCompany';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useTr } from '../../lib/useTr';

const L = useTr();
useBarTitle(() => L('Gallery', 'Galería'));
const { date } = useFormat();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const opts = ref({});
const locationId = ref(null);
const roomId = ref(null);
const photos = ref([]);
const urls = ref({});
const loading = ref(false);
const uploading = ref(false);
const preview = ref(null);
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const roomOptions = computed(() => sortByLabel((opts.value.rooms || []).filter(r => r.location_id === locationId.value).map(r => ({ value: r.id, label: r.name }))));
const cq = () => { const c = getActingCompanyId(); return c ? `?company_id=${c}` : ''; };

function freeUrls() { Object.values(urls.value).forEach(u => URL.revokeObjectURL(u)); urls.value = {}; }
async function load() {
  if (!locationId.value) return;
  loading.value = true;
  freeUrls();
  try {
    photos.value = (await http.get('itadmin/photos', { location_id: locationId.value, room_id: roomId.value || undefined })).rows || [];
    // Private files: fetched with the session, shown from memory.
    await Promise.all(photos.value.map(async p => {
      try { urls.value[p.id] = URL.createObjectURL(await http.blob(`itadmin/photos/${p.id}/file${cq()}`, true)); } catch (e) { /* missing file */ }
    }));
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}
let batch = [];
let timer = null;
function queue(file) {
  batch.push(file);
  clearTimeout(timer);
  timer = setTimeout(upload, 50);
  return false;
}
async function upload() {
  const files = batch;
  batch = [];
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('location_id', locationId.value);
    if (roomId.value) fd.append('room_id', roomId.value);
    files.forEach(f => fd.append('files[]', f));
    const r = await http.postForm('itadmin/photos', fd);
    message.success(L(`${r.saved} saved`, `${r.saved} guardadas`) + (r.repeated ? L(`, ${r.repeated} already there`, `, ${r.repeated} ya estaban`) : ''));
    load();
  } catch (e) { message.error(errorOf(e)); } finally { uploading.value = false; }
}
async function saveMeta(p) {
  try { await http.put(`itadmin/photos/${p.id}`, { caption: p.caption, room_id: p.room_id || null, asset_id: p.asset_id || null }); } catch (e) { message.error(errorOf(e)); }
}
function remove(p) {
  Modal.confirm({ title: L('Delete this photo?', '¿Eliminar esta foto?'), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
    try { await http.delete(`itadmin/photos/${p.id}`); load(); } catch (e) { message.error(errorOf(e)); }
  } });
}
onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(errorOf(e)); }
  locationId.value = opts.value.locations?.[0]?.id || null;
  load();
});
onUnmounted(freeUrls);
</script>

<style scoped>
.ga-bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; }
.ga-muted { color: #6b7280; font-size: 12px; }
.ga-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 10px; }
.ga-card { border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; background: #fff; }
.ga-card img { width: 100%; height: 160px; object-fit: cover; cursor: zoom-in; display: block; background: #f3f4f6; }
.ga-cap { padding: 6px; display: flex; flex-direction: column; gap: 4px; }
</style>
