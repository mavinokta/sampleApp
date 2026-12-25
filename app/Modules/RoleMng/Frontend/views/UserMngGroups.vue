<script setup>
/**
 * Role & Permission Matrix Management View (`UserMngGroups.vue`)
 *
 * Self-contained Vue 3 MPA view for Shield group matrix editing, member inspection,
 * direct user permission auditing, and activity trail review.
 */
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import SudoConfirmModal from '@/components/common/SudoConfirmModal.vue'
import RoleMngMatrixEditorPanel from './RoleMngMatrixEditorPanel.vue'
import RoleMngMembersAndDirectPanel from './RoleMngMembersAndDirectPanel.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import rolemngHttp, { isRoleMngCancel } from '../utils/rolemngHttp'
import { ROLEMNG_API } from '../utils/rolemngApi'
import {
  normalizeRoleMngTab, arePermissionSetsEqual, filterRoleGroups, filterPermissionGroupsMap,
  toggleCategorySelection, collectAllPermissionNames, clearEditablePermissionNames,
  createRoleMngMemoryCache, hydrateRoleMngCacheFromSsr, syncRoleMngMemoryCache,
  buildRoleMngConfirmFormData, applyRoleMngMutationPayload
} from '../utils/rolemngHelpers'

const rolemngMemoryCache = createRoleMngMemoryCache()
const sudoModal = reactive({ open: false, error: '', target: 'save_group' })

let activeRevalidateController = null
let activeMembersController = null
let membersRequestSeq = 0

const { t } = useI18n()
const { addToast: pushToast } = useToast()
const ssrData = (typeof window !== 'undefined' && window.vueData) ? window.vueData : null
const ssrFlash = (typeof window !== 'undefined' && window.vueFlash) ? window.vueFlash : null

if (typeof window !== 'undefined') {
  if (window.vueData) {
    window.vueData = null
  }
  if (window.vueFlash) {
    window.vueFlash = null
  }
}

hydrateRoleMngCacheFromSsr(rolemngMemoryCache, ssrData)

const groups = ref([...rolemngMemoryCache.groups])
const permissionGroups = ref({ ...rolemngMemoryCache.permissionGroups })
const groupMatrix = ref({ ...rolemngMemoryCache.groupMatrix })
const groupMatrixHashes = ref({ ...rolemngMemoryCache.groupMatrixHashes })
const categoryMeta = ref({ ...rolemngMemoryCache.categoryMeta })
const directPermissions = ref({ ...rolemngMemoryCache.directPermissions })
const uniqueAssignedUsers = ref(rolemngMemoryCache.uniqueAssignedUsers)
const canManageRoles = ref(rolemngMemoryCache.canManageRoles)
const canViewDetails = ref(rolemngMemoryCache.canViewDetails)
const isSuperAdmin = ref(rolemngMemoryCache.isSuperAdmin)
const auditHistory = ref([...rolemngMemoryCache.auditHistory])

const initialTab = typeof window !== 'undefined'
  ? normalizeRoleMngTab((new URLSearchParams(window.location.search)).get('tab'))
  : 'matrix'
const activeTab = ref(initialTab)

const selectedGroup = ref(null)
const selectedPermissions = ref([])
const saving = ref(false)
const groupSearchQuery = ref('')
const permissionSearchQuery = ref('')
const directSearchQuery = ref('')
const directFilterMode = ref('all')
const selectedCategory = ref(Object.keys(permissionGroups.value)[0] || 'usermng')

const membersModal = reactive({ open: false, loading: false, group: null, members: [], search: '' })
const confirmModal = reactive({ open: false, busy: false, action: '', title: '', desc: '', detail: '', confirmLabel: '', payload: null })

const canEditSelectedGroup = computed(() => Boolean(
  canManageRoles.value &&
  selectedGroup.value &&
  selectedGroup.value.can_edit !== false &&
  (selectedGroup.value.name !== 'superadmin' || isSuperAdmin.value)
))

