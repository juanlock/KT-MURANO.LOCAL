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
      <a-col :xs="24" :xl="form.open && !isPhone ? 12 : 24">
        <!-- HTD-IT table standard (ItTable): Status switch + Actions first, filters = columns, hidden columns, group, sort, export. -->
        <ItTable ref="tbl" :key="kind + area" :endpoint="`itadmin/c/${kind}`" :storage-id="`cat-${kind}`" :title="L(...cfg.title)" :columns="columns"
          :params="tableParams" :has-status="hasStatus" :status-toggle="hasStatus && opts.can?.manage ? toggleStatus : null"
          :quick-view="r => openForm(r)" :export-name="L(...cfg.title)" @loaded="p => (payload = p)">
          <template #add>
            <button v-if="opts.can?.manage" class="itl-btn itl-btn--primary" @click="openForm()"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
          </template>
          <template #toolbar>
            <a-select v-if="kind !== 'providers'" v-model:value="filters.location_id" allow-clear size="small" :placeholder="L('Location', 'Ubicación')"
              :options="locationOptions" style="width: 170px" :dropdown-style="{ minWidth: '260px' }" @change="reloadTable" />
          </template>
          <template #actions="{ record }">
            <a :title="L('Edit', 'Editar')" @click="openForm(record)"><i class="fa fa-pen" /></a>
            <a v-if="opts.can?.manage" class="ct-del" :title="L('Delete', 'Eliminar')" @click="remove(record)"><i class="fa fa-trash" /></a>
          </template>
        </ItTable>
      </a-col>

      <DetailPanel v-if="form.open" :open="form.open" :xs="24" :xl="12" @close="form.open = false">
        <div class="ct-panel">
          <div class="ct-ptitle">
            <b>{{ form.id ? (form.d.name || form.d.username || form.d.product || form.d.title) : L('New', 'Nuevo') + ' · ' + L(...cfg.title) }}</b>
            <a-space>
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
          <a-form layout="vertical" class="ct-form" :disabled="!opts.can?.manage">
            <template v-for="(sec, si) in cfg.sections" :key="si">
              <div v-if="sec.title" class="ct-sub">{{ L(...sec.title) }}</div>
              <a-row :gutter="10">
                <a-col v-for="f in sec.fields" :key="f.key" :xs="24" :md="f.span || 8">
                  <a-form-item v-if="f.type !== 'children'" :label="L(...f.label)" :required="f.required">
                    <a-textarea v-if="f.type === 'textarea'" v-model:value="form.d[f.key]" :rows="2" />
                    <a-switch v-else-if="f.type === 'switch'" v-model:checked="form.d[f.key]" />
                    <a-input-number v-else-if="f.type === 'number' || f.type === 'money'" v-model:value="form.d[f.key]" :min="0" :precision="f.type === 'money' ? 2 : 0" style="width: 100%" />
                    <a-date-picker v-else-if="f.type === 'date'" v-model:value="form.d[f.key]" value-format="YYYY-MM-DD" style="width: 100%" />
                    <a-select v-else-if="f.type === 'multinet'" v-model:value="form.d[f.key]" mode="multiple" :options="netOptions(f)" />
                    <a-auto-complete v-else-if="f.type === 'select' && f.free" v-model:value="form.d[f.key]" :options="optionsFor(f).map(o => ({ value: o.label }))" style="width: 100%" />
                    <a-select v-else-if="f.type === 'select'" v-model:value="form.d[f.key]" allow-clear show-search option-filter-prop="label" :options="optionsFor(f)" />
                    <a-input-password v-else-if="f.type === 'secret'" v-model:value="form.d[f.key]" :placeholder="form.has[f.key] && !form.d[f.key] ? L('(saved — leave empty to keep)', '(guardada — vacío = no cambia)') : ''" />
                    <a-input v-else v-model:value="form.d[f.key]" :class="{ 'ct-mono': f.type === 'ip' }" />
                  </a-form-item>
                  <template v-else>
                    <div class="ct-sub">{{ L(...f.label) }} <a v-if="opts.can?.manage" @click="form.d[f.key].push({})">+</a></div>
                    <a-row v-for="(row, ri) in form.d[f.key]" :key="ri" :gutter="6" class="ct-child">
                      <a-col v-for="cf in f.fields" :key="cf.key" :span="cf.span || 6">
                        <a-select v-if="cf.type === 'select'" v-model:value="row[cf.key]" allow-clear show-search option-filter-prop="label" :options="optionsFor(cf)" :placeholder="L(...cf.label)" style="width: 100%" />
                        <a-input v-else v-model:value="row[cf.key]" :placeholder="L(...cf.label)" :class="{ 'ct-mono': cf.type === 'ip' }" />
                      </a-col>
                      <a-col :span="1"><a @click="form.d[f.key].splice(ri, 1)">✕</a></a-col>
                    </a-row>
                  </template>
                </a-col>
              </a-row>
            </template>
          </a-form>
        </div>
      </DetailPanel>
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
import DetailPanel from '../../components/DetailPanel.vue';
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
const tableParams = () => ({ itt: 1, ...filters, ...urlFilter, area: kind.value === 'services' ? area.value || undefined : undefined });
const reloadTable = () => tbl.value?.reload();
const hasStatus = computed(() => cfg.value.sections.some(sec => sec.fields.some(f => f.key === 'status')));
const toggleStatus = (r, on) => http.post(`itadmin/c/${kind.value}/${r.id}/status`, { active: on ? 1 : 0 });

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
    case 'side_a': case 'side_b': { const x = c.key.slice(-1); return [r[x + '_location'] || r[x + '_label'], r[x + '_firewall'], r[x + '_public_ip']].filter(Boolean).join(' · '); }
    case 'phase1': return [r.p1_encryption, r.p1_hash, r.p1_dh_group].filter(Boolean).join(' / ');
    case 'ip': return r.ip_mode === 'static' ? r.ip_address : 'DHCP';
    case 'support': return [r.support_phone, r.support_email].filter(Boolean).join(' · ');
    case 'seats_used': return `${r.used_seats ?? ''}${r.seats ? ' / ' + r.seats : ''}`;
    case 'linked': return (r.assets || []).map(a => a.asset_tag).join(', ');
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
const columns = computed(() => cfg.value.columns.map(c => ({ key: c.key, title: L(...c.label), hidden: !!c.hidden, core: !!c.main,
  type: c.date ? 'date' : c.num || c.money ? 'num' : 'text', code: !!(c.mono || c.date || c.tag), format: r => textOf(c, r) })));
