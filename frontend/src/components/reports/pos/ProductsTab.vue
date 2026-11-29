<template>
  <div>
    <v-skeleton-loader v-if="loading && !data" type="image, table, table" />
    <ReportErrorState v-else-if="error" :message="error" @retry="load" />
    <template v-else-if="data">
      <!-- Table + search/category filter -->
      <v-card rounded="xl" border elevation="0" class="mb-4">
        <v-card-text class="pb-0">
          <v-row density="compact">
            <v-col cols="12" sm="4">
              <v-select
                v-model="categoryId"
                :items="categoryOptions"
                item-title="name"
                item-value="id"
                variant="outlined"
                rounded="lg"
                density="compact"
                hide-details
              />
            </v-col>
          </v-row>
        </v-card-text>
        <ReportTable
          :items="data.products"
          :headers="headers"
          :search="search"
          :search-placeholder="t('reports.products.search_placeholder')"
          :loading="loading"
          item-value="product_id"
          :empty-text="t('reports.products.empty')"
          @update:search="onSearchUpdate"
        >
          <template #item.name="{ item }">
            <div class="d-flex align-center" style="gap: 8px">
              <v-avatar size="32" rounded="lg" class="bg-grey-lighten-4 border flex-shrink-0">
                <v-img v-if="item.image_url" :src="item.image_url" cover />
                <v-icon v-else icon="mdi-package-variant" size="14" color="grey" />
              </v-avatar>
              <span class="text-body-medium font-weight-medium">{{ item.name }}</span>
            </div>
          </template>
          <template #item.category="{ item }">{{ item.category ?? '—' }}</template>
          <template #item.revenue="{ item }">{{ money(item.revenue).primary }}</template>
          <template #item.pct_of_sales="{ item }">{{ item.pct_of_sales }}%</template>
        </ReportTable>
      </v-card>

      <v-row density="compact" class="mb-4">
        <!-- Category share -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.products.category_share_title') }}</div>
            <ReportBarRow
              v-for="c in data.category_share"
              :key="c.category"
              :label="c.category"
              :value-label="money(c.revenue).primary"
              :pct="c.pct"
              color="rgb(var(--v-theme-indigo))"
            />
          </v-card>
        </v-col>

        <!-- Slow items -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.products.slow_items_title') }}</div>
            <v-list v-if="data.slow_items.length" density="compact" class="pa-0">
              <v-list-item v-for="s in data.slow_items" :key="s.product_id" class="px-0">
                <v-list-item-title class="text-body-medium">{{ s.name }}</v-list-item-title>
                <v-list-item-subtitle class="text-body-small">
                  {{ s.last_sold_at ? fmtDate(s.last_sold_at) : t('reports.products.slow_items_never') }}
                </v-list-item-subtitle>
              </v-list-item>
            </v-list>
            <ReportEmptyState v-else icon="mdi-check-circle-outline" :title="t('reports.products.slow_items_empty')" />
          </v-card>
        </v-col>
      </v-row>

      <!-- Options report -->
      <v-card rounded="xl" border elevation="0">
        <div class="pa-4 pb-2 text-body-medium font-weight-bold">{{ t('reports.products.options_title') }}</div>
        <ReportTable
          :items="data.options"
          :headers="optionHeaders"
          :show-search="false"
          item-value="label"
          :empty-text="t('reports.products.options_empty')"
        >
          <template #item.extra_revenue="{ item }">{{ money(item.extra_revenue).primary }}</template>
        </ReportTable>
      </v-card>
    </template>
  </div>
</template>

<script setup>
  import { ref, computed, watch, onMounted } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { storeToRefs } from 'pinia'
  import { getPosProductsReportApi } from '@/api/reportService'
  import { useReportMoney } from '@/composables/useReportMoney'
  import { useDate } from '@/composables/useDate'
  import { useCategoryStore } from '@/stores/categoryStore'
  import ReportTable from '@/components/reports/ReportTable.vue'
  import ReportEmptyState from '@/components/reports/ReportEmptyState.vue'
  import ReportErrorState from '@/components/reports/ReportErrorState.vue'
  import ReportBarRow from './ReportBarRow.vue'

  const props = defineProps({
    filters: { type: Object, required: true }
  })

  const { t } = useI18n()
  const { money } = useReportMoney()
  const { formatShortDate: fmtDate } = useDate()
  const categoryStore = useCategoryStore()
  const { categories } = storeToRefs(categoryStore)

  const loading = ref(false)
  const error = ref('')
  const data = ref(null)
  const search = ref('')
  const categoryId = ref(null)

  const categoryOptions = computed(() => [
    { id: null, name: t('reports.products.all_categories') },
    ...categories.value
  ])

  const headers = computed(() => [
    { title: t('reports.products.table_name'), key: 'name' },
    { title: t('reports.products.table_category'), key: 'category' },
    { title: t('reports.products.table_qty_sold'), key: 'qty_sold', sortable: true },
    { title: t('reports.products.table_revenue'), key: 'revenue', sortable: true },
    { title: t('reports.products.table_pct_of_sales'), key: 'pct_of_sales', sortable: true }
  ])

  const optionHeaders = computed(() => [
    { title: t('reports.products.options_table_option'), key: 'label' },
    { title: t('reports.products.options_table_count'), key: 'count', sortable: true },
    { title: t('reports.products.options_table_extra_revenue'), key: 'extra_revenue', sortable: true }
  ])

  async function load() {
    if (!props.filters.dateFrom || !props.filters.dateTo) return
    loading.value = true
    error.value = ''
    try {
      const res = await getPosProductsReportApi({
        from: props.filters.dateFrom,
        to: props.filters.dateTo,
        branch_id: props.filters.branchId ?? undefined,
        search: search.value || undefined,
        category_id: categoryId.value ?? undefined
      })
      data.value = res.data.data
    } catch {
      error.value = t('reports.empty.load_failed')
    } finally {
      loading.value = false
    }
  }

  let searchTimer = null
  function onSearchUpdate(val) {
    search.value = val ?? ''
    clearTimeout(searchTimer)
    searchTimer = setTimeout(load, 500)
  }

  watch(categoryId, load)
  watch(() => props.filters, load, { deep: true })

  onMounted(async () => {
    await categoryStore.fetchCategories({ perPage: -1 })
    load()
  })
</script>
