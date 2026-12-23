/**
 * menumngApi.js (MenuMng Module Central Endpoint Map, State Reader & Pure Helpers)
 */
import {
  MENU_COLOR_PALETTE,
  getColorDotClass,
  getPreviewMainBtnClasses,
  getPreviewMainIconClasses,
  getPreviewSubIconClasses,
  getPreviewSubLinkClasses,
  getTreeIconBoxClasses,
  isPrimeIcon,
  mapToPrimeIcon,
  normalizeMenuColorKey,
  normalizeMenuIcons
} from './menumngIcons'

export {
  MENU_COLOR_PALETTE,
  getColorDotClass,
  getPreviewMainBtnClasses,
  getPreviewMainIconClasses,
  getPreviewSubIconClasses,
  getPreviewSubLinkClasses,
  getTreeIconBoxClasses,
  isPrimeIcon,
  mapToPrimeIcon,
  normalizeMenuColorKey,
  normalizeMenuIcons
}

/**
 * Immutable route endpoint map for MenuMng and MenuLangMng AJAX actions.
 *
 * @type {Record<string, any>}
 */
export const MENUMNG_API = Object.freeze({
  state: '/menumng/state',
  csrf: '/menumng/csrf',
  save: '/menumng/save',
  update: (id) => `/menumng/update/${encodeURIComponent(id)}`,
  reorder: '/menumng/reorder',
  active: (id) => `/menumng/active/${encodeURIComponent(id)}`,
  delete: (id) => `/menumng/delete/${encodeURIComponent(id)}`,
  langState: '/menulangmng/state',
  langSave: '/menulangmng/save',
  langSaveOptions: '/menulangmng/save-languages'
})

/**
 * Safely reads the initial hydration payload from `#menumng-init-state[data-payload]` or `window.vueData`.
 *
 * @returns {Record<string, any>} Initial MenuMng hydration state payload
 */
export function readMenuMngInitState() {
  const el = document.getElementById('menumng-init-state')
  if (el && el.dataset && el.dataset.payload) {
    try {
      const parsed = JSON.parse(el.dataset.payload)
      if (parsed && typeof parsed === 'object') {
        return parsed
      }
    } catch {
      // Fallback to window.vueData
    }
  }
  return window.vueData && typeof window.vueData === 'object' ? window.vueData : {}
}

/**
 * Collects all normalized known route paths from a `controllerRoutesMap`.
 *
 * @param {Record<string, Array<Object>>} [controllerRoutesMap={}] Map keyed by controller basename
 * @returns {Set<string>} Set of normalized route paths
 */
export function buildKnownRoutesSet(controllerRoutesMap = {}) {
  const set = new Set(['/', '/dashboard'])
  for (const routes of Object.values(controllerRoutesMap || {})) {
    if (Array.isArray(routes)) {
      routes.forEach((r) => {
        if (r.path) {
          set.add(r.path.trim().replace(/\/+$/, '') || '/')
        }
      })
    }
  }
  return set
}

/**
 * Collects all normalized route paths currently assigned in the menu tree.
 *
 * @param {Array<Object>} [menuTree=[]] Grouped sidebar menu tree
 * @returns {Set<string>} Set of assigned route paths
 */
export function buildUsedMenuPathsSet(menuTree = []) {
  const paths = new Set()
  if (Array.isArray(menuTree)) {
    menuTree.forEach((group) => {
      if (group.header?.route_path) {
        paths.add(group.header.route_path.trim().replace(/\/+$/, '') || '/')
      }
      if (Array.isArray(group.items)) {
        group.items.forEach((item) => {
          if (item.route_path) {
            paths.add(item.route_path.trim().replace(/\/+$/, '') || '/')
          }
        })
      }
    })
  }
  return paths
}

/**
 * Checks if any route of a controller is currently used in the menu tree.
 *
 * @param {string} controllerName Controller class basename
 * @param {Record<string, Array<Object>>} controllerRoutesMap Controller route map
 * @param {Set<string>} usedPathsSet Normalized route paths already present in menu
 * @returns {boolean} True if controller already appears in menu
 */
