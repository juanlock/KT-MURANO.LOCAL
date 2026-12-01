<template>
  <a-drawer
    :open="open" placement="right" :width="drawerWidth" :closable="false" destroy-on-close
    class="task-drawer" :body-style="{ padding: '12px 16px' }" @close="close"
  >
    <template #title>
      <div class="td-head">
        <CheckSquareOutlined class="td-ic" />
        <span class="td-title"><span v-if="taskId" class="task-id">#{{ taskId }}</span>{{ form.title || tr('New task', 'Nueva tarea') }}</span>
      </div>
    </template>
    <template #extra>
      <a-space :size="6">
        <a-button size="small" @click="close">{{ tr('Close', 'Cerrar') }}</a-button>
        <template v-if="!ro">
        <a-button size="small" :loading="saving" @click="save()">{{ tr('Save', 'Guardar') }}</a-button>
        <a-button type="primary" size="small" :loading="saving" @click="saveAndClose">{{ tr('Save and close', 'Guardar y cerrar') }}</a-button>
        </template>
      </a-space>
    </template>

    <a-spin :spinning="loading">
      <!-- 1. The task's information, across the top (user, 2026-11-30: "una sección para la información de la tarea,
           todo superior; abajo a la izquierda los requerimientos y a la derecha las respuestas"). -->
      <div class="tinfo" :class="'st-' + (form.status || 'not_started')">
        <div class="tinfo-title">
          <a-input :disabled="ro" v-model:value="form.title" class="title-in" :placeholder="tr('Task name', 'Nombre de la tarea')" />
          <a-checkbox v-model:checked="form.is_meeting" class="is-meet" :disabled="ro">{{ tr('It is a meeting', 'Es una reunión') }}</a-checkbox>
        </div>
        <div class="tgrid">
          <div class="f"><span class="k">{{ tr('Objective', 'Objetivo') }}</span>
            <a-select :disabled="ro" v-model:value="form.objective_id" size="small" allow-clear class="v" :options="objectiveOptions" :placeholder="tr('No objective', 'Sin objetivo')" /></div>
          <div class="f"><span class="k">{{ tr('Stage', 'Etapa') }}</span>
            <a-select :disabled="ro" v-model:value="form.milestone_id" size="small" allow-clear class="v" :options="stageOptions" :placeholder="tr('No stage', 'Sin etapa')" /></div>
          <div class="f"><span class="k">{{ tr('Status', 'Estado') }}</span>
            <a-select :disabled="ro" v-model:value="form.status" size="small" class="v" :options="PROJECT_STATUSES()" /></div>
          <div class="f wide"><span class="k">{{ tr('Assigned', 'Asignada') }}</span>
            <a-select :disabled="ro" v-model:value="form.assigned_to" mode="multiple" size="small" class="v" option-filter-prop="label" :options="memberOptions" :placeholder="tr('Nobody', 'Nadie')" /></div>
          <div class="f"><span class="k">{{ tr('Priority', 'Prioridad') }}</span>
            <a-select :disabled="ro" v-model:value="form.priority" size="small" class="v" :options="TASK_PRIORITIES()" /></div>
          <div class="f"><span class="k">{{ tr('Starts', 'Inicio') }}</span>
            <a-date-picker :disabled="ro" v-model:value="form.start_date" size="small" class="v" value-format="YYYY-MM-DD" /></div>
          <div class="f"><span class="k">{{ tr('Due', 'Vence') }}</span>
            <a-date-picker :disabled="ro" v-model:value="form.end_date" size="small" class="v" value-format="YYYY-MM-DD" /></div>
          <div class="f"><span class="k">{{ tr('Hours', 'Horas') }}</span>
            <a-input-number :disabled="ro" v-model:value="form.estimated_hour" size="small" class="v" :min="0" :step="0.5" /></div>
          <div class="f"><span class="k">{{ tr('Progress', 'Avance') }}</span>
            <span class="v prog"><a-progress :percent="form.task_progress || 0" size="small" :stroke-color="progressColor(form.task_progress || 0)" /></span></div>
        </div>
      </div>

      <!-- A meeting (user, 2026-11-22): date and time, medium, link or place, the Outlook invitation. -->
      <div v-if="form.is_meeting" class="sec">
        <div class="sec-title fold" @click="toggle('meet')"><component :is="fold.meet ? RightOutlined : DownOutlined" class="caret" /><VideoCameraOutlined /> {{ tr('Meeting', 'Reunión') }}
          <span v-if="form.meeting_at" class="cnt">{{ dateTime(form.meeting_at) }}</span>
        </div>
        <div v-show="!fold.meet" class="meet">
          <div class="meet-row">
            <div class="m-f">
              <div class="lbl">{{ tr('Date and time', 'Fecha y hora') }}</div>
              <a-date-picker :disabled="ro" v-model:value="form.meeting_at" show-time :minute-step="5" size="small" class="w100" value-format="YYYY-MM-DD HH:mm" />
            </div>
            <div class="m-f">
              <div class="lbl">{{ tr('Medium', 'Medio') }}</div>
              <a-select :disabled="ro" v-model:value="form.meeting_medium" size="small" class="w100" allow-clear :options="mediumOptions" :placeholder="tr('Choose', 'Elegir')" />
            </div>
            <div class="m-f wide">
              <div class="lbl">{{ isPlace ? tr('Place', 'Lugar') : tr('Link (Zoom, Teams, Meet…)', 'Link (Zoom, Teams, Meet…)') }}</div>
              <a-input :disabled="ro" v-model:value="form.meeting_link" size="small" allow-clear :placeholder="isPlace ? tr('Address or office', 'Dirección u oficina') : 'https://zoom.us/j/…'">
                <template v-if="meetingUrl" #suffix>
                  <a :href="meetingUrl" target="_blank" rel="noopener" @click.stop><ExportOutlined /> {{ tr('Open', 'Abrir') }}</a>
                </template>
              </a-input>
            </div>
          </div>
          <div class="meet-inv">
            <a-upload :before-upload="onInvitation" :show-upload-list="false" accept=".ics,.msg,.eml,.vcs">
              <a-button size="small" :disabled="!taskId" :loading="invBusy"><template #icon><CalendarOutlined /></template>{{ tr('Outlook invitation (.ics / .msg)', 'Invitación de Outlook (.ics / .msg)') }}</a-button>
            </a-upload>
            <span class="muted small">{{ taskId ? tr('A .ics fills the date, time and link by itself; the file stays in Documents.', 'Un .ics llena solo la fecha, la hora y el link; el archivo queda en Documentos.') : tr('Save the task first.', 'Guarda la tarea primero.') }}</span>
          </div>
        </div>
      </div>

      <!-- 2. Requirement on the left, the solution / answer on the right. -->
      <a-row :gutter="14" class="rs">
        <a-col :xs="24" :md="12">
          <div class="side side-req">
            <div class="side-h"><FileTextOutlined /> {{ tr('Requirement', 'Requerimiento') }}</div>
            <div class="lbl">{{ tr('What we seek', 'Qué buscamos') }}</div>
            <a-textarea :disabled="ro" v-model:value="form.requirement" class="desc" :auto-size="{ minRows: 4, maxRows: 16 }" :placeholder="tr('What the client needs from this task', 'Qué necesita el cliente con esta tarea')" />
            <div class="lbl mt">{{ tr('Why', 'Por qué') }}</div>
            <a-textarea :disabled="ro" v-model:value="form.reason" class="desc why" :auto-size="{ minRows: 2, maxRows: 10 }" />
          </div>
        </a-col>
        <a-col :xs="24" :md="12">
          <div class="side side-sol">
            <div class="side-h"><CheckCircleOutlined /> {{ tr('Solution / answer', 'Solución / respuesta') }}<span v-if="activities.length" class="cnt">{{ activities.length }}</span>
              <span class="side-sub">{{ tr('what was done or agreed', 'lo que se hizo o se acordó') }}</span></div>
        <div v-if="!taskId" class="muted small">{{ tr('Save the task first.', 'Guarda la tarea primero.') }}</div>
        <template v-else>
          <div v-if="canWork" class="act-new">
            <a-textarea
              v-model:value="act.note" :auto-size="{ minRows: 4, maxRows: 12 }" class="act-note"
              :placeholder="tr('What was done or agreed…', 'Qué se hizo o qué se acordó…')"
            />
            <a-tooltip :title="tr('Hours spent on this (they add up in the Hours tab)', 'Horas dedicadas a esto (se suman en la pestaña Horas)')">
              <a-input-number v-model:value="act.hours" size="small" :min="0" :max="24" :step="0.5" class="act-pct" addon-after="h" />
            </a-tooltip>
            <a-tooltip :title="tr('Task progress after this', 'Avance de la tarea después de esto')">
              <a-input-number v-model:value="act.progress" size="small" :min="0" :max="100" :step="5" class="act-pct" addon-after="%" />
            </a-tooltip>
            <a-button type="primary" size="small" :loading="actSaving" :disabled="!act.note" @click="addActivity">
              <template #icon><PlusOutlined /></template>{{ tr('Record', 'Registrar') }}
            </a-button>
          </div>
          <div v-if="!activities.length" class="muted small pad">{{ tr('Nothing recorded yet.', 'Nada registrado todavía.') }}</div>
          <div v-for="a in activities" :key="a.id" class="act">
            <div class="act-meta">
              <span class="act-date">{{ dateTime(a.created_at) }}</span>
              <span class="act-user">{{ a.user }}</span>
              <a-tag v-if="a.hours" class="act-tag">{{ a.hours }} h</a-tag>
              <a-tag v-if="a.progress !== null" :color="a.progress >= 100 ? 'success' : 'processing'" class="act-tag">{{ a.progress }}%</a-tag>
              <a-button v-if="a.mine" type="text" size="small" danger class="act-del" @click="removeActivity(a)"><template #icon><DeleteOutlined /></template></a-button>
            </div>
            <!-- eslint-disable-next-line vue/no-v-html -- escaped + DOMPurify (lib/markdown) -->
            <div class="act-text md" :class="{ clip: !expanded[a.id] && a.note.length > 400 }" v-html="markdown(a.note)" />
            <a v-if="a.note.length > 400" class="more" @click="expanded[a.id] = !expanded[a.id]">{{ expanded[a.id] ? tr('See less', 'Ver menos') : tr('See more', 'Ver más') }}</a>
          </div>
        </template>
          </div>
        </a-col>
      </a-row>

      <!-- 3. Questions and answers in pairs: the question on the left, its answer on the right -- the meeting's points
           and the questions to the members (they answer from PREGUNTAS). -->
      <div v-if="form.is_meeting || (taskId && (!member || !ro))" class="sec">
        <div class="sec-title fold" @click="toggle('questions')"><component :is="fold.questions ? RightOutlined : DownOutlined" class="caret" /><QuestionCircleOutlined /> {{ tr('Questions and answers', 'Preguntas y respuestas') }}
          <span v-if="qCount.total" class="q-count" :class="{ pend: qCount.pending }">{{ qCount.pending ? tr(`${qCount.pending} pending`, `${qCount.pending} pendientes`) : tr(`${qCount.total} answered`, `${qCount.total} respondidas`) }}</span>
          <span v-if="form.is_meeting && pointCount" class="cnt">{{ tr('meeting', 'reunión') }} {{ answeredCount }}/{{ pointCount }}</span></div>
        <template v-if="!fold.questions">
          <div v-if="form.is_meeting" class="pts">
            <div class="pt-head"><span /><span>{{ tr('Meeting point / question', 'Punto de la reunión / pregunta') }}</span><span>{{ tr('Answer', 'Respuesta') }}</span><span /></div>
            <template v-for="(p, i) in form.meeting_points" :key="i">
              <!-- A section of the agenda (a file): what differs and how it affects the company (2026-11-30). -->
              <div v-if="p.kind === 'section'" class="pt-sec">
                <div class="pt-sec-top">
                  <div class="pt-sec-t">{{ p.title }}</div>
                  <div v-if="p.files?.length" class="pt-sec-files">
                    <a-button v-for="f in p.files" :key="f.id" size="small" :title="f.name" @click.stop="downloadFile(f)"><DownloadOutlined /> {{ f.label || f.name }}</a-button>
                  </div>
                </div>
                <div v-if="p.diff" class="pt-sec-d"><b>{{ tr('Difference', 'Diferencia') }}:</b> {{ p.diff }}</div>
                <table v-if="p.table && p.table.rows?.length" class="sec-tbl">
                  <thead><tr><th v-for="(c, ci) in p.table.cols" :key="ci" :class="cellClass(p.table, ci)">{{ c }}</th></tr></thead>
                  <tbody><tr v-for="(r, ri) in p.table.rows" :key="ri"><td v-for="(c, ci) in r" :key="ci" :class="cellClass(p.table, ci, c, canDrill(p, ri))"
                    @click="cellClass(p.table, ci, c, canDrill(p, ri)).link && openDrill(p, p.table.drill[ri], `${r[0]}: ${c}`)">{{ c }}<SearchOutlined v-if="cellClass(p.table, ci, c, canDrill(p, ri)).link" class="drill-ic" /></td></tr></tbody>
                </table>
                <div v-if="p.impact" class="pt-sec-i"><b>{{ tr('How it affects the company', 'En qué afecta a la empresa') }}:</b> {{ p.impact }}</div>
              </div>
              <div v-else class="pt" :class="{ done: !!(p.a || '').trim() || !!p.closed }">
                <span class="pt-n">{{ pointNo[i] }}</span>
                <div>
                  <div v-if="p.closed" class="pt-closed">{{ tr('Closed', 'Cerrado') }} — {{ p.closed }}</div>
                  <a-textarea v-model:value="p.q" :disabled="ro" :auto-size="{ minRows: 1, maxRows: 6 }" :placeholder="tr('What to ask or cover', 'Qué preguntar o tratar')" />
                  <div v-if="p.diff || p.impact" class="pt-det">
                    <div v-if="p.diff"><b>{{ tr('Difference', 'Diferencia') }}:</b> {{ p.diff }}</div>
                    <div v-if="p.impact"><b>{{ tr('Affects', 'Afecta') }}:</b> {{ p.impact }}</div>
                    <div v-if="p.fix" class="pt-fix"><b>{{ tr('What to do', 'Qué hacer') }}:</b> {{ p.fix }}</div>
                  </div>
                  <a-button v-if="p.drill && sectionAt(i)?.src?.diff" size="small" type="primary" ghost class="drill-btn" @click="openDrill(sectionAt(i), p.drill, p.q, p.fix)"><SearchOutlined /> {{ tr('See it in the Excel', 'Ver en el Excel') }}</a-button>
                </div>
                <a-textarea v-model:value="p.a" :disabled="ro" :auto-size="{ minRows: 1, maxRows: 8 }" :placeholder="tr('Answer given at the meeting', 'Respuesta dada en la reunión')" />
                <a-button v-if="!ro" type="text" size="small" danger @click="form.meeting_points.splice(i, 1)"><template #icon><DeleteOutlined /></template></a-button>
                <span v-else />
              </div>
            </template>
            <DiffDrill :open="drillState.open" :title="drillState.title" :src="drillState.src" :drill="drillState.drill" :fix="drillState.fix" @close="drillState.open = false" />
            <a-button v-if="!ro" size="small" type="dashed" @click="form.meeting_points.push({ q: '', a: '' })"><template #icon><PlusOutlined /></template>{{ tr('Add point', 'Agregar punto') }}</a-button>
          </div>
          <ProjectQuestions v-if="taskId && (!member || !ro)" :project-id="projectId" :task-id="taskId" :readonly="ro" paired />
        </template>
      </div>

      <!-- Documents, links and gallery -->
      <div class="sec">
        <div class="sec-title fold" @click="toggle('docs')"><component :is="fold.docs ? RightOutlined : DownOutlined" class="caret" /><PaperClipOutlined /> {{ tr('Documents, links and gallery', 'Documentos, enlaces y galería') }}</div>
        <div v-if="!taskId && !fold.docs" class="muted small">{{ tr('Save the task first.', 'Guarda la tarea primero.') }}</div>
        <ProjectDocuments v-else-if="!fold.docs" :key="docsKey" :readonly="!canWork" :project-id="projectId" :task-id="taskId" />
      </div>
    </a-spin>
  </a-drawer>
