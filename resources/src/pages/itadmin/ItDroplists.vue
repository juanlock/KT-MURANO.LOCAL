<template>
  <!-- IT Admin -> Droplists as HTD-IT (2026-12-14): the editable drop lists of the forms, grouped by form (left), one list's
       options (right): name, IT area, on / off, order, add, remove (only when nothing uses it -- else switch it off). -->
  <div class="page dl-page">
    <a-spin :spinning="loading">
      <div class="dl-wrap">
        <div class="dl-side">
          <template v-for="g in groups" :key="g.form">
            <div class="dl-form">{{ g.form }}</div>
            <a v-for="l in g.lists" :key="l.key" class="dl-item" :class="{ on: l.key === current }" @click="pick(l.key)">
              {{ L(...l.label) }} <span class="dl-n">{{ l.options.length }}</span>
            </a>
          </template>
        </div>
        <div v-if="list" class="dl-main">
          <h3 class="sec-h">{{ list.form }} · {{ L(...list.label) }}</h3>
          <p class="dl-help">{{ list.suggestions
            ? L('Suggestions only: the field also takes free text.', 'Solo sugerencias: el campo también acepta texto libre.')
            : L('Renaming an option renames it in every record that uses it. An option in use cannot be removed: switch it off (records keep it, new ones cannot pick it). Locked options are used by the system.',
                'Renombrar una opción la renombra en todos los registros que la usan. Una opción en uso no se puede quitar: apágala (los registros la conservan, los nuevos no la pueden elegir). Las bloqueadas las usa el sistema.') }}</p>
          <table class="dl-tbl">
            <thead><tr>
              <th style="width: 64px"></th><th>{{ L('Option', 'Opción') }}</th>
              <th v-if="list.has_area" style="width: 230px">{{ L('IT area', 'Área IT') }}</th>
              <th style="width: 70px">{{ L('On', 'Activa') }}</th><th style="width: 80px">{{ L('Used', 'En uso') }}</th><th style="width: 50px"></th>
            </tr></thead>
            <tbody>
              <tr v-for="(r, i) in rows" :key="r._k" :class="{ off: !r.active, del: r.delete }">
                <td class="dl-mv"><a :class="{ dis: i === 0 }" @click="move(i, -1)"><i class="fa fa-arrow-up" /></a> <a :class="{ dis: i === rows.length - 1 }" @click="move(i, 1)"><i class="fa fa-arrow-down" /></a></td>
                <td><a-input v-model:value="r.value" size="small" :disabled="r.locked || r.delete" /> <i v-if="r.locked" class="fa fa-lock dl-lock" :title="L('Used by the system', 'La usa el sistema')" /></td>
                <td v-if="list.has_area"><a-select v-model:value="r.area" size="small" style="width: 100%" :options="areaOpts" :disabled="r.delete" /></td>
                <td><a-switch v-model:checked="r.active" size="small" :disabled="r.locked || r.delete" /></td>
                <td class="dl-used">{{ r.used || '' }}</td>
                <td><a v-if="!r.locked" class="dl-x" :title="r.used ? L('In use: switch it off instead', 'En uso: apágala') : L('Remove', 'Quitar')" @click="toggleDel(r)">
                  <i class="fa" :class="r.delete ? 'fa-rotate-left' : 'fa-trash'" /></a></td>
              </tr>
            </tbody>
          </table>
          <div class="dl-foot">
            <a-button @click="add"><i class="fa fa-plus" />&nbsp;{{ L('Add option', 'Agregar opción') }}</a-button>
            <a-space>
              <a-button @click="pick(current)">{{ L('Cancel', 'Cancelar') }}</a-button>
              <a-button type="primary" :loading="saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
            </a-space>
          </div>
        </div>
      </div>
    </a-spin>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { useBarTitle } from '../../composables/useBarTitle';

const L = useTr();
useBarTitle(() => L('Droplists', 'Listas desplegables'));
const route = useRoute();
const router = useRouter();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };

