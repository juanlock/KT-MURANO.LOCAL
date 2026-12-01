<template>
  <!-- "Reuniones" (user, 2026-11-30: "un tab para administrar las reuniones: las que se han realizado y las que faltan"):
       every task marked as a meeting, the ones still to hold first, then the ones held; a click opens it. -->
  <div class="pm">
    <div class="pm-bar">
      <!-- The same "Solo pendientes" switch as the other tabs (2026-11-30). -->
      <a-switch size="small" :checked="onlyPending" @change="setOnlyPending" />
      <span class="only-pend" @click="setOnlyPending(!onlyPending)">{{ tr('Only pending', 'Solo pendientes') }}</span>
      <span class="muted">{{ todo.length }} {{ tr('to hold', 'por realizar') }} · {{ done.length }} {{ tr('held', 'realizadas') }} — {{ tr('a meeting is held when its task is completed', 'una reunión queda realizada cuando su tarea se completa') }}</span>
      <span class="grow" />
      <a-button v-if="!readonly" type="primary" size="small" @click="$emit('new-meeting')"><PlusOutlined /> {{ tr('New meeting', 'Nueva reunión') }}</a-button>
    </div>
    <!-- One tab per department, like Preguntas (user, 2026-12-01: "convertirlo también a ese formato, siempre compacto"):
         each with the meetings still to hold; one compact line per meeting. -->
    <a-tabs v-if="areas.length" v-model:activeKey="areaTab" size="small" class="ar-tabs">
      <a-tab-pane v-for="a in areas" :key="a.area">
        <template #tab>
          <span class="ar-tab" :class="'ar-' + a.cls"><span class="ar-dot" />{{ a.area }}
            <span class="ar-cnt" :class="{ pend: a.todo }">{{ a.todo || '✓' }}</span></span>
        </template>
      </a-tab-pane>
    </a-tabs>
    <div v-if="curArea" class="pm-sum">{{ curArea.todo }} {{ tr('to hold', 'por realizar') }} · {{ curArea.held }} {{ tr('held', 'realizadas') }} · {{ curArea.answered }}/{{ curArea.points }} {{ tr('points answered', 'puntos respondidos') }}</div>
    <a-empty v-if="!list.length" :description="tr('No meetings here.', 'No hay reuniones aquí.')" />
    <div v-else class="pm-head"><span>{{ tr('Date', 'Fecha') }}</span><span>{{ tr('Meeting', 'Reunión') }}</span><span>{{ tr('Status', 'Estado') }}</span><span>{{ tr('Stage', 'Etapa') }}</span><span>{{ tr('Who', 'Quiénes') }}</span><span class="r">{{ tr('Points', 'Puntos') }}</span></div>
    <div v-for="m in list" :key="m.id" class="pm-row" :class="{ held: m.held, late: m.late }" @click="$emit('open-task', m.id)">
      <span class="pm-date">{{ m.when ? date(m.when) : tr('No date', 'Sin fecha') }}<span v-if="m.time" class="t"> {{ m.time }}</span></span>
      <span class="pm-title" :title="m.title"><span class="task-id">#{{ m.id }}</span>{{ m.title }}
        <a v-if="m.link && /^https?:/i.test(m.link)" :href="m.link" target="_blank" rel="noopener" class="pm-link" @click.stop><ExportOutlined /></a></span>
      <span><span class="st" :class="m.held ? 'st-ok' : m.late ? 'st-late' : 'st-todo'">{{ m.held ? tr('Held', 'Realizada') : m.late ? tr('Overdue', 'Atrasada') : tr('To hold', 'Por realizar') }}</span></span>
      <span class="pm-stage-c" :title="m.stage">{{ m.stage || '—' }}</span>
      <span class="muted pm-people" :title="m.people">{{ m.people || '—' }}</span>
      <span class="r pm-pts" :class="{ done: m.points && m.answered === m.points }">{{ m.points ? `${m.answered}/${m.points}` : '—' }}</span>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import dayjs from 'dayjs';
import { PlusOutlined, ExportOutlined } from '@ant-design/icons-vue';
import { useTr } from '../../lib/useTr';
import { useFormat } from '../../composables/useFormat';
import { areaOfTask, areaSort, areaClass } from './projectAreas';

