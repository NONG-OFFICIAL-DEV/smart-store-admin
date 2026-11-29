<template>
  <div>
    <v-skeleton-loader v-if="loading" type="card, card, card, image, image" />
    <ReportErrorState v-else-if="error" :message="error" @retry="load" />
    <template v-else-if="data">
      <!-- KPI cards -->
      <v-row density="compact" class="mb-4 mt-2">
        <v-col cols="12" sm="4">
          <ReportKpiCard
            :label="t('reports.overview.kpi_net_sales')"
            :primary-value="netSalesMoney.primary"
            :secondary-value="netSalesMoney.secondary"
            :trend-pct="data.kpis.net_sales.trend_pct"
            :trend-label="t('reports.overview.vs_last_period')"
          />
        </v-col>
        <v-col cols="12" sm="4">
          <ReportKpiCard
            :label="t('reports.overview.kpi_orders')"
            :primary-value="String(data.kpis.orders.value)"
            :trend-pct="data.kpis.orders.trend_pct"
            :trend-label="t('reports.overview.vs_last_period')"
          />
        </v-col>
        <v-col cols="12" sm="4">
          <ReportKpiCard
            :label="t('reports.overview.kpi_avg_order')"
            :primary-value="avgOrderMoney.primary"
            :secondary-value="avgOrderMoney.secondary"
            :trend-pct="data.kpis.avg_order.trend_pct"
            :trend-label="t('reports.overview.vs_last_period')"
          />
        </v-col>
      </v-row>

      <!-- Alert -->
      <v-alert
        v-if="data.alert"
        type="warning"
        variant="tonal"
        rounded="lg"
        class="mb-4"
        closable
      >
        {{ t('reports.overview.alert_cash_drawer_short', { amount: alertAmount, branch: data.alert.branch_name }) }}
        <template #append>
          <v-btn size="small" variant="text" color="warning" @click="emit('view-shift')">
            {{ t('reports.overview.alert_action') }}
          </v-btn>
        </template>
      </v-alert>

      <!-- Sales chart -->
      <v-card rounded="xl" border elevation="0" class="pa-5 mb-4">
        <div class="text-body-large font-weight-bold mb-1">{{ t('reports.overview.sales_chart_title') }}</div>
        <div style="height: 260px">
          <ReportChart type="bar" :data="salesChartData" :options="salesChartOptions" />
        </div>
      </v-card>

      <v-row density="compact" class="mb-4">
        <!-- Busy hours -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-1">{{ t('reports.overview.busy_hours_title') }}</div>
            <div v-if="peakRangeLabel" class="text-body-small text-medium-emphasis mb-2">
              {{ t('reports.overview.busiest', { range: peakRangeLabel }) }}
            </div>
            <div style="height: 180px">
              <ReportChart type="bar" :data="busyHoursChartData" :options="busyHoursChartOptions" />
            </div>
          </v-card>
        </v-col>

        <!-- Top 5 products -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="d-flex align-center justify-space-between mb-3">
              <div class="text-body-large font-weight-bold">{{ t('reports.overview.top_products_title') }}</div>
              <v-btn size="small" variant="text" color="primary" @click="emit('view-products')">
                {{ t('reports.overview.see_all') }}
              </v-btn>
            </div>
            <div v-if="data.top_products.length">
              <div v-for="(p, i) in data.top_products" :key="p.name" class="d-flex align-center mb-2" style="gap: 8px">
                <span class="text-body-small font-weight-bold" style="width: 18px">{{ i + 1 }}</span>
                <ReportBarRow
                  :label="p.name"
                  :value-label="String(p.qty)"
                  :pct="topProductPct(p)"
                  style="flex: 1"
                />
              </div>
            </div>
            <ReportEmptyState v-else icon="mdi-food-off-outline" :title="t('reports.overview.no_data')" />
          </v-card>
        </v-col>
      </v-row>

      <v-row density="compact">
        <!-- Order types -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.overview.order_types_title') }}</div>
            <ReportBarRow
              v-for="o in data.order_types"
              :key="o.type"
              :label="t(`orders_admin.order_type.${o.type}`)"
              :value-label="moneyPrimary(o.amount)"
              :pct="o.pct"
              color="rgb(var(--v-theme-indigo))"
            />
            <ReportEmptyState v-if="!data.order_types.length" icon="mdi-receipt-text-outline" :title="t('reports.overview.no_data')" />
          </v-card>
        </v-col>

        <!-- Payments -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.overview.payments_title') }}</div>
            <ReportBarRow
              v-for="p in data.payments"
              :key="p.method"
              :label="t(`reports.payment_method.${p.method}`)"
              :value-label="moneyPrimary(p.amount)"
              :pct="p.pct"
              color="rgb(var(--v-theme-success))"
            />
            <ReportEmptyState v-if="!data.payments.length" icon="mdi-cash-multiple" :title="t('reports.overview.no_data')" />
          </v-card>
        </v-col>
      </v-row>
    </template>
  </div>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { getPosOverviewReportApi } from '@/api/reportService'
  import { useReportMoney } from '@/composables/useReportMoney'
  import { themeColor } from '@/utils/themeColor'
  import ReportChart from '@/components/reports/ReportChart.vue'
  import ReportEmptyState from '@/components/reports/ReportEmptyState.vue'
  import ReportErrorState from '@/components/reports/ReportErrorState.vue'
  import ReportKpiCard from './ReportKpiCard.vue'
  import ReportBarRow from './ReportBarRow.vue'

  const props = defineProps({
    filters: { type: Object, required: true }
  })
  const emit = defineEmits(['view-products', 'view-shift'])

  const { t } = useI18n()
  const { money } = useReportMoney()

  const loading = ref(false)
  const error = ref('')
  const data = ref(null)

  async function load() {
    if (!props.filters.dateFrom || !props.filters.dateTo) return
    loading.value = true
    error.value = ''
    try {
      const res = await getPosOverviewReportApi({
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

  const netSalesMoney = computed(() => money(data.value?.kpis.net_sales.value ?? 0))
  const avgOrderMoney = computed(() => money(data.value?.kpis.avg_order.value ?? 0))
  const alertAmount = computed(() => money(Math.abs(data.value?.alert?.variance ?? 0)).primary)

  function moneyPrimary(amount) {
    return money(amount).primary
  }

  function topProductPct(product) {
    const max = Math.max(1, ...data.value.top_products.map(p => p.qty))
    return Math.round((product.qty / max) * 100)
  }

  const peakRangeLabel = computed(() => {
    const peak = data.value?.busy_hours?.peak
    if (!peak || !peak.orders) return ''
    const endHour = (peak.hour + 1) % 24
    return `${peak.label} – ${String(endHour).padStart(2, '0')}:00`
  })

  const salesChartData = computed(() => {
    const current = data.value?.sales_chart.current ?? []
    const previous = data.value?.sales_chart.previous ?? []
    const todayStr = new Date().toISOString().slice(0, 10)

    return {
      labels: current.map(d => new Date(d.date).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })),
      datasets: [
        {
          label: t('reports.overview.this_period'),
          data: current.map(d => d.revenue),
          backgroundColor: current.map(d => (d.date === todayStr ? themeColor('primary') : 'rgba(55,138,221,0.35)')),
          borderRadius: 6,
          borderSkipped: false
        },
        {
          label: t('reports.overview.previous_period'),
          data: previous.map(d => d.revenue),
          backgroundColor: 'rgba(0,0,0,0.08)',
          borderRadius: 6,
          borderSkipped: false
        }
      ]
    }
  })

  const salesChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: true, position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } },
      datalabels: { display: false }
    },
    scales: {
      y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.04)' } },
      x: { grid: { display: false } }
    }
  }

  const busyHoursChartData = computed(() => {
    const hours = data.value?.busy_hours.hours ?? []
    return {
      labels: hours.map(h => h.label),
      datasets: [{
        data: hours.map(h => h.orders),
        backgroundColor: themeColor('primary'),
        borderRadius: 4,
        borderSkipped: false
      }]
    }
  })

  const busyHoursChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { display: false }, ticks: { maxTicksLimit: 12, font: { size: 9 } } },
      y: { beginAtZero: true, grid: { display: false }, ticks: { font: { size: 9 } } }
    }
  }
</script>
