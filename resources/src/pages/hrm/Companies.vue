<template>
  <div class="page">
    <PageHeader :title="$t('Company')" :breadcrumb="[$t('HRM'), $t('Company')]">
      <template #actions>
        <a-button v-if="isSystem" type="primary" @click="openCreate">
          <template #icon><PlusOutlined /></template>
          {{ $t('Add') }}
        </a-button>
      </template>
    </PageHeader>

    <a-alert
      v-if="isSuperAdmin && !isSystem" type="info" show-icon style="margin-bottom: 12px"
      :message="$i18n.locale.startsWith('es')
        ? `Trabajando como ${companyStore.activeCompanyName || 'esta empresa'}: solo ves y editas esta empresa. Para ver todas, crear o borrar empresas, elige AdminSystem en el selector de arriba.`
        : `Working as ${companyStore.activeCompanyName || 'this company'}: you see and edit only this company. To see them all, or to add or delete companies, pick AdminSystem in the switcher above.`"
    />
    <DataTable :crud="crud" :columns="columns" :selectable="isSystem">
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'logo'">
          <!-- The company's logo (Settings -> logo). -->
          <img v-if="record.logo_url" :src="record.logo_url" :alt="record.name" class="co-logo" loading="lazy" />
          <span v-else class="muted">—</span>
        </template>
        <template v-else-if="column.key === 'business_type'">{{ typeLabel(record.business_type) }}</template>
        <template v-else-if="column.key === 'name'">
          {{ record.name }}
          <a-tooltip v-if="record.is_live" :title="liveText.hint">
            <a-tag color="green" style="margin-left: 6px">{{ liveText.tag }}</a-tag>
          </a-tooltip>
        </template>
        <template v-else-if="column.key === 'live'">
          <a-tooltip :title="liveText.hint">
            <a-switch v-if="isSystem" size="small" :checked="!!record.is_live" :loading="liveBusy === record.id" @change="v => toggleLive(record, v)" />
            <a-tag v-else-if="record.is_live" color="green">{{ liveText.tag }}</a-tag>
            <span v-else class="muted">—</span>
          </a-tooltip>
        </template>
        <!-- "Menú propio" (2026-11-23): AdminSystem's menu saves leave this company alone. -->
        <template v-else-if="column.key === 'menu_own'">
          <a-tooltip :title="menuOwnText.hint">
            <a-switch v-if="isSystem" size="small" :checked="!!record.menu_own" :loading="menuOwnBusy === record.id" @change="v => toggleMenuOwn(record, v)" />
            <a-tag v-else-if="record.menu_own" color="purple">{{ menuOwnText.tag }}</a-tag>
            <span v-else class="muted">—</span>
          </a-tooltip>
        </template>
        <template v-else-if="column.key === 'setup'">
          <!-- Required company information still missing (CompanyProfile::REQUIRED). -->
          <a-tooltip v-if="(record.profile_missing || []).length" :title="$t('tx_Missing_b88a5') + record.profile_missing.join(', ')">
            <a-tag color="orange" style="cursor: pointer" @click="openEdit(record)">{{ record.profile_missing.length }} missing</a-tag>
          </a-tooltip>
          <a-tag v-else color="green">{{ $t('tx_Complete_ae94f') }}</a-tag>
        </template>
        <template v-else-if="column.key === 'website_mode'">
          <a-tag :color="record.website_mode === 'import' ? 'purple' : 'blue'">
            {{ record.website_mode === 'import' ? $t('tx_Imported_website_a79c1') : $t('tx_Default_store_43d18') }}
          </a-tag>
        </template>
        <template v-else-if="column.key === 'demo_count'">
          <template v-if="record.demo_count">
            <a-tag color="purple">{{ record.demo_count }} {{ $t('tx_demo_rows_bb67f') }}</a-tag>
            <a-button v-if="isSuperAdmin" size="small" type="link" danger :loading="clearing === record.id" @click="clearDemo(record)">
              {{ $t('Clear') === 'Clear' ? 'Clear' : $t('Clear') }}
            </a-button>
          </template>
          <span v-else class="muted">—</span>
        </template>
        <template v-else-if="column.key === 'actions'">
          <!-- One fixed slot per action (2026-12-09): an action a row does not have leaves its slot empty, so the icons
               never move from row to row. Delete only at AdminSystem (multicompany rule): elsewhere it shows disabled. -->
          <div class="act-slots">
            <span class="act-slot">
              <a-tooltip :title="$t('Edit')">
                <a-button type="text" size="small" @click="openEdit(record)">
                  <template #icon><EditOutlined style="color: #52c41a" /></template>
                </a-button>
              </a-tooltip>
            </span>
            <span v-if="isSuperAdmin" class="act-slot">
              <a-tooltip :title="L('Rename', 'Renombrar')">
                <a-button type="text" size="small" @click="openRename(record)">
                  <template #icon><FontColorsOutlined style="color: #1677ff" /></template>
                </a-button>
              </a-tooltip>
            </span>
            <span v-if="isSuperAdmin" class="act-slot">
              <!-- SATÉLITE (2026-12-09): the local server installation, only for companies already prepared as one. -->
              <a-tooltip v-if="record.id !== 999" :title="L('Satellite: install the local server', 'Satélite: instalar el servidor local')">
                <a-button type="text" size="small" @click="openSatellite(record)">
                  <template #icon><CloudServerOutlined :style="{ color: record.satellite_status === 'active' ? '#722ed1' : '#8c8c8c' }" /></template>
                </a-button>
              </a-tooltip>
            </span>
            <span class="act-slot">
              <a-tooltip v-if="isSystem" :title="$t('Del')">
                <a-button type="text" size="small" danger @click="crud.remove(record)">
                  <template #icon><DeleteOutlined /></template>
                </a-button>
              </a-tooltip>
              <a-tooltip v-else :title="L('Delete: only at AdminSystem (top bar)', 'Borrar: solo en AdminSystem (barra de arriba)')">
                <a-button type="text" size="small" disabled><template #icon><DeleteOutlined /></template></a-button>
              </a-tooltip>
            </span>
          </div>
        </template>
      </template>
    </DataTable>

    <SatelliteWizard v-model:open="satOpen" :company-id="satCompany.id" :company-name="satCompany.name" />

    <!-- Rename (2026-11-02, SuperAdmin): the name everywhere it shows, in one step. -->
    <a-modal
      v-model:open="renameOpen" :title="L('Rename company', 'Renombrar compañía') + (renameRow ? ` · ${renameRow.name}` : '')"
      :ok-text="L('Rename', 'Renombrar')" :ok-button-props="{ disabled: !canRename }" :confirm-loading="renaming" :width="620" @ok="submitRename"
    >
      <a-form layout="vertical">
        <a-form-item :label="L('New name', 'Nombre nuevo')" required>
          <a-input v-model:value="renameForm.name" :maxlength="190" @update:value="schedulePreview" />
        </a-form-item>
      </a-form>
      <a-spin :spinning="previewLoading">
        <template v-if="preview">
          <p class="rn-always">
            {{ L('Always changes: the company name in Murano and on invoices, documents and emails.', 'Siempre cambia: el nombre de la compañía en Murano y en facturas, documentos y correos.') }}
          </p>
          <div class="rn-opt">
            <a-checkbox v-model:checked="renameForm.website">{{ L('Website and online store name', 'Nombre del sitio web y de la tienda en línea') }}</a-checkbox>
            <div class="rn-from">{{ preview.website.from || '—' }} → <b>{{ renameForm.name }}</b></div>
          </div>
          <div class="rn-opt">
            <a-checkbox v-model:checked="renameForm.helpdesk">{{ L('Helpdesk sender name', 'Nombre del remitente del helpdesk') }}</a-checkbox>
            <div class="rn-from">{{ preview.helpdesk.from || '—' }} → <b>{{ renameForm.name }}</b></div>
          </div>
          <div class="rn-opt">
            <a-checkbox v-model:checked="renameForm.path">{{ L('Website address', 'Dirección del sitio web') }}</a-checkbox>
            <div class="rn-from">/{{ preview.path.from || '—' }} →
              <a-input v-model:value="renameForm.pathValue" size="small" style="width: 240px" :disabled="!renameForm.path" addon-before="/" />
            </div>
            <div v-if="renameForm.path" class="rn-warn">{{ L('Links to the old address stop working (shared links, QR codes, Google).', 'Los enlaces a la dirección vieja dejan de funcionar (enlaces compartidos, códigos QR, Google).') }}</div>
          </div>
          <div class="rn-opt">
            <a-checkbox v-model:checked="renameForm.logins" :disabled="!preview.logins.list.length || preview.logins.taken.length > 0">
              {{ L('Standard logins (admin / helpdesk / info)', 'Logins estándar (admin / helpdesk / info)') }}
            </a-checkbox>
            <div v-for="l in preview.logins.list" :key="l.id" class="rn-from">{{ l.from }} → <b>{{ l.to }}</b></div>
            <div v-if="!preview.logins.list.length" class="rn-from">{{ L('This company has no standard logins.', 'Esta compañía no tiene logins estándar.') }}</div>
            <div v-if="preview.logins.taken.length" class="rn-warn">{{ L('Already used by other logins:', 'Ya los usan otros logins:') }} {{ preview.logins.taken.join(', ') }}</div>
            <div v-else-if="renameForm.logins" class="rn-warn">{{ L('Whoever uses them signs in with the new email from now on (same password).', 'Quien los usa entra desde ahora con el correo nuevo (la misma contraseña).') }}</div>
          </div>
        </template>
      </a-spin>
    </a-modal>

    <!-- Edit: the company profile in steps (tabs), each with its legend. -->
    <a-modal
      v-model:open="editOpen"
      :title="$t('Edit') + (form.name ? ' — ' + form.name : '')"
      :width="780"
    >
      <div v-if="loadingEdit" style="display: flex; justify-content: center; padding: 48px 0"><a-spin /></div>
      <a-form v-else ref="editFormRef" :model="form" :rules="companyRules" layout="vertical" style="margin-top: 4px">
        <a-alert
          v-if="editMissing.length" type="warning" show-icon style="margin-bottom: 8px"
          :message="$t('tx_This_company_is_missing_required_information_299a3') + editMissing.join(', ') + '.'"
        />
        <a-tabs v-model:activeKey="editTab" class="step-tabs">
          <a-tab-pane v-for="(st, i) in editSteps" :key="st.key" force-render>
            <template #tab>
              <span class="step-tab" :class="{ 'step-tab--err': editErrTabs.includes(st.key) }">
                <span class="step-n">{{ $t('tx_Step_48c7c') }} {{ i + 1 }}</span>
                <span class="step-name">{{ st.title }}</span>
              </span>
            </template>
            <div class="step-legend">{{ st.legend }}</div>
            <CompanyProfileFields v-if="st.profile" :form="form" :options="options" :section="st.key">
              <!-- Same as Create (2026-12-11): the Manager (company email) and the IT Admin; empty = unchanged. -->
              <template #after-phone>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="L('Manager password', 'Clave del Manager')" name="manager_password"
                    :extra="L('Login: the company email. Empty = unchanged.', 'Login: el email de la compañía. Vacío = no cambia.')">
                    <a-input-password v-model:value="form.manager_password" autocomplete="new-password" />
                  </a-form-item>
                </a-col>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="L('IT Admin login', 'Login del IT Admin')">
                    <a-input :value="form.it_admin_email || '—'" disabled />
                  </a-form-item>
                </a-col>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="L('IT Admin password', 'Clave del IT Admin')" name="admin_password"
                    :extra="L('Empty = unchanged. Min. 8 characters.', 'Vacío = no cambia. Mín. 8 caracteres.')">
                    <a-input-password v-model:value="form.admin_password" autocomplete="new-password" />
                  </a-form-item>
                </a-col>
              </template>
            </CompanyProfileFields>
            <!-- Helpdesk agent: same fields as Create (its login = the helpdesk email) -->
            <a-row v-if="st.key === 'helpdesk'" :gutter="16">
              <a-col :xs="24" :md="12">
                <a-form-item :label="$t('Firstname')" name="helpdesk_firstname"><a-input v-model:value="form.helpdesk_firstname" :placeholder="$t('Helpdesk')" /></a-form-item>
              </a-col>
              <a-col :xs="24" :md="12">
                <a-form-item :label="$t('lastname')" name="helpdesk_lastname"><a-input v-model:value="form.helpdesk_lastname" /></a-form-item>
              </a-col>
              <a-col :xs="24" :md="12">
                <a-form-item :label="$t('password')" name="helpdesk_password"
                  :extra="L('Its login is the helpdesk email above. Empty = unchanged. Min. 8 characters.', 'Su login es el email de helpdesk de arriba. Vacío = no cambia. Mín. 8 caracteres.')">
                  <a-input-password v-model:value="form.helpdesk_password" autocomplete="new-password" />
                </a-form-item>
              </a-col>
            </a-row>
            <a-form-item v-if="st.key === 'company'" :label="$t('Logo')" name="logo_data" :extra="$t('tx_Optional_choose_a_new_image_to_replace_the_logo_crop_resize__cfed1')">
              <LogoCropper v-model="form.logo_data" :current="form.logo_url" />
            </a-form-item>
            <template v-if="st.key === 'website'">
              <a-form-item
                :label="$t('tx_Website_domain_s_efc74')"
                :extra="$t('tx_The_company_s_own_website_address_e_g_kcoltech_com_www_optio_b911d')"
              >
                <a-input v-model:value="form.domains" placeholder="example.com" />
              </a-form-item>
              <a-form-item v-if="isSystem" :label="liveText.label" :extra="liveText.hint">
                <a-switch v-model:checked="form.is_live" @change="v => { if (v) form.menu_own = true; }" />
              </a-form-item>
              <a-form-item v-if="isSystem" :label="menuOwnText.label" :extra="menuOwnText.hint">
                <a-switch v-model:checked="form.menu_own" />
              </a-form-item>
              <WebsiteChoice v-model:mode="form.website_mode" v-model:url="form.website_url" :current="form.current_website_mode" />
            </template>
            <!-- Modules (same step as Create, 2026-12-11) -->
            <template v-if="st.key === 'modules'">
              <a-alert type="info" show-icon style="margin-bottom: 12px" :description="$t('tx_Always_on_not_switchable_sales_POS_purchases_products_custom_cdbad')"
                :message="L('Tick the modules this company uses.', 'Marca los módulos que usa esta compañía.')" />
              <div class="mod-tools">
                <a-space>
                  <a-button size="small" :disabled="!form.business_type" @click="form.modules = [...typeModules(form.business_type)]">{{ $t('tx_Modules_of_the_business_type_b9b4e') }}</a-button>
                  <a-button size="small" @click="form.modules = []">{{ $t('clear') }}</a-button>
                </a-space>
                <span class="muted">{{ form.modules.length }} / {{ moduleChoices.length }}</span>
              </div>
              <a-checkbox-group v-model:value="form.modules" class="mod-grid">
                <a-checkbox v-for="m in moduleChoices" :key="m.key" :value="m.key">
                  <a-tooltip :title="m.description"><span>{{ m.label }}</span></a-tooltip>
                  <a-tag v-if="typeModules(form.business_type).includes(m.key)" color="purple" class="mod-tag">type</a-tag>
                </a-checkbox>
              </a-checkbox-group>
            </template>
            <!-- Admin logins, read-only in step 1 (user, 2026-12-11: the admin step lives in step 1; logins are managed in Users) -->
          </a-tab-pane>
        </a-tabs>
      </a-form>
      <template #footer>
        <StepFooter
          :steps="editSteps" v-model:active="editTab" :busy="submitting" :disabled="loadingEdit"
          :submit-text="$t('Submit')" @cancel="editOpen = false" @submit="submitEdit"
        />
      </template>
    </a-modal>

    <!-- Create (SuperAdmin), in steps: the backend sets up the whole company
         (roles, settings, warehouse, walk-in customer, HR basics) plus its admin
         user + employee, and optionally demo data. -->
    <a-modal
      v-model:open="createOpen"
      :title="$t('Add') + ' ' + $t('Company')"
      :width="780"
    >
      <a-form ref="createFormRef" :model="cform" :rules="createRules" layout="vertical" style="margin-top: 4px">
        <a-tabs v-model:activeKey="createTab" class="step-tabs">
          <a-tab-pane v-for="(st, i) in createSteps" :key="st.key" force-render>
            <template #tab>
              <span class="step-tab" :class="{ 'step-tab--err': createErrTabs.includes(st.key) }">
                <span class="step-n">{{ $t('tx_Step_48c7c') }} {{ i + 1 }}</span>
                <span class="step-name">{{ st.title }}</span>
              </span>
            </template>
            <div class="step-legend">{{ st.legend }}</div>

            <CompanyProfileFields v-if="st.profile" :form="cform" :options="options" :section="st.key">
              <!-- Step 1 = its access logins (user, 2026-12-11), filled with the standard values to confirm or change:
                   the IT Admin ({slug}-admin@kcoltech.com) and the Manager (the company email). -->
              <template #after-phone>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="L('Manager password', 'Clave del Manager')" name="manager_password"
                    :extra="L('The company email is the Manager\'s login (every module).', 'El email de la compañía es el login del Manager (todos los módulos).')">
                    <a-input-password v-model:value="cform.manager_password" autocomplete="new-password" />
                  </a-form-item>
                </a-col>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="L('IT Admin login', 'Login del IT Admin')" name="admin_email"
                    :extra="L('The company\'s SuperAdmin: users, roles, settings.', 'El SuperAdmin de la compañía: usuarios, roles, configuración.')">
                    <a-input v-model:value="cform.admin_email" autocomplete="off" />
                  </a-form-item>
                </a-col>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="L('IT Admin password', 'Clave del IT Admin')" name="admin_password" :extra="L('Min. 8 characters.', 'Mín. 8 caracteres.')">
                    <a-input-password v-model:value="cform.admin_password" autocomplete="new-password" />
                  </a-form-item>
                </a-col>
              </template>
            </CompanyProfileFields>
            <a-form-item v-if="st.key === 'company'" :label="$t('Logo')" name="logo_data" :extra="$t('tx_Required_on_invoices_the_menu_the_customer_portal_and_the_we_ed5e7')">
              <LogoCropper v-model="cform.logo_data" />
            </a-form-item>

            <!-- Helpdesk step: + the optional helpdesk agent login -->
            <template v-if="st.key === 'helpdesk'">
              <div class="section-title">
                <a-checkbox v-model:checked="cform.with_helpdesk">{{ $t('tx_Helpdesk_user_5220b') }}</a-checkbox>
                <span class="muted">{{ $t('tx_role_Helpdesk_answers_the_company_s_tickets_also_created_as__4a225') }}</span>
              </div>
              <a-row v-if="cform.with_helpdesk" :gutter="16">
                <a-col :xs="24" :md="12">
                  <a-form-item :label="$t('Firstname')" name="helpdesk_firstname"><a-input v-model:value="cform.helpdesk_firstname" :placeholder="$t('Helpdesk')" /></a-form-item>
                </a-col>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="$t('lastname')" name="helpdesk_lastname"><a-input v-model:value="cform.helpdesk_lastname" /></a-form-item>
                </a-col>
                <a-col :xs="24" :md="12">
                  <a-form-item :label="$t('password')" name="helpdesk_password"
                    :extra="L('Its login is the helpdesk email above. Empty = the standard password of new companies. Min. 8 characters.', 'Su login es el email de helpdesk de arriba. Vacío = la clave estándar de las compañías nuevas. Mín. 8 caracteres.')">
                    <a-input-password v-model:value="cform.helpdesk_password" autocomplete="new-password" />
                  </a-form-item>
                </a-col>
              </a-row>
            </template>

            <!-- Modules step: pre-ticked from the business type (BusinessTypes::modules), the rest by hand. -->
            <template v-else-if="st.key === 'modules'">
              <a-alert
                type="info" show-icon style="margin-bottom: 12px"
                :message="cform.business_type ? `Ticked: what a ${typeLabel(cform.business_type)} company uses. Add or remove any module.` : $t('tx_Choose_the_business_type_step_Company_to_tick_its_modules_4c2b2')"
                :description="$t('tx_Always_on_not_switchable_sales_POS_purchases_products_custom_cdbad')"
              />
              <div class="mod-tools">
                <a-space>
                  <a-button size="small" :disabled="!cform.business_type" @click="tickTypeModules">{{ $t('tx_Modules_of_the_business_type_b9b4e') }}</a-button>
                  <a-button size="small" @click="cform.modules = []">{{ $t('clear') }}</a-button>
                </a-space>
                <span class="muted">{{ cform.modules.length }} of {{ moduleChoices.length }} selected</span>
              </div>
              <a-checkbox-group v-model:value="cform.modules" class="mod-grid">
                <a-checkbox v-for="m in moduleChoices" :key="m.key" :value="m.key">
                  <a-tooltip :title="m.description"><span>{{ m.label }}</span></a-tooltip>
                  <a-tag v-if="typeModuleSet.has(m.key)" color="purple" class="mod-tag">type</a-tag>
                </a-checkbox>
              </a-checkbox-group>
            </template>


            <template v-else-if="st.key === 'website'">
              <a-form-item
                :label="$t('tx_Website_domain_s_efc74')"
                :extra="$t('tx_Optional_the_company_s_own_website_address_e_g_newcompany_co_b3646')"
              >
                <a-input v-model:value="cform.domains" placeholder="example.com" />
              </a-form-item>
              <WebsiteChoice v-model:mode="cform.website_mode" v-model:url="cform.website_url" />

              <div class="section-title" style="margin-top: 12px">{{ $t('tx_Demo_data_bc42f') }}</div>
              <a-checkbox v-model:checked="cform.demo_data">{{ $t('tx_Fill_this_company_with_demo_example_data_f861b') }}</a-checkbox>
              <a-alert
                v-if="cform.demo_data" type="warning" show-icon style="margin-top: 8px"
                :message="$t('tx_Example_records_not_real_data_4bf4f')"
                :description="$t('tx_Adds_sample_products_customers_suppliers_sales_purchases_and_d0245')"
              />
            </template>
          </a-tab-pane>
        </a-tabs>
      </a-form>
      <template #footer>
        <StepFooter
          :steps="createSteps" v-model:active="createTab" :busy="submitting"
          :submit-text="$t('Submit')" @cancel="createOpen = false" @submit="submitCreate"
        />
      </template>
    </a-modal>

    <!-- Result of a create -->
    <a-modal v-model:open="resultOpen" :title="$t('tx_Company_created_48423')" :footer="null" :width="560">
      <template v-if="result">
        <a-result status="success" :title="result.name" style="padding: 8px 0">
          <template #subTitle>
            {{ $t('tx_Admin_login_73a2c') }} <strong>{{ result.admin_email }}</strong> {{ $t('tx_username_40432') }} {{ result.admin_username }})
            <div v-if="result.helpdesk_email">
              {{ $t('tx_Helpdesk_login_d34c4') }} <strong>{{ result.helpdesk_email }}</strong> {{ $t('tx_username_40432') }} {{ result.helpdesk_username }})
            </div>
          </template>
        </a-result>
        <a-alert
          v-if="result.website" style="margin-bottom: 12px" show-icon
          :type="result.website.status === 'import_failed' ? 'warning' : 'info'"
          :message="websiteText(result.website)"
        />
        <div v-if="result.demo" class="demo-summary">
          <div class="section-title">{{ $t('tx_Demo_data_bc42f') }}</div>
          <div v-for="r in result.demo" :key="r.key">
            <strong>{{ r.key }}:</strong>
            <span v-if="r.status === 'created'"> {{ r.summary || 'nothing' }}</span>
            <span v-else-if="r.status === 'skipped'" class="muted"> {{ $t('tx_skipped_65cf5') }} {{ r.reason }}</span>
            <span v-else class="err"> {{ $t('tx_failed_17f00') }} {{ r.reason }}</span>
          </div>
        </div>
      </template>
    </a-modal>
  </div>
