<script setup>
/**
 * SiteSettingsTelegramPanel.vue — Dual-Engine Telegram Security & Event Alerts Tab.
 *
 * Parity partner -> `app/Modules/SettingsMng/Views/settings/telegram_tab.php`.
 */
import { ref, watch } from 'vue'
import { useI18n } from '@/composables/useI18n'
import settingsHttp from '../utils/settingsHttp'
import { SETTINGS_API } from '../utils/settingsApi'

const props = defineProps({
  initialConfig: { type: Object, default: null },
  eventGroups: { type: Array, default: () => [] },
  canAction: { type: Boolean, default: false }
})

const emit = defineEmits(['updated', 'dirtyChange'])
const { t } = useI18n()

const defaultEvents = () => {
  const map = {
    ip_ban: true,
    failed_login: true,
    throttle_429: true,
    host_block: true,
    user_register: true,
    support_mail: true
  }
  for (const grp of props.eventGroups || []) {
    for (const ev of grp?.events || []) {
      if (ev?.key) {
        map[ev.key] = true
      }
    }
  }
  return map
}

const initCfg = props.initialConfig || {}
const botTokenConfigured = ref(Boolean(initCfg.botTokenConfigured))
const imapConfigured = ref(Boolean(initCfg.imapConfigured))
const imapMailbox = ref(String(initCfg.imapMailbox || ''))
const imapIntervalMinutes = ref(Number(initCfg.imapIntervalMinutes || 120))
const enabled = ref(Boolean(initCfg.enabled))
const chatId = ref(String(initCfg.chatId || ''))
const cooldownMinutes = ref(Number(initCfg.cooldownMinutes || 5))
const failedLoginThreshold = ref(Number(initCfg.failedLoginThreshold || 3))
const loginMode = ref(String(initCfg.loginMode || 'admin_only'))
const events = ref({ ...defaultEvents(), ...(initCfg.events || {}) })

const saving = ref(false)
const testing = ref(false)
const isDirty = ref(false)
const guideTouched = ref(false)
const guideOpen = ref(!botTokenConfigured.value || !chatId.value)
const feedbackMsg = ref('')
const feedbackType = ref('success')

/**
 * Hydrates reactive Telegram form fields from a server config payload.
 *
 * @param {Record<string, any>} cfg Server Telegram config payload
 * @returns {void}
 */
const applyConfig = (cfg) => {
  if (!cfg) {
    return
  }
  botTokenConfigured.value = Boolean(cfg.botTokenConfigured)
  imapConfigured.value = Boolean(cfg.imapConfigured)
  imapMailbox.value = String(cfg.imapMailbox || '')
  imapIntervalMinutes.value = Number(cfg.imapIntervalMinutes || 120)
  enabled.value = Boolean(cfg.enabled)
  chatId.value = String(cfg.chatId || '')
  cooldownMinutes.value = Number(cfg.cooldownMinutes || 5)
  failedLoginThreshold.value = Number(cfg.failedLoginThreshold || 3)
  loginMode.value = String(cfg.loginMode || 'admin_only')
  events.value = { ...defaultEvents(), ...(cfg.events || {}) }
  if (!guideTouched.value) {
    guideOpen.value = !botTokenConfigured.value || !chatId.value
  }
}

watch(() => props.initialConfig, (nextCfg) => {
  if (!isDirty.value) {
    applyConfig(nextCfg)
  }
})

watch(isDirty, (val) => {
  emit('dirtyChange', val)
})

watch(() => props.eventGroups, (groups) => {
  const nextEvents = { ...events.value }
  let changed = false
  for (const grp of groups || []) {
    for (const ev of grp?.events || []) {
      if (ev?.key && !(ev.key in nextEvents)) {
        nextEvents[ev.key] = true
        changed = true
      }
    }
  }
  if (changed) {
    events.value = nextEvents
  }
}, { deep: true })

