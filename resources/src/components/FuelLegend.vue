<template>
  <!-- Under every table with fuel (the user's rule, 2026-11-30): what the blue and the red mean. -->
  <div class="fuel-legend">
    {{ es ? 'Combustible:' : 'Fuel:' }}
    <span class="fuel-ok">{{ es ? 'azul' : 'blue' }}</span> = {{ es ? 'validado con las cargas de Repsol' : 'validated with Repsol\'s loads' }};
    <span class="fuel-calc">{{ es ? 'rojo' : 'red' }}</span> = {{ es ? 'digitado a mano o calculado (no validado)' : 'typed by hand or calculated (not validated)' }}.
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useUiStore } from '../stores/ui';

const es = computed(() => useUiStore().locale === 'es');
</script>
