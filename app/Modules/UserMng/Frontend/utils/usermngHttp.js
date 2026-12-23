import { createHttpClient, isRequestCancel } from '@/utils/httpClient'
import { readCsrfTokenFromDom, refreshCsrfToken } from '@/utils/globalCsrf'
import { USERMNG_API } from './usermngApi'

/**
 * Shared Axios HTTP client for the UserMng Vue 3 module.
 * Inherits CSRF auto-sync, permission/business 403 protection, and expired-session redirect handling.
 */
export const usermngHttp = createHttpClient({
  csrfUrl: USERMNG_API.csrf,
  windowCsrfKey: 'usermngCsrf',
})

/**
 * Determines whether an HTTP error represents a deliberately cancelled Axios request.
 *
 * @param {unknown} err
 * @returns {boolean}
 */
export function isUserMngCancel(err) {
  return isRequestCancel(err)
}

/**
 * Reads the current CSRF token from DOM/window cache or refreshes it from the core CSRF endpoint.
 *
 * @param {boolean} [forceRefresh=false] Force fetching a rotated token from the server
 * @returns {Promise<string>}
 */
export async function getUserMngCsrf(forceRefresh = false) {
  if (!forceRefresh) {
    const existing = readCsrfTokenFromDom()
    if (existing) {
      return existing
    }
  }
  return refreshCsrfToken()
}

export default usermngHttp
