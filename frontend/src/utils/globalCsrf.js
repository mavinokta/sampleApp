/**
 * globalCsrf.js — Global CSRF & XMLHttpRequest Interceptor for Axios & window.fetch
 *
 * Ensures that every POST/PUT/PATCH/DELETE request across all Vue 3 SPA modules
 * automatically sends CodeIgniter 4's official `X-CSRF-TOKEN` header (from `<meta name="X-CSRF-TOKEN">`)
 * and `X-Requested-With: XMLHttpRequest`, and transparently refreshes/retries once on HTTP 403.
 */
import axios from 'axios'

const CSRF_REFRESH_ENDPOINT = '/dashboard/csrf'
const SAFE_METHODS = new Set(['get', 'head', 'options'])
const registeredWindowCsrfKeys = new Set()

let refreshPromise = null

/**
 * Resolves the active CodeIgniter 4 CSRF HTTP header name from `window.__SITE_SETTINGS__`.
 *
 * @returns {string} Active CSRF header name
 */
export function getCsrfHeaderName() {
  const configured = typeof window !== 'undefined' ? window.__SITE_SETTINGS__?.csrfHeaderName : ''
  return String(configured || 'X-CSRF-TOKEN')
}

/**
 * Resolves the active CodeIgniter 4 CSRF form/body field name from `window.__SITE_SETTINGS__`.
 *
 * @returns {string} Active CSRF token field name
 */
export function getCsrfTokenName() {
  const configured = typeof window !== 'undefined' ? window.__SITE_SETTINGS__?.csrfTokenName : ''
  return String(configured || 'csrf_test_name')
}

/**
 * Resolves the normalized CodeIgniter 4 `Config\App::$baseURL` subfolder prefix (`''` or `'/subfolder'`).
 *
 * @returns {string} Leading-slash base path without trailing slash, or empty string at domain root
 */
export function getAppBasePath() {
  const raw = typeof window !== 'undefined' ? String(window.__SITE_SETTINGS__?.basePath || '').trim() : ''
  if (!raw || raw === '/') {
    return ''
  }
  const clean = '/' + raw.replace(/^\/+|\/+$/g, '')
  return clean === '/' ? '' : clean
}

/**
 * Prefixes an internal root-relative application route with `getAppBasePath()` when deployed in a subfolder.
 *
 * @param {string} rawPath Internal route path starting with `/`
 * @returns {string} Subfolder-aware internal path
 */
export function withAppBasePath(rawPath) {
  const path = String(rawPath || '').trim()
  if (!path || !path.startsWith('/') || path.startsWith('//')) {
    return path
  }
  const basePath = getAppBasePath()
  if (!basePath) {
    return path
  }
  if (path === basePath || path.startsWith(`${basePath}/`) || path.startsWith(`${basePath}?`)) {
    return path
  }
  return path === '/' ? `${basePath}/` : `${basePath}${path}`
}

/**
 * Normalizes a browser pathname by stripping any configured subfolder `basePath` and `/index.php` prefix.
 *
 * @param {string|null|undefined} rawPathname Raw URL pathname
 * @returns {string} Normalized pathname starting with `/`
 */
export function normalizeAppPathname(rawPathname) {
  let raw = String(rawPathname || '').trim()
  if (!raw) {
    return '/'
  }
  const basePath = getAppBasePath()
  if (basePath && (raw === basePath || raw.startsWith(`${basePath}/`))) {
    raw = raw.slice(basePath.length) || '/'
  }
  const stripped = raw.replace(/^\/index\.php(?=\/|$)/i, '')
  return stripped === '' ? '/' : stripped
}

/**
 * Resolves a redirect target safely, permitting only same-origin `http(s):` URLs.
 *
 * @param {string|null|undefined} rawUrl Candidate redirect URL
 * @param {string} [fallback='/login'] Fallback URL when target is external or invalid
 * @returns {string} Validated same-origin URL or fallback
 */
export function resolveSafeSameOriginRedirect(rawUrl, fallback = '/login') {
  const resolvedFallback = withAppBasePath(fallback)
  if (typeof window === 'undefined' || !window.location) {
    return resolvedFallback
  }
  const clean = String(rawUrl || '').trim()
  if (!clean) {
    return resolvedFallback
  }
  try {
    const candidate = clean.startsWith('/') && !clean.startsWith('//') ? withAppBasePath(clean) : clean
    const resolved = new URL(candidate, window.location.origin)
    if ((resolved.protocol === 'http:' || resolved.protocol === 'https:') && resolved.origin === window.location.origin) {
      return resolved.href
    }
  } catch {
    return resolvedFallback
  }
  return resolvedFallback
}

/**
 * Checks whether a URL pathname points to Shield login or pending-action screens.
 *
 * @param {string|null|undefined} rawUrl Candidate URL
 * @returns {boolean} True when URL targets `/login` or `/auth/a/`
 */
