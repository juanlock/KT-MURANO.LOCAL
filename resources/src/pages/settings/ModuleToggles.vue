<template>
  <a-card :loading="loading">
    <a-alert
      type="info"
      show-icon
      message="Turn business modules on or off"
      description="For the selected company: a disabled module disappears from the sidebar, its pages become unreachable and the server refuses its requests, for every user and role of that company (the SuperAdmin always sees every module). Roles keep their permissions and no data is deleted — switching a module back on restores it exactly as it was."
      style="margin-bottom: 16px"
    />

    <div class="mt-toolbar">
      <a-space>
        <a-button size="small" @click="setAll(true)">Enable all</a-button>
        <a-button size="small" @click="setAll(false)">Disable all</a-button>
        <a-tooltip v-if="typeModules.length" :title="`Turns on the modules a ${typeLabel} company starts with and turns the others off (saved with Submit).`">
          <a-button size="small" @click="applyType">Modules of {{ typeLabel }}</a-button>
        </a-tooltip>
      </a-space>
      <a-space>
        <a-button danger :loading="resetting" @click="confirmReset">
          <template #icon><UndoOutlined /></template>
          {{ $t('Reset_to_Default') }}
        </a-button>
        <a-button type="primary" :disabled="!dirty" :loading="saving" @click="save">
          <template #icon><SaveOutlined /></template>
          {{ $t('submit') }}
        </a-button>
      </a-space>
    </div>

    <!-- SuperAdmin only (2026-10-25): copy another company's modules and menu order into this one. -->
    <div v-if="isSuper" class="mt-copy">
      <div class="mt-copy-h"><CopyOutlined /> Copy from another company</div>
      <div class="mt-copy-row">
        <a-select
          v-model:value="copyFrom" show-search option-filter-prop="label" :options="companyOptions"
          placeholder="Company to copy from" style="min-width: 240px; flex: 1"
        />
        <a-checkbox v-model:checked="copyModules">Modules</a-checkbox>
        <a-checkbox v-model:checked="copyMenu">Menu order (Manage Menu)</a-checkbox>
        <a-button :disabled="!copyFrom || (!copyModules && !copyMenu)" :loading="copying" @click="confirmCopy">Copy</a-button>
      </div>
      <div class="mt-copy-hint">Into <b>{{ companyStore.activeCompanyName || 'the company picked in the top bar' }}</b>. Its current modules / menu are replaced; roles and permissions are not touched.</div>
    </div>

    <div class="mt-list">
      <div v-for="mod in modules" :key="mod.key" class="mt-row" :class="{ 'mt-off': !flags[mod.key] }">
        <span class="mt-icon">
          <component :is="mod.iconCmp" v-if="mod.iconCmp" :size="18" />
          <AppstoreOutlined v-else />
        </span>
        <div class="mt-text">
          <div class="mt-label">{{ mod.label }}</div>
          <div class="mt-desc">{{ mod.description }}</div>
        </div>
        <a-switch v-model:checked="flags[mod.key]" @change="dirty = true" />
      </div>
    </div>
  </a-card>
</template>

<script setup>
/**
 * Module toggles — the "modules" section of System Settings.
 *
 * One switch per optional business module (Hospital, Fleet, Projects, HRM…).
 * Persists a {key: bool} map via PUT/DELETE module_flags; keys are the
 * top-level menu.js ids catalogued in config/modules.js. After a save the map
 * is written back onto auth.user.module_flags so the sidebar and router react
 * immediately without a reload. Missing key / null map = module enabled.
 */
import { ref, reactive, computed, onMounted } from 'vue';
import { message, Modal } from 'ant-design-vue';
import { useI18n } from 'vue-i18n';
import { SaveOutlined, UndoOutlined, AppstoreOutlined, CopyOutlined } from '@ant-design/icons-vue';
import { useCompanyStore } from '../../stores/company';
import { TOGGLEABLE_MODULES, isModuleEnabled, moduleRestrictedTypes } from '../../config/modules';
import { MENU } from '../../config/menu';
import { MENU_ICONS } from '../../config/menuIcons';
import { useAuthStore } from '../../stores/auth';
import http from '../../lib/http';
import { sortByLabel } from '../../lib/filterOptions';

const { t } = useI18n();
const auth = useAuthStore();

// Reuse each module's sidebar icon so the list reads like the navigation
// (also nested entries, e.g. Real Estate inside Store). Alphabetical.
const iconByKey = {};
(function walk(list) {
  for (const e of list) {
    if (e.key && e.icon && !iconByKey[e.key]) iconByKey[e.key] = MENU_ICONS[e.icon];
    if (e.children) walk(e.children);
  }
})(MENU);
// The acting company's business type (from GET module_flags): sector-locked
// modules (transport/b2b) are hidden for any other type -- the SuperAdmin can't
// even see or assign them (absolute lock, 2026-12-04).
const businessType = ref('');
const modules = computed(() => sortByLabel(TOGGLEABLE_MODULES
  .filter(m => {
    const types = moduleRestrictedTypes(m.key);
    return !types || types.includes(businessType.value);
  })
  .map(m => ({ ...m, iconCmp: iconByKey[m.key] }))));

const loading = ref(true);
const saving = ref(false);
const resetting = ref(false);
const dirty = ref(false);
const flags = reactive({});

function applyFlags(map) {
  // isModuleEnabled: a missing key = on, except modules that are off by default (ZATCA).
  for (const m of TOGGLEABLE_MODULES) {
    flags[m.key] = isModuleEnabled(map, m.key);
  }
}

