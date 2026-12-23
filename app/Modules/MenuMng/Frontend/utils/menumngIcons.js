/**
 * menumngIcons.js (MenuMng Icon Catalog, Categories, Color Palette & Preview Class Helpers)
 */

/**
 * Icon picker level-2 category tabs mapped to translation keys in `MenuMng.*`.
 *
 * @type {Array<{ key: string, labelKey: string }>}
 */
export const ICON_CATEGORIES = Object.freeze([
  { key: 'all', labelKey: 'MenuMng.icon_cat_all' },
  { key: 'navigation', labelKey: 'MenuMng.icon_cat_navigation' },
  { key: 'users_security', labelKey: 'MenuMng.icon_cat_users_security' },
  { key: 'commerce_data', labelKey: 'MenuMng.icon_cat_commerce_data' },
  { key: 'actions_comm', labelKey: 'MenuMng.icon_cat_actions_comm' }
])

/**
 * Maps PrimeIcons class names into Level-2 icon picker categories.
 *
 * @type {Record<string, string>}
 */
export const PRIME_ICON_CATEGORY_MAP = Object.freeze({
  'pi pi-home': 'navigation', 'pi pi-th-large': 'navigation', 'pi pi-bars': 'navigation',
  'pi pi-list': 'navigation', 'pi pi-folder': 'navigation', 'pi pi-globe': 'navigation',
  'pi pi-link': 'navigation', 'pi pi-search': 'navigation', 'pi pi-filter': 'navigation',
  'pi pi-map-marker': 'navigation', 'pi pi-compass': 'navigation',
  'pi pi-user': 'users_security', 'pi pi-users': 'users_security', 'pi pi-user-plus': 'users_security',
  'pi pi-user-edit': 'users_security', 'pi pi-shield': 'users_security', 'pi pi-verified': 'users_security',
  'pi pi-lock': 'users_security', 'pi pi-key': 'users_security', 'pi pi-id-card': 'users_security',
  'pi pi-eye': 'users_security', 'pi pi-exclamation-triangle': 'users_security',
  'pi pi-box': 'commerce_data', 'pi pi-shopping-cart': 'commerce_data', 'pi pi-shopping-bag': 'commerce_data',
  'pi pi-book': 'commerce_data', 'pi pi-chart-bar': 'commerce_data', 'pi pi-chart-line': 'commerce_data',
  'pi pi-chart-pie': 'commerce_data', 'pi pi-table': 'commerce_data', 'pi pi-database': 'commerce_data',
  'pi pi-credit-card': 'commerce_data', 'pi pi-wallet': 'commerce_data', 'pi pi-ticket': 'commerce_data',
  'pi pi-percentage': 'commerce_data', 'pi pi-calculator': 'commerce_data', 'pi pi-truck': 'commerce_data',
  'pi pi-building': 'commerce_data', 'pi pi-briefcase': 'commerce_data', 'pi pi-server': 'commerce_data'
})

/**
 * Legacy SVG/Lucide icon identifier mapping to PrimeIcons v8 classes.
 *
 * @type {Record<string, string>}
 */
const LEGACY_PRIME_ICON_MAP = {
  'layout-dashboard': 'pi pi-th-large', GridIcon: 'pi pi-th-large', LayoutDashboardIcon: 'pi pi-th-large',
  home: 'pi pi-home', HomeIcon: 'pi pi-home', FolderIcon: 'pi pi-folder', 'folder-tree': 'pi pi-folder',
  package: 'pi pi-box', BoxCubeIcon: 'pi pi-box', BoxIcon: 'pi pi-box', DocsIcon: 'pi pi-file',
  PageIcon: 'pi pi-file', TableIcon: 'pi pi-table', monitor: 'pi pi-desktop', 'monitor-smartphone': 'pi pi-desktop',
  radio: 'pi pi-wifi', settings: 'pi pi-cog', 'settings-2': 'pi pi-sliders-h', SettingsIcon: 'pi pi-cog',
  sliders: 'pi pi-sliders-h', percent: 'pi pi-percentage', tag: 'pi pi-tag', tags: 'pi pi-tags',
  'credit-card': 'pi pi-id-card', 'users-round': 'pi pi-users', users: 'pi pi-users', UserGroupIcon: 'pi pi-users',
  'user-plus': 'pi pi-user-plus', UserCircleIcon: 'pi pi-user', user: 'pi pi-user', PlugInIcon: 'pi pi-shield',
  shield: 'pi pi-shield', 'shield-check': 'pi pi-shield', award: 'pi pi-star', sparkles: 'pi pi-sparkles',
  StaredIcon: 'pi pi-star', 'menu-square': 'pi pi-bars', MenuIcon: 'pi pi-bars', 'building-2': 'pi pi-building',
  store: 'pi pi-building', bookmark: 'pi pi-bookmark', layers: 'pi pi-list', list: 'pi pi-list', ListIcon: 'pi pi-list',
  'file-up': 'pi pi-upload', database: 'pi pi-database', 'file-question': 'pi pi-question-circle',
  'book-open': 'pi pi-book', 'pen-tool': 'pi pi-user-edit', history: 'pi pi-history', 'trash-2': 'pi pi-trash',
  TrashIcon: 'pi pi-trash', TrashIconLg: 'pi pi-trash', globe: 'pi pi-globe', CalenderIcon: 'pi pi-calendar',
  Calendar2Line: 'pi pi-calendar', PieChartIcon: 'pi pi-chart-pie', BarChartIcon: 'pi pi-chart-bar',
  ArchiveIcon: 'pi pi-inbox', MailBox: 'pi pi-inbox', MailIcon: 'pi pi-envelope', ChatIcon: 'pi pi-comments',
  Message2Line: 'pi pi-comments', DraftIcon: 'pi pi-file-edit', FlagIcon: 'pi pi-flag', InfoIcon: 'pi pi-info-circle',
  InfoCircleIcon: 'pi pi-info-circle', PaperclipIcon: 'pi pi-paperclip', SupportIcon: 'pi pi-headphones',
  TaskIcon: 'pi pi-check-square', BellIcon: 'pi pi-bell', RefreshIcon: 'pi pi-refresh', SendIcon: 'pi pi-send',
  CheckIcon: 'pi pi-check', PlusIcon: 'pi pi-plus', LogoutIcon: 'pi pi-sign-out'
}