</template>

<script setup>
/**
 * A task in a panel from the right, half the screen (user, 2026-11-22): name; objective and description on the left; the
 * informative fields (stage, assigned, status, dates) grouped on the right; the agreements / activity log the assigned
 * person fills (date and time + progress, task_activities); documents, links and gallery. Compact, like Hordex.
 */
import { ref, reactive, computed, watch } from 'vue';
import { markdown } from '../../lib/markdown';
import { Modal, message } from 'ant-design-vue';
import { CheckSquareOutlined, PaperClipOutlined, PlusOutlined, DeleteOutlined, RightOutlined, DownOutlined, VideoCameraOutlined, CalendarOutlined, ExportOutlined, QuestionCircleOutlined, FileTextOutlined, CheckCircleOutlined, DownloadOutlined, SearchOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { cellClass, canDrill, downloadFile } from './agendaSections';
import DiffDrill from './DiffDrill.vue';

// The drill-down modal (2026-11-30) and the section a point of the agenda sits under.
const drillState = reactive({ open: false, title: '', src: null, drill: null, fix: '' });
function openDrill(section, drill, title, fix = '') {
  Object.assign(drillState, { open: true, title, src: section?.src || null, drill, fix: fix || '' });
}
function sectionAt(i) {
  const pts = form.meeting_points || [];
  for (let k = i; k >= 0; k--) if (pts[k]?.kind === 'section') return pts[k];
  return null;
}
import { useTr } from '../../lib/useTr';
import { useFormat } from '../../composables/useFormat';
import { useIsPhone } from '../../lib/useIsPhone';
import { PROJECT_STATUSES } from './projectStatus';
import { TASK_PRIORITIES, progressColor } from './workspaceOptions';
import ProjectDocuments from './ProjectDocuments.vue';
import ProjectQuestions from './ProjectQuestions.vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  projectId: { type: Number, required: true },
  taskId: { type: Number, default: null },
  // A new task: its stage / objective when opened from one.
  milestoneId: { type: Number, default: null },
  objectiveId: { type: Number, default: null },
  // A new task that is a meeting (the Reuniones tab's "Nueva reunión", 2026-11-30).
  meeting: { type: Boolean, default: false },
  // Opened from Mis proyectos by a member (2026-11-22): the task's data read only unless they edit the project.
  member: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'saved', 'update:taskId']);
