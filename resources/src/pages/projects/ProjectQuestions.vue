<template>
  <!-- Project questions for the team (user, 2026-11-23: "¿cómo genero una nueva pregunta para los miembros del proyecto..
       desde las tareas?"): in a task's panel (only that task's) and as the project's "Preguntas" view (all). -->
  <div class="pq">
    <div class="pq-bar">
      <!-- The project's questions as a tab (user, 2026-11-30): pending / answered / all, each with its task (a click opens it). -->
      <!-- Every question of the project in one place (user, 2026-11-30): the questions to the members and the meetings'
           points, each with its task and its stage; filter by state, by origin and by stage. -->
      <span v-if="!taskId" class="pq-filters">
        <!-- The same "Solo pendientes" switch as Objectives and Stages (user, 2026-11-30: "no hagas diferente"). -->
        <a-switch size="small" :checked="onlyPending" @change="setOnlyPending" />
        <span class="only-pend" @click="setOnlyPending(!onlyPending)">{{ tr('Only pending', 'Solo pendientes') }}</span>
        <span class="muted">{{ allPending }} {{ tr('pending', 'pendientes') }} · {{ allRows.length - allPending }} {{ tr('answered', 'respondidas') }}</span>
        <a-select v-model:value="origin" size="small" class="pq-sel" :options="[
          { value: 'all', label: tr('Members and meetings', 'Miembros y reuniones') },
          { value: 'members', label: tr('Questions to the members', 'Preguntas a los miembros') },
          { value: 'meetings', label: tr('Meeting points', 'Puntos de reuniones') }]" />
        <a-select v-model:value="stageFilter" size="small" class="pq-sel" allow-clear :placeholder="tr('Every stage', 'Todas las etapas')" :options="stageOptions" />
        <a-button size="small" type="link" @click="setAll(!allExpanded)">{{ allExpanded ? tr('Collapse all', 'Contraer todo') : tr('Expand all', 'Expandir todo') }}</a-button>
      </span>
      <span v-else class="muted">{{ tr(`${pendingCount} pending · ${rows.length - pendingCount} answered`, `${pendingCount} pendientes · ${rows.length - pendingCount} respondidas`) }}</span>
      <a-button v-if="!readonly" type="primary" size="small" @click="openNew"><PlusOutlined /> {{ tr('New question', 'Nueva pregunta') }}</a-button>
    </div>
    <a-spin :spinning="loading">
      <!-- In a task's panel (2026-11-30): the question on the left, its answer on the right. -->
      <template v-if="paired">
        <div v-if="shown.length" class="pp-head"><span>{{ tr('Question to the members', 'Pregunta a los miembros') }}</span><span>{{ tr('Answer', 'Respuesta') }}</span></div>
        <div v-for="q in shown" :key="q.id" class="pp-row" :class="q.status">
          <div class="pp-q">
            <div>{{ q.question }}</div>
            <div class="muted"><UserOutlined /> {{ q.person }}<span v-if="q.person_company"> · {{ q.person_company }}</span> · {{ kindLabel(q.kind) }}
              <a-tag v-if="q.urgent" color="volcano" class="pp-tag">{{ tr('Urgent', 'Urgente') }}</a-tag>
              <template v-if="!readonly">
                <a v-if="q.status === 'pending'" class="pp-act" @click="openEdit(q)">{{ $t('Edit') }}</a>
                <a v-else class="pp-act" @click="reopen(q)">{{ tr('Ask again', 'Volver a preguntar') }}</a>
                <a-popconfirm :title="tr('Delete this question?', '¿Eliminar esta pregunta?')" @confirm="remove(q)"><a class="pp-act danger">{{ $t('Delete') }}</a></a-popconfirm>
              </template>
            </div>
          </div>
          <div class="pp-a">
            <template v-if="q.status === 'answered'">
              <div><CheckCircleFilled class="ok" /> <b>{{ q.answer === 'Correcto' && q.current_value ? `${q.answer} (${q.current_value})` : q.answer }}</b></div>
              <div v-if="q.comment" class="pp-c">{{ q.comment }}</div>
              <div class="muted">{{ dateTime(q.answered_at) }}</div>
            </template>
            <span v-else class="pend-txt">{{ tr('Waiting for the answer', 'Esperando la respuesta') }}</span>
          </div>
        </div>
      </template>
      <!-- The tab (user, 2026-11-30): by area -- Operaciones, Administración, Dirección... --, the question on the left and
           its answer on the right, the ones still waiting shaded. -->
      <template v-else-if="!taskId">
        <!-- One tab per department (user, 2026-12-01: "convierte esas secciones en tab"): Operaciones, Administración,
             Jelaf / AuraSoft, KcolTech..., each with its pending count; one at a time, so it is easy to fill in. -->
        <a-tabs v-if="byArea.length" v-model:activeKey="areaTab" size="small" class="ar-tabs">
          <a-tab-pane v-for="g in byArea" :key="g.area">
            <template #tab>
              <span class="ar-tab" :class="'ar-' + g.cls"><span class="ar-dot" />{{ g.area }}
                <span class="ar-cnt" :class="{ pend: g.pending }">{{ g.pending || '✓' }}</span></span>
            </template>
          </a-tab-pane>
        </a-tabs>
        <div v-for="g in byArea.filter(x => x.area === currentArea)" :key="g.area" class="ar">
          <div class="ar-sum ar-sum-line">{{ g.pending }} {{ tr('pending', 'pendientes') }} · {{ g.rows.length - g.pending }} {{ tr('answered', 'respondidas') }} · {{ g.groups.length }} {{ g.groups.length === 1 ? tr('group', 'grupo') : tr('groups', 'grupos') }}</div>
          <template v-if="true">
          <div v-for="sg in g.groups" :key="sg.key" class="sg">
          <div class="sg-h" @click="openGroup[`${g.area}|${sg.key}`] = !isOpen(g.area, sg.key)">
            <component :is="isOpen(g.area, sg.key) ? DownOutlined : RightOutlined" class="caret" />
            <TeamOutlined v-if="sg.meeting" /><UserOutlined v-else />
            <b v-if="sg.meeting">{{ tr('Meeting', 'Reunión') + (sg.date ? ' ' + date(sg.date) : '') }}</b>
            <b v-else-if="!sg.task_id">{{ sg.title }}</b>
            <a v-if="sg.task_id" class="sg-task" :class="{ big: !sg.meeting }" @click.stop="$emit('open-task', sg.task_id)"><span class="task-id">#{{ sg.task_id }}</span>{{ sg.title }}</a>
            <span v-if="sg.task_id && stageOf(sg.task_id)" class="pq-stage"><FlagOutlined /> {{ stageOf(sg.task_id) }}</span>
            <span class="grow" />
            <span class="sg-sum" :class="{ pend: sg.pending }">{{ sg.pending ? tr(`${sg.pending} pending`, `${sg.pending} pendientes`) : tr('all answered', 'todo respondido') }} · {{ sg.rows.length }}</span>
          </div>
          <template v-if="isOpen(g.area, sg.key)">
          <template v-for="sec in (sg.meeting ? bySection(sg.rows) : [{ key: -1, rows: sg.rows }])" :key="sec.key">
          <!-- A file of the agenda: what differs and how it affects the company (2026-11-30). -->
          <div v-if="sec.section" class="sec-h">
            <div class="sec-top">
              <div class="sec-t">{{ sec.section.title }} <span class="sec-n">{{ sec.rows.filter(q => q.status === 'pending').length }} {{ tr('pending', 'pendientes') }} · {{ sec.rows.length }}</span></div>
              <!-- The section's files (Mayte's, Murano's, the differences), at the far right (2026-11-30). -->
              <div v-if="sec.section.files?.length" class="sec-files">
                <a-button v-for="f in sec.section.files" :key="f.id" size="small" :title="f.name" @click.stop="downloadFile(f)"><DownloadOutlined /> {{ f.label || f.name }}</a-button>
              </div>
            </div>
            <div v-if="sec.section.diff"><b>{{ tr('Difference', 'Diferencia') }}:</b> {{ sec.section.diff }}</div>
            <!-- The figures as a table (2026-11-30: "en tipo tabla, algo más digerible"), with why each one differs. -->
            <table v-if="sec.section.table && sec.section.table.rows?.length" class="sec-tbl">
              <thead><tr><th v-for="(c, ci) in sec.section.table.cols" :key="ci" :class="cellClass(sec.section.table, ci)">{{ c }}</th></tr></thead>
              <tbody><tr v-for="(r, ri) in sec.section.table.rows" :key="ri"><td v-for="(c, ci) in r" :key="ci" :class="cellClass(sec.section.table, ci, c, canDrill(sec.section, ri))"
                @click="cellClass(sec.section.table, ci, c, canDrill(sec.section, ri)).link && openDrill(sec.section, sec.section.table.drill[ri], `${r[0]}: ${c}`)">{{ c }}<SearchOutlined v-if="cellClass(sec.section.table, ci, c, canDrill(sec.section, ri)).link" class="drill-ic" /></td></tr></tbody>
            </table>
            <div v-if="sec.section.impact" class="sec-i"><b>{{ tr('How it affects the company', 'En qué afecta a la empresa') }}:</b> {{ sec.section.impact }}</div>
          </div>
          <div class="ar-cols"><span>{{ tr('Question', 'Pregunta') }}</span><span>{{ tr('Answer', 'Respuesta') }}</span></div>
          <div v-for="q in sec.rows" :key="q.id" class="ar-row" :class="q.status">
            <div class="ar-q">
              <div class="ar-text">{{ q.question }}</div>
              <div v-if="q.diff || q.impact" class="ar-det">
                <div v-if="q.diff"><b>{{ tr('Difference', 'Diferencia') }}:</b> {{ q.diff }}</div>
                <div v-if="q.impact" class="sec-i"><b>{{ tr('Affects', 'Afecta') }}:</b> {{ q.impact }}</div>
                <div v-if="q.fix" class="sec-fix"><b>{{ tr('What to do', 'Qué hacer') }}:</b> {{ q.fix }}</div>
              </div>
              <!-- See it in the Excel (2026-11-30): the cases, Mayte's sheet and Murano's side by side with the cell marked. -->
              <!-- Compact (2026-12-01): the Excel button and where the point comes from on one line. -->
              <div v-if="(q.drill && q.section?.src?.diff) || (q.peek && (q.peek.doc || q.peek.where))" class="ar-src">
                <a v-if="q.drill && q.section?.src?.diff" class="src-btn" @click="openDrill(q.section, q.drill, q.question, q.fix)"><SearchOutlined /> {{ tr('See it in the Excel', 'Ver en el Excel') }}</a>
                <!-- Where a point comes from (2026-12-01): the piece of the file with the cell marked. -->
                <a v-else-if="q.peek && q.peek.doc" class="src-btn" @click="openPeek(q)"><FileExcelOutlined /> {{ tr('Where it comes from', 'De dónde sale') }}</a>
                <span v-if="q.peek && q.peek.where" class="peek-w"><EnvironmentOutlined /> {{ q.peek.where }}</span>
              </div>
              <div class="ar-meta">
                <span v-if="!q.meeting"><UserOutlined /> {{ q.person }}</span>
                <a-tag v-if="q.urgent" color="volcano" class="t0">{{ tr('Urgent', 'Urgente') }}</a-tag>
              </div>
            </div>
            <div class="ar-a">
              <template v-if="q.status === 'answered'">
                <div class="ar-ans"><CheckCircleFilled class="ok" /> {{ q.answer === 'Correcto' && q.current_value ? `${q.answer} (${q.current_value})` : q.answer }}</div>
                <div v-if="q.comment" class="ar-c">{{ q.comment }}</div>
                <div v-if="q.answered_at" class="ar-meta">{{ dateTime(q.answered_at) }}</div>
              </template>
              <div v-else-if="q.status === 'closed' || q.status === 'cancelled'" class="closed-txt"><StopOutlined /> {{ tr('Closed', 'Cerrada') }}<template v-if="q.closed || q.comment"> — {{ q.closed || q.comment }}</template></div>
              <!-- Answer right here (2026-11-30): what the client said, typed by the team. -->
              <div v-else-if="!readonly" class="ar-in">
                <a-textarea v-model:value="draft[q.id]" :auto-size="{ minRows: 1, maxRows: 6 }" :placeholder="tr('Waiting for the answer — type it here', 'Esperando la respuesta — escríbala aquí')" />
                <a-button type="primary" size="small" :disabled="!(draft[q.id] || '').trim()" :loading="saving[q.id]" @click="saveAnswer(q)">{{ tr('Save', 'Guardar') }}</a-button>
              </div>
              <div v-else class="pend-txt">{{ tr('Waiting for the answer', 'Esperando la respuesta') }}</div>
              <div class="ar-acts">
                <a v-if="q.meeting && q.status === 'answered' && !readonly" @click="editMeetingAnswer(q)">{{ $t('Edit') }}</a>
                <template v-else-if="!q.meeting && !readonly">
                  <a v-if="q.status === 'pending'" @click="openEdit(q)">{{ tr('Edit question', 'Editar pregunta') }}</a>
                  <a v-else @click="reopen(q)">{{ tr('Ask again', 'Volver a preguntar') }}</a>
                  <a-popconfirm :title="tr('Delete this question?', '¿Eliminar esta pregunta?')" @confirm="remove(q)"><a class="danger">{{ $t('Delete') }}</a></a-popconfirm>
                </template>
              </div>
            </div>
          </div>
          </template>
          </template>
          </div>
          </template>
        </div>
      </template>
      <template v-else>
      <div v-for="q in shown" :key="q.id" class="pq-row" :class="q.status">
        <div class="pq-top">
          <a-tag :color="q.status === 'pending' ? 'red' : (q.status === 'answered' ? 'green' : 'default')">{{ q.status === 'pending' ? tr('Pending', 'Pendiente') : (q.status === 'answered' ? tr('Answered', 'Respondida') : tr('Closed', 'Cerrada')) }}</a-tag>
          <a-tag v-if="q.urgent" color="volcano">{{ tr('Urgent', 'Urgente') }}</a-tag>
          <a-tag v-if="q.meeting" color="purple"><TeamOutlined /> {{ tr('Meeting', 'Reunión') }}<template v-if="q.meeting_date"> {{ date(q.meeting_date) }}</template></a-tag>
          <span v-else class="pq-who"><UserOutlined /> {{ q.person }}<span v-if="q.person_company" class="muted"> · {{ q.person_company }}</span></span>
          <a v-if="!taskId && q.task_id" class="pq-task" @click="$emit('open-task', q.task_id)">· <span class="task-id">#{{ q.task_id }}</span>{{ q.task || taskTitle(q.task_id) }}</a>
          <span v-if="!taskId && stageOf(q.task_id)" class="pq-stage"><FlagOutlined /> {{ stageOf(q.task_id) }}</span>
          <span class="grow" />
          <a-button v-if="q.meeting" type="link" size="small" @click="$emit('open-task', q.task_id)">{{ tr('Answer in the meeting', 'Responder en la reunión') }}</a-button>
          <a-space v-else-if="!readonly" :size="0">
            <a-tooltip v-if="q.status === 'pending'" :title="$t('Edit')"><a-button type="text" size="small" @click="openEdit(q)"><EditOutlined /></a-button></a-tooltip>
            <a-tooltip v-else :title="tr('Ask again', 'Volver a preguntar')"><a-button type="text" size="small" @click="reopen(q)"><RedoOutlined /></a-button></a-tooltip>
            <a-popconfirm :title="tr('Delete this question?', '¿Eliminar esta pregunta?')" @confirm="remove(q)">
              <a-button type="text" size="small" danger><DeleteOutlined /></a-button>
            </a-popconfirm>
          </a-space>
        </div>
        <div class="pq-q">{{ q.question }} <span v-if="!q.meeting" class="muted kind">({{ kindLabel(q.kind) }})</span></div>
        <div v-if="q.status === 'answered'" class="pq-a">
          <CheckCircleFilled /> {{ q.answer === 'Correcto' && q.current_value ? `${q.answer} (${q.current_value})` : q.answer }}
          <span v-if="q.answered_at" class="muted"> · {{ dateTime(q.answered_at) }}</span>
          <div v-if="q.comment" class="muted">{{ q.comment }}</div>
        </div>
      </div>
      </template>
      <a-empty v-if="!loading && !shown.length" :description="allRows.length ? tr('Nothing here with this filter', 'Nada con este filtro') : tr('No questions yet', 'Todavía no hay preguntas')" />
    </a-spin>

    <ExcelPeek :open="peekState.open" :doc-id="peekState.docId" :file-name="peekState.name" :sheet="peekState.sheet" :cell="peekState.cell"
      :where="peekState.where" :title="peekState.title" @close="peekState.open = false" />
    <DiffDrill :open="drillState.open" :title="drillState.title" :src="drillState.src" :drill="drillState.drill" :fix="drillState.fix" @close="drillState.open = false" />
    <a-modal v-model:open="form.open" :title="form.id ? tr('Edit question', 'Editar pregunta') : tr('New question', 'Nueva pregunta')"
      :ok-text="tr('Save', 'Guardar')" :cancel-text="tr('Cancel', 'Cancelar')" :confirm-loading="form.saving" width="560px" @ok="save">
      <a-form layout="vertical" class="tight">
        <a-form-item :label="tr('Ask to', 'Preguntar a')" required>
          <a-select v-model:value="form.user_id" show-search option-filter-prop="label" :options="memberOptions" :placeholder="tr('A member of the project', 'Un miembro del proyecto')" />
        </a-form-item>
        <a-form-item :label="tr('Task (the answer is recorded there)', 'Tarea (ahí queda la respuesta)')">
          <a-select v-model:value="form.task_id" allow-clear show-search option-filter-prop="label" :options="taskOptions" />
        </a-form-item>
        <a-row :gutter="8">
          <a-col :span="14"><a-form-item :label="tr('Kind', 'Tipo')"><a-select v-model:value="form.kind" :options="kindOptions" /></a-form-item></a-col>
          <a-col :span="10"><a-form-item :label="tr('Urgent', 'Urgente')"><a-switch v-model:checked="form.urgent" /></a-form-item></a-col>
        </a-row>
        <a-form-item :label="tr('Question', 'Pregunta')" required>
          <a-textarea v-model:value="form.question" :auto-size="{ minRows: 2, maxRows: 6 }" />
        </a-form-item>
        <a-form-item v-if="form.kind === 'choice'" :label="tr('Options (type and press Enter)', 'Opciones (escriba y presione Enter)')" required>
          <a-select v-model:value="form.options" mode="tags" :open="false" :token-separators="[';']" />
        </a-form-item>
        <a-form-item v-if="form.kind === 'confirm'" :label="tr('The value we have (they confirm or correct it)', 'El dato que tenemos (lo confirma o lo corrige)')" required>
          <a-input v-model:value="form.current_value" />
        </a-form-item>
        <a-form-item :label="tr('Help (optional)', 'Ayuda (opcional)')">
          <a-input v-model:value="form.help" />
        </a-form-item>
        <!-- Where the information comes from (2026-12-01): the PREGUNTAS window groups by it and opens the Excel at the cell. -->
        <div class="src-box">
          <div class="src-box-t">{{ tr('Where it comes from (shown to the person)', 'De dónde sale (se le muestra a la persona)') }}</div>
          <a-form-item :label="tr('File or report (the questions are grouped by it)', 'Archivo o reporte (las preguntas se agrupan por esto)')">
            <a-auto-complete v-model:value="form.src_group" :options="groupOptions" :placeholder="tr('e.g. Your Excel PRODUCCION POR BUS', 'p. ej. Su Excel PRODUCCION POR BUS')" />
          </a-form-item>
          <a-form-item :label="tr('Where it comes from', 'Origen')">
            <a-textarea v-model:value="form.src_origin" :auto-size="{ minRows: 1, maxRows: 3 }" :placeholder="tr('e.g. The Excel you gave us on 23-11 (Administración)', 'p. ej. El Excel que usted nos entregó el 23-11 (Administración)')" />
          </a-form-item>
          <a-form-item :label="tr('Files of the project', 'Archivos del proyecto')">
            <a-select v-model:value="form.src_docs" mode="multiple" show-search :options="docOptions" />
          </a-form-item>
          <a-row :gutter="8">
            <a-col :span="9"><a-form-item :label="tr('Sheet', 'Hoja')"><a-input v-model:value="form.src_sheet" /></a-form-item></a-col>
            <a-col :span="5"><a-form-item :label="tr('Cell', 'Celda')"><a-input v-model:value="form.src_cell" placeholder="G6" /></a-form-item></a-col>
            <a-col :span="10"><a-form-item :label="tr('Where, in words', 'Dónde, en palabras')"><a-input v-model:value="form.src_where" /></a-form-item></a-col>
          </a-row>
        </div>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
