<template>
  <div class="page">
    <!-- IT Admin -> Gallery as HTD-IT (2026-12-13): one card per location; a location's page uploads photos / videos
         (Photo / Main), sorts, rotates, assigns to an asset (one or a selection), Make main, Delete and plays a slideshow. -->
    <template v-if="!locationId">
      <a-spin :spinning="loading">
        <div class="gal-cards">
          <div v-for="l in cards" :key="l.id" class="gal-card" @click="openLocation(l.id)">
            <i class="fa fa-building" />
            <span class="gal-card-name">{{ l.name }}</span>
            <span class="gal-card-stats">
              <span :title="L('Photos', 'Fotos')"><i class="fa fa-image" /> {{ l.images }} {{ l.images === 1 ? L('photo', 'foto') : L('photos', 'fotos') }}</span>
              <span :title="L('Videos', 'Videos')"><i class="fa fa-video" /> {{ l.videos }} {{ l.videos === 1 ? 'video' : 'videos' }}</span>
            </span>
            <span v-if="l.main" class="gal-badge yes"><i class="fa fa-star" /> {{ L('Main set', 'Principal puesta') }}</span>
            <span v-else class="gal-badge no"><i class="fa-regular fa-star" /> {{ L('No main', 'Sin principal') }}</span>
          </div>
          <a-empty v-if="!loading && !cards.length" :description="L('No locations found.', 'No hay ubicaciones.')" />
        </div>
      </a-spin>
    </template>

    <div v-else class="gal-box">
      <div class="gal-head">
        <div class="gal-cap">
          <a-button size="small" @click="openLocation(null)"><i class="fa fa-arrow-left" />&nbsp;{{ L('Back', 'Volver') }}</a-button>
          <i class="fa fa-building" /> {{ locationName }}
        </div>
        <div class="gal-tools">
          <label class="gal-sort"><i class="fa-solid fa-arrow-down-wide-short" />
            <select v-model="sort" :aria-label="L('Sort photos', 'Ordenar fotos')" @change="load">
              <option v-for="s in SORTS" :key="s.v" :value="s.v">{{ s.l }}</option>
            </select>
          </label>
          <button v-if="canManage" type="button" class="gal-btn" :class="{ 'is-on': selecting }" style="--b: #5c2d91" @click="toggleSelect">
            <i class="fa-regular fa-square-check" /> {{ L('Select', 'Seleccionar') }}
          </button>
          <span v-if="selecting" class="gal-selbar">
            <b>{{ picked.length }}</b> {{ L('selected', 'seleccionadas') }}
            <button type="button" class="gal-btn" style="--b: #0063b1" :disabled="!picked.length" @click="openAssign(picked)"><i class="fa-solid fa-link" /> {{ L('Assign to asset', 'Asignar a equipo') }}</button>
            <button type="button" class="gal-btn" style="--b: #64748b" :disabled="!picked.length" @click="assign(picked, null)"><i class="fa-solid fa-link-slash" /> {{ L('Unassign', 'Quitar') }}</button>
            <button type="button" class="gal-btn" style="--b: #64748b" @click="picked = photos.map(p => p.id)">{{ L('All', 'Todas') }}</button>
          </span>
          <span class="gal-muted">{{ photos.length }} {{ L('item(s)', 'elemento(s)') }}</span>
          <a-button v-if="photos.length" size="small" @click="openViewer(0, true)"><i class="fa fa-play" />&nbsp;{{ L('Slideshow', 'Presentación') }}</a-button>
        </div>
      </div>

      <div class="gal-body">
        <template v-if="canManage">
          <div class="gal-kind">
            <label><input v-model="upKind" type="radio" value="photo" /> {{ L('Photo', 'Foto') }}</label>
            <label><input v-model="upKind" type="radio" value="main" /> {{ L('Main (featured)', 'Principal (destacada)') }}</label>
          </div>
          <div class="gal-drop" :class="{ over: dragOver }" @click="fileInput.click()" @dragover.prevent="dragOver = true" @dragleave="dragOver = false" @drop.prevent="onDrop">
            <i class="fa fa-cloud-arrow-up" />
            {{ L('Drag photos or videos here, or click to browse', 'Arrastra fotos o videos aquí, o haz clic para buscar') }}
            <span class="gal-muted">JPG, PNG, WEBP, MP4, MOV, M4V, WEBM · {{ L(`up to ${maxMb} MB each`, `hasta ${maxMb} MB cada uno`) }} · {{ L('duplicates are skipped', 'los repetidos se omiten') }}</span>
            <input ref="fileInput" type="file" multiple :accept="ACCEPT" hidden @change="e => uploadAll([...e.target.files], e.target)" />
          </div>
          <div class="gal-progress">{{ progress }}</div>
        </template>

        <a-spin :spinning="loading">
          <div class="gal-grid">
            <div v-for="(p, i) in photos" :key="p.id" class="gal-item" :class="{ 'is-picked': picked.includes(p.id) }">
              <div class="gal-thumb" :title="p.file_name" @click="selecting ? togglePick(p.id) : openViewer(i)">
                <label v-if="selecting" class="gal-tick" @click.stop><input type="checkbox" :checked="picked.includes(p.id)" @change="togglePick(p.id)" /></label>
                <span v-if="p.asset" class="gal-asset" :title="L(`Belongs to ${p.asset} (${p.asset_type})`, `Es de ${p.asset} (${p.asset_type})`)"><i class="fa-solid fa-link" /> {{ p.asset }}</span>
                <template v-if="p.media_type === 'video'">
                  <video v-if="urls[p.id]" :src="urls[p.id] + '#t=0.5'" muted playsinline preload="metadata" />
                  <span class="gal-play"><i class="fa fa-play" /></span>
                </template>
                <img v-else-if="urls[p.id]" :src="urls[p.id]" alt="" loading="lazy" />
                <span v-if="p.kind === 'main'" class="gal-flag" style="background: #059669">{{ L('Main', 'Principal') }}</span>
                <span v-else-if="p.kind === 'front'" class="gal-flag" style="background: #0078d4">{{ L('Front', 'Fachada') }}</span>
              </div>
              <div class="gal-foot">
                <span v-if="p.media_type === 'video'" class="gal-muted"><i class="fa fa-video" /></span>
                <a-button v-else-if="p.kind !== 'main' && canManage" size="small" :title="L('Make main', 'Hacer principal')" @click="setKind(p, 'main')"><i class="fa fa-star" /></a-button>
                <span v-else />
                <span v-if="p.media_type !== 'video' && canManage" class="gal-row-tools">
                  <button type="button" class="gal-ico" :class="{ 'is-busy': busy[p.id] }" :title="L('Rotate left (saved)', 'Girar a la izquierda (se guarda)')" @click="rotate(p, 'left')"><i class="fa-solid fa-rotate-left" /></button>
                  <button type="button" class="gal-ico" :class="{ 'is-busy': busy[p.id] }" :title="L('Rotate right (saved)', 'Girar a la derecha (se guarda)')" @click="rotate(p, 'right')"><i class="fa-solid fa-rotate-right" /></button>
                  <button type="button" class="gal-ico" :class="{ 'is-on': p.asset_id }" :title="p.asset ? L(`Belongs to ${p.asset} — change`, `Es de ${p.asset} — cambiar`) : L('Assign to an asset', 'Asignar a un equipo')" @click="openAssign([p.id], p)"><i class="fa-solid fa-link" /></button>
                </span>
                <a-button v-if="canManage" size="small" danger :title="L('Delete', 'Eliminar')" @click="remove(p)"><i class="fa fa-trash" /></a-button>
              </div>
            </div>
            <p v-if="!loading && !photos.length" class="gal-muted gal-none">{{ L('No photos or videos yet.', 'Aún no hay fotos ni videos.') }}</p>
          </div>
        </a-spin>
      </div>
    </div>

    <!-- Assign to an asset: one photo or the selection -- the location's assets, searched by tag / hostname / model / serial -->
    <a-modal :open="assignIds.length > 0" :footer="null" width="520px" @cancel="assignIds = []">
      <h3 class="gal-h"><i class="fa-solid fa-link" /> {{ L(`Assign ${assignWhat} to an asset`, `Asignar ${assignWhat} a un equipo`) }}</h3>
      <a-input v-model:value="assetQ" allow-clear :placeholder="L('Search asset tag, hostname, model, serial…', 'Buscar etiqueta, hostname, modelo, serie…')" @input="searchAssets" />
      <div class="gal-results">
        <button v-for="a in assetRows" :key="a.id" type="button" @click="assign(assignIds, a.id)">{{ a.label }}</button>
        <span v-if="!assetRows.length" class="gal-muted">{{ L('No assets found.', 'No hay equipos.') }}</span>
      </div>
      <button v-if="assignCurrent?.asset_id" type="button" class="gal-btn" style="--b: #64748b; margin-top: 8px" @click="assign(assignIds, null)">
        <i class="fa-solid fa-link-slash" /> {{ L('Unassign (keep it only in the Gallery)', 'Quitar (queda solo en la Galería)') }}
      </button>
    </a-modal>

    <!-- Full-screen viewer / slideshow -->
    <div v-if="viewer.open" class="gv" @click.self="closeViewer">
      <div class="gv-top">
        <span>{{ viewer.i + 1 }} / {{ photos.length }} · {{ cur?.file_name }}</span>
        <span>
          <button type="button" class="gv-btn" :title="L('Slideshow (space)', 'Presentación (espacio)')" @click="togglePlay"><i :class="viewer.playing ? 'fa fa-pause' : 'fa fa-play'" /></button>
          <a v-if="cur && urls[cur.id]" class="gv-btn" :href="urls[cur.id]" target="_blank" rel="noopener" :title="L('Open in a separate window', 'Abrir en otra ventana')"><i class="fa fa-up-right-from-square" /></a>
          <button type="button" class="gv-btn" :title="L('Close (Esc)', 'Cerrar (Esc)')" @click="closeViewer"><i class="fa fa-times" /></button>
        </span>
      </div>
      <button type="button" class="gv-nav gv-prev" :title="L('Previous (←)', 'Anterior (←)')" @click="step(-1)"><i class="fa fa-chevron-left" /></button>
      <div class="gv-stage">
        <video v-if="cur?.media_type === 'video'" :key="'v' + cur.id" :src="urls[cur.id]" controls autoplay @ended="viewer.playing && step(1)" />
        <img v-else-if="cur" :key="'i' + cur.id" :src="urls[cur.id]" alt="" />
      </div>
      <button type="button" class="gv-nav gv-next" :title="L('Next (→)', 'Siguiente (→)')" @click="step(1)"><i class="fa fa-chevron-right" /></button>
      <div class="gv-strip">
        <div v-for="(p, i) in photos" :key="p.id" :class="{ on: i === viewer.i }" @click="viewer.i = i">
          <video v-if="p.media_type === 'video'" :src="urls[p.id] + '#t=0.5'" muted preload="metadata" />
          <img v-else :src="urls[p.id]" alt="" />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import http from '../../lib/http';
