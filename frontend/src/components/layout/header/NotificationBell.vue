<script setup>
/**
 * NotificationBell.vue (Modular Header Notification Bell Dropdown)
 *
 * Dual-Engine Parity -> `Modules\ThemeMng\Views\layout\header_notification_bell.php`.
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { usePageRouter } from '@/composables/usePageRouter'
import { useToast } from '@/composables/useToast'
import httpClient from '@/utils/httpClient'
import { submitPostNavigation } from '@/utils/globalCsrf'
import { toSafeHref } from '@/utils/formatters'

const { t } = useI18n()
const { navigateTo } = usePageRouter()
const { showToast } = useToast()

const dropdownOpen = ref(false)
const dropdownRef = ref(null)
const processingAlertKey = ref('')
const markingAll = ref(false)

const rawTabs = ref(Array.isArray(window.__USER_MENU_TABS__) ? window.__USER_MENU_TABS__ : [])
const selectedTabKey = ref(rawTabs.value[0]?.key || '')

const allTabs = computed(() => (Array.isArray(rawTabs.value) ? rawTabs.value : []))

const totalUnreadCount = computed(() =>
  allTabs.value.reduce((acc, tab) => acc + Number(tab?.unreadCount || 0), 0)
)

const currentActiveTab = computed(() => {
  if (!allTabs.value.length) {
    return null
  }
  return allTabs.value.find((tab) => tab.key === selectedTabKey.value) || allTabs.value[0]
})

/**
 * Toggles the notification dropdown and pre-selects a tab with unread notifications.
 *
 * @returns {void}
 */
const toggleDropdown = () => {
  dropdownOpen.value = !dropdownOpen.value
  if (dropdownOpen.value && allTabs.value.length > 0) {
    const firstWithUnread = allTabs.value.find((tab) => Number(tab?.unreadCount || 0) > 0)
    if (firstWithUnread && !allTabs.value.some((tab) => tab.key === selectedTabKey.value && Number(tab?.unreadCount || 0) > 0)) {
      selectedTabKey.value = firstWithUnread.key
    } else if (!allTabs.value.some((tab) => tab.key === selectedTabKey.value)) {
      selectedTabKey.value = allTabs.value[0].key
    }
  }
}

/**
 * Closes the notification bell dropdown.
 *
 * @returns {void}
 */
const closeDropdown = () => {
  dropdownOpen.value = false
}

/**
 * Closes the notification bell dropdown and navigates to the target URL.
 *
 * @param {string} url Internal route path
 * @returns {void}
 */
const navigateAndClose = (url) => {
  closeDropdown()
  const safeTarget = toSafeHref(url, true)
  if (safeTarget === '#') {
    return
  }
  if (/^https?:\/\//i.test(safeTarget)) {
    try {
      const parsed = new URL(safeTarget, window.location.origin)
      if (parsed.origin !== window.location.origin) {
        window.open(parsed.href, '_blank', 'noopener,noreferrer')
        return
      }
    } catch {
      return
    }
  }
  navigateTo(safeTarget)
}

/**
 * Resolves a safe href for a notification item, distinguishing external HTTPS links from internal paths.
 *
 * @param {Record<string, any>} item Notification item
 * @returns {string} Safe link href
 */
const resolveItemHref = (item) => toSafeHref(item?.url || item?.readUrl || '/dashboard', true)

/**
 * Checks whether a notification item points to a cross-origin external URL.
 *
 * @param {Record<string, any>} item Notification item
 * @returns {boolean} True when target is external
 */
const isExternalHref = (item) => {
  const href = resolveItemHref(item)
  if (!/^https?:\/\//i.test(href) || typeof window === 'undefined' || !window.location) {
    return false
  }
  try {
    return new URL(href, window.location.origin).origin !== window.location.origin
  } catch {
    return false
  }
}

/**
 * Marks a notification alert as read when configured and navigates to its destination.
 * Uses `httpClient` (or CSRF `POST` fallback for `readPostUrl`), enforces per-item locking,
 * and aborts state mutation on server failure.
 *
 * @param {Record<string, any>} tab Active notification tab object
 * @param {Record<string, any>} item Selected notification item
 * @returns {Promise<void>}
 */
