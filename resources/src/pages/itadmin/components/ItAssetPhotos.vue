<template>
  <!-- A device's "Photos & files" tab (HTD-IT assets/_files.blade.php): its pictures in the location's gallery (it_photos.asset_id). -->
  <div class="iap">
    <div class="iap-bar">
      <span class="iap-muted">{{ L('Pictures (also in the location\'s gallery) and documents of this record: PDF, Word, Excel, CSV, TXT, ZIP.', 'Fotos (también en la galería de la ubicación) y documentos de este registro: PDF, Word, Excel, CSV, TXT, ZIP.') }}</span>
      <a-upload v-if="canManage" multiple :accept="ACCEPT" :show-upload-list="false" :before-upload="queue">
        <a-button size="small" type="primary" :loading="busy"><i class="fa fa-upload" />&nbsp;{{ L('Upload', 'Subir') }}</a-button>
      </a-upload>
    </div>
    <a-spin :spinning="loading">
      <!-- HTD-IT model photo: shown while the device has no picture of its own -->
      <div v-if="assetId && modelUrl && !images.length" class="iap-model">
        <img :src="modelUrl" alt="" /><span>{{ L('Model photo — the same for every device of this model.', 'Foto del modelo — la misma para todos los equipos de este modelo.') }}</span>
      </div>
      <div v-if="docs.length" class="iap-docs">
        <div v-for="p in docs" :key="p.id" class="iap-doc">
          <i class="fa-regular fa-file-lines" />
          <a @click="openDoc(p)">{{ p.file_name }}</a>
          <span class="iap-muted">{{ (p.created_at || '').slice(0, 10) }}</span>
          <a v-if="canManage" class="iap-del" :title="L('Delete', 'Eliminar')" @click="remove(p)"><i class="fa fa-trash" /></a>
        </div>
      </div>
      <div v-if="images.length" class="iap-grid">
        <figure v-for="p in images" :key="p.id" class="iap-item">
          <a v-if="urls[p.id]" :href="urls[p.id]" target="_blank" rel="noopener"><img :src="urls[p.id]" :alt="p.caption || ''" /></a>
          <figcaption>
            <a-input v-model:value="p.caption" size="small" :disabled="!canManage" :placeholder="L('Caption', 'Descripción')" @blur="saveCaption(p)" />
            <a v-if="canManage && assetId && p.media_type === 'image'" class="iap-star" :title="L('Use as the photo of this model (every device of the same model)', 'Usar como foto de este modelo (todos los equipos del mismo modelo)')" @click="setModel(p)"><i class="fa-regular fa-star" /></a>
            <a v-if="canManage" class="iap-del" :title="L('Delete', 'Eliminar')" @click="remove(p)"><i class="fa fa-trash" /></a>
          </figcaption>
        </figure>
      </div>
      <a-empty v-if="!loading && !photos.length && !modelUrl" :description="L('No pictures yet.', 'Todavía sin fotos.')" />
    </a-spin>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { message, Modal } from 'ant-design-vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';
import { getActingCompanyId } from '../../../lib/actingCompany';

// Also a home office's "Pictures & documents" (networkId: it_photos.network_id).
const props = defineProps({ assetId: { type: Number, default: null }, networkId: { type: Number, default: null }, locationId: { type: Number, default: null }, canManage: { type: Boolean, default: false } });
const L = useTr();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const cq = () => { const c = getActingCompanyId(); return c ? `?company_id=${c}` : ''; };
const photos = ref([]);
const urls = ref({});
const loading = ref(false);
const busy = ref(false);
const ACCEPT = 'image/*,video/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip,.msg,.eml';
const images = computed(() => photos.value.filter(p => p.media_type !== 'file'));
const docs = computed(() => photos.value.filter(p => p.media_type === 'file'));
const modelUrl = ref('');
const freeUrls = () => { Object.values(urls.value).forEach(u => URL.revokeObjectURL(u)); urls.value = {}; if (modelUrl.value) URL.revokeObjectURL(modelUrl.value); modelUrl.value = ''; };