</template>

<script setup>
import { t as tEs } from '../../i18n/index.js';
import { ref, computed, watch, onMounted, createVNode } from 'vue';
import { message, Modal } from 'ant-design-vue';
import { useI18n } from 'vue-i18n';
import { PlusOutlined, EditOutlined, DeleteOutlined, ExclamationCircleOutlined, FontColorsOutlined, CloudServerOutlined } from '@ant-design/icons-vue';
import SatelliteWizard from '../../components/SatelliteWizard.vue';
import PermLink from '../../components/PermLink.vue';
import PageHeader from '../../components/PageHeader.vue';
import DataTable from '../../components/DataTable.vue';
import WebsiteChoice from '../../components/WebsiteChoice.vue';
import CompanyProfileFields, { emptyProfile, profileRules, profilePayload, PROFILE_SECTIONS } from '../../components/CompanyProfileFields.vue';
import StepFooter from '../../components/StepFooter.vue';
import LogoCropper from '../../components/LogoCropper.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useAuthStore } from '../../stores/auth';
import { useCompanyStore } from '../../stores/company';
import { sortByLabel } from '../../lib/filterOptions';
import { TOGGLEABLE_MODULES } from '../../config/modules';
import http from '../../lib/http';

const { t, locale } = useI18n();
const auth = useAuthStore();
const isSuperAdmin = computed(() => auth.user?.type === 'SuperAdmin');
// superadmin/AdminSystem (2026-10-21): every company, Add and Delete; with a
// company picked in the switcher the SuperAdmin sees and edits only that one.
const companyStore = useCompanyStore();
const isSystem = computed(() => isSuperAdmin.value && [999, null, undefined, 0].includes(companyStore.actingCompanyId === null ? null : Number(companyStore.actingCompanyId)));
const crud = useCrudTable('company', { rowsKey: 'companies' });

