<template>
  <!-- HTD-IT Applications, Cards view (2026-12-13): logo tiles of the same filtered rows as the list; a click opens the info modal below. -->
  <div class="ac-grid">
    <button v-for="a in rows" :key="a.id" type="button" class="ac-card" :class="{ off: a.status === 'Inactive' }" @click="openInfo(a)">
      <span class="ac-logo" :class="`is-${a.logo_bg || 'white'}`"><img v-if="a.logo_url" :src="a.logo_url" alt="" :style="logoStyle(a)" /><i v-else class="fa-solid fa-cube" /></span>
      <b>{{ a.name }}</b>
    </button>
    <button v-if="canAdd" type="button" class="ac-card ac-new" @click="emit('add')">
      <span class="ac-logo"><i class="fa-solid fa-plus" /></span>
      <b>{{ L('New application', 'Nueva aplicación') }}</b>
    </button>
    <div v-if="!rows.length && !canAdd" class="ac-empty">{{ L('No applications', 'Sin aplicaciones') }}</div>
  </div>

  <!-- HTD-IT v316/v322-v326 (2026-12-21/22): ONE tab row -- General (the app's data + its provider's general, the provider's
       name not repeated when the app is named after it), one tab per location of the provider, Logins (the app's + the provider's),
       Procedures, Licenses (only when it has some). Website / Category / Support at the top right, Category editable with add-new.
       Fixed size: switching tabs never grows or shrinks the modal; Edit in the footer. -->
  <a-modal v-model:open="info.open" :width="960" :footer="null" destroy-on-close :title="null" wrap-class-name="ac-modal">
    <a-spin :spinning="info.loading">
      <div v-if="info.app" class="ac-head">
        <span class="ac-logo ac-logo--big" :class="`is-${info.app.logo_bg || 'white'}`"><img v-if="info.app.logo_url" :src="info.app.logo_url" alt="" :style="logoStyle(info.app)" /><i v-else class="fa-solid fa-cube" /></span>
        <div class="ac-title"><h2>{{ info.app.name }}</h2><div v-if="info.app.used_by" class="ac-muted">{{ info.app.used_by }}</div></div>
        <div class="ac-meta">
          <div v-if="info.app.url"><span>{{ L('Website', 'Sitio web') }}</span><a :href="info.app.url" target="_blank" rel="noopener">{{ shortUrl(info.app.url) }}</a></div>
          <div><span>{{ L('Category', 'Categoría') }}</span>
            <a-select v-if="canAdd" v-model:value="category" size="small" show-search allow-clear class="ac-cat" :placeholder="L('None', 'Ninguna')"
              :options="catOptions" :filter-option="(i, o) => o.label.toLowerCase().includes(i.toLowerCase())" @search="v => (catSearch = v)" @change="saveCategory" />
            <b v-else>{{ info.app.category || '—' }}</b></div>
          <div v-if="supportPhone"><span>{{ L('Support', 'Soporte') }}</span><a :href="`tel:${supportPhone.replace(/[^\d+]/g, '')}`">{{ supportPhone }}</a></div>
        </div>
        <a v-if="info.app.url" class="itl-btn itl-btn--primary ac-open" :href="info.app.url" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" /> {{ L('Open', 'Abrir') }}</a>
      </div>
      <div class="ac-body">
      <ItTabs v-if="info.app" id="app" :tabs="tabs">
        <template #general>
          <div class="ac-rows">
            <div v-if="info.app.description"><span>{{ L('What it is for', 'Para qué sirve') }}</span><p>{{ info.app.description }}</p></div>
            <div v-if="info.app.support_email"><span>{{ L('Support e-mail', 'Correo de soporte') }}</span><a :href="`mailto:${info.app.support_email}`">{{ info.app.support_email }}</a></div>
            <div v-if="info.app.support_url"><span>{{ L('Support site', 'Sitio de soporte') }}</span><a :href="info.app.support_url" target="_blank" rel="noopener">{{ info.app.support_url }}</a></div>
            <div v-for="(c, i) in info.app.contacts || []" :key="'c' + i"><span>{{ c.kind || L('Contact', 'Contacto') }}</span>
              <b>{{ [c.name, c.phone, c.ivr, c.email].filter(Boolean).join(' · ') }}</b></div>
            <div v-for="(k, i) in info.app.links || []" :key="'l' + i"><span>{{ k.label || L('Link', 'Enlace') }}</span><a :href="k.url" target="_blank" rel="noopener">{{ k.url }}</a></div>
            <div v-if="info.app.notes"><span>{{ L('Notes', 'Notas') }}</span><p class="ac-pre">{{ info.app.notes }}</p></div>
          </div>
          <div v-if="prov" class="ac-prov"><h4>{{ L('Provider', 'Proveedor') }}<template v-if="hideProvName"> · {{ prov.provider.name }}</template></h4>
            <ItProviderPane :s="prov" section="general" :hide-name="hideProvName" @edit="editProvider" @saved="reload" /></div>
          <div v-else-if="info.app.provider" class="ac-rows"><div><span>{{ L('Provider', 'Proveedor') }}</span><b>{{ info.app.provider }}</b></div></div>
        </template>
        <template v-for="l in prov?.locations || []" :key="l.key" #[l.key]>
          <ItProviderPane :s="prov" :section="l.key" @edit="editProvider" @saved="reload" />
        </template>
        <template #logins>
          <div v-if="info.logins === null" class="ac-muted">{{ L('Only whoever opens the passwords vault sees the logins.', 'Solo quien abre la bóveda de contraseñas ve los accesos.') }}</div>
          <template v-else>
          <table class="it-ptbl ac-tbl">
            <tr v-for="g in info.logins" :key="g.id" :class="{ off: g.status === 'Inactive' }">
              <td>{{ g.location || '—' }}</td><td><b>{{ g.name }}</b></td><td class="ac-mono">{{ g.username }}</td>
              <td class="ac-mono">
                <template v-if="shown[g.id]">{{ shown[g.id].password || '—' }} <a v-if="shown[g.id].password" @click="copy(shown[g.id].password)"><i class="fa-regular fa-copy" /></a></template>
                <a v-else-if="g.has_password" :title="L('Show (logged)', 'Mostrar (queda registrado)')" @click="reveal(g)">•••••••• <i class="fa-regular fa-eye" /></a>
              </td>
              <td><a :title="L('Edit', 'Editar')" @click="openFrame(`/itadmin/passwords?open=${g.id}`, { title: g.name, form: true, onSaved: reload })"><i class="fa fa-pen" /></a></td>
            </tr>
            <tr v-if="!info.logins.length"><td class="ac-muted">{{ L('No logins yet.', 'Sin accesos todavía.') }}</td></tr>
          </table>
          <button class="itl-btn ac-add" @click="openFrame(`/itadmin/passwords?ctx=1&application_id=${info.app.id}&name=${encodeURIComponent(info.app.name)}&category=Application`, { title: info.app.name, form: true, onSaved: reload })">
            <i class="fa fa-plus" /> {{ L('Login', 'Acceso') }}</button>
          <div v-if="prov?.logins?.length" class="ac-prov"><h4>{{ L('Provider logins', 'Accesos del proveedor') }}</h4>
            <ItProviderPane :s="prov" section="logins" @saved="reload" /></div>
          </template>
        </template>
        <template #procedures>
          <div v-for="p in info.procedures" :key="p.id" class="ac-proc">
            <a @click="openFrame(`/itadmin/knowledge-base?open=${p.id}&only=1`, { title: p.title })"><b>{{ p.number }}</b> {{ p.title }}</a>
            <span v-if="p.subtitle" class="ac-muted"> — {{ p.subtitle }}</span>
          </div>
          <div v-if="!info.procedures.length" class="ac-muted">{{ L('No procedures for this application.', 'Sin procedimientos para esta aplicación.') }}</div>
        </template>
        <template #licenses>
          <table class="it-ptbl ac-tbl ac-lic">
            <tr><th>{{ L('Account', 'Cuenta') }}</th><th>{{ L('Serial / Key', 'Serie / clave') }}</th><th>{{ L('Product', 'Producto') }}</th><th>{{ L('Location', 'Ubicación') }}</th><th /></tr>
            <tr v-for="x in info.licenses" :key="x.id" :class="{ off: x.status === 'Inactive' }">
              <td><InlineCell :row="x" field="account" /></td>
              <td class="ac-mono"><InlineCell :row="x" field="serial_number" /></td>
              <td>{{ x.product || x.type || '—' }}</td><td>{{ x.location || '—' }}</td>
              <td><a :title="L('Edit', 'Editar')" @click="openFrame(`/itadmin/licenses?open=${x.id}`, { title: x.product || info.app.name, form: true, onSaved: reload })"><i class="fa fa-pen" /></a></td>
            </tr>
          </table>
          <button v-if="canAdd" class="itl-btn ac-add" @click="addLicense"><i class="fa fa-plus" /> {{ L('License', 'Licencia') }}</button>
        </template>
      </ItTabs>
      </div>
      <div v-if="info.app && canAdd" class="ac-foot"><button class="itl-btn" @click="edit"><i class="fa fa-pen" /> {{ L('Edit application', 'Editar aplicación') }}</button></div>
    </a-spin>
  </a-modal>
