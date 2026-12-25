/**
 * SettingsMng Shared Cache, Snapshot & Host UI Helpers (`settingsHelpers.js`)
 *
 * Encapsulates module memory caching, SSR payload hydration, invariant enforcement,
 * dirty-state serialization, and host-profile normalization so Vue panels stay focused
 * and well below the `< 700`-line readability threshold.
 */

/**
 * In-memory cache backing 0ms Vue 3 MPA hydration for the settings view.
 *
 * @type {Record<string, any>}
 */
export const settingsMemoryCache = {
  hydrated: false,
  settings: null,
  settingsHash: '',
  securityPolicyHash: '',
  hostProfilesHash: '',
  landingOptions: null,
  availableLanguages: null,
  securityPolicy: null,
  coreSecuritySummary: null,
  tgConfig: null,
  tgEventGroups: [],
  integrationStatus: null,
  isSuperadmin: false,
  canAction: false,
  canViewDetails: false,
  canAccessAuditMng: false,
  auditHistory: [],
  healthData: null,
  hostProfiles: [],
  currentHost: '',
  optionalModules: []
}

/**
 * Applies the specified TailwindAdmin palette key to `<html data-color-theme>`.
 *
 * @param {string} colorKey Official TailwindAdmin palette key
 * @returns {void}
 */
export function applyDocumentColorTheme(colorKey) {
  if (typeof document !== 'undefined' && colorKey) {
    document.documentElement.setAttribute('data-color-theme', String(colorKey))
  }
}

/**
 * Ensures `defaultEngine` is in `supportedEngines` and `defaultLanguage` is in `supportedLanguages`.
 *
 * @param {Record<string, any>} form Reactive settings form object
 * @returns {void}
 */
export function ensureCapabilityInvariants(form) {
  if (!form || typeof form !== 'object') {
    return
  }
  const engines = Array.isArray(form.supportedEngines) ? [...form.supportedEngines] : []
  if (form.defaultEngine && !engines.includes(form.defaultEngine)) {
    engines.unshift(form.defaultEngine)
    form.supportedEngines = engines
  }
  const langs = Array.isArray(form.supportedLanguages) ? [...form.supportedLanguages] : []
  if (form.defaultLanguage && !langs.includes(form.defaultLanguage)) {
    langs.unshift(form.defaultLanguage)
    form.supportedLanguages = langs
  }
}

/**
 * Produces a deterministic snapshot string of core settings form values for dirty checking.
 *
 * @param {Record<string, any>} form Reactive settings form object
 * @returns {string} Serialized snapshot
 */
export function serializeSettingsForm(form) {
  if (!form || typeof form !== 'object') {
    return ''
  }
  const sortedLangs = Array.isArray(form.supportedLanguages) ? [...form.supportedLanguages].sort() : []
  const sortedEngines = Array.isArray(form.supportedEngines) ? [...form.supportedEngines].sort() : []
  return JSON.stringify({
    siteTitle: String(form.siteTitle || ''),
    siteSlogan: String(form.siteSlogan || ''),
    siteEmail: String(form.siteEmail || ''),
    sitePhone: String(form.sitePhone || ''),
    siteAddress: String(form.siteAddress || ''),
    siteFooter: String(form.siteFooter || ''),
    defaultEngine: String(form.defaultEngine || 'html'),
    defaultLanguage: String(form.defaultLanguage || 'tr'),
    defaultTheme: String(form.defaultTheme || 'light'),
    defaultColorTheme: String(form.defaultColorTheme || 'Blue_Theme'),
    defaultLandingTheme: String(form.defaultLandingTheme || ''),
    allowEngineSwitch: Boolean(form.allowEngineSwitch),
    allowLanguageSwitch: Boolean(form.allowLanguageSwitch),
    allowThemeSwitch: Boolean(form.allowThemeSwitch),
    supportedLanguages: sortedLangs,
    supportedEngines: sortedEngines,
    allowRegistration: Boolean(form.allowRegistration),
    requireEmailActivation: Boolean(form.requireEmailActivation),
    allowGoogleLogin: Boolean(form.allowGoogleLogin),
    force2FA: Boolean(form.force2FA),
    maintenanceMode: Boolean(form.maintenanceMode)
  })
}

/**
 * Normalizes server host profiles for the reactive Vue editor panel.
 *
 * @param {Array<Record<string, any>>} rawProfiles Server host profile items
 * @returns {Array<Record<string, any>>}
 */
