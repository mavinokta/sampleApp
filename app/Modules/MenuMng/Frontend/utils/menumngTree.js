/**
 * MenuMng Pure Tree & State Helpers (`menumngTree.js`)
 *
 * Isolates stateless tree reordering, collapse-map construction, initial hydration
 * resolution, and title-language syncing helpers for `UserMngMenu.vue`.
 */

/**
 * Resolves initial reactive payload fields from SSR `initData` with `appMemoryCache` fallback.
 *
 * @param {Record<string, any>} initData SSR JSON payload from `#menumng-init-state`
 * @param {Record<string, any>} cached   In-memory SWR cache snapshot
 *
 * @returns {Record<string, any>} Resolved plain initial arrays and flags
 */
export function resolveInitialMenuState(initData, cached) {
  const init = initData && typeof initData === 'object' ? initData : {}
  const mem = cached && typeof cached === 'object' ? cached : {}
  const defaultLanguages = [
    { code: 'tr', name: { tr: 'Türkçe', en: 'Turkish', de: 'Türkisch' }, order: 1, status: 1 },
    { code: 'en', name: { tr: 'İngilizce', en: 'English', de: 'Englisch' }, order: 2, status: 1 },
    { code: 'de', name: { tr: 'Almanca', en: 'German', de: 'Deutsch' }, order: 3, status: 1 }
  ]

  const canAction = typeof init.canAction === 'boolean' ? init.canAction : Boolean(mem.canAction)
  const canViewDetails = typeof init.canViewDetails === 'boolean'
    ? init.canViewDetails
    : Boolean(mem.canViewDetails || canAction)

  let resolvedLanguages = defaultLanguages
  if (Array.isArray(init.languages) && init.languages.length) {
    resolvedLanguages = init.languages
  } else if (Array.isArray(mem.languages) && mem.languages.length) {
    resolvedLanguages = mem.languages
  }

  return {
    canAction,
    canViewDetails,
    menuTree: Array.isArray(init.menuTree) && init.menuTree.length ? init.menuTree : (mem.menuTree || []),
    headers: Array.isArray(init.headers) && init.headers.length ? init.headers : (mem.headers || []),
    languages: resolvedLanguages,
    allPermissions: Array.isArray(init.allPermissions) ? init.allPermissions : (mem.allPermissions || []),
    availableIcons: Array.isArray(init.availableIcons) && init.availableIcons.length ? init.availableIcons : (mem.availableIcons || []),
    controllerRoutesMap: init.controllerRoutesMap && typeof init.controllerRoutesMap === 'object' ? init.controllerRoutesMap : (mem.controllerRoutesMap || {}),
    auditLogs: Array.isArray(init.auditLogs) ? init.auditLogs : (mem.auditLogs || [])
  }
}

/**
 * Synchronizes the edited primary title into the active locale slot of `title_lang`.
 *
 * @param {Record<string, any>} form       Active menu form object
 * @param {string}              localeCode Active UI locale code
 *
 * @returns {void}
 */
export function syncTitleLangFromPrimary(form, localeCode) {
  if (!form || typeof form !== 'object') {
    return
  }
  if (!form.title_lang || typeof form.title_lang !== 'object') {
    form.title_lang = {}
  }
  const cur = String(localeCode || 'tr').toLocaleLowerCase('tr')
  form.title_lang[cur] = form.title
  if (!form.title_lang.tr) {
    form.title_lang.tr = form.title
  }
}

/**
 * Synchronizes localized `title_lang` edits back to primary `title` when editing active locale or empty `'tr'`.
 *
 * @param {Record<string, any>} form       Active menu form object
 * @param {string}              editedCode Edited language code
 * @param {string}              localeCode Active UI locale code
 *
 * @returns {void}
 */
