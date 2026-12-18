<template>
  <!-- HTD-IT Applications, Cards view (2026-12-13): logo tiles of the same filtered rows as the list; a click opens the info modal
       General · Logins · Procedures · Application page (the edit form). -->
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

  <a-modal v-model:open="info.open" :width="860" :footer="null" destroy-on-close :title="null">
    <a-spin :spinning="info.loading">
      <div v-if="info.app" class="ac-head">
        <span class="ac-logo ac-logo--big" :class="`is-${info.app.logo_bg || 'white'}`"><img v-if="info.app.logo_url" :src="info.app.logo_url" alt="" :style="logoStyle(info.app)" /><i v-else class="fa-solid fa-cube" /></span>
        <div><h2>{{ info.app.name }}</h2><div class="ac-muted">{{ [info.app.category, info.app.used_by].filter(Boolean).join(' · ') }}</div></div>
        <a v-if="info.app.url" class="itl-btn itl-btn--primary ac-open" :href="info.app.url" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" /> {{ L('Open', 'Abrir') }}</a>
      </div>
      <ItTabs v-if="info.app" id="app" :tabs="tabs">
        <template #general>
          <div class="ac-rows">
            <div v-if="info.app.description"><span>{{ L('What it is for', 'Para qué sirve') }}</span><p>{{ info.app.description }}</p></div>
            <div v-if="info.app.url"><span>URL</span><a :href="info.app.url" target="_blank" rel="noopener">{{ info.app.url }}</a></div>
            <div v-if="info.app.provider"><span>{{ L('Provider', 'Proveedor') }}</span><b>{{ info.app.provider }}</b></div>
            <div v-if="info.app.support_phone || info.app.provider_support"><span>{{ L('Support phone', 'Teléfono de soporte') }}</span><b>{{ info.app.support_phone || info.app.provider_support }}</b></div>
            <div v-if="info.app.support_email"><span>{{ L('Support e-mail', 'Correo de soporte') }}</span><a :href="`mailto:${info.app.support_email}`">{{ info.app.support_email }}</a></div>
            <div v-if="info.app.support_url"><span>{{ L('Support site', 'Sitio de soporte') }}</span><a :href="info.app.support_url" target="_blank" rel="noopener">{{ info.app.support_url }}</a></div>
            <div v-for="(c, i) in info.app.contacts || []" :key="'c' + i"><span>{{ c.kind || L('Contact', 'Contacto') }}</span>
              <b>{{ [c.name, c.phone, c.ivr, c.email].filter(Boolean).join(' · ') }}</b></div>
            <div v-for="(k, i) in info.app.links || []" :key="'l' + i"><span>{{ k.label || L('Link', 'Enlace') }}</span><a :href="k.url" target="_blank" rel="noopener">{{ k.url }}</a></div>
            <div v-if="info.app.notes"><span>{{ L('Notes', 'Notas') }}</span><p class="ac-pre">{{ info.app.notes }}</p></div>
          </div>
        </template>
        <template #logins>
          <div v-if="info.logins === null" class="ac-muted">{{ L('Only whoever opens the passwords vault sees the logins.', 'Solo quien abre la bóveda de contraseñas ve los accesos.') }}</div>
          <table v-else class="it-ptbl ac-tbl">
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
          <button v-if="info.logins !== null" class="itl-btn ac-add" @click="openFrame(`/itadmin/passwords?ctx=1&application_id=${info.app.id}&name=${encodeURIComponent(info.app.name)}&category=Application`, { title: info.app.name, form: true, onSaved: reload })">
            <i class="fa fa-plus" /> {{ L('Login', 'Acceso') }}</button>
        </template>
        <template #procedures>
          <div v-for="p in info.procedures" :key="p.id" class="ac-proc">
            <a @click="openFrame(`/itadmin/knowledge-base?open=${p.id}&only=1`, { title: p.title })"><b>{{ p.number }}</b> {{ p.title }}</a>
            <span v-if="p.subtitle" class="ac-muted"> — {{ p.subtitle }}</span>
          </div>
          <div v-if="!info.procedures.length" class="ac-muted">{{ L('No procedures for this application.', 'Sin procedimientos para esta aplicación.') }}</div>
        </template>
        <template #page>
          <p class="ac-muted">{{ L('Everything of the application in its form: data, support, contacts, links and logo.', 'Todo de la aplicación en su formulario: datos, soporte, contactos, enlaces y logo.') }}</p>
          <button class="itl-btn itl-btn--primary" @click="edit"><i class="fa fa-pen" /> {{ L('Open the application page', 'Abrir la página de la aplicación') }}</button>
        </template>
      </ItTabs>
    </a-spin>
  </a-modal>
</template>

<script setup>
import '../itLook.css';
import { computed, reactive, ref } from 'vue';
import { message } from 'ant-design-vue';
import ItTabs from './ItTabs.vue';
import { openFrame } from './frameModal';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const props = defineProps({ rows: { type: Array, default: () => [] }, canAdd: { type: Boolean, default: false } });
const emit = defineEmits(['edit', 'add']);
const L = useTr();
const errorOf = e => e?.data?.message || e.message;
// HTD-IT 2026-12-17: each logo's size in its tile (40-300 %), its background from the class (white / black / transparent).
const logoStyle = a => (Number(a?.logo_scale) && Number(a.logo_scale) !== 100 ? { transform: `scale(${Number(a.logo_scale) / 100})` } : null);
const info = reactive({ open: false, loading: false, app: null, logins: null, procedures: [] });
const shown = ref({});
const tabs = computed(() => [
  { key: 'general', label: L('General', 'General'), icon: 'fa-solid fa-circle-info', color: '#0078d4' },
  { key: 'logins', label: L('Logins', 'Accesos'), icon: 'fa-solid fa-key', color: '#ca5010', badge: info.logins?.length },
  { key: 'procedures', label: L('Procedures', 'Procedimientos'), icon: 'fa-solid fa-book', color: '#107c10', badge: info.procedures.length },
  { key: 'page', label: L('Application page', 'Página de la aplicación'), icon: 'fa-solid fa-pen-to-square', color: '#8764b8' },
]);
async function load(id) {
  info.loading = true;
  try { Object.assign(info, await http.get(`itadmin/applications/${id}/info`)); } catch (e) { message.error(errorOf(e)); } finally { info.loading = false; }
}
function openInfo(a) { shown.value = {}; info.app = null; info.open = true; load(a.id); }
const reload = () => info.app && load(info.app.id);
async function reveal(g) {
  try {
    shown.value[g.id] = await http.post(`itadmin/vault/${g.id}/reveal`);
    setTimeout(() => { delete shown.value[g.id]; }, 30000);
  } catch (e) { message.error(errorOf(e)); }
}
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }
function edit() { const a = info.app; info.open = false; emit('edit', a); }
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
.ac-head h2 { margin: 0; font-size: 20px; }
.ac-open { margin-left: auto; text-decoration: none; }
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
