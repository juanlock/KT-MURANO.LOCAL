<template>
  <div class="page">
    <!-- IT Admin phase 2 (2026-11-29): providers, rooms, ISP connections, VPN tunnels / users, IT services -- the list and the record on the right. -->
    <div v-if="kind === 'services'" class="ct-areas">
      <router-link v-for="a in areaTabs" :key="a.key" :to="a.key ? `/itadmin/services/${a.key}` : '/itadmin/services'" class="ct-area" :class="{ on: (area || '') === a.key }">
        {{ a.label }} <b>{{ a.count }}</b>
      </router-link>
    </div>
    <div v-if="kind === 'vpn' || kind === 'vpn-users'" class="ct-areas">
      <router-link to="/itadmin/vpn" class="ct-area" :class="{ on: kind === 'vpn' }">{{ L('Site-to-site tunnels', 'Túneles entre sedes') }}</router-link>
      <router-link to="/itadmin/vpn-users" class="ct-area" :class="{ on: kind === 'vpn-users' }">{{ L('Client VPN users', 'Usuarios de VPN') }}</router-link>
    </div>
    <a-row :gutter="12">
      <a-col :span="24" :class="{ 'ct-cardsmode': cfg.cards && view === 'cards' }">
        <!-- HTD-IT's ISP page, one location chosen: how it is connected (counts, each a link) + Full map -->
        <div v-if="kind === 'isp' && chain" class="ct-chain">
          <span class="ct-chain-h"><i class="fa-solid fa-diagram-project" /> {{ L('How', 'Cómo está conectada') }} <b>{{ chain.location }}</b> {{ L('is connected', '') }}</span>
          <template v-for="(st, i) in chainSteps" :key="st.k">
            <i v-if="i" class="fa-solid fa-arrow-right ct-chain-arrow" />
            <router-link :to="st.to" class="ct-chain-step" :class="{ zero: !chain[st.k] }"><i :class="st.icon" /> <b>{{ chain[st.k] }}</b> {{ st.label }}</router-link>
          </template>
          <router-link :to="`/itadmin/locations/${filters.location_id}#ls=netmap`" class="itl-btn ct-chain-map"><i class="fa-solid fa-map" /> {{ L('Full map', 'Mapa completo') }}</router-link>
        </div>
        <!-- HTD-IT table standard (ItTable): Status switch + Actions first, filters = columns, hidden columns, group, sort, export. -->
        <ItTable ref="tbl" :key="kind + area + (multi ? 'm' : '')" :endpoint="`itadmin/c/${kind}`" :storage-id="`cat-${kind}${multi ? '-multi' : ''}`" :title="multi ? L('Providers Multi-Location', 'Proveedores multi-ubicación') : L(...cfg.title)" :columns="columns"
          :params="tableParams" :has-status="hasStatus" :status-toggle="hasStatus && opts.can?.manage ? toggleStatus : null"
          :quick-view="quickView" :row-key="cfg.rowKey || 'id'" :inline-url="opts.can?.manage ? `itadmin/c/${kind}/:id/inline` : ''" :export-name="L(...cfg.title)" @loaded="p => (payload = p)">
          <template #add>
            <button v-if="opts.can?.manage" class="itl-btn itl-btn--primary" @click="openForm()"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
            <!-- Purchases: upload an Amazon Business order report (checked first, then imported) -->
            <button v-if="kind === 'purchases' && opts.can?.manage" class="itl-btn" @click="up.open = true"><i class="fa-solid fa-file-csv" /> {{ L('Upload CSV', 'Subir CSV') }}</button>
          </template>
          <template #toolbar>
            <!-- Applications: [Cards] [List] (HTD-IT; Cards by default, remembered) -->
            <span v-if="cfg.cards" class="ct-view">
              <button type="button" :class="{ on: view === 'cards' }" @click="setView('cards')"><i class="fa-solid fa-grip" /> Cards</button>
              <button type="button" :class="{ on: view === 'list' }" @click="setView('list')"><i class="fa-solid fa-list" /> {{ L('List', 'Lista') }}</button>
            </span>
            <template v-if="kind === 'purchases'">
              <a-select v-model:value="pf.pstate" allow-clear size="small" :placeholder="L('State', 'Estado')" style="width: 140px" @change="reloadTable"
                :options="[{ value: 'pending', label: L('Pending', 'Pendiente') }, { value: 'assets', label: L('Assets', 'Equipos') }, { value: 'non_inventory', label: L('Non-inventory', 'No inventariable') }]" />
              <a-select v-model:value="pf.pkind" allow-clear size="small" :placeholder="L('Kind', 'Tipo')" style="width: 190px" @change="reloadTable"
                :options="[{ value: 'devices', label: L('Devices', 'Equipos') }, { value: 'other', label: L('Accessories & supplies', 'Accesorios e insumos') }]" />
            </template>
            <a-select v-if="kind !== 'providers'" v-model:value="filters.location_id" allow-clear size="small" :placeholder="L('Location', 'Ubicación')"
              :options="locationOptions" style="width: 170px" :dropdown-style="{ minWidth: '260px' }" @change="reloadTable" />
          </template>
          <template #actions="{ record }">
            <!-- Purchases (HTD-IT): ＋ Asset · 🔗 Link (while units are left) · ⊘ Non-inventory (pending, none linked) · ↺ Pending -->
            <template v-if="kind === 'purchases' && opts.can?.manage">
              <a v-if="record.state !== 'non_inventory' && (record.assets?.length || 0) < (record.quantity || 1)" class="ct-pur-new" :title="L('Convert into an asset (prefilled)', 'Convertir en equipo (precargado)')" @click="purNew(record)"><i class="fa-solid fa-plus" /></a>
              <a class="ct-pur-link" :title="L('Link to an existing asset', 'Ligar a un equipo existente')" @click="purLink(record)"><i class="fa-solid fa-link" /></a>
              <a v-if="record.state === 'pending' && !record.assets?.length" class="ct-pur-skip" :title="L('Non-inventory: bought, not tracked as an asset', 'No inventariable: comprado, no se controla como equipo')" @click="purState(record, 'non_inventory')"><i class="fa-solid fa-ban" /></a>
              <a v-if="record.state === 'non_inventory'" :title="L('Back to pending', 'Volver a pendiente')" @click="purState(record, 'pending')"><i class="fa-solid fa-rotate-left" /></a>
            </template>
            <a :title="L('Edit', 'Editar')" @click="openForm(record)"><i class="fa fa-pen" /></a>
          </template>
          <template #delete="{ record }">
            <a v-if="opts.can?.manage" class="ct-del" :title="L('Delete', 'Eliminar')" @click="remove(record)"><i class="fa fa-trash" /></a>
          </template>
        </ItTable>
        <ItMergeModal v-model:open="mg.open" :kind="kind" :id="form.id || null" @merged="onMerged" />
        <ItAppCards v-if="cfg.cards && view === 'cards'" :rows="payload?.rows || []" :can-add="!!opts.can?.manage" @edit="openForm" @add="openForm()" />
      </a-col>

      <!-- The record opens in a modal over the full-width list (HTD-IT: the list never shrinks). -->
      <a-modal v-model:open="form.open" :width="isPhone ? '100%' : 980" :footer="null" :closable="false" destroy-on-close :body-style="{ padding: 0 }">
        <div class="ct-panel">
          <div class="ct-ptitle">
            <b>{{ form.id ? (form.d.name || form.d.username || form.d.license_code || form.d.product || form.d.title) : L('New', 'Nuevo') + ' · ' + L(...cfg.title) }}</b>
            <a-space>
              <a-button v-if="form.id && opts.can?.manage && MERGE_KINDS.includes(kind)" size="small" :title="L('Merge a duplicate into this record', 'Fusionar un duplicado en este registro')" @click="mg.open = true"><i class="fa-solid fa-code-merge" /> {{ L('Merge', 'Fusionar') }}</a-button>
              <a-button v-if="form.id && opts.can?.manage" danger size="small" @click="remove()"><DeleteOutlined /></a-button>
              <a-button v-if="opts.can?.manage" type="primary" size="small" :loading="form.saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
              <a-button size="small" @click="form.open = false">✕</a-button>
            </a-space>
          </div>
          <div v-if="kind === 'applications' && form.id" class="ct-logobox">
            <img v-if="form.logo" :src="form.logo" alt="" />
            <a-upload v-if="opts.can?.manage" :show-upload-list="false" accept="image/*" :before-upload="uploadLogo">
              <a-button size="small">{{ form.logo ? L('Change logo', 'Cambiar logo') : L('Upload logo', 'Subir logo') }}</a-button>
            </a-upload>
          </div>
          <!-- New service with a provider: the services it already has (HTD-IT 2026-12-18) -- open one instead of a duplicate -->
          <div v-if="kind === 'services' && !form.id && existing.length" class="ct-existing">
            <div class="ct-existing-h"><i class="fa-solid fa-circle-info" /> {{ L(`This provider already has ${existing.length} service(s) -- check before creating a duplicate (open one to extend it instead).`, `Este proveedor ya tiene ${existing.length} servicio(s) -- revisa antes de crear un duplicado (abre uno para ampliarlo).`) }}</div>
            <a v-for="x in existing" :key="x.id" class="ct-existing-row" :class="{ off: x.status === 'Inactive' }" @click="openForm(x)">
              <b>{{ x.name }}</b> <span class="ct-muted">{{ x.category || L('Service', 'Servicio') }}</span>
              <span class="ct-existing-loc">{{ x.location || L('All locations', 'Todas las ubicaciones') }}</span>
              <span v-if="x.status === 'Inactive'" class="ct-existing-offt">{{ L('inactive', 'inactivo') }}</span>
            </a>
          </div>
          <ItIspForm v-if="kind === 'isp'" :cfg="cfg" :form="form" :opts="opts" :options-for="optionsFor" :can-manage="!!opts.can?.manage" @save="save" />
          <!-- IT Services: every section is a tab of one form, one Save (HTD-IT v324, 2026-12-22) -->
          <a-form v-else-if="kind === 'services'" layout="vertical" class="ct-form" :disabled="!opts.can?.manage">
            <ItTabs id="svcf" :tabs="cfg.sections.map((sec, si) => ({ key: 's' + si, label: sec.title ? L(...sec.title) : L('General', 'General'), color: '#0078d4' }))">
              <template v-for="(sec, si) in cfg.sections" :key="si" #[`s${si}`]>
                <a-row :gutter="10">
                  <a-col v-for="f in sec.fields.filter(x => !x.perm || opts.can?.[x.perm])" :key="f.key" :xs="24" :md="f.span || 8">
                    <ItField :f="f" :d="form.d" :has="form.has" :options-for="optionsFor" :net-options="netOptions" :can-manage="!!opts.can?.manage" />
                  </a-col>
                </a-row>
              </template>
            </ItTabs>
          </a-form>
          <a-form v-else layout="vertical" class="ct-form" :disabled="!opts.can?.manage">
            <template v-for="(sec, si) in cfg.sections" :key="si">
              <div v-if="sec.title" class="ct-sub">{{ L(...sec.title) }}</div>
              <a-row :gutter="10">
                <a-col v-for="f in sec.fields.filter(x => !x.perm || opts.can?.[x.perm])" :key="f.key" :xs="24" :md="f.span || 8">
                  <ItField :f="f" :d="form.d" :has="form.has" :options-for="optionsFor" :net-options="netOptions" :can-manage="!!opts.can?.manage" />
                </a-col>
              </a-row>
            </template>
          </a-form>
        </div>
      </a-modal>

      <!-- Purchases: link a line to devices (suggested by model when the search is empty); its linked devices with × -->
      <a-modal v-model:open="lk.open" :title="L('Link to an asset', 'Ligar a un equipo')" :footer="null" :width="560" destroy-on-close>
        <div class="ct-sub" style="margin-top: 0">{{ lk.row?.title }}</div>
        <div v-if="lk.row?.assets?.length" class="ct-linked">
          <span v-for="a in lk.row.assets" :key="a.asset_id" class="ct-pur-asset">{{ a.asset_tag }}<button type="button" :title="L('Unlink this asset', 'Desligar este equipo')" @click="purUnlink(a)">×</button></span>
        </div>
        <a-input-search v-model:value="lk.q" :placeholder="L('Asset tag, model, serial…', 'Etiqueta, modelo, serie…')" allow-clear @search="purSearch" @change="purSearchSoon" />
        <div class="ct-muted" style="margin: 6px 0">{{ lk.suggested ? L('Suggested by model:', 'Sugeridos por modelo:') : '' }}{{ !lk.rows.length ? ' ' + L('No asset matches.', 'Ningún equipo coincide.') : '' }}</div>
        <div class="ct-lkres">
          <a v-for="r in lk.rows" :key="r.id" class="ct-lkrow" @click="purDoLink(r)">{{ r.label }}</a>
        </div>
      </a-modal>

      <!-- Purchases: Upload CSV (Amazon Business -> Reports -> Orders) — Check, then Import -->
      <a-modal v-model:open="up.open" :title="L('Upload an Amazon Business order report', 'Subir un reporte de pedidos de Amazon Business')" :footer="null" :width="560" destroy-on-close @after-close="upReset">
        <p class="ct-muted">{{ L('Amazon Business → Reports → Orders → download the CSV, then choose it here. Lines already imported keep what you decided (asset / non-inventory); cancelled and free lines are skipped.',
          'Amazon Business → Reportes → Pedidos → descarga el CSV y elígelo aquí. Las líneas ya importadas conservan lo que decidiste (equipo / no inventariable); las canceladas y gratuitas se omiten.') }}</p>
        <a-upload :show-upload-list="false" accept=".csv,text/csv" :before-upload="upCheck"><a-button :loading="up.busy"><i class="fa-solid fa-file-csv" />&nbsp;{{ L('Choose the CSV', 'Elegir el CSV') }}</a-button></a-upload>
        <div v-if="up.res" class="ct-upres">
          <b>{{ up.res.name }}</b>: {{ up.res.new }} {{ L('new', 'nuevas') }} · {{ up.res.updated }} {{ L('to refresh', 'a refrescar') }} · {{ up.res.skipped }} {{ L('skipped (cancelled / free)', 'omitidas (canceladas / gratuitas)') }}
        </div>
        <div style="text-align: right; margin-top: 12px">
          <a-button type="primary" :disabled="!up.res" :loading="up.busy" @click="upRun"><i class="fa-solid fa-file-import" />&nbsp;{{ L('Import', 'Importar') }}</a-button>
        </div>
      </a-modal>
    </a-row>
  </div>
