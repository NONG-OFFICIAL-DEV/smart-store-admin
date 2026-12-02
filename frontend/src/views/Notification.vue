<template>
  <v-container fluid class="pa-0">
    <AppToolbar :title="$t('notification.title')" :subtitle="subtitleText">
      <template #actions>
        <v-btn
          variant="tonal"
          class="text-none me-3"
          prepend-icon="mdi-tune-variant"
          @click="preferencesOpen = true"
        >
          {{ $t('notification.preferences_title') }}
        </v-btn>
        <v-btn
          variant="tonal"
          color="primary"
          class="text-none me-3"
          :disabled="!unreadCount"
          @click="markAllAsRead"
        >
          {{ $t('notification.mark_all_read') }}
        </v-btn>
      </template>
    </AppToolbar>

    <NotificationPreferencesDialog
      v-model="preferencesOpen"
      @changed="authStore.fetchMe"
    />

    <!-- ── Filters ───────────────────────────────────────────────────────── -->
    <div class="d-flex flex-wrap align-center ga-3 mb-4">
      <v-text-field
        v-model="searchInput"
        :placeholder="$t('notification.search_placeholder')"
        prepend-inner-icon="mdi-magnify"
        variant="outlined"
        density="compact"
        rounded="lg"
        hide-details
        clearable
        style="max-width: 320px"
      />
      <v-switch
        v-model="unreadOnly"
        :label="$t('notification.unread_only')"
        color="primary"
        density="compact"
        inset
        hide-details
      />
    </div>

    <v-progress-linear v-if="loading" indeterminate class="mb-2" />

    <v-card v-if="notifications.length > 0" variant="flat" border rounded="lg">
      <v-list lines="two" class="py-0">
        <template v-for="(item, idx) in notifications" :key="item.id">
          <v-list-item
            :class="['notif-row', { 'notif-row--unread': !item.read_at }]"
            @click="onRowClick(item)"
          >
            <template #prepend>
              <v-avatar
                size="44"
                :color="notificationColor(item.type)"
                variant="tonal"
              >
                <v-icon :icon="notificationIcon(item.type)" />
              </v-avatar>
            </template>

            <v-list-item-title class="d-flex align-center ga-2">
              <span class="font-weight-medium">{{ item.title }}</span>
              <span v-if="!item.read_at" class="unread-dot" />
            </v-list-item-title>
            <v-list-item-subtitle>
              {{ item.body }}
            </v-list-item-subtitle>

            <template #append>
              <div class="text-right">
                <div
                  class="text-time text-medium-emphasis"
                  :title="formatShortDateTime(item.created_at)"
                >
                  {{ formatTimeAgo(item.created_at) }}
                </div>
                <v-menu>
                  <template #activator="{ props }">
                    <v-btn
                      icon="mdi-dots-vertical"
                      variant="text"
                      size="small"
                      v-bind="props"
                      @click.stop
                    />
                  </template>
                  <v-list density="compact">
                    <v-list-item
                      v-if="!item.read_at"
                      @click="makeAsRead(item.id)"
                    >
                      <v-list-item-title>
                        {{ $t('notification.mark_as_read') }}
                      </v-list-item-title>
                    </v-list-item>
                    <v-list-item @click="remove(item.id)">
                      <v-list-item-title class="text-error">
                        {{ $t('btn.delete') }}
                      </v-list-item-title>
                    </v-list-item>
                  </v-list>
                </v-menu>
              </div>
            </template>
          </v-list-item>
          <v-divider v-if="idx < notifications.length - 1" />
        </template>
      </v-list>
    </v-card>

    <!-- No notifications -->
    <div v-else-if="!loading" class="text-center py-12">
      <v-icon
        icon="mdi-bell-check-outline"
        size="56"
        color="grey-lighten-1"
        class="mb-3"
      />
      <p class="text-medium-emphasis px-2 mb-2">
        {{ hasActiveFilters ? $t('notification.no_matching') : $t('notification.no_notifications') }}
      </p>
      <v-btn
        v-if="hasActiveFilters"
        variant="text"
        color="primary"
        class="text-none"
        @click="clearFilters"
      >
        {{ $t('notification.clear_filters') }}
      </v-btn>
    </div>

    <div v-if="lastPage > 1" class="d-flex justify-center mt-4">
      <v-pagination
        v-model="page"
        :length="lastPage"
        :total-visible="7"
        density="comfortable"
        rounded="lg"
      />
    </div>
  </v-container>
