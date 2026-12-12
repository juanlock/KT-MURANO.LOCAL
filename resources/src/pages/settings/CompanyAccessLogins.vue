<template>
  <div class="page">
    <PageHeader
      :title="tx('Company logins', 'Logins Empresas')"
      :subtitle="tx('Every login of every company: type, role, password, customer portal and status.', 'Todos los logins de cada compañía: tipo, rol, clave, portal del cliente y estado.')"
      :breadcrumb="['SuperAdmin', tx('Company logins', 'Logins Empresas')]"
    />

    <DataTable :crud="crud" :columns="columns" compact-toolbar>
      <template #filters>
        <a-select v-model:value="filters.company_id" allow-clear show-search option-filter-prop="label" style="width: 220px"
          :dropdown-style="{ minWidth: '260px' }" :placeholder="tx('Company', 'Compañía')" :options="companyOptions" @change="crud.reload" />
        <a-select v-model:value="filters.scope" style="width: 150px" :options="scopeOptions" @change="crud.reload" />
        <a-select v-model:value="filters.type" allow-clear style="width: 150px" :dropdown-style="{ minWidth: '260px' }"
          :placeholder="tx('Type', 'Tipo')" :options="typeOptions" @change="crud.reload" />
        <a-select v-model:value="filters.role" allow-clear show-search style="width: 170px" :dropdown-style="{ minWidth: '260px' }"
          :placeholder="tx('Role', 'Rol')" :options="roleFilterOptions" @change="crud.reload" />
        <a-select v-model:value="filters.status" style="width: 140px" :options="statusOptions" @change="crud.reload" />
      </template>

      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'company'">
          <span class="nowrap">{{ record.company }}</span>
          <a-tag v-if="record.is_live" color="green" class="tg">{{ tx('Production', 'Producción') }}</a-tag>
        </template>
        <template v-else-if="column.key === 'email'">
          <a-tooltip :title="record.name"><span class="nowrap">{{ record.email }}</span></a-tooltip>
        </template>
        <template v-else-if="column.key === 'role'">
          <a-select :value="record.role_id" size="small" style="width: 100%" :dropdown-style="{ minWidth: '260px' }"
            :options="rolesOf(record.company_id)" :loading="busy === record.id" @change="v => changeRole(record, v)" />
        </template>
        <template v-else-if="column.key === 'access'">
          <a-tooltip :title="record.role_description"><span class="ellipsis">{{ record.role_description || '—' }}</span></a-tooltip>
        </template>
        <template v-else-if="column.key === 'email_login'">
          <a-tag :color="record.email_login ? 'blue' : 'default'">{{ record.email_login ? tx('Email', 'Email') : tx('Username', 'Usuario') }}</a-tag>
        </template>
        <template v-else-if="column.key === 'password'">
          <code v-if="record.password">{{ record.password }}</code>
          <span v-else class="muted">{{ tx('custom', 'personalizada') }}</span>
          <a-tag v-if="record.must_change" color="orange" class="tg">{{ tx('must change', 'debe cambiar') }}</a-tag>
        </template>
        <template v-else-if="column.key === 'type'">
          <span class="nowrap">{{ typeLabel(record.type) }}</span>
        </template>
        <template v-else-if="column.key === 'portal'">
          <a-switch v-if="record.portal !== null" size="small" :checked="record.portal" :loading="busy === 'p' + record.id"
            @change="v => toggle(record, 'portal', { enabled: v })" />
        </template>
        <template v-else-if="column.key === 'active'">
          <a-switch size="small" :checked="record.active" :loading="busy === 'a' + record.id"
            :checked-children="tx('Active', 'Activo')" :un-checked-children="tx('Off', 'No')"
            @change="v => toggle(record, 'active', { active: v })" />
        </template>
        <template v-else-if="column.key === 'actions'">
          <a-tooltip :title="tx('Change password', 'Cambiar clave')">
            <a-button type="text" size="small" @click="openPwd(record)"><template #icon><KeyOutlined /></template></a-button>
          </a-tooltip>
        </template>
      </template>
    </DataTable>

    <a-modal v-model:open="pwdOpen" :title="tx('Change password', 'Cambiar clave') + (pwdRow ? ' · ' + pwdRow.email : '')"
      :ok-text="tx('Save', 'Guardar')" :cancel-text="tx('Cancel', 'Cancelar')" :confirm-loading="pwdBusy" @ok="savePwd">
      <a-form layout="vertical">
        <a-form-item :label="tx('New password', 'Clave nueva')" :extra="tx('Min. 8 characters.', 'Mín. 8 caracteres.')">
          <a-input-password v-model:value="pwd" autocomplete="new-password" />
        </a-form-item>
        <a-checkbox v-model:checked="mustChange">{{ tx('Ask to change it at the next sign-in', 'Pedir cambiarla en el próximo ingreso') }}</a-checkbox>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
/**
 * SuperAdmin -> Logins Empresas (user, 2026-12-11): the access logins of every company (IT Admin, Manager, Helpdesk and
 * any role that signs in with the email), their role -- changeable --, what the role reaches, their password when it is
 * still a standard one, and "change password" (no change asked by default). CompanyAccessLoginsController.
 */
import { computed, onMounted, ref } from 'vue';
import { message, Modal } from 'ant-design-vue';
import { KeyOutlined } from '@ant-design/icons-vue';
import PageHeader from '../../components/PageHeader.vue';
import DataTable from '../../components/DataTable.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useListState } from '../../composables/useListState';
import { useUiStore } from '../../stores/ui';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';

const ui = useUiStore();
const tx = (en, es) => (ui.locale === 'es' ? es : en);

