<template>
  <div class="report-bar-row mb-2">
    <div class="d-flex align-center mb-1" style="gap: 8px">
      <span class="text-body-medium" style="flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap">
        {{ label }}
      </span>
      <span class="text-body-small font-weight-bold">{{ valueLabel }}</span>
      <span v-if="pct !== null" class="text-body-small text-medium-emphasis" style="min-width: 36px; text-align: right">
        {{ pct }}%
      </span>
    </div>
    <div class="report-bar-track">
      <div class="report-bar-fill" :style="`width:${pct ?? 0}%; background:${color}`" />
    </div>
  </div>
</template>

<script setup>
  defineProps({
    label: { type: String, required: true },
    valueLabel: { type: String, required: true },
    pct: { type: Number, default: null },
    color: { type: String, default: 'rgb(var(--v-theme-primary))' }
  })
</script>

<style scoped>
  .report-bar-track {
    height: 6px;
    border-radius: 999px;
    background: rgba(var(--v-theme-on-surface), 0.08);
    overflow: hidden;
  }
  .report-bar-fill {
    height: 100%;
    border-radius: 999px;
    transition: width 0.4s ease;
  }
</style>
