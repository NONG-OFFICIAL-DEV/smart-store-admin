<template>
  <div class="d-flex flex-column gap-6">
    <!-- Change password -->
    <v-card variant="outlined" rounded="lg">
      <v-card-text class="pa-5">
        <div class="d-flex align-center gap-2 mb-4">
          <v-icon size="18" color="primary">mdi-lock-outline</v-icon>
          <span class="text-title-small font-weight-bold">{{ t('profile.change_password') }}</span>
        </div>

        <v-form ref="passwordFormRef">
          <v-row density="compact">
            <v-col cols="12">
              <v-text-field
                v-model="passwordForm.current_password"
                :label="t('profile.current_password')"
                :type="showCurrent ? 'text' : 'password'"
                variant="outlined"
                rounded="lg"
                prepend-inner-icon="mdi-lock-outline"
                :append-inner-icon="showCurrent ? 'mdi-eye-off' : 'mdi-eye'"
                :rules="[v => !!v || t('validation.required')]"
                @click:append-inner="showCurrent = !showCurrent"
              />
            </v-col>
            <v-col cols="12">
              <v-text-field
                v-model="passwordForm.new_password"
                :label="t('profile.new_password')"
                :type="showNew ? 'text' : 'password'"
                variant="outlined"
                rounded="lg"
                prepend-inner-icon="mdi-lock-plus-outline"
                :append-inner-icon="showNew ? 'mdi-eye-off' : 'mdi-eye'"
                :rules="passwordRules"
                @click:append-inner="showNew = !showNew"
              />
            </v-col>
            <v-col cols="12">
              <v-text-field
                v-model="passwordForm.new_password_confirmation"
                :label="t('profile.confirm_password')"
                :type="showNew ? 'text' : 'password'"
                variant="outlined"
                rounded="lg"
                prepend-inner-icon="mdi-lock-check-outline"
                :rules="[v => v === passwordForm.new_password || t('validation.password_mismatch')]"
              />
            </v-col>
          </v-row>
        </v-form>

        <div class="d-flex justify-end mt-2">
          <v-btn
            color="primary"
            variant="flat"
            rounded="lg"
            :loading="changingPassword"
            prepend-icon="mdi-content-save-outline"
            @click="submitChangePassword"
          >
            {{ t('profile.change_password') }}
          </v-btn>
        </div>
      </v-card-text>
    </v-card>

    <!-- Change email -->
    <v-card variant="outlined" rounded="lg" class="mt-4 mb-4">
      <v-card-text class="pa-5">
        <div class="d-flex align-center gap-2 mb-4">
          <v-icon size="18" color="primary">mdi-email-outline</v-icon>
          <span class="text-title-small font-weight-bold">{{ t('profile.change_email') }}</span>
        </div>

        <v-form ref="emailFormRef">
          <v-row density="compact">
            <v-col cols="12">
              <v-text-field
                v-model="emailForm.email"
                :label="t('profile.new_email')"
                type="email"
                variant="outlined"
                rounded="lg"
                prepend-inner-icon="mdi-email-outline"
                :rules="[
                  v => !!v || t('validation.required'),
                  v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) || t('login.rules.email_invalid')
                ]"
              />
            </v-col>
            <v-col cols="12">
              <v-text-field
                v-model="emailForm.current_password"
                :label="t('profile.current_password')"
                :type="showEmailPassword ? 'text' : 'password'"
                variant="outlined"
                rounded="lg"
                prepend-inner-icon="mdi-lock-outline"
                :append-inner-icon="showEmailPassword ? 'mdi-eye-off' : 'mdi-eye'"
                :rules="[v => !!v || t('validation.required')]"
                @click:append-inner="showEmailPassword = !showEmailPassword"
              />
            </v-col>
          </v-row>
        </v-form>

        <div class="d-flex justify-end mt-2">
          <v-btn
            color="primary"
            variant="flat"
            rounded="lg"
            :loading="changingEmail"
            prepend-icon="mdi-content-save-outline"
            @click="submitChangeEmail"
          >
            {{ t('profile.change_email') }}
          </v-btn>
        </div>
      </v-card-text>
    </v-card>

    <!-- Two-factor auth — "administrators" here means super admins and
         tenant owners, matching the backend's own authorization. -->
    <TwoFactorAuthSection v-if="authStore.isSuperAdmin || authStore.isOwner" />

    <!-- Active sessions — hidden entirely if the backend lacks this endpoint
         (not expected today, but password/email/2FA above must stay usable
         either way, so only this card reacts to that, not the whole tab). -->
    <v-card v-if="sessionsSupported" variant="outlined" rounded="lg" class="mt-4">
      <v-card-text class="pa-5">
        <div class="d-flex align-center justify-space-between mb-4">
          <div class="d-flex align-center gap-2">
            <v-icon size="18" color="primary">mdi-devices</v-icon>
            <span class="text-title-small font-weight-bold">{{ t('account.security.title') }}</span>
          </div>
          <v-btn
            size="small"
            variant="tonal"
            color="error"
            rounded="lg"
            :disabled="otherSessionsCount === 0"
            :loading="revoking"
            @click="confirmRevokeOthers"
          >
            {{ t('account.security.sign_out_others') }}
          </v-btn>
        </div>

        <v-skeleton-loader v-if="loading" type="list-item-two-line@3" />

        <v-list v-else density="comfortable" class="pa-0">
          <v-list-item v-for="s in sessions" :key="s.id" rounded="lg" class="mb-1 session-item">
            <template #prepend>
              <v-icon icon="mdi-monitor-cellphone" size="20" class="me-3" />
            </template>
            <v-list-item-title class="text-body-medium font-weight-medium d-flex align-center gap-2">
              {{ s.device_name || t('account.security.unknown_device') }}
              <v-chip v-if="s.is_current" size="x-small" color="success" variant="tonal" rounded="lg">
                {{ t('account.security.this_device') }}
              </v-chip>
            </v-list-item-title>
            <v-list-item-subtitle class="text-body-small">
              {{ s.ip_address }} · {{ t('account.security.last_active') }} {{ formatDateTime(s.last_used_at || s.created_at) }}
            </v-list-item-subtitle>
          </v-list-item>

          <v-list-item v-if="!sessions.length">
            <v-list-item-title class="text-body-medium text-medium-emphasis">
              {{ t('account.security.no_sessions') }}
            </v-list-item-title>
          </v-list-item>
        </v-list>
      </v-card-text>
    </v-card>
  </div>
