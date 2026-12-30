<template>
  <div class="page ho">
    <!-- IT Admin -> Home office form as HTD-IT (home-offices/create.blade.php, 2026-12-13): ONE form for someone working from home,
         in HTD's tabs Employee · Address · Internet (ISP) · Router & Wi-Fi · Devices · Map · Services · VPN · Pictures & documents · Notes.
         Save creates / links it all (ItHomeOfficeController::save). -->
    <a-spin :spinning="loading">
      <div class="ho-head">
        <h2>{{ title }}</h2>
        <div class="ho-btns">
          <a-button v-if="!embedded" @click="goBack(router, '/itadmin/home-networks')">{{ L('Cancel', 'Cancelar') }}</a-button>
          <a-button type="primary" :loading="saving" :disabled="!opts.can?.manage" @click="save">{{ L('Save', 'Guardar') }}</a-button>
        </div>
      </div>
      <a-form v-if="ready" layout="vertical" class="ho-form" :disabled="!opts.can?.manage">
        <ItTabs id="ho" :tabs="tabs">
          <!-- 1 Employee -->
          <template #employee>
            <section class="it-sec" style="--c: #0078d4">
              <h3><i class="fa-solid fa-user" /> {{ L('Employee', 'Empleado') }}</h3>
              <a-row :gutter="12">
                <a-col v-if="!id" :xs="24" :md="8"><a-form-item :label="L('Location', 'Ubicación')" required>
                  <a-select v-model:value="f.location_id" show-search option-filter-prop="label" :options="locationOptions" :dropdown-style="{ minWidth: '260px' }" />
                </a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Employee', 'Empleado')" required>
                  <a-select v-model:value="f.employee_id" show-search option-filter-prop="label" :options="employeeOptions" :dropdown-style="{ minWidth: '260px' }" @change="pickEmployee" />
                  <a v-if="canAddEmployee" class="ho-plus" @click="quickEmployee"><i class="fa-solid fa-plus" /> {{ L('New employee', 'Nuevo empleado') }}</a>
                </a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Home network name', 'Nombre de la red de casa')" required><a-input v-model:value="f.name" /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Main phone (home office)', 'Teléfono principal (casa)')"><PhoneInput v-model:value="f.home_phone" />
                  <div v-if="locationPhone" class="it-muted">{{ L('Location\'s main number', 'Principal de la ubicación') }}: {{ locationPhone }}</div></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Mobile (employee)', 'Celular (empleado)')"><PhoneInput v-model:value="f.emp_phone" /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Home address (employee)', 'Dirección de su casa (empleado)')"><a-input :value="emp?.address || '—'" disabled /></a-form-item></a-col>
              </a-row>
            </section>
          </template>
          <!-- 2 Address -->
          <template #address>
            <section class="it-sec" style="--c: #107c10">
              <h3><i class="fa-solid fa-map-location-dot" /> {{ L('Address', 'Dirección') }}</h3>
              <a-row :gutter="12">
                <a-col :span="24"><a-form-item :label="L('Home office address', 'Dirección del trabajo en casa')"><a-textarea v-model:value="f.home_address" :rows="2" /></a-form-item></a-col>
                <a-col v-if="emp && !emp.address" :span="24"><a-checkbox v-model:checked="f.emp_copy_address">{{ L('Save it as the employee\'s home address too', 'Guardarla también como dirección del empleado') }}</a-checkbox></a-col>
                <a-col :span="24"><a-form-item :label="L('Billing address (empty = the same)', 'Dirección de facturación (vacío = la misma)')"><a-textarea v-model:value="f.home_billing_address" :rows="2" /></a-form-item></a-col>
              </a-row>
            </section>
          </template>
          <!-- 3 Internet (ISP) -->
          <template #internet>
            <section class="it-sec" style="--c: #ca5010">
              <h3><i class="fa-solid fa-globe" /> {{ L('Internet (ISP)', 'Internet (ISP)') }}</h3>
              <a-row :gutter="12">
                <a-col :xs="24" :md="8"><a-form-item :label="L('Internet provider (ISP)', 'Proveedor de internet (ISP)')">
                  <a-select v-model:value="f.isp.provider_id" allow-clear show-search option-filter-prop="label" :options="providerOptions" :dropdown-style="{ minWidth: '260px' }" />
                </a-form-item></a-col>
                <a-col :xs="12" :md="8"><a-form-item :label="L('Connection type', 'Tipo de conexión')">
                  <a-select v-model:value="f.isp.connection_type" allow-clear :options="(opts.lists?.connection_types || []).map(v => ({ value: v, label: v }))" />
                </a-form-item></a-col>
                <a-col :xs="12" :md="8"><a-form-item :label="L('Status', 'Estado')"><a-select v-model:value="f.isp.status" :options="statusOptions" /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Account #', 'N.º de cuenta')"><a-input v-model:value="f.isp.account_number" /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Account phone', 'Teléfono de la cuenta')"><a-input v-model:value="f.isp.account_phone" /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Account e-mail', 'Correo de la cuenta')"><a-input v-model:value="f.isp.account_email" /></a-form-item></a-col>
                <a-col :xs="12" :md="6"><a-form-item :label="L('Download (Mbps)', 'Bajada (Mbps)')"><a-input-number v-model:value="f.isp.bandwidth_down" :min="0" style="width: 100%" /></a-form-item></a-col>
                <a-col :xs="12" :md="6"><a-form-item :label="L('Upload (Mbps)', 'Subida (Mbps)')"><a-input-number v-model:value="f.isp.bandwidth_up" :min="0" style="width: 100%" /></a-form-item></a-col>
                <a-col :xs="24" :md="12"><a-form-item :label="L('Public IP', 'IP pública')">
                  <a-radio-group v-model:value="f.isp.dynamic_ip"><a-radio :value="true">{{ L('Dynamic', 'Dinámica') }}</a-radio><a-radio :value="false">{{ L('Static', 'Fija') }}</a-radio></a-radio-group>
                </a-form-item></a-col>
                <template v-if="f.isp.dynamic_ip === false">
                  <a-col :xs="24" :md="8"><a-form-item :label="L('Public IPs (one IP or a range 75.150.235.97-101)', 'IPs públicas (una IP o un rango 75.150.235.97-101)')"><a-input v-model:value="f.isp.public_ip" class="it-mono" /></a-form-item></a-col>
                  <a-col :xs="8" :md="4"><a-form-item :label="L('Mask (/)', 'Máscara (/)')"><a-input-number v-model:value="f.isp.wan_cidr" :min="16" :max="32" style="width: 100%" /></a-form-item></a-col>
                  <a-col :xs="16" :md="4"><a-form-item :label="L('Gateway', 'Puerta de enlace')"><a-input v-model:value="f.isp.wan_gateway" class="it-mono" /></a-form-item></a-col>
                  <a-col :xs="12" :md="4"><a-form-item label="DNS 1"><a-input v-model:value="f.isp.dns1" class="it-mono" /></a-form-item></a-col>
                  <a-col :xs="12" :md="4"><a-form-item label="DNS 2"><a-input v-model:value="f.isp.dns2" class="it-mono" /></a-form-item></a-col>
                </template>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Account portal', 'Portal de la cuenta')"><a-input v-model:value="f.isp.portal_url" /></a-form-item></a-col>
                <template v-if="opts.can?.passwords">
                  <a-col :xs="24" :md="8"><a-form-item :label="L('Portal user', 'Usuario del portal')"><a-input v-model:value="f.isp.login_user" /></a-form-item></a-col>
                  <a-col :xs="24" :md="8"><a-form-item :label="L('Portal password (vault; blank = keep)', 'Clave del portal (baúl; vacío = no cambia)')"><a-input v-model:value="f.isp.login_password" /></a-form-item></a-col>
                  <a-col :span="24"><a-form-item :label="L('Secret question / answer (vault)', 'Pregunta / respuesta secreta (baúl)')"><a-input v-model:value="f.isp.login_secret" /></a-form-item></a-col>
                </template>
                <a-col :xs="12" :md="6"><a-form-item :label="L('Monthly cost', 'Costo mensual')"><a-input-number v-model:value="f.isp.monthly_cost" :min="0" :precision="2" style="width: 100%" /></a-form-item></a-col>
                <a-col :xs="12" :md="6"><a-form-item :label="L('Contract end', 'Fin de contrato')"><a-date-picker v-model:value="f.isp.contract_end" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item></a-col>
                <a-col :xs="24" :md="12"><a-form-item :label="L('Notes of the line', 'Notas de la línea')"><a-textarea v-model:value="f.isp.notes" :rows="1" /></a-form-item></a-col>
              </a-row>
            </section>
          </template>
          <!-- 4 Router & Wi-Fi -->
          <template #router>
            <section class="it-sec" style="--c: #8764b8">
              <h3><i class="fa-solid fa-tower-broadcast" /> {{ L('Router & Wi-Fi', 'Router y Wi-Fi') }}</h3>
              <a-row :gutter="12">
                <a-col :xs="24" :md="8"><a-form-item :label="L('Internet provider (from the Internet tab)', 'Proveedor de internet (de la pestaña Internet)')"><a-input :value="providerName || '—'" disabled /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Router model', 'Modelo del router')"><a-input v-model:value="f.router_model" /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="L('Firewall at home (optional, behind the router)', 'Firewall en casa (opcional, detrás del router)')">
                  <span v-if="data.firewalls.length" class="it-mono">{{ data.firewalls.map(x => x.asset_tag).join(', ') }}</span>
                  <template v-else><a-checkbox v-model:checked="f.new_firewall">{{ L('Add one', 'Agregar uno') }}</a-checkbox>
                    <a-input v-if="f.new_firewall" v-model:value="f.firewall_model" :placeholder="L('Model', 'Modelo')" style="margin-top: 4px" /></template>
                </a-form-item></a-col>
                <a-col :xs="12" :md="8"><a-form-item :label="L('Home network', 'Red de casa')" required><a-input v-model:value="f.network_address" class="it-mono" /></a-form-item></a-col>
                <a-col :xs="6" :md="4"><a-form-item :label="L('Mask (/)', 'Máscara (/)')" required><a-input-number v-model:value="f.cidr" :min="16" :max="30" style="width: 100%" /></a-form-item></a-col>
                <a-col :xs="6" :md="4"><a-form-item :label="L('Router IP', 'IP del router')" required><a-input v-model:value="f.gateway" class="it-mono" /></a-form-item></a-col>
              </a-row>
              <a-row v-for="b in BANDS" :key="b[0]" :gutter="12">
                <a-col :xs="24" :md="8"><a-form-item :label="`Wi-Fi ${b[1]} — ${L('network name (SSID)', 'nombre de red (SSID)')}`"><a-input v-model:value="f.wifi[b[0]].ssid" /></a-form-item></a-col>
                <a-col :xs="24" :md="8"><a-form-item :label="`Wi-Fi ${b[1]} — ${L('password (blank = keep)', 'clave (vacío = no cambia)')}`"><a-input v-model:value="f.wifi[b[0]].password" /></a-form-item></a-col>
              </a-row>
            </section>
          </template>
          <!-- 5 Devices -->
          <template #devices>
            <section class="it-sec" style="--c: #038387">
              <h3><i class="fa-solid fa-laptop-house" /> {{ L('Devices', 'Equipos') }} <small>{{ L('ticked ones join this network; the name opens the device', 'los marcados entran a esta red; el nombre abre el equipo') }}</small>
                <a-button v-if="id" size="small" class="ho-newdev" @click="newDevice"><i class="fa-solid fa-plus" />&nbsp;{{ L('New PC / device', 'Nueva PC / equipo') }}</a-button></h3>
              <div v-if="!data.devices.length" class="it-muted">{{ L('The person has no devices yet.', 'La persona todavía no tiene equipos.') }}</div>
              <a-checkbox-group v-model:value="f.devices" class="ho-devs">
                <div v-for="dv in data.devices" :key="dv.id" class="ho-dev"><a-checkbox :value="dv.id" />
                  <a @click="openDevice(dv.id, dv.asset_tag)"><b>{{ dv.asset_tag }}</b></a><span>· {{ dv.type }}</span><span v-if="dv.model">· {{ dv.model }}</span><span v-if="dv.ip_address" class="it-mono">· {{ dv.ip_address }}</span>
                </div>
              </a-checkbox-group>
              <div class="ho-new">
                <a-checkbox v-model:checked="f.new_printer">{{ L('Add a home printer', 'Agregar una impresora de casa') }}</a-checkbox>
                <a-checkbox v-model:checked="f.new_phone">{{ L('Add a home phone', 'Agregar un teléfono de casa') }}</a-checkbox>
              </div>
            </section>
          </template>
          <!-- Logins (HTD-IT v358): the vault entries of this home, by what they open; a password only on demand, logged -->
          <template #logins>
            <section class="it-sec" style="--c: #a4262c">
              <h3><i class="fa-solid fa-key" /> {{ L('Logins', 'Accesos') }}
                <a-button v-if="emp" size="small" class="ho-newdev" @click="addLogin"><i class="fa-solid fa-plus" />&nbsp;{{ L('Add login', 'Agregar acceso') }}</a-button></h3>
              <div v-if="!(data.logins || []).length" class="it-muted">{{ L('No logins of this home yet.', 'Todavía no hay accesos de esta casa.') }}</div>
              <template v-for="g in loginGroups" :key="g.key">
                <h4 class="ho-lg">{{ g.label }}</h4>
                <div v-for="c in g.rows" :key="c.id" class="ho-login" :class="{ off: c.status === 'Inactive' }">
                  <a @click="openFrame(`/itadmin/passwords?open=${c.id}`, { title: c.name, form: true, onSaved: refreshLinked })">{{ c.name }}</a>
                  <span class="it-muted">{{ [c.asset_tag && `${c.asset_tag} · ${c.asset_type}`, c.category].filter(Boolean).join(' · ') }}</span>
                  <span class="it-mono ho-copy" :title="L('Copy', 'Copiar')" @click="copy(c.username)">{{ c.username || c.phone || '—' }}</span>
                  <span class="ho-sec"><template v-if="shown[c.id]"><b class="it-mono ho-copy" @click="copy(shown[c.id])">{{ shown[c.id] }}</b></template>
                    <a v-else-if="Number(c.has_secret)" :title="L('Reveal (logged, 30 seconds)', 'Revelar (queda registrado, 30 segundos)')" @click="reveal(c)"><i class="fa-regular fa-eye" /> {{ L('Show', 'Ver') }}</a>
                    <span v-else class="it-muted">{{ L('no password', 'sin clave') }}</span></span>
                </div>
              </template>
            </section>
          </template>
          <!-- 6 Map: devices -> home router -> internet, as HTD-IT's Home offices chain -->
          <template #map>
            <section class="it-sec" style="--c: #5c2d91">
              <h3><i class="fa-solid fa-diagram-project" /> {{ L('Map', 'Mapa') }}</h3>
              <div class="ho-map">
                <div class="ho-node ho-node--net"><i class="fa-solid fa-globe" /><b>{{ providerName || 'Internet' }}</b><small v-if="f.isp.public_ip" class="it-mono">{{ f.isp.public_ip }}</small></div>
                <div class="ho-line" />
                <div class="ho-node"><i class="fa-solid fa-tower-broadcast" /><b>{{ data.router?.asset_tag || L('Home router', 'Router de casa') }}</b><small class="it-mono">{{ f.gateway }}</small></div>
                <div class="ho-line" />
                <div class="ho-kids">
                  <div v-for="x in mapKids" :key="x.id" class="ho-node ho-node--kid"><i :class="x.icon" /><b>{{ x.asset_tag }}</b><small>{{ x.type }}</small></div>
                  <div v-if="!mapKids.length" class="it-muted">{{ L('No devices on it', 'Sin equipos') }}</div>
                </div>
              </div>
            </section>
          </template>
          <!-- 7 Services: the internet line and the VPN of this home -->
          <template #services>
            <section class="it-sec" style="--c: #0078d4">
              <h3><i class="fa-solid fa-headset" /> {{ L('Services', 'Servicios') }}</h3>
              <div v-if="data.isp" class="ho-svc"><i class="fa-solid fa-globe" /> <b>{{ data.isp.name }}</b> · {{ data.isp.connection_type || '—' }}
                <span v-if="data.isp.bandwidth_down"> · {{ data.isp.bandwidth_down }} / {{ data.isp.bandwidth_up || '—' }} Mbps</span>
                <span v-if="supportPhone"> · {{ L('Support', 'Soporte') }} {{ supportPhone }}</span>
                <a v-if="data.isp.id" class="it-act" @click="openFrame(`/itadmin/isp?open=${data.isp.id}`, { title: data.isp.name, form: true })"><i class="fa fa-up-right-from-square" /></a></div>
              <div v-if="data.vpn" class="ho-svc"><i class="fa-solid fa-shield-halved" /> VPN <b>{{ data.vpn.username }}</b> @ {{ fwTag(data.vpn.firewall_id) }} · {{ data.vpn.status }}</div>
              <div v-if="!data.isp && !data.vpn" class="it-muted">{{ L('No services yet: fill the Internet tab and save.', 'Sin servicios: llena la pestaña Internet y guarda.') }}</div>
            </section>
          </template>
          <!-- 8 VPN: only with a firewall at home -->
          <template #vpn>
            <section class="it-sec" style="--c: #c239b3">
              <h3><i class="fa-solid fa-shield-halved" /> VPN</h3>
              <a-row :gutter="12">
                <a-col :xs="24" :md="6"><a-form-item :label="L('VPN access', 'Acceso VPN')">
                  <a-radio-group v-model:value="f.vpn"><a-radio value="yes">{{ L('Yes', 'Sí') }}</a-radio><a-radio value="no">{{ L('No', 'No') }}</a-radio></a-radio-group>
                </a-form-item></a-col>
                <template v-if="f.vpn === 'yes'">
                  <a-col :xs="24" :md="6"><a-form-item label="Firewall" required><a-select v-model:value="f.firewall_id" :options="data.firewalls.map(x => ({ value: x.id, label: x.asset_tag }))" /></a-form-item></a-col>
                  <a-col :xs="24" :md="6"><a-form-item :label="L('VPN user', 'Usuario VPN')" required><a-input v-model:value="f.vpn_username" /></a-form-item></a-col>
                  <a-col v-if="opts.can?.passwords" :xs="24" :md="6"><a-form-item :label="L('VPN password (vault; blank = keep)', 'Clave VPN (baúl; vacío = no cambia)')"><a-input-password v-model:value="f.vpn_password" /></a-form-item></a-col>
                </template>
              </a-row>
            </section>
          </template>
          <!-- 9 Pictures & documents -->
          <template #pictures>
            <section class="it-sec" style="--c: #475569">
              <h3><i class="fa-solid fa-images" /> {{ L('Pictures & documents', 'Fotos y documentos') }}</h3>
              <ItAssetPhotos :network-id="id" :location-id="f.location_id" :can-manage="!!opts.can?.manage" />
            </section>
          </template>
          <!-- 10 Notes -->
          <template #notes>
            <section class="it-sec" style="--c: #475569">
              <h3><i class="fa-regular fa-note-sticky" /> {{ L('Notes', 'Notas') }}</h3>
              <a-textarea v-model:value="f.notes" :rows="4" />
              <div v-if="data.network?.source_note" class="ho-src"><b>{{ L('Source', 'Origen') }}:</b> {{ data.network.source_note }}</div>
            </section>
          </template>
        </ItTabs>
      </a-form>
    </a-spin>
    <ItQuickEmployee v-model:open="quickOpen" :location-id="f.location_id" @created="onEmployee" />
  </div>
