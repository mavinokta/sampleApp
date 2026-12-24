/**
 * Sample Module — Thin Wrapper over Core `@/utils/httpClient` (`app/Modules/Sample/Frontend/utils/sampleHttp.js`)
 *
 * Delegates CodeIgniter 4 `X-Requested-With`, `X-CSRF-TOKEN` meta/header sync,
 * 401 session-redirect detection, 403 RBAC-vs-CSRF retry protection, and subfolder
 * `baseURL` resolution to the shared core `createHttpClient()` factory (`FE-03`).
 */
import { createHttpClient, isRequestCancel } from '@/utils/httpClient'
import { writeCsrfTokenToDom } from '@/utils/globalCsrf'
import { SAMPLE_API } from './sampleApi'

/** @type {import('axios').AxiosInstance} */
const sampleClient = createHttpClient({
  csrfUrl: SAMPLE_API.CSRF,
  windowCsrfKey: 'sampleCsrf'
})

/**
 * True when an error was produced by an aborted / superseded request.
 *
 * @param {unknown} err Caught error value
 * @returns {boolean}
 */
export const isSampleCancel = isRequestCancel

/**
 * Synchronizes rotated CSRF token name and hash across DOM meta tags, hidden form inputs, and window state.
 *
 * @param {Record<string, any>|null|undefined} data Response or SSR payload containing `csrfName` and `csrfHash`
 * @returns {void}
 */
export function syncCsrfToken(data) {
  if (!data || typeof data !== 'object') {
    return
  }
  const newName = data.csrfName
  const newHash = data.csrfHash || data.csrfToken
  if (newName) {
    window.csrfTokenName = newName
    if (window.sampleCsrf && typeof window.sampleCsrf === 'object') {
      window.sampleCsrf.tokenName = newName
    }
  }
  if (newHash) {
    const hashStr = String(newHash)
    writeCsrfTokenToDom(hashStr)
    window.csrfHash = hashStr
    if (window.sampleCsrf && typeof window.sampleCsrf === 'object') {
      window.sampleCsrf.hash = hashStr
    }
  }
}

/**
 * Executes a CSRF-safe AJAX request against Sample endpoints via core `createHttpClient()`.
 *
 * @param {string} url Request endpoint URL
 * @param {{ method?: string, body?: any, headers?: Record<string, string>, signal?: AbortSignal }} [options={}] Request options
 * @returns {Promise<{ ok: boolean, status: number, data: Record<string, any> }>} Normalized JSON HTTP result
 */
export async function sampleFetchJson(url, options = {}) {
  const method = String(options.method || 'GET').toUpperCase()
  const config = {
    url,
    method,
    headers: { ...(options.headers || {}) },
    signal: options.signal
  }

  if (method !== 'GET' && method !== 'HEAD' && options.body !== undefined && options.body !== null) {
    if (options.body instanceof FormData) {
      config.data = options.body
    } else if (typeof options.body === 'object') {
      const formData = new FormData()
      Object.entries(options.body).forEach(([k, v]) => {
        if (v !== undefined && v !== null) {
          formData.append(k, String(v))
        }
      })
      config.data = formData
    } else {
      config.data = options.body
    }
  }

  try {
    const res = await sampleClient.request(config)
    const data = res && typeof res.data === 'object' && res.data !== null ? res.data : {}
    syncCsrfToken(data)
    return { ok: true, status: res.status || 200, data }
  } catch (err) {
    if (isRequestCancel(err)) {
      throw err
    }
    const status = err?.response?.status || 0
    const respData = err?.response?.data
    const data = respData && typeof respData === 'object' ? respData : {}
    syncCsrfToken(data)
    return { ok: false, status, data }
  }
}
