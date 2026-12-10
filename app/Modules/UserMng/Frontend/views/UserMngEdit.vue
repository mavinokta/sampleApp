<script setup>
/**
 * UserMngEdit.vue (Standalone User Management Edit, Profile, Security & Shield Permissions View)
 *
 * Dual-Engine Parity -> `Modules\UserMng\Views\usermng\edit\index.php`.
 */
import { ref, computed, onMounted, onUnmounted, defineAsyncComponent } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import UserMngEditSecurityPanel from './UserMngEditSecurityPanel.vue'
import UserMngEditPermissionsPanel from './UserMngEditPermissionsPanel.vue'
import { useI18n } from '@/composables/useI18n'
import ZeroBuildHtmlFallback from '@/components/common/ZeroBuildHtmlFallback.vue'
import { navigateTo } from '@/composables/usePageRouter'
import usermngHttp, { isUserMngCancel } from '../utils/usermngHttp'
import {
  USERMNG_API, usermngMemoryCache, resolveGroupBadgeClass,
  resolveUserInitials, resolveEditStatusHint,
  resolveInitialEditCategory, extractUserMngErrorMessage,
  syncUserMngDetailMemoryCache, applyUserMngDetailApiPayload,
  buildUserMngProfileFormData, applyUserMngImageSaved, applyUserMngModuleTabSaved, resolveUserMngGenderLabel
} from '../utils/usermngApi'

const moduleProfileTabModules = import.meta.glob(['../../../../Modules/*/Frontend/views/*Tab*.vue'])
const moduleProfileTabMap = {}
for (const path in moduleProfileTabModules) {
  const compName = path.split('/').pop().replace(/\.vue$/, '')
  moduleProfileTabMap[compName] = defineAsyncComponent(moduleProfileTabModules[path])
}

const { t, locale } = useI18n()

/**
 * Resolves the edited Shield user ID from URL pathname or hydrated SSR payload.
 * @returns {number}
 */
const resolveTargetId = () => {
  const match = typeof window !== 'undefined' ? window.location.pathname.match(/\/edit\/(\d+)/i) : null
  return match ? Number(match[1]) : Number(typeof window !== 'undefined' ? window.vueData?.user?.id || 0 : 0)
}

const targetUserId = resolveTargetId()
const windowSeed = typeof window !== 'undefined' ? window.vueData : null
const windowActiveTab = typeof window !== 'undefined' ? (window.vueActiveTab || '') : ''
const initialSource = (targetUserId > 0 ? usermngMemoryCache.detailsById[targetUserId] : null) || windowSeed || {}
if (typeof window !== 'undefined') {
  window.vueData = null
  window.vueActiveTab = null
}

const user = ref({ ...(initialSource.user || {}) })
const profile = ref({ ...(initialSource.profile || {}), country: initialSource.profile?.country || '' })
const expectedUpdatedAt = ref(initialSource.profile?.updated_at || '')
const allCountries = ref(initialSource.allCountries || [])
const phoneCodes = ref(initialSource.phoneCodes || [])
const cities = ref(initialSource.cities || [])
const citiesLoading = ref(false)
const yxlOptions = ref(initialSource.yxlOptions || { gender: [] })
const auditHistory = ref(initialSource.auditHistory || [])
const activeTab = ref(initialSource.activeTab || windowActiveTab || (new URLSearchParams(window.location.search)).get('tab') || 'profile')

const userActiveBool = computed({
  get: () => user.value.active == 1 || user.value.active === true,
  set: (val) => { user.value.active = val ? 1 : 0 }
})

const passwordResetTick = ref(0)
const isSelf = computed(() => Boolean(user.value?.is_self))
const isReadOnly = computed(() => user.value?.can_edit === false || user.value?.is_readonly === true)
const canManagePermissions = computed(() => !isReadOnly.value && user.value?.can_manage_permissions !== false)
if (activeTab.value === 'permissions' && !canManagePermissions.value) {
  activeTab.value = 'profile'
}
const allGroups = ref(initialSource.groups || initialSource.shieldAllGroups || {})
const shieldAllGroups = ref(initialSource.shieldAllGroups || {})
const userGroups = ref([...(initialSource.shieldUserGroups || [])])
const shieldPermissionGroups = ref(initialSource.shieldPermissionGroups || {})
const userPermissions = ref(Array.isArray(initialSource.shieldUserPermissions) ? initialSource.shieldUserPermissions.map((p) => (typeof p === 'object' && p !== null ? p.permission || p.name : p)) : [])
const savedGroups = ref([...userGroups.value])
const savedPermissions = ref([...userPermissions.value])
const shieldMatrix = ref(initialSource.shieldMatrix || {})
const shieldCategoryMeta = ref(initialSource.shieldCategoryMeta || {})
const initialUrlCat = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search)).get('cat') || '' : ''
const selectedCategory = ref(resolveInitialEditCategory(initialUrlCat, shieldPermissionGroups.value))

