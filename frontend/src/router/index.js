import { createRouter, createWebHistory } from 'vue-router'

const routes = [
  {
    path: '/',
    name: 'Login',
    component: () => import('@/views/auth/Login.vue'),
    meta: { transition: 'fade' }
  },
  {
    path: '/register',
    name: 'Register',
    component: () => import('@/views/auth/Register.vue'),
    meta: { transition: 'fade' }
  },
  {
    path: '/forgot-password',
    name: 'ForgotPassword',
    component: () => import('@/views/auth/ForgotPassword.vue'),
    meta: { transition: 'fade' }
  },
  {
    path: '/reset-password',
    name: 'ResetPassword',
    component: () => import('@/views/auth/ResetPassword.vue'),
    meta: { transition: 'fade' }
  },
  {
    path: '/force-password-change',
    name: 'ForcePasswordChange',
    component: () => import('@/views/auth/ForcePasswordChange.vue'),
    // Needed regardless of role, or a super admin who must change their
    // password gets bounced in a loop between here and AdminDashboard
    // (step 3b sends them here, step 6b would otherwise send them back).
    meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
  },
  {
    // Second-screen customer display — full-screen, no sidebar/app bar, no
    // login. Reachable with zero auth (see PUBLIC_AUTH_ROUTES below): a
    // freshly-unboxed tablet opening this URL has no token at all, and even
    // once paired it never logs in, it just holds a device_token.
    path: '/customer-display',
    name: 'CustomerDisplay',
    component: () => import('@/views/pos/CustomerDisplayPage.vue'),
    meta: { transition: 'fade', superAdminAccessible: true }
  },
  {
    path: '/layout',
    name: 'Layout',
    component: () => import('@/views/layout/Layout.vue'),
    meta: { transition: 'fade' },
    children: [
      {
        path: '/tenants',
        name: 'tenants',
        component: () => import('@/views/tenants/TenantView.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      {
        path: '/tenants/:id/subscription',
        name: 'tenant-subscription',
        component: () => import('@/views/tenants/TenantSubscriptionPage.vue'),
        meta: { requiresAuth: true, transition: 'slide', superAdminAccessible: true }
      },
      {
        path: '/tenants/:id',
        name: 'tenant-details',
        component: () => import('@/views/tenants/TenantDetails.vue'),
        meta: { requiresAuth: true, transition: 'slide', superAdminAccessible: true }
      },
      {
        path: '/account',
        name: 'account',
        component: () => import('@/views/account/Account.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      {
        // Change Password/Email + 2FA moved into Account > Security
        // (used to be its own page, duplicating Account > Profile's
        // Change Password form) — kept as a redirect so old links/
        // bookmarks still land somewhere real.
        path: '/settings-security',
        redirect: '/account?tab=security'
      },
      {
        path: '/settings',
        name: 'settings-hub',
        component: () => import('@/views/settings/SettingsHub.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/tenants-billing',
        name: 'tenant-billing',
        component: () => import('@/views/tenants/TenantBilling.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/pos/retail',
        name: 'pos-retail',
        component: () => import('@/views/pos/RetailPos.vue'),
        meta: { requiresAuth: true, permission: 'orders.manage', transition: 'fade' }
      },
      {
        path: '/pos/food',
        name: 'pos-food',
        component: () => import('@/views/pos/FoodPos.vue'),
        meta: { requiresAuth: true, permission: 'orders.manage', transition: 'fade' }
      },
      {
        path: '/orders',
        name: 'orders-admin',
        component: () => import('@/views/orders/OrdersManagement.vue'),
        meta: { requiresAuth: true, permission: 'reports.view', transition: 'fade' }
      },
      {
        path: '/kitchen',
        name: 'kitchen',
        component: () => import('@/views/kitchen/KitchenDisplay.vue'),
        meta: { requiresAuth: true, permission: 'kitchen.manage', transition: 'fade' }
      },
      // Products/Categories/Modifiers/Menus/Branch-Menus used to be one
      // tabbed hub page (CatalogHub.vue) — Category/Menu/Modifier/Branch-Menu
      // management moved into "manage" dialogs launched from the Products
      // page toolbar instead (see ProductManagement.vue), so their old
      // routes below just redirect straight to /products now. Inventory
      // (Stock/Purchase-Orders/Suppliers) and Customers (Customers/Loyalty)
      // still use the tabbed-hub pattern, unaffected by this.
      {
        path: '/catalog',
        redirect: '/products'
      },
      {
        path: '/inventory',
        redirect: '/inventory/stock'
      },
      {
        path: '/inventory/stock',
        name: 'inventory-stock',
        component: () => import('@/views/stocks/InventoryStockPage.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'inventory.manage' }
      },
      {
        path: '/inventory/purchase-orders',
        name: 'inventory-purchase-orders',
        component: () => import('@/views/stocks/InventoryPurchaseOrdersPage.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'purchase_orders.manage' }
      },
      {
        path: '/inventory/suppliers',
        name: 'inventory-suppliers',
        component: () => import('@/views/stocks/SupplierManagement.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'suppliers.manage' }
      },
      {
        path: '/settings/cash-registers',
        name: 'cash-registers',
        component: () => import('@/views/settings/CashRegisterManagement.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: ['payments.manage', 'cash_drawers.manage'] }
      },
      {
        path: '/customers-hub',
        redirect: '/customers'
      },
      {
        path: '/customers',
        name: 'customers',
        component: () => import('@/views/customers/CustomerList.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'customers.manage' }
      },
      {
        path: '/customers/rewards',
        name: 'customers-rewards',
        component: () => import('@/views/customers/LoyaltyRewards.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'customers.manage' }
      },
      {
        path: '/customers/loyalty',
        name: 'customers-loyalty',
        component: () => import('@/views/loyalty/Loyalty.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'promotions.manage' }
      },
      {
        path: '/categories',
        name: 'categories',
        redirect: '/products'
      },
      {
        path: '/dashboard',
        name: 'Dashboard',
        component: () => import('@/views/Dashboard.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/admin-dashboard',
        name: 'AdminDashboard',
        component: () => import('@/views/AdminDashboard.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      {
        path: '/system/integrations',
        name: 'Integrations',
        component: () => import('@/views/Integrations.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      // Telegram Bot and E-Menu Settings were merged into one Integrations
      // page — old links/bookmarks still land somewhere real.
      {
        path: '/telegram-settings',
        name: 'TelegramSettings',
        redirect: { name: 'Integrations' }
      },
      {
        path: '/emenu-settings',
        name: 'EmenuSettings',
        redirect: { name: 'Integrations' }
      },
      {
        path: '/branches',
        name: 'branches',
        redirect: to => ({ name: 'settings-hub', query: { ...to.query, section: 'branches' } })
      },
      {
        path: '/roles-management',
        name: 'RolesManagement',
        component: () => import('@/views/rolePermissions/Role.vue'),
        meta: {
          requiresAuth: true,
          transition: 'fade',
          superAdminAccessible: true,
          permission: 'roles.manage'
        }
      },
      {
        path: '/role-permissions',
        name: 'RolesPermission',
        component: () => import('@/views/rolePermissions/Permission.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      {
        path: '/system-categories',
        name: 'SystemCategories',
        component: () => import('@/views/products/CategoryTemplatesTab.vue'),
        // Hybrid category model: this manages category_templates (platform
        // reference data every tenant's own categories get copied FROM at
        // signup — see TenantService::copyCategoryTemplatesTo()), not the
        // tenant's own categories table at all anymore.
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true, adminOnly: true }
      },
      {
        path: '/system-modifier-groups',
        name: 'SystemModifierGroups',
        component: () => import('@/views/products/ModifierGroupTemplatesTab.vue'),
        // Platform-owned modifier_group_templates — same manual "+ Add from
        // templates" copy flow as category templates, but no signup
        // auto-seed (see ModifierGroupTemplate.php).
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true, adminOnly: true }
      },
      {
        path: '/branch-menus',
        name: 'BranchMenus',
        redirect: { path: '/menu-management' }
      },
      {
        path: '/products',
        name: 'Products',
        component: () => import('@/views/products/ProductManagement.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'products.manage' }
      },
      {
        // Create and edit/view are now ONE page (ProductPage.vue, formerly
        // ProductDetail.vue) — create mode shows only the Basics section;
        // saving transitions in place into edit mode at /products/:id (see
        // ProductPage.vue's own create -> router.replace flow).
        path: '/products/new',
        name: 'ProductCreate',
        component: () => import('@/views/products/ProductPage.vue'),
        meta: {
          requiresAuth: true,
          permission: 'products.manage',
          transition: 'slide'
        }
      },
      {
        path: '/products/:id',
        name: 'ProductPage',
        component: () => import('@/views/products/ProductPage.vue'),
        meta: { requiresAuth: true, transition: 'slide' }
      },
      // ── Legacy URLs — kept as redirects so bookmarks/external links
      //    still land somewhere real, not deleted outright. ─────────────────
      {
        path: '/products/create',
        redirect: { name: 'ProductCreate' }
      },
      {
        path: '/products/:id/edit',
        redirect: to => ({ name: 'ProductPage', params: { id: to.params.id } })
      },
      {
        path: '/products/:id/units',
        redirect: to => ({ name: 'ProductPage', params: { id: to.params.id } })
      },
      {
        path: '/product-details/:id',
        redirect: to => ({ name: 'ProductPage', params: { id: to.params.id } })
      },
      {
        path: '/product-modifier-groups',
        name: 'modifiergroups',
        redirect: '/products'
      },
      {
        path: '/suppliers',
        name: 'Suppliers',
        redirect: '/inventory/suppliers'
      },
      {
        path: '/stocks',
        name: 'Stocks',
        redirect: '/inventory/stock'
      },
      {
        path: '/purchases',
        name: 'Purchases',
        redirect: '/inventory/purchase-orders'
      },
      {
        path: '/stock-reports',
        name: 'InventoryReport',
        component: () => import('@/views/reports/StockReport.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/revenue-reports',
        name: 'RevenueReport',
        component: () => import('@/views/reports/RevenueReport.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/ingredient-inventory-reports',
        name: 'IngredientInventoryReport',
        component: () => import('@/views/reports/IngredientInventoryReport.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/audit-logs',
        name: 'AuditLogs',
        component: () => import('@/views/auditLogs/AuditLogPage.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      {
        path: '/audit-log/:id',
        name: 'audit-log-details',
        component: () => import('@/views/auditLogs/AuditLogDetails.vue'),
        props: true,
        meta: { transition: 'slide', superAdminAccessible: true }
      },
      {
        path: '/orders-reports',
        name: 'Sales',
        component: () => import('@/views/reports/SaleReport.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      // Unified Reports page (Overview/Sales/Products/Payments/Inventory/
      // Shift tabs) — supersedes the old Business nav group. The 3 routes
      // above (stock/revenue/ingredient-inventory/orders reports) are kept
      // reachable directly (no nav link) as a safety net until this page's
      // tabs reach full parity, then get removed in a final cleanup pass.
      {
        path: '/reports',
        name: 'Reports',
        component: () => import('@/views/reports/ReportsPage.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: ['reports.view', 'cash_drawers.manage'] }
      },
      {
        path: '/menu-management',
        name: 'MenuManagement',
        component: () => import('@/views/catalogs/MenuHub.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'menus.manage' }
      },
      {
        path: '/notifications',
        name: 'Notifications',
        component: () => import('@/views/Notification.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      // Staff/Shifts/ShiftAssignments used to be one tabbed Workforce hub
      // page (WorkforceHub.vue) — Shift/Assignment management moved into
      // "manage" dialogs launched from the Employee page toolbar instead
      // (see StaffManagement.vue), so their old routes below just redirect
      // straight to /employees now, same as the earlier Products/Categories
      // restructuring.
      {
        path: '/employees',
        name: 'employees',
        component: () => import('@/views/staff/StaffManagement.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'staff.manage' }
      },
      {
        path: '/workforce',
        redirect: '/employees'
      },
      {
        path: '/staff-management',
        name: 'Staff',
        redirect: '/employees'
      },
      {
        path: '/shift-assignments',
        name: 'ShiftAssignments',
        redirect: '/employees'
      },
      {
        path: '/shift-management',
        name: 'Shifts',
        redirect: '/employees'
      },
      {
        path: '/dining-table',
        component: () => import('@/views/tables/TableManagement.vue'),
        meta: { transition: 'fade' }
      },
      {
        path: '/reservations',
        component: () => import('@/views/reservations/Reservation.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/ingredients',
        name: 'ingredients',
        component: () => import('@/views/ingredients/Ingredient.vue'),
        meta: { requiresAuth: true, transition: 'fade', permission: 'ingredients.manage' }
      },
      {
        path: '/mart/purchase-order',
        name: 'MartPurchaseOrders',
        redirect: '/inventory/purchase-orders'
      },
      // Food and Mart purchase orders used to have separate create/edit
      // routes (Food as a dialog inside PurchaseManagement.vue, Mart as its
      // own page). Both now share one route — PurchaseOrderFormPage.vue
      // picks FoodPoForm.vue vs the pre-existing MartPoForm.vue by business
      // type — so the old Mart-only paths just redirect here.
      {
        path: '/purchase-orders/create',
        name: 'purchase-order-create',
        component: () => import('@/views/stocks/PurchaseOrderFormPage.vue'),
        meta: { requiresAuth: true, transition: 'slide', permission: 'purchase_orders.manage' }
      },
      {
        path: '/purchase-orders/:id/edit',
        name: 'purchase-order-edit',
        component: () => import('@/views/stocks/PurchaseOrderFormPage.vue'),
        meta: { requiresAuth: true, transition: 'slide', permission: 'purchase_orders.manage' }
      },
      {
        path: '/mart/purchase-orders/create',
        redirect: '/purchase-orders/create'
      },
      {
        path: '/mart/purchase-orders/:id/edit',
        redirect: to => ({ name: 'purchase-order-edit', params: to.params })
      },
      {
        path: '/mart/stock',
        name: 'MartStock',
        redirect: '/inventory/stock'
      },
      {
        path: '/mart/stock-movements',
        name: 'MartStockMovements',
        component: () => import('@/views/mart/MartStockMovements.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/mart/reports/purchases',
        name: 'MartPurchaseReport',
        component: () => import('@/views/reports/MartPurchaseReport.vue'),
        meta: { requiresAuth: true, transition: 'fade' }
      },
      {
        path: '/loyalty',
        name: 'loyalty',
        redirect: '/customers/loyalty'
      },
      {
        path: '/plan',
        name: 'plans',
        component: () => import('@/views/subscriptions/Plan.vue'),
        meta: { requiresAuth: true, transition: 'fade', superAdminAccessible: true }
      },
      {
        path: '/access-denied',
        name: 'AccessDenied',
        component: () => import('@/views/AccessDeniedView.vue'),
        meta: { transition: 'fade', superAdminAccessible: true }
      },
      {
        path: '/:pathMatch(.*)*',
        name: 'NotFound',
        component: () => import('@/views/NotFoundView.vue'),
        meta: { transition: 'fade' }
      }
    ]
  }
]

const router = createRouter({
  history: createWebHistory(),
  routes
})

// Reachable without a token AND without redirecting a logged-in visitor
// away — signup/forgot/reset are legitimate destinations even mid-session
// (e.g. a link opened in a new tab), unlike Login itself which a logged-in
// user should never land back on.
const PUBLIC_AUTH_ROUTES = ['Login', 'Register', 'ForgotPassword', 'ResetPassword', 'CustomerDisplay']

// Returning a route location redirects, `false` cancels, and `true`
// (or nothing) lets the navigation continue — no `next()` callback.
router.beforeEach(async (to, from) => {
  const { useAuthStore } = await import('@/stores/authStore')
  const authStore = useAuthStore()
  const token = localStorage.getItem('token')

  // ── 1. No token → force Login (except the other public auth routes) ───
  if (!token) {
    authStore.$reset() // clear stale state
    if (PUBLIC_AUTH_ROUTES.includes(to.name)) return true
    return { name: 'Login' }
  }

  // ── 2. Fetch user if not loaded ────────────────────────────────────────
  if (!authStore.me?.id) {
    try {
      await authStore.fetchMe()
    } catch {
      localStorage.removeItem('token')
      if (PUBLIC_AUTH_ROUTES.includes(to.name)) return true
      return { name: 'Login' }
    }
  }

  // ── 3. Logged-in user hits Login → redirect by role ───────────────────
  if (to.name === 'Login') {
    return { name: resolveHome(authStore) }
  }

  // ── 3b. Temporary password still active → force the change-password screen ─
  if (authStore.mustChangePassword && to.name !== 'ForcePasswordChange') {
    return { name: 'ForcePasswordChange' }
  }
  if (!authStore.mustChangePassword && to.name === 'ForcePasswordChange') {
    return { name: resolveHome(authStore) }
  }

  // ── 4. Unknown route → redirect by role ───────────────────────────────
  if (to.name === 'NotFound') {
    return { name: resolveHome(authStore) }
  }

  // ── 5. Route requires a specific permission ────────────────────────────
  // meta.permission may be a single code or an array (OR-matched, any one
  // suffices) — same convention useSidebarMenu.js already uses for nav
  // visibility, extended here so the two stay consistent.
  if (to.meta.permission) {
    const codes = Array.isArray(to.meta.permission) ? to.meta.permission : [to.meta.permission]
    if (!authStore.canAny(...codes)) {
      return { name: resolveHome(authStore) }
    }
  }

  // ── 6. Route is admin-only ─────────────────────────────────────────────
  if (to.meta.adminOnly && !authStore.isSuperAdmin && !authStore.isOwner) {
    return { name: resolveHome(authStore) }
  }

  // ── 6b. Super admin browsing tenant-owned business data ────────────────
  // TenantScope deliberately bypasses tenant filtering for super admins on
  // the backend (support/oversight access to any tenant's raw data via
  // API/tinker) — but that's not the same as the admin *frontend* freely
  // browsing every tenant's menus/products/customers/etc. mixed together
  // with no tenant context, same boundary photo-studio-saas enforces via
  // separate /admin vs / route groups. Secure-by-default: a route needs
  // `superAdminAccessible: true` to be reachable by a super admin; any
  // route added later without it is tenant-territory by default.
  if (authStore.isSuperAdmin && !to.meta.superAdminAccessible) {
    return { name: 'AccessDenied', query: { redirect: to.fullPath } }
  }

  const detailToList =
    from.meta.transition === 'slide' && to.meta.transition === 'fade'

  // List/dashboard going to detail/form pages → slide
  const listToDetail =
    from.meta.transition === 'fade' && to.meta.transition === 'slide'

  if (listToDetail) {
    to.meta.transitionName = 'slide'
  } else if (detailToList) {
    to.meta.transitionName = 'slide-right'
  } else {
    to.meta.transitionName = to.meta.transition || 'fade'
  }

  return true
})

// ── Helper: pick landing page based on role ────────────────────────────────
function resolveHome(authStore) {
  return authStore.isOwner ? 'Dashboard' : 'AdminDashboard'
  // || authStore.isSuperAdmin)
}

export default router