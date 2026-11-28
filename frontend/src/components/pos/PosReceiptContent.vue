<template>
  <div v-if="receipt">
    <div class="text-center mb-3">
      <div class="text-body-large font-weight-bold">{{ receipt.branch_name }}</div>
      <div v-if="receipt.branch_address" class="text-body-small text-medium-emphasis">
        {{ receipt.branch_address }}
      </div>
      <div v-if="receipt.branch_phone" class="text-body-small text-medium-emphasis">
        {{ receipt.branch_phone }}
      </div>
    </div>

    <!-- Bill (unpaid) vs. Receipt (paid) — only set by the Tables flow
         (BillDrawer.vue passes mode="bill", PaymentDialog.vue passes
         mode="receipt"); other consumers (POS checkout, historical order
         lookup) leave mode unset and get no banner, unchanged. -->
    <div v-if="mode === 'bill'" class="text-center mb-3">
      <div class="text-body-large font-weight-bold">BILL / វិក្កយបត្រ</div>
      <div class="text-body-small font-weight-bold">NOT PAID / មិនទាន់បង់</div>
    </div>
    <div v-else-if="mode === 'receipt'" class="text-center mb-3">
      <div class="text-body-large font-weight-bold">RECEIPT / បង្កាន់ដៃ</div>
      <div class="text-body-small font-weight-bold">PAID / បានបង់</div>
    </div>

    <v-divider class="mb-2" />

    <div class="d-flex justify-space-between text-body-small mb-1">
      <span>Order # / លេខបញ្ជាទិញ</span>
      <span class="font-weight-medium">{{ receipt.order_number }}</span>
    </div>
    <div v-if="receipt.branch_name" class="d-flex justify-space-between text-body-small mb-1">
      <span>Branch / សាខា</span>
      <span class="font-weight-medium">{{ receipt.branch_name }}</span>
    </div>
    <div v-if="receipt.order_type && authStore.posSettings?.show_order_type" class="d-flex justify-space-between text-body-small mb-1">
      <span>{{ $t('pos.receipt.order_type') }}</span>
      <span class="font-weight-medium">{{ $t(`pos.cart.order_type.${receipt.order_type}`) }}</span>
    </div>
    <div v-if="receipt.table_number" class="d-flex justify-space-between text-body-small mb-1">
      <span>Table / តុ</span>
      <span class="font-weight-medium">{{ receipt.table_number }}</span>
    </div>
    <div v-if="receipt.customer_name" class="d-flex justify-space-between text-body-small mb-1">
      <span>Customer / អតិថិជន</span>
      <span class="font-weight-medium">{{ receipt.customer_name }}</span>
    </div>
    <div v-if="receipt.cashier && authStore.posSettings?.show_cashier_name" class="d-flex justify-space-between text-body-small mb-1">
      <span>Cashier / អ្នកគិតលុយ</span>
      <span class="font-weight-medium">{{ receipt.cashier }}</span>
    </div>
    <div class="d-flex justify-space-between text-body-small mb-2">
      <span>Date / កាលបរិច្ឆេទ</span>
      <span class="font-weight-medium">{{ receipt.date }}</span>
    </div>

    <v-divider class="mb-2" />

    <div v-for="(item, idx) in receipt.items" :key="idx" class="receipt-item-grid mb-2">
      <div class="receipt-item-name font-weight-medium">
        {{ item.name }}
        <div v-if="optionsLine(item)" class="receipt-item-note">{{ optionsLine(item) }}</div>
        <div v-if="item.note" class="receipt-item-note">Note: {{ item.note }}</div>
      </div>
      <div class="receipt-item-price font-weight-medium">{{ formatBase(item.total_price) }}</div>
      <div class="receipt-item-qty font-weight-medium">{{ item.qty }}</div>
    </div>

    <v-divider class="mb-2" />

    <div class="d-flex justify-space-between text-body-small mb-1">
      <span>Subtotal / សរុបរង</span>
      <span>{{ formatBase(receipt.subtotal) }}</span>
    </div>
    <div v-if="receipt.discount" class="d-flex justify-space-between text-body-small mb-1">
      <span>Discount / បញ្ចុះតម្លៃ</span>
      <span>-{{ formatBase(receipt.discount) }}</span>
    </div>
    <div v-if="receipt.tax" class="d-flex justify-space-between text-body-small mb-1">
      <span>Tax / ពន្ធ</span>
      <span>{{ formatBase(receipt.tax) }}</span>
    </div>
    <div v-if="receipt.service_charge" class="d-flex justify-space-between text-body-small mb-1">
      <span>Service Charge / ថ្លៃសេវា</span>
      <span>{{ formatBase(receipt.service_charge) }}</span>
    </div>
    <div class="d-flex justify-space-between text-body-large font-weight-bold mt-2">
      <span>Total / សរុប</span>
      <span>{{ formatBase(receipt.total) }}</span>
    </div>
    <!-- Dual-currency lines — print-only (the on-screen Payment
         dialog/Bill drawer stay single-currency; see useCurrency_v2.js).
         Bill mode has no saved rate yet, so it uses today's live tenant
         setting; receipt mode uses the rate actually stamped on the
         payment, so a reprint stays correct even after the rate changes. -->
    <div class="d-flex justify-space-between text-body-small text-medium-emphasis">
      <span>{{ currency === 'KHR' ? 'Total (USD) / សរុប ($)' : 'Total (KHR) / សរុប (៛)' }}</span>
      <span>{{ formatOtherCurrency(receipt.total) }}</span>
    </div>
    <div class="d-flex justify-space-between text-body-small text-medium-emphasis">
      <span>Exchange Rate / អត្រាប្តូរប្រាក់</span>
      <span>$1 = {{ rateDisplay }} ៛</span>
    </div>

    <template v-if="receipt.payment_method === 'pay_later'">
      <v-divider class="my-2" />
      <v-alert type="warning" variant="tonal" density="compact" rounded="lg">
        Not Paid Yet / មិនទាន់បង់ប្រាក់
      </v-alert>
    </template>
    <template v-else-if="receipt.payment_method === 'cash'">
      <v-divider class="my-2" />
      <div class="d-flex justify-space-between text-body-small mb-1">
        <span>Cash / សាច់ប្រាក់</span>
        <span>{{ formatBase(receipt.total) }}</span>
      </div>
      <div class="d-flex justify-space-between text-body-small mb-1">
        <span>Received / ទទួលបាន</span>
        <span>{{ receivedLine }}</span>
      </div>
      <div class="d-flex justify-space-between text-body-small">
        <span>Change / ប្រាក់អាប់</span>
        <span>{{ changeInKhr }}</span>
      </div>
    </template>
    <template v-else-if="receipt.payment_method === 'qr_code' || receipt.payment_method === 'qr'">
      <v-divider class="my-2" />
      <div class="d-flex justify-space-between text-body-small mb-1">
        <span>Paid by QR / បង់តាម QR</span>
        <span>{{ formatBase(receipt.total) }}</span>
      </div>
      <div v-if="receipt.reference" class="d-flex justify-space-between text-body-small">
        <span>Ref / លេខយោង</span>
        <span>{{ receipt.reference }}</span>
      </div>
    </template>
    <template v-else-if="receipt.payment_method === 'card'">
      <v-divider class="my-2" />
      <div class="d-flex justify-space-between text-body-small mb-1">
        <span>Card / កាត</span>
        <span>{{ formatBase(receipt.total) }}</span>
      </div>
      <div v-if="receipt.reference" class="d-flex justify-space-between text-body-small">
        <span>Approval / លេខអនុម័ត</span>
        <span>{{ receipt.reference }}</span>
      </div>
    </template>
    <template v-else-if="receipt.payment_method">
      <v-divider class="my-2" />
      <div class="d-flex justify-space-between text-body-small">
        <span>{{ $t('pos.receipt.payment_method') }}</span>
        <span class="text-uppercase">{{ receipt.payment_method }}</span>
      </div>
    </template>

    <template v-if="receipt.queue_number_display && authStore.posSettings?.show_queue_number">
      <v-divider class="my-3" />
      <div class="text-center">
        <div class="receipt-queue-number">{{ receipt.queue_number_display }}</div>
        <div class="receipt-queue-label">លេខរងចាំ / Ticket No.</div>
      </div>
    </template>
  </div>
