<template>
  <div>
    <custom-title
      icon="mdi-finance"
      :title="t('purchase_report.title')"
      :subtitle="t('purchase_report.subtitle')"
    ></custom-title>

    <!-- Branch + Period filter bar -->
    <BranchFilterBar
      v-model="branchId"
      :branches="branchStore.branches?.data || branchStore.branches || []"
      :period="period"
      :date-from="dateFrom"
      :date-to="dateTo"
      @period-change="onPeriodChange"
      @date-change="onDateChange"
    />

    <!-- Summary cards -->
    <v-row density="compact" class="mb-5">
      <v-col cols="6" sm="3">
        <v-card rounded="xl" border elevation="0" class="pa-4">
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-body-small text-medium-emphasis">{{ t('purchase_report.summary.total_spent') }}</span>
            <v-avatar size="28" color="primary" variant="tonal" rounded="lg">
              <v-icon icon="mdi-cash-multiple" size="14" />
            </v-avatar>
          </div>
          <div class="text-headline-small font-weight-black text-primary">
            {{ format(report.summary?.total_spent) }}
          </div>
          <div class="text-body-small text-medium-emphasis mt-1">
            {{ report.summary?.total_pos ?? 0 }} {{ t('purchase_report.orders_suffix') }}
          </div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="3">
        <v-card rounded="xl" border elevation="0" class="pa-4">
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-body-small text-medium-emphasis">{{ t('purchase_report.summary.avg_po') }}</span>
            <v-avatar size="28" color="indigo" variant="tonal" rounded="lg">
              <v-icon icon="mdi-calculator" size="14" />
            </v-avatar>
          </div>
          <div class="text-headline-small font-weight-black text-indigo">
            {{ format(report.summary?.avg_po_value) }}
          </div>
          <div class="text-body-small text-medium-emphasis mt-1">
            {{ report.summary?.total_pos ?? 0 }} {{ t('purchase_report.orders_suffix') }}
          </div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="3">
        <v-card rounded="xl" border elevation="0" class="pa-4">
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-body-small text-medium-emphasis">{{ t('purchase_report.summary.received') }}</span>
            <v-avatar size="28" color="success" variant="tonal" rounded="lg">
              <v-icon icon="mdi-check-circle-outline" size="14" />
            </v-avatar>
          </div>
          <div class="text-headline-small font-weight-black text-success">
            {{ report.summary?.received_count ?? 0 }}
          </div>
          <div class="text-body-small text-medium-emphasis mt-1">
            +{{ report.summary?.partial_count ?? 0 }} {{ t('purchase_report.partial_suffix') }}
          </div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="3">
        <v-card rounded="xl" border elevation="0" class="pa-4">
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-body-small text-medium-emphasis">{{ t('purchase_report.summary.pending') }}</span>
            <v-avatar size="28" color="warning" variant="tonal" rounded="lg">
              <v-icon icon="mdi-clock-outline" size="14" />
            </v-avatar>
          </div>
          <div class="text-headline-small font-weight-black text-warning">
            {{ report.summary?.pending_count ?? 0 }}
          </div>
          <div class="text-body-small text-medium-emphasis mt-1">
            {{ report.summary?.cancelled_count ?? 0 }} {{ t('purchase_report.cancelled_suffix') }}
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-row density="compact">
      <!-- Spending chart -->
      <v-col cols="12" lg="8">
        <v-card rounded="xl" border elevation="0" class="mb-4">
          <div class="pa-5 pb-3 text-body-large font-weight-bold">
            {{ t('purchase_report.chart.spending') }}
          </div>
          <v-divider />
          <div class="pa-4 chart-box">
            <ReportChart
              v-if="report.chart?.length"
              type="bar"
              :data="chartData"
              :options="chartOptions"
            />
          </div>
        </v-card>
      </v-col>

      <!-- By supplier -->
      <v-col cols="12" lg="4">
        <v-card rounded="xl" border elevation="0" class="mb-4">
          <div class="pa-5 pb-3 text-body-large font-weight-bold">{{ t('purchase_report.chart.by_supplier') }}</div>
          <v-divider />
          <v-card-text class="pa-4">
            <div
              v-for="(s, i) in report.by_supplier"
              :key="s.supplier_id"
              class="mb-3"
            >
              <div class="d-flex justify-space-between align-center mb-1">
                <div class="d-flex align-center gap-2">
                  <v-avatar
                    size="22"
                    color="primary"
                    variant="tonal"
                    rounded="lg"
                    class="text-body-small font-weight-black"
                  >
                    {{ i + 1 }}
                  </v-avatar>
                  <span class="text-body-medium font-weight-medium">
                    {{ s.supplier_name }}
                  </span>
                </div>
                <div class="text-right">
                  <div class="text-body-medium font-weight-bold">
                    {{ format(s.total_spent) }}
                  </div>
                  <div class="text-body-small text-medium-emphasis">
                    {{ s.po_count }} {{ t('purchase_report.pos_suffix') }}
                  </div>
                </div>
              </div>
              <v-progress-linear
                :model-value="(s.total_spent / maxSupplierSpend) * 100"
                color="primary"
                height="4"
                rounded
                bg-color="grey-lighten-3"
              />
            </div>
            <div
              v-if="!report.by_supplier?.length"
              class="text-body-small text-medium-emphasis text-center py-6"
            >
              {{ t('table.no_data') }}
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <v-row density="compact">
      <!-- Top purchased products -->
      <v-col cols="12" lg="6">
        <v-card rounded="xl" border elevation="0">
          <div class="pa-5 pb-3 text-body-large font-weight-bold">
            {{ t('purchase_report.chart.top_products') }}
          </div>
          <v-divider />
          <ReportTable
            :items="report.top_products ?? []"
            :headers="productHeaders"
            :show-search="false"
            item-value="product_id"
            :items-per-page="10"
          >
            <template #item.product_name="{ item }">
              <span class="text-body-medium font-weight-medium">
                {{ item.product_name }}
              </span>
            </template>
            <template #item.total_ordered="{ item }">
              <span class="text-body-medium">{{ item.total_ordered }}</span>
            </template>
            <template #item.total_received="{ item }">
              <v-chip
                size="x-small"
                rounded="lg"
                variant="tonal"
                :color="
                  item.total_received >= item.total_ordered
                    ? 'success'
                    : 'warning'
                "
              >
                {{ item.total_received }}
              </v-chip>
            </template>
            <template #item.total_cost="{ item }">
              <span class="font-weight-bold text-primary">
                {{ format(item.total_cost) }}
              </span>
            </template>
          </ReportTable>
        </v-card>
      </v-col>

      <!-- Recent POs -->
      <v-col cols="12" lg="6">
        <v-card rounded="xl" border elevation="0">
          <div class="pa-5 pb-3 text-body-large font-weight-bold">
            {{ t('purchase_report.chart.recent_pos') }}
          </div>
          <v-divider />
          <ReportTable
            :items="report.recent_pos ?? []"
            :headers="poHeaders"
            :show-search="false"
            item-value="id"
            :items-per-page="10"
          >
            <template #item.po_number="{ item }">
              <span class="text-body-small font-weight-bold">
                {{ item.po_number }}
              </span>
            </template>
            <template #item.total_amount="{ item }">
              <span class="font-weight-bold">{{ format(item.total_amount) }}</span>
            </template>
            <template #item.status="{ item }">
              <v-chip
                size="x-small"
                rounded="lg"
                variant="tonal"
                :color="statusColor(item.status)"
              >
                {{ item.status.replace('_', ' ') }}
              </v-chip>
            </template>
            <template #item.created_at="{ item }">
              <span class="text-body-small text-medium-emphasis">
                {{ fmtDate(item.created_at) }}
              </span>
            </template>
          </ReportTable>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
  import { ref, computed, onMounted } from 'vue'
  import { useAuthStore } from '@/stores/authStore'
  import { useAppUtils } from '@/composables/useAppUtils'
  import { useBranchStore } from '@/stores/branchStore'
  import { useI18n } from 'vue-i18n'
  import { useCurrency } from '@/composables/useCurrency_v2'
  import { useDate } from '@/composables/useDate'
  import { useReportPeriod } from '@/composables/useReportPeriod'
  import { getMartPurchaseReportApi } from '@/api/reportService'
  import { themeColor } from '@/utils/themeColor'
  import BranchFilterBar from '@/components/common/BranchFilterBar.vue'
  import ReportChart from '@/components/reports/ReportChart.vue'
  import ReportTable from '@/components/reports/ReportTable.vue'

  const authStore = useAuthStore()
  const branchStore = useBranchStore()
  const { notif } = useAppUtils()
  const { t } = useI18n()
  const { format, currencySymbol } = useCurrency()
  const { formatShortDate: fmtDate } = useDate()

  // ── State ─────────────────────────────────────────────────────────────────
  const loading = ref(false)
  const branchId = ref(null) // ← reactive ref, not plain array
  const report = ref({
    summary: {},
    by_supplier: [],
    chart: [],
    top_products: [],
    recent_pos: []
  })

  // ── Computed ──────────────────────────────────────────────────────────────
  const maxSupplierSpend = computed(() =>
    Math.max(
      ...(report.value.by_supplier ?? []).map(s => parseFloat(s.total_spent)),
      1
    )
  )

  // ── Table headers ─────────────────────────────────────────────────────────
  const productHeaders = computed(() => [
    { title: t('purchase_report.table.product'), key: 'product_name', sortable: false },
    { title: t('purchase_report.table.ordered'), key: 'total_ordered', sortable: true },
    { title: t('purchase_report.summary.received'), key: 'total_received', sortable: false },
    { title: t('purchase_report.table.cost'), key: 'total_cost', sortable: true }
  ])

  const poHeaders = computed(() => [
    { title: t('po.table.po_number'), key: 'po_number', sortable: false },
    { title: t('po.table.supplier'), key: 'supplier', sortable: false },
    { title: t('po.table.total'), key: 'total_amount', sortable: false },
    { title: t('form.status'), key: 'status', sortable: false },
    { title: t('form.date'), key: 'created_at', sortable: false }
  ])

  // ── Helpers ───────────────────────────────────────────────────────────────
  const statusColor = s =>
    ({
      draft: 'grey',
      submitted: 'blue',
      confirmed: 'indigo',
      partially_received: 'warning',
      received: 'success',
      cancelled: 'error'
    })[s] ?? 'grey'

  // ── Chart ─────────────────────────────────────────────────────────────────
  const chartData = computed(() => ({
    labels: report.value.chart.map(c => c.label),
    datasets: [
      {
        label: `Amount Spent (${currencySymbol()})`,
        data: report.value.chart.map(c => parseFloat(c.total_spent)),
        backgroundColor: themeColor('indigo'),
        borderColor: themeColor('indigo'),
        borderWidth: 1,
        borderRadius: 6
      }
    ]
  }))

  const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      y: {
        beginAtZero: true,
        ticks: { callback: v => `${format(v)}` }
      }
    }
  }

  // ── Load ──────────────────────────────────────────────────────────────────
  async function load() {
    if (!dateFrom.value || !dateTo.value) return
    loading.value = true
    try {
      const res = await getMartPurchaseReportApi({
        date_from: dateFrom.value,
        date_to: dateTo.value,
        branch_id: branchId.value ?? authStore.branch_id
      })
      report.value = res.data.data
    } catch {
      notif(t('purchase_report.load_failed'), { type: 'error' })
    } finally {
      loading.value = false
    }
  }

  // ── Period ────────────────────────────────────────────────────────────────
  const { period, dateFrom, dateTo, onPeriodChange, onDateChange } = useReportPeriod(load, 'month')

  // ── Init ──────────────────────────────────────────────────────────────────
  onMounted(async () => {
    await branchStore.fetchBranches()
    load()
  })
</script>

<style scoped>
  .gap-2 {
    gap: 8px;
  }
  .chart-box {
    height: 260px;
  }
</style>
