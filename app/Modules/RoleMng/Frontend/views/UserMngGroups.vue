<script setup>
/**
 * Role & Permission Matrix Management View (`UserMngGroups.vue`)
 *
 * Self-contained Vue 3 MPA view for Shield group matrix editing, member inspection,
 * direct user permission auditing, and activity trail review.
 */
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import RoleMngMembersAndDirectPanel from './RoleMngMembersAndDirectPanel.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import rolemngHttp, { isRoleMngCancel } from '../utils/rolemngHttp'
import { ROLEMNG_API } from '../utils/rolemngApi'
import {
  normalizeRoleMngTab,
  getGroupIcon,
  getCategoryIcon,
  formatCategoryName,
  arePermissionSetsEqual,
  filterRoleGroups,
  filterPermissionGroupsMap,
  countSelectedInCategory,
  areAllInCategorySelected,
  toggleCategorySelection,
  collectAllPermissionNames
} from '../utils/rolemngHelpers'

const rolemngMemoryCache = {
  hydrated: false,
  groups: [],
  permissionGroups: {},
  groupMatrix: {},
  categoryMeta: {},
  directPermissions: { users: [], summary: { user_count: 0, assignment_count: 0, redundant_count: 0 } },
  uniqueAssignedUsers: 0,
  canManageRoles: false,
  canViewDetails: false,
  isSuperAdmin: false,
  auditHistory: []
}

let activeRevalidateController = null

const { t } = useI18n()
const { addToast: pushToast } = useToast()
const ssrData = (typeof window !== 'undefined' && window.vueData) ? window.vueData : null

if (typeof window !== 'undefined' && window.vueData) {
  window.vueData = null
}

if (!rolemngMemoryCache.hydrated && ssrData && Array.isArray(ssrData.groups)) {
  rolemngMemoryCache.hydrated = true
  rolemngMemoryCache.groups = ssrData.groups || []
  rolemngMemoryCache.permissionGroups = ssrData.permissionGroups || {}
  rolemngMemoryCache.groupMatrix = ssrData.groupMatrix || {}
  rolemngMemoryCache.categoryMeta = ssrData.categoryMeta || {}
  rolemngMemoryCache.directPermissions = ssrData.directPermissions || { users: [], summary: { user_count: 0, assignment_count: 0, redundant_count: 0 } }
  rolemngMemoryCache.uniqueAssignedUsers = Number(ssrData.uniqueAssignedUsers || 0)
  rolemngMemoryCache.canManageRoles = Boolean(ssrData.canManageRoles)
  rolemngMemoryCache.canViewDetails = Boolean(ssrData.canViewDetails)
  rolemngMemoryCache.isSuperAdmin = Boolean(ssrData.isSuperAdmin)
  rolemngMemoryCache.auditHistory = Array.isArray(ssrData.auditHistory) ? ssrData.auditHistory : []
}

const groups = ref([...rolemngMemoryCache.groups])
const permissionGroups = ref({ ...rolemngMemoryCache.permissionGroups })
const groupMatrix = ref({ ...rolemngMemoryCache.groupMatrix })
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

const canEditSelectedGroup = computed(() => {
  return Boolean(
    canManageRoles.value &&
    selectedGroup.value &&
    selectedGroup.value.can_edit !== false &&
    (selectedGroup.value.name !== 'superadmin' || isSuperAdmin.value)
  )
})

const lockedPermissions = computed(() => {
  return Array.isArray(selectedGroup.value?.locked_permissions) ? selectedGroup.value.locked_permissions : []
})

const isMatrixDirty = computed(() => {
  if (!selectedGroup.value || !selectedGroup.value.name) {
    return false
  }
  return !arePermissionSetsEqual(selectedPermissions.value, groupMatrix.value[selectedGroup.value.name] || [])
})

const filteredGroups = computed(() => filterRoleGroups(groups.value, groupSearchQuery.value))
const filteredPermissionGroups = computed(() => filterPermissionGroupsMap(permissionGroups.value, permissionSearchQuery.value))

const displayedPermissions = computed(() => {
  if (permissionSearchQuery.value.trim()) {
    return Object.values(filteredPermissionGroups.value).flat()
  }
  return permissionGroups.value[selectedCategory.value] || []
})

const totalPermissionsCount = computed(() => {
  return Object.values(permissionGroups.value).reduce((sum, perms) => sum + (Array.isArray(perms) ? perms.length : 0), 0)
})