</template>

<script setup>
  import { onMounted, computed, ref, watch } from 'vue'
  import { useAuthStore } from '@/stores/authStore'
  import { useNotificationStore } from '@/stores/notificationStore'
  import { useDate } from '@/composables/useDate'
  import { useI18n } from 'vue-i18n'
  import NotificationPreferencesDialog from '@/components/notifications/NotificationPreferencesDialog.vue'
  import { AppToolbar } from '@nong-official-dev/core'

  const authStore = useAuthStore()
  const notificationStore = useNotificationStore()
  const { formatTimeAgo, formatShortDateTime } = useDate()
  const { t } = useI18n()

  const preferencesOpen = ref(false)
  const loading = ref(false)

  const page = ref(1)
  const searchInput = ref('')
  const unreadOnly = ref(false)
  const hasActiveFilters = computed(() => !!searchInput.value || unreadOnly.value)

  const notifications = computed(() => notificationStore.notifications)
  const lastPage = computed(() => notificationStore.pagination?.last_page ?? 1)
  const unreadCount = computed(() => notificationStore.pagination?.unread_count ?? 0)
  const subtitleText = computed(() =>
    unreadCount.value > 0
      ? t('notification.unread_count', unreadCount.value, { n: unreadCount.value })
      : t('notification.all_caught_up')
  )

  async function load() {
    loading.value = true
    try {
      await notificationStore.fetchNotifications({
        page: page.value,
        search: searchInput.value || undefined,
        unread_only: unreadOnly.value || undefined
      })
    } finally {
      loading.value = false
    }
  }

  // Debounced so fast typing doesn't fire a request per keystroke.
  let searchDebounce = null
  watch(searchInput, () => {
    clearTimeout(searchDebounce)
    searchDebounce = setTimeout(() => {
      page.value = 1
      load()
    }, 300)
  })

  watch(unreadOnly, () => {
    page.value = 1
    load()
  })

  watch(page, load)

  function clearFilters() {
    searchInput.value = ''
    unreadOnly.value = false
    page.value = 1
    load()
  }

  onMounted(load)

  // ── Notification type -> icon/color ─────────────────────────────────────────
  const TYPE_STYLES = {
    low_stock: { icon: 'mdi-alert-outline', color: 'warning' },
    new_order: { icon: 'mdi-receipt-text-outline', color: 'primary' },
    shift_reminder: { icon: 'mdi-clock-outline', color: 'info' },
    payment_failed: { icon: 'mdi-credit-card-off-outline', color: 'error' }
  }
  const notificationIcon = type => TYPE_STYLES[type]?.icon ?? 'mdi-bell-outline'
  const notificationColor = type => TYPE_STYLES[type]?.color ?? 'primary'

  function onRowClick(item) {
    if (!item.read_at) makeAsRead(item.id)
  }

  const makeAsRead = id => {
    notificationStore.markAsRead(id)
    load()
    authStore.fetchMe()
  }

  const markAllAsRead = () => {
    notificationStore.markAllAsRead()
    load()
    authStore.fetchMe()
  }

  const remove = id => {
    notificationStore.deleteNotification(id)
    load()
    authStore.fetchMe()
  }
</script>

<style scoped>
  .text-time {
    font-size: 12px;
    white-space: nowrap;
  }
  .notif-row {
    cursor: pointer;
  }
  .notif-row--unread {
    background-color: rgba(33, 150, 243, 0.06);
  }
  .unread-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: rgb(var(--v-theme-primary));
    flex-shrink: 0;
  }
</style>
