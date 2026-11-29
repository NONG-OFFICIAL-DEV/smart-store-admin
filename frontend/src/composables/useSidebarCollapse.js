import { computed } from 'vue'
import { useDisplay } from 'vuetify'
import { useUiPreferencesStore } from '@/stores/uiPreferencesStore'

// Before the user has ever touched the toggle for a given layout, it starts
// expanded. Each layout remembers its own choice independently (see
// uiPreferencesStore.sidebarCollapsedByLayout) — toggling Classic's sidebar
// must not also change Sidebar-only's.
const DEFAULT_COLLAPSED_BY_VARIANT = {
  classic: false,
  sidebar_only: false
}

// Single source of truth for "is the sidebar collapsed right now," shared by
// Sidebar.vue (which renders it) and Layout.vue (which positions the
// floating collapse handle) so they can never disagree.
//
// variantRef must be a ref/computed holding the current layout variant
// ('classic' | 'sidebar_only' | 'pos_focus').
export function useSidebarCollapse(variantRef) {
  const { mdAndDown } = useDisplay()
  const uiPrefs = useUiPreferencesStore()

  // POS-focus's drawer is always a temporary overlay; every other layout
  // becomes one too below the lg breakpoint (opened via a hamburger/fab
  // instead of showing the floating collapse handle).
  const isTemporary = computed(() => variantRef.value === 'pos_focus' || mdAndDown.value)

  const isCollapsed = computed(() => {
    if (isTemporary.value) return false
    const override = uiPrefs.sidebarCollapsedByLayout[variantRef.value]
    if (typeof override === 'boolean') return override
    return DEFAULT_COLLAPSED_BY_VARIANT[variantRef.value] ?? false
  })

  function toggleCollapse() {
    uiPrefs.setSidebarCollapsed(variantRef.value, !isCollapsed.value)
  }

  return { isTemporary, isCollapsed, toggleCollapse, mdAndDown }
}
