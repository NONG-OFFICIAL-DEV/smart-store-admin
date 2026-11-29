<template>
  <div class="order-report">
    <!-- ══ Header ══════════════════════════════════════════════════════════ -->
    <custom-title
      icon="mdi-chart-box-outline"
      :title="t('order_report.title')"
      :subtitle="t('order_report.subtitle')"
    >
      <template #right>
        <v-btn
          :color="showFilters ? 'primary' : 'default'"
          :variant="showFilters ? 'flat' : 'tonal'"
          rounded="lg"
          :prepend-icon="
            showFilters ? 'mdi-filter-off-outline' : 'mdi-filter-outline'
          "
          @click="showFilters = !showFilters"
        >
          {{ t('btn.filter') }}
          <!-- badge shows how many filters are active -->
          <v-badge
            v-if="activeFilterCount > 0"
            :content="activeFilterCount"
            color="error"
            floating
          />
        </v-btn>
        <v-btn
          color="success"
          variant="flat"
          rounded="lg"
          prepend-icon="mdi-microsoft-excel"
          :loading="exporting"
          :disabled="!stats"
          class="ms-2"
          @click="exportExcel"
        >
          {{ t('btn.export') }}
        </v-btn>
      </template>
    </custom-title>

    <!-- ══ Filter Bar ══════════════════════════════════════════════════════ -->
    <BranchFilterBar
      v-model="branchId"
      :branches="branchStore.branches?.data || branchStore.branches || []"
      :period="period"
      :date-from="dateFrom"
      :date-to="dateTo"
      @period-change="onPeriodChange"
      @date-change="onDateChange"
    />

    <!-- ══ Tab Navigation ═════════════════════════════════════════════════ -->
    <v-sheet elevation="0" class="mb-4">
      <v-tabs v-model="activeTab" color="primary">
        <v-tab v-for="tab in tabs" :key="tab.key" :value="tab.key">
          <v-icon :icon="tab.icon" size="16" class="mr-1" />
          {{ tab.label }}
          <v-badge
            v-if="tab.badge"
            :content="tab.badge"
            color="primary"
            inline
            class="ml-1"
          />
        </v-tab>
      </v-tabs>
      <v-divider />
    </v-sheet>
    <v-tabs-window v-model="activeTab">
      <!-- ══════════════════════════════════════════════════════════════════ -->
      <!-- TAB 1 · OVERVIEW                                                  -->
      <!-- ══════════════════════════════════════════════════════════════════ -->
      <v-tabs-window-item value="overview">
        <OverviewTab
          :kpi-cards="kpiCards"
          :previous-period-label="previousPeriodLabel"
          :order-type-stats="orderTypeStats"
          :payment-stats="paymentStats"
          :peak-hour="peakHour"
          :top-product="topProducts[0] ?? null"
          :stats="stats"
        />
      </v-tabs-window-item>

      <!-- ══════════════════════════════════════════════════════════════════ -->
      <!-- TAB 2 · CHARTS                                                    -->
      <!-- ══════════════════════════════════════════════════════════════════ -->
      <v-tabs-window-item value="charts">
        <ChartsTab
          v-model:chart-mode="chartMode"
          v-model:hourly-mode="hourlyMode"
          :period-label-text="periodLabel(period)"
          :stats="stats"
          :peak-hour="peakHour"
          :chart-data="chartData"
          :hourly-data="hourlyData"
        />
      </v-tabs-window-item>

      <!-- ══════════════════════════════════════════════════════════════════ -->
      <!-- TAB 3 · PRODUCTS                                                  -->
      <!-- ══════════════════════════════════════════════════════════════════ -->
      <v-tabs-window-item value="products">
        <SalesProductsTab v-model:product-mode="productMode" :top-products="topProducts" />
      </v-tabs-window-item>

      <!-- ══════════════════════════════════════════════════════════════════ -->
      <!-- TAB 4 · ORDERS                                                    -->
      <!-- ══════════════════════════════════════════════════════════════════ -->
      <v-tabs-window-item value="orders">
        <OrdersTab
          :show-filters="showFilters"
          :branch-id="branchId"
          :date-from="dateFrom"
          :date-to="dateTo"
          v-model:order-type="orderType"
          v-model:status="status"
          @update:total="ordersTotal = $event"
          @update:search="search = $event"
        />
      </v-tabs-window-item>
    </v-tabs-window>
  </div>
