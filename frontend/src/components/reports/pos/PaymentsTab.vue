<template>
  <div>
    <v-skeleton-loader v-if="loading" type="card, card, card, image, table" />
    <ReportErrorState v-else-if="error" :message="error" @retry="load" />
    <template v-else-if="data">
      <!-- Method cards -->
      <v-row density="compact" class="mb-4">
        <v-col v-for="m in data.methods" :key="m.method" cols="12" sm="4">
          <v-card rounded="xl" border elevation="0" class="pa-4">
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="text-body-small text-medium-emphasis font-weight-medium">
                {{ t(`reports.payment_method.${m.method}`) }}
              </span>
              <v-avatar size="28" :color="methodColor(m.method)" variant="tonal" rounded="lg">
                <v-icon :icon="methodIcon(m.method)" size="14" />
              </v-avatar>
            </div>
            <div class="text-headline-small font-weight-black">{{ money(m.amount).primary }}</div>
            <div class="text-body-small text-grey">{{ money(m.amount).secondary }}</div>
            <div class="text-body-small text-medium-emphasis mt-1">{{ m.count }} · {{ m.pct }}%</div>
          </v-card>
        </v-col>
        <v-col v-if="!data.methods.length" cols="12">
          <ReportEmptyState icon="mdi-cash-multiple" :title="t('reports.payments.methods_empty')" />
        </v-col>
      </v-row>

      <v-row density="compact" class="mb-4">
        <!-- Currency split -->
        <v-col cols="12" md="5">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.payments.currency_split_title') }}</div>
            <div class="d-flex justify-space-between align-center mb-3">
              <span class="text-body-medium text-medium-emphasis">{{ t('reports.payments.usd_received') }}</span>
              <span class="text-body-large font-weight-bold">{{ formatUsd(data.currency_split.usd) }}</span>
            </div>
            <div class="d-flex justify-space-between align-center">
              <span class="text-body-medium text-medium-emphasis">{{ t('reports.payments.khr_received') }}</span>
              <span class="text-body-large font-weight-bold">{{ formatKhr(data.currency_split.khr) }}</span>
            </div>
          </v-card>
        </v-col>

        <!-- Cash vs QR trend -->
        <v-col cols="12" md="7">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-1">{{ t('reports.payments.trend_title') }}</div>
            <div style="height: 200px">
              <ReportChart type="line" :data="trendChartData" :options="trendChartOptions" />
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Exchange rates used -->
      <v-card rounded="xl" border elevation="0">
        <div class="pa-4 pb-2 text-body-medium font-weight-bold">{{ t('reports.payments.exchange_rates_title') }}</div>
        <ReportTable
          :items="data.exchange_rates"
          :headers="rateHeaders"
          :show-search="false"
          item-value="rate"
          :empty-text="t('reports.payments.rates_empty')"
        >
          <template #item.rate="{ item }">{{ item.rate.toLocaleString() }}</template>
          <template #item.first_used_at="{ item }">{{ fmtDateTime(item.first_used_at) }}</template>
          <template #item.last_used_at="{ item }">{{ fmtDateTime(item.last_used_at) }}</template>
        </ReportTable>
      </v-card>
    </template>
  </div>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { formatCurrency, formatKHR } from '@nong-official-dev/core'
  import { getPosPaymentsReportApi } from '@/api/reportService'
  import { useReportMoney } from '@/composables/useReportMoney'
  import { useDate } from '@/composables/useDate'
  import { themeColor } from '@/utils/themeColor'
  import ReportChart from '@/components/reports/ReportChart.vue'
  import ReportTable from '@/components/reports/ReportTable.vue'
  import ReportEmptyState from '@/components/reports/ReportEmptyState.vue'
  import ReportErrorState from '@/components/reports/ReportErrorState.vue'

  const props = defineProps({
    filters: { type: Object, required: true }
  })

  const { t } = useI18n()
  const { money } = useReportMoney()
  const { formatDateTime: fmtDateTime } = useDate()

  const loading = ref(false)
  const error = ref('')
  const data = ref(null)

  // currency_split is two genuinely SEPARATE currency totals (what was
  // actually handed over in each), not one ledger amount to convert — so
  // these format directly, unlike useReportMoney()'s single-amount dual
  // display used everywhere else on this page.
  const formatUsd = amount => formatCurrency(amount)
  const formatKhr = amount => formatKHR(amount)

  async function load() {
    if (!props.filters.dateFrom || !props.filters.dateTo) return
    loading.value = true
    error.value = ''
    try {
      const res = await getPosPaymentsReportApi({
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

  const rateHeaders = computed(() => [
    { title: t('reports.payments.table_rate'), key: 'rate' },
    { title: t('reports.payments.table_count'), key: 'count' },
    { title: t('reports.payments.table_first_used'), key: 'first_used_at' },
    { title: t('reports.payments.table_last_used'), key: 'last_used_at' }
  ])

  const trendChartData = computed(() => {
    const series = data.value?.cash_vs_qr_trend ?? []
    return {
      labels: series.map(s => new Date(s.date).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })),
      datasets: [
        {
          label: t('reports.payment_method.cash'),
          data: series.map(s => s.cash),
          borderColor: themeColor('success'),
          backgroundColor: themeColor('success'),
          tension: 0.4,
          pointRadius: 2
        },
        {
          label: t('reports.payment_method.qr_code'),
          data: series.map(s => s.qr_code),
          borderColor: themeColor('info'),
          backgroundColor: themeColor('info'),
          tension: 0.4,
          pointRadius: 2
        }
      ]
    }
  })

  const trendChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: true, position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
    scales: {
      y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.04)' } },
      x: { grid: { display: false } }
    }
  }
</script>