const props = defineProps({
  tasks: { type: Array, default: () => [] },
  stages: { type: Array, default: () => [] },
  // The project's members (name, role, side): the area of each meeting.
  team: { type: Array, default: () => [] },
  readonly: { type: Boolean, default: false },
});
defineEmits(['open-task', 'new-meeting']);
const tr = useTr();
const { date } = useFormat();
const PENDING_KEY = 'murano.meetingsOnlyPending';
const onlyPending = ref((() => { try { return localStorage.getItem(PENDING_KEY) === '1'; } catch (e) { return false; } })());
function setOnlyPending(v) {
  onlyPending.value = v;
  try { localStorage.setItem(PENDING_KEY, v ? '1' : '0'); } catch (e) { /* private window */ }
}
const today = dayjs().format('YYYY-MM-DD');
const stageName = computed(() => Object.fromEntries(props.stages.map(s => [s.id, s.title])));
const meetings = computed(() => props.tasks.filter(t => t.is_meeting && t.status !== 'cancelled').map(t => {
  const when = t.meeting_at || t.start_date || t.end_date || null;
  const pts = (t.meeting_points || []).filter(p => (p.q || '').trim());
  const held = t.status === 'completed';
  const area = areaOfTask(t, props.team);
  return { id: t.id, title: t.title, area, areaCls: areaClass(area), when: when ? String(when).slice(0, 10) : null, time: t.meeting_at ? dayjs(t.meeting_at).format('hh:mm A') : null,
    medium: t.meeting_medium, link: t.meeting_link, stage: t.milestone_id ? stageName.value[t.milestone_id] : '', people: t.assignees || '',
    points: pts.length, answered: pts.filter(p => (p.a || '').trim() || p.closed).length, held, late: !held && when && String(when).slice(0, 10) < today };
}));
const areas = computed(() => {
  const m = {};
  for (const x of meetings.value) {
    const a = (m[x.area] ??= { area: x.area, cls: x.areaCls, total: 0, held: 0, todo: 0, points: 0, answered: 0 });
    a.total++; a[x.held ? 'held' : 'todo']++; a.points += x.points; a.answered += x.answered;
  }
  return Object.values(m).sort((a, b) => areaSort(a.area, b.area));
});
// The department tab: remembered in this browser; else the first one with meetings to hold.
const AREA_KEY = 'murano.meetingsArea';
const areaTab = ref((() => { try { return localStorage.getItem(AREA_KEY) || ''; } catch (e) { return ''; } })());
const curArea = computed(() => areas.value.find(a => a.area === areaTab.value) || areas.value.find(a => a.todo) || areas.value[0] || null);
watch(curArea, (a) => { if (a && areaTab.value !== a.area) areaTab.value = a.area; }, { immediate: true });
watch(areaTab, (a) => { try { if (a) localStorage.setItem(AREA_KEY, a); } catch (e) { /* only remembers */ } });
const inArea = computed(() => (curArea.value ? meetings.value.filter(m => m.area === curArea.value.area) : meetings.value));
const todo = computed(() => inArea.value.filter(m => !m.held).sort((a, b) => String(a.when || '9999').localeCompare(String(b.when || '9999'))));
const done = computed(() => inArea.value.filter(m => m.held).sort((a, b) => String(b.when || '').localeCompare(String(a.when || ''))));
const list = computed(() => (onlyPending.value ? todo.value : [...todo.value, ...done.value]));
</script>

<style scoped>
.pm-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
.grow { flex: 1; }
.muted { opacity: 0.65; font-size: 12px; }
/* One compact line per meeting (2026-12-01), same look as Preguntas. */
.pm-head, .pm-row { display: grid; grid-template-columns: 130px minmax(0, 1fr) 96px 150px 190px 56px; gap: 10px; align-items: center; padding: 3px 8px; font-size: 12.5px; }
.pm-head { font-size: 11px; font-weight: 600; opacity: 0.6; text-transform: uppercase; border-bottom: 1px solid rgba(128, 128, 128, 0.2); }
.pm-row { border-bottom: 1px solid rgba(128, 128, 128, 0.14); border-left: 3px solid #4f46e5; cursor: pointer; }
.pm-row:hover { background: rgba(79, 70, 229, 0.06); }
.pm-row.held { border-left-color: #52c41a; }
.pm-row.late { border-left-color: #e5484d; background: rgba(229, 72, 77, 0.05); }
.pm-date { font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
.pm-date .t { font-weight: 400; opacity: 0.7; font-size: 11.5px; margin-left: 5px; }
.pm-title { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pm-link { margin-left: 4px; }
.pm-stage-c, .pm-people { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 12px; }
.pm-stage-c { color: #4f46e5; }
.r { text-align: right; }
.pm-pts { font-weight: 700; font-variant-numeric: tabular-nums; color: #4f46e5; }
.pm-pts.done { color: #389e0d; }
.st { display: inline-block; padding: 0 7px; border-radius: 9px; font-size: 11.5px; font-weight: 600; }
.st-ok { background: #f6ffed; color: #389e0d; }
.st-late { background: #fff1f0; color: #cf1322; }
.st-todo { background: #e6f4ff; color: #1677ff; }
.pm-sum { font-size: 12px; opacity: 0.75; margin: 0 0 6px 4px; }
.only-pend { margin: 0 4px 0 -4px; font-size: 12px; cursor: pointer; user-select: none; }
.ar-tabs :deep(.ant-tabs-nav) { margin-bottom: 6px; }
.ar-tab { display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px; border-radius: 14px; font-weight: 700; }
.ar-dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
.ar-cnt { font-size: 11px; min-width: 20px; padding: 0 6px; border-radius: 10px; text-align: center; background: #d9f7be; color: #237804; }
.ar-cnt.pend { background: #ff4d4f; color: #fff; }
.ar-ops { background: rgba(37, 125, 224, 0.14); color: #1d5fae; }
.ar-adm { background: rgba(244, 114, 48, 0.14); color: #b4501c; }
.ar-dir { background: rgba(106, 76, 226, 0.14); color: #4f37b0; }
.ar-kt { background: rgba(0, 184, 148, 0.14); color: #00785f; }
.ar-oth { background: rgba(128, 128, 128, 0.14); color: #555; }
@media (max-width: 900px) { .pm-head, .pm-row { grid-template-columns: 90px minmax(0, 1fr) 50px; } .pm-head > :nth-child(3), .pm-head > :nth-child(4), .pm-head > :nth-child(5),
  .pm-row > :nth-child(3), .pm-row > :nth-child(4), .pm-row > :nth-child(5) { display: none; } }
</style>