/**
 * The project team's questions (ProjectQuestionController index / store / update / destroy): who was asked what, its
 * state and the answer; "Nueva pregunta" asks a member of the project (any company), tied to a task. The member answers
 * from the PREGUNTAS window (ProjectQuestionsModal) and the answer becomes an activity of the task.
 */
import { ref, reactive, computed, watch } from 'vue';
import { message } from 'ant-design-vue';
import { PlusOutlined, EditOutlined, DeleteOutlined, RedoOutlined, UserOutlined, CheckCircleFilled, TeamOutlined, FlagOutlined, DownOutlined, RightOutlined, DownloadOutlined, SearchOutlined, StopOutlined, FileExcelOutlined, EnvironmentOutlined } from '@ant-design/icons-vue';
import ExcelPeek from '../../components/ExcelPeek.vue';
import http from '../../lib/http';
import { cellClass, canDrill, downloadFile } from './agendaSections';
import DiffDrill from './DiffDrill.vue';

// The drill-down modal (2026-11-30): a difference seen in Mayte's Excel and Murano's.
const drillState = reactive({ open: false, title: '', src: null, drill: null, fix: '' });
function openDrill(section, drill, title, fix = '') {
  Object.assign(drillState, { open: true, title, src: section?.src || null, drill, fix: fix || drill?.fix || '' });
}
import { useTr } from '../../lib/useTr';
import { useFormat } from '../../composables/useFormat';
import { sortByLabel } from '../../lib/filterOptions';
import { areaOfRole, areaOfTask, areaSort, areaClass } from './projectAreas';