export function syncPrimaryFromTitleLang(form, editedCode, localeCode) {
  if (!form || typeof form !== 'object' || !form.title_lang) {
    return
  }
  const cur = String(localeCode || 'tr').toLocaleLowerCase('tr')
  if (editedCode === cur || (editedCode === 'tr' && !form.title)) {
    form.title = form.title_lang[editedCode] || ''
  }
}

/**
 * Updates default color and auto sort order when switching the parent header dropdown.
 *
 * @param {Record<string, any>}        form     Active menu form object
 * @param {Array<Record<string, any>>} menuTree Current hierarchy tree groups
 *
 * @returns {void}
 */
export function applyParentHeaderDefaults(form, menuTree) {
  if (!form || !Array.isArray(menuTree)) {
    return
  }
  const group = menuTree.find((g) => Number(g.header.id) === Number(form.parent_id))
  if (form.parent_id && Number(form.parent_id) > 0) {
    form.default_color = group?.header?.color || 'brand'
  }
  if (!form.id) {
    form.sort_order = (form.parent_id && Number(form.parent_id) > 0)
      ? ((group?.items ? group.items.length : 0) + 1)
      : (menuTree.length + 1)
  }
}

/**
 * Builds a collapse-state map for collapsible group headers (`is_header == 1 && !route_path`).
 *
 * @param {Array<Record<string, any>>} menuTree    Current hierarchy tree groups
 * @param {boolean}                    targetState Desired collapsed flag
 *
 * @returns {Record<number, boolean>} Map keyed by header ID
 */
export function buildCollapsedGroupMap(menuTree, targetState) {
  const next = {}
  ;(menuTree || []).forEach((g) => {
    if (g && g.header && Number(g.header.is_header) === 1 && !g.header.route_path) {
      next[g.header.id] = Boolean(targetState)
    }
  })
  return next
}

/**
 * Reorders a root header group inside `menuTree` when source and target indexes differ.
 *
 * @param {Array<Record<string, any>>} menuTree  Mutable hierarchy tree array
 * @param {number|null}                fromIndex Source group index
 * @param {number|null}                toIndex   Destination group index
 *
 * @returns {boolean} True when array order changed
 */
export function reorderRootHeaderGroup(menuTree, fromIndex, toIndex) {
  if (!Array.isArray(menuTree) || fromIndex === null || toIndex === null || fromIndex === toIndex) {
    return false
  }
  const movedGroup = menuTree.splice(fromIndex, 1)[0]
  if (!movedGroup) {
    return false
  }
  menuTree.splice(toIndex, 0, movedGroup)
  return true
}

/**
 * Relocates a sub-menu item inside `menuTree` (either at a target slot or appended to a group).
 *
 * @param {Array<Record<string, any>>} menuTree Mutable hierarchy tree array
 * @param {number}                     srcG     Source group index
 * @param {number}                     srcI     Source item index
 * @param {number}                     targetG  Target group index
 * @param {number|null}                targetI  Optional target item index (`null` appends to group)
 *
 * @returns {boolean} True when item moved cleanly
 */
export function relocateSubMenuItem(menuTree, srcG, srcI, targetG, targetI = null) {
  if (!Array.isArray(menuTree) || !menuTree[srcG]?.items || !menuTree[targetG]) {
    return false
  }
  const [moved] = menuTree[srcG].items.splice(srcI, 1)
  if (!moved) {
    return false
  }
  moved.parent_id = menuTree[targetG].header.id
  if (!Array.isArray(menuTree[targetG].items)) {
    menuTree[targetG].items = []
  }
  if (targetI === null || targetI === undefined) {
    menuTree[targetG].items.push(moved)
  } else {
    menuTree[targetG].items.splice(targetI, 0, moved)
  }
  return true
}

/**
 * Applies background-fetched `/menumng/state` fields onto reactive Vue refs without clobbering dirty edits.
 *
 * @param {Record<string, any>} refs          Reactive ref map from `UserMngMenu.vue`
 * @param {Record<string, any>} data          Parsed server JSON response
 * @param {boolean}             isEditorDirty Whether the editor currently holds unsaved changes
 *
 * @returns {void}
 */
