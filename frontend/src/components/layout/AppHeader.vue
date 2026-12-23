<script setup>
/**
 * AppHeader.vue (Vue 3 Admin Top Header Bar)
 *
 * Displays mobile sidebar toggle, active brand logo, engine switcher, dark/light theme toggler,
 * language switcher, modular notification bell, and user dropdown menu.
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import ThemeToggler from '../common/ThemeToggler.vue'
import NotificationBell from './header/NotificationBell.vue'
import UserMenu from './header/UserMenu.vue'
import { useI18n } from '@/composables/useI18n'
import { useSidebar } from '@/composables/useSidebar'
import { navigateTo } from '@/composables/usePageRouter'
import { getLangFlagDataUri } from '@/utils/langFlags'
import { getHeaderBrandTheme, mapToPrimeIcon } from '@/utils/sidebarTheme'
import { submitPostNavigation, withAppBasePath } from '@/utils/globalCsrf'

const { t } = useI18n()
const { isMobileOpen, toggleMobileSidebar } = useSidebar()

const siteSettings = ref(window.__SITE_SETTINGS__ || {
  allowEngineSwitch: true,
  allowLanguageSwitch: true,
  allowThemeSwitch: true,
  supportedLanguages: ['tr', 'en', 'de'],
  supportedEngines: ['html', 'vue']
})

const brandColorClasses = computed(() => getHeaderBrandTheme(siteSettings.value.brandColor || 'brand'))

const brandPrimeIcon = computed(() => mapToPrimeIcon(siteSettings.value.brandIcon, 'pi pi-th-large'))

const currentLang = ref(String(window.__CURRENT_LANG__ || siteSettings.value.defaultLanguage || 'tr').toLowerCase())
const langOpen = ref(false)
const langDropdownRef = ref(null)

/**
 * Resolves a localized language label from a menu language descriptor.
 *
 * @param {Record<string, any>} lItem Menu language entry
 * @returns {string} Display label
 */
const getLangLabel = (lItem) => {
  if (!lItem) {
    return ''
  }
  const names = lItem.name && typeof lItem.name === 'object' ? lItem.name : {}
  return names[currentLang.value] || names.tr || names.en || names.de || String(lItem.code || '').toUpperCase()
}

const activeHeaderLanguages = computed(() => {
  const rawSup = Array.isArray(siteSettings.value.supportedLanguages) ? siteSettings.value.supportedLanguages : ['tr', 'en', 'de']
  const supCodes = [...new Set(rawSup.map((c) => String(c || '').trim().toLowerCase()).filter(Boolean))]
  const menuLangs = Array.isArray(siteSettings.value.menuLanguages) ? siteSettings.value.menuLanguages : []
  const byCode = {}
  menuLangs.forEach((l) => {
    if (l && l.code && Number(l.status ?? 1) === 1) {
      byCode[String(l.code).trim().toLowerCase()] = l
    }
  })

  let displayNames = null
  try {
    if (typeof Intl !== 'undefined' && typeof Intl.DisplayNames === 'function') {
      displayNames = new Intl.DisplayNames([currentLang.value || 'en'], { type: 'language' })
    }
  } catch {
    displayNames = null
  }

  return supCodes.map((code, idx) => {
    if (byCode[code]) {
      return byCode[code]
    }
    let resolvedLabel = code.toUpperCase()
    if (displayNames) {
      try {
        resolvedLabel = displayNames.of(code) || resolvedLabel
      } catch {
        // Keep uppercase ISO code fallback
      }
    }
    return {
      code,
      name: { [currentLang.value]: resolvedLabel, tr: resolvedLabel, en: resolvedLabel },
      order: idx + 1,
      status: 1
    }
  })
})

/**
 * Updates cached site settings when the `site-settings-updated` event fires.
 *
 * @param {CustomEvent} event Browser custom event
 * @returns {void}
 */
const handleSiteSettingsUpdated = (event) => {
  if (event?.detail && typeof event.detail === 'object') {
    siteSettings.value = {
      ...siteSettings.value,
      ...event.detail
    }
  }
}

/**
 * Updates header menu languages when `menu-languages-updated` fires.
 *
 * @param {CustomEvent} event Browser custom event
 * @returns {void}
 */
const handleMenuLanguagesUpdated = (event) => {
  if (Array.isArray(event?.detail)) {
    siteSettings.value = {
      ...siteSettings.value,
      menuLanguages: event.detail
    }
    if (window.__SITE_SETTINGS__) {
      window.__SITE_SETTINGS__.menuLanguages = event.detail
    }
  }
}

/**
 * Submits a CSRF-protected POST navigation to switch frontend engine (`html` | `vue`).
 *
 * @param {string} targetEngine Engine identifier
 * @returns {void}
 */
const switchEngine = (targetEngine) => {
  submitPostNavigation(`/switch-engine/${encodeURIComponent(String(targetEngine || 'html'))}`)
}

/**
 * Submits a CSRF-protected POST navigation to switch UI language.
 *
 * @param {string} langCode ISO language code
 * @returns {void}
 */
const switchLanguage = (langCode) => {
  langOpen.value = false
  submitPostNavigation(`/switch-language/${encodeURIComponent(String(langCode || 'tr'))}`)
}

/**
 * Closes the language switcher dropdown when clicking outside its container.
 *
 * @param {MouseEvent} event DOM click event
 * @returns {void}
 */
const handleLangClickOutside = (event) => {
  if (langDropdownRef.value && !langDropdownRef.value.contains(event.target)) {
    langOpen.value = false
  }
}

/**
 * Closes the language switcher dropdown when pressing Escape.
 *
 * @param {KeyboardEvent} event DOM keyboard event
 * @returns {void}
 */