const filters = ref({ company_id: undefined, scope: 'all', type: undefined, role: undefined, status: 'active' });
const crud = useCrudTable('company-access-logins', {
  rowsKey: 'logins',
  limit: 50,
  params: () => ({ only_company: filters.value.company_id || '', scope: filters.value.scope, type: filters.value.type || '',
    role: filters.value.role || '', status: filters.value.status }),
});
useListState('company-access-logins', { filters }, crud);
// The first load (2026-12-11: the list opened empty -- nothing asked for it until a filter changed).
onMounted(() => crud.fetchRows());

const payload = computed(() => crud.payload.value || {});
const companyOptions = computed(() => sortByLabel((payload.value.companies || []).map(c => ({ value: c.id, label: c.name }))));
const roleFilterOptions = computed(() => sortByLabel([...new Set((payload.value.roles || []).map(r => r.name))].map(n => ({ value: n, label: n }))));
const rolesOf = cid => sortByLabel((payload.value.roles || []).filter(r => r.company_id === cid).map(r => ({ value: r.id, label: r.name })));
const statusOptions = computed(() => [
  { value: 'active', label: tx('Active', 'Activos') },
  { value: 'disabled', label: tx('Disabled', 'Desactivados') },
  { value: 'all', label: tx('All', 'Todos') },
]);

const scopeOptions = computed(() => [
  { value: 'all', label: tx('Every login', 'Todos los logins') },
  { value: 'access', label: tx('Access logins', 'Logins de acceso') },
]);
const TYPES = {
  admin: ['Admin', 'Admin'], employee: ['Employee', 'Empleado'], customer: ['Customer', 'Cliente'],
  supplier: ['Supplier', 'Proveedor'], sales_agent: ['Sales agent', 'Vendedor'], online_store: ['Online store', 'Tienda online'],
};
const typeLabel = t => { const k = TYPES[String(t || '').toLowerCase()]; return k ? tx(k[0], k[1]) : t; };
const typeOptions = computed(() => sortByLabel(Object.keys(TYPES).map(k => ({ value: k, label: typeLabel(k) }))));

async function toggle(row, what, body) {
  busy.value = (what === 'portal' ? 'p' : 'a') + row.id;
  try {
    await http.post(`company-access-logins/${row.id}/${what}`, body);
    message.success(tx('Saved.', 'Guardado.'));
    crud.fetchRows();
  } catch (e) {
    message.error(e?.data?.message || tx('Could not change it.', 'No se pudo cambiar.'));
  } finally { busy.value = null; }
}

const columns = computed(() => [
  { title: tx('Company', 'Compañía'), key: 'company', dataIndex: 'company', width: 220, sorter: true },
  { title: 'Email', key: 'email', dataIndex: 'email', width: 280, sorter: true },
  { title: tx('Username', 'Usuario'), key: 'username', dataIndex: 'username', width: 190, sorter: true },
  { title: tx('Type', 'Tipo'), key: 'type', dataIndex: 'type', width: 120, sorter: true },
  { title: tx('Role', 'Rol'), key: 'role', dataIndex: 'role', width: 190, sorter: true },
  { title: tx('Access', 'Acceso'), key: 'access', ellipsis: true },
  { title: tx('Signs in with', 'Entra con'), key: 'email_login', width: 110 },
  { title: tx('Password', 'Clave'), key: 'password', width: 210 },
  { title: tx('Portal', 'Portal'), key: 'portal', dataIndex: 'portal', width: 80, sorter: true },
  { title: tx('Status', 'Estado'), key: 'active', dataIndex: 'active', width: 105, sorter: true },
  { title: '', key: 'actions', width: 50 },
]);

const busy = ref(null);
function changeRole(row, roleId) {
  const role = (payload.value.roles || []).find(r => r.id === roleId);
  if (!role || roleId === row.role_id) return;
  Modal.confirm({
    title: tx(`Change the role of ${row.email}?`, `¿Cambiar el rol de ${row.email}?`),
    content: `${row.role || '—'} → ${role.name}`,
    okText: tx('Yes', 'Sí'), cancelText: tx('Cancel', 'Cancelar'),
    async onOk() {
      busy.value = row.id;
      try {
        await http.post(`company-access-logins/${row.id}/role`, { role_id: roleId });
        message.success(tx('Role changed.', 'Rol cambiado.'));
        crud.fetchRows();
      } catch (e) {
        message.error(e?.data?.message || tx('Could not change it.', 'No se pudo cambiar.'));
      } finally { busy.value = null; }
    },
  });
}

const pwdOpen = ref(false);
const pwdRow = ref(null);
const pwd = ref('');
const mustChange = ref(false);
const pwdBusy = ref(false);
function openPwd(row) { pwdRow.value = row; pwd.value = ''; mustChange.value = false; pwdOpen.value = true; }
async function savePwd() {
  if (String(pwd.value).length < 8) { message.warning(tx('Min. 8 characters.', 'Mín. 8 caracteres.')); return; }
  pwdBusy.value = true;
  try {
    await http.post(`company-access-logins/${pwdRow.value.id}/password`, { password: pwd.value, must_change: mustChange.value });
    message.success(tx('Password changed.', 'Clave cambiada.'));
    pwdOpen.value = false;
    crud.fetchRows();
  } catch (e) {
    message.error(e?.data?.message || tx('Could not change it.', 'No se pudo cambiar.'));
  } finally { pwdBusy.value = false; }
}
</script>

<style scoped>
.nowrap { white-space: nowrap; }
.ellipsis { display: inline-block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
.muted { color: var(--ant-color-text-tertiary, #8c8c8c); }
.tg { margin-left: 6px; font-size: 11px; }
</style>
