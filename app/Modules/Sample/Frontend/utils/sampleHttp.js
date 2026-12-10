/**
 * Sample Module — Official CodeIgniter 4 AJAX & CSRF-Compliant HTTP Client
 *
 * - Attaches `X-Requested-With: XMLHttpRequest` to every request so the server detects `$this->request->isAJAX()`.
 * - Reads `X-CSRF-TOKEN` directly from the official CodeIgniter 4 `<meta name="X-CSRF-TOKEN">` tag (`<?= csrf_meta() ?>`).
 * - Converts plain object payloads to `FormData` so controllers read standard `$this->request->getPost()`.
 */

const DEFAULT_HEADER_NAME = 'X-CSRF-TOKEN'

/**
 * Resolves the configured CSRF HTTP header name.
 *
 * @returns {string} CSRF header name
 */
function getCsrfHeaderName() {
  return window.sampleCsrf?.headerName || DEFAULT_HEADER_NAME
}

/**
 * Resolves the configured CSRF form field name.
 *
 * @returns {string} CSRF token field name
 */
function getCsrfTokenName() {
  return window.sampleCsrf?.tokenName || window.csrfTokenName || window.vueData?.csrfName || 'csrf_test_name'
}

/**
 * Reads the active CSRF hash from DOM meta tag or SSR/window state.
 *
 * @returns {string} Active CSRF token hash
 */
function getCsrfHash() {
  const headerName = getCsrfHeaderName()
  return (
    document.querySelector(`meta[name="${headerName}"]`)?.getAttribute('content') ||
    window.sampleCsrf?.hash ||
    window.csrfHash ||
    window.vueData?.csrfHash ||
    ''
  )
}

/**
 * Synchronizes rotated CSRF token name and hash across DOM meta tags and window state.
 *
 * @param {Record<string, any>|null} data Response payload containing `csrfName` and `csrfHash`
 * @returns {void}
 */
export function syncCsrfToken(data) {
  if (!data) {
    return
  }
  const newName = data.csrfName
  const newHash = data.csrfHash
  if (newName) {
    window.csrfTokenName = newName
    if (window.sampleCsrf && typeof window.sampleCsrf === 'object') {
      window.sampleCsrf.tokenName = newName
    }
  }
  if (newHash) {
    window.csrfHash = newHash
    if (window.sampleCsrf && typeof window.sampleCsrf === 'object') {
      window.sampleCsrf.hash = newHash
    }
    if (window.vueData && typeof window.vueData === 'object') {
      window.vueData.csrfHash = newHash
    }
    const headerName = getCsrfHeaderName()
    const meta = document.querySelector(`meta[name="${headerName}"]`)
    if (meta) {
      meta.setAttribute('content', newHash)
    }
  }
}

/**
 * Executes an AJAX JSON request with CSRF meta injection and safe JSON parsing.
 * Global 403 CSRF token recovery is handled once by `globalCsrf.js` (`window.fetch` interceptor).
 *
 * @param {string} url Request endpoint URL
 * @param {RequestInit & {body?: any}} [options={}] Fetch options
 * @returns {Promise<{ok: boolean, status: number, data: any}>} Normalized JSON HTTP result
 */
export async function sampleFetchJson(url, options = {}) {
  const method = (options.method || 'GET').toUpperCase()
  const headers = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    ...(options.headers || {})
  }

  let body = options.body
  if (method !== 'GET' && method !== 'HEAD') {
    const csrfHeaderName = getCsrfHeaderName()
    const csrfName = getCsrfTokenName()
    const csrfHash = getCsrfHash()
    if (csrfHash) {
      headers[csrfHeaderName] = csrfHash
    }
    if (body && typeof body === 'object' && !(body instanceof FormData)) {
      const formData = new FormData()
      Object.entries(body).forEach(([k, v]) => {
        if (v !== undefined && v !== null) {
          formData.append(k, String(v))
        }
      })
      if (csrfHash) {
        formData.set(csrfName, csrfHash)
      }
      body = formData
    } else if (body instanceof FormData && csrfHash) {
      body.set(csrfName, csrfHash)
    }
  }

  const res = await fetch(url, {
    ...options,
    method,
    headers,
    body
  })

  const headerCsrf = res.headers?.get?.('X-CSRF-TOKEN') || res.headers?.get?.('x-csrf-token')
  if (headerCsrf) {
    syncCsrfToken({ csrfHash: headerCsrf })
  }

  let data = null
  try {
    const rawText = await res.text()
    data = rawText ? JSON.parse(rawText) : {}
  } catch (e) {
    data = {}
  }

  if (data) {
    syncCsrfToken(data)
  }

  return { ok: res.ok, status: res.status, data }
}
