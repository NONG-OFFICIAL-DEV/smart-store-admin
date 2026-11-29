<template>
  <div>
    <!-- ── Filters ──────────────────────────────────────────────────────── -->
    <v-expand-transition>
      <v-card v-if="showFilters" rounded="xl" elevation="0" class="mb-4">
        <v-card-text>
          <v-row density="compact" align="center">
            <v-col cols="12" sm="6" md="4">
              <v-select
                v-model="orderType"
                :items="orderTypeOptions"
                item-title="label"
                item-value="value"
                :placeholder="t('order_report.filter.type') || 'Order Type'"
                variant="outlined"
                rounded="lg"
                hide-details
                clearable
              />
            </v-col>
            <v-col cols="12" sm="6" md="4">
              <v-select
                v-model="status"
                :items="statusOptions"
                item-title="label"
                item-value="value"
                :placeholder="t('order_report.filter.status') || 'Status'"
                variant="outlined"
                rounded="lg"
                hide-details
                clearable
              />
            </v-col>
          </v-row>
        </v-card-text>
        <v-card-actions class="px-4">
          <v-spacer />
          <v-btn
            v-if="hasActiveFilters"
            rounded="lg"
            variant="tonal"
            color="error"
            prepend-icon="mdi-close"
            @click="resetFilters"
          >
            {{ t('btn.reset') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-expand-transition>

    <v-card rounded="xl" border elevation="0" class="mb-4">
      <!-- Result count -->
      <div v-if="ordersTotal" class="pa-3 d-flex justify-end filter-bar">
        <v-chip size="small" variant="tonal" color="primary" rounded="lg">
          <v-icon start size="12">mdi-format-list-bulleted</v-icon>
          {{ ordersTotal }} total
        </v-chip>
      </div>

      <AppTable
        :headers="headers"
        :fetch-fn="fetchOrders"
        :filters="orderFilters"
        item-label="orders"
        class="order-table"
      >
        <template #item.order_number="{ item }">
          <div class="d-flex align-center py-1" style="gap: 8px">
            <v-avatar :color="typeColor(item.order_type)" size="30" rounded="md" variant="tonal">
              <v-icon :icon="typeIcon(item.order_type)" size="14" />
            </v-avatar>
            <div>
              <div class="text-body-medium font-weight-bold">{{ item.order_number }}</div>
              <div class="text-body-small text-medium-emphasis">{{ item.branch?.name }}</div>
            </div>
          </div>
        </template>

        <template #item.customer="{ item }">
          <div v-if="item.customer">
            <div class="text-body-medium">{{ item.customer.name }}</div>
            <div class="text-body-small text-medium-emphasis">{{ item.customer.phone }}</div>
          </div>
          <span v-else class="text-body-small text-medium-emphasis">Walk-in</span>
        </template>

        <template #item.items_count="{ item }">
          <v-chip size="x-small" variant="tonal" rounded="lg">
            {{ item.items?.length ?? 0 }} {{ t('order_report.headers.items') }}
          </v-chip>
        </template>

        <template #item.total_amount="{ item }">
          <span class="font-weight-bold text-body-medium">{{ format(item.total_amount) }}</span>
        </template>

        <template #item.payment_method="{ item }">
          <v-chip v-if="getPaymentMethod(item)" size="small" rounded="lg" :color="payColor(getPaymentMethod(item))">
            {{ payLabel(getPaymentMethod(item)) }}
          </v-chip>
          <span v-else class="text-body-small text-medium-emphasis">—</span>
        </template>

        <template #item.status="{ item }">
          <v-chip size="small" rounded="lg" variant="tonal" :color="statusColor(item.status)">
            <v-icon start size="10">{{ statusIcon(item.status) }}</v-icon>
            {{ statusLabel(item.status) }}
          </v-chip>
        </template>

        <template #item.created_at="{ item }">
          <div class="text-body-medium">{{ fmtDate(item.created_at) }}</div>
          <div class="text-body-small text-medium-emphasis">{{ fmtTime(item.created_at) }}</div>
        </template>

        <template #item.actions="{ item }">
          <v-btn icon="mdi-eye-outline" size="small" variant="text" color="primary" @click="viewOrder(item)" />
        </template>
      </AppTable>
    </v-card>

    <OrderDetailDialog v-model="detailDialog" :order-id="selectedOrderId" />
  </div>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { AppTable } from '@nong-official-dev/core'
  import { useCurrency } from '@/composables/useCurrency_v2.js'
  import { useDate } from '@/composables/useDate'
  import { useOrderStore } from '@/stores/orderStore'
  import OrderDetailDialog from '@/components/orders/OrderDetailDialog.vue'

  const { t } = useI18n()
  const { format } = useCurrency()
  const { formatShortDate: fmtDate, formatTime: fmtTime } = useDate()
  const orderStore = useOrderStore()

  const props = defineProps({
    showFilters: { type: Boolean, default: false },
    branchId: { type: [String, Number], default: null },
    dateFrom: { type: String, default: '' },
    dateTo: { type: String, default: '' }
  })

  const emit = defineEmits(['update:total', 'update:activeFilterCount', 'update:search'])

  // Lifted to the parent (not local refs) so SaleReport.vue's Export button
  // — outside this tab entirely — can include the same order_type/status
  // filter the user currently has applied here. Search itself lives inside
  // AppTable's own built-in AppSearch (no v-model exposed for it), so
  // instead of lifting a ref the same way, fetchOrders() below re-emits
  // whatever search term AppTable already passed it as part of its normal
  // fetchFn(params) call — see 'update:search' below.
  const orderType = defineModel('orderType', { default: null })
  const status = defineModel('status', { default: null })

  const orderTypeOptions = [
    { value: null, label: 'All Types' },
    { value: 'dine_in', label: 'Dine In' },
    { value: 'takeaway', label: 'Takeaway' },
    { value: 'delivery', label: 'Delivery' },
    { value: 'walk_in', label: 'Walk In' }
  ]
  const statusOptions = [
    { value: null, label: 'All Status' },
    { value: 'pending', label: 'Pending' },
    { value: 'confirmed', label: 'Confirmed' },
    { value: 'preparing', label: 'Preparing' },
    { value: 'ready', label: 'Ready' },
    { value: 'completed', label: 'Completed' },
    { value: 'cancelled', label: 'Cancelled' }
  ]

  // search's own active state lives inside AppTable, so it can't contribute
  // to this count — the user can already see what they typed in AppTable's
  // own search box, so this only tracks the two selects above. Reported up
  // to the parent, which shows the count as a badge on its page-level
  // "Filter" button (outside this tab's own DOM).
  const activeFilterCount = computed(() => (orderType.value ? 1 : 0) + (status.value ? 1 : 0))
  const hasActiveFilters = computed(() => activeFilterCount.value > 0)
  watch(activeFilterCount, v => emit('update:activeFilterCount', v), { immediate: true })

  function resetFilters() {
    orderType.value = null
    status.value = null
  }

  const headers = [
    { title: t('order_report.headers.order_number'), key: 'order_number', sortable: false },
    { title: t('order_report.headers.customer'), key: 'customer', sortable: false },
    { title: t('order_report.headers.items'), key: 'items_count', sortable: false },
    { title: t('order_report.headers.total'), key: 'total_amount', sortable: true },
    { title: t('order_report.headers.payment'), key: 'payment_method', sortable: false },
    { title: t('order_report.headers.status') || 'Status', key: 'status', sortable: false },
    { title: t('order_report.headers.date'), key: 'created_at', sortable: true },
    { title: '', key: 'actions', sortable: false, width: '48' }
  ]

  // Server endpoint (OrderController::orderReport) hardcodes `orderBy
  // ('created_at', 'desc')` and ignores any sort param — sortBy/sortDesc
  // below are accepted by AppTable's contract but intentionally unused,
  // same as before this migration (the original headers already marked
  // total_amount/created_at sortable with no backend support behind it).
  const orderFilters = computed(() => ({
    branch_id: props.branchId ?? undefined,
    date_from: props.dateFrom || undefined,
    date_to: props.dateTo || undefined,
    order_type: orderType.value ?? undefined,
    status: status.value ?? undefined
  }))

  const ordersTotal = ref(0)

  async function fetchOrders(params) {
    const res = await orderStore.getAllOrdersReport({
      search: params.search,
      order_type: params.order_type,
      status: params.status,
      branch_id: params.branch_id,
      date_from: params.date_from,
      date_to: params.date_to,
      per_page: params.perPage,
      page: params.page
    })
    const total = res.data.data.total
    ordersTotal.value = total
    emit('update:total', total)
    emit('update:search', params.search ?? '')
    return { items: res.data.data.data, total }
  }

  // ── Row detail dialog ────────────────────────────────────────────────────
  const detailDialog = ref(false)
  const selectedOrderId = ref(null)
  function viewOrder(order) {
    selectedOrderId.value = order.id
    detailDialog.value = true
  }

  // ── Cell helpers ──────────────────────────────────────────────────────────
  // Same labels as the Orders admin list (orders_admin.status.*) — one
  // source of truth for how each Order status reads to staff.
  const statusLabel = s => t(`orders_admin.status.${s}`)
  const statusColor = s =>
    ({
      draft: 'grey',
      pending: 'warning',
      confirmed: 'info',
      preparing: 'info',
      ready: 'success',
      served: 'success',
      completed: 'success',
      cancelled: 'error',
      refunded: 'error'
    })[s] ?? 'grey'
  const statusIcon = s =>
    ({
      draft: 'mdi-file-outline',
      pending: 'mdi-clock-outline',
      confirmed: 'mdi-check',
      preparing: 'mdi-chef-hat',
      ready: 'mdi-bell-outline',
      served: 'mdi-silverware',
      completed: 'mdi-check-circle-outline',
      cancelled: 'mdi-close-circle-outline',
      refunded: 'mdi-cash-refund'
    })[s] ?? 'mdi-circle-outline'
  const typeColor = v =>
    ({ dine_in: 'primary', takeaway: 'info', delivery: 'warning', walk_in: 'success' })[v] ?? 'grey'
  const typeIcon = v =>
    ({ dine_in: 'mdi-silverware', takeaway: 'mdi-bag-personal', delivery: 'mdi-moped', walk_in: 'mdi-walk' })[v] ??
    'mdi-cart'

  const getPaymentMethod = o => o.payments?.[0]?.payment_method ?? o.payment_method ?? null
  const payLabel = r =>
    ({ cash: 'Cash', card: 'Card', qr_code: 'QR', qr: 'QR', online: 'Transfer', transfer: 'Transfer' })[r] ??
    r?.replace('_', ' ') ??
    '—'
  const payColor = r =>
    ({
      cash: 'success',
      card: 'primary',
      qr_code: 'info',
      qr: 'info',
      online: 'purple',
      transfer: 'purple',
      store_credit: 'warning',
      credit_term: 'error'
    })[r] ?? 'grey'
</script>

<style scoped>
  .filter-bar {
    border-bottom: 1px solid rgba(0, 0, 0, 0.07);
  }
  .order-table :deep(tbody tr:nth-child(even)) {
    background: rgba(0, 0, 0, 0.015);
  }
</style>
