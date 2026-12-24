<template>
  <!-- An ISP connection as HTD-IT's form (isp-connections/_form.blade.php, 2026-11-19 design): two tabs.
       1 · General Info = the provider company (who to call) + notes.
       2 · Services Provided = one card per service the provider gives at this location; this line's card opens its
       Service + Equipment Service in a modal (same record, one Save); the others open in the frame modal. -->
  <ItTabs id="isp" :tabs="mainTabs">
    <template #general>
      <section class="isf-sec" style="--c: #0063b1">
        <template v-if="provider">
          <h3><i class="fa fa-building" /> {{ provider.name }} <small>{{ L('the company — who to call', 'la empresa — a quién llamar') }}</small>
            <a v-if="provider.id" class="isf-edit" :title="L('Edit provider', 'Editar proveedor')" @click="openProvider"><i class="fa fa-pen" /></a></h3>
          <div class="isf-card">
            <div v-if="provider.service_type" class="isf-muted">{{ provider.service_type }}</div>
            <div v-if="provider.support_phone || provider.phone"><i class="fa fa-phone" /> {{ L('Support', 'Soporte') }}: <b>{{ provider.support_phone || provider.phone }}</b></div>
            <div v-if="provider.support_email || provider.email"><i class="fa fa-envelope" /> {{ provider.support_email || provider.email }}</div>
            <div v-if="provider.website"><i class="fa fa-globe" /> <a :href="url(provider.website)" target="_blank" rel="noopener">{{ provider.website }}</a></div>
            <div v-if="branch"><i class="fa fa-hashtag" /> {{ L('Account at this location', 'Cuenta en esta ubicación') }}: <b>{{ branch.account_number || '—' }}</b>
              <span v-if="branch.support_phone"> · {{ branch.support_phone }}</span></div>
            <div v-if="contacts.length" class="isf-contacts">
              <div v-for="c in contacts" :key="c.id"><i class="fa fa-user" /> <b>{{ c.name }}</b>{{ c.role ? ' · ' + c.role : '' }}
                <span class="isf-muted">{{ [c.phone && c.phone + (c.ext ? ' x' + c.ext : ''), c.mobile, c.email].filter(Boolean).join(' · ') }}</span></div>
            </div>
          </div>
        </template>
        <template v-else>
          <h3><i class="fa fa-building" /> {{ L('Provider', 'Proveedor') }}</h3>
          <p class="isf-none"><i class="fa fa-circle-info" /> {{ L('No provider yet.', 'Todavía sin proveedor.') }}</p>
          <button type="button" class="isf-fill" @click="openSvc('service')"><i class="fa fa-sliders" />
            {{ L('Fill in the service — provider, account, type, speed', 'Completar el servicio — proveedor, cuenta, tipo, velocidad') }}</button>
        </template>
      </section>
      <section class="isf-sec" style="--c: #475569">
        <h3><i class="fa fa-note-sticky" /> {{ L('Notes', 'Notas') }}</h3>
        <a-textarea v-model:value="form.d.notes" :rows="3" :disabled="!canManage" />
      </section>
    </template>

    <template #services>
      <div class="isf-bar">
        <span><i class="fa fa-boxes-stacked" /> {{ L('Services from', 'Servicios de') }} <b>{{ provider?.name || L('this provider', 'este proveedor') }}</b>{{ ' ' }}
          <template v-if="locationName"> {{ L('at', 'en') }} {{ locationName }}</template></span>
        <a-dropdown v-if="form.id && canManage" :trigger="['click']">
          <button type="button" class="isf-add"><i class="fa fa-plus" /> {{ L('Service', 'Servicio') }} <i class="fa fa-chevron-down" /></button>
          <template #overlay>
            <a-menu @click="({ key }) => addService(key)">
              <a-menu-item key="fiber"><i class="fa fa-globe" /> {{ L('Internet (fiber, cable…)', 'Internet (fibra, cable…)') }}</a-menu-item>
              <a-menu-item key="air"><i class="fa fa-tower-cell" /> Internet Air / 5G</a-menu-item>
              <a-menu-item key="voice"><i class="fa fa-phone-volume" /> {{ L('Voice / Phone lines', 'Voz / Líneas telefónicas') }}</a-menu-item>
              <a-menu-item key="tv"><i class="fa fa-tv" /> Cable TV</a-menu-item>
              <a-menu-item key="other"><i class="fa fa-headset" /> {{ L('Other service…', 'Otro servicio…') }}</a-menu-item>
            </a-menu>
          </template>
        </a-dropdown>
      </div>
      <div class="isf-cards">
        <div class="isf-svc is-this" style="--k: #0063b1" role="button" tabindex="0" @click="openSvc('service')">
          <span class="isf-svc-head"><i class="fa" :class="isAir(form.d.connection_type) ? 'fa-tower-cell' : 'fa-globe'" />
            {{ isAir(form.d.connection_type) ? 'Internet Air' : 'Internet' }} <span class="isf-pill">{{ form.d.role || 'Primary' }}</span></span>
          <span class="isf-svc-body">
            <span>{{ [form.d.connection_type, (form.d.bandwidth_down || form.d.bandwidth_up) ? `${form.d.bandwidth_down || '?'} / ${form.d.bandwidth_up || '?'} Mbps` : null].filter(Boolean).join(' · ')
              || L('Type / bandwidth not set', 'Tipo / velocidad sin definir') }}</span>
            <span v-if="form.d.public_ip"><i class="fa fa-globe" /> {{ L('Public IP', 'IP pública') }} {{ form.d.public_ip }}</span>
            <span v-if="form.d.handoff_mode"><i class="fa fa-plug" /> {{ handoffText }}</span>
          </span>
          <span class="isf-parts" @click.stop>
            <button type="button" style="--t: #0063b1" @click="openSvc('service')"><i class="fa fa-sliders" /> Service</button>
            <button type="button" style="--t: #5c2d91" @click="openSvc('equipment')"><i class="fa fa-plug" /> Equipment Service</button>
          </span>
        </div>
        <button v-for="o in otherIsps" :key="'i' + o.id" type="button" class="isf-svc" style="--k: #0063b1" @click="frame(`/itadmin/isp?open=${o.id}`, o.name)">
          <span class="isf-svc-head"><i class="fa" :class="isAir(o.connection_type) ? 'fa-tower-cell' : 'fa-globe'" /> {{ isAir(o.connection_type) ? 'Internet Air' : 'Internet' }}
            <span class="isf-pill">{{ o.role || 'Primary' }}</span></span>
          <span class="isf-svc-body"><span>{{ o.name }}</span><span>{{ [o.connection_type, o.account_number ? 'Acct ' + o.account_number : null].filter(Boolean).join(' · ') }}</span></span>
          <span class="isf-go">{{ L('Open', 'Abrir') }} <i class="fa fa-arrow-up-right-from-square" /></span>
        </button>
        <button v-for="s in services" :key="'s' + s.id" type="button" class="isf-svc" style="--k: #038387" @click="frame(`/itadmin/services?open=${s.id}`, s.name)">
          <span class="isf-svc-head"><i class="fa" :class="svcIcon(s.category)" /> {{ s.category || L('Service', 'Servicio') }}</span>
          <span class="isf-svc-body"><span>{{ s.name }}</span>
            <span v-if="s.account_number"><i class="fa fa-hashtag" /> Acct {{ s.account_number }}</span>
            <span v-if="s.contacts?.[0]"><i class="fa fa-user" /> {{ s.contacts[0].name }}{{ s.contacts[0].role ? ' · ' + s.contacts[0].role : '' }}</span></span>
          <span class="isf-go">{{ L('Open', 'Abrir') }} <i class="fa fa-arrow-up-right-from-square" /></span>
        </button>
      </div>
    </template>
  </ItTabs>

  <!-- This line's Internet service: Service · Equipment Service, each section a sub-tab (HTD-IT 2026-11-24). -->
  <a-modal v-model:open="svc.open" :width="880" :footer="null" :title="null" destroy-on-close>
    <div class="isf-mhead"><i class="fa" :class="isAir(form.d.connection_type) ? 'fa-tower-cell' : 'fa-globe'" />
      {{ isAir(form.d.connection_type) ? 'Internet Air' : 'Internet' }} — {{ form.d.name || L('new line', 'línea nueva') }}</div>
    <ItTabs id="ispsvc" v-model="svc.tab" :tabs="svcTabs">
      <template #service>
        <ItTabs id="ispsvc-s" sub :tabs="subTabs(SERVICE)">
          <template v-for="sec in SERVICE" :key="sec.key" #[sec.key]>
            <a-form layout="vertical" class="isf-form" :disabled="!canManage">
              <a-row :gutter="10"><a-col v-for="f in fieldsOf(sec)" :key="f.key" :xs="24" :md="f.span || 8">
                <ItField :f="f" :d="form.d" :has="form.has" :options-for="optionsFor" :can-manage="canManage" /></a-col></a-row>
            </a-form>
          </template>
        </ItTabs>
      </template>
      <template #equipment>
        <ItTabs id="ispsvc-e" sub :tabs="subTabs(EQUIPMENT)">
          <template v-for="sec in EQUIPMENT" :key="sec.key" #[sec.key]>
            <a-form layout="vertical" class="isf-form" :disabled="!canManage">
              <p v-if="sec.hint" class="isf-muted">{{ L(...sec.hint) }}</p>
              <a-row :gutter="10"><a-col v-for="f in fieldsOf(sec)" :key="f.key" :xs="24" :md="f.span || 8">
                <ItField :f="f" :d="form.d" :has="form.has" :options-for="optionsFor" :can-manage="canManage" /></a-col></a-row>
            </a-form>
          </template>
        </ItTabs>
      </template>
    </ItTabs>
    <div class="isf-mfoot">
      <a-button @click="svc.open = false">{{ L('Close', 'Cerrar') }}</a-button>
      <a-button v-if="canManage" type="primary" :loading="form.saving" @click="saveSvc">{{ L('Save', 'Guardar') }}</a-button>
    </div>
  </a-modal>