const props = defineProps({
  projectId: { type: Number, required: true },
  taskId: { type: Number, default: null },
  readonly: { type: Boolean, default: false },
  // Question | answer side by side (a task's panel).
  paired: { type: Boolean, default: false },
  // The tab: the project's tasks (meeting points, stage of each question) and stages.
  projectTasks: { type: Array, default: () => [] },
  stages: { type: Array, default: () => [] },
  // The project's members with their role and side (areas of the meetings).
  team: { type: Array, default: () => [] },
});
const emit = defineEmits(['open-task', 'loaded', 'changed']);
const tr = useTr();
const { dateTime, date } = useFormat();

const loading = ref(false);
const rows = ref([]);
// "Solo pendientes", remembered per browser like Objectives and Stages; a task's panel shows all of that task.
const PENDING_KEY = 'murano.questionsOnlyPending';
const onlyPending = ref((() => { try { return localStorage.getItem(PENDING_KEY) === '1'; } catch (e) { return false; } })());
function setOnlyPending(v) {
  onlyPending.value = v;
  try { localStorage.setItem(PENDING_KEY, v ? '1' : '0'); } catch (e) { /* private window */ }
}
const origin = ref('all');
const stageFilter = ref(undefined);
// The meetings' points (tasks marked as a meeting: point + answer), as questions of the tab (2026-11-30).
const taskById = computed(() => Object.fromEntries((props.projectTasks || []).map(t => [t.id, t])));
const stageName = computed(() => Object.fromEntries((props.stages || []).map(s => [s.id, s.title])));
const stageOf = id => { const t = taskById.value[id]; return t && t.milestone_id ? stageName.value[t.milestone_id] || '' : ''; };
const taskTitle = id => taskById.value[id]?.title || '';
const meetingRows = computed(() => (props.projectTasks || []).filter(t => t.is_meeting).flatMap(t => {
  // A point under a section header (the agenda by file, 2026-11-30) carries that section.
  let section = null;
  return (t.meeting_points || []).map((p, i) => {
    if (p.kind === 'section') { section = { title: p.title, diff: p.diff, impact: p.impact, table: p.table || null, files: p.files || [], src: p.src || null, index: i }; return null; }
    return { id: `m${t.id}-${i}`, index: i, meeting: true, meeting_date: t.meeting_at || t.start_date, task_id: t.id, task: t.title,
      // A point closed without an answer (2026-12-01: duplicated in another meeting) is not pending: it says why.
      question: p.q, answer: (p.a || '').trim(), status: (p.a || '').trim() ? 'answered' : (p.closed ? 'closed' : 'pending'), closed: p.closed || '',
      diff: p.diff, impact: p.impact, peek: p.peek || null,
      drill: p.drill || null, fix: p.fix || '', section };
  }).filter(r => r && (r.question || '').trim());
}));
const peekState = reactive({ open: false, docId: null, name: '', sheet: '', cell: '', where: '', title: '' });
function openPeek(q) {
  const p = q.peek || {};
  const f = (q.section?.files || []).find(x => x.id === p.doc);
  Object.assign(peekState, { open: true, docId: p.doc, name: p.name || f?.name || '', sheet: p.sheet || '', cell: p.cell || '', where: p.where || '', title: q.question });
}
// The rows of a group split by section, in the agenda's order (a group without sections = one block).
const bySection = rows => {
  const out = [];
  for (const q of [...rows].sort((a, b) => (a.index ?? 0) - (b.index ?? 0))) {
    const key = q.section ? q.section.index : -1;
    let s = out.find(x => x.key === key);
    if (!s) { s = { key, section: q.section, rows: [] }; out.push(s); }
    s.rows.push(q);
  }
  return out;
};
// Typing the answer in the answer column (2026-11-30).
const draft = reactive({});
const saving = reactive({});
async function saveAnswer(q) {
  const text = (draft[q.id] || '').trim();
  if (!text) return;
  saving[q.id] = true;
  try {
    if (q.meeting) {
      await http.post(`tasks/${q.task_id}/meeting-points/${q.index}`, { answer: text });
      emit('changed');
    } else {
      await http.post(`project-questions/${q.id}/answer`, { answer: text });
      await load();
    }
    draft[q.id] = '';
    message.success(tr('Answer saved', 'Respuesta guardada'), 1.5);
  } catch (e) { message.error(e?.data?.message || tr('Could not save', 'No se pudo guardar')); } finally { saving[q.id] = false; }
}
// A meeting point's answer back to the box to correct it.
async function editMeetingAnswer(q) {
  draft[q.id] = q.answer;
  try { await http.post(`tasks/${q.task_id}/meeting-points/${q.index}`, { answer: '' }); emit('changed'); } catch (e) { message.error(e?.data?.message || 'Error'); }
}
const allRows = computed(() => (props.taskId ? rows.value : [...rows.value, ...meetingRows.value]));
// By area (2026-11-30): a member's question by the asked person's project role, a meeting point by its meeting.
const memberRole = computed(() => Object.fromEntries(members.value.map(m => [m.user_id, m.role])));
const areaOfQ = q => {
  if (q.meeting) return areaOfTask(taskById.value[q.task_id] || { title: q.task }, props.team);
  const a = areaOfRole(memberRole.value[q.user_id]);
  if (a === 'KcolTech' && /jelaf|aurasoft/i.test(q.task || taskTitle(q.task_id))) return 'Jelaf / AuraSoft';
  return a || 'General';
};
const byArea = computed(() => {
  const m = {};
  for (const q of shown.value) (m[areaOfQ(q)] ??= []).push(q);
  return Object.keys(m).sort(areaSort).map(area => {
    const list = m[area];
    // Inside an area, one group per meeting (user, 2026-11-30: "la reunión del 23 es un grupo") and one for the questions
    // asked directly (PREGUNTAS); groups with something pending first, then the latest meeting first.
    const sub = {};
    for (const q of list) {
      // A meeting's points together; the questions asked directly together per task (user, 2026-11-30: "si hay preguntas
      // de la misma tarea agrúpalas, para no repetir ese texto").
      const k = q.meeting ? `m${q.task_id}` : (q.task_id ? `t${q.task_id}` : 'direct');
      sub[k] ??= { key: k, meeting: !!q.meeting, task_id: q.task_id || null,
        title: q.task_id ? (q.task || taskTitle(q.task_id)) : tr('Questions without a task', 'Preguntas sin tarea'),
        date: q.meeting ? q.meeting_date : null, rows: [] };
      sub[k].rows.push(q);
    }
    const groups = Object.values(sub).map(g => {
      g.rows.sort((a, b) => (a.status === 'pending' ? 0 : 1) - (b.status === 'pending' ? 0 : 1));
      g.pending = g.rows.filter(q => q.status === 'pending').length;
      return g;
    }).sort((a, b) => (b.pending ? 1 : 0) - (a.pending ? 1 : 0) || String(b.date || '').localeCompare(String(a.date || '')));
    return { area, cls: areaClass(area), rows: list, groups, pending: list.filter(q => q.status === 'pending').length };
  });
});
const openGroup = reactive({});
const isOpen = (area, key) => openGroup[`${area}|${key}`] !== false;
// Departments (areas) fold too; "Expandir / Contraer todo" sets every area and every group.
const openArea = reactive({});
const areaOpen = a => openArea[a] !== false;
const allExpanded = computed(() => byArea.value.every(g => g.groups.every(sg => isOpen(g.area, sg.key))));
function setAll(v) {
  for (const g of byArea.value) {
    openArea[g.area] = v;
    for (const sg of g.groups) openGroup[`${g.area}|${sg.key}`] = v;
  }
}
const allPending = computed(() => allRows.value.filter(q => q.status === 'pending').length);
const stageOptions = computed(() => [...(props.stages || []).map(s => ({ value: s.id, label: s.title })), { value: 'none', label: tr('No stage', 'Sin etapa') }]);
const shown = computed(() => {
  if (props.taskId) return rows.value;
  return allRows.value.filter(q => (!onlyPending.value || q.status === 'pending')
    && (origin.value === 'all' || (origin.value === 'meetings' ? q.meeting : !q.meeting))
    && (stageFilter.value == null || (stageFilter.value === 'none' ? !taskById.value[q.task_id]?.milestone_id : taskById.value[q.task_id]?.milestone_id === stageFilter.value)));
});
const members = ref([]);
const tasks = ref([]);
const docs = ref([]);
const pendingCount = computed(() => rows.value.filter(q => q.status === 'pending').length);
// The department tab (2026-12-01): remembered per project in this browser; else the first one with something pending.
const AREA_KEY = () => `pq_area_${props.projectId}`;
const areaTab = ref((() => { try { return localStorage.getItem(AREA_KEY()) || ''; } catch (e) { return ''; } })());
const currentArea = computed(() => {
  const list = byArea.value;
  if (list.some(g => g.area === areaTab.value)) return areaTab.value;
  return (list.find(g => g.pending) || list[0] || {}).area || '';
});
watch(currentArea, (a) => { if (a && areaTab.value !== a) areaTab.value = a; });
watch(areaTab, (a) => { try { if (a) localStorage.setItem(AREA_KEY(), a); } catch (e) { /* only remembers */ } });
const KINDS = [
  ['text', 'Text', 'Texto'], ['number', 'Number', 'Número'], ['yesno', 'Yes / No', 'Sí / No'],
  ['choice', 'Choice', 'Opciones'], ['confirm', 'Confirm a value we have', 'Confirmar un dato que tenemos'],
];
const kindOptions = computed(() => KINDS.map(([v, en, es]) => ({ value: v, label: tr(en, es) })));
const kindLabel = k => { const x = KINDS.find(r => r[0] === k); return x ? tr(x[1], x[2]) : k; };
const memberOptions = computed(() => sortByLabel(members.value.map(m => ({ value: m.user_id, label: m.company ? `${m.name} · ${m.company}` : m.name }))));
const taskOptions = computed(() => sortByLabel(tasks.value.map(t => ({ value: t.id, label: `#${t.id} ${t.title}` }))));

