<script setup>
/**
 * ============================================================================
 * ModuleMng — Vue 3 MPA Module Management Workspace (`ModuleMngView.vue`)
 * ============================================================================
 * Visual, DOM & Data Parity with `Views/modulemng/index.php`.
 */
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import { appMemoryCache } from '@/composables/usePageRouter'
import { useToast } from '@/composables/useToast'
import { isRequestCancel } from '@/utils/httpClient'
import {
  MODULEMNG_API,
  buildSubTabDefinitions,
  readSsrModuleMngState,
  computeModuleSubTabCounts,
  filterModulesBySubTab,
  createEditModalState,
  createPermUsersModalState,
  resolveInitialTabKey,
  populateEditModalFromModule,
  syncTabFormValuesFromPayload
} from '../utils/modulemngApi'
import { modulemngFetchJson, syncModuleMngCsrf } from '../utils/modulemngHttp'
import ModuleMngAuditPanel from './ModuleMngAuditPanel.vue'
import ModuleMngEditPanel from './ModuleMngEditPanel.vue'
import ModuleMngSettingsAndModals from './ModuleMngSettingsAndModals.vue'
import ModuleMngTablePanel from './ModuleMngTablePanel.vue'

const { t } = useI18n()
const { showToast: pushToast } = useToast()

const CACHE_KEY = 'modulemng:index'
const ssrState = readSsrModuleMngState()
if (ssrState) {
  syncModuleMngCsrf(ssrState)
}
if (typeof window !== 'undefined' && window.vueModule === 'modulemng' && typeof window.vueData !== 'undefined') {
  window.vueData = null
}

const cached = (appMemoryCache[CACHE_KEY]?.installedModules?.length ? appMemoryCache[CACHE_KEY] : null) || ssrState || {}
const savedSub = typeof sessionStorage !== 'undefined' ? (sessionStorage.getItem('modulemng_subtab') || 'core') : 'core'
const initialUrlTab = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('tab') || '') : ''

const canAction = ref(cached.canAction !== undefined ? Boolean(cached.canAction) : true)
const canViewDetails = ref(cached.canViewDetails !== undefined ? Boolean(cached.canViewDetails) : true)
const isSuperadmin = ref(Boolean(cached.isSuperadmin))
const canAccessAuditMng = ref(Boolean(cached.canAccessAuditMng))
const moduleSubTab = ref(['core', 'active', 'passive', 'uninstalled'].includes(savedSub) ? savedSub : 'core')
const modulesList = ref(Array.isArray(cached.installedModules) ? cached.installedModules : [])
const moduleSettingsTabs = ref(Array.isArray(cached.moduleSettingsTabs) ? cached.moduleSettingsTabs : [])
const auditHistory = ref(Array.isArray(cached.auditHistory) ? cached.auditHistory : [])
const activeTab = ref(resolveInitialTabKey(initialUrlTab, moduleSettingsTabs.value, canViewDetails.value))
const tabFormValues = reactive({})
const tabHashes = reactive({})
const busyKey = ref('')

const editModal = reactive(createEditModalState())
const uninstallModal = reactive({ open: false, key: '', purge: false })
const sudoModal = reactive({
  open: false,
  password: '',
  submitting: false,
  error: '',
  pendingRequest: null
})
const permUsersModal = reactive(createPermUsersModalState())

let permSearchTimer = null
let refreshController = null

/**
 * Displays a toast notification via the shared core ToastStack queue.
 *
 * @param {string} text Toast body text
 * @param {'success'|'error'} [type='success'] Severity type
 * @returns {void}
 */
function showToast(text, type = 'success') {
  if (text) {
    pushToast(type, '', text)
  }
}

syncTabFormValuesFromPayload(moduleSettingsTabs.value, tabFormValues, tabHashes)

/**
 * Restores a previously open edit workspace tab from sessionStorage if present.
 *
 * @returns {void}
 */
