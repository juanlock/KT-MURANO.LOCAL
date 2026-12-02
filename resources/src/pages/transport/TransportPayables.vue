<template>
  <div class="page pay">
    <!-- What is owed, by currency (her sheet keeps soles and dollars apart). -->
    <div class="cards">
      <div class="card c-navy"><span>{{ L('To pay S/', 'Por pagar S/') }}</span><b>{{ money(sum.PEN?.open_amount) }}</b><small>{{ num(sum.PEN?.n_open) }} {{ L('invoices', 'facturas') }}</small></div>
      <div class="card c-teal"><span>{{ L('To pay US$', 'Por pagar US$') }}</span><b>{{ money(sum.USD?.open_amount) }}</b><small>{{ num(sum.USD?.n_open) }} {{ L('invoices', 'facturas') }}</small></div>
      <div class="card c-red"><span>{{ L('Overdue', 'Vencidas') }}</span><b>S/ {{ money(sum.PEN?.overdue_amount) }}</b><small>US$ {{ money(sum.USD?.overdue_amount) }} · {{ num(Number(sum.PEN?.n_overdue || 0) + Number(sum.USD?.n_overdue || 0)) }} {{ L('invoices', 'facturas') }}</small></div>
      <div class="card c-purple"><span>{{ L('Invoices listed', 'Facturas en la lista') }}</span><b>{{ num(crud.total?.value ?? crud.rows.value?.length) }}</b><small>S/ {{ money(sum.PEN?.total) }} · US$ {{ money(sum.USD?.total) }}</small></div>
    </div>

    <div class="tools">
      <a-button type="primary" @click="startNew"><PlusOutlined /> {{ L('Add new', 'Agregar Nuevo') }}</a-button>
      <a-button @click="openSchedule"><CalendarOutlined /> {{ L('Payment schedule', 'Programación de pagos') }}</a-button>
      <a-upload :show-upload-list="false" accept=".xlsx,.xls" :before-upload="importFile">
        <a-button :loading="importing"><UploadOutlined /> {{ L('Import weekly sheet', 'Importar hoja semanal') }}</a-button>
      </a-upload>
      <a-tooltip :title="L('Upload «PAGO DE PROVEEDORES» as it is: its latest soles and dollars sheets become the invoices to pay. A line already imported is never repeated; one marked PAGADO is recorded as paid.', 'Suba «PAGO DE PROVEEDORES» tal cual: sus últimas hojas de soles y dólares pasan a ser las facturas por pagar. Una línea ya importada nunca se repite; una marcada PAGADO queda pagada.')"><InfoCircleOutlined class="i" /></a-tooltip>
    </div>

    <a-row :gutter="12">
      <a-col :xs="24" :xl="14" class="col-list">
        <a-card size="small">
          <DataTable :crud="crud" :columns="columns" compact-toolbar table-key="transport-payables" :row-click="pick" :selected-key="selId">
            <template #filters>
              <a-segmented v-model:value="status" size="small" :options="statusOptions" @change="reload" />
              <a-select v-model:value="currency" allow-clear size="small" style="width: 92px" :placeholder="L('Currency', 'Moneda')" :options="currencyOptions" @change="reload" />
              <a-select v-model:value="kind" allow-clear size="small" style="width: 150px" :placeholder="L('Kind', 'Rubro')" :options="kindOptions" @change="reload" />
              <a-select v-model:value="vehicle" allow-clear show-search option-filter-prop="label" size="small" style="width: 110px" :placeholder="L('Bus', 'Bus')" :options="busFilterOptions" @change="reload" />
              <PresetRangeFilter v-model:value="range" value-format="YYYY-MM-DD" allow-all :apply-default="false" @change="reload" />
            </template>
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'date'"><span class="nw">{{ date(record.date) }}</span></template>
              <template v-else-if="column.key === 'provider'"><div class="pc" :title="`${record.provider} · ${record.concept}`"><b>{{ record.provider }}</b> <span class="mut">{{ record.concept }}</span></div></template>
              <template v-else-if="column.key === 'bus'">{{ record.bus ? record.bus.replace(/^Bus\s+/i, '') : '—' }}</template>
              <template v-else-if="column.key === 'kind'"><span class="nw">{{ kindName(record.expense_kind).replace(/\s*\(.*\)$/, '') }}</span></template>
              <template v-else-if="column.key === 'GrandTotal'"><span class="n">{{ cur(record.currency) }} {{ money(record.GrandTotal) }}</span></template>
              <template v-else-if="column.key === 'left'"><span class="n" :class="{ bad: record.overdue }">{{ record.left > 0 ? money(record.left) : '—' }}</span></template>
              <template v-else-if="column.key === 'due_date'"><span class="nw" :class="{ bad: record.overdue }">{{ record.due_date ? date(record.due_date) : '—' }}</span></template>
              <template v-else-if="column.key === 'status'"><span class="nw"><span class="dot" :class="'s-' + stateOf(record)" /> {{ stateName(record) }}</span></template>
            </template>
          </DataTable>
        </a-card>
      </a-col>

      <DetailPanel :open="!!panel" :title="panelTitle" :xs="24" :xl="10" class="col-form" @close="panel = null">
        <a-card v-if="panel" size="small" class="detail">
          <!-- The invoice form: new or edit -->
          <template v-if="panel === 'form'">
            <h3>{{ form.id ? L('Edit invoice', 'Editar factura') : L('New invoice', 'Nueva factura') }}</h3>
            <a-form layout="vertical" class="frm">
              <a-form-item v-if="!form.id" label="RUC">
                <a-input v-model:value="form.provider_ruc" :maxlength="11" placeholder="20xxxxxxxxx" @press-enter="lookupRuc" @change="onRucType">
                  <template #suffix><a-spin v-if="rucLooking" size="small" /><SearchOutlined v-else class="ruc-go" @click="lookupRuc" /></template>
                </a-input>
                <div v-if="rucFound" class="ruc-st" :class="{ bad: rucFound.state && (rucFound.state !== 'ACTIVO' || rucFound.condition !== 'HABIDO') }">
                  <template v-if="rucFound.provider_id">{{ L('Already a supplier', 'Ya es proveedor') }}: <b>{{ rucFound.provider_name }}</b></template>
                  <template v-else>{{ L('New supplier from SUNAT', 'Proveedor nuevo desde SUNAT') }}: <b>{{ rucFound.name }}</b></template>
                  <span v-if="rucFound.state"> · {{ rucFound.state }} · {{ rucFound.condition }}</span>
                  <div v-if="rucFound.address && !rucFound.provider_id" class="mut">{{ rucFound.address }}</div>
                </div>
              </a-form-item>
              <a-form-item :label="L('Supplier', 'Proveedor')" required>
                <a-select v-model:value="form.provider_id" show-search option-filter-prop="label" :options="providerOptions" :placeholder="L('Pick, or type a new one below', 'Elija, o escriba uno nuevo abajo')" allow-clear />
                <a-input v-if="!form.provider_id" v-model:value="form.provider_name" class="mt4" :placeholder="L('New supplier name', 'Nombre del proveedor nuevo')" />
              </a-form-item>
              <div class="two">
                <a-form-item :label="L('Invoice No.', 'Nº de factura')"><a-input v-model:value="form.supplier_invoice" placeholder="F001-000123" /></a-form-item>
                <a-form-item :label="L('Invoice date', 'Fecha de factura')" required><a-date-picker v-model:value="form.date" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item>
              </div>
              <div class="two">
                <a-form-item :label="L('Due date', 'Vence')"><a-date-picker v-model:value="form.due_date" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item>
                <a-form-item :label="L('Kind', 'Rubro')" required><a-select v-model:value="form.kind" :options="kindOptions" /></a-form-item>
              </div>
              <div class="three">
                <a-form-item :label="L('Currency', 'Moneda')" required><a-segmented v-model:value="form.currency" :options="currencyOptions" /></a-form-item>
                <a-form-item :label="L('Amount', 'Monto')" required><a-input-number v-model:value="form.amount" :min="0.01" :precision="2" style="width: 100%" /></a-form-item>
                <a-form-item v-if="form.currency === 'USD'" :label="L('Exchange rate', 'Tipo de cambio')"><a-input-number v-model:value="form.exchange_rate" :min="0.1" :step="0.01" :precision="3" style="width: 100%" /></a-form-item>
              </div>
              <a-form-item :label="L('Concept', 'Concepto')" required><a-input v-model:value="form.concept" :placeholder="L('e.g. Brake parts bus 330', 'Ej. Repuestos de freno bus 330')" @blur="guessBus" /></a-form-item>
              <a-form-item :label="L('Bus', 'Bus')">
                <a-select v-model:value="form.vehicle_id" allow-clear show-search option-filter-prop="label" :options="busOptions" :placeholder="L('None (shared cost)', 'Ninguno (gasto común)')" />
                <div v-if="form.vehicle_id && kindHasBus(form.kind)" class="hint-ok">{{ L('It counts in this bus\'s maintenance on every board.', 'Cuenta en el mantenimiento de este bus en todos los tableros.') }}</div>
              </a-form-item>
              <a-form-item :label="L('Notes', 'Notas')"><a-textarea v-model:value="form.notes" :rows="2" /></a-form-item>
              <a-space>
                <a-button type="primary" :loading="saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
                <a-button @click="cancelForm">{{ L('Cancel', 'Cancelar') }}</a-button>
              </a-space>
            </a-form>
          </template>

          <!-- One invoice: its data, payments and "pay" -->
          <template v-else-if="sel">
            <div class="d-head">
              <div>
                <h3>{{ sel.provider }}</h3>
                <div class="mut">{{ sel.Ref }}<span v-if="sel.supplier_invoice"> · {{ L('Invoice', 'Factura') }} {{ sel.supplier_invoice }}</span><span v-if="sel.provider_ruc"> · RUC {{ sel.provider_ruc }}</span></div>
              </div>
              <a-space :size="4">
                <a-button size="small" @click="editSel"><EditOutlined /> {{ L('Edit', 'Editar') }}</a-button>
                <a-popconfirm :title="L('Remove this invoice?', '¿Quitar esta factura?')" :ok-text="L('Remove', 'Quitar')" :cancel-text="L('No', 'No')" @confirm="removeSel">
                  <a-button size="small" danger :disabled="sel.payments?.length > 0"><DeleteOutlined /></a-button>
                </a-popconfirm>
              </a-space>
            </div>
            <div class="concept">{{ sel.concept }}</div>
            <div class="facts">
              <div><span>{{ L('Amount', 'Monto') }}</span><b>{{ cur(sel.currency) }} {{ money(sel.GrandTotal) }}</b></div>
              <div><span>{{ L('Paid', 'Pagado') }}</span><b>{{ money(sel.paid_amount) }}</b></div>
              <div><span>{{ L('Left', 'Saldo') }}</span><b :class="{ bad: sel.overdue }">{{ money(sel.left) }}</b></div>
              <div><span>{{ L('Invoice date', 'Fecha') }}</span><b>{{ date(sel.date) }}</b></div>
              <div><span>{{ L('Due', 'Vence') }}</span><b :class="{ bad: sel.overdue }">{{ sel.due_date ? date(sel.due_date) : '—' }}</b></div>
              <div><span>{{ L('Kind', 'Rubro') }}</span><b>{{ kindName(sel.expense_kind) }}</b></div>
              <div><span>Bus</span><b>{{ sel.bus || '—' }}</b></div>
              <div v-if="sel.currency === 'USD'"><span>{{ L('Rate', 'T. cambio') }}</span><b>{{ Number(sel.exchange_rate).toFixed(3) }}</b></div>
              <div><span>{{ L('Status', 'Estado') }}</span><b><span class="dot" :class="'s-' + stateOf(sel)" /> {{ stateName(sel) }}</b></div>
            </div>
            <div v-if="sel.maintenance_id" class="hint-ok">{{ L('Counted in the bus\'s maintenance on the boards.', 'Contada en el mantenimiento del bus en los tableros.') }}</div>
            <div v-if="sel.notes" class="notes">{{ sel.notes }}</div>

            <h4>{{ L('Payments', 'Pagos') }}</h4>
            <table v-if="sel.payments?.length" class="pt">
              <tr v-for="y in sel.payments" :key="y.id">
                <td>{{ date(y.date) }}</td><td>{{ methodName(y.method) }}</td><td class="mut">{{ y.notes }}</td>
                <td class="n">{{ money(y.montant) }}</td>
                <td><a-popconfirm :title="L('Remove this payment?', '¿Quitar este pago?')" @confirm="unpay(y)"><a-button size="small" type="text" danger><DeleteOutlined /></a-button></a-popconfirm></td>
              </tr>
            </table>
            <div v-else class="mut">{{ L('No payments yet.', 'Aún sin pagos.') }}</div>

            <div v-if="sel.left > 0" class="payf">
              <a-input-number v-model:value="payForm.amount" :min="0.01" :max="sel.left" :precision="2" size="small" style="width: 120px" />
              <a-date-picker v-model:value="payForm.date" value-format="YYYY-MM-DD" size="small" style="width: 130px" />
              <a-select v-model:value="payForm.method_id" size="small" style="width: 150px" :options="methodOptions" />
              <a-input v-model:value="payForm.bank" size="small" style="width: 90px" placeholder="BCP / BBVA" />
              <a-input v-model:value="payForm.reference" size="small" style="width: 120px" :placeholder="L('Operation No.', 'Nº operación')" />
              <a-button type="primary" size="small" :loading="paying" @click="pay">{{ L('Pay', 'Pagar') }}</a-button>
            </div>

            <!-- Attachments: the invoice's PDF / XML / photo, a payment voucher... (private files) -->
            <h4 class="att-h">
              <span><PaperClipOutlined /> {{ L('Attachments', 'Adjuntos') }} <span class="mut">({{ sel.files?.length || 0 }})</span></span>
              <a-upload :show-upload-list="false" :before-upload="addFile" multiple accept=".pdf,.xml,.zip,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.doc,.docx">
                <a-button size="small" :loading="uploading"><UploadOutlined /> {{ L('Attach file', 'Adjuntar archivo') }}</a-button>
              </a-upload>
            </h4>
            <div v-if="sel.files?.length" class="files">
              <div v-for="f in sel.files" :key="f.id" class="fl">
                <FilePdfOutlined v-if="/pdf/.test(f.mime || '')" class="fi pdf" /><FileImageOutlined v-else-if="/image/.test(f.mime || '')" class="fi img" /><FileOutlined v-else class="fi" />
                <a class="fn" :title="f.name" @click="openFile(f)">{{ f.name }}</a>
                <span class="mut nw">{{ kb(f.size) }} · {{ date(f.created_at) }}<template v-if="f.user"> · {{ f.user }}</template></span>
                <a-popconfirm :title="L('Remove this file?', '¿Quitar este archivo?')" :ok-text="L('Remove', 'Quitar')" :cancel-text="L('No', 'No')" @confirm="removeFile(f)">
                  <a-button size="small" type="text" danger><DeleteOutlined /></a-button>
                </a-popconfirm>
              </div>
            </div>
            <a-upload-dragger v-else :show-upload-list="false" :before-upload="addFile" multiple class="drop">
              <span class="mut">{{ L('Drop the invoice PDF, XML or a photo here', 'Suelte aquí el PDF, XML o una foto de la factura') }}</span>
            </a-upload-dragger>
          </template>
        </a-card>
      </DetailPanel>
    </a-row>

    <!-- The week's payment schedule: her sheet, from the invoices. -->
    <a-modal v-model:open="sch.open" :title="L('Payment schedule', 'Programación de pagos')" :footer="null" width="1000px">
      <div class="sch-top">
        <span>{{ L('Left to pay, due up to', 'Por pagar, con vencimiento hasta') }}</span>
        <a-date-picker v-model:value="sch.to" value-format="YYYY-MM-DD" size="small" @change="loadSchedule" />
        <span class="mut">{{ L('(and those without a due date)', '(y las que no tienen fecha)') }}</span>
      </div>
      <a-spin :spinning="sch.loading">
        <template v-for="c in ['PEN', 'USD']" :key="c">
          <h4 class="sch-h">{{ c === 'PEN' ? L('Soles', 'Soles') : L('Dollars', 'Dólares') }} · {{ cur(c) }} {{ money(sch.data?.[c]?.total) }}</h4>
          <table class="pt sch">
            <thead><tr><th>#</th><th>{{ L('Supplier', 'Proveedor') }}</th><th>{{ L('Concept', 'Concepto') }}</th><th>Bus</th><th>{{ L('Due', 'Vence') }}</th><th class="n">{{ L('Left', 'Saldo') }}</th></tr></thead>
            <tbody>
              <tr v-for="(r, i) in sch.data?.[c]?.rows || []" :key="r.id" :class="{ late: r.overdue }">
                <td>{{ i + 1 }}</td><td><b>{{ r.provider }}</b></td><td class="mut">{{ r.concept }}</td><td>{{ r.bus ? r.bus.replace(/^Bus\s+/i, '') : '' }}</td>
                <td>{{ r.due_date ? date(r.due_date) : '—' }}</td><td class="n">{{ money(r.left) }}</td>
              </tr>
              <tr v-if="!(sch.data?.[c]?.rows || []).length"><td colspan="6" class="mut">{{ L('Nothing to pay.', 'Nada por pagar.') }}</td></tr>
            </tbody>
          </table>
        </template>
      </a-spin>
    </a-modal>
  </div>