const lockedPermissions = computed(() => (
  Array.isArray(selectedGroup.value?.locked_permissions) ? selectedGroup.value.locked_permissions : []
))

const isMatrixDirty = computed(() => (
  Boolean(selectedGroup.value?.name) &&
  !arePermissionSetsEqual(selectedPermissions.value, groupMatrix.value[selectedGroup.value.name] || [])
))

const filteredGroups = computed(() => filterRoleGroups(groups.value, groupSearchQuery.value))
const filteredPermissionGroups = computed(() => filterPermissionGroupsMap(permissionGroups.value, permissionSearchQuery.value))

const displayedPermissions = computed(() => (
  permissionSearchQuery.value.trim()
    ? Object.values(filteredPermissionGroups.value).flat()
    : (permissionGroups.value[selectedCategory.value] || [])
))

const totalPermissionsCount = computed(() => (
  Object.values(permissionGroups.value).reduce((sum, perms) => sum + (Array.isArray(perms) ? perms.length : 0), 0)
))

const totalRoleAssignments = computed(() => (
  groups.value.reduce((acc, g) => acc + (parseInt(g.user_count, 10) || 0), 0)
))

/**
 * Pushes a standardized notification toast via the global core `useToast` store.
 *
 * @param {{ type?: 'info'|'success'|'warning'|'error', title?: string, message?: string }} options Toast options
 * @returns {void}
 */
const addToast = ({ type = 'info', title = t('RoleMng.toast_info_title'), message = '' }) => {
  pushToast({ type, title, message })
}

/**
 * Switches the active primary tab and updates the `?tab=` URL query string.
 *
 * @param {'matrix'|'direct'|'audit'} tab Target tab key
 * @returns {void}
 */
const setActiveTab = (tab) => {
  activeTab.value = normalizeRoleMngTab(tab)
  if (typeof window !== 'undefined' && window.history && typeof window.history.replaceState === 'function') {
    const url = new URL(window.location.href)
    url.searchParams.set('tab', activeTab.value)
    window.history.replaceState({}, '', url.toString())
  }
}

/**
 * Syncs URL `?tab=` changes on browser Back/Forward navigation.
 *
 * @returns {void}
 */
const handlePopState = () => {
  if (typeof window !== 'undefined') {
    activeTab.value = normalizeRoleMngTab((new URLSearchParams(window.location.search)).get('tab'))
  }
}

/**
 * Prompts browser confirmation when leaving with unsaved matrix edits.
 *
 * @param {BeforeUnloadEvent} event Browser unload event
 * @returns {void}
 */
