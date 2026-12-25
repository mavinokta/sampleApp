/**
 * usermngApi.js (UserMng Module Central Endpoint Map, 0ms SPA Memory Cache & Hydration Helpers)
 *
 * All `/usermng/...` URLs, in-memory cache state, SSR bridge hydration, and detail cache sync
 * live here; pure stateless helpers are imported and re-exported from `usermngHelpers.js`.
 */
export * from './usermngHelpers'

/**
 * Encodes a dynamic route segment safely for UserMng endpoint builders.
 *
 * @param {string|number} v Raw path segment
 * @returns {string}
 */
const enc = (v) => encodeURIComponent(String(v))

export const USERMNG_API = {
  listPage: '/usermng',
  addPage: '/usermng/add',
  groupsPage: '/rolemng',
  editPage: (userId) => `/usermng/edit/${enc(userId)}`,
  editPermissionsTab: (userId) => `/usermng/edit/${enc(userId)}?tab=permissions`,
  editPermissionsPage: (userId) => `/usermng/edit/${enc(userId)}?tab=permissions&cat=direct`,
  csrf: '/usermng/csrf',
  apiList: '/usermng/api/list',
  export: '/usermng/export',
  apiDetail: (userId) => `/usermng/api/detail/${enc(userId)}`,
  addSave: '/usermng/add/save',
  active: (userId) => `/usermng/active/${enc(userId)}`,
  delete: (userId) => `/usermng/delete/${enc(userId)}`,
  updateProfile: (id) => `/usermng/updateprofile/${enc(id)}`,
  updateProfileImage: (id) => `/usermng/updateProfileImage/${enc(id)}`,
  updateNotes: (id) => `/usermng/updatenotes/${enc(id)}`,
  changePassword: (id) => `/usermng/changepassword/${enc(id)}`,
  updateUserPermissions: (userId) => `/rolemng/updateuserpermissions/${enc(userId)}`,
  moduleTab: (userId, tabKey) => `/usermng/module-tab/${enc(userId)}/${enc(tabKey)}`,
  statesByCountry: (countryCode) => `/usermng/states/${enc(countryCode)}`
}

export const usermngMemoryCache = {
  users: null,
  groups: null,
  summary: null,
  perms: null,
  detailsById: {}
}

/**
 * Hydrates initial list rows, role groups, KPI summary, and actor permissions from memory cache or SSR window bridge.
 *
 * @param {Function} t Translator helper
 * @returns {{ users: Array<Record<string, any>>, groups: Array<Record<string, any>>, summary: Record<string, number>, perms: Record<string, boolean>, flash: { success: string, error: string } }}
 */
export function hydrateUserListStateFromWindow(t) {
  let initialUsers = []
  if (Array.isArray(usermngMemoryCache.users)) {
    initialUsers = usermngMemoryCache.users
  } else if (typeof window !== 'undefined' && window.vueData) {
    if (Array.isArray(window.vueData)) {
      initialUsers = window.vueData
    } else if (Array.isArray(window.vueData.users)) {
      initialUsers = window.vueData.users
    }
    window.vueData = null
  }

  let initialGroups = [
    { name: 'superadmin', title: t('UserMng.groups.superadmin.title') },
    { name: 'admin', title: t('UserMng.groups.admin.title') },
    { name: 'user', title: t('UserMng.groups.user.title') }
  ]
  if (Array.isArray(usermngMemoryCache.groups) && usermngMemoryCache.groups.length > 0) {
    initialGroups = usermngMemoryCache.groups
  } else if (typeof window !== 'undefined' && Array.isArray(window.vueGroups) && window.vueGroups.length > 0) {
    initialGroups = window.vueGroups
  }

  let initialSummary = {
    total: initialUsers.length,
    active: initialUsers.filter((u) => Number(u.active) === 1).length,
    inactive: initialUsers.filter((u) => Number(u.active) !== 1).length,
    direct_perms: initialUsers.filter((u) => Number(u.direct_permission_count || 0) > 0).length
  }
  if (usermngMemoryCache.summary) {
    initialSummary = { ...usermngMemoryCache.summary }
  } else if (typeof window !== 'undefined' && window.vueSummary) {
    initialSummary = { ...window.vueSummary }
    window.vueSummary = null
  }

  let initialPerms = { canAction: false, canView: false, canRoles: false, canManageRoles: false }
  if (usermngMemoryCache.perms) {
    initialPerms = {
      canAction: Boolean(usermngMemoryCache.perms.canAction),
      canView: Boolean(usermngMemoryCache.perms.canView),
      canRoles: Boolean(usermngMemoryCache.perms.canRoles),
      canManageRoles: Boolean(usermngMemoryCache.perms.canManageRoles)
    }
  } else if (typeof window !== 'undefined' && window.vuePerms) {
    initialPerms = {
      canAction: Boolean(window.vuePerms.canAction),
      canView: Boolean(window.vuePerms.canView),
      canRoles: Boolean(window.vuePerms.canRoles),
      canManageRoles: Boolean(window.vuePerms.canManageRoles)
    }
    window.vuePerms = null
  }

  let initialFlash = { success: '', error: '' }
  if (typeof window !== 'undefined' && window.vueFlash) {
    initialFlash = {
      success: String(window.vueFlash.success || ''),
      error: String(window.vueFlash.error || '')
    }
    window.vueFlash = null
  }

  return { users: initialUsers, groups: initialGroups, summary: initialSummary, perms: initialPerms, flash: initialFlash }
}

