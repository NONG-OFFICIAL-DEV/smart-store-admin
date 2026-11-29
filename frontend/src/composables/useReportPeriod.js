import { ref, computed } from 'vue'

// Shared by every Business Report page's BranchFilterBar wiring
// (@period-change="onPeriodChange" / @date-change="onDateChange") — each
// page used to hand-roll a near-identical version of this date math, with
// StockReport.vue/IngredientInventoryReport.vue's copies missing the
// 'yesterday'/'last_month' branches entirely (silently falling through to
// an empty range). This is the most complete version, lifted from
// MartPurchaseReport.vue.
//
// `load` is called to refetch whenever the resolved date range actually
// changes — declare it as `async function load() {...}` (hoisted) in the
// calling component so it's already bound by the time this composable is
// constructed, regardless of where in the script it's textually defined.
export function useReportPeriod(load, initialPeriod = 'month') {
  const period = ref(initialPeriod)
  const dateFrom = ref('')
  const dateTo = ref('')

  function periodDates(p) {
    const now = new Date()
    const pad = n => String(n).padStart(2, '0')
    const ymd = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`

    if (p === 'today') {
      const t = ymd(now)
      return { from: t, to: t }
    }
    if (p === 'yesterday') {
      const y = new Date(now)
      y.setDate(now.getDate() - 1)
      const t = ymd(y)
      return { from: t, to: t }
    }
    if (p === 'week') {
      const m = new Date(now)
      m.setDate(now.getDate() - now.getDay() + 1)
      return { from: ymd(m), to: ymd(now) }
    }
    if (p === 'month') {
      return { from: `${now.getFullYear()}-${pad(now.getMonth() + 1)}-01`, to: ymd(now) }
    }
    if (p === 'last_month') {
      const first = new Date(now.getFullYear(), now.getMonth() - 1, 1)
      const last = new Date(now.getFullYear(), now.getMonth(), 0)
      return { from: ymd(first), to: ymd(last) }
    }
    if (p === 'year') {
      return { from: `${now.getFullYear()}-01-01`, to: ymd(now) }
    }
    return { from: dateFrom.value, to: dateTo.value }
  }

  function applyPeriod(p) {
    const d = periodDates(p)
    dateFrom.value = d.from
    dateTo.value = d.to
  }

  // Seed dateFrom/dateTo immediately so the first load() (onMounted in the
  // calling page) already has a real range, same as every page's prior
  // onMounted-time periodDates(period.value) call.
  applyPeriod(initialPeriod)

  function onPeriodChange(p) {
    period.value = p
    if (p !== 'custom') {
      applyPeriod(p)
      load()
    }
  }

  function onDateChange({ from, to }) {
    dateFrom.value = from
    dateTo.value = to
    period.value = 'custom'
    if (from && to) load()
  }

  // The immediately-preceding range of the SAME length as the current one
  // (e.g. "This week" → the 7 days before it, not calendar-last-week) — used
  // by the POS Reports page's period-over-period comparison (Overview KPI
  // trend arrows). Local-date arithmetic throughout, consistent with
  // periodDates() above — never UTC (see SaleReport.vue's migration note
  // for why that distinction matters near local midnight).
  const previousPeriodDates = computed(() => {
    if (!dateFrom.value || !dateTo.value) return { from: '', to: '' }
    const from = new Date(dateFrom.value)
    const to = new Date(dateTo.value)
    const days = Math.round((to - from) / 86400000) + 1
    const prevFrom = new Date(from)
    prevFrom.setDate(prevFrom.getDate() - days)
    const prevTo = new Date(to)
    prevTo.setDate(prevTo.getDate() - days)
    const pad = n => String(n).padStart(2, '0')
    const ymd = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
    return { from: ymd(prevFrom), to: ymd(prevTo) }
  })

  return { period, dateFrom, dateTo, onPeriodChange, onDateChange, previousPeriodDates }
}
