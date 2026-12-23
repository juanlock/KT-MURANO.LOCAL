<template>
  <a-modal
    :open="open" :title="title" :width="640" :footer="null" destroy-on-close
    wrap-class-name="transfer-modal" @cancel="$emit('close')"
  >
    <!-- Done: the link to copy -->
    <div v-if="result" class="done">
      <div class="done-ic"><CheckCircleFilled /></div>
      <h3>{{ kind === 'send' ? L('Send ready', 'Envío listo') : L('Request ready', 'Solicitud lista') }}</h3>
      <p v-if="result.emails" class="mut">{{ L(`The link went to ${result.emails} recipient(s) by email.`, `El enlace se envió por correo a ${result.emails} destinatario(s).`) }}</p>
      <a-input-group compact class="link-row">
        <a-input :value="result.link" readonly style="width: calc(100% - 110px)" />
        <a-button type="primary" style="width: 110px" @click="copy(result.link)"><CopyOutlined /> {{ L('Copy', 'Copiar') }}</a-button>
      </a-input-group>
      <p v-if="form.password" class="warn">{{ L('Give the password separately (phone, WhatsApp) -- never in the same email as the link.', 'Da la contraseña por separado (teléfono, WhatsApp), nunca en el mismo correo que el enlace.') }}</p>
      <div class="done-actions"><a-button @click="$emit('close')">{{ L('Close', 'Cerrar') }}</a-button></div>
    </div>

    <a-form v-else layout="horizontal" :label-col="{ span: 7 }" :wrapper-col="{ span: 17 }" class="tf-form" @submit.prevent>
      <h3 class="sec-h">{{ kind === 'send' ? L('Files', 'Archivos') : L('Where the files go', 'Dónde llegan los archivos') }}</h3>
      <template v-if="kind === 'send'">
        <a-form-item :label="L('Files', 'Archivos')" required>
          <div class="files-row">
            <a-select
              v-model:value="form.document_ids" mode="multiple" show-search :filter-option="false"
              :options="docOptions" :placeholder="L('Pick from the archive…', 'Elige del archivo…')"
              :loading="searching" :not-found-content="searching ? undefined : L('No files', 'Sin archivos')"
              class="files-select" @search="searchDocs" @dropdown-visible-change="o => o && !found.length && searchDocs('')"
            />
            <a-upload :show-upload-list="false" multiple :before-upload="uploadNew">
              <a-button :loading="uploading"><CloudUploadOutlined /> {{ L('Upload', 'Subir archivo') }}</a-button>
            </a-upload>
          </div>
          <div v-if="uploading" class="hint">{{ L('Uploading', 'Subiendo') }}… {{ progress }} %</div>
        </a-form-item>
        <a-form-item :label="L('Download limit', 'Límite de descargas')">
          <a-input-number v-model:value="form.max_downloads" :min="1" :max="100000" style="width: 140px" :placeholder="L('No limit', 'Sin límite')" />
          <a-tooltip :title="L('Every file downloaded counts one, the zip of all counts one.', 'Cada archivo descargado cuenta uno; el zip de todos cuenta uno.')"><InfoCircleOutlined class="hint-ic" /></a-tooltip>
        </a-form-item>
      </template>
      <template v-else>
        <a-form-item :label="L('Folder', 'Carpeta')">
          <a-tree-select
            v-model:value="form.folder_id" allow-clear tree-default-expand-all :tree-data="folderOptions"
            :field-names="{ label: 'title', value: 'value', children: 'children' }" :placeholder="L('Uncategorised', 'Sin carpeta')"
          />
        </a-form-item>
        <a-form-item :label="L('Files allowed', 'Archivos permitidos')">
          <a-input-number v-model:value="form.max_files" :min="1" :max="1000" style="width: 140px" :placeholder="L('No limit', 'Sin límite')" />
        </a-form-item>
      </template>

      <h3 class="sec-h">{{ L('Who and what', 'Para quién') }}</h3>
      <a-form-item :label="L('Title', 'Título')" required>
        <a-input v-model:value="form.title" :maxlength="191" />
      </a-form-item>
      <a-form-item :label="L('Recipients', 'Destinatarios')">
        <a-select
          v-model:value="form.recipients" mode="tags" :token-separators="[',', ';', ' ']" :open="false"
          :placeholder="L('Emails (Enter after each one)', 'Correos (Enter después de cada uno)')"
        />
        <div v-if="rules.domains" class="hint">{{ L('Allowed domains', 'Dominios permitidos') }}: {{ rules.domains }}</div>
      </a-form-item>
      <a-form-item :label="L('Message', 'Mensaje')">
        <a-textarea v-model:value="form.message" :rows="3" :maxlength="5000" />
      </a-form-item>

      <h3 class="sec-h">{{ L('Security', 'Seguridad') }}</h3>
      <a-form-item :label="L('Expires in', 'Vence en')" required>
        <a-input-number v-model:value="form.expires_days" :min="1" :max="rules.max_days" style="width: 110px" />
        <span class="unit">{{ L('days', 'días') }} ({{ L('max.', 'máx.') }} {{ rules.max_days }})</span>
      </a-form-item>
      <a-form-item :label="L('Password', 'Contraseña')">
        <a-input-password v-model:value="form.password" :maxlength="100" autocomplete="new-password" style="width: calc(100% - 96px)" :placeholder="L('Optional (6+ characters)', 'Opcional (6+ caracteres)')" />
        <a-button style="width: 90px; margin-left: 6px" @click="genPassword">{{ L('Generate', 'Generar') }}</a-button>
      </a-form-item>
      <a-form-item :label="L('Verify email', 'Verificar correo')">
        <a-switch v-model:checked="form.require_verification" :disabled="!form.recipients.length" />
        <span class="unit">{{ L('Only the recipients, with a code sent to their email', 'Solo los destinatarios, con un código enviado a su correo') }}</span>
      </a-form-item>

      <h3 class="sec-h">{{ L('Notices', 'Avisos') }}</h3>
      <a-form-item :label="L('Email the link', 'Enviar el enlace')">
        <a-switch v-model:checked="form.send_email" :disabled="!form.recipients.length" />
        <span class="unit">{{ L('to the recipients now', 'a los destinatarios ahora') }}</span>
      </a-form-item>
      <a-form-item :label="L('Notify me', 'Avisarme')">
        <a-switch v-model:checked="form.notify_owner" />
        <span class="unit">{{ kind === 'send' ? L('when they download', 'cuando descarguen') : L('when they upload', 'cuando suban archivos') }}</span>
      </a-form-item>
      <a-form-item :label="L('Page language', 'Idioma de la página')">
        <a-radio-group v-model:value="form.lang" option-type="button" size="small"
          :options="[{ value: 'es', label: 'Español' }, { value: 'en', label: 'English' }]" />
      </a-form-item>

      <div class="actions">
        <a-button @click="$emit('close')">{{ L('Cancel', 'Cancelar') }}</a-button>
        <a-button type="primary" :loading="saving" @click="submit">
          <SendOutlined /> {{ kind === 'send' ? L('Create send', 'Crear envío') : L('Create request', 'Crear solicitud') }}
        </a-button>
      </div>
    </a-form>
  </a-modal>