export function checkControllerUsedInMenu(controllerName, controllerRoutesMap, usedPathsSet) {
  if (!controllerName) {
    return false
  }
  const routes = controllerRoutesMap?.[controllerName] || []
  if (!routes.length) {
    return false
  }
  return routes.some((r) => {
    if (!r.path) {
      return false
    }
    const cleanR = r.path.trim().replace(/\/+$/, '') || '/'
    if (usedPathsSet.has(cleanR)) {
      return true
    }
    for (const mPath of usedPathsSet) {
      if (mPath !== '/' && cleanR !== '/') {
        if (mPath === cleanR || mPath.startsWith(cleanR + '/') || cleanR.startsWith(mPath + '/')) {
          return true
        }
      }
    }
    return false
  })
}

/**
 * Resolves matching controller and route path for an existing menu path.
 *
 * @param {string|null|undefined} path Target route path
 * @param {Record<string, Array<Object>>} controllerRoutesMap System routes grouped by controller
 * @returns {{ controller: string|null, route: string|null }} Matching selector pair
 */
export function findControllerAndRouteForPath(path, controllerRoutesMap = {}) {
  if (!path) {
    return { controller: null, route: null }
  }
  const cleanPath = String(path).trim().replace(/\/+$/, '') || '/'
  for (const [cName, routes] of Object.entries(controllerRoutesMap || {})) {
    const found = (routes || []).find((r) => ((r.path || '').trim().replace(/\/+$/, '') || '/') === cleanPath)
    if (found) {
      return { controller: cName, route: found.path }
    }
  }
  return { controller: null, route: null }
}

/**
 * Populates suggested title, icon, default color, and permission onto a blank create form.
 *
 * @param {Record<string, any>} form Active reactive form
 * @param {Record<string, any>|null} routeObj Selected route descriptor
 * @param {string} lastAutoTitle Last auto-populated title
 * @returns {string} Updated `lastAutoTitle` value
 */
export function applyRouteSuggestionsToForm(form, routeObj, lastAutoTitle = '') {
  if (!routeObj || form.id) {
    return lastAutoTitle
  }
  let nextAuto = lastAutoTitle
  if ((!form.title.trim() || form.title === lastAutoTitle) && routeObj.suggestedTitle) {
    form.title = routeObj.suggestedTitle
    nextAuto = routeObj.suggestedTitle
  }
  if (routeObj.suggestedIcon) {
    form.icon = routeObj.suggestedIcon
  }
  if (routeObj.suggestedColor) {
    form.default_color = routeObj.suggestedColor
  }
  if (routeObj.suggestedPermission !== undefined) {
    form.permission_name = routeObj.suggestedPermission || null
  }
  return nextAuto
}

/**
 * Builds the flat reorder payload array while updating `sort_order` and `parent_id` in place.
 *
 * @param {Array<Object>} [menuTree=[]] Grouped sidebar menu tree
 * @returns {Array<{ id: number, sort_order: number, parent_id: number|null }>} Flat reorder list
 */
export function buildMenuReorderOrders(menuTree = []) {
  const orders = []
  menuTree.forEach((group, gIdx) => {
    group.header.sort_order = gIdx + 1
    orders.push({
      id: group.header.id,
      sort_order: group.header.sort_order,
      parent_id: group.header.parent_id || null
    })
    if (Array.isArray(group.items) && group.items.length > 0) {
      group.items.forEach((item, iIdx) => {
        item.sort_order = iIdx + 1
        item.parent_id = group.header.id
        orders.push({
          id: item.id,
          sort_order: item.sort_order,
          parent_id: item.parent_id
        })
      })
    }
  })
  return orders
}

/**
 * Builds the FormData payload for creating or updating a menu item or header.
 *
 * @param {Record<string, any>} form Active reactive menu form object
 * @returns {FormData} FormData payload ready for POST submission
 */
