<script setup>
/**
 * SiteSettings.vue (Standalone Global Site Configuration & System Health View)
 *
 * Dual-Engine Parity -> `Modules\SettingsMng\Views\settings\index.php`.
 */
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import { withAppBasePath } from '@/utils/globalCsrf'
import settingsHttp from '../utils/settingsHttp'
import { SETTINGS_API } from '../utils/settingsApi'
import {
  settingsMemoryCache,
  normalizeProfilesForUi,
  hydrateSettingsMemoryCacheFromSsr,
  applyDocumentColorTheme,
  ensureCapabilityInvariants,
  serializeSettingsForm
} from '../utils/settingsHelpers'
import SiteSettingsAppearancePanel from './SiteSettingsAppearancePanel.vue'
import SiteSettingsHealthPanel from './SiteSettingsHealthPanel.vue'
import SiteSettingsHostProfilesPanel from './SiteSettingsHostProfilesPanel.vue'
import SiteSettingsSecurityPolicyPanel from './SiteSettingsSecurityPolicyPanel.vue'
import SiteSettingsTelegramPanel from './SiteSettingsTelegramPanel.vue'
import SiteSettingsSetupGuideCard from './SiteSettingsSetupGuideCard.vue'
import SudoConfirmModal from '@/components/common/SudoConfirmModal.vue'
import SiteSettingsAuditPanel from './SiteSettingsAuditPanel.vue'

const { t } = useI18n()
const ssrData = hydrateSettingsMemoryCacheFromSsr()
const initialSettings = settingsMemoryCache.settings || ssrData?.settings || {}

const landingOptions = ref(
  Array.isArray(settingsMemoryCache.landingOptions) && settingsMemoryCache.landingOptions.length
    ? settingsMemoryCache.landingOptions
    : [{ key: 'login_only', label: t('ModuleMng.manager.login_only_label'), badge: t('ModuleMng.manager.login_only_badge') }]
)

const availableLanguages = ref(
  Array.isArray(settingsMemoryCache.availableLanguages) && settingsMemoryCache.availableLanguages.length
    ? settingsMemoryCache.availableLanguages
    : [{ code: 'tr', label: 'Türkçe' }, { code: 'en', label: 'English' }, { code: 'de', label: 'Deutsch' }]
)

const auditHistory = ref(Array.isArray(settingsMemoryCache.auditHistory) ? settingsMemoryCache.auditHistory : [])
const securityPolicy = ref(settingsMemoryCache.securityPolicy || ssrData?.securityPolicy || {})
const coreSecuritySummary = ref(settingsMemoryCache.coreSecuritySummary || ssrData?.coreSecuritySummary || {})
const tgConfig = ref(settingsMemoryCache.tgConfig || ssrData?.tgConfig || { enabled: false })
const tgEventGroups = ref(Array.isArray(settingsMemoryCache.tgEventGroups) && settingsMemoryCache.tgEventGroups.length ? settingsMemoryCache.tgEventGroups : (Array.isArray(ssrData?.tgEventGroups) ? ssrData.tgEventGroups : []))
const integrationStatus = ref(settingsMemoryCache.integrationStatus || ssrData?.integrationStatus || {})
const isSuperadmin = ref(Boolean(settingsMemoryCache.isSuperadmin ?? ssrData?.isSuperadmin ?? false))
const canAction = ref(Boolean(settingsMemoryCache.canAction ?? ssrData?.canAction ?? false))
const canViewDetails = ref(Boolean(settingsMemoryCache.canViewDetails ?? ssrData?.canViewDetails ?? false))
const canAccessAuditMng = ref(Boolean(settingsMemoryCache.canAccessAuditMng ?? ssrData?.canAccessAuditMng ?? false))
const settingsHash = ref(String(settingsMemoryCache.settingsHash || ssrData?.settingsHash || ''))
const securityPolicyHash = ref(String(settingsMemoryCache.securityPolicyHash || ssrData?.securityPolicyHash || ''))
const hostProfilesHash = ref(String(settingsMemoryCache.hostProfilesHash || ssrData?.hostProfilesHash || ''))
const secPolicyDirty = ref(false)
const tgDirty = ref(false)
const allowUnload = ref(false)
const healthData = ref(settingsMemoryCache.healthData || ssrData?.healthData || {})
const hostProfiles = ref(Array.isArray(settingsMemoryCache.hostProfiles) ? settingsMemoryCache.hostProfiles : [])
const currentHost = ref(settingsMemoryCache.currentHost || String(ssrData?.currentHost || ''))
const optionalModules = ref(Array.isArray(settingsMemoryCache.optionalModules) ? settingsMemoryCache.optionalModules : [])