function tryRestoreEditSession() {
  try {
    const savedKey = sessionStorage.getItem('modulemng_edit_key')
    const savedSubTab = sessionStorage.getItem('modulemng_edit_subtab') || 'info'
    if (savedKey && modulesList.value.length > 0) {
      const found = modulesList.value.find((m) => m.key === savedKey)
      if (found) {
        const nextSub = (!canViewDetails.value && savedSubTab === 'system') ? 'info' : savedSubTab
        populateEditModalFromModule(editModal, found, nextSub)
      }
    }
  } catch (_) {}
}
if (activeTab.value === 'modules') {
  tryRestoreEditSession()
}

const subTabCounts = computed(() => computeModuleSubTabCounts(modulesList.value))
const subTabs = computed(() => buildSubTabDefinitions(subTabCounts.value, t))
const filteredModules = computed(() => filterModulesBySubTab(modulesList.value, moduleSubTab.value))
const breadcrumbItems = computed(() => [
  { title: t('ModuleMng.breadcrumb_home'), url: '/dashboard' },
  { title: t('ModuleMng.breadcrumb_parent') },
  { title: t('ModuleMng.title') }
])

/**
 * Switches the active module status filter sub-tab.
 *
 * @param {string} id Sub-tab key (`core`, `active`, `passive`, `uninstalled`)
 * @returns {void}
 */
function setModuleSubTab(id) {
  moduleSubTab.value = id
  try {
    sessionStorage.setItem('modulemng_subtab', id)
  } catch (_) {}
}

/**
 * Switches the active edit workspace sub-tab (`info`, `ui`, `system`).
 *
 * @param {string} tab Edit sub-tab key
 * @returns {void}
 */
function setEditSubTab(tab) {
  if (tab === 'system' && !canViewDetails.value) {
    return
  }
  editModal.subTab = tab
  try {
    sessionStorage.setItem('modulemng_edit_subtab', tab)
  } catch (_) {}
}

/**
 * Switches main view tab, closes any open edit workspace, and syncs `?tab=` query param.
 *
 * @param {string} tabKey Target tab identifier (`modules`, `audit`, or settings tab key)
 * @returns {void}
 */
function setActiveTab(tabKey) {
  if (tabKey === 'audit' && !canViewDetails.value) {
    return
  }
  activeTab.value = tabKey || 'modules'
  closeEditWorkspace()
  if (typeof window !== 'undefined') {
    try {
      const url = new URL(window.location.href)
      if (activeTab.value === 'modules') {
        url.searchParams.delete('tab')
      } else {
        url.searchParams.set('tab', activeTab.value)
      }
      window.history.replaceState({}, '', url.toString())
    } catch (_) {}
  }
}

/**
 * Applies fresh module registry state returned by backend API endpoints.
 *
 * @param {Record<string, any>|null|undefined} data Server response envelope
 * @returns {void}
 */
function applyServerState(data) {
  if (!data || typeof data !== 'object') {
    return
  }
  if (typeof data.canAction === 'boolean') {
    canAction.value = data.canAction
  }
  if (typeof data.canViewDetails === 'boolean') {
    canViewDetails.value = data.canViewDetails
  }
  if (typeof data.isSuperadmin === 'boolean') {
    isSuperadmin.value = data.isSuperadmin
  }
  if (typeof data.canAccessAuditMng === 'boolean') {
    canAccessAuditMng.value = data.canAccessAuditMng
  }
  if (Array.isArray(data.installedModules)) {
    modulesList.value = data.installedModules
  }
  if (Array.isArray(data.auditHistory)) {
    auditHistory.value = data.auditHistory
  }
  if (Array.isArray(data.moduleSettingsTabs)) {
    moduleSettingsTabs.value = data.moduleSettingsTabs
    syncTabFormValuesFromPayload(data.moduleSettingsTabs, tabFormValues, tabHashes)
    const nextUrlTab = resolveInitialTabKey(initialUrlTab, moduleSettingsTabs.value, canViewDetails.value)
    if (nextUrlTab !== 'modules' && activeTab.value === 'modules') {
      activeTab.value = nextUrlTab
    }
  }
  appMemoryCache[CACHE_KEY] = {
    canAction: canAction.value,
    canViewDetails: canViewDetails.value,
    isSuperadmin: isSuperadmin.value,
    canAccessAuditMng: canAccessAuditMng.value,
    installedModules: modulesList.value,
    moduleSettingsTabs: moduleSettingsTabs.value,
    auditHistory: auditHistory.value
  }
  if (editModal.open && editModal.key) {
    const updated = modulesList.value.find((m) => m.key === editModal.key)
    if (updated) {
      populateEditModalFromModule(editModal, updated, editModal.subTab)
    }
  } else if (activeTab.value === 'modules') {
    tryRestoreEditSession()
  }
}

