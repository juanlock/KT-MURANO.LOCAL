<template>
  <div class="page pay" :class="{ 'sch-only': scheduleOnly }">
    <!-- What is owed, by currency (her sheet keeps soles and dollars apart). -->
    <!-- Each card opens its invoices (user, 2026-12-02). -->
    <div v-if="!scheduleOnly" class="cards">
      <div class="card c-navy click" @click="openCard(L('To pay in soles', 'Por pagar en soles'), { status: 'open', currency: 'PEN' })"><span>{{ L('To pay S/', 'Por pagar S/') }}</span><b>{{ money(sum.PEN?.open_amount) }}</b><small>{{ num(sum.PEN?.n_open) }} {{ L('invoices', 'facturas') }}</small></div>
      <div class="card c-teal click" @click="openCard(L('To pay in dollars', 'Por pagar en dólares'), { status: 'open', currency: 'USD' })"><span>{{ L('To pay US$', 'Por pagar US$') }}</span><b>{{ money(sum.USD?.open_amount) }}</b><small>{{ num(sum.USD?.n_open) }} {{ L('invoices', 'facturas') }}</small></div>
      <div class="card c-red click" @click="openCard(L('Overdue invoices', 'Facturas vencidas'), { status: 'overdue' })"><span>{{ L('Overdue', 'Vencidas') }}</span><b>S/ {{ money(sum.PEN?.overdue_amount) }}</b><small>US$ {{ money(sum.USD?.overdue_amount) }} · {{ num(Number(sum.PEN?.n_overdue || 0) + Number(sum.USD?.n_overdue || 0)) }} {{ L('invoices', 'facturas') }}</small></div>
      <div class="card c-purple click" @click="openCard(L('Invoices in the list', 'Facturas en la lista'), listParams())"><span>{{ L('Invoices listed', 'Facturas en la lista') }}</span><b>{{ num(crud.total?.value ?? crud.rows.value?.length) }}</b><small>S/ {{ money(sum.PEN?.total) }} · US$ {{ money(sum.USD?.total) }}</small></div>
    </div>
    <PayablesListModal ref="cardModal" in-page @open-invoice="pickId" />

    <!-- Pay the selected invoices: each for what is left, same date, method, bank and operation -->
    <a-modal v-model:open="many.open" :title="L('Pay the selected invoices', 'Pagar las facturas seleccionadas')" width="min(900px, 96vw)"
      :ok-text="L('Pay', 'Pagar')" :cancel-text="L('Cancel', 'Cancelar')" :confirm-loading="many.saving" @ok="payMany">
      <table class="pt">
        <tr v-for="r in many.rows" :key="r.id"><td class="nw">{{ date(r.date) }}</td><td class="one-cell" :title="`${r.provider} · ${r.concept || ''}`"><b>{{ r.provider }}</b> <span class="mut">{{ r.concept }}</span></td><td class="n">{{ cur(r.currency) }} {{ money(r.left) }}</td></tr>
      </table>
      <div class="many-tot">{{ many.rows.length }} {{ L('invoices', 'facturas') }}<span v-for="(v, c) in manyTotals" :key="c"> · {{ cur(c) }} {{ money(v) }}</span></div>
      <div class="payf">
        <a-date-picker v-model:value="many.date" value-format="YYYY-MM-DD" style="width: 140px" />
        <a-select v-model:value="many.method_id" style="width: 180px" :options="methodOptions" />
        <a-input v-model:value="many.bank" style="width: 110px" placeholder="BCP / BBVA" />
        <a-input v-model:value="many.reference" style="width: 160px" :placeholder="L('Operation No.', 'Nº operación')" />
      </div>
    </a-modal>

    <a-modal v-model:open="supCard.open" :title="supCard.name" :footer="null" width="min(1300px, 96vw)" :style="{ top: '16px' }" destroy-on-close>
      <SupplierDetails v-if="supCard.open" :supplier-id="supCard.id" embedded @open-invoice="id => { supCard.open = false; pick({ id }); }" />
    </a-modal>

    <div v-if="!scheduleOnly" class="tools">
      <!-- The date filter up here (2026-12-02: in the table's bar it overlapped the other filters). -->
      <PresetRangeFilter v-model:value="range" value-format="YYYY-MM-DD" allow-all :apply-default="false" @change="reload" />
      <a-select v-model:value="provider" allow-clear show-search option-filter-prop="label" size="small" style="width: 220px" :placeholder="L('Supplier', 'Proveedor')" :options="providerOptions" @change="reload" />
    </div>

    <a-row v-if="!scheduleOnly" :gutter="12">
      <a-col :span="24" class="col-list">
        <a-card size="small">
          <!-- Status as coloured buttons, then Agregar Nuevo and Programación de pagos (2026-12-02); the search and the other
               filters go in the table's own bar below. -->
          <div class="st-row">
            <button v-for="o in statusOptions" :key="o.value" class="fbtn" :class="{ on: status === o.value }" :style="{ '--c': o.color }" @click="status = o.value; reload()">{{ o.label }}</button>
            <!-- the three buttons at the far right of the table (2026-12-02) -->
            <span class="grow" />
            <a-button type="primary" size="small" @click="startNew"><PlusOutlined /> {{ L('Add new', 'Agregar Nuevo') }}</a-button>
            <a-button size="small" @click="openSchedule"><CalendarOutlined /> {{ L('Schedule', 'Programación') }}</a-button>
            <a-button size="small" :loading="exporting === 'xlsx'" @click="listExport('xlsx')"><FileExcelOutlined /> Excel</a-button>
            <a-button size="small" :loading="exporting === 'pdf'" @click="listExport('pdf')"><FilePdfOutlined /> PDF</a-button>
            <a-upload :show-upload-list="false" accept=".xlsx,.xls" :before-upload="importFile">
              <a-button size="small" :loading="importing"><UploadOutlined /> {{ L('Import', 'Importar') }}</a-button>
            </a-upload>
            <a-tooltip :title="L('Upload «PAGO DE PROVEEDORES» as it is: its latest soles and dollars sheets become the invoices to pay. A line already imported is never repeated; one marked PAGADO is recorded as paid.', 'Suba «PAGO DE PROVEEDORES» tal cual: sus últimas hojas de soles y dólares pasan a ser las facturas por pagar. Una línea ya importada nunca se repite; una marcada PAGADO queda pagada.')"><InfoCircleOutlined class="i" /></a-tooltip>
          </div>
          <DataTable :crud="crud" :columns="columns" compact-toolbar bulk-select table-key="transport-payables" :row-click="pick" :selected-key="selId">
            <!-- several invoices paid at once (user, 2026-12-02): each for what is left -->
            <template #bulk="{ ids }">
              <a-button type="primary" size="small" @click="openPayMany(ids)"><DollarOutlined /> {{ L('Pay selected', 'Pagar seleccionadas') }}</a-button>
            </template>
            <template #filters>
              <a-select v-model:value="currency" allow-clear size="small" style="width: 92px" :placeholder="L('Currency', 'Moneda')" :options="currencyOptions" @change="reload" />
              <a-select v-model:value="kind" allow-clear size="small" style="width: 150px" :placeholder="L('Kind', 'Rubro')" :options="kindOptions" @change="reload" />
              <a-select v-model:value="vehicle" allow-clear show-search option-filter-prop="label" size="small" style="width: 110px" :placeholder="L('Bus', 'Bus')" :options="busFilterOptions" @change="reload" />
              <a-date-picker v-model:value="dateOn" value-format="YYYY-MM-DD" size="small" style="width: 150px" :placeholder="L('Issue date', 'Fecha emisión')" @change="reload" />
              <a-date-picker v-model:value="dueOn" value-format="YYYY-MM-DD" size="small" style="width: 160px" :placeholder="L('Due date', 'Fecha vencimiento')" @change="reload" />
            </template>
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'date'"><a class="nw dlink" :title="L('Only this day', 'Solo este día')" @click.stop="onlyDay('date', record.date)">{{ date(record.date) }}</a></template>
              <!-- The supplier's whole name, small, one line; a click on it opens the supplier's card (its own modal). -->
              <template v-else-if="column.key === 'provider'"><a class="pc" @click.stop="openSupplier(record)">{{ record.provider }}</a></template>
              <template v-else-if="column.key === 'concept'"><span class="mut one" :title="record.concept">{{ record.concept }}</span></template>
              <template v-else-if="column.key === 'bus'"><span class="buses" :title="record.buses">{{ record.buses || '—' }}</span></template>
              <template v-else-if="column.key === 'paid_amount'">
                <span v-if="Number(record.paid_amount) > 0" class="n ok">{{ money(record.paid_amount) }}</span>
                <span v-else class="mut">—</span>
              </template>
              <template v-else-if="column.key === 'paid_on'"><span class="nw" :class="{ mut: !record.paid_on }">{{ record.paid_on ? date(record.paid_on) : '—' }}</span></template>
              <template v-else-if="column.key === 'kind'"><span class="nw">{{ kindName(record.expense_kind).replace(/\s*\(.*\)$/, '') }}</span></template>
              <template v-else-if="column.key === 'GrandTotal'"><span class="n">{{ cur(record.currency) }} {{ money(record.GrandTotal) }}</span></template>
              <template v-else-if="column.key === 'left'"><span class="n" :class="{ bad: record.overdue }">{{ record.left > 0 ? money(record.left) : '—' }}</span></template>
              <template v-else-if="column.key === 'due_date'"><span class="nw" :class="{ bad: record.overdue }" :title="stateName(record)"><span class="dot" :class="'s-' + stateOf(record)" /><a v-if="record.due_date" class="dlink" :title="L('Only this due day', 'Solo los que vencen este día')" @click.stop="onlyDay('due', record.due_date)">{{ date(record.due_date) }}</a><template v-else>—</template></span></template>
            </template>
          </DataTable>
        </a-card>
      </a-col>

      <DetailPanel modal :open="!!panel" :title="panelTitle" class="col-form" @close="panel = null">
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
              <a-form-item :label="L('Buses', 'Buses')">
                <a-select v-model:value="form.vehicle_ids" mode="multiple" allow-clear show-search option-filter-prop="label" :options="busOptions" :placeholder="L('None (shared cost)', 'Ninguno (gasto común)')" />
                <div v-if="form.vehicle_ids.length && kindHasBus(form.kind)" class="hint-ok">{{ form.vehicle_ids.length > 1
                  ? L(`Shared equally among the ${form.vehicle_ids.length} buses in their maintenance on every board.`, `Se reparte por igual entre los ${form.vehicle_ids.length} buses en su mantenimiento en todos los tableros.`)
                  : L('It counts in this bus\'s maintenance on every board.', 'Cuenta en el mantenimiento de este bus en todos los tableros.') }}</div>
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
              <div><span>{{ sel.vehicle_ids?.length > 1 ? L('Buses', 'Buses') : 'Bus' }}</span><b>{{ sel.buses || '—' }}</b></div>
              <div><span>{{ L('Paid on', 'Fecha de pago') }}</span><b :class="{ ok: sel.paid_on }">{{ sel.paid_on ? date(sel.paid_on) : '—' }}</b></div>
              <div v-if="sel.currency === 'USD'"><span>{{ L('Rate', 'T. cambio') }}</span><b>{{ Number(sel.exchange_rate).toFixed(3) }}</b></div>
              <div><span>{{ L('Status', 'Estado') }}</span><b><span class="dot" :class="'s-' + stateOf(sel)" /> {{ stateName(sel) }}</b></div>
            </div>
            <div v-if="sel.maintenance_id" class="hint-ok">{{ sel.vehicle_ids?.length > 1
              ? L(`Counted in the maintenance of the ${sel.vehicle_ids.length} buses on the boards (shared equally).`, `Contada en el mantenimiento de los ${sel.vehicle_ids.length} buses en los tableros (repartida por igual).`)
              : L('Counted in the bus\'s maintenance on the boards.', 'Contada en el mantenimiento del bus en los tableros.') }}</div>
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

            <!-- What the system recorded (the import), always at the foot -- not the user's notes (user, 2026-12-02). -->
            <div v-if="sel.import_note" class="sysnote"><InfoCircleOutlined /> {{ L('System', 'Sistema') }}: {{ sel.import_note }}</div>
          </template>
        </a-card>
      </DetailPanel>
    </a-row>

    <!-- The week's payment schedule: her sheet, from the invoices. -->
    <a-modal v-model:open="sch.open" :title="L('Payment schedule', 'Programación de pagos')" :footer="null" width="min(1400px, 96vw)" :style="{ top: '16px' }">
      <!-- Mayte's weekly sheets as they are (user, 2026-12-07): each Wednesday's sheet planned that week's payments; what was
           not paid went on to the next sheet. One tab in soles, one in dollars, totals at the foot, like the Excel. -->
      <a-segmented v-model:value="sch.mode" size="small" class="sch-mode" :options="[{ value: 'sheet', label: L('Weekly sheets (Excel)', 'Hojas semanales (Excel)') }, { value: 'open', label: L('Pending today', 'Pendientes hoy') }]" />
      <a-spin v-if="sch.mode === 'sheet'" :spinning="sheet.loading">
        <div class="sch-bar">
          <span class="mut">{{ L('Sheet of', 'Hoja del') }}</span>
          <a-button size="small" type="text" :disabled="sheetIdx >= sheet.list.length - 1" @click="stepSheet(1)"><LeftOutlined /></a-button>
          <a-select v-model:value="sheet.date" size="small" style="width: 190px" :options="sheetOptions" @change="loadSheet" />
          <a-button size="small" type="text" :disabled="sheetIdx <= 0" @click="stepSheet(-1)"><RightOutlined /></a-button>
          <span class="grow" />
          <a-button size="small" @click="sheetExport('pdf')"><FilePdfOutlined /> PDF</a-button>
          <a-button size="small" @click="sheetExport('xlsx')"><FileExcelOutlined /> Excel</a-button>
        </div>
        <a-tabs v-model:activeKey="sheet.tab" size="small" class="xl-tabs" :class="`xl-${sheet.tab}`">
          <a-tab-pane v-for="c in ['PEN', 'USD']" :key="c" :tab="sheetTab(c)" />
        </a-tabs>
        <table class="pt xl" :class="`xl-${sheet.tab}`">
          <thead><tr>
            <th>ITEM</th><th v-if="sheet.tab === 'PEN'">{{ L('Bank type', 'Tipo de banco') }}</th><th>{{ L('Account', 'N° de cuenta') }}</th>
            <th>{{ L('Supplier', 'Proveedor') }}</th><th>{{ sheet.tab === 'PEN' ? L('Note', 'Observación') : L('Concept', 'Concepto') }}</th>
            <th class="n">{{ sheet.tab === 'PEN' ? L('To pay', 'Pagar') : L('Debt US$', 'Deuda dól.') }}</th><th class="n">{{ L('Paid', 'Pagado') }}</th>
            <th v-if="sheet.tab === 'PEN'" class="n">{{ L('Owed', 'Por pagar') }}</th><th>{{ sheet.tab === 'PEN' ? L('Date', 'Fecha') : L('Due', 'Vencimiento') }}</th>
            <th v-if="sheet.tab === 'PEN'">{{ L('Origin', 'Origen cuenta') }}</th><th>{{ L('Bank', 'Banco') }}</th>
          </tr></thead>
          <tbody>
            <tr v-for="r in sheetRows" :key="r.id">
              <td>{{ r.item }}</td><td v-if="sheet.tab === 'PEN'" class="nw">{{ r.bank_type }}</td><td class="nw mut">{{ r.account }}</td>
              <td class="nw"><b>{{ r.provider }}</b></td><td class="mut cc" :title="r.concept">{{ r.concept }}</td>
              <td class="n">{{ r.to_pay ? money(r.to_pay) : '' }}</td><td class="n">{{ r.paid ? money(r.paid) : (r.paid_text || '') }}</td>
              <td v-if="sheet.tab === 'PEN'" class="n">{{ r.owed ? money(r.owed) : '' }}</td><td class="nw">{{ r.due_date ? date(r.due_date) : '' }}</td>
              <td v-if="sheet.tab === 'PEN'">{{ r.origin }}</td><td>{{ r.bank }}</td>
            </tr>
            <tr v-if="!sheetRows.length"><td colspan="11" class="mut">{{ sheet.list.length ? L('This sheet has no lines.', 'Esta hoja no tiene líneas.') : L('No sheet yet: import «PAGO DE PROVEEDORES».', 'Aún no hay hojas: importe «PAGO DE PROVEEDORES».') }}</td></tr>
          </tbody>
          <tfoot v-if="sheetRows.length"><tr>
            <td :colspan="sheet.tab === 'PEN' ? 5 : 4"><b>{{ L('Total', 'Total') }}</b></td>
            <td class="n"><b>{{ money(sheet.data?.[sheet.tab]?.to_pay) }}</b></td><td class="n"><b>{{ money(sheet.data?.[sheet.tab]?.paid) }}</b></td>
            <td v-if="sheet.tab === 'PEN'" class="n"><b>{{ money(sheet.data?.[sheet.tab]?.owed) }}</b></td><td :colspan="sheet.tab === 'PEN' ? 3 : 2" />
          </tr></tfoot>
        </table>
      </a-spin>
      <template v-else>
      <!-- The payment days (2026-12-02: she pays on Wednesdays): a month with its Wednesdays marked -- how many invoices fall
           on each and how much --; a click filters the schedule up to that day. -->
      <div class="cal">
        <div class="cal-nav">
          <a-button size="small" type="text" @click="calMonth = calMonth.subtract(1, 'month')"><LeftOutlined /></a-button>
          <b>{{ calTitle }}</b>
          <a-button size="small" type="text" @click="calMonth = calMonth.add(1, 'month')"><RightOutlined /></a-button>
          <span class="mut">{{ L('Left to pay, due up to', 'Por pagar, con vencimiento hasta') }} <b>{{ date(sch.to) }}</b> {{ L('(and those without a due date)', '(y las que no tienen fecha)') }}</span>
          <!-- the day's dollar, SUNAT (user, 2026-12-03) -->
          <span v-if="sch.data?.rate" class="sch-rate" :title="sch.data.rate.source === 'SUNAT' ? L('SUNAT selling rate of the day', 'Tipo de cambio venta SUNAT del día') : L('SUNAT did not answer: the rate of the latest invoice in dollars', 'SUNAT no respondió: tipo de cambio de la última factura en dólares')">
            {{ L('Exchange rate', 'Tipo de cambio') }} {{ sch.data.rate.source === 'SUNAT' ? 'SUNAT' : L('(last invoice)', '(última factura)') }}: <b>{{ Number(sch.data.rate.rate).toFixed(3) }}</b><small v-if="sch.data.rate.date"> · {{ date(sch.data.rate.date) }}</small>
            <template v-if="Number(sch.data?.USD?.total)"> · {{ L('dollars in soles', 'dólares en soles') }} ≈ S/ {{ money(Number(sch.data.USD.total) * Number(sch.data.rate.rate)) }} · {{ L('total', 'total') }} ≈ S/ {{ money(Number(sch.data?.PEN?.total || 0) + Number(sch.data.USD.total) * Number(sch.data.rate.rate)) }}</template>
          </span>
        </div>
        <div class="cal-grid">
          <span v-for="d in DOW" :key="d" class="cal-dow">{{ d }}</span>
          <div v-for="c in calCells" :key="c.key" class="cal-d"
            :class="{ out: !c.inMonth, wed: c.wed, has: !!c.info, late: c.info?.overdue, on: c.date === sch.to, today: c.today }"
            @click="c.wed || c.info ? pickDay(c.date) : null">
            <span class="cal-n">{{ c.day }}</span>
            <small v-if="c.info">{{ c.info.n }} · {{ calAmount(c.info) }}</small>
          </div>
        </div>
      </div>
      <a-spin :spinning="sch.loading">
        <a-tabs v-model:activeKey="sch.tab" size="small">
          <a-tab-pane v-for="c in ['PEN', 'USD']" :key="c" :tab="`${c === 'PEN' ? L('Soles', 'Soles') : L('Dollars', 'Dólares')} · ${cur(c)} ${money(sch.data?.[c]?.total)} (${(sch.data?.[c]?.rows || []).length})`" />
        </a-tabs>
        <div class="sch-bar">
          <span class="mut">{{ L('Columns', 'Columnas') }}:</span>
          <a-checkbox v-model:checked="sch.cols.amount">{{ L('Amount', 'Importe') }}</a-checkbox>
          <a-checkbox v-model:checked="sch.cols.left">{{ L('To pay', 'Por pagar') }}</a-checkbox>
          <a-checkbox v-model:checked="sch.cols.paid">{{ L('Paid (date)', 'Pagado (fecha)') }}</a-checkbox>
          <span class="grow" />
          <span v-if="sch.sel.length" class="mut">{{ sch.sel.length }} {{ L('selected', 'seleccionadas') }} · {{ cur(sch.tab) }} {{ money(selTotal) }}</span>
          <a-button size="small" type="primary" :disabled="!sch.sel.length" @click="openPayMany(sch.sel)"><DollarOutlined /> {{ L('Record payment', 'Registrar pago') }}</a-button>
          <a-button size="small" @click="schExport('pdf')"><FilePdfOutlined /> PDF</a-button>
          <a-button size="small" @click="schExport('xlsx')"><FileExcelOutlined /> Excel</a-button>
        </div>
        <table class="pt sch">
          <thead><tr>
            <th class="ck"><a-checkbox :checked="schRows.length > 0 && sch.sel.length === schRows.length" :indeterminate="sch.sel.length > 0 && sch.sel.length < schRows.length" @change="e => sch.sel = e.target.checked ? schRows.map(r => r.id) : []" /></th>
            <th>#</th><th>{{ L('Supplier', 'Proveedor') }}</th><th>{{ L('Concept', 'Concepto') }}</th><th>{{ L('Type', 'Tipo') }}</th><th>Bus</th><th>{{ L('Due', 'Vence') }}</th>
            <th v-if="sch.cols.amount" class="n">{{ L('Amount', 'Importe') }}</th>
            <th v-if="sch.cols.paid" class="n">{{ L('Paid', 'Pagado') }}</th>
            <th v-if="sch.cols.left" class="n">{{ L('To pay', 'Por pagar') }}</th>
          </tr></thead>
          <tbody>
            <tr v-for="(r, i) in schRows" :key="r.id" :class="{ late: r.overdue }">
              <td class="ck"><a-checkbox :checked="sch.sel.includes(r.id)" @change="e => toggleSel(r.id, e.target.checked)" /></td>
              <td>{{ i + 1 }}</td><td class="nw"><b>{{ r.provider }}</b></td><td class="mut cc">{{ r.concept }}</td>
              <td class="nw">{{ kindName(r.expense_kind).replace(/\s*\(.*\)$/, '') }}</td>
              <td>{{ r.buses || (r.bus ? r.bus.replace(/^Bus\s+/i, '') : '') }}</td>
              <td class="nw">{{ r.due_date ? date(r.due_date) : '—' }}</td>
              <td v-if="sch.cols.amount" class="n">{{ money(r.GrandTotal) }}</td>
              <td v-if="sch.cols.paid" class="n">{{ Number(r.paid_amount) > 0 ? money(r.paid_amount) + (r.paid_on ? ' (' + date(r.paid_on) + ')' : '') : '—' }}</td>
              <td v-if="sch.cols.left" class="n">{{ money(r.left) }}</td>
            </tr>
            <tr v-if="!schRows.length"><td colspan="10" class="mut">{{ L('Nothing to pay.', 'Nada por pagar.') }}</td></tr>
          </tbody>
        </table>
      </a-spin>
      </template>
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
import { ref, reactive, computed, onMounted, watch } from 'vue';
const props = defineProps({ scheduleOnly: { type: Boolean, default: false } });
const emit = defineEmits(['close']);
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import { PlusOutlined, UploadOutlined, CalendarOutlined, InfoCircleOutlined, EditOutlined, DeleteOutlined, SearchOutlined, PaperClipOutlined,
  FilePdfOutlined, FileImageOutlined, FileOutlined, DollarOutlined, FileExcelOutlined, LeftOutlined, RightOutlined } from '@ant-design/icons-vue';
import { useRoute } from 'vue-router';
import PayablesListModal from '../../components/PayablesListModal.vue';
import DataTable from '../../components/DataTable.vue';
import DetailPanel from '../../components/DetailPanel.vue';
import PresetRangeFilter from '../../components/PresetRangeFilter.vue';
import SupplierDetails from '../people/SupplierDetails.vue';

// The supplier's card in its own modal, from a click on its name in the list (2026-12-02).
const supCard = reactive({ open: false, id: null, name: '' });
function openSupplier(r) { if (r.provider_id) Object.assign(supCard, { open: true, id: r.provider_id, name: r.provider }); }
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useUiStore } from '../../stores/ui';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';