const isSaving = ref(false)
const mainSudoOpen = ref(false)
const mainSudoError = ref('')
const isSavingLanding = ref(false)
const isClearingCache = ref(false)
const successMsg = ref('')
const errorMsg = ref('')
const savedColorTheme = ref(String(initialSettings.defaultColorTheme || 'Blue_Theme'))
const savedLandingTheme = ref(String(initialSettings.defaultLandingTheme || (landingOptions.value[0]?.key || 'login_only')))

const form = reactive({
  siteTitle: initialSettings.siteTitle ?? t('App.fallback_brand.title'),
  siteSlogan: initialSettings.siteSlogan ?? '',
  siteEmail: initialSettings.siteEmail ?? '',
  sitePhone: initialSettings.sitePhone ?? '',
  siteAddress: initialSettings.siteAddress ?? '',
  siteFooter: initialSettings.siteFooter ?? '',
  defaultEngine: initialSettings.defaultEngine ?? 'html',
  defaultLanguage: initialSettings.defaultLanguage ?? 'tr',
  defaultTheme: initialSettings.defaultTheme ?? 'light',
  defaultColorTheme: initialSettings.defaultColorTheme ?? 'Blue_Theme',
  defaultLandingTheme: initialSettings.defaultLandingTheme ?? (landingOptions.value[0]?.key || 'login_only'),
  allowEngineSwitch: initialSettings.allowEngineSwitch ?? true,
  allowLanguageSwitch: initialSettings.allowLanguageSwitch ?? true,
  allowThemeSwitch: initialSettings.allowThemeSwitch ?? true,
  supportedLanguages: Array.isArray(initialSettings.supportedLanguages) ? [...initialSettings.supportedLanguages] : ['tr', 'en', 'de'],
  supportedEngines: Array.isArray(initialSettings.supportedEngines) ? [...initialSettings.supportedEngines] : ['html', 'vue'],
  allowRegistration: initialSettings.allowRegistration ?? true,
  requireEmailActivation: initialSettings.requireEmailActivation ?? true,
  allowGoogleLogin: initialSettings.allowGoogleLogin ?? true,
  force2FA: initialSettings.force2FA ?? false,
  maintenanceMode: initialSettings.maintenanceMode ?? false
})
ensureCapabilityInvariants(form)

const baselineSnapshot = ref(serializeSettingsForm(form))
const isDirty = computed(() => serializeSettingsForm(form) !== baselineSnapshot.value)

const allowedTabs = computed(() => {
  const base = ['general', 'appearance', 'security']
  if (canViewDetails.value) {
    base.push('telegram', 'health', 'hosts', 'audit')
  }
  return base
})

const initialUrlTab = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : ''
const activeTab = ref(allowedTabs.value.includes(initialUrlTab) ? initialUrlTab : 'general')

const colorThemes = computed(() => [
  { key: 'Blue_Theme', label: t('Settings.color_theme_blue'), swatch: 'theme-swatch-blue' },
  { key: 'Aqua_Theme', label: t('Settings.color_theme_aqua'), swatch: 'theme-swatch-aqua' },
  { key: 'Purple_Theme', label: t('Settings.color_theme_purple'), swatch: 'theme-swatch-purple' },
  { key: 'Green_Theme', label: t('Settings.color_theme_green'), swatch: 'theme-swatch-green' },
  { key: 'Cyan_Theme', label: t('Settings.color_theme_cyan'), swatch: 'theme-swatch-cyan' },
  { key: 'Orange_Theme', label: t('Settings.color_theme_orange'), swatch: 'theme-swatch-orange' }
])

/**
 * Switches the active settings tab and updates the `?tab=` URL query parameter.
 *
 * @param {string} tab Settings tab key
 * @param {boolean} [pushHistory=true] Whether to push a history entry
 * @returns {void}
 */
const setTab = (tab, pushHistory = true) => {
  if (!allowedTabs.value.includes(tab)) {
    return
  }
  activeTab.value = tab
  if (pushHistory && typeof window !== 'undefined') {
    const url = new URL(window.location.href)
    url.searchParams.set('tab', tab)
    window.history.pushState({ tab }, '', url.toString())
  }
}

/**
 * Synchronizes `activeTab` when browser Back/Forward history buttons are clicked.
 *
 * @returns {void}
 */
const handlePopState = () => {
  const urlTab = new URLSearchParams(window.location.search).get('tab')
  activeTab.value = allowedTabs.value.includes(urlTab) ? urlTab : 'general'
}