</template>

<script setup>
import '@fortawesome/fontawesome-free/css/all.min.css';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import ItTabs from './components/ItTabs.vue';
import ItQuickEmployee from './components/ItQuickEmployee.vue';
import ItAssetPhotos from './components/ItAssetPhotos.vue';
import { inFrame, markFrameSaved, openFrame } from './components/frameModal';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { goBack } from '../../lib/goBack';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { useAuthStore } from '../../stores/auth';

const L = useTr();
const route = useRoute();
const router = useRouter();
const embedded = inFrame();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const BANDS = [['24', '2.4 GHz'], ['5', '5 GHz'], ['6', '6 GHz']];
const ICONS = { Computer: 'fa-solid fa-computer', Laptop: 'fa-solid fa-laptop', Printer: 'fa-solid fa-print', Phone: 'fa-solid fa-phone', Firewall: 'fa-solid fa-shield-halved' };

const id = ref(route.params.id === 'new' ? null : Number(route.params.id));
const loading = ref(false);
const saving = ref(false);
const ready = ref(false);
const opts = ref({});
const data = ref({ devices: [], firewalls: [] });
const emp = computed(() => data.value.employee);
const blankIsp = () => ({ provider_id: null, connection_type: null, status: 'Active', account_number: '', account_phone: '', account_email: '', bandwidth_down: null, bandwidth_up: null,
  dynamic_ip: true, public_ip: '', wan_cidr: null, wan_gateway: '', dns1: '', dns2: '', portal_url: '', login_user: '', login_password: '', login_secret: '', monthly_cost: null, contract_end: null, notes: '' });
