/**
 * ============================================================================
 * ModuleMng — Action Dispatchers & State Sync Helpers (`modulemngActions.js`)
 * ============================================================================
 * Extracted from `ModuleMngView.vue` to keep the root screen concise while
 * sharing pure AJAX orchestration, Sudo retries, and AbortController guards.
 * ============================================================================
 */
import { isRequestCancel } from '@/utils/httpClient'
import { MODULEMNG_API, resolveInitialTabKey, syncTabFormValuesFromPayload } from './modulemngApi'
import { modulemngFetchJson } from './modulemngHttp'

/**
 * Applies server state payloads onto reactive Vue refs and updates the MPA memory cache.
 *
 * @param {Record<string, any>|null|undefined} data Server response envelope
 * @param {Record<string, any>} ctx State refs and callbacks
 * @returns {void}
 */
export function applyServerStateToContext(data, ctx) {
  if (!data || typeof data !== 'object') {
    return
  }
  const boolFlags = [
    'canAction', 'canViewDetails', 'isSuperadmin',
    'canAccessAuditMng', 'canAccessMenuMng', 'canAccessRoleMng', 'canAccessUserMng'
  ]
  for (const flagKey of boolFlags) {
    if (typeof data[flagKey] === 'boolean' && ctx.flags[flagKey]) {
      ctx.flags[flagKey].value = data[flagKey]
    }
  }
  if (Array.isArray(data.installedModules)) {
    ctx.modulesList.value = data.installedModules
  }
  if (Array.isArray(data.auditHistory)) {
    ctx.auditHistory.value = data.auditHistory
  }
  if (Array.isArray(data.moduleSettingsTabs)) {
    ctx.moduleSettingsTabs.value = data.moduleSettingsTabs
    syncTabFormValuesFromPayload(data.moduleSettingsTabs, ctx.tabFormValues, ctx.tabHashes)
    const nextUrlTab = resolveInitialTabKey(ctx.initialUrlTab, ctx.moduleSettingsTabs.value, ctx.flags.canViewDetails.value)
    if (nextUrlTab !== 'modules' && ctx.activeTab.value === 'modules') {
      ctx.activeTab.value = nextUrlTab
    }
  }
  ctx.cache.set(ctx.cacheKey, {
    canAction: ctx.flags.canAction.value,
    canViewDetails: ctx.flags.canViewDetails.value,
    isSuperadmin: ctx.flags.isSuperadmin.value,
    canAccessAuditMng: ctx.flags.canAccessAuditMng.value,
    canAccessMenuMng: ctx.flags.canAccessMenuMng.value,
    canAccessRoleMng: ctx.flags.canAccessRoleMng.value,
    canAccessUserMng: ctx.flags.canAccessUserMng.value,
    baseUrl: ctx.baseUrl.value,
    installedModules: ctx.modulesList.value,
    moduleSettingsTabs: ctx.moduleSettingsTabs.value,
    auditHistory: ctx.auditHistory.value
  })
  ctx.syncEditModalAfterRefresh()
}

/**
 * Executes a mutating POST request against ModuleMng API with `428` Sudo modal interception.
 *
 * @param {string} url Target endpoint URL
 * @param {Record<string, any>} body JSON request body
 * @param {string} okKey Success i18n fallback key
 * @param {string} errKey Error i18n fallback key
 * @param {string} busy Busy spinner identifier
 * @param {Function|null} onOk Optional callback on success
 * @param {Record<string, any>} ctx Shared reactive refs and callbacks
 * @returns {Promise<boolean>} True when request succeeded
 */
