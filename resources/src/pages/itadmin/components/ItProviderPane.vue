<template>
  <!-- One section of a provider's quick view (HTD-IT providers/_summary, v317/v321/v322/v324, 2026-12-21/22):
       general | loc{id} | logins. Used by the provider quick view (its own tab row) and inside the Applications modal,
       where each section is a tab of the app's single tab row (hideName: the app is named after the provider). -->
  <div class="pvp">
    <div v-if="section === 'general'" class="pvp-head">
      <template v-if="!hideName"><i class="fa-solid fa-building pvp-ic" /><b>{{ s.provider.name }}</b></template>
      <span v-if="s.provider.service_type" class="pvp-pill">{{ s.provider.service_type }}</span>
      <span class="pvp-pill" :class="s.provider.status === 'Inactive' ? 'is-red' : 'is-green'">{{ s.provider.status }}</span>
      <small v-if="s.provider.code">{{ s.provider.code }}</small>
      <a class="pvp-edit" @click="emit('edit', null)"><i class="fa-regular fa-pen-to-square" /> {{ L('Edit', 'Editar') }}</a>
    </div>

    <template v-if="section === 'general'">
      <div class="pvp-rows">
        <div v-for="[k, v] in rows(s.general)" :key="k"><span>{{ label(k) }}</span><FieldValue :k="k" :v="v" /></div>
        <div v-if="s.provider.notes"><span>{{ L('Notes', 'Notas') }}</span><p class="pvp-pre">{{ s.provider.notes }}</p></div>
      </div>
      <Contacts :list="s.general_contacts" />
      <Services :list="s.general_services" />
      <p v-if="!rows(s.general).length && !s.general_services.length && !s.general_contacts.length && !s.provider.notes" class="pvp-muted">{{ L('No general data.', 'Sin datos generales.') }}</p>
    </template>

    <template v-else-if="section === 'logins'">
      <p v-if="s.logins === null" class="pvp-muted">{{ L('Only whoever opens the passwords vault sees the logins.', 'Solo quien abre la bóveda de contraseñas ve los accesos.') }}</p>
      <table v-else class="pvp-tbl">
        <tr v-for="g in s.logins" :key="g.id" :class="{ off: g.status === 'Inactive' }">
          <td>{{ g.location || '—' }}</td><td><a @click="frame(`/itadmin/passwords?open=${g.id}`, g.name)"><b>{{ g.name }}</b></a></td><td class="pvp-mono">{{ g.username }}</td>
        </tr>
        <tr v-if="!s.logins.length"><td class="pvp-muted">{{ L('No logins of this provider.', 'Este proveedor no tiene accesos.') }}</td></tr>
      </table>
    </template>

    <template v-else-if="loc">
      <div class="pvp-loc"><i class="fa-solid fa-location-dot" /> {{ loc.name }} <small v-if="loc.home">· {{ L('its own office', 'su oficina') }}</small>
        <a class="pvp-edit" @click="emit('edit', loc.location_id)"><i class="fa-regular fa-pen-to-square" /> {{ L('Edit', 'Editar') }}</a></div>
      <div class="pvp-rows">
        <div v-for="[k, v] in rows(loc.fields)" :key="k"><span>{{ label(k) }}</span><FieldValue :k="k" :v="v" /></div>
        <div v-if="loc.notes"><span>{{ L('Notes', 'Notas') }}</span><p class="pvp-pre">{{ loc.notes }}</p></div>
      </div>
      <Contacts :list="loc.contacts" />
      <Services :list="loc.services" />
      <p v-if="!rows(loc.fields).length && !loc.services.length && !loc.contacts.length && !loc.notes" class="pvp-muted">{{ L('No account data at this location.', 'Sin datos de cuenta en esta ubicación.') }}</p>
    </template>
  </div>
</template>

<script setup>
import '../itLook.css';
import { computed, h } from 'vue';
import { openFrame } from './frameModal';
import { useTr } from '../../../lib/useTr';
import { useFormat } from '../../../composables/useFormat';

const props = defineProps({ s: { type: Object, required: true }, section: { type: String, default: 'general' }, hideName: { type: Boolean, default: false } });
const emit = defineEmits(['edit', 'saved']);
const L = useTr();
const { date: formatDate } = useFormat();
const loc = computed(() => props.s.locations.find(l => l.key === props.section) || null);
const frame = (url, title) => openFrame(url, { title, form: true, onSaved: () => emit('saved') });

const LABELS = {
  service_type: ['Service type', 'Tipo de servicio'], other_service_types: ['Also provides', 'También provee'], phone: ['Phone', 'Teléfono'],
  main_phone: ['Main phone', 'Teléfono principal'], email: ['E-mail', 'Correo'], website: ['Website', 'Sitio web'],
  support_phone: ['Support phone', 'Teléfono de soporte'], support_email: ['Support e-mail', 'Correo de soporte'], portal_url: ['Portal', 'Portal'],
  address: ['Address', 'Dirección'], billing_address: ['Billing address', 'Dirección de facturación'], billing_phone: ['Billing phone', 'Teléfono de facturación'],
  billing_email: ['Billing e-mail', 'Correo de facturación'], account_number: ['Account #', 'N.º de cuenta'], circuit_id: ['Circuit ID', 'ID de circuito'],
  bandwidth: ['Bandwidth', 'Ancho de banda'], static_ip_block: ['Static IP block', 'Bloque de IP fijas'], service_description: ['Service', 'Servicio'],
  monthly_cost: ['Monthly cost', 'Costo mensual'], contract_start: ['Contract start', 'Inicio del contrato'], contract_end: ['Contract end', 'Fin del contrato'],
  auto_renew: ['Auto renew', 'Renovación automática'], contract_status: ['Contract status', 'Estado del contrato'], account_rep: ['Account rep', 'Ejecutivo de cuenta'],
  rep_phone: ['Rep phone', 'Teléfono del ejecutivo'], sla: ['SLA', 'SLA'],
};
const label = k => (LABELS[k] ? L(LABELS[k][0], LABELS[k][1]) : k);
// service_type shows as a pill in the header
const rows = obj => Object.entries(obj || {}).filter(([k]) => k !== 'service_type');
const money = v => (v === null || v === '' || isNaN(Number(v)) ? v : `$${Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`);

