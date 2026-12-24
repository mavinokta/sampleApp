/**
 * ============================================================================
 * ModuleMng — API Endpoints, Preset Constants & Hydration Helpers (`modulemngApi.js`)
 * ============================================================================
 * Data parity with `Views/modulemng/index.php` and `Views/modulemng/edit/index.php`.
 * ============================================================================
 */

export const MODULEMNG_API = {
  csrf: '/modulemng/csrf',
  get: '/modulemng/api',
  permissionUsers: (permission, search = '', page = 1) =>
    `/modulemng/permission-users?permission=${encodeURIComponent(permission)}&search=${encodeURIComponent(search)}&page=${encodeURIComponent(page)}`,
  revokePermissionUser: '/modulemng/revoke-permission-user',
  installModule: (key) => `/modulemng/install-module/${encodeURIComponent(key)}`,
  uninstallModule: (key) => `/modulemng/uninstall-module/${encodeURIComponent(key)}`,
  updateModule: (key) => `/modulemng/update-module/${encodeURIComponent(key)}`,
  updateModuleInfo: (key) => `/modulemng/update-module-info/${encodeURIComponent(key)}`,
  toggleModule: (key) => `/modulemng/toggle-module/${encodeURIComponent(key)}`,
  toggleFeature: (key) => `/modulemng/toggle-module-feature/${encodeURIComponent(key)}`,
  syncModule: (key) => `/modulemng/sync-module/${encodeURIComponent(key)}`,
  saveTab: (key) => `/modulemng/save-module-tab/${encodeURIComponent(key)}`
}

export const PRESET_ICONS = [
  'pi pi-box', 'pi pi-book', 'pi pi-wifi', 'pi pi-server', 'pi pi-sliders-h', 'pi pi-users',
  'pi pi-shield', 'pi pi-cog', 'pi pi-palette', 'pi pi-bars', 'pi pi-user', 'pi pi-star',
  'pi pi-database', 'pi pi-globe', 'pi pi-briefcase', 'pi pi-chart-bar'
]

export const PRESET_COLORS = [
  { val: 'brand', labelKey: 'ModuleMng.color_brand', dot: 'bg-primary' },
  { val: 'sky', labelKey: 'ModuleMng.color_sky', dot: 'bg-info' },
  { val: 'emerald', labelKey: 'ModuleMng.color_emerald', dot: 'bg-success' },
  { val: 'teal', labelKey: 'ModuleMng.color_teal', dot: 'theme-swatch-cyan' },
  { val: 'cyan', labelKey: 'ModuleMng.color_cyan', dot: 'bg-info' },
  { val: 'indigo', labelKey: 'ModuleMng.color_indigo', dot: 'bg-secondary' },
  { val: 'violet', labelKey: 'ModuleMng.color_violet', dot: 'theme-swatch-purple' },
  { val: 'purple', labelKey: 'ModuleMng.color_purple', dot: 'theme-swatch-purple' },
  { val: 'amber', labelKey: 'ModuleMng.color_amber', dot: 'bg-warning' },
  { val: 'rose', labelKey: 'ModuleMng.color_rose', dot: 'bg-error' }
]

const PREVIEW_BASE_CLS = 'px-2 py-1 rounded-md text-xs font-semibold bg-lightgray hover:bg-lightprimary dark:bg-darkgray text-ld hover:text-primary border border-ld transition'
const PREVIEW_AMBER_CLS = 'px-2 py-1 rounded-md text-xs font-mono bg-lightwarning dark:bg-darkwarning hover:opacity-90 text-warningemphasis dark:text-warning border border-warning/30 transition'

