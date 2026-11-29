<template>
  <v-container fluid class="pa-0">
    <AppToolbar :title="$t('settings_hub.title')" :subtitle="headerSubtitle" />

    <!-- ── Mobile/tablet — chips above content instead of a side menu ──── -->
    <v-chip-group
      v-if="smAndDown"
      :model-value="section"
      mandatory
      selected-class="text-primary"
      class="mb-4"
      @update:model-value="section = $event"
    >
      <v-chip
        v-for="s in SECTION_KEYS"
        :key="s.key"
        :value="s.key"
        :prepend-icon="s.icon"
        filter
        variant="tonal"
        rounded="lg"
      >
        {{ t(`settings_hub.menu.${s.key}.title`) }}
      </v-chip>
    </v-chip-group>

    <v-row>
      <!-- ── Left section menu (desktop/tablet) ───────────────────────── -->
      <v-col v-if="!smAndDown" cols="12" md="2">
        <!-- <v-card rounded="lg" variant="text"> -->
        <v-list nav density="comfortable" variant="text">
          <v-list-item
            v-for="s in SECTION_KEYS"
            :key="s.key"
            :active="section === s.key"
            color="primary"
            rounded="lg"
            :prepend-icon="s.icon"
            density="compact"
            :title="t(`settings_hub.menu.${s.key}.title`)"
            @click="section = s.key"
          />
        </v-list>
        <!-- </v-card> -->
      </v-col>

      <v-col cols="12" :md="smAndDown ? 12 : 10">
        <!-- ── Business ──────────────────────────────────────────────── -->
        <v-card v-if="section === 'business'" rounded="lg" class="pa-6">
          <v-alert
            v-if="!canEdit"
            type="info"
            variant="tonal"
            density="compact"
            rounded="lg"
            class="mb-5"
            :text="t('settings_hub.owner_only')"
          />

          <ProductImageUpload
            v-model:image-file="logoFile"
            v-model:image-preview="logoPreview"
            compact
            :title="t('settings_hub.logo_upload.title')"
            :format-hint="t('settings_hub.logo_upload.format_hint')"
          />

          <v-form ref="formRef" :disabled="!canEdit || saving">
            <v-row density="compact">
              <v-col cols="12" sm="6">
                <v-text-field
                  v-model="form.name"
                  :label="t('tenant_create.field.business_name')"
                  variant="outlined"
                  rounded="lg"
                  prepend-inner-icon="mdi-domain"
                  :rules="[v => !!v || t('validation.required')]"
                  maxlength="150"
                />
              </v-col>
              <v-col cols="12" sm="6">
                <v-color-input
                  v-model="form.primary_color"
                  color-pip
                  :label="t('tenant_create.field.brand_color')"
                  variant="outlined"
                  density="comfortable"
                  pip-location="prepend-inner"
                />
              </v-col>
            </v-row>
          </v-form>
        </v-card>

        <!-- ── Currency ──────────────────────────────────────────────── -->
        <v-card v-else-if="section === 'currency'" rounded="lg" class="pa-6">
          <v-alert
            v-if="!canEdit"
            type="info"
            variant="tonal"
            density="compact"
            rounded="lg"
            class="mb-5"
            :text="t('settings_hub.owner_only')"
          />
          <v-row density="compact">
            <v-col cols="12" sm="4">
              <v-select
                v-model="form.currency"
                :items="currencyOptions"
                item-title="label"
                item-value="value"
                :label="t('tenant_create.field.currency')"
                :disabled="!canEdit || saving"
                variant="outlined"
                rounded="lg"
                prepend-inner-icon="mdi-currency-usd"
              />
            </v-col>
            <v-col cols="12" sm="4">
              <v-text-field
                v-model.number="form.pos_settings.khr_exchange_rate"
                type="number"
                min="0.01"
                step="1"
                :label="t('settings_hub.pos_exchange_rate')"
                :hint="t('settings_hub.pos_exchange_rate_hint')"
                persistent-hint
                :disabled="!canEdit || saving"
                :rules="[v => Number(v) > 0 || t('validation.required')]"
                variant="outlined"
                rounded="lg"
                prefix="៛"
              />
            </v-col>
            <v-col cols="12" sm="4">
              <v-select
                v-model="form.pos_settings.khr_rounding"
                :items="khrRoundingOptions"
                :label="t('settings_hub.pos_khr_rounding')"
                :disabled="!canEdit || saving"
                variant="outlined"
                rounded="lg"
              />
            </v-col>
          </v-row>

          <v-sheet
            color="grey-lighten-4"
            rounded="lg"
            class="pa-4 mt-2 d-flex align-center justify-space-between flex-wrap ga-2"
          >
            <span class="text-body-medium text-medium-emphasis">
              {{ t('settings_hub.currency_preview_label') }}
            </span>
            <span class="text-body-large font-weight-bold">
              {{ currencyPreviewText }}
            </span>
          </v-sheet>
          <p class="text-body-small text-medium-emphasis mt-3 mb-0">
            {{ t('settings_hub.currency_preview_note') }}
          </p>
        </v-card>

        <!-- ── Branches ──────────────────────────────────────────────── -->
        <v-card v-else-if="section === 'branches'" rounded="lg" class="pa-4">
          <Branch />
        </v-card>

        <!-- ── POS & payments ────────────────────────────────────────── -->
        <v-card v-else-if="section === 'pos'" rounded="lg" class="pa-6">
          <v-alert
            v-if="!canEdit"
            type="info"
            variant="tonal"
            density="compact"
            rounded="lg"
            class="mb-5"
            :text="t('settings_hub.owner_only')"
          />

          <p class="text-body-small text-medium-emphasis mb-4">
            {{ t('settings_hub.pos_settings_helper') }}
          </p>

          <div class="mb-5">
            <div class="text-body-medium font-weight-bold mb-3">
              {{ t('settings_hub.pos_order_types') }}
            </div>
            <v-row density="compact">
              <v-col
                v-for="ot in orderTypeOptions"
                :key="ot.value"
                cols="12"
                sm="4"
                class="d-flex align-start justify-space-between ga-3"
              >
                <div class="flex-grow-1" style="min-width: 0">
                  <div class="text-body-medium font-weight-medium">
                    {{ ot.label }}
                  </div>
                  <div class="text-body-small text-medium-emphasis">
                    {{ ot.hint }}
                  </div>
                </div>
                <v-switch
                  :model-value="isOrderTypeEnabled(ot.value)"
                  :disabled="!canEdit || saving"
                  color="primary"
                  hide-details
                  density="compact"
                  class="flex-shrink-0 mt-1 me-6"
                  @update:model-value="toggleOrderType(ot.value, $event)"
                />
                <v-divider vertical class="align-self-stretch" />
              </v-col>
            </v-row>
          </div>

          <v-divider class="mb-5" />

          <div class="mb-5">
            <div class="text-body-medium font-weight-bold mb-3">
              {{ t('settings_hub.pos_order_options') }}
            </div>
            <v-row density="compact">
              <v-col
                v-for="opt in orderOptionOptions"
                :key="opt.key"
                cols="12"
                sm="6"
                class="d-flex align-start justify-space-between ga-3"
              >
                <div class="flex-grow-1" style="min-width: 0">
                  <div class="text-body-medium font-weight-medium">
                    {{ opt.label }}
                  </div>
                  <div class="text-body-small text-medium-emphasis">
                    {{ opt.hint }}
                  </div>
                </div>
                <v-switch
                  v-model="form.pos_settings[opt.key]"
                  :disabled="!canEdit || saving"
                  color="primary"
                  hide-details
                  density="compact"
                  class="flex-shrink-0 mt-1 me-6"
                />
                <v-divider vertical class="align-self-stretch" />
              </v-col>
            </v-row>
          </div>

          <v-divider class="mb-5" />

          <div class="mb-5">
            <div class="text-body-medium font-weight-bold mb-3">
              {{ t('settings_hub.pos_order_management') }}
            </div>
            <v-row density="compact">
              <v-col
                v-for="opt in orderManagementOptions"
                :key="opt.key"
                cols="12"
                sm="6"
                class="d-flex align-start justify-space-between ga-3"
              >
                <div class="flex-grow-1" style="min-width: 0">
                  <div class="text-body-medium font-weight-medium">
                    {{ opt.label }}
                  </div>
                  <div class="text-body-small text-medium-emphasis">
                    {{ opt.hint }}
                  </div>
                </div>
                <v-switch
                  v-model="form.pos_settings[opt.key]"
                  :disabled="!canEdit || saving"
                  color="primary"
                  hide-details
                  density="compact"
                  class="flex-shrink-0 mt-1 me-6"
                />
                <v-divider vertical class="align-self-stretch" />
              </v-col>
            </v-row>
          </div>

          <v-divider class="mb-5" />

          <div class="mb-5">
            <div class="d-flex align-center justify-space-between mb-3">
              <div class="text-body-medium font-weight-bold">
                {{ t('settings_hub.pos_loyalty') }}
              </div>
              <v-switch
                v-model="loyaltyForm.enabled"
                color="primary"
                hide-details
                inset
                density="compact"
                :disabled="!canEdit || saving"
              />
            </div>

            <template v-if="loyaltyForm.enabled">
              <v-row density="compact">
                <v-col cols="12" sm="6">
                  <v-select
                    v-model="loyaltyForm.earning_type"
                    :items="[
                      { value: 'per_order', title: t('settings_hub.pos_loyalty_earning_per_order') },
                      { value: 'per_currency', title: t('settings_hub.pos_loyalty_earning_per_currency') }
                    ]"
                    item-title="title"
                    item-value="value"
                    :label="t('settings_hub.pos_loyalty_earning_type')"
                    :disabled="!canEdit || saving"
                    variant="outlined"
                    rounded="lg"
                    density="comfortable"
                    hide-details
                  />
                </v-col>
                <v-col cols="12" sm="6">
                  <v-text-field
                    v-model.number="loyaltyForm.earning_rate"
                    type="number"
                    min="0"
                    step="0.01"
                    :label="
                      loyaltyForm.earning_type === 'per_currency'
                        ? t('settings_hub.pos_loyalty_rate_per_currency')
                        : t('settings_hub.pos_loyalty_rate_per_order')
                    "
                    :hint="
                      loyaltyForm.earning_type === 'per_currency'
                        ? t('settings_hub.pos_loyalty_rate_per_currency_hint')
                        : t('settings_hub.pos_loyalty_rate_per_order_hint')
                    "
                    persistent-hint
                    :disabled="!canEdit || saving"
                    variant="outlined"
                    rounded="lg"
                    density="comfortable"
                  />
                </v-col>
              </v-row>

              <div class="text-body-medium font-weight-medium mt-4 mb-2">
                {{ t('settings_hub.pos_loyalty_notifications') }}
              </div>
              <v-row density="compact">
                <v-col
                  v-for="opt in loyaltyNotifyOptions"
                  :key="opt.key"
                  cols="12"
                  sm="6"
                  class="d-flex align-center justify-space-between pa-2"
                >
                  <span class="text-body-medium">{{ opt.label }}</span>
                  <v-switch
                    v-model="loyaltyForm[opt.key]"
                    color="primary"
                    hide-details
                    inset
                    density="compact"
                    size="small"
                    :disabled="!canEdit || saving"
                  />
                </v-col>
              </v-row>

              <div class="text-body-medium font-weight-medium mt-4 mb-2">
                {{ t('settings_hub.pos_loyalty_join_qr_title') }}
              </div>
              <v-card variant="tonal" rounded="lg" class="pa-4">
                <div class="d-flex flex-wrap align-center ga-4">
                  <div v-if="joinQrDataUrl" class="join-qr-preview">
                    <v-img :src="joinQrDataUrl" width="120" height="120" />
                  </div>
                  <v-icon v-else icon="mdi-qrcode-remove" size="48" class="text-medium-emphasis" />
                  <div class="flex-grow-1" style="min-width: 200px">
                    <div class="text-body-medium">
                      {{ t('settings_hub.pos_loyalty_join_qr_hint') }}
                    </div>
                    <div v-if="!joinQrDataUrl" class="text-body-small text-warning mt-1">
                      {{ t('settings_hub.pos_loyalty_join_qr_not_configured') }}
                    </div>
                  </div>
                  <v-btn
                    variant="tonal"
                    rounded="lg"
                    prepend-icon="mdi-download-outline"
                    :disabled="!joinQrDataUrl"
                    @click="downloadJoinQr"
                  >
                    {{ t('btn.download') }}
                  </v-btn>
                  <v-btn
                    variant="tonal"
                    rounded="lg"
                    prepend-icon="mdi-printer-outline"
                    :disabled="!joinQrDataUrl"
                    @click="printJoinQr"
                  >
                    {{ t('settings_hub.pos_loyalty_join_qr_print') }}
                  </v-btn>
                </div>
              </v-card>
            </template>
          </div>

          <v-divider class="mb-5" />

          <div class="text-body-medium font-weight-bold mb-2">
            {{ t('settings_hub.pos_payment_methods') }}
          </div>
          <v-table density="comfortable" class="mb-3 border rounded-lg">
            <thead>
              <tr>
                <th>{{ t('settings_hub.payment_table.method') }}</th>
                <th class="text-left">
                  {{ t('settings_hub.payment_table.quick_sale') }}
                </th>
                <th class="text-left">
                  {{ t('settings_hub.payment_table.table_bill') }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="pm in paymentMethodOptions" :key="pm.value">
                <td>{{ pm.label }}</td>
                <td class="text-center">
                  <v-checkbox-btn
                    :model-value="
                      form.pos_settings.payment_methods.includes(pm.value)
                    "
                    :disabled="!canEdit || saving"
                    color="primary"
                    @update:model-value="
                      toggleMethod('payment_methods', pm.value, $event)
                    "
                  />
                </td>
                <td class="text-center">
                  <span
                    v-if="pm.value === 'pay_later'"
                    class="text-body-small text-medium-emphasis"
                  >
                    {{ t('settings_hub.payment_table.not_used') }}
                  </span>
                  <v-checkbox-btn
                    v-else
                    :model-value="
                      form.pos_settings.table_payment_methods.includes(pm.value)
                    "
                    :disabled="!canEdit || saving"
                    color="primary"
                    @update:model-value="
                      toggleMethod('table_payment_methods', pm.value, $event)
                    "
                  />
                </td>
              </tr>
              <tr>
                <td class="text-body-medium font-weight-medium">
                  {{ t('settings_hub.payment_table.default_method') }}
                </td>
                <td class="py-2">
                  <v-select
                    v-model="form.pos_settings.default_payment_method"
                    :items="enabledPaymentMethodOptions"
                    item-title="label"
                    item-value="value"
                    :disabled="!canEdit || saving"
                    variant="outlined"
                    density="compact"
                    rounded="lg"
                    hide-details
                  />
                </td>
                <td class="py-2">
                  <v-select
                    v-model="form.pos_settings.default_table_payment_method"
                    :items="enabledTablePaymentMethodOptions"
                    item-title="label"
                    item-value="value"
                    :disabled="!canEdit || saving"
                    variant="outlined"
                    density="compact"
                    rounded="lg"
                    hide-details
                  />
                </td>
              </tr>
            </tbody>
          </v-table>

          <v-alert
            v-if="!posPaymentValid"
            type="warning"
            variant="tonal"
            density="compact"
            rounded="lg"
            :text="t('settings_hub.payment_table.need_one_hint')"
          />
        </v-card>

        <!-- ── Printer ───────────────────────────────────────────────── -->
        <!-- ── Cash Register ─────────────────────────────────────────── -->
        <v-card v-else-if="section === 'cash_register'" rounded="lg" class="pa-6">
          <div class="text-body-medium text-medium-emphasis mb-5">
            {{ t('settings_hub.cash_register.helper') }}
          </div>
          <div class="d-flex align-start justify-space-between ga-3">
            <div class="flex-grow-1" style="min-width: 0">
              <div class="text-body-medium font-weight-medium">
                {{ t('settings_hub.cash_register.enabled_label') }}
              </div>
              <div class="text-body-small text-medium-emphasis">
                {{ t('settings_hub.cash_register.enabled_hint') }}
              </div>
            </div>
            <v-switch
              v-model="form.pos_settings.cash_register_enabled"
              :disabled="!canEdit || saving"
              color="primary"
              hide-details
              density="compact"
              class="flex-shrink-0 mt-1"
            />
          </div>
        </v-card>

        <!-- ── Kitchen ticket workflow (per branch) ───────────────────── -->
        <v-card v-else-if="section === 'kitchen'" rounded="lg" class="pa-6">
          <v-alert
            v-if="!canEdit"
            type="info"
            variant="tonal"
            density="compact"
            rounded="lg"
            class="mb-5"
            :text="t('settings_hub.owner_only')"
          />

          <div v-if="!selectedBranch" class="text-body-small text-medium-emphasis">
            {{ t('settings_hub.kitchen.no_branch_hint') }}
          </div>
          <template v-else>
            <div class="d-flex align-start justify-space-between ga-3">
              <div class="flex-grow-1" style="min-width: 0">
                <div class="text-body-medium font-weight-medium">
                  {{ t('settings_hub.kitchen.enabled') }}
                </div>
                <div class="text-body-small text-medium-emphasis">
                  {{ t('settings_hub.kitchen.enabled_hint') }}
                </div>
              </div>
              <v-switch
                v-model="kitchenTicketEnabledInput"
                :disabled="!canEdit || saving"
                color="primary"
                hide-details
                density="compact"
                class="flex-shrink-0 mt-1"
              />
            </div>

            <v-alert
              v-if="!kitchenTicketEnabledInput"
              type="warning"
              variant="tonal"
              density="compact"
              rounded="lg"
              class="mt-5"
            >
              {{ t('settings_hub.kitchen.disabled_warning') }}
            </v-alert>

            <v-divider class="my-5" />

            <div class="text-body-medium font-weight-medium mb-1">
              {{ t('settings_hub.kitchen.auto_serve_hours') }}
            </div>
            <div class="text-body-small text-medium-emphasis mb-3">
              {{ t('settings_hub.kitchen.auto_serve_hours_hint') }}
            </div>
            <v-select
              v-model="kitchenAutoServeHoursInput"
              :items="autoServeHoursOptions"
              :disabled="!canEdit || saving"
              variant="outlined"
              density="compact"
              rounded="lg"
              hide-details
              style="max-width: 280px"
            />
          </template>
        </v-card>

        <!-- ── Printing roles (per branch) ──────────────────────────────── -->
        <v-card v-else-if="section === 'printing'" rounded="lg" class="pa-6">
          <v-alert
            v-if="!canEdit"
            type="info"
            variant="tonal"
            density="compact"
            rounded="lg"
            class="mb-5"
            :text="t('settings_hub.owner_only')"
          />

          <div v-if="!selectedBranch" class="text-body-small text-medium-emphasis">
            {{ t('settings_hub.printing.no_branch_hint') }}
          </div>
          <template v-else>
            <v-alert type="info" variant="tonal" density="compact" rounded="lg" class="mb-5">
              {{ t('settings_hub.printing.browser_info_note') }}
            </v-alert>

            <v-alert
              v-if="categoryOverlapNames.length"
              type="warning"
              variant="tonal"
              density="compact"
              rounded="lg"
              class="mb-5"
            >
              {{ t('settings_hub.printing.overlap_warning', { names: categoryOverlapNames.join(', ') }) }}
            </v-alert>

            <!-- One panel per role — collapsed by default so the page
                 doesn't read as one giant scroll of switches; `multiple`
                 so checking Kitchen against Bar's categories doesn't force
                 closing one to see the other. -->
            <v-expansion-panels variant="accordion" multiple rounded="lg">
              <!-- ── Printer connection (moved from the old standalone "Printer" tab) ── -->
              <v-expansion-panel>
                <v-expansion-panel-title>
                  <span class="text-body-medium font-weight-bold">{{ t('settings_hub.printing.connection_title') }}</span>
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                  <div class="text-body-medium text-medium-emphasis mb-5">
                    {{ t('settings_hub.printer.helper') }}
                  </div>

                  <template v-if="usbSupported">
                    <div class="text-body-medium font-weight-bold mb-2">
                      {{ t('settings_hub.printer.usb_section') }}
                    </div>
                    <div class="text-body-small text-medium-emphasis mb-3">
                      {{ t('settings_hub.printer.usb_hint') }}
                    </div>
                    <div
                      v-if="usbConnected"
                      class="d-flex align-center flex-wrap ga-3 mb-5"
                    >
                      <v-chip
                        color="success"
                        variant="tonal"
                        rounded="lg"
                        prepend-icon="mdi-check-circle"
                      >
                        {{ t('settings_hub.printer.usb_connected') }}
                      </v-chip>
                      <v-btn
                        variant="tonal"
                        rounded="lg"
                        prepend-icon="mdi-usb-port"
                        @click="onDisconnectUsb"
                      >
                        {{ t('settings_hub.printer.usb_disconnect') }}
                      </v-btn>
                    </div>
                    <div v-else class="mb-5">
                      <v-btn
                        color="primary"
                        variant="flat"
                        rounded="lg"
                        :loading="connectingUsb"
                        prepend-icon="mdi-usb-port"
                        @click="onConnectUsb"
                      >
                        {{ t('settings_hub.printer.usb_connect') }}
                      </v-btn>
                    </div>
                    <v-divider class="mb-5" />
                    <div class="text-body-medium font-weight-bold mb-2">
                      {{ t('settings_hub.printer.qz_section') }}
                    </div>
                    <div class="text-body-small text-medium-emphasis mb-3">
                      {{ t('settings_hub.printer.qz_hint') }}
                    </div>
                  </template>

                  <v-text-field
                    v-model="printerNameInput"
                    :label="t('settings_hub.printer.printer_name_label')"
                    variant="outlined"
                    density="comfortable"
                    rounded="lg"
                    prepend-inner-icon="mdi-printer-outline"
                    :placeholder="t('settings_hub.printer.printer_name_placeholder')"
                    :hint="t('settings_hub.printer.printer_name_hint')"
                    persistent-hint
                    class="mb-5"
                    style="max-width: 420px"
                  />

                  <v-alert
                    v-if="!selectedBranch?.printer_name"
                    type="info"
                    variant="tonal"
                    density="compact"
                    rounded="lg"
                    class="mb-5"
                  >
                    {{ t('settings_hub.printer.save_to_enable_checks') }}
                  </v-alert>

                  <template v-else>
                    <div class="d-flex align-center flex-wrap ga-3 mb-5">
                      <v-chip
                        :color="statusColor"
                        variant="tonal"
                        rounded="lg"
                        :prepend-icon="statusIcon"
                      >
                        {{ statusLabel }}
                      </v-chip>
                      <v-btn
                        variant="tonal"
                        rounded="lg"
                        :loading="checking"
                        prepend-icon="mdi-connection"
                        @click="runCheckConnection"
                      >
                        {{ t('settings_hub.printer.check_connection') }}
                      </v-btn>
                    </div>

                    <div class="d-flex flex-wrap ga-3">
                      <v-btn
                        color="primary"
                        variant="flat"
                        rounded="lg"
                        :loading="testPrinting"
                        prepend-icon="mdi-printer-check"
                        @click="sendTestPrint"
                      >
                        {{ t('settings_hub.printer.test_print') }}
                      </v-btn>
                      <v-btn
                        variant="tonal"
                        rounded="lg"
                        :loading="testingQzEncoding"
                        prepend-icon="mdi-translate"
                        @click="sendTestPrintQzEncoding"
                      >
                        {{ t('settings_hub.printer.test_qz_encoding') }}
                      </v-btn>
                    </div>
                  </template>
                </v-expansion-panel-text>
              </v-expansion-panel>

              <!-- ── Legacy tenant-wide print toggles (moved from "Receipt content")
                   — superseded by the per-branch panels below once Phase 3 wires
                   the real print trigger to them; kept live in the meantime so
                   nothing that currently depends on them breaks. -->
              <v-expansion-panel>
                <v-expansion-panel-title>
                  <div class="d-flex align-center ga-2">
                    <span class="text-body-medium font-weight-bold">{{ t('settings_hub.printing.legacy_title') }}</span>
                    <v-chip size="small" variant="tonal" color="warning">{{ t('settings_hub.printing.legacy_chip') }}</v-chip>
                  </div>
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                  <div class="text-body-small text-medium-emphasis mb-4">{{ t('settings_hub.printing.legacy_hint') }}</div>
                  <v-row density="compact">
                    <v-col
                      v-for="opt in printDocumentOptions"
                      :key="opt.key"
                      cols="12"
                      sm="6"
                      class="d-flex align-start justify-space-between ga-3"
                    >
                      <div class="flex-grow-1" style="min-width: 0">
                        <div class="text-body-medium font-weight-medium">
                          {{ opt.label }}
                        </div>
                        <div class="text-body-small text-medium-emphasis">
                          {{ opt.hint }}
                        </div>
                      </div>
                      <v-switch
                        v-model="form.pos_settings[opt.key]"
                        :disabled="!canEdit || saving"
                        color="primary"
                        hide-details
                        density="compact"
                        class="flex-shrink-0 mt-1"
                      />
                    </v-col>
                  </v-row>
                </v-expansion-panel-text>
              </v-expansion-panel>

              <!-- 1. Customer receipt — always on, no switch -->
              <v-expansion-panel>
                <v-expansion-panel-title>
                  <div class="d-flex align-center ga-2">
                    <span class="text-body-medium font-weight-bold">{{ t('settings_hub.printing.receipt_title') }}</span>
                    <v-chip size="small" variant="tonal" color="primary">{{ t('settings_hub.printing.always_on') }}</v-chip>
                  </div>
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                  <div class="text-body-small text-medium-emphasis mb-4">{{ t('settings_hub.printing.receipt_hint') }}</div>

                  <div class="d-flex align-start justify-space-between ga-3 mb-4">
                    <div class="flex-grow-1" style="min-width: 0">
                      <div class="text-body-medium font-weight-medium">{{ t('settings_hub.printing.auto_print_after_payment') }}</div>
                      <div class="text-body-small text-medium-emphasis">{{ t('settings_hub.printing.auto_print_after_payment_hint') }}</div>
                    </div>
                    <v-switch
                      v-model="printingForm.receipt.auto_print_after_payment"
                      :disabled="!canEdit || saving"
                      color="primary"
                      hide-details
                      density="compact"
                      class="flex-shrink-0 mt-1"
                    />
                  </div>

                  <v-divider class="mb-4" />
                  <div class="text-body-medium font-weight-medium mb-2">{{ t('settings_hub.printing.receipt_fields_heading') }}</div>
                  <v-row density="compact" class="mb-2">
                    <v-col
                      v-for="opt in receiptContentOptions"
                      :key="opt.key"
                      cols="12"
                      sm="6"
                      class="d-flex align-start justify-space-between ga-3"
                    >
                      <div class="flex-grow-1" style="min-width: 0">
                        <div class="text-body-medium font-weight-medium">
                          {{ opt.label }}
                        </div>
                        <div class="text-body-small text-medium-emphasis">
                          {{ opt.hint }}
                        </div>
                      </div>
                      <v-switch
                        v-model="form.pos_settings[opt.key]"
                        :disabled="!canEdit || saving"
                        color="primary"
                        hide-details
                        density="compact"
                        class="flex-shrink-0 mt-1"
                      />
                    </v-col>
                  </v-row>
                  <v-divider class="mb-4" />

                  <v-row density="compact" class="mb-1">
                    <v-col cols="6" sm="3">
                      <v-select
                        v-model="printingForm.receipt.copies"
                        :items="[1, 2]"
                        :label="t('settings_hub.printing.copies')"
                        :disabled="!canEdit || saving"
                        variant="outlined"
                        density="compact"
                        rounded="lg"
                        hide-details
                      />
                    </v-col>
                    <v-col cols="6" sm="3">
                      <v-select
                        v-model="printingForm.receipt.paper_size"
                        :items="paperSizeOptions"
                        :label="t('settings_hub.printing.paper_size')"
                        :disabled="!canEdit || saving"
                        variant="outlined"
                        density="compact"
                        rounded="lg"
                        hide-details
                      />
                    </v-col>
                    <v-col cols="12" sm="6" class="d-flex align-center">
                      <v-switch
                        v-model="printingForm.receipt.show_logo"
                        :label="t('settings_hub.printing.show_logo')"
                        :disabled="!canEdit || saving"
                        color="primary"
                        hide-details
                        density="compact"
                      />
                    </v-col>
                  </v-row>
                  <v-row density="compact" class="mb-3">
                    <v-col cols="12" sm="6">
                      <v-text-field
                        v-model="printingForm.receipt.footer_text_en"
                        :label="t('settings_hub.printing.footer_en')"
                        :disabled="!canEdit || saving"
                        variant="outlined"
                        density="compact"
                        rounded="lg"
                        hide-details
                      />
                    </v-col>
                    <v-col cols="12" sm="6">
                      <v-text-field
                        v-model="printingForm.receipt.footer_text_km"
                        :label="t('settings_hub.printing.footer_km')"
                        :disabled="!canEdit || saving"
                        variant="outlined"
                        density="compact"
                        rounded="lg"
                        hide-details
                      />
                    </v-col>
                  </v-row>

                  <v-select
                    :model-value="printerAssignmentValue"
                    :items="printerAssignmentOptions"
                    item-title="title"
                    item-value="value"
                    item-props="props"
                    :label="t('settings_hub.printing.printer_assignment')"
                    disabled
                    variant="outlined"
                    density="compact"
                    rounded="lg"
                    hide-details
                    class="mb-4"
                    style="max-width: 340px"
                  />

                  <v-btn
                    variant="tonal"
                    rounded="lg"
                    prepend-icon="mdi-printer-check"
                    :loading="testPrintingRole === 'receipt'"
                    @click="testPrintRole('receipt')"
                  >
                    {{ t('settings_hub.printing.test_print') }}
                  </v-btn>
                </v-expansion-panel-text>
              </v-expansion-panel>

              <!-- Kitchen/Bar/Cup-label roles only apply to food-category
                   tenants (coffee-shop included — see the SECTION_KEYS
                   comment above). Mart tenants only get the Printer
                   connection + Receipt panels above. -->
              <template v-if="authStore.isFood">
                <!-- 2. Kitchen tickets -->
                <v-expansion-panel>
                  <v-expansion-panel-title>
                    <div class="d-flex align-center justify-space-between" style="width: 100%">
                      <span class="text-body-medium font-weight-bold">{{ t('settings_hub.printing.kitchen_title') }}</span>
                      <v-switch
                        v-model="printingForm.kitchen.enabled"
                        :disabled="!canEdit || saving"
                        color="primary"
                        hide-details
                        density="compact"
                        class="flex-shrink-0 me-4"
                        @click.stop
                      />
                    </div>
                  </v-expansion-panel-title>
                  <v-expansion-panel-text>
                    <div class="text-body-small text-medium-emphasis mb-4">{{ t('settings_hub.printing.kitchen_hint') }}</div>

                    <template v-if="printingForm.kitchen.enabled">
                      <div class="text-body-medium font-weight-medium mb-2">{{ t('settings_hub.printing.categories') }}</div>
                      <v-select
                        v-model="printingForm.kitchen.category_ids"
                        :items="categoryOptions"
                        item-title="name"
                        item-value="id"
                        multiple
                        chips
                        closable-chips
                        :label="t('settings_hub.printing.categories_placeholder')"
                        :hint="t('settings_hub.printing.unassigned_default_kitchen')"
                        persistent-hint
                        :disabled="!canEdit || saving"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        class="mb-4"
                      />

                      <div class="d-flex align-start justify-space-between ga-3 mb-3">
                        <div class="text-body-medium font-weight-medium">{{ t('settings_hub.printing.auto_print_on_send') }}</div>
                        <v-switch
                          v-model="printingForm.kitchen.auto_print"
                          :disabled="!canEdit || saving"
                          color="primary"
                          hide-details
                          density="compact"
                        />
                      </div>

                      <v-row density="compact" class="mb-4">
                        <v-col cols="6" sm="3">
                          <v-select
                            v-model="printingForm.kitchen.copies"
                            :items="[1, 2]"
                            :label="t('settings_hub.printing.copies')"
                            :disabled="!canEdit || saving"
                            variant="outlined"
                            density="compact"
                            rounded="lg"
                            hide-details
                          />
                        </v-col>
                        <v-col cols="6" sm="3">
                          <v-select
                            v-model="printingForm.kitchen.paper_size"
                            :items="paperSizeOptions"
                            :label="t('settings_hub.printing.paper_size')"
                            :disabled="!canEdit || saving"
                            variant="outlined"
                            density="compact"
                            rounded="lg"
                            hide-details
                          />
                        </v-col>
                      </v-row>

                      <v-select
                        :model-value="printerAssignmentValue"
                        :items="printerAssignmentOptions"
                        item-title="title"
                        item-value="value"
                        item-props="props"
                        :label="t('settings_hub.printing.printer_assignment')"
                        disabled
                        variant="outlined"
                        density="compact"
                        rounded="lg"
                        hide-details
                        class="mb-4"
                        style="max-width: 340px"
                      />

                      <v-btn
                        variant="tonal"
                        rounded="lg"
                        prepend-icon="mdi-printer-check"
                        :loading="testPrintingRole === 'kitchen'"
                        @click="testPrintRole('kitchen')"
                      >
                        {{ t('settings_hub.printing.test_print') }}
                      </v-btn>
                    </template>
                  </v-expansion-panel-text>
                </v-expansion-panel>

                <!-- 3. Bar / barista tickets -->
                <v-expansion-panel>
                  <v-expansion-panel-title>
                    <div class="d-flex align-center justify-space-between" style="width: 100%">
                      <span class="text-body-medium font-weight-bold">{{ t('settings_hub.printing.bar_title') }}</span>
                      <v-switch
                        v-model="printingForm.bar.enabled"
                        :disabled="!canEdit || saving"
                        color="primary"
                        hide-details
                        density="compact"
                        class="flex-shrink-0 me-4"
                        @click.stop
                      />
                    </div>
                  </v-expansion-panel-title>
                  <v-expansion-panel-text>
                    <div class="text-body-small text-medium-emphasis mb-4">{{ t('settings_hub.printing.bar_hint') }}</div>

                    <template v-if="printingForm.bar.enabled">
                      <div class="text-body-medium font-weight-medium mb-2">{{ t('settings_hub.printing.categories') }}</div>
                      <v-select
                        v-model="printingForm.bar.category_ids"
                        :items="categoryOptions"
                        item-title="name"
                        item-value="id"
                        multiple
                        chips
                        closable-chips
                        :label="t('settings_hub.printing.categories_placeholder')"
                        :disabled="!canEdit || saving"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        class="mb-4"
                      />

                      <div class="d-flex align-start justify-space-between ga-3 mb-3">
                        <div class="text-body-medium font-weight-medium">{{ t('settings_hub.printing.auto_print_on_send') }}</div>
                        <v-switch
                          v-model="printingForm.bar.auto_print"
                          :disabled="!canEdit || saving"
                          color="primary"
                          hide-details
                          density="compact"
                        />
                      </div>

                      <v-row density="compact" class="mb-4">
                        <v-col cols="6" sm="3">
                          <v-select
                            v-model="printingForm.bar.copies"
                            :items="[1, 2]"
                            :label="t('settings_hub.printing.copies')"
                            :disabled="!canEdit || saving"
                            variant="outlined"
                            density="compact"
                            rounded="lg"
                            hide-details
                          />
                        </v-col>
                        <v-col cols="6" sm="3">
                          <v-select
                            v-model="printingForm.bar.paper_size"
                            :items="paperSizeOptions"
                            :label="t('settings_hub.printing.paper_size')"
                            :disabled="!canEdit || saving"
                            variant="outlined"
                            density="compact"
                            rounded="lg"
                            hide-details
                          />
                        </v-col>
                      </v-row>

                      <v-select
                        :model-value="printerAssignmentValue"
                        :items="printerAssignmentOptions"
                        item-title="title"
                        item-value="value"
                        item-props="props"
                        :label="t('settings_hub.printing.printer_assignment')"
                        disabled
                        variant="outlined"
                        density="compact"
                        rounded="lg"
                        hide-details
                        class="mb-4"
                        style="max-width: 340px"
                      />

                      <v-btn
                        variant="tonal"
                        rounded="lg"
                        prepend-icon="mdi-printer-check"
                        :loading="testPrintingRole === 'bar'"
                        @click="testPrintRole('bar')"
                      >
                        {{ t('settings_hub.printing.test_print') }}
                      </v-btn>
                    </template>
                  </v-expansion-panel-text>
                </v-expansion-panel>

                <!-- 4. Cup labels (stickers) -->
                <v-expansion-panel>
                  <v-expansion-panel-title>
                    <div class="d-flex align-center justify-space-between" style="width: 100%">
                      <span class="text-body-medium font-weight-bold">{{ t('settings_hub.printing.labels_title') }}</span>
                      <v-switch
                        v-model="printingForm.labels.enabled"
                        :disabled="!canEdit || saving"
                        color="primary"
                        hide-details
                        density="compact"
                        class="flex-shrink-0 me-4"
                        @click.stop
                      />
                    </div>
                  </v-expansion-panel-title>
                  <v-expansion-panel-text>
                    <div class="text-body-small text-medium-emphasis mb-4">{{ t('settings_hub.printing.labels_hint') }}</div>

                    <template v-if="printingForm.labels.enabled">
                      <v-row density="compact" class="mb-1">
                        <v-col cols="12" sm="6">
                          <v-select
                            v-model="printingForm.labels.label_size"
                            :items="labelSizeOptions"
                            :label="t('settings_hub.printing.label_size')"
                            :disabled="!canEdit || saving"
                            variant="outlined"
                            density="compact"
                            rounded="lg"
                            hide-details
                          />
                        </v-col>
                      </v-row>

                      <div class="text-body-medium font-weight-medium mb-2 mt-3">{{ t('settings_hub.printing.categories') }}</div>
                      <v-select
                        v-model="printingForm.labels.category_ids"
                        :items="categoryOptions"
                        item-title="name"
                        item-value="id"
                        multiple
                        chips
                        closable-chips
                        :label="t('settings_hub.printing.categories_placeholder')"
                        :disabled="!canEdit || saving"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        class="mb-4"
                      />

                      <div class="d-flex align-start justify-space-between ga-3 mb-4">
                        <div class="text-body-medium font-weight-medium">{{ t('settings_hub.printing.auto_print_on_send') }}</div>
                        <v-switch
                          v-model="printingForm.labels.auto_print"
                          :disabled="!canEdit || saving"
                          color="primary"
                          hide-details
                          density="compact"
                        />
                      </div>

                      <v-select
                        :model-value="printerAssignmentValue"
                        :items="printerAssignmentOptions"
                        item-title="title"
                        item-value="value"
                        item-props="props"
                        :label="t('settings_hub.printing.printer_assignment')"
                        disabled
                        variant="outlined"
                        density="compact"
                        rounded="lg"
                        hide-details
                        class="mb-4"
                        style="max-width: 340px"
                      />

                      <v-btn
                        variant="tonal"
                        rounded="lg"
                        prepend-icon="mdi-printer-check"
                        :loading="testPrintingRole === 'labels'"
                        @click="testPrintRole('labels')"
                      >
                        {{ t('settings_hub.printing.test_print') }}
                      </v-btn>
                    </template>
                  </v-expansion-panel-text>
                </v-expansion-panel>
              </template>
            </v-expansion-panels>
          </template>
        </v-card>

        <!-- ── Customer display (per branch) ──────────────────────────── -->
        <v-card v-else rounded="lg" class="pa-6">
          <v-alert
            v-if="!canEdit"
            type="info"
            variant="tonal"
            density="compact"
            rounded="lg"
            class="mb-5"
            :text="t('settings_hub.owner_only')"
          />

          <div class="d-flex align-start justify-space-between ga-3 mb-5">
            <div class="flex-grow-1" style="min-width: 0">
              <div class="text-body-medium font-weight-medium">
                {{ t('settings_hub.customer_display.enabled') }}
              </div>
              <div class="text-body-small text-medium-emphasis">
                {{ t('settings_hub.customer_display.enabled_hint') }}
              </div>
            </div>
            <v-switch
              v-model="cdForm.enabled"
              :disabled="!canEdit || saving"
              color="primary"
              hide-details
              density="compact"
              class="flex-shrink-0 mt-1"
            />
          </div>

          <v-divider class="mb-5" />

          <div class="text-body-medium font-weight-bold mb-3">
            {{ t('settings_hub.customer_display.posters_title') }}
          </div>
          <div class="d-flex flex-wrap ga-3 mb-2">
            <div
              v-for="(url, i) in cdForm.posters"
              :key="'saved-' + i"
              class="cd-poster-thumb"
            >
              <img :src="url" />
              <v-btn
                v-if="canEdit"
                icon="mdi-close"
                size="x-small"
                variant="flat"
                color="error"
                class="cd-poster-thumb__remove"
                @click="removeSavedPoster(i)"
              />
            </div>
            <div
              v-for="(preview, i) in cdPosterPreviews"
              :key="'new-' + i"
              class="cd-poster-thumb"
            >
              <img v-if="preview" :src="preview" />
              <v-progress-circular v-else indeterminate size="20" width="2" color="teal" />
              <v-btn
                v-if="canEdit"
                icon="mdi-close"
                size="x-small"
                variant="flat"
                color="error"
                class="cd-poster-thumb__remove"
                @click="removeNewPoster(i)"
              />
            </div>
            <div
              v-if="canEdit"
              class="cd-poster-thumb cd-poster-thumb--add"
              @click="posterInputRef?.click()"
            >
              <v-icon icon="mdi-image-plus-outline" size="26" color="grey-lighten-1" />
            </div>
            <input
              ref="posterInputRef"
              type="file"
              accept="image/*"
              multiple
              class="d-none"
              @change="e => { addPosterFiles(e.target.files); e.target.value = '' }"
            />
          </div>
          <div class="text-body-small text-medium-emphasis mb-5">
            {{ t('settings_hub.customer_display.posters_hint') }}
          </div>

          <v-divider class="mb-5" />

          <v-row density="compact" class="mb-5">
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="cdForm.wifi_text"
                :label="t('settings_hub.customer_display.wifi_text')"
                :disabled="!canEdit || saving"
                variant="outlined"
                density="compact"
                rounded="lg"
                hide-details
                prepend-inner-icon="mdi-wifi"
              />
            </v-col>
            <v-col cols="12" sm="6">
              <v-select
                v-model="cdForm.thank_you_delay_seconds"
                :items="thankYouDelayOptions"
                :label="t('settings_hub.customer_display.thank_you_delay')"
                :disabled="!canEdit || saving"
                variant="outlined"
                density="compact"
                rounded="lg"
                hide-details
              />
            </v-col>
          </v-row>

          <v-divider class="mb-5" />

          <div class="text-body-medium font-weight-bold mb-1">
            {{ t('settings_hub.customer_display.qr_image') }}
          </div>
          <div class="text-body-small text-medium-emphasis mb-3">
            {{ t('settings_hub.customer_display.qr_image_hint') }}
          </div>
          <v-row density="compact" class="mb-5">
            <v-col cols="12" sm="4">
              <ProductImageUpload
                v-model:image-file="cdQrFile"
                v-model:image-preview="cdQrPreview"
                compact
                :title="t('settings_hub.customer_display.qr_image')"
              />
            </v-col>
          </v-row>

          <v-divider class="mb-5" />

          <div class="d-flex align-center justify-space-between flex-wrap ga-3 mb-3">
            <div class="text-body-medium font-weight-bold">
              {{ t('settings_hub.customer_display.paired_devices') }}
            </div>
            <div class="d-flex flex-wrap ga-2">
              <v-btn
                variant="tonal"
                color="teal"
                rounded="lg"
                size="small"
                class="text-none"
                prepend-icon="mdi-monitor-share"
                :disabled="!cdForm.enabled"
                @click="openCustomerDisplay"
              >
                {{ t('settings_hub.customer_display.open_display') }}
              </v-btn>
              <v-btn
                variant="tonal"
                rounded="lg"
                size="small"
                class="text-none"
                prepend-icon="mdi-tablet-cellphone"
                :disabled="!canEdit || !selectedBranch"
                @click="pairDialogOpen = true"
              >
                {{ t('settings_hub.customer_display.pair_tablet') }}
              </v-btn>
            </div>
          </div>
          <div v-if="!selectedBranch" class="text-body-small text-medium-emphasis">
            {{ t('settings_hub.customer_display.no_branch_hint') }}
          </div>
          <v-skeleton-loader v-else-if="loadingDevices" type="list-item-two-line" />
          <div
            v-else-if="!pairedDevices.length"
            class="text-body-small text-medium-emphasis"
          >
            {{ t('settings_hub.customer_display.no_devices') }}
          </div>
          <v-table v-else density="comfortable" class="border rounded-lg">
            <tbody>
              <tr v-for="device in pairedDevices" :key="device.id">
                <td class="py-2" style="min-width: 180px">
                  <v-text-field
                    v-if="renamingDeviceId === device.id"
                    v-model="renameDeviceInput"
                    density="compact"
                    variant="outlined"
                    rounded="lg"
                    hide-details
                    autofocus
                    @keyup.enter="confirmRenameDevice(device)"
                    @keyup.esc="renamingDeviceId = null"
                  />
                  <span v-else class="text-body-medium font-weight-medium">
                    {{ device.device_name }}
                  </span>
                </td>
                <td class="text-body-small text-medium-emphasis">
                  {{ t('settings_hub.customer_display.paired_at') }}
                  {{ formatPairedAt(device.paired_at) }}
                </td>
                <td class="text-right" style="white-space: nowrap">
                  <template v-if="renamingDeviceId === device.id">
                    <v-btn
                      icon="mdi-check"
                      size="small"
                      variant="text"
                      color="primary"
                      @click="confirmRenameDevice(device)"
                    />
                    <v-btn
                      icon="mdi-close"
                      size="small"
                      variant="text"
                      @click="renamingDeviceId = null"
                    />
                  </template>
                  <template v-else>
                    <v-btn
                      icon="mdi-pencil-outline"
                      size="small"
                      variant="text"
                      @click="startRenameDevice(device)"
                    />
                    <v-btn
                      icon="mdi-link-off"
                      size="small"
                      variant="text"
                      color="error"
                      @click="unpairDevice(device)"
                    />
                  </template>
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-card>

        <!-- ── One save bar for the whole page — Branches saves/deletes
             instantly through its own drawer instead, so this bar would be
             both dead and misleading there. ──────────────────────────────── -->
        <v-card
          v-if="section !== 'branches'"
          rounded="lg"
          class="pa-4 mt-4 d-flex flex-wrap align-center justify-space-between ga-3"
        >
          <span class="text-body-small text-medium-emphasis">
            {{ saveBarText }}
          </span>
          <div class="d-flex ga-2">
            <v-btn
              variant="text"
              class="text-none"
              :disabled="!dirty || saving"
              @click="discardAll"
            >
              {{ t('settings_hub.discard') }}
            </v-btn>
            <v-btn
              color="primary"
              variant="flat"
              class="text-none"
              :disabled="!dirty || saving"
              :loading="saving"
              @click="saveAll"
            >
              {{ t('settings_hub.save_changes') }}
            </v-btn>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- ── Unsaved-changes guard ───────────────────────────────────────── -->
    <v-dialog v-model="showLeaveConfirm" max-width="420" persistent>
      <v-card rounded="lg">
        <v-card-title>{{ t('settings_hub.unsaved_title') }}</v-card-title>
        <v-card-text>{{ t('settings_hub.unsaved_body') }}</v-card-text>
        <v-card-actions class="pa-4 pt-0">
          <v-spacer />
          <v-btn variant="text" class="text-none" @click="cancelLeave">
            {{ t('settings_hub.unsaved_stay') }}
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            class="text-none"
            @click="confirmLeave"
          >
            {{ t('settings_hub.unsaved_leave') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- ── Pair a customer-display tablet ─────────────────────────────── -->
    <v-dialog v-model="pairDialogOpen" max-width="360">
      <v-card rounded="lg">
        <v-card-title>{{ t('pos.customerDisplay.pairTablet') }}</v-card-title>
        <v-card-text>
          <v-text-field
            v-model="pairCode"
            :label="t('pos.customerDisplay.code')"
            variant="outlined"
            rounded="lg"
            maxlength="6"
            autofocus
          />
          <v-text-field
            v-model="pairDeviceName"
            :label="t('pos.customerDisplay.deviceName')"
            variant="outlined"
            rounded="lg"
            hide-details
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="pairDialogOpen = false">
            {{ t('btn.cancel') }}
          </v-btn>
          <v-btn
            color="primary"
            variant="flat"
            :loading="pairing"
            :disabled="pairCode.length !== 6"
            @click="claimPairing"
          >
            {{ t('pos.customerDisplay.pair') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>

<script setup>
  import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
  import { useDisplay } from 'vuetify'
  import { useAuthStore } from '@/stores/authStore'
  import { useBranchStore } from '@/stores/branchStore'
  import { useAppUtils } from '@/composables/useAppUtils'
  import { useReceipt, printTicketBrowser, printLabelBrowser } from '@/utils/printReceipt'
  import { getAllCategoriesApi } from '@/api/categoryService'
  import { useSettingsForm } from '@/composables/useSettingsForm'
  import { getTenantByIdApi, updateTenantProfileApi } from '@/api/tenantService'
  import { getLoyaltySettingsApi, updateLoyaltySettingsApi } from '@/api/loyaltySettingService'
  import { useQrCodeImage } from '@/composables/useQrCode'
  import { updateBranchApi } from '@/api/branchService'
  import {
    getCustomerDisplayDevicesApi,
    renameCustomerDisplayDeviceApi,
    unpairCustomerDisplayDeviceApi,
    claimCustomerDisplayPairingApi
  } from '@/api/customerDisplayService'
  import { useCustomerDisplayPublisher } from '@/composables/useCustomerDisplay'
  import Branch from '@/views/branches/Branch.vue'
  import ProductImageUpload from '@/components/products/ProductImageUpload.vue'
  import { AppToolbar } from '@nong-official-dev/core'

  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const { smAndDown } = useDisplay()
  const authStore = useAuthStore()
  const branchStore = useBranchStore()
  const { notif, confirm } = useAppUtils()
  const {
    print: printThermal,
    printTicket,
    checkConnection,
    error: printError,
    connectUsb,
    disconnectUsb,
    usbConnected,
    usbSupported,
    testPrintQz
  } = useReceipt()

  // Kitchen ticket workflow is only meaningful for food-category
  // tenants — mart/coffee-counter orders never get a kitchen ticket in
  // the first place (see CoffeePOSorderController/OrderController), so
  // the section would just be a confusing no-op toggle for them.
  const SECTION_KEYS = computed(() =>
    [
      { key: 'business', icon: 'mdi-store-cog-outline' },
      { key: 'currency', icon: 'mdi-currency-usd' },
      { key: 'branches', icon: 'mdi-source-branch' },
      { key: 'pos', icon: 'mdi-point-of-sale' },
      { key: 'cash_register', icon: 'mdi-cash-register' },
      authStore.isFood ? { key: 'kitchen', icon: 'mdi-chef-hat' } : null,
      // Printer connection + the customer receipt belong to every
      // business type (Mart prints receipts too) — only the Kitchen/Bar/
      // Cup label CARDS inside this section are gated to food-category
      // tenants (coffee-shop tenants are also business_types.category ===
      // 'food', so they see those too; Mart tenants never create kitchen
      // tickets at all — see CoffeePOSorderController/OrderController).
      { key: 'printing', icon: 'mdi-printer-check' },
      { key: 'customer_display', icon: 'mdi-monitor-share' }
    ].filter(Boolean)
  )
  // Its own route/query (?section=...) — linkable, survives a refresh.
  const section = computed({
    get: () =>
      SECTION_KEYS.value.some(s => s.key === route.query.section)
        ? route.query.section
        : 'business',
    set: val => router.push({ query: { ...route.query, section: val } })
  })

  const BRANCH_SCOPED_SECTIONS = ['kitchen', 'printing', 'customer_display']
  const headerSubtitle = computed(() => {
    if (!BRANCH_SCOPED_SECTIONS.includes(section.value)) return t('settings_hub.subtitle_all_branches')
    return selectedBranch.value
      ? t('settings_hub.subtitle_selected_branch', { branch: selectedBranch.value.name })
      : t('settings_hub.subtitle_no_branch')
  })

  const canEdit = computed(() => authStore.isOwner || authStore.isSuperAdmin)

  const formRef = ref(null)
  const saving = ref(false)
  const logoFile = ref(null)
  const logoPreview = ref(null)

  const DEFAULT_TENANT_FORM = {
    name: '',
    primary_color: '#6366f1',
    currency: 'USD',
    pos_settings: {
      order_types: ['dine_in', 'takeaway', 'delivery'],
      customer_selection: true,
      order_notes: true,
      payment_methods: ['cash', 'card', 'qr', 'pay_later'],
      default_payment_method: 'cash',
      table_payment_methods: ['cash', 'card'],
      default_table_payment_method: 'cash',
      khr_exchange_rate: 4100,
      khr_rounding: 100,
      show_mobile_menu_orders: true,
      show_mobile_menu_orders_tables: true,
      mobile_menu_order_sound: true,
      show_queue_number: true,
      show_cashier_name: true,
      show_order_type: true,
      print_customer_receipt: true,
      print_kitchen_ticket: false,
      cash_register_enabled: true
    }
  }

  // Loyalty's own earning-rule/notification settings live in a dedicated
  // loyalty_settings table/endpoint now (one row per tenant), not
  // tenant.pos_settings — LoyaltyObserver stopped reading
  // pos_settings.loyalty_points_per_order entirely once this table was
  // introduced, so that old field would otherwise just silently do nothing.
  const DEFAULT_LOYALTY_FORM = {
    enabled: true,
    earning_type: 'per_order',
    earning_rate: 1,
    notify_stamps_earned: true,
    notify_reward_ready: true,
    notify_reward_expiring: true,
    notify_birthday: true
  }
  const loyaltyForm = ref({ ...DEFAULT_LOYALTY_FORM })
  const loyaltyOriginal = ref({ ...DEFAULT_LOYALTY_FORM })

  const dirtyLoyalty = computed(
    () => JSON.stringify(loyaltyForm.value) !== JSON.stringify(loyaltyOriginal.value)
  )

  async function loadLoyaltySettings() {
    const res = await getLoyaltySettingsApi().catch(() => null)
    if (!res) return
    loyaltyForm.value = { ...DEFAULT_LOYALTY_FORM, ...res.data.data }
    loyaltyOriginal.value = { ...loyaltyForm.value }
  }

  // Built server-side (LoyaltySettingController@buildJoinUrl) — null until
  // a platform bot username is configured, since this tenant user has no
  // route to that superadmin-only setting to build the link itself.
  const joinQrPayload = computed(() => loyaltyForm.value.join_url ?? null)
  const { dataUrl: joinQrDataUrl } = useQrCodeImage(joinQrPayload)

  function printJoinQr() {
    if (!joinQrDataUrl.value) return
    const win = window.open('', '_blank', 'width=420,height=620')
    if (!win) return

    const escapeHtml = s => String(s ?? '').replace(/[&<>"']/g, c => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c])

    win.document.write(`<!doctype html><html><head><meta charset="utf-8">
<title>${escapeHtml(form.name)} — ${escapeHtml(t('settings_hub.pos_loyalty_join_qr_title'))}</title>
<style>
  body { font-family: Arial, sans-serif; text-align: center; padding: 32px 16px; }
  img { width: 280px; height: 280px; }
  h2 { margin: 16px 0 4px; }
  p { color: #555; font-size: 13px; }
</style>
</head><body>
  <h2>${escapeHtml(form.name)}</h2>
  <img src="${joinQrDataUrl.value}" />
  <p>${escapeHtml(t('settings_hub.pos_loyalty_join_qr_caption'))}</p>
</body></html>`)
    win.document.close()
    win.onload = () => {
      win.print()
      win.close()
    }
  }

  function downloadJoinQr() {
    if (!joinQrDataUrl.value) return
    const slug = (form.name || 'loyalty').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '')
    const link = document.createElement('a')
    link.href = joinQrDataUrl.value
    link.download = `${slug || 'loyalty'}-join-qr.png`
    link.click()
  }

  const loyaltyNotifyOptions = computed(() => [
    { key: 'notify_stamps_earned', label: t('settings_hub.pos_loyalty_notify_stamps_earned') },
    { key: 'notify_reward_ready', label: t('settings_hub.pos_loyalty_notify_reward_ready') },
    { key: 'notify_reward_expiring', label: t('settings_hub.pos_loyalty_notify_reward_expiring') },
    { key: 'notify_birthday', label: t('settings_hub.pos_loyalty_notify_birthday') }
  ])

  // ONE shared reactive form + original baseline for the whole page's
  // Business/Currency/POS fields — see composables/useSettingsForm.js.
  // Printer/logo have their own dirty tracking below since they save
  // through a different API call (per-branch vs. tenant profile).
  const {
    form,
    isDirty: dirtyTenant,
    load: loadTenantData,
    discard: discardTenant,
    commit: commitTenant
  } = useSettingsForm(DEFAULT_TENANT_FORM)

  const khrRoundingOptions = [
    { value: 100, title: '100 ៛' },
    { value: 500, title: '500 ៛' },
    { value: 1000, title: '1,000 ៛' }
  ]

  // Fixed sample amount — only here to demonstrate the rate/rounding math
  // live as the tenant edits it, same formula as the real receipt (see
  // utils/printReceipt.js).
  const CURRENCY_PREVIEW_USD = 12.35
  const currencyPreviewText = computed(() => {
    const rate =
      Number(form.pos_settings.khr_exchange_rate) > 0
        ? Number(form.pos_settings.khr_exchange_rate)
        : 4100
    const rounding =
      Number(form.pos_settings.khr_rounding) > 0
        ? Number(form.pos_settings.khr_rounding)
        : 100
    const khr = Math.round((CURRENCY_PREVIEW_USD * rate) / rounding) * rounding
    const usdText = `$${CURRENCY_PREVIEW_USD.toFixed(2)}`
    const khrText = `${new Intl.NumberFormat('en-US').format(khr)} ៛`
    return `${usdText} / ${khrText}`
  })

  // Built from t() — must stay reactive (computed, not a plain const) or the
  // labels/hints freeze in whatever language was active on first render and
  // never follow a later locale switch.
  const orderTypeOptions = computed(() => [
    {
      value: 'dine_in',
      label: t('pos.cart.order_type.dine_in'),
      hint: t('settings_hub.pos_order_type_hint_dine_in')
    },
    {
      value: 'takeaway',
      label: t('pos.cart.order_type.takeaway'),
      hint: t('settings_hub.pos_order_type_hint_takeaway')
    },
    {
      value: 'delivery',
      label: t('pos.cart.order_type.delivery'),
      hint: t('settings_hub.pos_order_type_hint_delivery')
    }
  ])

  function isOrderTypeEnabled(value) {
    return form.pos_settings.order_types.includes(value)
  }
  function toggleOrderType(value, enabled) {
    const list = form.pos_settings.order_types
    const idx = list.indexOf(value)
    if (enabled && idx === -1) list.push(value)
    if (!enabled && idx !== -1) list.splice(idx, 1)
  }

  const orderOptionOptions = computed(() => [
    {
      key: 'customer_selection',
      label: t('settings_hub.pos_customer_selection'),
      hint: t('settings_hub.pos_customer_selection_hint')
    },
    {
      key: 'order_notes',
      label: t('settings_hub.pos_order_notes'),
      hint: t('settings_hub.pos_order_notes_hint')
    }
  ])

  const orderManagementOptions = computed(() => [
    {
      key: 'show_mobile_menu_orders',
      label: t('settings_hub.pos_show_mobile_menu_orders'),
      hint: t('settings_hub.pos_show_mobile_menu_orders_hint')
    },
    {
      key: 'show_mobile_menu_orders_tables',
      label: t('settings_hub.pos_show_mobile_menu_orders_tables'),
      hint: t('settings_hub.pos_show_mobile_menu_orders_tables_hint')
    },
    {
      key: 'mobile_menu_order_sound',
      label: t('settings_hub.pos_mobile_menu_order_sound'),
      hint: t('settings_hub.pos_mobile_menu_order_sound_hint')
    }
  ])

  const printDocumentOptions = computed(() => [
    {
      key: 'print_customer_receipt',
      label: t('settings_hub.pos_print_customer_receipt'),
      hint: t('settings_hub.pos_print_customer_receipt_hint')
    },
    {
      key: 'print_kitchen_ticket',
      label: t('settings_hub.pos_print_kitchen_ticket'),
      hint: t('settings_hub.pos_print_kitchen_ticket_hint')
    }
  ])

  const receiptContentOptions = computed(() => [
    {
      key: 'show_queue_number',
      label: t('settings_hub.pos_show_queue_number'),
      hint: t('settings_hub.pos_show_queue_number_hint')
    },
    {
      key: 'show_cashier_name',
      label: t('settings_hub.pos_show_cashier_name'),
      hint: t('settings_hub.pos_show_cashier_name_hint')
    },
    {
      key: 'show_order_type',
      label: t('settings_hub.pos_show_order_type'),
      hint: t('settings_hub.pos_show_order_type_hint')
    }
  ])

  const paymentMethodOptions = computed(() => [
    { value: 'cash', label: t('pos.checkout.methods.cash') },
    { value: 'card', label: t('pos.checkout.methods.card') },
    { value: 'qr', label: t('pos.checkout.methods.qr') },
    { value: 'pay_later', label: t('pos.checkout.methods.pay_later') }
  ])

  // Shared checkbox-cell toggler for both payment_methods (Quick Sale
  // column) and table_payment_methods (Table bill column) — pay_later is
  // never toggleable for table_payment_methods (see template: "Not used").
  function toggleMethod(key, value, enabled) {
    const list = form.pos_settings[key]
    const idx = list.indexOf(value)
    if (enabled && idx === -1) list.push(value)
    if (!enabled && idx !== -1) list.splice(idx, 1)
  }

  // The default can only ever be one of the currently-enabled methods —
  // narrows the select's own options rather than letting the form save a
  // default that checkout would never actually offer.
  const enabledPaymentMethodOptions = computed(() =>
    paymentMethodOptions.value.filter(pm =>
      form.pos_settings.payment_methods.includes(pm.value)
    )
  )
  // Same option list as POS checkout above — a tenant may still want a
  // different subset/default enabled for settling a table's bill than for
  // ringing up a walk-in sale, so it's tracked as its own setting. pay_later
  // never applies to a table bill (see template: "Not used").
  const enabledTablePaymentMethodOptions = computed(() =>
    paymentMethodOptions.value.filter(
      pm =>
        pm.value !== 'pay_later' &&
        form.pos_settings.table_payment_methods.includes(pm.value)
    )
  )

  // Each column must keep at least one method ticked — gates the shared
  // Save button (see save bar below), not just a toast at save time.
  const posPaymentValid = computed(
    () =>
      form.pos_settings.payment_methods.length > 0 &&
      form.pos_settings.table_payment_methods.length > 0
  )

  // If the tenant unchecks whichever method is currently the default, fall
  // back to the first method still enabled instead of saving a default
  // that's no longer a valid choice.
  watch(
    () => form.pos_settings.payment_methods,
    methods => {
      if (!methods.includes(form.pos_settings.default_payment_method)) {
        form.pos_settings.default_payment_method = methods[0] ?? 'cash'
      }
    },
    { deep: true }
  )
  watch(
    () => form.pos_settings.table_payment_methods,
    methods => {
      if (!methods.includes(form.pos_settings.default_table_payment_method)) {
        form.pos_settings.default_table_payment_method = methods[0] ?? 'cash'
      }
    },
    { deep: true }
  )

  // ── Dirty tracking — ONE save bar covers every section ──────────────────
  // dirtyTenant comes from useSettingsForm() above (business/currency/pos —
  // all saved through one combined tenant-profile PUT). Printer and the
  // logo file save through a different call (per-branch), so they're
  // tracked separately but still fold into the same page-wide `dirty`.
  const dirtyLogo = computed(() => !!logoFile.value)
  const dirtyPrinter = computed(
    () => printerNameInput.value !== (selectedBranch.value?.printer_name ?? '')
  )
  const dirtyKitchen = computed(
    () =>
      kitchenTicketEnabledInput.value !== (selectedBranch.value?.kitchen_ticket_enabled ?? true) ||
      kitchenAutoServeHoursInput.value !== (selectedBranch.value?.kitchen_auto_serve_hours ?? 12)
  )
  const dirty = computed(
    () =>
      dirtyTenant.value ||
      dirtyLogo.value ||
      dirtyPrinter.value ||
      dirtyKitchen.value ||
      dirtyPrinting.value ||
      dirtyCustomerDisplay.value ||
      dirtyLoyalty.value
  )

  // Informational grouping of which section(s) actually changed — Save
  // below already only calls the tenant-profile API when dirtyTenant/
  // dirtyLogo is true and the branch API when dirtyPrinter/dirtyKitchen is
  // true; this is the same split surfaced at UI granularity.
  const dirtySections = computed(() => {
    const sections = []
    if (dirtyTenant.value || dirtyLogo.value)
      sections.push('business', 'currency', 'pos')
    if (dirtyPrinter.value) sections.push('printing')
    if (dirtyKitchen.value) sections.push('kitchen')
    if (dirtyPrinting.value) sections.push('printing')
    if (dirtyCustomerDisplay.value) sections.push('customer_display')
    if (dirtyLoyalty.value) sections.push('pos')
    return sections
  })

  const saveBarText = computed(() => {
    if (saving.value) return t('settings_hub.save_bar_saving')
    return dirty.value
      ? t('settings_hub.save_bar_dirty')
      : t('settings_hub.save_bar_clean')
  })

  async function loadTenant() {
    if (!authStore.tenant_id) return
    const res = await getTenantByIdApi(authStore.tenant_id).catch(() => null)
    const tenant = res?.data?.data?.tenant
    if (!tenant) {
      notif(t('settings_hub.load_failed'), { type: 'error' })
      return
    }
    logoPreview.value = tenant.logo_url ?? null
    logoFile.value = null

    // Never load an empty list — an empty column fails the "at least one
    // method" rule and blocks the shared Save button for every section, not
    // just this one, so a bad legacy value must self-heal here rather than
    // surface as a page-wide save lockout.
    const rawPaymentMethods = tenant.pos_settings?.payment_methods
    const loadedPaymentMethods = Array.isArray(rawPaymentMethods)
      ? rawPaymentMethods
      : DEFAULT_TENANT_FORM.pos_settings.payment_methods

    // pay_later never applies to a table bill — drop it even if stale data
    // has it from before this restriction existed (the old UI allowed
    // enabling it there). If that was the tenant's only ticked method, fall
    // back to cash instead of leaving the column empty.
    const rawTablePaymentMethods = tenant.pos_settings?.table_payment_methods
    const loadedTablePaymentMethods = (
      Array.isArray(rawTablePaymentMethods)
        ? rawTablePaymentMethods
        : DEFAULT_TENANT_FORM.pos_settings.table_payment_methods
    ).filter(v => v !== 'pay_later')

    // load() replaces form AND its original baseline atomically — no code
    // path can update one without the other, so a page-wide save lockout
    // like the one this composable replaced can't happen again.
    loadTenantData({
      name: tenant.name ?? '',
      primary_color: tenant.primary_color ?? DEFAULT_TENANT_FORM.primary_color,
      currency: tenant.currency ?? DEFAULT_TENANT_FORM.currency,
      pos_settings: {
        order_types:
          tenant.pos_settings?.order_types ??
          DEFAULT_TENANT_FORM.pos_settings.order_types,
        customer_selection: tenant.pos_settings?.customer_selection ?? true,
        order_notes: tenant.pos_settings?.order_notes ?? true,
        payment_methods: loadedPaymentMethods.length
          ? loadedPaymentMethods
          : ['cash'],
        default_payment_method:
          tenant.pos_settings?.default_payment_method ?? 'cash',
        table_payment_methods: loadedTablePaymentMethods.length
          ? loadedTablePaymentMethods
          : ['cash'],
        default_table_payment_method:
          tenant.pos_settings?.default_table_payment_method ?? 'cash',
        khr_exchange_rate: tenant.pos_settings?.khr_exchange_rate ?? 4100,
        khr_rounding: tenant.pos_settings?.khr_rounding ?? 100,
        show_mobile_menu_orders:
          tenant.pos_settings?.show_mobile_menu_orders !== false,
        show_mobile_menu_orders_tables:
          tenant.pos_settings?.show_mobile_menu_orders_tables !== false,
        mobile_menu_order_sound:
          tenant.pos_settings?.mobile_menu_order_sound !== false,
        show_queue_number: tenant.pos_settings?.show_queue_number !== false,
        show_cashier_name: tenant.pos_settings?.show_cashier_name !== false,
        show_order_type: tenant.pos_settings?.show_order_type !== false,
        print_customer_receipt: tenant.pos_settings?.print_customer_receipt !== false,
        print_kitchen_ticket: tenant.pos_settings?.print_kitchen_ticket === true,
        cash_register_enabled: tenant.pos_settings?.cash_register_enabled !== false
      }
    })
  }

  function discardAll() {
    discardTenant()
    logoFile.value = null
    printerNameInput.value = selectedBranch.value?.printer_name ?? ''
    kitchenTicketEnabledInput.value = selectedBranch.value?.kitchen_ticket_enabled ?? true
    kitchenAutoServeHoursInput.value = selectedBranch.value?.kitchen_auto_serve_hours ?? 12
    printingForm.value = mergePrintingSettings(printingOriginal.value)
    cdForm.value = { ...cdOriginal.value, posters: [...cdOriginal.value.posters] }
    cdPosterFiles.value = []
    cdPosterPreviews.value = []
    cdQrFile.value = null
    cdQrPreview.value = cdForm.value.merchant_qr_image_url
    loyaltyForm.value = { ...loyaltyOriginal.value }
  }

  // Sections render via v-if/v-else-if — only the currently visible one has
  // a mounted <v-form>, so its :rules can't be trusted as the save gate once
  // a different section is on screen. Validate the plain data directly
  // instead, and jump to whichever section actually has the problem.
  function validateBeforeSave() {
    if (!form.name) {
      notif(t('validation.required'), { type: 'error' })
      section.value = 'business'
      return false
    }
    if (!(Number(form.pos_settings.khr_exchange_rate) > 0)) {
      notif(t('validation.required'), { type: 'error' })
      section.value = 'currency'
      return false
    }
    if (!posPaymentValid.value) {
      notif(t('settings_hub.payment_table.need_one_hint'), { type: 'error' })
      section.value = 'pos'
      return false
    }
    return true
  }

  async function saveAll() {
    if (!dirtySections.value.length) return
    if ((dirtyTenant.value || dirtyLogo.value) && !validateBeforeSave()) return

    saving.value = true
    try {
      if (dirtyTenant.value || dirtyLogo.value) {
        // No new logo picked → plain JSON, existing logo_url stays untouched
        // server-side. A new file → multipart, the file always wins over
        // whatever's already stored (see TenantController::updateProfile()).
        let body = { ...form }
        if (logoFile.value) {
          const fd = new FormData()
          fd.append('logo', logoFile.value)
          Object.entries(form).forEach(([key, value]) => {
            if (value === null || value === undefined) return
            fd.append(
              key,
              typeof value === 'object' ? JSON.stringify(value) : value
            )
          })
          body = fd
        }
        await updateTenantProfileApi(authStore.tenant_id, body)
        await authStore.fetchMe()
        commitTenant()
      }

      if ((dirtyPrinter.value || dirtyKitchen.value || dirtyPrinting.value) && selectedBranch.value) {
        await branchStore.updateBranch(selectedBranch.value.id, {
          // Explicit null, not undefined — undefined gets dropped from the
          // JSON body entirely, so clearing the field would silently leave
          // the old value untouched server-side instead of actually clearing it.
          printer_name: printerNameInput.value || null,
          kitchen_ticket_enabled: kitchenTicketEnabledInput.value,
          kitchen_auto_serve_hours: kitchenAutoServeHoursInput.value,
          printing_settings: printingForm.value
        })
        await branchStore.fetchBranches({ perPage: -1 })
        printingOriginal.value = mergePrintingSettings(printingForm.value)
      }

      if (dirtyCustomerDisplay.value && selectedBranch.value) {
        // Same multipart-when-a-file-is-attached pattern as the tenant
        // logo above — newly-picked poster files/a new QR image always
        // append onto (posters) or replace (QR) whatever's already stored
        // (see BranchController::update()). cdForm.posters here is only
        // ever the retained/reordered list of ALREADY-saved poster URLs —
        // new files travel separately as customer_display_poster_images[].
        let body = { customer_display_settings: cdForm.value }
        if (cdPosterFiles.value.length || cdQrFile.value) {
          const fd = new FormData()
          fd.append('customer_display_settings', JSON.stringify(cdForm.value))
          cdPosterFiles.value.forEach(f => fd.append('customer_display_poster_images[]', f))
          if (cdQrFile.value) fd.append('customer_display_qr_image', cdQrFile.value)
          body = fd
        }
        const res = await updateBranchApi(selectedBranch.value.id, body)
        await branchStore.fetchBranches({ perPage: -1 })

        // Re-baseline from what the server actually persisted (not just
        // cdForm as we sent it) — new poster uploads come back with fresh
        // URLs cdForm never had, and without this the dirty check keeps
        // comparing against the pre-save snapshot and the leave-guard
        // fires forever after a successful save.
        const saved = res?.data?.data?.customer_display_settings
        if (saved) {
          cdForm.value = { ...DEFAULT_CD_SETTINGS, ...saved, posters: [...(saved.posters ?? [])] }
          cdOriginal.value = { ...cdForm.value, posters: [...cdForm.value.posters] }
          cdPosterFiles.value = []
          cdPosterPreviews.value = []
          cdQrFile.value = null
          cdQrPreview.value = cdForm.value.merchant_qr_image_url
        }
      }

      if (dirtyLoyalty.value) {
        const res = await updateLoyaltySettingsApi(loyaltyForm.value)
        loyaltyForm.value = { ...DEFAULT_LOYALTY_FORM, ...res.data.data }
        loyaltyOriginal.value = { ...loyaltyForm.value }
      }

      notif(t('settings_hub.saved'), { type: 'success',width:410 })
    } catch (err) {
      notif(err?.response?.data?.message || t('settings_hub.save_failed'), {
        type: 'error'
      })
    } finally {
      saving.value = false
    }
  }

  // ── Leave guard — only fires for navigating OUT of Settings entirely;
  // switching ?section= stays on the same route record and never triggers
  // this. ─────────────────────────────────────────────────────────────────
  const showLeaveConfirm = ref(false)
  let pendingNext = null
  onBeforeRouteLeave((to, from, next) => {
    if (!dirty.value) {
      next()
      return
    }
    pendingNext = next
    showLeaveConfirm.value = true
  })
  function confirmLeave() {
    showLeaveConfirm.value = false
    pendingNext?.(true)
  }
  function cancelLeave() {
    showLeaveConfirm.value = false
    pendingNext?.(false)
  }

  const currencyOptions = computed(() => [
    { value: 'USD', label: t('tenant_create.currency.usd') },
    { value: 'KHR', label: t('tenant_create.currency.khr') },
    { value: 'EUR', label: t('tenant_create.currency.eur') },
    { value: 'GBP', label: t('tenant_create.currency.gbp') },
    { value: 'SGD', label: t('tenant_create.currency.sgd') },
    { value: 'MYR', label: t('tenant_create.currency.myr') }
  ])

  // ── Printer section ──────────────────────────────────────────────────────
  // Which branch's printer/kitchen/customer-display settings are shown here
  // now just follows the app's single branch switcher (sidebar/app bar),
  // not a page-local picker — see authStore.activeBranchId /
  // ShopBranchSwitcher.vue.
  const selectedBranch = computed(
    () =>
      branchStore.branches.find(b => b.id === authStore.activeBranchId) ??
      branchStore.branches[0] ??
      null
  )

  // Switching the active branch elsewhere in the app while anything on this
  // page is unsaved would otherwise leave stale inputs silently out of sync
  // with the new branch — discard them and say so, rather than trying to
  // block/revert a switcher this page no longer owns.
  watch(
    () => authStore.activeBranchId,
    (val, oldVal) => {
      if (val === oldVal || oldVal == null) return
      if (dirty.value) {
        discardAll()
        notif(t('settings_hub.branch_switch_discarded'), { type: 'warning',width: 600 })
      }
    }
  )

  // connectionStatus: null (never checked) | 'connected' | 'disconnected'
  const connectionStatus = ref(null)
  const checking = ref(false)
  const testPrinting = ref(false)
  const testingQzEncoding = ref(false)
  const printerNameInput = ref('')

  // Reload the input (and drop any stale check result) whenever the
  // selected branch changes or its printer_name is updated elsewhere.
  watch(
    () => selectedBranch.value?.printer_name,
    val => {
      printerNameInput.value = val ?? ''
      connectionStatus.value = null
    },
    { immediate: true }
  )

  // Defaults to true (matches the column's DB default) — a branch that
  // hasn't explicitly set this yet keeps today's behavior unchanged.
  const kitchenTicketEnabledInput = ref(true)
  watch(
    () => selectedBranch.value?.kitchen_ticket_enabled,
    val => {
      kitchenTicketEnabledInput.value = val ?? true
    },
    { immediate: true }
  )

  // How long a forgotten kitchen ticket sits before AutoServeStaleKitchenTickets
  // (hourly scheduled job) marks its order served on its own — defaults to
  // 12, matching the column's DB default.
  const autoServeHoursOptions = [1, 2, 4, 6, 8, 12, 24, 48, 72].map(n => ({
    value: n,
    title: n === 1 ? '1h' : `${n}h`
  }))
  const kitchenAutoServeHoursInput = ref(12)
  watch(
    () => selectedBranch.value?.kitchen_auto_serve_hours,
    val => {
      kitchenAutoServeHoursInput.value = val ?? 12
    },
    { immediate: true }
  )

  // ── Printing roles section (per branch) ─────────────────────────────────
  // Mirrors Branch::DEFAULT_PRINTING_SETTINGS on the backend — kept in sync
  // by hand since this is plain JS, not shared code.
  const DEFAULT_PRINTING_SETTINGS = {
    receipt: {
      auto_print_after_payment: true,
      copies: 1,
      paper_size: '80mm',
      show_logo: true,
      footer_text_en: '',
      footer_text_km: ''
    },
    kitchen: { enabled: false, category_ids: [], auto_print: true, copies: 1, paper_size: '80mm' },
    bar: { enabled: false, category_ids: [], auto_print: true, copies: 1, paper_size: '80mm' },
    labels: { enabled: false, category_ids: [], label_size: '40x30', auto_print: true }
  }
  const paperSizeOptions = ['80mm', '58mm']
  const labelSizeOptions = [
    { value: '40x30', title: '40 × 30mm' },
    { value: '50x30', title: '50 × 30mm' },
    { value: '58x40', title: '58 × 40mm' }
  ]
  // Only one real choice today — a per-role network printer is a later
  // feature (see Settings > Printing's info note); the disabled option
  // keeps the screen's shape ready for it without any code change then.
  const printerAssignmentValue = 'browser'
  const printerAssignmentOptions = computed(() => [
    { value: 'browser', title: t('settings_hub.printing.printer_browser') },
    { value: 'network', title: t('settings_hub.printing.printer_network_soon'), props: { disabled: true } }
  ])

  // category_ids needs its own [...] copy on both sides per role, same
  // reasoning as cdForm.posters below — otherwise printingForm and
  // printingOriginal would share the same array reference and editing one
  // would silently mutate the other, hiding real edits from the dirty check.
  function mergePrintingSettings(settings) {
    const s = settings ?? {}
    return {
      receipt: { ...DEFAULT_PRINTING_SETTINGS.receipt, ...(s.receipt ?? {}) },
      kitchen: {
        ...DEFAULT_PRINTING_SETTINGS.kitchen,
        ...(s.kitchen ?? {}),
        category_ids: [...(s.kitchen?.category_ids ?? [])]
      },
      bar: {
        ...DEFAULT_PRINTING_SETTINGS.bar,
        ...(s.bar ?? {}),
        category_ids: [...(s.bar?.category_ids ?? [])]
      },
      labels: {
        ...DEFAULT_PRINTING_SETTINGS.labels,
        ...(s.labels ?? {}),
        category_ids: [...(s.labels?.category_ids ?? [])]
      }
    }
  }

  const printingForm = ref(mergePrintingSettings(null))
  const printingOriginal = ref(mergePrintingSettings(null))
  watch(
    () => selectedBranch.value?.id,
    () => {
      printingForm.value = mergePrintingSettings(selectedBranch.value?.printing_settings)
      printingOriginal.value = mergePrintingSettings(selectedBranch.value?.printing_settings)
    },
    { immediate: true }
  )
  const dirtyPrinting = computed(
    () => JSON.stringify(printingForm.value) !== JSON.stringify(printingOriginal.value)
  )

  const settingsCategories = ref([])
  async function loadSettingsCategories() {
    const { data } = await getAllCategoriesApi({ perPage: -1 }).catch(() => ({ data: { data: [] } }))
    settingsCategories.value = data.data ?? []
  }
  const categoryOptions = computed(() =>
    settingsCategories.value.map(c => ({ id: c.id, name: c.name }))
  )
  // Test case: "A category assigned to both kitchen and bar -> warning" —
  // checked here (not blocked), since the user's spec is "warn", not
  // "prevent"; the actual print-time resolution (Phase 3) still has to
  // pick one role for an overlapping category, so this alert is the only
  // thing stopping that ambiguity from going unnoticed.
  const categoryOverlapNames = computed(() => {
    const kitchenIds = new Set(printingForm.value.kitchen.category_ids)
    const overlapIds = printingForm.value.bar.category_ids.filter(id => kitchenIds.has(id))
    if (!overlapIds.length) return []
    const byId = new Map(settingsCategories.value.map(c => [c.id, c.name]))
    return overlapIds.map(id => byId.get(id) ?? id)
  })

  const testPrintingRole = ref(null)

  // Same order_ticket shape CoffeePOSorderController::buildOrderTicket()
  // sends — a couple of sample items with customizations/qty so the
  // Kitchen/Bar/Cup-label test print actually exercises the real
  // templates (options line, qty-per-label splitting), not a placeholder.
  function buildSampleTicket() {
    return {
      order_number: 'TEST-PRINT',
      queue_number_display: '#99',
      order_type: 'takeaway',
      table_number: null,
      branch_name: selectedBranch.value?.name ?? '-',
      time: new Date().toLocaleTimeString(),
      date: new Date().toLocaleDateString(),
      notes: null,
      items: [
        {
          name: t('settings_hub.printer.test_item'),
          quantity: 2,
          customizations: [
            { label: 'Size', value: 'L' },
            { label: 'Sugar', value: '50%' }
          ],
          note: null
        }
      ]
    }
  }

  // Receipt already has a real template — reuses sendTestPrint()'s
  // existing thermal-or-browser path. Kitchen/Bar go through the same
  // WebUSB -> QZ -> browser auto-detect as a real printed ticket. Cup
  // labels are browser-only (see buildLabelHtml()'s comment on why).
  async function testPrintRole(role) {
    testPrintingRole.value = role
    try {
      if (role === 'receipt') {
        await sendTestPrint()
        return
      }
      const ticket = buildSampleTicket()
      if (role === 'labels') {
        await printLabelBrowser(ticket, printingForm.value.labels.label_size)
      } else {
        const ok = await printTicket(ticket, selectedBranch.value?.printer_name, role)
        if (!ok) await printTicketBrowser(ticket, role)
      }
      notif(t('settings_hub.printing.test_print_sent'), { type: 'success' })
    } finally {
      testPrintingRole.value = null
    }
  }

  // ── Customer display section (per branch, like Printer above) ──────────
  const DEFAULT_CD_SETTINGS = {
    enabled: false,
    posters: [],
    wifi_text: null,
    thank_you_delay_seconds: 10,
    merchant_qr_image_url: null
  }
  const cdForm = ref({ ...DEFAULT_CD_SETTINGS, posters: [] })
  const cdOriginal = ref({ ...DEFAULT_CD_SETTINGS, posters: [] })
  // Newly-picked poster files (not yet uploaded) — kept separate from
  // cdForm.posters (which only ever holds already-saved URLs the tenant can
  // reorder/remove) since a File can't round-trip through JSON.stringify
  // for the dirty-check below. Preview slots are pre-allocated at a fixed
  // index so an out-of-order FileReader resolution never scrambles which
  // thumbnail belongs to which file.
  const cdPosterFiles = ref([])
  const cdPosterPreviews = ref([])
  const posterInputRef = ref(null)
  const cdQrFile = ref(null)
  const cdQrPreview = ref(null)
  const pairedDevices = ref([])
  const loadingDevices = ref(false)
  const renamingDeviceId = ref(null)
  const renameDeviceInput = ref('')

  const thankYouDelayOptions = [
    { value: 5, title: '5s' },
    { value: 10, title: '10s' },
    { value: 15, title: '15s' }
  ]

  function addPosterFiles(fileList) {
    const files = Array.from(fileList || [])
    for (const f of files) {
      if (f.size > 5 * 1024 * 1024) {
        notif(t('products.image.tooLarge'), { type: 'error', color: 'error' })
        continue
      }
      const idx = cdPosterFiles.value.length
      cdPosterFiles.value.push(f)
      cdPosterPreviews.value.push(null)
      const reader = new FileReader()
      reader.onload = () => {
        cdPosterPreviews.value[idx] = reader.result
      }
      reader.readAsDataURL(f)
    }
  }

  function removeSavedPoster(index) {
    cdForm.value.posters.splice(index, 1)
  }

  function removeNewPoster(index) {
    cdPosterFiles.value.splice(index, 1)
    cdPosterPreviews.value.splice(index, 1)
  }

  function formatPairedAt(iso) {
    if (!iso) return ''
    return new Date(iso).toLocaleDateString()
  }

  async function fetchPairedDevices() {
    if (!selectedBranch.value) {
      pairedDevices.value = []
      return
    }
    loadingDevices.value = true
    try {
      const { data } = await getCustomerDisplayDevicesApi(selectedBranch.value.id)
      pairedDevices.value = data.data
    } catch {
      pairedDevices.value = []
    } finally {
      loadingDevices.value = false
    }
  }

  function startRenameDevice(device) {
    renamingDeviceId.value = device.id
    renameDeviceInput.value = device.device_name
  }

  async function confirmRenameDevice(device) {
    const name = renameDeviceInput.value.trim()
    if (!name) return
    try {
      await renameCustomerDisplayDeviceApi(device.id, name)
      device.device_name = name
      renamingDeviceId.value = null
    } catch {
      notif(t('settings_hub.customer_display.rename_failed'), { type: 'error' })
    }
  }

  function unpairDevice(device) {
    confirm({
      title: t('settings_hub.customer_display.unpair_title'),
      message: t('settings_hub.customer_display.unpair_body', { name: device.device_name }),
      options: { type: 'warning' },
      agree: async () => {
        try {
          await unpairCustomerDisplayDeviceApi(device.id)
          pairedDevices.value = pairedDevices.value.filter(d => d.id !== device.id)
        } catch {
          notif(t('settings_hub.customer_display.unpair_failed'), { type: 'error' })
        }
      }
    })
  }

  // ── Open display / pair tablet — moved here from the POS toolbar since
  // they're setup actions done rarely, not something staff reach for mid-
  // order. pairDevice() only writes {deviceId} to localStorage keyed by
  // branch id, so it works fine from a publisher instance created here
  // rather than the one FoodPos/RetailPos keep alive during a live order.
  const activeBranchIdRef = computed(() => authStore.activeBranchId)
  const customerDisplay = useCustomerDisplayPublisher(activeBranchIdRef)
  const pairDialogOpen = ref(false)
  const pairCode = ref('')
  const pairDeviceName = ref('')
  const pairing = ref(false)

  function openCustomerDisplay() {
    window.open('/customer-display', '_blank', 'noopener')
  }

  async function claimPairing() {
    if (!selectedBranch.value) return
    pairing.value = true
    try {
      const { data } = await claimCustomerDisplayPairingApi(
        pairCode.value,
        pairDeviceName.value || 'Customer display',
        selectedBranch.value.id
      )
      customerDisplay.pairDevice(data.data.id)
      notif(t('pos.customerDisplay.paired'), { type: 'success' })
      pairDialogOpen.value = false
      pairCode.value = ''
      pairDeviceName.value = ''
      fetchPairedDevices()
    } catch (err) {
      notif(
        err.response?.data?.errors?.code?.[0] ??
          err.response?.data?.message ??
          t('pos.customerDisplay.pairFailed'),
        { type: 'error' }
      )
    } finally {
      pairing.value = false
    }
  }

  // Reload the form (and paired devices list) whenever the selected branch
  // changes or its settings are updated elsewhere — same pattern as the
  // printer_name watcher above.
  watch(
    () => selectedBranch.value?.id,
    () => {
      const settings = selectedBranch.value?.customer_display_settings ?? {}
      // posters needs its own [...] copy on BOTH sides — a bare {...settings}
      // spread only shallow-copies, so cdForm.posters and cdOriginal.posters
      // would otherwise be the SAME array reference and a later
      // cdForm.posters.splice() (removing a poster) would silently mutate
      // cdOriginal too, permanently hiding that edit from the dirty check.
      cdForm.value = { ...DEFAULT_CD_SETTINGS, ...settings, posters: [...(settings.posters ?? [])] }
      cdOriginal.value = { ...cdForm.value, posters: [...cdForm.value.posters] }
      cdPosterFiles.value = []
      cdPosterPreviews.value = []
      cdQrFile.value = null
      cdQrPreview.value = cdForm.value.merchant_qr_image_url
      fetchPairedDevices()
    },
    { immediate: true }
  )

  const dirtyCustomerDisplay = computed(
    () =>
      !!cdPosterFiles.value.length ||
      !!cdQrFile.value ||
      JSON.stringify(cdForm.value) !== JSON.stringify(cdOriginal.value)
  )

  const connectingUsb = ref(false)

  // Opens the browser's own device picker (navigator.usb.requestDevice) —
  // the only way to grant this origin permission to talk to the printer.
  // Once granted it's remembered by the browser, so future visits silently
  // reconnect via checkConnection()/print() without this prompt again.
  async function onConnectUsb() {
    connectingUsb.value = true
    try {
      const ok = await connectUsb()
      connectionStatus.value = ok ? 'connected' : 'disconnected'
      if (ok) {
        notif(t('settings_hub.printer.usb_connected'), { type: 'success' })
      } else {
        // Surface the real browser/USB error (e.g. "Access denied", "Unable
        // to claim interface", "No device selected") instead of only a
        // generic message — this is what actually tells you whether it's a
        // Windows driver conflict, a cancelled picker, or something else.
        notif(
          t('settings_hub.printer.usb_connect_failed', {
            reason: printError.value ?? '—'
          }),
          { type: 'error' }
        )
      }
    } finally {
      connectingUsb.value = false
    }
  }

  function onDisconnectUsb() {
    disconnectUsb()
    connectionStatus.value = null
  }

  const statusColor = computed(() =>
    connectionStatus.value === 'connected'
      ? 'success'
      : connectionStatus.value === 'disconnected'
        ? 'error'
        : 'grey'
  )
  const statusIcon = computed(() =>
    connectionStatus.value === 'connected'
      ? 'mdi-check-circle'
      : connectionStatus.value === 'disconnected'
        ? 'mdi-close-circle'
        : 'mdi-help-circle-outline'
  )
  const statusLabel = computed(() =>
    connectionStatus.value === 'connected'
      ? t('settings_hub.printer.status.connected')
      : connectionStatus.value === 'disconnected'
        ? t('settings_hub.printer.status.disconnected')
        : t('settings_hub.printer.status.unknown')
  )

  async function runCheckConnection() {
    checking.value = true
    try {
      const result = await checkConnection(selectedBranch.value?.printer_name)
      connectionStatus.value = result.connected ? 'connected' : 'disconnected'
    } finally {
      checking.value = false
    }
  }

  function buildTestReceipt() {
    return {
      order_number: 'TEST-PRINT',
      branch_name: selectedBranch.value?.name ?? '-',
      branch_address: selectedBranch.value?.address_line1 ?? null,
      branch_phone: selectedBranch.value?.phone ?? null,
      date: new Date().toLocaleString(),
      items: [
        {
          name: t('settings_hub.printer.test_item'),
          unit: null,
          qty: 1,
          unit_price: 0,
          total_price: 0
        }
      ],
      subtotal: 0,
      discount: 0,
      tax: 0,
      service_charge: 0,
      total: 0,
      payment_method: null
    }
  }

  // Calls the real print path directly (not the POS/Table-modal wrappers,
  // which silently fall back to the browser print dialog on failure) so a
  // failure here is an honest signal, not a popup that looks like success.
  async function sendTestPrint() {
    testPrinting.value = true
    try {
      const ok = await printThermal(
        buildTestReceipt(),
        selectedBranch.value?.printer_name
      )
      notif(
        ok
          ? t('settings_hub.printer.test_print_sent')
          : t('settings_hub.printer.test_print_failed', {
              reason: printError.value ?? ''
            }),
        { type: ok ? 'success' : 'error' }
      )
      connectionStatus.value = ok ? 'connected' : 'disconnected'
    } finally {
      testPrinting.value = false
    }
  }

  // QZ-Tray-only diagnostic — isolates whether plain ASCII raw-command
  // text and Khmer-as-image both render correctly through QZ specifically
  // (separate from sendTestPrint()'s full receipt, which already goes
  // through the real whole-receipt-as-image fix).
  async function sendTestPrintQzEncoding() {
    if (!selectedBranch.value?.printer_name) return
    testingQzEncoding.value = true
    try {
      await testPrintQz(selectedBranch.value.printer_name)
      notif(t('settings_hub.printer.test_print_sent'), { type: 'success' })
    } catch (err) {
      notif(
        t('settings_hub.printer.test_print_failed', {
          reason: err?.message ?? ''
        }),
        { type: 'error' }
      )
    } finally {
      testingQzEncoding.value = false
    }
  }

  // Vue Router's onBeforeRouteLeave guard only covers in-app navigation —
  // closing the tab or hitting browser refresh bypasses it entirely, so
  // unsaved changes need the native beforeunload prompt too.
  function handleBeforeUnload(e) {
    if (!dirty.value) return
    e.preventDefault()
    e.returnValue = ''
  }

  onMounted(() => {
    window.addEventListener('beforeunload', handleBeforeUnload)
    loadTenant()
    loadLoyaltySettings()
    loadSettingsCategories()
    if (!branchStore.branches.length) branchStore.fetchBranches({ perPage: -1 })
  })
  onUnmounted(() => {
    window.removeEventListener('beforeunload', handleBeforeUnload)
  })
</script>

<style scoped>
.cd-poster-thumb {
  position: relative;
  width: 80px;
  height: 80px;
  border-radius: 12px;
  overflow: hidden;
  background: rgba(0, 0, 0, 0.04);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.cd-poster-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.cd-poster-thumb__remove {
  position: absolute;
  top: 2px;
  right: 2px;
}

.cd-poster-thumb--add {
  border: 2px dashed rgba(0, 0, 0, 0.14);
  cursor: pointer;
  transition: all 0.2s ease;
}

.cd-poster-thumb--add:hover {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.03);
}
</style>
