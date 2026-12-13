<template>
  <div class="page">
    <!-- IT Admin -> Knowledge Base (2026-11-29, from HTD-IT): how-to articles with steps, files and secrets. Plain text, shown as typed. -->
    <a-row :gutter="12">
      <a-col :xs="24" :xl="sel && !isPhone ? 10 : 24">
        <DataTable :crud="crud" :columns="columns">
          <template #filters>
            <a-select v-model:value="filters.category" allow-clear :placeholder="L('Category', 'Categoría')" :options="catOptions" style="width: 160px" @change="crud.reload()" />
            <a-button v-if="can.manage" type="primary" @click="newArticle"><PlusOutlined /> {{ L('Add new', 'Agregar nuevo') }}</a-button>
          </template>
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'title'">
              <StarFilled v-if="record.highlight" class="kb-star" />
              <a @click="open(record.id)"><b>{{ record.number ? record.number + '. ' : '' }}{{ record.title }}</b></a>
              <div class="kb-muted">{{ [record.category, record.application, record.subtitle].filter(Boolean).join(' · ') }}</div>
            </template>
            <template v-else-if="column.key === 'meta'"><span class="kb-muted">{{ record.steps }} {{ L('steps', 'pasos') }} · {{ record.files }} {{ L('files', 'archivos') }}</span></template>
            <template v-else-if="column.key === 'last_reviewed'">{{ record.last_reviewed ? date(record.last_reviewed) : '' }}</template>
          </template>
        </DataTable>
      </a-col>

      <DetailPanel v-if="sel" :open="!!sel" :xs="24" :xl="14" @close="sel = null">
        <div class="kb-panel">
          <div class="kb-ptitle">
            <b>{{ editing ? (sel.id ? L('Edit article', 'Editar artículo') : L('New article', 'Nuevo artículo')) : sel.title }}</b>
            <a-space>
              <template v-if="!editing">
                <a-button v-if="can.manage" size="small" @click="editing = true"><EditOutlined /></a-button>
                <a-button v-if="can.manage" size="small" danger @click="remove"><DeleteOutlined /></a-button>
              </template>
              <template v-else>
                <a-button type="primary" size="small" :loading="saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
                <a-button v-if="sel.id" size="small" @click="open(sel.id)">{{ L('Cancel', 'Cancelar') }}</a-button>
              </template>
              <a-button size="small" @click="sel = null">✕</a-button>
            </a-space>
          </div>

          <!-- Read -->
          <template v-if="!editing">
            <div class="kb-muted">{{ [sel.category, sel.frequency, appName(sel.application_id)].filter(Boolean).join(' · ') }}
              <span v-if="sel.last_reviewed"> · {{ L('reviewed', 'revisado') }} {{ date(sel.last_reviewed) }}</span></div>
            <div v-if="sel.subtitle" class="kb-sub">{{ sel.subtitle }}</div>
            <div v-if="sel.content" class="kb-text">{{ sel.content }}</div>
            <ol v-if="sel.steps?.length" class="kb-steps">
              <li v-for="s in sel.steps" :key="s.id"><div class="kb-text">{{ s.description }}</div><div v-if="s.notes" class="kb-note">{{ s.notes }}</div></li>
            </ol>
            <template v-if="sel.secrets?.length">
              <div class="kb-h">{{ L('Secrets', 'Secretos') }}</div>
              <div v-for="s in sel.secrets" :key="s.id" class="kb-secret">
                <b>{{ s.label || L('Secret', 'Secreto') }}</b>
                <span v-if="revealed[s.id]" class="kb-mono kb-shown">{{ revealed[s.id] }}</span>
                <span v-else class="kb-muted">••••••</span>
                <a v-if="can.passwords" @click="reveal(s)"><EyeOutlined /></a>
                <a v-if="revealed[s.id]" @click="copy(revealed[s.id])"><CopyOutlined /></a>
              </div>
            </template>
            <div class="kb-h">{{ L('Files', 'Archivos') }}
              <a-upload v-if="can.manage" :show-upload-list="false" :before-upload="upload"><a>+</a></a-upload></div>
            <div v-for="f in sel.files" :key="f.id" class="kb-file">
              <a @click="download(f)"><PaperClipOutlined /> {{ f.name }}</a> <span class="kb-muted">{{ Math.round(f.size / 1024) }} KB</span>
              <a v-if="can.manage" class="kb-x" @click="deleteFile(f)">✕</a>
            </div>
          </template>

          <!-- Edit -->
          <a-form v-else layout="vertical" class="kb-form">
            <a-row :gutter="10">
              <a-col :span="18"><a-form-item :label="L('Title', 'Título')" required><a-input v-model:value="d.title" /></a-form-item></a-col>
              <a-col :span="6"><a-form-item :label="L('Number', 'Número')"><a-input-number v-model:value="d.number" :min="0" style="width: 100%" /></a-form-item></a-col>
              <a-col :span="24"><a-form-item :label="L('Subtitle', 'Subtítulo')"><a-input v-model:value="d.subtitle" /></a-form-item></a-col>
              <a-col :span="8"><a-form-item :label="L('Category', 'Categoría')"><a-auto-complete v-model:value="d.category" :options="catOptions" style="width: 100%" /></a-form-item></a-col>
              <a-col :span="8"><a-form-item :label="L('How often', 'Frecuencia')"><a-auto-complete v-model:value="d.frequency" :options="FREQ.map(v => ({ value: L(...v) }))" style="width: 100%" /></a-form-item></a-col>
              <a-col :span="8"><a-form-item :label="L('Application', 'Aplicación')"><a-select v-model:value="d.application_id" allow-clear :options="appOptions" /></a-form-item></a-col>
              <a-col :span="8"><a-form-item :label="L('Last reviewed', 'Última revisión')"><a-date-picker v-model:value="d.last_reviewed" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item></a-col>
              <a-col :span="8"><a-form-item :label="L('Highlight', 'Destacado')"><a-switch v-model:checked="d.highlight" /></a-form-item></a-col>
              <a-col :span="8"><a-form-item :label="L('Status', 'Estado')"><a-select v-model:value="d.status" :options="[{ value: 'Active', label: L('Active', 'Activo') }, { value: 'Inactive', label: L('Inactive', 'Inactivo') }]" /></a-form-item></a-col>
              <a-col :span="24"><a-form-item :label="L('Text', 'Texto')"><a-textarea v-model:value="d.content" :rows="5" /></a-form-item></a-col>
            </a-row>
            <div class="kb-h">{{ L('Steps', 'Pasos') }} <a @click="d.steps.push({ description: '', notes: '' })">+</a></div>
            <div v-for="(s, i) in d.steps" :key="i" class="kb-estep">
              <span class="kb-n">{{ i + 1 }}</span>
              <div class="kb-ein">
                <a-textarea v-model:value="s.description" :rows="2" :placeholder="L('What to do', 'Qué hacer')" />
                <a-input v-model:value="s.notes" :placeholder="L('Note (optional)', 'Nota (opcional)')" style="margin-top: 4px" />
              </div>
              <div class="kb-eact">
                <a v-if="i" @click="move(i, -1)">↑</a><a v-if="i < d.steps.length - 1" @click="move(i, 1)">↓</a><a @click="d.steps.splice(i, 1)">✕</a>
              </div>
            </div>
            <template v-if="can.passwords">
              <div class="kb-h">{{ L('Secrets (encrypted)', 'Secretos (cifrados)') }} <a @click="d.secrets.push({ id: null, label: '', secret: '' })">+</a></div>
              <a-row v-for="(s, i) in d.secrets" :key="'s' + i" :gutter="6" style="margin-bottom: 4px">
                <a-col :span="9"><a-input v-model:value="s.label" :placeholder="L('Label', 'Etiqueta')" /></a-col>
                <a-col :span="13"><a-input-password v-model:value="s.secret" autocomplete="new-password" :placeholder="s.id ? L('(saved — empty = keep)', '(guardado — vacío = no cambia)') : ''" /></a-col>
                <a-col :span="2"><a @click="d.secrets.splice(i, 1)">✕</a></a-col>
              </a-row>
            </template>
          </a-form>
        </div>
      </DetailPanel>
    </a-row>
  </div>
