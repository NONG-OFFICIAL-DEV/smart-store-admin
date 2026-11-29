import http from './api'

// GET /api/v1/daily-sales-summaries?branch_id=&date_from=&date_to=
export const getDailySummariesApi = params =>
  http.get('/v1/reports/sales', { params })

// GET /api/v1/v1/reports/:id
export const getDailySummaryByIdApi = id => http.get(`/v1/reports/${id}`)

// GET /api/v1/reports/revenue?branch_id=&date_from=&date_to=
export const getRevenueReportApi = params =>
  http.get('/v1/reports/revenue', { params })

// GET /api/v1/reports/top-customers?branch_id=&date_from=&date_to=&limit=
export const getTopCustomersApi = params =>
  http.get('/v1/reports/top-customers', { params })

// GET /api/v1/reports/inventory?branch_id=&date_from=&date_to= — food/
// ingredient inventory, NOT the same system as Mart's stock
// (getMartInventoryReportApi below) — see CLAUDE.md's cross-system note.
export const getIngredientInventoryReportApi = params =>
  http.get('/v1/reports/inventory', { params })

// GET /api/v1/mart/reports/inventory?branch_id=&date_from=&date_to=&search=
export const getMartInventoryReportApi = params =>
  http.get('/v1/mart/reports/inventory', { params })

// GET /api/v1/mart/reports/purchases?branch_id=&date_from=&date_to=
export const getMartPurchaseReportApi = params =>
  http.get('/v1/mart/reports/purchases', { params })

// ── POS Reports page (src/views/reports/ReportsPage.vue) ───────────────────
// All 5 take { from, to, branch_id } — branch_id omitted means "all
// branches this user can see" (see ResolvesReportBranchAccess backend-side).
// Distinct from the routes above despite similar names — different
// response shape, built for the unified tabbed Reports page specifically.
export const getPosOverviewReportApi = params =>
  http.get('/v1/reports/pos/overview', { params })

export const getPosSalesReportApi = params =>
  http.get('/v1/reports/pos/sales', { params })

// Also takes optional `search`/`category_id`.
export const getPosProductsReportApi = params =>
  http.get('/v1/reports/pos/products', { params })

export const getPosPaymentsReportApi = params =>
  http.get('/v1/reports/pos/payments', { params })

// Food tenants only — see InventoryTab.vue's isFood gate.
export const getPosInventoryReportApi = params =>
  http.get('/v1/reports/pos/inventory', { params })

// Gated on cash_drawers.manage, not reports.view — see routes/api.php's
// own comment on why this one has a separate permission gate.
export const getPosShiftReportApi = params =>
  http.get('/v1/reports/pos/shift', { params })

// Not cached server-side (see PosReportsController::shiftDetail's own
// comment) — always reflects whatever the user just did (cash in/out,
// close, review).
export const getPosShiftDetailApi = (drawerId, params) =>
  http.get(`/v1/reports/pos/shift/${drawerId}`, { params })
