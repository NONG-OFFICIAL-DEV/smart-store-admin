<template>
  <v-card
    v-if="branches.length > 1"
    rounded="lg"
    border
    elevation="0"
    class="mb-4"
  >
    <v-card-text class="pa-5">
      <div class="section-label mb-1">
        <v-icon icon="mdi-source-branch" size="12" class="mr-1" />
        {{ $t('products.cardTitle.branchPricing') }}
      </div>
      <div class="text-body-small text-grey mb-4">
        {{ $t('products.branchOverride.subtitle') }}
      </div>

      <v-alert
        v-if="!allowPriceOverride"
        variant="tonal"
        color="grey"
        density="compact"
        rounded="lg"
        class="mb-4"
      >
        <template #prepend>
          <v-icon icon="mdi-information-outline" size="14" />
        </template>
        <span class="text-body-small">
          {{ $t('products.branchOverride.unitPricedHint') }}
        </span>
      </v-alert>

      <v-progress-linear v-if="loading || savingAll" indeterminate class="mb-4" />

      <div
        v-for="row in rows"
        :key="row.branchId"
        class="branch-override-row mb-3 pa-3 rounded-lg"
      >
        <div class="d-flex align-center flex-wrap" style="gap: 12px">
          <div class="branch-override-row__name text-body-medium font-weight-medium">
            {{ row.branchName }}
          </div>

          <v-text-field
            v-if="allowPriceOverride"
            v-model.number="row.overridePrice"
            type="number"
            variant="outlined"
            rounded="lg"
            density="compact"
            hide-details
            min="0"
            step="0.01"
            :disabled="savingAll"
            :label="$t('products.branchOverride.priceLabel')"
            :placeholder="formatBase(basePrice)"
            clearable
            style="max-width: 180px"
            @click:clear="row.overridePrice = null"
          >
            <template #prepend-inner>
              <span>{{ currencySymbol() }}</span>
            </template>
          </v-text-field>

          <v-switch
            v-model="row.isAvailable"
            :label="$t('products.branchOverride.availableLabel')"
            color="success"
            density="compact"
            inset
            hide-details
            :disabled="savingAll"
            class="flex-shrink-0"
          />
        </div>
      </div>
    </v-card-text>
  </v-card>
</template>

<script setup>
  import { ref, computed, onMounted } from 'vue'
  import { storeToRefs } from 'pinia'
  import { useBranchStore } from '@/stores/branchStore'
  import {
    getAllBranchProductOverridesApi,
    createBranchProductOverrideApi,
    updateBranchProductOverrideApi,
    deleteBranchProductOverrideApi
  } from '@/api/branchProductOverrideService'
  import { useCurrency } from '@/composables/useCurrency_v2.js'

  const props = defineProps({
    // null/absent = the product doesn't exist yet (create mode) — rows are
    // all defaults (no override) and only persisted via flush(), once the
    // real id exists.
    productId: { type: String, default: null },
    basePrice: { type: [Number, String], default: 0 },
    allowPriceOverride: { type: Boolean, default: true }
  })

  const { currencySymbol, formatBase } = useCurrency()

  const branchStore = useBranchStore()
  const { branches } = storeToRefs(branchStore)

  const loading = ref(false)
  const savingAll = ref(false)
  const rows = ref([])

  // "No override" is the row's rest state — blank price + available=true —
  // the same as not having a branch_product_overrides row at all. Saving a
  // row back to this state deletes it instead of writing a no-op row, so
  // the table only ever holds branches that actually differ from the base
  // product.
  const isNoOverride = row =>
    (row.overridePrice === null || row.overridePrice === '') && row.isAvailable === true

  const isRowDirty = row =>
    row.overridePrice !== row.original.overridePrice || row.isAvailable !== row.original.isAvailable

  async function load() {
    loading.value = true
    try {
      if (!branches.value.length) {
        await branchStore.fetchBranches({ perPage: -1 })
      }

      let byBranch = {}
      if (props.productId) {
        const res = await getAllBranchProductOverridesApi({
          product_id: props.productId,
          perPage: -1
        })
        const overrides = res.data.data.data ?? res.data.data
        byBranch = Object.fromEntries(overrides.map(o => [o.branch_id, o]))
      }

      rows.value = branches.value.map(b => {
        const existing = byBranch[b.id]
        const overridePrice =
          existing?.override_price !== null && existing?.override_price !== undefined
            ? Number(existing.override_price)
            : null
        const isAvailable = existing?.is_available ?? true
        return {
          branchId: b.id,
          branchName: b.name,
          overrideId: existing?.id ?? null,
          overridePrice,
          isAvailable,
          original: { overridePrice, isAvailable }
        }
      })
    } finally {
      loading.value = false
    }
  }

  async function persistRow(row, productId) {
    if (isNoOverride(row)) {
      if (row.overrideId) {
        await deleteBranchProductOverrideApi(row.overrideId)
        row.overrideId = null
      }
    } else {
      const payload = {
        branch_id: row.branchId,
        product_id: productId,
        override_price: row.overridePrice === '' ? null : row.overridePrice,
        is_available: row.isAvailable
      }
      const res = row.overrideId
        ? await updateBranchProductOverrideApi(row.overrideId, payload)
        : await createBranchProductOverrideApi(payload)
      row.overrideId = res.data.data.id
    }
    row.original = { overridePrice: row.overridePrice, isAvailable: row.isAvailable }
  }

  // Called by ProductPage's own "Save changes" button — there is
  // deliberately no separate save control on this card itself (editing a
  // row here then clicking the page's main save button used to silently
  // discard the row edit, since the two were unrelated actions). Accepts an
  // explicit product id so a just-created product (whose id doesn't yet
  // exist when this component mounted) can flush correctly too.
  async function flush(newProductId) {
    const targetId = newProductId ?? props.productId
    const dirty = rows.value.filter(isRowDirty)
    if (!dirty.length) return
    savingAll.value = true
    try {
      await Promise.all(dirty.map(row => persistRow(row, targetId)))
    } finally {
      savingAll.value = false
    }
  }

  // A row edited here (price/availability) but not yet saved — the leave
  // guard uses this the same way it uses dirty form fields elsewhere.
  const isDirty = computed(() => rows.value.some(isRowDirty))

  defineExpose({ flush, isDirty })

  onMounted(load)
</script>

<style scoped>
  .section-label {
    font-size: 0.67rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    color: rgb(var(--v-theme-primary));
    display: flex;
    align-items: center;
  }

  .branch-override-row {
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    background: rgba(var(--v-theme-surface-variant), 0.3);
  }

  .branch-override-row__name {
    flex: 0 0 140px;
  }
</style>