import { getActingCompanyId } from '../../lib/actingCompany';
import { useBarTitle } from '../../composables/useBarTitle';
import { useTr } from '../../lib/useTr';

const L = useTr();
const route = useRoute();
const router = useRouter();
const can = ref({});
const canManage = computed(() => !!can.value.manage);
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const cq = () => { const c = getActingCompanyId(); return c ? `?company_id=${c}` : ''; };

const ACCEPT = '.jpg,.jpeg,.png,.webp,.mp4,.mov,.m4v,.webm';
const SORTS = [
  { v: 'newest', l: L('Newest first', 'Más recientes primero') }, { v: 'oldest', l: L('Oldest first', 'Más antiguas primero') },
  { v: 'name', l: L('Name A–Z', 'Nombre A–Z') }, { v: 'name_desc', l: L('Name Z–A', 'Nombre Z–A') },
];
const locationId = computed(() => Number(route.query.location_id) || null);
const cards = ref([]);
const locationName = computed(() => cards.value.find(c => c.id === locationId.value)?.name || '');
useBarTitle(() => (locationId.value && locationName.value ? `${L('Gallery', 'Galería')} — ${locationName.value}` : L('Gallery', 'Galería')));

const photos = ref([]);
const urls = ref({});
const loading = ref(false);
const sort = ref('newest');
const maxMb = ref(20);
const upKind = ref('photo');
const dragOver = ref(false);
const progress = ref('');
const fileInput = ref(null);
const selecting = ref(false);
const picked = ref([]);
const busy = reactive({});

