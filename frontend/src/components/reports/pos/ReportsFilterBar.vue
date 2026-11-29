<template>
  <v-card rounded="lg" elevation="0" class="mb-4">
    <v-card-text>
      <v-row align="center" density="compact">
        <!-- Branch -->
        <v-col cols="12" sm="4" md="3">
          <v-select
            v-model="branchId"
            :items="branchOptions"
            item-title="name"
            item-value="id"
            :disabled="branchLocked"
            variant="outlined"
            rounded="lg"
            hide-details
            prepend-inner-icon="mdi-store-outline"
          />
        </v-col>

        <!-- Period toggle -->
        <v-col cols="12" sm="8" md="6">
          <div class="overflow-x-auto">
            <v-btn-toggle
              v-model="period"
              mandatory
              rounded="lg"
              density="comfortable"
              color="primary"
              variant="outlined"
              @update:model-value="onPeriodChange"
            >
              <v-btn value="today" size="small">{{ t('common.today') }}</v-btn>
              <v-btn value="week" size="small">{{ t('common.this_week') }}</v-btn>
              <v-btn value="month" size="small">{{ t('common.this_month') }}</v-btn>
              <v-btn value="custom" size="small">
                <v-icon size="14">mdi-calendar-range</v-icon>
                <span class="d-none d-md-inline ml-1">{{ t('common.custom_range') }}</span>
              </v-btn>
            </v-btn-toggle>
          </div>
          <div v-if="period === 'custom'" class="mt-2" style="width: 280px">
            <v-menu v-model="rangeMenu" :close-on-content-click="false" location="bottom start">
              <template #activator="{ props: activatorProps }">
                <v-text-field
                  v-bind="activatorProps"
                  :model-value="rangeDisplayText"
                  :label="t('common.custom_range')"
                  :placeholder="t('reports.filter.pick_dates')"
                  prepend-inner-icon="mdi-calendar-range"
                  append-inner-icon="mdi-menu-down"
                  readonly
                  hide-details
                  rounded="lg"
                />
              </template>
              <v-card rounded="lg" elevation="6">
                <v-date-range-picker v-model="pickerRange" independent-months>
                  <template #footer>
                    <div class="d-flex align-center justify-space-between w-100 px-3 pb-3">
                      <span class="text-caption text-medium-emphasis">{{ rangeHint }}</span>
                      <div class="d-flex ga-2">
                        <v-btn size="small" variant="text" rounded="lg" @click="pickerRange = []">
                          {{ t('btn.reset') }}
                        </v-btn>
                        <v-btn
                          size="small"
                          color="primary"
                          variant="flat"
                          rounded="lg"
                          :disabled="pickerRange.length < 2"
                          @click="applyRange"
                        >
                          {{ t('btn.apply') }}
                        </v-btn>
                      </div>
                    </div>
                  </template>
                </v-date-range-picker>
              </v-card>
            </v-menu>
          </div>
        </v-col>

        <!-- Export -->
        <v-col cols="12" md="3" class="d-flex justify-end">
          <v-menu>
            <template #activator="{ props: menuProps }">
              <v-btn
                v-bind="menuProps"
                variant="tonal"
                color="primary"
                rounded="lg"
                prepend-icon="mdi-download-outline"
                :loading="exporting"
              >
                {{ t('reports.filter.export') }}
              </v-btn>
            </template>
            <v-list density="compact">
              <v-list-item prepend-icon="mdi-file-excel-outline" @click="emit('export', 'xlsx')">
                <v-list-item-title>{{ t('reports.filter.export_excel') }}</v-list-item-title>
              </v-list-item>
              <v-list-item prepend-icon="mdi-file-pdf-box" @click="emit('export', 'pdf')">
                <v-list-item-title>{{ t('reports.filter.export_pdf') }}</v-list-item-title>
              </v-list-item>
            </v-list>
          </v-menu>
        </v-col>
      </v-row>
    </v-card-text>
  </v-card>
</template>