const f = reactive({ location_id: route.query.location_id ? Number(route.query.location_id) : null, employee_id: route.query.employee_id ? Number(route.query.employee_id) : null, name: '', emp_phone: '', emp_copy_address: false,
  home_address: '', home_phone: '', home_billing_address: '', network_address: '192.168.1.0', cidr: 24, gateway: '192.168.1.1', router_model: '',
  new_firewall: false, firewall_model: '', devices: [], new_printer: false, new_phone: false, vpn: 'no', firewall_id: null, vpn_username: '', vpn_password: '',
  wifi: { 24: { ssid: '', password: '' }, 5: { ssid: '', password: '' }, 6: { ssid: '', password: '' } }, isp: blankIsp(), notes: '' });

const title = computed(() => (emp.value ? `${L('Home office', 'Trabajo en casa')} — ${emp.value.name}` : id.value ? data.value.network?.name : L('New home office', 'Nuevo trabajo en casa')));
useBarTitle(() => title.value || L('Home office', 'Trabajo en casa'));
const tabs = computed(() => [
  { key: 'employee', label: L('Employee', 'Empleado'), icon: 'fa-solid fa-user', color: '#0078d4' },
  { key: 'address', label: L('Address', 'Dirección'), icon: 'fa-solid fa-map-location-dot', color: '#107c10' },
  { key: 'internet', label: L('Internet (ISP)', 'Internet (ISP)'), icon: 'fa-solid fa-globe', color: '#ca5010' },
  { key: 'router', label: L('Router & Wi-Fi', 'Router y Wi-Fi'), icon: 'fa-solid fa-tower-broadcast', color: '#8764b8' },
  { key: 'devices', label: L('Devices', 'Equipos'), icon: 'fa-solid fa-laptop-house', color: '#038387', badge: f.devices.length },
  { key: 'logins', label: L('Logins', 'Accesos'), icon: 'fa-solid fa-key', color: '#a4262c', badge: (data.value.logins || []).length, hidden: !opts.value.can?.passwords },
  { key: 'map', label: L('Map', 'Mapa'), icon: 'fa-solid fa-diagram-project', color: '#5c2d91' },
  { key: 'services', label: L('Services', 'Servicios'), icon: 'fa-solid fa-headset', color: '#0078d4' },
  { key: 'vpn', label: 'VPN', icon: 'fa-solid fa-shield-halved', color: '#c239b3', hidden: !data.value.firewalls.length },
  { key: 'pictures', label: L('Pictures & documents', 'Fotos y documentos'), icon: 'fa-solid fa-images', color: '#475569', hidden: !id.value },
  { key: 'notes', label: L('Notes', 'Notas'), icon: 'fa-regular fa-note-sticky', color: '#475569' },
]);
const statusOptions = computed(() => [{ value: 'Active', label: L('Active', 'Activo') }, { value: 'Inactive', label: L('Inactive', 'Inactivo') }]);
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const employeeOptions = computed(() => sortByLabel((opts.value.employees || []).map(e => ({ value: e.id, label: e.name }))));
const providerOptions = computed(() => sortByLabel((opts.value.providers || []).map(p => ({ value: p.id, label: p.name }))));
const providerName = computed(() => (opts.value.providers || []).find(p => p.id === f.isp.provider_id)?.name || data.value.router?.manufacturer || '');
const supportPhone = computed(() => (opts.value.providers || []).find(p => p.id === f.isp.provider_id)?.support_phone || '');
const mapKids = computed(() => [...data.value.devices.filter(x => f.devices.includes(x.id)), ...data.value.firewalls.map(x => ({ ...x, type: 'Firewall' }))]
  .map(x => ({ ...x, icon: ICONS[x.type] || 'fa-solid fa-microchip' })));