function openLocation(id) { router.push({ query: id ? { location_id: id } : {} }); }
function freeUrls() { Object.values(urls.value).forEach(u => URL.revokeObjectURL(u)); urls.value = {}; }
async function fetchUrl(p) {
  try { urls.value[p.id] = URL.createObjectURL(await http.blob(`itadmin/photos/${p.id}/file${cq()}${cq() ? '&' : '?'}v=${encodeURIComponent(p.updated_at || '')}`, true)); } catch (e) { /* missing file */ }
}
async function loadCards() {
  try { cards.value = (await http.get('itadmin/gallery')).rows || []; } catch (e) { message.error(errorOf(e)); }
}
async function load() {
  if (!locationId.value) { loading.value = true; await loadCards(); loading.value = false; return; }
  loading.value = true;
  freeUrls();
  try {
    const r = await http.get('itadmin/photos', { location_id: locationId.value, sort: sort.value });
    photos.value = r.rows || [];
    maxMb.value = r.max_mb || maxMb.value;
    picked.value = picked.value.filter(id => photos.value.some(p => p.id === id));
    await Promise.all(photos.value.map(fetchUrl)); // private files: fetched with the session, shown from memory
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}

// One file per request (a big batch never hits the server's upload limits; one bad file doesn't sink the rest).
async function uploadAll(files, input) {
  if (input) input.value = '';
  if (!files.length) return;
  let ok = 0; const errs = [];
  for (const [i, f] of files.entries()) {
    progress.value = L(`Uploading ${i + 1} of ${files.length}: ${f.name}`, `Subiendo ${i + 1} de ${files.length}: ${f.name}`);
    const fd = new FormData();
    fd.append('location_id', locationId.value);
    fd.append('kind', upKind.value);
    fd.append('files[]', f);
    try { const r = await http.postForm('itadmin/photos', fd); ok += r.saved || 0; } catch (e) { errs.push(`${f.name}: ${errorOf(e)}`); }
  }
  progress.value = L(`${ok} file(s) uploaded`, `${ok} archivo(s) subidos`) + (errs.length ? ' · ' + errs.join(' · ') : '');
  if (ok) message.success(L(`${ok} file(s) uploaded`, `${ok} archivo(s) subidos`));
  upKind.value = 'photo';
  load(); loadCards();
}
function onDrop(e) { dragOver.value = false; uploadAll([...(e.dataTransfer?.files || [])]); }

function toggleSelect() { selecting.value = !selecting.value; picked.value = []; }
function togglePick(id) { picked.value = picked.value.includes(id) ? picked.value.filter(x => x !== id) : [...picked.value, id]; }

async function setKind(p, kind) {
  try { await http.post(`itadmin/photos/${p.id}/kind`, { kind }); message.success(L('Updated', 'Actualizado')); load(); loadCards(); } catch (e) { message.error(errorOf(e)); }
}
async function rotate(p, dir) {
  busy[p.id] = true;
  try {
    await http.post(`itadmin/photos/${p.id}/rotate`, { dir });
    if (urls.value[p.id]) URL.revokeObjectURL(urls.value[p.id]);
    await fetchUrl({ ...p, updated_at: Date.now() });
  } catch (e) { message.error(errorOf(e)); } finally { busy[p.id] = false; }
}
function remove(p) {
  Modal.confirm({ title: L('Delete this item?', '¿Eliminar este elemento?'), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
    try { await http.delete(`itadmin/photos/${p.id}`); load(); loadCards(); } catch (e) { message.error(errorOf(e)); }
  } });
}