const handleEscapeKey = (event) => {
  if (event.key === 'Escape') {
    langOpen.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleLangClickOutside)
  document.addEventListener('keydown', handleEscapeKey)
  window.addEventListener('menu-languages-updated', handleMenuLanguagesUpdated)
  window.addEventListener('site-settings-updated', handleSiteSettingsUpdated)
})

onUnmounted(() => {
  document.removeEventListener('click', handleLangClickOutside)
  document.removeEventListener('keydown', handleEscapeKey)
  window.removeEventListener('menu-languages-updated', handleMenuLanguagesUpdated)
  window.removeEventListener('site-settings-updated', handleSiteSettingsUpdated)
})
</script>

<template>
  <header
    class="sticky top-0 z-40 bg-white/95 dark:bg-dark/95 backdrop-blur-md border-b border-ld transition-colors duration-200"
  >
    <div class="px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
      <!-- Left: Mobile Sidebar Toggle & Brand Logo -->
      <div class="flex items-center gap-3 sm:gap-4">
        <button
          type="button"
          @click="toggleMobileSidebar"
          class="lg:hidden p-2 rounded-md text-link dark:text-darklink hover:bg-lightprimary hover:text-primary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
          :aria-label="t('App.header.menu_toggle')"
          :aria-expanded="isMobileOpen"
        >
          <i class="pi" :class="isMobileOpen ? 'pi-times' : 'pi-bars'"></i>
        </button>

        <a
          :href="withAppBasePath('/dashboard')"
          @click.prevent="navigateTo('/dashboard')"
          class="flex items-center gap-3 group"
        >
          <div
            class="w-9 h-9 rounded-md text-white flex items-center justify-center shadow-md shrink-0 group-hover:scale-105 transition-transform duration-200"
            :class="brandColorClasses.bg"
          >
            <i :class="[brandPrimeIcon, 'text-base']"></i>
          </div>
          <div class="flex flex-col">
            <span class="font-bold text-base tracking-tight text-ld leading-none">
              {{ siteSettings.siteTitle || t('App.fallback_brand.title') }}
            </span>
            <span
              class="text-xs font-medium tracking-wide"
              :class="brandColorClasses.text"
            >{{ t('App.header.admin_panel') }}</span>
          </div>
        </a>
      </div>

      <!-- Right: Engine Switcher & Actions & Profile -->
      <div class="flex items-center gap-3 sm:gap-4">
        <!-- Segmented Engine Switcher -->
        <div
          v-if="siteSettings.allowEngineSwitch && siteSettings.supportedEngines?.length > 1"
          class="hidden sm:inline-flex items-center p-0.5 rounded-md bg-lightgray dark:bg-darkgray/40 border border-ld text-xs font-semibold"
        >
          <button
            type="button"
            @click="switchEngine('html')"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded text-muted hover:text-ld transition cursor-pointer"
            :title="t('App.dashboard_page.engine_switch_html')"
          >
            <i class="pi pi-bolt text-xs"></i>
            <span>HTML</span>
          </button>
          <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-white dark:bg-dark text-primary shadow-2xs">
            <i class="pi pi-code text-xs"></i>
            <span>Vue 3</span>
          </span>
        </div>

        <!-- Dark / Light Mode Toggle -->
        <ThemeToggler v-if="siteSettings.allowThemeSwitch" />

        <!-- Language Switcher Dropdown -->
        <div v-if="siteSettings.allowLanguageSwitch && activeHeaderLanguages.length > 1" class="relative" ref="langDropdownRef">
          <button
            type="button"
            @click="langOpen = !langOpen"
            class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border border-ld bg-lightgray dark:bg-darkgray/30 text-xs font-semibold text-link dark:text-darklink hover:bg-lightprimary hover:text-primary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
            :title="t('App.header.select_language')"
            :aria-label="t('App.header.select_language')"
            :aria-expanded="langOpen"
            aria-haspopup="menu"
          >
            <img
              v-if="getLangFlagDataUri(currentLang)"
              :src="getLangFlagDataUri(currentLang)"
              alt=""
              class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0"
              aria-hidden="true"
            />
            <i v-else class="pi pi-globe text-xs text-muted shrink-0" aria-hidden="true"></i>
            <span>{{ String(currentLang).toUpperCase() }}</span>
            <i class="pi pi-chevron-down text-xs text-muted"></i>
          </button>
          <div
            v-if="langOpen"
            role="menu"
            class="absolute right-0 mt-2 w-44 rounded-md bg-white dark:bg-dark border border-ld shadow-md dark:shadow-dark-md p-1 z-50 space-y-0.5"
          >
            <button
              v-for="lItem in activeHeaderLanguages"
              :key="lItem.code"
              type="button"
              role="menuitem"
              @click="switchLanguage(lItem.code)"
              :aria-current="currentLang === lItem.code ? 'true' : undefined"
              class="w-full text-left flex items-center gap-2 px-3 py-1.5 rounded-md text-xs font-semibold cursor-pointer"
              :class="currentLang === lItem.code ? 'bg-lightprimary text-primary dark:bg-darkprimary font-bold' : 'text-link dark:text-darklink hover:bg-lightprimary hover:text-primary dark:hover:bg-darkprimary'"
            >
              <img
                v-if="getLangFlagDataUri(lItem.code)"
                :src="getLangFlagDataUri(lItem.code)"
                alt=""
                class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0"
                aria-hidden="true"
              />
              <i v-else class="pi pi-globe text-xs text-muted shrink-0" aria-hidden="true"></i>
              <span>{{ getLangLabel(lItem) }} ({{ String(lItem.code).toUpperCase() }})</span>
            </button>
          </div>
        </div>

        <!-- Modular Notification Bell -->
        <NotificationBell />

        <!-- User Profile Dropdown -->
        <UserMenu />
      </div>
    </div>
  </header>
</template>
