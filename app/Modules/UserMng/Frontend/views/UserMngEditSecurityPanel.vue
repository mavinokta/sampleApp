<script setup>
/**
 * UserMngEditSecurityPanel.vue — Extracted Security, Password & Audit Trail Panel for UserMngEdit.
 *
 * Dual-Engine Parity -> `Modules\UserMng\Views\usermng\edit\security_panel.php`.
 * Keeps `UserMngEdit.vue` compact (`< 650` lines) while enforcing current-password verification
 * when an administrator updates their own password (`isSelf === true`).
 */
import { ref, watch } from 'vue'
import { useI18n } from '@/composables/useI18n'
import {
  generateStrongPassword,
  getAuditDotCls as auditDotCls,
  getAuditBadgeCls as auditBadgeCls,
  resolveAuditActionKey
} from '../utils/usermngApi'

const props = defineProps({
  user: { type: Object, default: () => ({}) },
  auditHistory: { type: Array, default: () => [] },
  isSelf: { type: Boolean, default: false },
  isReadOnly: { type: Boolean, default: false },
  passwordSaving: { type: Boolean, default: false },
  resetTick: { type: Number, default: 0 }
})

const emit = defineEmits(['submit'])

const { t } = useI18n()

const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const showCurrentPassword = ref(false)
const showNewPassword = ref(false)
const showConfirmPassword = ref(false)
const passwordCopied = ref(false)

watch(
  () => props.resetTick,
  () => {
    currentPassword.value = ''
    newPassword.value = ''
    confirmPassword.value = ''
    showCurrentPassword.value = false
    showNewPassword.value = false
    showConfirmPassword.value = false
    passwordCopied.value = false
  }
)

/**
 * Generates a random 16-character password meeting Shield complexity rules.
 *
 * @returns {void}
 */
const handleGeneratePassword = () => {
  const generated = generateStrongPassword(16)
  newPassword.value = generated
  confirmPassword.value = generated
  showNewPassword.value = true
  showConfirmPassword.value = true
  passwordCopied.value = false
}

/**
 * Copies the generated or typed password to the clipboard.
 *
 * @returns {void}
 */
const handleCopyPassword = () => {
  if (!newPassword.value || typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
    return
  }
  navigator.clipboard.writeText(newPassword.value).then(() => {
    passwordCopied.value = true
    setTimeout(() => {
      passwordCopied.value = false
    }, 2000)
  }).catch(() => {})
}

/**
 * Emits the current/new password payload to the parent controller handler.
 *
 * @returns {void}
 */
const submitForm = () => {
  emit('submit', {
    currentPassword: currentPassword.value,
    newPassword: newPassword.value,
    confirmPassword: confirmPassword.value
  })
}
</script>