const loading = ref(false), saving = ref(false);
const lists = ref([]), areas = ref({}), current = ref(null), rows = ref([]);
let seq = 0;
const list = computed(() => lists.value.find(l => l.key === current.value));
const groups = computed(() => {
  const out = [];
  lists.value.forEach(l => { let g = out.find(x => x.form === l.form); if (!g) out.push(g = { form: l.form, lists: [] }); g.lists.push(l); });
  return out.sort((a, b) => a.form.localeCompare(b.form));
});
const areaOpts = computed(() => Object.entries(areas.value).map(([v, l]) => ({ value: v, label: l })));

function pick(key) {
  current.value = key;
  if (route.query.list !== key) router.replace({ query: { ...route.query, list: key } });
  rows.value = (list.value?.options || []).map(o => ({ ...o, _k: ++seq, delete: false }));
}
async function load(keep) {
  loading.value = true;
  try {
    const r = await http.get('itadmin/droplists');
    lists.value = r.lists; areas.value = r.areas;
    pick(lists.value.some(l => l.key === keep) ? keep : lists.value[0]?.key);
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}
function move(i, d) {
  const j = i + d;
  if (j < 0 || j >= rows.value.length) return;
  const a = rows.value; [a[i], a[j]] = [a[j], a[i]];
}
function add() { rows.value.push({ id: null, value: '', active: true, area: list.value?.has_area ? 'building' : null, locked: false, used: 0, _k: ++seq, delete: false }); }
function toggleDel(r) {
  if (!r.id) { rows.value = rows.value.filter(x => x !== r); return; }
  if (r.used && !r.delete) { message.warning(L(`Used by ${r.used} record(s): switch it off instead.`, `La usan ${r.used} registro(s): apágala en su lugar.`)); return; }
  r.delete = !r.delete;
}
async function save() {
  saving.value = true;
  try {
    const r = await http.post(`itadmin/droplists/${current.value}`, { rows: rows.value.map(({ id, value, active, area, delete: del }) => ({ id, value, active, area, delete: del })) });
    message.success(r.message);
    await load(current.value);
  } catch (e) { message.error(errorOf(e)); } finally { saving.value = false; }
}
onMounted(() => load(route.query.list));
</script>

<style scoped>
.dl-wrap { display: flex; gap: 16px; align-items: flex-start; }
.dl-side { width: 260px; flex: none; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px; padding: 6px 0; max-height: calc(100vh - 140px); overflow: auto; }
.dl-form { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #64748b; padding: 8px 12px 2px; }
.dl-item { display: flex; justify-content: space-between; padding: 4px 12px 4px 20px; color: #1f2937; cursor: pointer; white-space: nowrap; }
.dl-item:hover { background: #f1f5f9; }
.dl-item.on { background: #0078d4; color: #fff; }
.dl-n { font-size: 11px; opacity: .7; }
.dl-main { flex: 1; min-width: 0; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px; padding: 12px 16px; }
.dl-help { color: #64748b; font-size: 12px; margin: 0 0 8px; }
.dl-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.dl-tbl th { background: var(--it-th-bg, #2b3a4a); color: #fff; font-size: 12px; font-weight: 600; padding: 5px 8px; text-align: left; white-space: nowrap; }
.dl-tbl td { padding: 3px 8px; border-bottom: 1px solid #eef0f3; white-space: nowrap; }
.dl-tbl td :deep(.ant-input) { width: calc(100% - 22px); }
.dl-tbl tr.off td { background: #f8fafc; color: #94a3b8; }
.dl-tbl tr.del td { text-decoration: line-through; opacity: .55; }
.dl-mv a { color: #64748b; } .dl-mv a.dis { visibility: hidden; }
.dl-lock { color: #94a3b8; margin-left: 4px; }
.dl-used { color: #64748b; }
.dl-x { color: #d13438; }
.dl-foot { display: flex; justify-content: space-between; margin-top: 12px; }
</style>
