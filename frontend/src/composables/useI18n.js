import { ref } from 'vue'

const currentLang = ref(window.__CURRENT_LANG__ || 'tr')
const translations = window.__TRANSLATIONS__ || {}

/**
 * Vue 3 i18n composable reading server-injected `window.__TRANSLATIONS__` and `window.__CURRENT_LANG__`.
 *
 * @returns {{ currentLang: import('vue').Ref<string>, t: (key: string, paramsOrFallback?: Array<string|number>|string) => string }}
 */
export function useI18n() {
  /**
   * Translate a key from `window.__TRANSLATIONS__` with optional `{0}`, `{1}` parameters or string fallback.
   *
   * @param {string} key Key in format `Group.item` or `Group.sub.item`
   * @param {Array<string|number>|string} [paramsOrFallback=''] Optional interpolation parameters array or fallback string
   * @returns {string} Translated text
   */
  const t = (key, paramsOrFallback = '') => {
    const isParams = Array.isArray(paramsOrFallback)
    const fallback = isParams ? '' : paramsOrFallback
    if (!key) {
      return fallback
    }
    const parts = key.split('.')
    let current = translations
    for (const p of parts) {
      if (current && typeof current === 'object' && Object.hasOwn(current, p)) {
        current = current[p]
      } else {
        return fallback || key
      }
    }
    if (typeof current !== 'string') {
      return fallback || key
    }
    if (isParams) {
      return paramsOrFallback.reduce(
        (acc, val, idx) => acc.replaceAll(`{${idx}}`, String(val ?? '')),
        current
      )
    }
    return current
  }

  return {
    currentLang,
    t
  }
}