</template>

<script setup>
/** Knowledge Base (itadmin/kb, ItKbController): list + article (read or edit). */
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import { CopyOutlined, DeleteOutlined, EditOutlined, EyeOutlined, PaperClipOutlined, PlusOutlined, StarFilled } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import DetailPanel from '../../components/DetailPanel.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { useIsPhone } from '../../lib/useIsPhone';
import { getActingCompanyId } from '../../lib/actingCompany';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
useBarTitle(() => L('Knowledge Base', 'Base de conocimiento'));
const isPhone = useIsPhone();
const { date } = useFormat();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const FREQ = [['Daily', 'Diario'], ['Weekly', 'Semanal'], ['Monthly', 'Mensual'], ['Yearly', 'Anual'], ['On demand', 'A pedido'], ['Once', 'Una vez']];
const opts = ref({});
const can = computed(() => opts.value.can || {});
const filters = reactive({ category: undefined });
const crud = useCrudTable('itadmin/kb', { rowsKey: 'rows', params: () => ({ ...filters }) });
const columns = computed(() => [{ title: L('Article', 'Artículo'), key: 'title' }, { title: '', key: 'meta', width: 140 },
  { title: L('Reviewed', 'Revisado'), key: 'last_reviewed', width: 110 }]);
const catOptions = computed(() => (crud.payload.value?.categories || []).map(c => ({ value: c, label: c })));
const apps = ref([]);
const appOptions = computed(() => sortByLabel(apps.value.map(a => ({ value: a.id, label: a.name }))));
const appName = id => apps.value.find(a => a.id === id)?.name || '';

