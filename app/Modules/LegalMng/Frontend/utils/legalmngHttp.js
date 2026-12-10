/**
 * legalmngHttp.js (LegalMng Module Shared HTTP Client — Core Factory Wrapper)
 *
 * Wraps the core shell `createHttpClient()` Axios factory so LegalMng inherits:
 * - Automatic `X-Requested-With: XMLHttpRequest` and `X-CSRF-TOKEN` header injection
 * - Rotated CSRF token synchronization back to `<meta name="X-CSRF-TOKEN">`
 * - Fail-closed `401` / 2FA pending HTML redirect detection (`redirectBrowserForAuth`)
 * - Zero redundant CSRF retry on `error_code === 'FORBIDDEN'` HTTP 403 responses
 * - Normalized `{ ok, status, data }` envelopes including `428` Sudo and `409` Conflict
 */
import { createHttpClient, isRequestCancel, syncCsrfMetaHeader } from '@/utils/httpClient'
import { writeCsrfTokenToDom } from '@/utils/globalCsrf'
import { LEGALMNG_API } from './legalmngApi'

const legalmngHttp = createHttpClient({
  csrfUrl: LEGALMNG_API.csrf,
  windowCsrfKey: 'legalmngCsrf'
})

/**
 * Synchronizes CSRF token metadata from JSON payloads or HTTP headers into DOM meta tags.
 *
 * @param {Record<string, any>|null|undefined} data Parsed JSON payload
 * @param {Record<string, any>|null} [headers=null] Optional response headers map
 * @returns {void}
 */
export function syncLegalMngCsrf(data, headers = null) {
  syncCsrfMetaHeader(headers, 'legalmngCsrf')
  const candidate = data?.csrfHash || data?.hash || ''
  if (candidate) {
    writeCsrfTokenToDom(String(candidate))
  }
}

/**
 * Executes a CSRF-protected JSON HTTP request using the shared core HTTP client.
 *
 * @param {string} url Target endpoint URL
 * @param {{ method?: string, body?: Record<string, any>|null, signal?: AbortSignal }} [options={}] Request options
 * @returns {Promise<{ ok: boolean, status: number, data: Record<string, any> }>} Normalized response envelope
 */
export async function legalmngFetchJson(url, { method = 'GET', body = null, signal } = {}) {
  const upper = String(method || 'GET').toUpperCase()
  const requestCfg = { url, method: upper, signal }
  if (upper !== 'GET' && upper !== 'HEAD') {
    requestCfg.data = body && typeof body === 'object' ? { ...body } : {}
  }

  try {
    const res = await legalmngHttp.request(requestCfg)
    const data = res?.data && typeof res.data === 'object' ? res.data : {}
    syncLegalMngCsrf(data, res?.headers || null)
    return {
      ok: res.status >= 200 && res.status < 300,
      status: res.status,
      data
    }
  } catch (err) {
    if (isRequestCancel(err)) {
      throw err
    }
    const resp = err?.response
    const data = resp?.data && typeof resp.data === 'object' ? resp.data : {}
    syncLegalMngCsrf(data, resp?.headers || null)
    return {
      ok: false,
      status: Number(resp?.status || 0),
      data
    }
  }
}

/**
 * Checks whether an Axios error resulted from a cancelled request (`AbortController`).
 *
 * @param {unknown} err Caught error value
 * @returns {boolean}
 */
export const isLegalMngCancel = isRequestCancel

export default legalmngHttp