function isAuthRedirectUrl(rawUrl) {
  const clean = String(rawUrl || '').trim()
  if (!clean || typeof window === 'undefined' || !window.location) {
    return false
  }
  try {
    const pathname = normalizeAppPathname(new URL(clean, window.location.origin).pathname)
    return (
      pathname === '/login' ||
      pathname.startsWith('/login/') ||
      pathname === '/register' ||
      pathname.startsWith('/auth/a/')
    )
  } catch {
    return false
  }
}

/**
 * Reads an HTTP header value case-insensitively from either a `Headers` instance or plain object.
 *
 * @param {Headers|Record<string, any>|undefined|null} headers Response headers
 * @param {string} headerName Target header name
 * @returns {string} Header value or empty string
 */
function readHeaderCaseInsensitive(headers, headerName) {
  if (!headers) {
    return ''
  }
  const target = String(headerName || 'X-CSRF-TOKEN')
  if (typeof headers.get === 'function') {
    return headers.get(target) || headers.get('X-CSRF-TOKEN') || headers.get('x-csrf-token') || ''
  }
  return headers[target] || headers[target.toLowerCase()] || headers['X-CSRF-TOKEN'] || headers['x-csrf-token'] || ''
}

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
  const resolvedAction = withAppBasePath(actionUrl)
  if (typeof document === 'undefined' || !resolvedAction || !isSameOriginUrl(resolvedAction)) {
    return
  }
  const token = readCsrfTokenFromDom()
  const fieldName = getCsrfTokenName()
  const form = document.createElement('form')
  form.method = 'POST'
  form.action = resolvedAction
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
export function isSameOriginUrl(rawUrl, baseUrl = '') {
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
  const headerName = getCsrfHeaderName()
  const meta = document.querySelector(`meta[name="${headerName}"]`) || document.querySelector('meta[name="X-CSRF-TOKEN"]')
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
 * Synchronizes hidden `<input name="{csrfTokenName}">` fields inside mounted DOM forms
 * so hybrid HTML forms never submit a stale `$_POST` token ahead of `X-CSRF-TOKEN`.
 *
 * @param {string} hash Rotated CSRF hash
 * @param {string} [tokenNameOverride=''] Optional explicit CSRF field name
 * @returns {void}
 */
export function syncCsrfForms(hash, tokenNameOverride = '') {
  if (!hash || typeof document === 'undefined') {
    return
  }
  const clean = String(hash)
  const fieldName = String(tokenNameOverride || getCsrfTokenName())
  if (!/^[A-Za-z0-9_-]+$/.test(fieldName)) {
    return
  }
  document.querySelectorAll(`input[name="${fieldName}"]`).forEach((inp) => {
    inp.value = clean
  })
}

/**
 * Persists a rotated CSRF token hash into `<meta>`, mounted `<form>` hidden inputs, and window globals.
 *
 * @param {string} hash Rotated CSRF hash
 * @returns {void}
 */
export function writeCsrfTokenToDom(hash) {
  if (!hash || typeof document === 'undefined') {
    return
  }
  const clean = String(hash)
  const headerName = getCsrfHeaderName()
  const meta = document.querySelector(`meta[name="${headerName}"]`) || document.querySelector('meta[name="X-CSRF-TOKEN"]')
  if (meta) {
    meta.setAttribute('content', clean)
  }
  syncCsrfForms(clean)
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
 * Reads an exact HTTP header value case-insensitively without falling back to unrelated headers.
 *
 * @param {Headers|Record<string, any>|undefined|null} headers Response headers
 * @param {string} targetName Exact header name to read
 * @returns {string} Header value or empty string
 */
function readExactHeaderCaseInsensitive(headers, targetName) {
  if (!headers || !targetName) {
    return ''
  }
  const exact = String(targetName)
  const lower = exact.toLowerCase()
  if (typeof headers.get === 'function') {
    return String(headers.get(exact) || headers.get(lower) || '').trim()
  }
  return String(headers[exact] || headers[lower] || '').trim()
}

/**
 * Returns true ONLY when an HTTP 403 response carries a verified server-issued CSRF rejection signal
 * (`X-CSRF-Rejected: 1`, `error_code: CSRF_MISMATCH`, `csrfRejected: true`, or CI4 `SecurityException` type).
 * Prevents mutating POST/PUT/PATCH/DELETE auto-replays on WAF/proxy HTML 403s, RBAC denials, or business 403s.
 *
 * @param {unknown} data Parsed JSON response body
 * @param {Headers|Record<string, any>|undefined|null} [headers=null] Response headers
 * @returns {boolean} True when single-attempt CSRF refresh & retry is permitted
 */
export function isCsrfMismatch403(data, headers = null) {
  if (data && typeof data === 'object' && (data.error_code === 'FORBIDDEN' || data.code === 'FORBIDDEN')) {
    return false
  }
  if (readExactHeaderCaseInsensitive(headers, 'X-CSRF-Rejected') === '1') {
    return true
  }
  if (!data || typeof data !== 'object') {
    return false
  }
  if (data.error_code === 'CSRF_MISMATCH' || data.csrfRejected === true) {
    return true
  }
  return String(data.type || '') === 'CodeIgniter\\Security\\Exceptions\\SecurityException'
}

/**
 * Returns true when an HTTP 403 JSON payload represents an application RBAC, lock, or validation denial
 * rather than a verified CodeIgniter CSRF rejection.
 *
 * @param {unknown} data Parsed JSON response body
 * @param {Headers|Record<string, any>|undefined|null} [headers=null] Response headers
 * @returns {boolean} True when CSRF retry must be skipped
 */
export function isBusinessOrPermission403(data, headers = null) {
  return !isCsrfMismatch403(data, headers)
}

/**
 * Updates CSRF hidden token values inside `FormData`, `URLSearchParams`, plain objects, or serialized
 * string payloads before 403 retries because CodeIgniter `Security::getPostedToken()` inspects `$_POST`
 * before `X-CSRF-TOKEN`.
 *
 * @param {unknown} body Request payload body
 * @param {string} freshToken Newly issued CSRF hash
 * @param {string} [tokenNameOverride=''] Optional explicit CSRF field name
 * @returns {unknown} Updated request payload body
 */
export function updateRequestBodyCsrfToken(body, freshToken, tokenNameOverride = '') {
  if (!body || !freshToken) {
    return body
  }
  const cleanToken = String(freshToken)
  const tokenName = String(tokenNameOverride || getCsrfTokenName())
  if (typeof FormData !== 'undefined' && body instanceof FormData) {
    if (body.has(tokenName)) {
      body.set(tokenName, cleanToken)
    }
    return body
  }
  if (typeof URLSearchParams !== 'undefined' && body instanceof URLSearchParams) {
    if (body.has(tokenName)) {
      body.set(tokenName, cleanToken)
    }
    return body
  }
  if (typeof body === 'string') {
    const trimmed = body.trim()
    if (trimmed.startsWith('{') && trimmed.endsWith('}')) {
      try {
        const parsed = JSON.parse(body)
        if (parsed && typeof parsed === 'object' && !Array.isArray(parsed) && Object.hasOwn(parsed, tokenName)) {
          parsed[tokenName] = cleanToken
          return JSON.stringify(parsed)
        }
      } catch {
        return body
      }
      return body
    }
    if (body.includes(`${encodeURIComponent(tokenName)}=`) || body.includes(`${tokenName}=`)) {
      const params = new URLSearchParams(body)
      if (params.has(tokenName)) {
        params.set(tokenName, cleanToken)
        return params.toString()
      }
    }
    return body
  }
  if (
    typeof body === 'object' &&
    !Array.isArray(body) &&
    (typeof Blob === 'undefined' || !(body instanceof Blob)) &&
    (typeof ArrayBuffer === 'undefined' || (!(body instanceof ArrayBuffer) && !ArrayBuffer.isView(body)))
  ) {
    if (Object.hasOwn(body, tokenName)) {
      body[tokenName] = cleanToken
    }
  }
  return body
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
      const res = await fetchImpl(withAppBasePath(CSRF_REFRESH_ENDPOINT), {
        method: 'GET',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          Accept: 'application/json'
        },
        credentials: 'same-origin'
      })
      if (res.status === 401 || (res.redirected && isAuthRedirectUrl(res.url))) {
        if (typeof window !== 'undefined' && window.location) {
          window.location.assign(resolveSafeSameOriginRedirect(res.url, '/login'))
        }
        return ''
      }
      if (!res.ok || res.redirected) {
        return ''
      }
      const data = await res.json().catch(() => null)
      const nextHash = data?.csrfToken || data?.csrfHash || data?.hash || data?.csrf?.hash || ''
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
    if (!config.baseURL && typeof config.url === 'string' && config.url.startsWith('/') && !config.url.startsWith('//')) {
      config.url = withAppBasePath(config.url)
    }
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
        config.headers[getCsrfHeaderName()] = token
      }
    }
    return config
  })

  axios.interceptors.response.use(
    (response) => {
      if (isSameOriginUrl(response?.config?.url, response?.config?.baseURL)) {
        const headerToken = readHeaderCaseInsensitive(response?.headers, getCsrfHeaderName())
        const contentType = String(response?.headers?.['content-type'] || '').toLowerCase()
        const isHtml = contentType.includes('text/html') || (typeof response?.data === 'string' && response.data.includes('<html'))
        const respUrl = String(response?.request?.responseURL || response?.headers?.['x-redirect-url'] || '').trim()
        if (isHtml && isAuthRedirectUrl(respUrl)) {
          if (typeof window !== 'undefined' && window.location) {
            window.location.assign(resolveSafeSameOriginRedirect(respUrl, '/login'))
          }
          return Promise.reject(new Error('Authentication required'))
        }
        const bodyToken =
          response?.data?.csrfToken ||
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
      const sameOrigin = originalConfig ? isSameOriginUrl(originalConfig.url, originalConfig.baseURL) : false
      const respUrl = String(error?.response?.request?.responseURL || '').trim()
      if (sameOrigin && (status === 401 || isAuthRedirectUrl(respUrl))) {
        if (typeof window !== 'undefined' && window.location) {
          const bodyRedirect = typeof error?.response?.data?.redirect === 'string' ? error.response.data.redirect : ''
          window.location.assign(resolveSafeSameOriginRedirect(bodyRedirect || respUrl, '/login'))
        }
        return Promise.reject(error)
      }
      if (
        status === 403 &&
        originalConfig &&
        !originalConfig.__csrfRetried &&
        isCsrfMismatch403(error?.response?.data, error?.response?.headers) &&
        sameOrigin &&
        !SAFE_METHODS.has(String(originalConfig.method || 'get').toLowerCase())
      ) {
        originalConfig.__csrfRetried = true
        const freshToken = await refreshCsrfToken()
        if (freshToken) {
          originalConfig.headers = originalConfig.headers || {}
          originalConfig.headers[getCsrfHeaderName()] = freshToken
          originalConfig.data = updateRequestBodyCsrfToken(originalConfig.data, freshToken)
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
    let resolvedInput = input
    if (typeof input === 'string' && input.startsWith('/') && !input.startsWith('//')) {
      resolvedInput = withAppBasePath(input)
    }
    const rawUrl = typeof resolvedInput === 'string' || resolvedInput instanceof URL ? String(resolvedInput) : (resolvedInput?.url || '')
    if (!isSameOriginUrl(rawUrl)) {
      return rawFetch(resolvedInput, init)
    }

    const method = String(init?.method || (typeof resolvedInput === 'object' && resolvedInput?.method) || 'GET').toLowerCase()
    const isUnsafe = !SAFE_METHODS.has(method)

    /**
     * Builds outgoing fetch request headers with XHR marker and CSRF token when mutating.
     *
     * @param {string} [tokenOverride=''] Optional rotated CSRF token override
     * @returns {Headers} Prepared request headers
     */
    const buildHeaders = (tokenOverride = '') => {
      const headers = new Headers(init?.headers || (typeof resolvedInput === 'object' ? resolvedInput?.headers : undefined) || {})
      if (!headers.has('X-Requested-With')) {
        headers.set('X-Requested-With', 'XMLHttpRequest')
      }
      if (isUnsafe) {
        const csrfHeader = getCsrfHeaderName()
        const token = tokenOverride || readCsrfTokenFromDom()
        if (token && !headers.has(csrfHeader)) {
          headers.set(csrfHeader, token)
        } else if (tokenOverride) {
          headers.set(csrfHeader, tokenOverride)
        }
      }
      return headers
    }

    const firstInit = {
      ...init,
      headers: buildHeaders()
    }

    let response = await rawFetch(resolvedInput, firstInit)

    const headerToken = readHeaderCaseInsensitive(response.headers, getCsrfHeaderName())
    if (headerToken) {
      writeCsrfTokenToDom(headerToken)
    }

    if (response.status === 401 || (response.redirected && isAuthRedirectUrl(response.url))) {
      const errJson = await response.clone().json().catch(() => null)
      const bodyRedirect = typeof errJson?.redirect === 'string' ? errJson.redirect : ''
      window.location.assign(resolveSafeSameOriginRedirect(bodyRedirect || response.url, '/login'))
      return response
    }

    if (response.status === 403 && isUnsafe && !init?.__csrfRetried) {
      const errJson = await response.clone().json().catch(() => null)
      if (isCsrfMismatch403(errJson, response.headers)) {
        const freshToken = await refreshCsrfToken()
        if (freshToken) {
          const nextBody = updateRequestBodyCsrfToken(init?.body, freshToken)
          response = await rawFetch(resolvedInput, {
            ...init,
            body: nextBody,
            __csrfRetried: true,
            headers: buildHeaders(freshToken)
          })
          const retryHeaderToken = readHeaderCaseInsensitive(response.headers, getCsrfHeaderName())
          if (retryHeaderToken) {
            writeCsrfTokenToDom(retryHeaderToken)
          }
        }
      }
    }

    return response
  }
}
