<template>
  <v-container fluid class="pa-0">
    <AppToolbar
      :title="t('orders_admin.title')"
      :subtitle="t('orders_admin.subtitle')"
    />

    <v-row v-if="stats" density="compact" class="mb-4">
      <v-col cols="6" sm="3">
        <v-card rounded="lg" border elevation="0" class="pa-4">
          <div class="text-body-small text-medium-emphasis">
            {{ t('orders_admin.stats.total_orders') }}
          </div>
          <div class="text-title-large font-weight-bold">{{ stats.total_orders }}</div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="3">
        <v-card rounded="lg" border elevation="0" class="pa-4">
          <div class="text-body-small text-medium-emphasis">
            {{ t('orders_admin.stats.total_revenue') }}
          </div>
          <div class="text-title-large font-weight-bold">
            {{ format(stats.total_revenue) }}
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-row density="compact" align="center" class="mb-2">
      <v-col cols="6" sm="3">
        <v-select
          v-model="filters.status"
          :items="statusOptions"
          item-title="label"
          item-value="value"
          :label="t('orders_admin.filters.status')"
          variant="outlined"
          rounded="lg"
          clearable
        />
      </v-col>
      <v-col cols="6" sm="3">
        <v-select
          v-model="filters.order_type"
          :items="orderTypeOptions"
          item-title="label"
          item-value="value"
          :label="t('orders_admin.filters.order_type')"
          variant="outlined"
          rounded="lg"
          clearable
        />
      </v-col>
      <v-col cols="6" sm="3">
        <AppDatePicker
          v-model="filters.date_from"
          :label="t('orders_admin.filters.date_from')"
        />
      </v-col>
      <v-col cols="6" sm="3">
        <AppDatePicker
          v-model="filters.date_to"
          :label="t('orders_admin.filters.date_to')"
        />
      </v-col>
    </v-row>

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

        <template #item.order_type="{ item }">
          <span class="text-body-medium text-capitalize">
            {{ (item.order_type ?? '').replace('_', ' ') }}
          </span>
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
          <span class="text-body-medium text-uppercase">
            {{
              item.payments?.[0]?.payment_method ?? item.payment_method ?? '—'
            }}
          </span>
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
      :max-width="440"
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
        <div
          v-if="detailOrder.table"
          class="d-flex justify-space-between text-body-medium mb-2"
        >
          <span class="text-medium-emphasis">
            {{ t('orders_admin.detail.table') }}
          </span>
          <span>{{ detailOrder.table.number }}</span>
        </div>
        <v-divider class="my-2" />
        <div
          v-for="item in detailOrder.items"
          :key="item.id"
          class="d-flex justify-space-between text-body-medium mb-1"
        >
          <span>{{ item.quantity }} × {{ item.product_name }}</span>
          <span class="font-weight-medium">
            {{ format(item.total_price) }}
          </span>
        </div>
        <v-divider class="my-2" />
        <div class="d-flex justify-space-between text-body-large font-weight-bold">
          <span>{{ t('orders_admin.detail.total') }}</span>
          <span>{{ format(detailOrder.total_amount) }}</span>
        </div>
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
  import { ref, reactive, onMounted, onUnmounted } from 'vue'
  import { useI18n } from 'vue-i18n'
  import {
    AppTable,
    AppStatusChip,
    AppDialog,
    AppToolbar,
    AppDatePicker
  } from '@nong-official-dev/core'
  import { useOrderStore } from '@/stores/orderStore'
  import { useAuthStore } from '@/stores/authStore'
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
  const { formatDateTime } = useDate()

  const tableRef = ref(null)
  const stats = ref(null)

  const filters = reactive({
    status: null,
    order_type: null,
    date_from: null,
    date_to: null
  })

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

  const headers = [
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
  ]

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
  // No branch picker on this page — subscribes to the signed-in staff
  // member's own/active branch, same source KitchenDisplay.vue uses.
  let orderChannelName = null

  onMounted(() => {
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
