<template>
  <v-container fluid class="pa-0">
    <AppToolbar
      :title="t('orders_admin.title')"
      :subtitle="t('orders_admin.subtitle')"
    />

    <v-row density="compact" class="mb-4">
      <v-col cols="6" sm="4">
        <v-card rounded="lg" border elevation="0" class="pa-4">
          <div class="text-body-small text-medium-emphasis">
            {{ t('orders_admin.stats.total_orders') }}
          </div>
          <div class="text-title-large font-weight-bold">{{ stats?.total_orders ?? '—' }}</div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="4">
        <v-card rounded="lg" border elevation="0" class="pa-4">
          <div class="text-body-small text-medium-emphasis">
            {{ t('orders_admin.stats.total_revenue') }}
          </div>
          <div class="text-title-large font-weight-bold">
            {{ stats ? format(stats.total_revenue) : '—' }}
          </div>
        </v-card>
      </v-col>
      <v-col cols="12" sm="4">
        <v-card rounded="lg" border elevation="0" class="pa-4">
          <div class="text-body-small text-medium-emphasis">
            {{ t('orders_admin.stats.avg_order') }}
          </div>
          <div class="text-title-large font-weight-bold">
            {{ stats?.total_orders ? format(stats.total_revenue / stats.total_orders) : '—' }}
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-card rounded="lg" elevation="0" border class="pa-4 mb-4">
      <v-row density="compact" align="center">
        <v-col cols="12" sm="4" md="3">
          <v-select
            v-model="filters.branch_id"
            :items="branchOptions"
            item-title="name"
            item-value="id"
            :disabled="branchLocked"
            :label="t('orders_admin.filters.branch')"
            variant="outlined"
            rounded="lg"
            hide-details
            prepend-inner-icon="mdi-store-outline"
          />
        </v-col>
        <v-col cols="6" sm="4" md="2">
          <v-select
            v-model="filters.status"
            :items="statusOptions"
            item-title="label"
            item-value="value"
            :label="t('orders_admin.filters.status')"
            variant="outlined"
            rounded="lg"
            hide-details
            clearable
          />
        </v-col>
        <v-col cols="6" sm="4" md="2">
          <v-select
            v-model="filters.order_type"
            :items="orderTypeOptions"
            item-title="label"
            item-value="value"
            :label="t('orders_admin.filters.order_type')"
            variant="outlined"
            rounded="lg"
            hide-details
            clearable
          />
        </v-col>
        <v-col cols="12" sm="8" md="4">
          <v-menu v-model="rangeMenu" :close-on-content-click="false" location="bottom start">
            <template #activator="{ props: activatorProps }">
              <v-text-field
                v-bind="activatorProps"
                :model-value="rangeDisplayText"
                :label="t('orders_admin.filters.date_range')"
                :placeholder="t('reports.filter.pick_dates')"
                prepend-inner-icon="mdi-calendar-range"
                append-inner-icon="mdi-menu-down"
                readonly
                hide-details
                rounded="lg"
              />
            </template>
            <v-card rounded="lg" elevation="6">
              <v-date-range-picker v-model="pickerRange" independent-months>
                <template #footer>
                  <div class="d-flex align-center justify-space-between w-100 px-3 pb-3">
                    <span class="text-caption text-medium-emphasis">{{ rangeHint }}</span>
                    <div class="d-flex ga-2">
                      <v-btn size="small" variant="text" rounded="lg" @click="pickerRange = []">
                        {{ t('btn.reset') }}
                      </v-btn>
                      <v-btn
                        size="small"
                        color="primary"
                        variant="flat"
                        rounded="lg"
                        :disabled="pickerRange.length < 2"
                        @click="applyRange"
                      >
                        {{ t('btn.apply') }}
                      </v-btn>
                    </div>
                  </div>
                </template>
              </v-date-range-picker>
            </v-card>
          </v-menu>
        </v-col>
        <v-col cols="12" md="1" class="d-flex justify-end">
          <v-btn
            v-if="hasActiveFilters"
            icon="mdi-filter-remove-outline"
            variant="tonal"
            color="error"
            rounded="lg"
            :title="t('orders_admin.filters.clear')"
            @click="clearFilters"
          />
        </v-col>
      </v-row>
    </v-card>

    <v-card rounded="lg" elevation="0" border class="pa-4">
      <AppTable
        ref="tableRef"
        :headers="headers"
        :fetch-fn="fetchOrdersForTable"
        :filters="filters"
        :show-search="true"
        :item-label="t('orders_admin.title')"
      >
        <template #item.order_number="{ item }">
          <div class="text-body-medium font-weight-medium">
            {{ item.order_number }}
          </div>
          <div class="text-body-small text-medium-emphasis">
            {{ formatDateTime(item.created_at) }}
          </div>
        </template>

        <template #item.customer="{ item }">
          <span class="text-body-medium">
            {{ item.customer?.name ?? t('orders_admin.walk_in') }}
          </span>
        </template>

        <template #item.branch_name="{ item }">
          <span class="text-body-medium">{{ item.branch?.name ?? '—' }}</span>
        </template>

        <template #item.order_type="{ item }">
          <v-chip size="small" variant="tonal" rounded="lg" :color="typeColor(item.order_type)">
            <v-icon start size="12">{{ typeIcon(item.order_type) }}</v-icon>
            {{ t(`orders_admin.order_type.${item.order_type}`) }}
          </v-chip>
        </template>

        <template #item.items_count="{ item }">
          <span class="text-body-medium">{{ item.items?.length ?? 0 }}</span>
        </template>

        <template #item.total_amount="{ item }">
          <span class="text-body-medium font-weight-bold">
            {{ format(item.total_amount) }}
          </span>
        </template>

        <template #item.status="{ item }">
          <AppStatusChip :status="item.status" :map="statusMap" size="small" />
        </template>

        <template #item.payment_method="{ item }">
          <v-chip
            v-if="orderPaymentMethod(item)"
            size="small"
            variant="tonal"
            rounded="lg"
            :color="methodColor(orderPaymentMethod(item))"
          >
            <v-icon start size="12">{{ methodIcon(orderPaymentMethod(item)) }}</v-icon>
            {{ t(`reports.payment_method.${orderPaymentMethod(item)}`) }}
          </v-chip>
          <span v-else class="text-body-small text-medium-emphasis">—</span>
        </template>

        <template #item.actions="{ item }">
          <v-btn
            icon="mdi-eye-outline"
            size="small"
            variant="text"
            @click="viewOrder(item)"
          />
        </template>

        <template #no-data>
          <div class="text-center py-10">
            <v-icon
              icon="mdi-receipt-text-outline"
              size="48"
              color="grey-lighten-1"
              class="mb-2"
            />
            <p class="text-body-medium text-medium-emphasis">
              {{ t('orders_admin.empty') }}
            </p>
          </div>
        </template>
      </AppTable>
    </v-card>

    <AppDialog
      v-model="detailDialog"
      :title="detailOrder?.order_number ?? ''"
      :max-width="480"
      :loading="detailLoading"
    >
      <template v-if="detailOrder">
        <div class="d-flex justify-space-between text-body-medium mb-2">
          <span class="text-medium-emphasis">
            {{ t('orders_admin.detail.status') }}
          </span>
          <AppStatusChip
            :status="detailOrder.status"
            :map="statusMap"
            size="small"
          />
        </div>
        <div class="d-flex justify-space-between text-body-medium mb-2">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.order_type') }}</span>
          <v-chip size="small" variant="tonal" rounded="lg" :color="typeColor(detailOrder.order_type)">
            {{ t(`orders_admin.order_type.${detailOrder.order_type}`) }}
          </v-chip>
        </div>
        <div
          v-if="detailOrder.table"
          class="d-flex justify-space-between text-body-medium mb-2"
        >
          <span class="text-medium-emphasis">
            {{ t('orders_admin.detail.table') }}
          </span>
          <span>{{ detailOrder.table.number }}</span>
        </div>
        <div class="d-flex justify-space-between text-body-medium mb-2">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.customer') }}</span>
          <span>{{ detailOrder.customer?.name ?? t('orders_admin.walk_in') }}</span>
        </div>
        <div v-if="detailOrder.branch" class="d-flex justify-space-between text-body-medium mb-2">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.branch') }}</span>
          <span>{{ detailOrder.branch.name }}</span>
        </div>
        <div v-if="detailOrder.cashier" class="d-flex justify-space-between text-body-medium mb-2">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.cashier') }}</span>
          <span>{{ detailOrder.cashier }}</span>
        </div>
        <div class="d-flex justify-space-between text-body-medium mb-2">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.date') }}</span>
          <span>{{ formatDateTime(detailOrder.created_at) }}</span>
        </div>
        <v-divider class="my-2" />
        <div
          v-for="item in detailOrder.items"
          :key="item.id"
          class="mb-2"
        >
          <div class="d-flex justify-space-between text-body-medium">
            <span>{{ item.quantity }} × {{ item.product_name }}</span>
            <span class="font-weight-medium">
              {{ format(item.total_price) }}
            </span>
          </div>
          <div v-if="item.modifiers?.length" class="text-body-small text-medium-emphasis">
            {{ item.modifiers.map(m => m.name).join(', ') }}
          </div>
          <div v-if="item.notes" class="text-body-small text-info">
            {{ item.notes }}
          </div>
        </div>
        <v-divider class="my-2" />
        <div class="d-flex justify-space-between text-body-medium mb-1">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.subtotal') }}</span>
          <span>{{ format(detailOrder.subtotal) }}</span>
        </div>
        <div v-if="detailOrder.discount_amount > 0" class="d-flex justify-space-between text-body-medium mb-1">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.discount') }}</span>
          <span class="text-error">-{{ format(detailOrder.discount_amount) }}</span>
        </div>
        <div v-if="detailOrder.tax_amount > 0" class="d-flex justify-space-between text-body-medium mb-1">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.tax') }}</span>
          <span>{{ format(detailOrder.tax_amount) }}</span>
        </div>
        <div v-if="detailOrder.service_charge_amount > 0" class="d-flex justify-space-between text-body-medium mb-1">
          <span class="text-medium-emphasis">{{ t('orders_admin.detail.service_charge') }}</span>
          <span>{{ format(detailOrder.service_charge_amount) }}</span>
        </div>
        <v-divider class="my-2" />
        <div class="d-flex justify-space-between text-body-large font-weight-bold mb-2">
          <span>{{ t('orders_admin.detail.total') }}</span>
          <span>{{ format(detailOrder.total_amount) }}</span>
        </div>
        <template v-if="detailOrder.payment">
          <v-divider class="my-2" />
          <div class="d-flex justify-space-between text-body-medium mb-1">
            <span class="text-medium-emphasis">{{ t('orders_admin.detail.payment_method') }}</span>
            <v-chip size="small" variant="tonal" rounded="lg" :color="methodColor(detailOrder.payment.method)">
              {{ t(`reports.payment_method.${detailOrder.payment.method}`) }}
            </v-chip>
          </div>
          <div v-if="detailOrder.payment.cash_tendered" class="d-flex justify-space-between text-body-medium mb-1">
            <span class="text-medium-emphasis">{{ t('orders_admin.detail.cash_tendered') }}</span>
            <span>{{ format(detailOrder.payment.cash_tendered) }}</span>
          </div>
          <div v-if="detailOrder.payment.change_given" class="d-flex justify-space-between text-body-medium">
            <span class="text-medium-emphasis">{{ t('orders_admin.detail.change_given') }}</span>
            <span class="text-success">{{ format(detailOrder.payment.change_given) }}</span>
          </div>
        </template>
      </template>
      <template #actions="{ loading }">
        <v-btn
          variant="tonal"
          rounded="lg"
          :disabled="loading"
          @click="detailDialog = false"
        >
          {{ t('btn.close') }}
        </v-btn>
        <v-spacer />
        <v-menu v-if="detailOrder">
          <template #activator="{ props: menuProps }">
            <v-btn
              variant="tonal"
              rounded="lg"
              prepend-icon="mdi-printer-outline"
              :loading="!!reprintingRole"
              v-bind="menuProps"
            >
              {{ t('orders_admin.reprint.button') }}
            </v-btn>
          </template>
          <v-list density="compact">
            <v-list-item @click="reprintReceipt">
              <v-list-item-title>{{ t('orders_admin.reprint.receipt') }}</v-list-item-title>
            </v-list-item>
            <v-list-item @click="reprintRole('kitchen')">
              <v-list-item-title>{{ t('orders_admin.reprint.kitchen') }}</v-list-item-title>
            </v-list-item>
            <v-list-item @click="reprintRole('bar')">
              <v-list-item-title>{{ t('orders_admin.reprint.bar') }}</v-list-item-title>
            </v-list-item>
            <v-list-item @click="reprintRole('labels')">
              <v-list-item-title>{{ t('orders_admin.reprint.labels') }}</v-list-item-title>
            </v-list-item>
          </v-list>
        </v-menu>
        <v-btn
          v-if="detailOrder && !detailOrder.payment"
          color="primary"
          variant="flat"
          rounded="lg"
          prepend-icon="mdi-cash-check"
          @click="settleDialog = true"
        >
          {{ t('orders_admin.settle.action') }}
        </v-btn>
      </template>
    </AppDialog>

    <SettlePaymentDialog
      v-model="settleDialog"
      :order="detailOrder"
      @settled="onSettled"
    />
  </v-container>