/**
 * Applies a fresh `/usermng/api/list` response to list reactive refs and updates memory cache.
 *
 * @param {Record<string, any>} data Parsed API JSON payload
 * @param {Record<string, any>} refs List reactive refs (`users`, `groups`, `summary`, `canAction`, `canView`, `canRoles`, `canManageRoles`)
 * @returns {void}
 */
export function applyUserListRevalidatePayload(data, refs) {
  if (!data?.success) {
    return
  }
  if (Array.isArray(data.users)) {
    refs.users.value = data.users
    usermngMemoryCache.users = data.users
  }
  if (Array.isArray(data.groups) && data.groups.length > 0) {
    refs.groups.value = data.groups
    usermngMemoryCache.groups = data.groups
  }
  if (data.summary) {
    refs.summary.value = { ...data.summary }
    usermngMemoryCache.summary = { ...data.summary }
  }
  if (data.canAction !== undefined || data.canView !== undefined || data.canRoles !== undefined || data.canManageRoles !== undefined) {
    refs.canAction.value = Boolean(data.canAction)
    refs.canView.value = Boolean(data.canView)
    refs.canRoles.value = Boolean(data.canRoles)
    refs.canManageRoles.value = data.canManageRoles !== undefined
      ? Boolean(data.canManageRoles)
      : refs.canRoles.value
    usermngMemoryCache.perms = {
      canAction: refs.canAction.value,
      canView: refs.canView.value,
      canRoles: refs.canRoles.value,
      canManageRoles: refs.canManageRoles.value
    }
  }
}

/**
 * Recomputes KPI summary counters from a list of user rows after local deletion.
 *
 * @param {Array<Record<string, any>>} rows Active user list rows
 * @returns {{ total: number, active: number, inactive: number, direct_perms: number }}
 */
export function computeUserListSummaryFromRows(rows) {
  const list = Array.isArray(rows) ? rows : []
  return {
    total: list.length,
    active: list.filter((u) => Number(u.active) === 1).length,
    inactive: list.filter((u) => Number(u.active) !== 1).length,
    direct_perms: list.filter((u) => Number(u.direct_permission_count || 0) > 0).length
  }
}

/**
 * Synchronizes UserMngEdit reactive state into `usermngMemoryCache.detailsById` and `usermngMemoryCache.users`.
 *
 * @param {number}              uid  Target Shield user ID
 * @param {Record<string, any>} refs Edit page reactive refs bundle
 * @returns {void}
 */
export function syncUserMngDetailMemoryCache(uid, refs) {
  if (uid <= 0) {
    return
  }
  usermngMemoryCache.detailsById[uid] = {
    user: { ...refs.user.value },
    profile: { ...refs.profile.value },
    allCountries: refs.allCountries.value,
    phoneCodes: refs.phoneCodes.value,
    cities: refs.cities.value,
    yxlOptions: refs.yxlOptions.value,
    groups: refs.allGroups?.value || refs.shieldAllGroups.value,
    shieldAllGroups: refs.shieldAllGroups.value,
    shieldUserGroups: [...refs.userGroups.value],
    shieldPermissionGroups: refs.shieldPermissionGroups.value,
    shieldUserPermissions: [...refs.userPermissions.value],
    shieldMatrix: refs.shieldMatrix.value,
    shieldCategoryMeta: refs.shieldCategoryMeta.value,
    moduleProfileTabs: refs.moduleProfileTabs.value,
    auditHistory: refs.auditHistory.value,
    canEditUser: Boolean(refs.user.value?.can_edit)
  }
  if (Array.isArray(usermngMemoryCache.users)) {
    const idx = usermngMemoryCache.users.findIndex((u) => Number(u.id) === uid)
    if (idx !== -1) {
      usermngMemoryCache.users[idx] = {
        ...usermngMemoryCache.users[idx],
        username: refs.user.value.username,
        email: refs.user.value.email,
        active: refs.user.value.active ? 1 : 0,
        first_name: refs.profile.value.first_name,
        last_name: refs.profile.value.last_name,
        full_name: `${refs.profile.value.first_name || ''} ${refs.profile.value.last_name || ''}`.trim(),
        image: refs.profile.value.image,
        profileImageUrl: refs.profile.value.profileImageUrl,
        profileThumbUrl: refs.profile.value.profileThumbUrl
      }
    }
  }
}