// Dropdown data for the profile (business types, currencies, languages) -- shipped with the list.
const options = computed(() => crud.payload.value?.options || {});

const columns = computed(() => [
  { title: tEs('Logo', 'Logo'), key: 'logo', width: 90, align: 'center', exportValue: r => r.logo_url || '' },
  { title: t('Name'), dataIndex: 'name', key: 'name', sorter: true },
  // Production mode at a glance, switched from here by superadmin/AdminSystem (2026-11-22).
  { title: liveText.value.tag, key: 'live', width: 130, align: 'center', exportValue: r => (r.is_live ? 'Sí' : 'No') },
  { title: menuOwnText.value.tag, key: 'menu_own', width: 120, align: 'center', exportValue: r => (r.menu_own ? 'Sí' : 'No') },
  { title: locale.value.startsWith('es') ? 'Tipo de compañía' : 'Business type', dataIndex: 'business_type', key: 'business_type', sorter: true,
    exportValue: r => typeLabel(r.business_type) },
  { title: tEs('Service_Setup', 'Setup'), key: 'setup', width: 120, exportValue: r => ((r.profile_missing || []).length ? 'Missing: ' + r.profile_missing.join(', ') : 'Complete') },
  { title: t('Phone'), dataIndex: 'phone', key: 'phone' },
  { title: t('Country'), dataIndex: 'country', key: 'country' },
  { title: t('Email'), dataIndex: 'email', key: 'email' },
  { title: tEs('tx_Domain_eae63', 'Domain'), dataIndex: 'domains', key: 'domains' },
  { title: tEs('tx_Website_15bbb', 'Website'), dataIndex: 'website_mode', key: 'website_mode', exportValue: r => (r.website_mode === 'import' ? 'Imported website' : 'Default store') },
  { title: tEs('tx_Demo_data_bc42f', 'Demo data'), key: 'demo_count', dataIndex: 'demo_count', width: 190, exportValue: r => String(r.demo_count || 0) },
  { title: t('Action'), key: 'actions', width: 140, align: 'center' },
]);

