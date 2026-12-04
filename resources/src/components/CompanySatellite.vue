<template>
  <!-- Company profile -> Local server (satellite, 2026-12-04, SuperAdmin): its .env data, status, downloads and latest syncs. -->
  <a-spin :spinning="loading">
    <div class="sat">
      <h3 class="sec-h">{{ tr('Status', 'Estado') }}</h3>
      <div class="sat-status">
        <a-tag :color="statusColor">{{ statusText }}</a-tag>
        <span v-if="sat" class="muted">
          {{ tr('Last sync', 'Última sincronización') }}: <b>{{ sat.last_sync_at ? fmt(sat.last_sync_at) : tr('never', 'nunca') }}</b>
          · IP {{ sat.last_ip || '—' }} · {{ tr('version', 'versión') }} {{ sat.version || '—' }}
          · {{ sat.journal }} {{ tr('changes received', 'cambios recibidos') }}
        </span>
        <span class="sat-actions">
          <a-popconfirm v-if="sat && sat.status !== 'active'" :title="activateWarn" :ok-text="tr('Activate', 'Activar')" @confirm="setStatus('active')">
            <a-button size="small" type="primary">{{ tr('Activate', 'Activar') }}</a-button>
          </a-popconfirm>
          <a-popconfirm v-if="sat && sat.status === 'active'" :title="tr('The local server stops at its next sync and the company works here again.', 'El servidor local se detiene en su próxima sincronización y la compañía vuelve a trabajar aquí.')" @confirm="setStatus('revoked')">
            <a-button size="small" danger>{{ tr('Revoke', 'Revocar') }}</a-button>
          </a-popconfirm>
        </span>
      </div>
      <div class="hint">{{ statusHint }}</div>

      <h3 class="sec-h">{{ tr('Local server data (goes in its .env)', 'Datos del servidor local (van en su .env)') }}</h3>
      <div class="grid">
        <label>{{ tr('Name', 'Nombre') }}</label><a-input v-model:value="f.name" size="small" :placeholder="company?.name" />
        <label>{{ tr('Local address', 'Dirección local') }}</label><a-input v-model:value="f.local_url" size="small" placeholder="http://localhost:8080" />
        <label>{{ tr('Database server', 'Servidor de BD') }}</label>
        <div class="row2"><a-input v-model:value="f.db_host" size="small" /><a-input-number v-model:value="f.db_port" size="small" :min="1" :max="65535" style="width: 100px" /></div>
        <label>{{ tr('Database', 'Base de datos') }}</label><a-input v-model:value="f.db_name" size="small" placeholder="murano_local" />
        <label>{{ tr('User', 'Usuario') }}</label><a-input v-model:value="f.db_user" size="small" placeholder="root" />
        <label>{{ tr('Password', 'Contraseña') }}</label>
        <a-input-password v-model:value="f.db_pass" size="small" :placeholder="sat?.has_db_pass ? tr('(saved — leave empty to keep it)', '(guardada — déjela vacía para mantenerla)') : ''" />
      </div>
      <div class="btns">
        <a-button size="small" type="primary" :loading="saving" @click="save">{{ tr('Save', 'Guardar') }}</a-button>
        <a-button size="small" :disabled="!sat" :loading="dl === 'package'" @click="download('package')">{{ tr('Download installer (.zip)', 'Descargar instalador (.zip)') }}</a-button>
        <a-popconfirm :disabled="!sat" :title="dbWarn" :ok-text="tr('Download', 'Descargar')" @confirm="download('database')">
          <a-button size="small" :disabled="!sat" :loading="dl === 'database'">{{ tr('Download database (.sql.gz)', 'Descargar base de datos (.sql.gz)') }}</a-button>
        </a-popconfirm>
      </div>
      <div class="hint">
        {{ tr('Modules it carries:', 'Módulos que lleva:') }} {{ (data?.modules || []).join(', ') }}.
        {{ tr('The zip has no source code (compiled screens, PHP without comments) and its .env ready. Restore the database, point the site to public\\, run instalar.bat once and schedule sincronizar.bat every hour.',
              'El zip no lleva código fuente (pantallas compiladas, PHP sin comentarios) y trae su .env listo. Restaure la base, apunte el sitio a public\\, ejecute instalar.bat una vez y programe sincronizar.bat cada hora.') }}
      </div>

      <h3 class="sec-h">{{ tr('Latest syncs', 'Últimas sincronizaciones') }}</h3>
      <table class="syncs">
        <thead>
          <tr>
            <th>{{ tr('When', 'Cuándo') }}</th><th>{{ tr('Result', 'Resultado') }}</th><th class="num">{{ tr('Received', 'Recibidos') }}</th>
            <th class="num">{{ tr('Applied', 'Aplicados') }}</th><th class="num">{{ tr('Pending', 'Pendientes') }}</th><th class="num">ms</th><th>{{ tr('Detail', 'Detalle') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="s in (data?.syncs || []).slice(0, 8)" :key="s.id">
            <td>{{ fmt(s.created_at) }}</td>
            <td><span class="dot" :class="'dot-' + s.status" />{{ resultText(s.status) }}</td>
            <td class="num">{{ s.received }}</td><td class="num">{{ s.applied }}</td><td class="num">{{ s.pending }}</td><td class="num">{{ s.ms }}</td>
            <td class="ell"><a-tooltip v-if="s.message" :title="s.message"><span>{{ s.message }}</span></a-tooltip><span v-else class="muted">{{ s.ip }}</span></td>
          </tr>
          <tr v-if="!(data?.syncs || []).length"><td colspan="7" class="muted">{{ tr('No syncs yet.', 'Todavía no hay sincronizaciones.') }}</td></tr>
        </tbody>
      </table>
    </div>
  </a-spin>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { message } from 'ant-design-vue';
import dayjs from 'dayjs';
import http from '../lib/http';
import { useTr } from '../lib/useTr';

const props = defineProps({ companyId: { type: Number, required: true } });
const tr = useTr();
const loading = ref(false);
const saving = ref(false);
const dl = ref('');
const data = ref(null);
const f = ref({ name: '', local_url: '', db_host: '127.0.0.1', db_port: 3306, db_name: '', db_user: 'root', db_pass: '' });
const sat = computed(() => data.value?.satellite || null);
const company = computed(() => data.value?.company || null);

const fmt = v => (v ? dayjs(v).format('DD-MM HH:mm') : '');
const statusText = computed(() => ({ draft: tr('Prepared (not active)', 'Preparado (no activo)'), active: tr('Active', 'Activo'), revoked: tr('Revoked', 'Revocado') }[sat.value?.status] || tr('Not set up', 'Sin configurar')));
const statusColor = computed(() => ({ draft: 'blue', active: 'green', revoked: 'red' }[sat.value?.status] || 'default'));
const statusHint = computed(() => ({
  draft: tr('Nothing is locked yet. When you activate it, the company\'s people can no longer save here: they work on the local server and its changes arrive every hour.',
    'Todavía no se bloquea nada. Al activarlo, la gente de la compañía ya no puede guardar aquí: trabaja en el servidor local y sus cambios llegan cada hora.'),
  active: tr('The company saves only on its local server; here it can read. Download the database AFTER activating, so nothing done here is left out.',
    'La compañía guarda solo en su servidor local; aquí puede consultar. Descargue la base DESPUÉS de activarlo, para que no quede fuera nada hecho aquí.'),
  revoked: tr('The local server is stopped (it gets the order at its next sync). The company works here again.', 'El servidor local está detenido (recibe la orden en su próxima sincronización). La compañía vuelve a trabajar aquí.'),
}[sat.value?.status] || tr('Fill in the local server data and save.', 'Complete los datos del servidor local y guarde.')));
const activateWarn = computed(() => tr('From now on the company\'s people can only save on the local server. Continue?', 'Desde ahora la gente de la compañía solo puede guardar en el servidor local. ¿Continuar?'));
const dbWarn = computed(() => tr('A new database starts the local server over: restore it there right away. Changes the old one has not sent yet are lost (check that its last sync shows 0 pending).',
  'Una base nueva hace empezar de cero al servidor local: restáurela allí enseguida. Lo que el anterior todavía no envió se pierde (verifique que su última sincronización muestre 0 pendientes).'));
const resultText = s => ({ ok: tr('OK', 'Correcto'), warning: tr('With errors', 'Con errores'), error: tr('Error', 'Error'), refused: tr('Refused', 'Rechazada') }[s] || s);

function fill(d) {
  data.value = d;
  const s = d.satellite;
  if (s) f.value = { name: s.name || '', local_url: s.local_url || '', db_host: s.db_host, db_port: s.db_port, db_name: s.db_name || '', db_user: s.db_user || '', db_pass: '' };
}
async function load() {
  loading.value = true;
  try { fill(await http.get(`company/${props.companyId}/satellite`)); } catch (e) { message.error(e?.data?.message || 'Error'); } finally { loading.value = false; }
}
async function save() {
  saving.value = true;
  try { fill(await http.post(`company/${props.companyId}/satellite`, { ...f.value })); message.success(tr('Saved', 'Guardado')); } catch (e) { message.error(e?.data?.message || 'Error'); } finally { saving.value = false; }
}
async function setStatus(status) {
  try { fill(await http.post(`company/${props.companyId}/satellite/status`, { status })); } catch (e) { message.error(e?.data?.message || 'Error'); }
}
async function download(kind) {
  dl.value = kind;
  const name = kind === 'package' ? `murano-local-${props.companyId}.zip` : `${f.value.db_name || 'murano'}.sql.gz`;
  try { await http.download(`company/${props.companyId}/satellite/${kind}`, name); } catch (e) { message.error(e?.data?.message || 'Error'); } finally { dl.value = ''; }
}
onMounted(load);
watch(() => props.companyId, load);
</script>

<style scoped>
.sat { font-size: 13px; }
.sat-status { display: flex; align-items: center; gap: 8px; white-space: nowrap; }
.sat-actions { margin-left: auto; display: flex; gap: 6px; }
.muted { color: #8c8c8c; }
.hint { color: #8c8c8c; font-size: 12px; margin: 4px 0 10px; }
.grid { display: grid; grid-template-columns: 150px 1fr; gap: 6px 10px; align-items: center; }
.grid label { white-space: nowrap; color: #434343; }
.row2 { display: flex; gap: 6px; }
.btns { display: flex; gap: 8px; margin-top: 10px; }
.syncs { width: 100%; border-collapse: collapse; table-layout: fixed; }
.syncs th, .syncs td { padding: 4px 6px; border-bottom: 1px solid #f0f0f0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-align: left; }
.syncs th { background: #fafafa; font-weight: 600; }
.syncs th:nth-child(1) { width: 92px; } .syncs th:nth-child(2) { width: 110px; } .syncs th:nth-child(3), .syncs th:nth-child(4), .syncs th:nth-child(5) { width: 80px; } .syncs th:nth-child(6) { width: 60px; }
.syncs tbody tr:nth-child(even) { background: #fcfcfc; }
.num { text-align: right !important; font-variant-numeric: tabular-nums; }
.ell { max-width: 0; }
.dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 6px; background: #bfbfbf; }
.dot-ok { background: #52c41a; } .dot-warning { background: #faad14; } .dot-error, .dot-refused { background: #ff4d4f; }
</style>
