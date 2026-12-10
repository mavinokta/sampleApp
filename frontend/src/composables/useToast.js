import { ref } from 'vue'

/**
 * Global Reactive Toast Notification Composable
 * (`frontend/src/composables/useToast.js`)
 *
 * Provides a shared singleton toast queue across all Vue 3 views,
 * rendered once by `<ToastStack />` inside `AdminLayout.vue`.
 * Supports short-lived `sessionStorage` persistence across MPA page navigations.
 */

const FLASH_STORAGE_KEY = 'ci4_flash_toast'

/** @type {import('vue').Ref<Array<{id: number, type: string, title: string, message: string}>>} */
const toasts = ref([])

/** @type {number} */
let toastIdCounter = 0

/** @type {boolean} */
let flashChecked = false

/**
 * Returns the TailwindAdmin card border/surface class for a floating toast notification.
 *
 * @param {string} type Notification type (`success` | `warning` | `error` | `info`)
 * @returns {string}
 */
export function toastCardClass(type) {
  const borderMap = {
    success: 'border-success/30',
    warning: 'border-warning/30',
    error: 'border-error/30'
  }
  const border = borderMap[type] || 'border-primary/30'
  return `${border} bg-white/95 dark:bg-dark/95 text-ld pointer-events-auto p-4 rounded-md border shadow-xl backdrop-blur-md flex items-start gap-3 transition-all`
}

/**
 * Returns the TailwindAdmin icon box class for a floating toast notification.
 *
 * @param {string} type Notification type (`success` | `warning` | `error` | `info`)
 * @returns {string}
 */
export function toastIconBoxClass(type) {
  const boxMap = {
    success: 'section-icon-box-success',
    warning: 'section-icon-box-warning',
    error: 'section-icon-box-error'
  }
  return boxMap[type] || 'section-icon-box'
}

/**
 * Returns the PrimeIcons class name for a floating toast notification.
 *
 * @param {string} type Notification type (`success` | `warning` | `error` | `info`)
 * @returns {string}
 */
export function toastIconName(type) {
  const iconMap = {
    success: 'pi pi-check-circle text-base',
    warning: 'pi pi-exclamation-triangle text-base',
    error: 'pi pi-exclamation-circle text-base'
  }
  return iconMap[type] || 'pi pi-info-circle text-base'
}

/**
 * Removes a toast notification from the active queue by ID.
 *
 * @param {number} id Toast entry identifier
 * @returns {void}
 */
export function removeToast(id) {
  toasts.value = toasts.value.filter((item) => item.id !== id)
}

/**
 * Pushes a new toast notification into the reactive queue and optionally persists it
 * in `sessionStorage` so it survives MPA redirects.
 *
 * @param {{ type?: string, title?: string, message?: string, duration?: number, persist?: boolean }} opts
 * @returns {void}
 */
export function addToast({ type = 'info', title = '', message = '', duration = 4000, persist = false }) {
  if (!message && !title) {
    return
  }
  const id = ++toastIdCounter
  const resolvedTitle = title || ''
  toasts.value.push({ id, type, title: resolvedTitle, message })
  if (persist) {
    try {
      sessionStorage.setItem(FLASH_STORAGE_KEY, JSON.stringify({
        type,
        title: resolvedTitle,
        message,
        expiresAt: Date.now() + duration
      }))
    } catch {
      // Ignore storage quota errors
    }
  }
  if (duration > 0) {
    setTimeout(() => {
      removeToast(id)
    }, duration)
  }
}

/**
 * Positional shorthand for `addToast`.
 *
 * @param {string} type Notification type (`success` | `warning` | `error` | `info`)
 * @param {string} title Toast heading text
 * @param {string} message Toast body message
 * @param {{ duration?: number, persist?: boolean }} [opts={}] Optional settings
 * @returns {void}
 */
export function showToast(type, title, message, { duration = 4000, persist = false } = {}) {
  addToast({ type, title, message, duration, persist })
}

/**
 * Restores a persisted flash toast once per page load when present in `sessionStorage`.
 *
 * @returns {void}
 */
function hydratePersistedToast() {
  if (flashChecked || typeof window === 'undefined') {
    return
  }
  flashChecked = true
  try {
    const raw = sessionStorage.getItem(FLASH_STORAGE_KEY)
    if (raw) {
      sessionStorage.removeItem(FLASH_STORAGE_KEY)
      const parsed = JSON.parse(raw)
      const remaining = parsed.expiresAt ? parsed.expiresAt - Date.now() : 4000
      if (remaining > 200) {
        addToast({
          type: parsed.type || 'success',
          title: parsed.title || '',
          message: parsed.message || '',
          duration: 4000,
          persist: false
        })
      }
    }
  } catch {
    // Ignore malformed sessionStorage payload
  }
}

/**
 * Returns the shared toast reactive queue and notification helpers.
 *
 * @returns {{
 *   toasts: import('vue').Ref<Array<{id: number, type: string, title: string, message: string}>>,
 *   addToast: typeof addToast,
 *   removeToast: typeof removeToast,
 *   showToast: typeof showToast
 * }}
 */
export function useToast() {
  hydratePersistedToast()
  return {
    toasts,
    addToast,
    removeToast,
    showToast
  }
}