/**
 * Warns before unloading the browser tab when unsaved form edits exist.
 *
 * @param {BeforeUnloadEvent} e Browser beforeunload event
 * @returns {string|undefined}
 */
const handleBeforeUnload = (e) => {
  if (!canAction.value || allowUnload.value || (!isDirty.value && !secPolicyDirty.value && !tgDirty.value)) {
    return undefined
  }
  e.preventDefault()
  e.returnValue = t('Settings.unsaved_changes_warn')
  return e.returnValue
}

/**
 * Previews the selected TailwindAdmin color palette live on `<html data-color-theme>`.
 *
 * @param {string} themeKey Color palette key
 * @returns {void}
 */
const selectColorTheme = (themeKey) => {
  if (!canAction.value || !themeKey) {
    return
  }
  form.defaultColorTheme = themeKey
  applyDocumentColorTheme(themeKey)
}

/**
 * Reverts unsaved form changes back to the last persisted server snapshot.
 *
 * @returns {void}
 */
const resetFormChanges = () => {
  if (!settingsMemoryCache.settings) {
    return
  }
  Object.assign(form, settingsMemoryCache.settings)
  ensureCapabilityInvariants(form)
  baselineSnapshot.value = serializeSettingsForm(form)
  applyDocumentColorTheme(savedColorTheme.value)
  errorMsg.value = ''
}

/**
 * Hydrates reactive form and panel state from a server settings payload without clobbering active edits.
 *
 * @param {Record<string, any>} data API settings payload
 * @param {boolean} [forceForm=false] Force overwriting dirty form state
 * @returns {void}
 */
const applySettingsPayload = (data, forceForm = false) => {
  if (typeof data?.settingsHash === 'string') {
    settingsHash.value = data.settingsHash
    settingsMemoryCache.settingsHash = data.settingsHash
  }
  if (typeof data?.securityPolicyHash === 'string') {
    securityPolicyHash.value = data.securityPolicyHash
    settingsMemoryCache.securityPolicyHash = data.securityPolicyHash
  }
  if (typeof data?.hostProfilesHash === 'string') {
    hostProfilesHash.value = data.hostProfilesHash
    settingsMemoryCache.hostProfilesHash = data.hostProfilesHash
  }
  if (data?.settings) {
    settingsMemoryCache.settings = { ...data.settings }
    settingsMemoryCache.hydrated = true
    savedColorTheme.value = String(data.settings.defaultColorTheme || savedColorTheme.value)
    savedLandingTheme.value = String(data.settings.defaultLandingTheme || savedLandingTheme.value)
    if (forceForm || !isDirty.value) {
      Object.assign(form, data.settings)
      ensureCapabilityInvariants(form)
      baselineSnapshot.value = serializeSettingsForm(form)
    }
  }
  if (Array.isArray(data?.landingOptions) && data.landingOptions.length) {
    landingOptions.value = data.landingOptions
    settingsMemoryCache.landingOptions = [...data.landingOptions]
  }
  if (Array.isArray(data?.availableLanguages) && data.availableLanguages.length) {
    availableLanguages.value = data.availableLanguages
    settingsMemoryCache.availableLanguages = [...data.availableLanguages]
  }
  if (data?.securityPolicy && typeof data.securityPolicy === 'object') {
    securityPolicy.value = { ...data.securityPolicy }
    settingsMemoryCache.securityPolicy = { ...data.securityPolicy }
  }
  if (data?.coreSecuritySummary && typeof data.coreSecuritySummary === 'object') {
    coreSecuritySummary.value = { ...data.coreSecuritySummary }
    settingsMemoryCache.coreSecuritySummary = { ...data.coreSecuritySummary }
  }
  if (data?.tgConfig && typeof data.tgConfig === 'object') {
    tgConfig.value = { ...data.tgConfig }
    settingsMemoryCache.tgConfig = { ...data.tgConfig }
  }
  if (Array.isArray(data?.tgEventGroups)) {
    tgEventGroups.value = [...data.tgEventGroups]
    settingsMemoryCache.tgEventGroups = [...data.tgEventGroups]
  }
  if (data?.integrationStatus && typeof data.integrationStatus === 'object') {
    integrationStatus.value = { ...data.integrationStatus }
    settingsMemoryCache.integrationStatus = { ...data.integrationStatus }
  }
  if (typeof data?.isSuperadmin === 'boolean') {
    isSuperadmin.value = data.isSuperadmin
    settingsMemoryCache.isSuperadmin = data.isSuperadmin
  }
  if (typeof data?.canAction === 'boolean') {
    canAction.value = data.canAction
    settingsMemoryCache.canAction = data.canAction
  }
  if (typeof data?.canViewDetails === 'boolean') {
    canViewDetails.value = data.canViewDetails
    settingsMemoryCache.canViewDetails = data.canViewDetails
    if (!allowedTabs.value.includes(activeTab.value)) {
      activeTab.value = 'general'
    }
  }
  if (typeof data?.canAccessAuditMng === 'boolean') {
    canAccessAuditMng.value = data.canAccessAuditMng
    settingsMemoryCache.canAccessAuditMng = data.canAccessAuditMng
  }
  if (Array.isArray(data?.auditHistory)) {
    auditHistory.value = data.auditHistory
    settingsMemoryCache.auditHistory = [...data.auditHistory]
  }
  if (data?.healthData) {
    healthData.value = data.healthData
    settingsMemoryCache.healthData = { ...data.healthData }
  }
  if (Array.isArray(data?.hostProfiles)) {
    hostProfiles.value = normalizeProfilesForUi(data.hostProfiles)
    settingsMemoryCache.hostProfiles = [...hostProfiles.value]
  }
  if (typeof data?.currentHost === 'string') {
    currentHost.value = data.currentHost
    settingsMemoryCache.currentHost = data.currentHost
  }
  if (Array.isArray(data?.optionalModules)) {
    optionalModules.value = data.optionalModules
    settingsMemoryCache.optionalModules = [...data.optionalModules]
  }
}

