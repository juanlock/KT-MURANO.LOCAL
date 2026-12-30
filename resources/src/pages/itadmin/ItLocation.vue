<template>
  <!-- IT Admin -> Location summary, as HTD-IT's admin/locations/_summary (2026-12-09): General · NetMap · 1·Internet ·
       2·Telephony · 3·Network & Systems · 4·Building / Services · Home Networks · Employees. Every record opens in the
       frame modal (one record = one form). FloorMap = the floor plan (2026-12-13); Alerts (Nagios) arrive with plan section 5. -->
  <div class="itl">
    <a-spin :spinning="loading">
      <ItTabs v-if="d" id="ls" :tabs="tabs">
        <!-- General: the location, its main phone + people's ext, tiles A→Z, who to call -->
        <template #general>
          <div class="itl-panebar">
            <b class="itl-name"><i class="fa-solid fa-building"></i> {{ l.name }} <small v-if="l.code">{{ l.code }}</small></b>
            <span class="itl-right">
              <button type="button" class="itl-open" @click="frame(`/itadmin/locations?open=${l.id}`, l.name, true)"><i class="fa-regular fa-pen-to-square"></i> {{ L('Edit', 'Editar') }}</button>
            </span>
          </div>
          <div class="itl-gen">
            <!-- Main photo (floor plan…) from the Gallery: view, replace / add (the previous one stays in the Gallery) -->
            <div class="itl-photobox">
              <img v-if="pics.main" :src="pics.main" alt="" class="itl-mainpic" :title="L('Open the Gallery', 'Abrir la Galería')" @click="frame(`/itadmin/gallery?location_id=${l.id}`, `${L('Gallery', 'Galería')} — ${l.name}`)" />
              <span v-else class="itl-nophoto"><i class="fa-regular fa-image"></i> {{ L('No main photo yet', 'Aún no hay foto principal') }}</span>
              <button v-if="canManage" type="button" class="itl-open itl-replace" @click="pickPhoto('main')">
                <i class="fa-solid fa-arrow-up-from-bracket"></i> {{ d.main_photo ? L('Replace main photo', 'Cambiar foto principal') : L('Add main photo', 'Agregar foto principal') }}</button>
            </div>
            <div class="itl-gen-grid">
              <div><small>{{ L('Manager', 'Encargado') }}</small>
                <span v-if="l.manager">{{ l.manager }}</span><span v-else class="itl-add" @click="frame(`/itadmin/locations?open=${l.id}`, l.name, true)"><i class="fa-solid fa-plus"></i> {{ L('not set — add', 'sin dato — agregar') }}</span></div>
              <div v-if="l.phone"><small>{{ L('Other phone', 'Otro teléfono') }}</small><span class="itl-copy" @click="copy(l.phone)">{{ l.phone }}</span></div>
              <div class="is-wide"><small>{{ L('Address', 'Dirección') }}</small>
                <template v-if="addr"><span class="itl-copy" @click="copy(addr)">{{ addr }}</span>
                  <a class="itl-open itl-maps" :href="mapsUrl" target="_blank" rel="noopener"><i class="fa-solid fa-location-dot"></i> Google Maps</a></template>
                <span v-else class="itl-add" @click="frame(`/itadmin/locations?open=${l.id}`, l.name, true)"><i class="fa-solid fa-plus"></i> {{ L('not set — add', 'sin dato — agregar') }}</span>
              </div>
              <div v-if="bill && bill !== addr" class="is-wide"><small>{{ L('Billing address', 'Dirección de facturación') }}</small><span class="itl-copy" @click="copy(bill)">{{ bill }}</span></div>
              <div v-if="addr" class="is-wide itl-maprow">
                <div class="itl-map">
                  <iframe :src="`https://maps.google.com/maps?q=${encodeURIComponent(addr)}&z=15&output=embed`" loading="lazy" referrerpolicy="no-referrer-when-downgrade" :title="l.name"></iframe>
                </div>
                <!-- The building's front (a Gallery photo of kind 'front'): paste (Ctrl+V) on the box, or upload -->
                <div v-if="pics.front || canManage" class="itl-front" :class="{ 'is-empty': !pics.front }" tabindex="0"
                     :title="canManage ? L('Click here and paste (Ctrl+V) a picture of the building\'s front', 'Haz clic aquí y pega (Ctrl+V) una foto de la fachada') : ''" @paste="onPasteFront">
                  <img v-if="pics.front" :src="pics.front" :alt="L('Front of', 'Fachada de') + ' ' + l.name" @click="openPic(pics.front)" />
                  <span v-else class="itl-front-empty"><i class="fa-solid fa-building"></i><b>{{ L('Front photo', 'Foto de fachada') }}</b>{{ L('paste (Ctrl+V) or upload', 'pega (Ctrl+V) o sube') }}
                    <a :href="mapsUrl" target="_blank" rel="noopener">{{ L('find it on Street View', 'búscala en Street View') }}</a></span>
                  <span v-if="canManage" class="itl-front-tools">
                    <button type="button" :title="L('Upload a picture', 'Subir una imagen')" @click="pickPhoto('front')"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                    <button v-if="pics.front" type="button" :title="L('Remove (it stays in the Gallery)', 'Quitar (queda en la Galería)')" @click="removeFront"><i class="fa-solid fa-xmark"></i></button>
                  </span>
                </div>
              </div>
            </div>
            <div class="itl-phone">
              <small>{{ L('Main phone', 'Teléfono principal') }}</small>
              <div class="itl-phone-no">
                <span v-if="l.main_phone" class="itl-copy" @click="copy(l.main_phone)">{{ l.main_phone }}</span>
                <span v-else class="itl-add" @click="frame(`/itadmin/locations?open=${l.id}`, l.name, true)"><i class="fa-solid fa-plus"></i> {{ L('not set — add', 'sin dato — agregar') }}</span>
              </div>
              <div v-if="d.employees.length" class="itl-exts">
                <div v-for="p in d.employees" :key="p.id" class="itl-ext">
                  <span :title="p.title || ''">{{ p.name }}</span>
                  <b v-if="p.ext" class="itl-copy" @click="copy(p.ext)">{{ p.ext }}</b><span v-else class="itl-none">—</span>
                </div>
              </div>
              <!-- Devices IP (HTD-IT 2026-12-17): one group per network, the prefix once and each device's host part; the name opens it, the IP copies -->
              <div v-if="(d.device_nets || []).length" class="itl-devips">
                <small>{{ L('Devices IP', 'IP de equipos') }} <span>({{ d.device_nets.reduce((s, g) => s + g.devices.length, 0) }})</span></small>
                <div v-for="g in d.device_nets" :key="g.prefix + g.name" class="itl-devnet">
                  <div class="itl-devnet-head"><span class="itl-devnet-cat" :class="`is-${g.cat.toLowerCase()}`">{{ g.cat }}</span>
                    <span class="mono">{{ g.prefix }}<i>x</i></span><span v-if="g.name" class="itl-devnet-name">{{ g.name }}</span></div>
                  <div v-for="x in g.devices" :key="x.id" class="itl-dev">
                    <span class="itl-link" :title="[x.type, x.employee].filter(Boolean).join(' · ') + ' — ' + x.ip" @click="frame(`/itadmin/assets?open=${x.id}`, x.label, true)">{{ x.label }}</span>
                    <b class="itl-copy mono" :title="x.ip" @click="copy(x.ip)">.{{ x.host }}</b>
                  </div>
                </div>
              </div>
              <!-- Wi-Fi passwords (HTD-IT 2026-12-17): SSID + password per band, only to who may open Passwords -->
              <div v-if="(d.wifi || []).length" class="itl-devips">
                <small><i class="fa-solid fa-wifi"></i> {{ L('Wi-Fi passwords', 'Claves Wi-Fi') }}</small>
                <div v-for="w in d.wifi" :key="w.name" class="itl-devnet">
                  <div class="itl-devnet-head"><span class="itl-devnet-name">{{ w.name }}</span></div>
                  <div v-for="b in w.bands" :key="b.band" class="itl-dev">
                    <span><small class="itl-band">{{ b.band }}</small> <span class="itl-copy" @click="copy(b.ssid)">{{ b.ssid }}</span></span>
                    <b v-if="b.password" class="itl-copy mono" @click="copy(b.password)">{{ b.password }}</b><span v-else class="itl-none">—</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <!-- HTD-IT's tiles: Overview alone on the left, then every quick link A->Z as a square (icon, name, count top-right) -->
          <div class="itl-tiles">
            <button type="button" class="itl-tile itl-tile--ov" style="--q: #0078d4" @click="tabTo('netmap')">
              <i class="fa-solid fa-eye"></i><span>{{ L('Overview', 'Vista general') }}</span>
            </button>
            <!-- HTD-IT 2026-12-17: a few standalone tiles + iPhone-style folders (Employees · Services & Providers · Network Info · Devices) -->
            <div class="itl-tilegrid">
              <button v-for="t in looseTiles" :key="t[0]" type="button" class="itl-tile" :style="{ '--q': t[2] }" @click="openTile(t)">
                <b v-if="t[4] !== null">{{ t[4] }}</b><i class="fa-solid" :class="t[1]"></i><span>{{ tileName(t[0]) }}</span>
              </button>
              <button v-for="f in folders" :key="f.key" type="button" class="itl-tile itl-folder" :style="{ '--q': f.color }" @click="folder = f">
                <b>{{ f.tiles.length }}</b><i class="fa-solid" :class="f.icon"></i><span>{{ f.label }}</span>
              </button>
            </div>
          </div>
          <div v-if="folder" class="itl-fpop" @click.self="folder = null">
            <div class="itl-fcard" :style="{ '--q': folder.color }">
              <div class="itl-fhead"><i class="fa-solid" :class="folder.icon"></i> {{ folder.label }}
                <button type="button" class="itl-fx" :aria-label="L('Close', 'Cerrar')" @click="folder = null">&times;</button></div>
              <div class="itl-fgrid">
                <button v-for="t in folder.tiles" :key="t[0]" type="button" class="itl-tile" :style="{ '--q': t[2] }" @click="folder = null; openTile(t)">
                  <b v-if="t[4] !== null">{{ t[4] }}</b><i class="fa-solid" :class="t[1]"></i><span>{{ tileName(t[0]) }}</span>
                </button>
              </div>
            </div>
          </div>
          <template v-if="callAreas.length">
            <h5 class="itl-subh"><i class="fa-solid fa-headset"></i> {{ L('Who to call', 'A quién llamar') }}</h5>
            <div class="itl-call">
              <div v-for="a in callAreas" :key="a.key" class="itl-call-area" :style="{ '--a': AREAS[a.key][3] }">
                <div class="itl-call-head"><i class="fa-solid" :class="AREAS[a.key][2]"></i> {{ L(AREAS[a.key][0], AREAS[a.key][1]) }}</div>
                <div v-for="c in a.rows" :key="c.open" class="itl-call-row">
                  <span class="itl-call-name"><span class="itl-link" @click="frame(c.open, c.name, true)">{{ c.name }}</span><small v-if="c.sub">{{ c.sub }}</small></span>
                  <span class="itl-call-phone"><span v-if="c.phone" class="itl-copy" @click="copy(c.phone)">{{ c.phone }}</span><span v-else class="itl-none">—</span>
                    <small v-if="c.acct" class="itl-copy itl-acct" :title="L('Account number: click to copy', 'Número de cuenta: clic para copiar')" @click="copy(c.acct)"># {{ c.acct }}</small></span>
                </div>
              </div>
            </div>
          </template>
        </template>

        <!-- NetMap: the location's connection map, inside the tab -->
        <template #netmap>
          <ItNetworkMap :embed-location="l.id" />
        </template>
        <!-- FloorMap (as HTD-IT): the floor plan, loaded when opened -->
        <template #floormap>
          <ItFloorMap :location-id="l.id" />
        </template>
        <template #monitoring>
          <ItMonitoring :location-id="l.id" />
        </template>

        <!-- 1 · Internet: each ISP line in columns (data · IPs · notes), then firewalls, VPN tunnels, services -->
        <template #internet>
          <div v-for="i in d.areas.internet.isps" :key="i.id" class="itl-isp">
            <div class="itl-row-head">
              <span class="itl-link" @click="frame(`/itadmin/isp?open=${i.id}`, i.name, true)"><i class="fa-solid fa-globe"></i> {{ i.name }}</span>
              <small>{{ [i.provider, i.role, i.connection_type].filter(Boolean).join(' · ') }}</small>
            </div>
            <div class="itl-isp-cols">
              <dl>
                <dt>{{ L('Provider', 'Proveedor') }}</dt><dd>{{ i.provider || '—' }}</dd>
                <dt>{{ L('Support', 'Soporte') }}</dt><dd><span v-if="i.support_phone" class="itl-copy" @click="copy(i.support_phone)">{{ i.support_phone }}</span><template v-else>—</template></dd>
                <dt>{{ L('Account', 'Cuenta') }}</dt><dd>{{ i.account_number || '—' }}</dd>
                <dt>{{ L('Circuit', 'Circuito') }}</dt><dd>{{ i.circuit_id || '—' }}</dd>
                <dt>{{ L('Speed', 'Velocidad') }}</dt><dd>{{ i.bandwidth_down ?? '—' }} / {{ i.bandwidth_up ?? '—' }} Mbps</dd>
                <dt>{{ L('Contract end', 'Fin de contrato') }}</dt><dd>{{ i.contract_end ? date(i.contract_end) : '—' }}</dd>
              </dl>
              <dl>
                <dt>{{ L('Public IP', 'IP pública') }}</dt><dd class="mono">{{ i.public_ip || '—' }}</dd>
                <dt>WAN IP</dt><dd class="mono">{{ i.wan_ip || '—' }}</dd>
                <dt>Gateway</dt><dd class="mono">{{ i.wan_gateway || '—' }}</dd>
                <dt>DNS</dt><dd class="mono">{{ [i.dns1, i.dns2].filter(Boolean).join(' · ') || '—' }}</dd>
                <dt>Portal</dt><dd><a v-if="i.portal_url" :href="i.portal_url" target="_blank" rel="noopener">{{ i.portal_url }}</a><template v-else>—</template></dd>
              </dl>
              <div class="itl-notes">{{ i.notes || L('No notes', 'Sin notas') }}</div>
            </div>
          </div>
          <p v-if="!d.areas.internet.isps.length" class="itl-none">{{ L('No internet line recorded', 'Sin líneas de internet registradas') }}</p>
          <ItAreaRows kind="device" :title="L('Firewalls / routers', 'Firewalls / routers')" icon="fa-shield-halved" :items="d.areas.internet.devices" :can-pins="!!can.passwords" :empty="L('No firewall or router', 'Sin firewall ni router')" @open="(u, t) => frame(u, t, true)" />
          <ItlRows :title="L('VPN tunnels', 'Túneles VPN')" icon="fa-route" :rows="d.areas.internet.vpns.map(v => ({ open: `/itadmin/vpn?open=${v.id}`, name: v.name, sub: [v.tunnel_type, v.other].filter(Boolean).join(' · '), right: [v.a_public_ip, v.b_public_ip].filter(Boolean).join(' ⇄ ') }))" @open="r => frame(r.open, r.name, true)" />
          <ItAreaServices :location="l" :services="d.areas.internet.services" :providers="d.areas.services.providers.filter(p => p.area === 'internet')" :linkable="d.areas.services.linkable" :can-manage="canManage" @open="(u, t) => frame(u, t, true)" @changed="load" />
        </template>

        <template #telephony>
          <ItAreaServices :location="l" :services="d.areas.telephony.services" :providers="d.areas.services.providers.filter(p => p.area === 'telephony')" :linkable="d.areas.services.linkable" :can-manage="canManage" @open="(u, t) => frame(u, t, true)" @changed="load" />
          <ItAreaRows kind="phone" :title="L('Desk phones', 'Teléfonos de escritorio')" icon="fa-phone" :items="d.areas.telephony.devices" :empty="L('No desk phone', 'Sin teléfonos de escritorio')" @open="(u, t) => frame(u, t, true)" />
          <ItAreaRows kind="phone" :title="L('Mobiles', 'Móviles')" icon="fa-mobile-screen" :items="d.areas.telephony.mobiles" :empty="L('No mobile', 'Sin móviles')" @open="(u, t) => frame(u, t, true)" />
        </template>

        <template #systems>
          <ItAreaRows kind="device" :title="L('Switches & access points', 'Switches y puntos de acceso')" icon="fa-network-wired" :items="d.areas.systems.devices.filter(a => !['Computer', 'Printer', 'Server'].includes(a.type))" :can-pins="!!can.passwords" :empty="L('No switch or access point', 'Sin switches ni puntos de acceso')" @open="(u, t) => frame(u, t, true)" />
          <ItAreaRows kind="device" :title="L('Servers', 'Servidores')" icon="fa-server" :items="d.areas.systems.devices.filter(a => a.type === 'Server')" :can-pins="!!can.passwords" :empty="L('No server', 'Sin servidores')" @open="(u, t) => frame(u, t, true)" />
          <ItAreaRows kind="network" :title="L('Networks IP', 'Redes IP')" icon="fa-sitemap" :items="d.areas.systems.networks.map(n => ({ ...n, location_id: l.id }))" :empty="L('No network at this location yet', 'Todavía no hay redes en esta ubicación')" :add-url="`/itadmin/networks?new=1&location_id=${l.id}`" :add-label="L('Network', 'Red')" @open="(u, t) => frame(u, t, true)" />
          <ItlRows :title="L('Computers & printers', 'Computadoras e impresoras')" icon="fa-desktop" :rows="devRows(d.areas.systems.devices.filter(a => a.type === 'Computer' || a.type === 'Printer'))" @open="r => frame(r.open, r.name, true)" />
          <ItAreaServices :location="l" :services="d.areas.systems.services" :providers="d.areas.services.providers.filter(p => p.area === 'systems')" :linkable="d.areas.services.linkable" :can-manage="canManage" @open="(u, t) => frame(u, t, true)" @changed="load" />
        </template>

        <template #building>
          <ItAreaServices :location="l" :services="d.areas.building.services" :providers="d.areas.services.providers.filter(p => p.area === 'building')" :linkable="d.areas.services.linkable" :can-manage="canManage" @open="(u, t) => frame(u, t, true)" @changed="load" />
        </template>

        <!-- Home Networks: one row per person working from home -->
        <template #homes>
          <ItlRows :title="L('Home offices', 'Trabajo en casa')" icon="fa-house-laptop" :rows="d.homes.map(h => ({ open: `/itadmin/home-networks?open=${h.id}`, name: h.person || h.name, sub: [h.home_address, h.home_isp, `${h.network_address}/${h.cidr}`].filter(Boolean).join(' · '), right: h.devices.join(', ') }))" @open="r => frame(r.open, r.name, true)" />
        </template>

        <template #employees>
          <ItlRows :title="L('Employees', 'Empleados')" icon="fa-users" :rows="d.employees.map(p => ({ open: `/itadmin/employees/${p.id}`, name: p.name, sub: [p.title, p.email, p.ext ? 'ext ' + p.ext : null].filter(Boolean).join(' · '), right: p.devices.map(x => x.tag).join(', ') }))" @open="r => frame(r.open, r.name)" />
        </template>
      </ItTabs>
    </a-spin>
  </div>
