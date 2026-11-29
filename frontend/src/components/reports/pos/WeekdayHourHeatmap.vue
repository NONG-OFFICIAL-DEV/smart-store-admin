<template>
  <div class="heatmap-wrap">
    <div class="heatmap-hours">
      <span class="heatmap-corner" />
      <span v-for="h in 24" :key="h" class="heatmap-hour-label">{{ h - 1 }}</span>
    </div>
    <div v-for="day in 7" :key="day" class="heatmap-row">
      <span class="heatmap-day-label">{{ weekdayLabels[day - 1] }}</span>
      <v-tooltip
        v-for="h in 24"
        :key="h"
        :text="`${weekdayLabels[day - 1]} ${h - 1}:00 — ${cellCount(day - 1, h - 1)} orders`"
      >
        <template #activator="{ props: tooltipProps }">
          <span
            v-bind="tooltipProps"
            class="heatmap-cell"
            :style="`background: rgba(var(--v-theme-primary), ${cellOpacity(day - 1, h - 1)})`"
          />
        </template>
      </v-tooltip>
    </div>
  </div>
</template>

<script setup>
  import { computed } from 'vue'
  import { useI18n } from 'vue-i18n'

  const props = defineProps({
    // [{ weekday, hour, orders }] — weekday 0=Sunday..6=Saturday (Postgres
    // EXTRACT(DOW) convention, matches what PosReportsService::sales()
    // returns as-is).
    data: { type: Array, default: () => [] }
  })

  const { t } = useI18n()
  const weekdayLabels = computed(() => [
    t('common.weekday_short.sun'),
    t('common.weekday_short.mon'),
    t('common.weekday_short.tue'),
    t('common.weekday_short.wed'),
    t('common.weekday_short.thu'),
    t('common.weekday_short.fri'),
    t('common.weekday_short.sat')
  ])

  const grid = computed(() => {
    const map = {}
    for (const row of props.data) map[`${row.weekday}:${row.hour}`] = row.orders
    return map
  })

  const max = computed(() => Math.max(1, ...props.data.map(d => d.orders)))

  function cellCount(weekday, hour) {
    return grid.value[`${weekday}:${hour}`] ?? 0
  }

  function cellOpacity(weekday, hour) {
    const count = cellCount(weekday, hour)
    return count === 0 ? 0.04 : Math.min(1, 0.15 + (count / max.value) * 0.85)
  }
</script>

<style scoped>
  .heatmap-wrap {
    overflow-x: auto;
  }
  .heatmap-hours,
  .heatmap-row {
    display: grid;
    grid-template-columns: 36px repeat(24, 1fr);
    gap: 2px;
    align-items: center;
  }
  .heatmap-corner {
    width: 36px;
  }
  .heatmap-hour-label {
    font-size: 9px;
    text-align: center;
    color: rgba(var(--v-theme-on-surface), 0.5);
  }
  .heatmap-day-label {
    font-size: 11px;
    font-weight: 600;
    color: rgba(var(--v-theme-on-surface), 0.7);
  }
  .heatmap-cell {
    height: 16px;
    border-radius: 3px;
    min-width: 14px;
  }
  .heatmap-row {
    margin-bottom: 2px;
  }
</style>