</template>

<script setup>
import '@fortawesome/fontawesome-free/css/all.min.css';
import { computed, reactive, ref, watch } from 'vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';
import ItTabs from './ItTabs.vue';
import ItField from './ItField.vue';
import { openFrame } from './frameModal';

const props = defineProps({
  cfg: { type: Object, required: true },
  form: { type: Object, required: true },
  opts: { type: Object, required: true },
  optionsFor: { type: Function, required: true },
  canManage: { type: Boolean, default: false },
});
const emit = defineEmits(['save']);
const L = useTr();

// HTD-IT's sections of the modal, by field key (labels come from itCatalogConfig.js).
const SERVICE = [
  { key: 'providers', label: ['Providers', 'Proveedores'], icon: 'fa fa-building', fields: ['provider_id'] },
  { key: 'account', label: ['Account', 'Cuenta'], icon: 'fa fa-id-card', fields: ['account_number', 'circuit_id', 'account_phone', 'account_email', 'portal_url'] },
  { key: 'service', label: ['Service', 'Servicio'], icon: 'fa fa-sliders', fields: ['name', 'location_id', 'role', 'connection_type', 'bandwidth_down', 'bandwidth_up', 'status'] },
  { key: 'contract', label: ['Contract', 'Contrato'], icon: 'fa fa-file-contract', fields: ['monthly_cost', 'install_date', 'contract_term', 'contract_end'] },
];
const EQUIPMENT = [
  { key: 'wan', label: ['WAN addressing', 'Direccionamiento WAN'], icon: 'fa fa-sitemap',
    fields: ['dynamic_ip', 'wan_ip', 'wan_cidr', 'wan_gateway', 'public_ip', 'static_block', 'static_block_cidr', 'dns1', 'dns2', 'ips'] },
  { key: 'equipment', label: ['Equipment', 'Equipos'], icon: 'fa fa-plug', fields: ['router_asset_id', 'firewall_asset_id', 'handoff_mode'],
    hint: ['Where the line plugs in — the provider\'s router / modem and your firewall.', 'Dónde se conecta la línea: el router / módem del proveedor y tu firewall.'] },
];
const allFields = computed(() => Object.fromEntries(props.cfg.sections.flatMap(s => s.fields).map(f => [f.key, f])));
const fieldsOf = sec => sec.fields.map(k => allFields.value[k]).filter(Boolean);
const subTabs = list => list.map(s => ({ key: s.key, label: L(...s.label), color: '#0063b1' }));