const totalRoleAssignments = computed(() => {
  return groups.value.reduce((acc, g) => acc + (parseInt(g.user_count, 10) || 0), 0)
})

/** Checks whether a permission key is mandatory-locked on the active group. @param {string} permName @returns {boolean} */
const isPermissionLocked = (permName) => lockedPermissions.value.includes(permName)

/**
 * Pushes a standardized notification toast via the global core `useToast` store.
 * @param {{ type?: 'info'|'success'|'error', title?: string, message?: string }} options Toast options
 * @returns {void}
 */
const addToast = ({ type = 'info', title = t('RoleMng.toast_info_title'), message = '' }) => {
  pushToast({ type, title, message })
}

/**
 * Switches the active primary tab and updates the `?tab=` URL query string.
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

/** Syncs URL `?tab=` changes on Back/Forward navigation. @returns {void} */
const handlePopState = () => {
  if (typeof window !== 'undefined') {
    activeTab.value = normalizeRoleMngTab((new URLSearchParams(window.location.search)).get('tab'))
  }
}

/** Prompts browser confirmation when leaving with unsaved matrix edits. @param {BeforeUnloadEvent} event @returns {void} */
const handleBeforeUnload = (event) => {
  if (isMatrixDirty.value && canEditSelectedGroup.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

/** Persists reactive state into the per-session in-memory SPA cache. @returns {void} */
const syncCache = () => {
  rolemngMemoryCache.hydrated = true
  rolemngMemoryCache.groups = [...groups.value]
  rolemngMemoryCache.permissionGroups = { ...permissionGroups.value }
  rolemngMemoryCache.groupMatrix = { ...groupMatrix.value }
  rolemngMemoryCache.categoryMeta = { ...categoryMeta.value }
  rolemngMemoryCache.directPermissions = { ...directPermissions.value }
  rolemngMemoryCache.uniqueAssignedUsers = uniqueAssignedUsers.value
  rolemngMemoryCache.canManageRoles = canManageRoles.value
  rolemngMemoryCache.canViewDetails = canViewDetails.value
  rolemngMemoryCache.isSuperAdmin = isSuperAdmin.value
  rolemngMemoryCache.auditHistory = [...auditHistory.value]
}

/** Applies common server response fields and refreshes the SPA cache. @param {Record<string, any>} data @returns {void} */
const applyMutationResponseData = (data) => {
  if (Array.isArray(data.groups)) {
    groups.value = data.groups
    if (selectedGroup.value) {
      const updatedSel = data.groups.find((g) => g.name === selectedGroup.value.name)
      if (updatedSel) {
        selectedGroup.value = { ...updatedSel }
      }
    }
  }
  if (typeof data.uniqueAssignedUsers === 'number') {
    uniqueAssignedUsers.value = data.uniqueAssignedUsers
  }
  if (Array.isArray(data.members)) {
    membersModal.members = data.members
  }
  if (data.directPermissions) {
    directPermissions.value = data.directPermissions
  }
  if (Array.isArray(data.auditHistory)) {
    auditHistory.value = data.auditHistory
  }
  syncCache()
}

/** Opens the confirmation modal with unified defaults. @param {Record<string, any>} cfg @returns {void} */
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

/** Toggles all editable permissions in a category. @param {Array<Record<string, any>>} perms @returns {void} */
const toggleCategoryPermissions = (perms) => {
  if (canEditSelectedGroup.value) {
    selectedPermissions.value = toggleCategorySelection(perms, selectedPermissions.value, lockedPermissions.value)
  }
}

/** Applies group selection and loads saved matrix permissions. @param {Record<string, any>} group @returns {void} */
const applySelectGroup = (group) => {
  if (!group) {
    return
  }
  selectedGroup.value = { ...group }
  selectedPermissions.value = [...(groupMatrix.value[group.name] || [])]
}

/** Switches role group, confirming first when unsaved edits exist. @param {Record<string, any>} group @returns {void} */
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

/** Resets unsaved edits back to persisted matrix. @returns {void} */
const resetSelectedPermissions = () => {
  if (selectedGroup.value) {
    selectedPermissions.value = [...(groupMatrix.value[selectedGroup.value.name] || [])]
  }
}

/** Selects all permissions across all categories. @returns {void} */
const selectAllPermissions = () => {
  if (canEditSelectedGroup.value) {
    selectedPermissions.value = collectAllPermissionNames(permissionGroups.value)
  }
}

/** Clears editable permissions while keeping locked recovery keys. @returns {void} */
const clearAllPermissions = () => {
  if (canEditSelectedGroup.value) {
    selectedPermissions.value = [...lockedPermissions.value]
  }
}

/** Closes confirmation modal unless busy. @returns {void} */
const closeConfirmModal = () => {
  if (!confirmModal.busy) {
    confirmModal.open = false
  }
}

/** Background SWR refresh that preserves dirty edits in progress. @returns {Promise<void>} */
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

/** Persists the selected permissions matrix via `rolemngHttp.post`. @returns {Promise<void>} */
const saveGroup = async () => {
  if (!canEditSelectedGroup.value || !selectedGroup.value?.name || saving.value) {
    return
  }
  saving.value = true
  try {
    const formData = new FormData()
    formData.append('name', selectedGroup.value.name)
    selectedPermissions.value.forEach((perm) => formData.append('permissions[]', perm))
    const { data } = await rolemngHttp.post(ROLEMNG_API.saveGroup, formData)
    if (data && data.success) {
      const synced = Array.isArray(data.savedPermissions) ? [...data.savedPermissions] : [...selectedPermissions.value]
      selectedPermissions.value = synced
      groupMatrix.value[selectedGroup.value.name] = [...synced]
      applyMutationResponseData(data)
      addToast({ type: 'success', title: t('RoleMng.toast_saved_title'), message: data.message || t('RoleMng.group_saved_success') })
    } else {
      addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: (data && data.message) || t('RoleMng.group_save_error') })
    }
  } catch (err) {
    addToast({ type: 'error', title: t('RoleMng.toast_conn_error_title'), message: err?.response?.data?.message || t('RoleMng.connection_error_msg') })
  } finally {
    saving.value = false
  }
}

