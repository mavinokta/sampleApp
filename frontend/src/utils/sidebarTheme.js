/**
 * Core Shell Sidebar & Brand Theme Helpers (`frontend/src/utils/sidebarTheme.js`)
 *
 * Centralizes PrimeIcons normalization, legacy color token normalization (`teal`, `cyan`,
 * `purple`, `indigo`), sidebar group/item class mapping, and header brand palette tokens
 * with 100% parity against `Modules\ThemeMng\Libraries\SidebarThemeLibrary`.
 */

const PRIME_ICON_MAP = {
  'layout-dashboard': 'pi pi-th-large',
  grid: 'pi pi-th-large',
  GridIcon: 'pi pi-th-large',
  LayoutDashboardIcon: 'pi pi-th-large',
  home: 'pi pi-home',
  HomeIcon: 'pi pi-home',
  FolderIcon: 'pi pi-folder',
  package: 'pi pi-box',
  BoxCubeIcon: 'pi pi-box',
  BoxIcon: 'pi pi-box',
  DocsIcon: 'pi pi-file',
  PageIcon: 'pi pi-file',
  TableIcon: 'pi pi-table',
  monitor: 'pi pi-desktop',
  'monitor-smartphone': 'pi pi-desktop',
  settings: 'pi pi-cog',
  'settings-2': 'pi pi-sliders-h',
  SettingsIcon: 'pi pi-cog',
  sliders: 'pi pi-sliders-h',
  percent: 'pi pi-percentage',
  tag: 'pi pi-tag',
  tags: 'pi pi-tags',
  'credit-card': 'pi pi-id-card',
  'users-round': 'pi pi-users',
  users: 'pi pi-users',
  UserGroupIcon: 'pi pi-users',
  'user-plus': 'pi pi-user-plus',
  UserCircleIcon: 'pi pi-user',
  user: 'pi pi-user',
  PlugInIcon: 'pi pi-shield',
  shield: 'pi pi-shield',
  'shield-check': 'pi pi-shield',
  award: 'pi pi-star',
  sparkles: 'pi pi-sparkles',
  StaredIcon: 'pi pi-star',
  radio: 'pi pi-wifi',
  'menu-square': 'pi pi-bars',
  MenuIcon: 'pi pi-bars',
  'building-2': 'pi pi-building',
  store: 'pi pi-building',
  bookmark: 'pi pi-bookmark',
  'folder-tree': 'pi pi-folder',
  layers: 'pi pi-list',
  list: 'pi pi-list',
  ListIcon: 'pi pi-list',
  'file-up': 'pi pi-upload',
  database: 'pi pi-database',
  'file-question': 'pi pi-question-circle',
  'book-open': 'pi pi-book',
  'pen-tool': 'pi pi-user-edit',
  history: 'pi pi-history',
  'trash-2': 'pi pi-trash',
  TrashIcon: 'pi pi-trash',
  TrashIconLg: 'pi pi-trash',
  globe: 'pi pi-globe',
  CalenderIcon: 'pi pi-calendar',
  Calendar2Line: 'pi pi-calendar',
  PieChartIcon: 'pi pi-chart-pie',
  BarChartIcon: 'pi pi-chart-bar',
  ArchiveIcon: 'pi pi-inbox',
  MailBox: 'pi pi-inbox',
  MailIcon: 'pi pi-envelope',
  ChatIcon: 'pi pi-comments',
  Message2Line: 'pi pi-comments',
  DraftIcon: 'pi pi-file-edit',
  FlagIcon: 'pi pi-flag',
  InfoIcon: 'pi pi-info-circle',
  InfoCircleIcon: 'pi pi-info-circle',
  PaperclipIcon: 'pi pi-paperclip',
  SupportIcon: 'pi pi-headphones',
  TaskIcon: 'pi pi-check-square',
  BellIcon: 'pi pi-bell',
  RefreshIcon: 'pi pi-refresh',
  SendIcon: 'pi pi-send',
  CheckIcon: 'pi pi-check',
  PlusIcon: 'pi pi-plus',
  LogoutIcon: 'pi pi-sign-out'
}

const COLOR_ALIAS_MAP = {
  teal: 'emerald',
  cyan: 'sky',
  purple: 'violet',
  indigo: 'brand'
}

/**
 * Normalizes legacy SVG/Lucide icon names and PrimeIcons classes into valid PrimeIcons v8 classes.
 *
 * @param {string|null|undefined} icon Raw icon identifier from menu or site settings data
 * @param {string} [fallback='pi pi-folder'] Default fallback icon class
 * @returns {string} Normalized PrimeIcons CSS class string
 */
export function mapToPrimeIcon(icon, fallback = 'pi pi-folder') {
  if (!icon) {
    return fallback
  }
  const raw = String(icon).trim()
  if (raw === '') {
    return fallback
  }
  if (raw.startsWith('pi ')) {
    return raw
  }
  if (raw.startsWith('pi-')) {
    return `pi ${raw}`
  }
  return Object.hasOwn(PRIME_ICON_MAP, raw) ? PRIME_ICON_MAP[raw] : fallback
}

/**
 * Maps legacy palette token aliases onto canonical TailwindAdmin palette tokens.
 *
 * @param {string|null|undefined} color Raw color token
 * @returns {string} Canonical color token (`brand`, `emerald`, `sky`, `violet`, `amber`, `rose`)
 */
export function normalizeColor(color) {
  const clean = String(color || 'brand').trim().toLowerCase()
  return Object.hasOwn(COLOR_ALIAS_MAP, clean) ? COLOR_ALIAS_MAP[clean] : clean
}

/**
 * Returns Tailwind classes for a top-level sidebar menu group button.
 *
 * @param {string} color Theme color token
 * @param {boolean} active Whether the group contains the current active route
 * @returns {string} Class list
 */