// Assign to asset
const assignIds = ref([]);
const assignCurrent = ref(null);
const assetQ = ref('');
const assetRows = ref([]);
const assignWhat = computed(() => (assignIds.value.length === 1 ? L('this photo', 'esta foto') : L(`${assignIds.value.length} photos`, `${assignIds.value.length} fotos`)));
let qTimer = null;
function openAssign(ids, p = null) { assignIds.value = [...ids]; assignCurrent.value = p; assetQ.value = ''; searchAssets(); }
function searchAssets() {
  clearTimeout(qTimer);
  qTimer = setTimeout(async () => {
    try { assetRows.value = (await http.get('itadmin/gallery/assets', { location_id: locationId.value, q: assetQ.value || undefined })).rows || []; } catch (e) { message.error(errorOf(e)); }
  }, 200);
}
async function assign(ids, assetId) {
  try {
    const r = await http.post('itadmin/photos/assign', { location_id: locationId.value, photo_ids: ids, asset_id: assetId });
    message.success(r.asset ? L(`${r.count} photo(s) assigned to ${r.asset}`, `${r.count} foto(s) asignadas a ${r.asset}`) : L(`${r.count} photo(s) unassigned`, `${r.count} foto(s) sin equipo`));
    assignIds.value = []; picked.value = [];
    load();
  } catch (e) { message.error(errorOf(e)); }
}