function setAll(value) {
  // "Enable all" never turns on a module that is off by default (ZATCA): only by hand.
  for (const m of TOGGLEABLE_MODULES) {
    if (value && m.defaultOff) continue;
    flags[m.key] = value;
  }
  dirty.value = true;
}

// The company's business type and the modules it starts with (BusinessTypes::modules).
const typeModules = ref([]);
const typeLabel = ref('');
function applyType() {
  for (const m of TOGGLEABLE_MODULES) flags[m.key] = typeModules.value.includes(m.key);
  dirty.value = true;
}

async function save() {
  saving.value = true;
  try {
    const payload = {};
    for (const m of TOGGLEABLE_MODULES) payload[m.key] = !!flags[m.key];
    await http.put('module_flags', { flags: payload });
    // Live-update this session; other users get the change at next boot.
    if (auth.user) auth.user.module_flags = payload;
    dirty.value = false;
    message.success(t('Successfully_Updated'));
  } catch (e) {
    message.error(e?.message || t('InvalidData'));
  } finally {
    saving.value = false;
  }
}

// Reset to default = the modules this company's business type starts with
// (a barber shop gets the barber modules, never Hospital), the rest off.
function confirmReset() {
  Modal.confirm({
    title: t('Reset_to_Default'),
    content: typeModules.value.length
      ? `Turn on the modules a ${typeLabel.value} company starts with and turn the others off?`
      : 'Re-enable every module for all users?',
    okText: t('Reset_to_Default'),
    okType: 'danger',
    onOk: reset,
  });
}

async function reset() {
  resetting.value = true;
  try {
    if (typeModules.value.length) {
      const payload = {};
      for (const m of TOGGLEABLE_MODULES) payload[m.key] = typeModules.value.includes(m.key);
      await http.put('module_flags', { flags: payload });
      if (auth.user) auth.user.module_flags = payload;
      applyFlags(payload);
    } else {
      await http.delete('module_flags');
      if (auth.user) auth.user.module_flags = null;
      applyFlags(null);
    }
    dirty.value = false;
    message.success(t('Successfully_Updated'));
  } catch (e) {
    message.error(e?.message || t('InvalidData'));
  } finally {
    resetting.value = false;
  }
}

// ---- copy modules / menu order from another company (SuperAdmin only)
const companyStore = useCompanyStore();
const isSuper = computed(() => auth.user?.type === 'SuperAdmin');
const companyOptions = computed(() => sortByLabel(companyStore.companies
  .filter(c => c.id !== 999 && c.id !== companyStore.actingCompanyId)
  .map(c => ({ value: c.id, label: c.name }))));
const copyFrom = ref(null);
const copyModules = ref(true);
const copyMenu = ref(true);
const copying = ref(false);
function confirmCopy() {
  const from = companyOptions.value.find(o => o.value === copyFrom.value)?.label;
  const what = [copyModules.value && 'modules', copyMenu.value && 'menu order'].filter(Boolean).join(' and ');
  Modal.confirm({
    title: `Copy the ${what} of ${from}?`,
    content: `They replace the ${what} of ${companyStore.activeCompanyName || 'this company'}. This cannot be undone from here.`,
    okText: 'Copy',
    okType: 'danger',
    onOk: copy,
  });
}
async function copy() {
  copying.value = true;
  try {
    const res = await http.post('settings/copy_company_layout', { from_company_id: copyFrom.value, modules: copyModules.value, menu: copyMenu.value });
    if (copyModules.value) {
      applyFlags(res.module_flags || null);
      if (auth.user) auth.user.module_flags = res.module_flags || null;
      dirty.value = false;
    }
    message.success(copyMenu.value ? `Copied (${res.menu_items} menu items). Reloading the menu…` : 'Modules copied.');
    // The side menu is built at boot: reload it to show the copied order.
    if (copyMenu.value) setTimeout(() => window.location.reload(), 900);
  } catch (e) {
    message.error(e?.data?.message || e?.message || t('InvalidData'));
  } finally {
    copying.value = false;
  }
}

onMounted(async () => {
  companyStore.load();
  try {
    const data = await http.get('module_flags');
    businessType.value = data?.business_type || '';
    applyFlags(data?.module_flags || null);
    typeModules.value = data?.type_modules || [];
    typeLabel.value = data?.business_type_label || '';
  } catch (e) {
    applyFlags(null);
  } finally {
    loading.value = false;
  }
});
</script>

<style scoped>
.mt-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 12px;
}
.mt-copy {
  border: 1px dashed rgba(22, 119, 255, 0.45);
  background: rgba(22, 119, 255, 0.04);
  border-radius: 8px;
  padding: 10px 12px;
  margin-bottom: 14px;
}
.mt-copy-h {
  font-weight: 600;
  margin-bottom: 8px;
}
.mt-copy-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}
.mt-copy-hint {
  color: #8c8c8c;
  font-size: 12.5px;
  margin-top: 6px;
}
.mt-list {
  display: flex;
  flex-direction: column;
}
.mt-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 4px;
  border-bottom: 1px solid rgba(128, 128, 128, 0.14);
}
.mt-row:last-child {
  border-bottom: none;
}
.mt-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: rgba(128, 128, 128, 0.1);
  flex: none;
}
.mt-text {
  flex: 1;
  min-width: 0;
}
.mt-label {
  font-weight: 600;
}
.mt-desc {
  color: #8c8c8c;
  font-size: 12.5px;
}
.mt-off .mt-label,
.mt-off .mt-icon {
  opacity: 0.55;
}
</style>
