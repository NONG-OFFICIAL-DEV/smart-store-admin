import { computed } from 'vue'
import { useAuthStore } from '@/stores/authStore'

// Tab visibility for the POS Reports page (src/views/reports/ReportsPage.vue).
// No new permission strings — reuses what already exists: `reports.view`
// gates the five business-reporting tabs, `cash_drawers.manage` gates Shift
// & cash drawer (so a cashier who only opens/closes their own drawer sees
// just that one tab, with no tab bar at all — see `showTabBar` below).
const ALL_TABS = [
  { key: 'overview', titleKey: 'reports.tabs.overview', icon: 'mdi-view-dashboard-outline', permission: 'reports.view' },
  { key: 'sales', titleKey: 'reports.tabs.sales', icon: 'mdi-chart-bar', permission: 'reports.view' },
  { key: 'products', titleKey: 'reports.tabs.products', icon: 'mdi-food-outline', permission: 'reports.view' },
  { key: 'payments', titleKey: 'reports.tabs.payments', icon: 'mdi-cash-multiple', permission: 'reports.view' },
  {
    key: 'inventory',
    titleKey: 'reports.tabs.inventory',
    icon: 'mdi-clipboard-list-outline',
    permission: 'reports.view',
    // Ingredient/recipe-based inventory reporting only makes sense for food
    // tenants — Mart's own stock report is a separate page (see
    // inventory-group's "stock-report" nav entry), not one of these tabs.
    visible: ctx => ctx.isFood
  },
  { key: 'shift', titleKey: 'reports.tabs.shift', icon: 'mdi-cash-register', permission: 'cash_drawers.manage' }
]

export function useReportTabAccess() {
  const authStore = useAuthStore()

  const visibleTabs = computed(() =>
    ALL_TABS.filter(tab => {
      if (tab.visible && !tab.visible({ isFood: authStore.isFood, isMart: authStore.isMart })) return false
      return authStore.can(tab.permission)
    })
  )

  // Matches the sidebar's own "hide the tab bar when there's nothing to
  // switch between" convention (see sidebarMenu.js groups auto-hiding when
  // empty) — a single-tab user (typical cashier) just sees that tab's
  // content directly, no empty-feeling chrome around it.
  const showTabBar = computed(() => visibleTabs.value.length > 1)

  const defaultTab = computed(() => visibleTabs.value[0]?.key ?? null)

  return { visibleTabs, showTabBar, defaultTab }
}