const fwTag = fid => data.value.firewalls.find(x => x.id === fid)?.asset_tag || '?';

function fill(res) {
  data.value = res;
  const n = res.network;
  if (n) Object.assign(f, { location_id: n.location_id, name: n.name, network_address: n.network_address, cidr: n.cidr, gateway: n.gateway,
    home_address: n.home_address || '', home_phone: n.home_phone || '', home_billing_address: n.home_billing_address || '', notes: n.notes || '' });
  if (res.employee) {
    f.employee_id = res.employee.id;
    f.emp_phone = res.employee.phone || '';
    if (!n && !f.name) f.name = `${L('Home', 'Casa')} — ${res.employee.name}`;
  }
  f.router_model = res.router?.model || '';
  f.devices = res.devices.filter(x => x.on || !n).map(x => x.id);
  BANDS.forEach(([b]) => { f.wifi[b] = { ssid: res.wifi?.[b]?.ssid || '', password: res.wifi?.[b]?.password || '' }; });
  f.isp = blankIsp();
  if (res.isp) {
    Object.keys(f.isp).forEach(k => { if (res.isp[k] !== undefined && res.isp[k] !== null) f.isp[k] = res.isp[k]; });
    f.isp.dynamic_ip = !!Number(res.isp.dynamic_ip);
  }
  if (res.vpn) Object.assign(f, { vpn: res.vpn.status === 'Active' ? 'yes' : 'no', firewall_id: res.vpn.firewall_id, vpn_username: res.vpn.username });
  else if (res.firewalls.length) Object.assign(f, { firewall_id: res.firewalls[0].id });
}
async function load() {
  loading.value = true;
  try {
    const q = !id.value && f.employee_id ? { employee_id: f.employee_id } : {};
    fill(await http.get(`itadmin/home-offices/${id.value || 0}`, q));
    ready.value = true;
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}
// ---- quick employee, devices and logins (HTD-IT v357-v359, 2026-12-29)
const auth = useAuthStore();
const canAddEmployee = computed(() => !id.value && !!opts.value.can?.manage && auth.can('add_employee'));
const quickOpen = ref(false);
function quickEmployee() {
  if (!f.location_id) { message.warning(L('Pick the location first.', 'Primero elige la ubicación.')); return; }
  quickOpen.value = true;
}
async function onEmployee(e) {
  opts.value = { ...opts.value, employees: [...(opts.value.employees || []), { id: e.id, name: e.name }] };
  f.employee_id = e.id;
  await pickEmployee();
}
const locationPhone = computed(() => (opts.value.locations || []).find(l => l.id === f.location_id)?.main_phone || '');
// After a device / login is saved in its frame: only those lists are read again, what is typed here stays.
async function refreshLinked() {
  try {
    const r = await http.get(`itadmin/home-offices/${id.value || 0}`, !id.value && f.employee_id ? { employee_id: f.employee_id } : {});
    const known = new Set(data.value.devices.map(x => x.id));
    f.devices = [...f.devices.filter(x => r.devices.some(y => y.id === x)), ...r.devices.filter(x => !known.has(x.id) && (x.on || !id.value)).map(x => x.id)];
    data.value = { ...data.value, devices: r.devices, firewalls: r.firewalls, logins: r.logins };
  } catch (e) { message.error(errorOf(e)); }
}
const openDevice = (devId, tag) => openFrame(`/itadmin/assets?open=${devId}`, { title: tag, form: true, onSaved: refreshLinked });
const newDevice = () => openFrame(`/itadmin/assets?new=1&home_network_id=${id.value}&location_id=${f.location_id}${emp.value ? `&employee_id=${emp.value.id}` : ''}`,
  { title: L('New PC / device', 'Nueva PC / equipo'), form: true, onSaved: refreshLinked });
const addLogin = () => openFrame(`/itadmin/passwords?ctx=1&employee_id=${emp.value.id}&location_id=${f.location_id}`, { title: L('Add login', 'Agregar acceso'), form: true, onSaved: refreshLinked });
const loginGroups = computed(() => [['isp', L('Internet', 'Internet')], ['device', L('Devices', 'Equipos')], ['person', L('Personal', 'Personales')]]
  .map(([key, label]) => ({ key, label, rows: (data.value.logins || []).filter(c => c.group === key) })).filter(g => g.rows.length));
const shown = reactive({});
const timers = [];
async function reveal(c) {
  try {
    const r = await http.post(`itadmin/vault/${c.id}/reveal`);
    shown[c.id] = [r.password, ...(r.extra || []).map(x => `${x.label || ''} ${x.value}`.trim()), r.secret].filter(Boolean).join(' · ') || '—';
    timers.push(setTimeout(() => { delete shown[c.id]; }, 30000));
  } catch (e) { message.error(errorOf(e)); }
}
onBeforeUnmount(() => timers.forEach(clearTimeout));
async function copy(v) { if (!v) return; try { await navigator.clipboard.writeText(v); message.success(L('Copied', 'Copiado')); } catch { /* no clipboard */ } }

async function pickEmployee() { if (!id.value) await load(); }

async function save() {
  saving.value = true;
  try {
    const body = { ...f, wifi: { ...f.wifi }, isp: { ...f.isp } };
    if (!data.value.firewalls.length) delete body.vpn;
    const res = id.value ? await http.put(`itadmin/home-offices/${id.value}`, body) : await http.post('itadmin/home-offices', body);
    message.success(`${L('Home office saved', 'Trabajo en casa guardado')} — ${res.summary}`);
    markFrameSaved();
    if (!id.value) {
      id.value = res.id;
      router.replace({ path: `/itadmin/home-offices/${res.id}`, query: route.query });
    }
    f.new_firewall = false; f.new_printer = false; f.new_phone = false; f.vpn_password = '';
    await load();
  } catch (e) { message.error(errorOf(e)); } finally { saving.value = false; }
}

onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(errorOf(e)); }
  await load();
});
</script>

