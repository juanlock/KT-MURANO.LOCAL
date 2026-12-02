<template>
  <!-- Settings -> Logins de la compañía (2026-12-01): the same screen as the profile menu's drawer, as a page. -->
  <a-card :title="tr('Company logins', 'Logins de la compañía')" size="small">
    <a-alert v-if="noCompany" type="warning" show-icon :message="tr('Pick a company in the header first.', 'Primero elija una compañía arriba.')" />
    <LoginsDrawer v-else inline :open="true" />
  </a-card>
</template>

<script setup>
import LoginsDrawer from '../../components/LoginsDrawer.vue';
import { useTr } from '../../lib/useTr';
import { useSystemContext } from '../../lib/systemContext';

const tr = useTr();
// The SuperAdmin works on the company picked in the header; with AdminSystem (999) there is none.
const { isSystem: noCompany } = useSystemContext();
</script>