/** Opens the Group Members modal and loads members. @param {Record<string, any>} group @returns {Promise<void>} */
const openGroupMembersModal = async (group) => {
  if (!group?.name || !canViewDetails.value) {
    return
  }
  membersModal.open = true
  membersModal.loading = true
  membersModal.group = { ...group }
  membersModal.members = []
  membersModal.search = ''
  try {
    const { data } = await rolemngHttp.get(`${ROLEMNG_API.groupUsers}/${encodeURIComponent(group.name)}`)
    if (data && data.success) {
      membersModal.members = Array.isArray(data.members) ? data.members : []
      if (data.group) {
        membersModal.group = data.group
      }
    } else {
      addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: (data && data.message) || t('RoleMng.connection_error_msg') })
    }
  } catch (err) {
    addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: err?.response?.data?.message || t('RoleMng.connection_error_msg') })
  } finally {
    membersModal.loading = false
  }
}

/** Prompts confirmation before removing a member from the open group. @param {Record<string, any>} member @returns {void} */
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

/** Prompts confirmation before revoking a direct user permission. @param {Record<string, any>} user @param {string} permKey @returns {void} */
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

/** Executes confirmed group-switch discard, member removal, or direct-permission revocation. @returns {Promise<void>} */
const executeConfirmAction = async () => {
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
  try {
    const fd = new FormData()
    Object.entries(confirmModal.payload || {}).forEach(([k, v]) => fd.append(k, String(v)))
    const { data } = await rolemngHttp.post(url, fd)
    if (data && data.success) {
      applyMutationResponseData(data)
      confirmModal.open = false
      addToast({ type: 'success', title: t('RoleMng.toast_success_title'), message: data.message || '' })
    } else {
      addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: (data && data.message) || t('RoleMng.connection_error_msg') })
    }
  } catch (err) {
    addToast({ type: 'error', title: t('RoleMng.toast_error_title'), message: err?.response?.data?.message || t('RoleMng.connection_error_msg') })
  } finally {
    confirmModal.busy = false
  }
}