const profileSaving = ref(false)
const imageUploading = ref(false)
const notesSaving = ref(false)
const passwordSaving = ref(false)
const permissionsSaving = ref(false)
const moduleTabSaving = ref(false)
const successMsg = ref('')
const errorMsg = ref('')

const moduleProfileTabs = ref((initialSource.moduleProfileTabs || []).map((tab) => ({ ...tab, values: { ...(tab.values || {}) } })))
const avatarDisplayUrl = computed(() => profile.value.profileThumbUrl || profile.value.profileImageUrl || (profile.value.image ? `/uploads/profile/${profile.value.image}` : null))
const userInitials = computed(() =>
  resolveUserInitials(profile.value.first_name, profile.value.last_name, user.value.username, (locale && locale.value) || 'tr')
)
const getGenderLabel = (opt) => resolveUserMngGenderLabel(opt, (locale && locale.value) || 'tr')

const tabs = computed(() => {
  const list = [{ id: 'profile', name: t('UserMng.tab.profile'), icon: 'pi pi-user' }]
  moduleProfileTabs.value.forEach((mTab) => list.push({ id: mTab.key, name: mTab.title, icon: mTab.icon || 'pi pi-box', badge: mTab.badge || '' }))
  list.push(
    { id: 'notes', name: t('UserMng.tab.notes'), icon: 'pi pi-file-edit' },
    { id: 'security', name: t('UserMng.tab.security'), icon: 'pi pi-lock' }
  )
  if (canManagePermissions.value) {
    list.push({ id: 'permissions', name: t('UserMng.permission_title'), icon: 'pi pi-shield' })
  }
  return list
})

const activeModuleTab = computed(() => moduleProfileTabs.value.find((tab) => tab.key === activeTab.value) || null)
/**
 * Resolves the registered async Vue sub-component for a dynamic module profile tab.
 * @param {string} name Async component filename
 * @returns {any}
 */
const resolveProfileTabComponent = (name) => (name ? moduleProfileTabMap[name] || null : null)

/**
 * Displays a dismissible success banner and scrolls to top.
 * @param {string} msg Localized success message
 * @returns {void}
 */
const showSuccess = (msg) => {
  errorMsg.value = ''
  successMsg.value = msg
  window.scrollTo({ top: 0, behavior: 'smooth' })
  setTimeout(() => {
    if (successMsg.value === msg) {
      successMsg.value = ''
    }
  }, 4500)
}

/**
 * Displays a dismissible error banner and scrolls to top.
 * @param {string} msg Localized error message
 * @returns {void}
 */
