import { inject } from 'vue'

/**
 * Provides access to the reactive theme state injected by `ThemeProvider`.
 *
 * @returns {{ isDarkMode: import('vue').ComputedRef<boolean>, toggleTheme: Function }}
 */
export function useTheme() {
  const theme = inject('theme')
  if (!theme) {
    throw new Error('useTheme must be used within a ThemeProvider')
  }
  return theme
}