const statusOptions = computed(() => [{ value: 'Active', label: L('Active', 'Activo') }, { value: 'Inactive', label: L('Inactive', 'Inactivo') }]);
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.id, label: l.name }))));
const tagColor = v => ({ Active: 'green', Inactive: 'default', Primary: 'blue', Backup: 'orange', Failover: 'purple', Expired: 'red', pending: 'orange', assets: 'green', non_inventory: 'default' }[v]);
const tagText = v => ({ Active: L('Active', 'Activo'), Inactive: L('Inactive', 'Inactivo'), Primary: L('Primary', 'Principal'), Backup: L('Backup', 'Respaldo'), Failover: 'Failover',
  Expired: L('Expired', 'Vencida'), pending: L('To review', 'Por revisar'), assets: L('Devices', 'Equipos'), non_inventory: L('Non-inventory', 'No inventariable') }[v] || v);

/** A select's options: a static [[value, [en, es]]] list, a list of /itadmin/options, or one of its sources. */
function optionsFor(f) {
  if (Array.isArray(f.options)) return f.options.map(([v, l]) => ({ value: v, label: L(...l) }));
  const o = opts.value;
  const loc = f.byLocation ? form.d[typeof f.byLocation === 'string' ? f.byLocation : 'location_id'] : null;
  switch (f.options) {
    case 'status': return statusOptions.value;
    case 'locations': return locationOptions.value;
    case 'providers': return sortByLabel((o.providers || []).map(p => ({ value: p.id, label: p.name })));
    case 'employees': return sortByLabel((o.employees || []).map(e => ({ value: e.id, label: e.name })));
    case 'isps': return sortByLabel((o.isps || []).filter(i => !loc || i.location_id === loc).map(i => ({ value: i.id, label: i.name })));
    case 'devices': return sortByLabel((o.devices || []).filter(d => (!f.types || f.types.includes(d.type)) && (!loc || d.location_id === loc))
      .map(d => ({ value: d.id, label: `${d.asset_tag} (${d.type})` })));
    case 'room_kinds': return Object.entries(ROOM_KINDS).map(([v, l]) => ({ value: v, label: L(...l) }));
    case 'applications': return sortByLabel((o.applications || []).map(a => ({ value: a.id, label: a.name })));
    case 'app_categories': return ['Accounting', 'Communication', 'CRM', 'E-mail', 'ERP', 'Market data', 'Office', 'Security', 'Storage / Backup', 'Trading', 'Other'].map(v => ({ value: v, label: v }));
    case 'license_types': return ['Office License', 'Operating system', 'Antivirus', 'Software subscription', 'Cloud / SaaS', 'Market data terminal', 'Other'].map(v => ({ value: v, label: v }));
    case 'service_categories': return sortByLabel(Object.entries(o.lists?.service_categories || {}).map(([c, a]) => ({ value: c, label: `${c} · ${areaName(a)}` })));
    default: return (o.lists?.[f.options] || []).map(v => ({ value: v, label: v }));
  }
}
function netOptions(f) {
  const loc = form.d[f.byLocation];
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
async function openForm(r) {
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
    reloadTable();
    loadOptions();
  } catch (e) { message.error(errorOf(e)); } finally { form.saving = false; }
}
function remove(r) {
  const id = r?.id || form.id;
  Modal.confirm({ title: L('Delete this record?', '¿Eliminar este registro?'), okType: 'danger', okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
    try { await http.delete(`itadmin/c/${kind.value}/${id}`); if (form.id === id) form.open = false; reloadTable(); loadOptions(); } catch (e) { message.error(errorOf(e)); }
  } });
}
async function loadOptions() { try { opts.value = await http.get('itadmin/options'); } catch (e) { message.error(errorOf(e)); } }

