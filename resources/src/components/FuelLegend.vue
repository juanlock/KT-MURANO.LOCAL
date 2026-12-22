<template>
  <!-- Under every table with fuel (the user's rules, 2026-11-30 / 2026-12-21): what the blue, the amber and the red mean.
       toggle = the "Real / Por km" selector of the profit boards (2026-12-21). -->
  <div class="fuel-legend">
    <a-radio-group v-if="toggle" size="small" :value="fuelMode" class="fuel-mode" @change="e => setFuelMode(e.target.value)">
      <a-radio-button value="real" :title="es ? 'Cada carga real de Repsol, completa, en la salida del bus que le sigue' : 'Each real Repsol load, whole, on the bus\'s next departure'">{{ es ? 'Real' : 'Real' }}</a-radio-button>
      <a-radio-button value="km" :title="es ? 'Las cargas Repsol del bus repartidas por los km de cada salida (compara rutas)' : 'The bus\'s Repsol loads spread over each departure\'s km (compares routes)'">{{ es ? 'Por km' : 'Per km' }}</a-radio-button>
    </a-radio-group>
    {{ es ? 'Combustible:' : 'Fuel:' }}
    <span class="fuel-ok">{{ es ? 'azul' : 'blue' }}</span> = {{ es ? 'carga real de Repsol' : 'Repsol\'s real load' }};
    <template v-if="!toggle || fuelMode === 'km'"><span class="fuel-km">{{ es ? 'ámbar' : 'amber' }}</span> = {{ es ? 'calculado por km con las cargas Repsol del bus (no es la carga del día)' : 'calculated per km from the bus\'s Repsol loads (not that day\'s load)' }};</template>
    <span class="fuel-calc">{{ es ? 'rojo' : 'red' }}</span> = {{ es ? 'digitado a mano o estimado' : 'typed by hand or estimated' }}.
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useUiStore } from '../stores/ui';
import { fuelMode, setFuelMode } from '../lib/fuelMode';

defineProps({ toggle: { type: Boolean, default: false } });
const es = computed(() => useUiStore().locale === 'es');
</script>

<style scoped>
.fuel-mode { margin-right: 8px; }
</style>