export function syncFetchedStateToRefs(refs, data, isEditorDirty) {
  if (!data?.success) {
    return
  }
  if (typeof data.canAction === 'boolean') {
    refs.canAction.value = data.canAction
  }
  if (typeof data.canViewDetails === 'boolean') {
    refs.canViewDetails.value = data.canViewDetails
  }
  if (!isEditorDirty && Array.isArray(data.menuTree)) {
    refs.menuTree.value = data.menuTree
  }
  if (!isEditorDirty && Array.isArray(data.headers)) {
    refs.headers.value = data.headers
  }
  if (Array.isArray(data.languages) && data.languages.length) {
    refs.languages.value = data.languages
  }
  if (Array.isArray(data.allPermissions)) {
    refs.allPermissions.value = data.allPermissions
  }
  if (Array.isArray(data.availableIcons)) {
    refs.rawAvailableIcons.value = data.availableIcons
  }
  if (data.controllerRoutesMap && typeof data.controllerRoutesMap === 'object') {
    refs.controllerRoutesMap.value = data.controllerRoutesMap
  }
  if (Array.isArray(data.auditLogs)) {
    refs.auditLogs.value = data.auditLogs
  }
}

/**
 * Scrolls the editor container to the top and brings `#menu-editor-card` into view on narrow screens.
 *
 * @returns {void}
 */