</template>

<script setup>
  import { ref, computed, onMounted, watch } from 'vue'
  import { useOrderStore } from '@/stores/orderStore'
  import { useBranchStore } from '@/stores/branchStore'
  import { useI18n } from 'vue-i18n'
  import { useCurrency } from '@/composables/useCurrency_v2.js'
  import { useReportPeriod } from '@/composables/useReportPeriod'
  import { useFileDownload } from '@/composables/useFileDownload'
  import BranchFilterBar from '@/components/common/BranchFilterBar.vue'
  import OverviewTab from '@/components/reports/sales/OverviewTab.vue'
  import ChartsTab from '@/components/reports/sales/ChartsTab.vue'
  import SalesProductsTab from '@/components/reports/sales/ProductsTab.vue'
  import OrdersTab from '@/components/reports/sales/OrdersTab.vue'

  const { format } = useCurrency()

  const branchStore = useBranchStore()
  const orderStore = useOrderStore()
  const { t } = useI18n()
  const { download } = useFileDownload()

  // ── Active tab ─────────────────────────────────────────────────────────────────
  const activeTab = ref('overview')
  const showFilters = ref(false)

  // ── State ──────────────────────────────────────────────────────────────────────
  const branchId = ref(null)
  const chartMode = ref('revenue')
  const hourlyMode = ref('hourly')
  const productMode = ref('qty')
  const exporting = ref(false)

  const stats = ref(null)
  const prevStats = ref(null)
  const chartData = ref([])
  const paymentStats = ref([])
  const topProductsRaw = ref([])
  const hourlyData = ref([])
  const orderTypeStatsRaw = ref([])

  // Orders tab's own filters (lifted here, not kept local to OrdersTab) so
  // Export can include them. `search` has no v-model on AppTable itself, so
  // OrdersTab re-emits whatever search term it already passed to its own
  // fetchFn (see OrdersTab.vue's fetchOrders) each time the table refetches
  // — this keeps Export in sync with the last search actually run, without
  // needing AppTable to expose one.
  const orderType = ref(null)
  const status = ref(null)
  const search = ref('')
  const ordersTotal = ref(0)
  const activeFilterCount = ref(0)

  // ── Tabs definition ────────────────────────────────────────────────────────────
  const tabs = computed(() => [
    {
      key: 'overview',
      label: t('order_report.tabs.overview'),
      icon: 'mdi-view-dashboard-outline'
    },
    {
      key: 'charts',
      label: t('order_report.tabs.charts'),
      icon: 'mdi-chart-areaspline'
    },
    {
      key: 'products',
      label: t('order_report.tabs.products'),
      icon: 'mdi-food-outline',
      badge: topProductsRaw.value.length || null
    },
    {
      key: 'orders',
      label: t('order_report.tabs.orders'),
      icon: 'mdi-receipt-text-outline',
      badge: ordersTotal.value || null
    }
  ])

  // ── Period ─────────────────────────────────────────────────────────────────────
  // useReportPeriod resolves "today"/period boundaries using LOCAL
  // calendar days — the previous periodDates() here used
  // `toISOString().slice(0,10)` (UTC-based), which was off-by-one right
  // around local midnight for any non-UTC-timezone user. This is an
  // intentional bug fix riding along with the shared-composable migration,
  // not a silent behavior change.
  const { period, dateFrom, dateTo, onPeriodChange, onDateChange } = useReportPeriod(loadAll, 'today')

  const previousPeriod = computed(
    () =>
      ({
        today: 'yesterday',
        yesterday: 'day_before',
        week: 'last_week',
        month: 'last_month',
        last_month: 'month_before',
        custom: 'prev_custom'
      })[period.value] ?? 'yesterday'
  )

  const periodLabel = p =>
    ({
      today: t('common.today'),
      yesterday: t('common.yesterday'),
      week: t('common.this_week'),
      month: t('common.this_month'),
      last_month: t('common.last_month'),
      day_before: t('common.day_before'),
      last_week: t('common.last_week'),
      month_before: t('common.month_before'),
      custom: t('common.custom'),
      prev_custom: t('common.prev_custom')
    })[p] ?? p

  const previousPeriodLabel = computed(() => periodLabel(previousPeriod.value))

  const previousPeriodDates = computed(() => {
    if (!dateFrom.value || !dateTo.value) return { from: '', to: '' }
    const from = new Date(dateFrom.value)
    const to = new Date(dateTo.value)
    const days = Math.round((to - from) / 86400000) + 1
    const pFrom = new Date(from)
    pFrom.setDate(pFrom.getDate() - days)
    const pTo = new Date(to)
    pTo.setDate(pTo.getDate() - days)
    const pad = n => String(n).padStart(2, '0')
    const ymd = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
    return { from: ymd(pFrom), to: ymd(pTo) }
  })

  // ── KPI cards ──────────────────────────────────────────────────────────────────
  const kpiCards = computed(() => {
    const s = stats.value,
      ps = prevStats.value
    if (!s) return []
    const pct = (a, b) => (b ? (((a - b) / b) * 100).toFixed(1) + '%' : '—')
    const up = (a, b) => a >= b
    const avg = s.total_orders ? s.total_revenue / s.total_orders : 0
    const avgPrev = ps?.total_orders ? ps.total_revenue / ps.total_orders : 0

    return [
      {
        label: t('order_report.state.revenue'),
        value: format(s.total_revenue ?? 0),
        prev: format(ps?.total_revenue ?? 0),
        change: pct(s.total_revenue, ps?.total_revenue),
        changePositive: up(s.total_revenue, ps?.total_revenue),
        icon: 'mdi-cash-multiple',
        color: 'success',
        bg: '#e8f5e9'
      },
      {
        label: t('order_report.state.orders'),
        value: s.total_orders ?? 0,
        prev: ps?.total_orders ?? 0,
        change: pct(s.total_orders, ps?.total_orders),
        changePositive: up(s.total_orders, ps?.total_orders),
        icon: 'mdi-receipt-text-outline',
        color: 'primary',
        bg: '#e3f2fd'
      },
      {
        label: t('order_report.state.avg_order_value'),
        value: format(avg),
        prev: format(avgPrev),
        change: pct(avg, avgPrev),
        changePositive: up(avg, avgPrev),
        icon: 'mdi-tag-outline',
        color: 'info',
        bg: '#e1f5fe'
      }
    ]
  })

  // ── Computed helpers ───────────────────────────────────────────────────────────
  const topProducts = computed(() => {
    const sorted = [...topProductsRaw.value]
      .sort((a, b) => (productMode.value === 'qty' ? b.qty - a.qty : b.revenue - a.revenue))
      .slice(0, 12)
    const max = sorted[0]?.[productMode.value === 'qty' ? 'qty' : 'revenue'] || 1
    return sorted.map(p => ({
      ...p,
      pct: Math.round(((productMode.value === 'qty' ? p.qty : p.revenue) / max) * 100)
    }))
  })

  const orderTypeStats = computed(() => {
    const total = orderTypeStatsRaw.value.reduce((s, x) => s + x.count, 0) || 1
    return orderTypeStatsRaw.value.map(ot => ({
      ...ot,
      pct: Math.round((ot.count / total) * 100)
    }))
  })

  const peakHour = computed(() => {
    if (!hourlyData.value.length) return null
    return hourlyData.value.reduce((a, b) => (b.count > a.count ? b : a), hourlyData.value[0])
  })

  // ── Data loading ───────────────────────────────────────────────────────────────
  // Orders themselves are fetched by OrdersTab's own AppTable instance
  // (reactive to branchId/dateFrom/dateTo props) — this only loads what
  // feeds Overview/Charts/Products.
  async function loadAll() {
    await Promise.all([loadStats(), loadChartData(), branchStore.fetchBranches()])
  }

  async function loadStats() {
    try {
      const prev = previousPeriodDates.value
      const [cur, pre] = await Promise.all([
        orderStore.getAllOrdersReport({ date_from: dateFrom.value, date_to: dateTo.value, per_page: 1 }),
        orderStore.getAllOrdersReport({ date_from: prev.from, date_to: prev.to, per_page: 1 })
      ])
      stats.value = cur.data.stats
      prevStats.value = pre.data.stats
    } catch (e) {
      console.error(e)
    }
  }

  async function loadChartData() {
    try {
      const res = await orderStore.getAllOrdersReport({
        date_from: dateFrom.value,
        date_to: dateTo.value,
        per_page: 9999,
        branch_id: branchId.value
      })
      const all = res.data.data.data
      buildChartData(all, dateFrom.value, dateTo.value)
      buildPaymentStats(all)
      buildTopProducts(all)
      buildHourlyData(all)
      buildOrderTypeStats(all)
    } catch (e) {
      console.error(e)
    }
  }

  // ── Build helpers ──────────────────────────────────────────────────────────────
  function buildChartData(all, from, to) {
    const map = {}
    const cur = new Date(from),
      end = new Date(to)
    while (cur <= end) {
      const k = cur.toISOString().slice(0, 10)
      map[k] = { label: k, revenue: 0, orders: 0 }
      cur.setDate(cur.getDate() + 1)
    }
    for (const o of all) {
      const k = o.created_at?.slice(0, 10)
      if (map[k] && o.status !== 'cancelled') {
        map[k].revenue += parseFloat(o.total_amount ?? 0)
        map[k].orders++
      }
    }
    chartData.value = Object.values(map)
  }

  function buildPaymentStats(all) {
    const map = {}
    for (const o of all) {
      if (o.status === 'cancelled') continue
      const raw = o.payments?.[0]?.payment_method ?? o.payment_method ?? 'unknown'
      const label =
        { cash: 'Cash', card: 'Card', qr_code: 'QR', online: 'Transfer', qr: 'QR', transfer: 'Transfer' }[raw] ?? raw
      if (!map[label]) map[label] = 0
      map[label] += parseFloat(o.total_amount ?? 0)
    }
    const total = Object.values(map).reduce((a, b) => a + b, 0)
    paymentStats.value = Object.entries(map)
      .sort((a, b) => b[1] - a[1])
      .map(([label, revenue]) => ({ label, revenue, pct: total ? Math.round((revenue / total) * 100) : 0 }))
  }

  function buildTopProducts(all) {
    const map = {}
    for (const o of all) {
      if (o.status === 'cancelled') continue
      for (const item of o.items ?? []) {
        const name = item.product_name ?? item.name ?? 'Unknown'
        if (!map[name]) map[name] = { name, qty: 0, revenue: 0 }
        map[name].qty += item.quantity ?? 1
        map[name].revenue += parseFloat(item.total_price ?? 0)
      }
    }
    topProductsRaw.value = Object.values(map)
  }

  function buildOrderTypeStats(all) {
    const m = { dine_in: 0, takeaway: 0, delivery: 0, walk_in: 0 }
    for (const o of all) {
      if (o.status === 'cancelled') continue
      const tp = o.order_type ?? 'walk_in'
      if (m[tp] !== undefined) m[tp]++
    }
    const labels = { dine_in: 'Dine In', takeaway: 'Takeaway', delivery: 'Delivery', walk_in: 'Walk In' }
    const icons = {
      dine_in: 'mdi-silverware',
      takeaway: 'mdi-bag-personal',
      delivery: 'mdi-moped',
      walk_in: 'mdi-walk'
    }
    const colors = { dine_in: 'primary', takeaway: 'info', delivery: 'warning', walk_in: 'success' }
    orderTypeStatsRaw.value = Object.entries(m)
      .filter(([, v]) => v > 0)
      .sort((a, b) => b[1] - a[1])
      .map(([type, count]) => ({ type, count, label: labels[type], icon: icons[type], color: colors[type] }))
  }

  function buildHourlyData(all) {
    if (hourlyMode.value === 'hourly') {
      const m = {}
      for (let h = 0; h < 24; h++) m[h] = 0
      for (const o of all) {
        if (o.status === 'cancelled') continue
        m[new Date(o.created_at).getHours()]++
      }
      hourlyData.value = Object.entries(m)
        .filter(([h]) => Number(h) >= 6 && Number(h) <= 23)
        .map(([h, count]) => ({ label: `${h}:00`, count }))
    } else if (hourlyMode.value === 'daily') {
      const m = {}
      for (const o of all) {
        if (o.status === 'cancelled') continue
        const k = o.created_at?.slice(0, 10)
        if (!m[k]) m[k] = 0
        m[k]++
      }
      hourlyData.value = Object.entries(m)
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([l, count]) => ({
          label: new Date(l).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }),
          count
        }))
    } else {
      const m = {}
      for (const o of all) {
        if (o.status === 'cancelled') continue
        const d = new Date(o.created_at)
        const k = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
        if (!m[k]) m[k] = 0
        m[k]++
      }
      hourlyData.value = Object.entries(m)
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([l, count]) => ({
          label: new Date(l + '-01').toLocaleDateString('en-GB', { month: 'short', year: 'numeric' }),
          count
        }))
    }
  }

  // Rebuild the hourly bucket whenever its grouping mode changes — needs a
  // fresh fetch (not just a redraw) since buildHourlyData() re-derives the
  // bucketing from the raw order rows based on hourlyMode.
  watch(hourlyMode, () => loadChartData())

  // ── Export ─────────────────────────────────────────────────────────────────────
  async function exportExcel() {
    exporting.value = true
    try {
      await download(
        () =>
          orderStore.exportOrders({
            search: search.value,
            status: status.value,
            order_type: orderType.value,
            branch_id: branchId.value,
            date_from: dateFrom.value,
            date_to: dateTo.value
          }),
        `Order-Report-${dateTo.value}.xlsx`,
        { success: t('order_report.export_success') || 'Excel exported', error: t('order_report.export_failed') || 'Export failed' }
      )
    } finally {
      exporting.value = false
    }
  }

  onMounted(() => loadAll())