</template>

<script setup>
/** One screen for IT Admin's list + form kinds (itadmin/c/{kind}, ItCatalogController); what each shows is in itCatalogConfig.js. */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons-vue';
import ItTable from './components/ItTable.vue';
import ItMergeModal from './components/ItMergeModal.vue';
import ItField from './components/ItField.vue';
import ItAppCards from './components/ItAppCards.vue';
import ItIspForm from './components/ItIspForm.vue';
import ItTabs from './components/ItTabs.vue';
import { markFrameSaved, openFrame } from './components/frameModal';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useIsPhone } from '../../lib/useIsPhone';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { AREA_ES, KINDS, ROOM_KINDS } from './itCatalogConfig';

const L = useTr();
const isPhone = useIsPhone();
const { date, money } = useFormat();
const route = useRoute();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };

const kind = computed(() => route.meta.kind);
const area = computed(() => route.params.area || '');
const cfg = computed(() => KINDS[kind.value]);
useBarTitle(() => (kind.value === 'services' && area.value ? areaName(area.value) : L(...cfg.value.title)));

const opts = ref({});
// Links from the IT Dashboard come filtered: ?location_id / status / expires (licenses) / contract_end (ISP, providers, services).
const filters = reactive({ location_id: route.query.location_id ? Number(route.query.location_id) : undefined, status: route.query.status || undefined });
const urlFilter = { expires: route.query.expires || undefined, contract_end: route.query.contract_end || undefined };
const tbl = ref(null);
const payload = ref({});
const view = ref(localStorage.getItem('itAppView') || 'cards');
const setView = v => { view.value = v; localStorage.setItem('itAppView', v); };
// Providers Multi-Location (HTD-IT): the providers list limited to those at 2+ locations.
const multi = computed(() => !!route.meta.multi);
const pf = reactive({ pstate: 'pending', pkind: 'devices' });   // Purchases: HTD-IT's State / Kind filters, on by default
const tableParams = () => ({ itt: 1, ...filters, ...(kind.value === 'purchases' ? pf : {}), ...urlFilter, area: kind.value === 'services' ? area.value || undefined : undefined, multi: multi.value ? 1 : undefined });
const reloadTable = () => tbl.value?.reload();
// HTD-IT's [Merge] (ItMerge): kinds it knows; after a merge the form reloads the kept record
const MERGE_KINDS = ['providers', 'isp', 'licenses', 'applications', 'services'];
const mg = reactive({ open: false });
function onMerged() { reloadTable(); loadOptions(); if (form.id) openForm({ id: form.id }); }
// HTD-IT ISP page: "How <location> is connected" when one location is chosen
const chain = ref(null);
async function loadChain() {
  chain.value = null;
  if (kind.value !== 'isp' || !filters.location_id) return;
  try { chain.value = await http.get(`itadmin/locations/${filters.location_id}/chain`); } catch { chain.value = null; }
}
watch(() => [kind.value, filters.location_id], loadChain, { immediate: true });
const chainSteps = computed(() => {
  const q = `?location_id=${filters.location_id}`;
  return [
    { k: 'isp', icon: 'fa-solid fa-globe', label: L('Internet lines', 'Líneas de internet'), to: `/itadmin/isp${q}` },
    { k: 'firewall', icon: 'fa-solid fa-shield-halved', label: L('Firewalls', 'Firewalls'), to: `/itadmin/assets/firewalls${q}` },
    { k: 'netdev', icon: 'fa-solid fa-network-wired', label: L('Network devices', 'Equipos de red'), to: `/itadmin/assets/network${q}` },
    { k: 'network', icon: 'fa-solid fa-sitemap', label: L('Networks IP', 'Redes IP'), to: `/itadmin/networks${q}` },
    { k: 'server', icon: 'fa-solid fa-server', label: L('Servers', 'Servidores'), to: `/itadmin/assets/servers${q}` },
    { k: 'device', icon: 'fa-solid fa-laptop', label: L('Devices', 'Equipos'), to: `/itadmin/assets${q}` },
  ];
});
const hasStatus = computed(() => cfg.value.sections.some(sec => sec.fields.some(f => f.key === 'status')));
// Services rows that are ISP connections (src isp) are saved / switched / opened as ISP connections.
const kindOf = r => (r?.src === 'isp' ? 'isp' : kind.value);
const toggleStatus = (r, on) => http.post(`itadmin/c/${kindOf(r)}/${r.id}/status`, { active: on ? 1 : 0 });