// Viewer / slideshow
const viewer = reactive({ open: false, i: 0, playing: false });
const cur = computed(() => photos.value[viewer.i]);
let playTimer = null;
function openViewer(i, play = false) { viewer.i = i; viewer.open = true; viewer.playing = false; if (play) togglePlay(); }
function closeViewer() { viewer.open = false; viewer.playing = false; clearInterval(playTimer); }
function step(d) { const n = photos.value.length; if (n) viewer.i = (viewer.i + d + n) % n; }
function togglePlay() {
  viewer.playing = !viewer.playing;
  clearInterval(playTimer);
  if (viewer.playing) playTimer = setInterval(() => { if (cur.value?.media_type !== 'video') step(1); }, 4000);
}
function onKey(e) {
  if (!viewer.open) return;
  if (e.key === 'Escape') closeViewer();
  else if (e.key === 'ArrowLeft') step(-1);
  else if (e.key === 'ArrowRight') step(1);
  else if (e.key === ' ') { e.preventDefault(); togglePlay(); }
}

watch(locationId, () => { selecting.value = false; picked.value = []; closeViewer(); load(); });
onMounted(async () => {
  window.addEventListener('keydown', onKey);
  try { can.value = (await http.get('itadmin/options')).can || {}; } catch (e) { /* view only */ }
  await loadCards(); load();
});
onUnmounted(() => { freeUrls(); clearInterval(playTimer); window.removeEventListener('keydown', onKey); });
</script>

<style scoped>
.gal-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; margin-top: 8px; }
.gal-card { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; min-height: 136px; padding: 16px; text-align: center;
  border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb; cursor: pointer; transition: transform .15s ease, box-shadow .15s ease; }
