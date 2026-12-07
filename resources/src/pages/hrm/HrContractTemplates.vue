<template>
  <!-- RRHH -> Plantillas de contratos (user, 2026-12-07: "haz otro formulario en donde le permita al usuario editar los
       templates"): the list on the left, the template on the right. Editing a general model saves the company's own copy;
       "Restaurar original" removes the copy. The text is edited as it prints (contenteditable keeps the tables and the
       alignment of the models), or as HTML; {{...}} are filled with each employee's data when printing. -->
  <div class="page hrt">
    <a-row :gutter="14">
      <a-col :xs="24" :xl="8">
        <a-card size="small" class="panel">
          <div class="side-head"><h3>{{ tr('Templates', 'Plantillas') }}</h3>
            <a-button type="primary" size="small" @click="newTemplate"><PlusOutlined /> {{ tr('Add new', 'Agregar Nuevo') }}</a-button></div>
          <div class="hrt-scope" :class="{ gen: isGeneral }">{{ isGeneral
            ? tr('AdminSystem: the general models every company starts with. Pick a company above to edit its own copies.', 'AdminSystem: los modelos generales con los que empieza cada empresa. Elija una empresa arriba para editar sus copias propias.')
            : tr('Templates of this company: editing a general model saves its own copy.', 'Plantillas de esta empresa: al editar un modelo general se guarda su copia propia.') }}</div>
          <DataTable :crud="crud" :columns="columns" row-key="key" :row-click="r => open(r)" :selected-key="sel?.key ?? null" compact-toolbar table-key="hr-contract-templates">
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'name'"><a @click="open(record)">{{ record.name }}</a></template>
              <template v-else-if="column.key === 'modality'">{{ modalities[record.modality] || record.modality }}</template>
              <template v-else-if="column.key === 'origin'">
                <a-tag v-if="record.own && record.general" color="blue">{{ tr('Edited', 'Editada') }}</a-tag>
                <a-tag v-else-if="record.own" color="green">{{ tr('Own', 'Propia') }}</a-tag>
                <a-tag v-else>{{ tr('General', 'General') }}</a-tag>
              </template>
            </template>
          </DataTable>
        </a-card>
      </a-col>

      <DetailPanel :open="!!sel" :title="form.name" :xs="24" :xl="16" @close="sel = null">
        <a-card v-if="sel" size="small" class="panel">
          <a-form layout="vertical" class="hrt-form">
            <h3 class="sec-h">{{ sel.key ? tr('Template', 'Plantilla') : tr('New template', 'Nueva plantilla') }}</h3>
            <a-form-item :label="tr('Name', 'Nombre')" required><a-input v-model:value="form.name" :maxlength="120" /></a-form-item>
            <a-form-item :label="tr('Type', 'Modalidad')" required><a-select v-model:value="form.modality" :options="modalityOptions" /></a-form-item>
          </a-form>

          <div class="hrt-bar">
            <a-segmented v-model:value="mode" :options="[{ value: 'text', label: tr('Text', 'Texto') }, { value: 'html', label: 'HTML' }]" @change="switchMode" />
            <template v-if="mode === 'text'">
              <a-tooltip :title="tr('Bold', 'Negrita')"><a-button size="small" @mousedown.prevent="cmd('bold')"><BoldOutlined /></a-button></a-tooltip>
              <a-tooltip :title="tr('Italic', 'Cursiva')"><a-button size="small" @mousedown.prevent="cmd('italic')"><ItalicOutlined /></a-button></a-tooltip>
              <a-tooltip :title="tr('Underline', 'Subrayado')"><a-button size="small" @mousedown.prevent="cmd('underline')"><UnderlineOutlined /></a-button></a-tooltip>
              <a-tooltip :title="tr('Left', 'Izquierda')"><a-button size="small" @mousedown.prevent="cmd('justifyLeft')"><AlignLeftOutlined /></a-button></a-tooltip>
              <a-tooltip :title="tr('Centre', 'Centrar')"><a-button size="small" @mousedown.prevent="cmd('justifyCenter')"><AlignCenterOutlined /></a-button></a-tooltip>
              <a-tooltip :title="tr('Justify', 'Justificar')"><a-button size="small" @mousedown.prevent="cmd('justifyFull')"><MenuOutlined /></a-button></a-tooltip>
              <a-tooltip :title="tr('List', 'Lista')"><a-button size="small" @mousedown.prevent="cmd('insertUnorderedList')"><UnorderedListOutlined /></a-button></a-tooltip>
            </template>
            <a-dropdown :trigger="['click']">
              <a-button size="small"><CodeOutlined /> {{ tr('Insert data', 'Insertar dato') }}</a-button>
              <template #overlay>
                <a-menu class="hrt-ph-menu" @click="({ key }) => insert(key)">
                  <a-menu-item v-for="(label, k) in placeholders" :key="k"><b>{{ phText(k) }}</b> <span class="muted">{{ label }}</span></a-menu-item>
                </a-menu>
              </template>
            </a-dropdown>
          </div>

          <div v-show="mode === 'text'" ref="editorEl" class="hrt-doc" contenteditable="true" spellcheck="true" @input="fromEditor" @mouseup="saveRange" @keyup="saveRange" />
          <a-textarea v-show="mode === 'html'" ref="htmlEl" v-model:value="form.body" class="hrt-html" :auto-size="{ minRows: 18, maxRows: 30 }" spellcheck="false" />

          <div class="hrt-actions">
            <a-button type="primary" :loading="saving" @click="save"><SaveOutlined /> {{ tr('Save', 'Guardar') }}</a-button>
            <a-button :loading="previewing" @click="preview"><EyeOutlined /> {{ tr('Preview with an employee', 'Vista previa con un empleado') }}</a-button>
            <a-popconfirm v-if="sel.own && sel.general" :title="tr('Go back to the original text? Your changes are lost.', '¿Volver al texto original? Se pierden sus cambios.')" @confirm="remove">
              <a-button danger><UndoOutlined /> {{ tr('Restore original', 'Restaurar original') }}</a-button>
            </a-popconfirm>
            <a-popconfirm v-else-if="sel.own" :title="tr('Delete this template?', '¿Eliminar esta plantilla?')" @confirm="remove">
              <a-button danger><DeleteOutlined /> {{ tr('Delete', 'Eliminar') }}</a-button>
            </a-popconfirm>
            <a-button @click="sel = null">{{ tr('Cancel', 'Cancelar') }}</a-button>
            <span v-if="!isGeneral && sel.general && !sel.own" class="muted hrt-note">{{ tr('General model: saving makes this company\'s own copy.', 'Modelo general: al guardar se crea la copia propia de esta empresa.') }}</span>
          </div>
        </a-card>
      </DetailPanel>
    </a-row>
  </div>
</template>

<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { message } from 'ant-design-vue';
import { PlusOutlined, SaveOutlined, EyeOutlined, UndoOutlined, DeleteOutlined, BoldOutlined, ItalicOutlined, UnderlineOutlined, AlignLeftOutlined,
  AlignCenterOutlined, MenuOutlined, UnorderedListOutlined, CodeOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import DetailPanel from '../../components/DetailPanel.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useBarTitle } from '../../composables/useBarTitle';
import { useTr } from '../../lib/useTr';
import { printHtml } from '../../lib/hrPrint';
import http from '../../lib/http';

const tr = useTr();
useBarTitle(() => tr('Contract templates', 'Plantillas de contratos'));

const crud = useCrudTable('hr/contract-templates/manage', { rowsKey: 'templates', limit: 100 });
const modalities = computed(() => crud.payload.value?.modalities || {});
const isGeneral = computed(() => crud.payload.value?.scope === 'general');
const placeholders = computed(() => crud.payload.value?.placeholders || {});
const modalityOptions = computed(() => Object.entries(modalities.value).map(([value, label]) => ({ value, label })));
const columns = computed(() => [
  { title: tr('Name', 'Nombre'), key: 'name', dataIndex: 'name', ellipsis: true },
  { title: tr('Type', 'Modalidad'), key: 'modality', dataIndex: 'modality', width: 120, ellipsis: true },
  { title: '', key: 'origin', width: 80 },
]);

const sel = ref(null);
const form = reactive({ name: '', modality: 'fixed', body: '' });
const mode = ref('text');
const editorEl = ref(null);
const saving = ref(false);
const previewing = ref(false);
let range = null;
const phText = k => String.fromCharCode(123, 123) + k + String.fromCharCode(125, 125);   // shown as {{k}} (a literal pair of braces would end the template's own)

// The latest record selected when the list arrives (user's convention for list + detail screens).
watch(() => crud.rows.value, rows => { if (!sel.value && rows?.length) open(rows[0]); });

function open(r) {
  sel.value = r;
  Object.assign(form, { name: r.name, modality: r.modality, body: r.body || '' });
  toEditor();
}
function newTemplate() {
  sel.value = { key: null, own: false, general: false };
  Object.assign(form, { name: '', modality: 'fixed', body: '<h2 style="text-align:center">{{titulo}}</h2><p></p>' });
  toEditor();
}
function toEditor() { range = null; nextTick(() => { if (editorEl.value) editorEl.value.innerHTML = form.body; }); }
function fromEditor() { form.body = editorEl.value?.innerHTML || ''; }
function switchMode(m) { if (m === 'text') toEditor(); else fromEditor(); }
function saveRange() {
  const s = window.getSelection();
  if (s?.rangeCount && editorEl.value?.contains(s.anchorNode)) range = s.getRangeAt(0);
}
function cmd(c) { document.execCommand(c, false, null); fromEditor(); }

function insert(k) {
  const text = '{{' + k + '}}';
  if (mode.value === 'html') { form.body += text; return; }
  editorEl.value?.focus();
  const s = window.getSelection();
  if (range) { s.removeAllRanges(); s.addRange(range); }
  document.execCommand('insertText', false, text);
  fromEditor();
  saveRange();
}

async function save() {
  if (mode.value === 'text') fromEditor();
  if (!form.name.trim() || !form.body.trim()) { message.warning(tr('Name and text are required.', 'El nombre y el texto son obligatorios.')); return; }
  saving.value = true;
  try {
    const r = sel.value.key ? await http.put(`hr/contract-templates/${sel.value.key}`, form) : await http.post('hr/contract-templates', form);
    message.success(tr('Template saved.', 'Plantilla guardada.'));
    await crud.reload();
    const row = (crud.rows.value || []).find(x => x.key === r.key);
    if (row) open(row);
  } catch (e) { message.error(e?.data?.message || tr('Could not save.', 'No se pudo guardar.')); }
  finally { saving.value = false; }
}

async function remove() {
  try {
    await http.delete(`hr/contract-templates/${sel.value.key}`);
    message.success(tr('Done.', 'Listo.'));
    const key = sel.value.key;
    sel.value = null;
    await crud.reload();
    const row = (crud.rows.value || []).find(x => x.key === key) || crud.rows.value?.[0];
    if (row) open(row);
  } catch (e) { message.error(e?.data?.message || tr('Could not do it.', 'No se pudo.')); }
}

async function preview() {
  if (mode.value === 'text') fromEditor();
  previewing.value = true;
  try {
    const r = await http.post('hr/contract-templates/preview', { name: form.name, body: form.body });
    if (!printHtml(r.html)) message.warning(tr('Allow pop-ups to see it.', 'Permita las ventanas emergentes para verla.'));
  } catch (e) { message.error(e?.data?.message || tr('Could not show it.', 'No se pudo mostrar.')); }
  finally { previewing.value = false; }
}
</script>

<style scoped>
.side-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
.side-head h3 { margin: 0; font-size: 15px; }
.hrt-form { max-width: 620px; }
.hrt-bar { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin: 6px 0 8px; }
.hrt-doc { min-height: 420px; max-height: 62vh; overflow: auto; border: 1px solid rgba(128, 128, 128, 0.3); border-radius: 6px; padding: 24px 32px; background: #fff; color: #111;
  font-family: Arial, sans-serif; font-size: 12.5px; line-height: 1.55; outline: none; }
.hrt-doc :deep(p) { text-align: justify; margin: 0 0 10px; }
.hrt-doc :deep(h2) { font-size: 15px; margin-bottom: 18px; }
.hrt-html :deep(textarea), .hrt-html { font-family: Consolas, monospace; font-size: 12px; }
.hrt-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 10px; }
.hrt-note { font-size: 12px; }
.hrt-scope { font-size: 12px; padding: 4px 8px; border-radius: 6px; background: #eef4ff; margin-bottom: 8px; }
.hrt-scope.gen { background: #fff4e0; }
.muted { opacity: 0.6; }
</style>

<style>
.hrt-ph-menu { max-height: 360px; overflow: auto; min-width: 300px; }
</style>