</template>

<script setup>
import '../itLook.css';
import { computed, h, reactive, ref } from 'vue';
import { message } from 'ant-design-vue';
import ItTabs from './ItTabs.vue';
import ItProviderPane from './ItProviderPane.vue';
import { openFrame } from './frameModal';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const props = defineProps({ rows: { type: Array, default: () => [] }, canAdd: { type: Boolean, default: false } });
const emit = defineEmits(['edit', 'add']);
const L = useTr();
const errorOf = e => e?.data?.message || e.message;
// HTD-IT 2026-12-17: each logo's size in its tile (40-300 %), its background from the class (white / black / transparent).
const logoStyle = a => (Number(a?.logo_scale) && Number(a.logo_scale) !== 100 ? { transform: `scale(${Number(a.logo_scale) / 100})` } : null);
const info = reactive({ open: false, loading: false, app: null, logins: null, procedures: [], licenses: [], categories: [] });
const prov = ref(null); // the provider's full quick view (HTD-IT v322), or null without one
const shown = ref({});
const category = ref(null);
const catSearch = ref('');
const shortUrl = u => String(u).replace(/^https?:\/\//i, '').replace(/\/$/, '');
const supportPhone = computed(() => info.app?.support_phone || info.app?.provider_support || '');
// the app is named after its provider: the provider's name is not repeated (HTD-IT v324 hideName)
const hideProvName = computed(() => !!prov.value && String(prov.value.provider.name).trim().toLowerCase() === String(info.app?.name || '').trim().toLowerCase());
const catOptions = computed(() => {
  const list = [...(info.categories || [])];
  if (info.app?.category && !list.includes(info.app.category)) list.push(info.app.category);
  const q = catSearch.value.trim();
  const opts = list.map(v => ({ value: v, label: v }));
  if (q && !list.some(v => v.toLowerCase() === q.toLowerCase())) opts.unshift({ value: q, label: `+ ${L('Add', 'Agregar')} "${q}"` });
  return opts;
});
const tabs = computed(() => [
  { key: 'general', label: L('General', 'General'), icon: 'fa-solid fa-circle-info', color: '#0078d4' },
  ...(prov.value?.locations || []).map(l => ({ key: l.key, label: l.name, icon: 'fa-solid fa-location-dot', color: '#0063b1', badge: l.services.length || null })),
  { key: 'logins', label: L('Logins', 'Accesos'), icon: 'fa-solid fa-key', color: '#ca5010', badge: info.logins ? info.logins.length + (prov.value?.logins?.length || 0) : null },
  { key: 'procedures', label: L('Procedures', 'Procedimientos'), icon: 'fa-solid fa-book', color: '#107c10', badge: info.procedures.length },
  { key: 'licenses', label: L('Licenses', 'Licencias'), icon: 'fa-solid fa-id-card', color: '#8764b8', badge: info.licenses.length, hidden: !info.licenses.length },
]);
async function load(id) {
  info.loading = true;
  try {
    Object.assign(info, await http.get(`itadmin/applications/${id}/info`));
    category.value = info.app?.category || null;
    prov.value = info.app?.provider_id ? await http.get(`itadmin/providers/${info.app.provider_id}/summary`).catch(() => null) : null;
  } catch (e) { message.error(errorOf(e)); } finally { info.loading = false; }
}
function openInfo(a) { shown.value = {}; info.app = null; prov.value = null; info.licenses = []; info.open = true; load(a.id); }
const reload = () => info.app && load(info.app.id);
async function reveal(g) {
  try {
    shown.value[g.id] = await http.post(`itadmin/vault/${g.id}/reveal`);
    setTimeout(() => { delete shown.value[g.id]; }, 30000);
  } catch (e) { message.error(errorOf(e)); }
}
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }
function edit() { const a = info.app; info.open = false; emit('edit', a); }
function editProvider(locationId) {
  openFrame(`/itadmin/providers?open=${prov.value.provider.id}${locationId ? `&location_id=${locationId}` : ''}`, { title: prov.value.provider.name, form: true, onSaved: reload });
}
async function saveCategory(v) {
  catSearch.value = '';
  try {
    await http.post(`itadmin/applications/${info.app.id}/category`, { value: v || '' });
    info.app.category = v || null;
    if (v && !info.categories.includes(v)) info.categories.push(v);
    message.success(L('Saved', 'Guardado'));
  } catch (e) { message.error(errorOf(e)); category.value = info.app.category; }
}
function addLicense() {
  const q = new URLSearchParams({ new: '1', application_id: String(info.app.id) });
  if (info.app.provider_id) q.set('provider_id', String(info.app.provider_id));
  openFrame(`/itadmin/licenses?${q}`, { title: L('New license', 'Licencia nueva'), form: true, onSaved: reload });
}
// Licenses tab: Account and Serial / Key edited in place (HTD-IT v326), saved through the catalog's inline endpoint.
const editing = ref(null);
const InlineCell = (p) => {
  const { row, field } = p;
  const key = row.id + ':' + field;
  if (!props.canAdd) return h('span', row[field] || '—');
  if (editing.value?.key === key) {
    return h('input', { class: 'ac-inline', value: editing.value.value, autofocus: true,
      onVnodeMounted: v => v.el.focus(),
      onInput: e => { editing.value.value = e.target.value; },
      onKeydown: e => { if (e.key === 'Enter') e.target.blur(); if (e.key === 'Escape') { editing.value = null; } },
      onBlur: async () => {
        const val = editing.value?.value ?? null; editing.value = null;
        if (val === (row[field] || '')) return;
        try { await http.post(`itadmin/c/licenses/${row.id}/inline`, { field, value: val }); row[field] = val || null; } catch (e) { message.error(errorOf(e)); }
      } });
  }
  return h('span', { class: 'ac-editable', title: L('Click to edit', 'Clic para editar'), onClick: () => { editing.value = { key, value: row[field] || '' }; } }, row[field] || '—');
};
InlineCell.props = ['row', 'field'];
</script>

