<template>
  <!-- One field of an IT Admin catalog form (itCatalogConfig.js `sections[].fields[]`), shared by ItCatalog and ItIspForm. -->
  <a-form-item v-if="f.type !== 'children'" :label="L(...f.label)" :required="f.required">
    <a-textarea v-if="f.type === 'textarea'" v-model:value="d[f.key]" :rows="f.rows || 2" />
    <a-switch v-else-if="f.type === 'switch'" v-model:checked="d[f.key]" />
    <a-input-number v-else-if="f.type === 'number' || f.type === 'money'" v-model:value="d[f.key]" :min="0" :precision="f.type === 'money' ? 2 : 0" style="width: 100%" />
    <a-date-picker v-else-if="f.type === 'date'" v-model:value="d[f.key]" value-format="YYYY-MM-DD" style="width: 100%" />
    <!-- pills of a list, stored as "A, B" (provider "Also provides", HTD-IT 2026-12-18); typing adds a new type -->
    <a-select v-else-if="f.type === 'tags'" :value="splitList(d[f.key])" mode="tags" :options="optionsFor(f)" :token-separators="[',', ';']" :dropdown-style="{ minWidth: '260px' }"
      @update:value="v => (d[f.key] = v.length ? v.join(', ') : null)" />
    <a-select v-else-if="f.type === 'multinet'" v-model:value="d[f.key]" mode="multiple" :options="netOptions(f)" />
    <a-auto-complete v-else-if="f.type === 'select' && f.free" v-model:value="d[f.key]" :options="optionsFor(f).map(o => ({ value: o.label }))" style="width: 100%" />
    <!-- Provider: quick-add a provider inline (name / website / phone) without leaving the form (HTD-IT v328, 2026-12-22) -->
    <template v-else-if="f.type === 'select' && f.key === 'provider_id' && canManage">
      <div class="itf-prov">
        <a-select v-model:value="d[f.key]" allow-clear show-search option-filter-prop="label" :options="[...optionsFor(f), ...added]" :dropdown-style="{ minWidth: '260px' }" />
        <a class="itf-new" :title="L('New provider', 'Proveedor nuevo')" @click="quick.open = !quick.open"><i class="fa fa-plus" /></a>
      </div>
      <div v-if="quick.open" class="itf-quick">
        <a-input v-model:value="quick.name" size="small" :placeholder="L('Name', 'Nombre')" />
        <a-input v-model:value="quick.website" size="small" :placeholder="L('Website', 'Sitio web')" />
        <a-input v-model:value="quick.phone" size="small" :placeholder="L('Phone', 'Teléfono')" />
        <a-button size="small" type="primary" :loading="quick.busy" :disabled="!quick.name.trim()" @click="addProvider">{{ L('Add', 'Agregar') }}</a-button>
        <a-button size="small" @click="quick.open = false">{{ L('Cancel', 'Cancelar') }}</a-button>
      </div>
    </template>
    <a-select v-else-if="f.type === 'select'" v-model:value="d[f.key]" allow-clear show-search option-filter-prop="label" :options="optionsFor(f)" :dropdown-style="{ minWidth: '260px' }" />
    <a-input-password v-else-if="f.type === 'secret'" v-model:value="d[f.key]" :placeholder="has[f.key] && !d[f.key] ? L('(saved — leave empty to keep)', '(guardada — vacío = no cambia)') : ''" />
    <a-input v-else v-model:value="d[f.key]" :class="{ 'itf-mono': f.type === 'ip' }" />
  </a-form-item>
  <template v-else>
    <div class="itf-sub">{{ L(...f.label) }} <a v-if="canManage" @click="d[f.key].push({})">+</a></div>
    <a-row v-for="(row, ri) in d[f.key]" :key="ri" :gutter="6" class="itf-child">
      <a-col v-for="cf in f.fields" :key="cf.key" :span="cf.span || 6">
        <a-select v-if="cf.type === 'select'" v-model:value="row[cf.key]" allow-clear show-search option-filter-prop="label" :options="optionsFor(cf)" :placeholder="L(...cf.label)" style="width: 100%" />
        <a-input v-else v-model:value="row[cf.key]" :placeholder="L(...cf.label)" :class="{ 'itf-mono': cf.type === 'ip' }" />
      </a-col>
      <a-col :span="1"><a @click="d[f.key].splice(ri, 1)">✕</a></a-col>
    </a-row>
  </template>
</template>

<script setup>
import { useTr } from '../../../lib/useTr';

defineProps({
  f: { type: Object, required: true },
  d: { type: Object, required: true },
  has: { type: Object, default: () => ({}) },
  optionsFor: { type: Function, required: true },
  netOptions: { type: Function, default: () => [] },
  canManage: { type: Boolean, default: false },
});
const L = useTr();
const added = ref([]); // providers added here, until the form's options reload
const quick = reactive({ open: false, name: '', website: '', phone: '', busy: false });
async function addProvider() {
  quick.busy = true;
  try {
    const r = await http.post('itadmin/providers/quick', { name: quick.name.trim(), website: quick.website || null, phone: quick.phone || null, location_id: props.d.location_id || null });
    if (!props.optionsFor(props.f).some(o => o.value === r.id) && !added.value.some(o => o.value === r.id)) added.value.push({ value: r.id, label: r.name });
    props.d[props.f.key] = r.id;
    message.success(r.existing ? L('That provider already existed: selected.', 'Ese proveedor ya existía: seleccionado.') : L('Provider added', 'Proveedor agregado'));
    Object.assign(quick, { open: false, name: '', website: '', phone: '' });
  } catch (e) { message.error(e?.data?.message || e.message); } finally { quick.busy = false; }
}
const splitList = t => (t ? String(t).split(/\s*[,;]\s*/).filter(Boolean) : []);
</script>

<style scoped>
.itf-mono :deep(input), .itf-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.itf-sub { font-weight: 700; margin: 6px 0 4px; font-size: 13px; }
.itf-sub a { margin-left: 6px; }
.itf-child { margin-bottom: 4px; }
.itf-prov { display: flex; gap: 6px; align-items: center; }
.itf-prov > .ant-select { flex: 1; min-width: 0; }
.itf-new { padding: 0 6px; }
.itf-quick { display: grid; grid-template-columns: 1.4fr 1fr 1fr auto auto; gap: 4px; margin-top: 4px; padding: 6px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 6px; }
</style>
