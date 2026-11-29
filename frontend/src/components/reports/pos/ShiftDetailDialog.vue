<template>
  <AppDialog
    :model-value="modelValue"
    :title="t('reports.shift.detail_title')"
    :max-width="560"
    :loading="loading"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-skeleton-loader v-if="loading" type="table" />
    <ReportErrorState v-else-if="error" :message="error" @retry="load" />

    <div v-else-if="detail" id="z-report-printable">
      <div class="d-flex justify-space-between text-body-medium mb-1">
        <span class="text-medium-emphasis">{{ t('reports.shift.table_cashier') }}</span>
        <span class="font-weight-bold">{{ drawer.staff_name }}</span>
      </div>
      <div class="d-flex justify-space-between text-body-medium mb-1">
        <span class="text-medium-emphasis">{{ t('reports.shift.table_branch') }}</span>
        <span class="font-weight-bold">{{ drawer.branch_name }}</span>
      </div>
      <div class="d-flex justify-space-between text-body-medium mb-1">
        <span class="text-medium-emphasis">{{ t('reports.shift.table_opened') }}</span>
        <span class="font-weight-bold">{{ formatDateTime(drawer.opened_at) }}</span>
      </div>
      <div class="d-flex justify-space-between text-body-medium mb-3">
        <span class="text-medium-emphasis">{{ t('reports.shift.table_closed') }}</span>
        <span class="font-weight-bold">{{ drawer.closed_at ? formatDateTime(drawer.closed_at) : '—' }}</span>
      </div>

      <v-divider class="mb-3" />

      <v-table density="compact" class="mb-3">
        <tbody>
          <tr>
            <td class="text-medium-emphasis">{{ t('reports.shift.opening_float') }}</td>
            <td class="text-right font-weight-medium">{{ dual(drawer.opening_float, drawer.opening_float_khr) }}</td>
          </tr>
          <tr>
            <td class="text-medium-emphasis">{{ t('reports.shift.cash_sales') }}</td>
            <td class="text-right font-weight-medium">{{ dual(aggregates.cash_sales, aggregates.cash_sales_khr) }}</td>
          </tr>
          <tr>
            <td class="text-medium-emphasis">{{ t('reports.shift.non_cash_sales') }}</td>
            <td class="text-right font-weight-medium">{{ formatUsd(aggregates.non_cash_sales) }}</td>
          </tr>
          <tr>
            <td class="text-medium-emphasis">{{ t('reports.shift.cash_in') }}</td>
            <td class="text-right font-weight-medium text-success">+{{ dual(aggregates.cash_in, aggregates.cash_in_khr) }}</td>
          </tr>
          <tr>
            <td class="text-medium-emphasis">{{ t('reports.shift.cash_out') }}</td>
            <td class="text-right font-weight-medium text-error">-{{ dual(aggregates.cash_out, aggregates.cash_out_khr) }}</td>
          </tr>
          <tr>
            <td class="text-medium-emphasis">{{ t('reports.shift.cash_refunds') }}</td>
            <td class="text-right font-weight-medium text-error">-{{ formatUsd(aggregates.cash_refunds) }}</td>
          </tr>
          <tr>
            <td class="font-weight-bold">{{ t('reports.shift.expected_cash') }}</td>
            <td class="text-right font-weight-bold">{{ dual(aggregates.expected_cash, aggregates.expected_cash_khr) }}</td>
          </tr>
        </tbody>
      </v-table>

      <template v-if="drawer.closed_at">
        <div class="d-flex justify-space-between text-body-medium mb-2">
          <span class="text-medium-emphasis">{{ t('reports.shift.counted_cash') }}</span>
          <span class="font-weight-bold">{{ dual(drawer.actual_cash, drawer.actual_cash_khr) }}</span>
        </div>
        <div class="d-flex justify-space-between align-center mb-2 pa-3 rounded-lg" :class="differenceBg(drawer.variance)">
          <span class="font-weight-medium">{{ differenceLabel(drawer.variance) }} (USD)</span>
          <span class="font-weight-bold">{{ formatUsd(Math.abs(drawer.variance ?? 0)) }}</span>
        </div>
        <div class="d-flex justify-space-between align-center mb-3 pa-3 rounded-lg" :class="differenceBg(drawer.variance_khr)">
          <span class="font-weight-medium">{{ differenceLabel(drawer.variance_khr) }} (KHR)</span>
          <span class="font-weight-bold">{{ formatKhr(Math.abs(drawer.variance_khr ?? 0)) }}</span>
        </div>

        <p v-if="drawer.notes" class="text-body-medium text-medium-emphasis mb-3">{{ drawer.notes }}</p>

        <v-alert v-if="drawer.reviewed_at" type="success" variant="tonal" density="compact" class="mb-3">
          {{ t('reports.shift.reviewed_by') }}: {{ formatDateTime(drawer.reviewed_at) }}
        </v-alert>
      </template>

      <v-divider class="mb-3" />

      <div class="text-subtitle-2 font-weight-bold mb-2">{{ t('reports.shift.cash_log_title') }}</div>
      <ReportTable
        :items="cashTransactions"
        :headers="logHeaders"
        :show-search="false"
        item-value="id"
        :empty-text="t('reports.shift.cash_log_empty')"
      >
        <template #item.created_at="{ item }">{{ formatDateTime(item.created_at) }}</template>
        <template #item.type="{ item }">{{ t(`reports.shift.type_${item.type}`) }}</template>
        <template #item.amount="{ item }">{{ item.currency === 'KHR' ? formatKhr(item.amount) : formatUsd(item.amount) }}</template>
      </ReportTable>
    </div>

    <template v-if="detail" #actions>
      <v-btn variant="tonal" rounded="lg" prepend-icon="mdi-printer-outline" @click="printZReport">
        {{ t('reports.shift.print_z_report') }}
      </v-btn>
      <v-btn
        v-if="canMarkReviewed"
        color="primary"
        variant="flat"
        rounded="lg"
        prepend-icon="mdi-check-circle-outline"
        @click="confirmMarkReviewed"
      >
        {{ t('reports.shift.mark_reviewed') }}
      </v-btn>
    </template>
  </AppDialog>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { AppDialog, useAppUtils, formatCurrency, formatKHR } from '@nong-official-dev/core'
  import { useAuthStore } from '@/stores/authStore'
  import { useDate } from '@/composables/useDate'
  import { getPosShiftDetailApi } from '@/api/reportService'
  import { reviewCashDrawerApi } from '@/api/cashDrawerService'
  import ReportTable from '@/components/reports/ReportTable.vue'
  import ReportErrorState from '@/components/reports/ReportErrorState.vue'

  const props = defineProps({
    modelValue: { type: Boolean, default: false },
    shift: { type: Object, default: null }
  })
  const emit = defineEmits(['update:modelValue', 'reviewed'])

  const { t } = useI18n()
  const { confirm, notif } = useAppUtils()
  const { formatDateTime } = useDate()
  const authStore = useAuthStore()

  const loading = ref(false)
  const error = ref('')
  const detail = ref(null)
  const drawer = computed(() => detail.value?.drawer ?? {})
  const aggregates = computed(() => detail.value?.aggregates ?? {})
  const cashTransactions = computed(() => detail.value?.cash_transactions ?? [])

  async function load() {
    if (!props.shift?.id) return
    loading.value = true
    error.value = ''
    detail.value = null
    try {
      const res = await getPosShiftDetailApi(props.shift.id)
      detail.value = res.data.data
    } catch {
      error.value = t('reports.empty.load_failed')
    } finally {
      loading.value = false
    }
  }

  watch(() => [props.modelValue, props.shift?.id], ([open]) => {
    if (open) load()
  })

  // Genuinely separate currency totals, not a conversion — same convention
  // as CashRegisterWidget.vue's dual(), not useReportMoney's aggregate KHR
  // conversion (there's no single historical rate for a shift's own cash).
  function formatUsd(amount) {
    return formatCurrency(amount ?? 0)
  }
  function formatKhr(amount) {
    return formatKHR(amount ?? 0)
  }
  function dual(usd, khr) {
    return `${formatUsd(usd)} · ${formatKhr(khr)}`
  }

  function differenceLabel(value) {
    if ((value ?? 0) > 0) return t('reports.shift.overage')
    if ((value ?? 0) < 0) return t('reports.shift.shortage')
    return t('reports.shift.balanced')
  }
  function differenceBg(value) {
    if ((value ?? 0) > 0) return 'bg-info-lighten-4 text-info'
    if ((value ?? 0) < 0) return 'bg-error-lighten-4 text-error'
    return 'bg-success-lighten-4 text-success'
  }

  const logHeaders = computed(() => [
    { title: t('reports.shift.table_time'), key: 'created_at' },
    { title: t('reports.shift.table_type'), key: 'type' },
    { title: t('reports.shift.table_amount'), key: 'amount' },
    { title: t('reports.shift.table_staff'), key: 'staff_name' }
  ])

  const canMarkReviewed = computed(() =>
    authStore.isOwner && drawer.value?.closed_at && !drawer.value?.reviewed_at
  )

  function confirmMarkReviewed() {
    confirm({
      title: t('reports.shift.mark_reviewed_confirm_title'),
      message: t('reports.shift.mark_reviewed_confirm_message'),
      options: { type: 'warning' },
      agree: async () => {
        try {
          await reviewCashDrawerApi(props.shift.id)
          notif(t('reports.shift.reviewed_success'), { type: 'success', color: 'success' })
          emit('reviewed')
          await load()
        } catch {
          notif(t('reports.empty.load_failed'), { type: 'error', color: 'error' })
        }
      }
    })
  }

  // Pragmatic 80mm print via native window.print() + @media print CSS,
  // isolated to #z-report-printable — not routed through useReceipt()'s
  // WebUSB/QZ-Tray thermal pipeline, which is built around order-receipt
  // content shape, not a reconciliation report.
  function printZReport() {
    window.print()
  }
</script>

<style>
  @media print {
    body * {
      visibility: hidden;
    }
    #z-report-printable,
    #z-report-printable * {
      visibility: visible;
    }
    #z-report-printable {
      position: absolute;
      left: 0;
      top: 0;
      width: 80mm;
      font-size: 11px;
    }
  }
</style>