export function buildMenuSaveFormData(form) {
  const finalRoutePath = (Number(form.is_header) === 1 && form.header_type === 'group') ? '' : (form.route_path || '')
  const fd = new FormData()
  if (form.id) {
    fd.append('id', String(form.id))
  }
  if (form.updated_at) {
    fd.append('expected_updated_at', String(form.updated_at))
  }
  fd.append('is_header', Number(form.is_header) === 1 ? '1' : '0')
  fd.append('header_type', String(form.header_type || 'direct'))
  const pId = (Number(form.is_header) === 0 && form.parent_id && Number(form.parent_id) > 0) ? String(form.parent_id) : ''
  fd.append('parent_id', pId)
  fd.append('title', form.title)
  fd.append('title_lang', JSON.stringify(form.title_lang || {}))
  fd.append('route_path', finalRoutePath)
  fd.append('icon', form.icon || '')
  fd.append('icon_color', form.icon_color || '')
  fd.append('permission_name', form.permission_name || '')
  fd.append('sort_order', String(form.sort_order || 1))
  fd.append('is_active', form.is_active ? '1' : '0')
  return fd
}

/**
 * Normalizes a menu tree item into an editable form state object.
 *
 * @param {Record<string, any>} item Menu item or header row
 * @returns {Record<string, any>} Form state clone
 */
export function buildMenuEditFormState(item) {
  const isH = Number(item.is_header || 0)
  const rPath = item.route_path || item.path || ''
  return {
    id: item.id,
    updated_at: item.updated_at || null,
    is_header: isH,
    header_type: (isH && item.route_path) ? 'direct' : 'group',
    parent_id: item.parent_id ? Number(item.parent_id) : 0,
    title: item.title || item.name || '',
    title_lang: item.title_lang && typeof item.title_lang === 'object' ? { ...item.title_lang } : {},
    route_path: rPath,
    icon: item.icon || 'pi pi-shield',
    icon_color: item.icon_color || '',
    default_color: item.default_color || item.color || 'brand',
    permission_name: item.permission_name || null,
    sort_order: Number(item.sort_order || 1),
    is_active: Number(item.is_active !== undefined ? item.is_active : 1)
  }
}

/**
 * Creates a fresh default menu form state object.
 *
 * @param {Record<string, any>} [overrides={}] Optional initial field overrides
 * @returns {Record<string, any>} Default menu form state
 */
export function createBlankMenuFormState(overrides = {}) {
  return {
    id: null,
    updated_at: null,
    is_header: 0,
    header_type: 'direct',
    parent_id: 0,
    title: '',
    title_lang: {},
    route_path: '',
    icon: 'pi pi-shield',
    icon_color: '',
    default_color: 'brand',
    permission_name: null,
    sort_order: 1,
    is_active: 1,
    ...overrides
  }
}

/**
 * Serializes form fields deterministically to detect unsaved editor changes.
 *
 * @param {Record<string, any>|null|undefined} form Menu editor form object
 * @returns {string} Canonical JSON string snapshot
 */
export function serializeMenuFormState(form) {
  if (!form || typeof form !== 'object') {
    return ''
  }
  const titleLang = {}
  Object.keys(form.title_lang || {})
    .sort()
    .forEach((k) => {
      const v = String(form.title_lang[k] || '').trim()
      if (v !== '') {
        titleLang[k] = v
      }
    })
  return JSON.stringify({
    id: form.id || null,
    is_header: Number(form.is_header || 0),
    header_type: String(form.header_type || 'direct'),
    parent_id: Number(form.parent_id || 0),
    title: String(form.title || ''),
    title_lang: titleLang,
    route_path: String(form.route_path || ''),
    icon: String(form.icon || ''),
    icon_color: String(form.icon_color || ''),
    permission_name: String(form.permission_name || ''),
    sort_order: Number(form.sort_order || 1),
    is_active: Number(form.is_active ? 1 : 0)
  })
}

/**
 * Computes sort order dropdown options for the current menu form state.
 *
 * @param {Record<string, any>} form Active menu form state
 * @param {Array<Object>} menuTree Current grouped sidebar menu tree
 * @param {Function} t i18n translation helper
 * @returns {Array<{ value: number, label: string }>} Sort order select options
 */
