<template>
  <div class="page">
    <!-- IT Admin -> Phone Directory (HTD-IT, 2026-12-29): every phone of the company in one searchable list -- employees, locations,
         providers, contacts, services, home offices. Read only: the name opens its record; a number is copied on click. -->
    <ItTable ref="tbl" endpoint="itadmin/phone-directory" storage-id="phone-directory" :title="L('Phone Directory', 'Directorio telefónico')" :columns="columns"
      :params="() => ({ ...filters })" :quick-view="open" :has-status="false" :has-actions="false" :export-name="L('Phone Directory', 'Directorio telefónico')">
      <template #toolbar>
        <a-select v-model:value="filters.category" allow-clear size="small" style="width: 160px" :dropdown-style="{ minWidth: '260px' }" :options="typeOptions"
          :placeholder="L('Every type', 'Todos los tipos')" @change="tbl?.reload()" />
        <a-select v-model:value="filters.branch" allow-clear show-search size="small" style="width: 190px" :dropdown-style="{ minWidth: '260px' }" :options="locationOptions"
          :placeholder="L('Every location', 'Todas las ubicaciones')" @change="tbl?.reload()" />
      </template>
      <template #cell="{ column, record }">
        <span v-if="NUMBERS.includes(column.key)" class="pd-nums">
          <span v-for="p in record.phones[column.key] || []" :key="p.label + p.value" class="pd-num" :title="L('Copy', 'Copiar')" @click.stop="copy(p.value)">
            <small v-if="!p.plain">{{ p.label }}</small> {{ p.value }}</span>
        </span>
        <span v-else class="itl-cell" :class="{ 'itl-first': column.key === 'name' }" :title="record[column.key]" @click="column.key === 'name' && open(record)">{{ record[column.key] }}</span>
      </template>
    </ItTable>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import ItTable from './components/ItTable.vue';
import { openFrame } from './components/frameModal';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
useBarTitle(() => L('Phone Directory', 'Directorio telefónico'));
const router = useRouter();
const tbl = ref(null);
const opts = ref({});
const filters = reactive({ category: undefined, branch: undefined });
const NUMBERS = ['main', 'phone', 'support', 'mobile', 'fax', 'others'];
const typeOptions = computed(() => sortByLabel([['employee', L('Employee', 'Empleado')], ['location', L('Location', 'Ubicación')], ['provider', L('Provider', 'Proveedor')],
  ['contact', L('Contact', 'Contacto')], ['service', L('Service', 'Servicio')], ['home', L('Home office', 'Trabajo en casa')]].map(([value, label]) => ({ value, label }))));
const locationOptions = computed(() => sortByLabel((opts.value.locations || []).map(l => ({ value: l.name, label: l.name }))));
const columns = computed(() => [
  { key: 'name', title: L('Name', 'Nombre'), core: true },
  { key: 'category', title: L('Type', 'Tipo') },
  { key: 'detail', title: L('Detail', 'Detalle') },
  { key: 'branch', title: L('Location', 'Ubicación') },
  { key: 'main', title: L('Main', 'Principal'), code: true },
  { key: 'phone', title: L('Phone', 'Teléfono'), code: true },
  { key: 'support', title: L('Support', 'Soporte'), code: true },
  { key: 'mobile', title: L('Mobile', 'Celular'), code: true },
  { key: 'fax', title: 'Fax', code: true, hidden: true },
  { key: 'others', title: L('All others', 'Otros'), code: true },
]);
function open(r) {
  if (r.form) openFrame(r.open, { title: r.name, form: true, onSaved: () => tbl.value?.reload() });
  else router.push(r.open);
}
async function copy(v) { try { await navigator.clipboard.writeText(v); message.success(`${L('Copied', 'Copiado')}: ${v}`); } catch { /* no clipboard */ } }
onMounted(async () => { try { opts.value = await http.get('itadmin/options'); } catch { /* the list still loads */ } });
</script>

<style scoped>
.pd-nums { display: inline-flex; gap: 10px; white-space: nowrap; }
.pd-num { cursor: copy; }
.pd-num:hover { text-decoration: underline dotted; }
.pd-num small { color: #64748b; font-size: 11.5px; }
</style>
