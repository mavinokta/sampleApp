<script setup>
/**
 * SiteSettingsSecurityPolicyPanel.vue — Operational Security Shield Policy Panel (Vue 3 Parity)
 *
 * Dual-Engine Parity -> `Modules\SettingsMng\Views\settings\security_policy_panel.php`.
 */
import { ref, reactive, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import { withAppBasePath } from '@/utils/globalCsrf'
import settingsHttp from '../utils/settingsHttp'
import { SETTINGS_API } from '../utils/settingsApi'

const props = defineProps({
  policy: {
    type: Object,
    default: () => ({})
  },
  coreSummary: {
    type: Object,
    default: () => ({})
  },
  isSuperadmin: {
    type: Boolean,
    default: false
  },
  canAction: {
    type: Boolean,
    default: false
  },
  canAccessAuditMng: {
    type: Boolean,
    default: false
  },
  policyHash: {
    type: String,
    default: ''
  }
})

const emit = defineEmits(['saved', 'dirtyChange'])
const { t } = useI18n()
const canEditSecurity = computed(() => props.canAction && props.isSuperadmin)

const form = reactive({
  autoBanMinutes: Number(props.policy?.autoBanMinutes ?? 15),
  globalGetLimitPerMinute: Number(props.policy?.globalGetLimitPerMinute ?? 180),
  strikeHoneypot: Number(props.policy?.strikeHoneypot ?? 2),
  strikeHostScope: Number(props.policy?.strikeHostScope ?? 10),
  strikeHttp403: Number(props.policy?.strikeHttp403 ?? 15),
  strikeHttp404: Number(props.policy?.strikeHttp404 ?? 30),
  sudoTtlMinutes: Number(props.policy?.sudoTtlMinutes ?? 15),
  auditRetentionDays: Number(props.policy?.auditRetentionDays ?? 365),
  cspMode: String(props.policy?.cspMode || 'enforce')
})

watch(
  () => props.policy,
  (next) => {
    if (next && typeof next === 'object') {
      form.autoBanMinutes = Number(next.autoBanMinutes ?? 15)
      form.globalGetLimitPerMinute = Number(next.globalGetLimitPerMinute ?? 180)
      form.strikeHoneypot = Number(next.strikeHoneypot ?? 2)
      form.strikeHostScope = Number(next.strikeHostScope ?? 10)
      form.strikeHttp403 = Number(next.strikeHttp403 ?? 15)
      form.strikeHttp404 = Number(next.strikeHttp404 ?? 30)
      form.sudoTtlMinutes = Number(next.sudoTtlMinutes ?? 15)
      form.auditRetentionDays = Number(next.auditRetentionDays ?? 365)
      form.cspMode = String(next.cspMode || 'enforce')
    }
  },
  { deep: true }
)

const isDirty = computed(() => (
  Number(form.autoBanMinutes) !== Number(props.policy?.autoBanMinutes ?? 15)
  || Number(form.globalGetLimitPerMinute) !== Number(props.policy?.globalGetLimitPerMinute ?? 180)
  || Number(form.strikeHoneypot) !== Number(props.policy?.strikeHoneypot ?? 2)
  || Number(form.strikeHostScope) !== Number(props.policy?.strikeHostScope ?? 10)
  || Number(form.strikeHttp403) !== Number(props.policy?.strikeHttp403 ?? 15)
  || Number(form.strikeHttp404) !== Number(props.policy?.strikeHttp404 ?? 30)
  || Number(form.sudoTtlMinutes) !== Number(props.policy?.sudoTtlMinutes ?? 15)
  || Number(form.auditRetentionDays) !== Number(props.policy?.auditRetentionDays ?? 365)
  || String(form.cspMode) !== String(props.policy?.cspMode || 'enforce')
))

watch(isDirty, (val) => {
  emit('dirtyChange', val)
})

const isSaving = ref(false)
const successMsg = ref('')
const errorMsg = ref('')
const sudoModalOpen = ref(false)
const sudoPassword = ref('')
const sudoError = ref('')
const secHelpOpen = ref(false)
const activeSecHelpKey = ref('')

const helpItems = computed(() => [
  { key: 'auto_ban', title: t('Settings.sec_policy.auto_ban_minutes'), range: `1–1440 ${t('Settings.sec_policy.unit_min')}`, desc: t('Settings.sec_policy.help_auto_ban') },
  { key: 'global_get', title: t('Settings.sec_policy.global_get_limit'), range: `60–1000 /${t('Settings.sec_policy.unit_min')}`, desc: t('Settings.sec_policy.help_global_get') },
  { key: 'csp_mode', title: t('Settings.sec_policy.csp_mode'), range: 'enforce | report_only', desc: t('Settings.sec_policy.help_csp_mode') },
  { key: 'honeypot', title: t('Settings.sec_policy.strike_honeypot'), range: '1–10', desc: t('Settings.sec_policy.help_honeypot') },
  { key: 'host_scope', title: t('Settings.sec_policy.strike_host_scope'), range: '3–50', desc: t('Settings.sec_policy.help_host_scope') },
  { key: 'http_403', title: t('Settings.sec_policy.strike_403'), range: '5–50', desc: t('Settings.sec_policy.help_403') },
  { key: 'http_404', title: t('Settings.sec_policy.strike_404'), range: '10–100', desc: t('Settings.sec_policy.help_404') },
  { key: 'sudo_ttl', title: t('Settings.sec_policy.sudo_ttl_minutes'), range: `5–60 ${t('Settings.sec_policy.unit_min')}`, desc: t('Settings.sec_policy.help_sudo_ttl') },
  { key: 'audit_retention', title: t('Settings.sec_policy.audit_retention_days'), range: `30–3650 ${t('Settings.sec_policy.unit_day')}`, desc: t('Settings.sec_policy.help_audit_retention') }
])

/**
 * Opens the security policy reference guide and smoothly scrolls to the requested field card.
 *
 * @param {string} key Security field explanation identifier
 * @returns {Promise<void>}
 */
const focusPolicyHelp = async (key) => {
  secHelpOpen.value = true
  activeSecHelpKey.value = key
  await nextTick()
  const el = document.getElementById(`vue-sec-help-${key}`)
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
  }
}