export function getGroupBtnClass(color, active) {
  const token = normalizeColor(color)
  if (active) {
    const activeMap = {
      emerald: 'bg-success text-white font-semibold shadow-md',
      sky: 'bg-info text-white font-semibold shadow-md',
      violet: 'bg-secondary text-white font-semibold shadow-md',
      amber: 'bg-warning text-white font-semibold shadow-md',
      rose: 'bg-error text-white font-semibold shadow-md',
      brand: 'bg-primary text-white font-semibold shadow-md'
    }
    return Object.hasOwn(activeMap, token) ? activeMap[token] : activeMap.brand
  }

  const hoverMap = {
    emerald: 'text-link dark:text-darklink hover:bg-lightsuccess dark:hover:bg-darksuccess hover:text-successemphasis dark:hover:text-success',
    sky: 'text-link dark:text-darklink hover:bg-lightinfo dark:hover:bg-darkinfo hover:text-info',
    violet: 'text-link dark:text-darklink hover:bg-lightsecondary dark:hover:bg-darksecondary hover:text-secondary',
    amber: 'text-link dark:text-darklink hover:bg-lightwarning dark:hover:bg-darkwarning hover:text-warningemphasis dark:hover:text-warning',
    rose: 'text-link dark:text-darklink hover:bg-lighterror dark:hover:bg-darkerror hover:text-erroremphasis dark:hover:text-error'
  }
  return Object.hasOwn(hoverMap, token)
    ? hoverMap[token]
    : 'text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary'
}

/**
 * Returns Tailwind icon utility classes for a top-level sidebar group item.
 *
 * @param {string} color Theme color token
 * @param {boolean} active Whether the group contains the current active route
 * @returns {string} Icon color class
 */
export function getGroupIconClass(color, active) {
  if (active) {
    return 'text-white'
  }
  const token = normalizeColor(color)
  const iconMap = {
    emerald: 'text-success',
    sky: 'text-info',
    violet: 'text-secondary',
    amber: 'text-warning',
    rose: 'text-error',
    brand: 'text-primary'
  }
  return Object.hasOwn(iconMap, token) ? iconMap[token] : 'text-primary'
}

/**
 * Returns Tailwind classes for a submenu link in active or inactive state matching its color token.
 *
 * @param {string} color Theme color token
 * @param {boolean} active Active route state
 * @returns {string} Submenu anchor classes
 */
export function getSubItemBtnClass(color, active) {
  const token = normalizeColor(color)
  const activeMap = {
    emerald: 'text-successemphasis dark:text-success font-semibold bg-lightsuccess dark:bg-darksuccess',
    sky: 'text-info font-semibold bg-lightinfo dark:bg-darkinfo',
    violet: 'text-secondary font-semibold bg-lightsecondary dark:bg-darksecondary',
    amber: 'text-warningemphasis dark:text-warning font-semibold bg-lightwarning dark:bg-darkwarning',
    rose: 'text-erroremphasis dark:text-error font-semibold bg-lighterror dark:bg-darkerror'
  }
  const inactiveMap = {
    emerald: 'text-muted font-normal hover:text-successemphasis dark:hover:text-success hover:bg-lightsuccess dark:hover:bg-darksuccess',
    sky: 'text-muted font-normal hover:text-info hover:bg-lightinfo dark:hover:bg-darkinfo',
    violet: 'text-muted font-normal hover:text-secondary hover:bg-lightsecondary dark:hover:bg-darksecondary',
    amber: 'text-muted font-normal hover:text-warningemphasis dark:hover:text-warning hover:bg-lightwarning dark:hover:bg-darkwarning',
    rose: 'text-muted font-normal hover:text-erroremphasis dark:hover:text-error hover:bg-lighterror dark:hover:bg-darkerror'
  }
  if (active) {
    return Object.hasOwn(activeMap, token)
      ? activeMap[token]
      : 'text-primary font-semibold bg-lightprimary dark:bg-darkprimary'
  }
  return Object.hasOwn(inactiveMap, token)
    ? inactiveMap[token]
    : 'text-muted font-normal hover:text-primary hover:bg-lightprimary dark:hover:bg-darkprimary'
}

/**
 * Returns Tailwind color classes for a submenu PrimeIcon element.
 *
 * @param {string} color Theme color token
 * @param {boolean} active Active route state
 * @returns {string} Submenu icon color classes
 */
export function getSubItemIconClass(color, active) {
  const token = normalizeColor(color)
  const iconMap = {
    emerald: 'text-success',
    sky: 'text-info',
    violet: 'text-secondary',
    amber: 'text-warning',
    rose: 'text-error'
  }
  const base = Object.hasOwn(iconMap, token) ? iconMap[token] : 'text-primary'
  return base + (active ? '' : ' opacity-85 group-hover:opacity-100')
}

/**
 * Resolves header brand badge background and accent text classes for a brand color token.
 *
 * @param {string|null|undefined} brandColor Landing or site brand color key
 * @returns {{ bg: string, text: string }} Header brand style classes
 */
export function getHeaderBrandTheme(brandColor) {
  const token = normalizeColor(brandColor)
  const map = {
    emerald: { bg: 'bg-success shadow-md', text: 'text-success' },
    sky: { bg: 'bg-info shadow-md', text: 'text-info' },
    violet: { bg: 'bg-secondary shadow-md', text: 'text-secondary' },
    amber: { bg: 'bg-warning shadow-md', text: 'text-warning' },
    rose: { bg: 'bg-error shadow-md', text: 'text-error' },
    brand: { bg: 'bg-primary shadow-md', text: 'text-primary' }
  }
  return Object.hasOwn(map, token) ? map[token] : map.brand
}
