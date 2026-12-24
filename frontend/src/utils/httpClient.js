import axios from 'axios'
import {
  getCsrfHeaderName,
  isSameOriginUrl,
  normalizeAppPathname,
  withAppBasePath,
  resolveSafeSameOriginRedirect,
  readCsrfTokenFromDom,
  writeCsrfTokenToDom,
  registerWindowCsrfKey,
  refreshCsrfToken,
  isCsrfMismatch403,
  updateRequestBodyCsrfToken
} from './globalCsrf'

/**
 * Core Shell HTTP Client Factory (`frontend/src/utils/httpClient.js`)
 *
 * Builds module-agnostic Axios instances pre-configured for CodeIgniter 4:
 * - Attaches `X-Requested-With: XMLHttpRequest` and `Accept: application/json`
 * - Injects dynamic CI4 CSRF header on state-changing requests (`POST`, `PUT`, `PATCH`, `DELETE`)
 * - Synchronizes rotated CSRF headers / body tokens back to `<meta>`
 * - Optionally refreshes expired CSRF tokens via `csrfUrl` and retries once on HTTP 403
 */

const SAFE_METHODS = new Set(['get', 'head', 'options'])
const pendingCsrfRefreshes = new Map()

/**
 * Synchronizes rotated CSRF hashes from HTTP response headers into the DOM meta tag
 * and an optional window cache key.
 *
 * @param {Record<string, any>|undefined|null} headers Response headers dictionary
 * @param {string} [windowCsrfKey=''] Optional `window[key]` CSRF state object name
 * @returns {void}
 */
export function syncCsrfMetaHeader(headers, windowCsrfKey = '') {
  if (!headers) {
    return
  }
  const activeHeader = getCsrfHeaderName()
  const rotated =
    headers[activeHeader] ||
    headers[activeHeader.toLowerCase()] ||
    headers['x-csrf-token'] ||
    headers['X-CSRF-TOKEN']
  if (!rotated) {
    return
  }
  writeCsrfTokenToDom(String(rotated))
  if (windowCsrfKey && typeof window !== 'undefined') {
    window[windowCsrfKey] = {
      ...(window[windowCsrfKey] || {}),
      headerName: activeHeader,
      hash: String(rotated)
    }
  }
}

/**
 * Creates a CSRF-aware Axios instance for Vue 3 module API calls.
 *
 * @param {{ csrfUrl?: string, windowCsrfKey?: string }} [options={}] Client options
 * @returns {import('axios').AxiosInstance}
 */