const submitting = ref(false);
const clearing = ref(null);

/* ---------------- steps (tabs) ---------------- */
// Each step: key, title, legend (what it is for), profile = CompanyProfileFields section.
const STEP = {
  company: { key: 'company', title: tEs('Company', 'Company'), profile: true, legend: 'Who the company is: name, business type, owner and how to reach it. Printed on invoices and quotes.' },
  helpdesk: { key: 'helpdesk', title: tEs('Helpdesk', 'Helpdesk'), profile: true, legend: 'Customer support: the mailbox tickets are answered from' },
  modules: { key: 'modules', title: tEs('Mobile_Modules', 'Modules'), legend: 'What the company uses: its business type ticks the usual modules; tick any other it needs. Can be changed later in System Settings → Business Modules.' },
  defaults: { key: 'defaults', title: tEs('Defaults', 'Defaults'), profile: true, legend: 'How the company works by default: currency, language, invoice numbers and the starting passwords for new logins.' },
  admin: { key: 'admin', title: tEs('tx_Admin_user_2825b', 'Admin user'), legend: 'The company\'s first login: it manages everything else (also created as an employee).' },
  website: { key: 'website', title: tEs('tx_Website_15bbb', 'Website'), legend: 'The company\'s own domain and website: import the existing site or use the default online store.' },
};
// Edit = the same steps, in the same order, as Create (user, 2026-12-11). Modules: SuperAdmin only (as in Settings -> Modules).
// The admin step is read-only (logins live in Users). The local server (satellite) has its own button in the list, not here.
const editSteps = computed(() => [
  STEP.company,
  ...(isSuperAdmin.value ? [STEP.modules] : []),
  { ...STEP.helpdesk, legend: STEP.helpdesk.legend + '.' },
  STEP.defaults,
  ...(isSuperAdmin.value ? [STEP.website] : []),
]);
const adminCols = computed(() => [
  { title: L('Name', 'Nombre'), key: 'name' },
  { title: L('Username', 'Usuario'), dataIndex: 'username' },
  { title: 'Email', dataIndex: 'email' },
  { title: L('Role', 'Rol'), dataIndex: 'role' },
  { title: L('Status', 'Estado'), key: 'statut' },
]);
const createSteps = computed(() => [
  STEP.company,
  STEP.modules,
  { ...STEP.helpdesk, legend: STEP.helpdesk.legend + ', and optionally a helpdesk agent login.' },
  STEP.defaults,
  { ...STEP.website, title: tEs('tx_Website_demo_546fb', 'Website & demo'), legend: STEP.website.legend + ' Optionally fill it with demo data to explore it.' },
]);
// Field -> step, to open the step with the first error and mark the steps that have one.
const FIELD_STEP = {
  ...Object.fromEntries(Object.entries(PROFILE_SECTIONS).flatMap(([k, fields]) => fields.map(f => [f, k]))),
  admin_firstname: 'company', admin_lastname: 'company', admin_email: 'company', admin_password: 'company', admin_role: 'company',
  helpdesk_firstname: 'helpdesk', helpdesk_lastname: 'helpdesk', helpdesk_login_email: 'helpdesk', helpdesk_password: 'helpdesk',
  domains: 'website', website_url: 'website', module_flags: 'modules', logo_data: 'company',
};
const editTab = ref('company');
const createTab = ref('company');
const editErrTabs = ref([]);
const createErrTabs = ref([]);
/** Validate the whole form (every step is rendered); on errors, show the first step with one. */
async function validateSteps(formRef, steps, errTabs, activeTab) {
  try {
    await formRef.value.validate();
    errTabs.value = [];
    return true;
  } catch (e) {
    const tabs = [...new Set((e?.errorFields || []).map(f => FIELD_STEP[[].concat(f.name)[0]]).filter(Boolean))];
    errTabs.value = tabs;
    const first = steps.find(s => tabs.includes(s.key));
    if (first) activeTab.value = first.key;
    return false;
  }
}
// Server errors (422): same treatment, from the field names it reports.
function serverErrTabs(e, steps, errTabs, activeTab) {
  const tabs = [...new Set(Object.keys(e?.data?.errors || {}).map(k => FIELD_STEP[k]).filter(Boolean))];
  if (!tabs.length) return;
  errTabs.value = tabs;
  const first = steps.find(s => tabs.includes(s.key));
  if (first) activeTab.value = first.key;
}