</template>

<script setup>
/**
 * Document Archive -> Transfers (2026-12-23): a SEND (archive files to people by a secure link) or a REQUEST (a link for
 * people to upload files into a folder), with expiry, password, email verification, download / file limits and notices.
 * API: documents/shares/send | documents/shares/request (DocumentShareController).
 */
import { ref, reactive, computed, watch } from 'vue';
import { message } from 'ant-design-vue';
import { CheckCircleFilled, CopyOutlined, SendOutlined, InfoCircleOutlined, CloudUploadOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { uploadForm } from '../../lib/upload';
import { useUiStore } from '../../stores/ui';
import { sortByLabel } from '../../lib/filterOptions';

const props = defineProps({
  open: { type: Boolean, default: false },
  kind: { type: String, default: 'send' },             // send | request
  documents: { type: Array, default: () => [] },       // preselected [{ id, title, file_name }]
  folders: { type: Array, default: () => [] },         // flat [{ id, name, parent_id }]
  defaultFolderId: { type: [Number, null], default: null },
});
const emit = defineEmits(['close', 'done', 'uploaded']);

const ui = useUiStore();
const L = (en, es) => (String(ui.locale || 'en').startsWith('es') ? es : en);
const title = computed(() => (props.kind === 'send' ? L('Send files', 'Enviar archivos') : L('Request files', 'Solicitar archivos')));

const rules = reactive({ max_days: 30, domains: '' });
const result = ref(null);
const saving = ref(false);
const searching = ref(false);
const found = ref([]);

const blank = () => ({
  document_ids: [], title: '', recipients: [], message: '', expires_days: 7, password: '', require_verification: false,
  max_downloads: null, max_files: null, folder_id: null, send_email: true, notify_owner: true,
  lang: String(ui.locale || 'es').startsWith('en') ? 'en' : 'es',
});
const form = reactive(blank());

watch(() => props.open, async (o) => {
  if (!o) return;
  Object.assign(form, blank());
  result.value = null;
  found.value = props.documents.map(d => ({ value: d.id, label: d.title || d.file_name }));
  form.document_ids = props.documents.map(d => d.id);
  form.folder_id = props.defaultFolderId;
  if (props.kind === 'send' && props.documents.length === 1) form.title = props.documents[0].title || props.documents[0].file_name;
  // The latest files of the archive are in the list from the start (newest first), not only after typing.
  if (props.kind === 'send') searchDocs('', true);
  try {
    const r = await http.get('documents/shares/rules');
    rules.max_days = r.max_days || 30;
    rules.domains = r.domains || '';
    if (form.expires_days > rules.max_days) form.expires_days = rules.max_days;
  } catch (e) { /* defaults */ }
});

watch(() => form.recipients.length, (n) => { if (!n) { form.require_verification = false; form.send_email = false; } else if (n === 1) form.send_email = true; });

// Newest first on purpose (not alphabetical): the file just uploaded is the one people look for.
const docOptions = computed(() => found.value);

let timer = null;
function searchDocs(q, now = false) {
  clearTimeout(timer);
  timer = setTimeout(async () => {
    searching.value = true;
    try {
      const r = await http.get('documents', { params: { search: q || '', limit: 50, page: 1, SortField: 'created_at', SortType: 'desc' } });
      const keep = found.value.filter(o => form.document_ids.includes(o.value));
      const fresh = (r.documents || []).map(d => ({ value: d.id, label: d.title || d.file_name }));
      found.value = [...keep, ...fresh.filter(f => !keep.some(k => k.value === f.value))];
    } finally { searching.value = false; }
  }, now ? 0 : 250);
}

// "Subir archivo": the file goes into the archive (the open folder, if any) and is picked at once.
const uploading = ref(false);
const progress = ref(0);
let batch = [];
let batchTimer = null;
function uploadNew(file) {
  batch.push(file);
  clearTimeout(batchTimer);
  batchTimer = setTimeout(sendBatch, 50);   // several files picked together go in one upload
  return false;
}
async function sendBatch() {
  const files = batch;
  batch = [];
  const fd = new FormData();
  files.forEach(f => fd.append('files[]', f));
  if (props.defaultFolderId) fd.append('folder_id', props.defaultFolderId);
  uploading.value = true;
  progress.value = 0;
  try {
    const res = await uploadForm('documents', fd, p => { progress.value = p; });
    if (res.status >= 200 && res.status < 300 && res.data?.ids?.length) {
      const ids = res.data.ids;
      const added = ids.map((id, i) => ({ value: id, label: (files[i]?.name || '').replace(/\.[^.]+$/, '') || `#${id}` }));
      found.value = [...added, ...found.value.filter(o => !ids.includes(o.value))];
      form.document_ids = [...new Set([...form.document_ids, ...ids])];
      if (!form.title && files.length === 1) form.title = added[0].label;
      message.success(L(`${ids.length} file(s) uploaded and selected.`, `${ids.length} archivo(s) subido(s) y elegido(s).`));
      emit('uploaded');
    } else {
      const errs = res.data?.errors ? Object.values(res.data.errors)[0] : null;
      message.error((Array.isArray(errs) && errs[0]) || res.data?.message || L('Could not upload.', 'No se pudo subir.'));
    }
  } catch (e) {
    message.error(e?.response?.data?.message || L('Could not upload.', 'No se pudo subir.'));
  } finally {
    uploading.value = false;
  }
}

const folderOptions = computed(() => {
  const by = {};
  props.folders.forEach(f => { (by[f.parent_id || 0] ||= []).push(f); });
  const build = (pid) => sortByLabel((by[pid] || []).map(f => ({ title: f.name, label: f.name, value: f.id, children: build(f.id) })));
  return build(0);
});

function genPassword() {
  const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  const a = new Uint32Array(12);
  crypto.getRandomValues(a);
  form.password = Array.from(a, n => abc[n % abc.length]).join('');
}

async function copy(text) {
  try { await navigator.clipboard.writeText(text); message.success(L('Link copied', 'Enlace copiado')); } catch (e) { /* manual */ }
}

async function submit() {
  if (props.kind === 'send' && !form.document_ids.length) return message.warning(L('Pick at least one file.', 'Elige al menos un archivo.'));
  if (!form.title.trim()) return message.warning(L('Give it a title.', 'Ponle un título.'));
  if (form.password && form.password.length < 6) return message.warning(L('The password needs 6 characters or more.', 'La contraseña necesita 6 caracteres o más.'));
  const bad = form.recipients.filter(e => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e));
  if (bad.length) return message.warning(L('Not an email: ', 'No es un correo: ') + bad.join(', '));
  saving.value = true;
  try {
    const body = { ...form, password: form.password || null };
    const r = await http.post(props.kind === 'send' ? 'documents/shares/send' : 'documents/shares/request', body);
    result.value = r;
    emit('done', r);
  } catch (e) {
    message.error(e?.response?.data?.message || L('Could not create it.', 'No se pudo crear.'));
  } finally {
    saving.value = false;
  }
}
</script>

<style scoped>
.tf-form :deep(.ant-form-item) { margin-bottom: 10px; }
.files-row { display: flex; gap: 6px; align-items: flex-start; }
.files-select { flex: 1; min-width: 0; }
.sec-h { margin: 6px 0 10px; }
.unit { margin-left: 8px; color: rgba(0, 0, 0, 0.55); }
.hint { font-size: 13px; color: rgba(0, 0, 0, 0.55); margin-top: 4px; }
.hint-ic { margin-left: 8px; color: rgba(0, 0, 0, 0.45); }
.actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
.done { text-align: center; padding: 8px 4px; }
.done-ic { font-size: 40px; color: #389e0d; }
.done h3 { margin: 6px 0; }
.mut { color: rgba(0, 0, 0, 0.55); }
.link-row { display: flex; margin: 14px 0 10px; }
.warn { background: #fffbe6; color: #ad6800; border-radius: 6px; padding: 8px 10px; font-size: 13px; }
.done-actions { margin-top: 12px; }
</style>
