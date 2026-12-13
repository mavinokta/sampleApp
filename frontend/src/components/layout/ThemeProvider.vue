<script setup>
/**
 * ThemeProvider.vue — Reactive Light/Dark Mode Provider
 *
 * Reads default theme & switch policy from `window.__SITE_SETTINGS__`, persists user
 * selections when permitted, synchronizes `site-settings-updated` events, and exposes
 * `{ isDarkMode, toggleTheme }` via `provide('theme')`.
 */
import { ref, provide, onMounted, onUnmounted, watch, computed } from 'vue'

const VALID_COLOR_THEMES = new Set([
  'Blue_Theme',
  'Aqua_Theme',
  'Purple_Theme',
  'Green_Theme',
  'Cyan_Theme',
  'Orange_Theme'
])

const initialDomDark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark')
const theme = ref(initialDomDark ? 'dark' : 'light')
const isInitialized = ref(false)

const isDarkMode = computed(() => theme.value === 'dark')

/**
 * Resolves the effective `'light' | 'dark'` theme for `'light'`, `'dark'`, or `'system'`.
 *
 * @param {string} val Theme preference string
 * @returns {'light'|'dark'} Resolved theme keyword
 */
const resolveTheme = (val) => {
  if (val === 'dark') {
    return 'dark'
  }
  if (val === 'light') {
    return 'light'
  }
  return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
}

/**
 * Toggles light/dark mode when `Site.allowThemeSwitch` is enabled.
 *
 * @returns {void}
 */
const toggleTheme = () => {
  const siteSettings = window.__SITE_SETTINGS__ || {}
  if (siteSettings.allowThemeSwitch === false) {
    return
  }
  const next = theme.value === 'light' ? 'dark' : 'light'
  theme.value = next
  try {
    localStorage.setItem('theme', next)
  } catch {
    // Ignore storage quota or privacy-mode failures
  }
}

/**
 * Applies runtime site-setting updates (color theme, default theme, switch lock) without reload.
 *
 * @param {CustomEvent} event Browser custom event
 * @returns {void}
 */
const handleSiteSettingsUpdated = (event) => {
  const detail = event?.detail
  if (!detail || typeof detail !== 'object') {
    return
  }
  if (typeof window !== 'undefined') {
    window.__SITE_SETTINGS__ = { ...(window.__SITE_SETTINGS__ || {}), ...detail }
  }
  const rawColor = detail.colorTheme || detail.defaultColorTheme
  if (rawColor) {
    const cleanColor = String(rawColor).trim()
    const validColor = VALID_COLOR_THEMES.has(cleanColor) ? cleanColor : 'Blue_Theme'
    document.documentElement.setAttribute('data-color-theme', validColor)
    if (typeof window !== 'undefined' && window.__SITE_SETTINGS__) {
      window.__SITE_SETTINGS__.colorTheme = validColor
    }
  }
  if (detail.allowThemeSwitch === false) {
    theme.value = resolveTheme(detail.defaultTheme || 'light')
    return
  }
  let savedTheme = null
  try {
    savedTheme = localStorage.getItem('theme')
  } catch {
    savedTheme = null
  }
  if (!savedTheme && detail.defaultTheme) {
    theme.value = resolveTheme(detail.defaultTheme)
  }
}

onMounted(() => {
  const siteSettings = window.__SITE_SETTINGS__ || {}
  const defaultTheme = siteSettings.defaultTheme || 'light'
  const allowSwitch = siteSettings.allowThemeSwitch !== false

  let initialTheme = resolveTheme(defaultTheme)
  if (allowSwitch) {
    try {
      const savedTheme = localStorage.getItem('theme')
      if (savedTheme === 'dark' || savedTheme === 'light') {
        initialTheme = savedTheme
      }
    } catch {
      // Preserve resolved default theme when storage is unavailable
    }
  }

  theme.value = initialTheme
  isInitialized.value = true
  window.addEventListener('site-settings-updated', handleSiteSettingsUpdated)
})

onUnmounted(() => {
  window.removeEventListener('site-settings-updated', handleSiteSettingsUpdated)
})

watch([theme, isInitialized], ([newTheme, newIsInitialized]) => {
  if (newIsInitialized) {
    if (newTheme === 'dark') {
      document.documentElement.classList.add('dark')
    } else {
      document.documentElement.classList.remove('dark')
      document.body?.classList.remove('dark')
    }
  }
})

provide('theme', {
  isDarkMode,
  toggleTheme
})
</script>

<template>
  <slot></slot>
</template>