const handleAlertClick = async (tab, item) => {
  const lockKey = `${tab?.key || ''}:${item?.id || item?.url || ''}`
  if (processingAlertKey.value === lockKey) {
    return
  }

  if (item?.markReadApiUrl) {
    processingAlertKey.value = lockKey
    try {
      const safeApi = toSafeHref(item.markReadApiUrl, false)
      if (safeApi !== '#') {
        const res = await httpClient.post(safeApi, { alertId: item.id })
        const json = res?.data || null
        if (json?.status === 'error' || json?.success === false) {
          throw new Error('Notification mark-read failed')
        }
        if (Array.isArray(json?.userMenuTabs)) {
          rawTabs.value = json.userMenuTabs
          window.__USER_MENU_TABS__ = json.userMenuTabs
        } else {
          tab.items = (tab.items || []).filter((x) => x.id !== item.id)
          tab.unreadCount = Math.max(0, Number(tab.unreadCount || 1) - 1)
        }
        window.dispatchEvent(new CustomEvent('usermenu-tabs-updated', { detail: { tabs: rawTabs.value } }))
        if (Array.isArray(json?.bannerAnnouncements)) {
          window.dispatchEvent(new CustomEvent('banner-announcements-updated', { detail: json.bannerAnnouncements }))
        }
      }
    } catch {
      showToast('error', t('App.status.error'), t('App.error.server_error'))
      return
    } finally {
      if (processingAlertKey.value === lockKey) {
        processingAlertKey.value = ''
      }
    }
  } else if (item?.readPostUrl) {
    const safePost = toSafeHref(item.readPostUrl, false)
    if (safePost !== '#') {
      processingAlertKey.value = lockKey
      closeDropdown()
      submitPostNavigation(safePost)
      return
    }
  }

  navigateAndClose(item?.url || item?.readUrl || '/dashboard')
}

/**
 * Marks all items in the active notification tab as read via its configured `markAllUrl` endpoint.
 *
 * @param {Record<string, any>} tab Active notification tab object
 * @returns {Promise<void>}
 */
const handleMarkAllRead = async (tab) => {
  const safeApi = toSafeHref(tab?.markAllUrl, false)
  if (markingAll.value || safeApi === '#') {
    return
  }
  markingAll.value = true
  try {
    const res = await httpClient.post(safeApi, {})
    const json = res?.data || null
    if (json?.status === 'error' || json?.success === false) {
      throw new Error('Notification mark-all-read failed')
    }
    if (Array.isArray(json?.userMenuTabs)) {
      rawTabs.value = json.userMenuTabs
      window.__USER_MENU_TABS__ = json.userMenuTabs
    } else {
      tab.items = []
      tab.unreadCount = 0
    }
    window.dispatchEvent(new CustomEvent('usermenu-tabs-updated', { detail: { tabs: rawTabs.value } }))
    if (Array.isArray(json?.bannerAnnouncements)) {
      window.dispatchEvent(new CustomEvent('banner-announcements-updated', { detail: json.bannerAnnouncements }))
    }
  } catch {
    showToast('error', t('App.status.error'), t('App.error.server_error'))
  } finally {
    markingAll.value = false
  }
}

/**
 * Synchronizes reactive notification tabs from `usermenu-tabs-updated` events.
 *
 * @param {CustomEvent} event Browser custom event
 * @returns {void}
 */
const handleUserMenuTabsSync = (event) => {
  if (Array.isArray(event?.detail?.tabs)) {
    rawTabs.value = event.detail.tabs
    window.__USER_MENU_TABS__ = event.detail.tabs
  } else if (Array.isArray(window.__USER_MENU_TABS__)) {
    rawTabs.value = [...window.__USER_MENU_TABS__]
  }
}

