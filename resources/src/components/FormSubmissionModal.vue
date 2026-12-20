<template>
  <!-- One form submission in a window (2026-12-03, the Reclamos board: "el botón que muestre en modal el editar reclamo"):
       the form's fields in its layout, Previous / Next through the ids given, Mark attended with a note, Reply to the sender,
       PDF and Mark unread -- what Forms -> Submissions offers, without leaving the board. Needs forms_view (like the API). -->
  <a-modal v-model:open="open" :width="width" :footer="null" :title="sub ? `${L('Submission', 'Envío')} ${sub.ref}` : ''" class="fsm">
    <a-spin :spinning="busy">
      <template v-if="sub">
        <div class="fsm-nav">
          <a-button :disabled="pos <= 0" @click="go(-1)"><LeftOutlined /> {{ L('Previous', 'Anterior') }}</a-button>
          <span class="fsm-meta">
            <span v-if="ids.length > 1" class="mut">{{ pos + 1 }} / {{ ids.length }} · </span>{{ fmt(sub.created_at) }}
            <a-tag v-if="sub.attended_at" color="green" style="margin-left: 8px">{{ L('Attended', 'Atendido') }} {{ fmt(sub.attended_at) }}<span v-if="sub.attended_by_name"> · {{ sub.attended_by_name }}</span></a-tag>
            <a-tag v-else color="orange" style="margin-left: 8px">{{ L('Not attended', 'Sin atender') }}</a-tag>
          </span>
          <a-button :disabled="pos < 0 || pos >= ids.length - 1" @click="go(1)">{{ L('Next', 'Siguiente') }} <RightOutlined /></a-button>
        </div>
        <a-alert v-if="sub.attended_note" type="success" :message="sub.attended_note" style="margin-bottom: 6px; padding: 4px 10px; white-space: pre-wrap" />
        <div class="fsm-grid">
          <template v-for="(x, i) in items" :key="x.key || 'h' + i">
            <div v-if="x.heading" class="fsm-sec">{{ x.heading }}</div>
            <div v-else class="fsm-cell" :style="{ gridColumn: 'span ' + span(x) }">
              <div class="fsm-l">{{ (byKey[x.key].label || x.key).replace(/:$/, '') }}</div>
              <a v-if="byKey[x.key].type === 'file' && isFile(sub.data[x.key])" @click="download(x.key)"><PaperClipOutlined /> {{ sub.data[x.key].name }}</a>
              <span v-else class="fsm-v">{{ text(sub.data[x.key]) || '—' }}</span>
            </div>
          </template>
        </div>
        <a-space wrap style="margin-top: 10px">
          <a-button v-if="!sub.attended_at" type="primary" @click="noteOpen = true"><CheckOutlined /> {{ L('Mark attended', 'Marcar atendido') }}</a-button>
          <a-button v-else @click="attend(false)">{{ L('Not attended', 'Quitar atendido') }}</a-button>
          <a-tooltip :title="sub.reply_to || L('The submission has no valid email', 'El envío no tiene un correo válido')">
            <a-button :disabled="!sub.reply_to" @click="openReply"><SendOutlined /> {{ L('Reply', 'Responder') }}</a-button>
          </a-tooltip>
          <a-button :loading="pdfBusy" @click="pdf"><FilePdfOutlined /> PDF</a-button>
          <a-button @click="unread">{{ L('Mark unread', 'Marcar sin leer') }}</a-button>
          <a-button v-if="!sub.is_spam" danger :loading="busy" @click="spam(true)"><StopOutlined /> {{ L('Mark as spam', 'Marcar como spam') }}</a-button>
          <a-button v-else :loading="busy" @click="spam(false)">{{ L('Not spam', 'No es spam') }}</a-button>
        </a-space>
      </template>
    </a-spin>
  </a-modal>

  <a-modal v-model:open="noteOpen" :title="L('Mark attended', 'Marcar atendido')" :ok-text="L('Save', 'Guardar')" :confirm-loading="busy" @ok="attend(true)">
    <a-textarea v-model:value="note" :auto-size="{ minRows: 3, maxRows: 8 }" :placeholder="L('Note: what was done (optional)', 'Nota: qué se hizo (opcional)')" />
  </a-modal>

  <a-modal v-model:open="replyOpen" :title="L('Reply to the sender', 'Responder al remitente')" :ok-text="L('Send', 'Enviar')" :confirm-loading="busy" :width="620" @ok="sendReply">
    <a-form layout="vertical">
      <a-form-item :label="L('To', 'Para')"><a-input :value="sub && sub.reply_to" disabled /></a-form-item>
      <!-- The reply written for the message's topic (2026-12-04, Contáctenos): one click fills subject and text. -->
      <div v-if="topicReply" class="fsm-tr">
        <a-button size="small" type="dashed" @click="useTopicReply"><ThunderboltOutlined /> {{ L('Use the reply of', 'Usar la respuesta de') }} «{{ topicReply.topic }}»</a-button>
        <a-tag :color="topicReply.active ? 'green' : 'gold'">{{ topicReply.active ? L('Automatic: on', 'Automática: activa') : L('Suggested', 'Sugerida') }}</a-tag>
      </div>
      <a-form-item :label="L('Subject', 'Asunto')" required><a-input v-model:value="subject" :maxlength="190" /></a-form-item>
      <a-form-item :label="L('Message', 'Mensaje')" required><a-textarea v-model:value="msg" :auto-size="{ minRows: 6, maxRows: 14 }" :maxlength="10000" /></a-form-item>
      <div class="mut">{{ L('Their original message is quoted below. The submission is marked attended.', 'Su mensaje original va citado debajo. El envío queda marcado como atendido.') }}</div>
    </a-form>
  </a-modal>