/* ---------------- edit ---------------- */
const editOpen = ref(false);
const editFormRef = ref();
const emptyForm = () => ({
  id: null, ...emptyProfile(), domains: '', logo_data: '', logo_url: '', is_live: false, menu_own: false,
  website_mode: 'default', website_url: '', current_website_mode: 'default',
  modules: [], admins: [],
  admin_password: '', helpdesk_firstname: '', helpdesk_lastname: '', helpdesk_password: '',
  manager_password: '', it_admin_email: '',
});
// "In production" (2026-10-26): production owns its data; the dev -> production push never sends it.
const liveText = computed(() => (locale.value.startsWith('es')
  ? { tag: 'En producción', label: 'Compañía en producción', hint: 'Sus datos viven en producción: lo que se haga en una PC de desarrollo nunca se sube para esta compañía.' }
  : { tag: 'In production', label: tEs('tx_Company_in_production_5d4f3', 'Company in production'), hint: tEs('tx_Its_data_lives_in_production_nothing_done_on_a_development_P_4e2dc', 'Its data lives in production: nothing done on a development PC is ever sent up for this company.') }));
// The production switch in the list (only superadmin/AdminSystem; asks first, it changes how a developer PC treats the company).
const liveBusy = ref(null);
function toggleLive(record, value) {
  const es = locale.value.startsWith('es');
  Modal.confirm({
    title: value ? (es ? `¿Poner "${record.name}" en producción?` : `Put "${record.name}" in production?`) : (es ? `¿Quitar "${record.name}" de producción?` : `Take "${record.name}" out of production?`),
    content: value
      ? (es ? 'Sus datos de producción prevalecen: lo que se cambie en una PC de desarrollo nunca se subirá para esta compañía.' : 'Its production data wins: what changes on a development PC is never sent up for this company.')
      : (es ? 'Los cambios de esta compañía en una PC de desarrollo volverán a subir con Pa Llevar.' : 'This company\'s changes on a development PC will go up again with Pa Llevar.'),
    okText: es ? 'Sí' : 'Yes', cancelText: es ? 'Cancelar' : 'Cancel',
    async onOk() {
      liveBusy.value = record.id;
      try {
        const res = await http.post(`company/${record.id}/live`, { is_live: value ? 1 : 0 });
        record.is_live = value;
        if (res && 'menu_own' in res) record.menu_own = res.menu_own;
      } catch (e) {
        message.error(e?.data?.message || (es ? 'No se pudo cambiar.' : 'Could not change it.'));
      } finally { liveBusy.value = null; }
    },
  });
}
// "Menú propio" (2026-11-23): the menu order superadmin/AdminSystem saves in Manage Menu never replaces this company's.
const menuOwnText = computed(() => (locale.value.startsWith('es')
  ? { tag: 'Menú propio', label: 'Menú propio (excluir del orden del SuperAdmin)', hint: 'El orden del menú que el SuperAdmin guarda como AdminSystem en Administrar menú no reemplaza el de esta compañía. Activado por defecto en las compañías en producción.' }
  : { tag: 'Own menu', label: 'Own menu (left out of the SuperAdmin\'s order)', hint: 'The menu order the SuperAdmin saves as AdminSystem in Manage Menu does not replace this company\'s. On by default for the companies in production.' }));
