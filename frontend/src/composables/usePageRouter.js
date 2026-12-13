import { ref } from 'vue'
import { normalizeAppPathname, withAppBasePath } from '@/utils/globalCsrf'

/**
 * Core Shell Page Resolver & MPA Navigation Helper
 *
 * 100% Module-Agnostic & Server-Driven (.htaccess / CI4 MPA Architecture):
 * - Zero hardcoded module names, URLs, or module-specific caches in the shell.
 * - Server (`content.php`) is the Single Source of Truth via `window.vueModule`,
 *   `window.vuePage`, and optional `window.vueComponent`.
 * - Page navigation goes cleanly through native browser / `.htaccess` / PHP routing (MPA).
 */

const memoryStore = new Map()

export const appMemoryCache = {
  /**
   * Reads a cached value by key from the in-memory page store.
   *
   * @param {string} key Cache key
   * @returns {unknown} Cached value or undefined
   */
  get(key) {
    return memoryStore.get(String(key))
  },

  /**
   * Stores a value by key in the in-memory page store.
   *
   * @param {string} key Cache key
   * @param {unknown} val Value to store
   * @returns {typeof appMemoryCache} Store instance
   */
  set(key, val) {
    memoryStore.set(String(key), val)
    return this
  }
}

/**
 * Generic URL segment resolver (Zero hardcoded module names).
 * Maps `/module` -> `{ mod: 'module', pg: 'list', id: 0 }`,
 * `/module/edit/5` -> `{ mod: 'module', pg: 'edit', id: 5 }`,
 * `/module/subpage` -> `{ mod: 'modulesubpage', pg: 'subpage', id: 0 }`.
 *
 * @param {string} [pathname]
 * @returns {{ mod: string, pg: string, id: number }}
 */
export function resolveModuleAndPageFromUrl(pathname = window.location.pathname) {
  const normalized = normalizeAppPathname(pathname || '/')
  const cleanPath = (normalized || '/').toLowerCase().replace(/^\/+|\/+$/g, '')
  if (!cleanPath || cleanPath === 'dashboard') {
    return { mod: 'dashboard', pg: 'list', id: 0 }
  }

  const segments = cleanPath.split('/').filter(Boolean)
  const first = segments[0] || 'dashboard'
  const second = segments[1] || 'list'
  const third = segments[2] || ''

  let id = 0
  if (/^\d+$/.test(third)) {
    id = Number(third)
  } else if (/^\d+$/.test(second)) {
    id = Number(second)
  }

  const standardActions = new Set(['list', 'add', 'edit', 'show', 'preview'])
  if (standardActions.has(second)) {
    return { mod: first, pg: second, id }
  }

  if (/^\d+$/.test(second)) {
    return { mod: first, pg: 'show', id }
  }

  return { mod: `${first}${second}`, pg: second, id }
}

const initialRoute = resolveModuleAndPageFromUrl(window.location.pathname)
if (window.vueModule) {
  initialRoute.mod = window.vueModule
}
if (window.vuePage) {
  initialRoute.pg = window.vuePage
}
if (window.itemId) {
  initialRoute.id = Number(window.itemId)
}

const currentPath = ref(window.location.pathname)
const currentQuery = ref(window.location.search)
const currentModule = ref(initialRoute.mod)
const currentPage = ref(initialRoute.pg)
const currentComponent = ref(window.vueComponent ? String(window.vueComponent) : '')
const routeKey = ref(0)
let popstateBound = false

/**
 * Navigates to the target URL via clean MPA browser navigation (.htaccess -> CI4).
 *
 * @param {string} rawUrl
 * @param {{ replace?: boolean }} [options]
 * @returns {Promise<void>}
 */
export async function navigateTo(rawUrl, { replace = false } = {}) {
  if (!rawUrl) {
    return
  }
  let targetUrl
  try {
    const candidate = String(rawUrl).startsWith('/') && !String(rawUrl).startsWith('//')
      ? withAppBasePath(String(rawUrl))
      : String(rawUrl)
    targetUrl = new URL(candidate, window.location.origin)
  } catch {
    return
  }

  if (!['http:', 'https:'].includes(targetUrl.protocol) || targetUrl.origin !== window.location.origin) {
    return
  }

  if (replace) {
    window.location.replace(targetUrl.href)
  } else {
    window.location.href = targetUrl.href
  }
}

/**
 * Synchronizes reactive pathname/query refs on browser history `popstate` events.
 *
 * @returns {void}
 */
function handlePopState() {
  if (typeof window === 'undefined') {
    return
  }
  currentPath.value = window.location.pathname
  currentQuery.value = window.location.search
}

/**
 * Initializes the MPA page router hook and registers a singleton browser `popstate` listener.
 *
 * @returns {void}
 */
export function initPageRouter() {
  if (typeof window !== 'undefined' && !popstateBound) {
    popstateBound = true
    window.addEventListener('popstate', handlePopState)
  }
}

/**
 * Returns reactive server-hydrated route state and MPA navigation helpers.
 *
 * @returns {{
 *   currentPath: import('vue').Ref<string>,
 *   currentQuery: import('vue').Ref<string>,
 *   currentModule: import('vue').Ref<string>,
 *   currentPage: import('vue').Ref<string>,
 *   currentComponent: import('vue').Ref<string>,
 *   routeKey: import('vue').Ref<number>,
 *   navigateTo: typeof navigateTo,
 *   appMemoryCache: typeof appMemoryCache
 * }}
 */
export function usePageRouter() {
  return {
    currentPath,
    currentQuery,
    currentModule,
    currentPage,
    currentComponent,
    routeKey,
    navigateTo,
    appMemoryCache
  }
}
