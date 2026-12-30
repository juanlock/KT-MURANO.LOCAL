<template>
  <div class="page">
    <!-- IT Admin -> Networks IP (2026-11-28, from HTD-IT): the networks of each location, their IP list and "Scan this network". -->
    <!-- HTD-IT table standard: HTD's columns (Network range, Usable range, Firewall, Medium...), 14 hidden; the IP list and the scan in Actions. -->
    <ItTable v-if="opts.locations" ref="tbl" :inline-url="opts.can?.manage ? 'itadmin/networks/:id/inline' : ''" :key="home ? 'home' : 'nets'" endpoint="itadmin/networks" :storage-id="home ? 'home-networks' : 'networks'"
      :title="home ? L('Home Networks', 'Redes de casa') : L('IP Networks', 'Redes IP')" :columns="columns" :params="tableParams"
      :status-toggle="opts.can?.manage ? toggleStatus : null" :quick-view="r => openForm(r)" :actions-width="118">
      <template #add>
        <button v-if="opts.can?.manage" class="itl-btn itl-btn--primary" @click="openForm()"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
      </template>
      <template #toolbar>
        <a-select v-model:value="filters.location_id" allow-clear size="small" :placeholder="L('Location', 'Ubicación')" :options="locationOptions"
          style="width: 170px" :dropdown-style="{ minWidth: '260px' }" @change="reloadTable" />
      </template>
      <template #actions="{ record }">
        <a :title="L('Edit', 'Editar')" @click="openForm(record)"><i class="fa fa-pen" /></a>
        <a class="it-act" :title="L('IP list', 'Lista de IPs')" @click="openIps(record)"><i class="fa fa-list-ol" /></a>
        <a v-if="opts.can?.scan" class="it-act" :title="L('Scan this network', 'Escanear esta red')" @click="openScan(record)"><i class="fa fa-satellite-dish" /></a>
      </template>
      <template #delete="{ record }">
        <a v-if="opts.can?.manage" class="it-act it-del" :title="L('Delete', 'Eliminar')" @click="removeNet(record)"><i class="fa fa-trash" /></a>
      </template>
    </ItTable>

    <!-- Network form: HTD-IT's sections (ip-networks/_form.blade.php) -- Network · Addressing · IPs of this network · Firewall ·
         Device linked · DHCP · Wi-Fi · Notes. -->
    <a-modal v-model:open="form.open" :title="form.id ? form.d.name || L('Edit network', 'Editar red') : L('New network', 'Nueva red')" :width="isPhone ? '100%' : 940"
      :confirm-loading="form.saving" :ok-text="L('Save', 'Guardar')" :cancel-text="L('Cancel', 'Cancelar')" :ok-button-props="{ disabled: !opts.can?.manage }" destroy-on-close @ok="saveForm">
      <ItNetFlow step="network" :record-id="form.id || null" :location-id="form.d.location_id || null" />
      <div v-if="form.id && opts.can?.manage" class="nt-merge"><a-button size="small" @click="mg.open = true"><i class="fa-solid fa-code-merge" /> {{ L('Merge a duplicate into this network', 'Fusionar un duplicado en esta red') }}</a-button></div>
      <a-form layout="vertical" class="it-form" :disabled="!opts.can?.manage">
        <section class="it-sec" style="--c: #0078d4">
          <h3><i class="fa fa-building" /> {{ L('Network', 'Red') }}</h3>
          <a-row :gutter="12">
            <a-col :xs="24" :md="8"><a-form-item :label="L('Location', 'Ubicación')" required><a-select v-model:value="form.d.location_id" :options="locationOptions" :dropdown-style="{ minWidth: '260px' }" /></a-form-item></a-col>
            <a-col :xs="24" :md="8"><a-form-item :label="L('Name', 'Nombre')" required><a-input v-model:value="form.d.name" /></a-form-item></a-col>
            <a-col :xs="12" :md="4"><a-form-item :label="L('Type', 'Tipo')" required><a-select v-model:value="form.d.type" :options="typeOptions" /></a-form-item></a-col>
            <a-col :xs="12" :md="4"><a-form-item :label="L('Status', 'Estado')"><a-select v-model:value="form.d.status" :options="[{ value: 'Active', label: L('Active', 'Activa') }, { value: 'Inactive', label: L('Inactive', 'Inactiva') }]" /></a-form-item></a-col>
            <a-col :span="24"><a-form-item :label="L('Medium', 'Medio')"><a-checkbox v-model:checked="form.d.is_wired">{{ L('Wired', 'Cable') }}</a-checkbox><a-checkbox v-model:checked="form.d.is_wifi">Wi-Fi</a-checkbox></a-form-item></a-col>
            <template v-if="form.d.type === 'LAN-HOME'">
              <a-col :xs="24" :md="8"><a-form-item :label="L('Whose home', 'De quién es la casa')"><a-select v-model:value="form.d.home_employee_id" allow-clear show-search option-filter-prop="label" :options="employeeOptions" :dropdown-style="{ minWidth: '260px' }" /></a-form-item></a-col>
              <a-col :xs="24" :md="8"><a-form-item :label="L('Home ISP', 'ISP de la casa')"><a-auto-complete v-model:value="form.d.home_isp" :options="(opts.lists?.home_isp || []).map(v => ({ value: v }))" style="width: 100%" /></a-form-item></a-col>
              <a-col :xs="24" :md="8"><a-form-item :label="L('Home phone', 'Teléfono de la casa')"><PhoneInput v-model:value="form.d.home_phone" /></a-form-item></a-col>
              <a-col :span="24"><a-form-item :label="L('Home address', 'Dirección de la casa')"><a-input v-model:value="form.d.home_address" /></a-form-item></a-col>
            </template>
          </a-row>
        </section>
        <section class="it-sec" style="--c: #8764b8">
          <h3><i class="fa fa-sitemap" /> {{ L('Addressing', 'Direccionamiento') }}</h3>
          <a-row :gutter="12">
            <a-col :xs="24" :md="8"><a-form-item :label="L('Network address / prefix (e.g. 192.168.1.0/24)', 'Dirección de red / prefijo (ej. 192.168.1.0/24)')" required><a-input v-model:value="form.d.network" class="it-mono" @change="calc" /></a-form-item></a-col>
            <a-col :xs="12" :md="4"><a-form-item :label="L('Gateway', 'Puerta de enlace')"><a-input v-model:value="form.d.gateway" class="it-mono" /></a-form-item></a-col>
            <a-col :xs="12" :md="4"><a-form-item label="VLAN"><a-input v-model:value="form.d.vlan" /></a-form-item></a-col>
            <a-col :xs="12" :md="4"><a-form-item label="DNS 1"><a-input v-model:value="form.d.dns1" class="it-mono" /></a-form-item></a-col>
            <a-col :xs="12" :md="4"><a-form-item label="DNS 2"><a-input v-model:value="form.d.dns2" class="it-mono" /></a-form-item></a-col>
          </a-row>
          <div v-if="form.calc?.ok" class="it-calc">
            <span>{{ L('Mask', 'Máscara') }} <b>{{ form.calc.mask }}</b></span><span>{{ L('Usable range', 'Rango utilizable') }} <b>{{ form.calc.first }} – {{ form.calc.last }}</b></span>
            <span>Broadcast <b>{{ form.calc.broadcast }}</b></span><span>{{ L('Usable', 'Utilizables') }} <b>{{ form.calc.usable }}</b></span><span>{{ L('Class', 'Clase') }} {{ form.calc.class }}{{ form.calc.private ? ' · ' + L('private', 'privada') : '' }}</span>
          </div>
        </section>
        <section v-if="form.id" class="it-sec" style="--c: #038387">
          <h3><i class="fa fa-list-ol" /> {{ L('IPs of this network', 'IPs de esta red') }}</h3>
          <a-button size="small" @click="openIps({ id: form.id, location_id: form.d.location_id })"><i class="fa fa-list-ol" />&nbsp;{{ L('Open the IP list', 'Abrir la lista de IPs') }}</a-button>
        </section>
        <section class="it-sec" style="--c: #d13438">
          <h3><i class="fa fa-shield-halved" /> Firewall</h3>
          <a-row :gutter="12">
            <a-col :xs="24" :md="8"><a-form-item label="Firewall"><a-select v-model:value="form.d.linked_asset_id" allow-clear show-search option-filter-prop="label" :options="deviceOptions(['Firewall'])" :dropdown-style="{ minWidth: '260px' }" /></a-form-item></a-col>
            <a-col v-if="form.d.type === 'WAN'" :xs="24" :md="10"><a-form-item :label="L('ISP connection', 'Conexión ISP')"><a-select v-model:value="form.d.isp_id" allow-clear :options="ispOptions" :dropdown-style="{ minWidth: '260px' }" /></a-form-item></a-col>
            <a-col v-else :xs="24" :md="16">
              <a-form-item :label="L('Internet access', 'Acceso a internet')">
                <a-radio-group v-model:value="form.d.isp_mode" :disabled="!form.d.linked_asset_id">
                  <a-radio value="all">{{ L('All the firewall\'s ISPs', 'Todos los ISP del firewall') }}</a-radio>
                  <a-radio value="one">{{ L('One ISP:', 'Un ISP:') }}</a-radio>
                  <a-radio value="none"><i class="fa fa-ban" /> {{ L('No internet', 'Sin internet') }}</a-radio>
                </a-radio-group>
                <a-select v-if="form.d.isp_mode === 'one'" v-model:value="form.d.isp_id" allow-clear :options="ispOptions" :placeholder="L('Pick', 'Elegir')" style="width: 240px; margin-top: 6px" :dropdown-style="{ minWidth: '260px' }" />
              </a-form-item>
            </a-col>
          </a-row>
        </section>
        <section class="it-sec" style="--c: #5c2d91">
          <h3><i class="fa fa-microchip" /> {{ form.d.type === 'LAN-HOME' ? L('Home router', 'Router de la casa') : L('Device linked', 'Equipo vinculado') }}
            <small>{{ L('who configures this network — empty = the firewall', 'quién configura esta red — vacío = el firewall') }}</small></h3>
          <a-row :gutter="12">
            <a-col :xs="24" :md="8"><a-form-item :label="L('Device', 'Equipo')"><a-select v-model:value="form.d.managed_by_asset_id" allow-clear show-search option-filter-prop="label" :options="deviceOptions()" :dropdown-style="{ minWidth: '260px' }" /></a-form-item></a-col>
          </a-row>
        </section>
        <section class="it-sec" style="--c: #107c10">
          <h3><i class="fa fa-arrows-rotate" /> DHCP</h3>
          <a-row :gutter="12">
            <a-col :xs="8" :md="3"><a-form-item label="DHCP"><a-switch v-model:checked="form.d.dhcp_enabled" /></a-form-item></a-col>
            <template v-if="form.d.dhcp_enabled">
              <a-col :xs="16" :md="6"><a-form-item :label="L('DHCP server', 'Servidor DHCP')"><a-select v-model:value="form.d.dhcp_server_asset_id" allow-clear show-search option-filter-prop="label" :options="deviceOptions()" :placeholder="L('— Not set —', '— Sin definir —')" :dropdown-style="{ minWidth: '260px' }" /></a-form-item></a-col>
              <a-col :xs="12" :md="5"><a-form-item :label="L('Range start', 'Inicio del rango')"><a-input v-model:value="form.d.dhcp_start" class="it-mono" /></a-form-item></a-col>
              <a-col :xs="12" :md="5"><a-form-item :label="L('Range end', 'Fin del rango')"><a-input v-model:value="form.d.dhcp_end" class="it-mono" /></a-form-item></a-col>
              <a-col :xs="24" :md="5"><a-form-item :label="L('Options', 'Opciones')"><a-input v-model:value="form.d.dhcp_options" /></a-form-item></a-col>
            </template>
          </a-row>
        </section>
        <section v-if="form.d.is_wifi" class="it-sec" style="--c: #ca5010">
          <h3><i class="fa fa-wifi" /> Wi-Fi</h3>
          <a-row v-for="b in ['24', '5', '6']" :key="b" :gutter="12" align="middle" class="it-band">
            <a-col :span="5"><a-checkbox v-model:checked="form.d['wifi' + b + '_enabled']">{{ b === '24' ? '2.4' : b }} GHz</a-checkbox></a-col>
            <a-col :span="9"><a-input v-model:value="form.d['wifi' + b + '_ssid']" placeholder="SSID" :disabled="!form.d['wifi' + b + '_enabled']" /></a-col>
            <a-col :span="10"><a-input-password v-model:value="form.d['wifi' + b + '_password']" :placeholder="form.has['wifi' + b] ? L('(saved — leave empty to keep)', '(guardada — vacío = no cambia)') : L('Password', 'Contraseña')" :disabled="!form.d['wifi' + b + '_enabled']" /></a-col>
          </a-row>
        </section>
        <section class="it-sec" style="--c: #475569">
          <h3><i class="fa fa-note-sticky" /> {{ L('Notes', 'Notas') }}</h3>
          <a-textarea v-model:value="form.d.notes" :rows="3" />
        </section>
      </a-form>
    </a-modal>

    <!-- IP list -->
    <a-drawer v-model:open="ips.open" :width="isPhone ? '100%' : '60%'" :title="ips.data ? `${ips.data.network.name} · ${ips.data.network.network_address}/${ips.data.network.cidr}` : ''" destroy-on-close>
      <a-spin :spinning="ips.loading">
        <template v-if="ips.data">
          <div class="it-iptools">
            <a-radio-group v-model:value="ips.show" size="small" button-style="solid">
              <a-radio-button value="all">{{ L('All', 'Todas') }} ({{ ips.data.rows.length }})</a-radio-button>
              <a-radio-button value="used">{{ L('Assigned', 'Asignadas') }} ({{ ips.data.used }})</a-radio-button>
              <a-radio-button value="free">{{ L('Free', 'Libres') }} ({{ ips.data.rows.length - ips.data.used }})</a-radio-button>
            </a-radio-group>
            <a-tag v-if="ips.data.duplicates" color="red">{{ ips.data.duplicates }} {{ L('duplicated', 'duplicadas') }}</a-tag>
            <a-input v-model:value="ips.search" size="small" allow-clear :placeholder="L('Search IP or device', 'Buscar IP o equipo')" style="width: 220px" />
            <!-- HTD-IT v353: tick devices, the gateway or free IPs and watch them -->
            <a-button v-if="opts.can?.manage" size="small" type="primary" :disabled="!ips.sel.length" :loading="ips.adding" @click="addToMonitor"><i class="fa fa-heart-pulse" />&nbsp;{{ L('Add to Monitor', 'Agregar al monitor') }} ({{ ips.sel.length }})</a-button>
            <a-button v-if="opts.can?.scan" size="small" @click="openScan(ips.row)"><ScanOutlined /> {{ L('Scan this network', 'Escanear esta red') }}</a-button>
            <a-dropdown :trigger="['click']">
              <a-button size="small"><i class="fa fa-file-export" />&nbsp;{{ L('Export', 'Exportar') }} ▾</a-button>
              <template #overlay>
                <a-menu @click="({ key }) => exportIps(key)">
                  <a-menu-item key="xlsx">Excel (.xlsx)</a-menu-item>
                  <a-menu-item key="pdf">PDF</a-menu-item>
                </a-menu>
              </template>
            </a-dropdown>
          </div>
          <a-table class="it-tbl" :data-source="ipRows" :columns="ipCols" size="small" row-key="ip" :row-selection="ipSelection" :pagination="{ pageSize: 50, size: 'small' }">
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'ip'">
                <span class="it-mono">{{ record.ip }}</span>
                <a-tag v-if="record.gateway" color="blue" class="it-mini">GW</a-tag><a-tag v-if="record.dhcp" class="it-mini">DHCP</a-tag>
                <a-tag v-if="record.monitored" color="cyan" class="it-mini">{{ L('Monitored', 'Monitoreada') }}</a-tag>
              </template>
              <template v-else-if="column.key === 'holder'">
                <div v-for="h in record.holders" :key="h.asset_id + h.iface" :class="{ 'it-dup': record.holders.length > 1 }">
                  <b>{{ h.tag }}</b> <span class="it-muted">{{ h.type }} · {{ h.iface }}{{ h.hostname ? ' · ' + h.hostname : '' }}</span>
                  <a v-if="opts.can?.manage" class="it-x" :title="L('Take off this IP', 'Quitar de esta IP')" @click="unassign(record, h)">✕</a>
                </div>
                <a v-if="!record.holders.length && opts.can?.manage" class="it-muted" @click="assignOpen(record)">+ {{ L('assign', 'asignar') }}</a>
              </template>
              <template v-else-if="column.key === 'seen'">{{ record.last_seen ? dateTime(record.last_seen) : '' }}</template>
              <template v-else-if="column.key === 'hist'">
                <a v-if="record.has_history" @click="history(record)"><HistoryOutlined /></a>
              </template>
            </template>
          </a-table>
        </template>
      </a-spin>
    </a-drawer>

    <a-modal v-model:open="assign.open" :title="L('Assign ', 'Asignar ') + assign.ip" :ok-text="L('Assign', 'Asignar')" :confirm-loading="assign.saving" @ok="assignSave">
      <a-form layout="vertical">
        <a-form-item :label="L('Device', 'Equipo')"><a-select v-model:value="assign.asset_id" show-search option-filter-prop="label" :options="assignDevices" /></a-form-item>
        <a-form-item :label="L('Interface', 'Interfaz')"><a-select v-model:value="assign.iface" :options="ifaceOptions" /></a-form-item>
      </a-form>
    </a-modal>

    <a-modal v-model:open="hist.open" :title="L('History of ', 'Historial de ') + hist.ip" :footer="null" width="760px">
      <a-table class="it-tbl" :data-source="hist.rows" :columns="histCols" size="small" :pagination="false" row-key="first_at">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'event'"><a-tag :color="{ assigned: 'green', removed: 'red', seen: 'blue' }[record.event]">{{ eventName(record.event) }}</a-tag></template>
          <template v-else-if="column.key === 'when'">{{ dateTime(record.last_at) }}<span v-if="record.times_seen > 1" class="it-muted"> · {{ record.times_seen }}×</span></template>
        </template>
      </a-table>
    </a-modal>

    <ItScanModal v-model:open="scan.open" :network="scan.network" @done="reloadTable()" />
  </div>
    <ItMergeModal v-model:open="mg.open" kind="networks" :id="form.id || null" @merged="() => { form.open = false; reloadTable(); }" />
