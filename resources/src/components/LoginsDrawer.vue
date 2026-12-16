<template>
  <!--
    Company logins (user's rule, 2026-10-25): in the profile menu, for the
    company's admin only (admin login + permission company_logins_view). Every login of the company with its
    role, what the role can do (its permissions by group) and the password
    when it is still the standard one of its type; a changed password can't
    be read back (stored hashed) and shows as "custom".
  -->
  <!-- inline (2026-12-01): the same content inside the Settings page instead of a drawer. -->
  <component :is="inline ? 'div' : Drawer" v-bind="inline ? { class: 'inline-logins' } : { open, width: '100vw', title: tx('Company logins', 'Logins de la empresa') }" @close="$emit('close')">
    <!-- By group (user, 2026-11-21): opens on the logins that run the application; staff and customers load on demand. -->
    <a-tabs v-model:activeKey="group" size="small" class="groups" @change="onGroup">
      <a-tab-pane key="access" :tab="tx('Access and roles', 'Accesos y roles') + ' (' + (counts.access ?? '…') + ')'" />
      <a-tab-pane key="staff" :tab="tx('Other staff', 'Otro personal') + ' (' + (counts.staff ?? '…') + ')'" />
      <a-tab-pane key="customers" :tab="tx('Customers', 'Clientes') + ' (' + (counts.customers ?? '…') + ')'" />
    </a-tabs>
    <div class="bar">
      <a-segmented v-if="typeOptions.length > 2" v-model:value="type" :options="typeOptions" />
      <a-input-search v-model:value="search" allow-clear :placeholder="tx('Search name, user or email', 'Buscar nombre, usuario o correo')" style="width: 210px" />
      <a-button v-if="disabledCount" :type="showDisabled ? 'primary' : 'default'" @click="showDisabled = !showDisabled; load()">
        {{ showDisabled ? tx('Hide disabled', 'Ocultar desactivados') : tx('Show disabled', 'Mostrar desactivados') }} ({{ disabledCount }})
      </a-button>
      <a-button @click="load"><template #icon><ReloadOutlined /></template></a-button>
      <!-- Columns: hide / show, and back to the standard widths (drag a header's edge to change a width). -->
      <a-dropdown :trigger="['click']">
        <a-button><template #icon><TableOutlined /></template>{{ tx('Columns', 'Columnas') }}</a-button>
        <template #overlay>
          <div class="col-pick">
            <div class="muted col-hint">{{ tx('Drag the edge of a header to change its width.', 'Arrastra el borde de un encabezado para cambiar su ancho.') }}</div>
            <a-checkbox v-for="p in colPicker" :key="p.key" :checked="p.shown" :disabled="p.locked" @change="colToggle(p.key)">{{ p.title }}</a-checkbox>
            <a-button size="small" type="link" @click="colReset">{{ tx('Standard widths and columns', 'Anchos y columnas estándar') }}</a-button>
          </div>
        </template>
      </a-dropdown>
    </div>
    <!-- Roles as buttons, like the types above (user's request, 2026-11-11). -->
    <div v-if="roleOptions.length > 1" class="bar roles">
      <a-segmented v-model:value="role" :options="roleOptions" />
    </div>
    <a-alert v-if="limited" type="warning" show-icon class="note" :message="tx('Showing the first {n} customers: use the search to find the others.', 'Se muestran los primeros {n} clientes: usa la búsqueda para encontrar a los demás.').replace('{n}', limited)" />
    <a-alert type="info" show-icon class="note"
      :message="tx('Passwords are stored encrypted: only the standard password of each type can be shown. One changed by the user shows as Custom.', 'Las contraseñas se guardan cifradas: solo se puede mostrar la contraseña estándar de cada tipo. Si el usuario la cambió, aparece como Personalizada.')" />
    <div ref="colWrap" class="col-wrap">
    <a-table class="logins-table" :data-source="rows" :columns="cols" row-key="id" @resizeColumn="onColResize" size="small" :loading="loading" :pagination="{ pageSize: 25, hideOnSinglePage: true }">
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'name'">
          <div class="oneline w-name" :title="record.name || record.username"><span class="nm">{{ record.name || record.username }}</span></div>
        </template>
        <!-- Email in its own column (user, 2026-12-09: login and email in one column looked messy). -->
        <template v-else-if="column.key === 'email'">
          <div class="oneline" :title="record.email"><span class="em">{{ record.email || '—' }}</span></div>
        </template>
        <!-- Sign in with the username (2026-11-22); the email too only where the IT Admin / SuperAdmin turned it on. -->
        <template v-else-if="column.key === 'username'">
          <div class="oneline w-user"><code class="uname" :title="record.username">{{ record.username }}</code></div>
        </template>
        <!-- The username's buttons in their own column (user, 2026-12-09: beside the text it looked untidy). -->
        <template v-else-if="column.key === 'uactions'">
          <div class="oneline">
            <a-tooltip :title="tx('Copy username', 'Copiar usuario')"><a-button type="text" size="small" @click="copy(record.username)"><template #icon><CopyOutlined /></template></a-button></a-tooltip>
            <a-tooltip v-if="data.can_email_login && canSetPw(record)" :title="tx('Rename the username', 'Renombrar el usuario')">
              <a-button type="text" size="small" @click="unOpen(record)"><template #icon><EditOutlined /></template></a-button>
            </a-tooltip>
            <!-- 2026-12-08: the role decides (Roles -> "Usuario de sistema"); read-only here. -->
            <a-tooltip v-if="record.email_login" :title="tx('System user: signs in with the username or the email', 'Usuario de sistema: entra con usuario o correo')">
              <a-tag :color="record.email_unique ? 'blue' : 'orange'" style="margin: 0">{{ tx('System', 'Sistema') }}</a-tag>
            </a-tooltip>
          </div>
        </template>
        <template v-else-if="column.key === 'type'">{{ typeLabel(record.type) }}</template>
        <template v-else-if="column.key === 'function'">
          <a-tooltip :title="(record.job ? record.job + ' — ' : '') + functionOf(record)">
            <div class="fn1"><b v-if="record.job">{{ record.job }}</b>{{ record.job ? ' · ' : '' }}{{ functionOf(record) }}</div>
          </a-tooltip>
        </template>
        <template v-else-if="column.key === 'role'">
          <a-popover v-if="record.role" :title="roleName(record)" placement="left" trigger="click" overlay-class-name="logins-pop">
            <template #content>
              <div v-if="record.role_description" class="muted" style="margin-bottom: 6px">{{ record.role_description }}</div>
              <div v-for="g in accesses(record.role_id)" :key="g.group" class="acc">
                <b>{{ g.group }}:</b> {{ g.items.join(', ') }}
              </div>
              <div v-if="!accesses(record.role_id).length" class="muted">{{ tx('No permissions.', 'Sin permisos.') }}</div>
            </template>
            <a-tag color="blue" class="role-tag">{{ roleName(record) }} · {{ (perms[record.role_id] || []).length }} <InfoCircleOutlined /></a-tag>
          </a-popover>
          <span v-else class="muted">—</span>
        </template>
        <template v-else-if="column.key === 'patients'">
          <a-tooltip v-if="record.patients && record.patients.length" :title="record.patients.join(', ')">
            <a-tag color="purple" style="cursor: help">{{ record.patients.length }}</a-tag>
          </a-tooltip>
          <span v-else-if="record.patients" class="muted">0</span>
        </template>
        <template v-else-if="column.key === 'active'">
          <a-tag :color="record.active ? 'green' : 'default'" style="margin-inline-end: 4px">{{ record.active ? tx('Active', 'Activo') : tx('Disabled', 'Desactivado') }}</a-tag>
          <a-tooltip v-if="record.portal !== null" :title="record.portal ? tx('Portal on', 'Portal activo') : tx('No portal', 'Sin portal')">
            <a-tag :color="record.portal ? 'cyan' : 'default'" style="margin-inline-end: 0">{{ record.portal ? tx('Portal', 'Portal') : tx('No portal', 'Sin portal') }}</a-tag>
          </a-tooltip>
        </template>
        <template v-else-if="column.key === 'password'">
          <div class="oneline w-pass">
            <code v-if="record.password" class="uname" :title="record.password">{{ record.password }}</code>
            <a-tooltip v-if="record.password" :title="tx('Copy', 'Copiar')"><a-button type="text" size="small" @click="copy(record.password)"><template #icon><CopyOutlined /></template></a-button></a-tooltip>
            <span v-else class="muted" :title="tx('Custom password (not visible)', 'Contraseña personalizada (no visible)')">{{ tx('Custom', 'Personalizada') }}</span>
            <a-tooltip v-if="canSetPw(record)" :title="tx('Change password', 'Cambiar contraseña')"><a-button type="text" size="small" @click="pwOpen(record)"><template #icon><KeyOutlined /></template></a-button></a-tooltip>
          </div>
        </template>
        <!-- Web link (2026-12-01): the app in any browser, as always -- the sign-in page with the username filled in, password asked. -->
        <template v-else-if="column.key === 'web'">
          <div v-if="record.web_url" class="lnk">
            <a-tooltip :title="tx('Send by WhatsApp', 'Enviar por WhatsApp')">
              <a-button size="small" class="wa" :href="waWebHref(record)" target="_blank" rel="noopener"><template #icon><WhatsAppOutlined /></template></a-button>
            </a-tooltip>
            <a-tooltip :title="tx('Copy link', 'Copiar link') + ': ' + record.web_url">
              <a-button size="small" @click="copy(record.web_url)"><template #icon><CopyOutlined /></template></a-button>
            </a-tooltip>
          </div>
        </template>
        <!-- Mobile / tablet links by WhatsApp (2026-11-12; several per login since 2026-12-04): no password, the device's key
             is saved, first device only (App\Support\LoginLinks); each column lists the login's links of that device kind
             with the device that opened it. A login can have more than one phone and a tablet. -->
        <!-- Icon-only actions with tooltips, one line per link (user, 2026-12-04: "usa iconos con helpers", no ⋮ menu). -->
        <template v-else-if="column.key === 'phone' || column.key === 'tablet'">
          <span v-if="!record.link_allowed" class="muted">—</span>
          <div v-else class="lnk-col">
            <div v-for="l in linksOf(record, column.key)" :key="l.id" class="lnk">
              <a-tooltip :title="linkInfo(l)">
                <a-tag :color="{ bound: 'green', pending: 'gold', expired: 'red' }[l.state]" class="lnk-tag" style="cursor: pointer" @click="openInfo(record, l)">
                  {{ { bound: tx('Linked', 'Vinculado'), pending: tx('Not opened', 'Sin abrir'), expired: tx('Expired', 'Vencido') }[l.state] }}
                </a-tag>
              </a-tooltip>
              <!-- Reference of the link (user, 2026-12-16): which phone / tablet uses it; click to change it. -->
              <a-tooltip :title="tx('Reference: which phone or tablet uses this link (click to change)', 'Referencia: qué celular o tablet usa este link (clic para cambiar)')">
                <span :class="['lnk-note', { empty: !l.note }]" @click="askNote(record, l)">{{ l.note || tx('+ ref.', '+ ref.') }}</span>
              </a-tooltip>
              <!-- Remove right after the tag (user, 2026-12-13): with several icons the last one was cut off by the column. -->
              <a-tooltip :title="tx('Remove link', 'Quitar link')">
                <a-button size="small" type="text" danger @click="removeLink(record, l)"><template #icon><DeleteOutlined /></template></a-button>
              </a-tooltip>
              <!-- Sending the link only makes sense while it is still pending (a bound link already claimed its device). -->
              <template v-if="l.url && l.state !== 'bound'">
                <a-tooltip :title="tx('Send by WhatsApp', 'Enviar por WhatsApp')">
                  <a-button size="small" type="text" class="wa" :href="waHref(record, l)" target="_blank" rel="noopener"><template #icon><WhatsAppOutlined /></template></a-button>
                </a-tooltip>
                <a-tooltip :title="tx('Copy link', 'Copiar link')">
                  <a-button size="small" type="text" @click="copy(l.url)"><template #icon><CopyOutlined /></template></a-button>
                </a-tooltip>
                <a-tooltip :title="tx('Send by email', 'Enviar por correo')">
                  <a-button size="small" type="text" @click="askEmail(record, l)"><template #icon><MailOutlined /></template></a-button>
                </a-tooltip>
              </template>
            </div>
            <a-tooltip :title="linksOf(record, column.key).length
              ? (column.key === 'tablet' ? tx('Add another tablet', 'Agregar otra tablet') : tx('Add another phone', 'Agregar otro celular'))
              : (column.key === 'tablet' ? tx('Create tablet link', 'Crear link de tablet') : tx('Create phone link', 'Crear link de celular'))">
              <a-button size="small" :type="linksOf(record, column.key).length ? 'text' : 'dashed'" :disabled="!record.active" :loading="linkBusy === record.id + ':' + column.key" @click="makeLink(record, column.key)">
                <template #icon><component :is="linksOf(record, column.key).length ? PlusOutlined : LinkOutlined" /></template>
              </a-button>
            </a-tooltip>
          </div>
        </template>
        <template v-else-if="column.key === 'open'">
          <a-tooltip v-if="canOpen(record)" :title="tx('Work as this login (Back to admin in the header)', 'Entrar como este login (Volver a admin en el encabezado)')">
            <a-button size="small" :loading="opening === record.id" @click="openAs(record)"><template #icon><LoginOutlined /></template></a-button>
          </a-tooltip>
        </template>
      </template>
    </a-table>
    </div>
    <!-- Rename a login's username (2026-11-22): it is what the person signs in with; unique in all of Murano. -->
    <a-modal v-model:open="un.open" :title="tx('Rename the username', 'Renombrar el usuario') + (un.row ? ' · ' + (un.row.name || un.row.email) : '')"
             :ok-text="tx('Save', 'Guardar')" :cancel-text="tx('Cancel', 'Cancelar')" :confirm-loading="un.busy" @ok="unSave">
      <div class="muted" style="margin-bottom: 6px">{{ tx('Now', 'Ahora') }}: <code>{{ un.row && un.row.username }}</code></div>
      <a-input v-model:value="un.value" :maxlength="60" :placeholder="tx('New username', 'Nuevo usuario')" @press-enter="unSave" />
      <div class="muted small" style="margin-top: 6px">{{ tx('3 to 60 letters, numbers, dot, dash or underscore; no spaces or @. It must not exist in Murano. Tell the person: they sign in with it from now on.', 'De 3 a 60 letras, números, punto, guion o guion bajo; sin espacios ni @. No debe existir en Murano. Avísale a la persona: desde ahora entra con este usuario.') }}</div>
    </a-modal>
    <!-- Change a login's password from the table (2026-11-03): a custom one can't be shown. -->
    <a-modal v-model:open="pw.open" :title="tx('Change password', 'Cambiar contraseña') + (pw.row ? ' · ' + (pw.row.name || pw.row.email) : '')"
             :ok-text="tx('Save', 'Guardar')" :cancel-text="tx('Cancel', 'Cancelar')" :confirm-loading="pw.busy" @ok="pwSave">
      <div class="muted" style="margin-bottom: 6px">{{ pw.row && pw.row.email }}</div>
      <a-input-password v-model:value="pw.value" :placeholder="tx('New password (6+ characters)', 'Nueva contraseña (6+ caracteres)')" autocomplete="new-password" />
      <a-space wrap style="margin-top: 8px">
        <a-button v-if="pw.row && pw.row.standard_password" size="small" @click="pw.value = pw.row.standard_password">
          {{ tx('Use the standard one', 'Usar la estándar') }} ({{ pw.row.standard_password }})
        </a-button>
        <a-button size="small" @click="pw.value = randomPw()">{{ tx('Generate', 'Generar') }}</a-button>
        <a-button v-if="pw.value" size="small" @click="copy(pw.value)"><template #icon><CopyOutlined /></template>{{ tx('Copy', 'Copiar') }}</a-button>
      </a-space>
      <div style="margin-top: 10px">
        <a-checkbox v-model:checked="pw.mustChange">{{ tx('Ask them to choose their own at the next sign-in', 'Pedirle que elija la suya al entrar') }}</a-checkbox>
      </div>
    </a-modal>

    <!-- Reference of a link (2026-12-16): asked when a link is made, and editable from its column. -->
    <a-modal v-model:open="nt.open" :title="(nt.link ? tx('Link reference', 'Referencia del link') : (nt.kind === 'tablet' ? tx('New tablet link', 'Nuevo link de tablet') : tx('New phone link', 'Nuevo link de celular'))) + (nt.row ? ' · ' + (nt.row.name || nt.row.username) : '')"
      :ok-text="nt.link ? tx('Save', 'Guardar') : tx('Create link', 'Crear link')" :cancel-text="tx('Cancel', 'Cancelar')" :confirm-loading="nt.busy" @ok="saveNote">
      <div class="muted" style="margin-bottom: 6px">{{ tx('Which phone or tablet will use it? E.g. "Julio\'s phone", "Chiclayo counter tablet". Optional.', '¿Qué celular o tablet lo usará? Ej.: «Celular de Julio», «Tablet counter Chiclayo». Opcional.') }}</div>
      <a-input v-model:value="nt.value" :maxlength="80" allow-clear :placeholder="tx('Reference', 'Referencia')" @press-enter="saveNote" />
    </a-modal>
    <!-- Murano emails the sign-in link (2026-12-04) -->
    <a-modal v-model:open="em.open" :title="tx('Send the link by email', 'Enviar el link por correo') + (em.row ? ' · ' + (em.row.name || em.row.email) : '')"
             :ok-text="tx('Send', 'Enviar')" :cancel-text="tx('Cancel', 'Cancelar')" :confirm-loading="em.busy" @ok="sendEmail">
      <div class="muted" style="margin-bottom: 6px">{{ tx('Murano sends the link to this email. Copy link stays as a fallback.', 'Murano envía el link a este correo. «Copiar link» queda como respaldo.') }}</div>
      <a-input v-model:value="em.value" type="email" :placeholder="tx('email@example.com', 'correo@ejemplo.com')" @pressEnter="sendEmail" />
    </a-modal>
    <!-- The device behind a link (user, 2026-12-16: "en el modal de información la IP, nombre de la PC o iPad o más información"). -->
    <a-modal v-model:open="inf.open" :title="tx('Link information', 'Información del link') + (inf.row ? ' · ' + (inf.row.name || inf.row.username) : '')" :footer="null" width="520px">
      <table v-if="inf.link" class="inf-t"><tbody>
        <tr v-for="r in infoRows" :key="r[0]"><th>{{ r[0] }}</th><td>{{ r[1] }}</td></tr>
      </tbody></table>
      <div class="muted" style="margin-top: 8px">{{ tx('A web page cannot read the name given to the device (e.g. "Juan\'s iPad"); use the reference to note it.', 'Una página web no puede leer el nombre que se le puso al equipo (ej. «iPad de Juan»); use la referencia para anotarlo.') }}</div>
    </a-modal>
  </component>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { message, Modal, Drawer } from 'ant-design-vue';
import { TableOutlined, ReloadOutlined, CopyOutlined, InfoCircleOutlined, LoginOutlined, KeyOutlined, LinkOutlined, WhatsAppOutlined, EditOutlined, MailOutlined, DeleteOutlined, PlusOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { useColumnWidths, textWidth } from '../composables/useColumnWidths';
import { useAuthStore } from '../stores/auth';
import { sortByLabel } from '../lib/filterOptions';
import { t } from '../i18n';
import { useUiStore } from '../stores/ui';
import { PERMISSION_GROUPS } from '../config/permissions';

const props = defineProps({ open: Boolean, inline: Boolean });
defineEmits(['close']);
const ui = useUiStore();
const tx = (en, es) => (ui.locale === 'es' ? es : en);

const loading = ref(false);
const logins = ref([]);
// Who may turn on "also signs in with the email" (IT Admin / SuperAdmin, 2026-11-22).
const data = reactive({ can_email_login: false });
const emBusy = ref(null);
async function setEmailLogin(r, on) {
  emBusy.value = r.id;
  try {
    await http.post(`company-logins/${r.id}/email-login`, { on: on ? 1 : 0 });
    r.email_login = on;
    message.success(on ? tx('It can also sign in with its email.', 'Ahora también entra con su correo.') : tx('It signs in with its username only.', 'Ahora entra solo con su usuario.'));
  } catch (e) {
    message.error(e?.data?.message || tx('Could not change it', 'No se pudo cambiar'));
  } finally { emBusy.value = null; }
}
const perms = ref({});
const type = ref('all');
const search = ref('');

const TYPES = {
  admin: ['Access (admin)', 'Acceso (admin)'], employee: ['Employees', 'Empleados'], customer: ['Customers', 'Clientes'],
  supplier: ['Suppliers', 'Proveedores'], sales_agent: ['Sales agents', 'Vendedores'], Online_store: ['Online store', 'Tienda en línea'],
};
const typeLabel = v => (TYPES[v] ? tx(...TYPES[v]) : v);
// Fixed order (access first, then staff, then outside people), not alphabetical.
// Disabled logins hidden until "Mostrar desactivados" (user, 2026-11-20: they confused); counts follow what is shown.
const showDisabled = ref(false);
const group = ref('access');
const counts = ref({});
const limited = ref(null);
const serverDisabled = ref(0);
const disabledCount = computed(() => serverDisabled.value);
const shown = computed(() => (showDisabled.value ? logins.value : logins.value.filter(l => l.active)));
const typeOptions = computed(() => [{ value: 'all', label: `${tx('All', 'Todos')} (${shown.value.length})` }]
  .concat(Object.keys(TYPES).filter(k => shown.value.some(l => l.type === k))
    .map(k => ({ value: k, label: `${typeLabel(k)} (${shown.value.filter(l => l.type === k).length})` }))));
// The role as the screen shows it: in Spanish its label (roles.label: Recepción,
// Médico especialista...), else its name.
const roleName = r => (ui.locale === 'es' && r.role_label ? r.role_label : r.role);
// Roles of the logins of the chosen type, with how many each has: "All" first,
// then the roles alphabetically.
const role = ref('all');
const roleOptions = computed(() => {
  const counts = {};
  const names = {};
  const ofType = shown.value.filter(l => type.value === 'all' || l.type === type.value);
  ofType.filter(l => l.role).forEach(l => { counts[l.role] = (counts[l.role] || 0) + 1; names[l.role] = roleName(l); });
  return [{ value: 'all', label: `${tx('All roles', 'Todos los roles')} (${ofType.length})` }]
    .concat(sortByLabel(Object.entries(counts).map(([name, n]) => ({ value: name, label: `${names[name]} (${n})` }))));
});
watch(type, () => { if (role.value !== 'all' && !roleOptions.value.some(o => o.value === role.value)) role.value = 'all'; });
const rows = computed(() => {
  const q = search.value.trim().toLowerCase();
  return shown.value.filter(l => (type.value === 'all' || l.type === type.value) && (role.value === 'all' || l.role === role.value)
    && (!q || [l.name, l.username, l.email, l.role, l.role_label].some(v => String(v || '').toLowerCase().includes(q))));
});
const columns = computed(() => [
  // Fixed table layout (scroll.x = the total below): every column keeps its width and the whole table fits the screen, so
  // the Tablet column is always in view (user, 2026-12-04: "me borraste la columna tablet" -- it was only cut off the edge).
  // No horizontal scrollbar (convention): the whole table fits. Login and Usuario get room to show whole; Función is the
  // one that shortens with … (its full text is in the tooltip).
  { title: tx('Login', 'Login'), key: 'name', width: 238 },
  { title: tx('Username', 'Usuario'), key: 'username', width: 200 },
  { title: '', key: 'uactions', width: 128, minWidth: 128, resizable: false },
  { title: tx('Email', 'Correo'), key: 'email', width: 180 },
  { title: tx('Type', 'Tipo'), key: 'type', width: 74 },
  { title: tx('Function', 'Función'), key: 'function', width: 92 },
  { title: tx('Role and accesses', 'Rol y accesos'), key: 'role', width: 116 },
  // Hospital staff only: patients assigned today (roster + attending doctor).
  ...(logins.value.some(l => l.patients) ? [{ title: tx('Patients today', 'Pacientes hoy'), key: 'patients', width: 80 }] : []),
  { title: tx('Status', 'Estado'), key: 'active', width: 84 },
  { title: tx('Password', 'Contraseña'), key: 'password', width: 110 },
  { title: tx('Web', 'Web'), key: 'web', width: 60, minWidth: 60 },
  ...(logins.value.some(l => l.link_allowed) ? [
    { title: tx('Phone link', 'Link celular'), key: 'phone', width: 200, minWidth: 200 },
    { title: tx('Tablet link', 'Link tablet'), key: 'tablet', width: 200, minWidth: 200 },
  ] : []),
  { title: '', key: 'open', width: 44 },
]);

// "Enter" (switch + back): any active login of the company but my own.
const auth = useAuthStore();
const opening = ref(null);
// "Enter" is the company admin's own switch; the SuperAdmin (here from Settings, 2026-12-01) uses the header's company picker.
const canOpen = r => r.active && r.id !== auth.user?.id && r.type !== 'Online_store' && auth.user?.type !== 'SuperAdmin';
// Same tab (user's rule, 2026-10-25): every tab shares the session, so the
// admin simply becomes that login here and returns with "Back to admin".
async function openAs(r, enablePortal = false) {
  opening.value = r.id;
  try {
    const res = await http.webPost(`login/as/${r.id}`, enablePortal ? { enable_portal: 1 } : {});
    if (r.type !== 'customer') {
      try { window.localStorage.removeItem('murano_auth_cache_v1'); } catch (e) { /* storage unavailable */ }
    }
    window.location.href = res?.redirect || '/';
  } catch (e) {
    opening.value = null;
    // A customer whose portal was turned off: ask, then turn it on and enter.
    if (e?.status === 409 && e?.data?.needs_portal) {
      Modal.confirm({
        title: tx('This customer has no portal access', 'Este cliente no tiene acceso al portal'),
        content: tx('Turn on the customer portal for them and enter?', '¿Activarle el portal del cliente y entrar?'),
        okText: tx('Turn on and enter', 'Activar y entrar'), cancelText: tx('Cancel', 'Cancelar'),
        onOk: () => openAs(r, true),
      });
      return;
    }
    message.error(e?.data?.message || tx('Could not open that login', 'No se pudo abrir ese login'));
  }
}

// What the login is for: its role's description, else a sentence by role / type.
const FUNCTION_BY_ROLE = {
  // Standard roles of every company (App\Support\CompanyRoles, 2026-11-01).
  'IT Admin': ['Runs the whole company: every form and module, users and settings.', 'Administra toda la empresa: todos los formularios y módulos, usuarios y configuración.'],
  Manager: ['Runs the business: every main module, without the configuration.', 'Dirige el negocio: todos los módulos principales, sin la configuración.'],
  Info: ['The company forms and their submissions, read only.', 'Los formularios de la empresa y sus envíos, solo lectura.'],
  Helpdesk: ['Support: works the helpdesk tickets and reads the company mail.', 'Soporte: atiende los tickets de helpdesk y lee el correo de la empresa.'],
  Website: ['Website management and the portfolio.', 'Administración del sitio web y el portafolio.'],
  Formularios: ['The company forms and their submissions, read only.', 'Los formularios de la empresa y sus envíos, solo lectura.'],
  Employee: ['Staff without a role yet: intranet and own employee file.', 'Personal sin rol todavía: intranet y su ficha de empleado.'],
  // Hospital roles (App\Support\HospitalRoles)
  Emergency: ['Emergency room: arrivals, triage, the ER board, its patients and their history.', 'Emergencias: llegadas, triaje, el tablero de emergencia, sus pacientes y su historia.'],
  Admission: ['Admission window: registers the patient, the insurance or card and why they come; visitors and appointments.', 'Ventanilla de admisión: registra al paciente, su seguro o tarjeta y el motivo; visitas y citas.'],
  Triage: ['Triage nurse: calls the patient, takes vital signs, weight and height, sets the level and sends them to an ER bed.', 'Enfermera de triaje: llama al paciente, toma signos vitales, peso y estatura, fija el nivel y lo envía a una cama de emergencia.'],
  Doctor: ['Doctor: the patients of the shift, progress notes, prescriptions, lab, surgeries.', 'Médico: los pacientes del turno, evolución, prescripciones, laboratorio, cirugías.'],
  Nurse: ['Nurse: the patients of the shift, medication doses, vital signs and care.', 'Enfermero(a): los pacientes del turno, dosis de medicación, signos vitales y cuidados.'],
  'Head Nurse': ['Head nurse: the shifts and who looks after each patient; every medication sheet.', 'Jefe de enfermería: los turnos y quién atiende a cada paciente; todas las hojas de medicación.'],
  Pharmacy: ['Pharmacy: medicine stock, batches and dispatching the treatments.', 'Farmacia: stock de medicinas, lotes y despacho de los tratamientos.'],
  Billing: ['Cashier: hospital bills and payments.', 'Caja: facturas del hospital y pagos.'],
  Laboratory: ['Laboratory: lab orders, results and images.', 'Laboratorio: órdenes, resultados e imágenes.'],
  'Operating Room': ['Operating room: surgeries, rooms and moving the patients.', 'Quirófano: cirugías, salas y traslado de los pacientes.'],
  Customer: ['Customer: signs in to the customer portal (invoices, payments, appointments).', 'Cliente: entra al portal del cliente (facturas, pagos, citas).'],
  Supplier: ['Supplier: sees their purchases and payments.', 'Proveedor: ve sus compras y pagos.'],
  'Sales Agent': ['Sales agent: sales and commissions.', 'Vendedor: ventas y comisiones.'],
  'Online Store': ['Online store shopper: their own profile and orders.', 'Comprador de la tienda en línea: su perfil y sus pedidos.'],
  // Transport roles (App\Support\TransportAgencies, 2026-11-03 / 11-04): their descriptions are stored in English.
  'Terminal POS': ['Ticket office of one agency: sells tickets on the POS, its own sales and cash register.', 'Boletería de una agencia: vende pasajes en el POS, sus ventas y su caja.'],
  Supervisor: ['Supervisor of one agency: decides whether each departure runs, is cancelled or rescheduled; parcels and tolls.', 'Supervisor de una agencia: decide si cada salida va, se cancela o se reprograma; encomiendas y peajes.'],
  Piloto: ['Pilot: their trips (route, time, bus, crew) and the buses.', 'Piloto: sus viajes (ruta, hora, bus, tripulación) y los buses.'],
  'Tripulación': ['Crew: their trips (route, time, bus, crew).', 'Tripulación: sus viajes (ruta, hora, bus, tripulación).'],
  'Mecánico': ['Mechanic: the buses and their maintenance.', 'Mecánico: los buses y su mantenimiento.'],
};
const FUNCTION_BY_TYPE = {
  admin: ['Administrator of the company.', 'Administrador de la empresa.'],
  employee: ['Staff of the company.', 'Personal de la empresa.'],
  customer: ['Customer: signs in to the customer portal (invoices, payments, appointments).', 'Cliente: entra al portal del cliente (facturas, pagos, citas).'],
  supplier: ['Supplier: sees their purchases and payments.', 'Proveedor: ve sus compras y pagos.'],
  sales_agent: ['Sales agent: sales and commissions.', 'Vendedor: ventas y comisiones.'],
  Online_store: ['Online store shopper.', 'Comprador de la tienda en línea.'],
};
function functionOf(r) {
  // Known roles in the screen's language; a company's own role keeps its description.
  if (FUNCTION_BY_ROLE[r.role]) return tx(...FUNCTION_BY_ROLE[r.role]);
  if (r.role_description) return r.role_description;
  const pair = FUNCTION_BY_TYPE[r.type];
  return pair ? tx(pair[0], pair[1]) : '—';
}

// permission name -> [group label, item label]
const LABEL = {};
for (const g of PERMISSION_GROUPS) {
  for (const i of g.items) LABEL[i.v] = [t(g.label, g.label), t(i.l, i.f || i.l)];
}
function accesses(roleId) {
  const groups = {};
  for (const p of perms.value[roleId] || []) {
    const [g, i] = LABEL[p] || [tx('Other', 'Otros'), p];
    (groups[g] ||= []).push(i);
  }
  return Object.entries(groups).map(([group, items]) => ({ group, items }));
}

async function load() {
  loading.value = true;
  try {
    const res = await http.get('company-logins', { group: group.value, disabled: showDisabled.value ? 1 : 0, search: group.value === 'customers' ? search.value : '' });
    logins.value = res.logins || [];
    counts.value = res.counts || {};
    serverDisabled.value = res.disabled_count || 0;
    limited.value = res.limited || null;
    perms.value = res.role_permissions || {};
    data.can_email_login = !!res.can_email_login;
  } catch (e) {
    message.error(e?.data?.message || tx('Could not load', 'No se pudo cargar'));
  } finally {
    loading.value = false;
  }
}
// Rename a login's username (2026-11-22): IT Admin / SuperAdmin; the server checks it is free in all of Murano.
const un = ref({ open: false, row: null, value: '', busy: false });
function unOpen(r) { un.value = { open: true, row: r, value: r.username || '', busy: false }; }
async function unSave() {
  const v = (un.value.value || '').trim();
  if (!/^[A-Za-z0-9._-]{3,60}$/.test(v)) return message.warning(tx('3 to 60 letters, numbers, dot, dash or underscore (no spaces or @).', 'De 3 a 60 letras, números, punto, guion o guion bajo (sin espacios ni @).'));
  if (v === un.value.row.username) { un.value.open = false; return; }
  un.value.busy = true;
  try {
    await http.post(`company-logins/${un.value.row.id}/username`, { username: v });
    un.value.row.username = v;
    message.success(tx('Username changed', 'Usuario cambiado'));
    un.value.open = false;
  } catch (e) {
    message.error(e?.data?.message || tx('Could not change it', 'No se pudo cambiar'));
  } finally { un.value.busy = false; }
}
// Change a login's password (2026-11-03): any login of the company but my own.
const pw = ref({ open: false, row: null, value: '', mustChange: true, busy: false });
const canSetPw = r => r.id !== auth.user?.id;
function pwOpen(r) {
  pw.value = { open: true, row: r, value: '', mustChange: true, busy: false };
}
function randomPw() {
  const a = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  const n = new Uint32Array(10);
  crypto.getRandomValues(n);
  return Array.from(n, x => a[x % a.length]).join('') + '7';
}
async function pwSave() {
  if ((pw.value.value || '').length < 6) return message.warning(tx('At least 6 characters.', 'Mínimo 6 caracteres.'));
  pw.value.busy = true;
  try {
    await http.post(`company-logins/${pw.value.row.id}/password`, { password: pw.value.value, must_change: pw.value.mustChange });
    message.success(tx('Password changed', 'Contraseña cambiada'));
    pw.value.open = false;
    load();
  } catch (e) {
    message.error(e?.data?.message || tx('Could not change it', 'No se pudo cambiar'));
  } finally {
    pw.value.busy = false;
  }
}
// Sign-in links by WhatsApp (2026-11-12): made here, sent by the admin, valid on the first device that opens them.
const linkBusy = ref(null);
// Murano emails the link itself (2026-12-04): for a tablet that only has email. "Copy link" stays as a fallback.
const em = ref({ open: false, row: null, link: null, value: '', busy: false });
function askEmail(r, l) { em.value = { open: true, row: r, link: l, value: r.email || '', busy: false }; }
async function sendEmail() {
  const e = em.value;
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((e.value || '').trim())) { message.error(tx('Enter a valid email', 'Escriba un correo válido')); return; }
  e.busy = true;
  try {
    await http.post(`company-logins/${e.row.id}/link-email`, { link_id: e.link.id, email: e.value.trim() });
    message.success(tx('Link sent by email', 'Link enviado por correo'));
    em.value.open = false;
  } catch (err) {
    message.error(err?.data?.message || tx('Could not send it', 'No se pudo enviar'));
  } finally {
    e.busy = false;
  }
}
const dt = v => (v ? new Date(String(v).replace(' ', 'T')).toLocaleString(ui.locale === 'es' ? 'es-PE' : 'en-US', { dateStyle: 'short', timeStyle: 'short' }) : '');
function linkInfo(l) {
  if (l.state === 'bound') return tx(`Linked to ${l.device || 'a device'} on ${dt(l.claimed_at)}. Used ${l.uses} time(s), last ${dt(l.last_used_at)}. It works only on that device.`,
    `Vinculado a ${l.device || 'un equipo'} el ${dt(l.claimed_at)}. Usado ${l.uses} vez/veces, la última ${dt(l.last_used_at)}. Solo funciona en ese equipo.`);
  if (l.state === 'expired') return tx('Nobody opened it in time. Make a new link.', 'Nadie lo abrió a tiempo. Cree un link nuevo.');
  return tx(`Not opened yet. The first phone that opens it keeps it. Valid until ${dt(l.expires_at)}.`,
    `Todavía sin abrir. El primer celular que lo abra se queda con él. Vale hasta el ${dt(l.expires_at)}.`);
}
const waPhone = (r) => {
  let phone = String(r.phone || '').replace(/\D/g, '');
  if (phone.length === 9 && phone.startsWith('9')) phone = '51' + phone;   // a Peruvian mobile without its country code
  return phone.length >= 11 ? phone : '';
};
function waWebHref(r) {
  const first = (r.name || '').split(' ')[0];
  const text = tx(`Hello ${first}, this is your access to Murano from any browser. Your username: ${r.username}. It asks for your password.\n${r.web_url}`,
    `Hola ${first}, este es tu acceso a Murano desde cualquier navegador. Tu usuario: ${r.username}. Te pedirá tu contraseña.\n${r.web_url}`);
  return `https://wa.me/${waPhone(r)}?text=${encodeURIComponent(text)}`;
}
// A login's live links of one device kind (phone / tablet), 2026-12-04.
const linksOf = (r, kind) => (r.links || []).filter(l => l.kind === kind);
function waHref(r, l) {
  const first = (r.name || '').split(' ')[0];
  const url = l?.url || '';
  const text = tx(`Hello ${first}, this is your access to Murano. Open it on YOUR device: it will only work on the first one where you open it.\n${url}`,
    `Hola ${first}, este es tu acceso a Murano. Ábrelo en TU equipo: solo funcionará en el primero donde lo abras.\n${url}`);
  let phone = String(r.phone || '').replace(/\D/g, '');
  if (phone.length === 9 && phone.startsWith('9')) phone = '51' + phone;   // a Peruvian mobile without its country code
  return `https://wa.me/${phone.length >= 11 ? phone : ''}?text=${encodeURIComponent(text)}`;
}
// Create a link of a kind (phone / tablet). replaceId = make a new one in place of that device's link.
async function makeLink(r, kind = 'phone', replaceId = null, note = undefined) {
  // A new link asks its reference first (user, 2026-12-16): which phone / tablet will use it.
  if (!replaceId && note === undefined) { nt.value = { open: true, row: r, kind, link: null, value: '', busy: false }; return; }
  const go = async () => {
    linkBusy.value = r.id + ':' + kind;
    try {
      const res = await http.post(`company-logins/${r.id}/link`, { kind, ...(replaceId ? { replace_id: replaceId } : {}), ...(note ? { note } : {}) });
      await load();
      message.success(tx('Link ready: send it by WhatsApp', 'Link listo: envíelo por WhatsApp'));
      if (res?.url) copy(res.url);
    } catch (e) {
      message.error(e?.data?.message || tx('Could not create it', 'No se pudo crear'));
    } finally {
      linkBusy.value = null;
    }
  };
  if (!replaceId) return go();
  Modal.confirm({
    title: tx('Make a new link?', '¿Crear un link nuevo?'),
    content: tx('The current link stops working, also on the device where it was opened.', 'El link actual deja de funcionar, también en el equipo donde se abrió.'),
    okText: tx('New link', 'Link nuevo'), cancelText: tx('Cancel', 'Cancelar'), onOk: go,
  });
}
const nt = ref({ open: false, row: null, kind: 'phone', link: null, value: '', busy: false });
const inf = ref({ open: false, row: null, link: null });
function openInfo(r, l) { inf.value = { open: true, row: r, link: l }; }
const infoRows = computed(() => {
  const l = inf.value.link; if (!l) return [];
  const i = l.info || {};
  const st = { bound: tx('Linked', 'Vinculado'), pending: tx('Not opened yet', 'Sin abrir todavía'), expired: tx('Expired', 'Vencido') }[l.state];
  return [[
    [tx('Status', 'Estado'), st], [tx('Kind', 'Tipo'), l.kind === 'tablet' ? 'Tablet' : tx('Phone', 'Celular')], [tx('Reference', 'Referencia'), l.note],
    [tx('Device', 'Equipo'), [i.type, i.model].filter(Boolean).join(' · ') || l.device], [tx('System', 'Sistema'), i.os], [tx('Browser', 'Navegador'), i.browser],
    [tx('Screen', 'Pantalla'), i.screen], [tx('Language', 'Idioma'), i.lang], [tx('Time zone', 'Zona horaria'), i.tz],
    [tx('IP when linked', 'IP al vincular'), l.claimed_ip], [tx('Last IP', 'Última IP'), l.last_ip],
    [tx('Linked on', 'Vinculado el'), dt(l.claimed_at)], [tx('Uses', 'Usos'), l.state === 'bound' ? String(l.uses) : ''], [tx('Last use', 'Último uso'), dt(l.last_used_at)],
    [tx('Created', 'Creado'), dt(l.created_at)], [tx('Expires if not opened', 'Vence si no se abre'), l.state !== 'bound' ? dt(l.expires_at) : ''],
    [tx('Browser signature', 'Firma del navegador'), i.ua],
  ]][0].filter(r => r[1]);
});
function askNote(r, l) { nt.value = { open: true, row: r, kind: l.kind, link: l, value: l.note || '', busy: false }; }
async function saveNote() {
  const n = nt.value;
  if (!n.link) { nt.value.open = false; return makeLink(n.row, n.kind, null, n.value.trim()); }
  n.busy = true;
  try {
    await http.post(`company-logins/${n.row.id}/link-note`, { link_id: n.link.id, note: n.value.trim() });
    nt.value.open = false;
    await load();
  } catch (e) { message.error(e?.data?.message || tx('Could not save it', 'No se pudo guardar')); } finally { n.busy = false; }
}
function removeLink(r, l) {
  Modal.confirm({
    title: tx('Remove the link?', '¿Quitar el link?'),
    content: tx('It stops working. The person can still sign in with the password.', 'Deja de funcionar. La persona aún puede entrar con su contraseña.'),
    okText: tx('Remove', 'Quitar'), okType: 'danger', cancelText: tx('Cancel', 'Cancelar'),
    onOk: async () => {
      try { await http.delete(`company-logins/${r.id}/link`, { link_id: l.id }); await load(); } catch (e) { message.error(e?.data?.message || tx('Could not remove it', 'No se pudo quitar')); }
    },
  });
}
async function copy(v) {
  try { await navigator.clipboard.writeText(v); message.success(tx('Copied', 'Copiado')); } catch (e) { /* clipboard blocked */ }
}
watch(() => props.open, o => { if (o) load(); }, { immediate: props.inline });
function onGroup() { type.value = 'all'; role.value = 'all'; search.value = ''; load(); }
// Customers are searched on the server (only the first ones are loaded).
// Convention (user, 2026-12-09): never a horizontal scrollbar, and the first two columns (Login, Usuario) are never cut:
// they take the width their longest value needs; the other columns shrink to fit. Widths can be dragged and are saved.
const fitName = () => Math.min(420, Math.max(0, ...rows.value.map(r => textWidth(r.name || r.username, '600 14px -apple-system, "Segoe UI", Roboto, Arial, sans-serif'))) + 28);
const fitUser = () => Math.min(380, Math.max(0, ...rows.value.map(r => textWidth(r.username, '13px SFMono-Regular, Consolas, monospace'))) + 28 + 14);
// The rest are not cut while there is room: each wants the width of its longest value (Login also its email); what is
// still left goes to Función, the long text.
const FONT = '-apple-system, "Segoe UI", Roboto, Arial, sans-serif';
const widest = f => Math.max(0, ...rows.value.map(f));
const want = {
  email: () => Math.min(360, widest(r => textWidth(r.email || '—', '12px ' + FONT)) + 28),
  type: () => widest(r => textWidth(typeLabel(r.type), '14px ' + FONT)) + 28,
  function: () => Math.min(460, widest(r => textWidth((r.job ? r.job + ' · ' : '') + functionOf(r), '600 12px ' + FONT)) + 28),
  role: () => widest(r => r.role ? textWidth(roleName(r) + ' · 000', '12px ' + FONT) + 44 : 0) + 24,
};
const { cols, onResize: onColResize, wrapRef: colWrap, reset: colReset, picker: colPicker, toggle: colToggle } =
  // Web / Link celular / Link tablet are never shrunk (user, 2026-12-13: "quita los recortes, que se muestre todo").
  useColumnWidths('company_logins', columns, { protect: ['name', 'username', 'uactions', 'web', 'phone', 'tablet'], fit: { name: fitName, username: fitUser }, want, grow: 'function' });

let searchTimer = null;
watch(search, () => { if (group.value !== 'customers') return; clearTimeout(searchTimer); searchTimer = setTimeout(load, 400); });
</script>

<style scoped>
.lnk-note { max-width: 74px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 11.5px; cursor: pointer; margin-right: 2px; }
.lnk-note.empty { opacity: .45; }
.inf-t { width: 100%; border-collapse: collapse; font-size: 13px; }
.inf-t th { text-align: left; white-space: nowrap; padding: 4px 12px 4px 0; color: #667085; font-weight: 500; vertical-align: top; width: 150px; }
.inf-t td { padding: 4px 0; word-break: break-word; }
.inf-t tr + tr { border-top: 1px solid #f0f1f3; }
.bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 10px; }
.note { margin-bottom: 10px; }
.col-pick { background: #fff; padding: 8px 12px; border-radius: 8px; box-shadow: 0 6px 16px rgba(0,0,0,.12); display: flex; flex-direction: column; gap: 4px; min-width: 260px; }
.col-pick :deep(.ant-checkbox-wrapper) { margin-inline-start: 0; }
.col-hint { font-size: 12px; margin-bottom: 4px; }
.col-wrap { width: 100%; overflow: hidden; }
/* Many roles: the buttons wrap onto more lines instead of scrolling sideways. */
.roles :deep(.ant-segmented) { max-width: 100%; }
.roles :deep(.ant-segmented-group) { flex-wrap: wrap; }
/* No horizontal scrollbar, ever (convention): the table fills its width and columns keep their proportions, content cut
   with … inside each cell. On a narrower laptop the columns shrink together instead of overflowing. */
.logins-table :deep(table) { table-layout: fixed !important; width: 100%; }
.logins-table :deep(.ant-table-tbody) > tr > td { overflow: hidden; }
/* Never a horizontal bar here, even 1 px (the global theme.css gives every table overflow-x: auto). */
/* auto, not hidden (2026-12-13): on a narrow screen a bar is better than cutting Web / links off the edge. */
.logins-table :deep(.ant-table-content) { overflow-x: auto !important; }
.logins-table :deep(.ant-table-cell) { white-space: nowrap; }
/* One line per cell, and NO horizontal scrollbar (convention): the whole table fits. Login and Usuario are given enough
   width to show whole; Función is the one that shortens with … + tooltip; the secondary email shortens too. */
.oneline { display: flex; align-items: center; gap: 2px; min-width: 0; overflow: hidden; }
.oneline .ant-btn { padding-inline: 3px; flex: none; }
.nm { font-weight: 600; flex: 0 1 auto; min-width: 0; max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.em { flex: 0 1 auto; min-width: 0; font-size: 12px; color: #8c8c8c; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.uname { flex: 0 1 auto; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fn1 { max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 12px; opacity: 0.85; }
.muted { opacity: 0.6; font-size: 12px; }
.small { font-size: 11px; }
.em-login { display: flex; align-items: center; gap: 6px; margin-top: 2px; }
.pw { display: inline-flex; align-items: center; gap: 2px; }
.pw code { background: rgba(22, 119, 255, 0.08); padding: 1px 6px; border-radius: 4px; }
.role-tag { cursor: pointer; }
.acc { font-size: 12px; margin-bottom: 3px; max-width: 460px; }
.small-b { font-size: 12.5px; }
/* Links and the add (+) button flow on one row and wrap only when there are several (user, 2026-12-04): one link = one line. */
.lnk-col { display: flex; flex-direction: row; flex-wrap: wrap; gap: 2px; align-items: center; }
.lnk { display: inline-flex; align-items: center; gap: 1px; flex-wrap: nowrap; max-width: 100%; }
.lnk .ant-btn { padding-inline: 3px; }
.lnk-tag { cursor: help; margin-inline-end: 2px; }
/* The device that opened the link, one line, cut with … (hover shows it full). */
.dev { max-width: 44px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #8c8c8c; font-size: 12px; margin-inline-end: 1px; }
.wa { color: #25d366; }
.fn { font-size: 12px; opacity: 0.75; max-width: 128px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
</style>
