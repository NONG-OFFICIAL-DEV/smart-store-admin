<template>
  <AppDrawer
    :model-value="modelValue"
    width="420"
    :persistent="loading"
    :confirm-close="() => confirmDiscard(isDirty)"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <template #title>
      {{ isEdit ? t('categories.drawer.edit_title') : t('categories.drawer.add_title') }}
    </template>
    <template #subtitle>{{ t('categories.drawer.subtitle') }}</template>

    <v-alert
      v-if="formError"
      type="error"
      variant="tonal"
      density="compact"
      rounded="lg"
      class="mb-4"
      :text="formError"
    />

    <!-- Name EN/KM -->
    <v-row density="compact" class="mb-2 py-2">
      <v-col cols="12" sm="6">
        <v-text-field
          v-model="form.name"
          :label="t('categories.drawer.name_label') + ' *'"
          variant="outlined"
          rounded="lg"
          density="comfortable"
          hide-details
          maxlength="100"
          :autofocus="!isTouch"
        />
      </v-col>
      <v-col cols="12" sm="6">
        <v-text-field
          v-model="form.name_km"
          :label="t('categories.drawer.name_km_label')"
          variant="outlined"
          rounded="lg"
          density="comfortable"
          hide-details
          maxlength="100"
        />
      </v-col>
    </v-row>

    <!-- Icon picker — shown as the round badge on the POS category pill
         (see PosProductGrid.vue); falls back to a generic cutlery icon
         when nothing's picked, so this is left unselected by default
         rather than pre-selecting that fallback into every new category. -->
    <div class="mb-4">
      <label class="text-body-medium font-weight-medium text-medium-emphasis mb-2 d-block">
        {{ t('categories.drawer.icon_label') }}
      </label>
      <div class="icon-picker">
        <button
          v-for="icon in ICON_OPTIONS"
          :key="icon"
          type="button"
          class="icon-picker__tile"
          :class="{ 'icon-picker__tile--selected': form.icon === icon }"
          :aria-pressed="form.icon === icon"
          :aria-label="icon"
          @click="form.icon = form.icon === icon ? '' : icon"
        >
          <v-icon :icon="icon" size="18" />
        </button>
      </div>
    </div>

    <v-select
      v-model="form.type"
      :items="typeOptions"
      item-title="title"
      item-value="value"
      :label="t('categories.drawer.type_label')"
      variant="outlined"
      rounded="lg"
      density="comfortable"
      clearable
      hide-details
      class="mb-4"
    />

    <v-divider class="my-4" />

    <div class="d-flex align-center justify-space-between pa-3 rounded-lg bg-surface-light mb-3">
      <div>
        <div class="text-body-medium font-weight-medium">{{ t('categories.drawer.show_on_pos') }}</div>
        <div class="text-body-small text-medium-emphasis">{{ t('categories.drawer.show_on_pos_hint') }}</div>
      </div>
      <v-switch v-model="form.show_on_pos" color="primary" hide-details inset />
    </div>

    <div class="d-flex align-center justify-space-between pa-3 rounded-lg bg-surface-light mb-4">
      <div>
        <div class="text-body-medium font-weight-medium">{{ t('categories.drawer.show_on_emenu') }}</div>
        <div class="text-body-small text-medium-emphasis">{{ t('categories.drawer.show_on_emenu_hint') }}</div>
      </div>
      <v-switch v-model="form.show_on_emenu" color="primary" hide-details inset />
    </div>

    <template #footer>
      <v-btn
        variant="tonal"
        rounded="lg"
        class="flex-grow-1 text-none"
        :disabled="loading"
        @click="close"
      >
        {{ t('btn.cancel') }}
      </v-btn>
      <v-btn
        color="primary"
        variant="flat"
        rounded="lg"
        class="flex-grow-1 text-none"
        :loading="loading"
        @click="submit"
      >
        {{ t('categories.drawer.save_category') }}
      </v-btn>
    </template>
  </AppDrawer>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { useTouchDevice } from '@/composables/useTouchDevice.js'
  import { useSettingsForm } from '@/composables/useSettingsForm.js'
  import { useConfirmDiscard } from '@/composables/useConfirmDiscard.js'
  import AppDrawer from '@/components/common/AppDrawer.vue'

  const { t } = useI18n()
  const { isTouch } = useTouchDevice()
  const { confirmDiscard } = useConfirmDiscard()

  const props = defineProps({
    modelValue: { type: Boolean, default: false },
    category: { type: Object, default: null },
    loading: { type: Boolean, default: false }
  })

  const emit = defineEmits(['update:modelValue', 'saved'])

  // food | drink | dessert | alcohol | other — also drives platform
  // reports and (later) a default printer-routing suggestion (drink ->
  // bar, food -> kitchen). Same value set as CategoryTemplateDrawer.vue.
  const typeOptions = computed(() =>
    ['food', 'drink', 'dessert', 'alcohol', 'other'].map(value => ({
      value,
      title: t(`categories.type.${value}`)
    }))
  )

  const isEdit = computed(() => !!props.category?.id)
  const formError = ref(null)

  // ~24 food/drink icons for the POS category pill badge (see
  // PosProductGrid.vue) — mdi-silverware-fork-knife is the fallback shown
  // when a category has none of these picked, but isn't pre-selected here.
  const ICON_OPTIONS = [
    'mdi-silverware-fork-knife',
    'mdi-food-variant',
    'mdi-food-outline',
    'mdi-noodles',
    'mdi-rice',
    'mdi-bowl-mix',
    'mdi-coffee',
    'mdi-coffee-outline',
    'mdi-cup',
    'mdi-tea',
    'mdi-glass-cocktail',
    'mdi-glass-wine',
    'mdi-beer',
    'mdi-bottle-soda-classic',
    'mdi-cake-variant',
    'mdi-cupcake',
    'mdi-ice-cream',
    'mdi-fish',
    'mdi-food-drumstick',
    'mdi-food-steak',
    'mdi-pizza',
    'mdi-hamburger',
    'mdi-bread-slice',
    'mdi-fruit-watermelon'
  ]

  const defaultForm = () => ({
    name: '',
    name_km: '',
    icon: '',
    type: null,
    show_on_pos: true,
    show_on_emenu: true
  })

  const { form, isDirty, load, commit } = useSettingsForm(defaultForm())

  watch(
    () => props.modelValue,
    open => {
      if (!open) return
      formError.value = null
      if (props.category) {
        load({
          name: props.category.name ?? '',
          name_km: props.category.name_km ?? '',
          icon: props.category.icon ?? '',
          type: props.category.type ?? null,
          show_on_pos: props.category.show_on_pos !== false,
          show_on_emenu: props.category.show_on_emenu !== false
        })
      } else {
        load(defaultForm())
      }
    },
    { immediate: true }
  )

  async function close() {
    if (props.loading) return
    if (!(await confirmDiscard(isDirty.value))) return
    emit('update:modelValue', false)
  }

  async function submit() {
    if (!form.name?.trim()) {
      formError.value = t('categories.drawer.error_name_required')
      return
    }
    formError.value = null

    const payload = {
      ...(isEdit.value ? { id: props.category.id } : {}),
      name: form.name.trim(),
      name_km: form.name_km?.trim() || null,
      icon: form.icon || null,
      type: form.type || null,
      show_on_pos: form.show_on_pos,
      show_on_emenu: form.show_on_emenu
    }

    await new Promise((resolve, reject) => emit('saved', payload, { resolve, reject }))
      .then(() => {
        commit()
        emit('update:modelValue', false)
      })
      .catch(error => {
        const serverErrors = error?.response?.data?.errors
        formError.value = serverErrors
          ? Object.values(serverErrors).flat().join(' ')
          : null
      })
  }
</script>

<style scoped>
  .icon-picker {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }
  .icon-picker__tile {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    background: rgba(var(--v-theme-on-surface), 0.04);
    color: rgba(var(--v-theme-on-surface), 0.7);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
      border-color 0.15s,
      background-color 0.15s,
      color 0.15s;
  }
  .icon-picker__tile--selected {
    border-color: rgb(var(--v-theme-primary));
    background: rgba(var(--v-theme-primary), 0.12);
    color: rgb(var(--v-theme-primary));
  }
</style>
