<template>
  <a-spin :spinning="busy">
    <a-form v-if="look" :label-col="{ style: { width: '190px' } }" label-align="left" :colon="false" style="max-width: 820px">
      <a-form-item :label="tr('Notice on top', 'Aviso superior')" :extra="tr('Empty: no notice.', 'Vacío: sin aviso.')"><a-input v-model:value="look.notice" :maxlength="200" /></a-form-item>
      <a-form-item :label="tr('Show in Google', 'Mostrar en Google')"><a-switch v-model:checked="look.search" /></a-form-item>
      <a-form-item v-if="look.color" :label="tr('Main colour', 'Color principal')"><input v-model="look.color" type="color" :aria-label="tr('Main colour', 'Color principal')" /></a-form-item>
      <a-form-item v-if="look.color_dark" :label="tr('Dark colour', 'Color oscuro')"><input v-model="look.color_dark" type="color" :aria-label="tr('Dark colour', 'Color oscuro')" /></a-form-item>
      <a-button type="primary" :loading="busy" @click="save">{{ tr('Save', 'Guardar') }}</a-button>
    </a-form>
  </a-spin>
</template>

<script setup>
/** Admin Website -> Appearance (2027-01-01), SuperAdmin only: notice, search engines and colours of a ready-made website. */
import { onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const tr = useTr();
const look = ref(null);
const busy = ref(false);
async function run(call, ok) {
  busy.value = true;
  try { look.value = await call(); if (ok) message.success(ok); } catch (e) { message.error(e?.response?.data?.message || tr('It could not be saved', 'No se pudo guardar')); } finally { busy.value = false; }
}
const save = () => run(() => http.put('admin/website/look', look.value), tr('Saved. It is on the website.', 'Guardado. Ya está en el sitio web.'));
onMounted(() => run(() => http.get('admin/website/look')));
</script>