const handleBeforeUnload = (event) => {
  if (isMatrixDirty.value && canEditSelectedGroup.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

/**
 * Persists reactive state into the per-session in-memory SPA cache.
 *
 * @returns {void}
 */
const syncCache = () => {
  syncRoleMngMemoryCache(rolemngMemoryCache, {
    groups: groups.value,
    permissionGroups: permissionGroups.value,
    groupMatrix: groupMatrix.value,
    groupMatrixHashes: groupMatrixHashes.value,
    categoryMeta: categoryMeta.value,
    directPermissions: directPermissions.value,
    uniqueAssignedUsers: uniqueAssignedUsers.value,
    canManageRoles: canManageRoles.value,
    canViewDetails: canViewDetails.value,
    isSuperAdmin: isSuperAdmin.value,
    auditHistory: auditHistory.value
  })
}

/**
 * Applies common server response fields and refreshes the SPA cache.
 *
 * @param {Record<string, any>} data Parsed API response object
 * @returns {void}
 */
const applyMutationResponseData = (data) => {
  applyRoleMngMutationPayload(
    data,
    { groups, selectedGroup, groupMatrix, groupMatrixHashes, uniqueAssignedUsers, directPermissions, auditHistory },
    membersModal
  )
  syncCache()
}

/**
 * Opens the confirmation modal with unified defaults.
 *
 * @param {Record<string, any>} cfg Modal configuration payload
 * @returns {void}
 */
const openConfirmModal = (cfg) => {
  confirmModal.open = true
  confirmModal.busy = false
  confirmModal.action = cfg.action || ''
  confirmModal.title = cfg.title || ''
  confirmModal.desc = cfg.desc || ''
  confirmModal.detail = cfg.detail || ''
  confirmModal.confirmLabel = cfg.confirmLabel || ''
  confirmModal.payload = cfg.payload || null
}

/**
 * Toggles all editable in-scope permissions in a category.
 *
 * @param {Array<Record<string, any>>} perms Category permission descriptors
 * @returns {void}
 */
const toggleCategoryPermissions = (perms) => {
  if (canEditSelectedGroup.value) {
    selectedPermissions.value = toggleCategorySelection(perms, selectedPermissions.value, lockedPermissions.value, isSuperAdmin.value)
  }
}

/**
 * Applies group selection and loads saved matrix permissions.
 *
 * @param {Record<string, any>} group Selected role group descriptor
 * @returns {void}
 */
const applySelectGroup = (group) => {
  if (!group) {
    return
  }
  selectedGroup.value = { ...group }
  selectedPermissions.value = [...(groupMatrix.value[group.name] || [])]
}

/**
 * Switches role group, confirming first when unsaved edits exist.
 *
 * @param {Record<string, any>} group Target role group descriptor
 * @returns {void}
 */
const selectGroup = (group) => {
  if (!group || selectedGroup.value?.name === group.name) {
    return
  }
  if (isMatrixDirty.value && canEditSelectedGroup.value) {
    openConfirmModal({
      action: 'discard_switch',
      title: t('RoleMng.unsaved_switch_title'),
      desc: t('RoleMng.unsaved_switch_desc'),
      detail: `@${selectedGroup.value.name} → @${group.name}`,
      confirmLabel: t('RoleMng.discard_and_switch_btn'),
      payload: { group: { ...group } }
    })
    return
  }
  applySelectGroup(group)
}

/**
 * Resets unsaved edits back to the persisted matrix.
 *
 * @returns {void}
 */
const resetSelectedPermissions = () => {
  if (selectedGroup.value) {
    selectedPermissions.value = [...(groupMatrix.value[selectedGroup.value.name] || [])]
  }
}

/**
 * Selects all in-scope permissions across all categories while preserving saved out-of-scope keys.
 *
 * @returns {void}
 */
const selectAllPermissions = () => {
  if (canEditSelectedGroup.value) {
    selectedPermissions.value = collectAllPermissionNames(permissionGroups.value, selectedPermissions.value, isSuperAdmin.value)
  }
}

/**
 * Clears editable in-scope permissions while keeping locked and out-of-scope recovery keys.
 *
 * @returns {void}
 */
const clearAllPermissions = () => {
  if (canEditSelectedGroup.value) {
    selectedPermissions.value = clearEditablePermissionNames(
      permissionGroups.value,
      selectedPermissions.value,
      lockedPermissions.value,
      isSuperAdmin.value
    )
  }
}

/**
 * Closes confirmation modal unless a request is in flight.
 *
 * @returns {void}
 */
const closeConfirmModal = () => {
  if (!confirmModal.busy) {
    confirmModal.open = false
  }
}

/**
 * Background SWR refresh that preserves dirty edits in progress.
 *
 * @returns {Promise<void>}
 */
const fetchGroupsInBackground = async () => {
  if (activeRevalidateController) {
    activeRevalidateController.abort()
  }
  activeRevalidateController = new AbortController()
  try {
    const { data } = await rolemngHttp.get(ROLEMNG_API.api, { signal: activeRevalidateController.signal })
    if (data && data.success) {
      permissionGroups.value = data.permissionGroups || {}
      groupMatrix.value = data.groupMatrix || {}
      groupMatrixHashes.value = data.groupMatrixHashes || {}
      categoryMeta.value = data.categoryMeta || {}
      if (typeof data.canManageRoles === 'boolean') {
        canManageRoles.value = data.canManageRoles
      }
      if (typeof data.canViewDetails === 'boolean') {
        canViewDetails.value = data.canViewDetails
      }
      if (typeof data.isSuperAdmin === 'boolean') {
        isSuperAdmin.value = data.isSuperAdmin
      }
      if (!selectedCategory.value || !permissionGroups.value[selectedCategory.value]) {
        selectedCategory.value = Object.keys(permissionGroups.value)[0] || 'usermng'
      }
      const hadDirtyEdits = isMatrixDirty.value
      applyMutationResponseData(data)
      if (!selectedGroup.value && groups.value.length > 0) {
        applySelectGroup(groups.value[0])
      } else if (selectedGroup.value && !hadDirtyEdits) {
        selectedPermissions.value = [...(groupMatrix.value[selectedGroup.value.name] || [])]
      }
    }
  } catch (err) {
    if (!isRoleMngCancel(err)) {
      // Silent background revalidation
    }
  }
}

/**
 * Persists the selected permissions matrix via `rolemngHttp.post` with optimistic lock and Sudo Mode verification.
 *
 * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
 * @returns {Promise<void>}
 */
const saveGroup = async (inlinePwd = '') => {
  if (!canEditSelectedGroup.value || !selectedGroup.value?.name || saving.value) {
    return
  }
  saving.value = true
  sudoModal.error = ''
  try {
    const formData = new FormData()
    formData.append('name', selectedGroup.value.name)
    formData.append('expected_matrix_hash', String(groupMatrixHashes.value?.[selectedGroup.value.name] || ''))
    if (inlinePwd) {
      formData.append('sudo_password', inlinePwd)
    }
    selectedPermissions.value.forEach((perm) => formData.append('permissions[]', perm))
    const { data } = await rolemngHttp.post(ROLEMNG_API.saveGroup, formData)
    if (data && data.success) {
      sudoModal.open = false
      const synced = Array.isArray(data.savedPermissions) ? [...data.savedPermissions] : [...selectedPermissions.value]
      selectedPermissions.value = synced
      groupMatrix.value[selectedGroup.value.name] = [...synced]
      applyMutationResponseData(data)
      addToast({ type: 'success', title: t('RoleMng.toast_saved_title'), message: data.message || t('RoleMng.group_saved_success') })
    } else {
      addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: (data && data.message) || t('RoleMng.group_save_error') })
    }
  } catch (err) {
    const respData = err?.response?.data
    if (err?.response?.status === 428 || respData?.sudoRequired) {
      sudoModal.target = 'save_group'
      sudoModal.error = sudoModal.open ? (respData?.message || t('App.sudo.required')) : ''
      sudoModal.open = true
      return
    }
    if ((err?.response?.status === 409 || respData?.conflict) && respData) {
      applyMutationResponseData(respData)
      selectedPermissions.value = [...(groupMatrix.value[selectedGroup.value.name] || [])]
      addToast({ type: 'warning', title: t('RoleMng.toast_info_title'), message: respData.message || t('RoleMng.matrix_conflict_error') })
      return
    }
    addToast({ type: 'error', title: t('RoleMng.toast_conn_error_title'), message: respData?.message || t('RoleMng.connection_error_msg') })
  } finally {
    saving.value = false
  }
}

