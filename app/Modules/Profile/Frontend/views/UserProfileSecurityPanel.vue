<script setup>
/**
 * UserProfileSecurityPanel.vue (Profile Tab 2 — Security, OAuth, ETK, KVKK & Devices)
 *
 * Extracted from `UserProfile.vue` for Visual & DOM parity with `Views/profile/profile/security_tab.php`.
 */
import { useI18n } from '@/composables/useI18n'
import { withAppBasePath } from '@/utils/globalCsrf'
import { PROFILE_API } from '../utils/profileApi'

defineProps({
  canAction: { type: Boolean, required: true },
  canViewDetails: { type: Boolean, required: true },
  isSuperAdmin: { type: Boolean, required: true },
  hasLocalPassword: { type: Boolean, required: true },
  googleOAuthConfigured: { type: Boolean, required: true },
  passwordFields: { type: Array, required: true },
  passwordForm: { type: Object, required: true },
  passwordVisible: { type: Object, required: true },
  passwordsMismatch: { type: Boolean, required: true },
  passwordSaving: { type: Boolean, required: true },
  google: { type: Object, required: true },
  googleDisconnecting: { type: Boolean, required: true },
  marketingConsent: { type: Boolean, required: true },
  marketingSaving: { type: Boolean, required: true },
  deletePasswordInput: { type: String, required: true },
  deleteIdentityInput: { type: String, required: true },
  accountDeleting: { type: Boolean, required: true },
  activeDevices: { type: Array, required: true },
  rememberTokenCount: { type: Number, required: true },
  sessionsRevoking: { type: Boolean, required: true },
  deviceRevokingId: { type: String, required: true },
  loginHistory: { type: Array, required: true },
  auditHistory: { type: Array, required: true }
})

const emit = defineEmits([
  'submit-password',
  'toggle-password-visibility',
  'disconnect-google',
  'toggle-marketing-consent',
  'update:deletePasswordInput',
  'update:deleteIdentityInput',
  'delete-account',
  'revoke-other-sessions',
  'revoke-single-device'
])

const { t } = useI18n()
</script>