watch([kind, area], () => { form.open = false; });
// ?open=<id>: a record opened from another screen (Location summary, dashboard) shows its form straight away.
onMounted(async () => { await loadOptions(); if (Number(route.query.open)) openForm({ id: Number(route.query.open) }); });
</script>

<style scoped>
.ct-areas { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px; }
.ct-area { border: 1px solid #e5e7eb; border-radius: 16px; padding: 3px 12px; font-size: 12px; color: #374151; background: #fff; }
.ct-area b { margin-left: 4px; color: #6b7280; }
.ct-area.on { border-color: #1677ff; background: #e6f4ff; color: #0958d9; }
.ct-del { margin-left: 8px; color: #d13438; }
.ct-muted { color: #6b7280; font-size: 12px; }
.ct-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.ct-panel { padding: 10px 12px; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; max-height: calc(100vh - 150px); overflow-y: auto; }
.ct-ptitle { display: flex; justify-content: space-between; align-items: center; font-size: 16px; margin-bottom: 8px; }
.ct-sub { font-weight: 700; margin: 6px 0 4px; font-size: 13px; }
.ct-sub a { margin-left: 6px; }
.ct-child { margin-bottom: 4px; }
.ct-over { color: #dc2626; font-weight: 700; }
.ct-logo { width: 22px; height: 22px; object-fit: contain; border-radius: 4px; margin-right: 6px; vertical-align: middle; }
.ct-logobox { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; }
.ct-logobox img { width: 48px; height: 48px; object-fit: contain; border: 1px solid #e5e7eb; border-radius: 6px; }
.ct-form :deep(.ant-form-item) { margin-bottom: 8px; }
</style>