const areaName = a => L((opts.value.areas || {})[a] || a || '—', AREA_ES[a] || a || '—');
const areaTabs = computed(() => {
  const counts = payload.value?.area_counts || {};
  return [{ key: '', label: L('All', 'Todos'), count: Object.values(counts).reduce((s, n) => s + n, 0) },
    ...Object.keys(opts.value.areas || {}).map(k => ({ key: k, label: areaName(k), count: counts[k] || 0 }))];
});
const HANDOFF = { direct: ['Straight to the firewall', 'Directo al firewall'], router: ['Through the ISP router', 'Por el router del ISP'] };
/** A column's text (rows are one line in HTD-IT's tables; the old two-line cells become one). */
function textOf(c, r) {
  const v = r[c.key];
  switch (c.key) {
    case 'speed': return `${r.bandwidth_down || '—'} / ${r.bandwidth_up || '—'}`;
    case 'public': return [r.public_ip, r.wan_ip ? `${r.wan_ip}/${r.wan_cidr}` : ''].filter(Boolean).join(' · ');
    case 'side_a': case 'side_b': { const x = c.key.slice(-1); return [r[x + '_location'] || '—', r[x + '_firewall'] || L('no firewall', 'sin firewall'), r[x + '_public_ip']].filter(Boolean).join(' · '); }
    case 'locations': return `${r.a_location || '—'} ↔ ${r.b_location || '—'}`;
    case 'phase1': return [r.p1_encryption, r.p1_hash, r.p1_dh_group].filter(Boolean).join(' / ');
    case 'ip': return r.ip_mode === 'static' ? r.ip_address : 'DHCP';
    case 'person': return r.employee || r.name || r.username;
    case 'support': return [r.support_phone, r.support_email].filter(Boolean).join(' · ');
    case 'seats_used': return `${r.used_seats ?? ''}${r.seats ? ' / ' + r.seats : ''}`;
    case 'linked': return (r.assets || []).map(a => a.asset_tag).join(', ');
    case 'ticket': return v ? String(v).replace(/^https?:\/\//, '').replace(/\/.*$/, '') : '';
    case 'handoff_mode': return v ? L(...(HANDOFF[v] || [v, v])) : '';
  }
  if (c.main && c.sub && r[c.sub]) return `${v ?? ''} · ${r[c.sub]}`;
  if (c.tag) return v ? tagText(v) : '';
  if (c.map === 'areas') return areaName(r.area);
  if (c.map === 'room_kinds') return L(...(ROOM_KINDS[r.kind] || [r.kind, r.kind]));
  if (c.date) return v ? date(v) : '';
  if (c.money) return v != null ? money(v) : '';
  if (c.bool) return v == null ? '' : (v && v !== '0' ? L('Yes', 'Sí') : L('No', 'No'));
  return v ?? (c.empty ? L(...c.empty) : '');
}
const columns = computed(() => cfg.value.columns.map(c => ({ key: c.key, title: L(...c.label), hidden: !!c.hidden, core: !!c.main, lead: !!c.lead,
  type: c.date ? 'date' : c.num || c.money ? 'num' : 'text', code: !!(c.mono || c.date || c.tag), format: r => textOf(c, r),
  // HTD-IT's pills: dates red when past / orange within the column's days (Expires 60, Cancel by 30); tags in their colour.
  cellClass: c.pill ? r => (pillOf(c.key, r) ? `ct-pill ${pillOf(c.key, r)}` : '') : c.tag ? r => (r[c.key] ? `ct-pill ct-pill--${tagColor(r[c.key]) || 'default'}` : '') : undefined,
  editable: c.edit ? editorOf(c) : undefined })));
// HTD-IT's inline editing: a column with edit: true (its own key) or edit: '<form field>' edits that field with the form's own
// input (select + its options, date, textarea, switch = Yes / No, else text).
function editorOf(c) {
  const key = c.edit === true ? c.key : c.edit;
  const f = (cfg.value.sections || []).flatMap(sec => sec.fields || []).find(x => x.key === key) || { key };
  if (f.type === 'select') return { field: key, type: 'select', options: optionsFor(f) };
  if (f.type === 'switch') return { field: key, type: 'select', options: [{ value: 1, label: L('Yes', 'Sí') }, { value: 0, label: L('No', 'No') }] };
  return { field: key, type: f.type === 'date' ? 'date' : f.type === 'textarea' ? 'textarea' : 'text' };
}
const statusOptions = computed(() => [{ value: 'Active', label: L('Active', 'Activo') }, { value: 'Inactive', label: L('Inactive', 'Inactivo') }]);
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const pillOf = (key, r) => {
  const c = cfg.value.columns.find(x => x.key === key);
  if (!c?.pill || !r[key]) return '';
  const days = (new Date(String(r[key]).slice(0, 10)) - new Date(new Date().toISOString().slice(0, 10))) / 864e5;
  return days < 0 ? 'ct-pill--red' : days <= c.pill ? 'ct-pill--orange' : 'ct-pill--plain';
};
const tagColor = v => ({ Active: 'green', Available: 'blue', Inactive: 'default', Primary: 'blue', Backup: 'orange', Failover: 'purple', Expired: 'red', pending: 'orange', assets: 'green', non_inventory: 'default' }[v]);
const tagText = v => ({ Active: L('Active', 'Activo'), Available: L('Available', 'Disponible'), Inactive: L('Inactive', 'Inactivo'), Primary: L('Primary', 'Principal'), Backup: L('Backup', 'Respaldo'), Failover: 'Failover',
  Expired: L('Expired', 'Vencida'), pending: L('Pending', 'Pendiente'), assets: L('Assets', 'Equipos'), non_inventory: L('Non-inventory', 'No inventariable') }[v] || v);

/** The location a field's choices are limited to: a location field of the form, or the location of a chosen firewall (VPN sides). */
const locName = id => (opts.value.locations || []).find(l => l.id === id)?.name || '—';
function locOf(f) {
  if (f.byFirewall) {
    const fw = form.d[f.byFirewall];
    return fw ? (opts.value.devices || []).find(d => d.id === fw)?.location_id ?? null : null;
  }
  return f.byLocation ? form.d[typeof f.byLocation === 'string' ? f.byLocation : 'location_id'] : null;
}
/** A select's options: a static [[value, [en, es]]] list, a list of /itadmin/options, or one of its sources. */
function optionsFor(f) {
  if (Array.isArray(f.options)) return f.options.map(([v, l]) => ({ value: v, label: L(...l) }));
  const o = opts.value;
  const loc = locOf(f);
  switch (f.options) {
    case 'status': return statusOptions.value;
    case 'locations': return locationOptions.value;
    case 'providers': return sortByLabel((o.providers || []).map(p => ({ value: p.id, label: p.name })));
    case 'employees': return sortByLabel((o.employees || []).map(e => ({ value: e.id, label: e.name })));
    case 'isps': return sortByLabel((o.isps || []).filter(i => !loc || i.location_id === loc).map(i => ({ value: i.id, label: i.name })));
    case 'devices': return sortByLabel((o.devices || []).filter(d => (!f.types || f.types.includes(d.type)) && (!loc || d.location_id === loc))
      .map(d => ({ value: d.id, label: f.withLocation ? `${locName(d.location_id)} · ${d.asset_tag}` : `${d.asset_tag} (${d.type})` })));
    case 'room_kinds': return Object.entries(ROOM_KINDS).map(([v, l]) => ({ value: v, label: L(...l) }));
    case 'applications': return sortByLabel((o.applications || []).map(a => ({ value: a.id, label: a.name })));
    // one Service type list for providers and services (HTD-IT 2026-12-18); the pills ("Also provides") show the bare name
    case 'service_categories': case 'provider_types': return sortByLabel(Object.entries(o.lists?.service_types || {}).map(([c, a]) => ({ value: c, label: `${c} · ${areaName(a)}` })));
    case 'service_types': return sortByLabel(Object.keys(o.lists?.service_types || {}).map(c => ({ value: c, label: c })));
    default: return (o.lists?.[f.options] || []).map(v => ({ value: v, label: v }));
  }
}
function netOptions(f) {
  const loc = locOf(f);
  return (opts.value.networks || []).filter(n => !loc || n.location_id === loc).map(n => ({ value: n.id, label: `${n.name} · ${n.network_address}/${n.cidr}` }));
}

const blank = () => {
  const d = {};
  cfg.value.sections.forEach(s => s.fields.forEach(f => {
    d[f.key] = f.type === 'children' || f.type === 'multinet' ? [] : f.type === 'switch' ? false : null;
  }));
  if ('status' in d) d.status = 'Active';
  if ('location_id' in d && filters.location_id) d.location_id = filters.location_id;
  if (kind.value === 'services' && area.value) d.category = Object.entries(opts.value.lists?.service_categories || {}).find(([, a]) => a === area.value)?.[0] || null;
  if (kind.value === 'vpn-users') d.ip_mode = 'dhcp';
  return d;
};
const form = reactive({ open: false, id: null, saving: false, d: {}, has: {}, logo: null });
async function uploadLogo(file) {
  try {
    const fd = new FormData();
    fd.append('file', file);
    form.logo = (await http.postForm(`itadmin/c/applications/${form.id}/logo`, fd)).logo_url;
    reloadTable();
  } catch (e) { message.error(errorOf(e)); }
  return false;
}
// HTD-IT v317/v321: a provider's name opens its quick view (per-location tabs), scoped to the list's location; the rest open their form.
function quickView(r) {
  if (kind.value === 'providers' && r?.id) {
    openFrame(`/itadmin/provider-summary?id=${r.id}${filters.location_id ? `&location_id=${filters.location_id}` : ''}`, { title: r.name, form: true, onSaved: reloadTable });
    return;
  }
  openForm(r);
}
async function openForm(r) {
  if (r?.src === 'isp') { openFrame(`/itadmin/isp?open=${r.id}`, { title: r.name, form: true, onSaved: reloadTable }); return; }
  form.id = r?.id || null;
  form.d = blank();
  form.has = {};
  form.logo = null;
  if (r) {
    const { row } = await http.get(`itadmin/c/${kind.value}/${r.id}`);
    form.logo = row.logo_url || null;
    Object.keys(row).filter(k => k.startsWith('has_')).forEach(k => { form.has[k.slice(4)] = !!row[k]; });
    Object.keys(form.d).forEach(k => { if (row[k] !== undefined && row[k] !== null) form.d[k] = typeof form.d[k] === 'boolean' ? !!row[k] : row[k]; });
    cfg.value.sections.forEach(s => s.fields.filter(f => f.type === 'children').forEach(f => { form.d[f.key] = (row[f.key] || []).map(x => ({ ...x })); }));
  }
  form.open = true;
}
async function save() {
  form.saving = true;
  try {
    const res = form.id ? await http.put(`itadmin/c/${kind.value}/${form.id}`, form.d) : await http.post(`itadmin/c/${kind.value}`, form.d);
    message.success(L('Saved', 'Guardado'));
    form.id = res.id;
    markFrameSaved();
    reloadTable();
    loadOptions();
  } catch (e) { message.error(errorOf(e)); } finally { form.saving = false; }
}
function remove(r) {
  const id = r?.id || form.id;
  const k = kindOf(r);
  Modal.confirm({ title: L('Delete this record?', '¿Eliminar este registro?'), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
    try { await http.delete(`itadmin/c/${k}/${id}`); if (form.id === id) form.open = false; reloadTable(); loadOptions(); } catch (e) { message.error(errorOf(e)); }
  } });
}
// New service: the chosen provider's existing services (HTD-IT 2026-12-18).
const existing = ref([]);
watch(() => [kind.value, form.open, form.id, form.d?.provider_id], async ([k, open, id, pid]) => {
  existing.value = [];
  if (k !== 'services' || !open || id || !pid) return;
  try { existing.value = (await http.get(`itadmin/providers/${pid}/services`)).rows || []; } catch { existing.value = []; }
});
async function loadOptions() { try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(errorOf(e)); } }

