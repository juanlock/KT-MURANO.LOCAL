<template>
  <a-spin :spinning="busy">
    <div class="ss-bar">
      <a-space wrap>
        <span>{{ tr('Page', 'Página') }}</span>
        <a-select v-model:value="file" :options="pageOptions" show-search option-filter-prop="label" style="width: 280px" @change="open" />
        <a-button @click="ask('page')"><template #icon><FileAddOutlined /></template>{{ tr('New page', 'Nueva página') }}</a-button>
        <a-popconfirm v-if="page?.removable" :title="tr('Delete this page?', '¿Eliminar esta página?')" :ok-text="tr('Delete', 'Eliminar')" :cancel-text="tr('Cancel', 'Cancelar')" @confirm="removePage">
          <a-button danger><template #icon><DeleteOutlined /></template>{{ tr('Delete page', 'Eliminar página') }}</a-button>
        </a-popconfirm>
      </a-space>
      <a-space wrap>
        <a-button v-if="page" :href="page.url" target="_blank" rel="noopener"><template #icon><EyeOutlined /></template>{{ tr('View page', 'Ver página') }}</a-button>
        <a-button type="primary" :disabled="!page?.available" @click="ask('block')"><template #icon><PlusOutlined /></template>{{ tr('Add section', 'Agregar sección') }}</a-button>
      </a-space>
    </div>
    <a-empty v-if="page && !page.available" :description="tr('The sections of this page cannot be managed here.', 'Las secciones de esta página no se pueden administrar aquí.')" />
    <a-table v-else :columns="columns" :data-source="page?.blocks || []" row-key="id" size="small" :pagination="false" :row-class-name="r => (r.hidden ? 'ss-off' : '')">
      <template #bodyCell="{ column, record, index }">
        <div v-if="column.key === 'title'" class="ss-cut" :title="record.title"><b>{{ record.title || listName(record) || tr('Section', 'Sección') }}</b></div>
        <div v-else-if="column.key === 'text'" class="ss-cut" :title="record.text">{{ record.text }}</div>
        <a-switch v-else-if="column.key === 'shown'" size="small" :checked="!record.hidden" :aria-label="tr('Visible', 'Visible')" @change="v => change({ action: v ? 'show' : 'hide', id: record.id })" />
        <a-space v-else-if="column.key === 'actions'" :size="0">
          <a-button type="text" size="small" :title="tr('Move up', 'Subir')" :aria-label="tr('Move up', 'Subir')" :disabled="index === 0" @click="change({ action: 'move', id: record.id, to: page.blocks[index - 1].id })"><template #icon><ArrowUpOutlined /></template></a-button>
          <a-button type="text" size="small" :title="tr('Move down', 'Bajar')" :aria-label="tr('Move down', 'Bajar')" :disabled="index === page.blocks.length - 1" @click="change({ action: 'move', id: record.id, to: page.blocks[index + 1].id })"><template #icon><ArrowDownOutlined /></template></a-button>
          <a-popconfirm v-if="record.added" :title="tr('Delete this section?', '¿Eliminar esta sección?')" :ok-text="tr('Delete', 'Eliminar')" :cancel-text="tr('Cancel', 'Cancelar')" @confirm="change({ action: 'delete', id: record.id })">
            <a-button type="text" size="small" danger :title="tr('Delete', 'Eliminar')" :aria-label="tr('Delete', 'Eliminar')"><template #icon><DeleteOutlined /></template></a-button>
          </a-popconfirm>
        </a-space>
      </template>
    </a-table>

    <a-modal v-model:open="modal" :title="what === 'page' ? tr('New page', 'Nueva página') : tr('Add section', 'Agregar sección')" :confirm-loading="busy" :ok-text="tr('Save', 'Guardar')" :cancel-text="tr('Cancel', 'Cancelar')" @ok="submit">
      <a-form :label-col="{ style: { width: '120px' } }" label-align="left" :colon="false">
        <a-form-item v-if="what === 'block'" :label="tr('Type', 'Tipo')"><a-select v-model:value="form.type" :options="types" /></a-form-item>
        <a-form-item :label="tr('Title', 'Título')" required><a-input v-model:value="form.title" :maxlength="what === 'page' ? 120 : 200" /></a-form-item>
        <template v-if="what === 'block'">
          <a-form-item :label="tr('Text', 'Texto')"><a-textarea v-model:value="form.text" :auto-size="{ minRows: 3, maxRows: 10 }" :maxlength="8000" /></a-form-item>
          <a-form-item v-if="form.type === 'photo'" :label="tr('Picture', 'Foto')" required>
            <a-space>
              <img v-if="form.image" :src="base + form.image" alt="" class="ss-img" />
              <a-upload :show-upload-list="false" accept="image/jpeg,image/png,image/webp,image/gif" :before-upload="upload"><a-button :loading="uploading"><template #icon><UploadOutlined /></template>{{ tr('Upload', 'Subir') }}</a-button></a-upload>
            </a-space>
          </a-form-item>
          <template v-if="form.type === 'button'">
            <a-form-item :label="tr('Button', 'Botón')" required><a-input v-model:value="form.button" :maxlength="60" /></a-form-item>
            <a-form-item :label="tr('Opens', 'Abre')" required><a-auto-complete v-model:value="form.url" :options="pageOptions" placeholder="https://" /></a-form-item>
          </template>
        </template>
        <div v-else class="ss-help">{{ tr('It starts with its title. Add its sections here and put it in the menu from the Menu tab.', 'Empieza con su título. Agrega sus secciones aquí y ponla en el menú desde la pestaña Menú.') }}</div>
      </a-form>
    </a-modal>
  </a-spin>
