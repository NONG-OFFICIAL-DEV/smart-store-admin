<template>
  <div>
    <!-- Revenue / Orders over time (full width) -->
    <v-row density="compact" class="mb-4">
      <v-col cols="12">
        <v-card rounded="xl" border elevation="0" class="pa-5">
          <div class="d-flex align-center justify-space-between mb-4">
            <div>
              <div class="text-body-large font-weight-bold">
                {{ t('order_report.revenue_over_time') }}
              </div>
              <div class="text-body-small text-medium-emphasis">
                {{ periodLabelText }}
              </div>
            </div>
            <div class="d-flex align-center" style="gap: 10px">
              <div v-if="stats" class="d-flex" style="gap: 6px">
                <v-chip size="x-small" variant="tonal" color="primary" rounded="lg">
                  <v-icon start size="10">mdi-receipt-text-outline</v-icon>
                  {{ stats.total_orders }} orders
                </v-chip>
                <v-chip size="x-small" variant="tonal" color="success" rounded="lg">
                  {{ format(stats.total_revenue) }}
                </v-chip>
              </div>
              <v-btn-toggle
                v-model="chartMode"
                mandatory
                density="compact"
                rounded="lg"
                variant="outlined"
                color="primary"
                size="x-small"
              >
                <v-btn value="revenue" size="x-small">{{ t('order_report.state.revenue') }}</v-btn>
                <v-btn value="orders" size="x-small">{{ t('order_report.state.orders') }}</v-btn>
              </v-btn-toggle>
            </div>
          </div>
          <div style="height: 260px">
            <ReportChart v-if="chartData.length" type="bar" :data="lineChartData" :options="lineChartOptions" />
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Hourly traffic (full width) -->
    <v-row density="compact" class="mb-4">
      <v-col cols="12">
        <v-card rounded="xl" border elevation="0" class="pa-5">
          <div class="d-flex align-center justify-space-between mb-2">
            <div>
              <div class="text-body-large font-weight-bold">
                {{ t('order_report.sales_by_time') }}
              </div>
              <div class="text-body-small text-medium-emphasis">
                {{ t('order_report.orders_per_hour') }}
              </div>
            </div>
            <div class="d-flex align-center" style="gap: 8px">
              <v-chip v-if="peakHour" size="x-small" color="deep-orange" variant="tonal" rounded="lg">
                <v-icon start size="10">mdi-fire</v-icon>
                Peak: {{ peakHour.label }} · {{ peakHour.count }} orders
              </v-chip>
              <v-btn-toggle
                v-model="hourlyMode"
                mandatory
                density="compact"
                rounded="lg"
                variant="outlined"
                color="primary"
                size="x-small"
              >
                <v-btn value="hourly" size="x-small">{{ t('order_report.hourly') }}</v-btn>
                <v-btn value="daily" size="x-small">{{ t('order_report.daily') }}</v-btn>
                <v-btn value="monthly" size="x-small">{{ t('order_report.monthly') }}</v-btn>
              </v-btn-toggle>
            </div>
          </div>
          <div style="height: 240px">
            <ReportChart v-if="hourlyData.length" type="bar" :data="hourlyChartData" :options="hourlyChartOptions" />
          </div>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
  import { computed } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { useCurrency } from '@/composables/useCurrency_v2.js'
  import { themeColor } from '@/utils/themeColor'
  import ReportChart from '@/components/reports/ReportChart.vue'

  const { t } = useI18n()
  const { format, currencySymbol } = useCurrency()

  const props = defineProps({
    periodLabelText: { type: String, default: '' },
    stats: { type: Object, default: null },
    peakHour: { type: Object, default: null },
    chartData: { type: Array, default: () => [] }, // [{ label, revenue, orders }]
    hourlyData: { type: Array, default: () => [] } // [{ label, count }]
  })

  const chartMode = defineModel('chartMode', { default: 'revenue' })
  const hourlyMode = defineModel('hourlyMode', { default: 'hourly' })

  const lineChartData = computed(() => {
    const labels = props.chartData.map(d =>
      new Date(d.label).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })
    )
    const values =
      chartMode.value === 'revenue'
        ? props.chartData.map(d => d.revenue)
        : props.chartData.map(d => d.orders)
    const max = Math.max(...values, 0)
    return {
      labels,
      datasets: [
        {
          label: chartMode.value === 'revenue' ? `Revenue (${currencySymbol()})` : 'Orders',
          data: values,
          borderColor: themeColor('primary'),
          backgroundColor: values.map(v => (v === max ? themeColor('primary') : 'rgba(55,138,221,0.15)')),
          fill: true,
          tension: 0.4,
          borderRadius: 6,
          borderSkipped: false,
          borderWidth: 0
        }
      ]
    }
  })

  const lineChartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        mode: 'index',
        intersect: false,
        callbacks: {
          label: ctx => (chartMode.value === 'revenue' ? format(ctx.parsed.y) : ctx.parsed.y + ' orders')
        }
      }
    },
    scales: {
      y: {
        beginAtZero: true,
        grid: { color: 'rgba(0,0,0,0.04)' },
        ticks: {
          callback: v => (chartMode.value === 'revenue' ? format(v) : v),
          font: { size: 11 }
        }
      },
      x: {
        grid: { display: false },
        ticks: { maxTicksLimit: 10, font: { size: 11 } }
      }
    }
  }))

  const hourlyChartData = computed(() => {
    const counts = props.hourlyData.map(d => d.count)
    const max = Math.max(...counts, 0)
    return {
      labels: props.hourlyData.map(d => d.label),
      datasets: [
        {
          data: counts,
          backgroundColor: counts.map(v => (v >= max * 0.75 ? themeColor('error') : 'rgba(216,90,48,0.18)')),
          borderRadius: 4,
          borderSkipped: false,
          borderWidth: 0
        }
      ]
    }
  })

  const hourlyChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: { callbacks: { label: ctx => ctx.parsed.y + ' orders' } }
    },
    scales: {
      x: { grid: { display: false }, ticks: { maxTicksLimit: 12, font: { size: 10 } } },
      y: { beginAtZero: true, grid: { display: false }, ticks: { font: { size: 10 } } }
    }
  }
</script>