/**
 * Applies a fresh `/usermng/api/detail/{id}` response into `UserMngEdit` reactive refs.
 *
 * @param {number}              uid  Target Shield user ID
 * @param {Record<string, any>} refs Edit page reactive refs bundle
 * @param {Record<string, any>} data Parsed API JSON payload
 * @returns {void}
 */
export function applyUserMngDetailApiPayload(uid, refs, data) {
  if (!data?.success) {
    return
  }
  if (data.user) {
    const resolvedCanEdit = data.canEditUser !== undefined ? Boolean(data.canEditUser) : Boolean(data.user.can_edit)
    refs.user.value = {
      ...data.user,
      can_edit: resolvedCanEdit,
      is_readonly: data.canEditUser !== undefined ? !resolvedCanEdit : (data.user.is_readonly !== undefined ? Boolean(data.user.is_readonly) : !resolvedCanEdit)
    }
  }
  if (data.profile) {
    refs.profile.value = { ...data.profile, country: data.profile.country || '' }
    refs.expectedUpdatedAt.value = data.profile.updated_at || ''
  }
  if (Array.isArray(data.allCountries) && data.allCountries.length) {
    refs.allCountries.value = data.allCountries
  }
  if (Array.isArray(data.phoneCodes) && data.phoneCodes.length) {
    refs.phoneCodes.value = data.phoneCodes
  }
  if (Array.isArray(data.cities)) {
    refs.cities.value = data.cities
  }
  if (data.yxlOptions) {
    refs.yxlOptions.value = data.yxlOptions
  }
  if (data.groups && refs.allGroups) {
    refs.allGroups.value = data.groups
  }
  if (data.shieldAllGroups) {
    refs.shieldAllGroups.value = data.shieldAllGroups
  }
  if (Array.isArray(data.shieldUserGroups)) {
    refs.userGroups.value = data.shieldUserGroups
  }
  if (data.shieldPermissionGroups) {
    refs.shieldPermissionGroups.value = data.shieldPermissionGroups
    if (refs.selectedCategory.value !== '__direct__' && !refs.shieldPermissionGroups.value[refs.selectedCategory.value]) {
      refs.selectedCategory.value = Object.keys(refs.shieldPermissionGroups.value)[0] || 'usermng'
    }
  }
  if (Array.isArray(data.shieldUserPermissions)) {
    refs.userPermissions.value = data.shieldUserPermissions.map((p) => (typeof p === 'object' && p !== null ? p.permission || p.name : p))
  }
  if (data.shieldMatrix) {
    refs.shieldMatrix.value = data.shieldMatrix
  }
  if (data.shieldCategoryMeta) {
    refs.shieldCategoryMeta.value = data.shieldCategoryMeta
  }
  if (Array.isArray(data.moduleProfileTabs)) {
    refs.moduleProfileTabs.value = data.moduleProfileTabs.map((tab) => ({ ...tab, values: { ...(tab.values || {}) } }))
  }
  if (Array.isArray(data.auditHistory)) {
    refs.auditHistory.value = data.auditHistory
  }
  syncUserMngDetailMemoryCache(uid, refs)
}

/**
 * Builds the FormData payload for updating a user's profile and active state.
 *
 * @param {Record<string, any>} prof              Profile fields object
 * @param {boolean}             isActive          Active account flag
 * @param {string}              expectedUpdatedAt Optimistic locking timestamp
 * @returns {FormData}
 */