</template>

<script setup>
/** Admin Website -> Structure (2027-01-01): a page's sections (order, show / hide, add) and new pages. App\Support\SiteStructure. */
import { computed, onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';
import { ArrowDownOutlined, ArrowUpOutlined, DeleteOutlined, EyeOutlined, FileAddOutlined, PlusOutlined, UploadOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const tr = useTr();
const pages = ref([]);
const file = ref('index.html');
const page = ref(null);
const busy = ref(false);
const uploading = ref(false);
const modal = ref(false);
const what = ref('block');
const form = ref({});
const base = computed(() => (page.value ? page.value.url.slice(0, page.value.url.lastIndexOf('/') + 1) : ''));
const pageOptions = computed(() => pages.value.map(p => ({ value: p.file, label: p.is_front ? tr('Home', 'Inicio') : p.file.replace(/\.html?$/, '').replace(/[-_]/g, ' ').replace(/^./, c => c.toUpperCase()) })));
const types = computed(() => [
  { value: 'text', label: tr('Text', 'Texto') }, { value: 'photo', label: tr('Text and picture', 'Texto y foto') },
  { value: 'button', label: tr('Text and button', 'Texto y botón') }, { value: 'form', label: tr('Contact form', 'Formulario de contacto') },
]);
const columns = computed(() => [
  { key: 'title', title: tr('Section', 'Sección'), width: '34%', ellipsis: true }, { key: 'text', title: tr('Detail', 'Detalle'), ellipsis: true },
  { key: 'shown', title: tr('Visible', 'Visible'), width: 80 }, { key: 'actions', title: '', width: 110, align: 'right' },
]);
const listName = r => ({ social: tr('Social networks', 'Redes sociales'), people: tr('People', 'Dirigentes'), services: tr('Services', 'Servicios'), activities: tr('Activities', 'Actividades'), areas: tr('Areas', 'Secretarías') }[r.list] || '');
const fail = e => { const r = e?.response; message.error(Object.values(r?.data?.errors || {})[0]?.[0] || r?.data?.message || tr('It could not be saved', 'No se pudo guardar')); };

async function list() { pages.value = (await http.get('admin/store/site-pages')).pages || []; }
async function open() {
  busy.value = true;
  try { page.value = await http.get(`admin/website/structure/${file.value}`); } catch (e) { fail(e); } finally { busy.value = false; }
}
async function change(body) {
  busy.value = true;
  try {
    page.value = await http.post(`admin/website/structure/${file.value}`, { version: page.value.version, ...body });
    message.success(tr('Saved. It is on the website.', 'Guardado. Ya está en el sitio web.'));
    return true;
  } catch (e) {
    fail(e);
    if (e?.response?.status === 409) await open();
    return false;
  } finally { busy.value = false; }
}
function ask(w) { what.value = w; form.value = { type: 'text' }; modal.value = true; }
async function submit() {
  if (what.value === 'block') {
    if (await change({ action: 'add', ...form.value })) modal.value = false;
    return;
  }
  busy.value = true;
  try {
    const p = await http.post('admin/website/structure-pages', { title: form.value.title });
    await list();
    file.value = p.file;
    page.value = p;
    modal.value = false;
  } catch (e) { fail(e); } finally { busy.value = false; }
}
async function removePage() {
  busy.value = true;
  try {
    await http.delete(`admin/website/structure/${file.value}`);
    await list();
    file.value = 'index.html';
    await open();
  } catch (e) { fail(e); } finally { busy.value = false; }
}
async function upload(f) {
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('image', f);
    form.value.image = (await http.post('admin/website/content/upload', fd)).src;
  } catch (e) { fail(e); } finally { uploading.value = false; }
  return false;
}
onMounted(async () => { try { await list(); } catch (e) { fail(e); } await open(); });
</script>

<style scoped>
.ss-bar { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; margin-bottom: 10px; }
.ss-cut { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
:deep(.ss-off) .ss-cut { opacity: .5; }
.ss-img { width: 64px; height: 64px; object-fit: cover; border-radius: 6px; }
.ss-help { opacity: .7; }
</style>
