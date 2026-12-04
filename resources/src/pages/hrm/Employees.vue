<template>
  <div class="page">
    <PageHeader :title="$t('Employees')" :breadcrumb="[$t('hrm'), $t('Employees')]">
      <template #actions>
        <a-space>
          <!-- Export everything the filters select (not only this page), with the columns shown (2026-12-02). -->
          <a-button :loading="exporting === 'excel'" @click="doExport('excel')"><template #icon><FileExcelOutlined /></template> Excel</a-button>
          <a-button :loading="exporting === 'pdf'" @click="doExport('pdf')"><template #icon><FilePdfOutlined /></template> PDF</a-button>
          <a-button v-if="auth.can('add_employee')" type="primary" @click="$router.push('/hrm/employees/create')">
            <template #icon><PlusOutlined /></template>
            {{ $t('Add') }}
          </a-button>
        </a-space>
      </template>
    </PageHeader>

    <a-card v-if="!payrollCols" size="small" style="margin-bottom: 16px">
      <a-row :gutter="[16, 8]">
        <a-col :xs="24" :md="6">
          <div class="filter-label">{{ $t('username') }}</div>
          <a-input v-model:value="filterUsername" allow-clear @press-enter="crud.reload()" />
        </a-col>
        <a-col :xs="24" :md="6">
          <div class="filter-label">{{ $t('Employment_type') }}</div>
          <a-select
            v-model:value="filterEmploymentType"
            style="width: 100%"
            allow-clear
            :options="EMPLOYMENT_TYPES"
            @change="crud.reload()"
          />
        </a-col>
        <!-- Only for a SuperAdmin with no company picked in the header switcher;
             otherwise the list already follows the switcher (or the Admin's company). -->
        <a-col v-if="showCompanyFilter" :xs="24" :md="6">
          <div class="filter-label">{{ $t('Company') }}</div>
          <a-select
            v-model:value="filterCompany"
            style="width: 100%"
            allow-clear
            show-search
            option-filter-prop="label"
            :options="companyOptions"
            @change="crud.reload()"
          />
        </a-col>
        <a-col :xs="24" :md="6" style="display: flex; align-items: flex-end; gap: 8px">
          <a-button type="primary" @click="crud.reload()">
            <template #icon><SearchOutlined /></template>
            {{ $t('Filter') }}
          </a-button>
          <a-button @click="resetFilters">{{ $t('Reset') }}</a-button>
        </a-col>
      </a-row>
    </a-card>

    <DataTable :crud="crud" :columns="columns" :selectable="auth.can('delete_employee')" compact-toolbar>
      <!-- The payroll columns' filters, beside the search (standard table, 2026-12-02). -->
      <template v-if="payrollCols" #filters>
        <a-select v-model:value="f.position" allow-clear show-search size="small" style="width: 170px" :placeholder="tx('Position', 'Cargo')" :options="opt('positions')" @change="reload" />
        <a-select v-model:value="f.sede" allow-clear show-search size="small" style="width: 140px" :placeholder="tx('Location', 'Sede')" :options="opt('sedes')" @change="reload" />
        <a-select v-model:value="f.contract_type" allow-clear size="small" style="width: 170px" :placeholder="tx('Contract type', 'Tipo de contrato')" :options="opt('contract_types')" @change="reload" />
        <a-select v-model:value="f.period" allow-clear size="small" style="width: 120px" :placeholder="tx('Period', 'Periodo')" :options="opt('periods')" @change="reload" />
        <a-select v-model:value="f.labor" allow-clear size="small" style="width: 130px" :placeholder="tx('Condition', 'Condición')" :options="opt('labor')" @change="reload" />
        <a-segmented v-model:value="f.contract_status" size="small" :options="statusOptions" @change="reload" />
        <span class="flt-l">{{ tx('Start', 'Inicio') }}</span>
        <PresetRangeFilter v-model:value="f.joined" value-format="YYYY-MM-DD" allow-all :apply-default="false" @change="reload" />
      </template>
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'fullname'">
          <router-link v-if="auth.can('view_employee')" :to="`/hrm/employees/${record.id}/details`"><b>{{ record.lastname }}</b> {{ record.firstname }}</router-link>
          <template v-else><b>{{ record.lastname }}</b> {{ record.firstname }}</template>
        </template>
        <template v-else-if="['joining_date', 'contract_start'].includes(column.key)">{{ dmy(record[column.key]) }}</template>
        <template v-else-if="column.key === 'contract_end'">
          <span :class="{ 'emp-late': record.contract_end && record.contract_end < today }">{{ record.contract_end ? dmy(record.contract_end) : (record.contract_modality === 'indefinite' ? '—' : '') }}</span>
        </template>
        <template v-else-if="column.key === 'username'">
          <span v-if="record.username" :style="{ opacity: record.login_enabled ? 1 : 0.5 }">
            <!-- Opens the login in Users -> Edit (when allowed to see users). -->
            <router-link v-if="record.user_id && auth.can('users_view')" :to="`/users/${record.user_id}/edit`">{{ record.username }}</router-link>
            <template v-else>{{ record.username }}</template>
            <span v-if="!record.login_enabled" style="font-size: 11px"> ({{ tx('disabled', 'desactivado') }})</span>
          </span>
          <span v-else style="opacity: 0.45">{{ tx('No login', 'Sin usuario') }}</span>
        </template>
        <template v-else-if="column.key === 'role_name'">
          <a-tag v-if="record.role_name" :color="record.login_enabled ? 'blue' : 'default'">{{ (ui.locale === 'es' && record.role_label) || record.role_name }}</a-tag>
          <span v-else style="opacity: 0.45">—</span>
        </template>
        <template v-else-if="column.key === 'actions'">
          <a-space>
            <!-- Details page (1,500-line tabbed profile) stays legacy. -->
            <a-tooltip v-if="auth.can('view_employee')" :title="$t('View_Details')">
              <a-button type="text" size="small" @click="$router.push(`/hrm/employees/${record.id}/details`)">
                <template #icon><EyeOutlined style="color: #1677ff" /></template>
              </a-button>
            </a-tooltip>
            <a-tooltip v-if="auth.can('edit_employee')" :title="$t('Edit')">
              <a-button type="text" size="small" @click="$router.push(`/hrm/employees/${record.id}/edit`)">
                <template #icon><EditOutlined style="color: #52c41a" /></template>
              </a-button>
            </a-tooltip>
            <!-- 2026-12-02: print the profile, print the ID card, send the one-device sign-in link by WhatsApp -->
            <a-tooltip v-if="auth.can('view_employee')" :title="tx('Print profile', 'Imprimir perfil')">
              <a-button type="text" size="small" @click="printEmployeeProfile(record.id, tx)"><template #icon><PrinterOutlined style="color: #5c2e91" /></template></a-button>
            </a-tooltip>
            <a-tooltip v-if="auth.can('view_employee')" :title="tx('ID card', 'Fotocheck')">
              <a-button type="text" size="small" @click="printEmployeeBadge(record.id, tx)"><template #icon><IdcardOutlined style="color: #5c2e91" /></template></a-button>
            </a-tooltip>
            <a-tooltip v-if="record.user_id" :title="tx('Send sign-in link by WhatsApp', 'Enviar link por WhatsApp')">
              <a-button type="text" size="small" :loading="waBusy === record.id" @click="sendWhatsapp(record)"><template #icon><WhatsAppOutlined style="color: #25d366" /></template></a-button>
            </a-tooltip>
            <a-tooltip v-if="auth.can('delete_employee')" :title="$t('Del')">
              <a-button type="text" size="small" danger @click="crud.remove(record, { label: record.username })">
                <template #icon><DeleteOutlined /></template>
              </a-button>
            </a-tooltip>
          </a-space>
        </template>
      </template>
    </DataTable>
  </div>
</template>

<script setup>
/**
 * GET employees → {employees, companies, totalRows}; extra filters username,
 * employment_type, company_id (company options ship in the list payload).
 * Per-action gates match legacy: add/edit/delete/view_employee. Sorting on the
 * name columns maps to the *_id fields, as legacy did.
 */
import { ref, reactive, computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { message } from 'ant-design-vue';
import {
  PlusOutlined, EyeOutlined, EditOutlined, DeleteOutlined, SearchOutlined, FileExcelOutlined, FilePdfOutlined, PrinterOutlined, IdcardOutlined, WhatsAppOutlined,
} from '@ant-design/icons-vue';
import { Modal } from 'ant-design-vue';
import { printEmployeeProfile, printEmployeeBadge } from '../../lib/employeePrint';
import PageHeader from '../../components/PageHeader.vue';
import DataTable from '../../components/DataTable.vue';
import PresetRangeFilter from '../../components/PresetRangeFilter.vue';
import { exportExcel, exportPdf } from '../../lib/exporters';
import http from '../../lib/http';
import { useCrudTable } from '../../composables/useCrudTable';
import { useAuthStore } from '../../stores/auth';
import { useUiStore } from '../../stores/ui';
import { EMPLOYMENT_TYPES } from './hrmVocab';
import { useCompanyStore } from '../../stores/company';
import { sortByLabel } from '../../lib/filterOptions';
import { useSystemContext } from '../../lib/systemContext';

const { t } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();
const tx = (en, es) => (ui.locale === 'es' ? es : en);

const filterUsername = ref('');
const filterEmploymentType = ref(undefined);
const filterCompany = ref(undefined);

// The payroll columns' filters (2026-12-02)
const f = reactive({ position: undefined, sede: undefined, contract_type: undefined, period: undefined, labor: undefined, contract_status: 'all', joined: null });
const filterParams = () => ({
  position: f.position || '', sede: f.sede || '', contract_type: f.contract_type || '', period: f.period || '', labor: f.labor || '',
  contract_status: f.contract_status === 'all' ? '' : f.contract_status, joined_from: f.joined?.[0] || '', joined_to: f.joined?.[1] || '',
});
const crud = useCrudTable('employees', {
  rowsKey: 'employees',
  // Server: App\Services\EmployeeRemoval (one transaction).
  deleteWarning: 'Their login is disabled and signed out of every device; open service jobs, upcoming bookings and helpdesk tickets lose their assignee so you can reassign them. History (attendance, payroll, sales) is kept.',
  params: () => ({
    username: filterUsername.value || '',
    employment_type: filterEmploymentType.value || '',
    company_id: filterCompany.value || '',
    ...filterParams(),
  }),
});
crud.fetchRows();
function reload() { crud.page.value = 1; crud.fetchRows(); }
const opt = k => (crud.payload.value?.filter_options?.[k] || []).map(v => ({ value: v, label: v }));
const statusOptions = computed(() => [
  { value: 'all', label: tx('All', 'Todos') }, { value: 'valid', label: tx('In force', 'Vigentes') }, { value: 'soon', label: tx('End in 31 days', 'Vencen en 31 días') },
  { value: 'expired', label: tx('Expired', 'Vencidos') }, { value: 'indefinite', label: tx('Indefinite', 'Indefinidos') },
]);
// WhatsApp (2026-12-02): a NEW one-device sign-in link (the previous one stops working), then WhatsApp opens with the
// message to the employee's phone (Peru's code added to a 9-digit mobile); without a phone WhatsApp asks for the contact.
const waBusy = ref(null);
function sendWhatsapp(r) {
  Modal.confirm({
    title: tx('Send a sign-in link by WhatsApp?', '¿Enviar link de acceso por WhatsApp?'),
    content: tx('A new link is made: it works only on the first phone that opens it, and any earlier link of this person stops working.',
      'Se crea un link nuevo: solo funciona en el primer celular que lo abra, y el link anterior de esta persona deja de funcionar.'),
    okText: tx('Make and send', 'Crear y enviar'), cancelText: tx('Cancel', 'Cancelar'),
    onOk: async () => {
      const w = window.open('', '_blank');
      waBusy.value = r.id;
      try {
        const res = await http.post(`employees/${r.id}/whatsapp-link`);
        let phone = String(res.phone || '').replace(/\D/g, '');
        if (phone.length === 9 && phone.startsWith('9')) phone = '51' + phone;
        const first = (res.name || '').split(' ')[0];
        const text = tx(`Hello ${first}, this is your access to Murano. Open it on YOUR phone: it will only work on the first device where you open it.\n${res.url}`,
          `Hola ${first}, este es tu acceso a Murano. Ábrelo en TU celular: solo funcionará en el primer equipo donde lo abras.\n${res.url}`);
        const href = `https://wa.me/${phone.length >= 11 ? phone : ''}?text=${encodeURIComponent(text)}`;
        if (w) w.location.href = href; else window.open(href, '_blank', 'noopener');
        message.success(tx('Link ready: send it in WhatsApp', 'Link listo: envíelo en WhatsApp'));
      } catch (e) {
        w?.close();
        message.error(e?.data?.message || tx('Could not make the link.', 'No se pudo crear el link.'));
      } finally { waBusy.value = null; }
    },
  });
}
// Excel / PDF: every row the filters select (limit -1), the columns shown.
const exporting = ref('');
async function doExport(kind) {
  exporting.value = kind;
  try {
    const data = await http.get('employees', { page: 1, limit: -1, SortField: crud.sortField?.value || 'id', SortType: crud.sortType?.value || 'desc',
      search: crud.search?.value || '', username: filterUsername.value || '', employment_type: filterEmploymentType.value || '', company_id: filterCompany.value || '', ...filterParams() });
    const rows = data?.employees || [];
    const cols = columns.value.filter(c => c.key !== 'actions');
    const title = tx('Employees', 'Empleados');
    if (kind === 'excel') await exportExcel(title, cols, rows);
    else await exportPdf(title, cols, rows, { landscape: true });
  } catch (e) {
    message.error(tx('Could not build the export.', 'No se pudo armar la exportación.'));
  } finally { exporting.value = ''; }
}

const companyOptions = computed(() =>
  sortByLabel((crud.payload.value?.companies || []).map(c => ({ value: c.id, label: c.name })))
);
// Multicompany: the header switcher decides the company; this filter only
// helps a SuperAdmin who hasn't picked one (Admins never see it).
const company = useCompanyStore();
// superadmin/AdminSystem: every company (2026-10-21) -- the filter narrows it.
const { isSystem } = useSystemContext();
const showCompanyFilter = computed(() => auth.user?.type === 'SuperAdmin' && (!company.actingCompanyId || isSystem.value));

// The *_name columns are joined display values, not DB columns — sorting them
// would feed a bad field into orderBy() (500). Sort only real columns.
// A company with its payroll loaded (Turismo, 2026-12-02) sees the payroll's own columns, in its order:
// NOMBRE, DNI, TIPO DE CONTRATO, CARGO, SEDES, INGRESO DE TRABAJO, RENOVACIÓN, TÉRMINO, PERIODO, CONDICIÓN LABORAL.
const today = new Date().toISOString().slice(0, 10);
// (from the company's options, so a filter that selects nobody does not switch the page back to the old columns)
const payrollCols = computed(() => (crud.payload.value?.filter_options?.positions || []).length > 0 || (crud.rows.value || []).some(r => r.position_title));
const dmy = v => (v ? String(v).slice(0, 10).split('-').reverse().join('-') : '');
const columns = computed(() => (payrollCols.value ? [
  // 2026-12-03: the name gets the room (it was cut), the 8-digit DNI only what it needs.
  { title: tx('Name', 'Nombre'), key: 'fullname', dataIndex: 'lastname', sorter: true, width: 320, exportValue: r => `${r.lastname || ''} ${r.firstname || ''}`.trim() },
  { title: 'DNI', dataIndex: 'dni', key: 'dni', sorter: true, width: 95 },
  { title: tx('Contract type', 'Tipo de contrato'), dataIndex: 'contract_type', key: 'contract_type' },
  { title: tx('Position', 'Cargo'), dataIndex: 'position_title', key: 'position_title', sorter: true },
  { title: tx('Location', 'Sede'), dataIndex: 'sede', key: 'sede', sorter: true },
  // Short headers (user, 2026-12-03): Inicio / Renovar en / Cese / Periodo.
  { title: tx('Start', 'Inicio'), dataIndex: 'joining_date', key: 'joining_date', sorter: true, width: 100, exportValue: r => dmy(r.joining_date) },
  { title: tx('Renew on', 'Renovar en'), dataIndex: 'contract_start', key: 'contract_start', width: 100, exportValue: r => dmy(r.contract_start) },
  { title: tx('End', 'Cese'), dataIndex: 'contract_end', key: 'contract_end', width: 100, exportValue: r => dmy(r.contract_end) },
  { title: tx('Period', 'Periodo'), dataIndex: 'contract_period', key: 'contract_period' },
  { title: tx('Labour condition', 'Condición laboral'), dataIndex: 'labor_condition', key: 'labor_condition' },
  { title: t('Action'), key: 'actions', width: 200, align: 'center' },
] : [
  { title: t('FirstName'), dataIndex: 'firstname', key: 'firstname', sorter: true },
  { title: t('LastName'), dataIndex: 'lastname', key: 'lastname', sorter: true },
  { title: t('Phone'), dataIndex: 'phone', key: 'phone', sorter: true },
  // The employee's login (linked user) and its role -- set in Edit -> System access.
  { title: t('username'), dataIndex: 'username', key: 'username', exportValue: r => r.username || '' },
  { title: t('RoleName'), dataIndex: 'role_name', key: 'role_name', exportValue: r => r.role_name || '' },
  { title: t('Company'), dataIndex: 'company_name', key: 'company_name' },
  { title: t('Department'), dataIndex: 'department_name', key: 'department_name' },
  { title: t('Designation'), dataIndex: 'designation_name', key: 'designation_name' },
  { title: t('Office_Shift'), dataIndex: 'office_shift_name', key: 'office_shift_name' },
  { title: t('Action'), key: 'actions', width: 210, align: 'center' },
]));

function resetFilters() {
  filterUsername.value = '';
  filterEmploymentType.value = undefined;
  filterCompany.value = undefined;
  crud.reload();
}
</script>

<style scoped>
.filter-label {
  margin-bottom: 4px;
  color: rgba(0, 0, 0, 0.55);
  font-size: 13px;
}
/* a contract already ended (payroll columns) */
.emp-late { color: #c62828; font-weight: 700; }
.flt-l { font-size: 12px; opacity: .7; margin-left: 4px; }
</style>