export function scrollMenuEditorIntoView() {
  document.getElementById('menu-editor-scroll')?.scrollTo({ top: 0, behavior: 'smooth' })
  const el = document.getElementById('menu-editor-card')
  if (el && window.innerWidth < 1024) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

/**
 * Selects the first available route for a picked controller and applies auto-suggestions.
 *
 * @param {Array<Record<string, any>>} routes        Route entries for the selected controller
 * @param {Record<string, any>}        form          Active editor form object
 * @param {string}                     lastAutoTitle Previous auto-filled title
 * @param {Function}                   applySuggest  Suggestion helper (`applyRouteSuggestionsToForm`)
 *
 * @returns {{ routePath: string|null, lastAutoTitle: string }} Selected route path and updated auto-title
 */
export function applyControllerRouteSelection(routes, form, lastAutoTitle, applySuggest) {
  if (!Array.isArray(routes) || routes.length === 0) {
    return { routePath: null, lastAutoTitle }
  }
  const first = routes[0]
  form.route_path = first.path
  return {
    routePath: first.path,
    lastAutoTitle: applySuggest(form, first, lastAutoTitle)
  }
}

/**
 * Applies route path and auto-suggestions when a specific controller route is chosen.
 *
 * @param {string|null}                selectedPath  Selected route path value
 * @param {Array<Record<string, any>>} routes        Available route entries
 * @param {Record<string, any>}        form          Active editor form object
 * @param {string}                     lastAutoTitle Previous auto-filled title
 * @param {Function}                   applySuggest  Suggestion helper (`applyRouteSuggestionsToForm`)
 *
 * @returns {string} Updated auto-filled title marker
 */
export function applyRouteDropdownSelection(selectedPath, routes, form, lastAutoTitle, applySuggest) {
  if (!selectedPath) {
    return lastAutoTitle
  }
  form.route_path = selectedPath
  const found = (routes || []).find((r) => r.path === selectedPath)
  if (!found) {
    return lastAutoTitle
  }
  return applySuggest(form, found, lastAutoTitle)
}

/**
 * Opens an editor preset (`header`, `standalone`, or `subitem`) when creating a new menu entry.
 *
 * @param {'header'|'standalone'|'subitem'} kind         Creation mode
 * @param {Array<Record<string, any>>}      menuTree     Current menu hierarchy
 * @param {Record<string, any>|null}        parentHeader Optional parent header object for sub-items
 * @param {Function}                        createBlank  Factory (`createBlankMenuFormState`)
 *
 * @returns {Record<string, any>} Initialized form state object
 */
export function buildCreateMenuPreset(kind, menuTree, parentHeader, createBlank) {
  const tree = Array.isArray(menuTree) ? menuTree : []
  if (kind === 'header') {
    return createBlank({ is_header: 1, header_type: 'group', icon: 'pi pi-folder', sort_order: tree.length + 1 })
  }
  if (kind === 'subitem' && parentHeader) {
    const pId = Number(parentHeader.id)
    const targetGroup = tree.find((g) => Number(g.header.id) === pId)
    return createBlank({
      parent_id: pId,
      default_color: parentHeader.color || 'brand',
      sort_order: (targetGroup?.items ? targetGroup.items.length : 0) + 1
    })
  }
  return createBlank({ sort_order: tree.length + 1 })
}

/**
 * Creates drag-and-drop handlers for menu headers and sub-items inside `UserMngMenu.vue`.
 *
 * @param {Record<string, any>} ctx Reactive refs (`canAction`, `savingReorder`, `isSearchingTree`, `menuTree`, `draggedType`, `draggedHeaderIndex`, `dragOverHeaderIndex`, `draggedItemInfo`, `dragOverItemInfo`, `saveReorder`)
 *
 * @returns {Record<string, Function>} Drag event handlers
 */
export function createTreeDragHandlers(ctx) {
  const resetDragState = () => {
    ctx.draggedType.value = null
    ctx.draggedHeaderIndex.value = null
    ctx.dragOverHeaderIndex.value = null
    ctx.draggedItemInfo.value = null
    ctx.dragOverItemInfo.value = null
  }
  const onHeaderDragStart = (e, gIndex) => {
    if (!ctx.canAction.value || ctx.savingReorder.value || ctx.isSearchingTree.value || ctx.draggedType.value === 'item') {
      return
    }
    if (e.target.closest('button') || e.target.closest('a') || e.target.closest('input')) {
      e.preventDefault()
      return
    }
    ctx.draggedType.value = 'header'
    ctx.draggedHeaderIndex.value = gIndex
    e.dataTransfer.effectAllowed = 'move'
  }
  const onHeaderDragOver = (e, gIndex) => {
    if (ctx.canAction.value && !ctx.isSearchingTree.value && ctx.draggedType.value === 'header' && ctx.draggedHeaderIndex.value !== gIndex) {
      e.preventDefault()
      ctx.dragOverHeaderIndex.value = gIndex
    }
  }
  const onHeaderDrop = (e, targetGIndex) => {
    e.preventDefault()
    if (ctx.canAction.value && !ctx.isSearchingTree.value && ctx.draggedType.value === 'header' && reorderRootHeaderGroup(ctx.menuTree.value, ctx.draggedHeaderIndex.value, targetGIndex)) {
      ctx.saveReorder()
    }
    resetDragState()
  }
  const onItemDragStart = (e, gIndex, iIndex) => {
    if (!ctx.canAction.value || ctx.savingReorder.value || ctx.isSearchingTree.value) {
      return
    }
    ctx.draggedType.value = 'item'
    ctx.draggedItemInfo.value = { gIndex, iIndex, item: ctx.menuTree.value[gIndex].items[iIndex] }
    e.dataTransfer.effectAllowed = 'move'
  }
  const onItemDragOver = (e, gIndex, iIndex) => {
    if (ctx.canAction.value && !ctx.isSearchingTree.value && ctx.draggedType.value === 'item') {
      e.preventDefault()
      ctx.dragOverItemInfo.value = { gIndex, iIndex }
    }
  }
  const onItemDrop = (e, targetGIndex, targetIIndex) => {
    e.preventDefault()
    if (ctx.canAction.value && !ctx.isSearchingTree.value && ctx.draggedType.value === 'item' && ctx.draggedItemInfo.value) {
      if (relocateSubMenuItem(ctx.menuTree.value, ctx.draggedItemInfo.value.gIndex, ctx.draggedItemInfo.value.iIndex, targetGIndex, targetIIndex)) {
        ctx.saveReorder()
      }
    }
    resetDragState()
  }
  const onSubitemAreaDrop = (e, targetGIndex) => {
    if (ctx.canAction.value && !ctx.isSearchingTree.value && ctx.draggedType.value === 'item' && ctx.draggedItemInfo.value) {
      if ((!ctx.dragOverItemInfo.value || ctx.dragOverItemInfo.value.gIndex !== targetGIndex) && relocateSubMenuItem(ctx.menuTree.value, ctx.draggedItemInfo.value.gIndex, ctx.draggedItemInfo.value.iIndex, targetGIndex)) {
        ctx.saveReorder()
      }
    }
    resetDragState()
  }
  return { resetDragState, onHeaderDragStart, onHeaderDragOver, onHeaderDrop, onItemDragStart, onItemDragOver, onItemDrop, onSubitemAreaDrop }
}

/**
 * Resolves initial `MenuLangMngList` language rows cleanly from SSR, cache, or default fallback.
 *
 * @param {Record<string, any>}        initData SSR hydration payload
 * @param {Record<string, any>}        cached   Memory cache payload
 * @param {Array<Record<string, any>>} fallback Fallback language descriptors
 * @param {Function}                   normalizer Row normalizer function
 *
 * @returns {Array<Record<string, any>>} Normalized initial language rows
 */
export function resolveInitialLangRows(initData, cached, fallback, normalizer) {
  if (Array.isArray(initData?.allLanguages) && initData.allLanguages.length) {
    return normalizer(initData.allLanguages)
  }
  if (Array.isArray(cached?.allLanguages) && cached.allLanguages.length) {
    return normalizer(cached.allLanguages)
  }
  return fallback
}

/**
 * Collects all menu headers and child items across the full `menuTree` for bulk translation saving.
 *
 * @param {Array<Record<string, any>>} menuTree Grouped menu tree
 *
 * @returns {Array<{ id: number, title: string, title_lang: Record<string, string>, is_active: number }>} Flattened payload items
 */
export function collectAllLangMenuItems(menuTree) {
  const flat = []
  ;(menuTree || []).forEach((g) => {
    if (!g?.header) {
      return
    }
    const pushNode = (node) => {
      flat.push({
        id: node.id,
        title: (node.title_lang && node.title_lang.tr) || node.title || '',
        title_lang: node.title_lang || {},
        is_active: Number(node.is_active ? 1 : 0)
      })
    }
    pushNode(g.header)
    ;(g.items || []).forEach((sub) => pushNode(sub))
  })
  return flat
}

/**
 * Checks whether switching between `languageOptions` and translation groups would hide unsaved edits.
 *
 * @param {string}                     savedSnapshotStr Serialized baseline snapshot JSON
 * @param {Array<Record<string, any>>} menuTree         Current reactive menuTree
 * @param {Array<Record<string, any>>} allLanguages     Current reactive allLanguages
 * @param {string}                     currentKey       Current group key
 * @param {string}                     nextKey          Destination group key
 *
 * @returns {boolean} True when switching across incompatible editing modes while dirty
 */
export function isOppositeLangModeDirty(savedSnapshotStr, menuTree, allLanguages, currentKey, nextKey) {
  if (currentKey === nextKey || (!currentKey && !nextKey)) {
    return false
  }
  const switchingAcrossModes = currentKey === 'languageOptions' || nextKey === 'languageOptions'
  if (!switchingAcrossModes) {
    return false
  }
  try {
    const saved = JSON.parse(savedSnapshotStr || '{}')
    if (currentKey === 'languageOptions') {
      return JSON.stringify(allLanguages || []) !== JSON.stringify(saved.allLanguages || [])
    }
    return JSON.stringify(menuTree || []) !== JSON.stringify(saved.menuTree || [])
  } catch {
    return false
  }
}