/**
 * Revalidates global site settings in the background from the JSON API.
 *
 * @returns {Promise<void>}
 */
const fetchSettings = async () => {
  try {
    const { data } = await settingsHttp.get(SETTINGS_API.apiGet)
    if (data && data.success) {
      applySettingsPayload(data, false)
    }
  } catch (err) {
    // Background revalidation error ignored safely
  }
}

/**
 * Clears application caches via POST request with double-click lock.
 *
 * @returns {Promise<void>}
 */
const clearSystemCache = async () => {
  if (!canAction.value || isClearingCache.value) {
    return
  }
  isClearingCache.value = true
  successMsg.value = ''
  errorMsg.value = ''
  try {
    const { data } = await settingsHttp.post(SETTINGS_API.clearCache, {})
    if (data && data.success) {
      successMsg.value = data.message || t('Settings.cache_cleared_msg')
      applySettingsPayload(data, false)
      setTimeout(() => {
        successMsg.value = ''
      }, 4000)
    } else {
      errorMsg.value = data?.message || t('Settings.conn_error')
    }
  } catch (err) {
    errorMsg.value = err?.response?.data?.message || t('Settings.conn_error')
  } finally {
    isClearingCache.value = false
  }
}

/**
 * Saves the selected public landing theme key via POST and rolls back on failure.
 *
 * @param {string} themeKey Target landing theme key
 * @returns {Promise<void>}
 */
const saveLandingTheme = async (themeKey) => {
  if (!canAction.value || !themeKey || isSavingLanding.value) {
    return
  }
  const previousLanding = savedLandingTheme.value
  form.defaultLandingTheme = themeKey
  isSavingLanding.value = true
  successMsg.value = ''
  errorMsg.value = ''
  try {
    const { data } = await settingsHttp.post(SETTINGS_API.setLanding, { theme: themeKey })
    if (data?.auditHistory) {
      auditHistory.value = data.auditHistory
      settingsMemoryCache.auditHistory = [...data.auditHistory]
    }
    if (data?.success) {
      savedLandingTheme.value = themeKey
      if (typeof data.settingsHash === 'string') {
        settingsHash.value = data.settingsHash
        settingsMemoryCache.settingsHash = data.settingsHash
      }
      if (settingsMemoryCache.settings) {
        settingsMemoryCache.settings.defaultLandingTheme = themeKey
      }
      baselineSnapshot.value = serializeSettingsForm(form)
      const msg = data.message || t('Settings.landing_updated')
      successMsg.value = msg
      setTimeout(() => {
        if (successMsg.value === msg) {
          successMsg.value = ''
        }
      }, 4000)
    } else {
      form.defaultLandingTheme = previousLanding
      errorMsg.value = data?.message || t('Settings.conn_error')
    }
  } catch (err) {
    form.defaultLandingTheme = previousLanding
    errorMsg.value = err?.response?.data?.message || t('Settings.conn_error')
  } finally {
    isSavingLanding.value = false
  }
}

/**
 * Submits core site settings via POST and broadcasts `site-settings-updated` on success.
 *
 * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
 * @returns {Promise<void>}
 */
