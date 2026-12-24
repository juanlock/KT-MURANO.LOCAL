<template>
  <!-- IT Dashboard -> the Alerts KPI's chart (HTD-IT v339, 2026-12-23): the hosts of the group with the most HARD problem alerts in
       the period (critical / warning stacked, current status beside each); a bar opens that host's critical events. -->
  <a-modal :open="open" :title="group === 'services' ? L('Services with the most alerts', 'Servicios con más alertas') : L('Devices with the most alerts', 'Equipos con más alertas')"
    :footer="null" width="820px" centered @cancel="emit('update:open', false)">
    <div class="ida-bar">
      <a-radio-group v-model:value="period" size="small" button-style="solid" @change="load">
        <a-radio-button v-for="(p, k) in PERIODS" :key="k" :value="k">{{ L(...p) }}</a-radio-button>
      </a-radio-group>
      <span class="ida-keys"><span><i style="background: var(--crit)"></i>{{ L('critical', 'crítico') }}</span><span><i style="background: var(--warn)"></i>{{ L('warning', 'advertencia') }}</span></span>
      <span v-if="data" class="ida-total">{{ data.total }} {{ L('alerts', 'alertas') }}</span>
    </div>
    <a-spin :spinning="loading">
      <div v-if="data && !data.items.length" class="ida-empty">{{ L('No alerts in this period.', 'Sin alertas en este periodo.') }}</div>
      <div v-else-if="data" class="ida-rows">
        <div v-for="it in data.items" :key="it.key" class="ida-row" role="button" tabindex="0" :title="L('See the critical events of', 'Ver los eventos críticos de') + ' ' + it.host" @click="openEvents(it)">
          <span class="ida-host"><b>{{ it.host }}</b><small>{{ it.ip }} · {{ it.branch }}</small></span>
          <span class="ida-track">
            <span class="ida-fill" :style="{ width: (it.count / data.max * 100) + '%' }">
              <span v-if="it.critical" :style="{ flex: it.critical, background: 'var(--crit)' }"></span>
              <span v-if="it.warning" :style="{ flex: it.warning, background: 'var(--warn)' }"></span>
            </span>
            <b class="ida-n">{{ it.count }}</b>
          </span>
          <span class="ida-status" :class="'is-' + it.status" :title="L(...it.statusNote)">
            <i class="fa-solid" :class="it.status === 'pending' ? 'fa-circle-exclamation' : 'fa-circle-check'"></i> {{ it.status === 'pending' ? L('pending', 'pendiente') : L('fixed', 'resuelto') }}
          </span>
        </div>
      </div>
    </a-spin>

    <a-modal v-model:open="evOpen" :title="ev ? `${ev.host.name} — ${ev.host.ip}` : ''" :footer="null" width="780px" centered>
      <a-spin :spinning="evLoading">
        <template v-if="ev">
          <div class="ida-evhead">{{ ev.host.branch }} · {{ L(...PERIODS[ev.period]) }} · {{ ev.events.length }} {{ L('events', 'eventos') }}
            <a role="button" tabindex="0" @click="openFrame(ev.host.url, { title: ev.host.name })">{{ L('Open', 'Abrir') }}</a></div>
          <div class="ida-evlist">
            <table>
              <thead><tr><th>{{ L('Day', 'Día') }}</th><th>{{ L('Check', 'Chequeo') }}</th><th>{{ L('State', 'Estado') }}</th><th>{{ L('Description', 'Descripción') }}</th></tr></thead>
              <tbody>
                <tr v-for="(e, i) in ev.events" :key="i" :class="e.state === 'WARNING' ? 'is-warn' : 'is-crit'">
                  <td class="ida-day">{{ dateTime(e.at) }}</td><td>{{ e.check }}</td><td><span class="ida-pill">{{ e.state }}</span></td><td class="ida-out" :title="e.output">{{ e.output }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </a-spin>
    </a-modal>
  </a-modal>
</template>

<script setup>
import { ref, watch } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';
import { useFormat } from '../../../composables/useFormat';
import { openFrame } from './frameModal';

const props = defineProps({ open: Boolean, group: { type: String, default: 'devices' } });
const emit = defineEmits(['update:open']);
const L = useTr();
const { dateTime } = useFormat();
const PERIODS = { day: ['Today', 'Hoy'], week: ['This week', 'Esta semana'], month: ['This month', 'Este mes'], year: ['This year', 'Este año'], all: ['All', 'Todo'] };
const period = ref('month');
const data = ref(null);
const loading = ref(false);
const ev = ref(null);
const evOpen = ref(false);
const evLoading = ref(false);

async function load() {
  loading.value = true;
  try { data.value = await http.get('itadmin/dashboard/alerts', { group: props.group, period: period.value }); }
  catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
}
async function openEvents(it) {
  evOpen.value = true; evLoading.value = true; ev.value = null;
  try { ev.value = await http.get('itadmin/dashboard/alert-events', { key: it.key, period: period.value }); }
  catch (e) { message.error(e?.data?.message || e.message); evOpen.value = false; } finally { evLoading.value = false; }
}
watch(() => [props.open, props.group], ([o]) => { if (o) load(); }, { immediate: true });
</script>

<style scoped>
.ida-bar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; --crit: #d03b3b; --warn: #fab219; }
.ida-keys { display: flex; gap: 10px; font-size: 12px; color: #6b7280; }
.ida-keys i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 4px; vertical-align: -1px; }
.ida-total { margin-left: auto; font-weight: 700; font-size: 12.5px; }
.ida-empty { padding: 20px; text-align: center; color: #6b7280; font-style: italic; }
.ida-rows { display: flex; flex-direction: column; gap: 4px; max-height: 60vh; overflow-y: auto; --crit: #d03b3b; --warn: #fab219; }
.ida-row { display: grid; grid-template-columns: 200px minmax(0, 1fr) 96px; gap: 10px; align-items: center; padding: 3px 6px; border-radius: 6px; cursor: pointer; }
.ida-row:hover { background: #f3f6fb; }
.ida-host { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
.ida-host b { font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ida-host small { font-size: 10.5px; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ida-track { display: flex; align-items: center; gap: 6px; min-width: 0; border-left: 1px solid #e1e0d9; padding-left: 2px; }
.ida-fill { display: flex; gap: 2px; height: 16px; min-width: 4px; border-radius: 0 4px 4px 0; overflow: hidden; }
.ida-fill span { display: block; min-width: 3px; }
.ida-n { font-size: 12px; font-variant-numeric: tabular-nums; }
.ida-status { font-size: 11.5px; font-weight: 700; white-space: nowrap; }
.ida-status.is-pending { color: #d03b3b; }
.ida-status.is-fixed { color: #107c10; }
.ida-evhead { display: flex; gap: 10px; align-items: center; margin-bottom: 8px; font-size: 12.5px; color: #6b7280; }
.ida-evhead a { margin-left: auto; font-weight: 700; color: #0078d4; cursor: pointer; }
.ida-evlist { max-height: 60vh; overflow-y: auto; }
.ida-evlist table { width: 100%; border-collapse: collapse; font-size: 12px; }
.ida-evlist th { text-align: left; font-size: 11px; color: #6b7280; padding: 3px 6px; border-bottom: 1px solid #e1e0d9; position: sticky; top: 0; background: #fff; }
.ida-evlist td { padding: 3px 6px; border-bottom: 1px solid #f0efea; white-space: nowrap; }
.ida-day { font-variant-numeric: tabular-nums; }
.ida-out { max-width: 360px; overflow: hidden; text-overflow: ellipsis; color: #555; }
.ida-pill { display: inline-block; padding: 0 6px; border-radius: 4px; font-size: 10.5px; font-weight: 800; }
tr.is-crit .ida-pill { background: #d03b3b; color: #fff; }
tr.is-warn .ida-pill { background: #fab219; color: #3a2a00; }
</style>