/**
 * Closes the notification dropdown when clicking outside its container.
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
 * Closes the notification dropdown when pressing Escape.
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
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
  document.removeEventListener('keydown', handleEscapeKey)
  window.removeEventListener('usermenu-tabs-updated', handleUserMenuTabsSync)
})
</script>

<template>
  <div v-if="allTabs.length > 0" class="relative" ref="dropdownRef">
    <button
      type="button"
      @click.prevent="toggleDropdown"
      class="relative p-2 rounded-md text-muted hover:text-primary hover:bg-lightprimary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
      :title="t('App.header.notifications')"
      :aria-label="t('App.header.notifications')"
      :aria-expanded="dropdownOpen"
      aria-haspopup="true"
    >
      <i class="pi pi-bell text-base"></i>
      <span
        v-if="totalUnreadCount > 0"
        class="absolute -top-0.5 -right-0.5 z-10 min-w-4.5 h-4.5 px-1 rounded-full bg-error text-white text-xs font-bold flex items-center justify-center shadow ring-2 ring-white dark:ring-dark"
      >
        {{ totalUnreadCount }}
        <span class="absolute inline-flex w-full h-full rounded-full bg-error opacity-75 animate-ping -z-10"></span>
      </span>
    </button>

    <!-- Modular Notification Bell Dropdown -->
    <div
      v-if="dropdownOpen"
      class="modal-card absolute right-0 mt-2 w-80 sm:w-96 p-3 z-50 space-y-2.5 shadow-xl"
    >
      <div class="flex items-center justify-between pb-2 border-b border-ld">
        <div class="flex items-center gap-2">
          <i class="pi pi-bell text-sm text-primary"></i>
          <h5 class="text-sm font-bold text-ld">{{ t('App.header.notifications') }}</h5>
          <span
            v-if="totalUnreadCount > 0"
            class="px-2 py-0.5 rounded-full text-xs font-bold bg-error text-white"
          >
            {{ totalUnreadCount }}
          </span>
        </div>
        <button
          type="button"
          @click="closeDropdown"
          :aria-label="t('App.header.close')"
          class="text-muted hover:text-ld p-1 rounded-md cursor-pointer"
        >
          <i class="pi pi-times text-xs"></i>
        </button>
      </div>

      <!-- Module Tabs Bar -->
      <div class="space-y-2.5">
        <nav class="sub-tab-bar overflow-x-auto flex-nowrap" role="tablist" :aria-label="t('App.header.notifications')">
          <button
            v-for="tab in allTabs"
            :key="tab.key"
            type="button"
            role="tab"
            :id="'vue-bell-tab-' + tab.key"
            :aria-controls="'vue-bell-panel-' + tab.key"
            :aria-selected="selectedTabKey === tab.key"
            @click.stop="selectedTabKey = tab.key"
            :class="['sub-tab-item shrink-0', selectedTabKey === tab.key ? 'sub-tab-item-active' : '']"
          >
            <i :class="[tab.icon || 'pi pi-bell', 'text-xs']"></i>
            <span>{{ tab.title }}</span>
            <span
              :class="Number(tab.unreadCount || 0) > 0 ? 'px-1.5 py-0.5 rounded-full text-xs font-bold bg-error text-white' : 'badge-pill-primary opacity-75'"
            >
              {{ Number(tab.unreadCount || 0) }}
            </span>
          </button>
        </nav>

        <!-- Active Module Tab Items -->
        <div
          v-if="currentActiveTab"
          role="tabpanel"
          :id="'vue-bell-panel-' + currentActiveTab.key"
          :aria-labelledby="'vue-bell-tab-' + currentActiveTab.key"
          class="space-y-1.5"
        >
          <div v-if="Array.isArray(currentActiveTab.items) && currentActiveTab.items.length > 0" class="space-y-1.5 max-h-64 overflow-y-auto pr-0.5">
            <a
              v-for="item in currentActiveTab.items"
              :key="item.id || item.url"
              :href="resolveItemHref(item)"
              :target="isExternalHref(item) ? '_blank' : undefined"
              :rel="isExternalHref(item) ? 'noopener noreferrer' : undefined"
              @click.prevent="handleAlertClick(currentActiveTab, item)"
              class="block p-2.5 rounded-md bg-lightwarning/70 dark:bg-darkwarning/40 hover:bg-lightwarning dark:hover:bg-darkwarning border border-warning/30 transition cursor-pointer"
            >
              <div class="flex items-start justify-between gap-2">
                <span class="text-xs font-bold text-ld leading-snug">
                  {{ item.title }}
                </span>
                <span
                  v-if="item.badge"
                  class="px-1.5 py-0.5 rounded text-xs font-semibold bg-warning/15 text-warningemphasis dark:text-warning shrink-0"
                >
                  {{ item.badge }}
                </span>
              </div>
              <p v-if="item.subtitle" class="mt-0.5 text-xs text-muted line-clamp-2">
                {{ item.subtitle }}
              </p>
              <p v-if="item.time" class="mt-1 text-xs text-muted">
                {{ item.time }}
              </p>
            </a>
          </div>

          <div v-else class="py-6 text-center text-xs text-muted">
            {{ t('App.header.no_unread_notifications') }}
          </div>

          <div class="flex items-center gap-2 pt-1">
            <button
              v-if="currentActiveTab.markAllUrl && Number(currentActiveTab.unreadCount || 0) > 0"
              type="button"
              :disabled="markingAll"
              @click="handleMarkAllRead(currentActiveTab)"
              class="btn-outline-sm flex-1 justify-center"
            >
              <i class="pi pi-check-circle text-xs"></i>
              <span>{{ t('App.header.mark_all_read') }}</span>
            </button>
            <a
              v-if="currentActiveTab.viewAllUrl"
              :href="toSafeHref(currentActiveTab.viewAllUrl, false)"
              @click.prevent="navigateAndClose(currentActiveTab.viewAllUrl)"
              class="flex-1 flex items-center justify-center gap-1.5 py-2 rounded-md text-xs font-semibold text-ld bg-lightgray dark:bg-darkgray hover:bg-lightprimary dark:hover:bg-darkprimary border border-ld transition"
            >
              <span>{{ t('App.header.view_all_notifications') }}</span>
              <i class="pi pi-arrow-right text-xs"></i>
            </a>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