</template>

<script setup>
import { computed, ref } from 'vue';
import { message } from 'ant-design-vue';
import { LeftOutlined, RightOutlined, CheckOutlined, SendOutlined, FilePdfOutlined, PaperClipOutlined, ThunderboltOutlined, StopOutlined } from '@ant-design/icons-vue';
import dayjs from 'dayjs';
import http from '../lib/http';
import { useUiStore } from '../stores/ui';

const emit = defineEmits(['changed']);
const ui = useUiStore();
const L = (en, es) => (String(ui.locale || 'en').startsWith('es') ? es : en);
const fmt = d => (d ? dayjs(d).format('DD-MM-YYYY HH:mm') : '');
const isFile = v => v && typeof v === 'object' && !Array.isArray(v) && v.path;
const text = v => (Array.isArray(v) ? v.join(', ') : isFile(v) ? v.name : (v ?? '').toString());
const width = computed(() => (window.innerWidth < 700 ? '100%' : Math.min(1000, window.innerWidth - 80)));

const open = ref(false);
const busy = ref(false);
const sub = ref(null);
const fields = ref([]);
const layout = ref([]);
const formName = ref('');
const ids = ref([]);
const pos = computed(() => (sub.value ? ids.value.indexOf(sub.value.id) : -1));
const byKey = computed(() => Object.fromEntries(fields.value.map(f => [f.key, f])));
const items = computed(() => (layout.value.length ? layout.value : fields.value.map(f => ({ key: f.key, width: 'full' }))).filter(x => x.heading || byKey.value[x.key]));
function span(x) {
  const t = byKey.value[x.key].type;
  const s = t === 'textarea' || t === 'file' ? 4 : x.width !== 'half' && ['text', 'email', 'phone', 'url'].includes(t) ? 2 : 1;
  return window.innerWidth < 900 ? Math.min(s, 2) : s;
}

async function load(id) {
  busy.value = true;
  try {
    const r = await http.get(`forms/submissions/${id}`);
    sub.value = r.submission; fields.value = r.fields || []; layout.value = r.layout || []; formName.value = r.form?.name || '';
    formId.value = r.form?.id || r.submission?.form_id || null;
    emit('changed', r.submission);
  } catch (e) { message.error(e?.data?.message || e.message); } finally { busy.value = false; }
}
/** Open submission `id`; `list` = the ids to step through with Previous / Next. */
function show(id, list = []) {
  ids.value = list.length ? list : [id];
  sub.value = null;
  open.value = true;
  load(id);
}
const go = d => load(ids.value[pos.value + d]);

