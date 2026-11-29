<template>
  <div>
    <div v-if="showSearch || filterOptions.length" class="filter-bar">
      <v-row density="compact" align="center">
        <v-col v-if="showSearch" cols="12" :sm="filterOptions.length ? 5 : 12">
          <v-text-field
            :model-value="search"
            :placeholder="searchPlaceholder"
            variant="outlined"
            rounded="lg"
            hide-details
            clearable
            prepend-inner-icon="mdi-magnify"
            @update:model-value="emit('update:search', $event ?? '')"
          />
        </v-col>
        <v-col v-if="filterOptions.length" cols="12" :sm="showSearch ? 7 : 12" class="d-flex align-center">
          <v-chip-group
            :model-value="filterValue"
            selected-class="font-weight-bold"
            @update:model-value="emit('update:filterValue', $event)"
          >
            <v-chip
              v-for="opt in filterOptions"
              :key="opt.value"
              :value="opt.value"
              :color="opt.color"
              size="small"
              variant="tonal"
              filter
              rounded="lg"
            >
              {{ opt.label }}
            </v-chip>
          </v-chip-group>
        </v-col>
      </v-row>
      <v-divider class="mt-2" />
    </div>

    <v-data-table :headers="headers" :items="items" :items-per-page="itemsPerPage" :item-value="itemValue" :loading="loading">
      <template v-for="(_, slotName) in $slots" #[slotName]="slotProps" :key="slotName">
        <slot :name="slotName" v-bind="slotProps" />
      </template>

      <template v-if="!$slots['no-data']" #no-data>
        <div class="empty-state">
          <v-icon :icon="emptyIcon" size="48" color="grey-lighten-2" />
          <div class="text-body-medium text-grey mt-2">{{ emptyText }}</div>
        </div>
      </template>
    </v-data-table>
  </div>
</template>

<script setup>
  // Lightweight CLIENT-SIDE report table — the search/filter-chip chrome and
  // v-data-table shell shared by StockReport's ProductsTab, RevenueReport's
  // top-customers table, IngredientInventoryReport's low-stock table, and
  // MartPurchaseReport's top-products/recent-POs tables. Deliberately not
  // AppTable: every one of these receives one fully-loaded array from a
  // single report GET (not a server-paginated endpoint), and the actual
  // search/filter narrowing is done by the PARENT page's own computed
  // (matching ProductsTab.vue's existing contract) — this component only
  // owns presentation, not filtering logic, so there's one place per page
  // that decides how "search" and "filter" apply to that page's own data
  // shape instead of a second, hidden filtering layer in here.
  defineProps({
    items: { type: Array, default: () => [] },
    headers: { type: Array, required: true },
    search: { type: String, default: '' },
    showSearch: { type: Boolean, default: true },
    searchPlaceholder: { type: String, default: '' },
    filterValue: { type: [String, Number, null], default: null },
    filterOptions: { type: Array, default: () => [] }, // [{ value, label, color }]
    loading: { type: Boolean, default: false },
    itemValue: { type: String, default: 'id' },
    itemsPerPage: { type: Number, default: 10 },
    emptyIcon: { type: String, default: 'mdi-table-off' },
    emptyText: { type: String, default: '' }
  })

  const emit = defineEmits(['update:search', 'update:filterValue'])
</script>

<style scoped>
  .filter-bar {
    padding: 16px 16px 8px;
  }
  .empty-state {
    text-align: center;
    padding: 40px 0;
  }
</style>