export const PREVIEW_LINKS = [
  { path: '/landing?theme=', labelKey: 'ModuleMng.preview_landing', cls: PREVIEW_BASE_CLS },
  { path: '/preview-page/login?theme=', labelKey: 'ModuleMng.preview_login', cls: PREVIEW_BASE_CLS },
  { path: '/preview-page/register?theme=', labelKey: 'ModuleMng.preview_register', cls: PREVIEW_BASE_CLS },
  { path: '/preview-page/forgot-password?theme=', labelKey: 'ModuleMng.preview_password', cls: PREVIEW_BASE_CLS },
  { path: '/preview-page/404?theme=', labelKey: 'ModuleMng.preview_404', cls: PREVIEW_AMBER_CLS },
  { path: '/preview-page/400?theme=', labelKey: 'ModuleMng.preview_400', cls: PREVIEW_AMBER_CLS },
  { path: '/preview-page/500?theme=', labelKey: 'ModuleMng.preview_500', cls: 'px-2 py-1 rounded-md text-xs font-mono bg-lighterror dark:bg-darkerror hover:opacity-90 text-erroremphasis dark:text-error border border-error/30 transition' },
  { path: '/preview-page/maintenance?theme=', labelKey: 'ModuleMng.preview_maint', cls: 'px-2 py-1 rounded-md text-xs font-mono bg-lightsecondary dark:bg-darksecondary hover:opacity-90 text-secondary border border-secondary/30 transition' }
]