async function load() {
  loading.value = true;
  try {
    const r = await http.get(`projects/${props.projectId}/questions`, props.taskId ? { task_id: props.taskId } : {});
    rows.value = r.questions || [];
    members.value = r.members || [];
    tasks.value = r.tasks || [];
    docs.value = r.docs || [];
    emit('loaded', rows.value);
  } catch (e) {
    rows.value = [];
  } finally { loading.value = false; }
}
watch(() => [props.projectId, props.taskId], load, { immediate: true });

const srcBlank = { src_group: '', src_origin: '', src_docs: [], src_sheet: '', src_cell: '', src_where: '' };
const blank = () => ({ open: true, saving: false, id: null, user_id: undefined, task_id: props.taskId || undefined, kind: 'text', urgent: false,
  question: '', options: [], current_value: '', help: '', ...srcBlank, src_docs: [] });
const form = reactive({ ...blank(), open: false });
function openNew() { Object.assign(form, blank()); }
function openEdit(q) {
  const s = q.source || {};
  Object.assign(form, { open: true, saving: false, id: q.id, user_id: q.user_id, task_id: q.task_id || undefined, kind: q.kind, urgent: !!q.urgent,
    question: q.question, options: q.options || [], current_value: q.current_value || '', help: q.help || '',
    src_group: s.group || '', src_origin: s.origin || '', src_docs: [...(s.docs || [])], src_sheet: s.sheet || '', src_cell: s.cell || '', src_where: s.where || '' });
}
const docOptions = computed(() => docs.value.map(n => ({ value: n, label: n })));
// The groups already used in the project, to keep the same name.
const groupOptions = computed(() => [...new Set(rows.value.map(q => q.source?.group).filter(Boolean))].sort().map(v => ({ value: v })));
const sourceBody = () => {
  const s = { group: form.src_group?.trim() || null, origin: form.src_origin?.trim() || null, docs: form.src_docs?.length ? form.src_docs : null,
    sheet: form.src_sheet?.trim() || null, cell: form.src_cell?.trim().toUpperCase() || null, where: form.src_where?.trim() || null };
  return Object.values(s).some(v => v) ? s : null;
};
async function save() {
  if (!form.user_id || !form.question.trim()) { message.warning(tr('Choose who and write the question', 'Elija a quién y escriba la pregunta')); return; }
  form.saving = true;
  const body = { user_id: form.user_id, task_id: form.task_id || null, kind: form.kind, urgent: form.urgent, question: form.question.trim(),
    options: form.kind === 'choice' ? form.options : null, current_value: form.kind === 'confirm' ? form.current_value : null, help: form.help || null, source: sourceBody() };
  try {
    if (form.id) await http.put(`project-questions/${form.id}`, body);
    else await http.post(`projects/${props.projectId}/questions`, body);
    message.success(tr('Question saved: it shows in their PREGUNTAS window', 'Pregunta guardada: aparece en su ventana PREGUNTAS'));
    form.open = false;
    load();
  } catch (e) { message.error(e?.data?.message || tr('Could not save', 'No se pudo guardar')); } finally { form.saving = false; }
}
async function reopen(q) {
  try { await http.put(`project-questions/${q.id}`, { reopen: 1 }); load(); } catch (e) { message.error(e?.data?.message || 'Error'); }
}
async function remove(q) {
  try { await http.delete(`project-questions/${q.id}`); load(); } catch (e) { message.error(e?.data?.message || 'Error'); }
}
</script>