onMounted(() => {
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
    <nav class="tab-bar">
      <button type="button" @click="setActiveTab('matrix')" :class="activeTab === 'matrix' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-shield text-xs"></i><span>{{ t('RoleMng.tab_matrix') }}</span>
      </button>
      <button type="button" @click="setActiveTab('direct')" :class="activeTab === 'direct' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-user-plus text-xs"></i><span>{{ t('RoleMng.tab_direct_perms') }}</span>
        <span class="badge-warning font-mono">{{ directPermissions.summary?.assignment_count || 0 }}</span>
      </button>
      <button type="button" @click="setActiveTab('audit')" :class="activeTab === 'audit' ? 'tab-item-active' : ''" class="tab-item">
        <i class="pi pi-history text-xs"></i><span>{{ t('RoleMng.tab_audit') }}</span>
        <span class="badge-secondary font-mono">{{ auditHistory.length }}</span>
      </button>
    </nav>

    <!-- TAB 1: Fixed Shield Group Cards & Permission Matrix -->
    <div v-show="activeTab === 'matrix'" class="space-y-6">
      <div class="card card-body p-5 space-y-4">
        <div class="page-header border-b border-ld pb-3">
          <div class="flex items-center gap-2">
            <i class="pi pi-shield text-primary text-base"></i>
            <h3 class="text-base font-bold text-ld">{{ t('RoleMng.shield_groups_heading') }}</h3>
            <span class="badge-primary font-mono">{{ filteredGroups.length }} {{ t('RoleMng.group_sfx') }}</span>
          </div>
          <div class="relative w-full sm:w-64">
            <i class="pi pi-search input-icon-left"></i>
            <input v-model="groupSearchQuery" type="text" maxlength="100" :aria-label="t('RoleMng.search_group_placeholder')" :placeholder="t('RoleMng.search_group_placeholder')" class="form-control pl-9 pr-7 py-2 text-xs" />
            <button type="button" v-if="groupSearchQuery" @click="groupSearchQuery = ''" :aria-label="t('RoleMng.clear_all')" class="input-icon-right hover:text-ld p-0.5 cursor-pointer"><i class="pi pi-times"></i></button>
          </div>
        </div>

        <div v-if="filteredGroups.length === 0" class="empty-state">{{ t('App.no_records') }}</div>
        <div v-else class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
          <div
            v-for="group in filteredGroups"
            :key="group.name"
            role="button"
            tabindex="0"
            @click="selectGroup(group)"
            @keydown.enter.prevent="selectGroup(group)"
            @keydown.space.prevent="selectGroup(group)"
            :class="[selectedGroup?.name === group.name ? 'border-primary bg-lightprimary text-primary ring-2 ring-primary/30' : 'border-ld bg-white dark:bg-dark text-ld hover:border-primary/40', 'p-3.5 rounded-md border-2 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1.5 relative overflow-hidden focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary/40']"
          >
            <div v-if="selectedGroup?.name === group.name" class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-primary text-white flex items-center justify-center text-xs shadow z-10"><i class="pi pi-check"></i></div>
            <div :class="[selectedGroup?.name === group.name ? 'bg-primary text-white' : 'bg-lightprimary text-primary border border-primary/20', 'w-10 h-10 rounded-md flex items-center justify-center text-base shrink-0 transition-colors mt-1']">
              <i :class="getGroupIcon(group.name)"></i>
            </div>
            <span class="text-xs font-bold leading-tight truncate max-w-full">{{ group.title || group.name }}</span>
            <span class="font-mono text-xs text-muted truncate max-w-full">@{{ group.name }}</span>
            <div class="flex items-center gap-1 mt-0.5">
              <button
                type="button"
                @click.stop="openGroupMembersModal(group)"
                :disabled="!canViewDetails"
                :title="canViewDetails ? t('RoleMng.view_members_hint') : t('RoleMng.view_details_restricted')"
                class="badge-success font-mono hover:ring-1 hover:ring-success/50 transition-all cursor-pointer inline-flex items-center gap-1 disabled:opacity-60 disabled:cursor-not-allowed"
              >
                <span>{{ group.user_count || 0 }} {{ t('RoleMng.person_sfx') }}</span>
                <i class="pi pi-external-link text-xs"></i>
              </button>
              <span class="badge-secondary font-mono">{{ (groupMatrix[group.name] || []).length }} {{ t('RoleMng.permission_sfx') }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Bottom Container: Permission Matrix Editor -->
      <div class="card card-body p-6 space-y-6">
        <div v-if="selectedGroup" class="space-y-6">
          <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 bg-lightgray dark:bg-darkgray/50 p-4 rounded-md border border-ld">
            <div class="flex items-center gap-3 min-w-0">
              <div class="section-icon-box-secondary text-base"><i class="pi pi-key"></i></div>
              <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                  <h4 class="text-sm font-bold text-ld shrink-0">{{ t('RoleMng.permission_matrix_heading') }}</h4>
                  <span class="badge-primary font-mono shrink-0">{{ selectedGroup.title || selectedGroup.name }} (@{{ selectedGroup.name }})</span>
                  <span class="badge-success font-mono shrink-0">{{ selectedPermissions.length }} / {{ totalPermissionsCount }} {{ t('RoleMng.selected_sfx') }}</span>
                  <span v-if="isMatrixDirty && canEditSelectedGroup" class="badge-warning shrink-0">{{ t('RoleMng.unsaved_badge') }}</span>
                  <span v-if="!canEditSelectedGroup" class="badge-neutral shrink-0"><i class="pi pi-lock text-xs"></i><span>{{ t('RoleMng.readonly_badge') }}</span></span>
                </div>
                <p class="text-xs text-muted mt-0.5 truncate">{{ selectedGroup.description || t('RoleMng.default_group_desc') }}</p>
              </div>
            </div>

            <div class="flex flex-col sm:flex-row items-center gap-2.5 shrink-0">
              <div class="relative w-full sm:w-64">
                <i class="pi pi-filter input-icon-left"></i>
                <input v-model="permissionSearchQuery" type="text" maxlength="100" :aria-label="t('RoleMng.search_perm_placeholder')" :placeholder="t('RoleMng.search_perm_placeholder')" class="form-control pl-9 pr-7 py-2 text-xs" />
                <button type="button" v-if="permissionSearchQuery" @click="permissionSearchQuery = ''" :aria-label="t('RoleMng.clear_all')" class="input-icon-right hover:text-ld p-0.5 cursor-pointer"><i class="pi pi-times"></i></button>
              </div>

              <div class="flex items-center gap-2 w-full sm:w-auto flex-wrap">
                <button type="button" @click="openGroupMembersModal(selectedGroup)" :disabled="!canViewDetails" :title="canViewDetails ? t('RoleMng.view_members_hint') : t('RoleMng.view_details_restricted')" class="btn-outline-sm shrink-0">
                  <i class="pi pi-users text-xs"></i><span>{{ t('RoleMng.view_members_btn') }} ({{ selectedGroup.user_count || 0 }})</span>
                </button>
                <button v-if="canEditSelectedGroup && isMatrixDirty" type="button" @click="resetSelectedPermissions" class="btn-outline-sm shrink-0">
                  <i class="pi pi-refresh text-xs"></i><span>{{ t('RoleMng.reset_changes') }}</span>
                </button>
                <button v-if="canEditSelectedGroup" type="button" @click="selectAllPermissions" class="btn-outline-sm shrink-0">
                  <i class="pi pi-check-square text-xs"></i><span>{{ t('RoleMng.select_all') }}</span>
                </button>
                <button v-if="canEditSelectedGroup" type="button" @click="clearAllPermissions" class="btn-outline-sm shrink-0">
                  <i class="pi pi-minus-circle text-xs"></i><span>{{ t('RoleMng.clear_all') }}</span>
                </button>
                <button v-if="canEditSelectedGroup" type="button" @click="saveGroup" :disabled="saving" class="btn-sm font-bold gap-2 shrink-0">
                  <i :class="saving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-save text-xs'"></i><span>{{ saving ? t('RoleMng.saving') : t('RoleMng.save_matrix') }}</span>
                </button>
              </div>
            </div>
          </div>

          <div v-if="!canEditSelectedGroup && selectedGroup.readonly_reason" class="alert-info items-center text-xs">
            <i class="pi pi-info-circle text-sm shrink-0"></i>
            <span>{{ selectedGroup.readonly_reason }}</span>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <div class="lg:col-span-4 rounded-md border border-ld bg-lightgray/60 dark:bg-darkgray/40 p-3 space-y-1.5">
              <h5 class="text-xs font-bold text-muted uppercase tracking-wider px-2.5 py-1 flex items-center justify-between">
                <span>{{ t('RoleMng.module_categories_heading') }}</span>
                <span class="text-xs font-mono font-semibold text-primary">{{ Object.keys(permissionGroups).length }} {{ t('RoleMng.category_sfx') }}</span>
              </h5>
              <button
                v-for="(perms, catKey) in permissionGroups"
                :key="catKey"
                type="button"
                @click="selectedCategory = catKey"
                :class="[selectedCategory === catKey ? 'border-primary bg-lightprimary text-primary font-bold ring-1 ring-primary/30' : 'border-transparent text-ld hover:bg-white dark:hover:bg-dark', 'w-full p-2.5 rounded-md border text-left text-xs transition-all flex items-center justify-between gap-2 cursor-pointer']"
              >
                <div class="flex items-center gap-2 min-w-0">
                  <div :class="selectedCategory === catKey ? 'bg-primary text-white' : 'bg-lightgray dark:bg-darkgray text-muted'" class="w-6 h-6 rounded-md flex items-center justify-center text-xs shrink-0 transition-colors">
                    <i :class="getCategoryIcon(catKey, categoryMeta)"></i>
                  </div>
                  <span class="truncate uppercase tracking-wider font-semibold">{{ formatCategoryName(catKey, categoryMeta) }}</span>
                </div>
                <span :class="countSelectedInCategory(perms, selectedPermissions) > 0 ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'" class="px-2 py-0.5 rounded-full text-xs font-mono font-bold border shrink-0">
                  {{ countSelectedInCategory(perms, selectedPermissions) }} / {{ perms.length }}
                </span>
              </button>
            </div>

            <div class="lg:col-span-8 space-y-4">
              <div v-if="selectedCategory && permissionGroups[selectedCategory]" class="card card-body p-4 space-y-3">
                <div class="page-header gap-2 border-b border-ld pb-3">
                  <div class="flex items-center gap-2">
                    <div class="section-icon-box"><i :class="getCategoryIcon(selectedCategory, categoryMeta)"></i></div>
                    <div>
                      <h4 class="text-xs font-bold text-ld uppercase tracking-wider">{{ formatCategoryName(selectedCategory, categoryMeta) }} {{ t('RoleMng.module_permissions_sfx') }}</h4>
                      <p class="text-xs text-muted">{{ t('RoleMng.manifest_permissions_hint') }}</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2 shrink-0">
                    <span v-if="permissionSearchQuery.trim()" class="badge-primary font-mono">{{ displayedPermissions.length }} {{ t('RoleMng.permission_sfx') }}</span>
                    <button v-else-if="canEditSelectedGroup" type="button" @click="toggleCategoryPermissions(permissionGroups[selectedCategory])" class="btn-outline-sm shrink-0">
                      <i :class="areAllInCategorySelected(permissionGroups[selectedCategory], selectedPermissions) ? 'pi pi-times-circle' : 'pi pi-check-circle'" class="text-xs"></i>
                      <span>{{ areAllInCategorySelected(permissionGroups[selectedCategory], selectedPermissions) ? t('RoleMng.deselect_all_in_category') : t('RoleMng.select_all_in_category') }}</span>
                    </button>
                  </div>
                </div>
                <div v-if="displayedPermissions.length === 0" class="empty-state">{{ t('App.no_records') }}</div>
                <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                  <label
                    v-for="p in displayedPermissions"
                    :key="p.name"
                    :class="[
                      selectedPermissions.includes(p.name) ? 'border-primary/80 bg-lightprimary ring-1 ring-primary/30' : 'border-ld bg-white dark:bg-dark hover:border-primary/40',
                      canEditSelectedGroup && !isPermissionLocked(p.name) ? 'cursor-pointer' : 'opacity-80 cursor-not-allowed',
                      'flex items-start gap-3 p-3 rounded-md border transition-all'
                    ]"
                  >
                    <input type="checkbox" :value="p.name" v-model="selectedPermissions" :disabled="!canEditSelectedGroup || isPermissionLocked(p.name)" class="form-check-input mt-0.5 shrink-0 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed" />
                    <div class="min-w-0 flex-1">
                      <div class="flex items-center justify-between gap-2">
                        <div class="text-xs font-bold text-ld truncate">{{ p.title || p.name }}</div>
                        <span v-if="isPermissionLocked(p.name)" class="badge-neutral font-mono shrink-0" :title="t('RoleMng.locked_perm_hint')">
                          <i class="pi pi-lock text-xs"></i><span>{{ t('RoleMng.locked_perm_badge') }}</span>
                        </span>
                      </div>
                      <div class="text-xs font-mono text-primary mt-0.5 truncate">{{ p.name }}</div>
                      <p v-if="p.description" class="text-xs text-muted mt-1 line-clamp-1">{{ p.description }}</p>
                    </div>
                  </label>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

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
  </div>
</template>