/**
 * Canonical sidebar color palette options rendered in the menu editor.
 *
 * @type {Array<{ key: string, dotCls: string, labelKey: string }>}
 */
export const MENU_COLOR_PALETTE = Object.freeze([
  { key: 'brand', dotCls: 'bg-primary', labelKey: 'MenuMng.color_brand' },
  { key: 'sky', dotCls: 'bg-info', labelKey: 'MenuMng.color_sky' },
  { key: 'emerald', dotCls: 'bg-success', labelKey: 'MenuMng.color_emerald' },
  { key: 'violet', dotCls: 'bg-secondary', labelKey: 'MenuMng.color_violet' },
  { key: 'amber', dotCls: 'bg-warning', labelKey: 'MenuMng.color_amber' },
  { key: 'rose', dotCls: 'bg-error', labelKey: 'MenuMng.color_rose' }
])

/**
 * Normalizes raw icon descriptors into `{ name, label, type, category }` objects.
 *
 * @param {Array<string|Object>} [rawList=[]] Raw icon descriptors
 * @returns {Array<{ name: string, label: string, type: string, category: string }>} Normalized icon entries
 */
export function normalizeMenuIcons(rawList = []) {
  return (Array.isArray(rawList) ? rawList : []).map((item) => {
    if (typeof item === 'string') {
      const normalizedName = mapToPrimeIcon(item, item)
      return {
        name: normalizedName,
        label: item,
        type: 'prime',
        category: PRIME_ICON_CATEGORY_MAP[normalizedName] || 'actions_comm'
      }
    }
    const name = String(item?.name || '')
    return {
      ...item,
      type: item?.type || 'prime',
      category: item?.category || PRIME_ICON_CATEGORY_MAP[name] || 'actions_comm'
    }
  })
}

/**
 * Filters normalized icons by Level-2 category key and Turkish case-insensitive query string.
 *
 * @param {Array<Object>} icons Normalized icon list
 * @param {string} [category='all'] Selected category tab key
 * @param {string} [query=''] Search query text
 * @returns {Array<Object>} Filtered icon descriptors
 */
export function filterIconsByCategory(icons, category = 'all', query = '') {
  let list = Array.isArray(icons) ? [...icons] : []
  if (category && category !== 'all') {
    list = list.filter((icon) => icon.category === category)
  }
  const cleanQuery = String(query || '').trim().toLocaleLowerCase('tr')
  if (cleanQuery !== '') {
    list = list.filter((icon) => {
      const name = String(icon.name || '').toLocaleLowerCase('tr')
      const label = String(icon.label || '').toLocaleLowerCase('tr')
      return name.includes(cleanQuery) || label.includes(cleanQuery)
    })
  }
  return list
}

/**
 * Maps legacy or short icon identifiers to a valid PrimeIcon v8 CSS class string.
 *
 * @param {string|null|undefined} icon Raw icon identifier
 * @param {string} [fallback='pi pi-folder'] Default PrimeIcon class when empty or unrecognized
 * @returns {string} PrimeIcon CSS class string
 */
export function mapToPrimeIcon(icon, fallback = 'pi pi-folder') {
  if (!icon) {
    return fallback
  }
  const clean = String(icon).trim()
  if (clean === '') {
    return fallback
  }
  if (clean.startsWith('pi ')) {
    return clean
  }
  if (clean.startsWith('pi-')) {
    return 'pi ' + clean
  }
  return Object.hasOwn(LEGACY_PRIME_ICON_MAP, clean) ? LEGACY_PRIME_ICON_MAP[clean] : fallback
}

/**
 * Checks whether an icon name is a PrimeIcon class.
 *
 * @param {string} ic Icon identifier string
 * @returns {boolean} True when PrimeIcon class
 */
