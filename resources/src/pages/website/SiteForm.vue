<template>
  <a-spin :spinning="busy">
    <a-empty v-if="loaded && !form" :description="tr('The website has no contact form yet. Add one in Structure → Add section.', 'El sitio todavía no tiene formulario de contacto. Agrégalo en Estructura → Agregar sección.')" />
    <template v-else-if="form">
      <h3 class="sec-h">{{ tr('Boxes of the form', 'Casillas del formulario') }}</h3>
      <div class="sf-scroll"><table class="sf">
        <thead><tr><th>{{ tr('Name', 'Nombre') }}</th><th style="width: 190px">{{ tr('Type', 'Tipo') }}</th><th>{{ tr('Options', 'Opciones') }}</th><th style="width: 90px">{{ tr('Required', 'Obligatorio') }}</th><th style="width: 110px"></th></tr></thead>
        <tbody>
          <tr v-for="(f, i) in form.fields" :key="f.key || f._k">
            <td><a-input v-model:value="f.label" :maxlength="255" :aria-label="tr('Name', 'Nombre')" /></td>
            <td><a-select v-model:value="f.type" :options="typeOptions(f)" style="width: 100%" :aria-label="tr('Type', 'Tipo')" /></td>
            <td><a-select v-if="CHOICES.includes(f.type)" v-model:value="f.options" mode="tags" :open="false" style="width: 100%" :placeholder="tr('Type one and press Enter', 'Escribe una y pulsa Enter')" /></td>
            <td><a-switch v-if="!LAYOUT.includes(f.type)" v-model:checked="f.required" size="small" :aria-label="tr('Required', 'Obligatorio')" /></td>
            <td class="sf-act">
              <a-button type="text" size="small" :disabled="i === 0" :title="tr('Move up', 'Subir')" :aria-label="tr('Move up', 'Subir')" @click="move(i, -1)"><template #icon><ArrowUpOutlined /></template></a-button>
              <a-button type="text" size="small" :disabled="i === form.fields.length - 1" :title="tr('Move down', 'Bajar')" :aria-label="tr('Move down', 'Bajar')" @click="move(i, 1)"><template #icon><ArrowDownOutlined /></template></a-button>
              <a-button type="text" size="small" danger :title="tr('Remove', 'Quitar')" :aria-label="tr('Remove', 'Quitar')" @click="form.fields.splice(i, 1)"><template #icon><DeleteOutlined /></template></a-button>
            </td>
          </tr>
        </tbody>
      </table></div>
      <a-button style="margin: 8px 0 16px" @click="add"><template #icon><PlusOutlined /></template>{{ tr('Add box', 'Agregar casilla') }}</a-button>

      <h3 class="sec-h">{{ tr('When someone writes', 'Cuando alguien escribe') }}</h3>
      <a-form :label-col="{ style: { width: '190px' } }" label-align="left" :colon="false" style="max-width: 820px">
        <a-form-item :label="tr('Send the messages to', 'Enviar los mensajes a')" :extra="tr('Empty: the company\'s administrators.', 'Vacío: los administradores de la compañía.')">
          <a-select v-model:value="form.settings.notify_emails" mode="tags" :open="false" placeholder="correo@ejemplo.com" />
        </a-form-item>
        <a-form-item :label="tr('Thank-you message', 'Mensaje de gracias')" required><a-textarea v-model:value="form.settings.success_message" :auto-size="{ minRows: 2, maxRows: 6 }" :maxlength="1000" /></a-form-item>
        <a-form-item :label="tr('Copy to the visitor', 'Copia al visitante')"><a-switch v-model:checked="form.settings.confirm_email" /></a-form-item>
        <a-form-item :label="tr('Button text', 'Texto del botón')" required><a-input v-model:value="form.settings.submit_text" :maxlength="60" style="max-width: 260px" /></a-form-item>
        <a-form-item :label="tr('Button colour', 'Color del botón')"><input v-model="form.settings.primary_color" type="color" :aria-label="tr('Button colour', 'Color del botón')" /></a-form-item>
      </a-form>
      <a-space><a-button type="primary" :loading="busy" @click="save">{{ tr('Save', 'Guardar') }}</a-button><a-button @click="load">{{ tr('Discard changes', 'Descartar cambios') }}</a-button></a-space>
    </template>
  </a-spin>
</template>

<script setup>
/** Admin Website -> Contact form (2027-01-01): the Murano form the website shows. Messages arrive in the Forms module. */
import { onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';
import { ArrowDownOutlined, ArrowUpOutlined, DeleteOutlined, PlusOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const CHOICES = ['select', 'radio', 'checkbox'];
const LAYOUT = ['heading', 'paragraph', 'divider', 'tab'];
const tr = useTr();
const form = ref(null);
const loaded = ref(false);
const busy = ref(false);
const TYPES = {
  text: () => tr('Short text', 'Texto corto'), textarea: () => tr('Long text', 'Texto largo'), email: () => tr('E-mail', 'Correo'), phone: () => tr('Phone', 'Teléfono'),
  number: () => tr('Number', 'Número'), date: () => tr('Date', 'Fecha'), select: () => tr('List', 'Lista'), radio: () => tr('One option', 'Una opción'), checkbox: () => tr('Several options', 'Varias opciones'), file: () => tr('File', 'Archivo'),
};
// A type this screen doesn't offer (heading, hidden...) stays as it is.
const typeOptions = f => [...Object.keys(TYPES), ...(TYPES[f.type] ? [] : [f.type])].map(k => ({ value: k, label: TYPES[k] ? TYPES[k]() : k }));
const fail = e => { const r = e?.response; message.error(Object.values(r?.data?.errors || {})[0]?.[0] || r?.data?.message || tr('It could not be saved', 'No se pudo guardar')); };
const put = r => { form.value = r.form && { ...r.form, fields: r.form.fields.map(f => ({ ...f, options: f.options || [] })) }; };

async function load() {
  busy.value = true;
  try { put(await http.get('admin/website/contact-form')); } catch (e) { fail(e); } finally { busy.value = false; loaded.value = true; }
}
function add() { form.value.fields.push({ _k: Date.now(), type: 'text', label: '', required: false, options: [] }); }
function move(i, d) { const a = form.value.fields; [a[i], a[i + d]] = [a[i + d], a[i]]; }
async function save() {
  busy.value = true;
  try {
    const { version, fields, settings } = form.value;
    put(await http.put('admin/website/contact-form', { version, settings, fields: fields.map(({ _k, ...f }) => f) }));
    message.success(tr('Saved. It is on the website.', 'Guardado. Ya está en el sitio web.'));
  } catch (e) {
    fail(e);
    if (e?.response?.status === 409) await load();
  } finally { busy.value = false; }
}
onMounted(load);
</script>

<style scoped>
.sf-scroll { overflow-x: auto; }
.sf { width: 100%; min-width: 720px; border-collapse: collapse; }
.sf th, .sf td { padding: 5px 8px 5px 0; text-align: left; }
.sf-act { white-space: nowrap; text-align: right; }
</style>
