<template>
  <!-- The services and providers of ONE IT area of a location (HTD-IT's _summary-area): "Services N" with + Service and one
       folding row per service (Support · Account & contract · Links · Notes), then "Providers N" with "Link a provider to
       <location>" + New provider and one card per provider (this location's first, the every-location ones marked). -->
  <div class="ias">
    <h5 class="ias-subh"><i class="fa-solid fa-headset"></i> {{ L('Services', 'Servicios') }} <small>{{ services.length }}</small>
      <span class="ias-actions"><button v-if="canManage" type="button" class="ias-btn" style="--c: #107c10" @click="emit('open', `/itadmin/services?new=1&location_id=${location.id}`, `${L('New service', 'Servicio nuevo')} — ${location.name}`)"><i class="fa-solid fa-plus"></i> {{ L('Service', 'Servicio') }}</button></span>
    </h5>
    <p v-if="!services.length" class="ias-none">{{ L('No service of this area at', 'Ningún servicio de esta área en') }} {{ location.name }} {{ L('yet.', 'todavía.') }}</p>
    <div v-for="s in services" :key="s.id" class="ias-row">
      <div class="ias-head" role="button" tabindex="0" @click="toggle(s.id)" @keydown.enter="toggle(s.id)">
        <i class="fa-solid fa-chevron-right ias-caret" :class="{ open: !folded[s.id] }"></i>
        <span class="ias-link" @click.stop="emit('open', `/itadmin/services?open=${s.id}`, s.name)">{{ s.name }}</span>
        <span v-if="s.category" class="ias-chip">{{ s.category }}</span>
        <span v-if="!s.location_id" class="ias-chip is-gray">{{ L('every location', 'todas las ubicaciones') }}</span>
        <small v-if="s.provider">{{ s.provider }}</small>
        <span v-if="s.support_phone" class="ias-peek ias-copy" @click.stop="copy(s.support_phone)"><i class="fa-solid fa-phone"></i> {{ s.support_phone }}</span>
      </div>
      <div v-show="!folded[s.id]" class="ias-cols">
        <div class="ias-col">
          <div v-if="s.provider" class="ias-kv"><small>{{ L('Provider', 'Proveedor') }}</small><span class="ias-link" @click="emit('open', `/itadmin/provider-summary?id=${s.provider_id}&location_id=${location.id}`, s.provider)">{{ s.provider }}</span></div>
          <div v-if="s.support_phone" class="ias-kv"><small>{{ L('Support #', 'Soporte') }}</small><span class="ias-copy" @click="copy(s.support_phone)">{{ s.support_phone }}</span></div>
          <div v-if="s.support_email" class="ias-kv"><small>E-mail</small><span class="ias-copy" @click="copy(s.support_email)">{{ s.support_email }}</span></div>
          <span v-if="!s.provider && !s.support_phone && !s.support_email" class="ias-none">{{ L('No support data', 'Sin datos de soporte') }}</span>
        </div>
        <div class="ias-col">
          <div v-if="s.account_number" class="ias-kv"><small>{{ L('Account #', 'N.º cuenta') }}</small><span class="ias-copy" @click="copy(s.account_number)">{{ s.account_number }}</span></div>
          <div v-if="s.account_phone" class="ias-kv"><small>{{ L('Account phone', 'Tel. de cuenta') }}</small><span class="ias-copy" @click="copy(s.account_phone)">{{ s.account_phone }}</span></div>
          <div v-if="s.contract_number" class="ias-kv"><small>{{ L('Contract #', 'N.º contrato') }}</small>{{ s.contract_number }}</div>
          <div v-if="s.contract_end" class="ias-kv"><small>{{ L('Contract end', 'Fin de contrato') }}</small>{{ date(s.contract_end) }}</div>
          <div v-if="s.cost != null && s.cost !== ''" class="ias-kv"><small>{{ L('Cost', 'Costo') }}</small>{{ money(s.cost) }}{{ s.billing_frequency ? ` / ${s.billing_frequency}` : '' }}</div>
        </div>
        <div class="ias-col">
          <div v-if="s.portal_url" class="ias-kv"><small>Portal</small><a :href="s.portal_url" target="_blank" rel="noopener">{{ s.portal_url }}</a></div>
          <div v-if="s.ticket_url" class="ias-kv"><small>{{ L('Tickets', 'Tickets') }}</small><a :href="s.ticket_url" target="_blank" rel="noopener">{{ s.ticket_url }}</a></div>
          <div v-if="s.description" class="ias-kv"><small>{{ L('What for', 'Para qué') }}</small>{{ s.description }}</div>
        </div>
        <div class="ias-col">
          <small class="ias-coltitle">{{ L('Notes', 'Notas') }}</small>
          <div v-if="(s.notes || '').trim()" class="ias-notes" :class="{ open: notesOpen[s.id] }" @click="notesOpen[s.id] = !notesOpen[s.id]">{{ s.notes }}</div>
          <span v-else class="ias-none">—</span>
        </div>
      </div>
    </div>

    <h5 class="ias-subh"><i class="fa-solid fa-building"></i> {{ L('Providers', 'Proveedores') }} <small>{{ providers.length }}</small>
      <span v-if="canManage" class="ias-actions">
        <template v-if="linkable.length">
          <a-select v-model:value="pick" size="small" show-search option-filter-prop="label" style="width: 280px" :dropdown-style="{ minWidth: '260px' }"
                    :placeholder="`${L('Link a provider to', 'Vincular un proveedor a')} ${location.name}…`" :options="linkOptions" />
          <button type="button" class="ias-btn" style="--c: #0078d4" :disabled="!pick || linking" @click="link"><i class="fa-solid fa-link"></i> {{ L('Link', 'Vincular') }}</button>
        </template>
        <button type="button" class="ias-btn" style="--c: #107c10" @click="emit('open', `/itadmin/providers?new=1&location_id=${location.id}`, `${L('New provider', 'Proveedor nuevo')} — ${location.name}`)"><i class="fa-solid fa-plus"></i> {{ L('New provider', 'Proveedor nuevo') }}</button>
      </span>
    </h5>
    <p v-if="!providers.length" class="ias-none">{{ L('No provider of this area at', 'Ningún proveedor de esta área en') }} {{ location.name }} {{ L('yet.', 'todavía.') }}</p>
    <div class="ias-provs">
      <div v-for="p in sortedProviders" :key="p.id" class="ias-prov">
        <div class="ias-prov-head">
          <span class="ias-link" @click="emit('open', `/itadmin/provider-summary?id=${p.id}&location_id=${location.id}`, p.name)">{{ p.name }}</span>
          <small v-if="p.provider_code">{{ p.provider_code }}</small>
          <span v-if="p.shared" class="ias-chip is-gray">{{ L('every location', 'todas las ubicaciones') }}</span>
          <button type="button" class="ias-edit" :title="L('Edit', 'Editar')" @click="emit('open', `/itadmin/providers?open=${p.id}`, p.name)"><i class="fa-regular fa-pen-to-square"></i></button>
        </div>
        <div v-if="p.service_type" class="ias-prov-type">{{ p.service_type }}</div>
        <div v-for="f in provFields(p)" :key="f[0]" class="ias-kv"><small>{{ f[0] }}</small>
          <a v-if="f[2] === 'url'" :href="f[1]" target="_blank" rel="noopener">{{ f[1] }}</a>
          <span v-else class="ias-copy" @click="copy(f[1])">{{ f[1] }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../../lib/http';
import { sortByLabel } from '../../../lib/filterOptions';
import { useFormat } from '../../../composables/useFormat';
import { useTr } from '../../../lib/useTr';

const props = defineProps({
  location: { type: Object, required: true },
  services: { type: Array, default: () => [] },
  providers: { type: Array, default: () => [] },
  linkable: { type: Array, default: () => [] },
  canManage: Boolean,
});
const emit = defineEmits(['open', 'changed']);
const L = useTr();
const { date, money } = useFormat();
const folded = reactive({});
const notesOpen = reactive({});
const toggle = id => { folded[id] = !folded[id]; };
const copy = async v => { try { await navigator.clipboard.writeText(String(v)); message.success(L('Copied', 'Copiado')); } catch { /* no clipboard */ } };

const sortedProviders = computed(() => [...props.providers].sort((a, b) => (a.shared - b.shared) || String(a.name).localeCompare(String(b.name))));
const provFields = p => [
  [L('Support', 'Soporte'), p.support_phone], [L('Phone', 'Teléfono'), p.phone], ['E-mail', p.support_email || p.email],
  [L('Account #', 'N.º cuenta'), p.account_number], [L('Circuit', 'Circuito'), p.circuit_id],
  [L('Account rep', 'Ejecutivo'), [p.account_rep, p.rep_phone].filter(Boolean).join(' · ')],
  ['Portal', p.portal_url || p.website, 'url'],
].filter(f => f[1]);

const pick = ref();
const linking = ref(false);
const linkOptions = computed(() => sortByLabel(props.linkable.map(p => ({ value: p.id, label: p.name + (p.service_type ? ` · ${p.service_type}` : '') }))));
async function link() {
  linking.value = true;
  try {
    const r = await http.post(`itadmin/locations/${props.location.id}/link-provider`, { provider_id: pick.value });
    message.success(r?.message || L('Linked', 'Vinculado'));
    pick.value = undefined;
    emit('changed');
  } catch (e) { message.error(e?.data?.message || e.message); } finally { linking.value = false; }
}
</script>

<style scoped>
.ias { margin-top: 14px; }
.ias-subh { display: flex; align-items: center; gap: 6px; margin: 10px 0 4px; font-size: 13px; font-weight: 700; color: #323130; }
.ias-subh > i { color: var(--s, #0078d4); } .ias-subh > small { color: #8a8886; font-weight: 600; }
.ias-actions { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; font-weight: 400; }
.ias-btn { display: inline-flex; align-items: center; gap: 5px; padding: 2px 10px; border: 1px solid color-mix(in srgb, var(--c) 45%, transparent); border-radius: 7px;
  background: color-mix(in srgb, var(--c) 9%, transparent); color: var(--c); font-size: 12px; font-weight: 700; cursor: pointer; }
.ias-btn:hover:not(:disabled) { background: var(--c); color: #fff; } .ias-btn:disabled { opacity: .5; cursor: default; }
.ias-row { padding: 8px 0; border-bottom: 3px solid color-mix(in srgb, var(--s, #0078d4) 35%, transparent); }
.ias-row:last-of-type { border-bottom: 0; }
.ias-head { display: flex; align-items: center; gap: 8px; margin-bottom: 4px; font-size: 14px; cursor: pointer; white-space: nowrap; overflow: hidden; }
.ias-head > small { font-size: 11.5px; color: #605e5c; }
.ias-caret { font-size: 10px; color: #8a8886; transition: transform .15s; } .ias-caret.open { transform: rotate(90deg); }
.ias-link { color: #0078d4; font-weight: 700; cursor: pointer; } .ias-link:hover { text-decoration: underline; }
.ias-chip { padding: 0 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: color-mix(in srgb, #8764b8 14%, transparent); color: #5c2d91; }
.ias-chip.is-gray { background: color-mix(in srgb, #64748b 14%, transparent); color: #475569; }
.ias-peek { margin-left: 6px; font-size: 12.5px; } .ias-peek i { color: #8a8886; margin-right: 3px; }
.ias-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr) minmax(0, 1fr) minmax(0, 1fr); gap: 4px 14px; font-size: 12.5px; padding-left: 18px; }
.ias-col { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ias-kv { display: grid; grid-template-columns: 96px minmax(0, 1fr); gap: 6px; align-items: baseline; overflow-wrap: anywhere; font-size: 12.5px; }
.ias-kv > small { color: #8a8886; font-size: 10.5px; }
.ias-coltitle { display: block; margin-bottom: 3px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #8a8886; }
.ias-copy { cursor: copy; } .ias-copy:hover { background: #fff4ce; }
.ias-none { color: #a19f9d; font-style: italic; font-size: 12.5px; margin: 2px 0 6px; }
.ias-notes { white-space: pre-wrap; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; cursor: pointer; }
.ias-notes.open { display: block; }
.ias-provs { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 8px; }
.ias-prov { border: 1px solid #e1dfdd; border-left: 3px solid var(--s, #8764b8); border-radius: 8px; padding: 6px 10px; }
.ias-prov-head { display: flex; align-items: center; gap: 6px; } .ias-prov-head > small { color: #8a8886; }
.ias-edit { margin-left: auto; border: 0; background: none; color: #605e5c; cursor: pointer; }
.ias-prov-type { font-size: 11.5px; color: #605e5c; margin-bottom: 2px; }
@media (max-width: 900px) { .ias-cols { grid-template-columns: 1fr 1fr; } }
</style>