<template>
  <div class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div :class="isReadOnly ? 'lg:col-span-3' : 'lg:col-span-2'" class="space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.username_readonly') }}</label>
            <input type="text" :value="user.username" class="form-control bg-lightgray dark:bg-darkgray/60 text-muted font-medium cursor-not-allowed" disabled readonly />
          </div>
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.registered_email_readonly') }}</label>
            <input type="email" :value="user.email || t('UserMng.no_email_address')" class="form-control bg-lightgray dark:bg-darkgray/60 text-muted font-medium cursor-not-allowed" disabled readonly />
          </div>
        </div>

        <!-- Audit Trail Timeline -->
        <div class="card card-body space-y-4">
          <div class="section-header">
            <div class="flex items-center gap-2.5">
              <span class="w-8 h-8 rounded-xl bg-lightprimary text-primary flex items-center justify-center"><i class="pi pi-history text-sm"></i></span>
              <div>
                <h3 class="text-sm font-semibold text-ld">{{ t('UserMng.audit_trail_title') }}</h3>
                <p class="text-xs text-muted">{{ t('UserMng.audit_trail_subtitle') }}</p>
              </div>
            </div>
            <span class="badge-neutral">{{ (auditHistory || []).length }} {{ t('UserMng.audit_action_sfx') }}</span>
          </div>
          <div v-if="!auditHistory || auditHistory.length === 0" class="empty-state">
            <i class="pi pi-info-circle text-lg mb-1.5 block"></i>{{ t('UserMng.audit_empty') }}
          </div>
          <div v-else class="relative pl-5 space-y-4 before:content-[''] before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border dark:before:bg-darkborder max-h-72 overflow-y-auto pr-2">
            <div v-for="log in auditHistory" :key="log.id" class="relative group">
              <span :class="[auditDotCls(log.action), 'absolute -left-4.25 top-1.5 w-3 h-3 rounded-full ring-4 transition-transform group-hover:scale-125']"></span>
              <div class="timeline-card">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div class="flex items-center gap-2">
                    <span :class="[auditBadgeCls(log.action), 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase']">{{ t(resolveAuditActionKey(log.action)) }}</span>
                    <span class="text-xs font-medium text-ld flex items-center gap-1"><i class="pi pi-user text-xs text-muted"></i>{{ log.username || t('UserMng.system_actor') }}</span>
                    <span v-if="log.ip_address" class="px-2 py-0.5 rounded bg-white dark:bg-dark border border-ld font-mono text-xs text-muted flex items-center gap-1"><i class="pi pi-globe text-xs"></i>{{ log.ip_address }}</span>
                  </div>
                  <span class="text-xs font-mono text-muted">{{ log.created_at }}</span>
                </div>
                <div v-if="log.details && log.details.changes" class="space-y-1.5 pt-1">
                  <div v-for="(diff, field) in log.details.changes" :key="field" class="diff-row">
                    <span class="font-semibold text-ld">{{ field }}:</span>
                    <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono text-xs">{{ diff.old === null || diff.old === undefined || diff.old === '' ? '—' : diff.old }}</span>
                    <i class="pi pi-arrow-right text-xs text-muted"></i>
                    <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono text-xs font-semibold">{{ diff.new === null || diff.new === undefined || diff.new === '' ? '—' : diff.new }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <form v-if="!isReadOnly" @submit.prevent="submitForm" class="surface-box space-y-4 self-start">
        <h4 class="text-xs font-bold text-ld uppercase tracking-wider flex items-center gap-2 border-b border-ld pb-3">
          <i class="pi pi-key text-primary"></i> {{ t('UserMng.security.change_password') }}
        </h4>
        <p class="text-xs text-muted leading-relaxed">
          {{ isSelf ? t('UserMng.security_tab.password_change_info') : t('UserMng.security_tab.admin_password_change_info') }}
        </p>
        <div v-if="isSelf" class="space-y-1">
          <label class="form-label text-xs">{{ t('UserMng.security.current_password') }} <span class="text-error">*</span></label>
          <div class="relative">
            <input :type="showCurrentPassword ? 'text' : 'password'" name="currentPassword" v-model="currentPassword" maxlength="72" autocomplete="current-password" placeholder="••••••••" class="form-control pr-9" required />
            <button type="button" @click="showCurrentPassword = !showCurrentPassword" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1" :title="showCurrentPassword ? t('UserMng.hide_password') : t('UserMng.show_password')" :aria-label="showCurrentPassword ? t('UserMng.hide_password') : t('UserMng.show_password')">
              <i :class="showCurrentPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
            </button>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
          <button type="button" @click="handleGeneratePassword" class="btn-outline-sm text-xs">
            <i class="pi pi-key text-xs"></i><span>{{ t('UserMng.generate_password_btn') }}</span>
          </button>
          <button v-if="newPassword" type="button" @click="handleCopyPassword" class="btn-outline-sm text-xs">
            <i :class="passwordCopied ? 'pi pi-check text-success' : 'pi pi-copy'" class="text-xs"></i>
            <span>{{ passwordCopied ? t('UserMng.password_copied') : t('UserMng.copy_password_btn') }}</span>
          </button>
        </div>
        <div class="space-y-1">
          <label class="form-label text-xs">{{ t('UserMng.security.new_password') }}</label>
          <div class="relative">
            <input :type="showNewPassword ? 'text' : 'password'" name="newPassword" v-model="newPassword" minlength="8" maxlength="72" autocomplete="new-password" :placeholder="t('UserMng.min_8_chars_placeholder')" class="form-control pr-9" required />
            <button type="button" @click="showNewPassword = !showNewPassword" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1" :title="showNewPassword ? t('UserMng.hide_password') : t('UserMng.show_password')" :aria-label="showNewPassword ? t('UserMng.hide_password') : t('UserMng.show_password')">
              <i :class="showNewPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
            </button>
          </div>
        </div>
        <div class="space-y-1">
          <label class="form-label text-xs">{{ t('UserMng.security.confirm_password') }}</label>
          <div class="relative">
            <input :type="showConfirmPassword ? 'text' : 'password'" name="confirmPassword" v-model="confirmPassword" minlength="8" maxlength="72" autocomplete="new-password" :placeholder="t('UserMng.repeat_password_placeholder')" class="form-control pr-9" required />
            <button type="button" @click="showConfirmPassword = !showConfirmPassword" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1" :title="showConfirmPassword ? t('UserMng.hide_password') : t('UserMng.show_password')" :aria-label="showConfirmPassword ? t('UserMng.hide_password') : t('UserMng.show_password')">
              <i :class="showConfirmPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
            </button>
          </div>
          <p v-if="confirmPassword !== '' && newPassword !== confirmPassword" class="text-xs font-medium text-error">{{ t('UserMng.security_tab.passwords_not_match') }}</p>
        </div>
        <p class="text-xs text-muted leading-relaxed">{{ t('App.password_requirements') }}</p>
        <button type="submit" :disabled="passwordSaving || (confirmPassword !== '' && newPassword !== confirmPassword)" class="btn w-full justify-center text-xs font-bold">
          <i :class="passwordSaving ? 'pi pi-spin pi-spinner' : 'pi pi-lock'" class="text-xs"></i><span>{{ t('UserMng.security.update') }}</span>
        </button>
      </form>
    </div>
  </div>
</template>