/**
 * Submits operational security policy changes via Sudo-protected JSON POST.
 *
 * @param {string} [inlinePwd] Optional Sudo confirmation password
 * @returns {Promise<void>}
 */
const handleSave = async (inlinePwd = '') => {
  if (!canEditSecurity.value || isSaving.value) {
    return
  }
  isSaving.value = true
  successMsg.value = ''
  errorMsg.value = ''
  sudoError.value = ''
  try {
    const payload = {
      ...form,
      expected_policy_hash: props.policyHash || ''
    }
    if (inlinePwd) {
      payload.sudo_password = inlinePwd
    }
    const { data } = await settingsHttp.post(SETTINGS_API.saveSecurityPolicy, payload)
    if (data && data.success) {
      sudoModalOpen.value = false
      sudoPassword.value = ''
      successMsg.value = data.message || t('Settings.sec_policy.saved_msg')
      emit('saved', data)
      emit('dirtyChange', false)
    }
  } catch (err) {
    const status = err?.response?.status
    const resData = err?.response?.data || {}
    if (status === 428 || resData.sudoRequired) {
      if (sudoModalOpen.value) {
        sudoError.value = resData.message || t('Settings.sec_policy.sudo_required')
      } else {
        sudoPassword.value = ''
        sudoModalOpen.value = true
      }
      return
    }
    if (status === 409) {
      if (resData.securityPolicy) {
        emit('saved', resData)
      }
      errorMsg.value = resData.message || t('Settings.conn_error')
      return
    }
    errorMsg.value = resData.message || t('Settings.conn_error')
  } finally {
    isSaving.value = false
  }
}

/**
 * Submits the Sudo password modal and retries saving security policies.
 *
 * @returns {Promise<void>}
 */
const handleSudoSubmit = async () => {
  if (!sudoPassword.value.trim()) {
    sudoError.value = t('Settings.sec_policy.sudo_required')
    return
  }
  await handleSave(sudoPassword.value)
}

/**
 * Closes the Sudo confirmation modal when the Escape key is pressed.
 *
 * @param {KeyboardEvent} e Keyboard event
 * @returns {void}
 */
const handleEscapeKey = (e) => {
  if (e.key === 'Escape' && sudoModalOpen.value) {
    sudoModalOpen.value = false
  }
}

onMounted(() => window.addEventListener('keydown', handleEscapeKey))
onBeforeUnmount(() => window.removeEventListener('keydown', handleEscapeKey))
</script>

