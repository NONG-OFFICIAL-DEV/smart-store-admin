<template>
  <AppDrawer
    :model-value="modelValue"
    :persistent="loading"
    :confirm-close="() => confirmDiscard(isDirty)"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <template #title>
      {{ isEdit ? t('modifier_group_templates.drawer.edit_title') : t('modifier_group_templates.drawer.add_title') }}
    </template>
    <template #subtitle>{{ t('modifier_group_templates.drawer.subtitle') }}</template>

    <v-alert
      v-if="formError"
      type="error"
      variant="tonal"
      density="compact"
      rounded="lg"
      class="mb-4"
      :text="formError"
    />

    <!-- 1. Name EN/KM -->
    <v-row density="compact" class="mb-2 py-2">
      <v-col cols="12" sm="6">
        <v-text-field
          v-model="form.name"
          :label="t('modifiers.drawer.name_label') + ' *'"
          variant="outlined"
          rounded="lg"
          density="comfortable"
          hide-details
          maxlength="100"
        />
      </v-col>
      <v-col cols="12" sm="6">
        <v-text-field
          v-model="form.name_km"
          :label="t('modifiers.drawer.name_km_label')"
          variant="outlined"
          rounded="lg"
          density="comfortable"
          hide-details
          maxlength="100"
        />
      </v-col>
    </v-row>

    <!-- 2. How many can be picked -->
    <div class="text-body-medium font-weight-medium mt-4 mb-2">{{ t('modifiers.drawer.pick_label') }}</div>
    <v-row density="compact">
      <v-col cols="6">
        <v-card
          variant="outlined"
          rounded="lg"
          class="pa-3 pick-card"
          :class="form.selection_type === 'single' ? 'pick-card--active' : ''"
          @click="form.selection_type = 'single'"
        >
          <div class="d-flex align-center ga-2 mb-1">
            <v-icon
              :icon="form.selection_type === 'single' ? 'mdi-radiobox-marked' : 'mdi-radiobox-blank'"
              color="primary"
              size="20"
            />
            <span class="text-body-medium font-weight-medium">{{ t('modifiers.drawer.pick_one') }}</span>
          </div>
          <div class="text-body-small text-medium-emphasis">{{ t('modifiers.drawer.pick_one_hint') }}</div>
        </v-card>
      </v-col>
      <v-col cols="6">
        <v-card
          variant="outlined"
          rounded="lg"
          class="pa-3 pick-card"
          :class="form.selection_type === 'multiple' ? 'pick-card--active' : ''"
          @click="form.selection_type = 'multiple'"
        >
          <div class="d-flex align-center ga-2 mb-1">
            <v-icon
              :icon="form.selection_type === 'multiple' ? 'mdi-checkbox-marked' : 'mdi-checkbox-blank-outline'"
              color="primary"
              size="20"
            />
            <span class="text-body-medium font-weight-medium">{{ t('modifiers.drawer.pick_several') }}</span>
          </div>
          <div class="text-body-small text-medium-emphasis">{{ t('modifiers.drawer.pick_several_hint') }}</div>
        </v-card>
      </v-col>
    </v-row>

    <div v-if="form.selection_type === 'multiple'" class="d-flex align-center justify-space-between mt-3 mb-2 px-1">
      <span class="text-body-medium">{{ t('modifiers.drawer.up_to_label') }}</span>
      <div class="d-flex align-center ga-2">
        <v-btn
          icon="mdi-minus"
          size="x-small"
          variant="tonal"
          :disabled="form.max_selections <= 2"
          @click="form.max_selections = Math.max(2, form.max_selections - 1)"
        />
        <span class="text-body-large font-weight-bold text-center" style="min-width: 1.5em">
          {{ form.max_selections }}
        </span>
        <v-btn
          icon="mdi-plus"
          size="x-small"
          variant="tonal"
          :disabled="form.max_selections >= 10"
          @click="form.max_selections = Math.min(10, form.max_selections + 1)"
        />
        <span class="text-body-small text-medium-emphasis">{{ t('modifiers.drawer.options_suffix') }}</span>
      </div>
    </div>

    <v-divider class="my-4" />

    <!-- 3. Required -->
    <div class="d-flex align-center justify-space-between pa-3 rounded-lg bg-surface-light mb-3">
      <div>
        <div class="text-body-medium font-weight-medium">{{ t('modifiers.group.required_toggle') }}</div>
        <div class="text-body-small text-medium-emphasis">{{ t('modifiers.drawer.required_hint') }}</div>
      </div>
      <v-switch v-model="form.is_required" color="primary" hide-details inset />
    </div>

    <!-- 4. Allow custom number — Pick one only -->
    <div
      v-if="form.selection_type === 'single'"
      class="d-flex align-center justify-space-between pa-3 rounded-lg bg-surface-light mb-4"
    >
      <div>
        <div class="text-body-medium font-weight-medium">{{ t('modifiers.drawer.allow_custom_label') }}</div>
        <div class="text-body-small text-medium-emphasis">{{ t('modifiers.drawer.allow_custom_hint') }}</div>
      </div>
      <v-switch v-model="form.allow_custom_value" color="primary" hide-details inset />
    </div>

    <!-- 5. Business types -->
    <v-select
      v-model="form.business_type_ids"
      :items="businessTypeStore.businessTypes"
      item-title="name"
      item-value="id"
      :label="t('modifier_group_templates.drawer.business_types_label')"
      :placeholder="t('modifier_group_templates.drawer.business_types_placeholder')"
      variant="outlined"
      rounded="lg"
      density="comfortable"
      multiple
      chips
      closable-chips
      hide-details
      class="mb-4"
    />

    <div class="d-flex align-center justify-space-between pa-3 rounded-lg bg-surface-light mb-4">
      <div>
        <div class="text-body-medium font-weight-medium">{{ t('modifier_group_templates.drawer.is_active_label') }}</div>
        <div class="text-body-small text-medium-emphasis">{{ t('modifier_group_templates.drawer.is_active_hint') }}</div>
      </div>
      <v-switch v-model="form.is_active" color="primary" hide-details inset />
    </div>

    <!-- 6. Choices — no availability toggle, every copied option starts
         available; price here is only a STARTING price a tenant's copy
         gets, freely editable after. -->
    <div class="text-body-medium font-weight-medium mb-2">{{ t('modifiers.drawer.choices_label') }}</div>

    <div class="d-flex align-center ga-2 mb-1 px-1 choice-header">
      <span class="choice-drag-spacer" />
      <span class="choice-name text-body-small text-medium-emphasis font-weight-medium">
        {{ t('modifiers.drawer.choice_header_name') }}
      </span>
      <span class="choice-price text-body-small text-medium-emphasis font-weight-medium">
        {{ t('modifier_group_templates.drawer.choice_header_price') }}
      </span>
      <span class="choice-flag text-body-small text-medium-emphasis font-weight-medium">
        {{ t('modifiers.drawer.choice_header_default') }}
      </span>
      <span class="choice-delete-spacer" />
    </div>

    <draggable v-model="form.options" item-key="_key" handle=".choice-drag" tag="div">
      <template #item="{ element: choice, index }">
        <div class="d-flex align-center ga-2 mb-2">
          <v-icon icon="mdi-drag-vertical" class="choice-drag" style="cursor: grab" size="20" />
          <v-text-field
            :ref="el => setChoiceRef(el, choice._key)"
            v-model="choice.name"
            :placeholder="t('modifiers.drawer.choice_name_placeholder')"
            variant="outlined"
            density="compact"
            rounded="lg"
            hide-details
            class="choice-name"
          />
          <v-text-field
            v-model="choice.price_adjustment"
            type="text"
            inputmode="decimal"
            prefix="+$"
            placeholder="0.00"
            variant="outlined"
            density="compact"
            rounded="lg"
            hide-details
            class="choice-price"
          />
          <v-radio
            v-if="form.selection_type === 'single'"
            :model-value="choice.is_default"
            :value="true"
            color="primary"
            density="compact"
            hide-details
            class="choice-flag"
            @click="setOnlyDefault(index)"
          />
          <v-checkbox-btn
            v-else
            v-model="choice.is_default"
            color="primary"
            density="compact"
            hide-details
            class="choice-flag"
          />
          <v-btn
            icon="mdi-delete-outline"
            size="small"
            variant="text"
            color="error"
            @click="removeChoice(index)"
          />
        </div>
      </template>
    </draggable>

    <v-btn
      variant="tonal"
      rounded="lg"
      class="text-none mb-3"
      prepend-icon="mdi-plus"
      @click="addChoice"
    >
      {{ t('modifiers.drawer.add_choice') }}
    </v-btn>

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
        :disabled="!!liveValidationError"
        @click="submit"
      >
        {{ t('modifier_group_templates.drawer.save_template') }}
      </v-btn>
    </template>
  </AppDrawer>
