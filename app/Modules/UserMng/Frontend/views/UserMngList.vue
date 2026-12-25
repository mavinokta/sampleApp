<script setup>
/**
 * UserMngList.vue (Standalone User Management List View)
 *
 * Dual-Engine Parity -> `Modules\UserMng\Views\usermng\list\index.php`.
 * Self-contained single-file component with 0ms in-memory cache (`usermngMemoryCache`).
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import SudoConfirmModal from '@/components/common/SudoConfirmModal.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import { navigateTo } from '@/composables/usePageRouter'
import { resolveBcp47Locale } from '@/utils/formatters'
import { withAppBasePath } from '@/utils/globalCsrf'
import usermngHttp, { isUserMngCancel } from '../utils/usermngHttp'
import {
  USERMNG_API, hydrateUserListStateFromWindow, applyUserListRevalidatePayload,
  resolveGroupBadgeClass, resolveUserListFullName, resolveUserListAvatar,
  filterAndSortUserList, buildUserListExportUrl, resolveStatusToggleTitle,
  applyUserActiveToggleSuccess, applyUserDeleteSuccess
} from '../utils/usermngApi'

const { t, currentLang } = useI18n()
useToast()

const hydrated = hydrateUserListStateFromWindow(t)
const users = ref(hydrated.users)
const groups = ref(hydrated.groups)
const summary = ref(hydrated.summary)

const initialPerms = hydrated.perms
const canAction = ref(Boolean(initialPerms.canAction))
const canView = ref(Boolean(initialPerms.canView))
const canRoles = ref(Boolean(initialPerms.canRoles))
const canManageRoles = ref(initialPerms.canManageRoles !== undefined ? Boolean(initialPerms.canManageRoles) : Boolean(initialPerms.canRoles))

/** @param {Record<string, any>|null} user @returns {boolean} */
const canManageRow = (user) => Boolean(canAction.value && Boolean(user?.can_manage))

/** @param {Record<string, any>|null} user @returns {boolean} */
const canViewRow = (user) => Boolean(canView.value && !canManageRow(user))

// Rule 3: No Ghost Search Filters in Vue Mount
const searchUsername = ref('')
const searchEmail = ref('')
const selectedGroup = ref('')
const selectedStatus = ref('')
const onlyDirectPerms = ref(false)
const page = ref(1)
const limit = ref(10)
const sortField = ref('id')
const sortOrder = ref('ASC')

const successMsg = ref(hydrated.flash.success)
const errorMsg = ref(hydrated.flash.error)

const deleteModalOpen = ref(false)
const userToDelete = ref(null)
const deleting = ref(false)

let revalidateController = null

/**
 * Fetches the latest user list and permissions in the background via `/usermng/api/list`.
 * @returns {Promise<void>}
 */
const revalidateList = async () => {
  if (revalidateController) {
    revalidateController.abort()
  }
  revalidateController = new AbortController()
  try {
    const res = await usermngHttp.get(USERMNG_API.apiList, { signal: revalidateController.signal })
    applyUserListRevalidatePayload(res.data, { users, groups, summary, canAction, canView, canRoles, canManageRoles })
  } catch (err) {
    if (!isUserMngCancel(err)) {
      // Keep cached user rows on silent background revalidation error
    }
  }
}

onMounted(() => {
  revalidateList()
})

onUnmounted(() => {
  if (revalidateController) {
    revalidateController.abort()
  }
})

const getUserFullName = resolveUserListFullName
const getUserAvatar = resolveUserListAvatar

/**
 * Updates client-side table sort field and direction.
 * @param {string} field Target sort key
 * @returns {void}
 */
const handleSort = (field) => {
  if (sortField.value === field) {
    sortOrder.value = sortOrder.value === 'ASC' ? 'DESC' : 'ASC'
  } else {
    sortField.value = field
    sortOrder.value = 'ASC'
  }
}

const filteredUsers = computed(() => filterAndSortUserList(users.value, {
  searchUsername: searchUsername.value,
  searchEmail: searchEmail.value,
  selectedGroup: selectedGroup.value,
  selectedStatus: selectedStatus.value,
  onlyDirectPerms: onlyDirectPerms.value,
  sortField: sortField.value,
  sortOrder: sortOrder.value
}))

const totalRecords = computed(() => filteredUsers.value.length)
const totalPages = computed(() => Math.ceil(totalRecords.value / limit.value) || 1)
const startRecord = computed(() => (totalRecords.value === 0 ? 0 : (page.value - 1) * limit.value + 1))
const endRecord = computed(() => Math.min(page.value * limit.value, totalRecords.value))

