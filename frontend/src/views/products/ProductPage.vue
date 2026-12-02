<template>
  <div>
    <v-container fluid class="pa-0" v-if="isCreateMode || product">
      <!-- ── Header ──────────────────────────────────────────────────────────── -->
      <AppPageHeader
        :title="isCreateMode ? t('products.newTitle') : product.name"
        show-back
        :breadcrumbs="breadcrumbItems"
      >
        <template #title-after>
          <span v-if="!isCreateMode && product.name_km" class="text-body-medium text-medium-emphasis">
            · {{ product.name_km }}
          </span>
        </template>
        <template #right>
          <div class="d-flex gap-2">
            <v-btn
              color="primary"
              variant="flat"
              prepend-icon="mdi-content-save-outline"
              rounded="lg"
              :loading="savingBasics"
              @click="handleSaveBasics"
            >
              {{ isCreateMode ? t('btn.create') : t('btn.save_changes') }}
            </v-btn>
          </div>
        </template>
      </AppPageHeader>

      <div class="pa-0">
        <v-row>
          <!-- ══════════════════════════════════════════════════════════════════
             LEFT COLUMN — Image + Core Info
        ═══════════════════════════════════════════════════════════════════════ -->
          <v-col cols="12" lg="4">
            <ProductImageUpload
              v-if="isCreateMode"
              v-model:image-file="imageFile"
              v-model:image-preview="imagePreview"
              v-model:image-url="basicsForm.image_url"
            />

            <!-- ── Basics — always editable, create + edit modes ───────────── -->
            <v-card rounded="xl" border elevation="0" class="mb-4">
              <v-card-text class="pa-5">
                <v-form ref="basicsFormRef">
                  <ProductImageUpload
                    v-if="!isCreateMode"
                    compact
                    v-model:image-file="imageFile"
                    v-model:image-preview="imagePreview"
                    v-model:image-url="basicsForm.image_url"
                  />

                  <div v-if="!isCreateMode" class="meta-row mb-4">
                    <span class="text-body-small text-medium-emphasis">
                      {{ t('products.detail.image_fit') }}
                    </span>
                    <v-switch
                      :model-value="imageFit === 'contain'"
                      :label="
                        imageFit === 'contain'
                          ? t('products.detail.image_fit_contain')
                          : t('products.detail.image_fit_cover')
                      "
                      color="primary"
                      density="compact"
                      inset
                      hide-details
                      @update:model-value="
                        val => onImageFitChange(val ? 'contain' : 'cover')
                      "
                    />
                  </div>

                  <div class="section-label mb-4">
                    <v-icon icon="mdi-information-outline" size="12" class="mr-1" />
                    {{ t('products.cardTitle.coreInformation') }}
                  </div>
                  <v-row density="compact">
                    <v-col cols="6">
                      <v-text-field
                        v-model="basicsForm.name"
                        :label="t('products.field.productName')"
                        variant="outlined"
                        rounded="lg"
                        :rules="[r.required, r.maxLen(200)]"
                        prepend-inner-icon="mdi-package-variant"
                        maxlength="200"
                      />
                    </v-col>
                    <v-col cols="6">
                      <v-text-field
                        v-model="basicsForm.name_km"
                        :label="t('products.field.productNameKm')"
                        variant="outlined"
                        rounded="lg"
                        hide-details="auto"
                        prepend-inner-icon="mdi-package-variant"
                        maxlength="200"
                      />
                    </v-col>
                    <v-col cols="6">
                      <v-select
                        v-model="basicsForm.category_id"
                        :items="categories"
                        item-title="name"
                        item-value="id"
                        :label="t('products.field.category')"
                        variant="outlined"
                        rounded="lg"
                        :rules="[r.required]"
                        prepend-inner-icon="mdi-tag-outline"
                      />
                    </v-col>

                    <v-col v-if="isFoodProduct" cols="6">
                      <v-text-field
                        v-model.number="basicsForm.preparation_time"
                        :label="t('products.field.prepTime')"
                        type="number"
                        variant="outlined"
                        rounded="lg"
                        hide-details="auto"
                        :rules="[r.nonNegativeInt]"
                        prepend-inner-icon="mdi-clock-outline"
                        suffix="min"
                        min="0"
                        clearable
                      />
                    </v-col>
                    <v-col v-if="isMartProduct" cols="12" sm="6">
                      <v-text-field
                        v-model="basicsForm.sku"
                        :label="t('products.field.sku')"
                        variant="outlined"
                        rounded="lg"
                        hide-details="auto"
                        :rules="[r.maxLen(60)]"
                        prepend-inner-icon="mdi-identifier"
                        clearable
                      />
                    </v-col>
                    <v-col v-if="isMartProduct" cols="12" sm="6">
                      <v-text-field
                        v-model="basicsForm.barcode"
                        :label="t('products.field.barcode')"
                        variant="outlined"
                        rounded="lg"
                        hide-details="auto"
                        :rules="[r.maxLen(60)]"
                        prepend-inner-icon="mdi-barcode"
                        clearable
                      />
                    </v-col>
                    <v-col cols="12">
                      <v-textarea
                        v-model="basicsForm.description"
                        :label="t('products.field.description')"
                        variant="outlined"
                        rounded="lg"
                        rows="3"
                        hide-details
                        prepend-inner-icon="mdi-text"
                        clearable
                      />
                    </v-col>
                  </v-row>

                  <!-- ── FOOD: pricing ──────────────────────────────────── -->
                  <template v-if="isFoodProduct">
                    <v-divider class="my-4" />
                    <div class="section-label mb-4">
                      <v-icon icon="mdi-currency-usd" size="12" class="mr-1" />
                      {{ t('products.cardTitle.pricingAndVariants') }}
                    </div>
                    <v-row density="compact">
                      <v-col cols="12" sm="6">
                        <v-text-field
                          v-model.number="basicsForm.base_price"
                          :label="t('products.field.basePrice')"
                          type="number"
                          variant="outlined"
                          rounded="lg"
                          :rules="[r.required, r.nonNegative]"
                          min="0"
                          step="0.01"
                        >
                          <template #prepend-inner>
                            <span>{{ currencySymbol() }}</span>
                          </template>
                        </v-text-field>
                      </v-col>
                      <v-col cols="12" sm="6">
                        <v-text-field
                          v-model.number="basicsForm.cost_price"
                          :label="t('products.field.costPrice')"
                          type="number"
                          variant="outlined"
                          rounded="lg"
                          :rules="[r.nonNegative]"
                          prepend-inner-icon="mdi-cash-minus"
                          min="0"
                          step="0.01"
                          :hint="marginLabel"
                          persistent-hint
                        />
                      </v-col>
                    </v-row>

                    <!-- ── Kitchen Details — COFFEE_SHOP / BAKERY only ──── -->
                    <template v-if="buCode === 'COFFEE_SHOP' || buCode === 'BAKERY'">
                      <v-divider class="my-4" />
                      <div class="section-label mb-4">
                        <v-icon
                          icon="mdi-silverware-fork-knife"
                          size="12"
                          class="mr-1"
                        />
                        {{ t('products.cardTitle.kitchenDetails') }}
                      </div>
                      <v-row density="compact">
                        <template v-if="buCode === 'COFFEE_SHOP'">
                          <v-col cols="12" sm="6">
                            <v-select
                              v-model="basicsForm.cup_sizes"
                              :items="cupSizeOptions"
                              :label="t('products.field.availableSizes')"
                              variant="outlined"
                              rounded="lg"
                              hide-details
                              multiple
                              chips
                              closable-chips
                              prepend-inner-icon="mdi-cup-outline"
                            />
                          </v-col>
                          <v-col cols="12" sm="6">
                            <v-select
                              v-model="basicsForm.temperature_options"
                              :items="temperatureOptions"
                              :label="t('products.field.temperatureOptionsLabel')"
                              variant="outlined"
                              rounded="lg"
                              hide-details
                              multiple
                              chips
                              closable-chips
                              prepend-inner-icon="mdi-thermometer"
                            />
                          </v-col>
                        </template>
                        <template v-if="buCode === 'BAKERY'">
                          <v-col cols="12" sm="6">
                            <v-text-field
                              v-model.number="basicsForm.shelf_life_hours"
                              :label="t('products.field.shelfLife')"
                              type="number"
                              variant="outlined"
                              rounded="lg"
                              hide-details="auto"
                              :rules="[r.nonNegativeInt]"
                              prepend-inner-icon="mdi-clock-check-outline"
                              suffix="hours"
                              min="0"
                              clearable
                            />
                          </v-col>
                        </template>
                      </v-row>
                    </template>
                  </template>

                  <!-- ── MART: Inventory & Stock ─────────────────────────── -->
                  <template v-if="isMartProduct">
                    <v-divider class="my-4" />
                    <div class="section-label mb-4">
                      <v-icon icon="mdi-warehouse" size="12" class="mr-1" />
                      {{ t('products.cardTitle.inventoryAndStock') }}
                    </div>
                    <v-row density="compact">
                      <v-col cols="12" sm="6">
                        <v-text-field
                          v-model.number="basicsForm.stock_quantity"
                          :label="t('products.field.stockQuantity')"
                          type="number"
                          variant="outlined"
                          rounded="lg"
                          hide-details="auto"
                          :rules="[r.nonNegativeInt]"
                          prepend-inner-icon="mdi-package-variant-closed"
                          min="0"
                          clearable
                        />
                      </v-col>
                      <v-col cols="12" sm="6">
                        <v-text-field
                          v-model.number="basicsForm.reorder_level"
                          :label="t('products.field.lowStockAlert')"
                          type="number"
                          variant="outlined"
                          rounded="lg"
                          hide-details="auto"
                          :rules="[r.nonNegativeInt]"
                          prepend-inner-icon="mdi-bell-alert-outline"
                          min="0"
                          clearable
                        />
                      </v-col>
                      <v-col cols="12" sm="6">
                        <v-switch
                          v-model="basicsForm.track_stock"
                          :label="t('products.field.trackStock')"
                          color="primary"
                          density="compact"
                          inset
                          hide-details
                        />
                      </v-col>
                      <v-col cols="12" sm="6">
                        <AppDatePicker
                          v-model="basicsForm.expiry_date"
                          :label="t('products.field.expiryDate')"
                        />
                      </v-col>
                      <v-col v-if="buCode === 'WHOLESALE'" cols="12">
                        <v-text-field
                          v-model="basicsForm.supplier_code"
                          :label="t('products.field.supplierCode')"
                          variant="outlined"
                          rounded="lg"
                          hide-details="auto"
                          prepend-inner-icon="mdi-truck-delivery-outline"
                          clearable
                        />
                      </v-col>
                    </v-row>
                  </template>
                </v-form>
              </v-card-text>
            </v-card>
          </v-col>

          <!-- ══════════════════════════════════════════════════════════════════
             RIGHT COLUMN
        ═══════════════════════════════════════════════════════════════════════ -->
          <v-col cols="12" lg="8">
            <!-- ── FOOD: Sizes (was Variants) ──────────────────────────────── -->
            <v-card v-if="isFoodProduct" border rounded="lg" class="mb-4">
              <div class="d-flex align-center justify-space-between pa-2 pb-3">
                <div>
                  <div class="text-body-large font-weight-bold">
                    {{ t('products.detail.sizes_title') }}
                  </div>
                  <div class="text-body-small text-medium-emphasis">
                    {{ t('products.detail.sizes_subtitle') }}
                  </div>
                </div>
                <v-btn
                  size="small"
                  color="primary"
                  variant="tonal"
                  rounded="lg"
                  prepend-icon="mdi-plus"
                  @click="openCreateSize"
                >
                  {{ t('products.detail.add_size') }}
                </v-btn>
              </div>
              <v-divider />

              <v-table v-if="localSizes.length" density="comfortable">
                <thead>
                  <tr>
                    <th style="width: 40px"></th>
                    <th>{{ t('products.variant.name') }}</th>
                    <th>{{ t('products.detail.price') }}</th>
                    <th class="text-center">
                      {{ t('products.detail.default') }}
                    </th>
                    <th class="text-end">{{ t('products.detail.edit') }}</th>
                  </tr>
                </thead>
                <draggable
                  v-model="localSizes"
                  item-key="id"
                  handle=".size-drag"
                  tag="tbody"
                  @end="onSizesReordered"
                >
                  <template #item="{ element: v }">
                    <tr>
                      <td>
                        <v-icon
                          icon="mdi-drag-vertical"
                          class="size-drag"
                          style="cursor: grab"
                        />
                      </td>
                      <td>{{ v.name }}</td>
                      <td>{{ format(sizePrice(v)) }}</td>
                      <td class="text-center">
                        <v-radio
                          :model-value="v.is_default"
                          :value="true"
                          color="primary"
                          density="compact"
                          hide-details
                          @click="setDefaultSize(v)"
                        />
                      </td>
                      <td class="text-end">
                        <v-btn
                          icon="mdi-pencil-outline"
                          size="small"
                          variant="text"
                          @click="openEditSize(v)"
                        />
                        <v-btn
                          icon="mdi-delete-outline"
                          size="small"
                          variant="text"
                          color="error"
                          @click="confirmDeleteSize(v)"
                        />
                      </td>
                    </tr>
                  </template>
                </draggable>
              </v-table>

              <div v-else class="pa-8 text-center text-medium-emphasis">
                {{ t('products.detail.no_sizes') }}
              </div>
            </v-card>

            <!-- ── FOOD: Options (was Modifier Groups) ─────────────────────── -->
            <v-card v-if="isFoodProduct" border rounded="lg" class="mb-4">
              <div class="d-flex align-center justify-space-between pa-2 pb-3">
                <div>
                  <div class="text-body-large font-weight-bold">
                    {{ t('modifiers.options_tab.tab_label') }}
                  </div>
                  <div class="text-body-small text-medium-emphasis">
                    {{ t('products.detail.options_subtitle') }}
                  </div>
                </div>
                <v-menu>
                  <template #activator="{ props: menuProps }">
                    <v-btn
                      v-bind="menuProps"
                      size="small"
                      color="primary"
                      variant="tonal"
                      rounded="lg"
                      prepend-icon="mdi-plus"
                    >
                      {{ t('products.detail.add_option_group') }}
                    </v-btn>
                  </template>
                  <v-list density="compact">
                    <v-list-item
                      prepend-icon="mdi-link-variant"
                      @click="linkDialog = true"
                    >
                      <v-list-item-title>
                        {{ t('products.detail.link_existing_group') }}
                      </v-list-item-title>
                    </v-list-item>
                    <v-list-item
                      prepend-icon="mdi-plus-circle-outline"
                      @click="openCreateGroup"
                    >
                      <v-list-item-title>
                        {{ t('products.detail.create_new_group') }}
                      </v-list-item-title>
                    </v-list-item>
                  </v-list>
                </v-menu>
              </div>
              <v-divider />

              <draggable
                v-if="localGroups.length"
                v-model="localGroups"
                item-key="id"
                handle=".group-drag"
                tag="div"
                @end="onGroupsReordered"
              >
                <template #item="{ element: group }">
                  <div class="d-flex align-start ga-3 pa-4 group-row">
                    <v-icon
                      icon="mdi-drag-vertical"
                      class="group-drag mt-1"
                      style="cursor: grab"
                    />
                    <div class="flex-grow-1 min-width-0">
                      <div class="d-flex align-center ga-2 flex-wrap mb-1">
                        <span class="font-weight-medium">{{ group.name }}</span>
                        <v-chip size="x-small" variant="tonal" color="primary">
                          {{ ruleText(group) }}
                        </v-chip>
                        <v-chip
                          v-if="group.is_required"
                          size="x-small"
                          variant="tonal"
                          color="error"
                        >
                          {{ t('modifiers.group.required_toggle') }}
                        </v-chip>
                      </div>
                      <div class="d-flex flex-wrap ga-1 mb-1">
                        <v-chip
                          v-for="opt in group.options"
                          :key="opt.id"
                          size="x-small"
                          :variant="opt.is_default ? 'flat' : 'tonal'"
                          :color="opt.is_default ? 'primary' : undefined"
                        >
                          {{ opt.name }}
                        </v-chip>
                      </div>
                      <span
                        v-if="alsoUsedBy(group) > 0"
                        class="text-body-small text-medium-emphasis"
                      >
                        {{
                          t('products.detail.also_used_by', alsoUsedBy(group), {
                            n: alsoUsedBy(group)
                          })
                        }}
                      </span>
                    </div>
                    <div class="d-flex ga-1">
                      <v-btn
                        icon="mdi-pencil-outline"
                        size="small"
                        variant="text"
                        @click="openEditGroup(group)"
                      />
                      <v-btn
                        icon="mdi-link-off"
                        size="small"
                        variant="text"
                        color="error"
                        @click="confirmUnlink(group)"
                      />
                    </div>
                  </div>
                </template>
              </draggable>

              <div v-else class="pa-8 text-center text-medium-emphasis">
                {{ t('products.detail.no_options_linked') }}
              </div>
            </v-card>

            <!-- ── MART: Units / Pricing table ───────────────────────────── -->
            <ProductUnitsCard
              v-if="isMartProduct"
              ref="productUnitsRef"
              :product-id="route.params.id"
            />

            <!-- ── Branch pricing & availability ───────────────────────────── -->
            <BranchOverridesCard
              ref="branchOverridesRef"
              :product-id="product?.id"
              :base-price="(isCreateMode ? basicsForm.base_price : product?.base_price) ?? 0"
              :allow-price-override="isFoodProduct || !product?.units?.length"
            />
          </v-col>
        </v-row>
      </div>
    </v-container>

    <!-- ── Dialogs / drawer ─────────────────────────────────────────────────── -->
    <ProductSizeDialog
      v-if="isFoodProduct"
      v-model="sizeDialog"
      :size="selectedSize"
      :base-price="isCreateMode ? basicsForm.base_price : product?.base_price"
      :loading="savingSize"
      @saved="handleSizeSaved"
    />

    <ModifierLinkDialog
      v-if="isFoodProduct"
      v-model="linkDialog"
      :product-id="product?.id"
      :product-name="isCreateMode ? basicsForm.name : product?.name"
      :linked-group-ids="linkedGroupIds"
      :loading="linking"
      @linked="handleModifierLinked"
      @create-new="openCreateGroup"
    />

    <!-- Rendered at this component's root, not nested in the grid, so the
         drawer overlay always covers the full screen. -->
    <OptionGroupDrawer
      v-if="isFoodProduct"
      v-model="groupDrawer"
      :group="selectedGroup"
      :loading="groupSaving"
      @saved="handleGroupDrawerSaved"
    />

  </div>
