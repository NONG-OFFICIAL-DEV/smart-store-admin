<template>
  <div class="d-flex flex-column align-center justify-center pa-10">
    <v-icon icon="mdi-alert-circle-outline" size="44" color="error" />
    <div class="text-body-medium text-medium-emphasis mt-2">{{ message }}</div>
    <v-btn
      class="mt-4"
      variant="tonal"
      color="primary"
      rounded="lg"
      prepend-icon="mdi-refresh"
      @click="emit('retry')"
    >
      {{ $t('btn.retry') }}
    </v-btn>
  </div>
</template>

<script setup>
  defineProps({
    message: { type: String, required: true }
  })
  const emit = defineEmits(['retry'])
</script>