const showError = (msg) => {
  successMsg.value = ''
  errorMsg.value = msg
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

const detailRefs = {
  user, profile, expectedUpdatedAt, allCountries, phoneCodes, cities, yxlOptions,
  allGroups, shieldAllGroups, userGroups, shieldPermissionGroups, userPermissions,
  shieldMatrix, shieldCategoryMeta, selectedCategory, moduleProfileTabs, auditHistory
}
const isPermissionsDirty = computed(() => {
  const norm = (arr) => JSON.stringify([...new Set(arr || [])].sort())
  return norm(userGroups.value) !== norm(savedGroups.value) || norm(userPermissions.value) !== norm(savedPermissions.value)
})

/**
 * Reverts pending Shield group and permission changes back to the last saved baseline.
 * @returns {void}
 */
const resetShieldPermissions = () => {
  userGroups.value = [...savedGroups.value]
  userPermissions.value = [...savedPermissions.value]
}

/**
 * Switches the active edit tab and keeps the browser URL `?tab=` query param synchronized.
 * @param {string} tabId Target tab identifier
 * @returns {void}
 */
const switchTab = (tabId) => {
  activeTab.value = tabId
  if (typeof window !== 'undefined' && window.history?.replaceState) {
    const url = new URL(window.location.href)
    url.searchParams.set('tab', tabId)
    if (tabId !== 'permissions') {
      url.searchParams.delete('cat')
    }
    window.history.replaceState(null, '', url.pathname + url.search + url.hash)
  }
}

/**
 * Returns the active target Shield user ID.
 * @returns {number}
 */
const getUid = () => Number(user.value.id || targetUserId || 0)

/**
 * Synchronizes reactive UserMngEdit refs into the in-memory MPA cache.
 * @returns {void}
 */
const syncDetailCache = () => syncUserMngDetailMemoryCache(getUid(), detailRefs)

let revalidateController = null
/**
 * Fetches latest user details from `/usermng/api/detail/{id}` in the background.
 * @returns {Promise<void>}
 */
const revalidateDetail = async () => {
  const uid = getUid()
  if (uid <= 0) {
    return
  }
  if (revalidateController) {
    revalidateController.abort()
  }
  revalidateController = new AbortController()
  try {
    const dirtyBefore = isPermissionsDirty.value
    const res = await usermngHttp.get(USERMNG_API.apiDetail(uid), { signal: revalidateController.signal })
    applyUserMngDetailApiPayload(uid, detailRefs, res.data)
    if (!dirtyBefore) {
      savedGroups.value = [...userGroups.value]
      savedPermissions.value = [...userPermissions.value]
    }
  } catch (err) {
    if (!isUserMngCancel(err)) {
      // Silent background revalidate failure
    }
  }
}

/**
 * Reloads state/city options when the selected country changes.
 *
 * @returns {Promise<void>}
 */
const handleCountryChange = async () => {
  profile.value.city = ''
  const selectedCountry = String(profile.value.country || '').trim()
  if (!selectedCountry) {
    cities.value = []
    return
  }
  citiesLoading.value = true
  try {
    const res = await usermngHttp.get(USERMNG_API.statesByCountry(selectedCountry))
    if (res.data?.success && Array.isArray(res.data.states)) {
      cities.value = res.data.states
    }
  } catch {
    // Keep existing city list on failure
  } finally {
    citiesLoading.value = false
  }
}

/**
 * Validates 2MB limit and immediately uploads a new avatar image via POST.
 * @param {Event} event File input change event
 * @returns {Promise<void>}
 */
const handleImageFileChange = async (event) => {
  const file = event?.target?.files?.[0]
  if (!file || imageUploading.value) {
    return
  }
  if (file.size > 2 * 1024 * 1024) {
    showError(t('UserMng.image_size_exceeded'))
    if (event?.target) {
      event.target.value = ''
    }
    return
  }
  imageUploading.value = true
  errorMsg.value = ''
  successMsg.value = ''
  try {
    const fd = new FormData()
    fd.append('image', file)
    const { data } = await usermngHttp.post(USERMNG_API.updateProfileImage(user.value.id), fd)
    if (applyUserMngImageSaved(getUid(), detailRefs, data)) {
      showSuccess(data.message || t('UserMng.image_updated_success'))
    } else {
      showError(data?.message || t('UserMng.ajax_error'))
    }
  } catch (err) {
    showError(err?.response?.data?.message || t('UserMng.ajax_error'))
  } finally {
    imageUploading.value = false
    if (event?.target) {
      event.target.value = ''
    }
  }
}

/**
 * Submits basic profile fields with optimistic locking timestamp.
 * @returns {Promise<void>}
 */
const handleProfileSubmit = async () => {
  if (profileSaving.value) {
    return
  }
  profileSaving.value = true
  errorMsg.value = ''
  successMsg.value = ''
  try {
    const fd = buildUserMngProfileFormData(profile.value, userActiveBool.value, expectedUpdatedAt.value)
    const { data } = await usermngHttp.post(USERMNG_API.updateProfile(user.value.id), fd)
    if (data?.success) {
      if (data.profile) {
        profile.value = { ...profile.value, ...data.profile, country: data.profile.country || '' }
        expectedUpdatedAt.value = data.profile.updated_at || ''
      }
      if (data.user) {
        user.value = { ...user.value, ...data.user }
      }
      if (Array.isArray(data.auditHistory)) {
        auditHistory.value = data.auditHistory
      }
      syncDetailCache()
      showSuccess(data.message || t('UserMng.profile_update_success'))
    } else {
      showError(extractUserMngErrorMessage(data, t('UserMng.ajax_error')))
    }
  } catch (err) {
    const resp = err?.response?.data
    if (err?.response?.status === 409 && resp?.profile) {
      profile.value = { ...profile.value, ...resp.profile }
      expectedUpdatedAt.value = resp.profile.updated_at || ''
      syncDetailCache()
    }
    showError(resp?.message || t('UserMng.ajax_error'))
  } finally {
    profileSaving.value = false
  }
}

/**
 * Saves administrator notes for the target user.
 * @returns {Promise<void>}
 */
const handleNotesSubmit = async () => {
  if (notesSaving.value) {
    return
  }
  notesSaving.value = true
  errorMsg.value = ''
  successMsg.value = ''
  try {
    const fd = new FormData()
    fd.append('notes', profile.value.notes ?? '')
    if (expectedUpdatedAt.value) {
      fd.append('expectedUpdatedAt', expectedUpdatedAt.value)
    }
    const { data } = await usermngHttp.post(USERMNG_API.updateNotes(user.value.id), fd)
    if (data?.success) {
      if (data.profile) {
        profile.value = { ...profile.value, ...data.profile }
        expectedUpdatedAt.value = data.profile.updated_at || expectedUpdatedAt.value
      }
      if (Array.isArray(data.auditHistory)) {
        auditHistory.value = data.auditHistory
      }
      syncDetailCache()
      showSuccess(data.message || t('UserMng.notes_saved_success'))
    } else {
      showError(data?.message || t('UserMng.ajax_error'))
    }
  } catch (err) {
    const resp = err?.response?.data
    if (err?.response?.status === 409) {
      if (resp?.profile) {
        profile.value = { ...profile.value, ...resp.profile }
        expectedUpdatedAt.value = resp.profile.updated_at || expectedUpdatedAt.value
        syncDetailCache()
      } else if (resp?.updatedAt) {
        expectedUpdatedAt.value = resp.updatedAt
      }
    }
    showError(resp?.message || t('UserMng.ajax_error'))
  } finally {
    notesSaving.value = false
  }
}

/**
 * Validates and saves a password update via the administrator security endpoint.
 * @param {{ currentPassword?: string, newPassword: string, confirmPassword: string }} payload Password payload
 * @returns {Promise<void>}
 */
const handleSecuritySubmit = async (payload) => {
  if (passwordSaving.value || !payload) {
    return
  }
  if (isSelf.value && !String(payload.currentPassword || '').trim()) {
    showError(t('UserMng.security_tab.current_password_required'))
    return
  }
  if (!payload.newPassword) {
    showError(t('UserMng.password_new_req'))
    return
  }
  if (payload.newPassword.length < 8) {
    showError(t('UserMng.password_min_length'))
    return
  }
  if (payload.newPassword !== payload.confirmPassword) {
    showError(t('UserMng.security_tab.passwords_not_match'))
    return
  }
  passwordSaving.value = true
  errorMsg.value = ''
  successMsg.value = ''
  try {
    const fd = new FormData()
    if (isSelf.value) {
      fd.append('currentPassword', payload.currentPassword || '')
    }
    fd.append('newPassword', payload.newPassword)
    fd.append('confirmPassword', payload.confirmPassword)
    const { data } = await usermngHttp.post(USERMNG_API.changePassword(user.value.id), fd)
    if (data?.success) {
      passwordResetTick.value++
      if (Array.isArray(data.auditHistory)) {
        auditHistory.value = data.auditHistory
      }
      syncDetailCache()
      showSuccess(data.message || t('UserMng.security_tab.password_success'))
    } else {
      showError(data?.message || t('UserMng.security_tab.password_error'))
    }
  } catch (err) {
    showError(err?.response?.data?.message || t('UserMng.security_tab.password_error'))
  } finally {
    passwordSaving.value = false
  }
}

/**
 * Saves Shield role groups and direct custom permissions via RoleMng endpoint.
 * @returns {Promise<void>}
 */
const saveShieldPermissions = async () => {
  if (permissionsSaving.value) {
    return
  }
  permissionsSaving.value = true
  errorMsg.value = ''
  successMsg.value = ''
  try {
    const fd = new FormData()
    userGroups.value.forEach((g) => fd.append('groups[]', g))
    userPermissions.value.forEach((p) => fd.append('permissions[]', p))
    const { data } = await usermngHttp.post(USERMNG_API.updateUserPermissions(user.value.id), fd)
    if (data?.success) {
      savedGroups.value = [...userGroups.value]
      savedPermissions.value = [...userPermissions.value]
      if (Array.isArray(data.moduleProfileTabs)) {
        moduleProfileTabs.value = data.moduleProfileTabs.map((tab) => ({ ...tab, values: { ...(tab.values || {}) } }))
      }
      usermngMemoryCache.users = null
      syncDetailCache()
      showSuccess(data.message || t('UserMng.permission_update_success'))
      revalidateDetail()
    } else {
      showError(data?.message || t('UserMng.permission_update_error'))
    }
  } catch (err) {
    showError(err?.response?.data?.message || t('UserMng.permission_update_error'))
  } finally {
    permissionsSaving.value = false
  }
}

/**
 * Applies saved payload updates emitted from a custom module profile tab component.
 * @param {Record<string, any>} payload Saved module tab payload
 * @returns {void}
 */
const onModuleTabSaved = (payload) => {
  applyUserMngModuleTabSaved(getUid(), detailRefs, payload)
  showSuccess(payload.message || t('UserMng.profile_update_success'))
}

/**
 * Displays error notifications emitted from a custom module profile tab component.
 * @param {string} msg Error message
 * @returns {void}
 */
const onModuleTabError = (msg) => showError(msg || t('UserMng.ajax_error'))

/**
 * Submits declarative fallback fields for a dynamic module profile tab.
 * @param {Record<string, any>} tabObj Active module tab definition
 * @returns {Promise<void>}
 */
const handleModuleTabSubmit = async (tabObj) => {
  if (!tabObj || moduleTabSaving.value) {
    return
  }
  moduleTabSaving.value = true
  errorMsg.value = ''
  successMsg.value = ''
  try {
    const fd = new FormData()
    Object.entries(tabObj.values || {}).forEach(([k, v]) => fd.append(k, v ?? ''))
    const { data } = await usermngHttp.post(USERMNG_API.moduleTab(user.value.id, tabObj.key), fd)
    if (data?.success) {
      if (data.values) {
        tabObj.values = { ...tabObj.values, ...data.values }
      }
      if (Array.isArray(data.auditHistory)) {
        auditHistory.value = data.auditHistory
      }
      syncDetailCache()
      showSuccess(data.message || `${tabObj.title} ${t('UserMng.tab_saved_sfx')}`)
    } else {
      showError(data?.message || t('UserMng.ajax_error'))
    }
  } catch (err) {
    showError(err?.response?.data?.message || t('UserMng.ajax_error'))
  } finally {
    moduleTabSaving.value = false
  }
}

/**
 * Warns the user before leaving with unsaved Shield role/permission edits.
 * @param {BeforeUnloadEvent} event Browser unload event
 * @returns {void}
 */
const handleBeforeUnload = (event) => {
  if (isPermissionsDirty.value && !permissionsSaving.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

/**
 * Synchronizes active tab and permission category when navigating browser history.
 * @returns {void}
 */
const handlePopState = () => {
  if (typeof window === 'undefined') {
    return
  }
  const params = new URLSearchParams(window.location.search)
  const urlTab = params.get('tab') || 'profile'
  activeTab.value = urlTab === 'permissions' && !canManagePermissions.value ? 'profile' : urlTab
  const urlCat = params.get('cat') || ''
  selectedCategory.value = resolveInitialEditCategory(urlCat, shieldPermissionGroups.value)
}

onMounted(() => {
  syncDetailCache()
  revalidateDetail()
  if (typeof window !== 'undefined') {
    window.addEventListener('beforeunload', handleBeforeUnload)
    window.addEventListener('popstate', handlePopState)
  }
})

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('beforeunload', handleBeforeUnload)
    window.removeEventListener('popstate', handlePopState)
  }
  if (revalidateController) {
    revalidateController.abort()
  }
})
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <div v-if="successMsg" class="alert-success justify-between shadow-xs">
      <div class="flex items-center gap-3"><i class="pi pi-check-circle text-success"></i><span class="text-xs font-semibold">{{ successMsg }}</span></div>
      <button type="button" @click="successMsg = ''" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
    </div>
    <div v-if="errorMsg" class="alert-error justify-between shadow-xs">
      <div class="flex items-center gap-3"><i class="pi pi-exclamation-triangle text-error"></i><span class="text-xs font-semibold">{{ errorMsg }}</span></div>
      <button type="button" @click="errorMsg = ''" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
    </div>
    <div v-if="isReadOnly" class="alert-info text-xs font-medium"><i class="pi pi-eye text-base"></i><span>{{ t('UserMng.readonly_notice') }}</span></div>

    <PageBreadcrumb :icon="isReadOnly ? 'pi pi-eye' : 'pi pi-user-edit'" :pageTitle="isReadOnly ? t('UserMng.view_user_details') : t('UserMng.edit_user')" :items="[{ title: t('App.home'), url: '/dashboard' }, { title: t('UserMng.module_name'), url: '/usermng' }, { title: user.username || t('UserMng.edit') }]">
      <template #actions>
        <a href="/usermng" @click.prevent="navigateTo('/usermng')" class="btn-outline"><i class="pi pi-arrow-left text-xs"></i><span>{{ t('App.action.back') }}</span></a>
      </template>
    </PageBreadcrumb>

    <!-- User Profile Header Card -->
    <div class="card card-body flex flex-col md:flex-row items-center gap-6">
      <div class="relative w-24 h-24 rounded-full overflow-hidden border-4 border-ld bg-lightprimary flex items-center justify-center text-primary font-bold text-3xl shrink-0">
        <img v-if="avatarDisplayUrl" :src="avatarDisplayUrl" alt="Avatar" class="w-full h-full object-cover" />
        <span v-else>{{ userInitials }}</span>
      </div>
      <div class="space-y-1 text-center md:text-left grow">
        <h3 class="text-xl font-bold text-ld">{{ `${profile.first_name || ''} ${profile.last_name || ''}`.trim() || user.username || '' }}</h3>
        <p class="text-xs text-muted font-mono">@{{ user.username }} &bull; {{ user.email || t('UserMng.email_not_specified') }}</p>
        <div class="flex flex-wrap items-center justify-center md:justify-start gap-2 pt-2">
          <span :class="userActiveBool ? 'badge-success' : 'badge-error'">{{ userActiveBool ? t('UserMng.active') : t('UserMng.inactive') }}</span>
          <span class="badge-primary">{{ t('UserMng.id') }}: #{{ user.id }}</span>
          <span v-if="isReadOnly" class="badge-warning"><i class="pi pi-eye text-xs"></i><span>{{ t('UserMng.readonly_badge') }}</span></span>
          <span v-for="gKey in userGroups" :key="'hdr-grp-' + gKey" :class="resolveGroupBadgeClass(gKey)">
            <i v-if="String(gKey).toLowerCase() === 'superadmin'" class="pi pi-shield text-xs"></i>
            <span>{{ allGroups[gKey]?.title || shieldAllGroups[gKey]?.title || gKey }}</span>
          </span>
          <button v-if="userPermissions.length > 0 && canManagePermissions" type="button" @click="switchTab('permissions'); selectedCategory = '__direct__'" class="badge-warning cursor-pointer hover:opacity-85 transition-opacity">
            <i class="pi pi-key text-xs"></i>
            <span>+{{ userPermissions.length }} {{ t('UserMng.direct_perms_sfx') }}</span>
          </button>
          <span v-else-if="userPermissions.length > 0" class="badge-warning">
            <i class="pi pi-key text-xs"></i>
            <span>+{{ userPermissions.length }} {{ t('UserMng.direct_perms_sfx') }}</span>
          </span>
          <template v-for="mTab in moduleProfileTabs" :key="'hbadge-' + mTab.key">
            <span v-if="mTab.headerBadge" class="badge-secondary"><i :class="mTab.icon || 'pi pi-box'" class="me-1 text-xs"></i>{{ mTab.headerBadge }}</span>
          </template>
        </div>
      </div>
    </div>

    <!-- Main Category Navigation Tabs -->
    <nav class="tab-bar">
      <button v-for="tab in tabs" :key="tab.id" type="button" @click="switchTab(tab.id)" :class="[activeTab === tab.id ? 'tab-item-active' : '', 'tab-item whitespace-nowrap']">
        <i :class="tab.icon" class="text-sm"></i><span>{{ tab.name }}</span>
        <span v-if="tab.id === 'permissions' && userPermissions.length > 0" class="badge-warning font-mono ms-1">+{{ userPermissions.length }}</span>
        <span v-if="tab.id === 'permissions' && isPermissionsDirty" class="w-2 h-2 rounded-full bg-warning inline-block shrink-0" :title="t('UserMng.unsaved_perms_warning')"></span>
      </button>
    </nav>

    <!-- Tab Contents Container -->
    <div class="card card-body">
      <!-- 1. TAB: PROFILE INFORMATION -->
      <form v-if="activeTab === 'profile'" @submit.prevent="handleProfileSubmit" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <div class="surface-box space-y-4 text-center">
            <h4 class="text-xs font-bold text-ld uppercase tracking-wider">{{ t('UserMng.profile_image.title') }}</h4>
            <div class="relative w-32 h-32 mx-auto rounded-md overflow-hidden border-2 border-ld bg-white dark:bg-dark flex items-center justify-center">
              <img v-if="avatarDisplayUrl" :src="avatarDisplayUrl" alt="Avatar" class="w-full h-full object-cover" />
              <div v-else class="w-full h-full flex items-center justify-center text-muted font-bold text-4xl">{{ userInitials }}</div>
            </div>
            <div v-if="!isReadOnly" class="space-y-2">
              <label class="btn w-full justify-center text-xs font-semibold cursor-pointer">
                <i :class="imageUploading ? 'pi pi-spin pi-spinner' : 'pi pi-upload'" class="text-xs me-1"></i>
                <span>{{ t('UserMng.upload_image') }}</span>
                <input type="file" name="image" class="hidden" accept="image/jpeg,image/png,image/webp" :disabled="imageUploading" @change="handleImageFileChange" />
              </label>
              <p class="text-xs text-muted">{{ t('UserMng.image_format_hint') }}</p>
            </div>
          </div>
          <div class="lg:col-span-2 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div class="space-y-1"><label class="form-label text-xs">{{ t('UserMng.name') }} <span class="text-error">*</span></label><input type="text" name="first_name" v-model="profile.first_name" minlength="2" maxlength="50" :disabled="isReadOnly" class="form-control" required /></div>
              <div class="space-y-1"><label class="form-label text-xs">{{ t('UserMng.lastName') }} <span class="text-error">*</span></label><input type="text" name="last_name" v-model="profile.last_name" minlength="2" maxlength="50" :disabled="isReadOnly" class="form-control" required /></div>
              <div class="space-y-1">
                <label class="form-label text-xs">{{ t('UserMng.gender') }}</label>
                <select name="gender" v-model="profile.gender" :disabled="isReadOnly" class="form-select">
                  <option value="">{{ t('UserMng.select') }}</option>
                  <template v-if="yxlOptions?.gender && yxlOptions.gender.length"><option v-for="gOpt in yxlOptions.gender" :key="gOpt.code" :value="gOpt.code">{{ getGenderLabel(gOpt) }}</option></template>
                  <template v-else><option value="male">{{ t('UserMng.gender_male') }}</option><option value="female">{{ t('UserMng.gender_female') }}</option></template>
                </select>
              </div>
              <div class="space-y-1"><label class="form-label text-xs">{{ t('UserMng.age') }}</label><input type="number" name="age" v-model="profile.age" :disabled="isReadOnly" min="1" max="149" class="form-control" /></div>
              <div class="space-y-1 sm:col-span-2">
                <label class="form-label text-xs">{{ t('UserMng.phone_number') }}</label>
                <div class="flex gap-2">
                  <select name="phone_country_code" v-model="profile.phone_country_code" :disabled="isReadOnly" class="form-select w-36 shrink-0"><option value="">{{ t('UserMng.code_short') }}</option><option v-for="pc in phoneCodes" :key="pc.phonecode" :value="pc.phonecode">+{{ pc.phonecode }} {{ pc.name }}</option></select>
                  <input type="text" name="phone" v-model="profile.phone" minlength="7" maxlength="20" :disabled="isReadOnly" placeholder="5XX XXX XX XX" class="form-control grow" />
                </div>
              </div>
              <div class="space-y-1"><label class="form-label text-xs">{{ t('UserMng.nationality') }}</label><select name="nationality" v-model="profile.nationality" :disabled="isReadOnly" class="form-select"><option value="">{{ t('UserMng.select') }}</option><option v-for="c in allCountries" :key="c.id" :value="c.id">{{ c.text }}</option></select></div>
              <div class="space-y-1"><label class="form-label text-xs">{{ t('UserMng.country') }}</label><select name="country" v-model="profile.country" :disabled="isReadOnly" @change="handleCountryChange" class="form-select"><option value="">{{ t('UserMng.select') }}</option><option v-for="c in allCountries" :key="c.id" :value="c.id">{{ c.text }}</option></select></div>
              <div class="space-y-1 sm:col-span-2"><label class="form-label text-xs">{{ t('UserMng.city') }}</label><select name="city" v-model="profile.city" :disabled="isReadOnly || citiesLoading" class="form-select"><option value="">{{ t('UserMng.select') }}</option><option v-for="c in cities" :key="c.id" :value="c.id">{{ c.name || c.text }}</option></select></div>
              <div
                @click="!(isSelf || isReadOnly) && (userActiveBool = !userActiveBool)"
                :class="(isSelf || isReadOnly) ? 'opacity-70 cursor-not-allowed' : 'cursor-pointer hover:border-primary/40 transition'"
                class="sm:col-span-2 flex items-center justify-between surface-box"
              >
                <div>
                  <span class="text-xs font-bold text-ld block">{{ userActiveBool ? t('UserMng.user_account_active') : t('UserMng.user_account_passive_label') }}</span>
                  <span class="text-xs text-muted">{{ resolveEditStatusHint(isSelf, isReadOnly, userActiveBool, t) }}</span>
                </div>
                <button type="button" :disabled="isSelf || isReadOnly" :class="[userActiveBool ? 'bg-primary' : 'bg-bodytext/40 dark:bg-darkgray', 'toggle-track', (isSelf || isReadOnly) ? 'cursor-not-allowed' : '']"><span :class="[userActiveBool ? 'ml-5' : 'ml-0', 'toggle-thumb']"></span></button>
              </div>
            </div>
          </div>
        </div>
        <div v-if="!isReadOnly" class="form-actions"><button type="submit" :disabled="profileSaving" class="btn"><i :class="profileSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('UserMng.update_profile_btn') }}</span></button></div>
      </form>

      <!-- 2. DYNAMIC MODULE PROFILE TABS (Sub-View Component Architecture) -->
      <fieldset v-else-if="activeModuleTab && resolveProfileTabComponent(activeModuleTab.vueComponent)" :disabled="isReadOnly" class="border-0 p-0 m-0 min-w-0">
        <component :is="resolveProfileTabComponent(activeModuleTab.vueComponent)" :key="activeModuleTab.key" :tab="activeModuleTab" :user="user" :profile="profile" :readonly="isReadOnly" scope="usermng" @saved="onModuleTabSaved" @error="onModuleTabError" />
      </fieldset>
      <ZeroBuildHtmlFallback v-else-if="activeModuleTab && activeModuleTab.fallbackHtml" :viewName="activeModuleTab.view || activeModuleTab.vueComponent || activeModuleTab.key" :html="activeModuleTab.fallbackHtml" />

      <!-- 2B. DYNAMIC MODULE PROFILE TABS (Fallback Field Loop) -->
      <form v-else-if="activeModuleTab" @submit.prevent="handleModuleTabSubmit(activeModuleTab)" class="space-y-6">
        <div class="surface-box page-header">
          <div class="flex items-center gap-3.5">
            <div class="section-icon-box"><i :class="activeModuleTab.icon || 'pi pi-box'" class="text-lg"></i></div>
            <div>
              <div class="flex items-center gap-2"><h4 class="text-sm font-bold text-ld">{{ activeModuleTab.title }}</h4><span v-if="activeModuleTab.badge" class="badge-md text-xs">{{ activeModuleTab.badge }}</span></div>
              <p v-if="activeModuleTab.subtitle" class="text-xs text-muted mt-0.5">{{ activeModuleTab.subtitle }}</p>
            </div>
          </div>
          <span class="text-xs font-mono text-muted shrink-0">{{ activeModuleTab.moduleTitle }}</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
          <div v-for="field in activeModuleTab.fields" :key="field.name" :class="['space-y-1', field.colSpan === 2 ? 'md:col-span-2' : '']">
            <label class="form-label text-xs">{{ field.label }}</label>
            <select v-if="field.type === 'select'" v-model="activeModuleTab.values[field.name]" :disabled="isReadOnly" class="form-select"><option v-for="opt in (field.options || [])" :key="opt.value" :value="opt.value">{{ opt.label }}</option></select>
            <textarea v-else-if="field.type === 'textarea'" v-model="activeModuleTab.values[field.name]" :disabled="isReadOnly" rows="3" :placeholder="field.placeholder || ''" class="form-control"></textarea>
            <input v-else type="text" v-model="activeModuleTab.values[field.name]" :disabled="isReadOnly" :placeholder="field.placeholder || ''" class="form-control" />
          </div>
        </div>
        <div v-if="!isReadOnly" class="form-actions"><button type="submit" :disabled="moduleTabSaving" class="btn"><i :class="moduleTabSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ activeModuleTab.title }} {{ t('UserMng.save_tab_info_sfx') }}</span></button></div>
      </form>

      <!-- 3. TAB: NOTES -->
      <form v-else-if="activeTab === 'notes'" @submit.prevent="handleNotesSubmit" class="space-y-6">
        <div class="alert-info text-xs"><i class="pi pi-info-circle text-base"></i><span>{{ t('UserMng.admin_notes_hint') }}</span></div>
        <div class="space-y-1"><label class="form-label text-xs">{{ t('UserMng.admin_notes_label') }}</label><textarea name="notes" v-model="profile.notes" rows="6" maxlength="5000" :readonly="isReadOnly" :disabled="isReadOnly" :placeholder="t('UserMng.admin_notes_placeholder')" class="form-control p-4 text-xs"></textarea></div>
        <div v-if="!isReadOnly" class="form-actions"><button type="submit" :disabled="notesSaving" class="btn"><i :class="notesSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('UserMng.save_notes_btn') }}</span></button></div>
      </form>

      <!-- 4. TAB: SECURITY, PASSWORD & AUDIT TRAIL -->
      <UserMngEditSecurityPanel v-else-if="activeTab === 'security'" :user="user" :auditHistory="auditHistory" :isSelf="isSelf" :isReadOnly="isReadOnly" :passwordSaving="passwordSaving" :resetTick="passwordResetTick" @submit="handleSecuritySubmit" />

      <!-- 5. TAB: ROLES & PERMISSIONS -->
      <UserMngEditPermissionsPanel v-else-if="activeTab === 'permissions' && canManagePermissions" :username="user.username || ''" :shieldAllGroups="shieldAllGroups" v-model:userGroups="userGroups" :shieldPermissionGroups="shieldPermissionGroups" v-model:userPermissions="userPermissions" :shieldMatrix="shieldMatrix" :shieldCategoryMeta="shieldCategoryMeta" v-model:selectedCategory="selectedCategory" :permissionsSaving="permissionsSaving" :isDirty="isPermissionsDirty" @save="saveShieldPermissions" @reset="resetShieldPermissions" />
    </div>
  </div>
</template>