<template>
  <div class="mt-6 space-y-6">
    <div class="card card-body p-6 space-y-6">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-ld">
        <div class="flex items-center gap-3">
          <div class="section-icon-box-warning">
            <i class="pi pi-lock text-base"></i>
          </div>
          <div>
            <h2 class="text-sm font-bold text-ld">{{ t('Settings.sec_policy.title') }}</h2>
            <p class="text-xs text-muted mt-0.5">{{ t('Settings.sec_policy.subtitle') }}</p>
          </div>
        </div>
        <a v-if="canAccessAuditMng" :href="withAppBasePath('/auditmng')" @click.prevent="navigateTo('/auditmng')" class="btn-outline-sm shrink-0">
          <i class="pi pi-shield text-primary text-xs"></i>
          <span>{{ t('Settings.sec_policy.manage_audit_btn') }}</span>
        </a>
      </div>

      <div v-if="!canEditSecurity" class="alert-warning text-xs font-medium">
        <i class="pi pi-info-circle"></i>
        <span>{{ t('Settings.sec_policy.superadmin_notice') }}</span>
      </div>

      <div v-if="successMsg" class="alert-success text-xs font-semibold">
        <i class="pi pi-check-circle"></i>
        <span>{{ successMsg }}</span>
      </div>

      <div v-if="errorMsg" class="alert-error text-xs font-semibold">
        <i class="pi pi-exclamation-triangle"></i>
        <span>{{ errorMsg }}</span>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 text-xs">
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.auto_ban_minutes') }} (1–1440)</span>
            <button type="button" @click="focusPolicyHelp('auto_ban')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="1" max="1440" v-model.number="form.autoBanMinutes" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.global_get_limit') }} (60–1000)</span>
            <button type="button" @click="focusPolicyHelp('global_get')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="60" max="1000" v-model.number="form.globalGetLimitPerMinute" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.csp_mode') }}</span>
            <button type="button" @click="focusPolicyHelp('csp_mode')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <select v-model="form.cspMode" :disabled="!canEditSecurity" class="form-select text-xs cursor-pointer">
            <option value="enforce">{{ t('Settings.sec_policy.csp_enforce') }}</option>
            <option value="report_only">{{ t('Settings.sec_policy.csp_report_only') }}</option>
          </select>
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.strike_honeypot') }} (1–10)</span>
            <button type="button" @click="focusPolicyHelp('honeypot')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="1" max="10" v-model.number="form.strikeHoneypot" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.strike_host_scope') }} (3–50)</span>
            <button type="button" @click="focusPolicyHelp('host_scope')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="3" max="50" v-model.number="form.strikeHostScope" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.strike_403') }} (5–50)</span>
            <button type="button" @click="focusPolicyHelp('http_403')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="5" max="50" v-model.number="form.strikeHttp403" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.strike_404') }} (10–100)</span>
            <button type="button" @click="focusPolicyHelp('http_404')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="10" max="100" v-model.number="form.strikeHttp404" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.sudo_ttl_minutes') }} (5–60)</span>
            <button type="button" @click="focusPolicyHelp('sudo_ttl')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="5" max="60" v-model.number="form.sudoTtlMinutes" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
        <div>
          <label class="form-label flex items-center gap-1.5">
            <span>{{ t('Settings.sec_policy.audit_retention_days') }} (30–3650)</span>
            <button type="button" @click="focusPolicyHelp('audit_retention')" class="text-muted hover:text-primary transition-colors cursor-pointer" :title="t('Settings.sec_policy.help_tooltip')" :aria-label="t('Settings.sec_policy.help_tooltip')"><i class="pi pi-question-circle text-xs"></i></button>
          </label>
          <input type="number" min="30" max="3650" v-model.number="form.auditRetentionDays" :disabled="!canEditSecurity" class="form-control text-xs" />
        </div>
      </div>

      <div class="pt-4 border-t border-ld space-y-3">
        <h3 class="text-xs font-bold uppercase tracking-wider text-muted">{{ t('Settings.sec_policy.core_locked_title') }}</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
          <div class="surface-box flex items-center justify-between gap-2">
            <span class="text-muted">{{ t('Settings.sec_policy.core_session_label') }}</span>
            <span class="badge-neutral font-mono">{{ coreSummary.sessionMinutes || 120 }} {{ t('Settings.sec_policy.unit_min') }}</span>
          </div>
          <div class="surface-box flex items-center justify-between gap-2">
            <span class="text-muted">{{ t('Settings.sec_policy.core_unused_pat') }}</span>
            <span class="badge-neutral font-mono">{{ coreSummary.unusedPatDays || 30 }} {{ t('Settings.sec_policy.unit_day') }}</span>
          </div>
          <div class="surface-box flex items-center justify-between gap-2">
            <span class="text-muted">{{ t('Settings.sec_policy.core_default_pat') }}</span>
            <span class="badge-neutral font-mono">{{ coreSummary.defaultPatDays || 90 }} {{ t('Settings.sec_policy.unit_day') }}</span>
          </div>
          <div class="surface-box flex items-center justify-between gap-2">
            <span class="text-muted">{{ t('Settings.sec_policy.core_honeypot_hmac') }}</span>
            <span class="badge-success">{{ t('Settings.sec_policy.core_active') }}</span>
          </div>
        </div>
      </div>

      <div v-if="canEditSecurity" class="flex justify-end pt-2">
        <button type="button" @click="handleSave()" :disabled="isSaving" class="btn text-xs font-semibold cursor-pointer disabled:opacity-50">
          <i class="pi text-xs" :class="isSaving ? 'pi-spin pi-spinner' : 'pi-shield'"></i>
          <span>{{ isSaving ? t('Settings.sec_policy.saving_btn') : t('Settings.sec_policy.save_btn') }}</span>
        </button>
      </div>

      <!-- Collapsible Reference Guide -->
      <div class="pt-4 border-t border-ld space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <i class="pi pi-book text-primary text-xs"></i>
            <div>
              <h3 class="text-xs font-bold text-ld">{{ t('Settings.sec_policy.help_title') }}</h3>
              <p class="text-xs text-muted">{{ t('Settings.sec_policy.help_subtitle') }}</p>
            </div>
          </div>
          <button type="button" @click="secHelpOpen = !secHelpOpen" class="btn-outline-sm shrink-0">
            <i class="pi text-xs" :class="secHelpOpen ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
            <span>{{ secHelpOpen ? t('Settings.sec_policy.help_toggle_hide') : t('Settings.sec_policy.help_toggle_show') }}</span>
          </button>
        </div>
        <div v-if="secHelpOpen" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
          <div
            v-for="item in helpItems"
            :key="item.key"
            :id="`vue-sec-help-${item.key}`"
            :class="activeSecHelpKey === item.key ? 'border-primary bg-lightprimary/40 dark:bg-darkprimary/30' : 'border-ld bg-lightgray/50 dark:bg-darkgray/30'"
            class="rounded-md border p-3.5 space-y-1.5 transition-colors"
          >
            <div class="flex items-center justify-between gap-2">
              <span class="font-bold text-ld">{{ item.title }}</span>
              <span class="badge-neutral font-mono shrink-0">{{ item.range }}</span>
            </div>
            <p class="text-muted leading-relaxed">{{ item.desc }}</p>
          </div>
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div v-if="sudoModalOpen" @click.self="sudoModalOpen = false" role="dialog" aria-modal="true" class="modal-backdrop">
        <div class="modal-card max-w-md p-6 space-y-4">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
              <div>
                <h3 class="text-base font-bold text-ld">{{ t('Settings.sec_policy.sudo_title') }}</h3>
                <p class="text-xs text-muted mt-0.5">{{ t('Settings.sec_policy.sudo_desc') }}</p>
              </div>
            </div>
            <button type="button" @click="sudoModalOpen = false" :aria-label="t('Settings.cancel_btn')" class="text-muted hover:text-ld cursor-pointer">
              <i class="pi pi-times text-base"></i>
            </button>
          </div>
          <form @submit.prevent="handleSudoSubmit" class="space-y-4">
            <div>
              <label for="vue-settings-sec-sudo-pwd" class="form-label">{{ t('Settings.sec_policy.sudo_password_label') }}</label>
              <input id="vue-settings-sec-sudo-pwd" type="password" maxlength="72" v-model="sudoPassword" autocomplete="current-password" class="form-control text-sm" required />
              <p v-if="sudoError" class="form-error mt-1">{{ sudoError }}</p>
            </div>
            <div class="form-actions">
              <button type="button" @click="sudoModalOpen = false" class="btn-outline">
                <span>{{ t('Settings.cancel_btn') }}</span>
              </button>
              <button type="submit" :disabled="isSaving" class="btn">
                <i class="pi pi-check text-xs"></i>
                <span>{{ t('Settings.sec_policy.sudo_confirm_btn') }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>
  </div>
</template>
