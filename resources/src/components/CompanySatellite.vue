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
          <a-button size="small" type="link" @click="guide = true"><QuestionCircleOutlined /> {{ tr('How to install it', 'Cómo instalarlo') }}</a-button>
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
    <!-- Installation guide (user, 2026-12-07: "ponme estos pasos en compañía -> servidor local como una ayuda"). -->
    <a-modal v-model:open="guide" :title="tr('How to install the local server', 'Cómo instalar el servidor local')" :footer="null" width="760px">
      <div class="guide">
        <div v-for="(s, i) in steps" :key="i" class="g-sec">
          <h4>{{ s.title }}</h4>
          <ol :start="s.start">
            <li v-for="(p, j) in s.items" :key="j" v-html="p" />
          </ol>
        </div>
        <div class="g-warn"><b>{{ tr('Careful:', 'Ojo:') }}</b> {{ tr('activating it changes how the company works (it stops saving in the cloud). Tell them first and pick an hour without sales.', 'activarlo cambia cómo trabaja la compañía (deja de grabar en la nube). Avíseles antes y elija una hora sin ventas.') }}</div>
      </div>
    </a-modal>
  </a-spin>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { message } from 'ant-design-vue';
import dayjs from 'dayjs';
import { QuestionCircleOutlined } from '@ant-design/icons-vue';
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
// The installation guide, in the order it must be done (fixed text, no user data: v-html is safe here).
const guide = ref(false);
const days = 4;   // email alert to KcolTech; no stop (user, 2026-12-09)
// Satellite installers (XAMPP 8.4, MariaDB, HeidiSQL, auto-start script) -- a plain download page for now (2026-12-09).
const DL = 'https://murano.kcoltech.com/descargas/satelite/index.html';
const steps = computed(() => [
  { title: tr('A. On the company\'s PC: prepare the server', 'A. En la PC de la compañía: preparar el servidor'), start: 1, items: [
    tr(`Install <b>XAMPP 8.4</b> in <code>C:\\xampp</code> with Apache, PHP and its <b>MariaDB 10.11</b> (shown as "MySQL"; it reads the cloud database fine). Or <b>MariaDB 11.8</b> apart (same download page): then never start XAMPP's MySQL, both use port 3306. The installers are at <a href="${DL}" target="_blank" rel="noopener">${DL}</a>.`,
      `Instalar <b>XAMPP 8.4</b> en <code>C:\\xampp</code> con Apache, PHP y su <b>MariaDB 10.11</b> (aparece como "MySQL"; lee bien la base de la nube). O <b>MariaDB 11.8</b> aparte (misma página de descargas): entonces nunca arrancar el MySQL de XAMPP, los dos usan el puerto 3306. Los instaladores están en <a href="${DL}" target="_blank" rel="noopener">${DL}</a>.`),
    tr('Put <code>C:\\xampp\\php</code> <b>in the Windows PATH</b> (the .bat files call PHP). XAMPP 8.4 already brings <code>openssl</code>, <code>pdo_mysql</code>, <code>mbstring</code>, <code>gd</code> and <code>zip</code>; check they are on in <code>php.ini</code>.',
      'Poner <code>C:\\xampp\\php</code> <b>en el PATH</b> de Windows (los .bat llaman a PHP). XAMPP 8.4 ya trae <code>openssl</code>, <code>pdo_mysql</code>, <code>mbstring</code>, <code>gd</code> y <code>zip</code>; revisar que estén activas en <code>php.ini</code>.'),
    tr('<b>MySQL:</b> create a database (e.g. <code>murano_local</code>) with charset <b><code>utf8mb4</code></b> and collation <b><code>utf8mb4_unicode_ci</code></b> (never <code>utf8</code> / <code>latin1</code>: accents, ñ and emojis break) and a user with its password. Note host (<code>127.0.0.1</code>), port (<code>3306</code>), database, user and password.',
      '<b>MySQL:</b> crear una base (por ejemplo <code>murano_local</code>) con juego de caracteres <b><code>utf8mb4</code></b> e intercalación <b><code>utf8mb4_unicode_ci</code></b> (nunca <code>utf8</code> / <code>latin1</code>: se dañan acentos, ñ y emojis) y un usuario con su clave. Anotar host (<code>127.0.0.1</code>), puerto (<code>3306</code>), base, usuario y clave.'),
    tr('Choose the <b>local address</b> (e.g. <code>http://hordex.local</code>, or <code>http://192.168.x.x</code> if several PCs of the network use it).',
      'Decidir la <b>dirección local</b> (por ejemplo <code>http://hordex.local</code>, o <code>http://192.168.x.x</code> si la usan varias PCs de la red).'),
    tr('For a name like <code>hordex.local</code>: open <code>C:\\Windows\\System32\\drivers\\etc\\hosts</code> as administrator and add <code>127.0.0.1  hordex.local</code> (on every PC that will use it, with the server\'s IP instead of 127.0.0.1 on the others).',
      'Para un nombre como <code>hordex.local</code>: abrir <code>C:\\Windows\\System32\\drivers\\etc\\hosts</code> como administrador y agregar <code>127.0.0.1  hordex.local</code> (en cada PC que lo use; en las otras, con la IP del servidor en vez de 127.0.0.1).'),
  ] },
  { title: tr('B. Here, in this step', 'B. Aquí, en este paso'), start: 6, items: [
    tr('Fill in the data of A and <b>Save</b> (it stays <b>prepared</b>, nothing is locked).', 'Llenar los datos de A y <b>Guardar</b> (queda <b>preparado</b>, no bloquea nada).'),
    tr('<b>Create the company\'s users first</b>: logins are not synced, they travel only inside the database you download.', '<b>Crear antes los usuarios de la compañía</b>: los logins no se sincronizan, viajan solo dentro de la base que se descarga.'),
    tr('<b>Download installer (.zip)</b>: code, ready .env, signed permit, <code>instalar.bat</code>, <code>sincronizar.bat</code>, <code>LEEME.txt</code>.', '<b>Descargar instalador (.zip)</b>: código, .env listo, licencia firmada, <code>instalar.bat</code>, <code>sincronizar.bat</code>, <code>LEEME.txt</code>.'),
  ] },
  { title: tr('C. Activate and move the database (when the company is not working)', 'C. Activar y pasar la base (cuando la compañía no esté trabajando)'), start: 9, items: [
    tr('<b>Activate</b>. From then on the company\'s people can no longer save in the cloud (only read); the SuperAdmin can.', '<b>Activar</b>. Desde ese momento la gente de la compañía ya no puede grabar en la nube (solo ver); el SuperAdmin sí.'),
    tr('<b>Right away</b>, <b>Download database (.sql.gz)</b> and <b>restore it</b> in the database of A. First activate, then download: nothing done in the cloud is left out.', '<b>Enseguida</b>, <b>Descargar base de datos (.sql.gz)</b> y <b>restaurarla ya</b> en la base de A. Primero activar y después descargar: así no se pierde nada de lo hecho en la nube.'),
  ] },
  { title: tr('D. Install on the company\'s PC', 'D. Instalar en la PC de la compañía'), start: 11, items: [
    tr('Unzip the .zip (e.g. <code>C:\\xampp\\htdocs\\murano</code>).', 'Descomprimir el .zip (por ejemplo en <code>C:\\xampp\\htdocs\\murano</code>).'),
    tr('Point the website to its <b><code>public\\</code></b> folder: in <code>C:\\xampp\\apache\\conf\\extra\\httpd-vhosts.conf</code> add <code>&lt;VirtualHost *:80&gt; ServerName hordex.local · DocumentRoot "C:/xampp/htdocs/murano/public" · &lt;Directory "C:/xampp/htdocs/murano/public"&gt; AllowOverride All · Require all granted &lt;/Directory&gt; &lt;/VirtualHost&gt;</code> (each · is a new line) and restart Apache.',
      'Apuntar el sitio web a su carpeta <b><code>public\\</code></b>: en <code>C:\\xampp\\apache\\conf\\extra\\httpd-vhosts.conf</code> agregar <code>&lt;VirtualHost *:80&gt; ServerName hordex.local · DocumentRoot "C:/xampp/htdocs/murano/public" · &lt;Directory "C:/xampp/htdocs/murano/public"&gt; AllowOverride All · Require all granted &lt;/Directory&gt; &lt;/VirtualHost&gt;</code> (cada · es una línea nueva) y reiniciar Apache.'),
    tr('Run <b><code>instalar.bat</code></b> once (it prepares the change log and the keys).', 'Ejecutar <b><code>instalar.bat</code></b> una vez (prepara el registro de cambios y las llaves).'),
    tr(`In the <b>Windows Task Scheduler</b>, schedule <b><code>sincronizar.bat</code> every hour</b> ("run whether the user is logged on or not"). <b>${days} days without syncing: KcolTech gets an email alert (the system keeps working).</b>`,
      `En el <b>Programador de tareas de Windows</b>, programar <b><code>sincronizar.bat</code> cada hora</b> ("ejecutar aunque el usuario no haya iniciado sesión"). <b>${days} días sin sincronizar: KcolTech recibe una alerta por correo (el sistema sigue funcionando).</b>`),
    tr('When the site opens, run <b><code>xampp-arranque-automatico.bat</code></b> (same download page) <b>as administrator</b>, once: Apache and MySQL become Windows services and start when the PC is turned on, with nobody signed in.',
      'Cuando el sitio ya abra, ejecutar <b><code>xampp-arranque-automatico.bat</code></b> (misma página de descargas) <b>como administrador</b>, una vez: Apache y MySQL quedan como servicios de Windows y arrancan al prender la PC, sin que nadie inicie sesión.'),
  ] },
  { title: tr('E. Test', 'E. Probar'), start: 16, items: [
    tr('Open the local address with a user of the company and save something to test (a client or a sale).', 'Entrar por la dirección local con un usuario de la compañía y grabar algo de prueba (un cliente o una venta).'),
    tr('After the hour (or running <code>sincronizar.bat</code> by hand), check below in <b>Latest syncs</b> that it arrived.', 'Pasada la hora (o ejecutando <code>sincronizar.bat</code> a mano), revisar abajo en <b>Últimas sincronizaciones</b> que llegó.'),
  ] },
]);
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
.guide { font-size: 13px; line-height: 1.55; }
.g-sec h4 { margin: 10px 0 4px; color: var(--kt-primary, #1677ff); font-weight: 700; }
.g-sec ol { margin: 0 0 4px; padding-left: 22px; }
.g-sec code { font-size: 12px; }
.g-warn { margin-top: 12px; padding: 6px 10px; border-radius: 6px; background: #fffbe6; }
.dot-ok { background: #52c41a; } .dot-warning { background: #faad14; } .dot-error, .dot-refused { background: #ff4d4f; }
</style>
