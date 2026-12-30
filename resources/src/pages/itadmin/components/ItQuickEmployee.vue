<template>
  <!-- Quick "New employee" (HTD-IT v359, 2026-12-29) from the Home office form: only the basics, two fields per row. The login is made
       as for any employee; the e-mails and their passwords go to the Passwords vault, linked to the person. -->
  <a-modal :open="open" :title="L('New employee', 'Nuevo empleado')" width="640px" :ok-text="L('Save', 'Guardar')" :cancel-text="L('Cancel', 'Cancelar')" :confirm-loading="saving"
    :ok-button-props="{ disabled: !o }" destroy-on-close @cancel="emit('update:open', false)" @ok="save">
    <a-form layout="vertical" class="qe" autocomplete="off">
      <a-row :gutter="12">
        <a-col :xs="24" :md="12"><a-form-item :label="L('First name', 'Nombres')" required><a-input v-model:value="f.firstname" /></a-form-item></a-col>
        <a-col :xs="24" :md="12"><a-form-item :label="L('Last name', 'Apellidos')" required><a-input v-model:value="f.lastname" /></a-form-item></a-col>
        <a-col :xs="24" :md="12"><a-form-item :label="L('Gender', 'Género')" required>
          <a-select v-model:value="f.gender" :options="[{ value: 'female', label: L('Female', 'Femenino') }, { value: 'male', label: L('Male', 'Masculino') }]" />
        </a-form-item></a-col>
        <a-col :xs="24" :md="12"><a-form-item :label="L('Designation', 'Cargo')" required>
          <a-select v-model:value="f.designation_id" show-search option-filter-prop="label" :options="designations" :dropdown-style="{ minWidth: '260px' }" />
        </a-form-item></a-col>
        <template v-if="o?.passwords">
          <a-col :xs="24" :md="12"><a-form-item :label="L('Personal e-mail', 'Correo personal')"><a-input v-model:value="f.personal_email" autocomplete="off" /></a-form-item></a-col>
          <a-col :xs="24" :md="12"><a-form-item :label="L('Personal e-mail password (vault)', 'Clave del correo personal (baúl)')"><a-input-password v-model:value="f.personal_password" autocomplete="new-password" /></a-form-item></a-col>
          <a-col :xs="24" :md="12"><a-form-item :label="L('Company mailbox', 'Correo de la compañía')">
            <a-input v-model:value="f.company_login" autocomplete="off" :addon-after="o.domain && !f.company_login.includes('@') ? '@' + o.domain : undefined" @change="touched = true" />
          </a-form-item></a-col>
          <a-col :xs="24" :md="12"><a-form-item :label="L('Company mailbox password (vault)', 'Clave del correo de la compañía (baúl)')">
            <a-input-password v-model:value="f.company_password" autocomplete="new-password" :placeholder="o.has_branch_default ? L('blank = the location\'s default', 'vacío = la de la ubicación') : ''" />
          </a-form-item></a-col>
        </template>
      </a-row>
    </a-form>
  </a-modal>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { message } from 'ant-design-vue';
import { sortByLabel } from '../../../lib/filterOptions';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const props = defineProps({ open: { type: Boolean, default: false }, locationId: { type: Number, default: null } });
const emit = defineEmits(['update:open', 'created']);
const L = useTr();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const o = ref(null);
const saving = ref(false);
const touched = ref(false);
const blank = () => ({ firstname: '', lastname: '', gender: undefined, designation_id: undefined, personal_email: '', personal_password: '', company_login: '', company_password: '' });
const f = reactive(blank());
const designations = computed(() => sortByLabel((o.value?.designations || []).map(d => ({ value: d.id, label: `${d.designation} (${d.department})` }))));
watch(() => props.open, async v => {
  if (!v) return;
  Object.assign(f, blank()); touched.value = false; o.value = null;
  try { o.value = await http.get('itadmin/employees-quick', { location_id: props.locationId || undefined }); } catch (e) { message.error(errorOf(e)); }
});
// first.last proposed for the mailbox until somebody types another one
const slug = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim().split(/\s+/)[0].replace(/[^a-z0-9-]/g, '');
watch(() => [f.firstname, f.lastname], () => { if (!touched.value && o.value?.domain) f.company_login = [slug(f.firstname), slug(f.lastname)].filter(Boolean).join('.'); });

async function save() {
  if (!f.firstname.trim() || !f.lastname.trim() || !f.gender || !f.designation_id) { message.warning(L('Fill the name, gender and designation.', 'Llena el nombre, el género y el cargo.')); return; }
  saving.value = true;
  try {
    const r = await http.post('itadmin/employees-quick', { ...f, location_id: props.locationId || null });
    message.success(L(`${r.name} added`, `${r.name} agregado(a)`));
    emit('update:open', false);
    emit('created', r);
  } catch (e) { message.error(errorOf(e)); } finally { saving.value = false; }
}
</script>

<style scoped>
.qe :deep(.ant-form-item) { margin-bottom: 8px; }
</style>