.gal-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,.12); }
.gal-card > .fa-building { font-size: 24px; color: #0078d4; }
.gal-card-name { font-size: 17px; font-weight: 600; line-height: 1.3; word-break: break-word; color: #1f2937; }
.gal-card-stats { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 12px; font-size: 12px; color: #6b7280; }
.gal-badge { font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; }
.gal-badge.yes { background: #d1fae5; color: #065f46; }
.gal-badge.no { background: #f5f5f4; color: #78716c; }
.gal-box { border: 1px solid #0078d4; border-radius: 6px; overflow: hidden; background: #fff; }
.gal-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; padding: 8px 12px; background: #0078d4; color: #fff; }
.gal-cap { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 600; }
.gal-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
.gal-head .gal-muted { color: #e0efff; }
.gal-sort { display: inline-flex; align-items: center; gap: 5px; margin: 0; font-size: 12px; }
.gal-sort select { padding: 2px 6px; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; color: #1f2937; font-size: 12px; }
.gal-btn { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border: 1px solid color-mix(in srgb, var(--b) 35%, transparent); border-radius: 7px;
  background: color-mix(in srgb, var(--b) 9%, #fff); color: var(--b); font-size: 12px; font-weight: 700; cursor: pointer; }
.gal-btn:hover:not(:disabled), .gal-btn.is-on { background: var(--b); color: #fff; }
.gal-btn:disabled { opacity: .5; cursor: default; }
.gal-selbar { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; }
.gal-body { padding: 12px; }
.gal-kind { display: flex; gap: 16px; margin-bottom: 10px; font-size: 13px; }
.gal-kind label { display: flex; align-items: center; gap: 6px; cursor: pointer; }
.gal-drop { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 28px 16px; border: 1px dashed #d1d5db; border-radius: 8px; background: #f9fafb;
  text-align: center; font-size: 13px; color: #6b7280; cursor: pointer; transition: background .15s; }
.gal-drop.over { background: #eff6ff; border-color: #0078d4; }
.gal-drop > .fa { font-size: 22px; }
.gal-progress { min-height: 18px; margin-top: 6px; font-size: 13px; color: #6b7280; }
.gal-muted { color: #6b7280; font-size: 12px; }
.gal-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; margin-top: 12px; }
.gal-none { grid-column: 1 / -1; }
.gal-item { overflow: hidden; border: 1px solid #e5e7eb; border-radius: 8px; }
.gal-item.is-picked { outline: 3px solid #0063b1; outline-offset: -3px; }
.gal-thumb { position: relative; height: 112px; background: #f3f4f6; cursor: zoom-in; }
.gal-thumb img, .gal-thumb video { width: 100%; height: 112px; object-fit: cover; display: block; pointer-events: none; }
.gal-thumb video { background: #000; }
.gal-tick { position: absolute; top: 5px; right: 5px; z-index: 2; margin: 0; padding: 3px; border-radius: 5px; background: rgba(255,255,255,.9); line-height: 0; }
.gal-tick input { width: 18px; height: 18px; cursor: pointer; }
.gal-asset { position: absolute; left: 4px; bottom: 4px; z-index: 1; max-width: calc(100% - 8px); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
  padding: 1px 7px; border-radius: 999px; background: #0063b1; color: #fff; font-size: 10.5px; font-weight: 700; }
.gal-flag { position: absolute; top: 4px; left: 4px; padding: 2px 8px; border-radius: 4px; color: #fff; font-size: 11px; font-weight: 700; text-transform: uppercase; }
.gal-play { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 36px; height: 36px; border-radius: 50%; background: rgba(0,0,0,.6);
  color: #fff; display: flex; align-items: center; justify-content: center; font-size: 13px; pointer-events: none; }
.gal-foot { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 4px 8px; border-top: 1px solid #e5e7eb; background: #f9fafb; }
.gal-row-tools { display: inline-flex; gap: 2px; }
.gal-ico { width: 26px; height: 26px; border: 0; border-radius: 6px; background: transparent; color: #6b7280; cursor: pointer; }
.gal-ico:hover { background: color-mix(in srgb, #5c2d91 12%, transparent); color: #5c2d91; }
.gal-ico.is-on { color: #0063b1; }
.gal-ico.is-busy { opacity: .4; pointer-events: none; }
.gal-h { margin: 0 0 8px; font-size: 15px; font-weight: 800; }
.gal-h i { color: #0063b1; }
.gal-results { display: flex; flex-direction: column; gap: 4px; max-height: 50vh; overflow-y: auto; margin-top: 8px; }
.gal-results button { padding: 6px 10px; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; text-align: left; font-size: 13px; cursor: pointer; }
.gal-results button:hover { border-color: #0063b1; background: #eff6ff; }
.gv { position: fixed; inset: 0; z-index: 2000; background: rgba(10,10,12,.95); display: flex; flex-direction: column; user-select: none; }
.gv-top { display: flex; justify-content: space-between; align-items: center; padding: 10px 16px; color: #ddd; font-size: 14px; }
.gv-btn { background: none; border: 0; color: #ddd; font-size: 17px; padding: 4px 10px; cursor: pointer; text-decoration: none; }
.gv-btn:hover { color: #fff; }
.gv-stage { flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center; padding: 0 56px; }
.gv-stage img, .gv-stage video { max-width: 100%; max-height: 100%; object-fit: contain; border-radius: 4px; animation: gv-fade .25s ease; }
@keyframes gv-fade { from { opacity: 0; } to { opacity: 1; } }
.gv-nav { position: absolute; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,.08); border: 0; color: #fff; width: 44px; height: 44px; border-radius: 50%; font-size: 17px; cursor: pointer; }
.gv-nav:hover { background: rgba(255,255,255,.2); }
.gv-prev { left: 12px; }
.gv-next { right: 12px; }
.gv-strip { display: flex; gap: 6px; overflow-x: auto; padding: 10px 16px; justify-content: center; }
.gv-strip > div { flex: 0 0 auto; width: 64px; height: 48px; border-radius: 3px; overflow: hidden; opacity: .45; cursor: pointer; }
.gv-strip > div.on { opacity: 1; outline: 2px solid #fff; }
.gv-strip img, .gv-strip video { width: 100%; height: 100%; object-fit: cover; }
</style>