export function buildUserMngProfileFormData(prof, isActive, expectedUpdatedAt) {
  const fd = new FormData()
  const fields = ['first_name', 'last_name', 'gender', 'age', 'phone_country_code', 'phone', 'nationality', 'city']
  fields.forEach((k) => fd.append(k, prof[k] ?? ''))
  fd.append('country', prof.country ?? '')
  fd.append('active', isActive ? '1' : '0')
  if (expectedUpdatedAt) {
    fd.append('expectedUpdatedAt', expectedUpdatedAt)
  }
  return fd
}

/**
 * Applies a saved avatar response to UserMngEdit refs and synchronizes cache.
 *
 * @param {number}              uid  Target Shield user ID
 * @param {Record<string, any>} refs Edit page reactive refs bundle
 * @param {Record<string, any>} data Upload response payload
 * @returns {boolean}
 */
export function applyUserMngImageSaved(uid, refs, data) {
  if (!data?.success || !data.image) {
    return false
  }
  refs.profile.value.image = data.image
  refs.profile.value.profileImageUrl = data.imagePath || `/uploads/profile/${data.image}`
  refs.profile.value.profileThumbUrl = data.thumbPath || data.imagePath || `/uploads/profile/${data.image}`
  if (data.updated_at) {
    refs.profile.value.updated_at = data.updated_at
    refs.expectedUpdatedAt.value = data.updated_at
  }
  if (Array.isArray(data.auditHistory)) {
    refs.auditHistory.value = data.auditHistory
  }
  syncUserMngDetailMemoryCache(uid, refs)
  return true
}

/**
 * Applies a saved module tab payload to UserMngEdit refs and synchronizes cache.
 *
 * @param {number}              uid     Target Shield user ID
 * @param {Record<string, any>} refs    Edit page reactive refs bundle
 * @param {Record<string, any>} payload Saved module tab payload
 * @returns {void}
 */
export function applyUserMngModuleTabSaved(uid, refs, payload) {
  const tabObj = refs.moduleProfileTabs.value.find((tab) => tab.key === payload.tabKey)
  if (tabObj) {
    if (payload.values) {
      tabObj.values = { ...tabObj.values, ...payload.values }
      if (tabObj.data) {
        tabObj.data.values = { ...(tabObj.data.values || {}), ...payload.values }
      }
    }
    if (payload.data) {
      tabObj.data = { ...(tabObj.data || {}), ...payload.data }
    }
    if (payload.headerBadge !== undefined) {
      tabObj.headerBadge = payload.headerBadge
    }
  }
  if (Array.isArray(payload.auditHistory) && refs.auditHistory) {
    refs.auditHistory.value = payload.auditHistory
  }
  syncUserMngDetailMemoryCache(uid, refs)
}

/**
 * Applies a saved profile API response to UserMngEdit refs and synchronizes cache.
 *
 * @param {number}              uid  Target Shield user ID
 * @param {Record<string, any>} refs Edit page reactive refs bundle
 * @param {Record<string, any>} data Profile save JSON payload
 * @returns {void}
 */
export function applyUserMngProfileSaved(uid, refs, data) {
  if (data.profile) {
    refs.profile.value = { ...refs.profile.value, ...data.profile, country: data.profile.country || '' }
    refs.expectedUpdatedAt.value = data.profile.updated_at || ''
  }
  if (data.user) {
    refs.user.value = { ...refs.user.value, ...data.user }
  }
  if (Array.isArray(data.auditHistory)) {
    refs.auditHistory.value = data.auditHistory
  }
  syncUserMngDetailMemoryCache(uid, refs)
}

/**
 * Applies a 409 Conflict profile payload back to UserMngEdit refs.
 *
 * @param {number}              uid  Target Shield user ID
 * @param {Record<string, any>} refs Edit page reactive refs bundle
 * @param {unknown}             err  Thrown Axios error
 * @returns {void}
 */
export function applyUserMngConflictRecovery(uid, refs, err) {
  const resp = err?.response?.data
  if (err?.response?.status !== 409) {
    return
  }
  if (resp?.profile) {
    refs.profile.value = { ...refs.profile.value, ...resp.profile }
    refs.expectedUpdatedAt.value = resp.profile.updated_at || refs.expectedUpdatedAt.value
    syncUserMngDetailMemoryCache(uid, refs)
  } else if (resp?.updatedAt) {
    refs.expectedUpdatedAt.value = resp.updatedAt
  }
}