</template>

<script setup>
  import { ref, reactive, computed, onMounted, onUnmounted, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { format as formatDate, parseISO } from 'date-fns'
  import {
    AppTable,
    AppStatusChip,
    AppDialog,
    AppToolbar
  } from '@nong-official-dev/core'
  import { useOrderStore } from '@/stores/orderStore'
  import { useAuthStore } from '@/stores/authStore'
  import { useBranchStore } from '@/stores/branchStore'
  import { getAllOrdersReportApi } from '@/api/orderService'
  import SettlePaymentDialog from '@/components/orders/SettlePaymentDialog.vue'
  import { useDate } from '@/composables/useDate'
  import { useCurrency } from '@/composables/useCurrency_v2.js'
  import { getEcho } from '@/utils/echo'
  import { playNewOrderSound } from '@/utils/playNewOrderSound'
  import { useAppUtils } from '@/composables/useAppUtils'
  import {
    useReceipt,
    printReceiptBrowser,
    printTicketBrowser,
    printLabelBrowser,
    splitTicketItemsByRole
  } from '@/utils/printReceipt'
  const { format } = useCurrency()
  const { notif } = useAppUtils()

  const { t } = useI18n()
  const orderStore = useOrderStore()
  const authStore = useAuthStore()
  const branchStore = useBranchStore()
  const { formatDateTime } = useDate()

  const tableRef = ref(null)
  const stats = ref(null)

  // Staff are pinned to their one branch and can't see any other branch's
  // orders — same access rule as ReportsFilterBar.vue. Owners get "All
  // branches" plus the full list; the backend (orderReport()) already
  // defaults to every branch the user can see when branch_ids is omitted.
  const branchLocked = computed(() => !!authStore.branch_id)
  const branchOptions = computed(() => {
    if (branchLocked.value) {
      const mine = branchStore.branches.find(b => b.id === authStore.branch_id)
      return mine ? [mine] : []
    }
    return [{ id: null, name: t('orders_admin.filters.all_branches') }, ...branchStore.branches]
  })

  const filters = reactive({
    status: null,
    order_type: null,
    branch_id: branchLocked.value ? authStore.branch_id : null,
    date_from: null,
    date_to: null
  })

  const hasActiveFilters = computed(() =>
    !!(filters.status || filters.order_type || filters.date_from || filters.date_to || (!branchLocked.value && filters.branch_id))
  )
  function clearFilters() {
    filters.status = null
    filters.order_type = null
    filters.date_from = null
    filters.date_to = null
    pickerRange.value = []
    if (!branchLocked.value) filters.branch_id = null
  }

  // Same date-range-picker convention as ReportsFilterBar.vue — pickerRange
  // is its own plain ref (not derived from filters.date_from/date_to) so an
  // in-progress 1-element selection never gets fed back into the picker as
  // a completed range; only Apply commits it to filters.date_from/date_to
  // (and triggers AppTable's refetch via its deep-watched `filters` prop).
  const rangeMenu = ref(false)
  const pickerRange = ref([])

  watch(rangeMenu, open => {
    if (!open) return
    pickerRange.value = filters.date_from && filters.date_to
      ? [parseISO(filters.date_from), parseISO(filters.date_to)]
      : []
  })

  const rangeHint = computed(() => {
    if (pickerRange.value.length === 0) return t('reports.filter.pick_start_date')
    if (pickerRange.value.length === 1) return t('reports.filter.pick_end_date')
    const first = pickerRange.value[0]
    const last = pickerRange.value[pickerRange.value.length - 1]
    return `${formatDate(first, 'dd/MM/yyyy')} - ${formatDate(last, 'dd/MM/yyyy')}`
  })

  function applyRange() {
    if (pickerRange.value.length < 2) return
    filters.date_from = formatDate(pickerRange.value[0], 'yyyy-MM-dd')
    filters.date_to = formatDate(pickerRange.value[pickerRange.value.length - 1], 'yyyy-MM-dd')
    rangeMenu.value = false
  }

  const rangeDisplayText = computed(() =>
    filters.date_from && filters.date_to
      ? `${formatDate(parseISO(filters.date_from), 'dd/MM/yyyy')} - ${formatDate(parseISO(filters.date_to), 'dd/MM/yyyy')}`
      : ''
  )

  const statusOptions = [
    'draft',
    'pending',
    'confirmed',
    'preparing',
    'ready',
    'served',
    'completed',
    'cancelled',
    'refunded'
  ].map(value => ({ value, label: t(`orders_admin.status.${value}`) }))

  const orderTypeOptions = ['dine_in', 'takeaway', 'delivery', 'online'].map(
    value => ({
      value,
      label: t(`orders_admin.order_type.${value}`)
    })
  )

  const statusMap = {
    draft: { color: 'grey', label: t('orders_admin.status.draft') },
    pending: { color: 'warning', label: t('orders_admin.status.pending') },
    confirmed: { color: 'info', label: t('orders_admin.status.confirmed') },
    preparing: { color: 'info', label: t('orders_admin.status.preparing') },
    ready: { color: 'success', label: t('orders_admin.status.ready') },
    served: { color: 'success', label: t('orders_admin.status.served') },
    completed: { color: 'success', label: t('orders_admin.status.completed') },
    cancelled: { color: 'error', label: t('orders_admin.status.cancelled') },
    refunded: { color: 'error', label: t('orders_admin.status.refunded') }
  }

  // Branch column only earns its place when there's more than one branch to
  // tell apart — a locked single-branch user already knows where they are,
  // showing it on every row there would just be noise.
  const headers = computed(() => [
    {
      title: t('orders_admin.columns.order'),
      key: 'order_number',
      sortable: false
    },
    {
      title: t('orders_admin.columns.customer'),
      key: 'customer',
      sortable: false
    },
    ...(!branchLocked.value
      ? [{ title: t('orders_admin.columns.branch'), key: 'branch_name', sortable: false }]
      : []),
    {
      title: t('orders_admin.columns.type'),
      key: 'order_type',
      sortable: false
    },
    {
      title: t('orders_admin.columns.items'),
      key: 'items_count',
      sortable: false,
      align: 'center'
    },
    {
      title: t('orders_admin.columns.total'),
      key: 'total_amount',
      sortable: false,
      align: 'end'
    },
    {
      title: t('orders_admin.columns.payment'),
      key: 'payment_method',
      sortable: false
    },
    { title: t('orders_admin.columns.status'), key: 'status', sortable: false },
    { title: '', key: 'actions', sortable: false, align: 'end' }
  ])

  // Same order-type/payment-method color+icon convention as
  // reports/sales/OrdersTab.vue and reports/pos/PaymentsTab.vue — labels
  // come from the shared reports.payment_method.* i18n keys so there's one
  // source of truth for how a payment method reads, not a third copy.
  function typeColor(value) {
    return { dine_in: 'primary', takeaway: 'info', delivery: 'warning', online: 'purple' }[value] ?? 'grey'
  }
  function typeIcon(value) {
    return {
      dine_in: 'mdi-silverware',
      takeaway: 'mdi-bag-personal-outline',
      delivery: 'mdi-moped',
      online: 'mdi-web'
    }[value] ?? 'mdi-cart-outline'
  }
  function methodColor(method) {
    return { cash: 'success', card: 'primary', qr_code: 'info', online: 'purple', loyalty_points: 'warning', voucher: 'indigo' }[method] ?? 'grey'
  }
  function methodIcon(method) {
    return {
      cash: 'mdi-cash',
      card: 'mdi-credit-card-outline',
      qr_code: 'mdi-qrcode',
      online: 'mdi-web',
      loyalty_points: 'mdi-star-outline',
      voucher: 'mdi-ticket-percent-outline'
    }[method] ?? 'mdi-cash-multiple'
  }
  function orderPaymentMethod(item) {
    return item.payments?.[0]?.payment_method ?? item.payment_method ?? null
  }

  // orderReport() is legacy (deferred `Order` model, per this repo's own
  // CLAUDE.md) and pre-dates the perPage/sortBy camelCase convention other
  // migrated resources use — it reads per_page/page directly and has no
  // sort support at all, hence every header above is sortable:false.
  async function fetchOrdersForTable(params) {
    const { data } = await getAllOrdersReportApi({
      page: params.page,
      per_page: params.perPage,
      search: params.search,
      status: params.status,
      order_type: params.order_type,
      // Backend takes branch_ids[] (plural, array) not a singular branch_id
      // — see orderReport()'s own resolution of allowedBranchIds. Omitting
      // it entirely (not sending branch_ids: [null]) lets the backend fall
      // back to "every branch this user can see", matching "All Branches".
      branch_ids: params.branch_id ? [params.branch_id] : undefined,
      date_from: params.date_from,
      date_to: params.date_to
    })
    stats.value = data.stats
    return { items: data.data.data, total: data.data.total }
  }

  const detailDialog = ref(false)
  const detailOrder = ref(null)
  const detailLoading = ref(false)
  const settleDialog = ref(false)

  async function viewOrder(item) {
    detailDialog.value = true
    detailLoading.value = true
    detailOrder.value = null
    try {
      const res = await orderStore.fetchOrderById(item.id)
      detailOrder.value = res.data.data
    } finally {
      detailLoading.value = false
    }
  }

  function onSettled(order) {
    detailOrder.value = order
    tableRef.value?.refresh()
  }

  // ── Reprint (receipt / kitchen / bar / cup labels) ──────────────────────
  // {label, value, price} shape formatItemOptions()/the templates expect —
  // same conversion BillDrawer.vue/tables/PaymentDialog.vue use for the
  // same modifiers shape OrderController::formatOrder() returns.
  function itemCustomizations(item) {
    const list = []
    if (item.variant_name) list.push({ label: 'Size', value: item.variant_name })
    for (const m of item.modifiers ?? []) list.push({ value: m.name, price: m.price })
    return list
  }

  function buildReprintReceiptData(order) {
    return {
      order_number: order.order_number,
      queue_number_display: order.queue_number ? `#${order.queue_number}` : null,
      order_type: order.order_type,
      table_number: order.table?.number,
      branch_name: order.branch?.name,
      branch_address: order.branch?.address_line1,
      branch_phone: order.branch?.phone,
      cashier: order.cashier,
      customer_name: order.customer?.name,
      date: formatDateTime(order.created_at),
      items: (order.items ?? []).map(i => ({
        name: i.product_name,
        unit: i.unit_name,
        qty: i.quantity,
        unit_price: i.unit_price,
        total_price: i.total_price,
        note: i.notes,
        customizations: itemCustomizations(i)
      })),
      subtotal: order.subtotal,
      discount: order.discount_amount,
      tax: order.tax_amount,
      service_charge: order.service_charge_amount,
      total: order.total_amount,
      payment_method: order.payment?.method,
      cash_tendered: order.payment?.cash_tendered,
      change_given: order.payment?.change_given,
      received_amounts: order.payment?.received_amounts,
      exchange_rate: order.payment?.exchange_rate
    }
  }

  function buildReprintTicket(order) {
    return {
      order_number: order.order_number,
      queue_number_display: order.queue_number ? `#${order.queue_number}` : null,
      order_type: order.order_type,
      table_number: order.table?.number,
      branch_name: order.branch?.name,
      time: formatDateTime(order.created_at),
      date: formatDateTime(order.created_at),
      notes: order.notes,
      items: (order.items ?? []).map(i => ({
        name: i.product_name,
        quantity: i.quantity,
        customizations: itemCustomizations(i),
        note: i.notes,
        category_id: i.category_id
      }))
    }
  }

  const { print: printThermal, printTicket } = useReceipt()
  const reprintingRole = ref(null)

  async function reprintReceipt() {
    reprintingRole.value = 'receipt'
    try {
      const data = buildReprintReceiptData(detailOrder.value)
      const printerName = detailOrder.value?.branch?.printer_name
      const ok = printerName ? await printThermal(data, printerName) : false
      if (!ok) await printReceiptBrowser(data, 'receipt')
      notif(t('orders_admin.reprint.printed'), { type: 'success' })
    } catch (e) {
      console.warn('[OrdersManagement] receipt reprint failed:', e)
      notif(t('orders_admin.reprint.failed'), { type: 'error' })
    } finally {
      reprintingRole.value = null
    }
  }

  // Splits by the SAME Settings > Printing category assignment the live
  // order used (splitTicketItemsByRole) — a role with nothing assigned to
  // it here (or disabled entirely) reprints nothing, same "no empty
  // tickets" rule as the live checkout print flow.
  async function reprintRole(role) {
    reprintingRole.value = role
    try {
      const ticket = buildReprintTicket(detailOrder.value)
      const settings = detailOrder.value?.branch?.printing_settings
      const items = splitTicketItemsByRole(ticket.items, settings)[role]
      if (!items.length) {
        notif(t('orders_admin.reprint.no_items'), { type: 'warning' })
        return
      }
      const roleTicket = { ...ticket, items }
      if (role === 'labels') {
        await printLabelBrowser(roleTicket, settings?.labels?.label_size)
      } else {
        const printerName = detailOrder.value?.branch?.printer_name
        const ok = await printTicket(roleTicket, printerName, role)
        if (!ok) await printTicketBrowser(roleTicket, role)
      }
      notif(t('orders_admin.reprint.printed'), { type: 'success' })
    } catch (e) {
      console.warn(`[OrdersManagement] ${role} reprint failed:`, e)
      notif(t('orders_admin.reprint.failed'), { type: 'error' })
    } finally {
      reprintingRole.value = null
    }
  }

  // ── Live push (new order placed from the e-menu) ───────────────────────
  // Live push still only ever subscribes to the signed-in staff member's
  // own/active branch (same source KitchenDisplay.vue uses) — the branch
  // filter above only changes which branch's orders the TABLE shows, not
  // which branch's live "new order" sound/refresh this page listens for.
  let orderChannelName = null

  onMounted(async () => {
    if (!branchLocked.value) await branchStore.fetchBranches()

    const echo = getEcho()
    const branchId = authStore.activeBranchId || authStore.branch_id
    if (echo && branchId) {
      orderChannelName = `branch.${branchId}.orders`
      echo.private(orderChannelName).listen('.order.new', () => {
        playNewOrderSound()
        tableRef.value?.refresh()
      })
    }
  })

  onUnmounted(() => {
    if (orderChannelName) getEcho()?.leave(orderChannelName)
  })

</script>
