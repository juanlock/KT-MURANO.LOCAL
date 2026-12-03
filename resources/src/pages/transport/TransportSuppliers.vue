<template>
  <div class="page sup">
    <!-- Small indicators on top (2026-12-02) -->
    <div v-if="cards" class="kpis">
      <div class="kpi" style="--c:#0b3d80"><span>{{ L('Suppliers', 'Proveedores') }}</span><b>{{ cards.total }}</b></div>
      <div class="kpi" style="--c:#0f766e"><span>{{ L('Billed', 'Facturado') }}</span><b>S/ {{ money(cards.billed) }}</b></div>
      <div class="kpi" style="--c:#c2410c"><span>{{ L('To pay', 'Por pagar') }}</span><b>S/ {{ money(cards.open_amount) }}</b></div>
      <div class="kpi" style="--c:#7c3aed"><span>{{ L('With debt', 'Con deuda') }}</span><b>{{ cards.owed }} <small>· {{ cards.n_open }} {{ L('inv.', 'fact.') }}</small></b></div>
      <div class="kpi" style="--c:#c62828"><span>{{ L('Overdue', 'Vencidas') }}</span><b>{{ cards.overdue }} <small>· {{ cards.n_overdue }} {{ L('inv.', 'fact.') }}</small></b></div>
    </div>
    <div class="tools">
      <!-- Filters as two dropdowns (user, 2026-12-03: not buttons): which suppliers, and the type of expense -->
      <a-select :value="withFilter" size="small" style="width: 170px" :options="withOptions" :dropdown-style="{ minWidth: '260px' }" @change="setWith" />
      <a-select :value="kindFilter" size="small" style="width: 220px" :options="kindOptions" :dropdown-style="{ minWidth: '260px' }" @change="setKind" />
      <span class="grow" />
      <a-button v-if="canMerges" size="small" @click="openMerges"><HistoryOutlined /> {{ L('Merge history', 'Historial de uniones') }}</a-button>
      <span v-if="dupes" class="dupes"><WarningOutlined /> {{ L(`${dupes} names look repeated: tick them and press «Merge».`, `${dupes} nombres parecen repetidos: márquelos y pulse «Unir».`) }}</span>
    </div>

    <a-row :gutter="12">
      <a-col :xs="24" :xl="14" class="col-list">
        <a-card size="small">
          <DataTable :crud="crud" :columns="columns" compact-toolbar bulk-select table-key="transport-suppliers" :row-click="pick" :selected-key="sel?.id">
            <template #bulk="{ ids }">
              <a-button type="primary" size="small" :disabled="ids.length < 2" @click="openMerge(ids)"><MergeCellsOutlined /> {{ L('Merge', 'Unir') }}</a-button>
            </template>
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'kind'"><span v-if="record.kind" class="ktag" :style="{ '--c': kindColor(record.kind) }">{{ kindName(record.kind) }}</span></template>
              <template v-else-if="column.key === 'name'">
                <!-- A click on the name opens the supplier's card in a modal (2026-12-02). -->
                <div class="nm" :title="record.name"><a class="nm-link" @click.stop="openCard(record)">{{ record.name }}</a>
                  <a-tooltip v-if="record.twins?.length" :title="L('Another supplier has almost the same name', 'Otro proveedor tiene casi el mismo nombre')"><span class="twin">≈ {{ record.twins.length }}</span></a-tooltip>
                </div>
              </template>
              <template v-else-if="column.key === 'n'"><span class="n">{{ record.n }}</span></template>
              <template v-else-if="column.key === 'billed'"><span class="n">{{ money(record.billed) }}</span></template>
              <template v-else-if="column.key === 'open_amount'"><span class="n" :class="{ bad: Number(record.n_overdue) > 0 }">{{ Number(record.open_amount) > 0 ? money(record.open_amount) : '—' }}</span></template>
              <template v-else-if="column.key === 'last_date'"><span class="nw">{{ record.last_date ? date(record.last_date) : '—' }}</span></template>
            </template>
          </DataTable>
        </a-card>
      </a-col>

      <DetailPanel :open="!!sel" :title="sel?.name || ''" :xs="24" :xl="10" class="col-form" @close="sel = null">
        <a-card v-if="sel" size="small" class="detail">
          <div class="d-head">
            <div><h3>{{ sel.name }}</h3><div class="mut">{{ sel.tax_number ? 'RUC ' + sel.tax_number : L('No RUC', 'Sin RUC') }}<span v-if="sel.code"> · {{ L('Code', 'Código') }} {{ sel.code }}</span></div></div>
            <a-button size="small" @click="editing = !editing"><EditOutlined /> {{ editing ? L('Close', 'Cerrar') : L('Edit', 'Editar') }}</a-button>
          </div>
          <a-form v-if="editing" layout="vertical" class="frm">
            <h3 class="sec-h">{{ L('Supplier data', 'Datos del proveedor') }}</h3>
            <a-form-item :label="L('Name', 'Razón social')" required><a-input v-model:value="ed.name" /></a-form-item>
            <a-form-item label="RUC"><a-input v-model:value="ed.tax_number" :maxlength="11" /></a-form-item>
            <a-form-item :label="L('Phone', 'Teléfono')"><a-input v-model:value="ed.phone" /></a-form-item>
            <a-form-item label="Email"><a-input v-model:value="ed.email" /></a-form-item>
            <a-form-item :label="L('Address', 'Dirección')"><a-input v-model:value="ed.adresse" /></a-form-item>
            <a-button type="primary" size="small" :loading="saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
          </a-form>
          <div v-else class="facts">
            <div><span>{{ L('Invoices', 'Facturas') }}</span><b>{{ sel.stats?.n || 0 }}</b></div>
            <div><span>{{ L('Billed', 'Facturado') }}</span><b>S/ {{ money(sel.stats?.billed) }}</b></div>
            <div><span>{{ L('To pay', 'Por pagar') }}</span><b :class="{ bad: Number(sel.stats?.n_overdue) > 0 }">S/ {{ money(sel.stats?.open_amount) }}</b></div>
            <div><span>{{ L('Pending', 'Pendientes') }}</span><b>{{ sel.stats?.n_open || 0 }}</b></div>
            <div><span>{{ L('Overdue', 'Vencidas') }}</span><b :class="{ bad: Number(sel.stats?.n_overdue) > 0 }">{{ sel.stats?.n_overdue || 0 }}</b></div>
            <div><span>{{ L('Last invoice', 'Última factura') }}</span><b>{{ sel.stats?.last_date ? date(sel.stats.last_date) : '—' }}</b></div>
            <div v-if="sel.phone"><span>{{ L('Phone', 'Teléfono') }}</span><b>{{ sel.phone }}</b></div>
            <div v-if="sel.email"><span>Email</span><b>{{ sel.email }}</b></div>
            <div v-if="sel.adresse" class="wide"><span>{{ L('Address', 'Dirección') }}</span><b>{{ sel.adresse }}</b></div>
          </div>

          <h4 class="sec4">
            <span>{{ L('Its invoices', 'Sus facturas') }}</span>
            <a-segmented v-model:value="invFilter" size="small" :options="invOptions" />
          </h4>
          <div class="inv">
            <table class="pt">
              <thead><tr><th>{{ L('Date', 'Fecha') }}</th><th>{{ L('Concept', 'Concepto') }}</th><th class="n">{{ L('Amount', 'Monto') }}</th><th class="n">{{ L('Paid', 'Pagado') }}</th><th>{{ L('Due', 'Vence') }}</th></tr></thead>
              <tbody>
                <tr v-for="r in invoices" :key="r.id" class="row" @click="openInvoice(r)">
                  <td class="nw">{{ date(r.date) }}</td>
                  <td class="cc" :title="r.concept"><span class="dot" :class="'s-' + stateOf(r)" />{{ r.concept }}</td>
                  <td class="n nw">{{ r.currency === 'USD' ? 'US$' : 'S/' }} {{ money(r.GrandTotal) }}</td>
                  <td class="n nw" :title="r.paid_on ? date(r.paid_on) : ''"><span v-if="Number(r.paid_amount) > 0" class="ok">{{ money(r.paid_amount) }}<small v-if="r.paid_on" class="mut"> · {{ date(r.paid_on) }}</small></span><span v-else class="mut">—</span></td>
                  <td class="nw" :class="{ bad: r.overdue }">{{ r.due_date ? date(r.due_date) : '—' }}</td>
                </tr>
                <tr v-if="!invoices.length"><td colspan="5" class="mut">{{ L('No invoices.', 'Sin facturas.') }}</td></tr>
              </tbody>
            </table>
          </div>
        </a-card>
      </DetailPanel>
    </a-row>

    <!-- The supplier's card (People -> Suppliers -> details) as a modal: purchases and their dates, payments, what is owed,
         and its general data (phone, contact, address, RUC, logo) edited right there. -->
    <a-modal v-model:open="card.open" :title="card.name" :footer="null" width="min(1300px, 96vw)" :style="{ top: '16px' }" destroy-on-close>
      <SupplierDetails v-if="card.open" :supplier-id="card.id" embedded @saved="onCardSaved" @open-invoice="id => { card.open = false; openInvoice({ id }); }" />
    </a-modal>

    <!-- Merge: pick which one stays -->
    <a-modal v-model:open="mg.open" :title="L('Merge suppliers', 'Unir proveedores')" width="min(820px, 96vw)" :ok-text="L('Merge', 'Unir')" :cancel-text="L('Cancel', 'Cancelar')"
      :confirm-loading="mg.saving" :ok-button-props="{ disabled: !mg.keep }" @ok="doMerge">
      <p>{{ L('Pick the supplier that stays. The others disappear and their invoices, payments and maintenance pass to it. The IT Admin can undo it.', 'Elija el proveedor que queda. Los demás desaparecen y sus facturas, pagos y mantenimientos pasan a él. El IT Admin puede revertirlo.') }}</p>
      <a-radio-group v-model:value="mg.keep" class="mg-list">
        <a-radio v-for="r in mg.rows" :key="r.id" :value="r.id" class="mg-row">
          <b>{{ r.name }}</b> <span class="mut">{{ r.tax_number ? 'RUC ' + r.tax_number : L('no RUC', 'sin RUC') }} · {{ r.n }} {{ L('invoices', 'facturas') }} · S/ {{ money(r.billed) }}</span>
        </a-radio>
      </a-radio-group>
    </a-modal>

    <!-- Merge history: only the IT Admin; each merge can be undone -->
    <a-modal v-model:open="hist.open" :title="L('Merge history', 'Historial de uniones de proveedores')" :footer="null" width="min(1200px, 96vw)">
      <a-spin :spinning="hist.loading">
        <table class="pt hist">
          <thead><tr><th>{{ L('When', 'Fecha') }}</th><th>{{ L('By', 'Usuario') }}</th><th>{{ L('Merged (removed)', 'Unido (eliminado)') }}</th><th>{{ L('Into', 'Quedó en') }}</th><th>{{ L('Moved', 'Movido') }}</th><th>{{ L('Status', 'Estado') }}</th><th /></tr></thead>
          <tbody>
            <tr v-for="g in hist.rows" :key="g.id" :class="{ rev: g.reverted_at }">
              <td class="nw">{{ dateTime(g.created_at) }}</td><td>{{ g.user }}</td><td><b>{{ g.merged_name }}</b></td><td>{{ g.kept_name }}</td>
              <td class="mut">{{ g.invoices }} {{ L('invoices', 'facturas') }}<template v-for="(n, t) in g.counts" :key="t"><template v-if="t !== 'purchases'"> · {{ n }} {{ t }}</template></template>
                <template v-if="g.filled?.length"> · {{ L('took', 'tomó') }} {{ g.filled.join(', ') }}</template></td>
              <td class="nw">{{ g.reverted_at ? `${L('Undone', 'Revertida')} ${dateTime(g.reverted_at)} (${g.reverted_user || ''})` : L('Active', 'Vigente') }}</td>
              <td><a-popconfirm v-if="!g.reverted_at" :title="L('Undo this merge? The supplier comes back with its invoices.', '¿Revertir esta unión? El proveedor vuelve con sus facturas.')" :ok-text="L('Undo', 'Revertir')" :cancel-text="L('No', 'No')" @confirm="revert(g)">
                <a-button size="small" danger><UndoOutlined /> {{ L('Undo', 'Revertir') }}</a-button></a-popconfirm></td>
            </tr>
            <tr v-if="!hist.rows.length"><td colspan="7" class="mut">{{ L('No merges yet.', 'Aún no hay uniones.') }}</td></tr>
          </tbody>
        </table>
      </a-spin>
    </a-modal>
  </div>