<style scoped>
.ac-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; margin-top: 8px; }
.ac-card { display: flex; flex-direction: column; align-items: center; justify-content: flex-start; gap: 10px; min-height: 128px; padding: 16px 8px 12px;
  border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; cursor: pointer; text-align: center; }
.ac-card:hover { border-color: #0078d4; box-shadow: 0 2px 8px rgba(0, 120, 212, .15); }
.ac-card.off { opacity: .5; }
.ac-card b { font-size: 14px; font-weight: 600; color: #1e293b; line-height: 1.25; }
.ac-new { border-style: dashed; border-color: #b7dfc4; }
.ac-new .ac-logo { background: #e6f6ec; border-color: #b7dfc4; }
.ac-new .ac-logo i { color: #107c10; }
.ac-new b { color: #107c10; }
.ac-logo { width: 72px; height: 72px; display: flex; align-items: center; justify-content: center; padding: 6px; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; }
.ac-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.ac-logo { overflow: hidden; }
.ac-logo.is-black { background: #111; border-color: #111; }
.ac-logo.is-transparent { background: transparent; }
.ac-logo i { font-size: 30px; color: #8764b8; }
.ac-logo--big { width: 64px; height: 64px; }
.ac-empty { color: #64748b; padding: 20px; }
.ac-head { display: flex; align-items: center; gap: 12px; margin-bottom: 8px; }
.ac-title { min-width: 0; }
.ac-meta { margin-left: auto; display: grid; gap: 2px; font-size: 12px; text-align: right; }
.ac-meta > div { display: flex; gap: 6px; justify-content: flex-end; align-items: center; }
.ac-meta span { color: #64748b; }
.ac-cat { width: 170px; text-align: left; }
.ac-body { height: 560px; overflow-y: auto; }
.ac-foot { display: flex; justify-content: flex-end; padding-top: 10px; border-top: 1px solid #f1f5f9; margin-top: 8px; }
.ac-prov { margin-top: 14px; }
.ac-prov h4 { margin: 0 0 6px; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
.ac-lic th { text-align: left; font-weight: 600; color: #64748b; padding: 4px 6px; border-bottom: 1px solid #e2e8f0; }
.ac-editable { cursor: text; border-bottom: 1px dashed #cbd5e1; }
.ac-inline { width: 100%; padding: 2px 4px; border: 1px solid #0078d4; border-radius: 4px; font: inherit; }
.ac-head h2 { margin: 0; font-size: 20px; }
.ac-open { text-decoration: none; }
.ac-muted { color: #64748b; font-size: 12px; }
.ac-rows > div { display: grid; grid-template-columns: 150px 1fr; gap: 8px; padding: 5px 0; border-bottom: 1px solid #f1f5f9; }
.ac-rows span { color: #64748b; }
.ac-rows p { margin: 0; }
.ac-pre { white-space: pre-wrap; }
.ac-tbl { width: 100%; border-collapse: collapse; }
.ac-tbl td { padding: 5px 6px; border-bottom: 1px solid #f1f5f9; }
.ac-tbl tr.off { opacity: .5; }
.ac-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.ac-add { margin-top: 8px; }
.ac-proc { padding: 4px 0; }
</style>
