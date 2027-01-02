<template>
  <div>

    <a-card size="small" :bordered="false">
      <a-spin :spinning="loading">
        <a-empty v-if="!loading && !data.available" :description="tr('This website has no lists to manage here. Its texts and pictures are changed in Website settings → Pages.', 'Este sitio no tiene listas para administrar aquí. Sus textos y fotos se cambian en Ajustes del sitio web → Páginas.')" />
        <template v-else-if="data.available">
          <a-tabs v-model:activeKey="tab" size="small">
            <template #rightExtra><a-space>
        <a-button v-if="pageUrl" :href="pageUrl" target="_blank" rel="noopener"><template #icon><EyeOutlined /></template>{{ tr('View page', 'Ver página') }}</a-button>
        <a-button v-if="data.available" type="primary" @click="edit(-1)"><template #icon><PlusOutlined /></template>{{ tr('Add new', 'Agregar Nuevo') }}</a-button>
            </a-space></template>
            <a-tab-pane v-for="l in data.lists" :key="l.key" :tab="`${names[l.key]} (${l.items.length})`" />
          </a-tabs>
          <a-table :columns="columns" :data-source="rows" row-key="_i" size="small" :pagination="false">
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'main'">
                <div class="sc-main">
                  <img v-if="record.image" :src="imageUrl(record.image)" alt="" />
                  <a class="sc-name" @click="edit(record._i)">{{ titleOf(record) }}</a>
                </div>
              </template>
              <div v-else-if="column.key === 'detail'" class="sc-cut" :title="detailOf(record)">{{ detailOf(record) }}</div>
              <a-tag v-else-if="column.key === 'embed'" :color="record.embed && canEmbed(record.url) ? 'green' : 'default'">{{ record.embed && canEmbed(record.url) ? tr('Posts', 'Publicaciones') : tr('Link', 'Enlace') }}</a-tag>
              <a-space v-else-if="column.key === 'actions'" :size="0">
                <a-button type="text" size="small" :aria-label="tr('Move up', 'Subir')" :title="tr('Move up', 'Subir')" :disabled="saving || record._i === 0" @click="move(record._i, -1)"><template #icon><ArrowUpOutlined /></template></a-button>
                <a-button type="text" size="small" :aria-label="tr('Move down', 'Bajar')" :title="tr('Move down', 'Bajar')" :disabled="saving || record._i === rows.length - 1" @click="move(record._i, 1)"><template #icon><ArrowDownOutlined /></template></a-button>
                <a-button type="text" size="small" :aria-label="tr('Edit', 'Editar')" :title="tr('Edit', 'Editar')" @click="edit(record._i)"><template #icon><EditOutlined /></template></a-button>
                <a-popconfirm :title="tr('Remove it from the website?', '¿Quitarlo del sitio web?')" :ok-text="tr('Remove', 'Quitar')" :cancel-text="tr('Cancel', 'Cancelar')" @confirm="remove(record._i)">
                  <a-button type="text" size="small" danger :aria-label="tr('Remove', 'Quitar')" :title="tr('Remove', 'Quitar')" :disabled="saving"><template #icon><DeleteOutlined /></template></a-button>
                </a-popconfirm>
              </a-space>
            </template>
          </a-table>
        </template>
      </a-spin>
    </a-card>

    <a-modal v-model:open="open" :title="`${names[tab]}: ${index < 0 ? tr('add', 'agregar') : tr('edit', 'editar')}`" :confirm-loading="saving" :ok-text="tr('Save', 'Guardar')" :cancel-text="tr('Cancel', 'Cancelar')" @ok="submit">
      <a-form :label-col="{ style: { width: '140px' } }" label-align="left" :colon="false">
        <a-form-item v-for="f in FIELDS[tab]" :key="f.key" :label="f.label()" :required="f.required" :extra="f.help ? f.help(form) : undefined">
          <a-switch v-if="f.type === 'bool'" v-model:checked="form[f.key]" :disabled="!canEmbed(form.url)" />
          <a-textarea v-else-if="f.type === 'long'" v-model:value="form[f.key]" :auto-size="{ minRows: 2, maxRows: 8 }" :maxlength="1000" />
          <div v-else-if="f.type === 'image'" class="sc-photo">
            <img v-if="form[f.key]" :src="imageUrl(form[f.key])" alt="" />
            <a-upload :show-upload-list="false" accept="image/jpeg,image/png,image/webp,image/gif" :before-upload="upload">
              <a-button :loading="uploading"><template #icon><UploadOutlined /></template>{{ tr('Upload', 'Subir') }}</a-button>
            </a-upload>
            <a-button v-if="form[f.key]" type="link" danger @click="form[f.key] = ''">{{ tr('Remove', 'Quitar') }}</a-button>
          </div>
          <a-input v-else v-model:value="form[f.key]" :placeholder="f.placeholder" :maxlength="f.type === 'url' ? 500 : 200" />
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
/**
 * Admin Website -> Content (2027-01-01): the company manages the lists of its ready-made website (social networks, people,
 * services, activities, areas) without HTML. Each change is saved and shown on the website at once. API: admin/website/content.
 */