</template>

<script setup>
/**
 * Proveedores (2026-12-02, Turismo Cautivo): the basic supplier form -- the suppliers with their invoices, what is owed, and
 * merging the ones that are the same supplier spelled differently; the IT Admin sees every merge and can undo it.
 * Server: TransportSuppliersController.
 */
import { ref, reactive, computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { message } from 'ant-design-vue';
import { EditOutlined, HistoryOutlined, MergeCellsOutlined, UndoOutlined, WarningOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import DetailPanel from '../../components/DetailPanel.vue';
import SupplierDetails from '../people/SupplierDetails.vue';

// The supplier's card in a modal, opened by a click on its name (2026-12-02).
const card = reactive({ open: false, id: null, name: '' });
function openCard(r) { Object.assign(card, { open: true, id: r.id, name: r.name }); }
function onCardSaved() { crud.reload(); if (sel.value?.id === card.id) pick({ id: card.id }); }
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useUiStore } from '../../stores/ui';
import { useAuthStore } from '../../stores/auth';
import http from '../../lib/http';
import { sortByLabel } from '../../lib/filterOptions';

const ui = useUiStore();
const auth = useAuthStore();
const router = useRouter();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
useBarTitle(L('Suppliers', 'Proveedores'));
const { date, dateTime } = useFormat();
const money = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const canMerges = computed(() => auth.can('transport_supplier_merges'));

const withFilter = ref('invoices');
const withOptions = computed(() => [
  { value: 'invoices', label: L('Invoices', 'Facturas'), color: '#0b3d80' },
  { value: 'open', label: L('With debt', 'Con deuda'), color: '#c2410c' },
  { value: 'overdue', label: L('Overdue', 'Vencidas'), color: '#c62828' },
  { value: 'all', label: L('All', 'Todos'), color: '#475569' },
]);
// The type of expense (2026-12-02): a button per type and a column.
const kindFilter = ref('');
const KIND_COLORS = { mantenimiento: '#0f766e', reparacion: '#b45309', repuestos: '#9333ea', llantas: '#334155', seguros: '#0369a1', combustible: '#c2410c',
  local: '#4f46e5', servicios: '#0891b2', comisiones: '#be185d', publicidad: '#db2777', legal: '#6d28d9', otros: '#64748b' };
const kindColor = k => KIND_COLORS[k] || '#64748b';
const kindName = k => { const x = (crud.payload.value?.cards?.kinds || []).find(y => y.key === k); return x ? L(x.en, x.es).replace(/\s*\(.*\)$/, '') : k; };
const cards = computed(() => crud.payload.value?.cards || null);
// the type dropdown: "every type" first, then the types by name, each with its number of suppliers
const kindOptions = computed(() => [{ value: '', label: L('Every type', 'Todos los tipos') },
  ...sortByLabel((cards.value?.kinds || []).map(k => ({ value: k.key, label: `${kindName(k.key)} (${k.n})` })))]);
function setWith(v) { withFilter.value = v; reload(); }
function setKind(k) { kindFilter.value = k; reload(); }
const crud = useCrudTable('transport/suppliers', { rowsKey: 'rows', sortField: 'billed', sortType: 'desc', limit: 30, params: () => ({ with: withFilter.value, kind: kindFilter.value }) });
const dupes = computed(() => crud.payload.value?.duplicates || 0);
const columns = computed(() => [
  { title: L('Supplier', 'Proveedor'), key: 'name', dataIndex: 'name', sorter: true, full: true },   // never cut (2026-12-02)
  { title: L('Type', 'Tipo'), key: 'kind', dataIndex: 'kind', width: 118 },
  { title: 'RUC', key: 'tax_number', dataIndex: 'tax_number', sorter: true, width: 104 },
  { title: L('Invoices', 'Facturas'), key: 'n', dataIndex: 'n', sorter: true, width: 76, align: 'right' },
  { title: L('Billed S/', 'Facturado S/'), key: 'billed', dataIndex: 'billed', sorter: true, width: 116, align: 'right' },
  { title: L('Owed S/', 'Por pagar S/'), key: 'open_amount', dataIndex: 'open_amount', sorter: true, width: 104, align: 'right' },
  { title: L('Last', 'Última'), key: 'last_date', dataIndex: 'last_date', sorter: true, width: 88 },
]);
async function reload() { crud.page.value = 1; await crud.fetchRows(); }

const sel = ref(null);
const editing = ref(false);
const ed = reactive({ name: '', tax_number: '', phone: '', email: '', adresse: '' });
async function pick(r) {
  try {
    sel.value = await http.get(`transport/suppliers/${r.id}`);
    editing.value = false;
    Object.assign(ed, { name: sel.value.name, tax_number: sel.value.tax_number || '', phone: sel.value.phone || '', email: sel.value.email || '', adresse: sel.value.adresse || '' });
  } catch (e) { message.error(L('Could not open it.', 'No se pudo abrir.')); }
}
const saving = ref(false);
async function save() {
  saving.value = true;
  try { sel.value = await http.put(`transport/suppliers/${sel.value.id}`, { ...ed }); editing.value = false; message.success(L('Saved', 'Guardado')); await crud.fetchRows(); }
  catch (e) { message.error(e?.data?.message || L('Could not save.', 'No se pudo guardar.')); } finally { saving.value = false; }
}
const invFilter = ref('all');
const invOptions = computed(() => [{ value: 'all', label: L('All', 'Todas') }, { value: 'open', label: L('To pay', 'Por pagar') }, { value: 'paid', label: L('Paid', 'Pagadas') }]);
const invoices = computed(() => (sel.value?.invoices || []).map(r => r).filter(r => invFilter.value === 'all' || (invFilter.value === 'paid' ? r.payment_statut === 'paid' : r.payment_statut !== 'paid')));
const stateOf = r => (r.payment_statut === 'paid' ? 'paid' : r.overdue ? 'late' : r.payment_statut === 'partial' ? 'part' : 'open');
function openInvoice(r) { router.push({ path: '/transport/payables', query: { open: r.id } }); }

// merge
const mg = reactive({ open: false, rows: [], keep: null, saving: false });
function openMerge(ids) {
  mg.rows = (crud.rows.value || []).filter(r => ids.includes(r.id));
  // the one with more invoices (then with a RUC) stays by default
  mg.keep = [...mg.rows].sort((a, b) => Number(b.n) - Number(a.n) || (b.tax_number ? 1 : 0) - (a.tax_number ? 1 : 0))[0]?.id || null;
  mg.open = true;
}
async function doMerge() {
  mg.saving = true;
  try {
    const r = await http.post('transport/suppliers/merge', { keep_id: mg.keep, ids: mg.rows.map(x => x.id) });
    message.success(L(`${r.merged} suppliers merged`, `${r.merged} proveedores unidos`));
    mg.open = false;
    crud.selectedIds.value = [];
    await crud.fetchRows();
    sel.value = r.supplier;
  } catch (e) { message.error(e?.data?.message || L('Could not merge.', 'No se pudo unir.')); } finally { mg.saving = false; }
}

// history (IT Admin)
const hist = reactive({ open: false, rows: [], loading: false });
async function openMerges() {
  hist.open = true;
  hist.loading = true;
  try { hist.rows = await http.get('transport/suppliers/merges'); } catch (e) { hist.rows = []; } finally { hist.loading = false; }
}
async function revert(g) {
  try { await http.post(`transport/suppliers/merges/${g.id}/revert`); message.success(L('Merge undone', 'Unión revertida')); await openMerges(); await crud.fetchRows(); }
  catch (e) { message.error(e?.data?.message || L('Could not undo it.', 'No se pudo revertir.')); }
}

onMounted(async () => {
  await crud.fetchRows();
  const first = crud.rows.value?.[0];
  if (first && !window.matchMedia?.('(max-width: 768px)').matches) pick(first);
});
</script>

<style scoped>
.sup { display: flex; flex-direction: column; gap: 10px; }
.tools { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin-bottom: 8px; }
.tools .grow { flex: 1; }
.tools .sep { width: 1px; height: 20px; background: rgba(128, 128, 128, 0.35); margin: 0 4px; }
.fbtn { border: 1px solid color-mix(in srgb, var(--c) 45%, transparent); background: color-mix(in srgb, var(--c) 10%, #fff); color: var(--c); border-radius: 14px; padding: 2px 10px; font-size: 12px; font-weight: 600; cursor: pointer; white-space: nowrap; }
.fbtn small { opacity: .75; margin-left: 2px; }
.fbtn.on { background: var(--c); color: #fff; border-color: var(--c); }
.kpis { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
.kpi { flex: 1 1 150px; max-width: 230px; padding: 5px 12px; border-radius: 8px; text-align: center; background: color-mix(in srgb, var(--c) 8%, #fff); border: 1px solid color-mix(in srgb, var(--c) 22%, transparent); display: flex; flex-direction: column; }
.kpi span { font-size: 11.5px; font-weight: 600; color: var(--c); }
.kpi b { font-size: 17px; line-height: 1.2; color: var(--c); font-variant-numeric: tabular-nums; white-space: nowrap; }
.kpi b small { font-size: 11px; font-weight: 500; opacity: .8; }
.ktag { display: inline-block; padding: 0 7px; border-radius: 9px; font-size: 11px; font-weight: 600; color: var(--c); background: color-mix(in srgb, var(--c) 12%, #fff); white-space: nowrap; }
.dupes { color: #b45309; font-size: 12.5px; font-weight: 600; }
.nm { white-space: nowrap; font-size: 12px; }   /* the whole name, never cut, smaller (2026-12-02) */
.col-list :deep(.ant-table-tbody > tr > td) { padding-top: 3px !important; padding-bottom: 3px !important; }
.nm-link { color: inherit; cursor: pointer; }
.nm-link:hover { color: var(--ant-color-primary, #1677ff); text-decoration: underline; }
.twin { margin-left: 6px; font-size: 11px; font-weight: 700; color: #b45309; background: rgba(217, 119, 6, 0.12); border-radius: 8px; padding: 0 6px; }
.n { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
.nw { white-space: nowrap; }
.mut { opacity: 0.65; font-size: 11.5px; }
.bad { color: #c62828; font-weight: 600; }
.ok { color: #12873a; }
.detail h3 { margin: 0; font-size: 15px; }
.d-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 8px; }
.facts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px 10px; }
.facts div { display: flex; flex-direction: column; font-size: 12px; }
.facts span { opacity: 0.6; font-size: 11px; }
.facts .wide { grid-column: 1 / -1; }
.sec4 { display: flex; justify-content: space-between; align-items: center; margin: 12px 0 6px; font-size: 13px; font-weight: 700; padding: 4px 8px; border-radius: 6px; background: rgba(92, 46, 145, 0.1); color: #5c2e91; }
.inv { max-height: calc(100vh - 430px); min-height: 200px; overflow-y: auto; overflow-x: hidden; }
.pt { width: 100%; border-collapse: collapse; font-size: 12px; }
.pt td, .pt th { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.15); vertical-align: top; }
.pt th { text-align: left; font-size: 11.5px; opacity: 0.75; position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); }
.pt th.n { text-align: right; }
/* every row one line (user's rule, 2026-12-03): the concept is cut with "…", the whole text on hover */
.cc { width: 100%; max-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.row { cursor: pointer; }
.row:hover td { background: rgba(37, 99, 235, 0.06); }
.dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; }
.s-paid { background: #12873a; } .s-late { background: #c62828; } .s-part { background: #d97706; } .s-open { background: #2563eb; }
.frm :deep(.ant-form-item) { margin-bottom: 8px; }
.mg-list { display: flex; flex-direction: column; gap: 6px; }
.mg-row { padding: 4px 6px; border-radius: 6px; }
.hist tr.rev td { opacity: 0.55; }
</style>
