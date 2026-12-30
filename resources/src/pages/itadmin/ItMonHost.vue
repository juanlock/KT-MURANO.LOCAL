<template>
  <!-- IT Admin -> one monitored host (HTD-IT v349 / v356, 2026-12-29), opened in the frame modal from Monitoring -> Hosts and the
       dashboard: Checks now (why it has its state) · Alert history (confirmed alerts) · Check log (every single check). -->
  <div class="page mh">
    <div class="mh-head">
      <h2>{{ d?.host?.name }}</h2>
      <span class="mh-mono">{{ d?.host?.address }}</span><span v-if="d?.host?.location" class="mh-muted">· {{ d.host.location }}</span>
      <a v-if="d?.host?.asset_id" @click="openFrame(`/itadmin/assets?open=${d.host.asset_id}`, { title: d.host.name, form: true })">{{ L('Open the device', 'Abrir el equipo') }}</a>
      <a class="mh-right" @click="load">{{ L('Refresh', 'Actualizar') }}</a>
    </div>
    <a-tabs v-model:activeKey="tab" size="small" @change="load">
      <a-tab-pane key="checks" :tab="L('Checks now', 'Chequeos ahora')" />
      <a-tab-pane key="alerts" :tab="L('Alert history', 'Historial de alertas')" />
      <a-tab-pane key="log" :tab="L('Check log', 'Registro de chequeos')" />
    </a-tabs>
    <p v-if="d?.mode === 'nagios'" class="mh-muted">{{ L('Murano\'s own checks are paused: this company reads its Nagios servers.', 'Los chequeos propios de Murano están en pausa: esta compañía lee sus servidores Nagios.') }}</p>

    <a-table v-if="tab === 'checks'" class="it-tbl" size="small" :data-source="d?.checks || []" :columns="checkCols" :pagination="false" row-key="id" :loading="loading">
      <template #bodyCell="{ column, record: r }">
        <template v-if="column.key === 'state'"><span :class="['mh-st', r.enabled ? 's' + (r.state ?? 'p') : 'sp']">{{ r.enabled ? stName(r.state) : L('OFF', 'APAGADO') }}</span></template>
        <template v-else-if="column.key === 'name'">{{ r.name }} <span class="mh-muted">{{ r.type.toUpperCase() }}</span></template>
        <template v-else-if="column.key === 'att'">{{ r.state ? `${r.attempt}/${r.max_attempts}${r.state_type === 'soft' ? ' (soft)' : ''}` : '' }}</template>
        <template v-else-if="column.key === 'last'">{{ r.last_check_at ? dateTime(r.last_check_at) : '—' }}</template>
        <template v-else-if="column.key === 'since'">{{ r.last_change_at ? dateTime(r.last_change_at) : '—' }}</template>
        <template v-else-if="column.key === 'out'"><span :title="r.last_output">{{ r.last_output }}</span></template>
      </template>
    </a-table>
    <template v-else>
      <div class="mh-bar">
        <a-radio-group v-model:value="period" size="small" button-style="solid" @change="load">
          <a-radio-button value="24h">24 h</a-radio-button><a-radio-button value="7d">7 {{ L('days', 'días') }}</a-radio-button>
          <a-radio-button value="30d">30 {{ L('days', 'días') }}</a-radio-button><a-radio-button value="all">{{ L('All', 'Todo') }}</a-radio-button>
        </a-radio-group>
        <span class="mh-muted">{{ (d?.total || 0) > (d?.rows || []).length ? L(`latest ${d.rows.length} of ${d.total}`, `los últimos ${d.rows.length} de ${d.total}`) : L(`${d?.total || 0} records`, `${d?.total || 0} registros`) }}</span>
      </div>
      <p class="mh-muted">{{ tab === 'alerts'
        ? L('Only confirmed problems: a failure is re-checked first (SOFT) and becomes an alert (HARD) when it fails as many times in a row as the check says. The single failures are in the Check log.',
          'Solo problemas confirmados: una falla se vuelve a chequear primero (SOFT) y es alerta (HARD) cuando falla tantas veces seguidas como dice el chequeo. Las fallas sueltas están en el Registro de chequeos.')
        : L(`Every check as it ran, kept ${d?.keep_days || 45} days. The status text is saved since 2026-12-29.`, `Cada chequeo como corrió; se guarda ${d?.keep_days || 45} días. El texto del estado se guarda desde el 29-12-2026.`) }}</p>
      <a-table class="it-tbl" size="small" :data-source="d?.rows || []" :columns="tab === 'alerts' ? alertCols : logCols" :pagination="{ pageSize: 50, size: 'small' }" row-key="id" :loading="loading">
        <template #bodyCell="{ column, record: r }">
          <template v-if="column.key === 'when'">{{ dateTime(r.created_at || r.checked_at) }}</template>
          <template v-else-if="column.key === 'kind'">{{ kindName(r.kind) }}</template>
          <template v-else-if="column.key === 'state'"><span :class="['mh-st', 's' + (r.state ?? 'p')]">{{ stName(r.state) }}</span></template>
          <template v-else-if="column.key === 'rta'">{{ r.rta === null || r.rta === undefined ? '—' : `${r.rta} ms` }}</template>
          <template v-else-if="column.key === 'out'"><span :title="r.output">{{ r.output || '—' }}</span></template>
        </template>
      </a-table>
    </template>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message } from 'ant-design-vue';