/**
 * Saves Telegram alert switches, Chat ID, cooldown, IMAP interval, and login mode.
 *
 * @returns {Promise<void>}
 */
const saveConfig = async () => {
  if (!props.canAction || saving.value) {
    return
  }
  saving.value = true
  feedbackMsg.value = ''
  try {
    const { data } = await settingsHttp.post(SETTINGS_API.saveTelegram, {
      enabled: enabled.value,
      chat_id: chatId.value,
      cooldown_minutes: cooldownMinutes.value,
      failed_login_threshold: failedLoginThreshold.value,
      login_mode: loginMode.value,
      imap_interval_minutes: imapIntervalMinutes.value,
      events: events.value
    })
    if (data && data.success) {
      isDirty.value = false
      if (data.tgConfig) {
        applyConfig(data.tgConfig)
      }
      emit('updated', data)
      feedbackType.value = 'success'
      feedbackMsg.value = data.message || ''
    } else {
      feedbackType.value = 'error'
      feedbackMsg.value = data?.message || t('Settings.conn_error')
    }
  } catch (err) {
    feedbackType.value = 'error'
    feedbackMsg.value = err?.response?.data?.message || t('Settings.conn_error')
  } finally {
    saving.value = false
  }
}

/**
 * Sends a live test notification to the configured or entered Telegram Chat ID.
 *
 * @returns {Promise<void>}
 */
const sendTest = async () => {
  if (!props.canAction || testing.value) {
    return
  }
  testing.value = true
  feedbackMsg.value = ''
  try {
    const { data } = await settingsHttp.post(SETTINGS_API.testTelegram, {
      chat_id: chatId.value
    })
    feedbackType.value = data?.success ? 'success' : 'error'
    feedbackMsg.value = data?.message || t('Settings.conn_error')
  } catch (err) {
    feedbackType.value = 'error'
    feedbackMsg.value = err?.response?.data?.message || t('Settings.conn_error')
  } finally {
    testing.value = false
  }
}
</script>