export function computeMenuSortOrderOptions(form, menuTree, t) {
  let count = 1
  if (Number(form.is_header) === 1 || !form.parent_id || Number(form.parent_id) === 0) {
    count = menuTree.length + (form.id ? 0 : 1)
  } else {
    const group = menuTree.find((g) => Number(g.header.id) === Number(form.parent_id))
    count = (group?.items ? group.items.length : 0) + (form.id ? 0 : 1)
  }
  count = Math.max(count, 1)
  return Array.from({ length: count }, (_, idx) => {
    const i = idx + 1
    let suffix = ''
    if (i === 1) {
      suffix = ` (${t('MenuMng.order_first')})`
    } else if (i === count && count > 1) {
      suffix = ` (${t('MenuMng.order_last')})`
    }
    return { value: i, label: `${i}. ${t('MenuMng.order_prefix')}${suffix}` }
  })
}

/**
 * Resolves the localized language label for a language descriptor.
 *
 * @param {Record<string, any>|null} lang Language configuration descriptor
 * @param {string} [localeCode='tr'] Active locale code
 * @returns {string} Localized display label
 */
export function resolveMenuLangLabel(lang, localeCode = 'tr') {
  if (!lang) {
    return ''
  }
  if (lang.name && typeof lang.name === 'object') {
    const cur = String(localeCode || 'tr').toLocaleLowerCase('tr')
    return lang.name[cur] || lang.name.tr || lang.name.en || lang.name.de || lang.code.toUpperCase()
  }
  return lang.name || lang.code.toUpperCase()
}

/**
 * Normalizes raw `allLanguages` entries so every row has lowercase `code` and preserves localized `{ tr, en, de, ... }` labels.
 *
 * @param {Array<Record<string, any>>} rawList Raw configured languages array
 * @returns {Array<Record<string, any>>} Normalized rows
 */
export function normalizeMenuLanguageRows(rawList = []) {
  return (Array.isArray(rawList) ? rawList : []).map((l) => {
    const rawName = l?.name && typeof l.name === 'object' ? l.name : {}
    return {
      ...l,
      code: String(l?.code || '').trim().toLowerCase(),
      name: { ...rawName, tr: rawName.tr || '', en: rawName.en || '', de: rawName.de || '' }
    }
  })
}

/**
 * Builds master sidebar group descriptors for the `/menulangmng` screen.
 *
 * @param {Array<Record<string, any>>} menuTree Grouped menu tree
 * @param {Array<Record<string, any>>} allLanguages All configured languages
 * @param {string} localeCode Active locale code
 * @param {Function} t i18n translation helper
 * @returns {Array<Record<string, any>>} Sidebar group list
 */
export function buildLangMngSidebarGroups(menuTree, allLanguages, localeCode, t) {
  let total = 0
  ;(menuTree || []).forEach((g) => {
    total += 1 + (Array.isArray(g.items) ? g.items.length : 0)
  })
  const list = [
    { key: 'all', title: t('MenuMng.langmng_all_items_group'), subtitle: 'shield_menu_items', icon: 'pi pi-list', count: total },
    { key: 'languageOptions', title: t('MenuMng.langmng_lang_options_group'), subtitle: 'MenuMng.languages', icon: 'pi pi-globe', count: (allLanguages || []).length }
  ]
  const curLoc = String(localeCode || 'tr').toLocaleLowerCase('tr')
  ;(menuTree || []).forEach((g) => {
    if (g.header) {
      const h = g.header
      const displayTitle = (h.title_lang && h.title_lang[curLoc]) || h.title
      list.push({
        key: `group_${h.id}`,
        headerId: h.id,
        title: displayTitle,
        subtitle: h.route_path || `${t('MenuMng.level_main_header')} #${h.id}`,
        icon: 'pi pi-folder',
        count: 1 + (Array.isArray(g.items) ? g.items.length : 0)
      })
    }
  })
  return list
}

/**
 * Checks whether a menu header acts as a collapsible parent group.
 *
 * @param {Record<string, any>} h Header object
 * @returns {boolean} True when header is a collapsible group
 */
export const isGroupHeader = (h) => Number(h.is_header) === 1 && h.header_type !== 'direct' && !h.route_path

