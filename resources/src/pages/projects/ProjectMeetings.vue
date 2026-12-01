<template>
  <!-- "Reuniones" (user, 2026-11-30: "un tab para administrar las reuniones: las que se han realizado y las que faltan"):
       every task marked as a meeting, the ones still to hold first, then the ones held; a click opens it. -->
  <div class="pm">
    <div class="pm-bar">
      <a-segmented v-model:value="view" size="small" :options="[
        { value: 'todo', label: tr(`To hold (${todo.length})`, `Por realizar (${todo.length})`) },
        { value: 'done', label: tr(`Held (${done.length})`, `Realizadas (${done.length})`) },
        { value: 'all', label: tr(`All (${meetings.length})`, `Todas (${meetings.length})`) }]" />
      <span class="muted">{{ tr('A meeting is held when its task is completed.', 'Una reunión queda como realizada cuando su tarea se completa.') }}</span>
      <span class="grow" />
      <a-button v-if="!readonly" type="primary" size="small" @click="$emit('new-meeting')"><PlusOutlined /> {{ tr('New meeting', 'Nueva reunión') }}</a-button>
    </div>
    <a-empty v-if="!list.length" :description="tr('No meetings here.', 'No hay reuniones aquí.')" />
    <div v-for="m in list" :key="m.id" class="pm-row" :class="{ held: m.held, late: m.late }" @click="$emit('open-task', m.id)">
      <div class="pm-date">
        <div class="d">{{ m.when ? date(m.when) : tr('No date', 'Sin fecha') }}</div>
        <div v-if="m.time" class="t">{{ m.time }}</div>
      </div>
      <div class="pm-main">
        <div class="pm-title"><span class="task-id">#{{ m.id }}</span>{{ m.title }}</div>
        <div class="pm-meta">
          <a-tag :color="m.held ? 'green' : m.late ? 'red' : 'blue'">{{ m.held ? tr('Held', 'Realizada') : m.late ? tr('Overdue', 'Atrasada') : tr('To hold', 'Por realizar') }}</a-tag>
          <span v-if="m.stage" class="pm-stage"><FlagOutlined /> {{ m.stage }}</span>
          <span v-if="m.medium" class="muted"><VideoCameraOutlined /> {{ m.medium }}</span>
          <a v-if="m.link && /^https?:/i.test(m.link)" :href="m.link" target="_blank" rel="noopener" @click.stop><ExportOutlined /> {{ tr('Link', 'Link') }}</a>
          <span v-if="m.people" class="muted"><TeamOutlined /> {{ m.people }}</span>
        </div>
      </div>
      <div class="pm-points">
        <template v-if="m.points">
          <a-progress type="circle" :size="38" :percent="Math.round((m.answered / m.points) * 100)" :format="() => `${m.answered}/${m.points}`" :stroke-color="m.answered === m.points ? '#52c41a' : '#4f46e5'" />
          <div class="muted">{{ tr('answered', 'respondidos') }}</div>
        </template>
        <span v-else class="muted">{{ tr('No points', 'Sin puntos') }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import dayjs from 'dayjs';
import { PlusOutlined, FlagOutlined, VideoCameraOutlined, ExportOutlined, TeamOutlined } from '@ant-design/icons-vue';
import { useTr } from '../../lib/useTr';
import { useFormat } from '../../composables/useFormat';

const props = defineProps({
  tasks: { type: Array, default: () => [] },
  stages: { type: Array, default: () => [] },
  readonly: { type: Boolean, default: false },
});
defineEmits(['open-task', 'new-meeting']);
const tr = useTr();
const { date } = useFormat();
const view = ref('todo');
const today = dayjs().format('YYYY-MM-DD');
const stageName = computed(() => Object.fromEntries(props.stages.map(s => [s.id, s.title])));
const meetings = computed(() => props.tasks.filter(t => t.is_meeting && t.status !== 'cancelled').map(t => {
  const when = t.meeting_at || t.start_date || t.end_date || null;
  const pts = (t.meeting_points || []).filter(p => (p.q || '').trim());
  const held = t.status === 'completed';
  return { id: t.id, title: t.title, when: when ? String(when).slice(0, 10) : null, time: t.meeting_at ? dayjs(t.meeting_at).format('hh:mm A') : null,
    medium: t.meeting_medium, link: t.meeting_link, stage: t.milestone_id ? stageName.value[t.milestone_id] : '', people: t.assignees || '',
    points: pts.length, answered: pts.filter(p => (p.a || '').trim()).length, held, late: !held && when && String(when).slice(0, 10) < today };
}));
const todo = computed(() => meetings.value.filter(m => !m.held).sort((a, b) => String(a.when || '9999').localeCompare(String(b.when || '9999'))));
const done = computed(() => meetings.value.filter(m => m.held).sort((a, b) => String(b.when || '').localeCompare(String(a.when || ''))));
const list = computed(() => (view.value === 'todo' ? todo.value : view.value === 'done' ? done.value : [...todo.value, ...done.value]));
</script>

<style scoped>
.pm-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
.grow { flex: 1; }
.muted { opacity: 0.65; font-size: 12px; }
.pm-row { display: grid; grid-template-columns: 92px 1fr 70px; gap: 12px; align-items: center; padding: 8px 10px; margin-bottom: 6px;
  border: 1px solid rgba(128, 128, 128, 0.22); border-left: 4px solid #4f46e5; border-radius: 8px; cursor: pointer; }
.pm-row:hover { background: rgba(79, 70, 229, 0.05); }
.pm-row.held { border-left-color: #52c41a; opacity: 0.85; }
.pm-row.late { border-left-color: #e5484d; }
.pm-date { text-align: center; }
.pm-date .d { font-weight: 700; font-variant-numeric: tabular-nums; }
.pm-date .t { font-size: 12px; opacity: 0.7; }
.pm-title { font-weight: 600; }
.pm-meta { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 3px; font-size: 12px; }
.pm-stage { padding: 0 6px; border-radius: 8px; background: rgba(99, 102, 241, 0.1); color: #4f46e5; }
.pm-points { text-align: center; }
@media (max-width: 640px) { .pm-row { grid-template-columns: 70px 1fr; } .pm-points { display: none; } }
</style>