const menuOwnBusy = ref(null);
async function toggleMenuOwn(record, value) {
  menuOwnBusy.value = record.id;
  try {
    await http.post(`company/${record.id}/menu-own`, { menu_own: value ? 1 : 0 });
    record.menu_own = value;
  } catch (e) {
    message.error(e?.data?.message || (locale.value.startsWith('es') ? 'No se pudo cambiar.' : 'Could not change it.'));
  } finally { menuOwnBusy.value = null; }
}
const form = ref(emptyForm());
const loadingEdit = ref(false);
const editMissing = ref([]);
const companyRules = computed(() => ({
  ...profileRules(),
  admin_password: [{ min: 8, message: 'Min. 8 characters' }],
  manager_password: [{ min: 8, message: 'Min. 8 characters' }],
  helpdesk_password: [{ min: 8, message: 'Min. 8 characters' }],
}));

// Edit loads the whole profile (GET company/{id}): companies + settings + helpdesk.
async function openEdit(record) {
  form.value = { ...emptyForm(), id: record.id, name: record.name || '', is_live: !!record.is_live, menu_own: !!record.menu_own, website_mode: record.website_mode || 'default', current_website_mode: record.website_mode || 'default' };
  editMissing.value = [];
  editErrTabs.value = [];
  editTab.value = 'company';
  editOpen.value = true;
  loadingEdit.value = true;
  try {
    const res = await http.get(`company/${record.id}`);
    const p = res.profile || {};
    form.value = {
      ...form.value, ...p,
      business_type: p.business_type || undefined,
      currency_id: p.currency_id || options.value.currencies?.[0]?.id,
      default_language: p.default_language || 'en',
      domains: p.domains || '',
      logo_url: p.logo_url || '', logo_data: '',
      default_password_employee_new: '', default_password_customer_new: '', default_password_others_new: '',
      // Ticked = on, same rule as ModuleFlags (default-off modules need true; the rest are on unless false).
      modules: TOGGLEABLE_MODULES.filter(m => {
        const f = (res.module_flags || {})[m.key];
        return m.defaultOff ? f === true : f !== false;
      }).map(m => m.key),
      admins: res.admins || [],
      admin_password: '', helpdesk_password: '', manager_password: '', it_admin_email: res.it_admin_email || '',
      helpdesk_firstname: res.helpdesk_user?.firstname || '', helpdesk_lastname: res.helpdesk_user?.lastname || '',
    };
    editMissing.value = res.missing || [];
    // Open on the first step that lacks something.
    const missingLabels = { 'Company name': 'name', 'Business type': 'business_type', 'Owner name': 'owner_name', 'Company email': 'email', Phone: 'phone', Address: 'address', 'Helpdesk email': 'helpdesk_email' };
    const firstMissing = editMissing.value.map(l => FIELD_STEP[missingLabels[l]]).find(Boolean);
    if (firstMissing) editTab.value = firstMissing;
    editErrTabs.value = [...new Set(editMissing.value.map(l => FIELD_STEP[missingLabels[l]]).filter(Boolean))];
  } catch (e) {
    message.error(errorText(e));
    editOpen.value = false;
  } finally {
    loadingEdit.value = false;
  }
}

async function submitEdit() {
  if (!(await validateSteps(editFormRef, editSteps.value, editErrTabs, editTab))) return;
  submitting.value = true;
  try {
    const { id, website_mode, website_url, current_website_mode, domains, logo_data, logo_url, is_live, menu_own, modules, admins, it_admin_email, ...profile } = form.value;
    await http.put(`company/${id}`, {
      ...profilePayload(profile),
      ...(isSuperAdmin.value ? { domains, module_flags: Object.fromEntries(TOGGLEABLE_MODULES.map(m => [m.key, modules.includes(m.key)])) } : {}), ...(isSystem.value ? { is_live, menu_own } : {}), ...(logo_data ? { logo_data } : {}),
    });
    // Website: re-import when a URL is given, or switch mode when changed.
    if (isSuperAdmin.value && ((website_mode === 'import' && website_url) || website_mode !== current_website_mode)) {
      if (website_mode === 'import' && !website_url) {
        message.warning(tEs('tx_Enter_the_website_address_to_import_1d074', 'Enter the website address to import.'));
        return;
      }
      const res = await http.post(`company/${id}/website`, { mode: website_mode, url: website_url || null });
      const w = res.website || {};
      (w.status === 'import_failed' ? message.warning : message.info)(websiteText(w), 8);
    }
    message.success(t('Successfully_Updated'));
    editOpen.value = false;
    crud.fetchRows();
  } catch (e) {
    serverErrTabs(e, editSteps.value, editErrTabs, editTab);
    message.error(errorText(e));
  } finally {
    submitting.value = false;
  }
}