</template>

<script setup>
/**
 * Facturas de proveedores (2026-12-02, Turismo Cautivo, task #225): the basic Purchases forms -- record an invoice (supplier,
 * number, dates, soles / dollars, concept, bus, kind), pay it (partial or total) and the week's payment schedule, as in
 * Mayte's "PAGO DE PROVEEDORES" sheet (which can be imported as it is). An invoice of a bus counts in its maintenance on the
 * boards. Server: TransportPayablesController / App\Support\TransportPayables.
 */
import { ref, reactive, computed, onMounted } from 'vue';
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import { PlusOutlined, UploadOutlined, CalendarOutlined, InfoCircleOutlined, EditOutlined, DeleteOutlined, SearchOutlined, PaperClipOutlined,
  FilePdfOutlined, FileImageOutlined, FileOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import DetailPanel from '../../components/DetailPanel.vue';
import PresetRangeFilter from '../../components/PresetRangeFilter.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useUiStore } from '../../stores/ui';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';

const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
useBarTitle(L('Supplier invoices', 'Facturas de proveedores'));
const { date } = useFormat();
const num = v => Number(v || 0).toLocaleString('en-US');
const money = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const cur = c => (c === 'USD' ? 'US$' : 'S/');

// ---- meta
const meta = ref({ providers: [], vehicles: [], kinds: [], methods: [], usd_rate: 3.75 });
const kindName = k => { const x = meta.value.kinds.find(y => y.key === k); return x ? L(x.en, x.es) : k; };
const kindHasBus = k => !!meta.value.kinds.find(y => y.key === k)?.bus;
const kindOptions = computed(() => meta.value.kinds.map(k => ({ value: k.key, label: L(k.en, k.es) })));   // fixed order: the most used first
const providerOptions = computed(() => sortByLabel(meta.value.providers.map(p => ({ value: p.id, label: p.name }))));
const busOptions = computed(() => sortByLabel(meta.value.vehicles.map(v => ({ value: v.id, label: v.name }))));
const busFilterOptions = computed(() => [...busOptions.value.map(o => ({ ...o, value: String(o.value) })), { value: 'none', label: L('No bus', 'Sin bus') }]);
const METHOD_ES = { Cash: 'Efectivo', Check: 'Cheque', 'bank transfer': 'Transferencia bancaria' };
const methodName = n => (es.value ? METHOD_ES[n] || n : n);
const methodOptions = computed(() => sortByLabel(meta.value.methods.map(m => ({ value: m.id, label: methodName(m.name) }))));
const currencyOptions = [{ value: 'PEN', label: 'S/' }, { value: 'USD', label: 'US$' }];

// ---- list
const status = ref('open');
const statusOptions = computed(() => [
  { value: 'open', label: L('To pay', 'Por pagar') }, { value: 'overdue', label: L('Overdue', 'Vencidas') },
  { value: 'paid', label: L('Paid', 'Pagadas') }, { value: 'all', label: L('All', 'Todas') },
]);
const currency = ref(undefined);
const kind = ref(undefined);
const vehicle = ref(undefined);
const range = ref(null);
const crud = useCrudTable('transport/payables', {
  rowsKey: 'rows', sortField: 'due_date', sortType: 'asc', limit: 30,
  params: () => ({ status: status.value === 'all' ? undefined : status.value, currency: currency.value, kind: kind.value, vehicle: vehicle.value, from: range.value?.[0], to: range.value?.[1] }),
});
const sum = computed(() => crud.payload.value?.summary || {});
const columns = computed(() => [
  { title: L('Date', 'Fecha'), key: 'date', dataIndex: 'date', sorter: true, width: 92 },
  { title: L('Supplier / concept', 'Proveedor / concepto'), key: 'provider', dataIndex: 'provider', sorter: true, width: 300 },
  { title: 'Bus', key: 'bus', dataIndex: 'bus', sorter: true, width: 56, align: 'center' },
  { title: L('Kind', 'Rubro'), key: 'kind', dataIndex: 'expense_kind', width: 110 },
  { title: L('Amount', 'Monto'), key: 'GrandTotal', dataIndex: 'GrandTotal', sorter: true, width: 120, align: 'right' },
  { title: L('Left', 'Saldo'), key: 'left', dataIndex: 'left', sorter: true, width: 100, align: 'right' },
  { title: L('Due', 'Vence'), key: 'due_date', dataIndex: 'due_date', sorter: true, width: 92 },
  { title: L('Status', 'Estado'), key: 'status', dataIndex: 'payment_statut', width: 100 },
]);
const stateOf = r => (r.payment_statut === 'paid' ? 'paid' : r.overdue ? 'late' : r.payment_statut === 'partial' ? 'part' : 'open');
const stateName = r => ({ paid: L('Paid', 'Pagada'), late: L('Overdue', 'Vencida'), part: L('Partial', 'Parcial'), open: L('To pay', 'Por pagar') })[stateOf(r)];
async function reload() { crud.page.value = 1; await crud.fetchRows(); }

// ---- the right side: one invoice, or the form
const panel = ref(null);   // 'view' | 'form' | null
const sel = ref(null);
const selId = computed(() => (panel.value === 'view' ? sel.value?.id : null));
const panelTitle = computed(() => (panel.value === 'form' ? L('Invoice', 'Factura') : sel.value?.provider || ''));
async function pick(r) {
  try { sel.value = await http.get(`transport/payables/${r.id}`); panel.value = 'view'; resetPay(); } catch (e) { message.error(L('Could not open it.', 'No se pudo abrir.')); }
}
const blank = () => ({ id: null, provider_id: undefined, provider_name: '', provider_ruc: '', provider_address: '', supplier_invoice: '', date: dayjs().format('YYYY-MM-DD'), due_date: null,
  currency: 'PEN', exchange_rate: meta.value.usd_rate, amount: null, concept: '', kind: 'mantenimiento', vehicle_id: undefined, notes: '' });
const form = reactive(blank());
function startNew() { Object.assign(form, blank()); rucFound.value = null; panel.value = 'form'; }

// The supplier by its RUC (2026-12-02, as in Hordex): a known supplier is picked; a new one comes with SUNAT's name and address.
const rucLooking = ref(false);
const rucFound = ref(null);
function onRucType() {
  form.provider_ruc = String(form.provider_ruc || '').replace(/\D/g, '');
  if (rucFound.value && rucFound.value.ruc !== form.provider_ruc) rucFound.value = null;
  if (form.provider_ruc.length === 11 && !rucFound.value) lookupRuc();
}
async function lookupRuc() {
  const ruc = String(form.provider_ruc || '');
  if (!/^\d{11}$/.test(ruc)) { message.warning(L('A RUC has 11 digits.', 'El RUC tiene 11 dígitos.')); return; }
  rucLooking.value = true;
  try {
    const r = await http.get(`transport/payables/ruc/${ruc}`);
    rucFound.value = r;
    if (r.provider_id) { form.provider_id = r.provider_id; form.provider_name = ''; }
    else { form.provider_id = undefined; form.provider_name = r.name || ''; form.provider_address = r.address || ''; }
  } catch (e) { rucFound.value = null; message.warning(e?.data?.message || L('The RUC could not be looked up.', 'No se pudo consultar el RUC.')); }
  finally { rucLooking.value = false; }
}
function editSel() {
  const s = sel.value;
  Object.assign(form, { id: s.id, provider_id: s.provider_id, provider_name: '', supplier_invoice: s.supplier_invoice || '', date: s.date, due_date: s.due_date,
    currency: s.currency, exchange_rate: Number(s.exchange_rate) || meta.value.usd_rate, amount: Number(s.GrandTotal), concept: s.concept || '',
    kind: s.expense_kind, vehicle_id: s.vehicle_id || undefined, notes: s.notes || '' });
  panel.value = 'form';
}
function cancelForm() { panel.value = sel.value ? 'view' : null; }
// "bus 330" typed in the concept picks the bus (only one bus named).
function guessBus() {
  if (form.vehicle_id) return;
  const nums = [...new Set((form.concept.match(/bus(?:es)?\s*([\d\s,\-y/]+)/gi) || []).flatMap(g => g.match(/\d{3}/g) || []))];
  if (nums.length === 1) { const v = meta.value.vehicles.find(x => x.name === `Bus ${nums[0]}`); if (v) form.vehicle_id = v.id; }
}
const saving = ref(false);
async function save() {
  if ((!form.provider_id && !form.provider_name.trim()) || !form.date || !form.amount || !form.concept.trim()) {
    message.warning(L('Supplier, date, amount and concept are required.', 'Proveedor, fecha, monto y concepto son obligatorios.'));
    return;
  }
  saving.value = true;
  try {
    const body = { ...form, vehicle_id: form.vehicle_id || null, provider_id: form.provider_id || null };
    const r = form.id ? await http.put(`transport/payables/${form.id}`, body) : await http.post('transport/payables', body);
    message.success(L('Saved', 'Guardado'));
    sel.value = r;
    panel.value = 'view';
    resetPay();
    if (!form.provider_id) await loadMeta();
    await crud.fetchRows();
  } catch (e) { message.error(e?.data?.message || L('Could not save.', 'No se pudo guardar.')); } finally { saving.value = false; }
}
async function removeSel() {
  try { await http.delete(`transport/payables/${sel.value.id}`); message.success(L('Removed', 'Quitada')); sel.value = null; panel.value = null; await crud.fetchRows(); }
  catch (e) { message.error(e?.data?.message || L('Could not remove it.', 'No se pudo quitar.')); }
}

// ---- payments
const payForm = reactive({ amount: null, date: dayjs().format('YYYY-MM-DD'), method_id: 6, bank: '', reference: '' });
function resetPay() { Object.assign(payForm, { amount: sel.value?.left || null, date: dayjs().format('YYYY-MM-DD'), method_id: 6, bank: '', reference: '' }); }
const paying = ref(false);
async function pay() {
  if (!payForm.amount) return;
  paying.value = true;
  try { sel.value = await http.post(`transport/payables/${sel.value.id}/payments`, { ...payForm }); resetPay(); message.success(L('Payment recorded', 'Pago registrado')); await crud.fetchRows(); }
  catch (e) { message.error(e?.data?.message || L('Could not pay.', 'No se pudo pagar.')); } finally { paying.value = false; }
}
async function unpay(y) {
  try { sel.value = await http.delete(`transport/payables/payments/${y.id}`); resetPay(); await crud.fetchRows(); }
  catch (e) { message.error(e?.data?.message || L('Could not remove it.', 'No se pudo quitar.')); }
}

// ---- attachments
const uploading = ref(false);
const kb = n => (Number(n) >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(Number(n || 0) / 1024))} KB`);
async function addFile(file) {
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('file', file);
    sel.value = await http.postForm(`transport/payables/${sel.value.id}/files`, fd);
    message.success(L('File attached', 'Archivo adjuntado'));
  } catch (e) { message.error(e?.data?.message || L('The file could not be attached.', 'No se pudo adjuntar el archivo.')); } finally { uploading.value = false; }
  return false;
}
async function openFile(f) {
  const viewable = /pdf|image/.test(f.mime || '');
  try {
    if (!viewable) { await http.download(`transport/payables/files/${f.id}`, f.name); return; }
    const b = await http.blob(`transport/payables/files/${f.id}?inline=1`, true);
    window.open(URL.createObjectURL(b), '_blank');
  } catch (e) { message.error(L('The file could not be opened.', 'No se pudo abrir el archivo.')); }
}
async function removeFile(f) {
  try { sel.value = await http.delete(`transport/payables/files/${f.id}`); } catch (e) { message.error(e?.data?.message || L('Could not remove it.', 'No se pudo quitar.')); }
}

// ---- schedule
const sch = reactive({ open: false, to: dayjs().day() === 0 ? dayjs().format('YYYY-MM-DD') : dayjs().add(7 - dayjs().day(), 'day').format('YYYY-MM-DD'), loading: false, data: null });
async function loadSchedule() { sch.loading = true; try { sch.data = await http.get('transport/payables/schedule', { to: sch.to }); } finally { sch.loading = false; } }
function openSchedule() { sch.open = true; loadSchedule(); }

// ---- import
const importing = ref(false);
async function importFile(file) {
  importing.value = true;
  try {
    const fd = new FormData();
    fd.append('file', file);
    const r = await http.postForm('transport/payables/import', fd);
    message.success(L(`Sheets ${r.sheets.join(' + ')}: ${r.new} new invoices (S/ ${money(r.by_currency.PEN)}, US$ ${money(r.by_currency.USD)}), ${r.paid} paid, ${r.same} already there, ${r.providers_new} new suppliers.`,
      `Hojas ${r.sheets.join(' + ')}: ${r.new} facturas nuevas (S/ ${money(r.by_currency.PEN)}, US$ ${money(r.by_currency.USD)}), ${r.paid} pagadas, ${r.same} ya estaban, ${r.providers_new} proveedores nuevos.`), 10);
    await Promise.all([loadMeta(), reload()]);
  } catch (e) { message.error(e?.data?.message || L('The file could not be imported.', 'No se pudo importar el archivo.')); } finally { importing.value = false; }
  return false;
}

async function loadMeta() { meta.value = await http.get('transport/payables/meta'); }
// Opens with the latest record selected (user's rule, 2026-11-23); useCrudTable never fetches by itself.
onMounted(async () => {
  await loadMeta();
  await crud.fetchRows();
  const first = crud.rows.value?.[0];
  if (first && !window.matchMedia?.('(max-width: 768px)').matches) pick(first);
});
</script>

<style scoped>
.pay { display: flex; flex-direction: column; gap: 10px; }
.cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.card { border-radius: 8px; padding: 8px 10px; text-align: center; display: flex; flex-direction: column; gap: 2px; }
.card span { font-size: 12px; font-weight: 600; }
.card b { font-size: 20px; font-variant-numeric: tabular-nums; }
.card small { font-size: 11.5px; opacity: 0.8; }
.c-navy { background: rgba(30, 58, 138, 0.08); color: #1e3a8a; }
.c-teal { background: rgba(15, 118, 110, 0.09); color: #0f766e; }
.c-red { background: rgba(198, 40, 40, 0.08); color: #c62828; }
.c-purple { background: rgba(92, 46, 145, 0.08); color: #5c2e91; }
.tools { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.i { opacity: 0.6; cursor: help; }
.mut { opacity: 0.65; font-size: 11.5px; }
.nw { white-space: nowrap; }
/* One line per invoice (compact rows): supplier in bold, then the concept, cut with "…" (the whole text in the tooltip). */
.pc { max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.n { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
.bad { color: #c62828; font-weight: 600; }
.dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; }
.s-paid { background: #12873a; } .s-late { background: #c62828; } .s-part { background: #d97706; } .s-open { background: #2563eb; }
.detail h3 { margin: 0; font-size: 15px; }
.detail h4 { margin: 12px 0 4px; font-size: 13px; }
.d-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
.concept { margin: 8px 0; font-size: 13px; }
.facts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px 10px; }
.facts div { display: flex; flex-direction: column; font-size: 12px; }
.facts span { opacity: 0.6; font-size: 11px; }
.hint-ok { margin-top: 6px; font-size: 11.5px; color: #12873a; }
.notes { margin-top: 8px; font-size: 11.5px; opacity: 0.75; white-space: pre-wrap; }
.pt { width: 100%; border-collapse: collapse; font-size: 12px; }
.pt td, .pt th { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.15); }
.pt th { text-align: left; font-size: 11.5px; opacity: 0.75; }
.payf { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 8px; align-items: center; }
.frm :deep(.ant-form-item) { margin-bottom: 8px; }
/* one field per row: the standard form layout (label beside the field, assets/theme.css) */
.two, .three { display: block; }
.mt4 { margin-top: 4px; }
.ruc-go { cursor: pointer; opacity: 0.7; }
.ruc-go:hover { opacity: 1; color: rgb(var(--app-primary-rgb, 0, 120, 212)); }
.ruc-st { margin-top: 3px; font-size: 11.5px; color: #15803d; }
.ruc-st.bad { color: #cf1322; }
.att-h { display: flex; justify-content: space-between; align-items: center; }
.files { display: flex; flex-direction: column; gap: 2px; }
.fl { display: grid; grid-template-columns: 18px minmax(0, 1fr) auto 28px; gap: 6px; align-items: center; font-size: 12px; padding: 2px 4px; border-radius: 4px; }
.fl:hover { background: rgba(37, 99, 235, 0.06); }
.fn { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fi { font-size: 15px; opacity: 0.7; }
.fi.pdf { color: #c62828; opacity: 1; }
.fi.img { color: #2563eb; opacity: 1; }
.drop :deep(.ant-upload) { padding: 6px !important; }
.sch-top { display: flex; gap: 8px; align-items: center; margin-bottom: 8px; font-size: 13px; }
.sch-h { margin: 10px 0 4px; }
.sch tr.late td { color: #c62828; }
@media (max-width: 768px) { .cards { grid-template-columns: 1fr 1fr; } }
</style>
