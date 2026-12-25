<script setup>
/**
 * ZeroBuildHtmlFallback.vue (Hybrid HTML Fallback Host for Vue 3 Mode)
 *
 * Fetches or receives server-rendered HTML+Alpine module content inside the Vue 3 shell
 * when a module view or dynamic AddTab has not yet provided a compiled Vue 3 SFC,
 * lazily loading Alpine.js once on demand so interactive widgets remain functional.
 */
import { ref, watch, onMounted, onUnmounted, nextTick } from 'vue'
import httpClient, { isRequestCancel } from '@/utils/httpClient'
import { resolveSafeSameOriginRedirect } from '@/utils/globalCsrf'
import { useI18n } from '@/composables/useI18n'

const { t } = useI18n()

const props = defineProps({
  viewName: {
    type: String,
    default: ''
  },
  html: {
    type: String,
    default: ''
  }
})

const containerRef = ref(null)
const loading = ref(true)
const fallbackError = ref(false)

let activeFetchController = null
let mountSeq = 0
let isUnmounted = false

/**
 * Destroys an active Alpine.js component tree on the container before replacing DOM or unmounting.
 *
 * @returns {void}
 */
function destroyContainerAlpineTree() {
  if (containerRef.value && typeof window !== 'undefined' && window.Alpine && typeof window.Alpine.destroyTree === 'function') {
    try {
      window.Alpine.destroyTree(containerRef.value)
    } catch {
      // Ignore Alpine tree teardown errors on partial nodes
    }
  }
}

/**
 * Lazily loads self-hosted Alpine.js v3 once in Vue 3 mode when hybrid HTML fallback content is mounted.
 *
 * Uses `window.__SITE_SETTINGS__.alpineScriptUrl` (same-origin Vite bundle, zero external CDN) and sets
 * `window.__CI4_DEFER_ALPINE_AUTOSTART__` so `alpine-entry.js` exposes `window.Alpine` without walking
 * the outer Vue `#app` tree before `Alpine.initTree(containerRef.value)` runs.
 *
 * @returns {Promise<void>} Resolves once `window.Alpine` is available or load settles
 */
function ensureAlpineLoaded() {
  if (typeof window === 'undefined') {
    return Promise.resolve()
  }
  if (window.Alpine && typeof window.Alpine.initTree === 'function') {
    return Promise.resolve()
  }
  if (window.__ci4AlpineLoaderPromise) {
    return window.__ci4AlpineLoaderPromise
  }

  window.__CI4_DEFER_ALPINE_AUTOSTART__ = true

  window.__ci4AlpineLoaderPromise = new Promise((resolve) => {
    const existing = document.querySelector('script[data-ci4-alpine-fallback="1"]')
    if (existing) {
      existing.addEventListener('load', () => resolve(), { once: true })
      existing.addEventListener('error', () => {
        window.__ci4AlpineLoaderPromise = null
        resolve()
      }, { once: true })
      setTimeout(resolve, 1500)
      return
    }

    let settled = false
    const finish = (resetOnError = false) => {
      if (settled) {
        return
      }
      settled = true
      if (resetOnError) {
        window.__ci4AlpineLoaderPromise = null
      }
      resolve()
    }

    const alpineUrl = String(window.__SITE_SETTINGS__?.alpineScriptUrl || '').trim()
    if (!alpineUrl) {
      import('alpinejs')
        .then((mod) => {
          window.Alpine = mod?.default || mod
          finish(false)
        })
        .catch(() => finish(true))
      return
    }

    const scriptEl = document.createElement('script')
    scriptEl.type = 'module'
    const activeNonce = getActiveDocumentNonce()
    if (activeNonce) {
      scriptEl.nonce = activeNonce
      scriptEl.setAttribute('nonce', activeNonce)
    }
    scriptEl.src = alpineUrl
    scriptEl.dataset.ci4AlpineFallback = '1'
    scriptEl.onload = () => finish(false)
    scriptEl.onerror = () => finish(true)
    setTimeout(() => finish(false), 5000)
    document.head.appendChild(scriptEl)
  })

  return window.__ci4AlpineLoaderPromise
}