/* ---------------- create ---------------- */
const createOpen = ref(false);
const createFormRef = ref();
const emptyCreate = () => ({
  ...emptyProfile(),
  // Language: the one the SuperAdmin is working in (2026-10-20: Bicentenario was
  // created in English because it started as AdminSystem's), else AdminSystem's.
  // Currency starts as the AdminSystem company's (template 999).
  default_language: (options.value.languages || []).some(l => l.locale === locale.value)
    ? locale.value
    : (options.value.template_defaults?.default_language || 'en'),
  currency_id: options.value.template_defaults?.currency_id || options.value.currencies?.[0]?.id,
  admin_firstname: '', admin_lastname: '', admin_email: '', admin_password: '', admin_role: 'IT Admin',
  manager_password: '',
  with_helpdesk: true, helpdesk_firstname: 'Helpdesk', helpdesk_lastname: '', helpdesk_login_email: '', helpdesk_password: '',
  // The standard passwords, shown to confirm or change (user, 2026-12-11: "no lo muestres en blanco").
  default_password_employee_new: 'Empleado2020', default_password_customer_new: 'Cliente2024', default_password_others_new: 'C0ntr0l123',
  domains: '', website_mode: 'default', website_url: '',
  demo_data: false,
  modules: [],
  logo_data: '',
});

// Modules step: every switchable module (alphabetical), pre-ticked from the business type.
const moduleChoices = sortByLabel(TOGGLEABLE_MODULES.map(m => ({ ...m })));
const typeLabel = v => ((options.value.business_types || []).find(t => t.value === v) || {}).label || v;
const typeModules = v => ((options.value.business_types || []).find(t => t.value === v) || {}).modules || [];
const typeModuleSet = computed(() => new Set(typeModules(cform.value.business_type)));
function tickTypeModules() {
  cform.value.modules = [...typeModules(cform.value.business_type)];
}

function websiteText(w) {
  if (!w) return '';
  if (w.status === 'imported') return `Website imported: ${w.pages} page(s), ${w.assets} file(s) — shown as the Home page in its original design.`;
  if (w.status === 'import_failed') return `The website could not be imported (${w.error}). The company uses the default online store instead${w.pages_created ? ` — ${w.pages_created} standard pages created` : ''}.`;
  return `Default online store${w.pages_created ? ` — ${w.pages_created} standard pages created (About Us, Contact Us, Shipping & Returns, Privacy Policy, FAQ)` : ''}.`;
}
const cform = ref(emptyCreate());
// Choosing (or changing) the business type ticks its modules again. (After
// cform exists: declared earlier, its getter failed and it never fired --
// AquaExpress was created with every module off, 2026-10-19.)
watch(() => cform.value.business_type, v => { if (v) tickTypeModules(); });
// The standard logins, filled from the name and email (user, 2026-12-11): {slug}-admin@kcoltech.com, C0ntr0l123$ + the
// first 4 letters of the domain, helpdesk@{domain}. A value the user changed is left alone (it no longer equals the last
// one filled in).
const GENERIC = ['kcoltech.com', 'gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'icloud.com', 'live.com'];
const lastAuto = {};
function autoFill() {
  const f = cform.value;
  const slug = String(f.name || '').toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, '');
  const dom = String(f.email || '').toLowerCase().split('@')[1] || '';
  const domain = dom && !GENERIC.includes(dom) ? dom : '';
  const four = (domain || slug).replace(/[^a-z]/g, '').slice(0, 4);
  const pwd = four ? `C0ntr0l123$${four}` : '';
  const auto = {
    admin_email: slug ? `${slug}-admin@kcoltech.com` : '',
    admin_password: pwd, manager_password: pwd, helpdesk_password: pwd,
    helpdesk_email: domain ? `helpdesk@${domain}` : '',
  };
  for (const [k, v] of Object.entries(auto)) {
    if (!f[k] || f[k] === lastAuto[k]) f[k] = v;
    lastAuto[k] = v;
  }
}
watch(() => [cform.value.name, cform.value.email], autoFill);
// Every company has one admin role now (App\Support\CompanyRoles, 2026-11-01).
const roleOptions = [{ value: 'IT Admin', label: 'IT Admin' }];
const createRules = computed(() => ({
  ...profileRules(),
  logo_data: [{ required: true, message: 'Upload the company logo' }],
  // Step 1 (2026-12-11): the IT Admin ({slug}-admin@kcoltech.com) and the Manager (the company email).
  admin_email: [{ required: true, message: t('Field_is_required') }, { type: 'email', message: t('InvalidData') }],
  admin_password: [{ required: true, message: t('Field_is_required') }, { min: 8, message: 'Min. 8 characters' }],
  manager_password: [{ required: true, message: t('Field_is_required') }, { min: 8, message: 'Min. 8 characters' }],
  ...(cform.value.with_helpdesk ? {
    helpdesk_password: [{ min: 8, message: 'Min. 8 characters' }],
  } : {}),
}));

function openCreate() {
  cform.value = emptyCreate();
  createTab.value = 'company';
  createErrTabs.value = [];
  createOpen.value = true;
}

const resultOpen = ref(false);
const result = ref(null);

function summarize(created) {
  return Object.entries(created || {}).filter(([, n]) => Number(n) > 0).map(([l, n]) => `${n} ${l.toLowerCase()}`).join(', ');
}

