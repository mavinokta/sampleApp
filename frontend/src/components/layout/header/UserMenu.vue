<script setup>
/**
 * UserMenu.vue (Top-Right User Profile & Modular Shortcut Dropdown)
 *
 * Dual-Engine Parity -> `Modules\ThemeMng\Views\layout\header_user_menu.php`.
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { toSafeHref } from '@/utils/formatters'
import { submitPostNavigation, withAppBasePath } from '@/utils/globalCsrf'

const { t, currentLang } = useI18n()

const dropdownOpen = ref(false)
const dropdownRef = ref(null)
const userMenuTabs = ref(Array.isArray(window.__USER_MENU_TABS__) ? window.__USER_MENU_TABS__ : [])
const siteCfg = ref(window.__SITE_SETTINGS__ || {})

/** @type {import('vue').ComputedRef<string>} Authenticated user display name from `window.__SITE_SETTINGS__` */
const username = computed(() => siteCfg.value?.currentUsername || t('App.header.system_admin'))

/** @type {import('vue').ComputedRef<string>} Authenticated user primary group label */
const userGroupTitle = computed(() => siteCfg.value?.currentUserGroupTitle || t('App.header.system_admin'))

/** @type {import('vue').ComputedRef<string>} Locale-aware uppercase initial for the user avatar badge */
const userInitial = computed(() => {
  const ch = username.value.trim().charAt(0)
  if (!ch) {
    return 'A'
  }
  const locale = currentLang.value === 'en' ? 'en-US' : 'tr-TR'
  return ch.toLocaleUpperCase(locale)
})

/** @type {import('vue').ComputedRef<Array<Record<string, any>>>} Modular user-menu shortcut items with a valid URL */
const shortcutTabs = computed(() =>
  userMenuTabs.value.filter((tab) => tab && tab.viewAllUrl)
)

/** @type {import('vue').ComputedRef<boolean>} Whether dual-engine switching to HTML mode is enabled */
const canSwitchEngine = computed(() =>
  Boolean(siteCfg.value?.allowEngineSwitch && Array.isArray(siteCfg.value?.supportedEngines) && siteCfg.value.supportedEngines.length > 1)
)

/**
 * Toggles the user profile dropdown menu visibility.
 *
 * @returns {void}
 */
const toggleDropdown = () => {
  dropdownOpen.value = !dropdownOpen.value
}

/**
 * Closes the user profile dropdown menu.
 *
 * @returns {void}
 */
const closeDropdown = () => {
  dropdownOpen.value = false
}

/**
 * Switches to HTML engine via CSRF-protected POST submission.
 *
 * @returns {void}
 */
const switchToHtmlEngine = () => {
  closeDropdown()
  submitPostNavigation('/switch-engine/html')
}

/**
 * Clears tab-scoped client session storage before navigating to `/logout`.
 *
 * @returns {void}
 */
const handleLogoutClick = () => {
  try {
    sessionStorage.removeItem('ci4_flash_toast')
    sessionStorage.removeItem('modulemng_selected_key')
  } catch {
    // Ignore storage access errors
  }
  closeDropdown()
}

/**
 * Updates shortcut badges when modular user menu tabs emit an update event.
 *
 * @param {CustomEvent} event Browser custom event
 * @returns {void}
 */
const handleUserMenuTabsSync = (event) => {
  if (Array.isArray(event?.detail?.tabs)) {
    userMenuTabs.value = event.detail.tabs
  } else if (Array.isArray(window.__USER_MENU_TABS__)) {
    userMenuTabs.value = [...window.__USER_MENU_TABS__]
  }
}

/**
 * Updates cached site settings inside the user menu dropdown.
 *
 * @param {CustomEvent} event Browser custom event
 * @returns {void}
 */
const handleSiteSettingsSync = (event) => {
  if (event?.detail && typeof event.detail === 'object') {
    siteCfg.value = { ...siteCfg.value, ...event.detail }
  }
}

/**
 * Closes the dropdown when clicking outside the user menu element.
 *
 * @param {MouseEvent} event DOM click event
 * @returns {void}
 */
const handleClickOutside = (event) => {
  if (dropdownRef.value && !dropdownRef.value.contains(event.target)) {
    closeDropdown()
  }
}

/**
 * Closes the user menu dropdown when pressing Escape.
 *
 * @param {KeyboardEvent} event DOM keyboard event
 * @returns {void}
 */