const saveSettings = async (inlinePwd = '') => {
  if (!canAction.value || isSaving.value) {
    return
  }
  ensureCapabilityInvariants(form)
  isSaving.value = true
  successMsg.value = ''
  errorMsg.value = ''
  mainSudoError.value = ''
  try {
    const payload = {
      ...form,
      expected_snapshot_hash: settingsHash.value || ''
    }
    if (inlinePwd) {
      payload.sudo_password = inlinePwd
    }
    const { data } = await settingsHttp.post(SETTINGS_API.apiSave, payload)
    if (data && data.success) {
      mainSudoOpen.value = false
      mainSudoError.value = ''
      successMsg.value = data.message || t('Settings.saved_success')
      applySettingsPayload(data, true)
      if (data.settings && window.__SITE_SETTINGS__) {
        Object.assign(window.__SITE_SETTINGS__, {
          siteTitle: data.settings.siteTitle,
          siteFooter: data.settings.siteFooter,
          defaultTheme: data.settings.defaultTheme,
          defaultLanguage: data.settings.defaultLanguage,
          colorTheme: data.settings.defaultColorTheme || 'Blue_Theme',
          allowEngineSwitch: data.settings.allowEngineSwitch,
          allowLanguageSwitch: data.settings.allowLanguageSwitch,
          allowThemeSwitch: data.settings.allowThemeSwitch,
          supportedLanguages: data.settings.supportedLanguages,
          supportedEngines: data.settings.supportedEngines
        })
        applyDocumentColorTheme(data.settings.defaultColorTheme || 'Blue_Theme')
        window.dispatchEvent(new CustomEvent('site-settings-updated', {
          detail: { ...data.settings, colorTheme: data.settings.defaultColorTheme || 'Blue_Theme' }
        }))
      }
      window.scrollTo({ top: 0, behavior: 'smooth' })
      if (data.requireReload) {
        setTimeout(() => {
          allowUnload.value = true
          navigateTo(`${SETTINGS_API.index}?tab=${encodeURIComponent(activeTab.value)}`)
        }, 600)
      } else {
        setTimeout(() => {
          successMsg.value = ''
        }, 4000)
      }
    } else {
      errorMsg.value = data?.message || t('Settings.conn_error')
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  } catch (err) {
    const status = err?.response?.status
    const resData = err?.response?.data || {}
    if (status === 428 || resData.sudoRequired) {
      if (mainSudoOpen.value) {
        mainSudoError.value = resData.message || t('App.sudo.required')
      } else {
        mainSudoError.value = ''
        mainSudoOpen.value = true
      }
      return
    }
    if (status === 409 && resData.settings) {
      applySettingsPayload(resData, true)
    }
    errorMsg.value = resData.message || t('Settings.conn_error')
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    isSaving.value = false
  }
}

/**
 * Replays `saveSettings` with the confirmed Sudo Mode password.
 *
 * @param {string} password Entered current password
 * @returns {void}
 */
const handleMainSudoConfirm = (password) => {
  saveSettings(password)
}

onMounted(() => {
  window.addEventListener('popstate', handlePopState)
  window.addEventListener('beforeunload', handleBeforeUnload)
  fetchSettings()
})

onBeforeUnmount(() => {
  window.removeEventListener('popstate', handlePopState)
  window.removeEventListener('beforeunload', handleBeforeUnload)
  if (isDirty.value && form.defaultColorTheme !== savedColorTheme.value) {
    applyDocumentColorTheme(savedColorTheme.value)
  }
})
</script>

<template>
  <div class="py-4 space-y-6 font-sans text-ld select-text">
    <div v-if="successMsg" class="alert-success">
      <i class="pi pi-check-circle text-success text-base shrink-0 mt-0.5"></i>
      <span class="font-semibold">{{ successMsg }}</span>
    </div>
    <div v-if="errorMsg" class="alert-error">
      <i class="pi pi-exclamation-circle text-error text-base shrink-0 mt-0.5"></i>
      <span class="font-semibold">{{ errorMsg }}</span>
    </div>

    <PageBreadcrumb icon="pi pi-sliders-h" :pageTitle="t('Settings.title')" :items="[{ title: t('Settings.breadcrumb_home'), url: '/dashboard' }, { title: t('Settings.breadcrumb_parent') }, { title: t('Settings.title') }]">
      <template #actions>
        <div class="flex items-center gap-2">
          <span v-if="!canAction" class="badge-warning inline-flex items-center gap-1.5"><i class="pi pi-lock text-xs"></i><span>{{ t('Settings.readonly_badge') }}</span></span>
          <span class="badge-success rounded-full"><span class="w-2 h-2 rounded-full bg-success animate-pulse"></span>{{ t('Settings.core_active_badge') }}</span>
        </div>
      </template>
    </PageBreadcrumb>

    <div v-if="!canAction" class="alert-info text-xs">
      <i class="pi pi-info-circle text-info text-base shrink-0 mt-0.5"></i>
      <div>
        <strong class="block font-semibold text-ld">{{ t('Settings.readonly_notice_title') }}</strong>
        <span class="text-muted">{{ t('Settings.readonly_notice_desc') }}</span>
      </div>
    </div>

    <nav class="tab-bar" role="tablist">
      <button type="button" role="tab" :aria-selected="activeTab === 'general' ? 'true' : 'false'" @click="setTab('general')" :class="activeTab === 'general' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-globe text-xs"></i><span>{{ t('Settings.tab_general') }}</span></button>
      <button type="button" role="tab" :aria-selected="activeTab === 'appearance' ? 'true' : 'false'" @click="setTab('appearance')" :class="activeTab === 'appearance' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-palette text-xs"></i><span>{{ t('Settings.tab_appearance') }}</span></button>
      <button type="button" role="tab" :aria-selected="activeTab === 'security' ? 'true' : 'false'" @click="setTab('security')" :class="activeTab === 'security' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-shield text-xs"></i><span>{{ t('Settings.tab_security') }}</span></button>
      <button v-if="canViewDetails" type="button" role="tab" :aria-selected="activeTab === 'telegram' ? 'true' : 'false'" @click="setTab('telegram')" :class="activeTab === 'telegram' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-send text-xs"></i><span>{{ t('Settings.tab_telegram') }}</span><span :class="tgConfig.enabled ? 'badge-success' : 'badge-neutral'">{{ tgConfig.enabled ? t('Settings.telegram.badge_on') : t('Settings.telegram.badge_off') }}</span></button>
      <button v-if="canViewDetails" type="button" role="tab" :aria-selected="activeTab === 'health' ? 'true' : 'false'" @click="setTab('health')" :class="activeTab === 'health' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-heart-fill text-xs"></i><span>{{ t('Settings.tab_health') }}</span></button>
      <button v-if="canViewDetails" type="button" role="tab" :aria-selected="activeTab === 'hosts' ? 'true' : 'false'" @click="setTab('hosts')" :class="activeTab === 'hosts' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-sitemap text-xs"></i><span>{{ t('Settings.tab_hosts') }}</span></button>
      <button v-if="canViewDetails" type="button" role="tab" :aria-selected="activeTab === 'audit' ? 'true' : 'false'" @click="setTab('audit')" :class="activeTab === 'audit' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-history text-xs"></i><span>{{ t('Settings.tab_audit') }}</span></button>
    </nav>

    <form @submit.prevent="saveSettings">
      <div v-show="activeTab === 'general'" class="space-y-6">
        <div class="card card-body p-6 space-y-6">
          <div class="flex items-center gap-3 pb-4 border-b border-ld">
            <div class="section-icon-box"><i class="pi pi-building text-base"></i></div>
            <div>
              <h2 class="text-sm font-bold text-ld">{{ t('Settings.general_title') }}</h2>
              <p class="text-xs text-muted mt-0.5">{{ t('Settings.general_subtitle') }}</p>
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="space-y-1.5">
              <label class="form-label mb-0">{{ t('Settings.lbl_site_title') }} <span class="text-error">*</span></label>
              <input type="text" v-model="form.siteTitle" :disabled="!canAction" required minlength="2" maxlength="120" class="form-control text-xs disabled:opacity-70" :placeholder="t('App.fallback_brand.title')" />
            </div>
            <div class="space-y-1.5">
              <label class="form-label mb-0">{{ t('Settings.lbl_site_email') }}</label>
              <input type="email" v-model="form.siteEmail" :disabled="!canAction" maxlength="150" class="form-control text-xs disabled:opacity-70" :placeholder="t('Settings.ph_site_email')" />
              <p class="text-xs text-muted">{{ t('Settings.hint_site_email') }}</p>
            </div>
            <div class="space-y-1.5 md:col-span-2">
              <label class="form-label mb-0">{{ t('Settings.lbl_site_slogan') }}</label>
              <input type="text" v-model="form.siteSlogan" :disabled="!canAction" maxlength="255" class="form-control text-xs disabled:opacity-70" />
            </div>
            <div class="space-y-1.5">
              <label class="form-label mb-0">{{ t('Settings.lbl_site_phone') }}</label>
              <input type="text" v-model="form.sitePhone" :disabled="!canAction" maxlength="40" inputmode="tel" class="form-control text-xs disabled:opacity-70" :placeholder="t('Settings.ph_site_phone')" />
            </div>
            <div class="space-y-1.5">
              <label class="form-label mb-0">{{ t('Settings.lbl_site_address') }}</label>
              <input type="text" v-model="form.siteAddress" :disabled="!canAction" maxlength="255" class="form-control text-xs disabled:opacity-70" />
            </div>
            <div class="space-y-1.5 md:col-span-2">
              <label class="form-label mb-0">{{ t('Settings.lbl_site_footer') }}</label>
              <input type="text" v-model="form.siteFooter" :disabled="!canAction" maxlength="255" class="form-control text-xs disabled:opacity-70" />
            </div>
          </div>
        </div>
        <SiteSettingsSetupGuideCard v-if="canViewDetails" mode="smtp" :status="integrationStatus" />
      </div>

      <SiteSettingsAppearancePanel
        v-show="activeTab === 'appearance'"
        :form="form"
        :available-languages="availableLanguages"
        :landing-options="landingOptions"
        :color-themes="colorThemes"
        :can-action="canAction"
        :is-saving-landing="isSavingLanding"
        @select-color-theme="selectColorTheme"
        @save-landing-theme="saveLandingTheme"
        @ensure-invariants="ensureCapabilityInvariants(form)"
      />

      <div v-show="activeTab === 'security'" class="space-y-6">
        <div class="card card-body p-6 space-y-6">
          <div class="flex items-center gap-3 pb-4 border-b border-ld">
            <div class="section-icon-box-error"><i class="pi pi-shield text-base"></i></div>
            <div>
              <h2 class="text-sm font-bold text-ld">{{ t('Settings.sec_title') }}</h2>
              <p class="text-xs text-muted mt-0.5">{{ t('Settings.sec_subtitle') }}</p>
            </div>
          </div>
          <div class="space-y-4 divide-y divide-border dark:divide-darkborder">
            <div class="pt-4 first:pt-0 flex items-center justify-between gap-4">
              <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (form.allowRegistration = !form.allowRegistration)">
                <span class="text-xs font-bold text-ld block">{{ t('Settings.reg_title') }}</span>
                <p class="text-xs text-muted">{{ t('Settings.reg_desc') }}</p>
              </div>
              <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.allowRegistration = !form.allowRegistration)">
                <button type="button" :disabled="!canAction" :aria-label="t('Settings.reg_title')" :aria-pressed="form.allowRegistration ? 'true' : 'false'" :class="form.allowRegistration ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="form.allowRegistration ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
                <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.allowRegistration ? 'text-primary' : 'text-muted'">{{ form.allowRegistration ? t('Settings.yes') : t('Settings.no') }}</span>
              </div>
            </div>

            <div class="pt-4 flex items-center justify-between gap-4">
              <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (form.requireEmailActivation = !form.requireEmailActivation)">
                <span class="text-xs font-bold text-ld block">{{ t('Settings.email_act_title') }}</span>
                <p class="text-xs text-muted">{{ t('Settings.email_act_desc') }}</p>
              </div>
              <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.requireEmailActivation = !form.requireEmailActivation)">
                <button type="button" :disabled="!canAction" :aria-label="t('Settings.email_act_title')" :aria-pressed="form.requireEmailActivation ? 'true' : 'false'" :class="form.requireEmailActivation ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="form.requireEmailActivation ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
                <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.requireEmailActivation ? 'text-primary' : 'text-muted'">{{ form.requireEmailActivation ? t('Settings.yes') : t('Settings.no') }}</span>
              </div>
            </div>

            <div class="pt-4 first:pt-0 flex items-center justify-between gap-4">
              <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (form.allowGoogleLogin = !form.allowGoogleLogin)">
                <span class="text-xs font-bold text-ld block">{{ t('Settings.google_login_title') }}</span>
                <p class="text-xs text-muted">{{ t('Settings.google_login_desc') }}</p>
              </div>
              <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.allowGoogleLogin = !form.allowGoogleLogin)">
                <button type="button" :disabled="!canAction" :aria-label="t('Settings.google_login_title')" :aria-pressed="form.allowGoogleLogin ? 'true' : 'false'" :class="form.allowGoogleLogin ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="form.allowGoogleLogin ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
                <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.allowGoogleLogin ? 'text-primary' : 'text-muted'">{{ form.allowGoogleLogin ? t('Settings.yes') : t('Settings.no') }}</span>
              </div>
            </div>
            <div class="pt-4 flex items-center justify-between gap-4">
              <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (form.force2FA = !form.force2FA)">
                <span class="text-xs font-bold text-ld block">{{ t('Settings.twofa_title') }}</span>
                <p class="text-xs text-muted">{{ t('Settings.twofa_desc') }}</p>
              </div>
              <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.force2FA = !form.force2FA)">
                <button type="button" :disabled="!canAction" :aria-label="t('Settings.twofa_title')" :aria-pressed="form.force2FA ? 'true' : 'false'" :class="form.force2FA ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="form.force2FA ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
                <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.force2FA ? 'text-primary' : 'text-muted'">{{ form.force2FA ? t('Settings.yes') : t('Settings.no') }}</span>
              </div>
            </div>
            <div class="pt-4 flex items-center justify-between gap-4">
              <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (form.maintenanceMode = !form.maintenanceMode)">
                <span class="text-xs font-bold text-ld block">{{ t('Settings.maint_title') }}</span>
                <p class="text-xs text-muted">{{ t('Settings.maint_desc') }}</p>
              </div>
              <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.maintenanceMode = !form.maintenanceMode)">
                <button type="button" :disabled="!canAction" :aria-label="t('Settings.maint_title')" :aria-pressed="form.maintenanceMode ? 'true' : 'false'" :class="form.maintenanceMode ? 'bg-error' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="form.maintenanceMode ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
                <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.maintenanceMode ? 'text-erroremphasis dark:text-error' : 'text-muted'">{{ form.maintenanceMode ? t('Settings.yes') : t('Settings.no') }}</span>
              </div>
            </div>
          </div>
        </div>
        <SiteSettingsSetupGuideCard v-if="canViewDetails" mode="google" :status="integrationStatus" />
      </div>

      <SiteSettingsHealthPanel v-if="canViewDetails" v-show="activeTab === 'health'" :health-data="healthData" :is-clearing-cache="isClearingCache" :can-action="canAction" @clear-cache="clearSystemCache" />

      <div v-show="canAction && ['general', 'appearance', 'security'].includes(activeTab)" class="form-actions pt-6">
        <button v-if="isDirty" type="button" @click="resetFormChanges" class="btn-outline text-xs font-semibold">
          <i class="pi pi-undo text-xs"></i>
          <span>{{ t('Settings.btn_reset') }}</span>
        </button>
        <a v-else :href="withAppBasePath('/dashboard')" @click.prevent="navigateTo('/dashboard')" class="btn-outline text-xs font-semibold">
          <i class="pi pi-arrow-left text-xs"></i>
          <span>{{ t('Settings.cancel_btn') }}</span>
        </a>
        <button type="submit" :disabled="isSaving" class="btn text-xs font-semibold cursor-pointer disabled:opacity-50">
          <i v-if="isSaving" class="pi pi-spin pi-spinner text-xs"></i>
          <i v-else class="pi pi-check text-xs"></i>
          <span>{{ isSaving ? t('Settings.saving_btn') : t('Settings.save_btn') }}</span>
        </button>
      </div>
    </form>

    <SiteSettingsSecurityPolicyPanel v-if="canViewDetails" v-show="activeTab === 'security'" :policy="securityPolicy" :policy-hash="securityPolicyHash" :core-summary="coreSecuritySummary" :is-superadmin="isSuperadmin" :can-action="canAction" :can-access-audit-mng="canAccessAuditMng" @saved="applySettingsPayload($event, false)" @dirty-change="secPolicyDirty = $event" />
    <SiteSettingsTelegramPanel v-if="canViewDetails" v-show="activeTab === 'telegram'" :initial-config="tgConfig" :event-groups="tgEventGroups" :can-action="canAction" @updated="applySettingsPayload($event, false)" @dirty-change="tgDirty = $event" />
    <SiteSettingsHostProfilesPanel v-if="canViewDetails" v-show="activeTab === 'hosts'" v-model:profiles="hostProfiles" :host-profiles-hash="hostProfilesHash" :current-host="currentHost" :landing-options="landingOptions" :color-themes="colorThemes" :optional-modules="optionalModules" :can-action="canAction" :is-superadmin="isSuperadmin" @saved="applySettingsPayload($event, false)" />
    <SiteSettingsAuditPanel v-if="canViewDetails" v-show="activeTab === 'audit'" :audit-history="auditHistory" />
    <SudoConfirmModal v-model:is-open="mainSudoOpen" :loading="isSaving" :error="mainSudoError" input-id="vue-settings-main-sudo-pwd" @confirm="handleMainSudoConfirm" />
  </div>
</template>
