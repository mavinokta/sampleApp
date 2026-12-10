/**
 * globalCsrf.js — Global CSRF & XMLHttpRequest Interceptor for Axios & window.fetch
 *
 * Ensures that every POST/PUT/PATCH/DELETE request across all Vue 3 SPA modules
 * automatically sends CodeIgniter 4's official `X-CSRF-TOKEN` header (from `<meta name="X-CSRF-TOKEN">`)
 * and `X-Requested-With: XMLHttpRequest`, and transparently refreshes/retries once on HTTP 403.
 */
import axios from 'axios'

const CSRF_HEADER_NAME = 'X-CSRF-TOKEN'
const CSRF_REFRESH_ENDPOINT = '/dashboard/csrf'
const SAFE_METHODS = new Set(['get', 'head', 'options'])
const registeredWindowCsrfKeys = new Set()

let refreshPromise = null

/**
 * Registers a window CSRF state object key (`window[key]`) so token rotations sync dynamically
 * without hardcoding module-specific identifiers inside the core shell.
 *
 * @param {string} key Global window property name
 * @returns {void}
 */
export function registerWindowCsrfKey(key) {
  if (typeof key === 'string' && key.trim() !== '') {
    registeredWindowCsrfKeys.add(key.trim())
  }
}

/**
 * Submits a same-origin full-page POST form carrying the active CI4 CSRF token.
 * Used for browser-reloading actions such as engine and language switching.
 *
 * @param {string} actionUrl Target internal route URL
 * @returns {void}
 */
export function submitPostNavigation(actionUrl) {
  if (typeof document === 'undefined' || !actionUrl || !isSameOriginUrl(actionUrl)) {
    return
  }
  const token = readCsrfTokenFromDom()
  const fieldName = String((typeof window !== 'undefined' && window.__SITE_SETTINGS__?.csrfTokenName) || 'csrf_test_name')
  const form = document.createElement('form')
  form.method = 'POST'
  form.action = actionUrl
  if (token) {
    const input = document.createElement('input')
    input.type = 'hidden'
    input.name = fieldName
    input.value = token
    form.appendChild(input)
  }
  document.body.appendChild(form)
  form.submit()
}

/**
 * Checks whether a request URL resolves to the current browser origin.
 *
 * @param {string|URL|undefined} rawUrl Target URL or relative path
 * @param {string} [baseUrl=''] Optional Axios baseURL
 * @returns {boolean} True when target origin matches `window.location.origin`
 */
function isSameOriginUrl(rawUrl, baseUrl = '') {
  if (typeof window === 'undefined') {
    return true
  }
  if (!rawUrl) {
    return true
  }
  try {
    const base = baseUrl ? new URL(baseUrl, window.location.origin).href : window.location.origin
    const resolved = new URL(String(rawUrl), base)
    return (resolved.protocol === 'http:' || resolved.protocol === 'https:') && resolved.origin === window.location.origin
  } catch {
    return false
  }
}

/**
 * Reads the active CI4 CSRF hash from `<meta name="X-CSRF-TOKEN">` or window cache.
 *
 * @returns {string} Active CSRF token hash or empty string
 */
export function readCsrfTokenFromDom() {
  if (typeof document === 'undefined') {
    return ''
  }
  const meta = document.querySelector(`meta[name="${CSRF_HEADER_NAME}"]`)
  if (meta && meta.getAttribute('content')) {
    return meta.getAttribute('content')
  }
  if (typeof window !== 'undefined') {
    if (window.csrfHash) {
      return String(window.csrfHash)
    }
    for (const winKey of registeredWindowCsrfKeys) {
      if (window[winKey]?.hash) {
        return String(window[winKey].hash)
      }
    }
  }
  return ''
}

/**
 * Persists a rotated CSRF token hash into `<meta name="X-CSRF-TOKEN">` and window globals.
 *
 * @param {string} hash Rotated CSRF hash
 * @returns {void}
 */