const tr = useTr();
const { dateTime } = useFormat();
const isPhone = useIsPhone();
const drawerWidth = computed(() => (isPhone.value ? '100%' : 'max(70vw, 760px)')); // 70 % (user, 2026-11-22)

const loading = ref(false);
// Read only (a member who doesn't edit the project) / may record and upload (assigned to the task).
const ro = ref(false);
const canWork = ref(true);
const saving = ref(false);
const meta = ref({ stages: [], objectives: [], members: [], staff: [], manager_id: null, project: {} });
const form = ref({});
const dirty = ref(false);

const stageOptions = computed(() => (meta.value.stages || []).map(s => ({ value: s.id, label: s.title })));
const objectiveOptions = computed(() => (meta.value.objectives || []).map(o => ({ value: o.id, label: o.title })));
const memberOptions = computed(() => [
  ...(meta.value.members || []).map(m => ({ value: m.id, label: `${m.name}${m.role ? ' · ' + m.role : ''}` })),
  ...(meta.value.staff || []).map(m => ({ value: m.id, label: m.name })),
]);

function blank() {
  const stage = (meta.value.stages || []).find(s => s.id === props.milestoneId);
  const today = new Date().toISOString().slice(0, 10);
  const due = stage?.due_date ? String(stage.due_date).slice(0, 10) : today;
  return {
    is_meeting: !!props.meeting, meeting_at: null, meeting_medium: undefined, meeting_link: '', meeting_points: [],
    title: '', requirement: '', reason: '', objective_id: props.objectiveId || undefined, milestone_id: props.milestoneId || undefined,
    assigned_to: meta.value.manager_id ? [meta.value.manager_id] : [], status: 'not_started', priority: 'medium',
    start_date: today <= due ? today : due, end_date: due, estimated_hour: null, task_progress: 0,
  };
}