</template>

<script setup>
  import { ref, computed, watch, onMounted } from 'vue'
  import { storeToRefs } from 'pinia'
  import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
  import draggable from 'vuedraggable'
  import { useProductStore } from '@/stores/productStore'
  import { useProductVariantStore } from '@/stores/productVariantStore'
  import { useModifierGroupStore } from '@/stores/modifierGroupStore'
  import { useCategoryStore } from '@/stores/categoryStore'
  import { useAuthStore } from '@/stores/authStore'
  import AppPageHeader from '@/components/customs/AppPageHeader.vue'
  import ProductImageUpload from '@/components/products/ProductImageUpload.vue'
  import BranchOverridesCard from '@/components/products/BranchOverridesCard.vue'
  import ProductSizeDialog from '@/components/products/ProductSizeDialog.vue'
  import ModifierLinkDialog from '@/components/products/ModifierLinkDialog.vue'
  import OptionGroupDrawer from '@/components/products/OptionGroupDrawer.vue'
  import ProductUnitsCard from '@/components/products/ProductUnitsCard.vue'
  import { useAppUtils, AppDatePicker } from '@nong-official-dev/core'
  import { useConfirmDiscard } from '@/composables/useConfirmDiscard.js'
  import { useI18n } from 'vue-i18n'
  import { useCurrency } from '@/composables/useCurrency_v2.js'

  const { format, currencySymbol } = useCurrency()
  const { t } = useI18n()
  const { confirm, notif } = useAppUtils()
  const { confirmDiscard } = useConfirmDiscard()
  const route = useRoute()
  const router = useRouter()

  const productStore = useProductStore()
  const variantStore = useProductVariantStore()
  const groupStore = useModifierGroupStore()
  const categoryStore = useCategoryStore()
  const authStore = useAuthStore()

  const { product } = storeToRefs(productStore)
  const { categories } = storeToRefs(categoryStore)

  const isCreateMode = computed(() => !route.params.id)

  const sizeDialog = ref(false)
  const selectedSize = ref(null)
  const savingSize = ref(false)

  const linkDialog = ref(false)
  const linking = ref(false)

  const groupDrawer = ref(false)
  const selectedGroup = ref(null)
  const groupSaving = ref(false)

  // ── Business type resolution ──────────────────────────────────────────────────
  const buCode = computed(
    () =>
      product.value?.tenant?.business_type?.code?.toUpperCase() ??
      authStore.bu_type?.toUpperCase() ??
      null
  )
  const productNature = computed(
    () =>
      product.value?.tenant?.business_type?.category ??
      authStore.bu_category ??
      'food'
  )
  const isFoodProduct = computed(() => productNature.value === 'food')
  const isMartProduct = computed(() => productNature.value === 'mart')

  // ── Breadcrumb: Products › category ──────────────────────────────────────────
  const breadcrumbItems = computed(() => {
    const items = [{ title: t('products.title'), to: '/products' }]
    if (product.value?.category?.name)
      items.push({ title: product.value.category.name })
    return items
  })

  function sizePrice(variant) {
    const base = isCreateMode.value
      ? basicsForm.value.base_price
      : product.value?.base_price
    return Number(base ?? 0) + Number(variant.price_adjustment ?? 0)
  }

  // ── Image fit — a quick, instantly-saving toggle (like the Available
  // switch elsewhere) rather than requiring a trip to the full edit form
  // for one setting. ────────────────────────────────────────────────────────
  const imageFit = ref('cover')
  watch(
    () => product.value?.image_fit,
    val => {
      imageFit.value = val || 'cover'
    },
    { immediate: true }
  )
  async function onImageFitChange(val) {
    if (!val || val === imageFit.value) return
    imageFit.value = val
    await productStore.updateProductV2(product.value.id, { image_fit: val })
    product.value.image_fit = val
  }

  // ── Basics form — editable in both create and edit modes ─────────────────────
  const cupSizeOptions = ['S', 'M', 'L', 'XL']
  const temperatureOptions = ['Hot', 'Iced', 'Blended']

  const r = {
    required: v =>
      (v !== null && v !== '' && v !== undefined) ||
      t('products.rule.required'),
    nonNegative: v =>
      (!v && v !== 0) || Number(v) >= 0 || t('products.rule.nonNegative'),
    nonNegativeInt: v =>
      (!v && v !== 0) ||
      (Number.isInteger(Number(v)) && Number(v) >= 0) ||
      t('products.rule.nonNegativeInt'),
    maxLen: n => v => !v || v.length <= n || t('products.rule.maxLen', { n })
  }

  const defaultBasicsForm = () => ({
    name: '',
    name_km: '',
    category_id: null,
    description: null,
    image_url: null,
    preparation_time: null,
    sku: null,
    barcode: '',
    cup_sizes: [],
    temperature_options: [],
    shelf_life_hours: null,
    base_price: null,
    cost_price: null,
    stock_quantity: null,
    reorder_level: null,
    track_stock: true,
    expiry_date: null,
    supplier_code: null
  })

  const basicsFormRef = ref(null)
  const branchOverridesRef = ref(null)
  const productUnitsRef = ref(null)
  const basicsForm = ref(defaultBasicsForm())
  // Snapshot taken right after every hydrate/reset — compared against the
  // live form to drive the leave-guard below, not used for anything else.
  const originalBasicsForm = ref(defaultBasicsForm())
  const imageFile = ref(null)
  const imagePreview = ref(null)
  const savingBasics = ref(false)

  function resetBasicsForm() {
    basicsForm.value = defaultBasicsForm()
    originalBasicsForm.value = defaultBasicsForm()
    imageFile.value = null
    imagePreview.value = null
  }

  function hydrateBasicsForm(item) {
    basicsForm.value = {
      name: item.name ?? '',
      name_km: item.name_km ?? '',
      category_id: item.category_id ?? item.category?.id ?? null,
      description: item.description ?? null,
      image_url: item.image_url ?? null,
      preparation_time: item.preparation_time ?? null,
      sku: item.sku ?? null,
      barcode: item.barcode ?? '',
      cup_sizes: item.cup_sizes ?? [],
      temperature_options: item.temperature_options ?? [],
      shelf_life_hours: item.shelf_life_hours ?? null,
      base_price: item.base_price ?? null,
      cost_price: item.cost_price ?? null,
      stock_quantity: item.stock_quantity ?? null,
      reorder_level: item.reorder_level ?? null,
      track_stock: item.track_stock ?? true,
      expiry_date: item.expiry_date ?? null,
      supplier_code: item.supplier_code ?? null
    }
    originalBasicsForm.value = JSON.parse(JSON.stringify(basicsForm.value))
    imagePreview.value = item.image_url ?? null
    imageFile.value = null
  }

  const marginLabel = computed(() => {
    const { base_price: base, cost_price: cost } = basicsForm.value
    if (!base || !cost || base === 0)
      return t('products.variant.internalCostReference')
    return t('products.variant.marginLabel', {
      value: (((base - cost) / base) * 100).toFixed(1)
    })
  })

  // Variants/units are managed by their own dedicated sections (Sizes,
  // ProductUnitsCard) against the real product id — omitted here entirely
  // rather than sent as [], since ProductService::update() only touches
  // variants/units when the key is actually present in the payload.
  function buildBasicsPayload() {
    const food = isFoodProduct.value
    const data = {
      name: basicsForm.value.name,
      name_km: basicsForm.value.name_km,
      category_id: basicsForm.value.category_id,
      description: basicsForm.value.description,
      sku: basicsForm.value.sku,
      barcode: basicsForm.value.barcode,
      base_price: food ? basicsForm.value.base_price : 0,
      cost_price: food ? basicsForm.value.cost_price : null,
      preparation_time: food ? basicsForm.value.preparation_time : null,
      cup_sizes: food ? basicsForm.value.cup_sizes : [],
      temperature_options: food ? basicsForm.value.temperature_options : [],
      shelf_life_hours: food ? basicsForm.value.shelf_life_hours : null,
      stock_quantity: !food ? basicsForm.value.stock_quantity : null,
      reorder_level: !food ? basicsForm.value.reorder_level : null,
      expiry_date: !food ? basicsForm.value.expiry_date : null,
      supplier_code: !food ? basicsForm.value.supplier_code : null
    }

    // track_stock is a required boolean on create, and only forced false
    // for a food product there — on an existing food product's edit, leave
    // it untouched rather than silently flip it back off every save.
    if (isCreateMode.value || !food) {
      data.track_stock = !food ? basicsForm.value.track_stock : false
    }
    if (isCreateMode.value) {
      data.is_available = true
      data.is_featured = false
    }

    if (!imageFile.value) return data

    const fd = new FormData()
    fd.append('image', imageFile.value)
    Object.entries(data).forEach(([k, v]) => {
      if (v === null || v === undefined) return
      fd.append(
        k,
        Array.isArray(v) || typeof v === 'object' ? JSON.stringify(v) : v
      )
    })
    return fd
  }

  async function handleSaveBasics() {
    const { valid } = await basicsFormRef.value.validate()
    if (!valid) return

    savingBasics.value = true
    try {
      const payload = buildBasicsPayload()
      if (isCreateMode.value) {
        const created = await productStore.createProduct(payload)

        // Sizes/groups picked before the product existed — persist them
        // now, one request each, the same way "Add Size"/"Link group"
        // already does once editing.
        for (const v of localSizes.value) {
          await variantStore.createProductVariant({
            name: v.name,
            price_adjustment: v.price_adjustment,
            is_default: v.is_default,
            sort_order: v.sort_order,
            product_id: created.id
          })
        }
        if (localGroups.value.length) {
          await productStore.attachModifierGroups({
            product_id: created.id,
            modifier_group_ids: localGroups.value.map(g => g.id)
          })
        }
        // Units/branch overrides picked before the product existed — same
        // deferred-flush pattern as the edit-mode save below.
        try {
          await productUnitsRef.value?.flush(created.id)
        } catch {
          notif('Failed to save units', { type: 'error' })
        }
        try {
          await branchOverridesRef.value?.flush(created.id)
        } catch {
          notif(t('products.branchOverride.saveFailed'), { type: 'error' })
        }

        notif(t('products.messages.created'), { type: 'success' })
        skipLeaveGuard.value = true
        router.replace({ name: 'ProductPage', params: { id: created.id } })
      } else {
        await productStore.updateProductV2(product.value.id, payload)
        // Branch pricing/availability is a separate resource from the
        // product itself — flushed here so this one save button covers
        // both, instead of the branch card needing its own.
        try {
          await branchOverridesRef.value?.flush()
        } catch {
          notif(t('products.branchOverride.saveFailed'), { type: 'error' })
        }
        await productStore.fetchProductById(route.params.id)
        notif(t('products.messages.updated'), { type: 'success' })
      }
    } catch (error) {
      if (error?.response?.status !== 422) {
        notif(t('products.errors.saveFailed'), { type: 'error' })
      }
    } finally {
      savingBasics.value = false
    }
  }

  // ── Sizes (variants) actions — food only ──────────────────────────────────────
  const localSizes = ref([])
  let draftIdCounter = 0
  watch(
    () => product.value?.variants,
    val => {
      localSizes.value = val ? [...val] : []
    },
    { immediate: true }
  )

  async function onSizesReordered() {
    if (isCreateMode.value) {
      localSizes.value.forEach((v, i) => (v.sort_order = i))
      return
    }
    await variantStore.reorderProductVariants(
      product.value.id,
      localSizes.value.map(v => v.id)
    )
  }

  const openCreateSize = () => {
    selectedSize.value = null
    sizeDialog.value = true
  }
  const openEditSize = v => {
    selectedSize.value = { ...v }
    sizeDialog.value = true
  }

  const confirmDeleteSize = v => {
    confirm({
      title: t('products.detail.delete_size_title'),
      message: t('products.detail.delete_size_message', { name: v.name }),
      options: { type: 'warning', color: 'warning', width: 400 },
      agree: async () => {
        // No product exists yet — just drop it from the local draft list,
        // nothing has been persisted.
        if (isCreateMode.value) {
          localSizes.value = localSizes.value.filter(x => x.id !== v.id)
          if (v.is_default && localSizes.value.length)
            localSizes.value[0].is_default = true
          return
        }
        try {
          await variantStore.deleteProductVariant(v.id)
          await productStore.fetchProductById(route.params.id)
          notif(t('messages.deleted_success'), { type: 'success' })
        } catch {
          notif(t('products.detail.delete_size_failed'), { type: 'error' })
        }
      }
    })
  }

  const handleSizeSaved = async payload => {
    // Product doesn't exist yet — hold the size in local draft state;
    // handleSaveBasics() creates these for real right after the product
    // itself is created.
    if (isCreateMode.value) {
      if (payload.id) {
        const idx = localSizes.value.findIndex(v => v.id === payload.id)
        if (idx !== -1)
          localSizes.value[idx] = { ...localSizes.value[idx], ...payload }
      } else {
        localSizes.value.push({
          ...payload,
          id: `draft-${draftIdCounter++}`,
          is_default: localSizes.value.length === 0,
          sort_order: localSizes.value.length
        })
      }
      sizeDialog.value = false
      notif(
        payload.id
          ? t('products.detail.size_updated')
          : t('products.detail.size_added'),
        { type: 'success' }
      )
      return
    }

    savingSize.value = true
    try {
      if (payload.id) {
        // product_id included so the model's "only one default variant per
        // product" exclusivity query actually has something to match
        // against — omitting it silently no-ops that logic (it did before).
        await variantStore.updateProductVariant(payload.id, {
          ...payload,
          product_id: product.value.id
        })
      } else {
        await variantStore.createProductVariant({
          ...payload,
          product_id: product.value.id
        })
      }
      await productStore.fetchProductById(route.params.id)
      sizeDialog.value = false
      notif(
        payload.id
          ? t('products.detail.size_updated')
          : t('products.detail.size_added'),
        { type: 'success' }
      )
    } catch (err) {
      if (err?.response?.status !== 422)
        notif(t('products.detail.size_save_failed'), { type: 'error' })
    } finally {
      savingSize.value = false
    }
  }

  const setDefaultSize = async variant => {
    if (variant.is_default) return
    if (isCreateMode.value) {
      localSizes.value.forEach(v => (v.is_default = v.id === variant.id))
      return
    }
    await variantStore.updateProductVariant(variant.id, {
      product_id: product.value.id,
      name: variant.name,
      price_adjustment: variant.price_adjustment,
      is_default: true,
      sort_order: variant.sort_order
    })
    await productStore.fetchProductById(route.params.id)
  }

  // ── Options (modifier groups) actions — food only ─────────────────────────────
  // localGroups is the single source of truth for display in both modes
  // (synced from the product in edit mode, locally managed before the
  // product exists in create mode) — so "already linked" always matches
  // what's actually shown, without a separate create-mode branch.
  const linkedGroupIds = computed(() => localGroups.value.map(g => g.id))

  const localGroups = ref([])
  watch(
    () => product.value?.modifier_groups,
    val => {
      localGroups.value = val ? [...val] : []
    },
    { immediate: true }
  )

  function ruleText(group) {
    if (group.selection_type === 'single')
      return t('modifiers.options_tab.rule_pick_one')
    return group.max_selections
      ? t('modifiers.options_tab.rule_pick_up_to', { n: group.max_selections })
      : t('modifiers.options_tab.rule_pick_several')
  }

  // "Also" used by — excludes this product itself from the count.
  function alsoUsedBy(group) {
    return Math.max(0, (group.products_count ?? 1) - 1)
  }

  async function onGroupsReordered() {
    if (isCreateMode.value) return // draggable already mutated localGroups in place
    await productStore.reorderProductModifierGroups(
      product.value.id,
      localGroups.value.map(g => g.id)
    )
  }

  const handleModifierLinked = async (payload, { resolve, reject }) => {
    // No product to attach to yet — just add the picked groups (already
    // loaded into modifierGroupStore by the link dialog) to the local
    // draft list; handleSaveBasics() attaches them for real after create.
    if (isCreateMode.value) {
      const picked = (groupStore.modifierGroups ?? []).filter(g =>
        payload.modifier_group_ids.includes(g.id)
      )
      localGroups.value.push(...picked)
      notif(t('products.detail.groups_linked', picked.length), {
        type: 'success'
      })
      resolve()
      return
    }

    linking.value = true
    try {
      await productStore.attachModifierGroups(payload)
      notif(
        t('products.detail.groups_linked', payload.modifier_group_ids.length),
        { type: 'success' }
      )
      resolve()
    } catch (err) {
      reject(err)
      if (err?.response?.status !== 422) {
        notif(t('modifiers.messages.group_save_failed'), { type: 'error' })
      }
    } finally {
      linking.value = false
    }
  }

  const confirmUnlink = group => {
    confirm({
      title: t('products.detail.unlink_confirm_title'),
      message: t('products.detail.unlink_confirm_message', {
        name: group.name
      }),
      options: { type: 'warning', color: 'warning', width: 420 },
      agree: async () => {
        if (isCreateMode.value) {
          localGroups.value = localGroups.value.filter(g => g.id !== group.id)
          return
        }
        await productStore.detachModifierGroup(product.value.id, group.id)
        notif(t('products.detail.unlinked'), { type: 'success' })
      }
    })
  }

  const openCreateGroup = () => {
    selectedGroup.value = null
    groupDrawer.value = true
  }
  const openEditGroup = group => {
    selectedGroup.value = { ...group }
    groupDrawer.value = true
  }

  const handleGroupDrawerSaved = async (payload, callbacks) => {
    groupSaving.value = true
    try {
      if (payload.id) {
        const updated = await groupStore.updateModifierGroup(payload.id, payload)
        if (isCreateMode.value) {
          const idx = localGroups.value.findIndex(g => g.id === payload.id)
          if (idx !== -1) localGroups.value[idx] = updated
        } else {
          await productStore.fetchProductById(route.params.id)
        }
        notif(t('modifiers.messages.group_updated'), { type: 'success' })
      } else {
        const created = await groupStore.createModifierGroup(payload)
        // The group itself is tenant-wide and independent of any product —
        // creating it never needs a product id. Attaching it to THIS one
        // does, so defer that until the product actually exists.
        if (isCreateMode.value) {
          localGroups.value.push(created)
        } else {
          await productStore.attachModifierGroups({
            product_id: product.value.id,
            modifier_group_ids: [created.id]
          })
        }
        notif(t('modifiers.messages.group_created'), { type: 'success' })
      }
      callbacks?.resolve?.()
    } catch (err) {
      callbacks?.reject?.(err)
      if (err?.response?.status !== 422) {
        notif(t('modifiers.messages.group_save_failed'), { type: 'error' })
      }
    } finally {
      groupSaving.value = false
    }
  }

  // ── Mount / route changes ─────────────────────────────────────────────────────
  onMounted(() => {
    categoryStore.fetchCategories({ perPage: -1 })
  })

  // Drives both the initial load and the create -> router.replace(edit)
  // transition — same component instance, no remount, so a plain onMounted
  // fetch would miss the id that only exists after router.replace.
  watch(
    () => route.params.id,
    async id => {
      if (!id) {
        productStore.product = null
        resetBasicsForm()
        return
      }
      await productStore.fetchProductById(id)
    },
    { immediate: true }
  )

  watch(
    product,
    val => {
      if (val) hydrateBasicsForm(val)
    },
    { immediate: true }
  )

  // ── Unsaved-changes guard — covers the header's back button, breadcrumb
  // links, and sidebar navigation alike (all go through vue-router). Does
  // NOT cover closing the browser tab/typing a new URL — that's outside
  // vue-router's reach entirely. ─────────────────────────────────────────
  const basicsDirty = computed(
    () =>
      !!imageFile.value ||
      JSON.stringify(basicsForm.value) !== JSON.stringify(originalBasicsForm.value)
  )
  const dirty = computed(
    () =>
      basicsDirty.value ||
      (isCreateMode.value &&
        (localSizes.value.length > 0 || localGroups.value.length > 0)) ||
      (productUnitsRef.value?.isDirty ?? false) ||
      (branchOverridesRef.value?.isDirty ?? false)
  )

  const skipLeaveGuard = ref(false)
  onBeforeRouteLeave(() => {
    if (skipLeaveGuard.value) return true
    return confirmDiscard(dirty.value)
  })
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
  .meta-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .gap-2 {
    gap: 8px;
  }
  .group-row + .group-row {
    border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  }
  .min-width-0 {
    min-width: 0;
  }
</style>