export function writeCsrfTokenToDom(hash) {
  if (!hash || typeof document === 'undefined') {
    return
  }
  const clean = String(hash)
  const meta = document.querySelector(`meta[name="${CSRF_HEADER_NAME}"]`)
  if (meta) {
    meta.setAttribute('content', clean)
  }
  if (typeof window !== 'undefined') {
    window.csrfHash = clean
    for (const winKey of registeredWindowCsrfKeys) {
      if (window[winKey] && typeof window[winKey] === 'object') {
        window[winKey].hash = clean
      }
    }
  }
}

/**
 * Returns true when an HTTP 403 JSON payload represents an application RBAC, lock, or validation denial
 * rather than a CodeIgniter CSRF verification failure (preventing duplicate POST replays).
 *
 * @param {unknown} data Parsed JSON response body
 * @returns {boolean} True when CSRF retry must be skipped
 */
export function isBusinessOrPermission403(data) {
  if (!data || typeof data !== 'object') {
    return false
  }
  const hasAppDenial =
    data.success === false ||
    data.status === 'error' ||
    Boolean(data.permissionDenied) ||
    Boolean(data.conflict)
  if (!hasAppDenial) {
    return false
  }
  const rawMessage = String(data.message || data.error || data.type || '')
  return !/csrf|disallowed|securityexception/i.test(rawMessage)
}

/**
 * Updates CSRF hidden token values inside `FormData` or `URLSearchParams` payloads before 403 retries
 * because CodeIgniter `Security::getPostedToken()` inspects `$_POST` before `X-CSRF-TOKEN`.
 *
 * @param {unknown} body Request payload body
 * @param {string} freshToken Newly issued CSRF hash
 * @param {string} [tokenNameOverride=''] Optional explicit CSRF field name
 * @returns {void}
 */
export function updateRequestBodyCsrfToken(body, freshToken, tokenNameOverride = '') {
  if (!body || !freshToken) {
    return
  }
  const tokenName = String(
    tokenNameOverride ||
      (typeof window !== 'undefined' && window.__SITE_SETTINGS__?.csrfTokenName) ||
      'csrf_test_name'
  )
  if (typeof FormData !== 'undefined' && body instanceof FormData) {
    if (body.has(tokenName)) {
      body.set(tokenName, String(freshToken))
    }
    return
  }
  if (typeof URLSearchParams !== 'undefined' && body instanceof URLSearchParams) {
    if (body.has(tokenName)) {
      body.set(tokenName, String(freshToken))
    }
  }
}

/**
 * Fetches a fresh CSRF hash once (deduplicating concurrent 403 retries) and updates the DOM.
 * Returns an empty string when refresh fails or redirects to login, preventing stale-token retries.
 *
 * @returns {Promise<string>} Fresh CSRF hash or empty string on failure
 */
export async function refreshCsrfToken() {
  if (refreshPromise) {
    return refreshPromise
  }
  const previousToken = readCsrfTokenFromDom()
  refreshPromise = (async () => {
    try {
      const fetchImpl = (typeof window !== 'undefined' && window.__rawFetch) ? window.__rawFetch : window.fetch
      const res = await fetchImpl(CSRF_REFRESH_ENDPOINT, {
        method: 'GET',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          Accept: 'application/json'
        },
        credentials: 'same-origin'
      })
      if (!res.ok || res.redirected) {
        return ''
      }
      const data = await res.json().catch(() => null)
      const nextHash = data?.csrfHash || data?.hash || data?.csrf?.hash || ''
      if (nextHash && String(nextHash) !== previousToken) {
        writeCsrfTokenToDom(String(nextHash))
        return String(nextHash)
      }
      if (nextHash && String(nextHash) === previousToken && previousToken !== '') {
        return ''
      }
    } catch {
      return ''
    } finally {
      refreshPromise = null
    }
    return ''
  })()
  return refreshPromise
}

/**
 * Installs global same-origin CSRF interceptors for both Axios and `window.fetch`.
 *
 * @returns {void}
 */