// Rule 4: Pagination Safety Watcher
watch(totalPages, (newTotalPages) => {
  if (page.value > newTotalPages) {
    page.value = 1
  }
}, { immediate: true })

const paginatedUsers = computed(() => filteredUsers.value.slice((page.value - 1) * limit.value, page.value * limit.value))

/** @returns {void} */
const handleSearch = () => {
  page.value = 1
}

/**
 * Clears all search and KPI filters.
 * @returns {void}
 */
const resetFilters = () => {
  searchUsername.value = ''
  searchEmail.value = ''
  selectedGroup.value = ''
  selectedStatus.value = ''
  onlyDirectPerms.value = false
  page.value = 1
}

/**
 * Applies a quick status or permission filter when clicking one of the KPI summary cards.
 *
 * @param {'all'|'active'|'inactive'|'direct'} mode Target KPI filter mode
 * @returns {void}
 */
const applyKpiFilter = (mode) => {
  if (mode === 'all') {
    resetFilters()
    return
  }
  if (mode === 'active') {
    selectedStatus.value = '1'
  } else if (mode === 'inactive') {
    selectedStatus.value = '0'
  } else {
    selectedStatus.value = ''
  }
  onlyDirectPerms.value = mode === 'direct'
  page.value = 1
}

const isAllKpiActive = computed(
  () => !searchUsername.value && !searchEmail.value && !selectedGroup.value && selectedStatus.value === '' && !onlyDirectPerms.value
)

/**
 * Resolves the TailwindAdmin semantic badge utility class for a Shield group item.
 * @param {object|string} group Group entry or slug from user.groups.
 * @returns {string}
 */
const getGroupBadgeClass = (group) => resolveGroupBadgeClass(group)

/**
 * Checks whether the given group item represents the superadmin role.
 *
 * @param {object|string} group Group entry or slug from user.groups.
 * @returns {boolean} True when the group is superadmin.
 */
const isSuperadminGroup = (group) => String(group?.key || group?.name || group || '').toLowerCase().trim() === 'superadmin'

/**
 * Builds a tooltip string listing a user's direct Shield permissions.
 *
 * @param {object}  user      User list row payload.
 * @param {boolean} clickable Whether the actor can open the permissions tab from this badge.
 * @returns {string} Localized tooltip text with comma-separated permission keys.
 */
const getDirectPermTooltip = (user, clickable = false) => {
  const perms = Array.isArray(user?.direct_permissions) ? user.direct_permissions : []
  const prefix = clickable ? t('UserMng.direct_perms_tooltip') : t('UserMng.direct_perms_readonly_tooltip')
  return `${prefix} ${perms.join(', ')}`.trim()
}

const exportUrl = computed(() =>
  buildUserListExportUrl(USERMNG_API.export, {
    searchUsername: searchUsername.value,
    searchEmail: searchEmail.value,
    selectedGroup: selectedGroup.value,
    selectedStatus: selectedStatus.value,
    onlyDirectPerms: onlyDirectPerms.value,
    sortField: sortField.value,
    sortOrder: sortOrder.value
  })
)

// Rule 9: Interactive Clickable Active/Passive Status Toggle with reactive double-click lock & Sudo Mode support
const togglingIds = ref({})
const sudoModalOpen = ref(false)
const sudoModalError = ref('')
const sudoActionType = ref('delete')
const pendingDeleteUser = ref(null)
const pendingToggleUser = ref(null)

/**
 * Toggles a user's active status via POST without reloading the page (supports Sudo Mode `428`).
 * @param {Record<string, any>} user           Target user row object
 * @param {string}              [inlinePwd=''] Optional Sudo Mode confirmation password
 * @returns {Promise<void>}
 */