const mainTabs = computed(() => [
  { key: 'general', label: L('1. General Info', '1. Información general'), icon: 'fa fa-building', color: '#0078d4' },
  { key: 'services', label: L('2. Services Provided', '2. Servicios que presta'), icon: 'fa fa-boxes-stacked', color: '#038387' },
]);
const svcTabs = computed(() => [
  { key: 'service', label: 'Service', icon: 'fa fa-sliders', color: '#0063b1' },
  { key: 'equipment', label: 'Equipment Service', icon: 'fa fa-plug', color: '#5c2d91' },
]);
const svc = reactive({ open: false, tab: 'service' });
function openSvc(tab) { svc.tab = tab; svc.open = true; }
async function saveSvc() { emit('save'); }

const AIR = ['5G', '4G', 'LTE', 'Fixed wireless', 'Satellite', 'Air'];
const isAir = t => !!t && AIR.some(a => String(t).toLowerCase().includes(a.toLowerCase()));
const svcIcon = c => ({ 'Cable TV': 'fa-tv', 'VoIP / Phone lines': 'fa-phone-volume', 'Phone system': 'fa-phone-volume', 'E-mail': 'fa-envelope',
  'Backup / Storage': 'fa-hard-drive', 'Video conferencing': 'fa-video' }[c] || 'fa-headset');