async function load() {
  loading.value = true;
  freeUrls();
  try {
    const by = props.networkId ? { network_id: props.networkId } : { asset_id: props.assetId };
    photos.value = ((await http.get('itadmin/photos', by)).rows || []).filter(p => (props.networkId ? p.network_id === props.networkId : p.asset_id === props.assetId));
    if (props.assetId) { try { modelUrl.value = URL.createObjectURL(await http.blob(`itadmin/assets/${props.assetId}/model-photo${cq()}`, true)); } catch (e) { /* no model photo */ } }
    await Promise.all(images.value.map(async p => {
      try { urls.value[p.id] = URL.createObjectURL(await http.blob(`itadmin/photos/${p.id}/file${cq()}`, true)); } catch (e) { /* missing file */ }
    }));
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}
// Several files picked at once arrive one by one: send them together.
let pending = [];
let tmr = null;
function queue(file) {
  pending.push(file);
  clearTimeout(tmr);
  tmr = setTimeout(upload, 50);
  return false;
}
async function upload() {
  const files = pending; pending = [];
  if (!props.locationId) { message.error(L('Save the device with its location first.', 'Primero guarda el equipo con su ubicación.')); return; }
  busy.value = true;
  try {
    const fd = new FormData();
    fd.append('location_id', props.locationId);
    if (props.assetId) fd.append('asset_id', props.assetId);
    if (props.networkId) fd.append('network_id', props.networkId);
    files.forEach(f => fd.append('files[]', f));
    await http.postForm('itadmin/photos', fd);
    load();
  } catch (e) { message.error(errorOf(e)); } finally { busy.value = false; }
}
async function saveCaption(p) {
  try { await http.put(`itadmin/photos/${p.id}`, { caption: p.caption, room_id: p.room_id || null, asset_id: p.asset_id }); } catch (e) { message.error(errorOf(e)); }
}
async function openDoc(p) {
  try { const u = URL.createObjectURL(await http.blob(`itadmin/photos/${p.id}/file${cq()}`, true)); const a = document.createElement('a'); a.href = u; a.target = '_blank';
    if (!/\.pdf$/i.test(p.file_name || '')) a.download = p.file_name || 'file'; a.click(); setTimeout(() => URL.revokeObjectURL(u), 60000); }
  catch (e) { message.error(errorOf(e)); }
}
async function setModel(p) {
  try { const r = await http.post(`itadmin/assets/${props.assetId}/model-photo/${p.id}`); message.success(r.message || L('Model photo set', 'Foto del modelo guardada')); load(); }
  catch (e) { message.error(errorOf(e)); }
}
function remove(p) {
  Modal.confirm({ title: L('Delete this file?', '¿Eliminar este archivo?'), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'),
    async onOk() { try { await http.delete(`itadmin/photos/${p.id}`); load(); } catch (e) { message.error(errorOf(e)); } } });
}
watch(() => props.assetId, load, { immediate: true });
onBeforeUnmount(freeUrls);
</script>

<style scoped>
.iap-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.iap-muted { color: #64748b; font-size: 12px; }
.iap-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 10px; }
.iap-item { margin: 0; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; background: #fff; }
.iap-item img { width: 100%; height: 120px; object-fit: cover; display: block; }
.iap-item figcaption { display: flex; gap: 4px; align-items: center; padding: 4px; }
.iap-del { color: #d13438; padding: 0 4px; }
.iap-star { color: #ca8a04; padding: 0 2px; }
.iap-model { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; padding: 8px; border: 1px dashed #cbd5e1; border-radius: 8px; color: #64748b; font-size: 12px; }
.iap-model img { width: 120px; height: 90px; object-fit: contain; background: #fff; }
.iap-docs { margin-bottom: 10px; border: 1px solid #e5e7eb; border-radius: 8px; }
.iap-doc { display: flex; align-items: center; gap: 8px; padding: 6px 10px; border-bottom: 1px solid #f1f5f9; }
.iap-doc a:first-of-type { flex: 1; color: #0078d4; cursor: pointer; }
</style>