/**
 * Reads the active document CSP nonce from the first nonced script element in the live DOM.
 *
 * @returns {string} Active page nonce, or empty string when CSP nonces are not active
 */
function getActiveDocumentNonce() {
  if (typeof document === 'undefined') {
    return ''
  }
  const nonceSource = document.querySelector('script[nonce]')

  return String(nonceSource?.nonce || nonceSource?.getAttribute('nonce') || '').trim()
}

/**
 * Extracts the server-issued script nonce from an HTTP response CSP header.
 *
 * @param {Record<string, unknown>|undefined} headers Axios response headers map
 * @returns {string} Extracted nonce value, or empty string when absent
 */
function extractNonceFromCspHeaders(headers) {
  if (!headers || typeof headers !== 'object') {
    return ''
  }
  const cspHeader = String(
    headers['content-security-policy'] || headers['content-security-policy-report-only'] || ''
  )
  const match = cspHeader.match(/'nonce-([^']+)'/)

  return match && match[1] ? String(match[1]).trim() : ''
}

/**
 * Parses HTML string, injects markup, registers only nonce-verified inline scripts, and initializes Alpine.js safely.
 *
 * @param {string} rawHtml        Server-rendered HTML or partial fragment markup
 * @param {boolean} allowBodyTag  Allow `doc.body` fallback when mounting pre-rendered fragment HTML
 * @param {string} expectedNonce  Server-issued CSP nonce required on inline scripts when CSP nonces are active
 * @returns {Promise<void>}
 */
async function mountParsedHtml(rawHtml, allowBodyTag = false, expectedNonce = '') {
  const currentSeq = ++mountSeq
  const parser = new DOMParser()
  const doc = parser.parseFromString(rawHtml || '', 'text/html')
  const mainEl = allowBodyTag
    ? (doc.getElementById('ci4-html-main') || doc.querySelector('main') || doc.body)
    : doc.getElementById('ci4-html-main')
  const scriptsEl = doc.getElementById('ci4-html-scripts')

  if (!mainEl) {
    fallbackError.value = true
    loading.value = false
    return
  }

  const activeNonce = getActiveDocumentNonce()
  const trustedNonce = String(expectedNonce || '').trim()

  /**
   * Verifies that a parsed script element carries the server-issued nonce before allowing execution.
   *
   * @param {HTMLScriptElement} scriptEl Parsed script element
   * @returns {boolean} True when the script is trusted for re-execution
   */
  const isTrustedInlineScript = (scriptEl) => {
    if (!scriptEl.textContent) {
      return false
    }
    if (activeNonce === '') {
      return true
    }
    const parsedNonce = String(scriptEl.getAttribute('nonce') || '').trim()

    return trustedNonce !== '' && parsedNonce !== '' && parsedNonce === trustedNonce
  }

  const inlineScripts = []
  mainEl.querySelectorAll('script').forEach((s) => {
    if (isTrustedInlineScript(s)) {
      inlineScripts.push(s.textContent)
    }
    s.remove()
  })

  if (!allowBodyTag) {
    // AdminLayout already renders the global page footer and announcement banners
    mainEl.querySelectorAll(':scope > footer, [data-banners]').forEach((el) => el.remove())
  }

  if (scriptsEl) {
    scriptsEl.querySelectorAll('script').forEach((s) => {
      if (isTrustedInlineScript(s)) {
        inlineScripts.push(s.textContent)
      }
    })
  }

  await ensureAlpineLoaded()
  if (isUnmounted || currentSeq !== mountSeq) {
    return
  }

  loading.value = false
  await nextTick()
  if (isUnmounted || currentSeq !== mountSeq || !containerRef.value) {
    return
  }

  destroyContainerAlpineTree()
  containerRef.value.innerHTML = mainEl.innerHTML

  const deferredAlpineInitCallbacks = []
  const origDocAddEventListener = document.addEventListener.bind(document)
  const alpineReadyNow = Boolean(window.Alpine && typeof window.Alpine.initTree === 'function')
  if (alpineReadyNow) {
    document.addEventListener = (type, listener, options) => {
      if (type === 'alpine:init' && typeof listener === 'function') {
        deferredAlpineInitCallbacks.push(listener)
        return
      }
      return origDocAddEventListener(type, listener, options)
    }
  }

  try {
    inlineScripts.forEach((code) => {
      try {
        const scriptNode = document.createElement('script')
        if (activeNonce) {
          scriptNode.setAttribute('nonce', activeNonce)
        }
        scriptNode.text = code
        containerRef.value.appendChild(scriptNode)
        scriptNode.remove()
      } catch {
        // Ignore isolated inline script error in hybrid fallback
      }
    })
  } finally {
    if (alpineReadyNow) {
      document.addEventListener = origDocAddEventListener
    }
  }

  deferredAlpineInitCallbacks.forEach((cb) => {
    try {
      cb(new CustomEvent('alpine:init'))
    } catch {
      // Ignore isolated alpine:init registration errors
    }
  })

  if (window.Alpine && typeof window.Alpine.initTree === 'function' && containerRef.value) {
    window.Alpine.initTree(containerRef.value)
  }
}

