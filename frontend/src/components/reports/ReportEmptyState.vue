<template>
  <div class="report-empty-state d-flex flex-column align-center justify-center pa-10">
    <v-icon :icon="icon" size="44" color="grey-lighten-1" />
    <div class="text-body-medium text-medium-emphasis mt-2">{{ title }}</div>
    <div v-if="subtitle" class="text-body-small text-disabled mt-1">{{ subtitle }}</div>
  </div>
</template>

<script setup>
  defineProps({
    icon: { type: String, default: 'mdi-chart-box-outline' },
    title: { type: String, required: true },
    subtitle: { type: String, default: '' }
  })
</script>