const handleEscapeKey = (event) => {
  if (event.key === 'Escape') {
    closeDropdown()
  }
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
  document.addEventListener('keydown', handleEscapeKey)
  window.addEventListener('usermenu-tabs-updated', handleUserMenuTabsSync)
  window.addEventListener('site-settings-updated', handleSiteSettingsSync)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
  document.removeEventListener('keydown', handleEscapeKey)
  window.removeEventListener('usermenu-tabs-updated', handleUserMenuTabsSync)
  window.removeEventListener('site-settings-updated', handleSiteSettingsSync)
})
</script>

<template>
  <div class="relative" ref="dropdownRef">
    <button
      type="button"
      @click.prevent="toggleDropdown"
      :aria-expanded="dropdownOpen"
      aria-haspopup="menu"
      :aria-label="`${t('App.nav.profile')} - ${username}`"
      class="flex items-center gap-3 p-1.5 rounded-md hover:bg-lightprimary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
    >
      <div class="relative">
        <div class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center font-bold text-xs shadow-sm">
          {{ userInitial }}
        </div>
      </div>
      <div class="hidden sm:flex flex-col text-left">
        <span class="text-xs font-semibold text-ld leading-tight">{{ username }}</span>
        <span class="text-xs text-muted">{{ userGroupTitle }}</span>
      </div>
      <i class="pi pi-chevron-down text-xs text-muted hidden sm:block"></i>
    </button>

    <!-- User Profile Dropdown Menu -->
    <div
      v-if="dropdownOpen"
      role="menu"
      :aria-label="t('App.nav.profile')"
      class="absolute right-0 mt-2 w-64 rounded-md bg-white dark:bg-dark border border-ld shadow-md dark:shadow-dark-md p-2 z-50 divide-y divide-border dark:divide-darkborder"
    >
      <div class="p-3 flex items-center justify-between gap-2">
        <div class="min-w-0">
          <p class="text-xs text-muted">{{ t('App.header.logged_in_user') }}</p>
          <p class="text-sm font-bold text-ld truncate">{{ username }}</p>
        </div>
        <span class="px-2 py-0.5 rounded-md bg-lightprimary dark:bg-darkprimary text-xs font-semibold text-primary shrink-0">
          {{ userGroupTitle }}
        </span>
      </div>

      <div class="py-1.5 space-y-0.5">
        <a
          role="menuitem"
          :href="withAppBasePath('/profile')"
          @click="closeDropdown"
          class="flex items-center gap-3 px-3 py-2 rounded-md text-xs font-medium text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary transition"
        >
          <i class="pi pi-user text-sm"></i>
          <span>{{ t('App.nav.profile') }}</span>
        </a>
        <a
          role="menuitem"
          v-for="tab in shortcutTabs"
          :key="tab.key || tab.viewAllUrl"
          :href="toSafeHref(tab.viewAllUrl, false)"
          @click="closeDropdown"
          class="flex items-center justify-between gap-3 px-3 py-2 rounded-md text-xs font-medium text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary transition"
        >
          <span class="flex items-center gap-3">
            <i :class="[tab.icon || 'pi pi-bell', 'text-sm']"></i>
            <span>{{ tab.title }}</span>
          </span>
          <span v-if="Number(tab.unreadCount || 0) > 0" class="badge-pill-primary">
            {{ tab.unreadCount }}
          </span>
        </a>
        <button
          v-if="canSwitchEngine"
          type="button"
          role="menuitem"
          @click="switchToHtmlEngine"
          class="w-full text-left sm:hidden flex items-center gap-3 px-3 py-2 rounded-md text-xs font-medium text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary transition cursor-pointer"
        >
          <i class="pi pi-bolt text-sm"></i>
          <span>{{ t('App.dashboard_page.engine_switch_html') }}</span>
        </button>
      </div>

      <div class="pt-1.5">
        <a
          role="menuitem"
          :href="withAppBasePath('/logout')"
          @click="handleLogoutClick"
          class="flex items-center gap-3 px-3 py-2 rounded-md text-xs font-medium text-error hover:bg-lighterror dark:hover:bg-darkerror transition"
        >
          <i class="pi pi-sign-out text-sm"></i>
          <span>{{ t('App.nav.logout') }}</span>
        </a>
      </div>
    </div>
  </div>
</template>