async function load() {
  loading.value = true;
  try {
    meta.value = await http.get(`projects/${props.projectId}/task-meta`);
    if (props.taskId) {
      const d = await http.get(props.member ? `my/tasks/${props.taskId}` : `tasks/${props.taskId}/edit`);
      ro.value = props.member && !d.can_edit;
      canWork.value = d.can_work !== undefined ? !!d.can_work : true;
      const x = d.task || {};
      form.value = {
        is_meeting: !!Number(x.is_meeting), meeting_at: x.meeting_at ? String(x.meeting_at).slice(0, 16) : null,
        meeting_medium: x.meeting_medium || undefined, meeting_link: x.meeting_link || '', meeting_points: parsePoints(x.meeting_points),
        title: x.title || '', requirement: x.requirement ?? (x.description || ''), reason: x.reason || '', objective_id: x.objective_id || undefined,
        milestone_id: x.milestone_id || undefined, assigned_to: d.assigned_employees || [], status: x.status || 'not_started',
        priority: x.priority || 'medium', start_date: x.start_date || null, end_date: x.end_date || null,
        estimated_hour: x.estimated_hour === null ? null : Number(x.estimated_hour), task_progress: Number(x.task_progress) || 0,
      };
      loadActivities();
    } else {
      form.value = blank();
      activities.value = [];
    }
    dirty.value = false;
  } catch (e) {
    message.error(tr('This task is not available.', 'Esta tarea no está disponible.'));
    emit('close');
  } finally { loading.value = false; }
}
// The task's questions (2026-11-30): how many, and the section opens by itself when one is still unanswered.
const qCount = ref({ total: 0, pending: 0 });
watch(() => [props.open, props.taskId], ([o]) => { if (o) { load(); loadQCount(); } }, { immediate: true });
async function loadQCount() {
  qCount.value = { total: 0, pending: 0 };
  if (!props.taskId) return;
  try {
    const r = await http.get(`projects/${props.projectId}/questions`, { task_id: props.taskId });
    const qs = r.questions || [];
    qCount.value = { total: qs.length, pending: qs.filter(q => q.status === 'pending').length };
    if (qCount.value.pending) fold.questions = false;
  } catch (e) { /* only a help */ }
}
watch(form, () => { dirty.value = true; }, { deep: true, flush: 'sync' });

