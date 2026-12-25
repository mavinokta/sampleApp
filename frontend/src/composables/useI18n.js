import { ref } from 'vue'

const currentLang = ref(window.__CURRENT_LANG__ || 'tr')
const translations = window.__TRANSLATIONS__ || {}

/**
 * Vue 3 i18n composable reading server-injected `window.__TRANSLATIONS__` and `window.__CURRENT_LANG__`.
 *
 * @returns {{ currentLang: import('vue').Ref<string>, locale: import('vue').Ref<string>, t: (key: string) => string }}
 */
export function useI18n() {
  /**
   * Translates a dot-notated key from `window.__TRANSLATIONS__`.
   * Placeholders must be interpolated via `.replace('{0}', value)` per FE-06.
   *
   * @param {string} key Key in format `Group.item` or `Group.sub.item`
   * @returns {string} Translated text or the key itself when missing
   */
  const t = (key) => {
    if (!key) {
      return ''
    }
    const parts = String(key).split('.')
    let current = (typeof window !== 'undefined' && window.__TRANSLATIONS__ && typeof window.__TRANSLATIONS__ === 'object')
      ? window.__TRANSLATIONS__
      : translations
    for (const p of parts) {
      if (current && typeof current === 'object' && Object.hasOwn(current, p)) {
        current = current[p]
      } else {
        return String(key)
      }
    }
    if (typeof current !== 'string') {
      return String(key)
    }
    return current
  }

  return {
    currentLang,
    locale: currentLang,
    t
  }
}