</template>

<script setup>
import { computed, defineComponent, h, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { getActingCompanyId } from '../../lib/actingCompany';
import { useBarTitle } from '../../composables/useBarTitle';
import { useFormat } from '../../composables/useFormat';
import { useTr } from '../../lib/useTr';
import ItTabs from './components/ItTabs.vue';
import ItAreaRows from './components/ItAreaRows.vue';
import ItAreaServices from './components/ItAreaServices.vue';
import ItNetworkMap from './ItNetworkMap.vue';
import ItFloorMap from './ItFloorMap.vue';
import ItMonitoring from './ItMonitoring.vue';
import { openFrame } from './components/frameModal';

const L = useTr();
const route = useRoute();
const { date } = useFormat();
const d = ref(null);
const loading = ref(false);
const l = computed(() => d.value?.location || {});
useBarTitle(() => l.value.name || L('Location', 'Ubicación'));

// HTD's 4 IT areas: label EN, ES, icon, color
const AREAS = {
  internet: ['1 · Internet', '1 · Internet', 'fa-globe', '#0078d4'], telephony: ['2 · Telephony', '2 · Telefonía', 'fa-phone', '#107c10'],
  systems: ['3 · Network & Systems', '3 · Red y sistemas', 'fa-network-wired', '#ca5010'], building: ['4 · Building / Location', '4 · Edificio / Local', 'fa-building', '#8764b8'],
};
const tabs = computed(() => [
  { key: 'general', label: 'General', icon: 'fa-solid fa-building', color: '#0078d4' },
  { key: 'netmap', label: 'NetMap', icon: 'fa-solid fa-diagram-project', color: '#038387' },
  { key: 'floormap', label: 'FloorMap', icon: 'fa-solid fa-table-cells-large', color: '#8764b8' },
  { key: 'internet', label: L('1 · Internet Access', '1 · Acceso a Internet'), icon: 'fa-solid fa-globe', color: '#0078d4', badge: d.value?.areas.internet.isps.length },
  { key: 'telephony', label: L('2 · Telephony', '2 · Telefonía'), icon: 'fa-solid fa-phone', color: '#107c10' },
  { key: 'systems', label: L('3 · Network & Systems', '3 · Red y sistemas'), icon: 'fa-solid fa-network-wired', color: '#ca5010' },
  { key: 'building', label: L('4 · Services / Providers', '4 · Servicios / Proveedores'), icon: 'fa-solid fa-handshake', color: '#8764b8' },
  { key: 'employees', label: L('Employees', 'Empleados'), icon: 'fa-solid fa-users', color: '#038387', badge: d.value?.employees.length },
  { key: 'homes', label: L('Home Networks', 'Redes de casa'), icon: 'fa-solid fa-house-laptop', color: '#ca5010', badge: d.value?.homes.length },
  { key: 'monitoring', label: L('Alerts', 'Alertas'), icon: 'fa-solid fa-heart-pulse', color: '#d13438' },
]);
const oneLine = v => String(v || '').replace(/\s*\n\s*/g, ', ').trim();
const addr = computed(() => oneLine(l.value.address));
const bill = computed(() => oneLine(l.value.billing_address));
const mapsUrl = computed(() => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(addr.value)}`);
const TILE_ES = { Alerts: 'Alertas', Employees: 'Empleados', 'Home offices': 'Trabajo en casa', 'IP Address': 'Direcciones IP', ISP: 'ISP', Scans: 'Escaneos',
  Services: 'Servicios', Passwords: 'Contraseñas', 'Networks IP': 'Redes IP', WIFI: 'WIFI', Computers: 'Computadoras', Firewalls: 'Firewalls', 'Network devices': 'Equipos de red', Servers: 'Servidores', Printers: 'Impresoras', Phones: 'Teléfonos',
  Mobiles: 'Móviles', 'IP networks': 'Redes IP', 'ISP connections': 'Conexiones ISP', 'IT services': 'Servicios IT', Providers: 'Proveedores', Licenses: 'Licencias',
  Rooms: 'Salas', 'VPN tunnels': 'Túneles VPN', Gallery: 'Galería', Applications: 'Aplicaciones' };
const tileName = t => L(t, TILE_ES[t] || t);
// Home offices first is HTD's "Overview" slot; the rest A→Z in the screen's language.
const tiles = computed(() => [...(d.value?.tiles || []),
  ['Employees', 'fa-users', '#0078d4', '#employees', d.value?.employees.length ?? 0], ['Home offices', 'fa-house-laptop', '#ca5010', '#homes', d.value?.homes.length ?? 0],
  ['Alerts', 'fa-heart-pulse', '#d13438', '#monitoring', null]].sort((a, b) => tileName(a[0]).localeCompare(tileName(b[0]))));
// HTD-IT 2026-12-17: the tiles grouped into iPhone-style folders; Passwords, Gallery and any tile of no folder stay loose.
const FOLDERS = [
  { key: 'employees', label: ['Employees', 'Empleados'], icon: 'fa-users', color: '#107c10', tiles: ['Employees'] },
  { key: 'svcprov', label: ['Services & Providers', 'Servicios y proveedores'], icon: 'fa-headset', color: '#0891b2', tiles: ['Services', 'Providers', 'Applications', 'Licenses'] },
  { key: 'netinfo', label: ['Network Info', 'Red'], icon: 'fa-circle-nodes', color: '#0078d4',
    tiles: ['ISP', 'Firewalls', 'Networks IP', 'Network devices', 'Servers', 'VPN tunnels', 'IP Address', 'Alerts', 'Scans', 'WIFI', 'Home offices'] },
  { key: 'devices', label: ['Devices', 'Equipos'], icon: 'fa-layer-group', color: '#8764b8', tiles: ['Computers', 'Printers', 'Phones', 'Mobiles'] },
];
const folder = ref(null);
const folders = computed(() => FOLDERS.map(f => ({ ...f, label: L(...f.label), tiles: f.tiles.map(n => tiles.value.find(t => t[0] === n)).filter(Boolean) }))
  .filter(f => f.tiles.length));
const looseTiles = computed(() => tiles.value.filter(t => !FOLDERS.some(f => f.tiles.includes(t[0]))));
const openTile = t => (t[3].startsWith('#') ? tabTo(t[3].slice(1)) : frame(t[3], `${tileName(t[0])} — ${l.value.name}`));

const devRows = list => list.map(a => ({ open: `/itadmin/assets?open=${a.id}`, name: a.asset_tag, sub: [a.type, [a.manufacturer, a.model].filter(Boolean).join(' '), a.employee].filter(Boolean).join(' · '),
  right: a.ip_address || a.mgmt_ip_address, mono: true }));
// Who to call: the first 3 internet lines, then each area's services that have a support number (own first, then shared).
const callAreas = computed(() => {
  if (!d.value) return [];
  const A = d.value.areas;
  const out = { internet: A.internet.isps.slice(0, 3).map(i => ({ open: `/itadmin/isp?open=${i.id}`, name: i.name, sub: [i.provider, i.role].filter(Boolean).join(' · '), phone: i.support_phone, acct: i.account_number })) };
  for (const k of ['internet', 'telephony', 'systems', 'building']) {
    out[k] = (out[k] || []).concat(A[k].services.filter(s => s.support_phone).slice(0, 4).map(s => ({ open: `/itadmin/services?open=${s.id}`, name: s.name, sub: [s.provider, s.category].filter(Boolean).join(' · '), phone: s.support_phone, acct: s.account_number })));
  }
  return Object.keys(AREAS).filter(k => out[k].length).map(k => ({ key: k, rows: out[k] }));
});

const frame = (url, title, form = false) => openFrame(url, { title, form, onSaved: load });
const copy = async v => { try { await navigator.clipboard.writeText(String(v)); message.success(L('Copied', 'Copiado')); } catch { /* no clipboard */ } };
const tabTo = key => { location.hash = `ls=${key}`; };

// Rows in HTD's "services format": icon title, then one line per record (name · sub · right value), no table.
const ItlRows = defineComponent({
  props: { title: String, icon: String, rows: Array },
  emits: ['open', 'copy'],
  setup(p, { emit }) {
    return () => (p.rows && p.rows.length ? h('div', { class: 'itl-rows' }, [
      h('h5', { class: 'itl-subh' }, [h('i', { class: `fa-solid ${p.icon}` }), ` ${p.title} `, h('small', `(${p.rows.length})`)]),
      ...p.rows.map(r => h('div', { class: 'itl-r' }, [
        h('span', { class: 'itl-link', onClick: () => emit('open', r) }, r.name),
        h('small', { class: 'itl-r-sub' }, r.sub || ''),
        h('span', { class: ['itl-r-right', { mono: r.mono }] }, r.right || ''),
      ])),
    ]) : null);
  },
});

// Main / Front photos of the Gallery (private files: fetched with the session, shown from memory).
const can = ref({});
const canManage = computed(() => !!can.value.manage);
const pics = ref({ main: null, front: null });
const cq = () => { const c = getActingCompanyId(); return c ? `?company_id=${c}` : ''; };
async function loadPics() {
  for (const k of ['main', 'front']) {
    if (pics.value[k]) URL.revokeObjectURL(pics.value[k]);
    pics.value[k] = null;
    const p = d.value?.[`${k}_photo`];
    if (p) { try { pics.value[k] = URL.createObjectURL(await http.blob(`itadmin/photos/${p.id}/file${cq()}`, true)); } catch (e) { /* missing file */ } }
  }
}
function openPic(url) { window.open(url, '_blank', 'noopener'); }
async function sendPhoto(kind, file) {
  const fd = new FormData();
  fd.append('photo', file, file.name || `${kind}.png`);
  try { await http.postForm(`itadmin/locations/${l.value.id}/photo/${kind}`, fd); message.success(L('Saved — it is also in the Gallery.', 'Guardada — también está en la Galería.')); load(); } catch (e) { message.error(e?.data?.message || e.message); }
}
function pickPhoto(kind) {
  const inp = document.createElement('input');
  inp.type = 'file'; inp.accept = '.jpg,.jpeg,.png,.webp';
  inp.onchange = () => { if (inp.files[0]) sendPhoto(kind, inp.files[0]); };
  inp.click();
}
function onPasteFront(e) {
  if (!canManage.value) return;
  const item = [...(e.clipboardData?.items || [])].find(i => i.type.startsWith('image/'));
  if (item) { e.preventDefault(); sendPhoto('front', item.getAsFile()); }
}
async function removeFront() {
  try { await http.post(`itadmin/locations/${l.value.id}/photo/front`, { remove: 1 }); load(); } catch (e) { message.error(e?.data?.message || e.message); }
}

async function load() {
  loading.value = true;
  try { d.value = await http.get(`itadmin/locations/${route.params.id}/summary`); loadPics(); } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
}
onMounted(async () => { load(); try { can.value = (await http.get('itadmin/options')).can || {}; } catch (e) { /* view only */ } });
onUnmounted(() => Object.values(pics.value).forEach(u => u && URL.revokeObjectURL(u)));
</script>

<style scoped>
.itl-panebar { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.itl-name { font-size: 16px; } .itl-name i { color: #0078d4; } .itl-name small { color: #888; font-weight: 500; margin-left: 4px; }
.itl-right { margin-left: auto; }
.itl-open { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border: 1px solid #0078d4; border-radius: 6px; background: #fff; color: #0078d4; font-size: 12.5px; font-weight: 600; cursor: pointer; }
.itl-open:hover { background: #0078d4; color: #fff; }
.itl-gen { display: grid; grid-template-columns: 300px minmax(0, 1fr) 280px; gap: 16px; }
@media (max-width: 1200px) { .itl-gen { grid-template-columns: minmax(0, 1fr) 280px; } .itl-photobox { grid-column: 1 / -1; } }
.itl-photobox { display: flex; flex-direction: column; justify-content: center; gap: 6px; }
.itl-mainpic { width: 100%; height: 200px; object-fit: cover; border: 1px solid #e5e7eb; border-radius: 8px; cursor: zoom-in; }
.itl-nophoto { display: grid; place-items: center; height: 200px; border: 1px dashed #d1d5db; border-radius: 8px; color: #6b7280; font-size: 12.5px; }
.itl-replace { justify-content: center; }
.itl-maprow { display: flex; gap: 8px; min-height: 150px; }
.itl-maprow .itl-map { flex: 4 1 0; min-width: 0; }
.itl-front { position: relative; flex: 1 1 0; min-width: 110px; border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb; outline: none; }
.itl-front:focus { border-color: #0078d4; box-shadow: 0 0 0 2px rgba(0,120,212,.3); }
.itl-front img { width: 100%; height: 100%; object-fit: cover; display: block; cursor: zoom-in; }
.itl-front.is-empty { border-style: dashed; background: rgba(0,120,212,.05); }
.itl-front-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; height: 100%; padding: 8px; text-align: center; font-size: 11px; color: #6b7280; }
.itl-front-empty > i { font-size: 22px; color: #0078d4; opacity: .7; }
.itl-front-empty b { color: #1f2937; font-size: 12px; }
.itl-front-empty a { color: #0078d4; }
.itl-front-tools { position: absolute; top: 4px; right: 4px; display: flex; gap: 3px; opacity: 0; transition: opacity .15s; }
.itl-front:hover .itl-front-tools, .itl-front:focus-within .itl-front-tools, .itl-front.is-empty .itl-front-tools { opacity: 1; }
.itl-front-tools button { width: 24px; height: 24px; border: 0; border-radius: 6px; background: rgba(0,0,0,.55); color: #fff; font-size: 11px; cursor: pointer; }
@media (max-width: 900px) { .itl-gen { grid-template-columns: 1fr; } }
.itl-gen-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 18px; align-content: start; }
.itl-gen-grid > div { min-width: 0; } .itl-gen-grid .is-wide { grid-column: 1 / -1; }
.itl-gen-grid small, .itl-phone small { display: block; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .03em; }
.itl-maps { margin-left: 8px; padding: 1px 8px; font-size: 11.5px; }
.itl-map iframe { width: 100%; height: 190px; border: 1px solid #e5e7eb; border-radius: 8px; }
.itl-phone { border-left: 1px solid #e5e7eb; padding-left: 14px; }
.itl-phone-no { font-size: 20px; font-weight: 800; margin-bottom: 8px; }
.itl-exts { display: grid; grid-template-columns: 1fr 1fr; column-gap: 14px; row-gap: 2px; max-height: 260px; overflow: auto; }
.itl-ext b { background: #dbeafe; color: #1e40af; border-radius: 4px; padding: 0 6px; font-size: 12px; }
.itl-ext > span:first-child { color: #0063b1; font-weight: 600; }
.itl-ext { display: flex; justify-content: space-between; gap: 8px; font-size: 12.5px; border-bottom: 1px dashed #eee; padding: 2px 0; }
.itl-copy { cursor: copy; } .itl-copy:hover { text-decoration: underline dotted; }
.itl-acct { display: block; font-size: 12px; font-weight: 500; color: #6b7280; text-align: right; }
.itl-add { color: #0078d4; cursor: pointer; font-size: 12.5px; }
.itl-none { color: #9ca3af; font-style: italic; }
.itl-tiles { display: flex; gap: 10px; margin: 14px 0; align-items: flex-start; }
.itl-tilegrid { flex: 1; display: grid; grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); gap: 8px; padding-left: 10px; border-left: 2px solid #e5e7eb; }
.itl-tile { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; height: 72px; padding: 6px 4px;
  border: 1px solid color-mix(in srgb, var(--q) 35%, #fff); border-radius: 8px; background: color-mix(in srgb, var(--q) 7%, #fff); color: var(--q);
  font-size: 12px; font-weight: 600; cursor: pointer; text-align: center; line-height: 1.15; }
.itl-tile i { font-size: 20px; color: var(--q); }
.itl-tile b { position: absolute; top: 3px; right: 7px; font-size: 11px; font-weight: 600; color: color-mix(in srgb, var(--q) 70%, #333); }
.itl-tile:hover { border-color: var(--q); box-shadow: 0 2px 8px rgba(0, 0, 0, .08); }
.itl-tile--ov { width: 96px; flex: none; }
/* HTD-IT 2026-12-17: folder tiles + their iPhone-style popover; Devices IP and Wi-Fi under the main phone */
.itl-folder { background: color-mix(in srgb, var(--q) 8%, #fff); }
.itl-fpop { position: fixed; inset: 0; z-index: 1000; background: rgba(15, 23, 42, .35); display: flex; align-items: center; justify-content: center; }
.itl-fcard { width: min(560px, 92vw); background: #fff; border-radius: 18px; padding: 14px 16px 18px; box-shadow: 0 18px 50px rgba(0, 0, 0, .25); border-top: 4px solid var(--q); }
.itl-fhead { display: flex; align-items: center; gap: 8px; font-weight: 700; font-size: 15px; margin-bottom: 12px; color: #1f2937; }
.itl-fhead i { color: var(--q); }
.itl-fx { margin-left: auto; border: 0; background: #f3f4f6; border-radius: 50%; width: 28px; height: 28px; font-size: 18px; line-height: 1; cursor: pointer; }
.itl-fgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); gap: 8px; }
.itl-devips { margin-top: 12px; border-top: 1px solid #e5e7eb; padding-top: 8px; }
.itl-devips > small span { font-weight: 500; text-transform: none; }
.itl-devnet { margin-top: 6px; }
.itl-devnet-head { display: flex; align-items: center; gap: 6px; font-size: 12px; margin-bottom: 2px; }
.itl-devnet-head i { font-style: normal; color: #9ca3af; }
.itl-devnet-cat { font-size: 10px; font-weight: 700; border-radius: 4px; padding: 0 5px; background: #dbeafe; color: #1e40af; }
.itl-devnet-cat.is-wifi { background: #ede9fe; color: #5b21b6; }
.itl-devnet-cat.is-wan { background: #fee2e2; color: #991b1b; }
.itl-devnet-name { color: #6b7280; font-weight: 600; }
.itl-dev { display: flex; justify-content: space-between; gap: 8px; font-size: 12.5px; border-bottom: 1px dashed #eee; padding: 1px 0 1px 8px; }
.itl-dev > b { background: #f1f5f9; color: #0f172a; border-radius: 4px; padding: 0 6px; font-size: 12px; }
.itl-phone small.itl-band { display: inline; font-size: 10px; font-weight: 600; text-transform: none; letter-spacing: 0; color: #6b7280; margin-right: 4px; }
:deep(.itl-subh) { display: flex; align-items: baseline; gap: 6px; margin: 14px 0 6px; font-size: 13px; font-weight: 800; color: #333; }
:deep(.itl-subh i) { color: #0078d4; } :deep(.itl-subh small) { color: #888; font-weight: 500; }
.itl-call { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 10px; }
.itl-call-area { border: 1px solid #e5e7eb; border-top: 3px solid var(--a); border-radius: 8px; padding: 6px 10px; }
.itl-call-head { font-weight: 800; font-size: 12.5px; color: var(--a); margin-bottom: 4px; }
.itl-call-row { display: flex; justify-content: space-between; gap: 8px; padding: 3px 0; border-bottom: 1px dashed #eee; font-size: 12.5px; }
.itl-call-name small { display: block; color: #6b7280; font-size: 11px; }
.itl-call-phone { white-space: nowrap; font-weight: 700; }
:deep(.itl-link) { color: #0078d4; font-weight: 700; cursor: pointer; } :deep(.itl-link:hover) { text-decoration: underline; }
.itl-isp { border: 1px solid #e5e7eb; border-left: 4px solid #0078d4; border-radius: 8px; padding: 8px 12px; margin-bottom: 10px; }
.itl-row-head { display: flex; align-items: baseline; gap: 10px; margin-bottom: 6px; } .itl-row-head small { color: #6b7280; }
.itl-isp-cols { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; font-size: 12.5px; }
@media (max-width: 900px) { .itl-isp-cols { grid-template-columns: 1fr; } }
.itl-isp-cols dl { display: grid; grid-template-columns: 100px 1fr; gap: 2px 8px; margin: 0; }
.itl-isp-cols dt { color: #6b7280; } .itl-isp-cols dd { margin: 0; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.itl-notes { white-space: pre-line; color: #444; background: #fafafa; border-radius: 6px; padding: 6px 8px; }
.mono, :deep(.mono) { font-family: Consolas, monospace; }
:deep(.itl-r) { display: grid; grid-template-columns: minmax(140px, 1.2fr) minmax(0, 3fr) auto; gap: 10px; align-items: baseline; padding: 4px 8px; border-bottom: 1px solid #f0f0f0; font-size: 12.5px; white-space: nowrap; }
:deep(.itl-r:hover) { background: #f5f9ff; }
:deep(.itl-r-sub) { color: #6b7280; overflow: hidden; text-overflow: ellipsis; }
:deep(.itl-r-right) { font-weight: 600; }
</style>