/**
 * Opens the Group Members modal and loads members with abort + sequence race protection.
 *
 * @param {Record<string, any>} group Selected Shield group descriptor
 * @returns {Promise<void>}
 */
const openGroupMembersModal = async (group) => {
  if (!group?.name || !canViewDetails.value) {
    return
  }
  if (activeMembersController) {
    activeMembersController.abort()
  }
  activeMembersController = new AbortController()
  const reqSeq = ++membersRequestSeq
  membersModal.open = true
  membersModal.loading = true
  membersModal.group = { ...group }
  membersModal.members = []
  membersModal.search = ''
  try {
    const { data } = await rolemngHttp.get(`${ROLEMNG_API.groupUsers}/${encodeURIComponent(group.name)}`, {
      signal: activeMembersController.signal
    })
    if (reqSeq !== membersRequestSeq) {
      return
    }
    if (data && data.success) {
      membersModal.members = Array.isArray(data.members) ? data.members : []
      if (data.group) {
        membersModal.group = data.group
      }
    } else {
      addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: (data && data.message) || t('RoleMng.connection_error_msg') })
    }
  } catch (err) {
    if (!isRoleMngCancel(err) && reqSeq === membersRequestSeq) {
      addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: err?.response?.data?.message || t('RoleMng.connection_error_msg') })
    }
  } finally {
    if (reqSeq === membersRequestSeq) {
      membersModal.loading = false
    }
  }
}