export const ADDTAB_CARDS = [
  { feature: 'landing', capKey: 'hasLanding', activeKey: 'landingActive', titlesKey: '', firstKey: '', icon: 'pi pi-desktop', iconBoxCls: 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30', titleKey: 'ModuleMng.col_landing', descKey: 'ModuleMng.ui_landing_desc', targetKey: '', baseHref: '', tabHrefPfx: '', goKey: '' },
  { feature: 'dashboard', capKey: 'hasDashboardTab', activeKey: 'dashboardActive', titlesKey: 'dashboardTabTitles', firstKey: 'dashboardTabFirst', icon: 'pi pi-th-large', iconBoxCls: 'bg-lightprimary text-primary border-primary/20', titleKey: 'ModuleMng.col_dashboard_tab', descKey: 'ModuleMng.ui_dashboard_desc', targetKey: 'ModuleMng.target_dashboard', baseHref: '/dashboard', tabHrefPfx: '/dashboard?tab=', goKey: 'ModuleMng.go_to_dashboard' },
  { feature: 'profile', capKey: 'hasProfileTab', activeKey: 'profileActive', titlesKey: 'profileTabTitles', firstKey: 'profileTabFirst', icon: 'pi pi-id-card', iconBoxCls: 'bg-lightsecondary text-secondary border-secondary/30', titleKey: 'ModuleMng.col_profile_tab', descKey: 'ModuleMng.ui_profile_desc', targetKey: 'ModuleMng.target_profile', baseHref: '/profile', tabHrefPfx: '/profile?tab=', goKey: 'ModuleMng.go_to_profile' },
  { feature: 'usermng', capKey: 'hasUsermngTab', activeKey: 'usermngActive', titlesKey: 'usermngTabTitles', firstKey: 'usermngTabFirst', icon: 'pi pi-user-edit', iconBoxCls: 'bg-lightinfo dark:bg-darkinfo text-info border-info/30', titleKey: 'ModuleMng.col_usermng_tab', descKey: 'ModuleMng.ui_usermng_desc', targetKey: 'ModuleMng.target_usermng', baseHref: '/usermng', tabHrefPfx: '', goKey: 'ModuleMng.go_to_usermng' },
  { feature: 'usermenu', capKey: 'hasUsermenuTab', activeKey: 'usermenuActive', titlesKey: 'usermenuTabTitles', firstKey: '', icon: 'pi pi-bell', iconBoxCls: 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30', titleKey: 'ModuleMng.col_usermenu_tab', descKey: 'ModuleMng.ui_usermenu_desc', targetKey: 'ModuleMng.target_usermenu', baseHref: '', tabHrefPfx: '', goKey: '' },
  { feature: 'settings', capKey: 'hasSettingsTab', activeKey: 'settingsActive', titlesKey: 'settingsTabTitles', firstKey: 'settingsTabFirst', icon: 'pi pi-cog', iconBoxCls: 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border-warning/30', titleKey: 'ModuleMng.col_settings_tab', descKey: 'ModuleMng.ui_settings_desc', targetKey: 'ModuleMng.target_modulemng', baseHref: '@settings', tabHrefPfx: '', goKey: 'ModuleMng.open_settings_tab_btn' },
  { feature: 'menu', capKey: 'hasMenu', activeKey: 'menuActive', titlesKey: '', firstKey: '', icon: 'pi pi-bars', iconBoxCls: 'bg-lightsecondary text-secondary border-secondary/30', titleKey: 'ModuleMng.col_sidebar_menu', descKey: 'ModuleMng.ui_menu_desc', targetKey: '', baseHref: '/menumng', tabHrefPfx: '', goKey: 'ModuleMng.go_to_menumng' }
]

/**
 * Extracts human-readable module titles from a capability dependency list (`requires` / `requiredBy`).
 *
 * @param {Array<string|Record<string, any>>} depList Dependency items from `capabilities`
 * @returns {Array<string>} Non-empty dependency labels
 */
function formatDependencyLabels(depList) {
  if (!Array.isArray(depList)) {
    return []
  }
  const labels = []
  for (const dep of depList) {
    let label = ''
    if (dep && typeof dep === 'object') {
      label = String(dep.title || dep.name || dep.key || '').trim()
    } else if (dep !== null && dep !== undefined) {
      label = String(dep).trim()
    }
    if (label !== '') {
      labels.push(label)
    }
  }
  return labels
}

/**
 * Builds the Scope & Integration Summary badges for a module row.
 *
 * @param {Record<string, any>} mod Module descriptor object
 * @param {Function} t Translation resolver
 * @returns {Array<{ key: string, icon: string, text: string, cls: string }>} Badge list
 */
export function buildModuleScopeBadges(mod, t) {
  const caps = mod?.capabilities || {}
  const feats = mod?.features || {}
  const landingActive = feats.landingActive !== false
  const addTabCount =
    (caps.hasDashboardTab ? 1 : 0) +
    (caps.hasProfileTab ? 1 : 0) +
    (caps.hasUsermngTab ? 1 : 0) +
    (caps.hasUsermenuTab ? 1 : 0) +
    (caps.hasSettingsTab ? 1 : 0)

  const rowBadges = []
  if (caps.hasLanding) {
    rowBadges.push({
      key: 'landing',
      icon: 'pi pi-desktop',
      text: t('ModuleMng.col_landing'),
      cls: landingActive
        ? 'bg-lightsecondary text-secondary border-secondary/30'
        : 'bg-lightgray text-muted border-ld dark:bg-darkgray'
    })
  }
  if (caps.hasUserPages) {
    rowBadges.push({
      key: 'pages',
      icon: 'pi pi-compass',
      text: `${Number(caps.userPageCount || 0)} ${t('ModuleMng.page_unit')}`,
      cls: 'bg-lightprimary text-primary border-primary/20'
    })
  }
  if (addTabCount > 0) {
    rowBadges.push({
      key: 'addtab',
      icon: 'pi pi-clone',
      text: `${addTabCount} AddTab`,
      cls: 'bg-lightsecondary text-secondary border-secondary/30'
    })
  }
  if (caps.hasMenu) {
    rowBadges.push({
      key: 'menu',
      icon: 'pi pi-list',
      text: `${Number(caps.menuCount || 0)} ${t('ModuleMng.menu_unit')}`,
      cls: 'bg-lightinfo dark:bg-darkinfo text-info border-info/30'
    })
  }
  if (caps.hasPermissions) {
    rowBadges.push({
      key: 'perms',
      icon: 'pi pi-shield',
      text: `${Number(caps.permissionCount || 0)} ${t('ModuleMng.perm_unit')}`,
      cls: 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30'
    })
  }
  const reqLabels = formatDependencyLabels(caps.requires)
  if (reqLabels.length > 0) {
    rowBadges.push({
      key: 'requires',
      icon: 'pi pi-link',
      text: `${t('ModuleMng.requires_label')}: ${reqLabels.join(', ')}`,
      cls: 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border-warning/30'
    })
  }
  const reqByLabels = formatDependencyLabels(caps.requiredBy)
  if (reqByLabels.length > 0) {
    rowBadges.push({
      key: 'requiredBy',
      icon: 'pi pi-share-alt',
      text: `${t('ModuleMng.required_by_label')}: ${reqByLabels.join(', ')}`,
      cls: 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30'
    })
  }
  return rowBadges
}

/**
 * Builds the 4 metadata rows for the Database & Version Status card.
 *
 * @param {Record<string, any>} editModal Edit workspace reactive state
 * @param {Function} t Translation resolver
 * @returns {Array<{ label: string, value: string, valCls: string, rowCls: string }>} Metadata rows
 */
export function buildVersionMetaRows(editModal, t) {
  return [
    { label: t('ModuleMng.meta_module_key'), value: editModal.key, valCls: 'font-mono font-bold text-ld', rowCls: 'flex items-center justify-between py-1.5 border-b border-ld' },
    { label: t('ModuleMng.meta_folder_path'), value: `app/Modules/${editModal.name}`, valCls: 'font-mono font-semibold text-muted', rowCls: 'flex items-center justify-between py-1.5 border-b border-ld' },
    { label: t('ModuleMng.meta_db_version'), value: `v${editModal.version}`, valCls: 'px-2 py-0.5 rounded font-mono font-bold bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success', rowCls: 'flex items-center justify-between py-1.5 border-b border-ld' },
    { label: t('ModuleMng.meta_file_version'), value: `v${editModal.fileVersion}`, valCls: 'px-2 py-0.5 rounded font-mono font-bold bg-lightgray dark:bg-darkgray text-ld', rowCls: 'flex items-center justify-between py-1.5' }
  ]
}

/**
 * Builds the 4 sub-tab filter buttons (`core`, `active`, `passive`, `uninstalled`).
 *
 * @param {{ core: number, active: number, passive: number, uninstalled: number }} counts Sub-tab counts
 * @param {Function} t Translation resolver
 * @returns {Array<Record<string, any>>} Sub-tab button configurations
 */
export function buildSubTabDefinitions(counts, t) {
  return [
    { id: 'core', label: t('ModuleMng.subtab_core'), icon: 'pi pi-lock text-xs', dotCls: '', count: counts.core, activeCls: 'tab-item-active', badgeCls: 'bg-lightprimary text-primary' },
    { id: 'active', label: t('ModuleMng.subtab_active'), icon: '', dotCls: 'w-2 h-2 rounded-full bg-success', count: counts.active, activeCls: 'tab-item-active', badgeCls: 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' },
    { id: 'passive', label: t('ModuleMng.subtab_passive'), icon: '', dotCls: 'w-2 h-2 rounded-full bg-darklink', count: counts.passive, activeCls: 'tab-item-active', badgeCls: 'bg-lightgray dark:bg-darkgray text-ld' },
    { id: 'uninstalled', label: t('ModuleMng.subtab_uninstalled'), icon: 'pi pi-download text-xs text-warning', dotCls: '', count: counts.uninstalled, activeCls: 'tab-item-active', badgeCls: 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning' }
  ]
}

/**
 * Returns badge utility classes for a Shield role group pill.
 *
 * @param {string} group Group identifier
 * @param {boolean} [isMatrix=false] Whether rendering inside the RBAC matrix box
 * @returns {string} Tailwind class list
 */
export function groupBadgeCls(group, isMatrix = false) {
  if (group === 'superadmin') {
    return 'px-2 py-0.5 rounded text-xs font-mono font-bold border bg-lightsecondary text-secondary border-secondary/30'
  }
  if (group === 'admin') {
    return 'px-2 py-0.5 rounded text-xs font-mono font-bold border bg-lightprimary text-primary border-primary/20'
  }
  if (isMatrix) {
    return 'px-2 py-0.5 rounded text-xs font-mono font-bold border bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30'
  }
  return 'px-2 py-0.5 rounded text-xs font-mono font-bold border bg-lightgray dark:bg-darkgray text-ld border-ld'
}

/**
 * Reads the initial SSR JSON state from `#modulemng-init-state` (`data-payload` or text) or `window.vueData`.
 *
 * @returns {Record<string, any>|null} Hydrated SSR payload or null
 */
export function readSsrModuleMngState() {
  const el = typeof document !== 'undefined' ? document.getElementById('modulemng-init-state') : null
  const raw = el?.getAttribute('data-payload') || el?.textContent || ''
  if (raw) {
    try {
      const parsed = JSON.parse(raw)
      if (parsed && typeof parsed === 'object') {
        return parsed
      }
    } catch (_) {}
  }
  if (typeof window !== 'undefined' && window.vueData && Array.isArray(window.vueData.installedModules)) {
    return window.vueData
  }
  return null
}

/**
 * Computes module counts per filter sub-tab (`core`, `active`, `passive`, `uninstalled`).
 *
 * @param {Array<Record<string, any>>} modulesList Full discovered modules list
 * @returns {{ core: number, active: number, passive: number, uninstalled: number }} Counts per tab
 */
export function computeModuleSubTabCounts(modulesList) {
  const list = Array.isArray(modulesList) ? modulesList : []
  return {
    core: list.filter((m) => !!m.isCore).length,
    active: list.filter((m) => !m.isCore && m.installed !== false && !!m.enabled).length,
    passive: list.filter((m) => !m.isCore && m.installed !== false && !m.enabled).length,
    uninstalled: list.filter((m) => !m.isCore && m.installed === false).length
  }
}

/**
 * Filters the module list according to the active sub-tab.
 *
 * @param {Array<Record<string, any>>} modulesList Full discovered modules list
 * @param {string} subTab Sub-tab identifier
 * @returns {Array<Record<string, any>>} Filtered modules
 */
export function filterModulesBySubTab(modulesList, subTab) {
  const list = Array.isArray(modulesList) ? modulesList : []
  if (subTab === 'core') {
    return list.filter((m) => !!m.isCore)
  }
  if (subTab === 'active') {
    return list.filter((m) => !m.isCore && m.installed !== false && !!m.enabled)
  }
  if (subTab === 'passive') {
    return list.filter((m) => !m.isCore && m.installed !== false && !m.enabled)
  }
  if (subTab === 'uninstalled') {
    return list.filter((m) => !m.isCore && m.installed === false)
  }
  return list
}

/**
 * Builds the default reactive state for the inline Module Edit workspace.
 *
 * @returns {Record<string, any>} Initial edit workspace state
 */
export function createEditModalState() {
  return {
    open: false, subTab: 'info', saving: false, key: '', name: '', title: '', description: '',
    icon: 'pi pi-box', color: 'brand', siteTitle: '', siteSlogan: '', version: '1.0.0', fileVersion: '1.0.0',
    updatedAt: '', isCore: false, protectedLifecycle: false, installed: true, enabled: true, hasUpdate: false,
    capabilities: {}, features: {}, dbStatus: {}, fileDefaults: {}
  }
}

/**
 * Resolves a valid top-level tab key (`modules`, `audit`, or dynamic settings tab key).
 *
 * @param {string} urlTab Requested `?tab=` value
 * @param {Array<Record<string, any>>} tabs Discovered module settings tabs
 * @param {boolean} allowAudit Whether audit tab access is permitted
 * @returns {string} Active tab key
 */
export function resolveInitialTabKey(urlTab, tabs, allowAudit) {
  if (!urlTab) {
    return 'modules'
  }
  if (urlTab === 'audit' && allowAudit) {
    return 'audit'
  }
  if (Array.isArray(tabs) && tabs.some((mt) => mt.key === urlTab)) {
    return urlTab
  }
  return 'modules'
}

/**
 * Builds the default reactive state for the direct-permission users modal.
 *
 * @returns {Record<string, any>} Initial modal state
 */
export function createPermUsersModalState() {
  return {
    open: false, permission: '', description: '', search: '', page: 1,
    total: 0, overallTotal: 0, totalPages: 1, loading: false, revokingUserId: 0, users: []
  }
}

/**
 * Builds a subdirectory-safe URL for external `target="_blank"` anchors from SSR `baseUrl`.
 *
 * @param {string} path Relative route path
 * @param {string} [baseUrl=''] SSR base URL without trailing slash
 * @returns {string} Full or subdirectory-safe URL
 */
export function buildAppUrl(path, baseUrl = '') {
  const raw = String(path || '')
  if (!raw || raw.startsWith('http://') || raw.startsWith('https://')) {
    return raw
  }
  const norm = raw.startsWith('/') ? raw : `/${raw}`
  const base = String(baseUrl || '').replace(/\/+$/, '')
  return base ? `${base}${norm}` : norm
}

/**
 * Serializes editable identity fields of the edit workspace for dirty-form comparison.
 *
 * @param {Record<string, any>} m Edit modal state object
 * @returns {string} Serialized snapshot
 */
export function buildEditInfoSnapshot(m) {
  return JSON.stringify([
    String(m?.title || ''),
    String(m?.description || ''),
    String(m?.icon || ''),
    String(m?.color || ''),
    String(m?.siteTitle || ''),
    String(m?.siteSlogan || '')
  ])
}

/**
 * Populates an edit workspace state object from a discovered module entry.
 *
 * @param {Record<string, any>} target Reactive edit modal target object
 * @param {Record<string, any>} mod Source module descriptor
 * @param {string} [initialSubTab='info'] Initial edit sub-tab key
 * @param {boolean} [preserveDirty=false] Preserve dirty identity inputs when refreshing state
 * @returns {void}
 */
export function populateEditModalFromModule(target, mod, initialSubTab = 'info', preserveDirty = false) {
  if (!target || !mod) {
    return
  }
  const normalizedSub = initialSubTab === 'sys' ? 'system' : (initialSubTab || 'info')
  const nextState = {
    open: true,
    subTab: normalizedSub,
    saving: false,
    key: mod.key || '',
    name: mod.name || mod.folder || '',
    version: mod.version || '1.0.0',
    fileVersion: mod.fileVersion || mod.version || '1.0.0',
    updatedAt: mod.updatedAt || '',
    isCore: !!mod.isCore,
    protectedLifecycle: !!mod.protectedLifecycle,
    installed: mod.installed !== false,
    enabled: !!mod.enabled,
    hasUpdate: !!(mod.hasUpdate || mod.updateAvailable),
    capabilities: { ...(mod.capabilities || {}) },
    features: { ...(mod.features || {}) },
    dbStatus: { ...(mod.dbStatus || {}) },
    fileDefaults: { ...(mod.fileDefaults || mod.manifestDefaults || {}) }
  }
  if (!preserveDirty) {
    Object.assign(nextState, {
      title: mod.title || mod.name || '',
      description: mod.description || '',
      icon: mod.icon || 'pi pi-box',
      color: mod.color || 'brand',
      siteTitle: mod.siteTitle || mod.title || '',
      siteSlogan: mod.siteSlogan || ''
    })
  }
  Object.assign(target, nextState)
}

/**
 * Restores factory manifest identity defaults from `Config/Module.php` into the active edit workspace state.
 *
 * @param {Record<string, any>} editModal Reactive edit workspace state
 * @returns {void}
 */
export function applyFactoryDefaultsToEditModal(editModal) {
  const defaults = editModal?.fileDefaults || {}
  if (!editModal || Object.keys(defaults).length === 0) {
    return
  }
  if (defaults.title) {
    editModal.title = defaults.title
  }
  editModal.description = defaults.description || ''
  editModal.icon = defaults.icon || 'pi pi-box'
  editModal.color = defaults.color || 'brand'
  editModal.siteTitle = defaults.siteTitle || defaults.title || ''
  editModal.siteSlogan = defaults.siteSlogan || ''
}

/**
 * Synchronizes reactive settings-tab fields and optimistic concurrency hashes from server payloads.
 *
 * @param {Array<Record<string, any>>} tabs Discovered module settings tabs
 * @param {Record<string, Record<string, any>>} tabFormValues Reactive form values map
 * @param {Record<string, string>} tabHashes Reactive settings-tab SHA-256 hash map
 * @returns {void}
 */
export function syncTabFormValuesFromPayload(tabs, tabFormValues, tabHashes) {
  for (const tab of (tabs || [])) {
    if (!tabFormValues[tab.key]) {
      tabFormValues[tab.key] = {}
    }
    for (const field of (tab.fields || [])) {
      const fKey = field.name || field.key
      if (fKey) {
        tabFormValues[tab.key][fKey] = field.value
      }
    }
    if (tab.valuesHash) {
      tabHashes[tab.key] = tab.valuesHash
    }
  }
}