const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
useBarTitle(L('Invoices', 'Factura'));
const route = useRoute();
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
  { value: 'open', label: L('To pay', 'Por pagar'), color: '#c2410c' }, { value: 'overdue', label: L('Overdue', 'Vencidas'), color: '#c62828' },
  { value: 'paid', label: L('Paid', 'Pagadas'), color: '#12873a' }, { value: 'all', label: L('All', 'Todas'), color: '#475569' },
]);
const currency = ref(undefined);
const kind = ref(undefined);
const vehicle = ref(undefined);
const range = ref(null);
const dateField = ref('date');
const dateOn = ref(null);
const dueOn = ref(null);
const dateFieldOptions = computed(() => [{ value: 'date', label: L('Invoice date', 'Fecha') }, { value: 'due', label: L('Due date', 'Vencimiento') }]);
// the one range sent as from/to, paid_from/paid_to or due_from/due_to
const rangeParams = () => { const p = { date: ['from', 'to'], paid: ['paid_from', 'paid_to'], due: ['due_from', 'due_to'] }[dateField.value]; return { [p[0]]: range.value?.[0], [p[1]]: range.value?.[1] }; };
const crud = useCrudTable('transport/payables', {
  rowsKey: 'rows', sortField: 'due_date', sortType: 'asc', limit: 30,
  params: () => ({ status: status.value === 'all' ? undefined : status.value, currency: currency.value, kind: kind.value, vehicle: vehicle.value, provider: provider.value, ...rangeParams(), date_on: dateOn.value || undefined, due_on: dueOn.value || undefined }),
});
const sum = computed(() => crud.payload.value?.summary || {});
// the longest supplier name of the rows on screen, measured in its own font (.pc: 600 12px) + the cell's padding
let measureCtx = null;
const providerWidth = computed(() => {
  const names = (crud.rows.value || []).map(r => r.provider || '');
  if (!names.length) return 160;
  if (!measureCtx) {
    measureCtx = document.createElement('canvas').getContext('2d');
    measureCtx.font = `600 12px ${getComputedStyle(document.body).fontFamily}`;
  }
  const max = Math.max(...names.map(n => measureCtx.measureText(n).width));
  return Math.min(340, Math.max(110, Math.ceil(max) + 22));
});
const columns = computed(() => [
  // Every column fits the list's width (user's rule, 2026-12-02: never a horizontal scroll bar in a table); the status is the
  // coloured dot before the due date (its name on hover).
  // Every row in ONE line (convention; user 2026-12-03: "no se puede mostrar la info en 2 filas"): the dates whole, the
  // concept wide (whole on hover), the paid date in its own column instead of under the amount, the buses on one line.
  { title: L('Date', 'Fecha'), key: 'date', dataIndex: 'date', sorter: true, width: 100 },
  // Autosize (user, 2026-12-03): the supplier is as wide as its longest name on the page (never cut, no empty space); the
  // concept takes all the rest of the width ("…" only when it really does not fit, whole on hover).
  { title: L('Supplier', 'Proveedor'), key: 'provider', dataIndex: 'provider', sorter: true, width: providerWidth.value },
  { title: L('Concept', 'Concepto'), key: 'concept', dataIndex: 'concept', ellipsis: true },
  { title: 'Bus', key: 'bus', dataIndex: 'bus', sorter: true, width: 78, align: 'center', ellipsis: true },
  { title: L('Kind', 'Rubro'), key: 'kind', dataIndex: 'expense_kind', width: 104 },
  { title: L('Amount', 'Monto'), key: 'GrandTotal', dataIndex: 'GrandTotal', sorter: true, width: 118, align: 'right' },
  // what was paid and when (user, 2026-12-02: "así no lo tenga el Excel, una columna importe pagado y su fecha")
  { title: L('Paid', 'Pagado'), key: 'paid_amount', dataIndex: 'paid_amount', sorter: true, width: 100, align: 'right' },
  { title: L('Paid on', 'Fecha pago'), key: 'paid_on', dataIndex: 'paid_on', width: 100 },
  { title: L('Left', 'Saldo'), key: 'left', dataIndex: 'left', sorter: true, width: 96, align: 'right' },
  { title: L('Due', 'Vence'), key: 'due_date', dataIndex: 'due_date', sorter: true, width: 112 },
]);
const stateOf = r => (r.payment_statut === 'paid' ? 'paid' : r.overdue ? 'late' : r.payment_statut === 'partial' ? 'part' : 'open');
const stateName = r => ({ paid: L('Paid', 'Pagada'), late: L('Overdue', 'Vencida'), part: L('Partial', 'Parcial'), open: L('To pay', 'Por pagar') })[stateOf(r)];
async function reload() { crud.page.value = 1; await crud.fetchRows(); }
// A click on a Fecha / Vence date (user, 2026-12-07: "solo las que vencen el 31-10 para exportarla"): that day only, any status.
function onlyDay(field, d) { if (field === 'due') dueOn.value = d; else dateOn.value = d; reload(); }