const FieldValue = (p) => {
  const { k, v } = p;
  if (k === 'website' || k === 'portal_url') return h('a', { href: /^https?:/i.test(v) ? v : `https://${v}`, target: '_blank', rel: 'noopener' }, v);
  if (/email/.test(k)) return h('a', { href: `mailto:${v}` }, v);
  if (/phone/.test(k)) return h('a', { href: `tel:${String(v).replace(/[^\d+]/g, '')}` }, v);
  if (k === 'monthly_cost') return h('b', money(v));
  if (/^contract_(start|end)$/.test(k)) return h('b', formatDate(v));
  if (k === 'auto_renew') return h('b', Number(v) ? L('Yes', 'Sí') : L('No', 'No'));
  return h('b', String(v));
};
FieldValue.props = ['k', 'v'];

const Contacts = (p) => (p.list?.length ? h('div', { class: 'pvp-block' }, [
  h('h4', L('Contacts', 'Contactos')),
  ...p.list.map(c => h('div', { class: 'pvp-line' }, [h('b', c.name), c.role ? h('small', ` · ${c.role}`) : null,
    h('span', [c.phone && `${c.phone}${c.ext ? ` x${c.ext}` : ''}`, c.mobile, c.email].filter(Boolean).join(' · '))])),
]) : null);
Contacts.props = ['list'];

const Services = (p) => (p.list?.length ? h('div', { class: 'pvp-block' }, [
  h('h4', L('Services & contracts', 'Servicios y contratos')),
  ...p.list.map(r => {
    const contract = [r.cost ? money(r.cost) : null, (r.start || r.end) ? `${r.start ? formatDate(r.start) : '—'} → ${r.end ? formatDate(r.end) : '—'}` : null, r.term].filter(Boolean).join(' · ');
    const url = r.kind === 'isp' ? `/itadmin/isp?open=${r.id}` : `/itadmin/services?open=${r.id}`;
    return h('div', { class: ['pvp-svc', { off: r.status === 'Inactive' }], onClick: () => frame(url, r.name) }, [
      h('i', { class: `fa-solid ${r.kind === 'isp' ? 'fa-globe' : 'fa-headset'}` }),
      h('span', { class: 'pvp-svc-name' }, [h('b', r.name), r.what ? h('small', ` · ${r.what}`) : null]),
      h('span', r.acct ? [h('small', `${L('Acct', 'Cta.')} `), r.acct] : ''),
      h('span', contract ? [h('small', `${L('Contract', 'Contrato')} `), contract] : h('small', L('no contract data', 'sin datos de contrato'))),
      h('span', { class: 'pvp-svc-st' }, r.status || 'Active'),
    ]);
  }),
]) : null);
Services.props = ['list'];
</script>

<style scoped>
.pvp-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
.pvp-head b { font-size: 15px; }
.pvp-ic { color: #5c2d91; }
.pvp-pill { font-size: 11px; padding: 1px 8px; border-radius: 10px; background: #f1f5f9; color: #334155; }
.pvp-pill.is-green { background: #e6f6ec; color: #107c10; }
.pvp-pill.is-red { background: #fde7e9; color: #a4262c; }
.pvp-head small, .pvp-muted { color: #64748b; font-size: 12px; }
.pvp-edit { margin-left: auto; cursor: pointer; font-size: 12px; }
.pvp-loc { display: flex; align-items: center; gap: 6px; font-weight: 600; margin-bottom: 6px; color: #1e293b; }
.pvp-loc small { font-weight: 400; color: #64748b; }
.pvp-rows > div { display: grid; grid-template-columns: 150px 1fr; gap: 8px; padding: 4px 0; border-bottom: 1px solid #f1f5f9; }
.pvp-rows span { color: #64748b; }
.pvp-rows p { margin: 0; }
.pvp-pre { white-space: pre-wrap; }
.pvp-block { margin-top: 10px; }
.pvp-block h4 { margin: 0 0 4px; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
.pvp-line { display: flex; gap: 6px; flex-wrap: wrap; padding: 3px 0; border-bottom: 1px solid #f1f5f9; }
.pvp-line span { margin-left: auto; color: #334155; }
.pvp-svc { display: grid; grid-template-columns: 18px minmax(160px, 1.4fr) 1fr 1.6fr 70px; gap: 8px; align-items: center; padding: 4px 2px;
  border-bottom: 1px solid #f1f5f9; cursor: pointer; }
.pvp-svc:hover { background: #f8fafc; }
.pvp-svc.off { opacity: .5; }
.pvp-svc i { color: #0078d4; }
.pvp-svc small { color: #64748b; }
.pvp-svc-st { text-align: right; font-size: 12px; color: #64748b; }
.pvp-tbl { width: 100%; border-collapse: collapse; }
.pvp-tbl td { padding: 5px 6px; border-bottom: 1px solid #f1f5f9; }
.pvp-tbl tr.off { opacity: .5; }
.pvp-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
</style>
