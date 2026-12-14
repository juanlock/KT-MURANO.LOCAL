<template>
  <!-- HTD-IT's record merge (2026-12-13): pick the duplicate, choose per differing field which value stays, see what moves;
       the duplicate is deleted and everything linked to it moves to this record. -->
  <a-modal :open="open" :width="760" :title="L('Merge with another record', 'Fusionar con otro registro')" :footer="null" destroy-on-close @cancel="close">
    <template v-if="!pv">
      <p class="mg-hint">{{ L('This record stays. Pick the duplicate to merge into it — the duplicate is deleted.', 'Este registro se queda. Elige el duplicado que se fusiona en él — el duplicado se elimina.') }}</p>
      <a-input-search v-model:value="q" size="small" :placeholder="L('Search…', 'Buscar…')" allow-clear @search="find" @change="debFind" />
      <a-spin :spinning="busy">
        <div class="mg-list">
          <a v-for="r in rows" :key="r.id" class="mg-row" @click="pick(r)"><b>{{ r.title }}</b> <small>{{ r.sub }}</small></a>
          <div v-if="!rows.length && !busy" class="mg-empty">{{ L('No other record found — search by another word.', 'No hay otro registro — busca con otra palabra.') }}</div>
        </div>
      </a-spin>
    </template>
    <template v-else>
      <div class="mg-pair">
        <div><span>{{ L('Stays', 'Se queda') }}</span><b>{{ pv.keep.title }}</b><small>{{ pv.keep.sub }}</small></div>
        <i class="fa-solid fa-arrow-left" />
        <div class="mg-gone"><span>{{ L('Merged and deleted', 'Se fusiona y se elimina') }}</span><b>{{ pv.other.title }}</b><small>{{ pv.other.sub }}</small></div>
      </div>
      <table v-if="pv.fields.length" class="mg-tbl">
        <thead><tr><th>{{ L('Field', 'Campo') }}</th><th>{{ L('This record', 'Este registro') }}</th><th>{{ L('Duplicate', 'Duplicado') }}</th></tr></thead>
        <tbody>
          <tr v-for="f in pv.fields" :key="f.field">
            <td class="mg-f">{{ f.field.replace(/_/g, ' ') }}</td>
            <td :class="{ on: choice[f.field] === 'keep' }" @click="choice[f.field] = 'keep'"><a-radio :checked="choice[f.field] === 'keep'" /> {{ f.keep || '—' }}</td>
            <td :class="{ on: choice[f.field] === 'other' }" @click="choice[f.field] = 'other'"><a-radio :checked="choice[f.field] === 'other'" /> {{ f.other }}</td>
          </tr>
        </tbody>
      </table>
      <p v-else class="mg-hint">{{ L('No field differs.', 'Ningún campo es distinto.') }}</p>
      <p class="mg-hint">
        <template v-if="pv.links.length">{{ L('Moves to this record:', 'Pasa a este registro:') }} <b v-for="l in pv.links" :key="l.table" class="mg-link">{{ l.count }} {{ l.table.replace(/_/g, ' ') }}</b></template>
        {{ L('Notes are joined and Source says "Merged with …".', 'Las notas se juntan y Origen dice "Merged with …".') }}
      </p>
      <div class="mg-foot">
        <a-button size="small" @click="pv = null">{{ L('Back', 'Atrás') }}</a-button>
        <a-button size="small" type="primary" danger :loading="busy" @click="run">{{ L('Merge', 'Fusionar') }}</a-button>
      </div>
    </template>
  </a-modal>
</template>

<script setup>
import { reactive, ref, watch } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const props = defineProps({ open: Boolean, kind: { type: String, required: true }, id: { type: Number, default: null } });
const emit = defineEmits(['update:open', 'merged']);
const L = useTr();
const q = ref('');
const rows = ref([]);
const busy = ref(false);
const pv = ref(null);
const choice = reactive({});
const errorOf = e => e?.response?.data?.message || e?.message || String(e);

async function find() {
  if (!props.id) return;
  busy.value = true;
  try { rows.value = (await http.get(`itadmin/merge/${props.kind}/${props.id}/search`, { q: q.value || '' })).rows || []; }
  catch (e) { message.error(errorOf(e)); } finally { busy.value = false; }
}
let t = null;
function debFind() { clearTimeout(t); t = setTimeout(find, 300); }
async function pick(r) {
  busy.value = true;
  try {
    pv.value = await http.get(`itadmin/merge/${props.kind}/${props.id}/${r.id}`);
    Object.keys(choice).forEach(k => delete choice[k]);
    pv.value.fields.forEach(f => { choice[f.field] = f.default; });
  } catch (e) { message.error(errorOf(e)); } finally { busy.value = false; }
}
async function run() {
  busy.value = true;
  try {
    const take = Object.keys(choice).filter(k => choice[k] === 'other');
    await http.post(`itadmin/merge/${props.kind}/${props.id}/${pv.value.other.id}`, { take });
    message.success(L('Merged', 'Fusionados'));
    emit('merged');
    close();
  } catch (e) { message.error(errorOf(e)); } finally { busy.value = false; }
}
function close() { emit('update:open', false); }
watch(() => props.open, v => { if (v) { q.value = ''; pv.value = null; rows.value = []; find(); } });
</script>

<style scoped>
.mg-hint { color: #475569; font-size: 12.5px; margin: 6px 0; }
.mg-list { max-height: 340px; overflow: auto; margin-top: 8px; border: 1px solid #e2e8f0; border-radius: 6px; }
.mg-row { display: block; padding: 6px 10px; border-bottom: 1px solid #f1f5f9; color: #1e293b; cursor: pointer; }
.mg-row:hover { background: #eff6fc; }
.mg-row small { color: #64748b; margin-left: 6px; }
.mg-empty { padding: 12px; color: #64748b; }
.mg-pair { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
.mg-pair > div { flex: 1; display: flex; flex-direction: column; padding: 8px 10px; border: 1px solid #b7dfc4; border-radius: 6px; background: #f0faf3; }
.mg-pair > div.mg-gone { border-color: #f3c1c1; background: #fdf2f2; }
.mg-pair span { font-size: 11px; color: #64748b; text-transform: uppercase; }
.mg-pair small { color: #64748b; }
.mg-tbl { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.mg-tbl th { text-align: left; background: #f1f5f9; padding: 5px 8px; }
.mg-tbl td { padding: 5px 8px; border-bottom: 1px solid #f1f5f9; cursor: pointer; }
.mg-tbl td.on { background: #eff6fc; }
.mg-f { color: #475569; text-transform: capitalize; cursor: default; }
.mg-link { margin-right: 8px; }
.mg-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; }
</style>