/**
 * Checks whether a menu item's assigned route path or module availability is broken.
 *
 * @param {Record<string, any>|null} item Menu item or header row
 * @param {Set<string>} knownRoutesSet Set of normalized known system routes
 * @param {boolean} [hasRouteMap=true] Whether full route map was supplied
 * @returns {boolean} True when the assigned route is broken or module unavailable
 */
export function isMenuRouteBroken(item, knownRoutesSet, hasRouteMap = true) {
  if (!item) {
    return false
  }
  if (item.module_available === false) {
    return true
  }
  if (!hasRouteMap || (Number(item.is_header) === 1 && !item.route_path) || !item.route_path) {
    return false
  }
  return !knownRoutesSet.has(item.route_path.trim().replace(/\/+$/, '') || '/')
}

/**
 * Checks whether a menu entry matches a localized search term.
 *
 * @param {Record<string, any>} item Menu item or header row
 * @param {string} query Search text
 * @returns {boolean} True when entry matches query
 */
export function matchesMenuTreeSearch(item, query) {
  const q = String(query || '').trim().toLocaleLowerCase('tr')
  if (!q) {
    return true
  }
  const localizedTitles = Object.values(item.title_lang || {}).join(' ')
  return `${item.title || ''} ${localizedTitles} ${item.route_path || ''} ${item.permission_name || ''}`.toLocaleLowerCase('tr').includes(q)
}

/**
 * Checks whether a menu group or any of its child items match the search query.
 *
 * @param {Record<string, any>} group Grouped menu block `{ header, items }`
 * @param {string} query Search text
 * @returns {boolean} True when the group card should stay visible
 */
export function isGroupVisibleInTree(group, query) {
  return !String(query || '').trim()
    || matchesMenuTreeSearch(group.header, query)
    || (Array.isArray(group.items) && group.items.some((sub) => matchesMenuTreeSearch(sub, query)))
}

/**
 * Filters sub-items within a menu group by the active search query.
 *
 * @param {Record<string, any>} group Grouped menu block `{ header, items }`
 * @param {string} query Search text
 * @returns {Array<Object>} Matching sub-items
 */
export function filterMenuSubItems(group, query) {
  if (!Array.isArray(group.items)) {
    return []
  }
  if (!String(query || '').trim() || matchesMenuTreeSearch(group.header, query)) {
    return group.items
  }
  return group.items.filter((sub) => matchesMenuTreeSearch(sub, query))
}

/**
 * Resolves wrapper CSS classes for a draggable menu group container.
 *
 * @param {Record<string, any>} group Menu group `{ header, items }`
 * @param {number} gIndex Group index
 * @param {number|null} activeId Currently edited item ID
 * @param {number|null} draggedHeaderIndex Currently dragged header index
 * @param {number|null} dragOverHeaderIndex Currently hovered drop header index
 * @returns {Array<string>} Class list
 */
export function getMenuGroupWrapClasses(group, gIndex, activeId, draggedHeaderIndex, dragOverHeaderIndex) {
  return [
    'rounded-md border transition-all duration-200 overflow-hidden',
    Number(activeId) === Number(group.header.id) ? 'ring-2 ring-primary border-primary bg-lightprimary/40' : '',
    draggedHeaderIndex === gIndex ? 'opacity-40 border-dashed border-primary bg-lightprimary/40' : 'border-ld bg-lightgray/50 dark:bg-darkgray/30',
    dragOverHeaderIndex === gIndex && draggedHeaderIndex !== gIndex ? 'ring-2 ring-primary border-primary bg-lightprimary/50' : ''
  ]
}

/**
 * Resolves wrapper CSS classes for a draggable sub-menu item row.
 *
 * @param {Record<string, any>} item Sub-menu item
 * @param {number} gIndex Parent group index
 * @param {number} iIndex Item index inside group
 * @param {number|null} activeId Currently edited item ID
 * @param {Record<string, any>|null} draggedItem Active dragged item descriptor
 * @param {Record<string, any>|null} dragOverItem Active drop target descriptor
 * @returns {Array<string>} Class list
 */
