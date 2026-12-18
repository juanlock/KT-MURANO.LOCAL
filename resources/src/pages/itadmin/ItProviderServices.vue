<template>
  <!-- IT Admin -> Providers & Services (HTD-IT 2026-12-17): one tree that merges the Providers and Services lists -- each
       provider a parent row that expands into its services (internet lines + IT services). Forms open in the frame modal. -->
  <div class="ps">
    <div class="ps-bar">
      <h2 class="ps-title">{{ L('Providers & Services', 'Proveedores y servicios') }} <small v-if="data">({{ data.providers.length }} {{ L('providers', 'proveedores') }} · {{ data.services }} {{ L('services', 'servicios') }})</small></h2>
      <div class="ps-tools">
        <a-select v-model:value="loc" :options="locOptions" style="width: 220px" :dropdown-match-select-width="false" @change="load" />
        <a-input-search v-model:value="q" :placeholder="L('Search provider, service type…', 'Buscar proveedor, tipo de servicio…')" allow-clear style="width: 240px" @search="load" @change="onType" />
        <a-button @click="setAll(true)"><i class="fa-solid fa-angles-down"></i>&nbsp;{{ L('Expand all', 'Expandir todo') }}</a-button>
        <a-button @click="setAll(false)"><i class="fa-solid fa-angles-up"></i>&nbsp;{{ L('Collapse all', 'Contraer todo') }}</a-button>
        <a-button :type="inactive ? 'primary' : 'default'" @click="inactive = !inactive; load()"><i class="fa-solid fa-eye"></i>&nbsp;{{ inactive ? L('Hide inactive', 'Ocultar inactivos') : L('Show inactive', 'Ver inactivos') }}</a-button>
        <a-button v-if="canManage" type="primary" @click="frame('/itadmin/providers?new=1', L('New provider', 'Nuevo proveedor'))"><i class="fa-solid fa-plus"></i>&nbsp;{{ L('Add provider', 'Agregar proveedor') }}</a-button>
      </div>
    </div>
    <a-spin :spinning="loading">
      <table v-if="data" class="ps-tree">
        <thead>
          <tr>
            <th class="ps-name">{{ L('Provider / Service', 'Proveedor / Servicio') }}</th><th>{{ L('Type', 'Tipo') }}</th><th>{{ L('Location', 'Ubicación') }}</th>
            <th>{{ L('Phone', 'Teléfono') }}</th><th class="c">{{ L('Services', 'Servicios') }}</th><th class="c">MultiBranch</th><th class="c">{{ L('Status', 'Estado') }}</th><th class="c">{{ L('Edit', 'Editar') }}</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="p in data.providers" :key="p.id">
            <tr class="ps-parent" :class="{ 'is-off': !p.active, 'is-open': open[p.id] }">
              <td class="ps-name">
                <button type="button" class="ps-toggle" :disabled="!p.services.length" @click="open[p.id] = !open[p.id]"><i class="fa-solid fa-chevron-right"></i></button>
                <span class="ps-link" @click="frame(`/itadmin/providers?open=${p.id}`, p.name)">{{ p.name }}</span>
              </td>
              <td>{{ p.type || '—' }}</td>
              <td>{{ p.location === 'MultiOffice' ? L('MultiOffice', 'Multisede') : (p.location || '—') }}</td>
              <td><span v-if="p.phone" class="ps-copy" @click="copy(p.phone)">{{ p.phone }}</span><template v-else>—</template></td>
              <td class="c">{{ p.services.length || '—' }}</td>
              <td class="c">
                <a-switch size="small" :checked="p.multi" :disabled="!canManage" :title="L('On: shown in every location and listed in Applications', 'Encendido: aparece en todas las ubicaciones y en Aplicaciones')" @change="v => toggleMulti(p, v)" />
              </td>
              <td class="c"><span class="ps-dot" :class="p.active ? 'on' : 'off'" :title="p.active ? L('Active', 'Activo') : L('Inactive', 'Inactivo')"></span></td>
              <td class="c"><span class="ps-edit" @click="frame(`/itadmin/providers?open=${p.id}`, p.name)"><i class="fa-regular fa-pen-to-square"></i></span></td>
            </tr>
            <template v-if="open[p.id]">
              <tr v-for="s in p.services" :key="s.kind + s.id" class="ps-child" :class="{ 'is-off': !s.active }">
                <td class="ps-name"><span class="ps-link" @click="frame(svcUrl(s), s.name)"><i class="fa-solid" :class="s.kind === 'isp' ? 'fa-globe' : 'fa-headset'"></i> {{ s.name }}</span></td>
                <td><span class="ps-kind" :class="s.kind">{{ s.type }}</span></td>
                <td>{{ s.location || L('Every location', 'Todas las ubicaciones') }}</td>
                <td><span v-if="s.phone" class="ps-copy" @click="copy(s.phone)">{{ s.phone }}</span><template v-else>—</template></td>
                <td class="c">—</td><td class="c"></td>
                <td class="c"><span class="ps-dot" :class="s.active ? 'on' : 'off'"></span></td>
                <td class="c"><span class="ps-edit" @click="frame(svcUrl(s), s.name)"><i class="fa-regular fa-pen-to-square"></i></span></td>
              </tr>
            </template>
          </template>
          <tr v-if="!data.providers.length"><td colspan="8" class="ps-empty">{{ L('No providers for this view.', 'No hay proveedores para esta vista.') }}</td></tr>
        </tbody>
      </table>
    </a-spin>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, onMounted, reactive, ref } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { openFrame } from './components/frameModal';

