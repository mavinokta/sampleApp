/**
 * menumngHttp.js (MenuMng Module CSRF-Protected HTTP Client)
 *
 * Wraps the core `createHttpClient` instance so all MenuMng & MenuLangMng AJAX requests
 * inherit 401/2FA auto-redirect, RBAC 403 non-retry protection, CSRF rotation sync, and DOM input sync.
 */
import { createHttpClient, isRequestCancel } from '@/utils/httpClient'
import { writeCsrfTokenToDom } from '@/utils/globalCsrf'

const menumngHttp = createHttpClient({
  csrfUrl: '/menumng/csrf',
  windowCsrfKey: 'menumngCsrf'
})

/**
 * Synchronizes CSRF token hashes from SSR payloads into `window.menumngCsrf`, `<meta>`, and hidden inputs.
 *
 * @param {Record<string, any>|null|undefined} data SSR or API response payload
 * @returns {void}
 */
export function syncMenuMngCsrf(data) {
  if (!data || typeof data !== 'object') {
    return
  }

  const nextHash = data.csrfHash || data.hash || ''
  const nextName = data.csrfName || data.tokenName || 'csrf_test_name'
  const headerName = data.headerName || 'X-CSRF-TOKEN'

  if (nextHash) {
    writeCsrfTokenToDom(String(nextHash))
    if (typeof window !== 'undefined') {
      window.menumngCsrf = {
        ...(window.menumngCsrf || {}),
        tokenName: String(nextName),
        headerName: String(headerName),
        hash: String(nextHash)
      }
    }
  }
}

/**
 * Performs an AJAX request through the shared CSRF-aware Axios client and normalizes the response envelope.
 *
 * @param {string} url Request target URL
 * @param {{ method?: string, body?: Record<string, any>|FormData|null, signal?: AbortSignal }} [options={}] Request options
 * @returns {Promise<{ ok: boolean, status: number, data: Record<string, any> }>} Normalized response envelope
 */
export async function menumngFetchJson(url, { method = 'GET', body = null, signal } = {}) {
  try {
    const upperMethod = String(method || 'GET').toUpperCase()
    const requestConfig = {
      url,
      method: upperMethod,
      signal
    }
    if (upperMethod !== 'GET' && upperMethod !== 'HEAD' && body !== null && body !== undefined) {
      requestConfig.data = body
    }

    const res = await menumngHttp.request(requestConfig)
    const data = res?.data && typeof res.data === 'object' ? res.data : {}
    syncMenuMngCsrf(data)

    return {
      ok: true,
      status: Number(res?.status || 200),
      data
    }
  } catch (err) {
    if (isRequestCancel(err)) {
      throw err
    }
    const response = err?.response
    const data = response?.data && typeof response.data === 'object' ? response.data : {}
    syncMenuMngCsrf(data)

    return {
      ok: false,
      status: Number(response?.status || 0),
      data
    }
  }
}

/**
 * Checks whether an Axios error resulted from a cancelled request (`AbortController`).
 *
 * @param {unknown} err Caught error value
 * @returns {boolean} True when the request was intentionally aborted
 */
export const isMenuMngCancel = isRequestCancel

export default menumngHttp