/**
 * Opens the full-width module edit workspace for a target module.
 *
 * @param {Record<string, any>} mod Target module object
 * @param {string} [initialSubTab='info'] Initial edit sub-tab
 * @returns {void}
 */
function openEditWorkspace(mod, initialSubTab = 'info') {
  if (!mod) {
    return
  }
  const safeSub = (!canViewDetails.value && initialSubTab === 'system') ? 'info' : initialSubTab
  populateEditModalFromModule(editModal, mod, safeSub)
  try {
    sessionStorage.setItem('modulemng_edit_key', mod.key || '')
    sessionStorage.setItem('modulemng_edit_subtab', editModal.subTab)
  } catch (_) {}
}

/**
 * Closes the module edit workspace and clears saved session state.
 *
 * @returns {void}
 */
function closeEditWorkspace() {
  editModal.open = false
  try {
    sessionStorage.removeItem('modulemng_edit_key')
  } catch (_) {}
}

/**
 * Executes a mutating POST action against ModuleMng API and handles `428` Sudo and `409` Conflict states.
 *
 * @param {string} url Target endpoint
 * @param {Record<string, any>} body JSON payload
 * @param {string} okKey Success i18n key
 * @param {string} errKey Error i18n key
 * @param {string} [busy=''] Busy spinner key
 * @param {Function|null} [onOk=null] Optional callback after success
 * @returns {Promise<boolean>} True when server mutation succeeded
 */
async function runAction(url, body, okKey, errKey, busy = '', onOk = null) {
  if (!canAction.value) {
    return false
  }
  if (busy) {
    busyKey.value = busy
  }
  try {
    const { ok, status, data } = await modulemngFetchJson(url, { method: 'POST', body })
    if (status === 428 || data?.sudoRequired) {
      sudoModal.open = true
      sudoModal.password = ''
      sudoModal.error = body?.sudoPassword ? (data?.message || t('ModuleMng.sudo_required_msg')) : ''
      sudoModal.pendingRequest = { url, body, okKey, errKey, busy, onOk }
      return false
    }
    applyServerState(data)
    if (ok && data?.success) {
      if (onOk) {
        onOk(data)
      }
      showToast(data.message || t(okKey), 'success')
      return true
    }
    showToast(data?.message || t(errKey), 'error')
    return false
  } catch (_) {
    showToast(t('ModuleMng.conn_error'), 'error')
    return false
  } finally {
    if (busy) {
      busyKey.value = ''
    }
  }
}

/**
 * Submits Sudo password confirmation and retries the pending destructive action.
 *
 * @returns {Promise<void>}
 */
async function submitSudoConfirmation() {
  if (!sudoModal.password || !sudoModal.pendingRequest) {
    sudoModal.error = t('ModuleMng.sudo_required_msg')
    return
  }
  sudoModal.submitting = true
  sudoModal.error = ''
  const req = sudoModal.pendingRequest
  const nextBody = { ...(req.body || {}), sudoPassword: sudoModal.password }
  try {
    const { ok, status, data } = await modulemngFetchJson(req.url, { method: 'POST', body: nextBody })
    if (status === 428 || data?.sudoRequired) {
      sudoModal.error = data?.message || t('ModuleMng.sudo_required_msg')
      return
    }
    sudoModal.open = false
    sudoModal.password = ''
    sudoModal.pendingRequest = null
    applyServerState(data)
    if (ok && data?.success) {
      if (req.onOk) {
        req.onOk(data)
      }
      showToast(data.message || t(req.okKey), 'success')
    } else {
      showToast(data?.message || t(req.errKey), 'error')
    }
  } catch (_) {
    sudoModal.error = t('ModuleMng.conn_error')
  } finally {
    sudoModal.submitting = false
  }
}

