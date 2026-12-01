<template>
  <div>
    <AppToolbar
      :title="t('modifier_group_templates.title')"
      :subtitle="t('modifier_group_templates.subtitle')"
      class="mb-4"
    >
      <template #actions>
        <v-btn
          color="primary"
          variant="flat"
          rounded="lg"
          class="text-none"
          prepend-icon="mdi-plus"
          @click="openCreate"
        >
          {{ t('modifier_group_templates.tab.add_template') }}
        </v-btn>
      </template>
    </AppToolbar>

    <!-- A template list spans every business type at once, so narrowing
         by business type matters here in a way it never does on the
         tenant side (already a homogeneous list of one's own groups). -->
    <v-row density="compact" class="mb-2">
      <v-col cols="12" sm="5" md="4">
        <v-select
          v-model="businessTypeFilter"
          :items="businessTypeStore.businessTypes"
          item-title="name"
          item-value="id"
          :label="t('modifier_group_templates.tab.filter_business_type')"
          variant="outlined"
          density="compact"
          rounded="lg"
          clearable
          hide-details
        />
      </v-col>
    </v-row>

    <v-card rounded="lg" elevation="0" border class="pa-4">
      <AppTable
        ref="tableRef"
        :headers="headers"
        :fetch-fn="fetchTemplatesForTable"
        :filters="filters"
        :show-search="true"
        :item-label="t('modifier_group_templates.title')"
      >
        <template #item.name="{ item }">
          <div>
            <div class="font-weight-medium">{{ item.name }}</div>
            <div v-if="item.name_km" class="text-body-small text-medium-emphasis">
              {{ item.name_km }}
            </div>
            <v-chip v-if="!item.is_active" size="x-small" variant="tonal" color="warning" class="mt-1">
              {{ t('modifier_group_templates.tab.inactive_badge') }}
            </v-chip>
          </div>
        </template>

        <template #item.business_types="{ item }">
          <div class="d-flex flex-wrap ga-1">
            <v-chip v-for="bt in item.business_types" :key="bt.id" size="x-small" variant="tonal">
              {{ bt.name }}
            </v-chip>
          </div>
        </template>

        <template #item.option_templates="{ item }">
          <div class="d-flex flex-wrap ga-1" style="max-width: 320px">
            <template v-if="item.option_templates?.length">
              <v-chip v-for="opt in item.option_templates" :key="opt.id" size="x-small" variant="tonal">
                {{ opt.name }}
              </v-chip>
            </template>
            <span v-else class="text-body-small text-medium-emphasis">
              {{ t('modifiers.options_tab.no_choices') }}
            </span>
          </div>
        </template>

        <template #item.groups_count="{ item }">
          <span class="text-medium-emphasis">
            {{ t('modifier_group_templates.tab.groups_count', item.groups_count ?? 0) }}
          </span>
        </template>

        <template #item.actions="{ item }">
          <div class="d-flex justify-end gap-1">
            <v-btn
              icon="mdi-pencil-outline"
              size="small"
              variant="text"
              color="primary"
              @click="openEdit(item)"
            />
            <v-btn
              icon="mdi-delete-outline"
              size="small"
              variant="text"
              color="error"
              @click="openDeleteFlow(item)"
            />
          </div>
        </template>

        <template #no-data>
          <div class="text-center py-10">
            <v-icon icon="mdi-format-list-checks" size="48" color="grey-lighten-1" />
            <p class="text-medium-emphasis mt-3">
              {{ t('modifier_group_templates.tab.empty') }}
            </p>
            <v-btn
              color="primary"
              variant="tonal"
              class="mt-3 text-none"
              prepend-icon="mdi-plus"
              @click="openCreate"
            >
              {{ t('modifier_group_templates.tab.add_template') }}
            </v-btn>
          </div>
        </template>
      </AppTable>
    </v-card>

    <ModifierGroupTemplateDrawer
      v-model="drawerOpen"
      :template="selectedTemplate"
      :loading="saving"
      @saved="handleSaved"
    />
  </div>
</template>

<script setup>
  import { ref, computed, onMounted } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { AppTable, useAppUtils, AppToolbar } from '@nong-official-dev/core'
  import { useModifierGroupTemplateStore } from '@/stores/modifierGroupTemplateStore'
  import { useBusinessTypeStore } from '@/stores/businessTypeStore'
  import ModifierGroupTemplateDrawer from '@/components/products/ModifierGroupTemplateDrawer.vue'

  const { t } = useI18n()
  const { notif, confirm } = useAppUtils()
  const templateStore = useModifierGroupTemplateStore()
  const businessTypeStore = useBusinessTypeStore()

  const tableRef = ref(null)
  const businessTypeFilter = ref(null)
  const filters = computed(() => ({ business_type_id: businessTypeFilter.value || undefined }))

  const headers = [
    { title: t('modifier_group_templates.tab.header_name'), key: 'name', sortable: true },
    { title: t('modifier_group_templates.tab.header_business_types'), key: 'business_types', sortable: false },
    { title: t('modifier_group_templates.tab.header_choices'), key: 'option_templates', sortable: false },
    { title: t('modifier_group_templates.tab.header_groups'), key: 'groups_count', sortable: false },
    { title: t('modifier_group_templates.tab.header_actions'), key: 'actions', sortable: false, align: 'end' }
  ]

  const fetchTemplatesForTable = async params => templateStore.fetchTemplates(params)

  const drawerOpen = ref(false)
  const selectedTemplate = ref(null)
  const saving = ref(false)

  function openCreate() {
    selectedTemplate.value = null
    drawerOpen.value = true
  }
  function openEdit(item) {
    selectedTemplate.value = { ...item }
    drawerOpen.value = true
  }

  async function handleSaved(payload, callbacks) {
    saving.value = true
    try {
      if (payload.id) {
        await templateStore.updateTemplate(payload.id, payload)
      } else {
        await templateStore.createTemplate(payload)
      }
      tableRef.value?.refresh()
      notif(
        payload.id ? t('modifier_group_templates.tab.updated') : t('modifier_group_templates.tab.created'),
        { type: 'success' }
      )
      callbacks?.resolve?.()
    } catch (err) {
      callbacks?.reject?.(err)
      if (err?.response?.status !== 422) {
        notif(t('modifier_group_templates.tab.save_failed'), { type: 'error' })
      }
    } finally {
      saving.value = false
    }
  }

  const deleting = ref(false)

  function openDeleteFlow(item) {
    confirm({
      title: t('modifier_group_templates.tab.delete_title'),
      message: t('modifier_group_templates.tab.delete_message', { name: item.name }),
      options: { type: 'warning', color: 'warning', width: 420 },
      agree: async () => {
        deleting.value = true
        try {
          await templateStore.deleteTemplate(item.id)
          tableRef.value?.refresh()
          notif(t('messages.deleted_success'), { type: 'success' })
        } catch {
          notif(t('modifier_group_templates.tab.delete_failed'), { type: 'error' })
        } finally {
          deleting.value = false
        }
      }
    })
  }

  onMounted(() => {
    if (!businessTypeStore.businessTypes.length) {
      businessTypeStore.fetchBusinessTypes()
    }
  })
</script>