export function getMenuSubItemWrapClasses(item, gIndex, iIndex, activeId, draggedItem, dragOverItem) {
  return [
    'p-2.5 rounded-md border flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 transition-all duration-200',
    Number(activeId) === Number(item.id) ? 'ring-2 ring-primary border-primary bg-lightprimary/50' : '',
    draggedItem && draggedItem.gIndex === gIndex && draggedItem.iIndex === iIndex ? 'opacity-40 border-dashed border-primary bg-lightprimary/40' : 'bg-white dark:bg-dark border-ld hover:border-primary/40',
    dragOverItem && dragOverItem.gIndex === gIndex && dragOverItem.iIndex === iIndex ? 'ring-2 ring-primary border-primary bg-lightprimary/50' : ''
  ]
}

/**
 * Resolves active/passive status pill CSS classes.
 *
 * @param {boolean|number} isActive Active state flag
 * @param {boolean} [interactive=true] Whether the status badge can be clicked
 * @returns {Array<string>} Class list
 */
export function getMenuStatusBadgeClasses(isActive, interactive = true) {
  return [
    'px-2.5 py-0.5 rounded-full text-xs font-bold border inline-flex items-center gap-1 transition',
    interactive ? 'cursor-pointer hover:opacity-80' : 'cursor-default',
    isActive ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30'
  ]
}

/**
 * Resolves the parent header object `{ title, icon, color }` for an active submenu form.
 *
 * @param {Record<string, any>} form Active menu form state
 * @param {Array<Object>} menuTree Current grouped sidebar menu tree
 * @returns {{ title: string, icon: string, color: string }|null} Parent header metadata or null
 */
export function resolveParentHeaderMeta(form, menuTree = []) {
  if (Number(form?.is_header) === 1 || !form?.parent_id || Number(form.parent_id) <= 0) {
    return null
  }
  const group = (menuTree || []).find((g) => Number(g?.header?.id) === Number(form.parent_id))
  if (!group?.header) {
    return null
  }
  return {
    title: group.header.title || '',
    icon: group.header.icon || 'pi pi-folder',
    color: normalizeMenuColorKey(group.header.color, 'brand')
  }
}

/**
 * Resolves the automatic fallback color key for the currently edited form.
 *
 * @param {Record<string, any>} form Active menu form state
 * @param {Array<Object>} menuTree Current grouped sidebar menu tree
 * @returns {string} Canonical fallback color key
 */
export function resolveDefaultMenuColor(form, menuTree = []) {
  const parentMeta = resolveParentHeaderMeta(form, menuTree)
  return parentMeta ? parentMeta.color : normalizeMenuColorKey(form?.default_color, 'brand')
}

/**
 * Resolves the effective live color (custom selection or automatic default).
 *
 * @param {Record<string, any>} form Active menu form state
 * @param {Array<Object>} menuTree Current grouped sidebar menu tree
 * @returns {string} Canonical effective color key
 */
export function resolveEffectiveMenuColor(form, menuTree = []) {
  return normalizeMenuColorKey(form?.icon_color, '') || resolveDefaultMenuColor(form, menuTree)
}

/**
 * Formats an audit log timestamp string as `DD.MM.YYYY HH:MM`.
 *
 * @param {string|null|undefined} rawDate Raw SQL timestamp
 * @returns {string} Formatted date/time label
 */
export function formatAuditDateTime(rawDate) {
  const str = String(rawDate || '').trim()
  const match = str.match(/^(\d{4})-(\d{2})-(\d{2})(?:\s+(\d{2}:\d{2}))?/)
  if (!match) {
    return str || '-'
  }
  return `${match[3]}.${match[2]}.${match[1]}${match[4] ? ` ${match[4]}` : ''}`
}

/**
 * Formats one side (`old` or `new`) of a structured audit diff value cleanly.
 *
 * @param {Record<string, any>} diff Diff descriptor `{ old, new }`
 * @param {'old'|'new'} side Diff side to format
 * @returns {string} Display text
 */
export function formatAuditDiffValue(diff, side) {
  if (!diff || typeof diff !== 'object') {
    return '-'
  }
  const val = diff[side]
  if (val === null || val === undefined || val === '') {
    return '-'
  }
  return typeof val === 'object' ? JSON.stringify(val) : String(val)
}