</script>

<style scoped>
  /* ── Tab nav ───────────────────────────────────────────────────────────────── */
  .tab-nav-wrap {
    position: sticky;
    top: 0;
    z-index: 10;
    background: rgb(var(--v-theme-gray));
    padding: 4px 0 0;
  }
  .tab-nav {
    display: flex;
    gap: 4px;
    border-bottom: 2px solid rgba(0, 0, 0, 0.07);
    padding-bottom: 0;
  }
  .tab-btn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 8px 16px;
    font-size: 13px;
    font-weight: 500;
    color: rgba(0, 0, 0, 0.5);
    background: none;
    border: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -2px;
    cursor: pointer;
    border-radius: 6px 6px 0 0;
    transition:
      color 0.15s,
      border-color 0.15s,
      background 0.15s;
    white-space: nowrap;
  }
  .tab-btn:hover {
    color: rgba(0, 0, 0, 0.75);
    background: rgba(0, 0, 0, 0.03);
  }
  .tab-btn.active {
    color: rgb(var(--v-theme-primary));
    border-bottom-color: rgb(var(--v-theme-primary));
    font-weight: 600;
  }
  .tab-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    font-size: 10px;
    font-weight: 700;
    background: rgba(0, 0, 0, 0.08);
    border-radius: 9px;
    margin-left: 2px;
  }
  .tab-btn.active .tab-badge {
    background: rgba(var(--v-theme-primary), 0.15);
    color: rgb(var(--v-theme-primary));
  }
</style>
