<template>
  <div class="donut-wrap">
    <ReportChart type="doughnut" :data="chartData" :options="chartOptions">
      <span class="donut-pct">{{ pct }}%</span>
      <span class="donut-label">{{ label }}</span>
    </ReportChart>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { themeColor } from '@/utils/themeColor'
import ReportChart from './ReportChart.vue'

const { t } = useI18n()

const props = defineProps({
  inStock:    { type: Number, default: 0 },
  lowStock:   { type: Number, default: 0 },
  outOfStock: { type: Number, default: 0 },
  label:      { type: String, default: undefined }
})

const total = computed(() => props.inStock + props.lowStock + props.outOfStock)
const pct   = computed(() =>
  total.value > 0 ? Math.round((props.inStock / total.value) * 100) : 0
)
// Prop defaults can't call `t()` directly — defineProps() default factories
// are hoisted out of setup(), so they can't close over the useI18n() `t`.
const label = computed(() => props.label ?? t('inventory_report.status.in_stock'))

const isEmpty = computed(() => total.value === 0)

const chartData = computed(() => ({
  datasets: [{
    data: isEmpty.value
      ? [1]
      : [props.inStock, props.lowStock, props.outOfStock],
    backgroundColor: isEmpty.value
      ? ['#e2e8f0']
      : [themeColor('success'), themeColor('warning'), themeColor('error')],
    borderWidth: 0,
    hoverOffset: isEmpty.value ? 0 : 4
  }]
}))

const chartOptions = computed(() => ({
  cutout: '72%',
  plugins: { tooltip: { enabled: !isEmpty.value }, legend: { display: false } },
  animation: { duration: 600, easing: 'easeInOutQuart' }
}))
</script>

<style scoped>
.donut-wrap {
  position: relative;
  width: 120px;
  height: 120px;
  flex-shrink: 0;
}

.donut-pct {
  font-size: 1.25rem;
  font-weight: 900;
  line-height: 1;
}

.donut-label {
  font-size: 9px;
  letter-spacing: 0.06em;
  color: rgba(0, 0, 0, 0.45);
  margin-top: 2px;
}
</style>