const installModule = (k) => runAction(MODULEMNG_API.installModule(k), {}, 'ModuleMng.install_success', 'ModuleMng.install_failed', `install:${k}`, () => setModuleSubTab('active'))
const updateModule = (k) => runAction(MODULEMNG_API.updateModule(k), {}, 'ModuleMng.update_success', 'ModuleMng.update_failed', `update:${k}`)
const toggleModuleStatus = (k, enabled) => runAction(MODULEMNG_API.toggleModule(k), { enabled }, 'ModuleMng.status_updated', 'ModuleMng.status_failed', `toggle:${k}`)
const toggleFeature = (k, feature, active) => runAction(MODULEMNG_API.toggleFeature(k), { feature, active }, 'ModuleMng.feature_updated', 'ModuleMng.feature_failed')
const syncModule = (k, scope = 'all') => runAction(MODULEMNG_API.syncModule(k), { scope }, 'ModuleMng.sync_success', 'ModuleMng.sync_failed', `sync:${k}:${scope}`)
const saveModuleTabForm = (modTab) => {
  if (!canAction.value || modTab?.canSave === false) {
    return
  }
  const payload = {
    ...(tabFormValues[modTab.key] || {}),
    expectedTabHash: tabHashes[modTab.key] || modTab.valuesHash || ''
  }
  return runAction(MODULEMNG_API.saveTab(modTab.key), payload, 'ModuleMng.tab_saved', 'ModuleMng.tab_save_failed', `tab:${modTab.key}`, (res) => {
    if (res?.valuesHash) {
      tabHashes[modTab.key] = res.valuesHash
    }
  })
}

/**
 * Opens uninstall confirmation dialog for a passive module.
 *
 * @param {string} modKey Module key
 * @returns {void}
 */
function openUninstallConfirm(modKey) {
  if (!canAction.value) {
    return
  }
  uninstallModal.key = modKey
  uninstallModal.purge = false
  uninstallModal.open = true
}

/**
 * Executes module uninstall after confirmation.
 *
 * @returns {void}
 */
function confirmUninstallModule() {
  const k = uninstallModal.key
  const purge = Boolean(isSuperadmin.value && uninstallModal.purge)
  uninstallModal.open = false
  if (!k) {
    return
  }
  runAction(MODULEMNG_API.uninstallModule(k), { purge }, 'ModuleMng.uninstall_success', 'ModuleMng.uninstall_failed', `uninstall:${k}`, () => {
    closeEditWorkspace()
    setModuleSubTab('uninstalled')
  })
}

/**
 * Persists module title, description, icon, color, and landing identity changes.
 *
 * @returns {Promise<void>}
 */
async function saveModuleInfo() {
  if (!editModal.key) {
    return
  }
  editModal.saving = true
  await runAction(MODULEMNG_API.updateModuleInfo(editModal.key), {
    moduleTitle: editModal.title,
    moduleDescription: editModal.description,
    moduleIcon: editModal.icon,
    moduleColor: editModal.color,
    moduleSiteTitle: editModal.siteTitle,
    moduleSiteSlogan: editModal.siteSlogan,
    expectedUpdatedAt: editModal.updatedAt || ''
  }, 'ModuleMng.info_updated', 'ModuleMng.info_failed')
  editModal.saving = false
}

/**
 * Opens the direct-permission users modal for a specific permission entry.
 *
 * @param {Record<string, any>} pm Permission descriptor
 * @returns {void}
 */
function openPermUsersModal(pm) {
  const cnt = Number(pm.directUserCount || (pm.directUsers ? pm.directUsers.length : 0))
  Object.assign(permUsersModal, {
    open: true,
    permission: pm.key || '',
    description: pm.description || '',
    search: '',
    page: 1,
    total: cnt,
    overallTotal: cnt,
    totalPages: 1,
    users: []
  })
  fetchPermUsers(1)
}

/**
 * Debounces live user search in the permission users modal.
 *
 * @returns {void}
 */
