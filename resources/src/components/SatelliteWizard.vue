<template>
  <!-- SATÉLITE (Companies, SuperAdmin, user's request 2026-12-09): the whole installation of a company's local server in
       one place -- downloads in install order, web server / PHP / hosts files, database, the satellite package, the
       commands one after the other, and the rescue commands that were needed at HORDEX. -->
  <a-modal :open="open" :title="title" width="980px" :footer="null" class="satw" @cancel="$emit('update:open', false)">
    <a-spin :spinning="loading">
      <a-tabs v-model:activeKey="stack" size="small">
        <a-tab-pane v-for="s in STACKS" :key="s.key" :tab="s.label" />
        <a-tab-pane key="status" :tab="tr('Status and syncs', 'Estado y sincronizaciones')" />
      </a-tabs>

      <CompanySatellite v-if="stack === 'status'" :company-id="companyId" />

      <div v-else class="satw-body">
        <!-- 1. Downloads, in install order -->
        <h3 class="sec-h">1. {{ tr('Downloads (install in this order)', 'Descargas (instalar en este orden)') }}</h3>
        <ol class="dl">
          <li v-for="d in downloads" :key="d.file">
            <a :href="d.url" target="_blank" rel="noopener">{{ d.label }}</a>
            <span class="muted"> · {{ d.note }}</span>
          </li>
        </ol>

        <!-- 2. Web server -->
        <h3 class="sec-h">2. {{ tr('Web server (already installed)', 'Servidor web (ya instalado)') }}</h3>
        <div class="grid">
          <label>{{ tr('Site name', 'Nombre del sitio') }}</label><a-input v-model:value="c.host" size="small" placeholder="hordex.local" />
          <label>{{ tr('Server IP (network)', 'IP del servidor (red)') }}</label><a-input v-model:value="c.ip" size="small" placeholder="192.168.1.10" />
          <label>{{ tr('Murano folder', 'Carpeta de Murano') }}</label><a-input v-model:value="c.folder" size="small" :placeholder="defFolder" />
        </div>
        <CodeBox v-for="b in webBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" />

        <!-- 3. Database -->
        <h3 class="sec-h">3. {{ tr('Database', 'Base de datos') }}</h3>
        <a-radio-group v-model:value="c.db_mode" size="small" style="margin-bottom: 8px">
          <a-radio v-if="stack !== 'iis'" value="bundled">{{ tr(`The MySQL / MariaDB that ${stackLabel} brings`, `El MySQL / MariaDB que trae ${stackLabel}`) }}</a-radio>
          <a-radio value="mariadb">{{ tr('MariaDB 11.8 apart (recommended)', 'MariaDB 11.8 aparte (recomendado)') }}</a-radio>
        </a-radio-group>
        <div class="hint">
          <a :href="base + '/mariadb-11.8.6-winx64.msi'" target="_blank" rel="noopener">{{ tr('Download MariaDB 11.8', 'Descargar MariaDB 11.8') }}</a>
          · {{ tr('With MariaDB apart, never start the MySQL of the package: both use port 3306.', 'Con MariaDB aparte, nunca arrancar el MySQL del paquete: los dos usan el puerto 3306.') }}
        </div>
        <div class="grid">
          <label>{{ tr('DB server IP', 'IP del servidor de BD') }}</label><a-input v-model:value="c.db_host" size="small" placeholder="127.0.0.1" />
          <label>{{ tr('Port', 'Puerto') }}</label><a-input-number v-model:value="c.db_port" size="small" :min="1" :max="65535" />
          <label>{{ tr('Database', 'Base de datos') }}</label><a-input v-model:value="c.db_name" size="small" placeholder="kthordexdb" />
          <label>{{ tr('User', 'Usuario') }}</label><a-input v-model:value="c.db_user" size="small" placeholder="kthordexusr" />
          <label>{{ tr('User password', 'Clave del usuario') }}</label>
          <a-input-password v-model:value="c.db_pass" size="small" :placeholder="hasPass ? tr('(saved, empty = keep it)', '(guardada, vacía = se mantiene)') : ''" />
          <label>{{ tr('Root password', 'Clave de root') }}</label>
          <a-input-password v-model:value="c.root_pass" size="small" :placeholder="tr('only for the commands, never saved', 'solo para los comandos, no se guarda')" />
        </div>
        <div class="btns">
          <a-button type="primary" size="small" :loading="saving" @click="save">{{ tr('Save these data', 'Guardar estos datos') }}</a-button>
          <span class="muted">{{ tr('They go into the package\'s .env: save BEFORE downloading it.', 'Van al .env del paquete: guardar ANTES de descargarlo.') }}</span>
        </div>
        <CodeBox v-for="b in dbBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" />

        <!-- 4. Package + database to restore -->
        <h3 class="sec-h">4. {{ tr('Murano package and the database to restore', 'Paquete de Murano y la base a restaurar') }}</h3>
        <div class="hint">{{ tr('The database is only right AFTER activating the satellite (tab Status): from then on the company saves only on its PC.', 'La base solo sirve DESPUÉS de activar el satélite (pestaña Estado): desde ese momento la compañía graba solo en su PC.') }}</div>
        <div class="btns">
          <a-button size="small" :loading="dl === 'package'" @click="download('package')">{{ tr('Download package (.zip)', 'Descargar paquete (.zip)') }}</a-button>
          <a-popconfirm :title="tr('A new database starts the satellite over. Continue?', 'Una base nueva reinicia el satélite. ¿Continuar?')" @confirm="download('database')">
            <a-button size="small" :loading="dl === 'database'">{{ tr('Download database (.sql.gz)', 'Descargar base de datos (.sql.gz)') }}</a-button>
          </a-popconfirm>
        </div>
        <CodeBox v-for="b in restoreBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" />

        <!-- 5. Commands on the PC, one after the other -->
        <h3 class="sec-h">5. {{ tr('Commands on the PC, in order', 'Comandos en la PC, en orden') }}</h3>
        <CodeBox v-for="(b, i) in runBlocks" :key="b.t" :title="`${i + 1}. ${b.t}`" :code="b.c" :hint="b.h" />

        <!-- 6. Rescue -->
        <h3 class="sec-h">6. {{ tr('Rescue commands', 'Comandos de rescate') }}</h3>
        <div class="grid">
          <label>{{ tr('Reset a login', 'Reiniciar un login') }}</label>
          <div class="row2">
            <a-input v-model:value="rescueUser" size="small" :placeholder="tr('username', 'usuario')" style="width: 160px" />
            <a-input-password v-model:value="rescuePass" size="small" :placeholder="tr('new password', 'clave nueva')" style="width: 180px" />
            <a-button size="small" :loading="hashing" @click="makeHash">{{ tr('Make the SQL', 'Armar el SQL') }}</a-button>
          </div>
        </div>
        <CodeBox v-if="passSql" :title="tr('Password reset (HeidiSQL, the satellite database)', 'Reinicio de clave (HeidiSQL, base del satélite)')" :code="passSql" />
        <CodeBox v-for="b in rescueBlocks" :key="b.t" :title="b.t" :code="b.c" :hint="b.h" />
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
  h('div', { class: 'cb-h' }, [h('span', { class: 'cb-t' }, p.title), h('a', { class: 'cb-copy', onClick: () => copy(p.code) }, tr('Copy', 'Copiar'))]),
  p.hint ? h('div', { class: 'cb-hint' }, p.hint) : null,
  h('pre', p.code),
]);
CodeBox.props = ['title', 'code', 'hint'];
function copy(t) {
  navigator.clipboard?.writeText(t).then(() => message.success(tr('Copied', 'Copiado'), 1), () => message.error('No se pudo copiar'));
}

