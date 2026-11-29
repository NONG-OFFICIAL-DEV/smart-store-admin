<template>
  <v-container fluid class="pa-0">
    <AppToolbar icon="mdi-chart-areaspline" :title="t('reports.title')" :subtitle="t('reports.subtitle')" />

    <ReportsFilterBar :exporting="exporting" @change="onFilterChange" @export="onExport" />

    <v-tabs v-if="showTabBar" v-model="tab" color="primary" class="mb-4">
      <v-tab v-for="item in visibleTabs" :key="item.key" :value="item.key">
        <v-icon :icon="item.icon" size="16" class="mr-1" />
        {{ t(item.titleKey) }}
      </v-tab>
    </v-tabs>

    <div v-if="!visibleTabs.length" class="pa-10 text-center text-medium-emphasis">
      {{ t('reports.empty.no_access') }}
    </div>

    <v-tabs-window v-else v-model="tab">
      <v-tabs-window-item value="overview">
        <OverviewTab
          v-if="tab === 'overview'"
          :filters="filters"
          @view-products="goToTab('products')"
          @view-shift="goToTab('shift')"
        />
      </v-tabs-window-item>
      <v-tabs-window-item value="sales">
        <SalesTab v-if="tab === 'sales'" :filters="filters" />
      </v-tabs-window-item>
      <v-tabs-window-item value="products">
        <ProductsTab v-if="tab === 'products'" :filters="filters" />
      </v-tabs-window-item>
      <v-tabs-window-item value="payments">
        <PaymentsTab v-if="tab === 'payments'" :filters="filters" />
      </v-tabs-window-item>
      <v-tabs-window-item value="inventory">
        <InventoryTab v-if="tab === 'inventory'" :filters="filters" />
      </v-tabs-window-item>
      <v-tabs-window-item value="shift">
        <ShiftTab v-if="tab === 'shift'" :filters="filters" />
      </v-tabs-window-item>
    </v-tabs-window>
  </v-container>
</template>

<script setup>
  import { ref, watch } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { useI18n } from 'vue-i18n'
  import { useAppUtils, AppToolbar } from '@nong-official-dev/core'
  import { useReportTabAccess } from '@/composables/useReportTabAccess'
  import ReportsFilterBar from '@/components/reports/pos/ReportsFilterBar.vue'
  import OverviewTab from '@/components/reports/pos/OverviewTab.vue'
  import SalesTab from '@/components/reports/pos/SalesTab.vue'
  import ProductsTab from '@/components/reports/pos/ProductsTab.vue'
  import PaymentsTab from '@/components/reports/pos/PaymentsTab.vue'
  import InventoryTab from '@/components/reports/pos/InventoryTab.vue'
  import ShiftTab from '@/components/reports/pos/ShiftTab.vue'

  const { t } = useI18n()
  const { notif } = useAppUtils()
  const route = useRoute()
  const router = useRouter()
  const { visibleTabs, showTabBar, defaultTab } = useReportTabAccess()

  const VALID_TABS = ['overview', 'sales', 'products', 'payments', 'inventory', 'shift']
  const isAllowed = key => visibleTabs.value.some(t => t.key === key)
  // Cross-tab links (Overview's "See all" / alert "View") — a no-op if
  // this user doesn't actually have that tab (e.g. no cash_drawers.manage).
  const goToTab = key => {
    if (isAllowed(key)) tab.value = key
  }

  // URL is the source of truth (refresh/deep-link keeps the tab) — same
  // pattern as Account.vue's own ?tab= handling. Falls back to the first
  // tab this user is actually allowed to see, not always 'overview'.
  const initialTab = VALID_TABS.includes(route.query.tab) && isAllowed(route.query.tab)
    ? route.query.tab
    : defaultTab.value
  const tab = ref(initialTab)

  watch(tab, value => {
    router.replace({ query: { ...route.query, tab: value } })
  })
  watch(
    () => route.query.tab,
    value => {
      if (VALID_TABS.includes(value) && isAllowed(value) && value !== tab.value) tab.value = value
    }
  )

  // ── Shared filters, handed down to whichever tab is active ────────────────
  const filters = ref({ period: 'today', dateFrom: '', dateTo: '', branchId: null, previousPeriodDates: { from: '', to: '' } })
  function onFilterChange(next) {
    filters.value = next
  }

  // ── Export (backend endpoint added in Phase 2) ─────────────────────────────
  // Phase 2 wires this to GET /reports/{tab}/export?format=&from=&to=&branch_id=
  // using the existing useFileDownload() composable, same as every other
  // report page's export button.
  const exporting = ref(false)
  function onExport(format) {
    notif(t('reports.empty.export_not_ready', { format: format.toUpperCase() }), { type: 'info' })
  }
</script>