function onPermUsersSearchInput() {
  if (permSearchTimer) {
    clearTimeout(permSearchTimer)
  }
  permSearchTimer = setTimeout(() => {
    const q = (permUsersModal.search || '').trim()
    if (q.length === 0 || q.length >= 3) {
      fetchPermUsers(1)
    }
  }, 260)
}

/**
 * Loads paginated users holding the inspected direct permission.
 *
 * @param {number} page 1-based page number
 * @returns {Promise<void>}
 */
async function fetchPermUsers(page) {
  if (!permUsersModal.permission) {
    return
  }
  permUsersModal.loading = true
  permUsersModal.page = page || 1
  const q = (permUsersModal.search || '').trim()
  try {
    const { ok, data } = await modulemngFetchJson(
      MODULEMNG_API.permissionUsers(permUsersModal.permission, q.length >= 3 ? q : '', permUsersModal.page)
    )
    if (ok && data?.success) {
      permUsersModal.users = Array.isArray(data.users) ? data.users : []
      permUsersModal.total = Number(data.total || 0)
      permUsersModal.overallTotal = Number(data.overallTotal ?? data.total ?? 0)
      permUsersModal.totalPages = Number(data.totalPages || 1)
      permUsersModal.page = Number(data.page || 1)
    } else {
      showToast(data?.message || t('ModuleMng.conn_error'), 'error')
    }
  } catch (_) {
    showToast(t('ModuleMng.conn_error'), 'error')
  } finally {
    permUsersModal.loading = false
  }
}

/**
 * Revokes a direct permission from a user inside the inspection modal.
 *
 * @param {Record<string, any>} uItem User record item
 * @returns {Promise<void>}
 */
async function revokeDirectPermFromModal(uItem) {
  const uid = uItem?.userId || uItem?.id
  if (!canAction.value || !permUsersModal.permission || !uid) {
    return
  }
  permUsersModal.revokingUserId = uid
  try {
    const { ok, data } = await modulemngFetchJson(MODULEMNG_API.revokePermissionUser, {
      method: 'POST',
      body: { permission: permUsersModal.permission, userId: uid }
    })
    applyServerState(data)
    if (ok && data?.success) {
      const targetPerm = (editModal.capabilities.permissionList || []).find((p) => p.key === permUsersModal.permission)
      if (targetPerm) {
        targetPerm.directUserCount = Number(data.remainingCount ?? Math.max(0, (targetPerm.directUserCount || 1) - 1))
      }
      showToast(data.message || t('ModuleMng.perm_revoked_msg'), 'success')
      fetchPermUsers(permUsersModal.page)
    } else {
      showToast(data?.message || t('ModuleMng.conn_error'), 'error')
    }
  } catch (_) {
    showToast(t('ModuleMng.conn_error'), 'error')
  } finally {
    permUsersModal.revokingUserId = 0
  }
}

/**
 * Closes active confirmation, Sudo, or inspection modals on `Escape`.
 *
 * @param {KeyboardEvent} ev Keyboard event
 * @returns {void}
 */
function handleEscapeKeydown(ev) {
  if (ev.key !== 'Escape') {
    return
  }
  if (sudoModal.open) {
    sudoModal.open = false
  } else if (uninstallModal.open) {
    uninstallModal.open = false
  } else if (permUsersModal.open) {
    permUsersModal.open = false
  }
}

onMounted(async () => {
  if (typeof window !== 'undefined') {
    window.addEventListener('keydown', handleEscapeKeydown)
  }
  refreshController = new AbortController()
  try {
    const { ok, data } = await modulemngFetchJson(MODULEMNG_API.get, { signal: refreshController.signal })
    if (ok && data?.success) {
      applyServerState(data)
    }
  } catch (err) {
    if (!isRequestCancel(err)) {
      // Preserve hydrated SSR payload if background refresh fails
    }
  }
})

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('keydown', handleEscapeKeydown)
  }
  if (refreshController) {
    refreshController.abort()
  }
  if (permSearchTimer) {
    clearTimeout(permSearchTimer)
  }
})
</script>