async function submitCreate() {
  if (!(await validateSteps(createFormRef, createSteps.value, createErrTabs, createTab))) return;
  if (!cform.value.modules.length) {
    createErrTabs.value = ['modules'];
    createTab.value = 'modules';
    message.warning(tEs('tx_Tick_the_modules_this_company_uses_or_Modules_of_the_busines_8b751', 'Tick the modules this company uses (or "Modules of the business type").'));
    return;
  }
  submitting.value = true;
  try {
    const { with_helpdesk: withHd, modules, ...rest } = cform.value;
    const payload = profilePayload(rest);
    // IT Admin ({slug}-admin@kcoltech.com, step 1); helpdesk agent: login = the helpdesk email (step 3).
    payload.admin_firstname = 'IT Admin';
    payload.admin_lastname = rest.name;
    payload.admin_role = 'IT Admin';
    payload.helpdesk_login_email = rest.helpdesk_email;
    // Every switchable module, on or off (ticked = on).
    payload.module_flags = Object.fromEntries(TOGGLEABLE_MODULES.map(m => [m.key, modules.includes(m.key)]));
    if (!withHd) ['helpdesk_firstname', 'helpdesk_lastname', 'helpdesk_login_email', 'helpdesk_password'].forEach(k => delete payload[k]);
    const res = await http.post('company', payload);
    result.value = {
      name: cform.value.name,
      admin_email: cform.value.admin_email,
      admin_username: res.admin_username,
      helpdesk_email: res.helpdesk_email || null,
      helpdesk_username: res.helpdesk_username || null,
      website: res.website || null,
      demo: res.demo
        ? Object.entries(res.demo).map(([key, r]) => ({ key, ...r, summary: summarize(r.created) }))
        : null,
    };
    createOpen.value = false;
    resultOpen.value = true;
    crud.fetchRows();
  } catch (e) {
    serverErrTabs(e, createSteps.value, createErrTabs, createTab);
    message.error(errorText(e));
  } finally {
    submitting.value = false;
  }
}

/* ---------------- rename (2026-11-02) ---------------- */
const L = (en, es) => (locale.value.startsWith('es') ? es : en);
const satOpen = ref(false);
const satCompany = ref({ id: null, name: '' });
function openSatellite(record) { satCompany.value = { id: record.id, name: record.name }; satOpen.value = true; }
const renameOpen = ref(false);
const renameRow = ref(null);
const renaming = ref(false);
const preview = ref(null);
const previewLoading = ref(false);
const renameForm = ref({ name: '', website: true, helpdesk: true, path: false, pathValue: '', logins: false });
let previewTimer = null;
const canRename = computed(() => !!renameForm.value.name.trim() && renameForm.value.name.trim() !== (renameRow.value?.name || '') && !!preview.value);

function openRename(record) {
  renameRow.value = record;
  renameForm.value = { name: record.name, website: true, helpdesk: true, path: false, pathValue: '', logins: false };
  preview.value = null;
  renameOpen.value = true;
  loadPreview(true);
}
function schedulePreview() {
  clearTimeout(previewTimer);
  previewTimer = setTimeout(() => loadPreview(false), 400);
}
async function loadPreview(first) {
  if (!renameRow.value || !renameForm.value.name.trim()) return;
  previewLoading.value = true;
  try {
    const res = await http.get(`company/${renameRow.value.id}/rename`, { name: renameForm.value.name.trim() });
    preview.value = res;
    if (first) {
      renameForm.value.website = res.website.default;
      renameForm.value.helpdesk = res.helpdesk.default;
    }
    renameForm.value.pathValue = res.path.to || '';
    if (res.logins.taken.length) renameForm.value.logins = false;
  } catch (e) {
    message.error(errorText(e));
  } finally {
    previewLoading.value = false;
  }
}
async function submitRename() {
  renaming.value = true;
  try {
    const f = renameForm.value;
    await http.post(`company/${renameRow.value.id}/rename`, {
      name: f.name.trim(), website: f.website, helpdesk: f.helpdesk, logins: f.logins, path: f.path ? (f.pathValue || true) : null,
    });
    message.success(L('Company renamed.', 'Compañía renombrada.'));
    renameOpen.value = false;
    crud.fetchRows();
  } catch (e) {
    message.error(errorText(e));
  } finally {
    renaming.value = false;
  }
}

/* ---------------- clear demo ---------------- */
function clearDemo(record) {
  Modal.confirm({
    title: `Clear demo data of ${record.name}?`,
    icon: createVNode(ExclamationCircleOutlined),
    content: `Deletes the ${record.demo_count} demo rows generated for this company. Real data is not affected.`,
    okText: tEs('clear', 'Clear'),
    okType: 'danger',
    async onOk() {
      clearing.value = record.id;
      try {
        const res = await http.post(`company/${record.id}/clear-demo`);
        message.success(`Removed ${res.deleted ?? 0} demo rows.`);
        crud.fetchRows();
      } catch (e) {
        message.error(errorText(e));
      } finally {
        clearing.value = null;
      }
    },
  });
}

function errorText(e) {
  const errs = e?.data?.errors;
  const first = errs && Object.values(errs)[0];
  return (Array.isArray(first) ? first[0] : first) || e?.data?.message || t('InvalidData');
}

onMounted(crud.fetchRows);
</script>

<style scoped>
.act-slots { display: inline-flex; gap: 2px; white-space: nowrap; }
.act-slot { display: inline-block; width: 28px; text-align: center; }
.section-title { font-weight: 600; margin: 4px 0 10px; }
/* Logo column: fits the row, keeps the logo's proportions. */
.co-logo { max-width: 72px; max-height: 32px; object-fit: contain; display: block; margin: 0 auto; }
/* Modules step: two columns of checkboxes (one on phones). */
.mod-tools { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 10px; }
.mod-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 16px; width: 100%; }
.mod-grid :deep(.ant-checkbox-wrapper) { margin-inline-start: 0; }
.mod-tag { margin-inline-start: 6px; font-size: 11px; line-height: 16px; padding: 0 4px; }
@media (max-width: 576px) { .mod-grid { grid-template-columns: 1fr; } }
/* Steps (tabs) of the Add / Edit company forms: "Step N" over the step name + a legend. */
.step-tab { display: inline-flex; flex-direction: column; align-items: flex-start; line-height: 1.2; }
.step-n { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.6; }
.step-name { font-weight: 600; }
.step-tab--err .step-n, .step-tab--err .step-name { color: #ff4d4f; opacity: 1; }
.step-tab--err .step-name::after { content: ' •'; }
.step-legend {
  font-size: 13px; padding: 8px 12px; margin-bottom: 14px; border-radius: 6px;
  background: rgba(22, 119, 255, 0.06); border-left: 3px solid #1677ff;
}
.muted { opacity: 0.6; font-weight: normal; }
/* Rename window */
.rn-always { font-size: 13px; background: rgba(22, 119, 255, 0.06); border-left: 3px solid #1677ff; padding: 8px 12px; border-radius: 6px; }
.rn-opt { padding: 10px 0; border-bottom: 1px solid #f0f0f0; }
.rn-from { font-size: 12.5px; color: #64748b; margin: 4px 0 0 24px; word-break: break-all; }
.rn-warn { font-size: 12.5px; color: #b45309; margin: 4px 0 0 24px; }
.err { color: #ff4d4f; }
.demo-summary { max-height: 260px; overflow: auto; font-size: 13px; }
</style>