export function setupGlobalCsrf() {
  if (typeof window === 'undefined' || window.__globalCsrfInitialized) {
    return
  }
  window.__globalCsrfInitialized = true

  // 1. Configure global Axios same-origin CSRF & XHR interceptors
  axios.interceptors.request.use((config) => {
    if (!isSameOriginUrl(config.url, config.baseURL)) {
      return config
    }
    const method = String(config.method || 'get').toLowerCase()
    config.headers = config.headers || {}
    if (!config.headers['X-Requested-With']) {
      config.headers['X-Requested-With'] = 'XMLHttpRequest'
    }
    if (!SAFE_METHODS.has(method)) {
      const token = readCsrfTokenFromDom()
      if (token) {
        config.headers[CSRF_HEADER_NAME] = token
      }
    }
    return config
  })

  axios.interceptors.response.use(
    (response) => {
      if (isSameOriginUrl(response?.config?.url, response?.config?.baseURL)) {
        const headerToken = response?.headers?.['x-csrf-token']
        const bodyToken =
          response?.data?.csrfHash ||
          response?.data?.csrf_hash ||
          response?.data?.csrf?.hash
        if (bodyToken || headerToken) {
          writeCsrfTokenToDom(bodyToken || headerToken)
        }
      }
      return response
    },
    async (error) => {
      const status = error?.response?.status
      const originalConfig = error?.config
      if (
        status === 403 &&
        originalConfig &&
        !originalConfig.__csrfRetried &&
        !isBusinessOrPermission403(error?.response?.data) &&
        isSameOriginUrl(originalConfig.url, originalConfig.baseURL) &&
        !SAFE_METHODS.has(String(originalConfig.method || 'get').toLowerCase())
      ) {
        originalConfig.__csrfRetried = true
        const freshToken = await refreshCsrfToken()
        if (freshToken) {
          originalConfig.headers = originalConfig.headers || {}
          originalConfig.headers[CSRF_HEADER_NAME] = freshToken
          updateRequestBodyCsrfToken(originalConfig.data, freshToken)
          return axios.request(originalConfig)
        }
      }
      return Promise.reject(error)
    }
  )

  // 2. Wrap window.fetch for modules using native fetch()
  const rawFetch = window.fetch.bind(window)
  window.__rawFetch = rawFetch

  window.fetch = async (input, init = {}) => {
    const rawUrl = typeof input === 'string' || input instanceof URL ? String(input) : (input?.url || '')
    if (!isSameOriginUrl(rawUrl)) {
      return rawFetch(input, init)
    }

    const method = String(init?.method || (typeof input === 'object' && input?.method) || 'GET').toLowerCase()
    const isUnsafe = !SAFE_METHODS.has(method)

    /**
     * Builds outgoing fetch request headers with XHR marker and CSRF token when mutating.
     *
     * @param {string} [tokenOverride=''] Optional rotated CSRF token override
     * @returns {Headers} Prepared request headers
     */
    const buildHeaders = (tokenOverride = '') => {
      const headers = new Headers(init?.headers || (typeof input === 'object' ? input?.headers : undefined) || {})
      if (!headers.has('X-Requested-With')) {
        headers.set('X-Requested-With', 'XMLHttpRequest')
      }
      if (isUnsafe) {
        const token = tokenOverride || readCsrfTokenFromDom()
        if (token && !headers.has(CSRF_HEADER_NAME)) {
          headers.set(CSRF_HEADER_NAME, token)
        } else if (tokenOverride) {
          headers.set(CSRF_HEADER_NAME, tokenOverride)
        }
      }
      return headers
    }

    const firstInit = {
      ...init,
      headers: buildHeaders()
    }

    let response = await rawFetch(input, firstInit)

    const headerToken = response.headers?.get?.('X-CSRF-TOKEN') || response.headers?.get?.('x-csrf-token')
    if (headerToken) {
      writeCsrfTokenToDom(headerToken)
    }

    if (response.status === 403 && isUnsafe && !init?.__csrfRetried) {
      const errJson = await response.clone().json().catch(() => null)
      if (!isBusinessOrPermission403(errJson)) {
        const freshToken = await refreshCsrfToken()
        if (freshToken) {
          updateRequestBodyCsrfToken(init?.body, freshToken)
          response = await rawFetch(input, {
            ...init,
            __csrfRetried: true,
            headers: buildHeaders(freshToken)
          })
          const retryHeaderToken = response.headers?.get?.('X-CSRF-TOKEN') || response.headers?.get?.('x-csrf-token')
          if (retryHeaderToken) {
            writeCsrfTokenToDom(retryHeaderToken)
          }
        }
      }
    }

    return response
  }
}
