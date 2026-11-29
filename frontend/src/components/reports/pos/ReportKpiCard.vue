<template>
  <v-card rounded="xl" border elevation="0" class="pa-4 h-100 report-kpi-card">
    <div class="text-body-small text-medium-emphasis font-weight-medium mb-2">{{ label }}</div>
    <div class="text-headline-small font-weight-black">{{ primaryValue }}</div>
    <div v-if="secondaryValue" class="text-body-small text-grey">{{ secondaryValue }}</div>
    <div v-if="trendPct !== null" class="d-flex align-center mt-2" style="gap: 6px">
      <v-chip
        size="x-small"
        rounded="lg"
        variant="tonal"
        :color="trendPct >= 0 ? 'success' : 'error'"
      >
        <v-icon start size="10">{{ trendPct >= 0 ? 'mdi-trending-up' : 'mdi-trending-down' }}</v-icon>
        {{ Math.abs(trendPct) }}%
      </v-chip>
      <span v-if="trendLabel" class="text-body-small text-medium-emphasis">{{ trendLabel }}</span>
    </div>
  </v-card>
</template>

<script setup>
  defineProps({
    label: { type: String, required: true },
    primaryValue: { type: String, required: true },
    secondaryValue: { type: String, default: '' },
    // null = no previous-period data to compare against (hidden, not "0%").
    trendPct: { type: Number, default: null },
    trendLabel: { type: String, default: '' }
  })
</script>

<style scoped>
  .report-kpi-card {
    transition: transform 0.15s ease, box-shadow 0.15s ease;
  }
  .report-kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.07) !important;
  }
</style>