export function createHttpClient({ csrfUrl = '', windowCsrfKey = '' } = {}) {
  if (windowCsrfKey) {
    registerWindowCsrfKey(windowCsrfKey)
  }

  const client = axios.create({
    headers: {
      'X-Requested-With': 'XMLHttpRequest',
      Accept: 'application/json'
    }
  })

  client.interceptors.request.use((config) => {
    if (!config.baseURL && typeof config.url === 'string' && config.url.startsWith('/') && !config.url.startsWith('//')) {
      config.url = withAppBasePath(config.url)
    }
    if (!isSameOriginUrl(config.url, config.baseURL)) {
      return config
    }
    const method = String(config.method || 'get').toLowerCase()
    config.headers = config.headers || {}
    config.headers['X-Requested-With'] = 'XMLHttpRequest'

    if (!SAFE_METHODS.has(method)) {
      const winCsrf = (windowCsrfKey && typeof window !== 'undefined') ? window[windowCsrfKey] : null
      const headerName = winCsrf?.headerName || winCsrf?.header || getCsrfHeaderName()
      const hash = readCsrfTokenFromDom() || winCsrf?.hash || ''
      if (hash) {
        config.headers[headerName] = String(hash)
      }
    }
    return config
  })

  /**
   * Resolves the final browser pathname for an Axios response, returning null if unavailable.
   *
   * @param {import('axios').AxiosResponse|undefined|null} response
   * @returns {string|null}
   */
  const resolveResponsePathname = (response) => {
    const rawUrl = String(response?.request?.responseURL || response?.headers?.['x-redirect-url'] || '').trim()
    if (!rawUrl) {
      return null
    }
    try {
      const origin = typeof window !== 'undefined' && window.location ? window.location.origin : 'http://localhost'
      return normalizeAppPathname(new URL(rawUrl, origin).pathname)
    } catch {
      return null
    }
  }

  /**
   * Detects whether an XHR response was transparently redirected by Shield SessionAuth
   * to an HTML login or pending-action page instead of returning API JSON.
   *
   * @param {import('axios').AxiosResponse|undefined|null} response
   * @returns {boolean}
   */
  const isAuthRedirectHtmlResponse = (response) => {
    if (!response) {
      return false
    }
    const contentType = String(response?.headers?.['content-type'] || '').toLowerCase()
    const isHtml = contentType.includes('text/html') || (typeof response?.data === 'string' && response.data.includes('<html'))
    if (!isHtml) {
      return false
    }
    const pathname = resolveResponsePathname(response)
    if (!pathname) {
      return false
    }
    return (
      pathname === '/login' ||
      pathname.startsWith('/login/') ||
      pathname === '/register' ||
      pathname.startsWith('/auth/a/')
    )
  }

  /**
   * Redirects the browser window to the resolved authentication page when an API call
   * fails due to an expired session or pending Shield action.
   *
   * @param {import('axios').AxiosResponse|undefined|null} response
   * @returns {void}
   */
  const redirectBrowserForAuth = (response) => {
    if (typeof window === 'undefined' || !window.location) {
      return
    }
    const bodyRedirect = typeof response?.data?.redirect === 'string' ? response.data.redirect.trim() : ''
    const responseUrl = String(response?.request?.responseURL || '').trim()
    const targetUrl = resolveSafeSameOriginRedirect(bodyRedirect || responseUrl, '/login')
    if (window.location.href !== targetUrl) {
      window.location.assign(targetUrl)
    }
  }

  client.interceptors.response.use(
    (response) => {
      if (isSameOriginUrl(response?.config?.url, response?.config?.baseURL)) {
        syncCsrfMetaHeader(response?.headers, windowCsrfKey)
        if (isAuthRedirectHtmlResponse(response)) {
          redirectBrowserForAuth(response)
          return Promise.reject(new Error('Authentication required'))
        }
        const bodyToken = response?.data?.csrfToken || response?.data?.csrfHash || response?.data?.csrf_hash
        if (bodyToken) {
          writeCsrfMetaHeaderOnly(bodyToken, windowCsrfKey)
        }
      }
      return response
    },
    async (error) => {
      const original = error?.config
      const sameOrigin = original ? isSameOriginUrl(original.url, original.baseURL) : false
      if (sameOrigin) {
        syncCsrfMetaHeader(error?.response?.headers, windowCsrfKey)
        if (error?.response?.status === 401 || isAuthRedirectHtmlResponse(error?.response)) {
          redirectBrowserForAuth(error?.response)
          return Promise.reject(error)
        }
      }
      const method = String(original?.method || 'get').toLowerCase()
      if (
        sameOrigin &&
        error?.response?.status === 403 &&
        original &&
        !original._csrfRetried &&
        isCsrfMismatch403(error?.response?.data, error?.response?.headers) &&
        !SAFE_METHODS.has(method)
      ) {
        original._csrfRetried = true
        try {
          const previousToken = readCsrfTokenFromDom()
          let freshHash = ''
          let headerName = getCsrfHeaderName()
          let tokenName = ''
          if (csrfUrl) {
            const resolvedCsrfUrl = csrfUrl.startsWith('/') && !csrfUrl.startsWith('//')
              ? withAppBasePath(csrfUrl)
              : csrfUrl
            let pending = pendingCsrfRefreshes.get(resolvedCsrfUrl)
            if (!pending) {
              pending = axios.get(resolvedCsrfUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
              }).finally(() => {
                pendingCsrfRefreshes.delete(resolvedCsrfUrl)
              })
              pendingCsrfRefreshes.set(resolvedCsrfUrl, pending)
            }
            const res = await pending
            const candidateHash = res?.data?.csrfToken || res?.data?.hash || res?.data?.csrfHash || ''
            tokenName = res?.data?.tokenName || ''
            if (candidateHash && (String(candidateHash) !== previousToken || previousToken === '')) {
              freshHash = String(candidateHash)
              headerName = res.data.headerName || getCsrfHeaderName()
              writeCsrfTokenToDom(freshHash)
              if (windowCsrfKey && typeof window !== 'undefined') {
                window[windowCsrfKey] = {
                  tokenName: tokenName || 'csrf_test_name',
                  headerName,
                  hash: freshHash
                }
              }
            }
          } else {
            freshHash = await refreshCsrfToken()
          }
          if (freshHash) {
            original.headers = original.headers || {}
            original.headers[headerName] = String(freshHash)
            original.data = updateRequestBodyCsrfToken(original.data, freshHash, tokenName)
            return client(original)
          }
        } catch {
          // Ignore refresh failure and surface original 403
        }
      }
      return Promise.reject(error)
    }
  )

  return client
}

/**
 * Updates DOM meta and optional window CSRF hash from a JSON response body token.
 *
 * @param {string} hash Refreshed CSRF hash
 * @param {string} [windowCsrfKey=''] Optional `window[key]` CSRF state object name
 * @returns {void}
 */
function writeCsrfMetaHeaderOnly(hash, windowCsrfKey = '') {
  writeCsrfTokenToDom(String(hash))
  if (windowCsrfKey && typeof window !== 'undefined') {
    window[windowCsrfKey] = {
      ...(window[windowCsrfKey] || {}),
      headerName: getCsrfHeaderName(),
      hash: String(hash)
    }
  }
}

/**
 * Returns true when an Axios error resulted from a cancelled / superseded request.
 *
 * @param {unknown} err Caught error value
 * @returns {boolean}
 */
export const isRequestCancel = (err) => axios.isCancel(err) || Boolean(err && err.name === 'CanceledError')

/** @type {import('axios').AxiosInstance} */
const httpClient = createHttpClient()

export default httpClient