<template>
  <div class="space-y-6 font-sans text-ld">
    <div v-if="feedbackMsg" class="items-center text-xs sm:text-sm font-semibold" :class="feedbackType === 'success' ? 'alert-success' : 'alert-error'">
      <i class="pi" :class="feedbackType === 'success' ? 'pi-check-circle text-success' : 'pi-exclamation-triangle text-error'"></i>
      <span>{{ feedbackMsg }}</span>
    </div>

    <form @submit.prevent="saveConfig" @input="isDirty = true" @change="isDirty = true" class="space-y-6">
      <div class="card">
        <div class="card-header">
          <div class="flex items-center gap-3">
            <div class="section-icon-box"><i class="pi pi-send text-base"></i></div>
            <div>
              <h2 class="section-title">{{ t('Settings.telegram.connection_title') }}</h2>
              <p class="section-subtitle">{{ t('Settings.telegram.connection_desc') }}</p>
            </div>
          </div>
          <span :class="botTokenConfigured ? 'badge-success' : 'badge-warning'">
            <i class="pi text-xs" :class="botTokenConfigured ? 'pi-check-circle' : 'pi-exclamation-triangle'"></i>
            <span>{{ botTokenConfigured ? t('Settings.telegram.token_configured') : t('Settings.telegram.token_missing') }}</span>
          </span>
        </div>
        <div class="card-body space-y-5">
          <div class="surface-box p-4 flex items-center justify-between gap-4">
            <div>
              <div class="text-sm font-semibold text-ld">{{ t('Settings.telegram.master_enable_title') }}</div>
              <p class="text-xs text-muted">{{ t('Settings.telegram.master_enable_desc') }}</p>
            </div>
            <div class="inline-flex items-center gap-3 shrink-0">
              <span :class="enabled ? 'badge-success' : 'badge-neutral'">{{ enabled ? t('Settings.telegram.badge_on') : t('Settings.telegram.badge_off') }}</span>
              <button type="button" @click="canAction && ((enabled = !enabled), (isDirty = true))" :disabled="!canAction" :aria-label="t('Settings.telegram.master_enable_title')" :aria-pressed="enabled ? 'true' : 'false'" :class="enabled ? 'bg-success' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track shrink-0 cursor-pointer disabled:opacity-50">
                <span :class="enabled ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
              </button>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
              <label class="form-label">{{ t('Settings.telegram.field_chat_id') }}</label>
              <input type="text" v-model="chatId" :disabled="!canAction" maxlength="64" class="form-control font-mono" placeholder="123456789" />
              <p class="text-xs text-muted mt-1">{{ t('Settings.telegram.chat_id_hint') }}</p>
            </div>
            <div>
              <label class="form-label">{{ t('Settings.telegram.field_cooldown') }}</label>
              <input type="number" v-model.number="cooldownMinutes" :disabled="!canAction" min="1" max="1440" class="form-control" />
            </div>
            <div>
              <label class="form-label">{{ t('Settings.telegram.field_fail_threshold') }}</label>
              <input type="number" v-model.number="failedLoginThreshold" :disabled="!canAction" min="1" max="50" class="form-control" />
            </div>
            <div>
              <label class="form-label">{{ t('Settings.telegram.field_login_mode') }}</label>
              <select v-model="loginMode" :disabled="!canAction" class="form-select">
                <option value="off">{{ t('Settings.telegram.login_mode_off') }}</option>
                <option value="admin_only">{{ t('Settings.telegram.login_mode_admin') }}</option>
                <option value="all">{{ t('Settings.telegram.login_mode_all') }}</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-6" :class="eventGroups.length ? 'lg:grid-cols-3' : 'lg:grid-cols-2'">
        <div class="card">
          <div class="card-header">
            <div class="flex items-center gap-3">
              <div class="section-icon-box-error"><i class="pi pi-shield text-base"></i></div>
              <div>
                <h2 class="section-title">{{ t('Settings.telegram.group_security_title') }}</h2>
                <p class="section-subtitle">{{ t('Settings.telegram.group_security_desc') }}</p>
              </div>
            </div>
          </div>
          <div class="card-body space-y-3">
            <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
              <span class="text-xs font-semibold text-ld">{{ t('Settings.telegram.ev_ip_ban') }}</span>
              <input type="checkbox" v-model="events.ip_ban" :disabled="!canAction" class="form-check-input" />
            </label>
            <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
              <span class="text-xs font-semibold text-ld">{{ t('Settings.telegram.ev_failed_login') }}</span>
              <input type="checkbox" v-model="events.failed_login" :disabled="!canAction" class="form-check-input" />
            </label>
            <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
              <span class="text-xs font-semibold text-ld">{{ t('Settings.telegram.ev_throttle') }}</span>
              <input type="checkbox" v-model="events.throttle_429" :disabled="!canAction" class="form-check-input" />
            </label>
            <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
              <span class="text-xs font-semibold text-ld">{{ t('Settings.telegram.ev_host_block') }}</span>
              <input type="checkbox" v-model="events.host_block" :disabled="!canAction" class="form-check-input" />
            </label>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <div class="flex items-center gap-3">
              <div class="section-icon-box"><i class="pi pi-user-plus text-base"></i></div>
              <div>
                <h2 class="section-title">{{ t('Settings.telegram.group_account_title') }}</h2>
                <p class="section-subtitle">{{ t('Settings.telegram.group_account_desc') }}</p>
              </div>
            </div>
          </div>
          <div class="card-body space-y-3">
            <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
              <span class="text-xs font-semibold text-ld">{{ t('Settings.telegram.ev_user_register') }}</span>
              <input type="checkbox" v-model="events.user_register" :disabled="!canAction" class="form-check-input" />
            </label>
            <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
              <div class="space-y-0.5">
                <span class="text-xs font-semibold text-ld block">{{ t('Settings.telegram.ev_support_mail') }}</span>
                <span class="text-xs font-mono text-muted block" v-if="imapMailbox">{{ imapMailbox }}</span>
              </div>
              <input type="checkbox" v-model="events.support_mail" :disabled="!canAction" class="form-check-input" />
            </label>
            <div class="flex items-center justify-between gap-2 text-xs">
              <span :class="imapConfigured ? 'badge-success' : 'badge-warning'">
                {{ imapConfigured ? t('Settings.telegram.imap_configured') : t('Settings.telegram.imap_missing') }}
              </span>
            </div>
            <div>
              <label class="form-label">{{ t('Settings.telegram.field_imap_interval') }}</label>
              <select v-model.number="imapIntervalMinutes" :disabled="!canAction" class="form-select">
                <option :value="15">{{ t('Settings.telegram.imap_interval_15') }}</option>
                <option :value="30">{{ t('Settings.telegram.imap_interval_30') }}</option>
                <option :value="60">{{ t('Settings.telegram.imap_interval_60') }}</option>
                <option :value="120">{{ t('Settings.telegram.imap_interval_120') }}</option>
              </select>
            </div>
            <div class="surface-box p-3 text-xs text-muted leading-relaxed">
              {{ t('Settings.telegram.login_mode_note') }}
            </div>
          </div>
        </div>

        <div v-for="group in eventGroups" :key="group.id" class="card">
          <div class="card-header">
            <div class="flex items-center gap-3">
              <div :class="group.iconBoxClass || 'section-icon-box'"><i class="pi text-base" :class="group.icon || 'pi-bell'"></i></div>
              <div>
                <h2 class="section-title">{{ group.title }}</h2>
                <p class="section-subtitle">{{ group.subtitle }}</p>
              </div>
            </div>
          </div>
          <div class="card-body space-y-3">
            <label v-for="ev in (group.events || [])" :key="ev.key" class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
              <span class="text-xs font-semibold text-ld">{{ ev.label }}</span>
              <input type="checkbox" v-model="events[ev.key]" :disabled="!canAction" class="form-check-input" />
            </label>
          </div>
        </div>
      </div>

      <div class="form-actions">
        <button type="button" @click="sendTest" :disabled="!canAction || testing" class="btn-outline text-xs font-semibold">
          <i class="pi text-xs" :class="testing ? 'pi-spin pi-spinner' : 'pi-send'"></i>
          <span>{{ t('Settings.telegram.test_btn') }}</span>
        </button>
        <button type="submit" :disabled="!canAction || saving" class="btn text-xs font-semibold">
          <i class="pi text-xs" :class="saving ? 'pi-spin pi-spinner' : 'pi-save'"></i>
          <span>{{ t('Settings.telegram.save_btn') }}</span>
        </button>
      </div>
    </form>

    <div class="card card-body p-6 space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <div class="section-icon-box-info"><i class="pi pi-book text-base"></i></div>
          <div>
            <h3 class="text-sm font-bold text-ld">{{ t('Settings.guides.tg_title') }}</h3>
            <p class="text-xs text-muted mt-0.5">{{ t('Settings.guides.tg_subtitle') }}</p>
          </div>
        </div>
        <button type="button" @click="guideTouched = true; guideOpen = !guideOpen" class="btn-outline-sm shrink-0">
          <i class="pi text-xs" :class="guideOpen ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
          <span>{{ guideOpen ? t('Settings.guides.hide_guide') : t('Settings.guides.show_guide') }}</span>
        </button>
      </div>
      <div v-if="guideOpen" class="pt-3 border-t border-ld grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
        <div v-for="stepNum in [1, 2, 3, 4]" :key="stepNum" class="surface-box p-3.5 space-y-1.5">
          <div class="font-bold text-ld">{{ t(`Settings.guides.tg_step${stepNum}_title`) }}</div>
          <p class="text-muted leading-relaxed">{{ t(`Settings.guides.tg_step${stepNum}_desc`) }}</p>
        </div>
      </div>
    </div>
  </div>
</template>