</template>

<script setup>
  import { ref, computed, watch, onMounted, nextTick } from 'vue'
  import { useI18n } from 'vue-i18n'
  import draggable from 'vuedraggable'
  import { useTouchDevice } from '@/composables/useTouchDevice.js'
  import { useSettingsForm } from '@/composables/useSettingsForm.js'
  import { useConfirmDiscard } from '@/composables/useConfirmDiscard.js'
  import { useBusinessTypeStore } from '@/stores/businessTypeStore'
  import AppDrawer from '@/components/common/AppDrawer.vue'

  const { t } = useI18n()
  const { isTouch } = useTouchDevice()
  const { confirmDiscard } = useConfirmDiscard()
  const businessTypeStore = useBusinessTypeStore()

  const props = defineProps({
    modelValue: { type: Boolean, default: false },
    template: { type: Object, default: null },
    loading: { type: Boolean, default: false }
  })

  onMounted(() => {
    if (!businessTypeStore.businessTypes.length) {
      businessTypeStore.fetchBusinessTypes()
    }
  })

  const emit = defineEmits(['update:modelValue', 'saved'])

  const isEdit = computed(() => !!props.template?.id)
  const formError = ref(null)

  let keyCounter = 0
  const makeKey = () => `c${Date.now()}_${keyCounter++}`

  const defaultForm = () => ({
    name: '',
    name_km: '',
    selection_type: 'single',
    max_selections: 3,
    is_required: false,
    allow_custom_value: false,
    custom_suffix: '%',
    business_type_ids: [],
    is_active: true,
    options: []
  })

  const { form, isDirty, load, commit } = useSettingsForm(defaultForm())

  watch(
    () => props.modelValue,
    open => {
      if (!open) return
      formError.value = null
      if (props.template) {
        load({
          ...defaultForm(),
          name: props.template.name ?? '',
          name_km: props.template.name_km ?? '',
          selection_type: props.template.selection_type ?? 'single',
          max_selections: props.template.max_selections ?? 3,
          is_required: props.template.is_required ?? false,
          allow_custom_value: props.template.allow_custom_value ?? false,
          custom_suffix: props.template.custom_suffix || '%',
          business_type_ids: (props.template.business_types ?? []).map(b => b.id),
          is_active: props.template.is_active !== false,
          options: (props.template.option_templates ?? []).map(o => ({
            _key: makeKey(),
            id: o.id,
            name: o.name,
            price_adjustment: Number(o.price_adjustment ?? 0),
            is_default: !!o.is_default
          }))
        })
      } else {
        load(defaultForm())
      }
    },
    { immediate: true }
  )

  // ── Choices ───────────────────────────────────────────────────────────────
  const choiceInputRefs = {}
  function setChoiceRef(el, key) {
    if (el) choiceInputRefs[key] = el
    else delete choiceInputRefs[key]
  }

  function addChoice() {
    const key = makeKey()
    form.options.push({
      _key: key,
      id: null,
      name: '',
      price_adjustment: '0',
      is_default: false
    })
    if (!isTouch.value) {
      nextTick(() => choiceInputRefs[key]?.focus?.())
    }
  }

  function removeChoice(index) {
    form.options.splice(index, 1)
  }

  // Pick one — at most one default, so setting one clears every other row.
  function setOnlyDefault(index) {
    form.options.forEach((o, i) => {
      o.is_default = i === index
    })
  }

  // ── Validation ────────────────────────────────────────────────────────────
  function validate() {
    if (!form.name?.trim()) return t('modifiers.drawer.error_name_required')
    if (!form.options.length) return t('modifiers.drawer.error_need_one_choice')
    if (form.options.some(o => !o.name?.trim())) return t('modifiers.drawer.error_choice_name_required')

    const names = form.options.map(o => o.name.trim().toLowerCase())
    if (new Set(names).size !== names.length) return t('modifiers.drawer.error_choice_name_unique')

    if (form.selection_type === 'single') {
      const defaults = form.options.filter(o => o.is_default).length
      if (defaults > 1) return t('modifiers.drawer.error_one_default')
    }

    if (form.selection_type === 'multiple' && form.max_selections > form.options.length) {
      return t('modifiers.drawer.error_max_too_high')
    }

    return null
  }

  const liveValidationError = computed(() => validate())

  // ── Save / close ──────────────────────────────────────────────────────────
  async function close() {
    if (props.loading) return
    if (!(await confirmDiscard(isDirty.value))) return
    emit('update:modelValue', false)
  }

  async function submit() {
    const err = validate()
    if (err) {
      formError.value = err
      return
    }
    formError.value = null

    const payload = {
      ...(isEdit.value ? { id: props.template.id } : {}),
      name: form.name.trim(),
      name_km: form.name_km?.trim() || null,
      selection_type: form.selection_type,
      max_selections: form.selection_type === 'multiple' ? form.max_selections : null,
      is_required: form.is_required,
      allow_custom_value: form.selection_type === 'single' ? form.allow_custom_value : false,
      custom_suffix: form.selection_type === 'single' && form.allow_custom_value ? form.custom_suffix : null,
      business_type_ids: form.business_type_ids,
      is_active: form.is_active,
      options: form.options.map((o, i) => ({
        ...(o.id ? { id: o.id } : {}),
        name: o.name.trim(),
        price_adjustment: Number(o.price_adjustment) || 0,
        is_default: !!o.is_default,
        sort_order: i
      }))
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
  .pick-card {
    cursor: pointer;
    transition:
      border-color 0.15s,
      background-color 0.15s;
  }
  .pick-card--active {
    border-color: rgb(var(--v-theme-primary)) !important;
    background: rgba(var(--v-theme-primary), 0.08);
  }
  .choice-name {
    flex: 2;
    min-width: 0;
  }
  .choice-price {
    flex: 0 0 100px;
  }
  .choice-flag {
    flex: 0 0 auto;
  }
  .choice-header {
    padding-inline-start: 2px;
  }
  .choice-drag-spacer {
    width: 20px;
    flex: 0 0 20px;
  }
  .choice-delete-spacer {
    width: 40px;
    flex: 0 0 40px;
  }
</style>
