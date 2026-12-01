<template>
  <!-- Flota -> "Valor y depreciación de buses" (user, 2026-12-01): each bus's purchase date, value, residual and useful life,
       edited in place; its depreciation per km (what the boards subtract), per year, its value today and this month's. -->
  <div class="page bv">
    <div class="bv-bar">
      <b class="bv-t">{{ tr('Bus value & depreciation', 'Valor y depreciación de buses') }}</b>
      <span class="mut">{{ tr('The boards subtract (value − residual) ÷ useful life km for every km a bus runs. A value marked "estimate" was set by us: correct it with the real one.',
        'Los tableros restan (valor − residual) ÷ vida útil en km por cada km que recorre el bus. Un valor marcado «estimado» lo pusimos nosotros: corríjalo con el real.') }}</span>
    </div>
    <a-spin :spinning="loading">
      <table class="bv-t2">
        <thead>
          <tr><th>Bus</th><th>{{ tr('Bought on', 'Fecha de compra') }}</th><th class="num">{{ tr('Value (S/)', 'Valor (S/)') }}</th><th class="num">{{ tr('Residual (S/)', 'Residual (S/)') }}</th>
            <th class="num">{{ tr('Useful life (km)', 'Vida útil (km)') }}</th><th class="num">S/ / km</th><th class="num">{{ tr('Per year', 'Por año') }}</th><th class="num">{{ tr('Value today', 'Valor hoy') }}</th>
            <th class="num">{{ tr('This month', 'Este mes') }}</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="b in rows" :key="b.id" :class="{ est: b.estimated }">
            <td><b>{{ b.name }}</b> <span class="mut">{{ b.model }}</span><span v-if="b.estimated" class="bv-est">{{ tr('estimate', 'estimado') }}</span></td>
            <td><a-date-picker v-model:value="b.purchase_date" value-format="YYYY-MM-DD" size="small" style="width: 130px" /></td>
            <td class="num"><a-input-number v-model:value="b.purchase_price" :min="0" :step="10000" size="small" style="width: 130px" /></td>
            <td class="num"><a-input-number v-model:value="b.residual_value" :min="0" :step="10000" size="small" style="width: 120px" /></td>
            <td class="num"><a-input-number v-model:value="b.useful_life_km" :min="1" :step="50000" size="small" style="width: 120px" /></td>
            <td class="num">{{ b.per_km ?? '—' }}</td>
            <td class="num">{{ b.yearly == null ? '—' : whole(b.yearly) }}</td>
            <td class="num">{{ b.book_value == null ? '—' : whole(b.book_value) }}<span v-if="b.age != null" class="mut"> ({{ b.age }} {{ tr('yrs', 'años') }})</span></td>
            <td class="num"><b>{{ whole(b.dep_period || 0) }}</b></td>
            <td><a-button size="small" type="primary" :loading="saving === b.id" @click="save(b)">{{ tr('Save', 'Guardar') }}</a-button></td>
          </tr>
        </tbody>
        <tfoot><tr><td colspan="8"><b>Total</b></td><td class="num"><b>{{ whole(rows.reduce((n, b) => n + Number(b.dep_period || 0), 0)) }}</b></td><td /></tr></tfoot>
      </table>
    </a-spin>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const tr = useTr();
const rows = ref([]);
const loading = ref(false);
const saving = ref(null);
const whole = v => Math.round(Number(v || 0)).toLocaleString('es-PE');
async function load() {
  loading.value = true;
  try { rows.value = ((await http.get('transport/bus-values')).buses || []).map(b => ({ ...b, purchase_price: b.purchase_price == null ? null : Number(b.purchase_price), residual_value: b.residual_value == null ? null : Number(b.residual_value) })); } finally { loading.value = false; }
}
async function save(b) {
  saving.value = b.id;
  try {
    await http.put(`transport/bus-values/${b.id}`, { purchase_date: b.purchase_date || null, purchase_price: b.purchase_price, residual_value: b.residual_value, useful_life_km: b.useful_life_km });
    message.success(tr('Saved', 'Guardado'));
    await load();
  } catch (e) { message.error(e?.data?.message || tr('Could not save', 'No se pudo guardar')); } finally { saving.value = null; }
}
onMounted(load);
</script>

<style scoped>
.bv-bar { display: flex; flex-direction: column; gap: 2px; margin-bottom: 10px; }
.bv-t { font-size: 16px; color: #0b3d80; }
.mut { color: #6b7280; font-size: 12px; }
.bv-t2 { width: 100%; border-collapse: collapse; font-size: 13px; font-variant-numeric: tabular-nums; background: #fff; }
.bv-t2 th { background: #d6e4f7; color: #0b3d80; text-align: left; padding: 6px 8px; }
.bv-t2 td { padding: 4px 8px; border-bottom: 1px solid #eef1f5; }
.bv-t2 .num { text-align: right; }
.bv-t2 tfoot td { background: #f3f6fb; }
.bv-est { margin-left: 6px; font-size: 11px; padding: 0 6px; border-radius: 8px; background: #fff3cd; color: #8a5a00; }
</style>