async function saveAndClose() {
  if (await save()) emit('close');
}

/** Saves the task; true when it was saved. */
async function save() {
  if (!form.value.title) { message.warning(tr('Write the task name.', 'Escribe el nombre de la tarea.')); return false; }
  if (!form.value.start_date || !form.value.end_date) { message.warning(tr('Give the start and due dates.', 'Indica las fechas de inicio y fin.')); return false; }
  if (form.value.end_date < form.value.start_date) { message.warning(tr('The due date cannot be before the start.', 'La fecha de fin no puede ser anterior a la de inicio.')); return false; }
  saving.value = true;
  const body = {
    ...form.value, project_id: props.projectId, company_id: meta.value.project?.company_id,
    milestone_id: form.value.milestone_id || null, objective_id: form.value.objective_id || null,
    task_progress: form.value.status === 'completed' ? 100 : form.value.task_progress,
  };
  try {
    if (props.taskId) await http.put(`tasks/${props.taskId}`, body);
    else {
      const r = await http.post('tasks', body);
      if (r?.id) emit('update:taskId', r.id); // stays open: the log and documents become available
    }
    dirty.value = false;
    message.success(tr('Task saved.', 'Tarea guardada.'));
    emit('saved');
    return true;
  } catch (e) {
    const errs = e?.data?.errors ? Object.values(e.data.errors).flat() : [];
    message.error(errs[0] || e?.data?.message || tr('Could not save.', 'No se pudo guardar.'), 6);
    return false;
  } finally { saving.value = false; }
}

function close() {
  if (!dirty.value) { emit('close'); return; }
  Modal.confirm({
    title: tr('Close without saving?', '¿Cerrar sin guardar?'),
    content: tr('The changes to this task will be lost.', 'Se perderán los cambios de esta tarea.'),
    okText: tr('Close', 'Cerrar'), cancelText: tr('Keep editing', 'Seguir editando'), okType: 'danger',
    onOk: () => emit('close'),
  });
}

// ---- activity log
// Collapsible sections, remembered in this browser (2026-11-22).
const FOLD_KEY = 'murano.taskDrawer.fold';
const fold = reactive((() => { try { return { req: false, why: false, log: false, docs: false, meet: false, points: false, questions: false, ...JSON.parse(localStorage.getItem(FOLD_KEY) || '{}') }; } catch (e) { return { req: false, why: false, log: false, docs: false, questions: false }; } })());
function toggle(k) { fold[k] = !fold[k]; try { localStorage.setItem(FOLD_KEY, JSON.stringify(fold)); } catch (e) { /* private window */ } }