<template>
  <div class="py-4 space-y-6 font-sans text-ld">
    <PageBreadcrumb icon="pi pi-box" :pageTitle="t('ModuleMng.title')" :items="breadcrumbItems">
      <template #actions>
        <span v-if="!canAction" class="badge-warning">
          <i class="pi pi-eye text-xs"></i> {{ t('ModuleMng.readonly_badge') }}
        </span>
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border border-success/30">
          <span class="w-2 h-2 rounded-full bg-success animate-pulse"></span>{{ t('ModuleMng.core_active_badge') }}
        </span>
      </template>
    </PageBreadcrumb>

    <!-- TailwindAdmin Navigation Tabs -->
    <nav class="tab-bar">
      <button type="button" @click="setActiveTab('modules')" :class="activeTab === 'modules' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-box text-xs"></i>
        <span>{{ t('ModuleMng.tab_installed') }}</span>
      </button>
      <button v-for="modTab in moduleSettingsTabs" :key="modTab.key" v-show="(modTab.moduleEnabled !== false && modTab.settingsActive !== false) || activeTab === modTab.key" type="button" @click="setActiveTab(modTab.key)" :class="activeTab === modTab.key ? 'tab-item-active' : ''" class="tab-item">
        <i :class="(modTab.icon || 'pi pi-cog') + ' text-xs'"></i>
        <span>{{ modTab.title }}</span>
      </button>
      <button v-if="canViewDetails" type="button" @click="setActiveTab('audit')" :class="activeTab === 'audit' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-history text-xs"></i>
        <span>{{ t('ModuleMng.tab_audit') }}</span>
      </button>
    </nav>

    <!-- TAB: MODULES LIST -->
    <ModuleMngTablePanel
      v-show="activeTab === 'modules' && !editModal.open"
      :modulesList="modulesList"
      :filteredModules="filteredModules"
      :subTabs="subTabs"
      :moduleSubTab="moduleSubTab"
      :busyKey="busyKey"
      :canAction="canAction"
      :isSuperadmin="isSuperadmin"
      @set-subtab="setModuleSubTab"
      @install="installModule"
      @toggle-status="toggleModuleStatus"
      @update="updateModule"
      @open-edit="openEditWorkspace"
      @open-uninstall="openUninstallConfirm"
    />

    <!-- EDIT WORKSPACE SIBLING PANEL -->
    <ModuleMngEditPanel
      v-show="activeTab === 'modules' && editModal.open"
      :editModal="editModal"
      :permUsersModal="permUsersModal"
      :busyKey="busyKey"
      :canAction="canAction"
      :canViewDetails="canViewDetails"
      :isSuperadmin="isSuperadmin"
      @close="closeEditWorkspace"
      @set-subtab="setEditSubTab"
      @toggle-status="toggleModuleStatus"
      @open-uninstall="openUninstallConfirm"
      @save-info="saveModuleInfo"
      @toggle-feature="toggleFeature"
      @sync-module="syncModule"
      @open-settings-tab="setActiveTab"
      @open-perm-users="openPermUsersModal"
      @close-perm-users="permUsersModal.open = false"
      @search-perm-users="onPermUsersSearchInput"
      @fetch-perm-users="fetchPermUsers"
      @revoke-perm-user="revokeDirectPermFromModal"
    />

    <!-- TAB: AUDIT HISTORY -->
    <ModuleMngAuditPanel
      v-if="canViewDetails"
      v-show="activeTab === 'audit'"
      :auditHistory="auditHistory"
      :canAccessAuditMng="canAccessAuditMng"
    />

    <!-- SETTINGS TABS & UNINSTALL/SUDO MODALS -->
    <ModuleMngSettingsAndModals
      :moduleSettingsTabs="moduleSettingsTabs"
      :activeTab="activeTab"
      :tabFormValues="tabFormValues"
      :busyKey="busyKey"
      :canAction="canAction"
      :isSuperadmin="isSuperadmin"
      :uninstallModal="uninstallModal"
      :sudoModal="sudoModal"
      @save-tab="saveModuleTabForm"
      @confirm-uninstall="confirmUninstallModule"
      @submit-sudo="submitSudoConfirmation"
    />
  </div>
</template>