</template>

<script setup>
  import { ref, reactive, computed, onMounted } from 'vue'
  import { useI18n } from 'vue-i18n'
  import { useAppUtils } from '@nong-official-dev/core'
  import { useDate } from '@/composables/useDate'
  import { useAuthStore } from '@/stores/authStore'
  import { usePasswordPolicy } from '@/composables/usePasswordPolicy'
  import authService from '@/api/auth'
  import TwoFactorAuthSection from '@/components/common/TwoFactorAuthSection.vue'

  const { t } = useI18n()
  const { confirm, notif } = useAppUtils()
  const { formatDateTime } = useDate()
  const authStore = useAuthStore()
  const { rules: passwordRules } = usePasswordPolicy()

  // ── Change password ──────────────────────────────────────────────────────
  const passwordFormRef = ref(null)
  const showCurrent = ref(false)
  const showNew = ref(false)
  const changingPassword = ref(false)
  const passwordForm = reactive({
    current_password: '',
    new_password: '',
    new_password_confirmation: ''
  })

  async function submitChangePassword() {
    const { valid } = await passwordFormRef.value.validate()
    if (!valid) return

    changingPassword.value = true
    try {
      await authService.changePassword(
        passwordForm.current_password,
        passwordForm.new_password,
        passwordForm.new_password_confirmation
      )
      notif(t('profile.password_changed'), { type: 'success' })
      passwordForm.current_password = ''
      passwordForm.new_password = ''
      passwordForm.new_password_confirmation = ''
      passwordFormRef.value.resetValidation()
    } catch (err) {
      notif(err?.response?.data?.message || t('profile.password_change_failed'), { type: 'error' })
    } finally {
      changingPassword.value = false
    }
  }

  // ── Change email ─────────────────────────────────────────────────────────
  const emailFormRef = ref(null)
  const showEmailPassword = ref(false)
  const changingEmail = ref(false)
  const emailForm = reactive({
    email: '',
    current_password: ''
  })

  async function submitChangeEmail() {
    const { valid } = await emailFormRef.value.validate()
    if (!valid) return

    changingEmail.value = true
    try {
      await authService.updateEmail(emailForm.email, emailForm.current_password)
      notif(t('profile.email_changed'), { type: 'success' })
      emailForm.email = ''
      emailForm.current_password = ''
      emailFormRef.value.resetValidation()
      await authStore.fetchMe()
    } catch (err) {
      notif(err?.response?.data?.message || t('profile.email_change_failed'), { type: 'error' })
    } finally {
      changingEmail.value = false
    }
  }

  // ── Active sessions ──────────────────────────────────────────────────────
  const loading = ref(true)
  const revoking = ref(false)
  const sessions = ref([])
  const sessionsSupported = ref(true)

  const otherSessionsCount = computed(() => sessions.value.filter(s => !s.is_current).length)

  async function load() {
    loading.value = true
    try {
      const { data } = await authService.sessions()
      sessions.value = data.data.sessions
    } catch (err) {
      if (err?.response?.status === 404) {
        sessionsSupported.value = false
      } else {
        notif(t('account.security.load_failed'), { type: 'error' })
      }
    } finally {
      loading.value = false
    }
  }

  function confirmRevokeOthers() {
    confirm({
      title: t('account.security.sign_out_others'),
      message: t('account.security.sign_out_others_confirm'),
      options: { type: 'warning' },
      agree: revokeOthers
    })
  }

  async function revokeOthers() {
    revoking.value = true
    try {
      await authService.revokeOtherSessions()
      notif(t('account.security.sign_out_others_success'), { type: 'success' })
      await load()
    } catch {
      notif(t('account.security.sign_out_others_failed'), { type: 'error' })
    } finally {
      revoking.value = false
    }
  }

  onMounted(load)
</script>

<style scoped>
  .session-item {
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  }
</style>