const STACKS = [{ key: 'xampp', label: 'XAMPP' }, { key: 'wamp', label: 'WAMP' }, { key: 'iis', label: 'IIS' }];
const loading = ref(false);
const saving = ref(false);
const dl = ref('');
const data = ref(null);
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

const downloads = computed(() => {
  const b = base.value;
  const d = (file, label, note) => ({ file, url: `${b}/${file}`, label, note });
  const heidi = d('HeidiSQL_12.22.0.7382_Setup.exe', 'HeidiSQL 12.22', tr('to restore and check the database', 'para restaurar y revisar la base'));
  const maria = d('mariadb-11.8.6-winx64.msi', 'MariaDB 11.8', tr('only with "MariaDB apart": service on, port 3306', 'solo con "MariaDB aparte": como servicio, puerto 3306'));
  if (stack.value === 'wamp') {
    const vc = ['2010_sp1', '2012_upd4', '2013_upd5', 'V14'];
    return [
      ...vc.map(v => d(`wamp/vcredist_${v}_x86.exe`, `Visual C++ ${v} x86`, tr('first all x86', 'primero todos los x86'))),
      ...vc.map(v => d(`wamp/vcredist_${v}_x64.exe`, `Visual C++ ${v} x64`, tr('then all x64', 'luego todos los x64'))),
      d('wamp/wampserver3.4.3_x64.exe', 'WampServer 3.4.3 x64', tr('in C:\\wamp64', 'en C:\\wamp64')),
      ...(c.value.db_mode === 'mariadb' ? [maria] : []), heidi,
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
    ...(c.value.db_mode === 'mariadb' ? [maria] : []), heidi,
    d('xampp-arranque-automatico.bat', tr('Auto-start script', 'Script de arranque automático'), tr('last: Apache (and its MySQL) as services', 'al final: Apache (y su MySQL) como servicios')),
  ];
});

const webBlocks = computed(() => {
  const pub = fwd(folder.value) + '/public';
  const hosts = { t: tr('hosts file (as administrator: C:\\Windows\\System32\\drivers\\etc\\hosts)', 'Archivo hosts (como administrador: C:\\Windows\\System32\\drivers\\etc\\hosts)'),
    c: `# en el servidor\n127.0.0.1  ${host.value}\n# en las otras PCs de la red\n${ip.value}  ${host.value}` };
  const fw = { t: tr('Let the other PCs of the network in (PowerShell as administrator)', 'Dejar entrar a las otras PCs de la red (PowerShell como administrador)'),
    c: 'New-NetFirewallRule -Name "Murano-HTTP" -DisplayName "Murano HTTP (red local)" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Private,Domain' };
  const ini = { t: tr('php.ini: these lines without ";" at the start', 'php.ini: estas líneas sin ";" al inicio'),
    h: tr('Then restart the web server.', 'Después reiniciar el servidor web.'),
    c: 'extension=curl\nextension=fileinfo\nextension=gd\nextension=mbstring\nextension=openssl\nextension=pdo_mysql\nextension=zip\nmemory_limit=512M\nupload_max_filesize=100M\npost_max_size=110M' };
  if (stack.value === 'iis') {
    return [
      { t: tr('Turn IIS + CGI on (PowerShell as administrator)', 'Activar IIS + CGI (PowerShell como administrador)'),
        c: 'Enable-WindowsOptionalFeature -Online -All -FeatureName IIS-WebServerRole,IIS-WebServer,IIS-CGI,IIS-DefaultDocument,IIS-StaticContent,IIS-HttpErrors,IIS-ManagementConsole' },
      { t: tr('PHP in IIS (after unzipping PHP in C:\\PHP and copying php.ini-production to php.ini)', 'PHP en IIS (después de descomprimir PHP en C:\\PHP y copiar php.ini-production a php.ini)'),
        c: `& $env:windir\\system32\\inetsrv\\appcmd.exe set config /section:system.webServer/fastCgi /+"[fullPath='C:\\PHP\\php-cgi.exe']"\n& $env:windir\\system32\\inetsrv\\appcmd.exe set config /section:system.webServer/handlers /+"[name='PHP_via_FastCGI',path='*.php',verb='*',modules='FastCgiModule',scriptProcessor='C:\\PHP\\php-cgi.exe',resourceType='Either']"\n& $env:windir\\system32\\inetsrv\\appcmd.exe add site /name:"${host.value}" /bindings:http/*:80:${host.value} /physicalPath:"${folder.value}\\public"\nicacls "${folder.value}\\storage" /grant "IIS_IUSRS:(OI)(CI)M"\nicacls "${folder.value}\\bootstrap\\cache" /grant "IIS_IUSRS:(OI)(CI)M"` },
      { t: tr(`web.config in ${folder.value}\\public (URL Rewrite must be installed)`, `web.config en ${folder.value}\\public (con URL Rewrite instalado)`),
        c: '<?xml version="1.0" encoding="UTF-8"?>\n<configuration>\n  <system.webServer>\n    <defaultDocument><files><clear /><add value="index.php" /></files></defaultDocument>\n    <rewrite>\n      <rules>\n        <rule name="Murano" stopProcessing="true">\n          <match url="^(.*)$" />\n          <conditions>\n            <add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true" />\n            <add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true" />\n          </conditions>\n          <action type="Rewrite" url="index.php" />\n        </rule>\n      </rules>\n    </rewrite>\n  </system.webServer>\n</configuration>' },
      ini, hosts, fw,
    ];
  }
  const vfile = stack.value === 'wamp' ? 'C:\\wamp64\\bin\\apache\\apache2.4.*\\conf\\extra\\httpd-vhosts.conf' : 'C:\\xampp\\apache\\conf\\extra\\httpd-vhosts.conf';
  const iniFile = stack.value === 'wamp' ? tr('WAMP tray icon → PHP → php.ini', 'icono de WAMP → PHP → php.ini') : 'C:\\xampp\\php\\php.ini';
  return [
    { t: `vhost: ${vfile}`, h: tr('Paste it at the end and restart Apache.', 'Pegarlo al final y reiniciar Apache.'),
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
    { t: tr('Create the database and its user (HeidiSQL as root, or the line below)', 'Crear la base y su usuario (HeidiSQL como root, o la línea de abajo)'),
      h: tr('utf8mb4 / utf8mb4_unicode_ci; never utf8 or latin1 (accents, ñ and emojis break).', 'utf8mb4 / utf8mb4_unicode_ci; nunca utf8 ni latin1 (se dañan acentos, ñ y emojis).'),
      c: `CREATE DATABASE IF NOT EXISTS \`${db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER IF NOT EXISTS '${u}'@'localhost' IDENTIFIED BY '${p}';\nCREATE USER IF NOT EXISTS '${u}'@'127.0.0.1' IDENTIFIED BY '${p}';\nGRANT ALL PRIVILEGES ON \`${db}\`.* TO '${u}'@'localhost';\nGRANT ALL PRIVILEGES ON \`${db}\`.* TO '${u}'@'127.0.0.1';\nFLUSH PRIVILEGES;` },
    ...(c.value.db_mode === 'bundled' ? [{ t: tr('Root of the bundled MySQL has no password: give it one', 'El root del MySQL del paquete viene sin clave: ponerle una'),
      c: `ALTER USER 'root'@'localhost' IDENTIFIED BY '${root}';` }] : []),
    { t: tr('Check that the user gets in (PowerShell)', 'Comprobar que el usuario entra (PowerShell)'),
      c: `& ${mysqlExe.value} -h ${c.value.db_host || '127.0.0.1'} -P ${c.value.db_port || 3306} -u ${u} -p ${db} -e "SELECT DATABASE(), VERSION();"` },
  ];
});

const restoreBlocks = computed(() => {
  const u = c.value.db_user || 'muranousr';
  const db = c.value.db_name || 'murano_local';
  return [
    { t: tr('Restore the .sql.gz (PowerShell, in the folder where it was downloaded)', 'Restaurar el .sql.gz (PowerShell, en la carpeta donde se descargó)'),
      h: tr('Or: unzip it (right click → Extract all / 7-Zip) and in HeidiSQL → File → Run SQL file.', 'O: descomprimirlo (clic derecho → Extraer todo / 7-Zip) y en HeidiSQL → Archivo → Ejecutar archivo SQL.'),
      c: `$gz = (Get-ChildItem *.sql.gz | Sort-Object LastWriteTime -Descending | Select-Object -First 1).FullName\n$sql = $gz -replace '\\.gz$',''\n$in = [IO.File]::OpenRead($gz); $z = New-Object IO.Compression.GzipStream($in, [IO.Compression.CompressionMode]::Decompress); $out = [IO.File]::Create($sql); $z.CopyTo($out); $out.Close(); $z.Close(); $in.Close()\ncmd /c "${mysqlExe.value.replace(/^\((.*)\)\.FullName \+ "(.*)"$/, '$1$2')} --default-character-set=utf8mb4 -u ${u} -p ${db} < \`"$sql\`""` },
    { t: tr('Unzip the package', 'Descomprimir el paquete'), c: `Expand-Archive -Path .\\murano-local-*.zip -DestinationPath "${folder.value}" -Force` },
  ];
});

const runBlocks = computed(() => {
  const phpLine = stack.value === 'wamp' ? `$php = ${phpDir.value}` : `$php = '${phpDir.value}'`;
  const auto = {
    xampp: { t: tr('Apache (and its MySQL) start with the PC: right click → Run as administrator', 'Apache (y su MySQL) arrancan con la PC: clic derecho → Ejecutar como administrador'), c: 'xampp-arranque-automatico.bat' },
    wamp: { t: tr('WAMP\'s services start with the PC (as administrator)', 'Los servicios de WAMP arrancan con la PC (como administrador)'), c: 'sc.exe config wampapache64 start= auto\nsc.exe config wampmariadb64 start= auto\nsc.exe config wampmysqld64 start= auto' },
    iis: { t: tr('IIS starts with the PC (as administrator)', 'IIS arranca con la PC (como administrador)'), c: 'sc.exe config W3SVC start= auto\nsc.exe config MariaDB start= auto' },
  }[stack.value];
  return [
    { t: tr('Lima time, automatic (as administrator) -- a wrong clock = sync refused (401)', 'Hora de Lima, automática (como administrador) -- reloj mal = sincronización rechazada (401)'),
      c: 'tzutil /s "SA Pacific Standard Time"\nSet-Service w32time -StartupType Automatic; Start-Service w32time\nw32tm /resync /force\nGet-Date' },
    { t: tr('PHP in the Windows PATH (as administrator), then CLOSE the window', 'PHP en el PATH de Windows (como administrador), luego CERRAR la ventana'),
      c: `${phpLine}\n[Environment]::SetEnvironmentVariable('Path', [Environment]::GetEnvironmentVariable('Path','Machine') + ';' + $php, 'Machine')` },
    { t: tr('NEW window: PHP answers', 'Ventana NUEVA: PHP responde'), h: tr('Must show PHP 8.2 or newer.', 'Debe mostrar PHP 8.2 o mayor.'), c: 'php -v' },
    { t: tr('The cloud address with https in the .env', 'La dirección de la nube con https en el .env'),
      c: `cd "${folder.value}"\n(Get-Content .env) -replace '^SATELLITE_CENTRAL=http://', 'SATELLITE_CENTRAL=https://' | Set-Content .env\nSelect-String -Path .env -Pattern '^(APP_URL|DB_|SATELLITE_CENTRAL)'` },
    { t: tr('Install: keys, change log, desktop icon, first sync', 'Instalar: llaves, registro de cambios, icono del escritorio, primera sincronización'),
      h: tr('Must say "Login keys created" and end without 401 / 405.', 'Debe decir "Login keys created" y terminar sin 401 / 405.'), c: `cd "${folder.value}"\nphp artisan satellite:install` },
    { t: tr('Desktop icon for every user (as administrator; older packages)', 'Icono en el escritorio de todos (como administrador; paquetes anteriores)'),
      c: `Set-Content -Path "C:\\Users\\Public\\Desktop\\Murano ${props.companyName}.url" -Value "[InternetShortcut]\`r\`nURL=http://${host.value}/\`r\`nIconFile=${folder.value}\\public\\favicon.ico\`r\`nIconIndex=0"` },
    { t: tr('Sync every hour (as administrator) and try it now', 'Sincronizar cada hora (como administrador) y probarla ya'),
      h: tr('10 days without syncing and the system stops.', '10 días sin sincronizar y el sistema se detiene.'),
      c: `schtasks /Create /TN "Murano sincronizar" /TR "${folder.value}\\sincronizar.bat" /SC HOURLY /RU SYSTEM /RL HIGHEST /F\nschtasks /Run /TN "Murano sincronizar"\nStart-Sleep 30; Get-Content "${folder.value}\\storage\\logs\\sync.log" -Tail 5` },
    auto,
    { t: tr('Test', 'Probar'), h: tr('Open it, sign in with a company user (not the SuperAdmin), save a test record, run the sync and check it in Status.', 'Abrirlo, entrar con un usuario de la compañía (no el SuperAdmin), grabar algo de prueba, sincronizar y revisarlo en Estado.'),
      c: `start http://${host.value}` },
  ];
});

const rescueBlocks = computed(() => {
  const f = folder.value;
  const flags = JSON.stringify(data.value?.satellite_flags || {});
  const cid = props.companyId;
  return [
    { t: tr('"php is not recognized"', '"php no se reconoce"'), h: tr('Use the full path, or redo the PATH step and open a NEW window.', 'Usar la ruta completa, o repetir el paso del PATH y abrir una ventana NUEVA.'),
      c: `& "${stack.value === 'xampp' ? 'C:\\xampp\\php' : stack.value === 'iis' ? 'C:\\PHP' : 'C:\\wamp64\\bin\\php\\php8.x'}\\php.exe" -v` },
    { t: tr('Sync refused 401 (wrong clock) / 405 (http address)', 'Sincronización rechazada 401 (reloj mal) / 405 (dirección http)'),
      c: `w32tm /resync /force; Get-Date\ncd "${f}"; Select-String .env -Pattern SATELLITE_CENTRAL\nphp artisan satellite:sync` },
    { t: tr('Shows every module / the Turismo boards (the keys are missing)', 'Muestra todos los módulos / tableros de Turismo (faltan las llaves)'),
      h: tr('Then sign out, Ctrl+Shift+Del (cached files) and sign in again.', 'Luego cerrar sesión, Ctrl+Shift+Supr (archivos en caché) y volver a entrar.'),
      c: `cd "${f}"; Get-ChildItem storage\\oauth-*.key\nphp artisan satellite:install\nphp artisan optimize:clear` },
    { t: tr('Only the satellite\'s modules (HeidiSQL, satellite database)', 'Solo los módulos del satélite (HeidiSQL, base del satélite)'), c: `UPDATE settings SET module_flags='${flags}';` },
    { t: tr('Asks for the 2-step code (HeidiSQL, satellite database)', 'Pide el código de 2 pasos (HeidiSQL, base del satélite)'),
      c: `UPDATE users SET two_factor_ip=0, two_factor_email=0, failed_logins=0, locked_until=NULL WHERE company_id=${cid};\nUPDATE settings SET security_2fa_types='[]' WHERE company_id=${cid};` },
    { t: tr('The page does not open: web server, port 80, logs', 'La página no abre: servidor web, puerto 80, registros'),
      c: `netstat -ano | findstr ":80 "\nGet-Service *apache*, *wamp*, W3SVC, MariaDB, mysql -ErrorAction SilentlyContinue\nGet-Content "${f}\\storage\\logs\\laravel-$(Get-Date -Format yyyy-MM-dd).log" -Tail 40` },
    { t: tr('The hourly sync: is it there, when did it run', 'La sincronización por hora: si existe, cuándo corrió'),
      c: `schtasks /Query /TN "Murano sincronizar" /V /FO LIST | Select-String "Hora|Time|Resultado|Result"\nGet-Content "${f}\\storage\\logs\\sync.log" -Tail 10` },
    { t: tr('Remote support for Jarvis (Tailscale + SSH, as administrator, with the client\'s OK)', 'Soporte remoto para Jarvis (Tailscale + SSH, como administrador, con el OK del cliente)'),
      h: tr('First install Tailscale (tailscale.com/download/windows) with KcolTech\'s account; send the 100.x IP and the Windows user.', 'Primero instalar Tailscale (tailscale.com/download/windows) con la cuenta de KcolTech; enviar la IP 100.x y el usuario de Windows.'),
      c: 'Add-WindowsCapability -Online -Name OpenSSH.Server~~~~0.0.1.0\nSet-Service sshd -StartupType Automatic; Start-Service sshd\nGet-NetFirewallRule -Name *OpenSSH* -ErrorAction SilentlyContinue | Disable-NetFirewallRule\nNew-NetFirewallRule -Name "SSH-Tailscale" -DisplayName "SSH solo Tailscale" -Direction Inbound -Protocol TCP -LocalPort 22 -RemoteAddress 100.64.0.0/10 -Action Allow\nSet-Content -Path C:\\ProgramData\\ssh\\administrators_authorized_keys -Value "ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIN/rhPHOnv9ftnnyEFkPs13RxYvtP+dNBpKxFXdqfG5B kcoltech-jarvis-satellites"\nicacls C:\\ProgramData\\ssh\\administrators_authorized_keys /inheritance:r /grant "Administrators:F" /grant "SYSTEM:F"\nRestart-Service sshd' },
  ];
});

function fill(d) {
  data.value = d;
  const s = d.satellite || {};
  const st = s.setup || {};
  if (st.stack && STACKS.some(x => x.key === st.stack)) stack.value = st.stack;
  let h0 = '';
  try { h0 = s.local_url ? new URL(s.local_url).hostname : ''; } catch (e) { h0 = ''; }
  c.value = {
    host: st.host || h0, ip: st.ip || '', folder: st.folder || '', db_mode: st.db_mode || 'mariadb',
    db_host: s.db_host || '127.0.0.1', db_port: s.db_port || 3306, db_name: s.db_name || '', db_user: s.db_user || '', db_pass: '', root_pass: '',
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
    const keep = c.value.root_pass;
    fill(await http.post(`company/${props.companyId}/satellite`, {
      name: sat.value?.name || props.companyName, local_url: `http://${host.value}`,
      db_host: v.db_host || '127.0.0.1', db_port: v.db_port || 3306, db_name: v.db_name, db_user: v.db_user, db_pass: v.db_pass || null,
      setup: { stack: stack.value === 'status' ? 'xampp' : stack.value, host: host.value, ip: v.ip, folder: v.folder, db_mode: v.db_mode },
    }));
    c.value.root_pass = keep;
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
watch(() => [props.open, props.companyId], ([o]) => { if (o) { passSql.value = ''; load(); } }, { immediate: true });
watch(stack, s => { if (s === 'iis' && c.value.db_mode === 'bundled') c.value.db_mode = 'mariadb'; });
</script>

<style scoped>
.satw-body { font-size: 13px; max-height: 68vh; overflow-y: auto; padding-right: 6px; }
.muted { color: #8c8c8c; }
.hint { color: #8c8c8c; font-size: 12px; margin: 2px 0 8px; }
.dl { margin: 0 0 6px; padding-left: 22px; }
.dl li { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.grid { display: grid; grid-template-columns: 170px 1fr; gap: 6px 10px; align-items: center; max-width: 620px; margin-bottom: 8px; }
.grid label { white-space: nowrap; color: #434343; }
.row2 { display: flex; gap: 6px; }
.btns { display: flex; gap: 8px; align-items: center; margin: 4px 0 10px; }
.satw-body :deep(.cb) { border: 1px solid #e5e7eb; border-radius: 6px; margin: 6px 0 10px; overflow: hidden; }
.satw-body :deep(.cb-h) { display: flex; align-items: center; gap: 8px; padding: 4px 10px; background: #f5f7fa; }
.satw-body :deep(.cb-t) { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1; }
.satw-body :deep(.cb-copy) { white-space: nowrap; }
.satw-body :deep(.cb-hint) { padding: 4px 10px 0; color: #8c8c8c; font-size: 12px; }
.satw-body :deep(pre) { margin: 0; padding: 8px 10px; background: #0f172a; color: #e2e8f0; font-size: 12px; line-height: 1.45; white-space: pre; overflow-x: auto; }
</style>
