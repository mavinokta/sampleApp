<script setup>
/**
 * UserMngMenu.vue (Standalone MenuMng Sidebar Menu Hierarchy, Editor & Audit Manager View)
 *
 * Renders the dual-tab (`/menumng?tab=tree|audit`) sidebar hierarchy workspace,
 * coordinates drag-and-drop ordering, live toggles, split-pane editor dirty-guards,
 * and icon/delete/unsaved modals.
 */
import { computed, onMounted, onUnmounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import MenuMngEditorPanel from './MenuMngEditorPanel.vue'
import MenuMngModalsAndAudit from './MenuMngModalsAndAudit.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import { appMemoryCache, usePageRouter } from '@/composables/usePageRouter'
import {
  MENUMNG_API,
  applyRouteSuggestionsToForm,
  buildKnownRoutesSet,
  buildMenuEditFormState,
  buildMenuReorderOrders,
  buildMenuSaveFormData,
  buildUsedMenuPathsSet,
  checkControllerUsedInMenu,
  createBlankMenuFormState,
  filterMenuSubItems,
  findControllerAndRouteForPath,
  getMenuGroupWrapClasses,
  getMenuStatusBadgeClasses,
  getMenuSubItemWrapClasses,
  getTreeIconBoxClasses,
  isGroupHeader,
  isGroupVisibleInTree,
  isMenuRouteBroken,
  mapToPrimeIcon,
  normalizeMenuIcons,
  readMenuMngInitState,
  serializeMenuFormState
} from '../utils/menumngApi'
import {
  applyControllerRouteSelection,
  applyParentHeaderDefaults,
  applyRouteDropdownSelection,
  buildCollapsedGroupMap,
  buildCreateMenuPreset,
  createTreeDragHandlers,
  resolveInitialMenuState,
  scrollMenuEditorIntoView,
  syncFetchedStateToRefs,
  syncPrimaryFromTitleLang,
  syncTitleLangFromPrimary
} from '../utils/menumngTree'
import { isMenuMngCancel, menumngFetchJson, syncMenuMngCsrf } from '../utils/menumngHttp'

const { t, currentLang } = useI18n()
const { addToast: pushToast } = useToast()
const { navigateTo } = usePageRouter()

const CACHE_KEY = 'menumng:state'
const initData = readMenuMngInitState()
syncMenuMngCsrf(initData)
if (typeof window !== 'undefined') {
  window.vueData = null
}
const seed = resolveInitialMenuState(initData, appMemoryCache.get(CACHE_KEY) || {})

const canAction = ref(seed.canAction)
const canViewDetails = ref(seed.canViewDetails)
const menuTree = ref(seed.menuTree)
const headers = ref(seed.headers)
const languages = ref(seed.languages)
const allPermissions = ref(seed.allPermissions)
const rawAvailableIcons = ref(seed.availableIcons)
const controllerRoutesMap = ref(seed.controllerRoutesMap)
const auditLogs = ref(seed.auditLogs)

/** Normalizes active URL `?tab=` parameter. @param {string|null|undefined} rawTab @returns {'tree'|'audit'} */
const normalizeTab = (rawTab) => (rawTab === 'audit' && canViewDetails.value) ? 'audit' : 'tree'

const activeTab = ref(typeof window !== 'undefined' ? normalizeTab(new URLSearchParams(window.location.search).get('tab')) : 'tree')
const normalizedIcons = computed(() => normalizeMenuIcons(rawAvailableIcons.value))
const treeSearchQuery = ref('')
const isSearchingTree = computed(() => treeSearchQuery.value.trim() !== '')
const collapsedGroups = ref({})
const lastAutoTitle = ref('')
const selectedController = ref(null)
const selectedRoute = ref(null)

const blankInitial = createBlankMenuFormState({ sort_order: (menuTree.value.length || 0) + 1 })
const activeForm = ref(blankInitial)
const savedFormSnapshot = ref(serializeMenuFormState(blankInitial))
const isEditorDirty = computed(() => canAction.value && serializeMenuFormState(activeForm.value) !== savedFormSnapshot.value)

const iconModalOpen = ref(false)
const unsavedModalState = ref({ open: false, detail: '', callback: null })
const errorMsg = ref('')
const saving = ref(false)
const savingReorder = ref(false)
const togglingIds = ref({})
const draggedType = ref(null)
const draggedHeaderIndex = ref(null)
const dragOverHeaderIndex = ref(null)
const draggedItemInfo = ref(null)
const dragOverItemInfo = ref(null)
const deleteModalState = ref({ isOpen: false, title: t('MenuMng.delete_modal_title'), itemTitle: '', onConfirm: null })

/** Persists active payload into `appMemoryCache`. @returns {void} */
const saveToMemoryCache = () => {
  appMemoryCache.set(CACHE_KEY, {
    canAction: canAction.value, canViewDetails: canViewDetails.value, menuTree: menuTree.value, headers: headers.value,
    languages: languages.value, allPermissions: allPermissions.value, availableIcons: rawAvailableIcons.value,
    controllerRoutesMap: controllerRoutesMap.value, auditLogs: auditLogs.value
  })
}

if (menuTree.value.length) {
  saveToMemoryCache()
}

/** Applies tree, headers, and audit updates returned by API responses. @param {Record<string, any>} data @returns {void} */
const applyServerTreePayload = (data) => {
  if (Array.isArray(data.menuTree)) {
    menuTree.value = data.menuTree
  }
  if (Array.isArray(data.headers)) {
    headers.value = data.headers
  }
  if (Array.isArray(data.auditLogs)) {
    auditLogs.value = data.auditLogs
  }
  saveToMemoryCache()
}

/** Broadcasts tree update and shows toast on mutation success. @param {Record<string, any>} data @param {string} titleKey @param {string} msgKey @returns {void} */
const notifyTreeMutation = (data, titleKey, msgKey) => {
  applyServerTreePayload(data)
  window.dispatchEvent(new CustomEvent('menu-tree-updated'))
  pushToast({ type: 'success', title: t(titleKey), message: data.message || t(msgKey) })
}

/** Switches Level-1 tab and updates URL `?tab=` query param. @param {'tree'|'audit'} tab @returns {void} */
const setActiveTab = (tab) => {
  activeTab.value = normalizeTab(tab)
  if (typeof window !== 'undefined' && window.history?.replaceState) {
    const url = new URL(window.location.href)
    url.searchParams.set('tab', activeTab.value)
    window.history.replaceState({}, '', url.toString())
  }
}

let fetchStateController = null

/** Refreshes state in background without overwriting active unsaved edits. @returns {Promise<void>} */
const fetchMenuState = async () => {
  if (fetchStateController) {
    fetchStateController.abort()
  }
  fetchStateController = new AbortController()
  try {
    const { data } = await menumngFetchJson(MENUMNG_API.state, { signal: fetchStateController.signal })
    syncFetchedStateToRefs({
      canAction, canViewDetails, menuTree, headers, languages, allPermissions, rawAvailableIcons, controllerRoutesMap, auditLogs
    }, data, isEditorDirty.value)
    if (data?.success) {
      saveToMemoryCache()
    }
  } catch (err) {
    if (!isMenuMngCancel(err)) {
      // Silent background SWR refresh
    }
  }
}

const hasRouteMap = computed(() => Object.keys(controllerRoutesMap.value || {}).length > 0)
const allKnownRoutesSet = computed(() => buildKnownRoutesSet(controllerRoutesMap.value))
const usedMenuPaths = computed(() => buildUsedMenuPathsSet(menuTree.value))
const isRouteBroken = (item) => isMenuRouteBroken(item, allKnownRoutesSet.value, hasRouteMap.value)
const isGroupVisible = (group) => isGroupVisibleInTree(group, treeSearchQuery.value)
const hasVisibleMenuGroups = computed(() => (menuTree.value || []).some((g) => isGroupVisible(g)))
const getFilteredSubItems = (group) => filterMenuSubItems(group, treeSearchQuery.value)
const isGroupCollapsed = (headerId) => treeSearchQuery.value.trim() === '' && Boolean(collapsedGroups.value[headerId])
const toggleGroupCollapse = (headerId) => {
  collapsedGroups.value = { ...collapsedGroups.value, [headerId]: !collapsedGroups.value[headerId] }
}
const areAllCollapsed = computed(() => {
  const groupHeaders = (menuTree.value || []).filter((g) => Number(g.header.is_header) === 1 && !g.header.route_path)
  return groupHeaders.length > 0 && groupHeaders.every((g) => Boolean(collapsedGroups.value[g.header.id]))
})
const toggleCollapseAll = () => {
  collapsedGroups.value = buildCollapsedGroupMap(menuTree.value, !areAllCollapsed.value)
}
const isRouteUsed = (path) => Boolean(path && usedMenuPaths.value.has(path.trim().replace(/\/+$/, '') || '/'))
const isControllerUsed = (cName) => checkControllerUsedInMenu(cName, controllerRoutesMap.value, usedMenuPaths.value)
const controllerNames = computed(() => Object.keys(controllerRoutesMap.value).map((k) => ({ label: k, value: k, isUsed: isControllerUsed(k) })))
const availableRoutes = computed(() => {
  if (!selectedController.value) {
    return []
  }
  return (controllerRoutesMap.value[selectedController.value] || []).map((r) => ({ ...r, isUsed: isRouteUsed((r.path || '').trim().replace(/\/+$/, '') || '/') }))
})

/** Selects first route of newly picked controller. @returns {void} */
const onControllerChange = () => {
  const res = applyControllerRouteSelection(availableRoutes.value, activeForm.value, lastAutoTitle.value, applyRouteSuggestionsToForm)
  selectedRoute.value = res.routePath
  lastAutoTitle.value = res.lastAutoTitle
}

/** Applies route suggestion when route dropdown changes. @returns {void} */
const onRouteSelect = () => {
  lastAutoTitle.value = applyRouteDropdownSelection(selectedRoute.value, availableRoutes.value, activeForm.value, lastAutoTitle.value, applyRouteSuggestionsToForm)
}

const parentHeaderOptions = computed(() => [
  { id: 0, title: t('MenuMng.parent_none_option') },
  ...headers.value.filter((h) => Number(h.id) !== Number(activeForm.value.id)).map((h) => ({ id: Number(h.id), title: h.title }))
])
const onParentChange = () => applyParentHeaderDefaults(activeForm.value, menuTree.value)

const {
  resetDragState, onHeaderDragStart, onHeaderDragOver, onHeaderDrop,
  onItemDragStart, onItemDragOver, onItemDrop, onSubitemAreaDrop
} = createTreeDragHandlers({
  canAction, savingReorder, isSearchingTree, menuTree, draggedType,
  draggedHeaderIndex, dragOverHeaderIndex, draggedItemInfo, dragOverItemInfo,
  saveReorder: () => saveReorder()
})

/** Persists reordered tree via `POST /menumng/reorder`. @returns {Promise<void>} */
const saveReorder = async () => {
  if (!canAction.value || savingReorder.value) {
    return
  }
  const prevTree = JSON.parse(JSON.stringify(menuTree.value))
  savingReorder.value = true
  errorMsg.value = ''
  try {
    const orders = buildMenuReorderOrders(menuTree.value)
    const { data } = await menumngFetchJson(MENUMNG_API.reorder, { method: 'POST', body: { orders } })
    if (data.success) {
      notifyTreeMutation(data, 'MenuMng.toast_success_title', 'MenuMng.reorder_saved_msg')
    } else {
      menuTree.value = prevTree
      errorMsg.value = data.message || t('MenuMng.reorder_failed')
      fetchMenuState()
    }
  } catch {
    menuTree.value = prevTree
    errorMsg.value = t('MenuMng.reorder_conn_error')
    fetchMenuState()
  } finally {
    savingReorder.value = false
  }
}

/** Synchronizes primary title into active locale slot. @returns {void} */
const onPrimaryTitleInput = () => syncTitleLangFromPrimary(activeForm.value, currentLang.value || 'tr')

/** Synchronizes localized title back into primary title field. @param {string} code @returns {void} */
const onLangTitleInput = (code) => syncPrimaryFromTitleLang(activeForm.value, code, currentLang.value || 'tr')

/** Applies a fresh editor form state and resets the dirty baseline snapshot. @param {Record<string, any>} nextForm @returns {void} */
const applyEditorFormState = (nextForm) => {
  lastAutoTitle.value = ''
  activeForm.value = nextForm
  savedFormSnapshot.value = serializeMenuFormState(nextForm)
}

/** Guards form switching when unsaved changes exist. @param {string} detail @param {Function} fn @returns {void} */
const guardUnsavedSwitch = (detail, fn) => {
  if (!isEditorDirty.value) {
    fn()
    return
  }
  unsavedModalState.value = { open: true, detail, callback: fn }
}

/** Confirms discarding edits and runs pending callback. @returns {void} */
const confirmDiscardChanges = () => {
  const cb = unsavedModalState.value.callback
  unsavedModalState.value = { open: false, detail: '', callback: null }
  if (typeof cb === 'function') {
    cb()
  }
}

/** Closes unsaved-changes modal without discarding edits. @returns {void} */
const cancelDiscardChanges = () => {
  unsavedModalState.value = { open: false, detail: '', callback: null }
}

const resetForm = () => guardUnsavedSwitch(activeForm.value.title || t('MenuMng.new_menu_item'), () => {
  selectedController.value = null
  selectedRoute.value = null
  applyEditorFormState(createBlankMenuFormState({ sort_order: menuTree.value.length + 1 }))
})

/** Opens editor form in create mode for headers, standalone items, or sub-items. @param {'header'|'standalone'|'subitem'} kind @param {string} detail @param {Record<string, any>|null} parentHeader @returns {void} */
const launchCreatePreset = (kind, detail, parentHeader = null) => {
  if (!canAction.value) {
    return
  }
  guardUnsavedSwitch(detail, () => {
    setActiveTab('tree')
    selectedController.value = null
    selectedRoute.value = null
    applyEditorFormState(buildCreateMenuPreset(kind, menuTree.value, parentHeader, createBlankMenuFormState))
    scrollMenuEditorIntoView()
  })
}

const openCreateHeaderModal = () => launchCreatePreset('header', t('MenuMng.new_main_header'))
const openCreateStandaloneItemModal = () => launchCreatePreset('standalone', t('MenuMng.new_menu_item'))
const openCreateItemModal = (parentHeader) => launchCreatePreset('subitem', parentHeader.title || t('MenuMng.sub_item'), parentHeader)

/** Loads an existing header or sub-item into editor. @param {Record<string, any>} item @returns {void} */
const openEditModal = (item) => {
  if (!canAction.value) {
    return
  }
  guardUnsavedSwitch(item.title || `#${item.id}`, () => {
    setActiveTab('tree')
    const nextForm = buildMenuEditFormState(item)
    applyEditorFormState(nextForm)
    const match = findControllerAndRouteForPath(nextForm.route_path, controllerRoutesMap.value)
    selectedController.value = match.controller
    selectedRoute.value = match.route
    scrollMenuEditorIntoView()
  })
}

/** Persists active menu form via AJAX POST. @returns {Promise<void>} */
const saveForm = async () => {
  if (!canAction.value || saving.value) {
    return
  }
  if (!activeForm.value.title.trim()) {
    errorMsg.value = t('MenuMng.title_required')
    return
  }
  saving.value = true
  errorMsg.value = ''
  try {
    const wasUpdate = Boolean(activeForm.value.id)
    const formData = buildMenuSaveFormData(activeForm.value)
    const targetUrl = activeForm.value.id ? MENUMNG_API.update(activeForm.value.id) : MENUMNG_API.save
    const { data } = await menumngFetchJson(targetUrl, { method: 'POST', body: formData })
    if (data.success) {
      selectedController.value = null
      selectedRoute.value = null
      applyEditorFormState(createBlankMenuFormState({ sort_order: menuTree.value.length + 1 }))
      notifyTreeMutation(data, 'MenuMng.toast_success_title', wasUpdate ? 'MenuMng.updated_success' : 'MenuMng.created_success')
    } else {
      errorMsg.value = data.message || t('MenuMng.save_error')
      document.querySelector('main')?.scrollTo({ top: 0, behavior: 'smooth' })
    }
  } catch {
    errorMsg.value = t('MenuMng.server_conn_error')
    document.querySelector('main')?.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    saving.value = false
  }
}

/** Dispatches confirmed deletion modal action. @returns {void} */
const executeDelete = () => {
  if (canAction.value && deleteModalState.value.onConfirm) {
    deleteModalState.value.onConfirm()
  }
  deleteModalState.value.isOpen = false
}

/** Prompts confirmation before deleting a menu item or header. @param {Record<string, any>} item @returns {void} */
const confirmDelete = (item) => {
  if (!canAction.value) {
    return
  }
  deleteModalState.value = {
    isOpen: true,
    title: t('MenuMng.delete_modal_title'),
    itemTitle: item.title || item.name || `#${item.id}`,
    onConfirm: async () => {
      try {
        const { data } = await menumngFetchJson(MENUMNG_API.delete(item.id), { method: 'POST' })
        if (data.success) {
          if (Number(activeForm.value.id) === Number(item.id)) {
            applyEditorFormState(createBlankMenuFormState({ sort_order: menuTree.value.length + 1 }))
          }
          notifyTreeMutation(data, 'MenuMng.toast_deleted_title', 'MenuMng.deleted_msg')
        } else {
          pushToast({ type: 'error', title: t('MenuMng.toast_error_title'), message: data.message || t('MenuMng.delete_failed') })
        }
      } catch {
        pushToast({ type: 'error', title: t('MenuMng.toast_conn_error_title'), message: t('MenuMng.delete_error') })
      }
    }
  }
}

/** Toggles item active/passive status with per-row busy lock and rollback on error. @param {Record<string, any>} item @returns {Promise<void>} */
const toggleActiveStatus = async (item) => {
  if (!canAction.value || !item?.id || togglingIds.value[item.id]) {
    return
  }
  const previousActive = Number(item.is_active)
  togglingIds.value = { ...togglingIds.value, [item.id]: true }
  try {
    const { data } = await menumngFetchJson(MENUMNG_API.active(item.id), { method: 'POST' })
    if (data.success) {
      item.is_active = data.is_active
      if (data.updated_at) {
        item.updated_at = data.updated_at
      }
      if (Number(activeForm.value.id) === Number(item.id)) {
        activeForm.value.is_active = data.is_active
        if (data.updated_at) {
          activeForm.value.updated_at = data.updated_at
        }
        savedFormSnapshot.value = serializeMenuFormState(activeForm.value)
      }
      if (Array.isArray(data.auditLogs)) {
        auditLogs.value = data.auditLogs
      }
      saveToMemoryCache()
      window.dispatchEvent(new CustomEvent('menu-tree-updated'))
      pushToast({ type: 'success', title: t('MenuMng.toast_status_title'), message: data.message || t('MenuMng.status_updated_msg') })
    } else {
      item.is_active = previousActive
      pushToast({ type: 'error', title: t('MenuMng.toast_error_title'), message: data.message || t('MenuMng.status_update_failed') })
    }
  } catch {
    item.is_active = previousActive
    pushToast({ type: 'error', title: t('MenuMng.toast_conn_error_title'), message: t('MenuMng.server_conn_error') })
  } finally {
    const nextBusy = { ...togglingIds.value }
    delete nextBusy[item.id]
    togglingIds.value = nextBusy
  }
}

const groupWrapCls = (group, gIndex) => getMenuGroupWrapClasses(group, gIndex, activeForm.value.id, draggedHeaderIndex.value, dragOverHeaderIndex.value)
const subItemWrapCls = (item, gIndex, iIndex) => getMenuSubItemWrapClasses(item, gIndex, iIndex, activeForm.value.id, draggedItemInfo.value, dragOverItemInfo.value)
const statusBadgeCls = (isActive) => getMenuStatusBadgeClasses(isActive, canAction.value)
const handlePopState = () => {
  activeTab.value = normalizeTab(new URLSearchParams(window.location.search).get('tab'))
}
const handleBeforeUnload = (event) => {
  if (isEditorDirty.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

onMounted(() => {
  if (initData.flash?.error) {
    errorMsg.value = String(initData.flash.error)
    pushToast({ type: 'error', title: t('MenuMng.toast_error_title'), message: String(initData.flash.error) })
  } else if (initData.flash?.success) {
    pushToast({ type: 'success', title: t('MenuMng.toast_success_title'), message: String(initData.flash.success) })
  }
  fetchMenuState()
  window.addEventListener('popstate', handlePopState)
  window.addEventListener('beforeunload', handleBeforeUnload)
})
onUnmounted(() => {
  if (fetchStateController) {
    fetchStateController.abort()
  }
  window.removeEventListener('popstate', handlePopState)
  window.removeEventListener('beforeunload', handleBeforeUnload)
})
</script>

<template>
  <div class="py-1 space-y-5 select-text">
    <PageBreadcrumb
      icon="pi pi-bars"
      :pageTitle="t('MenuMng.title')"
      :items="[{ title: t('App.home'), url: '/dashboard' }, { title: t('MenuMng.manifest.menu_header') }, { title: t('MenuMng.breadcrumb') }]"
    >
      <template #actions>
        <div class="flex items-center gap-2">
          <span v-if="!canAction" class="badge-warning inline-flex items-center gap-1.5" :title="t('MenuMng.readonly_reason')">
            <i class="pi pi-lock text-xs"></i>
            <span>{{ t('MenuMng.readonly_badge') }}</span>
          </span>
          <a href="/menulangmng" @click.prevent="navigateTo('/menulangmng')" class="btn">
            <i class="pi pi-globe text-xs"></i>
            <span>{{ t('MenuMng.menu_lang_mng_btn') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <div v-if="!canAction" class="alert-info">
      <i class="pi pi-info-circle text-base shrink-0"></i>
      <span>{{ t('MenuMng.readonly_reason') }}</span>
    </div>

    <div v-if="errorMsg" class="alert-error justify-between">
      <div class="flex items-center gap-2.5">
        <i class="pi pi-exclamation-triangle text-base shrink-0"></i>
        <span>{{ errorMsg }}</span>
      </div>
      <button type="button" @click="errorMsg = ''" :aria-label="t('MenuMng.btn_close')" class="opacity-70 hover:opacity-100 cursor-pointer"><i class="pi pi-times text-xs"></i></button>
    </div>

    <nav v-if="canViewDetails" role="tablist" class="tab-bar">
      <button type="button" role="tab" :aria-selected="activeTab === 'tree'" @click="setActiveTab('tree')" :class="['tab-item', { 'tab-item-active': activeTab === 'tree' }]">
        <i class="pi pi-sitemap text-xs"></i>
        <span>{{ t('MenuMng.tab_tree') }}</span>
      </button>
      <button type="button" role="tab" :aria-selected="activeTab === 'audit'" @click="setActiveTab('audit')" :class="['tab-item', { 'tab-item-active': activeTab === 'audit' }]">
        <i class="pi pi-history text-xs"></i>
        <span>{{ t('MenuMng.tab_audit') }}</span>
        <span class="badge-pill-primary">{{ auditLogs.length }}</span>
      </button>
    </nav>

    <div v-show="activeTab === 'tree'" class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:h-[calc(100vh-14.5rem)] lg:min-h-[540px]">
      <div :class="[canAction ? 'lg:col-span-2' : 'lg:col-span-3', 'card p-0 flex flex-col lg:h-full lg:min-h-0 overflow-hidden']">
        <div class="p-5 pb-3.5 border-b border-ld space-y-3 shrink-0">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h3 class="text-base font-bold text-ld flex items-center gap-2"><i class="pi pi-bars text-primary"></i><span>{{ t('MenuMng.tree_title') }}</span></h3>
              <p class="text-xs text-muted flex flex-wrap items-center gap-2 mt-0.5">
                <span>{{ t('MenuMng.tree_desc') }}</span>
                <span v-if="canAction && !isSearchingTree" class="badge-primary"><i class="pi pi-arrows-alt text-xs"></i><span>{{ t('MenuMng.drag_drop') }}</span></span>
                <span v-else-if="canAction && isSearchingTree" class="badge-warning"><i class="pi pi-info-circle text-xs"></i><span>{{ t('MenuMng.reorder_disabled_while_searching') }}</span></span>
              </p>
            </div>
            <div v-if="canAction" class="flex items-center gap-2">
              <button type="button" @click="openCreateHeaderModal" class="btn-sm"><i class="pi pi-plus text-xs"></i><span>{{ t('MenuMng.new_main_header') }}</span></button>
              <button type="button" @click="openCreateStandaloneItemModal" class="btn-outline-sm"><i class="pi pi-plus text-xs text-primary"></i><span>{{ t('MenuMng.new_menu_item') }}</span></button>
            </div>
          </div>

          <div class="surface-box flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5 p-2.5">
            <div class="relative flex-1">
              <i class="pi pi-search input-icon-left"></i>
              <input type="text" v-model="treeSearchQuery" :placeholder="t('MenuMng.tree_search_placeholder')" :aria-label="t('MenuMng.tree_search_placeholder')" class="form-control pl-8 pr-8 py-1.5 text-xs" />
              <button v-if="treeSearchQuery" type="button" @click="treeSearchQuery = ''" :aria-label="t('App.reset')" class="input-icon-right hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
            </div>
            <button type="button" @click="toggleCollapseAll" class="btn-outline-sm font-semibold shrink-0">
              <i :class="areAllCollapsed ? 'pi pi-angle-double-down' : 'pi pi-angle-double-up'" class="text-xs text-primary"></i>
              <span>{{ areAllCollapsed ? t('MenuMng.expand_all') : t('MenuMng.collapse_all') }}</span>
            </button>
          </div>
        </div>

        <div id="menu-tree-scroll" class="flex-1 overflow-y-auto min-h-0 max-h-[65vh] lg:max-h-none p-5 pt-4 space-y-4 custom-scrollbar">
          <div
            v-for="(group, gIndex) in menuTree"
            :key="group.header.id"
            v-show="isGroupVisible(group)"
            :draggable="canAction && !savingReorder && !isSearchingTree"
            @dragstart="onHeaderDragStart($event, gIndex)"
            @dragover.prevent="onHeaderDragOver($event, gIndex)"
            @dragleave="dragOverHeaderIndex === gIndex && (dragOverHeaderIndex = null)"
            @drop="onHeaderDrop($event, gIndex)"
            @dragend="resetDragState"
            :class="groupWrapCls(group, gIndex)"
          >
            <div class="p-3.5 bg-lightgray/80 dark:bg-darkgray/80 flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 border-b border-ld">
              <div class="flex flex-wrap items-center gap-2 min-w-0">
                <div v-if="canAction && !isSearchingTree" class="cursor-grab active:cursor-grabbing text-muted hover:text-primary p-1 rounded shrink-0" :title="t('MenuMng.drag_header_tooltip')"><i class="pi pi-bars text-sm"></i></div>
                <button v-if="isGroupHeader(group.header)" type="button" @click.stop="toggleGroupCollapse(group.header.id)" class="w-6 h-6 rounded-md flex items-center justify-center text-muted hover:text-primary cursor-pointer shrink-0" :title="isGroupCollapsed(group.header.id) ? t('MenuMng.expand_group') : t('MenuMng.collapse_group')" :aria-label="isGroupCollapsed(group.header.id) ? t('MenuMng.expand_group') : t('MenuMng.collapse_group')" :aria-expanded="!isGroupCollapsed(group.header.id)">
                  <i :class="['pi pi-chevron-down text-xs transition-transform duration-200', { '-rotate-90': isGroupCollapsed(group.header.id) }]"></i>
                </button>
                <div :class="['w-7 h-7 rounded-md flex items-center justify-center shrink-0', getTreeIconBoxClasses(group.header.color)]"><i :class="mapToPrimeIcon(group.header.icon)" class="text-sm"></i></div>
                <span class="badge-neutral font-mono">{{ t('MenuMng.order_prefix') }}: {{ group.header.sort_order }}</span>
                <h4 class="font-bold text-sm text-ld uppercase tracking-wider truncate">{{ group.header.title }}</h4>
                <span v-if="Number(group.header.is_header) === 1 && !group.header.route_path" class="badge-neutral">{{ (group.items || []).length }} {{ t('MenuMng.sub_menus_count') }}</span>
                <span v-if="Number(group.header.is_header) === 0" class="badge-warning">{{ t('MenuMng.standalone_item_badge') }}</span>
                <span v-if="group.header.route_path" class="badge-primary font-mono"><i class="pi pi-link text-xs mr-1"></i>{{ group.header.route_path }}</span>
                <span v-if="group.header.permission_name" class="badge-warning font-mono"><i class="pi pi-lock text-xs"></i><span>{{ group.header.permission_name }}</span></span>
                <span v-if="isRouteBroken(group.header)" class="badge-warning" :title="t('MenuMng.broken_route_tooltip')"><i class="pi pi-exclamation-triangle text-xs"></i><span>{{ t('MenuMng.broken_route_badge') }}</span></span>
                <span v-if="Number(activeForm.id) === Number(group.header.id)" class="badge-pill-primary animate-pulse">{{ t('MenuMng.editing_badge') }}</span>
                <button type="button" role="switch" :aria-checked="Number(group.header.is_active) === 1" :aria-label="`${group.header.title} — ${t('MenuMng.toggle_status_tooltip')}`" :disabled="!canAction || Boolean(togglingIds[group.header.id])" @click.stop="toggleActiveStatus(group.header)" :class="statusBadgeCls(group.header.is_active)" :title="canAction ? t('MenuMng.toggle_status_tooltip') : t('MenuMng.readonly_reason')">
                  <i v-if="togglingIds[group.header.id]" class="pi pi-spin pi-spinner text-xs"></i>
                  <span v-else :class="group.header.is_active ? 'bg-success' : 'bg-error'" class="w-1.5 h-1.5 rounded-full"></span>
                  <span>{{ group.header.is_active ? t('App.active') : t('App.passive') }}</span>
                </button>
              </div>
              <div v-if="canAction" class="table-actions shrink-0">
                <button v-if="isGroupHeader(group.header)" type="button" @click="openCreateItemModal(group.header)" class="btn-outline-sm" :title="t('MenuMng.add_sub_menu_tooltip')"><i class="pi pi-plus-circle text-xs text-primary"></i><span>{{ t('MenuMng.sub_item') }}</span></button>
                <button type="button" @click="openEditModal(group.header)" class="btn-action-edit" :title="t('App.edit')" :aria-label="`${t('App.edit')}: ${group.header.title}`"><i class="pi pi-pencil text-xs"></i></button>
                <button type="button" @click="confirmDelete(group.header)" class="btn-action-delete" :title="Number(group.header.is_header) === 1 ? t('MenuMng.delete_header_tooltip') : t('MenuMng.delete_item_tooltip')" :aria-label="`${t('MenuMng.btn_delete')}: ${group.header.title}`"><i class="pi pi-trash text-xs"></i></button>
              </div>
            </div>

            <div v-if="isGroupHeader(group.header)" v-show="!isGroupCollapsed(group.header.id)" class="p-3 space-y-2 min-h-[48px] bg-white dark:bg-dark" @dragover.prevent @drop.stop="onSubitemAreaDrop($event, gIndex)">
              <div v-if="group.items.length === 0" class="text-center py-4 text-xs text-muted border border-dashed border-ld rounded-md">{{ t('MenuMng.no_sub_items') }}</div>
              <div
                v-else
                v-for="(item, iIndex) in getFilteredSubItems(group)"
                :key="item.id"
                :draggable="canAction && !savingReorder && !isSearchingTree"
                @dragstart.stop="onItemDragStart($event, gIndex, iIndex)"
                @dragover.prevent.stop="onItemDragOver($event, gIndex, iIndex)"
                @dragleave.stop="dragOverItemInfo?.gIndex === gIndex && dragOverItemInfo?.iIndex === iIndex && (dragOverItemInfo = null)"
                @drop.prevent.stop="onItemDrop($event, gIndex, iIndex)"
                @dragend.stop="resetDragState"
                :class="subItemWrapCls(item, gIndex, iIndex)"
              >
                <div class="flex items-center gap-3 min-w-0">
                  <div v-if="canAction && !isSearchingTree" class="cursor-grab active:cursor-grabbing text-muted hover:text-primary p-1 rounded shrink-0" :title="t('MenuMng.drag_subitem_tooltip')"><i class="pi pi-bars text-xs"></i></div>
                  <div :class="['w-8 h-8 rounded-md flex items-center justify-center shrink-0', getTreeIconBoxClasses(item.color || group.header.color)]"><i :class="mapToPrimeIcon(item.icon)" class="text-sm"></i></div>
                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="font-semibold text-sm text-ld truncate">{{ item.title }}</span>
                      <span v-if="item.permission_name" class="badge-secondary font-mono">{{ item.permission_name }}</span>
                      <span v-if="isRouteBroken(item)" class="badge-warning" :title="t('MenuMng.broken_route_tooltip')"><i class="pi pi-exclamation-triangle text-xs"></i><span>{{ t('MenuMng.broken_route_badge') }}</span></span>
                      <span v-if="Number(activeForm.id) === Number(item.id)" class="badge-pill-primary animate-pulse">{{ t('MenuMng.editing_badge') }}</span>
                    </div>
                    <div class="text-xs font-mono text-muted truncate mt-0.5">{{ item.route_path || '-' }}</div>
                  </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                  <span class="text-xs font-mono text-muted px-1.5">{{ t('MenuMng.order_prefix') }}: {{ item.sort_order }}</span>
                  <button type="button" role="switch" :aria-checked="Number(item.is_active) === 1" :aria-label="`${item.title} — ${t('MenuMng.toggle_status_tooltip')}`" :disabled="!canAction || Boolean(togglingIds[item.id])" @click.stop="toggleActiveStatus(item)" :class="statusBadgeCls(item.is_active)" :title="canAction ? t('MenuMng.toggle_status_tooltip') : t('MenuMng.readonly_reason')">
                    <i v-if="togglingIds[item.id]" class="pi pi-spin pi-spinner text-xs"></i>
                    <span v-else :class="item.is_active ? 'bg-success' : 'bg-error'" class="w-1.5 h-1.5 rounded-full"></span>
                    <span>{{ item.is_active ? t('App.active') : t('App.passive') }}</span>
                  </button>
                  <div v-if="canAction" class="table-actions">
                    <button type="button" @click="openEditModal(item)" class="btn-action-edit" :title="t('App.edit')" :aria-label="`${t('App.edit')}: ${item.title}`"><i class="pi pi-pencil text-xs"></i></button>
                    <button type="button" @click="confirmDelete(item)" class="btn-action-delete" :title="t('MenuMng.btn_delete')" :aria-label="`${t('MenuMng.btn_delete')}: ${item.title}`"><i class="pi pi-trash text-xs"></i></button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div v-if="!hasVisibleMenuGroups" class="empty-state"><i class="pi pi-inbox text-2xl opacity-50"></i><p>{{ t('App.no_records') }}</p></div>
        </div>
      </div>

      <MenuMngEditorPanel
        v-if="canAction"
        :activeForm="activeForm"
        :menuTree="menuTree"
        :languages="languages"
        :parentHeaderOptions="parentHeaderOptions"
        :allPermissions="allPermissions"
        :controllerNames="controllerNames"
        :availableRoutes="availableRoutes"
        v-model:selectedController="selectedController"
        v-model:selectedRoute="selectedRoute"
        :saving="saving"
        :isDirty="isEditorDirty"
        @submit="saveForm"
        @reset="resetForm"
        @open-icon-modal="iconModalOpen = true"
        @parent-change="onParentChange"
        @controller-change="onControllerChange"
        @route-select="onRouteSelect"
        @primary-title-input="onPrimaryTitleInput"
        @lang-title-input="onLangTitleInput"
      />
    </div>

    <MenuMngModalsAndAudit
      :showAuditPanel="canViewDetails && activeTab === 'audit'"
      :auditLogs="auditLogs"
      v-model:iconModalOpen="iconModalOpen"
      :activeIcon="activeForm.icon"
      :normalizedIcons="normalizedIcons"
      :unsavedModalOpen="unsavedModalState.open"
      :unsavedDetail="unsavedModalState.detail"
      :deleteModalOpen="deleteModalState.isOpen"
      @select-icon="activeForm.icon = $event"
      @confirm-discard="confirmDiscardChanges"
      @cancel-discard="cancelDiscardChanges"
    />

    <ConfirmDeleteModal v-model:isOpen="deleteModalState.isOpen" :title="deleteModalState.title" :itemTitle="deleteModalState.itemTitle" @confirm="executeDelete" />
  </div>
</template>
