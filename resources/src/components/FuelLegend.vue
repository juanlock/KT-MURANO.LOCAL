<template>
  <!-- Under every table with fuel (the user's rules, 2026-11-30 / 2026-12-21): what the blue, the amber and the red mean. -->
  <div class="fuel-legend">
    {{ es ? 'Combustible:' : 'Fuel:' }}
    <span class="fuel-ok">{{ es ? 'azul' : 'blue' }}</span> = {{ es ? 'carga real de Repsol' : 'Repsol\'s real load' }};
    <span class="fuel-km">{{ es ? 'ámbar' : 'amber' }}</span> = {{ es ? 'calculado por km con las cargas Repsol del bus (no es la carga del día)' : 'calculated per km from the bus\'s Repsol loads (not that day\'s load)' }};
    <span class="fuel-calc">{{ es ? 'rojo' : 'red' }}</span> = {{ es ? 'digitado a mano o estimado' : 'typed by hand or estimated' }}.
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useUiStore } from '../stores/ui';

const es = computed(() => useUiStore().locale === 'es');
</script>