</template>

<script setup>
  import { computed } from 'vue'
  import { formatCurrency, formatKHR } from '@nong-official-dev/core'
  import { useAuthStore } from '@/stores/authStore'
  import { useCurrency } from '@/composables/useCurrency_v2.js'
  import { formatItemOptions, formatReceivedAmounts } from '@/utils/printReceipt.js'

  const props = defineProps({
    receipt: { type: Object, default: null },
    // 'bill' | 'receipt' | null — drives the BILL/NOT PAID vs RECEIPT/PAID
    // banner. Left unset by consumers outside the Tables flow.
    mode: { type: String, default: null }
  })

  const authStore = useAuthStore()
  const { formatBase, currency } = useCurrency()

  // Print-only currency conversion — deliberately NOT part of
  // useCurrency_v2.js (which was simplified to base-currency-only for the
  // on-screen dialogs after a display bug). A paper receipt showing both
  // USD and KHR is a standard Cambodia POS convention regardless of which
  // one is the tenant's bookkeeping currency, so it's kept local to this
  // print-only component instead of reintroduced app-wide.
  const effectiveRate = computed(() => {
    const rate = Number(props.receipt?.exchange_rate)
    return rate > 0 ? rate : Number(authStore.posSettings?.khr_exchange_rate) || 4100
  })

  const rateDisplay = computed(() => new Intl.NumberFormat('en-US').format(effectiveRate.value))

  function formatOtherCurrency(amountBase) {
    const rate = effectiveRate.value
    if (currency.value === 'KHR') {
      return formatCurrency(Number(amountBase || 0) / rate)
    }
    const rounding = Number(authStore.posSettings?.khr_rounding) || 100
    const raw = Number(amountBase || 0) * rate
    return formatKHR(Math.round(raw / rounding) * rounding)
  }

  // Same formatter every print path uses (printReceipt.js) — bare choice
  // values joined by " • ", e.g. "L • Less Sweet • Pearl +$0.50", so the
  // on-screen preview never drifts from what actually prints.
  function optionsLine(item) {
    return formatItemOptions(item, { style: 'receipt', money: formatBase })
  }

  // Same formatter every print path uses (printReceipt.js) — shows only
  // what the cashier actually entered in the Pay dialog (received_amounts,
  // a currency => amount map), never a converted "other currency" figure
  // synthesized from the total. Change is still shown specifically in
  // KHR — physical change for a USD-base sale is conventionally given in
  // riel since USD coins aren't practically used for small change.
  const receivedLine = computed(() => formatReceivedAmounts(props.receipt?.received_amounts))

  const changeInKhr = computed(() =>
    currency.value === 'KHR' ? formatBase(props.receipt?.change_given) : formatOtherCurrency(props.receipt?.change_given)
  )
</script>

<style scoped>
  /* Mirrors printReceipt.js's PRINT_IFRAME_STYLE .item-grid/.item-name/
     .item-price/.item-qty/.receipt-item-note so this on-screen preview
     never drifts from what actually prints, EXCEPT color: the printed
     receipt is always black ink on white paper (hardcoded #000 there is
     correct), but this preview lives in the themed admin UI, so it
     inherits the current Vuetify theme's text color instead of forcing
     black (which went invisible in dark mode). */
  .receipt-item-grid {
    display: grid;
    grid-template-columns: 1fr auto auto;
    gap: 8px;
    align-items: start;
  }
  .receipt-item-note {
    font-size: 11px;
    font-weight: 500;
    margin-top: 1px;
    padding-left: 12px;
    white-space: normal;
  }
  .receipt-item-price,
  .receipt-item-qty {
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }
  .receipt-queue-number {
    font-size: 28px;
    font-weight: 600;
    line-height: 1.1;
    margin: 6px 0 2px;
    font-variant-numeric: tabular-nums;
  }
  .receipt-queue-label {
    font-size: 11px;
    font-weight: 500;
  }
</style>