<style scoped>
.ho-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.ho-head h2 { font-size: 18px; font-weight: 700; margin: 0; }
.ho-btns { display: flex; gap: 6px; }
.ho-form :deep(.ant-form-item) { margin-bottom: 8px; }
.it-sec { border-left: 3px solid var(--c); padding: 2px 0 4px 10px; margin: 6px 0 10px; }
.it-sec h3 { font-size: 14px; font-weight: 700; color: var(--c); margin: 0 0 6px; display: flex; align-items: center; gap: 6px; }
.it-sec h3 small { font-weight: 400; color: #64748b; }
.it-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.it-muted { color: #6b7280; font-size: 12px; }
.it-act { margin-left: 8px; }
.ho-devs { display: flex; flex-direction: column; gap: 4px; }
.ho-dev { display: flex; align-items: center; gap: 6px; white-space: nowrap; }
.ho-plus { display: inline-block; margin-top: 4px; font-size: 13px; }
.ho-newdev { margin-left: auto; color: #107c10; border-color: #107c10; }
.ho-lg { margin: 10px 0 2px; font-size: 13px; font-weight: 700; color: #334155; }
.ho-login { display: grid; grid-template-columns: minmax(140px, 1.2fr) minmax(120px, 1fr) minmax(160px, 1.4fr) minmax(120px, 1fr); gap: 10px; align-items: center; padding: 4px 0; border-bottom: 1px solid #f1f5f9; }
.ho-login > * { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ho-login.off { opacity: .55; }
.ho-copy { cursor: copy; }
.ho-new { display: flex; gap: 16px; margin-top: 10px; }
.ho-map { display: flex; align-items: center; gap: 0; flex-wrap: wrap; padding: 8px 0; }
.ho-node { display: flex; flex-direction: column; align-items: center; min-width: 120px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; background: #fff; }
.ho-node i { font-size: 20px; color: #0078d4; margin-bottom: 2px; }
.ho-node--net i { color: #ca5010; }
.ho-node small { color: #64748b; }
.ho-line { width: 36px; height: 2px; background: #94a3b8; }
.ho-kids { display: flex; flex-direction: column; gap: 6px; }
.ho-node--kid { flex-direction: row; gap: 6px; min-width: 0; padding: 4px 8px; }
.ho-node--kid i { font-size: 14px; margin: 0; color: #038387; }
.ho-svc { padding: 4px 0; }
.ho-src { margin-top: 8px; color: #64748b; font-size: 12px; white-space: pre-line; }
</style>