const L = useTr();
useBarTitle(() => L('Providers & Services', 'Proveedores y servicios'));
const data = ref(null);
const loading = ref(false);
const loc = ref(0);
const q = ref('');
const inactive = ref(false);
const open = reactive({});
const locations = ref([]);
const can = ref({});
const canManage = computed(() => !!can.value.manage);
const locOptions = computed(() => [{ value: 0, label: L('All locations', 'Todas las ubicaciones') }, ...sortByLabel(locations.value.map(x => ({ value: x.id, label: x.name })))]);
const svcUrl = s => (s.kind === 'isp' ? `/itadmin/isp?open=${s.id}` : `/itadmin/services?open=${s.id}`);

async function load() {
  loading.value = true;
  try {
    data.value = await http.get('itadmin/provider-services', { location: loc.value || undefined, q: q.value || undefined, inactive: inactive.value ? 1 : undefined });
  } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
}
let deb;
const onType = () => { clearTimeout(deb); deb = setTimeout(load, 300); };
const setAll = on => (data.value?.providers || []).forEach(p => { if (p.services.length) open[p.id] = on; });
const frame = (url, title) => openFrame(url, { title, form: true, onSaved: load });
const copy = async v => { try { await navigator.clipboard.writeText(String(v)); message.success(L('Copied', 'Copiado')); } catch { /* no clipboard */ } };
async function toggleMulti(p, on) {
  try {
    const r = await http.post(`itadmin/providers/${p.id}/multibranch`, { on: on ? 1 : 0 });
    p.multi = on;
    message.success(on ? (r.application_id ? L('MultiBranch on — it is listed in Applications', 'MultiBranch encendido — figura en Aplicaciones') : L('MultiBranch on', 'MultiBranch encendido')) : L('MultiBranch off', 'MultiBranch apagado'));
  } catch (e) { message.error(e?.data?.message || e.message); }
}

onMounted(async () => {
  try {
    const o = await http.get('itadmin/options');
    locations.value = o.locations || [];
    can.value = o.can || {};
  } catch (e) { /* view only */ }
  load();
});
</script>

<style scoped>
.ps { padding: 4px 2px; }
.ps-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
.ps-title { margin: 0; font-size: 18px; font-weight: 700; }
.ps-title small { font-size: 13px; font-weight: 500; color: #6b7280; }
.ps-tools { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.ps-tree { width: 100%; border-collapse: collapse; font-size: 13px; background: #fff; }
.ps-tree th { text-align: left; font-size: 12px; color: #4b5563; background: #f3f4f6; padding: 7px 8px; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
.ps-tree td { padding: 5px 8px; border-bottom: 1px solid #f0f0f0; white-space: nowrap; }
.ps-tree .c { text-align: center; }
.ps-parent { background: #fff; }
.ps-parent td { font-weight: 600; }
.ps-child td { background: #f9fafb; font-weight: 400; }
.ps-child .ps-name { padding-left: 42px; }
.is-off td { color: #9ca3af; }
.ps-toggle { border: 0; background: none; width: 22px; cursor: pointer; color: #6b7280; transition: transform .15s; }
.ps-toggle:disabled { visibility: hidden; }
.is-open .ps-toggle { transform: rotate(90deg); }
.ps-link { color: #0063b1; cursor: pointer; }
.ps-link:hover { text-decoration: underline; }
.ps-link i { color: #8764b8; margin-right: 4px; }
.ps-copy { cursor: copy; }
.ps-edit { cursor: pointer; color: #0063b1; }
.ps-kind { font-size: 11px; border-radius: 4px; padding: 1px 6px; background: #e0f2fe; color: #075985; }
.ps-kind.isp { background: #dbeafe; color: #1e40af; }
.ps-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; }
.ps-dot.on { background: #16a34a; }
.ps-dot.off { background: #d1d5db; }
.ps-empty { text-align: center; color: #6b7280; padding: 18px; }
</style>
