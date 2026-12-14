<template>
  <div class="page kb-page">
    <!-- IT Admin -> Knowledge Base, as HTD-IT's (2026-12-13, admin/knowledge-base/index + list + _article + _form):
         top = title + [Picker Mode] [Table Mode] [Add], the main groups only while Picker Mode is on;
         left = category drop list + search + the procedure list; right = the chosen procedure (?article=ID) or its form.
         Table Mode = every procedure in the IT Admin table. ?only=1 (an application's Procedures) = just the procedure. -->
    <template v-if="mode === 'table'">
      <ItTable ref="tbl" endpoint="itadmin/kb" :inline-url="can.manage ? 'itadmin/kb/:id/inline' : ''" storage-id="kb" :title="L('Knowledge Base — all procedures', 'Base de conocimiento — todos los procedimientos')"
        :columns="tableColumns" :status-toggle="can.manage ? toggleStatus : null" :quick-view="r => pickArticle(r.id)" :export-name="L('Knowledge Base', 'Base de conocimiento')">
        <template #add>
          <button class="itl-btn" @click="setMode('picker')"><i class="fa-solid fa-arrow-left" /> {{ L('Procedures', 'Procedimientos') }}</button>
          <button v-if="can.manage" class="itl-btn itl-btn--primary" @click="pickNew()"><i class="fa fa-plus" /> {{ L('Add', 'Agregar') }}</button>
        </template>
        <template #actions="{ record }">
          <a :title="L('Open procedure', 'Abrir procedimiento')" @click="pickArticle(record.id)"><i class="fa fa-eye" /></a>
          <a v-if="can.manage" :title="L('Edit procedure', 'Editar procedimiento')" @click="pickArticle(record.id, true)"><i class="fa fa-pen" /></a>
        </template>
      </ItTable>
    </template>

    <template v-else>
      <div v-if="!only" class="kb-top">
        <div class="kb-top-head">
          <h2><i class="fa fa-book" /> {{ L('Knowledge Base', 'Base de conocimiento') }} <small>{{ meta.active || 0 }} {{ L('procedures', 'procedimientos') }}</small></h2>
          <div class="kb-toolbar">
            <!-- Picker Mode: shows / hides the group buttons; always starts OFF (HTD-IT 2026-11-30) -->
            <button type="button" class="kb-tbtn kb-picker-btn" :class="{ 'is-on': picker }" :aria-pressed="picker" :title="L('Picker Mode: show the group buttons (off by default)', 'Modo selector: muestra los botones de grupos (apagado por defecto)')" @click="togglePicker">
              <i class="fa-solid" :class="picker ? 'fa-toggle-on' : 'fa-toggle-off'" /> Picker Mode
            </button>
            <button type="button" class="kb-tbtn kb-tool-btn" :title="L('All procedures in the standard table (filters, columns, Group)', 'Todos los procedimientos en la tabla estándar (filtros, columnas, agrupar)')" @click="setMode('table')">
              <i class="fa-solid fa-table-list" /> Table Mode
            </button>
            <button v-if="can.manage" type="button" class="kb-tbtn kb-tbtn-primary" :title="L('Write a new procedure here (in the chosen group)', 'Escribe un procedimiento nuevo aquí (en el grupo elegido)')" @click="openNew(state.category)">
              <i class="fa-solid fa-plus" /> {{ L('Add', 'Agregar') }}
            </button>
          </div>
        </div>
        <div v-show="picker" class="kb-groups" role="group">
          <button type="button" class="kb-grp" :class="{ 'is-active': state.group === '' }" style="--g: #475569" @click="pickGroup('')"><i class="fa-solid fa-layer-group" /> {{ L('All', 'Todos') }} <strong>{{ meta.active || 0 }}</strong></button>
          <button v-for="(g, i) in meta.groups || []" :key="g.key" type="button" class="kb-grp" :class="{ 'is-active': state.group === g.key }" :style="{ '--g': PALETTE[i % PALETTE.length] }" @click="pickGroup(g.key)">
            <i :class="g.icon" /> {{ g.label }} <strong>{{ g.count }}</strong>
          </button>
          <button v-if="meta.other" type="button" class="kb-grp" :class="{ 'is-active': state.group === 'OTHER' }" style="--g: #64748b" :title="L('Every smaller category (also in the drop list)', 'Todas las categorías pequeñas (también en la lista)')" @click="pickGroup('OTHER')">
            <i class="fa-solid fa-ellipsis" /> {{ L('Other', 'Otros') }} <strong>{{ meta.other }}</strong>
          </button>
        </div>
      </div>

      <div class="kb-split" :class="{ 'is-expanded': expanded || only }">
        <aside v-if="!only" class="kb-side">
          <select v-model="state.category" class="kb-select" :aria-label="L('Category', 'Categoría')" @change="pickCategory">
            <option value="">{{ L('All categories', 'Todas las categorías') }}</option>
            <option v-for="c in meta.categories || []" :key="c.value" :value="c.value">{{ c.value }} ({{ c.count }})</option>
          </select>
          <div class="kb-search">
            <i class="fa fa-magnifying-glass" />
            <input ref="searchEl" v-model="state.q" type="text" autocomplete="off" spellcheck="false" :placeholder="L('Search titles and text (vpn, backup, #12…)', 'Busca en títulos y texto (vpn, respaldo, #12…)')"
              @input="queueSearch" @keydown.enter.prevent="list[0]?.items[0] && load(list[0].items[0].id)" @keydown.esc="state.q = ''; queueSearch()" />
            <button v-if="state.q" type="button" :aria-label="L('Clear search', 'Borrar búsqueda')" @click="state.q = ''; queueSearch(); searchEl?.focus()"><i class="fa-solid fa-xmark" /></button>
          </div>
          <div class="kb-side-meta">
            <span>{{ count }} {{ count === 1 ? L('procedure', 'procedimiento') : L('procedures', 'procedimientos') }}{{ state.q ? ' ' + L('found', 'encontrados') : '' }}</span>
            <label><input v-model="state.inactive" type="checkbox" @change="refresh" /> {{ L('Inactive too', 'También inactivos') }}</label>
          </div>
          <div class="kb-list" :class="{ 'is-loading': listLoading }" role="listbox">
            <template v-for="g in list" :key="g.category">
              <div class="kb-list-group">{{ g.category }} <span>{{ g.items.length }}</span></div>
              <button v-for="it in g.items" :key="it.id" type="button" class="kb-list-item" :class="{ 'is-inactive': it.inactive, 'is-active': it.id === selectedId }" role="option" @click="load(it.id)">
                <span class="kb-num">{{ it.number ? '#' + it.number : '' }}</span>
                <span class="kb-list-title"><span class="kb-title" :class="it.highlight && 'kb-' + it.highlight">{{ it.title }}</span><small v-if="it.subtitle">{{ it.subtitle }}</small></span>
                <span v-if="it.inText" class="kb-tag">{{ L('in text', 'en el texto') }}</span>
              </button>
            </template>
            <div v-if="!list.length && !listLoading" class="kb-empty">{{ L('No procedure matches.', 'Ningún procedimiento coincide.') }}</div>
          </div>
        </aside>

        <section ref="mainEl" class="kb-main" :style="{ opacity: busy ? 0.5 : 1 }">
          <!-- the form (Add / Edit) in this right section -->
          <div v-if="form" class="kb-form-panel">
            <div class="kb-form-panel-head">
              <h3><i class="fa-solid" :class="form.id ? 'fa-pen-to-square' : 'fa-plus'" /> {{ form.id ? L('Edit procedure', 'Editar procedimiento') : L('New procedure', 'Nuevo procedimiento') }}
                <span v-if="!form.id && d.category" class="kb-chip"><i class="fa fa-folder" /> {{ d.category }}</span></h3>
              <span>
                <button type="button" class="kb-btn-save" :disabled="saving" @click="save"><i class="fa fa-check" /> {{ form.id ? L('Save changes', 'Guardar cambios') : L('Create', 'Crear') }}</button>
                <button type="button" class="kb-btn-cancel" @click="cancelForm">{{ L('Cancel', 'Cancelar') }}</button>
                <button v-if="form.id && can.manage" type="button" class="kb-btn-del" @click="remove"><i class="fa fa-trash" /> {{ L('Delete', 'Eliminar') }}</button>
              </span>
            </div>
            <ItTabs id="kbf" :tabs="formTabs">
              <template #general>
                <div class="kb-grid">
                  <label class="kb-f kb-span2"><span>{{ L('Title', 'Título') }} <b class="kb-req">*</b></span><input ref="titleEl" v-model="d.title" class="kb-in" :placeholder="L('e.g. Active Directory - Adding a PC', 'p. ej. Active Directory - Agregar una PC')" /></label>
                  <label class="kb-f kb-span2"><span>{{ L('Subtitle', 'Subtítulo') }}</span><input v-model="d.subtitle" class="kb-in" /></label>
                  <label class="kb-f"><span>{{ L('Category / group', 'Categoría / grupo') }}</span><input v-model="d.category" class="kb-in" list="kbCats" :placeholder="L('e.g. SERVERS, FIREWALL, PCS', 'p. ej. SERVERS, FIREWALL, PCS')" /></label>
                  <datalist id="kbCats"><option v-for="c in meta.categories || []" :key="c.value" :value="c.value" /></datalist>
                  <label class="kb-f"><span>{{ L('Procedure #', 'Procedimiento #') }}</span><input v-model.number="d.number" type="number" min="1" class="kb-in" :placeholder="L('optional', 'opcional')" /></label>
                  <div class="kb-f kb-span2"><span :title="L('Write freely: bold, lists, headings, tables, links. Paste from a web page or Word; it is cleaned on save. Steps are optional.', 'Escribe libremente: negrita, listas, títulos, tablas, enlaces. Puedes pegar de una página o de Word; se limpia al guardar. Los pasos son opcionales.')">{{ L('Content', 'Contenido') }} <i class="fa-regular fa-circle-question" /></span>
                    <RichTextEditor v-model="d.content" class="kb-rte" /></div>
                  <label class="kb-f"><span>{{ L('Frequency', 'Frecuencia') }}</span><input v-model="d.frequency" class="kb-in" list="kbFreq" :placeholder="L('e.g. As Needed, Daily, Monthly', 'p. ej. Cuando se necesite, Diario, Mensual')" /></label>
                  <datalist id="kbFreq"><option v-for="f in FREQ" :key="f[0]" :value="L(...f)" /></datalist>
                  <label class="kb-f"><span>{{ L('Last updated', 'Última actualización') }}</span><a-date-picker v-model:value="d.last_reviewed" value-format="YYYY-MM-DD" style="width: 100%" /></label>
                  <label class="kb-f"><span>{{ L('Title color', 'Color del título') }}</span>
                    <select v-model="d.highlight" class="kb-in"><option :value="null">Normal</option><option value="red">{{ L('Red (important / critical)', 'Rojo (importante / crítico)') }}</option><option value="green">{{ L('Green', 'Verde') }}</option></select></label>
                  <label class="kb-f"><span>{{ L('Status', 'Estado') }}</span>
                    <select v-model="d.status" class="kb-in"><option value="Active">{{ L('Active', 'Activo') }}</option><option value="Inactive">{{ L('Inactive (obsolete — hidden by default)', 'Inactivo (obsoleto — oculto por defecto)') }}</option></select></label>
                  <div class="kb-f kb-span2"><span :title="L('The applications this procedure is about. It shows in each one\'s Procedures tab.', 'Las aplicaciones de este procedimiento. Aparece en la pestaña Procedimientos de cada una.')">{{ L('Applications', 'Aplicaciones') }} <i class="fa-regular fa-circle-question" /></span>
                    <div class="kb-apps">
                      <span v-for="id in d.application_ids" :key="id" class="kb-app-chip">{{ appName(id) }}<button type="button" :title="L('Remove', 'Quitar')" @click="d.application_ids = d.application_ids.filter(x => x !== id)">&times;</button></span>
                      <select class="kb-app-add" value="" @change="e => { const v = Number(e.target.value); if (v) d.application_ids.push(v); e.target.value = ''; }">
                        <option value="">+ {{ L('Application…', 'Aplicación…') }}</option>
                        <option v-for="a in apps.filter(a => !d.application_ids.includes(a.id))" :key="a.id" :value="a.id">{{ a.name }}</option>
                      </select>
                    </div>
                  </div>
                </div>
              </template>

              <template #steps>
                <div v-for="(s, i) in d.steps" :key="s.k" class="kb-step-row">
                  <div class="kb-step-no">{{ i + 1 }}.</div>
                  <div><span class="kb-lbl" :title="STEP_HELP()">{{ L('Description', 'Descripción') }} <i class="fa-regular fa-circle-question" /></span><textarea v-model="s.description" class="kb-in" rows="3" /></div>
                  <div class="kb-notes-col"><span class="kb-lbl">{{ L('Notes', 'Notas') }}</span><textarea v-model="s.notes" class="kb-in" rows="3" /></div>
                  <div class="kb-step-tools">
                    <button type="button" :title="L('Move up', 'Subir')" :disabled="!i" @click="move(i, -1)"><i class="fa fa-chevron-up" /></button>
                    <button type="button" :title="L('Move down', 'Bajar')" :disabled="i === d.steps.length - 1" @click="move(i, 1)"><i class="fa fa-chevron-down" /></button>
                    <button type="button" :title="L('Remove step', 'Quitar paso')" @click="d.steps.splice(i, 1)"><i class="fa fa-trash" /></button>
                  </div>
                </div>
                <button type="button" class="kb-tbtn" style="margin-top: 10px" @click="addStep"><i class="fa fa-plus" /> {{ L('Add step', 'Agregar paso') }}</button>
              </template>

              <template #files>
                <table v-if="form.files.length" class="it-ptbl kb-steps" style="margin-bottom: 12px">
                  <thead><tr><th>{{ L('File', 'Archivo') }}</th><th>{{ L('Code to use in a step', 'Código para usar en un paso') }}</th><th>{{ L('Size', 'Tamaño') }}</th><th>{{ L('Remove', 'Quitar') }}</th></tr></thead>
                  <tbody>
                    <tr v-for="f in form.files" :key="f.id">
                      <td><img v-if="isImage(f) && urls[f.id]" :src="urls[f.id]" alt="" class="kb-fthumb" /><i v-else class="fa fa-paperclip" /> <a @click="download(f)">{{ f.name }}</a></td>
                      <td><span class="kb-code" :title="L('Click to copy', 'Clic para copiar')" @click="copy(fileCode(f))">{{ fileCode(f) }}</span></td>
                      <td>{{ kb(f.size) }}</td>
                      <td><label><input v-model="removeFiles" type="checkbox" :value="f.id" /> {{ L('remove', 'quitar') }}</label></td>
                    </tr>
                  </tbody>
                </table>
                <span class="kb-lbl" :title="L('After saving, each file gets a code (in the table above) to place it inside a step. Files are private.', 'Al guardar, cada archivo recibe un código (en la tabla de arriba) para ponerlo dentro de un paso. Los archivos son privados.')">{{ L('Add images / files', 'Agregar imágenes / archivos') }} <i class="fa-regular fa-circle-question" /></span>
                <input type="file" multiple class="kb-in" @change="e => (newFiles = Array.from(e.target.files || []))" />
              </template>

              <template #secrets>
                <p v-if="!can.passwords" class="kb-muted">{{ L('Only people who can open the passwords vault can change these passwords.', 'Solo quien puede abrir el baúl de contraseñas puede cambiar estas contraseñas.') }}</p>
                <template v-else>
                  <table class="it-ptbl" v-if="d.secrets.some(s => s.id)" class="kb-steps" style="margin-bottom: 12px">
                    <thead><tr><th>{{ L('Label', 'Etiqueta') }}</th><th>{{ L('New value', 'Valor nuevo') }}</th><th>{{ L('Code', 'Código') }}</th><th>{{ L('Remove', 'Quitar') }}</th></tr></thead>
                    <tbody>
                      <tr v-for="s in d.secrets.filter(s => s.id)" :key="s.id">
                        <td><input v-model="s.label" class="kb-in" /></td>
                        <td><input v-model="s.secret" type="password" class="kb-in" autocomplete="new-password" :placeholder="L('•••••• (blank = keep)', '•••••• (vacío = no cambia)')" /></td>
                        <td><span class="kb-code" :title="L('Click to copy', 'Clic para copiar')" @click="copy(`[[kb-secret:${s.id}]]`)">[[kb-secret:{{ s.id }}]]</span></td>
                        <td><label><input v-model="s.remove" type="checkbox" /> {{ L('remove', 'quitar') }}</label></td>
                      </tr>
                    </tbody>
                  </table>
                  <div class="kb-grid" style="max-width: 48rem">
                    <label class="kb-f"><span :title="L('Stored encrypted and shown as ****** in the procedure. Save, then copy its code into the step where it belongs.', 'Se guarda cifrada y se ve como ****** en el procedimiento. Guarda y luego copia su código en el paso que corresponda.')">{{ L('New password — label', 'Contraseña nueva — etiqueta') }} <i class="fa-regular fa-circle-question" /></span>
                      <input v-model="newSecret.label" class="kb-in" :placeholder="L('e.g. DNS admin', 'p. ej. Administrador DNS')" /></label>
                    <label class="kb-f"><span>{{ L('Value', 'Valor') }}</span><input v-model="newSecret.secret" type="password" class="kb-in" autocomplete="new-password" /></label>
                  </div>
                </template>
              </template>
            </ItTabs>
          </div>

          <!-- the procedure -->
          <article v-else-if="art" class="kb-article" @click="articleClick">
            <div class="kb-article-head">
              <div class="kb-head-title">
                <h2 class="kb-article-title" :class="[art.highlight && 'kb-' + art.highlight, art.status !== 'Active' && 'is-inactive']">
                  <span v-if="art.number" class="kb-hnum">#{{ art.number }}</span> {{ art.title }}
                </h2>
              </div>
              <div v-if="!only" class="kb-article-actions">
                <button type="button" class="kb-tbtn" :title="L('See this procedure at full width', 'Ver este procedimiento a todo el ancho')" @click="expanded = !expanded">
                  <i class="fa-solid" :class="expanded ? 'fa-down-left-and-up-right-to-center' : 'fa-up-right-and-down-left-from-center'" /> <span>{{ expanded ? L('Collapse', 'Contraer') : L('Expand', 'Expandir') }}</span></button>
                <button v-if="can.manage" type="button" class="kb-tbtn" @click="openEdit"><i class="fa-regular fa-pen-to-square" /> {{ L('Edit', 'Editar') }}</button>
                <button v-if="can.manage" type="button" class="kb-tbtn kb-tbtn-primary" :title="L('New procedure in', 'Procedimiento nuevo en') + ' ' + (art.category || L('this group', 'este grupo'))" @click="openNew(art.category)"><i class="fa-solid fa-plus" /> {{ L('Add', 'Agregar') }}</button>
              </div>
            </div>
            <div class="kb-sub-row">
              <div v-if="art.subtitle" class="kb-article-sub">{{ art.subtitle }}</div>
              <div class="kb-chips">
                <span v-if="art.category" class="kb-chip"><i class="fa fa-folder" /> {{ art.category }}</span>
                <span v-if="art.frequency" class="kb-chip"><i class="fa fa-rotate" /> {{ art.frequency }}</span>
                <span v-if="art.last_reviewed" class="kb-chip"><i class="fa fa-calendar" /> {{ L('Last updated', 'Actualizado') }} {{ date(art.last_reviewed) }}</span>
                <span v-for="a in art.applications" :key="a.id" class="kb-chip kb-chip-app"><i class="fa-solid fa-cube" /> {{ a.name }}</span>
                <span v-if="art.status !== 'Active'" class="kb-chip kb-chip-off"><i class="fa fa-ban" /> {{ L('Inactive (obsolete)', 'Inactivo (obsoleto)') }}</span>
              </div>
            </div>
            <!-- its own gallery: small thumbnails on ONE line; a click opens the slider -->
            <div v-if="pics.length" class="kb-pics" :title="L('Pictures', 'Fotos') + ` (${pics.length})`">
              <i class="fa-regular fa-images" />
              <div class="kb-pics-grid">
                <a v-for="(p, i) in pics" :key="p.id" class="kb-pic" :title="p.name" @click.prevent="openSlider(i)"><img v-if="urls[p.id]" :src="urls[p.id]" :alt="p.name" loading="lazy" /></a>
              </div>
            </div>
            <!-- eslint-disable-next-line vue/no-v-html -- sanitized on save (HTMLPurifier) and here (DOMPurify) -->
            <div v-if="art.content" class="kb-content" v-html="render(art.content)" />
            <div v-if="!art.steps.length && !art.content" class="kb-placeholder"><i class="fa fa-file-lines" />{{ L('This procedure has no content yet.', 'Este procedimiento aún no tiene contenido.') }}</div>
            <table v-if="art.steps.length" class="it-ptbl kb-steps">
              <thead><tr><th>{{ L('Step', 'Paso') }}</th><th>{{ L('Description', 'Descripción') }}</th><th>{{ L('Notes', 'Notas') }}</th></tr></thead>
              <tbody>
                <tr v-for="(s, i) in art.steps" :key="s.id">
                  <td class="kb-step-no">{{ i + 1 }}.</td>
                  <!-- eslint-disable-next-line vue/no-v-html -->
                  <td v-html="render(s.description)" />
                  <!-- eslint-disable-next-line vue/no-v-html -->
                  <td class="kb-step-notes" v-html="render(s.notes) || '<span class=&quot;kb-muted&quot;>—</span>'" />
                </tr>
              </tbody>
            </table>
            <div v-if="attachments.length" class="kb-files">
              <a v-for="f in attachments" :key="f.id" class="kb-file" @click.stop="download(f)"><i class="fa fa-paperclip" /> {{ f.name }} <span class="kb-muted">{{ kb(f.size) }}</span></a>
            </div>
          </article>
          <div v-else class="kb-placeholder"><i class="fa fa-book-open" />{{ L('Choose a procedure on the left.', 'Elige un procedimiento a la izquierda.') }}</div>
        </section>
      </div>
    </template>

    <!-- picture slider: ‹ › buttons, ← → keys, "2 / 7", Esc / click outside closes, ⧉ own window -->
    <div v-if="slider.open" class="kb-sl" tabindex="-1" @click.self="slider.open = false">
      <button type="button" class="kb-sl-btn kb-sl-close" :aria-label="L('Close', 'Cerrar')" @click="slider.open = false">&times;</button>
      <button type="button" class="kb-sl-btn kb-sl-pop" :title="L('Open in its own window', 'Abrir en su propia ventana')" @click="popOut"><i class="fa-solid fa-up-right-from-square" /></button>
      <button v-if="slider.list.length > 1" type="button" class="kb-sl-nav" @click="slide(-1)">&#8249;</button>
      <figure @click.self="slider.open = false"><img :src="slider.list[slider.at]?.src" alt="" /><figcaption class="kb-sl-cap">{{ slider.list[slider.at]?.title ? slider.list[slider.at].title + ' · ' : '' }}{{ slider.at + 1 }} / {{ slider.list.length }}</figcaption></figure>
      <button v-if="slider.list.length > 1" type="button" class="kb-sl-nav" @click="slide(1)">&#8250;</button>
    </div>
  </div>
</template>

<script setup>
import './itLook.css';
/** Knowledge Base (itadmin/kb*, ItKbController) as HTD-IT's: picker page + Table Mode + procedure + form. */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import DOMPurify from 'dompurify';
import ItTable from './components/ItTable.vue';
import ItTabs from './components/ItTabs.vue';
import RichTextEditor from '../../components/RichTextEditor.vue';
import { markFrameSaved } from './components/frameModal';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { sortByLabel } from '../../lib/filterOptions';
import { getActingCompanyId } from '../../lib/actingCompany';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';

const L = useTr();
useBarTitle(() => L('Knowledge Base', 'Base de conocimiento'));
const { date } = useFormat();
const route = useRoute();
const router = useRouter();
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
const PALETTE = ['#0078d4', '#d13438', '#8764b8', '#107c10', '#038387', '#e3008c', '#ca5010', '#5c2d91', '#0063b1', '#65a30d', '#c239b3', '#ca5010'];
const FREQ = [['As needed', 'Cuando se necesite'], ['Daily', 'Diario'], ['Weekly', 'Semanal'], ['Monthly', 'Mensual'], ['Quarterly', 'Trimestral'], ['Yearly', 'Anual'], ['Once', 'Una vez']];
const STEP_HELP = () => L('Basic HTML allowed: <b>, <br>, <a href=...>, <font color=red>, lists. Images: <img src="kb-file:ID"> (codes in Images & files). Never type passwords here: add them in Passwords and paste their code (shown as ******).',
  'Se permite HTML básico: <b>, <br>, <a href=...>, <font color=red>, listas. Imágenes: <img src="kb-file:ID"> (códigos en Imágenes y archivos). Nunca escribas contraseñas aquí: agrégalas en Contraseñas y pega su código (se ve como ******).');
const cq = () => { const c = getActingCompanyId(); return c ? `?company_id=${c}` : ''; };

const only = computed(() => route.query.only === '1');
const mode = ref(route.query.mode === 'table' ? 'table' : 'picker');
const meta = ref({});
const can = computed(() => meta.value.can || {});
const apps = ref([]);
const appName = id => apps.value.find(a => a.id === id)?.name || '#' + id;

// ---- Table Mode (HTD-IT's list.blade.php columns; every other field hidden)
const D = k => r => (r[k] ? date(r[k]) : '');
const tableColumns = computed(() => [
  { key: 'number', title: '#', type: 'num', core: true, format: r => (r.number ? '#' + r.number : ''), editable: { field: 'number' } },
  { key: 'title', title: L('Procedure', 'Procedimiento'), core: true, width: 300, cellClass: r => (r.highlight ? 'kbt-' + r.highlight : 'kbt-link'), editable: { field: 'title' } },
  { key: 'subtitle', title: L('Subtitle', 'Subtítulo'), width: 200, editable: { field: 'subtitle' } }, { key: 'category', title: L('Category', 'Categoría'), editable: { field: 'category' } },
  { key: 'frequency', title: L('Frequency', 'Frecuencia'), editable: { field: 'frequency' } }, { key: 'last_reviewed', title: L('Last updated', 'Última actualización'), type: 'date', format: D('last_reviewed'), editable: { field: 'last_reviewed', type: 'date' } },
  { key: 'steps_count', title: L('Steps', 'Pasos'), type: 'num' }, { key: 'files_count', title: L('Files', 'Archivos'), type: 'num' },
  { key: 'secrets_count', title: L('Passwords', 'Contraseñas'), type: 'num', format: r => (r.secrets_count ? '🔒 ' + r.secrets_count : '') },   // a count, never a secret
  { key: 'applications', title: L('Applications', 'Aplicaciones'), hidden: true }, { key: 'highlight', title: L('Highlight', 'Destacado'), hidden: true, format: r => hlLabel(r.highlight) },
  { key: 'source', title: L('Source', 'Origen'), hidden: true }, { key: 'created_by_name', title: L('Created by', 'Creado por'), hidden: true },
  { key: 'updated_by_name', title: L('Updated by', 'Modificado por'), hidden: true }, { key: 'created_at', title: L('Created', 'Creado'), type: 'date', hidden: true, format: D('created_at') },
  { key: 'updated_at', title: L('Modified', 'Modificado'), type: 'date', hidden: true, format: D('updated_at') },
]);
const hlLabel = h => (h === 'red' ? L('Red', 'Rojo') : h === 'green' ? L('Green', 'Verde') : '');
const toggleStatus = (r, on) => http.post(`itadmin/kb/${r.id}/status`, { active: on ? 1 : 0 });
function setMode(m) {
  mode.value = m;
  router.replace({ query: { ...route.query, mode: m === 'table' ? 'table' : undefined, article: m === 'table' ? undefined : route.query.article } });
  if (m === 'picker') { loadMeta(); refresh(); }
}
function pickArticle(id, edit = false) { setMode('picker'); load(id).then(() => edit && openEdit()); }
function pickNew() { setMode('picker'); openNew(''); }

// ---- picker
const picker = ref(false);   // ALWAYS starts off (HTD-IT): not remembered
const state = reactive({ group: '', category: '', q: String(route.query.q || '') === 'proc' ? '' : String(route.query.q || ''), inactive: false });
const list = ref([]);
const count = ref(0);
const listLoading = ref(false);
const searchEl = ref(null);
let timer = null;
let reqNo = 0;
function togglePicker() { picker.value = !picker.value; if (!picker.value && state.group !== '') pickGroup(''); }
function pickGroup(g) { state.group = g; state.category = g && g !== 'OTHER' ? g : ''; refresh(); }
function pickCategory() { state.group = state.category; refresh(); }
function queueSearch() { clearTimeout(timer); timer = setTimeout(refresh, 200); }
async function refresh() {
  const n = ++reqNo;
  listLoading.value = true;
  try {
    const r = await http.get('itadmin/kb/search', { q: state.q, group: state.group === 'OTHER' ? 'OTHER' : '', category: state.category, inactive: state.inactive ? 1 : 0 });
    if (n !== reqNo) return;
    list.value = r.groups || [];
    count.value = r.count || 0;
  } catch (e) { message.error(errorOf(e)); } finally { if (n === reqNo) listLoading.value = false; }
}
async function loadMeta() { try { meta.value = await http.get('itadmin/kb/picker'); } catch (e) { message.error(errorOf(e)); } }

// ---- the procedure
const selectedId = ref(null);
const art = ref(null);
const busy = ref(false);
const expanded = ref(false);
const mainEl = ref(null);
const urls = reactive({});            // file id -> blob URL (the files are private)
const revealed = reactive({});        // secret id -> value (30 s)
const isImage = f => /^image\//.test(f.mime || '') || /\.(png|jpe?g|gif|webp|bmp|svg)$/i.test(f.name || '');
const natural = (a, b) => a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' });
const pics = computed(() => (art.value?.files || []).filter(isImage).sort(natural));
const attachments = computed(() => (art.value?.files || []).filter(f => !isImage(f)));
const kb = s => `${Math.round((s || 0) / 1024).toLocaleString()} KB`;
async function fetchImages(files) {
  for (const f of files.filter(isImage)) {
    if (urls[f.id]) continue;
    try { urls[f.id] = URL.createObjectURL(await http.blob(`itadmin/kb/files/${f.id}${cq()}`, true)); } catch (e) { /* missing file */ }
  }
}
async function load(id) {
  form.value = null;
  selectedId.value = id;
  busy.value = true;
  try {
    art.value = (await http.get(`itadmin/kb/${id}`)).row;
    if (!only.value) router.replace({ query: { ...route.query, article: id, open: undefined, mode: undefined } });
    fetchImages(art.value.files || []);
    nextTick(() => { if (mainEl.value) mainEl.value.scrollTop = 0; if (window.innerWidth < 900) mainEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
  } catch (e) { message.error(errorOf(e)); art.value = null; } finally { busy.value = false; }
}
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
/** HTML of the text / a step: old plain text keeps its lines; passwords = ****** (click = reveal, logged); kb-file: = the private file. */
function render(html) {
  if (!html) return '';
  let h = /<(p|div|br|ul|ol|table|h\d)\b/i.test(html) ? html : html.replace(/\n/g, '<br>');   // HTML as HTD-IT; old plain text keeps its lines
  h = h.replace(/\[\[kb-secret:(\d+)\]\]/g, (m, id) => (revealed[id] != null
    ? `<span class="kb-secret is-shown" data-kb-secret="${id}">${esc(revealed[id])}</span>`
    : `<span class="kb-secret" data-kb-secret="${id}" title="${esc(L('Password hidden', 'Contraseña oculta'))}">******</span>`));
  h = DOMPurify.sanitize(h, { ADD_ATTR: ['target', 'data-kb-secret', 'data-kb-file'], FORBID_TAGS: ['style', 'form', 'input'],
    ALLOWED_URI_REGEXP: /^(?:(?:https?|mailto|tel|kb-file|blob):|[^a-z]|[a-z+.-]+(?:[^a-z+.\-:]|$))/i });
  return h.replace(/src="kb-file:(\d+)"/g, (m, id) => `src="${urls[id] || ''}" data-kb-file="${id}"`)
    .replace(/href="kb-file:(\d+)"/g, (m, id) => `href="#" data-kb-file="${id}"`);
}
async function articleClick(e) {
  const sec = e.target.closest('[data-kb-secret]');
  if (sec) {
    const id = sec.dataset.kbSecret;
    if (revealed[id] != null || !can.value.passwords) return;
    try { revealed[id] = (await http.post(`itadmin/kb/secrets/${id}/reveal`)).secret ?? ''; setTimeout(() => { delete revealed[id]; }, 30000); } catch (err) { message.error(errorOf(err)); }
    return;
  }
  const img = e.target.tagName === 'IMG' && e.target.closest('.kb-content, .kb-steps') ? e.target : null;
  if (img) { e.preventDefault(); openSliderAt(img); return; }
  const a = e.target.closest('a[data-kb-file]');
  if (a) { e.preventDefault(); const f = art.value.files.find(x => String(x.id) === a.dataset.kbFile); if (f) download(f); }
}
async function download(f) {
  try { await http.download(`itadmin/kb/files/${f.id}${cq()}`, f.name); } catch (e) { message.error(L('The file could not be downloaded.', 'No se pudo descargar el archivo.')); }
}
function copy(t) { navigator.clipboard?.writeText(t).then(() => message.success(L('Copied', 'Copiado'))); }

// ---- slider (the procedure's gallery; a picture clicked inside a step opens at its place there)
const slider = reactive({ open: false, list: [], at: 0 });
function openSlider(i) { slider.list = pics.value.map(p => ({ src: urls[p.id], title: p.name })); slider.at = i; slider.open = true; }
function openSliderAt(img) {
  slider.list = pics.value.map(p => ({ src: urls[p.id], title: p.name }));
  let at = slider.list.findIndex(x => x.src === img.src);
  if (at < 0) { slider.list.unshift({ src: img.src, title: img.alt || '' }); at = 0; }
  slider.at = at;
  slider.open = true;
}
function slide(d) { slider.at = (slider.at + d + slider.list.length) % slider.list.length; }
function popOut() { const it = slider.list[slider.at]; if (it) window.open(it.src, '_blank', 'width=1100,height=800'); }
function onKey(e) {
  if (!slider.open) return;
  if (e.key === 'Escape') slider.open = false;
  if (e.key === 'ArrowLeft') slide(-1);
  if (e.key === 'ArrowRight') slide(1);
}

// ---- form (Add / Edit in the right section)
const form = ref(null);      // { id, files }
const d = reactive({});
const saving = ref(false);
const removeFiles = ref([]);
const newFiles = ref([]);
const newSecret = reactive({ label: '', secret: '' });
const titleEl = ref(null);
let stepKey = 0;
const formTabs = computed(() => [
  { key: 'general', label: 'General', icon: 'fa-solid fa-circle-info' },
  { key: 'steps', label: L('Steps', 'Pasos'), icon: 'fa-solid fa-list-ol', badge: d.steps?.length || null },
  { key: 'files', label: L('Images & files', 'Imágenes y archivos'), icon: 'fa-solid fa-paperclip', badge: form.value?.files.length || null },
  { key: 'secrets', label: L('Passwords', 'Contraseñas'), icon: 'fa-solid fa-lock', badge: d.secrets?.filter(s => s.id).length || null },
]);
function fill(a) {
  Object.assign(d, { title: a.title || '', subtitle: a.subtitle || '', number: a.number ?? null, category: a.category || '', frequency: a.frequency || '',
    application_ids: [...(a.application_ids || [])], last_reviewed: a.id ? a.last_reviewed || null : (a.last_reviewed ?? new Date().toISOString().slice(0, 10)),
    highlight: a.highlight || null, status: a.status || 'Active', content: a.content || '',
    steps: (a.steps || []).map(s => ({ k: ++stepKey, description: s.description || '', notes: s.notes || '' })),
    secrets: (a.secrets || []).map(s => ({ id: s.id, label: s.label || '', secret: '', remove: false })) });
  removeFiles.value = [];
  newFiles.value = [];
  Object.assign(newSecret, { label: '', secret: '' });
}
function openNew(category) {
  form.value = { id: null, files: [] };
  fill({ category: category && category !== 'OTHER' ? category : '', application_ids: route.query.application ? [Number(route.query.application)] : [] });
  nextTick(() => titleEl.value?.focus());
}
function openEdit() { if (!art.value) return; form.value = { id: art.value.id, files: art.value.files || [] }; fill(art.value); fetchImages(form.value.files); }
function cancelForm() { form.value = null; if (!selectedId.value) art.value = null; }
function addStep() { d.steps.push({ k: ++stepKey, description: '', notes: '' }); }
function move(i, dir) { const s = d.steps.splice(i, 1)[0]; d.steps.splice(i + dir, 0, s); }
const fileCode = f => (isImage(f) ? `<img src="kb-file:${f.id}">` : `<a href="kb-file:${f.id}">${f.name}</a>`);
async function save() {
  if (!String(d.title).trim()) { message.error(L('Give the procedure a title.', 'Ponle un título al procedimiento.')); return; }
  saving.value = true;
  try {
    const secrets = d.secrets.filter(s => !s.remove).map(({ id, label, secret }) => ({ id, label, secret }));
    if (newSecret.secret) secrets.push({ id: null, label: newSecret.label, secret: newSecret.secret });
    const body = { ...d, steps: d.steps.map(({ description, notes }) => ({ description, notes })), ...(can.value.passwords ? { secrets } : { secrets: undefined }) };
    const res = form.value.id ? await http.put(`itadmin/kb/${form.value.id}`, body) : await http.post('itadmin/kb', body);
    for (const fid of removeFiles.value) await http.delete(`itadmin/kb/files/${fid}`);
    for (const f of newFiles.value) { const fd = new FormData(); fd.append('file', f); await http.postForm(`itadmin/kb/${res.id}/files`, fd); }
    message.success(L('Saved', 'Guardado'));
    markFrameSaved();
    form.value = null;
    loadMeta();
    refresh();
    load(res.id);
  } catch (e) { message.error(errorOf(e)); } finally { saving.value = false; }
}
function remove() {
  Modal.confirm({ title: L('Delete this procedure, its steps, files and passwords?', '¿Eliminar este procedimiento, sus pasos, archivos y contraseñas?'), okType: 'danger',
    okText: L('Delete', 'Eliminar'), cancelText: L('Cancel', 'Cancelar'), async onOk() {
      try {
        await http.delete(`itadmin/kb/${form.value.id}`);
        markFrameSaved();
        form.value = null; art.value = null; selectedId.value = null;
        router.replace({ query: { ...route.query, article: undefined } });
        loadMeta(); refresh();
      } catch (e) { message.error(errorOf(e)); }
    } });
}

onMounted(async () => {
  window.addEventListener('keydown', onKey);
  loadMeta();
  try { apps.value = sortByLabel(((await http.get('itadmin/c/applications', { limit: 100000 })).rows || []).map(a => ({ id: a.id, name: a.name, label: a.name }))); } catch (e) { /* chips only */ }
  if (mode.value === 'picker') refresh();
  const want = Number(route.query.article || route.query.open);
  if (want) { if (mode.value === 'table') mode.value = 'picker'; load(want); } else if (route.query.new === '1') openNew(String(route.query.category || ''));
});
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey);
  Object.values(urls).forEach(u => URL.revokeObjectURL(u));
});
</script>