export function normalizeProfilesForUi(rawProfiles) {
  return (Array.isArray(rawProfiles) ? rawProfiles : []).map((item, idx) => {
    const mods = Array.isArray(item.allowedModules) ? [...item.allowedModules] : ['*']
    return {
      id: item.id || 'host_' + idx,
      label: item.label || '',
      hosts: Array.isArray(item.hosts) ? [...item.hosts] : [],
      hostsText: Array.isArray(item.hosts) ? item.hosts.join(', ') : '',
      landingTheme: item.landingTheme || '',
      colorTheme: item.colorTheme || '',
      siteTitle: item.siteTitle || '',
      allowAdmin: item.allowAdmin !== false,
      allModules: mods.includes('*'),
      allowedModules: mods
    }
  })
}

/**
 * Extracts normalized hostnames array from a profile row.
 *
 * @param {Record<string, any>} prof Host profile item
 * @returns {Array<string>}
 */
export function extractProfileHosts(prof) {
  if (Array.isArray(prof?.hosts)) {
    return prof.hosts
  }
  return String(prof?.hostsText || '').split(/[\s,;]+/).map((s) => s.trim().toLowerCase()).filter(Boolean)
}

/**
 * Splits a raw domain input string into lowercase deduplicated domain tokens.
 *
 * @param {string} rawInput Raw chip input value
 * @returns {Array<string>}
 */
export function parseHostTokens(rawInput) {
  return String(rawInput || '').split(/[\s,;]+/).map((s) => s.trim().toLowerCase()).filter(Boolean)
}

/**
 * Checks whether a hostname already belongs to any configured profile row.
 *
 * @param {string} host Target hostname
 * @param {Array<Record<string, any>>} profiles Host profiles list
 * @returns {boolean}
 */
export function isHostCoveredByProfiles(host, profiles) {
  const target = String(host || '').trim().toLowerCase()
  if (!target) {
    return false
  }
  return (Array.isArray(profiles) ? profiles : []).some((p) => extractProfileHosts(p).includes(target))
}

/**
 * Creates quick-preset subdomain suggestions derived from the current request hostname.
 *
 * @param {string} currentHost Active hostname
 * @param {Array<string>} existingHosts Already added chips
 * @returns {Array<string>}
 */
export function buildQuickPresetHosts(currentHost, existingHosts) {
  const raw = String(currentHost || '').trim().toLowerCase()
  if (!raw || raw === 'localhost' || /^\d+\.\d+\.\d+\.\d+$/.test(raw)) {
    return []
  }
  const root = raw.startsWith('www.') ? raw.slice(4) : raw
  const taken = Array.isArray(existingHosts) ? existingHosts : []
  return [`portal.${root}`, `admin.${root}`, `www.${root}`].filter((c) => !taken.includes(c))
}

/**
 * Builds an empty or pre-filled host profile draft object.
 *
 * @param {string} [currentHost=''] Optional current hostname for main-domain preset
 * @param {boolean} [isMain=false] Whether to prefill main domain defaults
 * @returns {Record<string, any>}
 */
export function createHostDraft(currentHost = '', isMain = false) {
  if (!isMain) {
    return {
      id: 'host_' + Date.now(),
      label: '',
      hosts: [],
      landingTheme: '',
      colorTheme: '',
      siteTitle: '',
      allowAdmin: false,
      allModules: true,
      allowedModules: ['*']
    }
  }
  const h = String(currentHost || '').trim().toLowerCase()
  const isLocal = !h || h === 'localhost' || /^\d+\.\d+\.\d+\.\d+$/.test(h)
  let hosts = [h]
  if (isLocal) {
    hosts = [h || 'localhost']
  } else if (!h.startsWith('www.')) {
    hosts = [h, `www.${h}`]
  }
  return {
    id: 'host_main_' + Date.now(),
    label: h || 'Main Domain',
    hosts,
    landingTheme: '',
    colorTheme: '',
    siteTitle: '',
    allowAdmin: true,
    allModules: true,
    allowedModules: ['*']
  }
}

/**
 * Builds an editable host draft object from an existing saved host profile row.
 *
 * @param {Record<string, any>} src Source host profile row
 * @param {number} idx Zero-based index fallback
 * @returns {Record<string, any>}
 */
export function buildEditHostDraft(src, idx) {
  const mods = Array.isArray(src?.allowedModules) ? [...src.allowedModules] : ['*']
  return {
    id: src?.id || ('host_' + idx),
    label: src?.label || '',
    hosts: [...extractProfileHosts(src)],
    landingTheme: src?.landingTheme || '',
    colorTheme: src?.colorTheme || '',
    siteTitle: src?.siteTitle || '',
    allowAdmin: Boolean(src?.allowAdmin),
    allModules: mods.includes('*'),
    allowedModules: mods
  }
}