export async function executeModuleAction(url, body, okKey, errKey, busy, onOk, ctx) {
  if (!ctx.canAction.value) {
    return false
  }
  if (busy) {
    ctx.busyKey.value = busy
  }
  try {
    const { ok, status, data } = await modulemngFetchJson(url, { method: 'POST', body })
    if (status === 428 || data?.sudoRequired) {
      ctx.sudoModal.open = true
      ctx.sudoModal.password = ''
      ctx.sudoModal.error = body?.sudoPassword ? (data?.message || ctx.t('ModuleMng.sudo_required_msg')) : ''
      ctx.sudoModal.pendingRequest = { url, body, okKey, errKey, busy, onOk }
      return false
    }
    ctx.applyServerState(data)
    if (ok && data?.success) {
      if (onOk) {
        onOk(data)
      }
      ctx.showToast(data.message || ctx.t(okKey), 'success')
      return true
    }
    ctx.showToast(data?.message || ctx.t(errKey), 'error')
    return false
  } catch (_) {
    ctx.showToast(ctx.t('ModuleMng.conn_error'), 'error')
    return false
  } finally {
    if (busy) {
      ctx.busyKey.value = ''
    }
  }
}

/**
 * Submits Sudo password confirmation and retries the pending destructive action.
 *
 * @param {Record<string, any>} ctx Shared reactive refs and callbacks
 * @returns {Promise<void>}
 */
export async function executeSudoConfirmation(ctx) {
  if (!ctx.sudoModal.password || !ctx.sudoModal.pendingRequest) {
    ctx.sudoModal.error = ctx.t('ModuleMng.sudo_required_msg')
    return
  }
  ctx.sudoModal.submitting = true
  ctx.sudoModal.error = ''
  const req = ctx.sudoModal.pendingRequest
  const nextBody = { ...(req.body || {}), sudoPassword: ctx.sudoModal.password }
  try {
    const { ok, status, data } = await modulemngFetchJson(req.url, { method: 'POST', body: nextBody })
    if (status === 428 || data?.sudoRequired) {
      ctx.sudoModal.error = data?.message || ctx.t('ModuleMng.sudo_required_msg')
      return
    }
    ctx.sudoModal.open = false
    ctx.sudoModal.password = ''
    ctx.sudoModal.pendingRequest = null
    ctx.applyServerState(data)
    if (ok && data?.success) {
      if (req.onOk) {
        req.onOk(data)
      }
      ctx.showToast(data.message || ctx.t(req.okKey), 'success')
    } else {
      ctx.showToast(data?.message || ctx.t(req.errKey), 'error')
    }
  } catch (_) {
    ctx.sudoModal.error = ctx.t('ModuleMng.conn_error')
  } finally {
    ctx.sudoModal.submitting = false
  }
}

/**
 * Loads paginated direct-permission users with AbortController race cancellation.
 *
 * @param {number} page 1-based page number
 * @param {Record<string, any>} ctx Modal state, tracker, and callbacks
 * @returns {Promise<void>}
 */
export async function loadPermissionUsersPage(page, ctx) {
  const modal = ctx.permUsersModal
  if (!modal.permission) {
    return
  }
  if (ctx.tracker.abortCtrl) {
    ctx.tracker.abortCtrl.abort()
  }
  ctx.tracker.abortCtrl = new AbortController()
  const seq = ++ctx.tracker.seq
  modal.loading = true
  modal.page = page || 1
  const q = (modal.search || '').trim()
  try {
    const { ok, data } = await modulemngFetchJson(
      MODULEMNG_API.permissionUsers(modal.permission, q.length >= 3 ? q : '', modal.page),
      { signal: ctx.tracker.abortCtrl.signal }
    )
    if (seq !== ctx.tracker.seq) {
      return
    }
    if (ok && data?.success) {
      modal.users = Array.isArray(data.users) ? data.users : []
      modal.total = Number(data.total || 0)
      modal.overallTotal = Number(data.overallTotal ?? data.total ?? 0)
      modal.totalPages = Number(data.totalPages || 1)
      modal.page = Number(data.page || 1)
    } else {
      ctx.showToast(data?.message || ctx.t('ModuleMng.conn_error'), 'error')
    }
  } catch (err) {
    if (!isRequestCancel(err) && seq === ctx.tracker.seq) {
      ctx.showToast(ctx.t('ModuleMng.conn_error'), 'error')
    }
  } finally {
    if (seq === ctx.tracker.seq) {
      modal.loading = false
    }
  }
}
