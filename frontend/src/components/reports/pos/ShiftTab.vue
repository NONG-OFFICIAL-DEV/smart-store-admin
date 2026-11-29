<template>
  <div>
    <v-skeleton-loader v-if="loading" type="table" />
    <ReportErrorState v-else-if="error" :message="error" @retry="load" />
    <template v-else-if="data">
      <v-card rounded="xl" border elevation="0">
        <ReportTable
          :items="data.shifts"
          :headers="headers"
          :show-search="false"
          item-value="id"
          :empty-text="t('reports.shift.empty')"
        >
          <template #item.opened_at="{ item }">{{ fmtDateTime(item.opened_at) }}</template>
          <template #item.closed_at="{ item }">{{ item.closed_at ? fmtDateTime(item.closed_at) : '—' }}</template>
          <template #item.sales="{ item }">{{ formatUsd(item.sales) }}</template>
          <template #item.status="{ item }">
            <v-chip size="small" rounded="lg" variant="tonal" :color="statusColor(item.status)">
              {{ t(`reports.shift.status_${item.status}`) }}
            </v-chip>
          </template>
          <template #item.actions="{ item }">
            <v-btn icon="mdi-eye-outline" size="small" variant="text" color="primary" @click="openDetail(item)" />
          </template>
        </ReportTable>
      </v-card>

      <ShiftDetailDialog v-model="detailDialog" :shift="selectedShift" @reviewed="load" />
    </template>
  </div>
</template>

<script setup>
  import { ref, computed, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { getPosShiftReportApi } from '@/api/reportService'
  import { useDate } from '@/composables/useDate'
  import { formatCurrency } from '@nong-official-dev/core'
  import ReportTable from '@/components/reports/ReportTable.vue'
  import ReportErrorState from '@/components/reports/ReportErrorState.vue'
  import ShiftDetailDialog from './ShiftDetailDialog.vue'

  const props = defineProps({
    filters: { type: Object, required: true }
  })

  const { t } = useI18n()
  const { formatDateTime: fmtDateTime } = useDate()
  const formatUsd = amount => formatCurrency(amount ?? 0)

  const loading = ref(false)
  const error = ref('')
  const data = ref(null)

  async function load() {
    if (!props.filters.dateFrom || !props.filters.dateTo) return
    loading.value = true
    error.value = ''
    try {
      const res = await getPosShiftReportApi({
        from: props.filters.dateFrom,
        to: props.filters.dateTo,
        branch_id: props.filters.branchId ?? undefined
      })
      data.value = res.data.data
    } catch {
      error.value = t('reports.empty.load_failed')
    } finally {
      loading.value = false
    }
  }

  watch(() => props.filters, load, { deep: true, immediate: true })

  const headers = computed(() => [
    { title: t('reports.shift.table_cashier'), key: 'cashier_name' },
    { title: t('reports.shift.table_branch'), key: 'branch_name' },
    { title: t('reports.shift.table_opened'), key: 'opened_at' },
    { title: t('reports.shift.table_closed'), key: 'closed_at' },
    { title: t('reports.shift.table_orders'), key: 'orders' },
    { title: t('reports.shift.table_sales'), key: 'sales' },
    { title: t('reports.shift.table_status'), key: 'status' },
    { title: '', key: 'actions', sortable: false, width: 48 }
  ])

  function statusColor(status) {
    return { open: 'info', closed: 'success', needs_review: 'warning' }[status] ?? 'grey'
  }

  const detailDialog = ref(false)
  const selectedShift = ref(null)
  function openDetail(shift) {
    selectedShift.value = shift
    detailDialog.value = true
  }
</script>