import { computed, onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';
import { ArrowDownOutlined, ArrowUpOutlined, DeleteOutlined, EditOutlined, EyeOutlined, PlusOutlined, UploadOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const tr = useTr();
const data = ref({ available: false, lists: [] });
const loading = ref(true);
const saving = ref(false);
const uploading = ref(false);
const tab = ref('social');
const open = ref(false);
const index = ref(-1);
const form = ref({});

const NETWORKS = [[/(^|\.)(facebook|fb)\.com$/, 'Facebook'], [/(^|\.)instagram\.com$/, 'Instagram'], [/(^|\.)(x|twitter)\.com$/, 'X (Twitter)'], [/(^|\.)(youtube\.com|youtu\.be)$/, 'YouTube'], [/(^|\.)tiktok\.com$/, 'TikTok'],
  [/(^|\.)(whatsapp\.com|wa\.me)$/, 'WhatsApp'], [/(^|\.)linkedin\.com$/, 'LinkedIn'], [/(^|\.)threads\.(net|com)$/, 'Threads'], [/(^|\.)(t|telegram)\.me$/, 'Telegram']];
const host = url => { try { return new URL(/^https?:/i.test(url) ? url : `https://${url}`).hostname; } catch (e) { return ''; } };
const network = url => (NETWORKS.find(([re]) => re.test(host(url || ''))) || [])[1] || '';
const canEmbed = url => ['Facebook', 'Instagram'].includes(network(url));

const names = computed(() => ({
  social: tr('Social networks', 'Redes sociales'), people: tr('People', 'Dirigentes'), services: tr('Services', 'Servicios'),
  activities: tr('Activities', 'Actividades'), areas: tr('Areas', 'Secretarías'),
}));
const text = { key: 'text', type: 'long', label: () => tr('Text', 'Texto') };
const link = { key: 'url', type: 'url', label: () => tr('Link', 'Enlace'), placeholder: 'https://' };
const photo = { key: 'image', type: 'image', label: () => tr('Picture', 'Foto') };
const FIELDS = {
  social: [
    { ...link, required: true, placeholder: 'https://www.facebook.com/…', help: f => network(f.url) || undefined },
    { key: 'title', type: 'text', label: () => tr('Name', 'Nombre'), help: () => tr('Empty: the network\'s name.', 'Vacío: el nombre de la red.') },
    text,
    { key: 'embed', type: 'bool', label: () => tr('Show its posts', 'Ver publicaciones'), help: () => tr('Only public Facebook pages and Instagram profiles.', 'Solo páginas públicas de Facebook y perfiles de Instagram.') },
  ],
  people: [{ key: 'name', type: 'text', required: true, label: () => tr('Name', 'Nombre') }, { key: 'role', type: 'text', label: () => tr('Position', 'Cargo') }, text, photo, link],
  services: [{ key: 'title', type: 'text', required: true, label: () => tr('Service', 'Servicio') }, text, link],
  activities: [{ key: 'title', type: 'text', required: true, label: () => tr('Activity', 'Actividad') }, { key: 'date', type: 'text', label: () => tr('Date', 'Fecha') }, text, photo, link],
  areas: [{ key: 'area', type: 'text', required: true, label: () => tr('Area', 'Área') }, { key: 'person', type: 'text', label: () => tr('In charge', 'Responsable') }],
};

const list = computed(() => data.value.lists.find(l => l.key === tab.value));
const rows = computed(() => (list.value?.items || []).map((it, i) => ({ ...it, _i: i })));
const titleOf = r => r.title || r.name || r.area || network(r.url) || host(r.url);
const detailOf = r => (tab.value === 'social' ? r.url : [r.role, r.date, r.person, r.text].filter(Boolean).join(' · '));
const columns = computed(() => [
  { key: 'main', title: names.value[tab.value], width: '34%' },
  { key: 'detail', title: tr('Detail', 'Detalle'), ellipsis: true },
  ...(tab.value === 'social' ? [{ key: 'embed', title: tr('Shows', 'Muestra'), width: 130 }] : []),
  { key: 'actions', title: '', width: 140, align: 'right' },
]);
const imageUrl = src => (/^https?:/.test(src) ? src : data.value.base_url + src);
const pageUrl = computed(() => {
  const p = list.value?.pages || [];
  const f = tab.value === 'social' && p.includes('redes.html') ? 'redes.html' : p[0];
  return f ? data.value.base_url + f : '';
});

async function load() {
  loading.value = true;
  try {
    data.value = await http.get('admin/website/content');
    if (!list.value && data.value.lists.length) tab.value = data.value.lists[0].key;
  } catch (e) {
    message.error(e?.response?.data?.message || tr('It could not be loaded', 'No se pudo cargar'));
  } finally {
    loading.value = false;
  }
}

async function save(items) {
  saving.value = true;
  try {
    data.value = await http.put(`admin/website/content/${tab.value}`, { version: data.value.version, items });
    message.success(tr('Saved. It is on the website.', 'Guardado. Ya está en el sitio web.'));
    return true;
  } catch (e) {
    const r = e?.response;
    message.error(Object.values(r?.data?.errors || {})[0]?.[0] || r?.data?.message || tr('It could not be saved', 'No se pudo guardar'));
    if (r?.status === 409) await load();
    return false;
  } finally {
    saving.value = false;
  }
}

const current = () => (list.value?.items || []).map(i => ({ ...i }));
function edit(i) {
  index.value = i;
  form.value = i < 0 ? { embed: true } : { ...list.value.items[i] };
  open.value = true;
}
async function submit() {
  const need = FIELDS[tab.value].find(f => f.required);
  if (!String(form.value[need.key] || '').trim()) {
    message.warning(`${need.label()}: ${tr('required', 'obligatorio')}`);
    return;
  }
  const items = current();
  if (index.value < 0) items.push({ ...form.value });
  else items[index.value] = { ...form.value };
  if (await save(items)) open.value = false;
}
function move(i, d) {
  const items = current();
  [items[i], items[i + d]] = [items[i + d], items[i]];
  save(items);
}
function remove(i) {
  const items = current();
  items.splice(i, 1);
  save(items);
}
async function upload(file) {
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('image', file);
    form.value.image = (await http.post('admin/website/content/upload', fd)).src;
  } catch (e) {
    message.error(e?.response?.data?.message || tr('The picture could not be uploaded', 'No se pudo subir la foto'));
  } finally {
    uploading.value = false;
  }
  return false;
}
onMounted(load);
</script>

<style scoped>
.sc-main { display: flex; align-items: center; gap: 10px; min-width: 0; }
.sc-main img { width: 36px; height: 36px; object-fit: cover; border-radius: 4px; flex: none; }
.sc-name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sc-cut { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sc-photo { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.sc-photo img { width: 72px; height: 72px; object-fit: cover; border-radius: 6px; }
</style>