/**
 * Prompts confirmation before removing a member from the open group.
 *
 * @param {Record<string, any>} member Target member record
 * @returns {void}
 */
const requestRemoveGroupMember = (member) => {
  if (!member || !membersModal.group) {
    return
  }
  openConfirmModal({
    action: 'remove_member',
    title: t('RoleMng.remove_member_confirm_title'),
    desc: t('RoleMng.remove_member_confirm_desc'),
    detail: `@${member.username} ← @${membersModal.group.name}`,
    payload: { user_id: member.id, group: membersModal.group.name }
  })
}

/**
 * Prompts confirmation before revoking a direct user permission.
 *
 * @param {Record<string, any>} user    Target user record
 * @param {string}              permKey Permission key to revoke
 * @returns {void}
 */
const requestRevokeDirectPermission = (user, permKey) => {
  if (!user || !permKey) {
    return
  }
  openConfirmModal({
    action: 'revoke_perm',
    title: t('RoleMng.revoke_perm_confirm_title'),
    desc: t('RoleMng.revoke_perm_confirm_desc'),
    detail: `@${user.username} ← ${permKey}`,
    payload: { user_id: user.id, permission: permKey }
  })
}

/**
 * Executes confirmed group-switch discard, member removal, or direct-permission revocation with Sudo Mode support.
 *
 * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
 * @returns {Promise<void>}
 */
const executeConfirmAction = async (inlinePwd = '') => {
  if (confirmModal.action === 'discard_switch') {
    const targetGroup = confirmModal.payload?.group
    confirmModal.open = false
    if (targetGroup) {
      applySelectGroup(targetGroup)
    }
    return
  }
  if (confirmModal.busy) {
    return
  }
  const url = confirmModal.action === 'remove_member' ? ROLEMNG_API.removeGroupMember : ROLEMNG_API.revokeDirectPermission
  confirmModal.busy = true
  sudoModal.error = ''
  try {
    const { data } = await rolemngHttp.post(url, buildRoleMngConfirmFormData(confirmModal.payload, inlinePwd))
    if (data && data.success) {
      sudoModal.open = false
      applyMutationResponseData(data)
      confirmModal.open = false
      addToast({ type: 'success', title: t('RoleMng.toast_success_title'), message: data.message || '' })
    } else {
      addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: (data && data.message) || t('RoleMng.connection_error_msg') })
    }
  } catch (err) {
    const respData = err?.response?.data
    if (err?.response?.status === 428 || respData?.sudoRequired) {
      sudoModal.target = 'confirm_action'
      sudoModal.error = sudoModal.open ? (respData?.message || t('App.sudo.required')) : ''
      sudoModal.open = true
      return
    }
    addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: respData?.message || t('RoleMng.connection_error_msg') })
  } finally {
    confirmModal.busy = false
  }
}