<script setup>
  import { ref, computed, onMounted, watch } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { format, parseISO } from 'date-fns'
  import { useAuthStore } from '@/stores/authStore'
  import { useBranchStore } from '@/stores/branchStore'
  import { useReportPeriod } from '@/composables/useReportPeriod'

  const STORAGE_KEY = 'reports_filters'

  const { exporting } = defineProps({
    exporting: { type: Boolean, default: false }
  })

  const emit = defineEmits(['change', 'export'])

  const { t } = useI18n()
  const authStore = useAuthStore()
  const branchStore = useBranchStore()

  // Staff are pinned to their one branch (authStore.branch_id) and can't see
  // any other branch's data — same access rule as ShopBranchSwitcher.vue.
  // Owners/super-admin-like accounts get "All branches" plus the full list.
  const branchLocked = computed(() => !!authStore.branch_id)

  const branchOptions = computed(() => {
    if (branchLocked.value) {
      const mine = branchStore.branches.find(b => b.id === authStore.branch_id)
      return mine ? [mine] : []
    }
    return [{ id: null, name: t('reports.filter.all_branches') }, ...branchStore.branches]
  })

  const branchId = ref(branchLocked.value ? authStore.branch_id : null)

  // Persisted per-browser (per-user, since auth is per-browser session here)
  // so switching tabs — and reopening the page later — keeps the same
  // filters, matching every other preference in this app (see
  // uiPreferencesStore.js's same localStorage convention).
  function loadSaved() {
    try {
      return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}')
    } catch {
      return {}
    }
  }

  function persist() {
    localStorage.setItem(
      STORAGE_KEY,
      JSON.stringify({ period: period.value, dateFrom: dateFrom.value, dateTo: dateTo.value, branchId: branchId.value })
    )
  }

  function emitChange() {
    emit('change', {
      period: period.value,
      dateFrom: dateFrom.value,
      dateTo: dateTo.value,
      branchId: branchId.value,
      previousPeriodDates: previousPeriodDates.value
    })
    persist()
  }

  const saved = loadSaved()
  const { period, dateFrom, dateTo, onPeriodChange, onDateChange, previousPeriodDates } = useReportPeriod(
    emitChange,
    saved.period ?? 'today'
  )
  // Restore a saved custom range's exact dates (useReportPeriod only seeds
  // today/week/month ranges from `initialPeriod` — "custom" has no formula,
  // it needs the literal saved from/to).
  if (saved.period === 'custom' && saved.dateFrom && saved.dateTo) {
    dateFrom.value = saved.dateFrom
    dateTo.value = saved.dateTo
  }
  if (!branchLocked.value && saved.branchId !== undefined) {
    branchId.value = saved.branchId
  }

  watch(branchId, emitChange)

  // VDateRangePicker's own model is an array of EVERY date in the selection
  // (it's a `multiple="range"` VDatePicker under the hood) — a single click
  // emits a 1-element array (just the anchor, selection still in progress),
  // only a 2nd click produces the full inclusive list. `pickerRange` is kept
  // as its own plain ref (not derived from dateFrom/dateTo) so an
  // in-progress 1-element selection is never fed back into the component as
  // if it were a completed range — doing that previously collapsed every
  // pick into a same-day "range" because the fed-back 2-element array didn't
  // match the shape the component expects for "still picking the end date".
  // The actual dateFrom/dateTo filter (and the refetch it triggers) only
  // commits once the user presses Apply.
  const rangeMenu = ref(false)
  const pickerRange = ref([])

  watch(rangeMenu, open => {
    if (!open) return
    pickerRange.value = dateFrom.value && dateTo.value
      ? [parseISO(dateFrom.value), parseISO(dateTo.value)]
      : []
  })

  const rangeHint = computed(() => {
    if (pickerRange.value.length === 0) return t('reports.filter.pick_start_date')
    if (pickerRange.value.length === 1) return t('reports.filter.pick_end_date')
    const first = pickerRange.value[0]
    const last = pickerRange.value[pickerRange.value.length - 1]
    return `${format(first, 'dd/MM/yyyy')} - ${format(last, 'dd/MM/yyyy')}`
  })

  function applyRange() {
    if (pickerRange.value.length < 2) return
    const from = format(pickerRange.value[0], 'yyyy-MM-dd')
    const to = format(pickerRange.value[pickerRange.value.length - 1], 'yyyy-MM-dd')
    onDateChange({ from, to })
    rangeMenu.value = false
  }

  const rangeDisplayText = computed(() =>
    dateFrom.value && dateTo.value
      ? `${format(parseISO(dateFrom.value), 'dd/MM/yyyy')} - ${format(parseISO(dateTo.value), 'dd/MM/yyyy')}`
      : ''
  )

  onMounted(async () => {
    if (!branchLocked.value) await branchStore.fetchBranches()
    emitChange()
  })
</script>