const handoffText = computed(() => ({ direct: L('Straight to the firewall', 'Directo al firewall'), router: L('Through the ISP router', 'Por el router del ISP') }[props.form.d.handoff_mode] || props.form.d.handoff_mode));
const url = u => (/^https?:\/\//i.test(u) ? u : 'https://' + u);
const locationName = computed(() => (props.opts.locations || []).find(l => l.id === props.form.d.location_id)?.name || '');

// The provider (its card) and what else it gives at this location.
const provider = ref(null);
const otherIsps = ref([]);
const services = ref([]);
const contacts = computed(() => (provider.value?.contacts || []).filter(c => !c.location_id || c.location_id === props.form.d.location_id));
const branch = computed(() => (provider.value?.branches || []).find(b => b.location_id === props.form.d.location_id) || null);
async function loadProvider() {
  const pid = props.form.d.provider_id;
  const loc = props.form.d.location_id;
  provider.value = null; otherIsps.value = []; services.value = [];
  if (!pid) return;
  try { provider.value = (await http.get(`itadmin/c/providers/${pid}`)).row; } catch (e) { provider.value = (props.opts.providers || []).find(p => p.id === pid) || null; }
  if (!props.form.id) return;
  const p = { limit: 500, provider_id: pid, ...(loc ? { location_id: loc } : {}) };
  const [i, s] = await Promise.all([http.get('itadmin/c/isp', p).catch(() => ({})), http.get('itadmin/c/services', p).catch(() => ({}))]);
  otherIsps.value = (i.rows || []).filter(r => r.provider_id === pid && r.id !== props.form.id && r.status !== 'Inactive');
  services.value = (s.rows || []).filter(r => r.provider_id === pid && r.status !== 'Inactive' && (!loc || !r.location_id || r.location_id === loc));
}
watch(() => [props.form.id, props.form.d.provider_id, props.form.d.location_id], loadProvider, { immediate: true });

function frame(path, title) { openFrame(path, { title, form: true, onSaved: loadProvider }); }
function openProvider() { frame(`/itadmin/provider-summary?id=${provider.value.id}${props.form.d.location_id ? `&location_id=${props.form.d.location_id}` : ''}`, provider.value.name); } // quick view (HTD-IT v321)
function addService(key) {
  const base = { location_id: props.form.d.location_id, provider_id: props.form.d.provider_id };
  const pname = provider.value?.name || '';
  const q = o => '?new=1&' + new URLSearchParams(Object.entries({ ...base, ...o }).filter(([, v]) => v != null && v !== '')).toString();
  if (key === 'fiber') frame('/itadmin/isp' + q({ connection_type: 'Fiber' }), L('New internet line', 'Nueva línea de internet'));
  else if (key === 'air') frame('/itadmin/isp' + q({ connection_type: '5G' }), 'New Internet Air / 5G');
  else if (key === 'voice') frame('/itadmin/services' + q({ category: 'VoIP / Phone lines', name: `Voice — ${pname}` }), L('New Voice / Phone lines', 'Nueva voz / líneas'));
  else if (key === 'tv') frame('/itadmin/services' + q({ category: 'Cable TV', name: `Cable TV — ${pname}` }), 'New Cable TV');
  else frame('/itadmin/services' + q({}), L('New service', 'Nuevo servicio'));
}
</script>

<style scoped>
.isf-sec { border-left: 3px solid var(--c); padding: 4px 0 8px 10px; margin-bottom: 10px; }
.isf-sec h3 { font-size: 14px; font-weight: 700; color: var(--c); margin: 0 0 6px; display: flex; align-items: center; gap: 6px; }
.isf-sec h3 small { font-weight: 400; color: #64748b; }
.isf-edit { margin-left: auto; color: #0078d4; }
.isf-card { display: grid; gap: 3px; font-size: 13px; }
.isf-card i { color: #64748b; width: 14px; }
.isf-contacts { margin-top: 4px; display: grid; gap: 2px; }
.isf-muted { color: #64748b; font-size: 12px; }
.isf-none { color: #64748b; margin: 0 0 4px; }
.isf-fill { padding: 7px 14px; border: 0; border-radius: 8px; background: #0063b1; color: #fff; font-weight: 700; cursor: pointer; }
.isf-fill:hover { background: #005a9e; }
.isf-bar { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; font-size: 13px; }
.isf-add { border: 1px solid #038387; color: #038387; background: #fff; border-radius: 6px; padding: 3px 10px; cursor: pointer; font-size: 12.5px; }
.isf-add:hover { background: #e6f5f5; }
.isf-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 10px; }
.isf-svc { display: flex; flex-direction: column; gap: 6px; text-align: left; border: 1px solid color-mix(in srgb, var(--k) 35%, #e5e7eb);
  border-top: 3px solid var(--k); border-radius: 8px; background: #fff; padding: 8px 10px; cursor: pointer; font-size: 12.5px; }
.isf-svc:hover { box-shadow: 0 2px 8px rgba(0, 0, 0, .08); }
.isf-svc.is-this { background: color-mix(in srgb, var(--k) 5%, #fff); }
.isf-svc-head { font-weight: 700; color: var(--k); display: flex; align-items: center; gap: 6px; }
.isf-svc-body { display: grid; gap: 2px; color: #334155; }
.isf-pill { margin-left: auto; font-size: 11px; font-weight: 600; padding: 0 7px; border-radius: 999px; background: color-mix(in srgb, var(--k) 14%, transparent); }
.isf-parts { display: flex; gap: 5px; }
.isf-parts button { border: 1px solid color-mix(in srgb, var(--t) 45%, transparent); color: var(--t); background: #fff; border-radius: 6px; padding: 2px 8px; font-size: 12px; cursor: pointer; }
.isf-parts button:hover { background: var(--t); color: #fff; }
.isf-go { color: #64748b; font-size: 12px; }
.isf-mhead { font-size: 16px; font-weight: 700; color: #0063b1; margin-bottom: 8px; display: flex; gap: 8px; align-items: center; }
.isf-mfoot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; }
.isf-form :deep(.ant-form-item) { margin-bottom: 8px; }
</style>