// ---- meeting
const mediumOptions = computed(() => [
  { value: 'Zoom', label: 'Zoom' }, { value: 'Teams', label: 'Microsoft Teams' }, { value: 'Meet', label: 'Google Meet' },
  { value: 'WhatsApp', label: 'WhatsApp' }, { value: 'Teléfono', label: tr('Phone', 'Teléfono') }, { value: 'Presencial', label: tr('In person', 'Presencial') },
]);
const isPlace = computed(() => form.value.meeting_medium === 'Presencial');
// Points / questions of the meeting with their answers (2026-11-22).
function parsePoints(v) {
  // Keeps a point's detail (diff / impact) and the section headers (2026-11-30).
  try { const a = typeof v === 'string' ? JSON.parse(v || '[]') : (v || []); return Array.isArray(a) ? a.map(p => (p.kind === 'section' ? { ...p } : { ...p, q: p.q || '', a: p.a || '' })) : []; } catch (e) { return []; }
}
const pointCount = computed(() => (form.value.meeting_points || []).filter(p => p.kind !== 'section').length);
const answeredCount = computed(() => (form.value.meeting_points || []).filter(p => p.kind !== 'section' && ((p.a || '').trim() || p.closed)).length);
// The number of each point, sections left out.
const pointNo = computed(() => { let n = 0; return (form.value.meeting_points || []).map(p => (p.kind === 'section' ? null : ++n)); });
const meetingUrl = computed(() => (/^https?:\/\/\S+$/i.test((form.value.meeting_link || '').trim()) ? form.value.meeting_link.trim() : null));
// Typing / pasting a link names its medium.
watch(() => form.value.meeting_link, v => {
  if (!v || form.value.meeting_medium) return;
  if (/zoom\.us/i.test(v)) form.value.meeting_medium = 'Zoom';
  else if (/teams\.(microsoft|live)\.com/i.test(v)) form.value.meeting_medium = 'Teams';
  else if (/meet\.google\.com/i.test(v)) form.value.meeting_medium = 'Meet';
});
// An Outlook / calendar invitation: kept in the task's documents; a .ics fills date, time and link.
const invBusy = ref(false);
function icsField(text, name) {
  const m = text.replace(/\r?\n[ \t]/g, '').match(new RegExp('^' + name + '(?:;[^:\\n]*)?:(.*)$', 'mi'));
  return m ? m[1].trim() : '';
}
function icsDate(v) {
  const m = String(v).match(/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})?(Z)?$/);
  if (!m) return null;
  const d = m[7] ? new Date(Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5])) : new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]);
  const p = n => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`;
}
async function onInvitation(file) {
  invBusy.value = true;
  try {
    if (/\.(ics|vcs)$/i.test(file.name)) {
      const text = await file.text();
      const at = icsDate(icsField(text, 'DTSTART'));
      const all = text.replace(/\\n/g, ' ');
      const link = icsField(text, 'URL') || (all.match(/https?:\/\/[^\s\\"<>]*(zoom\.us|teams\.microsoft\.com|teams\.live\.com|meet\.google\.com)[^\s\\"<>]*/i) || [])[0] || '';
      const loc = icsField(text, 'LOCATION').replace(/\\,/g, ',');
      if (at) form.value.meeting_at = at;
      if (link) form.value.meeting_link = link;
      else if (loc && !form.value.meeting_link) { form.value.meeting_link = loc; if (!/^https?:/i.test(loc)) form.value.meeting_medium = 'Presencial'; }
    }
    const fd = new FormData();
    fd.append('files[]', file);
    fd.append('task_id', props.taskId);
    fd.append('note', tr('Meeting invitation', 'Invitación de la reunión'));
    await http.postForm(`projects/${props.projectId}/documents`, fd);
    message.success(tr('Invitation saved; save the task to keep the date and link.', 'Invitación guardada; guarda la tarea para conservar la fecha y el link.'));
    docsKey.value += 1;
  } catch (e) {
    message.error(e?.data?.message || tr('Could not read the invitation.', 'No se pudo leer la invitación.'));
  } finally { invBusy.value = false; }
  return false;
}
const docsKey = ref(0);

const activities = ref([]);
const expanded = reactive({});
const act = ref({ note: '', progress: null, hours: null });
const actSaving = ref(false);
async function loadActivities() {
  const r = await http.get(`tasks/${props.taskId}/activities`);
  activities.value = r.activities || [];
  act.value = { note: '', progress: r.progress ?? null, hours: null };
}
async function addActivity() {
  actSaving.value = true;
  try {
    await http.post(`tasks/${props.taskId}/activities`, { note: act.value.note, progress: act.value.progress, hours: act.value.hours });
    const keepDirty = dirty.value;
    const r = await http.get(`tasks/${props.taskId}/activities`);
    activities.value = r.activities || [];
    form.value.task_progress = r.progress;
    form.value.status = r.status;
    act.value = { note: '', progress: r.progress, hours: null };
    dirty.value = keepDirty;
    emit('saved');
  } catch (e) {
    message.error(e?.data?.message || tr('Could not record it.', 'No se pudo registrar.'));
  } finally { actSaving.value = false; }
}
function removeActivity(a) {
  Modal.confirm({
    title: tr('Delete this entry?', '¿Eliminar este registro?'), okType: 'danger', okText: tr('Delete', 'Eliminar'), cancelText: tr('Cancel', 'Cancelar'),
    async onOk() { await http.delete(`task_activities/${a.id}`); await loadActivities(); },
  });
}
</script>

<style scoped>
.td-head { display: flex; align-items: center; gap: 6px; min-width: 0; }
/* Meeting points: number, question, answer beside it, delete (2026-11-22). */
.pts { display: flex; flex-direction: column; gap: 6px; }
.pt-head, .pt { display: grid; grid-template-columns: 22px 1fr 1fr 28px; gap: 8px; align-items: start; }
.pt-head { font-size: 11.5px; font-weight: 600; opacity: 0.6; }
.pt-n { font-weight: 700; padding-top: 5px; text-align: right; opacity: 0.6; }
.pt.done .pt-n { color: #16a34a; opacity: 1; }
/* The agenda by file: a section header and each point's detail (2026-11-30). */
.pt-sec { margin: 10px 0 4px; padding: 6px 10px; border-radius: 6px; background: rgba(79, 70, 229, 0.08); font-size: 12.5px; }
.pt-sec-t { font-weight: 700; color: #4338ca; margin-bottom: 2px; }
.pt-sec-d, .pt-sec-i { margin-top: 2px; }
.pt-sec-i { color: #b45309; }
.pt-det { font-size: 11.5px; opacity: 0.85; margin-top: 2px; padding-left: 4px; }
.sec-tbl { margin: 6px 0; border-collapse: collapse; font-size: 12px; font-variant-numeric: tabular-nums; background: #fff; }
.sec-tbl th, .sec-tbl td { padding: 3px 10px; border: 1px solid rgba(128, 128, 128, 0.25); white-space: nowrap; }
.sec-tbl th { background: rgba(79, 70, 229, 0.12); color: #3730a3; font-weight: 700; }
.sec-tbl tbody tr:nth-child(even) td { background: rgba(128, 128, 128, 0.05); }
.sec-tbl .r { text-align: right; }
.sec-tbl td.neg { color: #cf1322; font-weight: 600; }
.sec-tbl td.pos { color: #15803d; font-weight: 600; }
.sec-tbl td.link { cursor: pointer; text-decoration: underline dotted; }
.sec-tbl td.link:hover { background: rgba(79, 70, 229, 0.12) !important; }
.drill-ic { margin-left: 4px; font-size: 11px; color: #4f46e5; }
.drill-btn { margin-top: 4px; }
.pt-fix { color: #065f46; }
.sec-tbl td.why { white-space: normal; min-width: 220px; color: #475569; }
.pt-sec-top { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.pt-sec-top .pt-sec-t { flex: 1; min-width: 160px; }
.pt-sec-files { display: flex; gap: 4px; flex-wrap: wrap; margin-left: auto; }
.pt-det div:last-child { color: #b45309; }
@media (max-width: 767px) { .pt-head { display: none; } .pt { grid-template-columns: 22px 1fr 28px; } .pt > :nth-child(3) { grid-column: 2; } }
/* A long task name ends in … instead of running under the buttons. */
.task-drawer :deep(.ant-drawer-title) { min-width: 0; overflow: hidden; }
.td-ic { color: #6366f1; font-size: 18px; }
.td-title { font-size: 16px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.title-in { font-weight: 600; }
.w100 { width: 100%; }
.lbl { font-size: 11.5px; font-weight: 600; opacity: 0.6; text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 3px; }
.mt { margin-top: 10px; }
.desc { font-size: 13px; }
.left-col { display: flex; flex-direction: column; }
.grow { flex: 1 1 0; min-height: 64px; resize: none; }
.task-lbl { display: flex; align-items: center; justify-content: space-between; }
.is-meet { font-size: 12px; text-transform: none; letter-spacing: 0; font-weight: 500; opacity: 1; }
.meet { background: rgba(99, 102, 241, 0.05); border: 1px solid rgba(99, 102, 241, 0.2); border-radius: 8px; padding: 8px 10px; }
.meet-row { display: flex; gap: 10px; flex-wrap: wrap; }
.m-f { flex: 1 1 160px; min-width: 150px; }
.m-f.wide { flex: 2 1 280px; }
.meet-inv { display: flex; align-items: center; gap: 10px; margin-top: 8px; flex-wrap: wrap; }
.grow.why { flex-grow: 0.6; }
.info { background: rgba(128, 128, 128, 0.06); border: 1px solid rgba(128, 128, 128, 0.15); border-radius: 8px; padding: 6px 8px; transition: background 0.2s; }
/* The box takes its status colour (user, 2026-11-22): green done, blue in progress, red cancelled, light grey otherwise. */
.info.st-completed { background: rgba(22, 163, 74, 0.10); border-color: rgba(22, 163, 74, 0.35); }
.info.st-progress { background: rgba(37, 99, 235, 0.09); border-color: rgba(37, 99, 235, 0.32); }
.info.st-cancelled { background: rgba(220, 38, 38, 0.09); border-color: rgba(220, 38, 38, 0.32); }
.info.st-not_started, .info.st-hold { background: rgba(100, 116, 139, 0.10); border-color: rgba(100, 116, 139, 0.28); }
/* 1. The task's information across the top, coloured by its status (2026-11-30). */
.tinfo { border: 1px solid rgba(100, 116, 139, 0.28); background: rgba(100, 116, 139, 0.08); border-radius: 8px; padding: 8px 10px; }
.tinfo.st-completed { background: rgba(22, 163, 74, 0.09); border-color: rgba(22, 163, 74, 0.35); }
.tinfo.st-progress { background: rgba(37, 99, 235, 0.08); border-color: rgba(37, 99, 235, 0.32); }
.tinfo.st-cancelled { background: rgba(220, 38, 38, 0.08); border-color: rgba(220, 38, 38, 0.32); }
.tinfo-title { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; }
.tinfo-title .title-in { flex: 1; font-size: 15px; }
.tgrid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px 12px; }
.tgrid .f { display: flex; flex-direction: column; min-width: 0; }
.tgrid .f.wide { grid-column: span 3; }
.tgrid .k { font-size: 11px; font-weight: 600; opacity: 0.6; text-transform: uppercase; letter-spacing: 0.3px; }
.tgrid .v { width: 100%; }
@media (max-width: 640px) { .tgrid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .tgrid .f.wide { grid-column: span 2; } }
/* 2. Requirement (left) / solution (right). */
.rs { margin-top: 12px; }
.side { border-radius: 8px; padding: 8px 10px; height: 100%; border: 1px solid; }
.side-req { background: rgba(245, 158, 11, 0.07); border-color: rgba(245, 158, 11, 0.35); }
.side-sol { background: rgba(22, 163, 74, 0.06); border-color: rgba(22, 163, 74, 0.32); }
.side-h { font-weight: 700; font-size: 13px; margin-bottom: 6px; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.side-req .side-h { color: #b45309; }
.side-sol .side-h { color: #15803d; }
.side-sub { font-weight: 400; font-size: 11.5px; opacity: 0.7; }
@media (max-width: 767px) { .side-sol { margin-top: 10px; } }
.row { display: flex; align-items: center; gap: 6px; min-height: 30px; border-bottom: 1px dashed rgba(128, 128, 128, 0.15); }
.row:last-child { border-bottom: 0; }
.row.top { align-items: flex-start; padding-top: 3px; }
.k { width: 74px; flex: none; font-size: 12px; opacity: 0.65; }
.v { flex: 1; min-width: 0; width: 100%; }
/* Objective and assigned people shown whole, on several lines if needed (2026-11-22). */
.v :deep(.ant-select-selector) { height: auto !important; }
.v.ant-select-single :deep(.ant-select-selection-item) { white-space: normal !important; line-height: 1.35 !important; padding-top: 3px; padding-bottom: 3px; }
.v.ant-select-multiple :deep(.ant-select-selection-item) { height: auto; line-height: 20px; }
.v :deep(.ant-select-selection-overflow) { flex-wrap: wrap; }
.prog { padding: 0 6px; }
.sec { margin-top: 14px; padding-top: 10px; border-top: 1px solid rgba(128, 128, 128, 0.18); }
.sec-title { font-weight: 600; font-size: 13px; margin-bottom: 8px; color: #4f46e5; }
.q-count { margin-left: 8px; padding: 0 6px; border-radius: 8px; font-size: 11px; font-weight: 500; background: rgba(82, 196, 26, 0.15); color: #389e0d; }
.q-count.pend { background: rgba(229, 72, 77, 0.14); color: #cf1322; }
.fold { cursor: pointer; user-select: none; }
.fold:hover { opacity: 0.85; }
.caret { font-size: 10px; margin-inline-end: 5px; }
.cnt { margin-inline-start: 6px; font-size: 11px; background: rgba(99, 102, 241, 0.15); border-radius: 8px; padding: 0 6px; }
.act-new { display: flex; gap: 6px; align-items: flex-start; margin-bottom: 8px; }
.act-note { flex: 1; }
.act-pct { width: 96px; flex: none; }
.act { padding: 6px 8px; border-left: 3px solid #6366f1; background: rgba(99, 102, 241, 0.05); border-radius: 4px; margin-bottom: 6px; }
.act-meta { display: flex; align-items: center; gap: 8px; font-size: 11.5px; }
.act-date { font-weight: 600; }
.act-user { opacity: 0.7; }
.act-tag { margin: 0; }
.act-del { margin-inline-start: auto; }
.act-text { font-size: 13px; margin-top: 2px; overflow-wrap: anywhere; }
.act-text.clip { max-height: 132px; overflow: hidden; -webkit-mask-image: linear-gradient(#000 70%, transparent); mask-image: linear-gradient(#000 70%, transparent); }
.more { font-size: 12px; }
.md :deep(p) { margin: 0 0 6px; }
.md :deep(ul), .md :deep(ol) { margin: 0 0 6px; padding-inline-start: 18px; }
.md :deep(.md-h) { font-size: 13px; font-weight: 700; margin: 4px 0; }
.md :deep(.md-table) { border-collapse: collapse; margin: 4px 0 8px; font-size: 12px; }
.md :deep(.md-table th), .md :deep(.md-table td) { border: 1px solid rgba(128, 128, 128, 0.25); padding: 2px 6px; text-align: left; }
.md :deep(.md-table th) { background: rgba(128, 128, 128, 0.08); }
.md :deep(code) { font-size: 12px; background: rgba(128, 128, 128, 0.12); padding: 0 3px; border-radius: 3px; }
.muted { opacity: 0.6; }
.small { font-size: 12px; }
.pad { padding: 4px 0; }
</style>