<template>
  <div class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
      <!-- Password Update Card -->
      <div class="card p-5 space-y-4">
        <div>
          <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-lock text-primary text-sm"></i><span>{{ t('Profile.profile_page.password_title') }}</span></h4>
          <p class="text-xs text-muted mt-0.5">{{ t('Profile.profile_page.tab_security') }}</p>
        </div>
        <div v-if="!hasLocalPassword" class="alert-info items-center text-xs font-semibold">
          <i class="pi pi-info-circle text-sm shrink-0"></i>
          <span>{{ t('Profile.profile_page.set_initial_password_hint') }}</span>
        </div>
        <form @submit.prevent="emit('submit-password')" class="space-y-4">
          <div v-for="pf in passwordFields" :key="pf.key" class="space-y-1">
            <label class="form-label text-xs">{{ pf.label }}</label>
            <div class="relative">
              <input :type="passwordVisible[pf.key] ? 'text' : 'password'" v-model="passwordForm[pf.key]" :minlength="pf.key === 'currentPassword' ? 1 : 8" maxlength="72" :disabled="!canAction" class="form-control pr-10 disabled:opacity-60" required />
              <button type="button" @click="emit('toggle-password-visibility', pf.key)" class="input-icon-right cursor-pointer hover:text-primary" :aria-label="pf.label"><i :class="passwordVisible[pf.key] ? 'pi pi-eye-slash' : 'pi pi-eye'"></i></button>
            </div>
            <p v-if="pf.key === 'newPassword'" class="form-help">{{ t('App.password_requirements') }}</p>
            <p v-else-if="pf.key === 'confirmPassword' && passwordsMismatch" class="form-error">{{ t('Profile.profile_page.password_mismatch') }}</p>
          </div>
          <div class="flex justify-end pt-2 border-t border-ld">
            <button type="submit" :disabled="!canAction || passwordSaving || passwordsMismatch" class="btn disabled:opacity-50"><i :class="passwordSaving ? 'pi pi-spin pi-spinner' : 'pi pi-lock'" class="text-xs"></i><span>{{ t('Profile.profile_page.change_password') }}</span></button>
          </div>
        </form>
      </div>

      <!-- Google Account Connection Card -->
      <div class="card p-5 space-y-4">
        <div>
          <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-google text-primary text-sm"></i><span>{{ t('Profile.profile_page.google_section_title') }}</span></h4>
          <p class="text-xs text-muted mt-0.5">{{ t('Profile.profile_page.google_connect_desc') }}</p>
        </div>
        <div class="card p-4">
          <div class="flex items-center gap-3.5">
            <div class="w-10 h-10 rounded-md bg-lightgray dark:bg-darkgray/50 border border-ld flex items-center justify-center shrink-0"><i class="pi pi-google text-primary text-lg"></i></div>
            <div class="grow">
              <div class="flex items-center gap-2"><span class="text-sm font-bold text-ld">Google</span><span v-if="google && google.connected" class="badge-success">{{ t('Profile.profile_page.google_connected') }}</span><span v-else class="badge-neutral">{{ t('Profile.profile_page.google_not_connected') }}</span></div>
              <p class="text-xs text-muted font-mono mt-0.5">{{ google && google.connected ? (google.email || google.name) : t('Profile.profile_page.google_connect_desc') }}</p>
            </div>
          </div>
          <div v-if="canAction" class="pt-2 border-t border-ld flex flex-col items-end gap-2 mt-3">
            <button v-if="google && google.connected" type="button" @click="emit('disconnect-google')" :disabled="googleDisconnecting" class="btn-light-error shrink-0"><i :class="googleDisconnecting ? 'pi pi-spin pi-spinner' : 'pi pi-times-circle'" class="text-xs"></i><span>{{ t('Profile.profile_page.unlink_google') }}</span></button>
            <a v-else-if="googleOAuthConfigured" :href="withAppBasePath(PROFILE_API.googleConnect)" data-no-spa="true" class="btn-outline text-xs font-bold"><i class="pi pi-google text-primary text-xs"></i><span>{{ t('Profile.profile_page.connect_with_google') }}</span></a>
            <template v-else>
              <button type="button" disabled class="btn-outline text-xs font-bold opacity-50 cursor-not-allowed"><i class="pi pi-google text-xs"></i><span>{{ t('Profile.profile_page.connect_with_google') }}</span></button>
              <p class="text-xs text-muted w-full text-right">{{ t('Profile.google_oauth_missing') }}</p>
            </template>
          </div>
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
      <div class="space-y-6">
        <!-- Communication Preferences -->
        <div class="card p-5 space-y-4">
          <div class="flex items-start justify-between gap-3">
            <div><h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-bell text-primary text-sm"></i><span>{{ t('Profile.profile_page.etk_title') }}</span></h4><p class="text-xs text-muted mt-0.5">{{ t('Profile.profile_page.etk_subtitle') }}</p></div>
            <button type="button" @click="emit('toggle-marketing-consent')" :disabled="!canAction || marketingSaving" :class="[marketingConsent ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray/50 text-muted border-transparent', 'px-2.5 py-1 rounded-full text-xs font-bold border shrink-0 cursor-pointer disabled:opacity-60']">{{ marketingConsent ? t('Profile.profile_page.consent_active') : t('Profile.profile_page.consent_passive') }}</button>
          </div>
          <div @click="canAction && emit('toggle-marketing-consent')" class="card p-4 hover:border-primary/50 flex items-center justify-between gap-4 cursor-pointer">
            <span class="text-xs text-ld leading-relaxed">{{ t('Profile.profile_page.etk_label') }}</span>
            <button type="button" @click.stop="canAction && emit('toggle-marketing-consent')" :disabled="!canAction || marketingSaving" :class="[marketingConsent ? 'bg-success hover:bg-successemphasis text-white' : 'bg-lightgray dark:bg-darkgray/50 text-ld', 'inline-flex items-center gap-2 px-3.5 py-2 rounded-md text-xs font-bold cursor-pointer shrink-0 disabled:opacity-50']"><i v-if="marketingSaving" class="pi pi-spin pi-spinner text-xs"></i><span v-else :class="[marketingConsent ? 'bg-white text-successemphasis' : 'bg-bodytext/60 text-white', 'w-4 h-4 rounded-full flex items-center justify-center']"><i :class="marketingConsent ? 'pi pi-check' : 'pi pi-times'" class="text-xs"></i></span><span>{{ marketingConsent ? t('Profile.profile_page.consent_active') : t('Profile.profile_page.consent_passive') }}</span></button>
          </div>
        </div>

        <!-- KVKK Data Rights & Account Closure -->
        <div class="card p-5 space-y-4">
          <div><h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-shield text-primary text-sm"></i><span>{{ t('Profile.profile_page.kvkk_rights_title') }}</span></h4><p class="text-xs text-muted mt-0.5">{{ t('Profile.profile_page.kvkk_rights_subtitle') }}</p></div>
          <div v-if="canViewDetails" class="card p-4 flex items-center justify-between gap-3 flex-wrap">
            <div class="space-y-0.5"><div class="text-xs font-bold text-ld">{{ t('Profile.profile_page.export_data_title') }}</div><p class="text-xs text-muted">{{ t('Profile.profile_page.export_data_desc') }}</p></div>
            <a :href="withAppBasePath(PROFILE_API.exportData)" data-no-spa="true" class="btn text-xs font-bold shrink-0"><i class="pi pi-download text-xs"></i><span>{{ t('Profile.profile_page.export_data_btn') }}</span></a>
          </div>
          <div v-else class="alert-info items-center text-xs font-semibold">
            <i class="pi pi-lock text-sm shrink-0"></i>
            <span>{{ t('Profile.view_restricted_notice') }}</span>
          </div>
          <div v-if="canAction" class="p-4 rounded-md border border-error/30 bg-lighterror/60 dark:bg-darkerror/60 space-y-3">
            <div class="space-y-0.5"><div class="text-xs font-bold text-erroremphasis dark:text-error flex items-center gap-1.5"><i class="pi pi-exclamation-triangle text-xs"></i><span>{{ t('Profile.profile_page.delete_account_title') }}</span></div><p class="text-xs text-muted">{{ t('Profile.profile_page.delete_account_desc') }}</p></div>
            <div v-if="isSuperAdmin" class="alert-warning p-2.5 text-xs font-semibold">{{ t('Profile.profile_page.superadmin_delete_blocked') }}</div>
            <form v-else @submit.prevent="emit('delete-account')" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
              <input v-if="hasLocalPassword" type="password" :value="deletePasswordInput" @input="emit('update:deletePasswordInput', $event.target.value)" maxlength="72" required :placeholder="t('Profile.profile_page.delete_password_placeholder')" class="form-control flex-1 text-xs border-error/40 focus:border-error" />
              <input v-else type="text" :value="deleteIdentityInput" @input="emit('update:deleteIdentityInput', $event.target.value)" maxlength="254" required :placeholder="t('Profile.profile_page.delete_identity_placeholder')" class="form-control flex-1 text-xs border-error/40 focus:border-error" />
              <button type="submit" :disabled="accountDeleting" class="btn-error text-xs shrink-0"><i :class="accountDeleting ? 'pi pi-spin pi-spinner' : 'pi pi-trash'" class="text-xs"></i><span>{{ t('Profile.profile_page.delete_account_btn') }}</span></button>
            </form>
          </div>
        </div>
      </div>

      <!-- Active Sessions & Recent Login History -->
      <div class="card p-5 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div><h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-desktop text-primary text-sm"></i><span>{{ t('Profile.profile_page.login_history_title') }}</span></h4><p class="text-xs text-muted mt-0.5">{{ t('Profile.profile_page.login_history_subtitle') }}</p></div>
          <button v-if="canAction" type="button" @click="emit('revoke-other-sessions')" :disabled="sessionsRevoking" class="btn-light-warning"><i :class="sessionsRevoking ? 'pi pi-spin pi-spinner' : 'pi pi-sign-out'" class="text-xs"></i><span>{{ t('Profile.profile_page.revoke_sessions_btn') }} ({{ rememberTokenCount }})</span></button>
        </div>
        <div v-if="activeDevices && activeDevices.length" class="space-y-2">
          <div class="text-xs font-bold uppercase tracking-wider text-muted">{{ t('Profile.profile_page.active_devices_title') }}</div>
          <div v-for="dev in activeDevices" :key="dev.deviceId" class="card p-4 flex items-center justify-between gap-3 flex-wrap text-xs">
            <div class="flex items-start gap-3 min-w-0">
              <span :class="[dev.isCurrent ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lightprimary text-primary', 'w-9 h-9 rounded-md flex items-center justify-center shrink-0 mt-0.5']"><i :class="['pi text-sm', dev.deviceIcon || 'pi-desktop']"></i></span>
              <div class="space-y-0.5 min-w-0">
                <div class="flex items-center gap-2 flex-wrap"><span class="font-bold text-ld">{{ dev.deviceName }}</span><span v-if="dev.isCurrent" class="badge-success">{{ t('Profile.profile_page.current_device_badge') }}</span></div>
                <div class="text-xs font-mono text-muted flex items-center gap-2 flex-wrap"><span>{{ dev.ipAddress }}</span><span>·</span><span>{{ dev.lastActiveAt }}</span></div>
              </div>
            </div>
            <button v-if="canAction && !dev.isCurrent" type="button" @click="emit('revoke-single-device', dev.deviceId)" :disabled="deviceRevokingId === dev.deviceId" class="btn-light-error shrink-0"><i :class="deviceRevokingId === dev.deviceId ? 'pi pi-spin pi-spinner' : 'pi pi-power-off'" class="text-xs"></i><span>{{ t('Profile.profile_page.revoke_single_device_btn') }}</span></button>
          </div>
        </div>
        <div class="pt-2 border-t border-ld">
          <div class="text-xs font-bold uppercase tracking-wider text-muted mb-2">{{ t('Profile.profile_page.login_logs_sub_header') }}</div>
          <div v-if="!canViewDetails" class="alert-info items-center text-xs font-semibold"><i class="pi pi-lock text-sm shrink-0"></i><span>{{ t('Profile.view_restricted_notice') }}</span></div>
          <div v-else-if="!loginHistory || loginHistory.length === 0" class="card p-4 text-xs text-muted text-center">{{ t('Profile.profile_page.login_history_empty') }}</div>
          <div v-else class="space-y-2 max-h-80 overflow-y-auto pr-1">
            <div v-for="lRow in loginHistory" :key="lRow.id || lRow.date" class="card p-4 flex items-center justify-between gap-2 flex-wrap text-xs">
              <div class="space-y-1 min-w-0">
                <div class="flex items-center gap-2"><span :class="['px-2 py-0.5 rounded-full text-xs font-bold', lRow.success ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error']">{{ lRow.success ? t('Profile.profile_page.login_success') : t('Profile.profile_page.login_failed') }}</span><span class="font-mono font-semibold text-ld">{{ lRow.ipAddress }}</span></div>
                <p class="text-xs text-muted truncate" :title="lRow.userAgent">{{ lRow.userAgent }}</p>
              </div>
              <span class="text-xs font-mono text-muted shrink-0">{{ lRow.date }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Audit Trail Card -->
    <div class="card p-5 space-y-4">
      <div><h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-history text-primary text-sm"></i><span>{{ t('Profile.profile_page.audit_title') }}</span></h4><p class="text-xs text-muted mt-0.5">{{ t('Profile.profile_page.audit_subtitle') }}</p></div>
      <div v-if="!canViewDetails" class="alert-info items-center text-xs font-semibold"><i class="pi pi-lock text-sm shrink-0"></i><span>{{ t('Profile.view_restricted_notice') }}</span></div>
      <div v-else-if="!auditHistory || auditHistory.length === 0" class="card p-4 text-xs text-muted text-center">{{ t('Profile.profile_page.audit_empty') }}</div>
      <div v-else class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
        <div v-for="logItem in auditHistory" :key="logItem.id" class="card p-4 flex items-center justify-between gap-2 flex-wrap text-xs">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="badge-primary text-xs uppercase">{{ logItem.action || 'update' }}</span>
            <template v-if="logItem.details && logItem.details.changes"><span v-for="(diff, field) in logItem.details.changes" :key="field" class="font-mono text-xs text-ld"><b>{{ field }}:</b> <span class="text-erroremphasis dark:text-error line-through">{{ diff.old || '—' }}</span> → <span class="text-successemphasis dark:text-success font-semibold">{{ diff.new || '—' }}</span></span></template>
          </div>
          <div class="text-xs font-mono text-muted shrink-0 flex items-center gap-2"><span v-if="logItem.ip_address">{{ logItem.ip_address }}</span><span>{{ logItem.created_at }}</span></div>
        </div>
      </div>
    </div>
  </div>
</template>