/**
 * Loads server-rendered HTML either from `props.html` fragment or current route via Axios.
 *
 * @returns {Promise<void>}
 */
async function loadHybridHtmlView() {
  loading.value = true
  fallbackError.value = false

  if (props.html && props.html.trim() !== '') {
    try {
      await mountParsedHtml(props.html, true, getActiveDocumentNonce())
    } catch {
      fallbackError.value = true
      loading.value = false
    }
    return
  }

  if (activeFetchController) {
    activeFetchController.abort()
    activeFetchController = null
  }

  const controller = new AbortController()
  activeFetchController = controller
  try {
    const reqUrl = window.location.pathname + window.location.search
    const res = await httpClient.get(reqUrl, {
      headers: {
        Accept: 'text/html',
        'X-Hybrid-Html-Fallback': '1'
      },
      responseType: 'text',
      signal: controller.signal
    })
    const finalUrl = String(res?.request?.responseURL || '')
    if (finalUrl !== '') {
      try {
        const parsedFinal = new URL(finalUrl, window.location.origin)
        const finalPath = parsedFinal.pathname.toLowerCase()
        const curPath = window.location.pathname.toLowerCase()
        if (parsedFinal.origin === window.location.origin && finalPath !== curPath) {
          window.location.replace(parsedFinal.href)
          return
        }
      } catch {
        // Ignore unparseable responseURL
      }
    }
    const responseNonce = extractNonceFromCspHeaders(res?.headers)
    await mountParsedHtml(res.data || '', false, responseNonce)
  } catch (err) {
    if (isRequestCancel(err)) {
      return
    }
    if (err?.response?.status === 401) {
      window.location.replace(resolveSafeSameOriginRedirect(err?.response?.data?.redirect, '/login'))
      return
    }
    fallbackError.value = true
    loading.value = false
  } finally {
    if (activeFetchController === controller) {
      activeFetchController = null
    }
  }
}

watch(
  () => props.html,
  (newHtml) => {
    if (newHtml && newHtml.trim() !== '') {
      loadHybridHtmlView()
    }
  }
)

onMounted(() => {
  isUnmounted = false
  loadHybridHtmlView()
})

onUnmounted(() => {
  isUnmounted = true
  mountSeq += 1
  if (activeFetchController) {
    activeFetchController.abort()
    activeFetchController = null
  }
  destroyContainerAlpineTree()
})
</script>

<template>
  <div class="w-full">
    <div
      v-if="loading"
      class="py-12 flex items-center justify-center text-muted text-xs font-semibold gap-2.5"
    >
      <i class="pi pi-spin pi-spinner text-primary text-base"></i>
      <span>{{ t('App.header.hybrid_loading') }}</span>
    </div>

    <div
      v-else-if="fallbackError"
      class="alert-warning p-6 text-xs font-semibold"
    >
      {{ t('App.header.hybrid_missing') }} ({{ props.viewName }})
    </div>

    <div v-show="!loading && !fallbackError" ref="containerRef" class="w-full"></div>
  </div>
</template>