<style scoped>
.kb-page { --kb-border: #e1e5ea; --kb-muted: #6b7280; --kb-alt: #f6f8fa; }
.kb-muted { color: var(--kb-muted); font-size: 12px; }
.kb-top { background: #fff; border: 1px solid var(--kb-border); border-radius: 8px; padding: 8px 12px; margin-bottom: 10px; }
.kb-top-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.kb-top-head h2 { margin: 0; font-size: 18px; font-weight: 700; color: #1f2937; }
.kb-top-head h2 i { color: #0078d4; margin-right: 4px; }
.kb-top-head h2 small { font-size: 12px; font-weight: 500; color: var(--kb-muted); margin-left: 6px; }
.kb-toolbar { display: flex; gap: 6px; flex-wrap: wrap; }
.kb-tbtn { display: inline-flex; align-items: center; gap: 5px; height: 28px; padding: 0 10px; border: 1px solid var(--kb-border); border-radius: 6px; background: #fff; color: #374151; font-size: 12.5px; cursor: pointer; white-space: nowrap; }
.kb-tbtn:hover { border-color: #0078d4; color: #0078d4; }
.kb-tbtn-primary { background: #0078d4; border-color: #0078d4; color: #fff; }
.kb-tbtn-primary:hover { background: #106ebe; color: #fff; }
.kb-picker-btn.is-on { background: #8764b8; border-color: #8764b8; color: #fff; }
.kb-tool-btn { color: #038387; border-color: color-mix(in srgb, #038387 45%, transparent); }
.kb-groups { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.kb-grp { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; border: 1px solid color-mix(in srgb, var(--g) 40%, transparent);
  background: color-mix(in srgb, var(--g) 8%, #fff); color: var(--g); font-size: 12.5px; cursor: pointer; }
.kb-grp strong { font-size: 11px; background: color-mix(in srgb, var(--g) 15%, #fff); border-radius: 999px; padding: 0 6px; }
.kb-grp.is-active { background: var(--g); color: #fff; }
.kb-grp.is-active strong { background: rgba(255, 255, 255, .25); }

.kb-split { display: grid; grid-template-columns: 320px 1fr; gap: 10px; align-items: start; }
.kb-split.is-expanded { grid-template-columns: 1fr; }
.kb-split.is-expanded .kb-side { display: none; }
@media (max-width: 900px) { .kb-split { grid-template-columns: 1fr; } }
.kb-side { background: #fff; border: 1px solid var(--kb-border); border-radius: 8px; padding: 8px; position: sticky; top: 8px; max-height: calc(100vh - 150px); display: flex; flex-direction: column; }
.kb-select, .kb-in { width: 100%; height: 30px; border: 1px solid #d0d7de; border-radius: 6px; padding: 0 8px; font-size: 13px; background: #fff; }
textarea.kb-in { height: auto; padding: 6px 8px; resize: vertical; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12.5px; }
.kb-search { position: relative; margin-top: 6px; }
.kb-search > i { position: absolute; left: 9px; top: 9px; color: #9ca3af; font-size: 12px; }
.kb-search input { width: 100%; height: 30px; border: 1px solid #d0d7de; border-radius: 6px; padding: 0 28px; font-size: 13px; }
.kb-search button { position: absolute; right: 6px; top: 5px; border: 0; background: none; color: #9ca3af; cursor: pointer; }
.kb-side-meta { display: flex; justify-content: space-between; font-size: 12px; color: var(--kb-muted); margin: 6px 2px; }
.kb-list { overflow-y: auto; flex: 1; min-height: 120px; }
.kb-list.is-loading { opacity: .5; }
.kb-list-group { position: sticky; top: 0; background: var(--kb-alt); font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; padding: 3px 6px; border-radius: 4px; margin-top: 4px; z-index: 1; }
.kb-list-group span { color: #94a3b8; font-weight: 500; }
.kb-list-item { display: flex; align-items: flex-start; gap: 6px; width: 100%; text-align: left; border: 0; background: none; padding: 4px 6px; border-radius: 5px; cursor: pointer; font-size: 13px; }
.kb-list-item:hover { background: #eff6fc; }
.kb-list-item.is-active { background: #deecf9; box-shadow: inset 3px 0 0 #0078d4; }
.kb-list-item.is-inactive .kb-title { text-decoration: line-through; color: #9ca3af; }
.kb-num { flex: none; width: 34px; color: #94a3b8; font-size: 11.5px; padding-top: 1px; }
.kb-list-title { flex: 1; min-width: 0; }
.kb-list-title small { display: block; color: var(--kb-muted); font-size: 11.5px; }
.kb-title { color: #1f2937; }
.kb-red, .kb-title.kb-red, .kb-tlink.kb-red { color: #d13438 !important; }
.kb-green, .kb-title.kb-green, .kb-tlink.kb-green { color: #107c10 !important; }
.kb-tag { flex: none; font-size: 10.5px; background: #fff4ce; color: #8a6d00; border-radius: 4px; padding: 0 4px; }
.kb-empty { color: var(--kb-muted); font-size: 12.5px; padding: 12px 6px; }
.kb-page :deep(.kbt-link) { font-weight: 600; color: #0078d4; }
.kb-page :deep(.kbt-red) { font-weight: 600; color: #d13438; }
.kb-page :deep(.kbt-green) { font-weight: 600; color: #107c10; }

.kb-main { background: #fff; border: 1px solid var(--kb-border); border-radius: 8px; padding: 12px 16px; min-height: 300px; max-height: calc(100vh - 150px); overflow-y: auto; transition: opacity .15s; }
.kb-placeholder { display: flex; flex-direction: column; align-items: center; gap: 10px; color: #94a3b8; padding: 60px 10px; font-size: 14px; }
.kb-placeholder i { font-size: 34px; }
.kb-article-head { display: flex; align-items: flex-start; gap: 10px; }
.kb-head-title { flex: 1 1 0; min-width: 0; }
.kb-article-actions { flex: none; display: flex; gap: 6px; }
@media (max-width: 700px) { .kb-article-head { flex-wrap: wrap; } }
.kb-article-title { margin: 0; font-size: 19px; font-weight: 700; color: #1f2937; }
.kb-article-title.is-inactive { text-decoration: line-through; color: #9ca3af; }
.kb-hnum { color: var(--kb-muted); font-weight: 600; }
.kb-sub-row { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin-top: 3px; }
.kb-article-sub { color: #475569; font-size: 13.5px; }
.kb-chips { display: flex; flex-wrap: wrap; gap: 5px; margin-left: auto; }
.kb-chip { display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; background: #eff6fc; color: #005a9e; border-radius: 999px; padding: 1px 8px; font-weight: 500; }
.kb-chip-app { background: color-mix(in srgb, #8764b8 12%, #fff); color: #5c2d91; }
.kb-chip-off { background: #fee2e2; color: #991b1b; }
.kb-pics { display: flex; align-items: center; gap: 6px; margin-top: 6px; min-width: 0; }
.kb-pics > i { flex: none; color: #0078d4; font-size: 14px; }
.kb-pics-grid { display: flex; flex-wrap: nowrap; gap: 4px; min-width: 0; overflow-x: auto; scrollbar-width: thin; padding-bottom: 2px; }
.kb-pic { flex: none; display: block; width: 44px; height: 32px; padding: 1px; border: 1px solid var(--kb-border); border-radius: 5px; background: var(--kb-alt); cursor: zoom-in; }
.kb-pic:hover { border-color: #0078d4; box-shadow: 0 0 0 1px #0078d4; }
.kb-pic img { width: 100%; height: 100%; object-fit: cover; border-radius: 4px; }
.kb-content { margin-top: 10px; font-size: 13.5px; line-height: 1.55; }
.kb-content :deep(img), .kb-steps :deep(img) { max-width: 100%; cursor: zoom-in; border-radius: 4px; }
.kb-content :deep(table) { border-collapse: collapse; margin: 6px 0; }
.kb-content :deep(td), .kb-content :deep(th) { border: 1px solid var(--kb-border); padding: 3px 8px; }
.kb-steps { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
.kb-steps th { background: var(--kb-alt); text-align: left; font-size: 12px; color: #475569; padding: 5px 8px; border-bottom: 2px solid var(--kb-border); }
.kb-steps td { padding: 6px 8px; border-bottom: 1px solid var(--kb-border); vertical-align: top; line-height: 1.5; }
.kb-steps tbody tr:nth-child(even) td { background: #fafbfc; }
.kb-step-no { width: 44px; font-weight: 700; color: #0078d4; }
.kb-step-notes { width: 32%; color: #475569; font-size: 12.5px; }
.kb-steps :deep(.kb-secret) { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; background: #fff4ce; border-radius: 3px; padding: 0 4px; cursor: pointer; }
.kb-content :deep(.kb-secret) { font-family: ui-monospace, monospace; background: #fff4ce; border-radius: 3px; padding: 0 4px; cursor: pointer; }
.kb-files { display: flex; flex-wrap: wrap; gap: 6px 14px; margin-top: 12px; padding-top: 8px; border-top: 1px dashed var(--kb-border); font-size: 12.5px; }
.kb-file { cursor: pointer; }

.kb-form-panel-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 8px; flex-wrap: wrap; }
.kb-form-panel-head h3 { margin: 0; font-size: 16px; font-weight: 700; }
.kb-form-panel-head h3 i { color: #0078d4; }
.kb-btn-save, .kb-btn-cancel, .kb-btn-del { height: 30px; padding: 0 12px; border-radius: 6px; font-size: 13px; cursor: pointer; margin-left: 6px; }
.kb-btn-save { background: #107c10; border: 1px solid #107c10; color: #fff; }
.kb-btn-save:disabled { opacity: .6; }
.kb-btn-cancel { background: #fff; border: 1px solid #d0d7de; color: #374151; }
.kb-btn-del { background: #fff; border: 1px solid #d13438; color: #d13438; }
.kb-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 14px; }
@media (max-width: 700px) { .kb-grid { grid-template-columns: 1fr; } }
.kb-f { display: flex; flex-direction: column; gap: 3px; font-size: 12.5px; color: #374151; }
.kb-f > span, .kb-lbl { font-weight: 600; font-size: 12px; color: #374151; }
.kb-f i.fa-circle-question, .kb-lbl i { color: #9ca3af; cursor: help; }
.kb-span2 { grid-column: 1 / -1; }
.kb-req { color: #d13438; }
.kb-rte { display: block; }
.kb-rte :deep(.ql-container) { height: auto; min-height: 220px; }
.kb-rte :deep(.ql-editor) { min-height: 220px; }
.kb-apps { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.kb-app-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 4px 2px 10px; border-radius: 999px; font-size: 12.5px;
  background: color-mix(in srgb, #8764b8 12%, transparent); border: 1px solid color-mix(in srgb, #8764b8 35%, transparent); color: #5c2d91; }
.kb-app-chip button { border: 0; background: none; color: inherit; font-size: 15px; line-height: 1; padding: 0 4px; cursor: pointer; }
.kb-app-add { border: 1px dashed color-mix(in srgb, #8764b8 50%, transparent); border-radius: 999px; padding: 2px 8px; font-size: 12.5px; background: transparent; color: #8764b8; }
.kb-step-row { display: grid; grid-template-columns: 34px 1fr 32% 30px; gap: 8px; align-items: start; padding: 6px 0; border-bottom: 1px solid var(--kb-border); }
.kb-step-row .kb-step-no { padding-top: 20px; }
.kb-step-tools { display: flex; flex-direction: column; gap: 2px; padding-top: 18px; }
.kb-step-tools button { border: 0; background: none; color: #6b7280; cursor: pointer; font-size: 12px; }
.kb-step-tools button:hover:not(:disabled) { color: #0078d4; }
.kb-step-tools button:disabled { opacity: .3; }
.kb-code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 11.5px; background: var(--kb-alt); border: 1px dashed #cbd5e1; border-radius: 4px; padding: 1px 6px; cursor: copy; }
.kb-fthumb { max-height: 60px; max-width: 140px; vertical-align: middle; margin-right: 8px; }

.kb-sl { position: fixed; inset: 0; z-index: 2000; display: flex; align-items: center; justify-content: center; gap: 10px; padding: 20px 14px; background: rgba(15, 23, 42, .88); }
.kb-sl figure { flex: 1; min-width: 0; height: 100%; margin: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; }
.kb-sl figure img { max-width: 100%; max-height: calc(100% - 30px); object-fit: contain; border-radius: 6px; background: #fff; }
.kb-sl-cap { color: #e2e8f0; font-size: 13px; }
.kb-sl-nav { flex: none; width: 48px; height: 48px; border: 0; border-radius: 999px; background: rgba(255, 255, 255, .16); color: #fff; font-size: 32px; line-height: 1; cursor: pointer; }
.kb-sl-nav:hover, .kb-sl-btn:hover { background: #0078d4; }
.kb-sl-btn { position: absolute; top: 12px; width: 38px; height: 38px; border: 0; border-radius: 999px; background: rgba(255, 255, 255, .16); color: #fff; font-size: 22px; cursor: pointer; }
.kb-sl-close { right: 14px; }
.kb-sl-pop { right: 60px; font-size: 15px; }
</style>