// ---- the right side: one invoice, or the form
const panel = ref(null);   // 'view' | 'form' | null
const sel = ref(null);
const selId = computed(() => (panel.value === 'view' ? sel.value?.id : null));
const panelTitle = computed(() => (panel.value === 'form' ? L('Invoice', 'Factura') : sel.value?.provider || ''));
async function pick(r) {
  try { sel.value = await http.get(`transport/payables/${r.id}`); panel.value = 'view'; resetPay(); } catch (e) { message.error(L('Could not open it.', 'No se pudo abrir.')); }
}
const blank = () => ({ id: null, provider_id: undefined, provider_name: '', provider_ruc: '', provider_address: '', supplier_invoice: '', date: dayjs().format('YYYY-MM-DD'), due_date: null,
  currency: 'PEN', exchange_rate: meta.value.usd_rate, amount: null, concept: '', kind: 'mantenimiento', vehicle_ids: [], notes: '' });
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
    kind: s.expense_kind, vehicle_ids: [...(s.vehicle_ids || [])], notes: s.notes || '' });
  panel.value = 'form';
}
function cancelForm() { panel.value = sel.value ? 'view' : null; }
// "bus 230-200-220, bus 270" typed in the concept picks those buses (as the import does).
function guessBus() {
  if (form.vehicle_ids.length) return;
  const nums = [...new Set((form.concept.match(/\bbus(?:es)?\s*(?:n[°ºo]?\.?\s*)?((?:\d{3}(?!\d)\s*(?:[,\-/+&]|\by\b)?\s*)+)/gi) || []).flatMap(g => g.match(/\d{3}/g) || []))];
  form.vehicle_ids = nums.map(n => meta.value.vehicles.find(x => (x.name.match(/\d{3}/) || [])[0] === n)?.id).filter(Boolean);
}
const saving = ref(false);
async function save() {
  if ((!form.provider_id && !form.provider_name.trim()) || !form.date || !form.amount || !form.concept.trim()) {
    message.warning(L('Supplier, date, amount and concept are required.', 'Proveedor, fecha, monto y concepto son obligatorios.'));
    return;
  }
  saving.value = true;
  try {
    const body = { ...form, vehicle_ids: form.vehicle_ids, vehicle_id: form.vehicle_ids[0] || null, provider_id: form.provider_id || null };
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

// ---- the cards' lists (each card opens its invoices) and an invoice by id (from a list or a board's link)
const cardModal = ref(null);
const listParams = () => ({ status: status.value === 'all' ? undefined : status.value, currency: currency.value, kind: kind.value, vehicle: vehicle.value, from: range.value?.[0], to: range.value?.[1], search: crud.search?.value || undefined });
function openCard(title, params) { cardModal.value?.show(title, params); }
async function pickId(id, query) {
  if (query) { applyQuery(query); await reload(); return; }
  if (id) await pick({ id });
}
// ?open=ID opens that invoice; ?provider / ?vehicle / ?status / ?kind / ?currency / ?from / ?to filter the list (from the board).
const provider = ref(undefined);
function applyQuery(q) {
  if (q.status) status.value = q.status;
  if (q.currency) currency.value = q.currency;
  if (q.kind) kind.value = q.kind;
  if (q.vehicle) vehicle.value = String(q.vehicle);
  if (q.provider) provider.value = Number(q.provider);
  if (q.from || q.to) range.value = [q.from || '2000-01-01', q.to || dayjs().format('YYYY-MM-DD')];
}

// ---- several invoices paid at once
const many = reactive({ open: false, ids: [], rows: [], date: dayjs().format('YYYY-MM-DD'), method_id: 6, bank: '', reference: '', saving: false });
async function openPayMany(ids) {
  const r = await http.get('transport/payables', { page: 1, limit: 500, status: 'open', ids: ids.join(',') });
  many.rows = (r.rows || []).filter(x => ids.includes(x.id) && x.left > 0);
  many.ids = many.rows.map(x => x.id);
  if (!many.ids.length) { message.info(L('The selected invoices are already paid.', 'Las facturas seleccionadas ya están pagadas.')); return; }
  Object.assign(many, { open: true, date: dayjs().format('YYYY-MM-DD'), method_id: 6, bank: '', reference: '' });
}
const manyTotals = computed(() => many.rows.reduce((t, r) => { t[r.currency] = (t[r.currency] || 0) + r.left; return t; }, {}));
async function payMany() {
  many.saving = true;
  try {
    const r = await http.post('transport/payables/pay-many', { ids: many.ids, date: many.date, method_id: many.method_id, bank: many.bank, reference: many.reference });
    message.success(L(`${r.n} invoices paid`, `${r.n} facturas pagadas`));
    many.open = false;
    crud.selectedIds.value = [];
    await crud.fetchRows();
    if (sel.value && many.ids.includes(sel.value.id)) await pick({ id: sel.value.id });
    if (sch.open) { sch.sel = []; await loadSchedule(); }   // paid from the schedule: it refreshes there
  } catch (e) { message.error(e?.data?.message || L('Could not pay.', 'No se pudo pagar.')); } finally { many.saving = false; }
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
// Up to the next Wednesday (her payment day; today when it is Wednesday).
const nextWed = () => dayjs().add((3 - dayjs().day() + 7) % 7, 'day').format('YYYY-MM-DD');
const sch = reactive({ mode: 'sheet', open: false, to: nextWed(), loading: false, data: null, tab: 'PEN', sel: [],
  cols: { amount: true, left: true, paid: false } });
const schRows = computed(() => sch.data?.[sch.tab]?.rows || []);
const selTotal = computed(() => schRows.value.filter(r => sch.sel.includes(r.id)).reduce((t, r) => t + Number(r.left || 0), 0));
function toggleSel(id, on) { sch.sel = on ? [...new Set([...sch.sel, id])] : sch.sel.filter(x => x !== id); }
watch(() => sch.tab, () => { sch.sel = []; });
// The calendar: a month, Monday first; Wednesdays marked, the days with invoices due show how many and how much.
const DOW = computed(() => (L('x', 'y') === 'y' ? ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'] : ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su']));
const calMonth = ref(dayjs().startOf('month'));
const calTitle = computed(() => { const s = calMonth.value.format('MMMM YYYY'); return s.charAt(0).toUpperCase() + s.slice(1); });
const calCells = computed(() => {
  const info = Object.fromEntries((sch.data?.calendar || []).map(c => [c.date, c]));
  const first = calMonth.value;
  const start = first.subtract((first.day() + 6) % 7, 'day');
  const today = dayjs().format('YYYY-MM-DD');
  return Array.from({ length: 42 }, (_, i) => {
    const d = start.add(i, 'day');
    const ds = d.format('YYYY-MM-DD');
    return { key: ds, date: ds, day: d.date(), inMonth: d.month() === first.month(), wed: d.day() === 3, info: info[ds] || null, today: ds === today };
  });
});
const calAmount = c => [Number(c.PEN) > 0 ? 'S/ ' + money(c.PEN) : '', Number(c.USD) > 0 ? 'US$ ' + money(c.USD) : ''].filter(Boolean).join(' + ');
function pickDay(d) { sch.to = d; sch.sel = []; loadSchedule(); }
// PDF / Excel of the tab on screen, with the chosen columns.
async function schExport(kind) {
  const cols = [
    { title: '#', key: 'n', exportValue: (r, i) => i + 1 },
    { title: L('Supplier', 'Proveedor'), key: 'provider', dataIndex: 'provider' },
    { title: L('Concept', 'Concepto'), key: 'concept', dataIndex: 'concept' },
    { title: L('Type', 'Tipo'), key: 'kind', exportValue: r => kindName(r.expense_kind).replace(/\s*\(.*\)$/, '') },
    { title: 'Bus', key: 'bus', exportValue: r => r.buses || (r.bus || '').replace(/^Bus\s+/i, '') },
    { title: L('Due', 'Vence'), key: 'due', exportValue: r => (r.due_date ? date(r.due_date) : '') },
    ...(sch.cols.amount ? [{ title: L('Amount', 'Importe'), key: 'amt', exportValue: r => money(r.GrandTotal) }] : []),
    ...(sch.cols.paid ? [{ title: L('Paid', 'Pagado'), key: 'paid', exportValue: r => (Number(r.paid_amount) > 0 ? money(r.paid_amount) + (r.paid_on ? ' (' + date(r.paid_on) + ')' : '') : '') }] : []),
    ...(sch.cols.left ? [{ title: L('To pay', 'Por pagar'), key: 'left', exportValue: r => money(r.left) }] : []),
  ];
  const rows = schRows.value.map((r, i) => ({ ...r, n: i + 1 }));
  cols[0].exportValue = r => r.n;
  const title = `${L('Payment schedule', 'Programación de pagos')} ${sch.tab === 'PEN' ? L('Soles', 'Soles') : L('Dollars', 'Dólares')} ${L('up to', 'al')} ${date(sch.to)}`;
  const { exportExcel, exportPdf } = await import('../../lib/exporters');
  if (kind === 'xlsx') await exportExcel(title, cols, rows);
  else await exportPdf(title, cols, rows, { landscape: true });
}
// Excel / PDF of the list (user, 2026-12-07): every invoice with the filters, search and order on screen, not only the page.
const exporting = ref(null);
async function listExport(fmt) {
  exporting.value = fmt;
  try {
    const base = { status: status.value === 'all' ? undefined : status.value, currency: currency.value, kind: kind.value,
      vehicle: vehicle.value, provider: provider.value, ...rangeParams(), date_on: dateOn.value || undefined, due_on: dueOn.value || undefined,
      search: crud.search.value, SortField: crud.sortField.value, SortType: crud.sortType.value, limit: 200 };
    let rows = [];
    for (let page = 1; page <= 50; page++) {
      const res = await http.get('transport/payables', { ...base, page });
      rows = rows.concat(res.rows || []);
      if (!res.rows?.length || rows.length >= (res.totalRows || 0)) break;
    }
    const cols = [
      { title: L('Date', 'Fecha'), key: 'date', exportValue: r => (r.date ? date(r.date) : '') },
      { title: L('Supplier', 'Proveedor'), key: 'provider', dataIndex: 'provider' },
      { title: L('Concept', 'Concepto'), key: 'concept', dataIndex: 'concept' },
      { title: 'Bus', key: 'bus', exportValue: r => r.buses || (r.bus || '').replace(/^Bus\s+/i, '') },
      { title: L('Kind', 'Rubro'), key: 'kind', exportValue: r => kindName(r.expense_kind).replace(/\s*\(.*\)$/, '') },
      { title: L('Currency', 'Moneda'), key: 'cur', exportValue: r => cur(r.currency) },
      { title: L('Amount', 'Monto'), key: 'amt', exportValue: r => money(r.GrandTotal) },
      { title: L('Paid', 'Pagado'), key: 'paid', exportValue: r => (Number(r.paid_amount) > 0 ? money(r.paid_amount) : '') },
      { title: L('Paid on', 'Fecha pago'), key: 'paid_on', exportValue: r => (r.paid_on ? date(r.paid_on) : '') },
      { title: L('Left', 'Saldo'), key: 'left', exportValue: r => money(r.left) },
      { title: L('Due', 'Vence'), key: 'due', exportValue: r => (r.due_date ? date(r.due_date) : '') },
      { title: L('Status', 'Estado'), key: 'st', exportValue: r => stateName(r) },
    ];
    const title = L('Supplier invoices', 'Facturas de proveedores');
    const { exportExcel, exportPdf } = await import('../../lib/exporters');
    if (fmt === 'xlsx') await exportExcel(title, cols, rows);
    else await exportPdf(title, cols, rows, { landscape: true });
  } finally {
    exporting.value = null;
  }
}
async function loadSchedule() { sch.loading = true; try { sch.data = await http.get('transport/payables/schedule', { to: sch.to }); } finally { sch.loading = false; } }
// Weekly sheets (2026-12-07): the list of sheets kept, the one on screen, soles / dollars.
const sheet = reactive({ list: [], date: null, data: null, tab: 'PEN', loading: false });
const sheetOptions = computed(() => sheet.list.map(s => ({ value: s.date, label: date(s.date) })));
const sheetIdx = computed(() => sheet.list.findIndex(s => s.date === sheet.date));
const sheetRows = computed(() => sheet.data?.[sheet.tab]?.rows || []);
// "Soles · S/ 102,648.61 · 29 líneas · Por pagar S/ 357,941.60" (user, 2026-12-07: no sheet name -- the date is above)
const sheetTab = c => { const d = sheet.data?.[c] || {}; const n = (d.rows || []).length;
  return [c === 'PEN' ? L('Soles', 'Soles') : L('Dollars', 'Dólares'), `${cur(c)} ${money(d.to_pay)}`, `${n} ${L(n === 1 ? 'line' : 'lines', n === 1 ? 'línea' : 'líneas')}`,
    ...(Number(d.owed) > 0 ? [`${L('Owed', 'Por pagar')} ${cur(c)} ${money(d.owed)}`] : [])].join(' · '); };
async function loadSheets() {
  sheet.loading = true;
  try {
    sheet.list = await http.get('transport/payables/sheets');
    if (!sheet.date && sheet.list.length) sheet.date = sheet.list[0].date;
    if (sheet.date) await loadSheet();
  } finally { sheet.loading = false; }
}
async function loadSheet() { sheet.loading = true; try { sheet.data = await http.get('transport/payables/sheet', { date: sheet.date }); } finally { sheet.loading = false; } }
watch(() => sch.mode, m => { if (m === 'sheet' && !sheet.list.length) loadSheets(); });
function stepSheet(d) { const s = sheet.list[sheetIdx.value + d]; if (s) { sheet.date = s.date; loadSheet(); } }
async function sheetExport(fmt) {
  const pen = sheet.tab === 'PEN';
  const cols = [
    { title: 'ITEM', key: 'item', dataIndex: 'item' },
    ...(pen ? [{ title: 'TIPO DE BANCO', key: 'bank_type', dataIndex: 'bank_type' }] : []),
    { title: 'N° DE CUENTA', key: 'account', dataIndex: 'account' },
    { title: 'PROVEEDOR', key: 'provider', dataIndex: 'provider' },
    { title: pen ? 'OBSERVACION' : 'CONCEPTO', key: 'concept', dataIndex: 'concept' },
    { title: pen ? 'PAGAR' : 'DEUDA DOL.', key: 'to_pay', exportValue: r => (r.to_pay ? money(r.to_pay) : '') },
    { title: pen ? 'PAGADO' : 'PAGADAS', key: 'paid', exportValue: r => (r.paid ? money(r.paid) : r.paid_text || '') },
    ...(pen ? [{ title: 'POR PAGAR', key: 'owed', exportValue: r => (r.owed ? money(r.owed) : '') }] : []),
    { title: pen ? 'FECHA' : 'VENCIMIENTO', key: 'due', exportValue: r => (r.due_date ? date(r.due_date) : '') },
    ...(pen ? [{ title: 'ORIGEN CUENTA', key: 'origin', dataIndex: 'origin' }] : []),
    { title: 'BANCO', key: 'bank', dataIndex: 'bank' },
  ];
  const d = sheet.data?.[sheet.tab] || {};
  const rows = [...sheetRows.value, { item: 'TOTAL', to_pay: d.to_pay, paid: d.paid, owed: d.owed }];
  const title = `${pen ? 'PAGO PROVEEDORES SOLES' : 'PAGO PROVEEDORES DOLARES'} ${d.name || ''} (${date(sheet.date)})`;
  const { exportExcel, exportPdf } = await import('../../lib/exporters');
  if (fmt === 'xlsx') await exportExcel(title.replace(/[\\/:*?"<>|]/g, '-'), cols, rows);
  else await exportPdf(title, cols, rows, { landscape: true });
}
function openSchedule() { sch.open = true; if (sch.mode === 'sheet') loadSheets(); loadSchedule(); }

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
// The Facturación board's "Programación" button (2026-12-03): only the schedule modal, its pay modal included; closed -> 'close'.
watch(() => sch.open, o => { if (!o && props.scheduleOnly) emit('close'); });
onMounted(async () => {
  await loadMeta();
  if (props.scheduleOnly) { openSchedule(); return; }
  applyQuery(route.query || {});
  await crud.fetchRows();
  // The detail opens only on a click on a row (user, 2026-12-02), or when a link asks for one invoice (?open=).
  if (route.query.open) pick({ id: Number(route.query.open) });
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
.dlink { color: inherit; text-decoration: underline dotted; cursor: pointer; }
.flab { font-size: 12px; font-weight: 600; opacity: .75; margin-left: 4px; }
.st-row { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; padding: 2px 2px 8px; }
.st-row .grow { flex: 1; }
.fbtn { border: 1px solid color-mix(in srgb, var(--c) 45%, transparent); background: color-mix(in srgb, var(--c) 10%, #fff); color: var(--c);
  border-radius: 14px; padding: 2px 12px; font-size: 12.5px; font-weight: 600; cursor: pointer; white-space: nowrap; }
.fbtn.on { background: var(--c); color: #fff; border-color: var(--c); }
.i { opacity: 0.6; cursor: help; }
.mut { opacity: 0.65; font-size: 11.5px; }
.nw { white-space: nowrap; }
/* One line per invoice (compact rows): supplier in bold, then the concept, cut with "…" (the whole text in the tooltip). */
.buses { display: inline-block; max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; vertical-align: bottom; font-size: 11.5px; }
.one { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.paidc { display: inline-flex; flex-direction: column; align-items: flex-end; line-height: 1.15; }
.paidc small { font-size: 10.5px; opacity: 0.65; }
.ok { color: #12873a; }
.many-tot { margin: 8px 0; font-weight: 600; }
/* every row one line (user's rule): supplier + concept cut with "…", the whole text on hover */
.pt td.one-cell { width: 100%; max-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.click { cursor: pointer; }
.card.click:hover { filter: brightness(0.96); }
.sysnote { margin-top: 14px; padding-top: 6px; border-top: 1px dashed rgba(128, 128, 128, 0.35); font-size: 11px; opacity: 0.6; }
.pc { white-space: nowrap; font-size: 12px; font-weight: 600; color: inherit; cursor: pointer; }
.pc:hover { color: var(--ant-color-primary, #1677ff); text-decoration: underline; }
.col-list :deep(.ant-table-tbody > tr > td) { white-space: nowrap; }
.n { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
.bad { color: #c62828; font-weight: 600; }
.dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; }
.s-paid { background: #12873a; } .s-late { background: #c62828; } .s-part { background: #d97706; } .s-open { background: #2563eb; }
.detail h3 { margin: 0; font-size: 15px; }
/* section headers on a tinted band (user, 2026-12-02) */
.detail h4 { margin: 12px 0 6px; font-size: 13px; font-weight: 700; padding: 4px 8px; border-radius: 6px; background: rgba(92, 46, 145, 0.1); color: #5c2e91; }
.detail h4.att-h { background: rgba(15, 118, 110, 0.1); color: #0f766e; }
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
.sch td, .sch th { white-space: nowrap; }
.sch td.cc { max-width: 280px; overflow: hidden; text-overflow: ellipsis; }
.sch .ck { width: 28px; }
.sch-bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin: 0 0 6px; font-size: 12.5px; }
.sch-bar .grow { flex: 1; }
.sch-rate { margin-left: auto; font-size: 12.5px; color: #1d4ed8; }
.pay.sch-only { display: contents; }
.cal { border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 8px; padding: 6px 8px; margin-bottom: 8px; max-width: 760px; }
.sch-mode { margin-bottom: 8px; }
/* Weekly sheets (2026-12-07): header and the tabs in one colour -- soles blue, dollars green (Power BI palette). */
.pt.xl thead th { color: #fff; }
.pt.xl.xl-PEN thead th { background: #118DFF; }
.pt.xl.xl-USD thead th { background: #1AAB40; }
.xl-tabs :deep(.ant-tabs-tab) { border-radius: 6px 6px 0 0; padding: 4px 12px; margin: 0 4px 0 0 !important; background: rgba(128, 128, 128, 0.12); }
.xl-tabs :deep(.ant-tabs-tab:nth-child(1)) { --xc: #118DFF; }
.xl-tabs :deep(.ant-tabs-tab:nth-child(2)) { --xc: #1AAB40; }
.xl-tabs :deep(.ant-tabs-tab-active) { background: var(--xc); }
.xl-tabs :deep(.ant-tabs-tab-active .ant-tabs-tab-btn) { color: #fff !important; font-weight: 700; }
.xl-tabs :deep(.ant-tabs-ink-bar) { display: none; }
.xl-tabs :deep(.ant-tabs-nav) { margin-bottom: 0; }
.pt.xl tfoot td { border-top: 2px solid rgba(128, 128, 128, 0.4); }
.cal-nav { display: flex; align-items: center; gap: 6px; margin-bottom: 4px; font-size: 13px; }
.cal-nav .mut { margin-left: 12px; }
.cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; }
.cal-dow { text-align: center; font-size: 11px; font-weight: 700; color: #6b7280; }
.cal-d { min-height: 34px; border-radius: 6px; padding: 2px 5px; font-size: 11px; background: rgba(128, 128, 128, 0.04); display: flex; flex-direction: column; }
.cal-d.out { opacity: .4; }
.cal-d.today .cal-n { color: #1677ff; font-weight: 700; }
.cal-d.wed { background: rgba(92, 46, 145, 0.08); cursor: pointer; }
.cal-d.has { background: rgba(194, 65, 12, 0.12); cursor: pointer; }
.cal-d.has small { color: #c2410c; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cal-d.late small { color: #c62828; }
.cal-d.on { outline: 2px solid #5c2e91; background: rgba(92, 46, 145, 0.18); }
.cal-n { font-weight: 600; }
@media (max-width: 768px) { .cards { grid-template-columns: 1fr 1fr; } }
</style>