/**
 * Builds the modal submission entry from current draft values.
 *
 * @param {Record<string, any>} draft Current draft state
 * @returns {Record<string, any>}
 */
export function buildHostEntryFromDraft(draft) {
  return {
    id: draft.id || ('host_' + Date.now()),
    label: String(draft.label || '').trim() || (draft.hosts[0] || ''),
    hosts: [...draft.hosts],
    landingTheme: draft.landingTheme || '',
    colorTheme: draft.colorTheme || '',
    siteTitle: draft.siteTitle || '',
    allowAdmin: Boolean(draft.allowAdmin),
    allModules: Boolean(draft.allModules),
    allowedModules: draft.allModules ? ['*'] : [...draft.allowedModules]
  }
}

/**
 * Serializes UI host profiles into the server API payload structure.
 *
 * @param {Array<Record<string, any>>} candidateList Candidate UI profiles
 * @returns {Array<Record<string, any>>}
 */
export function serializeProfilesPayload(candidateList) {
  return (Array.isArray(candidateList) ? candidateList : []).map((p) => ({
    id: p.id,
    label: p.label || '',
    hosts: extractProfileHosts(p),
    landingTheme: p.landingTheme || '',
    colorTheme: p.colorTheme || '',
    siteTitle: p.siteTitle || '',
    allowAdmin: Boolean(p.allowAdmin),
    allowedModules: p.allModules ? ['*'] : (Array.isArray(p.allowedModules) ? p.allowedModules : [])
  }))
}

/**
 * Hydrates `settingsMemoryCache` once from `window.vueData` and clears the consumed SSR global.
 *
 * @returns {Record<string, any>|null} Consumed SSR payload if present
 */
export function hydrateSettingsMemoryCacheFromSsr() {
  if (typeof window === 'undefined') {
    return null
  }
  const ssrData = window.vueModule === 'settings' && window.vueData ? window.vueData : null
  if (ssrData && ssrData.settings && !settingsMemoryCache.hydrated) {
    settingsMemoryCache.hydrated = true
    settingsMemoryCache.settings = { ...ssrData.settings }
    settingsMemoryCache.settingsHash = String(ssrData.settingsHash || '')
    settingsMemoryCache.securityPolicyHash = String(ssrData.securityPolicyHash || '')
    settingsMemoryCache.hostProfilesHash = String(ssrData.hostProfilesHash || '')
    settingsMemoryCache.landingOptions = Array.isArray(ssrData.landingOptions) ? [...ssrData.landingOptions] : []
    settingsMemoryCache.availableLanguages = Array.isArray(ssrData.availableLanguages) ? [...ssrData.availableLanguages] : []
    settingsMemoryCache.securityPolicy = ssrData.securityPolicy ? { ...ssrData.securityPolicy } : null
    settingsMemoryCache.coreSecuritySummary = ssrData.coreSecuritySummary ? { ...ssrData.coreSecuritySummary } : null
    settingsMemoryCache.tgConfig = ssrData.tgConfig ? { ...ssrData.tgConfig } : null
    settingsMemoryCache.tgEventGroups = Array.isArray(ssrData.tgEventGroups) ? [...ssrData.tgEventGroups] : []
    settingsMemoryCache.integrationStatus = ssrData.integrationStatus ? { ...ssrData.integrationStatus } : null
    settingsMemoryCache.isSuperadmin = Boolean(ssrData.isSuperadmin)
    settingsMemoryCache.canAction = Boolean(ssrData.canAction)
    settingsMemoryCache.canViewDetails = Boolean(ssrData.canViewDetails)
    settingsMemoryCache.canAccessAuditMng = Boolean(ssrData.canAccessAuditMng)
    settingsMemoryCache.auditHistory = Array.isArray(ssrData.auditHistory) ? [...ssrData.auditHistory] : []
    settingsMemoryCache.healthData = ssrData.healthData ? { ...ssrData.healthData } : null
    settingsMemoryCache.hostProfiles = normalizeProfilesForUi(ssrData.hostProfiles)
    settingsMemoryCache.currentHost = String(ssrData.currentHost || '')
    settingsMemoryCache.optionalModules = Array.isArray(ssrData.optionalModules) ? [...ssrData.optionalModules] : []
  }
  if (window.vueModule === 'settings' && typeof window.vueData !== 'undefined') {
    window.vueData = null
  }
  return ssrData
}