watch([kind, area], () => { form.open = false; });
// ?open=<id>: a record opened from another screen (Location summary, dashboard) shows its form straight away.
onMounted(async () => { await loadOptions(); if (Number(route.query.open)) openForm({ id: Number(route.query.open) });
  // ?new=1&field=value…: a new record started from another screen (ISP "+ Service ▾"), with those fields filled in.
  else if (route.query.new) {
    await openForm();
    for (const [k, v] of Object.entries(route.query)) {
      if (k in form.d && v !== '' && v != null) form.d[k] = /_id$/.test(k) && /^\d+$/.test(v) ? Number(v) : v;
    }
  }
});
// ---- Purchases (HTD-IT's PurchasesController): row buttons, link chooser, Amazon CSV import
const TYPE_GUESS = [[/laptop|notebook/i, 'Laptop'], [/monitor|display/i, 'Monitor'], [/printer/i, 'Printer'], [/desktop|optiplex|computer|pc\b/i, 'Computer'],
  [/firewall|fortigate/i, 'Firewall'], [/switch/i, 'Switch'], [/access point|\bap\d/i, 'Access Point'], [/phone/i, 'Phone'], [/server/i, 'Server']];
function purNew(r) {
  const text = `${r.class || ''} ${r.title || ''}`;
  const type = (TYPE_GUESS.find(([re]) => re.test(text)) || [])[1];
  const q = new URLSearchParams({ create: '1', purchase: String(r.id), vendor: r.brand || '', model: r.model || '', ...(type ? { type } : {}) });
  openFrame(`/itadmin/assets?${q}`, { title: L('New asset from purchase', 'Equipo nuevo desde la compra'), form: true, onSaved: reloadTable });
}
async function purState(r, state) {
  try { await http.post(`itadmin/purchases/${r.id}/state`, { state }); message.success(state === 'non_inventory' ? L('Marked as non-inventory', 'Marcado como no inventariable') : L('Back to pending', 'Volvió a pendiente')); reloadTable(); }
  catch (e) { message.error(errorOf(e)); }
}
const lk = reactive({ open: false, row: null, q: '', rows: [], suggested: false });
let lkTimer = null;
async function purSearch() {
  try { const r = await http.get(`itadmin/purchases/${lk.row.id}/search`, { q: lk.q || '' }); lk.rows = r.rows || []; lk.suggested = !!r.suggested; } catch (e) { message.error(errorOf(e)); }
}
function purSearchSoon() { clearTimeout(lkTimer); lkTimer = setTimeout(purSearch, 250); }
function purLink(r) { Object.assign(lk, { open: true, row: r, q: '', rows: [], suggested: false }); purSearch(); }
async function purRefreshRow() { await reloadTable(); const fresh = (tbl.value?.rows || []).find(x => x.id === lk.row.id); if (fresh) lk.row = fresh; }
async function purDoLink(a) {
  try { const r = await http.post(`itadmin/purchases/${lk.row.id}/link`, { asset_id: a.id }); message.success(r.message || L('Linked', 'Ligado')); await purRefreshRow(); purSearch(); } catch (e) { message.error(errorOf(e)); }
}
async function purUnlink(a) {
  try { await http.delete(`itadmin/purchases/${lk.row.id}/assets/${a.asset_id}`); message.success(L('Asset unlinked from the purchase', 'Equipo desligado de la compra')); await purRefreshRow(); purSearch(); } catch (e) { message.error(errorOf(e)); }
}
const up = reactive({ open: false, busy: false, res: null });
function upReset() { Object.assign(up, { busy: false, res: null }); }
async function upCheck(file) {
  up.busy = true;
  try { const fd = new FormData(); fd.append('file', file); up.res = await http.postForm('itadmin/purchases/import/check', fd); } catch (e) { up.res = null; message.error(errorOf(e)); } finally { up.busy = false; }
  return false;
}
async function upRun() {
  up.busy = true;
  try {
    const r = await http.post('itadmin/purchases/import/run', { token: up.res.token });
    message.success(L(`Imported: ${r.new} new · ${r.updated} refreshed · ${r.skipped} skipped`, `Importado: ${r.new} nuevas · ${r.updated} refrescadas · ${r.skipped} omitidas`));
    up.open = false; reloadTable();
  } catch (e) { message.error(errorOf(e)); } finally { up.busy = false; }
}
</script>

