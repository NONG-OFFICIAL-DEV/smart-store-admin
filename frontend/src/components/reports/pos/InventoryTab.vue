<template>
  <div>
    <v-skeleton-loader v-if="loading" type="card, card, card, table, table" />
    <ReportErrorState v-else-if="error" :message="error" @retry="load" />
    <template v-else-if="data">
      <!-- KPI row -->
      <v-row density="compact" class="mb-4 mt-2">
        <v-col cols="12" sm="4">
          <ReportKpiCard :label="t('reports.inventory.kpi_stock_value')" :primary-value="money(data.kpis.stock_value).primary" :secondary-value="money(data.kpis.stock_value).secondary" />
        </v-col>
        <v-col cols="12" sm="4">
          <ReportKpiCard :label="t('reports.inventory.kpi_low_stock')" :primary-value="String(data.kpis.low_stock_count)" />
        </v-col>
        <v-col cols="12" sm="4">
          <ReportKpiCard :label="t('reports.inventory.kpi_waste_cost')" :primary-value="money(data.kpis.waste_cost).primary" :secondary-value="money(data.kpis.waste_cost).secondary" />
        </v-col>
      </v-row>

      <!-- Low & out of stock -->
      <v-card rounded="xl" border elevation="0" class="mb-4">
        <div class="pa-4 pb-2 text-body-medium font-weight-bold">{{ t('reports.inventory.low_stock_title') }}</div>
        <ReportTable
          :items="data.low_stock"
          :headers="lowStockHeaders"
          :show-search="false"
          item-value="ingredient_id"
          :empty-text="t('reports.inventory.low_stock_empty')"
          empty-icon="mdi-check-circle-outline"
        >
          <template #item.quantity_on_hand="{ item }">{{ item.quantity_on_hand }} {{ item.unit }}</template>
          <template #item.reorder_point="{ item }">{{ item.reorder_point ?? '—' }}</template>
          <template #item.days_left="{ item }">{{ item.days_left ?? '—' }}</template>
          <template #item.status="{ item }">
            <v-chip size="x-small" rounded="lg" variant="tonal" :color="item.status === 'out_of_stock' ? 'error' : 'warning'">
              {{ t(`reports.inventory.status_${item.status}`) }}
            </v-chip>
          </template>
        </ReportTable>
      </v-card>

      <v-row density="compact" class="mb-4">
        <!-- Stock movement -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="pa-5 h-100">
            <div class="text-body-large font-weight-bold mb-3">{{ t('reports.inventory.movements_title') }}</div>
            <ReportBarRow
              v-for="m in movementRows"
              :key="m.type"
              :label="t(`reports.inventory.movement_type.${m.type}`)"
              :value-label="`${m.qty > 0 ? '+' : ''}${m.qty}`"
              :pct="m.pct"
              :color="m.qty >= 0 ? 'rgb(var(--v-theme-success))' : 'rgb(var(--v-theme-error))'"
            />
            <ReportEmptyState v-if="!movementRows.length" icon="mdi-swap-vertical" :title="t('reports.inventory.movements_empty')" />
          </v-card>
        </v-col>

        <!-- Waste & spoilage -->
        <v-col cols="12" md="6">
          <v-card rounded="xl" border elevation="0" class="h-100">
            <div class="pa-4 pb-2 text-body-medium font-weight-bold">{{ t('reports.inventory.waste_title') }}</div>
            <ReportTable
              :items="data.waste"
              :headers="wasteHeaders"
              :show-search="false"
              item-value="id"
              :empty-text="t('reports.inventory.waste_empty')"
            >
              <template #item.date="{ item }">{{ fmtDateTime(item.date) }}</template>
              <template #item.cost="{ item }">{{ money(item.cost).primary }}</template>
              <template #item.reason="{ item }">{{ item.reason ?? '—' }}</template>
            </ReportTable>
          </v-card>
        </v-col>
      </v-row>

      <!-- Recipe-based sections — hidden entirely with no recipes configured -->
      <v-alert v-if="!data.has_recipes" variant="tonal" color="grey" rounded="lg" density="compact">
        <template #prepend>
          <v-icon icon="mdi-information-outline" size="16" />
        </template>
        <span class="text-body-small">{{ t('reports.inventory.no_recipes_hint') }}</span>
      </v-alert>

      <template v-else>
        <v-card rounded="xl" border elevation="0" class="mb-4">
          <div class="pa-4 pb-2 text-body-medium font-weight-bold">{{ t('reports.inventory.usage_vs_counted_title') }}</div>
          <ReportTable
            :items="data.usage_vs_counted"
            :headers="usageHeaders"
            :show-search="false"
            item-value="ingredient_id"
            :empty-text="t('reports.inventory.usage_vs_counted_empty')"
          >
            <template #item.loss="{ item }">
              <span :class="item.loss > 0 ? 'text-error' : 'text-success'">{{ item.loss }}</span>
            </template>
          </ReportTable>
        </v-card>

        <v-card rounded="xl" border elevation="0">
          <div class="pa-4 pb-2 text-body-medium font-weight-bold">{{ t('reports.inventory.cost_margin_title') }}</div>
          <ReportTable
            :items="data.recipe_cost_margin"
            :headers="costMarginHeaders"
            :show-search="false"
            item-value="product_id"
            :empty-text="t('reports.inventory.cost_margin_empty')"
          >
            <template #item.recipe_cost="{ item }">{{ money(item.recipe_cost).primary }}</template>
            <template #item.price="{ item }">{{ money(item.price).primary }}</template>
            <template #item.margin_pct="{ item }">{{ item.margin_pct !== null ? item.margin_pct + '%' : '—' }}</template>
          </ReportTable>
        </v-card>
      </template>
    </template>
  </div>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { getPosInventoryReportApi } from '@/api/reportService'
  import { useReportMoney } from '@/composables/useReportMoney'
  import { useDate } from '@/composables/useDate'
  import ReportTable from '@/components/reports/ReportTable.vue'
  import ReportEmptyState from '@/components/reports/ReportEmptyState.vue'
  import ReportErrorState from '@/components/reports/ReportErrorState.vue'
  import ReportKpiCard from './ReportKpiCard.vue'
  import ReportBarRow from './ReportBarRow.vue'

  const props = defineProps({
    filters: { type: Object, required: true }
  })

  const { t } = useI18n()
  const { money } = useReportMoney()
  const { formatDateTime: fmtDateTime } = useDate()

  const loading = ref(false)
  const error = ref('')
  const data = ref(null)

  async function load() {
    if (!props.filters.dateFrom || !props.filters.dateTo) return
    loading.value = true
    error.value = ''
    try {
      const res = await getPosInventoryReportApi({
        from: props.filters.dateFrom,
        to: props.filters.dateTo,
        branch_id: props.filters.branchId ?? undefined
      })
      data.value = res.data.data
    } catch {
      error.value = t('reports.empty.load_failed')
    } finally {
      loading.value = false
    }
  }

  watch(() => props.filters, load, { deep: true, immediate: true })

  const lowStockHeaders = computed(() => [
    { title: t('reports.inventory.table_item'), key: 'name' },
    { title: t('reports.inventory.table_on_hand'), key: 'quantity_on_hand' },
    { title: t('reports.inventory.table_minimum'), key: 'reorder_point' },
    { title: t('reports.inventory.table_days_left'), key: 'days_left' },
    { title: t('reports.inventory.table_status'), key: 'status' }
  ])

  const wasteHeaders = computed(() => [
    { title: t('reports.inventory.table_item'), key: 'ingredient' },
    { title: t('reports.inventory.table_qty'), key: 'quantity' },
    { title: t('reports.inventory.table_cost'), key: 'cost' },
    { title: t('reports.inventory.table_reason'), key: 'reason' },
    { title: t('form.date'), key: 'date' }
  ])

  const usageHeaders = computed(() => [
    { title: t('reports.inventory.table_item'), key: 'name' },
    { title: t('reports.inventory.table_theoretical'), key: 'theoretical_usage' },
    { title: t('reports.inventory.table_actual'), key: 'actual_usage' },
    { title: t('reports.inventory.table_loss'), key: 'loss' }
  ])

  const costMarginHeaders = computed(() => [
    { title: t('reports.products.table_name'), key: 'name' },
    { title: t('reports.inventory.table_recipe_cost'), key: 'recipe_cost' },
    { title: t('reports.inventory.table_price'), key: 'price' },
    { title: t('reports.inventory.table_margin'), key: 'margin_pct' }
  ])

  const movementRows = computed(() => {
    const movements = data.value?.movements ?? {}
    const max = Math.max(1, ...Object.values(movements).map(v => Math.abs(v)))
    return Object.entries(movements).map(([type, qty]) => ({
      type,
      qty: Math.round(qty * 100) / 100,
      pct: Math.round((Math.abs(qty) / max) * 100)
    }))
  })
</script>