import { openFrame } from './components/frameModal';
import { useBarTitle } from '../../composables/useBarTitle';
import { useFormat } from '../../composables/useFormat';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
const { dateTime } = useFormat();
const q = useRoute().query;
const tab = ref(['checks', 'alerts', 'log'].includes(q.tab) ? q.tab : 'checks');
const period = ref('30d');
const loading = ref(false);
const d = ref(null);
useBarTitle(() => d.value?.host?.name || L('Monitoring', 'Monitoreo'));
const stName = s => ({ 0: 'OK', 1: 'WARNING', 2: 'CRITICAL', 3: 'UNKNOWN' }[s] ?? L('PENDING', 'PENDIENTE'));
const kindName = k => ({ alert: L('Problem', 'Problema'), recovery: L('Recovery', 'Recuperación'), ack: L('Acknowledged', 'Reconocido'), downtime: L('Downtime', 'Mantenimiento') }[k] || k);

const checkCols = computed(() => [{ key: 'state', title: L('State', 'Estado'), width: 100 }, { key: 'name', title: L('Check', 'Chequeo'), width: 230, ellipsis: true },
  { key: 'out', title: L('Status information', 'Información'), ellipsis: true }, { key: 'att', title: L('Attempt', 'Intento'), width: 90 },
  { key: 'last', title: L('Last check', 'Último chequeo'), width: 150 }, { key: 'since', title: L('In this state since', 'En este estado desde'), width: 160 }]);
const alertCols = computed(() => [{ key: 'when', title: L('Time', 'Hora'), width: 150 }, { key: 'kind', title: L('Event', 'Evento'), width: 120 }, { key: 'state', title: L('State', 'Estado'), width: 100 },
  { key: 'check', title: L('Check', 'Chequeo'), dataIndex: 'check_name', width: 220, ellipsis: true }, { key: 'out', title: L('Status information', 'Información'), ellipsis: true },
  { key: 'user', title: L('User', 'Usuario'), dataIndex: 'user', width: 100 }]);
const logCols = computed(() => [{ key: 'when', title: L('Time', 'Hora'), width: 150 }, { key: 'state', title: L('State', 'Estado'), width: 100 },
  { key: 'check', title: L('Check', 'Chequeo'), dataIndex: 'check_name', width: 220, ellipsis: true }, { key: 'rta', title: L('Response', 'Respuesta'), width: 100, align: 'right' },
  { key: 'out', title: L('Status information', 'Información'), ellipsis: true }]);

let asked = 0;
async function load() {
  const n = ++asked;
  loading.value = true;
  try {
    const r = await http.get('itadmin/monitoring/hosts/panel', { asset_id: q.asset_id || undefined, host: q.asset_id ? undefined : q.host, tab: tab.value, period: period.value });
    if (n === asked) d.value = r;
  } catch (e) { message.error(e?.data?.message || e.message); } finally { if (n === asked) loading.value = false; }
}
onMounted(load);
</script>

<style scoped>
.mh-head { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; }
.mh-head h2 { margin: 0; font-size: 18px; font-weight: 700; }
.mh-right { margin-left: auto; }
.mh-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
.mh-muted { color: #64748b; font-size: 13px; }
.mh-bar { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin-bottom: 6px; }
.mh-st { display: inline-block; padding: 0 7px; border-radius: 3px; font-size: 11px; font-weight: 700; color: #fff; }
.mh-st.s0 { background: #107c10; } .mh-st.s1 { background: #ca5010; } .mh-st.s2 { background: #d13438; } .mh-st.s3 { background: #9333ea; } .mh-st.sp { background: #64748b; }
</style>