const noteOpen = ref(false);
const note = ref('');
async function attend(on) {
  busy.value = true;
  try {
    const r = await http.put(`forms/submissions/${sub.value.id}`, { attended: on, note: on ? note.value : null });
    sub.value = { ...sub.value, ...r.submission };
    emit('changed', sub.value);
    noteOpen.value = false; note.value = '';
  } catch (e) { message.error(e?.data?.message || e.message); } finally { busy.value = false; }
}
async function spam(on) {
  busy.value = true;
  try {
    const r = await http.put(`forms/submissions/${sub.value.id}`, { spam: on });
    sub.value = { ...sub.value, ...r.submission };
    emit('changed', sub.value);
    message.success(on ? L('Marked as spam', 'Marcado como spam') : L('No longer spam', 'Ya no es spam'));
  } catch (e) { message.error(e?.data?.message || e.message); } finally { busy.value = false; }
}
async function unread() {
  await http.put(`forms/submissions/${sub.value.id}`, { is_read: false });
  emit('changed', { ...sub.value, is_read: false });
  open.value = false;
}

const replyOpen = ref(false);
const subject = ref('');
const msg = ref('');
const formId = ref(null);
const topicReply = ref(null);
// The topic's reply, when the form has one for what this message picked (forms/{id}/topic-replies).
async function loadTopicReply() {
  topicReply.value = null;
  if (!formId.value) return;
  try {
    const r = await http.get(`forms/${formId.value}/topic-replies`);
    const t = r.topic_field ? String(sub.value?.data?.[r.topic_field] ?? '').trim() : '';
    topicReply.value = (r.replies || []).find(x => x.topic === t && String(x.message || '').trim()) || null;
  } catch (e) { topicReply.value = null; }
}
function useTopicReply() {
  const name = String(sub.value?.data?.full_name ?? sub.value?.data?.name ?? '').trim();
  const fill = s => String(s || '').replaceAll('{number}', sub.value.ref).replaceAll('{name}', name).replaceAll('{form}', formName.value);
  subject.value = fill(topicReply.value.subject) || subject.value;
  msg.value = fill(topicReply.value.message);
}
function openReply() { subject.value = `Re: ${formName.value} - ${sub.value.ref}`; msg.value = ''; replyOpen.value = true; loadTopicReply(); }
async function sendReply() {
  if (!subject.value.trim() || !msg.value.trim()) return message.warning(L('Write the subject and the message.', 'Escribe el asunto y el mensaje.'));
  busy.value = true;
  try {
    await http.post(`forms/submissions/${sub.value.id}/reply`, { subject: subject.value, message: msg.value });
    message.success(L('Reply sent to ', 'Respuesta enviada a ') + sub.value.reply_to);
    replyOpen.value = false;
    await load(sub.value.id);
  } catch (e) { message.error(e?.data?.message || L('Could not send it.', 'No se pudo enviar.')); } finally { busy.value = false; }
}

const pdfBusy = ref(false);
async function save(blob, name) {
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob); a.download = name; a.click(); URL.revokeObjectURL(a.href);
}
async function pdf() {
  pdfBusy.value = true;
  try { await save(await http.blob(`forms/submissions/${sub.value.id}/pdf`, true), `${formName.value || 'form'} ${sub.value.ref}.pdf`); } catch (e) { message.error(e.message); } finally { pdfBusy.value = false; }
}
async function download(key) {
  try { await save(await http.blob(`forms/submissions/${sub.value.id}/file/${key}`, true), sub.value.data[key].name || 'file'); } catch (e) { message.error(e.message); }
}
defineExpose({ show });
</script>

<style scoped>
.fsm-nav { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 8px; }
.fsm-meta { font-size: 13px; text-align: center; }
.mut { opacity: 0.65; font-size: 13px; }
.fsm-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px 12px; }
.fsm-sec { grid-column: 1 / -1; font-weight: 600; font-size: 13px; margin-top: 6px; padding: 3px 8px; border-radius: 4px; background: #e6f4ff; color: #0958d9; }
.fsm-cell { min-width: 0; }
.fsm-tr { display: flex; align-items: center; gap: 8px; margin: -4px 0 10px; }
.fsm-l { font-size: 12px; opacity: 0.65; }
.fsm-v { font-size: 13px; white-space: pre-wrap; word-break: break-word; }
</style>