const toggleActive = async (user, inlinePwd = '') => {
  const uid = Number(user.id)
  if (togglingIds.value[uid]) {
    return
  }
  togglingIds.value = { ...togglingIds.value, [uid]: true }
  const oldActive = Number(user.active) ? 1 : 0
  const newActive = oldActive ? 0 : 1
  user.active = newActive
  errorMsg.value = ''
  sudoModalError.value = ''

  try {
    const formData = new FormData()
    formData.append('data', newActive ? 'true' : 'false')
    if (inlinePwd) {
      formData.append('sudo_password', inlinePwd)
    }
    const { data } = await usermngHttp.post(USERMNG_API.active(uid), formData)
    if (data && data.success) {
      applyUserActiveToggleSuccess(user, oldActive, newActive, data, users, summary)
      sudoModalOpen.value = false
      pendingToggleUser.value = null
    } else {
      user.active = oldActive
      errorMsg.value = (data && data.message) || t('UserMng.status_update_error')
    }
  } catch (err) {
    user.active = oldActive
    const resp = err && err.response ? err.response.data : null
    if (err?.response?.status === 428 || resp?.sudoRequired) {
      pendingToggleUser.value = user
      sudoActionType.value = 'toggle'
      sudoModalError.value = sudoModalOpen.value ? ((resp && resp.message) || t('App.sudo.required')) : ''
      sudoModalOpen.value = true
      return
    }
    errorMsg.value = (resp && resp.message) || t('UserMng.status_update_error')
  } finally {
    const nextMap = { ...togglingIds.value }
    delete nextMap[uid]
    togglingIds.value = nextMap
  }
}

/**
 * Opens the delete confirmation modal for a user row.
 * @param {Event|null}          event Click event
 * @param {Record<string, any>} user  Target user row object
 * @returns {void}
 */
const confirmDelete = (event, user) => {
  if (event) {
    event.preventDefault()
  }
  sudoActionType.value = 'delete'
  userToDelete.value = user
  deleteModalOpen.value = true
}

/**
 * Dispatches Sudo Mode password confirmation to the pending toggle or delete action.
 *
 * @param {string} password Entered current password
 * @returns {void}
 */
const handleSudoModalConfirm = (password) => {
  if (sudoActionType.value === 'toggle' && pendingToggleUser.value) {
    toggleActive(pendingToggleUser.value, password)
  } else {
    handleDeleteConfirm(password)
  }
}

/**
 * Clears pending Sudo action targets when the modal closes.
 *
 * @returns {void}
 */
const clearPendingSudoTargets = () => {
  pendingDeleteUser.value = null
  pendingToggleUser.value = null
}

/**
 * Executes confirmed user deletion via POST with Sudo Mode support and updates cached summary counters.
 *
 * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
 * @returns {Promise<void>}
 */