export const isPrimeIcon = (ic) => Boolean(ic && (ic.startsWith('pi ') || ic.startsWith('pi-')))

/**
 * Normalizes any theme/module color alias into a canonical `MENU_COLOR_PALETTE` key.
 *
 * @param {string|null|undefined} raw Raw color identifier
 * @param {string} [fallback=''] Fallback when empty or unrecognized
 * @returns {string} Canonical color key
 */
export function normalizeMenuColorKey(raw, fallback = '') {
  const key = String(raw || '').trim().toLowerCase()
  if (!key) {
    return fallback
  }
  const map = { brand: 'brand', indigo: 'brand', sky: 'sky', cyan: 'sky', emerald: 'emerald', teal: 'emerald', violet: 'violet', purple: 'violet', amber: 'amber', rose: 'rose' }
  return map[key] || fallback
}

/**
 * Returns the circular swatch background class for a palette color key.
 *
 * @param {string} color Color key
 * @returns {string} Tailwind dot background class
 */
export function getColorDotClass(color) {
  const c = normalizeMenuColorKey(color, 'brand')
  const map = { brand: 'bg-primary', sky: 'bg-info', emerald: 'bg-success', violet: 'bg-secondary', amber: 'bg-warning', rose: 'bg-error' }
  return map[c] || 'bg-primary'
}

/**
 * Returns icon container background and text classes for tree rows.
 *
 * @param {string} color Color key
 * @returns {string} Icon box classes
 */
export function getTreeIconBoxClasses(color) {
  const c = normalizeMenuColorKey(color, 'brand')
  const map = {
    emerald: 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success',
    sky: 'bg-lightinfo dark:bg-darkinfo text-info',
    violet: 'bg-lightsecondary dark:bg-darksecondary text-secondary',
    amber: 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning',
    rose: 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error'
  }
  return map[c] || 'bg-lightprimary dark:bg-darkprimary text-primary'
}

/**
 * Returns live preview classes for a main-level menu row in selected or unselected state.
 *
 * @param {string} color Effective color key
 * @param {boolean} active Selected state flag
 * @returns {string} Preview row classes
 */
export function getPreviewMainBtnClasses(color, active) {
  const c = normalizeMenuColorKey(color, 'brand')
  if (active) {
    const activeMap = { emerald: 'bg-success text-white font-semibold shadow-sm', sky: 'bg-info text-white font-semibold shadow-sm', violet: 'bg-secondary text-white font-semibold shadow-sm', amber: 'bg-warning text-white font-semibold shadow-sm', rose: 'bg-error text-white font-semibold shadow-sm' }
    return activeMap[c] || 'bg-primary text-white font-semibold shadow-sm'
  }
  return 'bg-white dark:bg-dark text-link dark:text-darklink border border-ld'
}

/**
 * Returns live preview icon classes for a main-level menu row.
 *
 * @param {string} color Effective color key
 * @param {boolean} active Selected state flag
 * @returns {string} Icon color class
 */
export function getPreviewMainIconClasses(color, active) {
  if (active) {
    return 'text-white'
  }
  const c = normalizeMenuColorKey(color, 'brand')
  const map = { emerald: 'text-success', sky: 'text-info', violet: 'text-secondary', amber: 'text-warning', rose: 'text-error' }
  return map[c] || 'text-primary'
}

/**
 * Returns live preview classes for a submenu row in selected or unselected state.
 *
 * @param {string} color Effective color key
 * @param {boolean} active Selected state flag
 * @returns {string} Submenu preview link classes
 */
export function getPreviewSubLinkClasses(color, active) {
  const c = normalizeMenuColorKey(color, 'brand')
  if (active) {
    const activeMap = {
      emerald: 'text-successemphasis dark:text-success font-semibold bg-lightsuccess dark:bg-darksuccess',
      sky: 'text-info font-semibold bg-lightinfo dark:bg-darkinfo',
      violet: 'text-secondary font-semibold bg-lightsecondary dark:bg-darksecondary',
      amber: 'text-warningemphasis dark:text-warning font-semibold bg-lightwarning dark:bg-darkwarning',
      rose: 'text-erroremphasis dark:text-error font-semibold bg-lighterror dark:bg-darkerror'
    }
    return activeMap[c] || 'text-primary font-semibold bg-lightprimary dark:bg-darkprimary'
  }
  return 'bg-white dark:bg-dark text-muted border border-ld'
}

/**
 * Returns live preview icon classes for a submenu row.
 *
 * @param {string} color Effective color key
 * @param {boolean} active Selected state flag
 * @returns {string} Submenu icon color class
 */
export function getPreviewSubIconClasses(color, active) {
  const c = normalizeMenuColorKey(color, 'brand')
  const map = { emerald: 'text-success', sky: 'text-info', violet: 'text-secondary', amber: 'text-warning', rose: 'text-error' }
  return (map[c] || 'text-primary') + (active ? '' : ' opacity-85')
}
