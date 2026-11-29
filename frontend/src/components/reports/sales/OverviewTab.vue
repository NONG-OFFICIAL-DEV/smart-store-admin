<template>
  <div>
    <!-- KPI Cards -->
    <v-row density="compact" class="mb-4">
      <v-col v-for="kpi in kpiCards" :key="kpi.label" cols="6" sm="4" md>
        <v-card rounded="xl" border elevation="0" class="kpi-card pa-4">
          <div class="d-flex align-center justify-space-between mb-3">
            <div class="kpi-icon-wrap" :style="`background:${kpi.bg}`">
              <v-icon :icon="kpi.icon" :color="kpi.color" size="18" />
            </div>
            <v-chip
              v-if="kpi.change !== '—'"
              size="x-small"
              rounded="lg"
              :color="kpi.changePositive ? 'success' : 'error'"
              variant="tonal"
            >
              <v-icon start size="10">
                {{ kpi.changePositive ? 'mdi-trending-up' : 'mdi-trending-down' }}
              </v-icon>
              {{ kpi.change }}
            </v-chip>
          </div>
          <div class="kpi-value">{{ kpi.value }}</div>
          <div class="text-body-small text-medium-emphasis mt-1">
            {{ kpi.label }}
          </div>
          <div class="text-body-small mt-1 kpi-prev">
            {{ t('common.vs') }} {{ previousPeriodLabel }}: {{ kpi.prev }}
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Order Type + Payment split (2-col) -->
    <v-row density="compact" class="mb-4">
      <!-- Order Type Breakdown -->
      <v-col cols="12" md="6">
        <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
          <div class="text-body-large font-weight-bold mb-1">
            {{ $t('order_report.order_types') }}
          </div>
          <div class="text-body-small text-medium-emphasis mb-4">
            Distribution by type
          </div>
          <div
            v-if="orderTypeStats.length"
            style="display: flex; flex-direction: column; gap: 10px"
          >
            <div v-for="(ot, i) in orderTypeStats" :key="ot.type">
              <div class="d-flex align-center mb-1" style="gap: 8px">
                <v-avatar :color="ot.color" size="26" rounded="md" variant="tonal">
                  <v-icon :icon="ot.icon" size="13" />
                </v-avatar>
                <span class="text-body-medium" style="flex: 1">{{ ot.label }}</span>
                <span class="text-body-small font-weight-bold">{{ ot.count }}</span>
                <span
                  class="text-body-small text-medium-emphasis"
                  style="min-width: 34px; text-align: right"
                >
                  {{ ot.pct }}%
                </span>
              </div>
              <div class="product-bar-track">
                <div
                  class="product-bar-fill"
                  :style="`width:${ot.pct}%;background:${otColors[i % otColors.length]}`"
                />
              </div>
            </div>
          </div>
          <div
            v-else
            class="d-flex flex-column align-center justify-center"
            style="height: 160px; gap: 6px"
          >
            <v-icon icon="mdi-chart-donut" size="32" color="grey-lighten-1" />
            <span class="text-body-small text-disabled">No data</span>
          </div>
        </v-card>
      </v-col>

      <!-- Payment Method donut -->
      <v-col cols="12" md="6">
        <v-card rounded="xl" border elevation="0" class="pa-5" style="height: 100%">
          <div class="text-body-large font-weight-bold mb-1">
            {{ t('order_report.payment_method') }}
          </div>
          <div class="text-body-small text-medium-emphasis mb-3">
            {{ t('order_report.split_by_revenue') }}
          </div>
          <div class="d-flex align-center" style="gap: 16px">
            <div style="width: 130px; height: 130px; flex-shrink: 0">
              <ReportChart
                v-if="paymentStats.length"
                type="doughnut"
                :data="payDonutData"
                :options="payDonutOptions"
              >
                <div class="text-body-small font-weight-bold" style="line-height: 1.2">
                  {{ paymentStats.length }}
                </div>
                <div style="font-size: 9px; opacity: 0.5">methods</div>
              </ReportChart>
            </div>
            <div style="flex: 1">
              <div
                v-for="(item, i) in paymentStats"
                :key="item.label"
                class="d-flex align-center mb-2"
                style="gap: 8px"
              >
                <span class="legend-dot" :style="`background:${payColors[i % payColors.length]}`" />
                <span class="text-body-small text-medium-emphasis" style="flex: 1">
                  {{ item.label }}
                </span>
                <span class="text-body-small font-weight-bold">{{ format(item.revenue) }}</span>
                <v-chip
                  size="x-small"
                  variant="tonal"
                  :color="payChipColors[i % payChipColors.length]"
                  rounded="lg"
                >
                  {{ item.pct }}%
                </v-chip>
              </div>
            </div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Quick insight strip -->
    <v-row density="compact" class="mb-2">
      <v-col cols="12">
        <v-card rounded="xl" border elevation="0" class="pa-4">
          <div class="d-flex align-center flex-wrap" style="gap: 12px">
            <div v-if="peakHour" class="insight-pill">
              <v-icon icon="mdi-fire" color="deep-orange" size="16" />
              <span>
                {{ t('order_report.insights.peak_hour') }}
                <strong>{{ peakHour.label }}</strong>
                ·
                {{ t('order_report.insights.orders_count', { count: peakHour.count }) }}
              </span>
            </div>

            <div v-if="topProduct" class="insight-pill">
              <v-icon icon="mdi-trophy-outline" color="amber-darken-2" size="16" />
              <span>
                {{ t('order_report.insights.top_item') }}
                <strong>{{ topProduct.name }}</strong>
              </span>
            </div>

            <div v-if="stats" class="insight-pill">
              <v-icon icon="mdi-cash-multiple" color="success" size="16" />
              <span>
                {{ t('order_report.insights.total_revenue') }}
                <strong>{{ format(stats.total_revenue ?? 0) }}</strong>
                ·
                {{ t('order_report.insights.orders_count', { count: stats.total_orders }) }}
              </span>
            </div>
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
  const { format } = useCurrency()

  const props = defineProps({
    kpiCards: { type: Array, default: () => [] },
    previousPeriodLabel: { type: String, default: '' },
    orderTypeStats: { type: Array, default: () => [] },
    paymentStats: { type: Array, default: () => [] },
    peakHour: { type: Object, default: null },
    topProduct: { type: Object, default: null },
    stats: { type: Object, default: null }
  })

  // Presentation-only constants, used nowhere else — kept local instead of
  // prop-drilled from the parent.
  const otColors = ['#378ADD', '#1D9E75', '#BA7517', '#D85A30']
  const payChipColors = ['success', 'primary', 'warning', 'error', 'purple']
  const payColors = computed(() => [
    themeColor('success'),
    themeColor('primary'),
    themeColor('warning'),
    themeColor('error'),
    themeColor('purple')
  ])

  const payDonutData = computed(() => ({
    labels: props.paymentStats.map(d => d.label),
    datasets: [
      {
        data: props.paymentStats.map(d => d.revenue),
        backgroundColor: payColors.value.slice(0, props.paymentStats.length),
        borderWidth: 0
      }
    ]
  }))

  const payDonutOptions = {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '72%',
    plugins: {
      legend: { display: false },
      tooltip: { callbacks: { label: ctx => ctx.label + ': ' + format(ctx.parsed) } }
    }
  }
</script>

<style scoped>
  .kpi-card {
    transition: box-shadow 0.2s, transform 0.15s;
  }
  .kpi-card:hover {
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08) !important;
    transform: translateY(-1px);
  }
  .kpi-icon-wrap {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .kpi-value {
    font-size: 1.45rem;
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: -0.5px;
  }
  .kpi-prev {
    opacity: 0.5;
    font-size: 10px;
  }
  .legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 2px;
    flex-shrink: 0;
  }
  .product-bar-track {
    height: 5px;
    background: rgba(0, 0, 0, 0.06);
    border-radius: 4px;
    overflow: hidden;
    margin-bottom: 10px;
  }
  .product-bar-fill {
    height: 100%;
    border-radius: 4px;
    transition: width 0.5s cubic-bezier(0.4, 0, 0.2, 1);
  }
  .insight-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border-radius: 20px;
    background: rgba(var(--v-theme-on-surface), 0.04);
    font-size: 12px;
    color: rgba(var(--v-theme-on-surface), 0.65);
  }
  .insight-pill strong {
    font-weight: 600;
    color: rgba(var(--v-theme-on-surface), 1);
  }
</style>
