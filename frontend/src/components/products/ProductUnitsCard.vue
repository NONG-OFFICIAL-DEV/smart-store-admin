<template>
  <v-card rounded="lg" border elevation="0" class="mb-4">
    <!-- Header -->
    <div class="d-flex align-center justify-space-between px-4 mb-1">
      <div>
        <p class="text-body-large font-weight-semibold mb-0">
          {{ $t('unit.title') }}
        </p>
        <p class="text-body-small text-grey mb-0">{{ $t('unit.manage_hint') }}</p>
      </div>
      <v-btn
        size="small"
        color="primary"
        variant="tonal"
        prepend-icon="mdi-plus"
        rounded="lg"
        @click="openCreate"
      >
        {{ t('unit.add_unit') }}
      </v-btn>
    </div>
    <v-divider />

    <!-- "How units work" — collapsed by default, expands on click -->
    <div class="px-5 mt-3 mb-2">
      <button
        type="button"
        class="how-units-toggle"
        @click="howUnitsOpen = !howUnitsOpen"
      >
        <v-icon icon="mdi-information-outline" size="16" color="primary" />
        <span class="text-body-small font-weight-medium text-primary">
          {{ t('unit.how_title') }}
        </span>
        <v-icon
          :icon="howUnitsOpen ? 'mdi-chevron-up' : 'mdi-chevron-down'"
          size="18"
          color="primary"
        />
      </button>
      <v-expand-transition>
        <v-alert
          v-if="howUnitsOpen"
          type="info"
          variant="tonal"
          density="compact"
          rounded="lg"
          class="mt-2"
        >
          {{ t('unit.how_desc') }}
        </v-alert>
      </v-expand-transition>
    </div>
    <v-divider />

    <!-- Loading skeletons -->
    <div v-if="!isDraft && unitStore.loading" class="pa-3 d-flex flex-column" style="gap: 8px">
      <v-skeleton-loader
        v-for="n in 2"
        :key="n"
        type="list-item-two-line"
        rounded="lg"
      />
    </div>

    <!-- Empty state -->
    <div v-else-if="!sortedUnits.length" class="text-center py-10">
      <v-icon
        icon="mdi-package-variant-remove"
        size="52"
        color="grey-lighten-1"
        class="mb-3"
      />
      <div class="text-body-medium font-weight-medium text-grey mb-1">
        {{ t('unit.no_data') }}
      </div>
      <p class="text-body-small text-grey mb-4">{{ t('unit.no_data_desc') }}</p>
      <v-btn
        color="primary"
        variant="flat"
        size="small"
        rounded="lg"
        prepend-icon="mdi-plus"
        @click="openCreate"
      >
        {{ t('unit.add_first_unit') }}
      </v-btn>
    </div>

    <!-- Unit table — same shape as the Sizes table above it, for a
         consistent look across every list on this page. -->
    <v-table v-else density="comfortable">
      <thead>
        <tr>
          <th>{{ t('unit.headers.unit') }}</th>
          <th>{{ t('unit.headers.qty') }}</th>
          <th>{{ t('unit.headers.retail') }}</th>
          <th>{{ t('unit.headers.wholesale') }}</th>
          <th>{{ t('unit.cost_price') }}</th>
          <th>{{ t('unit.headers.margin') }}</th>
          <th class="text-center">{{ t('unit.headers.active') }}</th>
          <th class="text-end">{{ t('products.detail.edit') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in sortedUnits" :key="item.id">
          <td>
            <div class="d-flex align-center flex-wrap" style="gap: 6px">
              <span class="font-weight-medium">
                {{ item.unit_label || item.unit_name }}
              </span>
              <v-chip
                v-if="item.is_base_unit"
                size="x-small"
                color="success"
                variant="tonal"
              >
                {{ t('unit.base') }}
              </v-chip>
            </div>
          </td>
          <td>× {{ item.qty_per_base }}</td>
          <td>{{ format(item.retail_price) }}</td>
          <td>
            <span v-if="item.wholesale_price">{{ format(item.wholesale_price) }}</span>
            <span v-else class="text-medium-emphasis">—</span>
          </td>
          <td>
            <span v-if="item.cost_price">{{ format(item.cost_price) }}</span>
            <span v-else class="text-medium-emphasis">—</span>
          </td>
          <td>
            <v-chip
              v-if="item.cost_price"
              :color="marginColor(item)"
              size="x-small"
              variant="tonal"
            >
              {{ marginPct(item.retail_price, item.cost_price) }}%
            </v-chip>
            <span v-else class="text-medium-emphasis">—</span>
          </td>
          <td class="text-center">
            <v-switch
              :model-value="item.is_active"
              color="success"
              density="compact"
              hide-details
              @change="toggleActive(item)"
            />
          </td>
          <td class="text-end">
            <v-btn
              icon="mdi-pencil-outline"
              size="small"
              variant="text"
              @click="openEdit(item)"
            />
            <v-btn
              icon="mdi-delete-outline"
              size="small"
              variant="text"
              color="error"
              @click="confirmDelete(item)"
            />
          </td>
        </tr>
      </tbody>
    </v-table>

    <!-- Dialog -->
    <ProductUnitDialog
      v-model="dialog"
      :unit="selectedUnit"
      :loading="saving"
      @save="handleSave"
    />
  </v-card>
</template>

<script setup>
  import { ref, computed, onMounted } from 'vue'
  import { useProductUnitStore } from '@/stores/productUnitStore'
  import { useAppUtils } from '@nong-official-dev/core'
  import { useI18n } from 'vue-i18n'
  import { useCurrency } from '@/composables/useCurrency_v2.js'
  import ProductUnitDialog from '@/components/products/ProductUnitDialog.vue'

  const props = defineProps({
    // null/absent = the product doesn't exist yet (create mode) — units are
    // held locally and only persisted via flush(), once the real id exists.
    productId: { type: [String, Number], default: null }
  })

  const { format } = useCurrency()
  const { t } = useI18n()
  const { confirm, notif } = useAppUtils()
  const unitStore = useProductUnitStore()

  const howUnitsOpen = ref(false)
  const dialog = ref(false)
  const selectedUnit = ref(null)
  const saving = ref(false)

  const isDraft = computed(() => !props.productId)
  const draftUnits = ref([])
  let draftCounter = 0

  const sortedUnits = computed(() =>
    [...(isDraft.value ? draftUnits.value : unitStore.units)].sort(
      (a, b) => a.qty_per_base - b.qty_per_base
    )
  )

  const marginPct = (sell, cost) => (((sell - cost) / sell) * 100).toFixed(1)

  const marginColor = item => {
    const pct = marginPct(item.retail_price, item.cost_price)
    if (pct >= 30) return 'success'
    if (pct >= 10) return 'warning'
    return 'error'
  }

  const openCreate = () => {
    selectedUnit.value = null
    dialog.value = true
  }
  const openEdit = unit => {
    selectedUnit.value = { ...unit }
    dialog.value = true
  }

  const handleSave = async payload => {
    // No product to attach to yet — hold it in the local draft list;
    // flush() persists these for real right after the product is created.
    if (isDraft.value) {
      if (payload.id) {
        const idx = draftUnits.value.findIndex(u => u.id === payload.id)
        if (idx !== -1)
          draftUnits.value[idx] = { ...draftUnits.value[idx], ...payload }
      } else {
        draftUnits.value.push({
          ...payload,
          id: `draft-${draftCounter++}`,
          is_base_unit: payload.is_base_unit ?? draftUnits.value.length === 0
        })
      }
      dialog.value = false
      notif(payload.id ? 'Unit updated' : 'Unit added', { type: 'success' })
      return
    }

    saving.value = true
    try {
      if (payload.id) {
        await unitStore.updateUnit(props.productId, payload.id, payload)
        notif('Unit updated', { type: 'success' })
      } else {
        await unitStore.createUnit(props.productId, payload)
        notif('Unit added', { type: 'success' })
      }
      dialog.value = false
      await unitStore.fetchUnits(props.productId)
    } catch (err) {
      notif(err.response?.data?.message ?? 'Failed to save unit', {
        type: 'error'
      })
    } finally {
      saving.value = false
    }
  }

  const toggleActive = async unit => {
    if (isDraft.value) {
      const idx = draftUnits.value.findIndex(u => u.id === unit.id)
      if (idx !== -1) draftUnits.value[idx].is_active = !unit.is_active
      return
    }
    try {
      await unitStore.updateUnit(props.productId, unit.id, {
        is_active: !unit.is_active
      })
      await unitStore.fetchUnits(props.productId)
    } catch {
      notif('Failed to update unit', { type: 'error' })
    }
  }

  const confirmDelete = unit => {
    confirm({
      title: 'Delete Product Unit?',
      message: `Are you sure you want to delete "${unit.unit_name}"?`,
      options: { type: 'warning', color: 'warning', width: 400 },
      agree: async () => {
        if (isDraft.value) {
          draftUnits.value = draftUnits.value.filter(u => u.id !== unit.id)
          return
        }
        try {
          await unitStore.deleteUnit(props.productId, unit.id)
          notif(t('messages.deleted_success'), { type: 'success' })
          await unitStore.fetchUnits(props.productId)
        } catch (err) {
          const status = err.response?.status
          const msgKey =
            status === 422
              ? 'unit.errors.cannot_delete_base_unit'
              : 'messages.delete_failed'
          notif(t(msgKey), { type: 'error' })
        }
      }
    })
  }

  // Called by the page's "Save changes" button right after the product
  // itself is created — one request per draft unit, same as a normal
  // "Add unit" once editing.
  async function flush(newProductId) {
    for (const unit of draftUnits.value) {
      const payload = { ...unit }
      delete payload.id
      await unitStore.createUnit(newProductId, payload)
    }
  }

  // Draft units only exist locally until flush() runs — if the page
  // navigates away before that, this is real work the leave-guard should
  // warn about (edit mode already persists each unit immediately, so
  // there's nothing to lose there).
  const isDirty = computed(() => isDraft.value && draftUnits.value.length > 0)

  defineExpose({ flush, isDirty })

  onMounted(() => {
    if (props.productId) unitStore.fetchUnits(props.productId)
  })
</script>

<style scoped>
  .how-units-toggle {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border: none;
    background: transparent;
    cursor: pointer;
    padding: 0;
  }
</style>