<style scoped>
.pq-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 8px; }
.muted { opacity: 0.65; font-size: 12px; }
.pq-row { border: 1px solid rgba(128, 128, 128, 0.22); border-radius: 6px; padding: 6px 10px; margin-bottom: 6px; }
.pq-row.pending { border-left: 3px solid #e5484d; }
.pq-row.answered { border-left: 3px solid #52c41a; }
.pq-top { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
a.pq-task { font-size: 12px; }
.pq-filters { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.only-pend { margin: 0 8px 0 0; font-size: 12px; cursor: pointer; user-select: none; }
/* By area: question | answer, the ones waiting shaded (2026-11-30). */
.ar { margin-bottom: 14px; }
.ar-tabs { margin-bottom: 4px; }
.ar-tabs :deep(.ant-tabs-nav) { margin-bottom: 6px; }
.ar-tab { display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px; border-radius: 14px; font-weight: 700; }
.ar-dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
.ar-cnt { font-size: 11px; min-width: 20px; padding: 0 6px; border-radius: 10px; text-align: center; background: #d9f7be; color: #237804; }
.ar-cnt.pend { background: #ff4d4f; color: #fff; }
.ar-sum-line { font-size: 12px; opacity: 0.75; margin: 0 0 6px 4px; }
.ar-h { display: flex; align-items: center; gap: 8px; padding: 5px 10px; border-radius: 6px; font-weight: 700; cursor: pointer; user-select: none; }
.ar-h .caret { font-size: 10px; }
.ar-h .ar-sum { font-weight: 400; font-size: 12px; opacity: 0.8; }
.ar-ops { background: rgba(37, 125, 224, 0.14); color: #1d5fae; }
.ar-adm { background: rgba(244, 114, 48, 0.14); color: #b4501c; }
.ar-dir { background: rgba(106, 76, 226, 0.14); color: #4f37b0; }
.ar-kt { background: rgba(0, 184, 148, 0.14); color: #00785f; }
.ar-oth { background: rgba(128, 128, 128, 0.14); }
.ar-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; padding: 4px 10px; font-size: 11px; font-weight: 600; opacity: 0.6; text-transform: uppercase; border-bottom: 1px solid rgba(128, 128, 128, 0.2); }
.ar-row { display: grid; grid-template-columns: 1.4fr 1fr; gap: 10px; padding: 3px 8px; border-bottom: 1px solid rgba(128, 128, 128, 0.14); font-size: 12.5px; line-height: 1.4; }
.ar-src { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: center; margin-top: 1px; font-size: 11.5px; }
.src-btn { font-weight: 600; white-space: nowrap; }
.ar-row :deep(textarea) { font-size: 12.5px; padding: 2px 6px; }
.ar-row.pending { background: rgba(229, 72, 77, 0.07); }
.ar-text { white-space: pre-wrap; }
.ar-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-top: 3px; font-size: 11.5px; opacity: 0.85; }
.ar-a { padding-left: 4px; }
.ar-ans { font-weight: 600; white-space: pre-wrap; }
.ar-c { font-size: 12px; margin-top: 2px; white-space: pre-wrap; }
.ar-acts { display: flex; gap: 10px; margin-top: 3px; font-size: 12px; }
.ar-acts .danger { color: #cf1322; }
.t0 { margin: 0; }
/* One group per meeting inside an area (2026-11-30). */
.sg { margin: 6px 0 0 8px; border-left: 2px solid rgba(128, 128, 128, 0.25); }
.sg-h { display: flex; align-items: center; gap: 6px; padding: 3px 8px; cursor: pointer; background: rgba(128, 128, 128, 0.06); font-size: 13px; }
.sg-h:hover { background: rgba(128, 128, 128, 0.12); }
.sg-h .caret { font-size: 10px; opacity: 0.6; }
.sg-task { font-size: 12px; }
.sg-task.big { font-size: 13px; font-weight: 600; }
/* The agenda by file (2026-11-30). */
.sec-h { margin: 6px 0 2px 12px; padding: 4px 10px; border-radius: 6px; background: rgba(79, 70, 229, 0.08); font-size: 12.5px; }
/* Visual guide (2026-11-30): the questions sit to the right of their task / meeting (and of its file's section). */
.sg .ar-cols, .sg .ar-row { margin-left: 16px; }
.sg .sec-h ~ .ar-cols, .sg .sec-h ~ .ar-row { margin-left: 22px; }
.ar-cols { padding-top: 2px; padding-bottom: 2px; }
.sec-t { font-weight: 700; color: #4338ca; }
.sec-n { font-weight: 400; font-size: 11.5px; opacity: 0.75; margin-left: 6px; }
.sec-i { color: #b45309; }
.sec-tbl { margin: 6px 0; border-collapse: collapse; font-size: 12px; font-variant-numeric: tabular-nums; background: #fff; min-width: 420px; }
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
.sec-fix { color: #065f46; }
.sec-tbl td.why { white-space: normal; min-width: 260px; max-width: 520px; color: #475569; }
.sec-top { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.sec-top .sec-t { flex: 1; min-width: 200px; }
.sec-files { display: flex; gap: 4px; flex-wrap: wrap; margin-left: auto; }
.ar-det { font-size: 11px; opacity: 0.85; margin-top: 1px; line-height: 1.35; }
.ar-in { display: flex; gap: 6px; align-items: flex-start; }
.ar-in :deep(textarea) { background: #fff; }
.sg-sum { font-size: 11.5px; opacity: 0.8; }
.sg-sum.pend { color: #cf1322; opacity: 1; font-weight: 600; }
.grow { flex: 1; }
@media (max-width: 640px) { .ar-row, .ar-cols { grid-template-columns: 1fr; } .ar-a { border-left: none; padding-left: 0; } }
.pq-sel { min-width: 190px; }
.pq-stage { font-size: 11.5px; padding: 0 6px; border-radius: 8px; background: rgba(99, 102, 241, 0.1); color: #4f46e5; }
.pp-head { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 11px; font-weight: 600; opacity: 0.65; padding: 0 8px 4px; }
.pp-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; border: 1px solid rgba(128, 128, 128, 0.22); border-radius: 6px; padding: 6px 8px; margin-bottom: 6px; font-size: 13px; }
.pp-row.pending { border-left: 3px solid #e5484d; }
.pp-row.answered { border-left: 3px solid #52c41a; }
.pp-a { border-left: 1px dashed rgba(128, 128, 128, 0.3); padding-left: 10px; }
.pp-c { font-size: 12px; margin-top: 2px; }
.pp-act { margin-left: 8px; font-size: 12px; }
.pp-act.danger { color: #cf1322; }
.pp-tag { margin-left: 4px; }
.ok { color: #52c41a; }
.pend-txt { color: #cf1322; font-size: 12px; font-style: italic; }
.peek-w { font-size: 11.5px; color: #0f766e; }
.closed-txt { color: #8c8c8c; font-size: 12px; font-style: italic; }
@media (max-width: 640px) { .pp-row, .pp-head { grid-template-columns: 1fr; } .pp-a { border-left: none; padding-left: 0; } }
.pq-who { font-size: 12.5px; font-weight: 600; }
.pq-task { max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.grow { flex: 1; }
.pq-q { margin-top: 3px; }
.kind { font-size: 11px; }
.pq-a { margin-top: 4px; color: #389e0d; font-weight: 600; }
.pq-a .muted { color: inherit; font-weight: 400; }
.tight :deep(.ant-form-item) { margin-bottom: 8px; }
.src-box { border-radius: 8px; padding: 8px 10px 2px; background: rgba(22, 119, 255, 0.06); border-left: 3px solid #1677ff; }
.src-box-t { font-weight: 700; font-size: 12.5px; color: #0b3d91; margin-bottom: 6px; }
</style>