const handleDeleteConfirm = async (inlinePwd = '') => {
  const targetUser = userToDelete.value || pendingDeleteUser.value
  if (!targetUser || deleting.value) {
    return
  }
  deleting.value = true
  errorMsg.value = ''
  successMsg.value = ''
  sudoModalError.value = ''

  try {
    const payload = inlinePwd ? { sudo_password: inlinePwd } : {}
    const res = await usermngHttp.post(USERMNG_API.delete(targetUser.id), payload)
    const data = res.data
    if (data && data.success) {
      applyUserDeleteSuccess(targetUser.id, users, summary)
      deleteModalOpen.value = false
      sudoModalOpen.value = false
      userToDelete.value = null
      pendingDeleteUser.value = null
      successMsg.value = data.message || t('UserMng.delete_success')
      setTimeout(() => {
        successMsg.value = ''
      }, 4000)
    } else {
      deleteModalOpen.value = false
      errorMsg.value = (data && data.message) || t('UserMng.delete_error')
    }
  } catch (err) {
    const status = err?.response?.status
    const resp = err && err.response ? err.response.data : null
    if (status === 428 || resp?.sudoRequired) {
      pendingDeleteUser.value = targetUser
      deleteModalOpen.value = false
      sudoModalError.value = sudoModalOpen.value ? ((resp && resp.message) || t('App.sudo.required')) : ''
      sudoModalOpen.value = true
      return
    }
    deleteModalOpen.value = false
    errorMsg.value = (resp && resp.message) || t('UserMng.delete_error')
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <!-- Messages -->
    <div v-if="successMsg" class="alert-success justify-between shadow-xs">
      <div class="flex items-center gap-3">
        <i class="pi pi-check-circle text-success"></i>
        <span class="text-xs font-semibold">{{ successMsg }}</span>
      </div>
      <button type="button" @click="successMsg = ''" class="text-muted hover:text-ld cursor-pointer" :aria-label="t('UserMng.camera.close')"><i class="pi pi-times text-xs"></i></button>
    </div>
    <div v-if="errorMsg" class="alert-error justify-between shadow-xs">
      <div class="flex items-center gap-3">
        <i class="pi pi-exclamation-triangle text-error"></i>
        <span class="text-xs font-semibold">{{ errorMsg }}</span>
      </div>
      <button type="button" @click="errorMsg = ''" class="text-muted hover:text-ld cursor-pointer" :aria-label="t('UserMng.camera.close')"><i class="pi pi-times text-xs"></i></button>
    </div>

    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb
      icon="pi pi-users"
      :pageTitle="t('UserMng.module_name')"
      :items="[{ title: t('App.home'), url: '/dashboard' }, { title: t('UserMng.module_name'), url: '/usermng' }, { title: t('UserMng.list_title') }]"
    >
      <template #actions>
        <a v-if="canView || canAction" :href="exportUrl" class="btn-outline" :title="t('UserMng.export_csv_excel')">
          <i class="pi pi-download text-xs"></i>
          <span>{{ t('UserMng.csv_excel') }}</span>
        </a>
        <a v-if="canRoles" :href="withAppBasePath('/rolemng')" @click.prevent="navigateTo('/rolemng')" class="btn-outline">
          <i class="pi pi-shield text-xs"></i>
          <span>{{ t('UserMng.permission_title') }}</span>
        </a>
        <a v-if="canAction" :href="withAppBasePath('/usermng/add')" @click.prevent="navigateTo('/usermng/add')" class="btn">
          <i class="pi pi-user-plus text-xs"></i>
          <span>{{ t('UserMng.new_user') }}</span>
        </a>
      </template>
    </PageBreadcrumb>

    <!-- KPI Summary Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <button type="button" @click="applyKpiFilter('all')" :class="isAllKpiActive ? 'border-primary/60' : ''" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-primary/40 transition-colors">
        <div>
          <p class="text-xs text-muted font-medium">{{ t('UserMng.kpi_total_users') }}</p>
          <p class="text-xl font-bold text-ld mt-0.5 font-mono">{{ summary.total ?? totalRecords }}</p>
        </div>
        <div class="section-icon-box"><i class="pi pi-users text-base"></i></div>
      </button>
      <button type="button" @click="applyKpiFilter('active')" :class="selectedStatus === '1' ? 'border-success/60' : ''" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-success/40 transition-colors">
        <div>
          <p class="text-xs text-muted font-medium">{{ t('UserMng.kpi_active_users') }}</p>
          <p class="text-xl font-bold text-ld mt-0.5 font-mono">{{ summary.active ?? 0 }}</p>
        </div>
        <div class="section-icon-box-success"><i class="pi pi-check-circle text-base"></i></div>
      </button>
      <button type="button" @click="applyKpiFilter('inactive')" :class="selectedStatus === '0' ? 'border-secondary/60' : ''" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-secondary/40 transition-colors">
        <div>
          <p class="text-xs text-muted font-medium">{{ t('UserMng.kpi_inactive_users') }}</p>
          <p class="text-xl font-bold text-ld mt-0.5 font-mono">{{ summary.inactive ?? 0 }}</p>
        </div>
        <div class="section-icon-box-secondary"><i class="pi pi-ban text-base"></i></div>
      </button>
      <button type="button" @click="applyKpiFilter('direct')" :class="onlyDirectPerms ? 'border-warning/60' : ''" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-warning/40 transition-colors">
        <div>
          <p class="text-xs text-muted font-medium">{{ t('UserMng.kpi_direct_perm_users') }}</p>
          <p class="text-xl font-bold text-ld mt-0.5 font-mono">{{ summary.direct_perms ?? 0 }}</p>
        </div>
        <div class="section-icon-box-warning"><i class="pi pi-key text-base"></i></div>
      </button>
    </div>

    <!-- Filters Section -->
    <div class="card card-body">
      <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4 items-end">
        <div class="flex flex-col">
          <label class="form-label text-xs">{{ t('UserMng.search') }}</label>
          <div class="relative">
            <i class="pi pi-search input-icon-left z-10"></i>
            <input v-model="searchUsername" type="text" :placeholder="t('UserMng.search_placeholder')" class="form-control pl-9" @input="handleSearch" @keyup.enter="handleSearch" />
          </div>
        </div>
        <div class="flex flex-col">
          <label class="form-label text-xs">{{ t('UserMng.email') }}</label>
          <input v-model="searchEmail" type="text" :placeholder="t('UserMng.email_filter_placeholder')" class="form-control" @input="handleSearch" @keyup.enter="handleSearch" />
        </div>
        <div class="flex flex-col">
          <label class="form-label text-xs">{{ t('UserMng.groups_section') }}</label>
          <select v-model="selectedGroup" class="form-select w-full" @change="handleSearch">
            <option value="">{{ t('UserMng.all') }}</option>
            <option v-for="grp in groups" :key="grp.name || grp.key" :value="grp.name || grp.key">{{ grp.title || grp.name }}</option>
          </select>
        </div>
        <div class="flex flex-col">
          <label class="form-label text-xs">{{ t('UserMng.status') }}</label>
          <select v-model="selectedStatus" class="form-select w-full" @change="handleSearch">
            <option value="">{{ t('UserMng.all') }}</option>
            <option value="1">{{ t('UserMng.active') }}</option>
            <option value="0">{{ t('UserMng.inactive') }}</option>
          </select>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <label class="inline-flex items-center gap-2 text-xs font-semibold text-ld cursor-pointer">
            <input v-model="onlyDirectPerms" type="checkbox" class="form-check-input" @change="handleSearch" />
            <span>{{ t('UserMng.filter_direct_perms_only') }}</span>
          </label>
          <button type="button" @click="resetFilters" class="btn-outline w-full sm:w-auto text-xs font-semibold">
            <i class="pi pi-refresh text-xs me-1"></i>
            <span>{{ t('App.action.reset') }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Top Pagination Bar -->
    <div class="card px-5 py-3 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-muted">
      <div class="flex items-center gap-3">
        <div class="flex items-center gap-1.5">
          <span class="text-xs font-semibold">{{ t('App.pagination.per_page') }}</span>
          <select v-model="limit" @change="page = 1" class="rounded-md border border-ld bg-lightgray dark:bg-darkgray px-2 py-1 text-xs font-bold text-ld focus:outline-hidden cursor-pointer">
            <option :value="10">10</option>
            <option :value="20">20</option>
            <option :value="50">50</option>
            <option :value="100">100</option>
          </select>
        </div>
        <span>{{ t('UserMng.total_prefix') }} <span class="font-bold text-ld">{{ totalRecords }}</span> {{ t('UserMng.records_from') }} <span class="font-bold text-ld">{{ startRecord }} - {{ endRecord }}</span> {{ t('UserMng.showing_sfx') }}</span>
      </div>
      <div class="flex items-center gap-1">
        <button type="button" @click="page = 1" :disabled="page === 1" class="btn-icon-outline" :title="t('UserMng.first_page')" :aria-label="t('UserMng.first_page')"><i class="pi pi-angle-double-left text-xs"></i></button>
        <button type="button" @click="page--" :disabled="page === 1" class="btn-icon-outline" :title="t('UserMng.prev_page')" :aria-label="t('UserMng.prev_page')"><i class="pi pi-angle-left text-xs"></i></button>
        <span class="px-3 py-1 text-xs font-semibold text-ld">{{ t('App.pagination.page') }} {{ page }} / {{ totalPages }}</span>
        <button type="button" @click="page++" :disabled="page >= totalPages" class="btn-icon-outline" :title="t('UserMng.next_page')" :aria-label="t('UserMng.next_page')"><i class="pi pi-angle-right text-xs"></i></button>
        <button type="button" @click="page = totalPages" :disabled="page >= totalPages" class="btn-icon-outline" :title="t('UserMng.last_page')" :aria-label="t('UserMng.last_page')"><i class="pi pi-angle-double-right text-xs"></i></button>
      </div>
    </div>

    <!-- Table Section -->
    <div class="card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full table-fixed border-collapse text-left text-sm text-muted">
          <thead>
            <tr class="table-header-row">
              <th tabindex="0" @click="handleSort('id')" @keydown.enter.prevent="handleSort('id')" @keydown.space.prevent="handleSort('id')" class="w-16 px-4 py-3.5 cursor-pointer hover:text-ld transition-colors">
                <div class="flex items-center gap-1.5">
                  <span>{{ t('UserMng.id') }}</span>
                  <i v-if="sortField === 'id'" :class="sortOrder === 'ASC' ? 'pi pi-sort-amount-up text-primary' : 'pi pi-sort-amount-down text-primary'" class="text-xs"></i>
                  <i v-else class="pi pi-sort-alt text-muted text-xs opacity-50"></i>
                </div>
              </th>
              <th tabindex="0" @click="handleSort('username')" @keydown.enter.prevent="handleSort('username')" @keydown.space.prevent="handleSort('username')" class="w-1/5 px-4 py-3.5 cursor-pointer hover:text-ld transition-colors">
                <div class="flex items-center gap-1.5">
                  <span>{{ t('UserMng.username') }}</span>
                  <i v-if="sortField === 'username'" :class="sortOrder === 'ASC' ? 'pi pi-sort-amount-up text-primary' : 'pi pi-sort-amount-down text-primary'" class="text-xs"></i>
                  <i v-else class="pi pi-sort-alt text-muted text-xs opacity-50"></i>
                </div>
              </th>
              <th tabindex="0" @click="handleSort('fullName')" @keydown.enter.prevent="handleSort('fullName')" @keydown.space.prevent="handleSort('fullName')" class="w-1/4 px-4 py-3.5 cursor-pointer hover:text-ld transition-colors">
                <div class="flex items-center gap-1.5">
                  <span>{{ t('UserMng.name_surname') }}</span>
                  <i v-if="sortField === 'fullName'" :class="sortOrder === 'ASC' ? 'pi pi-sort-amount-up text-primary' : 'pi pi-sort-amount-down text-primary'" class="text-xs"></i>
                  <i v-else class="pi pi-sort-alt text-muted text-xs opacity-50"></i>
                </div>
              </th>
              <th tabindex="0" @click="handleSort('email')" @keydown.enter.prevent="handleSort('email')" @keydown.space.prevent="handleSort('email')" class="w-1/4 px-4 py-3.5 cursor-pointer hover:text-ld transition-colors">
                <div class="flex items-center gap-1.5">
                  <span>{{ t('UserMng.email') }}</span>
                  <i v-if="sortField === 'email'" :class="sortOrder === 'ASC' ? 'pi pi-sort-amount-up text-primary' : 'pi pi-sort-amount-down text-primary'" class="text-xs"></i>
                  <i v-else class="pi pi-sort-alt text-muted text-xs opacity-50"></i>
                </div>
              </th>
              <th class="w-1/5 px-4 py-3.5">{{ t('UserMng.groups_section') }}</th>
              <th tabindex="0" @click="handleSort('last_active')" @keydown.enter.prevent="handleSort('last_active')" @keydown.space.prevent="handleSort('last_active')" class="w-36 px-4 py-3.5 cursor-pointer hover:text-ld transition-colors">
                <div class="flex items-center gap-1.5">
                  <span>{{ t('UserMng.last_active_col') }}</span>
                  <i v-if="sortField === 'last_active'" :class="sortOrder === 'ASC' ? 'pi pi-sort-amount-up text-primary' : 'pi pi-sort-amount-down text-primary'" class="text-xs"></i>
                  <i v-else class="pi pi-sort-alt text-muted text-xs opacity-50"></i>
                </div>
              </th>
              <th tabindex="0" @click="handleSort('active')" @keydown.enter.prevent="handleSort('active')" @keydown.space.prevent="handleSort('active')" class="w-24 px-4 py-3.5 text-center cursor-pointer hover:text-ld transition-colors">
                <div class="flex items-center justify-center gap-1.5">
                  <span>{{ t('UserMng.status') }}</span>
                  <i v-if="sortField === 'active'" :class="sortOrder === 'ASC' ? 'pi pi-sort-amount-up text-primary' : 'pi pi-sort-amount-down text-primary'" class="text-xs"></i>
                  <i v-else class="pi pi-sort-alt text-muted text-xs opacity-50"></i>
                </div>
              </th>
              <th class="w-32 px-4 py-3.5 text-right">{{ t('UserMng.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder">
            <tr v-if="paginatedUsers.length === 0">
              <td colspan="8" class="p-6">
                <div class="empty-state flex flex-col items-center justify-center gap-3">
                  <i class="pi pi-users text-3xl text-muted"></i>
                  <span>{{ t('App.no_records') }}</span>
                  <button v-if="!isAllKpiActive" type="button" @click="resetFilters" class="btn-outline-sm text-xs">
                    <i class="pi pi-refresh text-xs"></i>
                    <span>{{ t('App.action.reset') }}</span>
                  </button>
                </div>
              </td>
            </tr>

            <tr v-else v-for="user in paginatedUsers" :key="user.id" class="table-row">
              <td class="px-4 py-3 font-mono text-xs text-muted">{{ user.id }}</td>
              <td class="px-4 py-3 font-semibold text-ld">
                <div class="flex items-center gap-2">
                  <a v-if="canManageRow(user) || canViewRow(user)" :href="USERMNG_API.editPage(user.id)" @click.prevent="navigateTo(USERMNG_API.editPage(user.id))" class="flex items-center gap-2 min-w-0 hover:text-primary transition-colors">
                    <div class="w-7 h-7 rounded-full overflow-hidden bg-lightprimary text-primary font-bold text-xs flex items-center justify-center border border-primary/25 shrink-0">
                      <img v-if="getUserAvatar(user)" :src="getUserAvatar(user)" :alt="user.username" class="w-full h-full object-cover" />
                      <span v-else>{{ (user.username || 'U').charAt(0).toLocaleUpperCase(resolveBcp47Locale(currentLang)) }}</span>
                    </div>
                    <span class="truncate" :title="user.username">{{ user.username }}</span>
                  </a>
                  <template v-else>
                    <div class="w-7 h-7 rounded-full overflow-hidden bg-lightprimary text-primary font-bold text-xs flex items-center justify-center border border-primary/25 shrink-0">
                      <img v-if="getUserAvatar(user)" :src="getUserAvatar(user)" :alt="user.username" class="w-full h-full object-cover" />
                      <span v-else>{{ (user.username || 'U').charAt(0).toLocaleUpperCase(resolveBcp47Locale(currentLang)) }}</span>
                    </div>
                    <span class="truncate" :title="user.username">{{ user.username }}</span>
                  </template>
                  <span v-if="user.is_self" class="badge-info shrink-0">{{ t('UserMng.you_badge') }}</span>
                </div>
              </td>
              <td class="px-4 py-3 font-medium text-ld"><span class="block truncate" :title="getUserFullName(user)">{{ getUserFullName(user) }}</span></td>
              <td class="px-4 py-3 text-ld"><span class="block truncate font-mono text-xs" :title="user.email">{{ user.email || '-' }}</span></td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap items-center gap-1.5">
                  <span
                    v-for="g in (user.groups || [{ title: user.group || t('UserMng.groups.user.title') }])"
                    :key="g.key || g.name || g.title || g"
                    :class="getGroupBadgeClass(g)"
                  >
                    <i v-if="isSuperadminGroup(g)" class="pi pi-shield text-xs"></i>
                    <span>{{ g.title || g.name || g }}</span>
                  </span>
                  <template v-if="Number(user.direct_permission_count || 0) > 0">
                    <a
                      v-if="canManageRow(user) && canManageRoles"
                      :href="USERMNG_API.editPermissionsPage(user.id)"
                      @click.prevent="navigateTo(USERMNG_API.editPermissionsPage(user.id))"
                      class="badge-warning hover:opacity-85 transition-opacity"
                      :title="getDirectPermTooltip(user, true)"
                    >
                      <i class="pi pi-key text-xs"></i>
                      <span>+{{ user.direct_permission_count }} {{ t('UserMng.direct_perms_sfx') }}</span>
                    </a>
                    <span v-else class="badge-warning" :title="getDirectPermTooltip(user, false)">
                      <i class="pi pi-key text-xs"></i>
                      <span>+{{ user.direct_permission_count }} {{ t('UserMng.direct_perms_sfx') }}</span>
                    </span>
                  </template>
                </div>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-muted whitespace-nowrap">
                {{ user.last_active_display || user.last_active || t('UserMng.never_active') }}
              </td>
              <td class="px-4 py-3 text-center">
                <button
                  type="button"
                  :disabled="user.is_self || !canManageRow(user) || Boolean(togglingIds[user.id])"
                  @click="!(user.is_self || !canManageRow(user)) && toggleActive(user)"
                  :class="[Number(user.active) ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld', (user.is_self || !canManageRow(user)) ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer hover:scale-105 transition-transform disabled:opacity-60 disabled:cursor-wait']"
                  class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                  :title="resolveStatusToggleTitle(user, canManageRow(user), t)"
                >
                  <span class="w-1.5 h-1.5 rounded-full" :class="Number(user.active) ? 'bg-success' : 'bg-bodytext/60'"></span>
                  <span>{{ Number(user.active) ? t('UserMng.active') : t('UserMng.inactive') }}</span>
                </button>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <div class="table-actions">
                  <template v-if="!canManageRow(user)">
                    <a v-if="canViewRow(user)" :href="USERMNG_API.editPage(user.id)" @click.prevent="navigateTo(USERMNG_API.editPage(user.id))" class="btn-action-view" :title="t('UserMng.view_only_hint')" :aria-label="t('UserMng.view_only_hint')"><i class="pi pi-eye text-xs"></i></a>
                    <span v-else class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-lightgray dark:bg-darkgray text-muted cursor-not-allowed" :title="t('UserMng.protected_account_hint')" :aria-label="t('UserMng.protected_account_hint')">
                      <i class="pi pi-lock text-xs"></i>
                    </span>
                  </template>
                  <template v-else>
                    <a v-if="canManageRoles" :href="USERMNG_API.editPermissionsTab(user.id)" @click.prevent="navigateTo(USERMNG_API.editPermissionsTab(user.id))" class="btn-action-view" :title="t('UserMng.quick_permissions_hint')" :aria-label="t('UserMng.quick_permissions_hint')"><i class="pi pi-shield text-xs"></i></a>
                    <a :href="USERMNG_API.editPage(user.id)" @click.prevent="navigateTo(USERMNG_API.editPage(user.id))" class="btn-action-edit" :title="t('UserMng.edit')" :aria-label="t('UserMng.edit')"><i class="pi pi-pencil text-xs"></i></a>
                    <button v-if="user.is_self" type="button" disabled class="btn-action-delete opacity-40 cursor-not-allowed" :title="t('UserMng.self_delete_locked_hint')" :aria-label="t('UserMng.self_delete_locked_hint')"><i class="pi pi-trash text-xs"></i></button>
                    <button v-else type="button" @click="confirmDelete($event, user)" class="btn-action-delete" :title="t('UserMng.delete')" :aria-label="t('UserMng.delete')"><i class="pi pi-trash text-xs"></i></button>
                  </template>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Bottom Pagination Bar -->
      <div class="flex flex-col sm:flex-row items-center justify-between gap-4 border-t border-ld bg-lightgray/50 dark:bg-darkgray/30 px-5 py-3.5">
        <div class="flex items-center gap-3 text-xs text-muted">
          <div class="flex items-center gap-1.5">
            <span class="text-xs font-semibold">{{ t('App.pagination.per_page') }}</span>
            <select v-model="limit" @change="page = 1" class="rounded-md border border-ld bg-white dark:bg-dark px-2 py-1 text-xs font-bold text-ld focus:outline-hidden cursor-pointer">
              <option :value="10">10</option>
              <option :value="20">20</option>
              <option :value="50">50</option>
              <option :value="100">100</option>
            </select>
          </div>
          <span>{{ t('UserMng.total_prefix') }} <span class="font-bold text-ld">{{ totalRecords }}</span> {{ t('UserMng.records_from') }} <span class="font-bold text-ld">{{ startRecord }} - {{ endRecord }}</span> {{ t('UserMng.showing_sfx') }}</span>
        </div>

        <div class="flex items-center gap-1">
          <button type="button" @click="page = 1" :disabled="page === 1" class="btn-icon-outline" :title="t('UserMng.first_page')" :aria-label="t('UserMng.first_page')"><i class="pi pi-angle-double-left text-xs"></i></button>
          <button type="button" @click="page--" :disabled="page === 1" class="btn-icon-outline" :title="t('UserMng.prev_page')" :aria-label="t('UserMng.prev_page')"><i class="pi pi-angle-left text-xs"></i></button>
          <span class="px-3 py-1 text-xs font-semibold text-ld">{{ t('App.pagination.page') }} {{ page }} / {{ totalPages }}</span>
          <button type="button" @click="page++" :disabled="page >= totalPages" class="btn-icon-outline" :title="t('UserMng.next_page')" :aria-label="t('UserMng.next_page')"><i class="pi pi-angle-right text-xs"></i></button>
          <button type="button" @click="page = totalPages" :disabled="page >= totalPages" class="btn-icon-outline" :title="t('UserMng.last_page')" :aria-label="t('UserMng.last_page')"><i class="pi pi-angle-double-right text-xs"></i></button>
        </div>
      </div>
    </div>

    <!-- Reusable Visual Confirm Delete Modal -->
    <ConfirmDeleteModal
      v-model:isOpen="deleteModalOpen"
      :title="t('UserMng.delete_user')"
      :description="t('UserMng.delete_confirm')"
      :itemTitle="userToDelete ? (getUserFullName(userToDelete) !== '-' ? `${userToDelete.username} (${getUserFullName(userToDelete)})` : userToDelete.username) : ''"
      @confirm="handleDeleteConfirm()"
    />
    <SudoConfirmModal v-model:is-open="sudoModalOpen" :loading="deleting || Boolean(pendingToggleUser && togglingIds[pendingToggleUser.id])" :error="sudoModalError" input-id="vue-usermng-delete-sudo-pwd" @confirm="handleSudoModalConfirm" @close="clearPendingSudoTargets" />
  </div>
</template>