</template>

<script setup>
import './itLook.css';
/**
 * Networks IP (itadmin/networks, ItAdminController): list, form with the live subnet calculator, the IP list (assign / take off,
 * each IP's history) and the scan (ItScanModal). The acting company only.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import { HistoryOutlined, ScanOutlined } from '@ant-design/icons-vue';
import '@fortawesome/fontawesome-free/css/all.min.css';
import ItTable from './components/ItTable.vue';
import ItMergeModal from './components/ItMergeModal.vue';
import ItNetFlow from './components/ItNetFlow.vue';
import { markFrameSaved } from './components/frameModal';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useIsPhone } from '../../lib/useIsPhone';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import ItScanModal from './ItScanModal.vue';

const L = useTr();
const { dateTime } = useFormat();
const isPhone = useIsPhone();
const route = useRoute();
// Home Networks (HTD-IT's menu, 2026-11-29) = this screen on the LAN-HOME networks: whose home, address, ISP.
const home = computed(() => !!route.meta.home);
useBarTitle(() => (home.value ? L('Home Networks', 'Redes de casa') : L('Networks IP', 'Redes IP')));
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };

const filters = reactive({ location_id: route.query.location_id ? Number(route.query.location_id) : undefined, type: undefined });
const tbl = ref(null);
const tableParams = () => ({ itt: 1, ...filters, type: home.value ? 'LAN-HOME' : filters.type, exclude_home: home.value ? undefined : 1 });
const reloadTable = () => tbl.value?.reload();
const mg = reactive({ open: false });
const toggleStatus = (r, on) => http.put(`itadmin/networks/${r.id}/status`, { active: on ? 1 : 0 });
const opts = ref({});
const assetsAll = ref([]);

// HTD-IT's columns (ip-networks/index.blade.php) in its order; "~" = hidden. Home Networks adds whose home first.
const ISP_MODE = { all: ['All the firewall\'s ISPs', 'Todos los ISP del firewall'], one: ['One ISP', 'Un ISP'], none: ['No internet', 'Sin internet'] };
const columns = computed(() => [
  { key: 'name', title: L('Name', 'Nombre'), core: true, editable: { field: 'name' } },
  ...(home.value ? [{ key: 'home_employee', title: L('Home of', 'Casa de') }, { key: 'home_isp', title: L('Home ISP', 'ISP de la casa') }, { key: 'home_address', title: L('Home address', 'Dirección de la casa'), hidden: true }] : []),
  { key: 'location', title: L('Location', 'Ubicación') },
  { key: 'range', title: L('Network range', 'Rango de red'), code: true },
  { key: 'usable_range', title: L('Usable range', 'Rango utilizable'), code: true, filter: false, sorter: false },
  { key: 'gateway', title: L('Gateway', 'Puerta de enlace'), code: true, editable: { field: 'gateway' } },
  { key: 'vlan', title: 'VLAN', editable: { field: 'vlan' } },
  { key: 'dhcp_enabled', title: 'DHCP', type: 'bool', editable: { field: 'dhcp_enabled', type: 'select', options: [{ value: 1, label: L('Yes', 'Sí') }, { value: 0, label: 'No' }] } },
  { key: 'firewall', title: 'Firewall', editable: { field: 'linked_asset_id', type: 'select', options: () => http.get('itadmin/assets', { limit: -1 }).then(p => sortByLabel((p.assets || []).map(a => ({ value: a.id, label: [a.asset_tag, a.type].filter(Boolean).join(' · ') })))) } },
  { key: 'type', title: L('Type', 'Tipo'), editable: { field: 'type', type: 'select', options: ['LAN', 'WAN', 'GUEST', 'LAN-HOME', 'VPN'].map(v => ({ value: v, label: v })) } },
  { key: 'medium', title: L('Medium', 'Medio'), format: r => [r.is_wired ? L('Wired', 'Cable') : '', r.is_wifi ? 'Wi-Fi' : ''].filter(Boolean).join(' + ') },
  { key: 'network_address', title: L('Network address', 'Dirección de red'), hidden: true, code: true },
  { key: 'cidr', title: L('Prefix (CIDR)', 'Prefijo (CIDR)'), hidden: true, type: 'num' },
  { key: 'dhcp_start', title: L('DHCP start', 'Inicio DHCP'), hidden: true, code: true },
  { key: 'dhcp_end', title: L('DHCP end', 'Fin DHCP'), hidden: true, code: true },
  { key: 'dhcp_options', title: L('DHCP options', 'Opciones DHCP'), hidden: true },
  { key: 'dhcp_server', title: L('DHCP server', 'Servidor DHCP'), hidden: true },
  { key: 'managed_by', title: L('Device linked', 'Equipo vinculado'), hidden: true },
  { key: 'isp', title: L('ISP connection', 'Conexión ISP'), hidden: true },
  { key: 'isp_mode', title: L('Internet access', 'Acceso a internet'), hidden: true, format: r => (r.isp_mode ? L(...ISP_MODE[r.isp_mode]) : '') },
  { key: 'is_wired', title: L('Wired', 'Cable'), hidden: true, type: 'bool' },
  { key: 'is_wifi', title: 'Wi-Fi', hidden: true, type: 'bool' },
  { key: 'notes', title: L('Notes', 'Notas'), hidden: true },
  { key: 'source_note', title: L('Source', 'Origen'), hidden: true },
  { key: 'created_at', title: L('Created', 'Creado'), hidden: true, type: 'date', code: true, format: r => (r.created_at ? dateTime(r.created_at) : '') },
]);
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const typeOptions = computed(() => (opts.value.network_types || []).map(t => ({ value: t, label: t })));
const ispOptions = computed(() => sortByLabel((opts.value.isps || []).filter(i => !form.d.location_id || i.location_id === form.d.location_id).map(i => ({ value: i.id, label: i.name }))));
const employeeOptions = computed(() => sortByLabel((opts.value.employees || []).map(e => ({ value: e.id, label: e.name }))));
const deviceOptions = (types = ['Firewall', 'Router', 'Switch', 'Access Point', 'Server']) => sortByLabel(assetsAll.value.filter(a => !form.d.location_id || a.location_id === form.d.location_id)
  .filter(a => types.includes(a.type)).map(a => ({ value: a.id, label: `${a.asset_tag} (${a.type})` })));

async function loadOptions() {
  try {
    opts.value = await http.get('itadmin/options');
    assetsAll.value = (await http.get('itadmin/assets', { limit: -1 })).assets || [];
  } catch (e) { message.error(errorOf(e)); }
}

// ---- form
const blank = () => ({ name: '', location_id: filters.location_id, network: '', type: home.value ? 'LAN-HOME' : 'LAN', is_wired: true, is_wifi: false, vlan: '', gateway: '', dns1: '', dns2: '',
  dhcp_enabled: false, dhcp_start: '', dhcp_end: '', dhcp_options: '', dhcp_server_asset_id: null, linked_asset_id: null, managed_by_asset_id: null, isp_mode: 'all', notes: '', status: 'Active',
  isp_id: null, home_employee_id: null, home_address: '', home_phone: '', home_isp: '',
  wifi24_enabled: false, wifi24_ssid: '', wifi24_password: '', wifi5_enabled: false, wifi5_ssid: '', wifi5_password: '', wifi6_enabled: false, wifi6_ssid: '', wifi6_password: '' });
const form = reactive({ open: false, id: null, saving: false, d: blank(), calc: null, has: {} });
async function openForm(r) {
  form.id = r?.id || null;
  form.d = blank();
  form.has = {};
  form.calc = null;
  if (r) {
    const { network: n } = await http.get(`itadmin/networks/${r.id}`);
    Object.keys(form.d).forEach(k => { if (n[k] !== undefined && n[k] !== null) form.d[k] = typeof form.d[k] === 'boolean' ? !!n[k] : n[k]; });
    form.d.network = `${n.network_address}/${n.cidr}`;
    ['24', '5', '6'].forEach(b => { form.has['wifi' + b] = n[`wifi${b}_has_password`]; form.d[`wifi${b}_password`] = ''; });
    calc();
  }
  form.open = true;
}
let calcT;
function calc() {
  clearTimeout(calcT);
  calcT = setTimeout(async () => { form.calc = form.d.network ? await http.get('itadmin/networks-calc', { network: form.d.network }).catch(() => null) : null; }, 300);
}
async function saveForm() {
  form.saving = true;
  try {
    if (form.id) await http.put(`itadmin/networks/${form.id}`, form.d); else await http.post('itadmin/networks', form.d);
    message.success(L('Saved', 'Guardado'));
    form.open = false;
    markFrameSaved();
    reloadTable();
    loadOptions();
  } catch (e) { message.error(errorOf(e)); } finally { form.saving = false; }
}

// ---- IP list
const ips = reactive({ open: false, loading: false, data: null, row: null, show: 'all', search: '', sel: [], adding: false });
async function openIps(r) {
  ips.open = true;
  ips.row = r;
  ips.sel = [];
  ips.loading = true;
  try { ips.data = await http.get(`itadmin/networks/${r.id}/ips`); } catch (e) { message.error(errorOf(e)); ips.open = false; } finally { ips.loading = false; }
}
const ipRows = computed(() => {
  const s = ips.search.trim().toLowerCase();
  return (ips.data?.rows || []).filter(r => (ips.show === 'all' || (ips.show === 'used' ? r.holders.length : !r.holders.length))
    && (!s || r.ip.includes(s) || r.holders.some(h => (h.tag + ' ' + (h.hostname || '')).toLowerCase().includes(s))));
});
const ipSelection = computed(() => (opts.value.can?.manage ? { selectedRowKeys: ips.sel, onChange: k => { ips.sel = k; }, getCheckboxProps: r => ({ disabled: !!r.monitored }) } : null));
async function addToMonitor() {
  ips.adding = true;
  try {
    const items = (ips.data?.rows || []).filter(r => ips.sel.includes(r.ip)).map(r => ({ ip: r.ip, asset_id: r.holders[0]?.asset_id || null }));
    const x = await http.post('itadmin/monitoring/hosts/from-ips', { network_id: ips.row.id, items });
    message.success(L(`${x.added} added to the monitor`, `${x.added} agregadas al monitor`) + (x.skipped ? L(` · ${x.skipped} already there`, ` · ${x.skipped} ya estaban`) : ''));
    if (!x.agent) message.warning(L('This location has no monitoring agent yet: install it in Monitoring -> Setup, or these checks will not run.', 'Esta ubicación todavía no tiene agente de monitoreo: instálalo en Monitoreo -> Configuración, o estos chequeos no correrán.'), 10);
    await openIps(ips.row);
  } catch (e) { message.error(errorOf(e)); } finally { ips.adding = false; }
}
const ipCols = computed(() => [
  { title: 'IP', key: 'ip', width: 230 }, { title: L('Device', 'Equipo'), key: 'holder' },
  { title: L('Last seen by a scan', 'Visto por un escaneo'), key: 'seen', width: 170 }, { title: '', key: 'hist', width: 40 },
]);
const assign = reactive({ open: false, ip: '', asset_id: null, iface: 'lan', saving: false });
const ifaceOptions = computed(() => [['lan', 'LAN'], ['wifi', 'Wi-Fi'], ['wan', 'WAN / ISP'], ['mgmt', 'MGMT']].map(([v, l]) => ({ value: v, label: l })));
const assignDevices = computed(() => sortByLabel(assetsAll.value.filter(a => a.location_id === ips.row?.location_id).map(a => ({ value: a.id, label: `${a.asset_tag} (${a.type})` }))));
function assignOpen(r) {
  Object.assign(assign, { open: true, ip: r.ip, asset_id: null, iface: (ips.data.network.kinds || ['lan'])[0] || 'lan' });
}
async function assignSave() {
  assign.saving = true;
  try {
    await http.post(`itadmin/networks/${ips.row.id}/ips/assign`, { ip: assign.ip, asset_id: assign.asset_id, iface: assign.iface });
    assign.open = false;
    await openIps(ips.row);
    reloadTable();
  } catch (e) { message.error(errorOf(e)); } finally { assign.saving = false; }
}
function unassign(r, h) {
  Modal.confirm({ title: L(`Take ${h.tag} off ${r.ip}?`, `¿Quitar ${h.tag} de ${r.ip}?`), okText: L('Yes', 'Sí'), cancelText: L('No', 'No'), async onOk() {
    try { await http.post(`itadmin/networks/${ips.row.id}/ips/unassign`, { ip: r.ip, asset_id: h.asset_id }); await openIps(ips.row); reloadTable(); } catch (e) { message.error(errorOf(e)); }
  } });
}
const hist = reactive({ open: false, ip: '', rows: [] });
async function history(r) {
  hist.ip = r.ip;
  hist.rows = (await http.get(`itadmin/networks/${ips.row.id}/ips/history`, { ip: r.ip })).rows || [];
  hist.open = true;
}
const eventName = e => ({ assigned: L('Assigned', 'Asignada'), removed: L('Removed', 'Quitada'), seen: L('Seen', 'Vista') }[e] || e);
const histCols = computed(() => [
  { title: L('Event', 'Evento'), key: 'event', width: 100 }, { title: L('Device', 'Equipo'), dataIndex: 'asset_tag', key: 'tag' },
  { title: 'Hostname', dataIndex: 'hostname', key: 'host' }, { title: 'MAC', dataIndex: 'mac', key: 'mac' },
  { title: L('Source', 'Origen'), dataIndex: 'source', key: 'src' }, { title: L('When', 'Cuándo'), key: 'when', width: 170 },
]);

function removeNet(r) {
  Modal.confirm({ title: L(`Delete ${r.name}?`, `¿Eliminar ${r.name}?`), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
    try { await http.delete(`itadmin/networks/${r.id}`); reloadTable(); loadOptions(); } catch (e) { message.error(errorOf(e)); }
  } });
}
// The IP list as HTD-IT's export (ip-networks/ips_pdf): every IP shown with its holders.
async function exportIps(kind) {
  const n = ips.data.network;
  const name = `${n.name} ${n.network_address}-${n.cidr}`.replace(/[^\w\- ]+/g, '');
  const head = ['IP', L('Device', 'Equipo'), L('Type', 'Tipo'), L('Interface', 'Interfaz'), 'Hostname', L('Last seen', 'Visto')];
  const body = ipRows.value.flatMap(r => (r.holders.length ? r.holders : [{}]).map(h => [r.ip + (r.gateway ? ' (GW)' : ''), h.tag || '', h.type || '', h.iface || '', h.hostname || '', r.last_seen ? dateTime(r.last_seen) : '']));
  if (kind === 'xlsx') {
    const XLSX = await import('xlsx');
    const ws = XLSX.utils.aoa_to_sheet([head, ...body]);
    const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, ws, 'IPs');
    XLSX.writeFile(wb, `${name}.xlsx`);
  } else {
    const { jsPDF } = await import('jspdf');
    const { default: autoTable } = await import('jspdf-autotable');
    const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'letter' });
    doc.setFontSize(12); doc.text(`${n.name} · ${n.network_address}/${n.cidr}`, 40, 36);
    autoTable(doc, { head: [head], body, startY: 48, styles: { fontSize: 8, cellPadding: 3 }, headStyles: { fillColor: [0, 120, 212] } });
    doc.save(`${name}.pdf`);
  }
}

// ---- scan
const scan = reactive({ open: false, network: null });
function openScan(r) { scan.network = r; scan.open = true; }

onMounted(async () => { await loadOptions(); if (Number(route.query.open)) openForm({ id: Number(route.query.open) }); else if (route.query.new) { await openForm(null); if (Number(route.query.location_id)) form.d.location_id = Number(route.query.location_id); } });
</script>

<style scoped>
.nt-merge { display: flex; justify-content: flex-end; margin: -4px 0 6px; }
.it-muted { color: #6b7280; font-size: 12px; }
.it-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.it-calc { display: flex; flex-wrap: wrap; gap: 6px 16px; background: #f0f7ff; border: 1px solid #cfe3ff; border-radius: 6px; padding: 6px 10px; margin: -6px 0 10px; font-size: 12px; }
.it-sub { font-weight: 700; margin: 4px 0 6px; }
.it-iptools { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 8px; }
.it-mini { font-size: 10px; line-height: 16px; padding: 0 4px; margin-left: 4px; }
.it-dup { color: #a4262c; }
.it-x { margin-left: 6px; color: #9ca3af; }
.it-x:hover { color: #d13438; }
.it-form :deep(.ant-form-item) { margin-bottom: 8px; }
.it-sec { border-left: 3px solid var(--c); padding: 2px 0 4px 10px; margin-bottom: 10px; }
.it-sec h3 { font-size: 14px; font-weight: 700; color: var(--c); margin: 0 0 6px; display: flex; align-items: center; gap: 6px; }
.it-sec h3 small { font-weight: 400; color: #64748b; }
.it-band { margin-bottom: 6px; }
.it-act { margin-left: 8px; }
.it-del { color: #d13438; }
</style>
