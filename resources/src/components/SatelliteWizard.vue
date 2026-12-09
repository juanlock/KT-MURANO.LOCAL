<template>
  <!-- SATÉLITE (Companies, SuperAdmin, user's request 2026-12-09): the installation of a company's local server, one tab
       per step in the order it is done -- 1 web server, 2 database, 3 the PC, 4 test -- and the rescue utilities.
       The web server (XAMPP default / WAMP / IIS) is picked in step 1 and shapes every other step. -->
  <a-modal :open="open" :title="title" width="980px" :footer="null" class="satw" @cancel="$emit('update:open', false)">
    <a-spin :spinning="loading">
      <a-tabs v-model:activeKey="step" size="small">
        <a-tab-pane key="s1" :tab="tr('Step 1 · Install the web server', 'Paso 1 · Instalar servidor web')" />
        <a-tab-pane key="s2" :tab="tr('Step 2 · Database', 'Paso 2 · Base de datos')" />
        <a-tab-pane key="s3" :tab="tr('Step 3 · Set up the PC', 'Paso 3 · Configurar la PC')" />
        <!-- Remote support between the PC and the test (user, 2026-12-09: "un tab en el proceso de satélite de instalar ese tail, entre el paso 3 y 4"). -->
        <a-tab-pane key="ts" :tab="tr('Step 4 · Remote support', 'Paso 4 · Soporte remoto')" />
        <a-tab-pane key="s4" :tab="tr('Step 5 · Test', 'Paso 5 · Probar')" />
        <a-tab-pane key="dr" :tab="tr('Utilities · DR', 'Utilitarios · DR')" />
      </a-tabs>

      <div class="satw-body">
        <div class="stackbar">
          <span class="muted">{{ tr('Web server:', 'Servidor web:') }}</span>
          <a-radio-group v-model:value="stack" size="small" button-style="solid">
            <a-radio-button v-for="s in STACKS" :key="s.key" :value="s.key">{{ s.label }}</a-radio-button>
          </a-radio-group>
          <span class="muted">{{ host }} · {{ folder }}</span>
        </div>

        <div class="howto">
          <b>{{ tr('How to run the commands', 'Cómo correr los comandos') }}:</b>
          {{ tr('every block says where. "PowerShell (Administrator)" = right click on the Start button → "Terminal (Administrator)" or "Windows PowerShell (Administrator)" → Yes. Not cmd. Paste with right click, then Enter. Notepad as administrator = type notepad and the file path in that same PowerShell window.',
                'cada bloque dice dónde. "PowerShell (Administrador)" = clic derecho en el botón Inicio → "Terminal (Administrador)" o "Windows PowerShell (Administrador)" → Sí. No cmd. Pegar con clic derecho y Enter. Bloc de notas como administrador = escribir notepad y la ruta del archivo en esa misma ventana de PowerShell.') }}
        </div>
        <!-- ================= PASO 1: web server ================= -->
        <template v-if="step === 's1'">
          <h3 class="sec-h">1.1 {{ tr('Downloads (install in this order)', 'Descargas (instalar en este orden)') }}</h3>
          <div class="hint">{{ tr('Each one comes zipped (antivirus blocks .exe links): unzip it and run what is inside.', 'Cada uno viene en .zip (el antivirus bloquea los enlaces .exe): descomprimirlo y ejecutar lo que trae.') }}</div>
          <ol class="dl">
            <li v-for="d in serverDownloads" :key="d.file">
              <a :href="d.url" target="_blank" rel="noopener">{{ d.label }}</a><span class="muted"> · {{ d.note }}</span>
            </li>
          </ol>
          <h3 class="sec-h">1.2 {{ tr('Site name, IP and folder', 'Nombre del sitio, IP y carpeta') }}</h3>
          <div class="grid">
            <label>{{ tr('Site name', 'Nombre del sitio') }}</label><a-input v-model:value="c.host" size="small" placeholder="hordex.local" />
            <label>{{ tr('Server IP (network)', 'IP del servidor (red)') }}</label><a-input v-model:value="c.ip" size="small" placeholder="192.168.1.10" />
            <label>{{ tr('Murano folder', 'Carpeta de Murano') }}</label><a-input v-model:value="c.folder" size="small" :placeholder="defFolder" />
          </div>
          <div class="btns">
            <a-button type="primary" size="small" :loading="saving" @click="save">{{ tr('Save', 'Guardar') }}</a-button>
          </div>
          <h3 class="sec-h">1.3 {{ tr('Configuration files', 'Archivos de configuración') }}</h3>
          <CodeBox v-for="b in webBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" :w="b.w" />
        </template>

        <!-- ================= PASO 2: database ================= -->
        <template v-else-if="step === 's2'">
          <h3 class="sec-h">2.1 {{ tr('Which database server', 'Qué servidor de base de datos') }}</h3>
          <a-radio-group v-model:value="c.db_mode" size="small">
            <a-radio v-if="stack !== 'iis'" value="bundled">{{ tr(`The MySQL / MariaDB that ${stackLabel} brings`, `El MySQL / MariaDB que trae ${stackLabel}`) }}</a-radio>
            <a-radio value="mariadb">{{ tr('MariaDB 11.8 apart (recommended)', 'MariaDB 11.8 aparte (recomendado)') }}</a-radio>
          </a-radio-group>
          <ol class="dl" style="margin-top: 6px">
            <li v-for="d in dbDownloads" :key="d.file"><a :href="d.url" target="_blank" rel="noopener">{{ d.label }}</a><span class="muted"> · {{ d.note }}</span></li>
          </ol>
          <div class="hint">{{ tr('With MariaDB apart, never start the MySQL of the package: both use port 3306.', 'Con MariaDB aparte, nunca arrancar el MySQL del paquete: los dos usan el puerto 3306.') }}</div>
          <h3 class="sec-h">2.2 {{ tr('Database data', 'Datos de la base') }}</h3>
          <div class="grid">
            <label>{{ tr('DB server IP', 'IP del servidor de BD') }}</label><a-input v-model:value="c.db_host" size="small" placeholder="127.0.0.1" />
            <label>{{ tr('Port', 'Puerto') }}</label><a-input-number v-model:value="c.db_port" size="small" :min="1" :max="65535" />
            <label>{{ tr('Database', 'Base de datos') }}</label><a-input v-model:value="c.db_name" size="small" placeholder="kthordexdb" />
            <label>{{ tr('User', 'Usuario') }}</label><a-input v-model:value="c.db_user" size="small" placeholder="kthordexusr" />
            <label>{{ tr('User password', 'Clave del usuario') }}</label>
            <a-input-password v-model:value="c.db_pass" size="small" :placeholder="tr('saved encrypted, for support', 'se guarda cifrada, para soporte')" />
            <label>{{ tr('Root password', 'Clave de root') }}</label>
            <a-input-password v-model:value="c.root_pass" size="small" :placeholder="tr('saved encrypted, for support', 'se guarda cifrada, para soporte')" />
          </div>
          <div class="btns">
            <a-button type="primary" size="small" :loading="saving" @click="save">{{ tr('Save these data', 'Guardar estos datos') }}</a-button>
            <span class="muted">{{ tr('They go into the package\'s .env: save BEFORE downloading it (step 3).', 'Van al .env del paquete: guardar ANTES de descargarlo (paso 3).') }}</span>
          </div>
          <h3 class="sec-h">2.3 {{ tr('Create the database and its user', 'Crear la base y su usuario') }}</h3>
          <CodeBox v-for="b in dbBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" :w="b.w" />
          <h3 class="sec-h">2.4 {{ tr('The company\'s data: download and restore', 'Los datos de la compañía: descargar y restaurar') }}</h3>
          <div class="hint">{{ tr('Only right AFTER activating the satellite (Step 5 → Status): from then on the company saves only on its PC. A new database starts the satellite over.', 'Solo sirve DESPUÉS de activar el satélite (Paso 5 → Estado): desde ese momento la compañía graba solo en su PC. Una base nueva reinicia el satélite.') }}</div>
          <div class="btns">
            <a-popconfirm :title="tr('A new database starts the satellite over. Continue?', 'Una base nueva reinicia el satélite. ¿Continuar?')" @confirm="download('database')">
              <a-button size="small" :loading="dl === 'database'">{{ tr('Download database (.sql.gz)', 'Descargar base de datos (.sql.gz)') }}</a-button>
            </a-popconfirm>
          </div>
          <CodeBox v-for="b in restoreBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" :w="b.w" />
        </template>

        <!-- ================= PASO 3: the PC ================= -->
        <template v-else-if="step === 's3'">
          <h3 class="sec-h">3.1 {{ tr('Murano package', 'Paquete de Murano') }}</h3>
          <div class="btns">
            <a-button type="primary" size="small" :loading="dl === 'package'" @click="download('package')">{{ tr('Download package (.zip)', 'Descargar paquete (.zip)') }}</a-button>
            <span class="muted">{{ tr('Its .env takes the data saved in steps 1 and 2.', 'Su .env lleva los datos guardados en los pasos 1 y 2.') }}</span>
          </div>
          <h3 class="sec-h">3.2 {{ tr('Commands, one after the other (PowerShell)', 'Comandos, uno tras otro (PowerShell)') }}</h3>
          <CodeBox v-for="(b, i) in pcBlocks" :key="b.t" :title="`${i + 1}. ${b.t}`" :code="b.c" :hint="b.h" :w="b.w" />
        </template>

        <!-- ================= PASO 4: remote support (Tailscale + SSH) ================= -->
        <template v-else-if="step === 'ts'">
          <a-alert type="info" show-icon class="ts-note"
            :message="tr('Done ONCE per satellite, with the client\'s OK. The Tailscale IP (100.x) never changes: it is saved here and Jarvis enters from any dev PC whenever you ask.', 'Se hace UNA sola vez por satélite, con el OK del cliente. La IP de Tailscale (100.x) no cambia: se guarda aquí y Jarvis entra desde cualquier PC de dev cuando tú lo pidas.')" />
          <h3 class="sec-h">4.1 {{ tr('Commands on the satellite PC', 'Comandos en la PC del satélite') }}</h3>
          <CodeBox v-for="(b, i) in tsBlocks" :key="b.t" :title="`${i + 1}. ${b.t}`" :code="b.c" :hint="b.h" :w="b.w" />
          <h3 class="sec-h">4.2 {{ tr('Save the access (once)', 'Guardar el acceso (una vez)') }}</h3>
          <a-form layout="vertical" class="ts-form">
            <a-form-item :label="tr('Tailscale IP (100.x)', 'IP de Tailscale (100.x)')"><a-input v-model:value="c.ts_ip" placeholder="100.x.x.x" /></a-form-item>
            <a-form-item :label="tr('Windows administrator user', 'Usuario administrador de Windows')"><a-input v-model:value="c.ts_user" placeholder="admin" /></a-form-item>
            <a-button type="primary" size="small" :loading="saving" @click="save">{{ tr('Save', 'Guardar') }}</a-button>
          </a-form>
          <h3 class="sec-h">4.3 {{ tr('Check from a dev PC (Jarvis does it)', 'Comprobar desde una PC de dev (lo hace Jarvis)') }}</h3>
          <CodeBox :title="tr('Enter the satellite', 'Entrar al satélite')" :code="sshLine" w="dev" :hint="tr('That dev PC needs Tailscale signed in with KcolTech\'s account and its key in config/satellite/support_keys.pub.', 'Esa PC de dev necesita Tailscale con la cuenta de KcolTech y su llave en config/satellite/support_keys.pub.')" />
        </template>

        <!-- ================= PASO 5: test ================= -->
        <template v-else-if="step === 's4'">
          <h3 class="sec-h">5.1 {{ tr('Test on the PC', 'Probar en la PC') }}</h3>
          <CodeBox v-for="(b, i) in testBlocks" :key="b.t" :title="`${i + 1}. ${b.t}`" :code="b.c" :hint="b.h" :w="b.w" />
          <h3 class="sec-h">5.2 {{ tr('Status, activation and syncs (here, in the cloud)', 'Estado, activación y sincronizaciones (aquí, en la nube)') }}</h3>
          <CompanySatellite :company-id="companyId" />
        </template>

        <!-- ================= Utilitarios / DR ================= -->
        <template v-else>
          <h3 class="sec-h">{{ tr('Reset a login', 'Reiniciar un login') }}</h3>
          <div class="row2">
            <a-input v-model:value="rescueUser" size="small" :placeholder="tr('username', 'usuario')" style="width: 160px" />
            <a-input-password v-model:value="rescuePass" size="small" :placeholder="tr('new password', 'clave nueva')" style="width: 180px" />
            <a-button size="small" :loading="hashing" @click="makeHash">{{ tr('Make the SQL', 'Armar el SQL') }}</a-button>
          </div>
          <CodeBox v-if="passSql" :title="tr('Password reset (HeidiSQL, the satellite database)', 'Reinicio de clave (HeidiSQL, base del satélite)')" :code="passSql" />
          <h3 class="sec-h">{{ tr('When something fails', 'Cuando algo falla') }}</h3>
          <CodeBox v-for="b in rescueBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" :w="b.w" />
        </template>
      </div>
    </a-spin>
  </a-modal>
</template>

<script setup>
import { ref, computed, watch, h } from 'vue';
import { message } from 'ant-design-vue';
import http from '../lib/http';
import { useTr } from '../lib/useTr';
import CompanySatellite from './CompanySatellite.vue';

const props = defineProps({ open: Boolean, companyId: { type: Number, default: null }, companyName: { type: String, default: '' } });
defineEmits(['update:open']);
const tr = useTr();

// A code box with its Copy button (one line title, the code as it must be pasted).
const CodeBox = (p) => h('div', { class: 'cb' }, [
  h('div', { class: 'cb-h' }, [p.w ? h('span', { class: 'cb-w cb-w-' + p.w.split('-')[0] }, WHERE()[p.w] || p.w) : null, h('span', { class: 'cb-t' }, p.title), h('a', { class: 'cb-copy', onClick: () => copy(p.code) }, tr('Copy', 'Copiar'))]),
  p.hint ? h('div', { class: 'cb-hint' }, p.hint) : null,
  h('pre', p.code),
]);
CodeBox.props = ['title', 'code', 'hint', 'w'];
// Where each block is run (user, 2026-12-09: "¿cmd como admin o PowerShell?" -- say it on every block).
const WHERE = () => ({
  psa: tr('PowerShell (Administrator)', 'PowerShell (Administrador)'),
  'psa-new': tr('NEW PowerShell (Administrator)', 'PowerShell NUEVO (Administrador)'),
  notepad: tr('Notepad', 'Bloc de notas'),
  'notepad-admin': tr('Notepad as administrator', 'Bloc de notas como administrador'),
  heidi: tr('HeidiSQL (as root)', 'HeidiSQL (como root)'),
  'explorer-admin': tr('Explorer: right click → Run as administrator', 'Explorador: clic derecho → Ejecutar como administrador'),
  browser: tr('Browser', 'Navegador'),
  dev: tr('Dev PC (Jarvis)', 'PC de dev (Jarvis)'),
});
function copy(t) {
  navigator.clipboard?.writeText(t).then(() => message.success(tr('Copied', 'Copiado'), 1), () => message.error('No se pudo copiar'));
}

const STACKS = [{ key: 'xampp', label: 'XAMPP' }, { key: 'wamp', label: 'WAMP' }, { key: 'iis', label: 'IIS' }];
const loading = ref(false);
const saving = ref(false);
const dl = ref('');
const data = ref(null);
const step = ref('s1');
const stack = ref('xampp');
const c = ref({});
const rescueUser = ref('');
const rescuePass = ref('');
const passSql = ref('');
const hashing = ref(false);

const sat = computed(() => data.value?.satellite || null);
const hasPass = computed(() => !!sat.value?.has_db_pass);
const base = computed(() => data.value?.downloads || '/descargas/satelite');
const title = computed(() => `${tr('Satellite', 'Satélite')} · ${props.companyName}`);
const stackLabel = computed(() => (STACKS.find(s => s.key === stack.value) || STACKS[0]).label);
const slug = computed(() => String(c.value.host || props.companyName || 'murano').split('.')[0].toLowerCase().replace(/[^a-z0-9-]+/g, '') || 'murano');
const defFolder = computed(() => ({ xampp: `C:\\xampp\\htdocs\\${slug.value}`, wamp: `C:\\wamp64\\www\\${slug.value}`, iis: `C:\\inetpub\\${slug.value}` }[stack.value]));
const folder = computed(() => (c.value.folder || defFolder.value).replace(/[\\/]+$/, ''));
const fwd = p => p.replace(/\\/g, '/');
const host = computed(() => c.value.host || `${slug.value}.local`);
const ip = computed(() => c.value.ip || '127.0.0.1');
// PHP for the commands: a fixed path (XAMPP, IIS) or the newest php8 folder WAMP brings.
const phpDir = computed(() => ({ xampp: 'C:\\xampp\\php', wamp: '(Get-ChildItem C:\\wamp64\\bin\\php\\php8* | Sort-Object Name -Descending | Select-Object -First 1).FullName', iis: 'C:\\PHP' }[stack.value]));
const mysqlExe = computed(() => (c.value.db_mode === 'mariadb' ? '"C:\\Program Files\\MariaDB 11.8\\bin\\mysql.exe"'
  : { xampp: 'C:\\xampp\\mysql\\bin\\mysql.exe', wamp: '(Get-ChildItem C:\\wamp64\\bin\\mariadb\\mariadb* | Sort-Object Name -Descending | Select-Object -First 1).FullName + "\\bin\\mysql.exe"', iis: '"C:\\Program Files\\MariaDB 11.8\\bin\\mysql.exe"' }[stack.value]));

const allDownloads = computed(() => {
  const b = base.value;
  // Zipped: antivirus blocks direct .exe / .msi links (2026-12-09); unzip, then run what is inside.
  const d = (file, label, note) => ({ file, url: `${b}/${file.replace(/\.(exe|msi|bat)$/i, '.zip')}`, label: /\.(exe|msi|bat)$/i.test(file) ? `${label} (.zip)` : label, note });
  const heidi = d('HeidiSQL_12.22.0.7382_Setup.exe', 'HeidiSQL 12.22', tr('to restore and check the database', 'para restaurar y revisar la base'));
  const maria = d('mariadb-11.8.6-winx64.msi', 'MariaDB 11.8', tr('only with "MariaDB apart": service on, port 3306', 'solo con "MariaDB aparte": como servicio, puerto 3306'));
  if (stack.value === 'wamp') {
    const vc = ['2010_sp1', '2012_upd4', '2013_upd5', 'V14'];
    return [
      ...vc.map(v => d(`wamp/vcredist_${v}_x86.exe`, `Visual C++ ${v} x86`, tr('first all x86', 'primero todos los x86'))),
      ...vc.map(v => d(`wamp/vcredist_${v}_x64.exe`, `Visual C++ ${v} x64`, tr('then all x64', 'luego todos los x64'))),
      d('wamp/wampserver3.4.3_x64.exe', 'WampServer 3.4.3 x64', tr('in C:\\wamp64', 'en C:\\wamp64')),
      maria, heidi,
    ];
  }
  if (stack.value === 'iis') {
    return [
      d('iis/VC_redist.x64.exe', 'Visual C++ 2015-2022 x64', tr('PHP needs it', 'lo necesita PHP')),
      d('iis/rewrite_amd64_en-US.msi', 'IIS URL Rewrite', tr('after turning IIS on (step 2)', 'después de activar IIS (paso 2)')),
      d('iis/php-8.3.36-1-nts-Win32-vs16-x64.zip', 'PHP 8.3 NTS x64', tr('unzip in C:\\PHP', 'descomprimir en C:\\PHP')),
      maria, heidi,
    ];
  }
  return [
    d('xampp-windows-x64-8.4.28-0-VS17-installer.exe', 'XAMPP 8.4.28', tr('in C:\\xampp; Apache, PHP, phpMyAdmin (+ MySQL only if you use its own)', 'en C:\\xampp; Apache, PHP, phpMyAdmin (+ MySQL solo si usa el suyo)')),
    maria, heidi,
    d('xampp-arranque-automatico.bat', tr('Auto-start script', 'Script de arranque automático'), tr('last: Apache (and its MySQL) as services', 'al final: Apache (y su MySQL) como servicios')),
  ];
});

const isDb = d => /mariadb|HeidiSQL/i.test(d.file);
const serverDownloads = computed(() => allDownloads.value.filter(d => !isDb(d)));
const dbDownloads = computed(() => allDownloads.value.filter(d => isDb(d) && (c.value.db_mode === 'mariadb' || /Heidi/i.test(d.file))));

const webBlocks = computed(() => {
  const pub = fwd(folder.value) + '/public';
  const hosts = { w: 'notepad-admin', t: tr('hosts file (as administrator: C:\\Windows\\System32\\drivers\\etc\\hosts)', 'Archivo hosts (como administrador: C:\\Windows\\System32\\drivers\\etc\\hosts)'),
    c: `# en el servidor\n127.0.0.1  ${host.value}\n# en las otras PCs de la red\n${ip.value}  ${host.value}` };
  const fw = { w: 'psa', t: tr('Let the other PCs of the network in (PowerShell as administrator)', 'Dejar entrar a las otras PCs de la red (PowerShell como administrador)'),
    c: 'New-NetFirewallRule -Name "Murano-HTTP" -DisplayName "Murano HTTP (red local)" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Private,Domain' };
  const ini = { w: 'notepad', t: tr('php.ini: these lines without ";" at the start', 'php.ini: estas líneas sin ";" al inicio'),
    h: tr('Then restart the web server.', 'Después reiniciar el servidor web.'),
    c: 'extension=curl\nextension=fileinfo\nextension=gd\nextension=mbstring\nextension=openssl\nextension=pdo_mysql\nextension=zip\nmemory_limit=512M\nupload_max_filesize=100M\npost_max_size=110M' };
  if (stack.value === 'iis') {
    return [
      { w: 'psa', t: tr('Turn IIS + CGI on (PowerShell as administrator)', 'Activar IIS + CGI (PowerShell como administrador)'),
        c: 'Enable-WindowsOptionalFeature -Online -All -FeatureName IIS-WebServerRole,IIS-WebServer,IIS-CGI,IIS-DefaultDocument,IIS-StaticContent,IIS-HttpErrors,IIS-ManagementConsole' },
      { w: 'psa', t: tr('PHP in IIS (after unzipping PHP in C:\\PHP and copying php.ini-production to php.ini)', 'PHP en IIS (después de descomprimir PHP en C:\\PHP y copiar php.ini-production a php.ini)'),
        c: `& $env:windir\\system32\\inetsrv\\appcmd.exe set config /section:system.webServer/fastCgi /+"[fullPath='C:\\PHP\\php-cgi.exe']"\n& $env:windir\\system32\\inetsrv\\appcmd.exe set config /section:system.webServer/handlers /+"[name='PHP_via_FastCGI',path='*.php',verb='*',modules='FastCgiModule',scriptProcessor='C:\\PHP\\php-cgi.exe',resourceType='Either']"\n& $env:windir\\system32\\inetsrv\\appcmd.exe add site /name:"${host.value}" /bindings:http/*:80:${host.value} /physicalPath:"${folder.value}\\public"\nicacls "${folder.value}\\storage" /grant "IIS_IUSRS:(OI)(CI)M"\nicacls "${folder.value}\\bootstrap\\cache" /grant "IIS_IUSRS:(OI)(CI)M"` },
      { w: 'notepad', t: tr(`web.config in ${folder.value}\\public (URL Rewrite must be installed)`, `web.config en ${folder.value}\\public (con URL Rewrite instalado)`),
        c: '<?xml version="1.0" encoding="UTF-8"?>\n<configuration>\n  <system.webServer>\n    <defaultDocument><files><clear /><add value="index.php" /></files></defaultDocument>\n    <rewrite>\n      <rules>\n        <rule name="Murano" stopProcessing="true">\n          <match url="^(.*)$" />\n          <conditions>\n            <add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true" />\n            <add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true" />\n          </conditions>\n          <action type="Rewrite" url="index.php" />\n        </rule>\n      </rules>\n    </rewrite>\n  </system.webServer>\n</configuration>' },
      ini, hosts, fw,
    ];
  }
  const vfile = stack.value === 'wamp' ? 'C:\\wamp64\\bin\\apache\\apache2.4.*\\conf\\extra\\httpd-vhosts.conf' : 'C:\\xampp\\apache\\conf\\extra\\httpd-vhosts.conf';
  const iniFile = stack.value === 'wamp' ? tr('WAMP tray icon → PHP → php.ini', 'icono de WAMP → PHP → php.ini') : 'C:\\xampp\\php\\php.ini';
  return [
    { w: 'notepad', t: `vhost: ${vfile}`, h: tr('Paste it at the end and restart Apache.', 'Pegarlo al final y reiniciar Apache.'),
      c: `# localhost sigue funcionando (phpMyAdmin)\n<VirtualHost *:80>\n    ServerName localhost\n    DocumentRoot "${stack.value === 'wamp' ? 'C:/wamp64/www' : 'C:/xampp/htdocs'}"\n</VirtualHost>\n\n# Murano satélite ${props.companyName}\n<VirtualHost *:80>\n    ServerName ${host.value}\n    ServerAlias ${ip.value}\n    DocumentRoot "${pub}"\n    <Directory "${pub}">\n        Options -Indexes +FollowSymLinks\n        AllowOverride All\n        Require all granted\n    </Directory>\n</VirtualHost>` },
    { ...ini, t: `${ini.t} (${iniFile})` }, hosts, fw,
  ];
});

const dbBlocks = computed(() => {
  const u = c.value.db_user || 'muranousr';
  const db = c.value.db_name || 'murano_local';
  const p = c.value.db_pass || '<clave del usuario>';
  const root = c.value.root_pass || '<clave de root>';
  return [
    { w: 'heidi', t: tr('Create the database and its user (HeidiSQL as root, or the line below)', 'Crear la base y su usuario (HeidiSQL como root, o la línea de abajo)'),
      h: tr('utf8mb4 / utf8mb4_unicode_ci; never utf8 or latin1 (accents, ñ and emojis break).', 'utf8mb4 / utf8mb4_unicode_ci; nunca utf8 ni latin1 (se dañan acentos, ñ y emojis).'),
      c: `CREATE DATABASE IF NOT EXISTS \`${db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER IF NOT EXISTS '${u}'@'localhost' IDENTIFIED BY '${p}';\nCREATE USER IF NOT EXISTS '${u}'@'127.0.0.1' IDENTIFIED BY '${p}';\nGRANT ALL PRIVILEGES ON \`${db}\`.* TO '${u}'@'localhost';\nGRANT ALL PRIVILEGES ON \`${db}\`.* TO '${u}'@'127.0.0.1';\nFLUSH PRIVILEGES;` },
    ...(c.value.db_mode === 'bundled' ? [{ w: 'heidi', t: tr('Root of the bundled MySQL has no password: give it one', 'El root del MySQL del paquete viene sin clave: ponerle una'),
      c: `ALTER USER 'root'@'localhost' IDENTIFIED BY '${root}';` }] : []),
    { w: 'psa', t: tr('Check that the user gets in (PowerShell)', 'Comprobar que el usuario entra (PowerShell)'),
      c: `& ${mysqlExe.value} -h ${c.value.db_host || '127.0.0.1'} -P ${c.value.db_port || 3306} -u ${u} -p ${db} -e "SELECT DATABASE(), VERSION();"` },
  ];
});

const restoreBlocks = computed(() => {
  const u = c.value.db_user || 'muranousr';
  const db = c.value.db_name || 'murano_local';
  return [
    { w: 'psa', t: tr('Restore the .sql.gz (PowerShell, in the folder where it was downloaded)', 'Restaurar el .sql.gz (PowerShell, en la carpeta donde se descargó)'),
      h: tr('Or: unzip it (right click → Extract all / 7-Zip) and in HeidiSQL → File → Run SQL file.', 'O: descomprimirlo (clic derecho → Extraer todo / 7-Zip) y en HeidiSQL → Archivo → Ejecutar archivo SQL.'),
      c: `$gz = (Get-ChildItem *.sql.gz | Sort-Object LastWriteTime -Descending | Select-Object -First 1).FullName\n$sql = $gz -replace '\\.gz$',''\n$in = [IO.File]::OpenRead($gz); $z = New-Object IO.Compression.GzipStream($in, [IO.Compression.CompressionMode]::Decompress); $out = [IO.File]::Create($sql); $z.CopyTo($out); $out.Close(); $z.Close(); $in.Close()\ncmd /c "${mysqlExe.value.replace(/^\((.*)\)\.FullName \+ "(.*)"$/, '$1$2')} --default-character-set=utf8mb4 -u ${u} -p ${db} < \`"$sql\`""` },
  ];
});

const pcBlocks = computed(() => {
  const phpLine = stack.value === 'wamp' ? `$php = ${phpDir.value}` : `$php = '${phpDir.value}'`;
  // Start with the PC (user, 2026-12-09): the web server, then the database in two options -- 1) the one XAMPP / WAMP
  // bring, 2) MariaDB installed on its own -- chosen with "Database" in step 1 (c.db_mode).
  const web = {
    xampp: { w: 'psa', t: tr('Web server: Apache starts with the PC (as administrator)', 'Servidor web: Apache arranca con la PC (como administrador)'),
      h: tr('Close the XAMPP Control Panel first.', 'Cerrar antes el Panel de XAMPP.'),
      c: 'C:\\xampp\\apache\\bin\\httpd.exe -k install -n "Apache2.4"\nSet-Service Apache2.4 -StartupType Automatic; Start-Service Apache2.4\nGet-Service Apache2.4' },
    wamp: { w: 'psa', t: tr('Web server: WAMP\'s Apache starts with the PC (as administrator)', 'Servidor web: el Apache de WAMP arranca con la PC (como administrador)'),
      c: 'Set-Service wampapache64 -StartupType Automatic; Start-Service wampapache64\nGet-Service wampapache64' },
    iis: { w: 'psa', t: tr('Web server: IIS starts with the PC (as administrator)', 'Servidor web: IIS arranca con la PC (como administrador)'),
      c: 'Set-Service W3SVC -StartupType Automatic; Start-Service W3SVC\nGet-Service W3SVC' },
  }[stack.value];
  const bundledDb = {
    xampp: 'C:\\xampp\\mysql\\bin\\mysqld.exe --install mysql --defaults-file="C:\\xampp\\mysql\\bin\\my.ini"\nSet-Service mysql -StartupType Automatic; Start-Service mysql\nGet-Service mysql',
    wamp: 'Get-Service wampmariadb64, wampmysqld64 -ErrorAction SilentlyContinue | Set-Service -StartupType Automatic -PassThru | Start-Service -PassThru',
    iis: null,
  }[stack.value];
  const db = c.value.db_mode === 'bundled' && bundledDb
    ? { w: 'psa', t: tr('Database, option 1 (the one XAMPP / WAMP bring): starts with the PC (as administrator)', 'Base de datos, opción 1 (la que trae XAMPP / WAMP): arranca con la PC (como administrador)'),
        h: tr('MariaDB installed on its own? Pick it in step 1 (Database) and this step changes to option 2.', '¿MariaDB instalado aparte? Elegirlo en el paso 1 (Base de datos) y este paso cambia a la opción 2.'), c: bundledDb }
    : { w: 'psa', t: tr('Database, option 2 (MariaDB installed on its own): starts with the PC (as administrator)', 'Base de datos, opción 2 (MariaDB instalado aparte): arranca con la PC (como administrador)'),
        h: tr('Its installer already makes the "MariaDB" service; this leaves it automatic and running. Using the one XAMPP / WAMP bring? Pick it in step 1 (Database): option 1.', 'Su instalador ya crea el servicio "MariaDB"; esto lo deja automático y encendido. ¿Usas la que trae XAMPP / WAMP? Elegirla en el paso 1 (Base de datos): opción 1.'),
        c: 'Set-Service MariaDB -StartupType Automatic; Start-Service MariaDB\nGet-Service MariaDB' };
  const check = { w: 'psa', t: tr('Check: restart the PC and open the icon WITHOUT opening any panel', 'Comprobar: reiniciar la PC y abrir el icono SIN abrir ningún panel'),
    h: tr('Both services must show Running.', 'Los dos servicios deben salir Running.'), c: 'Restart-Computer\n# after restarting:\nGet-Service Apache2.4, wampapache64, W3SVC, mysql, MariaDB, wampmariadb64 -ErrorAction SilentlyContinue' };
  return [
    { w: 'psa', t: tr('Lima time, automatic (as administrator) -- a wrong clock = sync refused (401)', 'Hora de Lima, automática (como administrador) -- reloj mal = sincronización rechazada (401)'),
      c: 'tzutil /s "SA Pacific Standard Time"\nSet-Service w32time -StartupType Automatic; Start-Service w32time\nw32tm /resync /force\nGet-Date' },
    { w: 'psa', t: tr('PHP in the Windows PATH. Then CLOSE this PowerShell window and open a new one the same way (Administrator): the old one does not see the change', 'PHP en el PATH de Windows. Después CERRAR esta ventana de PowerShell y abrir otra igual (Administrador): la vieja no ve el cambio'),
      c: `${phpLine}\n[Environment]::SetEnvironmentVariable('Path', [Environment]::GetEnvironmentVariable('Path','Machine') + ';' + $php, 'Machine')` },
    { w: 'psa-new', t: tr('NEW window: PHP answers', 'Ventana NUEVA: PHP responde'), h: tr('Must show PHP 8.2 or newer.', 'Debe mostrar PHP 8.2 o mayor.'), c: 'php -v' },
    { w: 'psa-new', t: tr('Unzip the package (in the folder where it was downloaded)', 'Descomprimir el paquete (en la carpeta donde se descargó)'), c: `Expand-Archive -Path .\\murano-local-*.zip -DestinationPath "${folder.value}" -Force\nGet-ChildItem "${folder.value}" | Select-Object Name` },
    { w: 'psa-new', t: tr('The cloud address with https in the .env', 'La dirección de la nube con https en el .env'),
      c: `cd "${folder.value}"\n(Get-Content .env) -replace '^SATELLITE_CENTRAL=http://', 'SATELLITE_CENTRAL=https://' | Set-Content .env\nSelect-String -Path .env -Pattern '^(APP_URL|DB_|SATELLITE_CENTRAL)'` },
    { w: 'psa-new', t: tr('Install: keys, change log, desktop icon, first sync', 'Instalar: llaves, registro de cambios, icono del escritorio, primera sincronización'),
      h: tr('Must say "Login keys created" and end without 401 / 405.', 'Debe decir "Login keys created" y terminar sin 401 / 405.'), c: `cd "${folder.value}"\nphp artisan satellite:install` },
    { w: 'psa-new', t: tr('Desktop icon for every user, opens as an application (as administrator; older packages)', 'Icono en el escritorio de todos, abre como aplicación (como administrador; paquetes anteriores)'),
      c: `Get-ChildItem "C:\\Users\\*\\Desktop\\Murano*.url","C:\\Users\\*\\OneDrive*\\Desktop\\Murano*.url" -ErrorAction SilentlyContinue | Remove-Item -Force\n$e = "\${env:ProgramFiles(x86)}\\Microsoft\\Edge\\Application\\msedge.exe"; if (-not (Test-Path $e)) { $e = "$env:ProgramFiles\\Microsoft\\Edge\\Application\\msedge.exe" }\n$s = (New-Object -ComObject WScript.Shell).CreateShortcut("C:\\Users\\Public\\Desktop\\Murano ${props.companyName}.lnk"); $s.TargetPath = $e; $s.Arguments = "--app=http://${host.value}/"; $s.IconLocation = "${folder.value}\\public\\images\\favicon.ico,0"; $s.Save()` },
    { w: 'psa-new', t: tr('Sync every hour (as administrator) and try it now', 'Sincronizar cada hora (como administrador) y probarla ya'),
      h: tr('10 days without syncing and the system stops.', '10 días sin sincronizar y el sistema se detiene.'),
      c: `schtasks /Create /TN "Murano sincronizar" /TR "${folder.value}\\sincronizar.bat" /SC HOURLY /RU SYSTEM /RL HIGHEST /F\nschtasks /Run /TN "Murano sincronizar"\nStart-Sleep 30; Get-Content "${folder.value}\\storage\\logs\\sync.log" -Tail 5` },
    web, db, check,
  ];
});

const testBlocks = computed(() => [
  { w: 'browser', t: tr('Open the site and sign in with a company user (never the SuperAdmin)', 'Abrir el sitio y entrar con un usuario de la compañía (nunca el SuperAdmin)'),
    h: tr('Only the satellite\'s modules must show; no 2-step code.', 'Deben verse solo los módulos del satélite; sin código de 2 pasos.'), c: `start http://${host.value}` },
  { w: 'psa', t: tr('Save a test record (e.g. a customer "Prueba Satélite"), then sync now', 'Grabar algo de prueba (p. ej. un cliente "Prueba Satélite") y sincronizar ya'),
    h: tr('Then check below, in Latest syncs, that it arrived (Received > 0).', 'Luego revisar abajo, en Últimas sincronizaciones, que llegó (Recibidos > 0).'),
    c: `schtasks /Run /TN "Murano sincronizar"\nStart-Sleep 30; Get-Content "${folder.value}\\storage\\logs\\sync.log" -Tail 5` },
  { w: 'psa', t: tr('Restart the PC and open the site WITHOUT opening anything', 'Reiniciar la PC y abrir el sitio SIN abrir nada'),
    h: tr('Web server and database must start by themselves; the desktop icon opens it.', 'El servidor web y la base deben arrancar solos; el icono del escritorio lo abre.'), c: 'Restart-Computer' },
  { w: 'browser', t: tr('From another PC of the network', 'Desde otra PC de la red'), h: tr('Its hosts file needs the server line (step 1.3).', 'Su archivo hosts necesita la línea del servidor (paso 1.3).'), c: `start http://${host.value}` },
]);

// Every dev PC's key (config/satellite/support_keys.pub), not one PC's: Jarvis may work from any of them.
const supportKeys = computed(() => (data.value?.support_keys || []).map(k => '"' + k + '"').join(','));
const rescueBlocks = computed(() => {
  const f = folder.value;
  const flags = JSON.stringify(data.value?.satellite_flags || {});
  const cid = props.companyId;
  return [
    { w: 'psa', t: tr('"php is not recognized"', '"php no se reconoce"'), h: tr('Use the full path, or redo the PATH step and open a NEW window.', 'Usar la ruta completa, o repetir el paso del PATH y abrir una ventana NUEVA.'),
      c: `& "${stack.value === 'xampp' ? 'C:\\xampp\\php' : stack.value === 'iis' ? 'C:\\PHP' : 'C:\\wamp64\\bin\\php\\php8.x'}\\php.exe" -v` },
    { w: 'psa', t: tr('Sync refused 401 (wrong clock) / 405 (http address)', 'Sincronización rechazada 401 (reloj mal) / 405 (dirección http)'),
      c: `w32tm /resync /force; Get-Date\ncd "${f}"; Select-String .env -Pattern SATELLITE_CENTRAL\nphp artisan satellite:sync` },
    { w: 'psa', t: tr('Shows every module / the Turismo boards (the keys are missing)', 'Muestra todos los módulos / tableros de Turismo (faltan las llaves)'),
      h: tr('Then sign out, Ctrl+Shift+Del (cached files) and sign in again.', 'Luego cerrar sesión, Ctrl+Shift+Supr (archivos en caché) y volver a entrar.'),
      c: `cd "${f}"; Get-ChildItem storage\\oauth-*.key\nphp artisan satellite:install\nphp artisan optimize:clear` },
    { w: 'heidi', t: tr('Only the satellite\'s modules (HeidiSQL, satellite database)', 'Solo los módulos del satélite (HeidiSQL, base del satélite)'), c: `UPDATE settings SET module_flags='${flags}';` },
    { w: 'heidi', t: tr('Asks for the 2-step code (HeidiSQL, satellite database)', 'Pide el código de 2 pasos (HeidiSQL, base del satélite)'),
      c: `UPDATE users SET two_factor_ip=0, two_factor_email=0, failed_logins=0, locked_until=NULL WHERE company_id=${cid};\nUPDATE settings SET security_2fa_types='[]' WHERE company_id=${cid};` },
    { w: 'psa', t: tr('The page does not open: web server, port 80, logs', 'La página no abre: servidor web, puerto 80, registros'),
      c: `netstat -ano | findstr ":80 "\nGet-Service *apache*, *wamp*, W3SVC, MariaDB, mysql -ErrorAction SilentlyContinue\nGet-Content "${f}\\storage\\logs\\laravel-$(Get-Date -Format yyyy-MM-dd).log" -Tail 40` },
    { w: 'psa', t: tr('The hourly sync: is it there, when did it run', 'La sincronización por hora: si existe, cuándo corrió'),
      c: `schtasks /Query /TN "Murano sincronizar" /V /FO LIST | Select-String "Hora|Time|Resultado|Result"\nGet-Content "${f}\\storage\\logs\\sync.log" -Tail 10` },
  ];
});

// Step 4: Tailscale + SSH, once per satellite. Every dev PC's key (config/satellite/support_keys.pub) goes in.
const tsBlocks = computed(() => [
  { w: 'psa', t: tr('Tailscale: install, sign in with KcolTech\'s account, stay on with nobody signed in', 'Tailscale: instalar, entrar con la cuenta de KcolTech, que quede activo aunque nadie inicie sesión'),
    // Auth key, not a browser login (2026-12-09: the account asks for the phone's 2-step check and the script stopped there).
    h: tr('First, in Tailscale\'s panel: Settings → Keys → Generate auth key -- NOT reusable, Pre-approved, Tags: tag:satellite, expires in 1 day. Paste it in place of tskey-auth-PEGAR-AQUI: no sign-in or phone check, and the PC joins already marked as satellite. The last two lines give the IP and the user to save in 4.2.', 'Antes, en el panel de Tailscale: Settings → Keys → Generate auth key -- NO reutilizable, Pre-approved, Tags: tag:satellite, vence en 1 día. Pegarla en lugar de tskey-auth-PEGAR-AQUI: sin iniciar sesión ni validar con el celular, y la PC entra ya marcada como satélite. Las dos últimas líneas dan la IP y el usuario para guardar en 4.2.'),
    c: 'winget install --id Tailscale.Tailscale -e --accept-source-agreements --accept-package-agreements\n& "C:\\Program Files\\Tailscale\\tailscale.exe" up --unattended --authkey=tskey-auth-PEGAR-AQUI\n& "C:\\Program Files\\Tailscale\\tailscale.exe" ip -4\nwhoami' },
  { w: 'psa', t: tr('SSH only from Tailscale, with the dev PCs\' keys', 'SSH solo desde Tailscale, con las llaves de las PCs de dev'),
    h: tr('OpenSSH by winget (Add-WindowsCapability can hang for minutes); the service is registered if winget leaves it out. Last line: sshd Running. To cut the access: remove the PC in Tailscale\'s panel, or Stop-Service sshd.', 'OpenSSH por winget (Add-WindowsCapability puede trabarse minutos); el servicio se registra si winget no lo deja. Última línea: sshd Running. Para cortar el acceso: quitar la PC en el panel de Tailscale, o Stop-Service sshd.'),
    c: 'winget install --id Microsoft.OpenSSH.Preview -e --accept-source-agreements --accept-package-agreements\n$d = (Get-ChildItem "C:\\Program Files" -Filter "OpenSSH*" -Directory | Select-Object -First 1).FullName; $d\nif (-not (Get-Service sshd -ErrorAction SilentlyContinue)) { if (Test-Path "$d\\install-sshd.ps1") { powershell -ExecutionPolicy Bypass -File "$d\\install-sshd.ps1" } else { New-Service -Name sshd -DisplayName "OpenSSH SSH Server" -BinaryPathName "`"$d\\sshd.exe`"" -StartupType Automatic } }\nNew-Item -ItemType Directory -Force C:\\ProgramData\\ssh | Out-Null; & "$d\\ssh-keygen.exe" -A\nSet-Service sshd -StartupType Automatic; Start-Service sshd\nGet-NetFirewallRule -Name *OpenSSH* -ErrorAction SilentlyContinue | Disable-NetFirewallRule\nNew-NetFirewallRule -Name "SSH-Tailscale" -DisplayName "SSH solo Tailscale" -Direction Inbound -Protocol TCP -LocalPort 22 -RemoteAddress 100.64.0.0/10 -Action Allow\nSet-Content -Path C:\\ProgramData\\ssh\\administrators_authorized_keys -Value @(' + supportKeys.value + ')\nicacls C:\\ProgramData\\ssh\\administrators_authorized_keys /inheritance:r /grant "*S-1-5-32-544:F" /grant "*S-1-5-18:F"\nNew-ItemProperty -Path "HKLM:\\SOFTWARE\\OpenSSH" -Name DefaultShell -Value "C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe" -PropertyType String -Force\nRestart-Service sshd\nGet-Service sshd' },
]);
const sshLine = computed(() => `ssh -i ~/.ssh/id_ed25519_satellites ${c.value.ts_user || '<usuario>'}@${c.value.ts_ip || '100.x.x.x'} "hostname; whoami; Get-Service sshd, Tailscale | Select Name, Status"`);

function fill(d) {
  data.value = d;
  const s = d.satellite || {};
  const st = s.setup || {};
  if (st.stack && STACKS.some(x => x.key === st.stack)) stack.value = st.stack;
  let h0 = '';
  try { h0 = s.local_url ? new URL(s.local_url).hostname : ''; } catch (e) { h0 = ''; }
  c.value = {
    host: st.host || h0, ip: st.ip || '', folder: st.folder || '', db_mode: st.db_mode || 'mariadb', ts_ip: st.ts_ip || '', ts_user: st.ts_user || '',
    db_host: s.db_host || '127.0.0.1', db_port: s.db_port || 3306, db_name: s.db_name || '', db_user: s.db_user || '', db_pass: s.db_pass || '', root_pass: s.root_pass || '',
  };
}
async function load() {
  if (!props.companyId) return;
  loading.value = true;
  try { fill(await http.get(`company/${props.companyId}/satellite`)); } catch (e) { message.error(e?.data?.message || 'Error'); } finally { loading.value = false; }
}
async function save() {
  const v = c.value;
  if (!v.db_name || !v.db_user) { message.warning(tr('Fill in database and user.', 'Complete base de datos y usuario.')); return; }
  saving.value = true;
  try {
    fill(await http.post(`company/${props.companyId}/satellite`, {
      name: sat.value?.name || props.companyName, local_url: `http://${host.value}`,
      db_host: v.db_host || '127.0.0.1', db_port: v.db_port || 3306, db_name: v.db_name, db_user: v.db_user, db_pass: v.db_pass || null, root_pass: v.root_pass || null,
      setup: { stack: stack.value, host: host.value, ip: v.ip, folder: v.folder, db_mode: v.db_mode, ts_ip: (v.ts_ip || '').trim(), ts_user: (v.ts_user || '').trim() },
    }));
    message.success(tr('Saved', 'Guardado'));
  } catch (e) { message.error(e?.data?.message || 'Error'); } finally { saving.value = false; }
}
async function download(kind) {
  dl.value = kind;
  const name = kind === 'package' ? `murano-local-${slug.value}.zip` : `${c.value.db_name || 'murano'}.sql.gz`;
  try { await http.download(`company/${props.companyId}/satellite/${kind}`, name); } catch (e) { message.error(e?.data?.message || 'Error'); } finally { dl.value = ''; }
}
async function makeHash() {
  if (!rescueUser.value || (rescuePass.value || '').length < 8) { message.warning(tr('Username and a password of 8+ characters.', 'Usuario y una clave de 8 o más caracteres.')); return; }
  hashing.value = true;
  try {
    const r = await http.post(`company/${props.companyId}/satellite/hash`, { password: rescuePass.value });
    passSql.value = `UPDATE users SET password='${r.hash}', failed_logins=0, locked_until=NULL, must_change_password=0, password_changed_at=NOW() WHERE username='${rescueUser.value.replace(/'/g, "''")}';`;
    rescuePass.value = '';
  } catch (e) { message.error(e?.data?.message || 'Error'); } finally { hashing.value = false; }
}
watch(() => [props.open, props.companyId], ([o]) => { if (o) { passSql.value = ''; step.value = 's1'; load(); } }, { immediate: true });
watch(stack, s => { if (s === 'iis' && c.value.db_mode === 'bundled') c.value.db_mode = 'mariadb'; });
</script>

<style scoped>
.ts-note { margin-bottom: 10px; }
.ts-form { max-width: 520px; }
.satw-body { font-size: 13px; max-height: 68vh; overflow-y: auto; padding-right: 6px; }
.muted { color: #8c8c8c; }
.hint { color: #8c8c8c; font-size: 12px; margin: 2px 0 8px; }
.dl { margin: 0 0 6px; padding-left: 22px; }
.dl li { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.stackbar { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; white-space: nowrap; overflow: hidden; }
.howto { background: #f0f5ff; border-radius: 6px; padding: 6px 10px; margin: 0 0 10px; font-size: 12px; line-height: 1.5; }
.grid { display: grid; grid-template-columns: 170px 1fr; gap: 6px 10px; align-items: center; max-width: 620px; margin-bottom: 8px; }
.grid label { white-space: nowrap; color: #434343; }
.row2 { display: flex; gap: 6px; }
.btns { display: flex; gap: 8px; align-items: center; margin: 4px 0 10px; }
.satw-body :deep(.cb) { border: 1px solid #e5e7eb; border-radius: 6px; margin: 6px 0 10px; overflow: hidden; }
.satw-body :deep(.cb-h) { display: flex; align-items: center; gap: 8px; padding: 4px 10px; background: #f5f7fa; }
.satw-body :deep(.cb-t) { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1; }
.satw-body :deep(.cb-copy) { white-space: nowrap; }
.satw-body :deep(.cb-w) { white-space: nowrap; font-size: 11px; font-weight: 600; padding: 1px 8px; border-radius: 10px; background: #e6f4ff; color: #0958d9; }
.satw-body :deep(.cb-w-psa) { background: #fff1f0; color: #cf1322; }
.satw-body :deep(.cb-w-heidi) { background: #f6ffed; color: #389e0d; }
.satw-body :deep(.cb-w-notepad) { background: #fffbe6; color: #ad6800; }
.satw-body :deep(.cb-hint) { padding: 4px 10px 0; color: #8c8c8c; font-size: 12px; }
.satw-body :deep(pre) { margin: 0; padding: 8px 10px; background: #0f172a; color: #e2e8f0; font-size: 12px; line-height: 1.45; white-space: pre; overflow-x: auto; }
</style>