/**
 * Validates password change form fields and returns a localized error message or empty string.
 *
 * @param {Record<string, any>|null} payload Submitted password fields
 * @param {boolean}                  isSelf  Whether the actor edits their own account
 * @param {Function}                 t       I18n translator helper
 * @returns {string} Validation error text, or empty string when valid
 */
export function validateUserMngPasswordPayload(payload, isSelf, t) {
  if (!payload) {
    return t('UserMng.password_new_req')
  }
  if (isSelf && !String(payload.currentPassword || '').trim()) {
    return t('UserMng.security_tab.current_password_required')
  }
  if (!payload.newPassword) {
    return t('UserMng.password_new_req')
  }
  if (payload.newPassword.length < 8) {
    return t('UserMng.password_min_length')
  }
  if (payload.newPassword !== payload.confirmPassword) {
    return t('UserMng.security_tab.passwords_not_match')
  }
  return ''
}

/**
 * Builds the `FormData` payload for `POST /usermng/changepassword/{id}` with optional Sudo password.
 *
 * @param {Record<string, any>} payload   Password fields
 * @param {boolean}             isSelf    Whether the actor edits their own account
 * @param {string}              inlinePwd Optional Sudo Mode password
 * @returns {FormData}
 */
export function buildUserMngSecurityFormData(payload, isSelf, inlinePwd = '') {
  const fd = new FormData()
  if (isSelf) {
    fd.append('currentPassword', payload.currentPassword || '')
  }
  if (inlinePwd) {
    fd.append('sudo_password', inlinePwd)
  }
  fd.append('newPassword', payload.newPassword)
  fd.append('confirmPassword', payload.confirmPassword)
  return fd
}

/**
 * Builds the `FormData` payload for `POST /rolemng/updateuserpermissions/{id}` with optional Sudo password.
 *
 * @param {string[]} groups    Selected Shield groups
 * @param {string[]} perms     Selected direct permissions
 * @param {string}   inlinePwd Optional Sudo Mode password
 * @returns {FormData}
 */
export function buildUserMngPermissionsFormData(groups, perms, inlinePwd = '') {
  const fd = new FormData()
  groups.forEach((g) => fd.append('groups[]', g))
  perms.forEach((p) => fd.append('permissions[]', p))
  if (inlinePwd) {
    fd.append('sudo_password', inlinePwd)
  }
  return fd
}

/**
 * Applies a successful active/passive status toggle response to reactive list rows, KPI counters, and SPA memory cache.
 *
 * @param {Record<string, any>} user       Target user row object
 * @param {number}              oldActive  Previous numeric active state (`0` or `1`)
 * @param {number}              newActive  Optimistic target numeric active state (`0` or `1`)
 * @param {Record<string, any>} data       Parsed server JSON response
 * @param {Record<string, any>} usersRef   Reactive `users` ref
 * @param {Record<string, any>} summaryRef Reactive `summary` ref
 * @returns {void}
 */
export function applyUserActiveToggleSuccess(user, oldActive, newActive, data, usersRef, summaryRef) {
  const uid = Number(user.id)
  user.active = data.active !== undefined ? Number(data.active) : newActive
  usermngMemoryCache.users = [...usersRef.value]
  if (oldActive !== user.active) {
    summaryRef.value.active = Math.max(0, Number(summaryRef.value.active || 0) + (user.active ? 1 : -1))
    summaryRef.value.inactive = Math.max(0, Number(summaryRef.value.inactive || 0) + (user.active ? -1 : 1))
    usermngMemoryCache.summary = { ...summaryRef.value }
  }
  if (usermngMemoryCache.detailsById[uid]?.user) {
    usermngMemoryCache.detailsById[uid].user.active = Boolean(user.active)
  }
}

/**
 * Removes a deleted user row from reactive state and recomputes KPI summary counters in `usermngMemoryCache`.
 *
 * @param {number|string}       deletedId  Deleted user ID
 * @param {Record<string, any>} usersRef   Reactive `users` ref
 * @param {Record<string, any>} summaryRef Reactive `summary` ref
 * @returns {void}
 */
export function applyUserDeleteSuccess(deletedId, usersRef, summaryRef) {
  const numericId = Number(deletedId)
  usersRef.value = usersRef.value.filter((u) => Number(u.id) !== numericId)
  usermngMemoryCache.users = [...usersRef.value]
  delete usermngMemoryCache.detailsById[numericId]
  summaryRef.value = computeUserListSummaryFromRows(usersRef.value)
  usermngMemoryCache.summary = { ...summaryRef.value }
}

export default USERMNG_API
