<template>
  <div>
    <v-skeleton-loader v-if="loading" type="card, card, card, card, image, table" />
    <ReportErrorState v-else-if="error" :message="error" @retry="load" />
    <template v-else-if="data">
      <!-- KPI row -->
      <v-row density="compact" class="mb-4 mt-2">
        <v-col cols="6" md="3">
          <ReportKpiCard :label="t('reports.sales.kpi_gross')" :primary-value="moneyOf(data.kpis.gross).primary" :secondary-value="moneyOf(data.kpis.gross).secondary" />
        </v-col>
        <v-col cols="6" md="3">
          <ReportKpiCard :label="t('reports.sales.kpi_discounts')" :primary-value="moneyOf(data.kpis.discounts).primary" :secondary-value="moneyOf(data.kpis.discounts).secondary" />
        </v-col>
        <v-col cols="6" md="3">
          <ReportKpiCard :label="t('reports.sales.kpi_refunds')" :primary-value="moneyOf(data.kpis.refunds).primary" :secondary-value="moneyOf(data.kpis.refunds).secondary" />
        </v-col>
        <v-col cols="6" md="3">
          <ReportKpiCard :label="t('reports.sales.kpi_net')" :primary-value="moneyOf(data.kpis.net).primary" :secondary-value="moneyOf(data.kpis.net).secondary" />
        </v-col>
      </v-row>

      <!-- Trend -->
      <v-card rounded="xl" border elevation="0" class="pa-5 mb-4">
        <div class="text-body-large font-weight-bold mb-1">{{ t('reports.sales.trend_title') }}</div>
        <div style="height: 260px">
          <ReportChart type="line" :data="trendChartData" :options="trendChartOptions" />
        </div>
      </v-card>

      <!-- Heatmap -->
      <v-card rounded="xl" border elevation="0" class="pa-5 mb-4">
        <div class="text-body-large font-weight-bold mb-3">{{ t('reports.sales.heatmap_title') }}</div>
        <WeekdayHourHeatmap :data="data.heatmap" />
      </v-card>

      <!-- Breakdowns — bar-row lists (same convention as Overview's Order
           Types/Payments cards) rather than full data tables, since each of
           these only ever has a handful of rows (order types, sources,
           branches) — a table's header/sort/search chrome was overkill. -->
      <v-row density="compact" class="mb-4">
        <v-col cols="12" :md="data.by_branch.length ? 4 : 6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.sales.by_order_type_title') }}</div>
            <ReportBarRow
              v-for="row in withPct(data.by_order_type)"
              :key="row.type"
              :label="t(`orders_admin.order_type.${row.type}`)"
              :value-label="moneyOf(row.amount).primary"
              :pct="row.pct"
              color="rgb(var(--v-theme-indigo))"
            />
            <ReportEmptyState v-if="!data.by_order_type.length" icon="mdi-receipt-text-outline" :title="t('reports.overview.no_data')" />
          </v-card>
        </v-col>
        <v-col cols="12" :md="data.by_branch.length ? 4 : 6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.sales.by_source_title') }}</div>
            <ReportBarRow
              v-for="row in withPct(data.by_source)"
              :key="row.source"
              :label="t(`reports.sales.source_${row.source}`)"
              :value-label="moneyOf(row.amount).primary"
              :pct="row.pct"
              color="rgb(var(--v-theme-info))"
            />
            <ReportEmptyState v-if="!data.by_source.length" icon="mdi-qrcode" :title="t('reports.overview.no_data')" />
          </v-card>
        </v-col>
        <v-col v-if="data.by_branch.length" cols="12" md="4">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.sales.by_branch_title') }}</div>
            <ReportBarRow
              v-for="row in withPct(data.by_branch)"
              :key="row.branch"
              :label="row.branch"
              :value-label="moneyOf(row.amount).primary"
              :pct="row.pct"
              color="rgb(var(--v-theme-success))"
            />
          </v-card>
        </v-col>
      </v-row>

      <!-- Refunds, voids & discounts -->
      <v-card rounded="xl" border elevation="0">
        <div class="pa-4 pb-2 text-body-medium font-weight-bold">{{ t('reports.sales.feed_title') }}</div>
        <ReportTable
          :items="data.refunds_voids_discounts"
          :headers="feedHeaders"
          :show-search="false"
          item-value="order_id"
          :empty-text="t('reports.sales.feed_empty')"
        >
          <template #item.type="{ item }">
            <v-chip size="x-small" rounded="lg" variant="tonal" :color="feedTypeColor(item.type)">
              {{ t(`reports.sales.feed_type_${item.type}`) }}
            </v-chip>
          </template>
          <template #item.date="{ item }">{{ fmtDateTime(item.date) }}</template>
          <template #item.order_number="{ item }">
            <v-btn variant="text" size="small" color="primary" @click="openOrder(item.order_id)">
              {{ item.order_number ?? '—' }}
            </v-btn>
          </template>
          <template #item.amount="{ item }">{{ moneyOf(item.amount).primary }}</template>
          <template #item.reason="{ item }">{{ item.reason ?? '—' }}</template>
        </ReportTable>
      </v-card>

      <OrderDetailDialog v-model="detailDialog" :order-id="selectedOrderId" />
    </template>
  </div>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { getPosSalesReportApi } from '@/api/reportService'
  import { useReportMoney } from '@/composables/useReportMoney'
  import { useDate } from '@/composables/useDate'
  import { themeColor } from '@/utils/themeColor'
  import ReportChart from '@/components/reports/ReportChart.vue'
  import ReportTable from '@/components/reports/ReportTable.vue'
  import ReportErrorState from '@/components/reports/ReportErrorState.vue'
  import ReportEmptyState from '@/components/reports/ReportEmptyState.vue'
  import ReportKpiCard from './ReportKpiCard.vue'
  import ReportBarRow from './ReportBarRow.vue'
  import WeekdayHourHeatmap from './WeekdayHourHeatmap.vue'
  import OrderDetailDialog from '@/components/orders/OrderDetailDialog.vue'

  const props = defineProps({
    filters: { type: Object, required: true }
  })

  const { t } = useI18n()
  const { money } = useReportMoney()
  const { formatDateTime: fmtDateTime } = useDate()

  const loading = ref(false)
  const error = ref('')
  const data = ref(null)

  async function load() {
    if (!props.filters.dateFrom || !props.filters.dateTo) return
    loading.value = true
    error.value = ''
    try {
      const res = await getPosSalesReportApi({
        from: props.filters.dateFrom,
        to: props.filters.dateTo,
        branch_id: props.filters.branchId ?? undefined
      })
      data.value = res.data.data
    } catch {
      error.value = t('reports.empty.load_failed')
    } finally {
      loading.value = false
    }
  }

  watch(() => props.filters, load, { deep: true, immediate: true })

  function moneyOf(amount) {
    return money(amount)
  }

  // Client-side pct — unlike Overview's order_types/payments (which the
  // backend already annotates with pct), by_order_type/by_source/by_branch
  // only carry raw amounts, so the share-of-section-total is derived here.
  function withPct(rows) {
    const total = rows.reduce((sum, r) => sum + r.amount, 0)
    return rows.map(r => ({ ...r, pct: total > 0 ? Math.round((r.amount / total) * 100) : 0 }))
  }

  const feedHeaders = computed(() => [
    { title: t('form.date'), key: 'date' },
    { title: t('form.status'), key: 'type' },
    { title: t('order_report.headers.order_number'), key: 'order_number' },
    { title: t('reports.sales.kpi_gross'), key: 'amount' },
    { title: t('reports.sales.reason_column'), key: 'reason' }
  ])

  function feedTypeColor(type) {
    return { refund: 'warning', void: 'error', discount: 'info' }[type] ?? 'grey'
  }

  const trendChartData = computed(() => {
    const series = data.value?.trend.series ?? []
    const labels = data.value?.trend.granularity === 'hour'
      ? series.map(s => s.label ?? `${s.hour}:00`)
      : series.map(s => new Date(s.date).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }))

    return {
      labels,
      datasets: [{
        label: t('reports.sales.trend_title'),
        data: series.map(s => s.revenue ?? s.orders ?? 0),
        borderColor: themeColor('primary'),
        backgroundColor: themeColor('primary'),
        fill: true,
        tension: 0.4,
        pointRadius: 2
      }]
    }
  })

  const trendChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.04)' } },
      x: { grid: { display: false } }
    }
  }

  const detailDialog = ref(false)
  const selectedOrderId = ref(null)
  function openOrder(orderId) {
    if (!orderId) return
    selectedOrderId.value = orderId
    detailDialog.value = true
  }
</script>
