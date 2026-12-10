/**
 * ============================================================================
 * ModuleMng — CSRF & Session-Aware HTTP Client (`modulemngHttp.js`)
 * ============================================================================
 * Wraps the core shell `createHttpClient()` Axios factory so ModuleMng inherits:
 * - Automatic `X-CSRF-TOKEN` header injection and rotation sync
 * - Fail-closed `401` / 2FA pending HTML redirect detection (`redirectBrowserForAuth`)
 * - Zero redundant CSRF retry on `error_code === 'FORBIDDEN'` 403 responses
 * - Normalized `{ ok, status, data }` envelopes including `428` Sudo & `409` Conflict
 * ============================================================================
 */
import { createHttpClient, isRequestCancel, syncCsrfMetaHeader } from '@/utils/httpClient'
import { writeCsrfTokenToDom } from '@/utils/globalCsrf'
import { MODULEMNG_API } from './modulemngApi'

const httpClient = createHttpClient({
  csrfUrl: MODULEMNG_API.csrf,
  windowCsrfKey: 'modulemngCsrf'
})

/**
 * Synchronizes CSRF token metadata from JSON payloads or HTTP headers into DOM meta tags.
 *
 * @param {Record<string, any>|null|undefined} data Parsed JSON payload
 * @param {Record<string, any>|null} [headers=null] Optional response headers dictionary
 * @returns {void}
 */
export function syncModuleMngCsrf(data, headers = null) {
  syncCsrfMetaHeader(headers, 'modulemngCsrf')
  const candidate = data?.csrfHash || data?.hash || ''
  if (candidate) {
    writeCsrfTokenToDom(String(candidate))
  }
}

/**
 * Executes a CSRF-protected JSON HTTP request using the core shell HTTP client.
 *
 * @param {string} url Target endpoint URL
 * @param {{ method?: string, body?: Record<string, any>|null, signal?: AbortSignal }} [options={}] Request options
 * @returns {Promise<{ ok: boolean, status: number, data: Record<string, any> }>} Normalized response envelope
 */
export async function modulemngFetchJson(url, { method = 'GET', body = null, signal } = {}) {
  const upper = String(method || 'GET').toUpperCase()
  const requestCfg = { url, method: upper, signal }
  if (upper !== 'GET' && upper !== 'HEAD') {
    requestCfg.data = body && typeof body === 'object' ? { ...body } : {}
  }

  try {
    const res = await httpClient.request(requestCfg)
    const data = res?.data && typeof res.data === 'object' ? res.data : {}
    syncModuleMngCsrf(data, res?.headers || null)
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
    syncModuleMngCsrf(data, resp?.headers || null)
    return {
      ok: false,
      status: Number(resp?.status || 0),
      data
    }
  }
}
