<template>
  <div class="page">
    <!-- IT Admin -> Employees as HTD-IT's employees/index (2026-12-14): Photo · Name · Email · Designation · Gender · Ext · Group ·
         Main office number · At work · Status; Ext and Group edited in place. The person's page = /itadmin/employees/:id. -->
    <ItTable ref="tbl" endpoint="itadmin/employees-list" storage-id="employees" :title="L('Employees list', 'Lista de empleados')" :columns="columns"
      :params="() => ({ itt: 1 })" :quick-view="r => router.push(`/itadmin/employees/${r.id}`)" :export-name="L('Employees', 'Empleados')"
      :inline-url="can.manage ? 'itadmin/employees-list/:id/inline' : ''">
      <template #add>
        <router-link v-if="canHr" to="/hrm/employees/create" class="itl-btn itl-btn--primary"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</router-link>
      </template>
      <template #actions="{ record }">
        <a :title="L('Open', 'Abrir')" @click="router.push(`/itadmin/employees/${record.id}`)"><img :src="avatar(record.avatar)" alt="" class="em-photo" /></a>
      </template>
      <template #status="{ record }">
        <span class="em-st" :class="record.status === 'Active' ? 'on' : 'off'">{{ record.status === 'Active' ? L('Active', 'Activo') : L('Inactive', 'Inactivo') }}</span>
      </template>
    </ItTable>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import ItTable from './components/ItTable.vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { useBarTitle } from '../../composables/useBarTitle';
import { useAuthStore } from '../../stores/auth';

const L = useTr();
useBarTitle(() => L('Employees', 'Empleados'));
const router = useRouter();
const tbl = ref(null);
const opts = ref({});
const can = computed(() => opts.value.can || {});
const auth = useAuthStore();
const canHr = computed(() => auth.can('add_employee'));

const avatar = a => { a = a || 'no_avatar.png'; return a.includes('/') ? (a.startsWith('/') ? a : `/${a}`) : `/images/avatar/${a}`; };
const groups = g => String(g || '').split(';').map(s => s.trim()).filter(Boolean).join(' · ');
const columns = computed(() => [
  { key: 'name', title: L('Name', 'Nombre'), core: true },
  { key: 'email', title: 'Email' },
  { key: 'designation', title: L('Designation', 'Cargo') },
  { key: 'gender', title: L('Gender', 'Género') },
  { key: 'ext', title: 'Ext', code: true, editable: { field: 'ext' } },
  { key: 'ring_groups', title: L('Group', 'Grupo'), editable: { field: 'ring_groups', type: 'textarea' }, format: r => groups(r.ring_groups) },
  { key: 'main_phone', title: L('Main office number', 'Teléfono de la oficina') },
  { key: 'at_work', title: L('At work', 'Antigüedad') },
  { key: 'location', title: L('Location', 'Ubicación'), hidden: true },
  { key: 'mobile', title: L('Mobile', 'Celular'), hidden: true },
  { key: 'did_phone', title: L('DID External', 'DID externo'), hidden: true },
  { key: 'home_phone', title: L('Home phone', 'Teléfono de casa'), hidden: true },
  { key: 'ad_username', title: L('AD user', 'Usuario AD'), hidden: true },
  { key: 'joining_date', title: L('Joining date', 'Fecha de ingreso'), type: 'date', hidden: true },
]);
onMounted(async () => { try { opts.value = await http.get('itadmin/options'); } catch { /* the list still loads */ } });
</script>

<style scoped>
.em-photo { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; }
.em-st { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600; }
.em-st.on { background: #dcfce7; color: #166534; }
.em-st.off { background: #f1f5f9; color: #64748b; }
</style>