const sel = ref(null);
const editing = ref(false);
const saving = ref(false);
const revealed = ref({});
const d = reactive({});
function fill(a) {
  Object.assign(d, { title: a.title || '', subtitle: a.subtitle || '', number: a.number ?? null, category: a.category || '', frequency: a.frequency || '',
    application_id: a.application_id || null, last_reviewed: a.last_reviewed || null, highlight: !!a.highlight, status: a.status || 'Active', content: a.content || '',
    steps: (a.steps || []).map(s => ({ description: s.description || '', notes: s.notes || '' })),
    secrets: (a.secrets || []).map(s => ({ id: s.id, label: s.label || '', secret: '' })) });
}
async function open(id) {
  try {
    sel.value = (await http.get(`itadmin/kb/${id}`)).row;
    editing.value = false;
    revealed.value = {};
    fill(sel.value);
  } catch (e) { message.error(errorOf(e)); }
}
function newArticle() { sel.value = { id: null }; fill({}); editing.value = true; }
function move(i, dir) { const s = d.steps.splice(i, 1)[0]; d.steps.splice(i + dir, 0, s); }
async function save() {
  saving.value = true;
  try {
    const res = sel.value.id ? await http.put(`itadmin/kb/${sel.value.id}`, d) : await http.post('itadmin/kb', d);
    message.success(L('Saved', 'Guardado'));
    crud.fetchRows();
    open(res.id);
  } catch (e) { message.error(errorOf(e)); } finally { saving.value = false; }
}
function remove() {
  Modal.confirm({ title: L('Delete this article, its steps and files?', '¿Eliminar este artículo, sus pasos y archivos?'), okType: 'danger', okText: L('Delete', 'Eliminar'),
    cancelText: L('Cancel', 'Cancelar'), async onOk() {
      try { await http.delete(`itadmin/kb/${sel.value.id}`); sel.value = null; crud.fetchRows(); } catch (e) { message.error(errorOf(e)); }
    } });
}
async function reveal(s) {
  try { revealed.value[s.id] = (await http.post(`itadmin/kb/secrets/${s.id}/reveal`)).secret; setTimeout(() => { delete revealed.value[s.id]; }, 30000); } catch (e) { message.error(errorOf(e)); }
}
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }
async function upload(file) {
  try { const fd = new FormData(); fd.append('file', file); await http.postForm(`itadmin/kb/${sel.value.id}/files`, fd); open(sel.value.id); crud.fetchRows(); } catch (e) { message.error(errorOf(e)); }
  return false;
}
async function download(f) {
  const c = getActingCompanyId();
  try { await http.download(`itadmin/kb/files/${f.id}${c ? `?company_id=${c}` : ''}`, f.name); } catch (e) { message.error(L('The file could not be downloaded.', 'No se pudo descargar el archivo.')); }
}
async function deleteFile(f) { try { await http.delete(`itadmin/kb/files/${f.id}`); open(sel.value.id); } catch (e) { message.error(errorOf(e)); } }
const useRouteQ = useRoute();
onMounted(async () => {
  try { opts.value = await http.get('itadmin/options'); apps.value = (await http.get('itadmin/c/applications', { limit: -1 })).rows || []; } catch (e) { /* lists only */ }
  crud.fetchRows();
  // ?open=ID: an article opened from elsewhere (an application's Procedures).
  const want = Number(useRouteQ.query.open);
  if (want) open(want);
});
</script>

<style scoped>
.kb-muted { color: #6b7280; font-size: 12px; }
.kb-star { color: #f2a600; margin-right: 4px; }
.kb-panel { padding: 10px 14px; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; max-height: calc(100vh - 150px); overflow-y: auto; }
.kb-ptitle { display: flex; justify-content: space-between; align-items: center; font-size: 16px; margin-bottom: 6px; }
.kb-sub { font-size: 14px; color: #374151; margin: 6px 0; }
.kb-text { white-space: pre-wrap; font-size: 13px; line-height: 1.5; }
.kb-steps { padding-left: 20px; margin-top: 8px; }
.kb-steps li { margin-bottom: 8px; }
.kb-note { background: #fffbeb; border-left: 3px solid #f2a600; padding: 2px 8px; font-size: 12px; margin-top: 2px; white-space: pre-wrap; }
.kb-h { font-weight: 700; margin: 12px 0 4px; font-size: 13px; }
.kb-h a { margin-left: 6px; }
.kb-secret { display: flex; gap: 8px; align-items: center; font-size: 12px; padding: 2px 0; }
.kb-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.kb-shown { background: #fef3c7; padding: 0 4px; border-radius: 3px; }
.kb-file { font-size: 12px; padding: 2px 0; }
.kb-x { margin-left: 8px; color: #9ca3af; }
.kb-estep { display: flex; gap: 6px; align-items: flex-start; margin-bottom: 6px; }
.kb-n { background: #e6f4ff; color: #0958d9; border-radius: 10px; min-width: 22px; text-align: center; font-size: 12px; margin-top: 4px; }
.kb-ein { flex: 1; }
.kb-eact { display: flex; flex-direction: column; gap: 2px; font-size: 12px; }
.kb-form :deep(.ant-form-item) { margin-bottom: 8px; }
</style>