/**
 * Dispatches Sudo Mode password confirmation to the active matrix save or member/permission revocation.
 *
 * @param {string} password Entered current password
 * @returns {void}
 */
const handleSudoConfirm = (password) => (sudoModal.target === 'confirm_action' ? executeConfirmAction(password) : saveGroup(password))

onMounted(() => {
  if (ssrFlash?.success) {
    addToast({ type: 'success', title: t('RoleMng.toast_success_title'), message: String(ssrFlash.success) })
  }
  if (ssrFlash?.error) {
    addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: String(ssrFlash.error) })
  }
  if (groups.value.length > 0 && !selectedGroup.value) {
    applySelectGroup(groups.value[0])
  }
  if (typeof window !== 'undefined') {
    window.addEventListener('popstate', handlePopState)
    window.addEventListener('beforeunload', handleBeforeUnload)
  }
  fetchGroupsInBackground()
})

onBeforeUnmount(() => {
  if (activeRevalidateController) {
    activeRevalidateController.abort()
  }
  if (activeMembersController) {
    activeMembersController.abort()
  }
  if (typeof window !== 'undefined') {
    window.removeEventListener('popstate', handlePopState)
    window.removeEventListener('beforeunload', handleBeforeUnload)
  }
})
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <PageBreadcrumb
      icon="pi pi-shield"
      :pageTitle="t('RoleMng.title')"
      :items="[
        { title: t('App.home'), url: '/dashboard' },
        { title: t('RoleMng.manifest.menu_header') },
        { title: t('RoleMng.breadcrumb') }
      ]"
    />

    <!-- Stat Metric Cards Bar -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
      <div class="card card-body p-4 flex items-center justify-between">
        <div>
          <span class="block text-xs font-semibold text-muted uppercase tracking-wider">{{ t('RoleMng.defined_role_groups') }}</span>
          <span class="text-2xl font-extrabold text-ld mt-1 block font-mono">{{ groups.length }}</span>
        </div>
        <div class="section-icon-box w-12 h-12 text-xl"><i class="pi pi-users"></i></div>
      </div>

      <div class="card card-body p-4 flex items-center justify-between">
        <div>
          <span class="block text-xs font-semibold text-muted uppercase tracking-wider">{{ t('RoleMng.system_module_permissions') }}</span>
          <span class="text-2xl font-extrabold text-secondary mt-1 block font-mono">{{ totalPermissionsCount }}</span>
        </div>
        <div class="section-icon-box-secondary w-12 h-12 text-xl"><i class="pi pi-key"></i></div>
      </div>

      <div class="card card-body p-4 flex items-center justify-between">
        <div>
          <span class="block text-xs font-semibold text-muted uppercase tracking-wider">{{ t('RoleMng.active_assignments') }}</span>
          <div class="flex items-baseline gap-2 mt-1">
            <span class="text-2xl font-extrabold text-successemphasis dark:text-success block font-mono">{{ uniqueAssignedUsers }} {{ t('RoleMng.users_sfx') }}</span>
            <span class="text-xs font-mono text-muted">· {{ totalRoleAssignments }} {{ t('RoleMng.assignments_sub_sfx') }}</span>
          </div>
        </div>
        <div class="section-icon-box-success w-12 h-12 text-xl"><i class="pi pi-shield"></i></div>
      </div>

      <button type="button" @click="setActiveTab('direct')" class="card card-body p-4 flex items-center justify-between text-left hover:border-warning/60 transition-colors cursor-pointer">
        <div>
          <span class="block text-xs font-semibold text-muted uppercase tracking-wider">{{ t('RoleMng.direct_perms_stat') }}</span>
          <div class="flex items-baseline gap-2 mt-1">
            <span class="text-2xl font-extrabold text-warningemphasis dark:text-warning block font-mono">{{ directPermissions.summary?.user_count || 0 }} {{ t('RoleMng.person_sfx') }}</span>
            <span class="text-xs font-mono text-muted">· {{ directPermissions.summary?.assignment_count || 0 }} {{ t('RoleMng.direct_perms_stat_sub') }}</span>
          </div>
        </div>
        <div class="section-icon-box-warning w-12 h-12 text-xl"><i class="pi pi-user-plus"></i></div>
      </button>
    </div>

    <!-- Primary Navigation Tabs -->
    <nav class="tab-bar" role="tablist">
      <button type="button" role="tab" :aria-selected="activeTab === 'matrix'" @click="setActiveTab('matrix')" :class="activeTab === 'matrix' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-shield text-xs"></i><span>{{ t('RoleMng.tab_matrix') }}</span>
      </button>
      <button type="button" role="tab" :aria-selected="activeTab === 'direct'" @click="setActiveTab('direct')" :class="activeTab === 'direct' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-user-plus text-xs"></i><span>{{ t('RoleMng.tab_direct_perms') }}</span>
        <span class="badge-warning font-mono">{{ directPermissions.summary?.assignment_count || 0 }}</span>
      </button>
      <button type="button" role="tab" :aria-selected="activeTab === 'audit'" @click="setActiveTab('audit')" :class="activeTab === 'audit' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-history text-xs"></i><span>{{ t('RoleMng.tab_audit') }}</span>
        <span class="badge-secondary font-mono">{{ auditHistory.length }}</span>
      </button>
    </nav>

    <RoleMngMatrixEditorPanel
      :activeTab="activeTab"
      :filteredGroups="filteredGroups"
      :groupMatrix="groupMatrix"
      :selectedGroup="selectedGroup"
      :selectedPermissions="selectedPermissions"
      :permissionGroups="permissionGroups"
      :categoryMeta="categoryMeta"
      :selectedCategory="selectedCategory"
      :displayedPermissions="displayedPermissions"
      :totalPermissionsCount="totalPermissionsCount"
      :groupSearchQuery="groupSearchQuery"
      :permissionSearchQuery="permissionSearchQuery"
      :canEditSelectedGroup="canEditSelectedGroup"
      :canViewDetails="canViewDetails"
      :isSuperAdmin="isSuperAdmin"
      :isMatrixDirty="isMatrixDirty"
      :saving="saving"
      :lockedPermissions="lockedPermissions"
      @update:groupSearchQuery="groupSearchQuery = $event"
      @update:permissionSearchQuery="permissionSearchQuery = $event"
      @update:selectedCategory="selectedCategory = $event"
      @update:selectedPermissions="selectedPermissions = $event"
      @select-group="selectGroup"
      @open-members="openGroupMembersModal"
      @reset-permissions="resetSelectedPermissions"
      @select-all="selectAllPermissions"
      @clear-all="clearAllPermissions"
      @save-group="saveGroup"
      @toggle-category="toggleCategoryPermissions"
    />

    <RoleMngMembersAndDirectPanel
      :activeTab="activeTab"
      :directPermissions="directPermissions"
      :auditHistory="auditHistory"
      :canViewDetails="canViewDetails"
      :directSearchQuery="directSearchQuery"
      :directFilterMode="directFilterMode"
      :membersModal="membersModal"
      :confirmModal="confirmModal"
      @update:directSearchQuery="directSearchQuery = $event"
      @update:directFilterMode="directFilterMode = $event"
      @update:membersSearch="membersModal.search = $event"
      @close-members-modal="membersModal.open = false"
      @request-remove-member="requestRemoveGroupMember"
      @request-revoke-permission="requestRevokeDirectPermission"
      @close-confirm-modal="closeConfirmModal"
      @execute-confirm="executeConfirmAction"
    />
    <SudoConfirmModal v-model:is-open="sudoModal.open" :loading="saving || confirmModal.busy" :error="sudoModal.error" input-id="vue-rolemng-sudo-pwd" @confirm="handleSudoConfirm" />
  </div>
</template>
