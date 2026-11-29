import { useAuthStore } from '@/stores/authStore'
import { formatCurrency, formatKHR } from '@nong-official-dev/core'

// The Reports page has its own blanket money policy (see its subtitle:
// "All amounts in riel, USD in grey") — distinct from useCurrency()'s
// single-currency-only display used everywhere else in the app. Every
// PosReportsService figure is stored in the TENANT'S OWN base currency
// (USD or KHR — see useCurrency_v2.js's own comment on this), so which
// direction to convert depends on authStore.currency, not a fixed
// assumption. The live/current exchange rate is used here — these are
// AGGREGATE figures spanning many transactions, so there's no single
// historical rate to anchor to (that's only meaningful for one specific
// payment — see PaymentsTab.vue's own exchange-rate list, which uses the
// real saved per-payment rate instead of this).
export function useReportMoney() {
  const authStore = useAuthStore()

  function money(amount) {
    const rate = Number(authStore.posSettings?.khr_exchange_rate) || 4100
    const isKhrBase = authStore.currency === 'KHR'
    const khr = isKhrBase ? amount : amount * rate
    const usd = isKhrBase ? amount / rate : amount

    return {
      primary: formatKHR(khr),
      secondary: `≈ ${formatCurrency(usd)}`
    }
  }

  return { money }
}