<style scoped>
.ct-chain { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 4px 0 10px; padding: 8px 12px; border: 1px solid #b3d7f2; border-radius: 8px; background: #f3f9fe; font-size: 13px; }
.ct-chain-h { color: #0f4c81; margin-right: 6px; }
.ct-chain-step { padding: 3px 10px; border: 1px solid #cfe3f5; border-radius: 14px; background: #fff; color: #0078d4; text-decoration: none; }
.ct-chain-step:hover { border-color: #0078d4; }
.ct-chain-step.zero { color: #94a3b8; }
.ct-chain-arrow { color: #94a3b8; font-size: 11px; }
.ct-chain-map { margin-left: auto; text-decoration: none; }
.ct-pur-new { color: #107c10 !important; }
.ct-pur-link { color: #0063b1 !important; }
.ct-pur-skip { color: #64748b !important; }
.ct-linked { display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 10px; }
.ct-pur-asset { display: inline-flex; align-items: center; gap: 2px; padding: 1px 4px 1px 8px; border-radius: 999px; background: #dbeafe; color: #1e40af; font-size: 12px; font-weight: 600; }
.ct-pur-asset button { border: 0; background: none; color: inherit; cursor: pointer; font-size: 14px; line-height: 1; }
.ct-lkres { max-height: 320px; overflow-y: auto; }
.ct-lkrow { display: block; padding: 5px 8px; border-radius: 5px; font-size: 13px; }
.ct-lkrow:hover { background: #eff6fc; }
.ct-muted { color: #6b7280; font-size: 12px; }
.ct-upres { margin-top: 10px; padding: 8px 10px; background: #f0f9eb; border: 1px solid #b7eb8f; border-radius: 6px; font-size: 13px; }
.ct-areas { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px; }
.ct-area { border: 1px solid #e5e7eb; border-radius: 16px; padding: 3px 12px; font-size: 12px; color: #374151; background: #fff; }
.ct-area b { margin-left: 4px; color: #6b7280; }
.ct-area.on { border-color: #1677ff; background: #e6f4ff; color: #0958d9; }
.ct-del { margin-left: 8px; color: #d13438; }
.ct-muted { color: #6b7280; font-size: 12px; }
.ct-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.ct-panel { padding: 2px 4px; max-height: calc(100vh - 160px); overflow-y: auto; }
.ct-ptitle { display: flex; justify-content: space-between; align-items: center; font-size: 16px; margin-bottom: 8px; }
.ct-sub { font-weight: 700; margin: 6px 0 4px; font-size: 13px; }
.ct-sub a { margin-left: 6px; }
.ct-child { margin-bottom: 4px; }
.ct-over { color: #d13438; font-weight: 700; }
.ct-logo { width: 22px; height: 22px; object-fit: contain; border-radius: 4px; margin-right: 6px; vertical-align: middle; }
.ct-logobox { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; }
.ct-logobox img { width: 48px; height: 48px; object-fit: contain; border: 1px solid #e5e7eb; border-radius: 6px; }
.ct-form :deep(.ant-form-item) { margin-bottom: 8px; }
:deep(.ct-pill) { display: inline-block; padding: 0 7px; border-radius: 10px; font-size: 12px; line-height: 18px; }
:deep(.ct-pill--plain) { padding: 0; }
:deep(.ct-pill--red) { background: #fde7e9; color: #d13438; font-weight: 600; }
:deep(.ct-pill--orange) { background: #fff4ce; color: #ca5010; font-weight: 600; }
:deep(.ct-pill--green) { background: #dff6dd; color: #107c10; }
:deep(.ct-pill--blue) { background: #deecf9; color: #0078d4; }
:deep(.ct-pill--purple) { background: #ede7f6; color: #8764b8; }
:deep(.ct-pill--default) { background: #f1f5f9; color: #475569; }
.ct-cardsmode :deep(.ant-table-wrapper) { display: none; }
.ct-view { display: inline-flex; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; margin-right: 6px; }
.ct-view button { border: 0; background: #fff; padding: 2px 10px; font-size: 12px; cursor: pointer; color: #475569; }
.ct-view button.on { background: #0078d4; color: #fff; }
/* new service: the provider's existing services (HTD-IT 2026-12-18) */
.ct-existing { margin: 10px 14px 0; padding: 10px 12px; border: 1px solid #f3c5a8; border-radius: 8px; background: #fdf3ec; }
.ct-existing-h { font-size: 12.5px; color: #ca5010; margin-bottom: 8px; }
.ct-existing-row { display: flex; align-items: center; gap: 8px; padding: 4px 8px; margin-top: 4px; border-radius: 6px; background: #fff; border: 1px solid #e5e7eb; font-size: 12.5px; color: inherit; }
.ct-existing-row.off { opacity: .6; }
.ct-existing-loc { margin-left: auto; padding: 1px 8px; border-radius: 10px; background: #eef2f7; font-size: 11.5px; }
.ct-existing-offt { color: #d13438; font-size: 11px; font-weight: 700; text-transform: uppercase; }
</style>
