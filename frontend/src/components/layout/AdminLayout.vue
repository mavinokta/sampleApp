<script setup>
/**
 * AdminLayout.vue (TailwindAdmin Blue_Theme Vue 3 MPA Master Shell)
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import AppSidebar from './AppSidebar.vue'
import AppHeader from './AppHeader.vue'
import Backdrop from './Backdrop.vue'
import ToastStack from '@/components/common/ToastStack.vue'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import { useI18n } from '@/composables/useI18n'
import { useSidebar } from '@/composables/useSidebar'
import { useToast } from '@/composables/useToast'
import httpClient from '@/utils/httpClient'
import { getAppBasePath, submitPostNavigation } from '@/utils/globalCsrf'
import { toSafeHref, toSafeSameOriginHref } from '@/utils/formatters'

const { t } = useI18n()
const { isMobileOpen } = useSidebar()
const { showToast } = useToast()
const STORAGE_KEY = 'ci4_cookie_consent_v2'

const siteCfg = window.__SITE_SETTINGS__ || {}
const siteFooter = ref(siteCfg.siteFooter || `© ${new Date().getFullYear()} ${siteCfg.siteTitle || t('App.fallback_brand.title')}`)
const legalFooterLinks = ref(Array.isArray(siteCfg.legalFooterLinks) ? siteCfg.legalFooterLinks : [])
const cookiePolicyHref = computed(() => {
  const direct = toSafeHref(siteCfg.cookiePolicyUrl, false)
  if (direct !== '#') {
    return direct
  }
  const bySlug = (slug) => legalFooterLinks.value.find((item) => String(item?.slug || '').toLowerCase() === slug)
  const target = bySlug('privacy') || bySlug('kvkk') || legalFooterLinks.value[0]
  if (!target) {
    return ''
  }
  const resolved = toSafeHref(target.url || `/legal/${target.slug}`, false)
  return resolved === '#' ? '' : resolved
})
const bannerAnnouncements = ref(Array.isArray(siteCfg.bannerAnnouncements) ? siteCfg.bannerAnnouncements : [])
const dismissingBannerIds = ref({})
const isNarrowViewport = ref(typeof window !== 'undefined' ? window.innerWidth < 1024 : false)
const regularBanners = computed(() => bannerAnnouncements.value.filter((b) => !b.requireAck))
const activeAckBanner = computed(() => bannerAnnouncements.value.find((b) => Boolean(b.requireAck)) || null)
const showCookieBanner = ref(Boolean(siteCfg.showCookieBanner ?? false))
const showCookiePrefsModal = ref(false)
const deleteModal = ref({
  isOpen: false,
  url: '',
  title: '',
  message: '',
  method: 'POST',
  itemTitle: ''
})

const cookiePrefs = ref({
  decided: false,
  necessary: true,
  functional: false,
  analytics: false,
  marketing: false
})

/**
 * Persists cookie consent preferences to localStorage and browser cookies.
 *
 * @param {'all'|'reject'|'custom'} mode Selected consent mode
 * @returns {void}
 */
const saveCookieConsent = (mode) => {
  if (mode === 'all') {
    cookiePrefs.value.functional = true
    cookiePrefs.value.analytics = true
    cookiePrefs.value.marketing = true
  } else if (mode === 'reject') {
    cookiePrefs.value.functional = false
    cookiePrefs.value.analytics = false
    cookiePrefs.value.marketing = false
  }
  cookiePrefs.value.decided = true
  const payload = {
    ...cookiePrefs.value,
    updatedAt: new Date().toISOString()
  }
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(payload))
    const secureSuffix = window.location.protocol === 'https:' ? '; Secure' : ''
    const cookiePath = getAppBasePath() || '/'
    document.cookie = `ci4_cookie_consent=${encodeURIComponent(
      JSON.stringify({
        n: 1,
        f: payload.functional ? 1 : 0,
        a: payload.analytics ? 1 : 0,
        m: payload.marketing ? 1 : 0
      })
    )}; path=${cookiePath}; max-age=31536000; SameSite=Lax${secureSuffix}`
  } catch (_) {
    // Ignore storage write errors in restricted browsing contexts
  }
  showCookiePrefsModal.value = false
}

/**
 * Resolves the TailwindAdmin alert utility class for an announcement banner type.
 *
 * @param {string} type Banner severity key
 * @returns {string} Alert CSS class
 */
const bannerAlertClass = (type) => {
  const map = {
    success: 'alert-success',
    warning: 'alert-warning',
    urgent: 'alert-error',
    info: 'alert-info'
  }
  return map[type] || 'alert-info'
}

/**
 * Resolves the PrimeIcons class for an announcement banner severity type.
 *
 * @param {string} type Banner severity key
 * @returns {string} PrimeIcons CSS class
 */
const bannerIconClass = (type) => {
  const map = {
    success: 'pi pi-check-circle',
    warning: 'pi pi-exclamation-triangle',
    urgent: 'pi pi-megaphone',
    info: 'pi pi-info-circle'
  }
  return map[type] || 'pi pi-info-circle'
}

/**
 * Checks whether a banner dismissal request is currently in flight.
 *
 * @param {number|string} bannerId Banner announcement ID
 * @returns {boolean} True while submitting
 */
const isBannerDismissing = (bannerId) => Boolean(dismissingBannerIds.value[String(bannerId)])

/**
 * Checks whether a banner link points to a cross-origin external HTTP(S) URL.
 *
 * @param {string|null|undefined} rawUrl Candidate banner link
 * @returns {boolean} True when target is an external origin HTTP(S) URL
 */
const isExternalBannerLink = (rawUrl) => {
  const clean = String(rawUrl || '').trim()
  if (!/^https?:\/\//i.test(clean) || typeof window === 'undefined' || !window.location) {
    return false
  }
  try {
    return new URL(clean, window.location.origin).origin !== window.location.origin
  } catch {
    return false
  }
}

/**
 * Dismisses a pinned announcement banner with double-click protection, awaiting server confirmation
 * for mandatory `requireAck` dialogs and rolling back on errors.
 *
 * @param {Record<string, any>} item Banner item descriptor
 * @returns {Promise<void>}
 */
const dismissTopBanner = async (item) => {
  if (!item) {
    return
  }
  const idKey = String(item.id)
  if (dismissingBannerIds.value[idKey]) {
    return
  }

  const previousBanners = [...bannerAnnouncements.value]
  const safeMarkUrl = item.markReadUrl ? toSafeHref(item.markReadUrl, false) : '#'
  if (safeMarkUrl === '#') {
    bannerAnnouncements.value = previousBanners.filter((b) => Number(b.id) !== Number(item.id))
    return
  }

  dismissingBannerIds.value = { ...dismissingBannerIds.value, [idKey]: true }
  if (!item.requireAck) {
    bannerAnnouncements.value = previousBanners.filter((b) => Number(b.id) !== Number(item.id))
  }

  try {
    const res = await httpClient.post(safeMarkUrl, {})
    const json = res?.data || null
    if (json?.status === 'error') {
      throw new Error('Banner mark-read failed')
    }
    if (Array.isArray(json?.userMenuTabs)) {
      window.__USER_MENU_TABS__ = json.userMenuTabs
      window.dispatchEvent(new CustomEvent('usermenu-tabs-updated', { detail: { tabs: json.userMenuTabs } }))
    }
    if (Array.isArray(json?.bannerAnnouncements)) {
      bannerAnnouncements.value = json.bannerAnnouncements
      if (window.__SITE_SETTINGS__) {
        window.__SITE_SETTINGS__.bannerAnnouncements = json.bannerAnnouncements
      }
    } else if (item.requireAck) {
      bannerAnnouncements.value = previousBanners.filter((b) => Number(b.id) !== Number(item.id))
    }
  } catch {
    bannerAnnouncements.value = previousBanners
    showToast('error', t('App.status.error'), t('App.error.server_error'))
  } finally {
    const nextState = { ...dismissingBannerIds.value }
    delete nextState[idKey]
    dismissingBannerIds.value = nextState
  }
}

/**
 * Updates layout banner announcements when `banner-announcements-updated` fires.
 *
 * @param {CustomEvent} event Browser custom event
 * @returns {void}
 */
const handleBannersUpdated = (event) => {
  if (Array.isArray(event?.detail)) {
    bannerAnnouncements.value = event.detail
    if (window.__SITE_SETTINGS__) {
      window.__SITE_SETTINGS__.bannerAnnouncements = event.detail
    }
  }
}

/**
 * Closes open layout modals when pressing Escape.
 *
 * @param {KeyboardEvent} event DOM keyboard event
 * @returns {void}
 */
const handleEscapeKey = (event) => {
  if (event.key === 'Escape') {
    showCookiePrefsModal.value = false
  }
}

/**
 * Updates mobile drawer inert breakpoint tracking on viewport resize.
 *
 * @returns {void}
 */
const handleViewportResize = () => {
  isNarrowViewport.value = window.innerWidth < 1024
}

/**
 * Synchronizes layout footer text when runtime site settings are saved.
 *
 * @param {CustomEvent} event Browser custom event carrying updated site settings
 * @returns {void}
 */
const handleLayoutSettingsUpdated = (event) => {
  const detail = event?.detail
  if (!detail || typeof detail !== 'object') {
    return
  }
  if (detail.siteFooter) {
    siteFooter.value = String(detail.siteFooter)
  } else if (detail.siteTitle) {
    siteFooter.value = `© ${new Date().getFullYear()} ${String(detail.siteTitle)}`
  }
}

/**
 * Opens the global ConfirmDeleteModal when hybrid HTML fallback triggers `open-delete-modal`.
 *
 * @param {CustomEvent} event Browser custom event with `{ url, title, message, method, itemTitle }`
 * @returns {void}
 */
const handleOpenDeleteModal = (event) => {
  const detail = event?.detail || {}
  const targetUrl = String(detail.url || '')
  if (!targetUrl) {
    return
  }
  deleteModal.value = {
    isOpen: true,
    url: targetUrl,
    title: String(detail.title || ''),
    message: String(detail.message || ''),
    method: String(detail.method || 'POST').toUpperCase(),
    itemTitle: String(detail.itemTitle || '')
  }
}

/**
 * Confirms the pending global delete modal action via POST (CSRF-protected) or GET navigation.
 *
 * @returns {void}
 */
const confirmGlobalDelete = () => {
  const targetUrl = deleteModal.value.url
  const method = deleteModal.value.method
  if (!targetUrl) {
    return
  }
  if (method === 'GET') {
    const safeUrl = toSafeSameOriginHref(targetUrl)
    if (safeUrl !== '#') {
      window.location.href = safeUrl
    }
    return
  }
  submitPostNavigation(targetUrl)
}

onMounted(() => {
  window.addEventListener('banner-announcements-updated', handleBannersUpdated)
  window.addEventListener('site-settings-updated', handleLayoutSettingsUpdated)
  window.addEventListener('open-delete-modal', handleOpenDeleteModal)
  window.addEventListener('resize', handleViewportResize)
  document.addEventListener('keydown', handleEscapeKey)
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (raw) {
      const parsed = JSON.parse(raw)
      if (parsed && typeof parsed === 'object') {
        cookiePrefs.value = {
          decided: Boolean(parsed.decided),
          necessary: true,
          functional: Boolean(parsed.functional),
          analytics: Boolean(parsed.analytics),
          marketing: Boolean(parsed.marketing)
        }
      }
    }
  } catch (_) {
    // Ignore malformed or inaccessible localStorage state
  }
})

onUnmounted(() => {
  window.removeEventListener('banner-announcements-updated', handleBannersUpdated)
  window.removeEventListener('site-settings-updated', handleLayoutSettingsUpdated)
  window.removeEventListener('open-delete-modal', handleOpenDeleteModal)
  window.removeEventListener('resize', handleViewportResize)
  document.removeEventListener('keydown', handleEscapeKey)
})
</script>

<template>
  <div class="h-screen flex flex-col font-sans bg-lightgray dark:bg-dark overflow-hidden">
    <AppHeader class="shrink-0" />
    <div class="flex-1 flex overflow-hidden min-h-0">
      <AppSidebar class="lg:h-full" />
      <Backdrop />
      <main
        :inert="(isMobileOpen && isNarrowViewport) || undefined"
        class="flex-1 overflow-y-auto min-h-0 bg-lightgray dark:bg-dark p-4 sm:p-6 lg:p-8 flex flex-col justify-between"
      >
        <div class="flex-1">
          <div v-if="regularBanners.length" class="space-y-2 mb-4">
            <div
              v-for="b in regularBanners"
              :key="b.id"
              :class="bannerAlertClass(b.type)"
              class="justify-between items-start sm:items-center py-3 px-4 text-xs shadow-2xs"
            >
              <div class="flex items-start gap-2.5 min-w-0">
                <i :class="bannerIconClass(b.type)" class="text-sm shrink-0 mt-0.5"></i>
                <div class="min-w-0">
                  <div class="font-bold">{{ b.title }}</div>
                  <p class="opacity-90 mt-0.5">{{ b.message }}</p>
                </div>
              </div>
              <div class="flex items-center gap-2 shrink-0">
                <a
                  v-if="toSafeHref(b.link, true) !== '#'"
                  :href="toSafeHref(b.link, true)"
                  :target="isExternalBannerLink(b.link) ? '_blank' : undefined"
                  :rel="isExternalBannerLink(b.link) ? 'noopener noreferrer' : undefined"
                  class="btn-outline-sm text-xs"
                >
                  <i class="pi pi-external-link text-xs"></i>
                  <span>{{ b.linkLabel || b.link }}</span>
                </a>
                <button
                  type="button"
                  :disabled="isBannerDismissing(b.id)"
                  @click="dismissTopBanner(b)"
                  class="btn-outline-sm text-xs"
                >
                  <i class="pi pi-check text-xs"></i>
                  <span>{{ b.dismissLabel || t('App.action.ok') }}</span>
                </button>
              </div>
            </div>
          </div>

          <slot></slot>
        </div>

        <!-- Blocking Mandatory Acknowledgment Modal -->
        <Teleport to="body">
          <div v-if="activeAckBanner" class="modal-backdrop">
            <div
              role="dialog"
              aria-modal="true"
              aria-labelledby="vue-ack-banner-title"
              aria-describedby="vue-ack-banner-desc"
              class="modal-card max-w-lg"
            >
              <div class="section-header">
                <h3 id="vue-ack-banner-title" class="text-sm font-bold text-ld flex items-center gap-2">
                  <i :class="bannerIconClass(activeAckBanner.type)" class="text-primary"></i>
                  <span>{{ activeAckBanner.title }}</span>
                </h3>
              </div>
              <div id="vue-ack-banner-desc" :class="bannerAlertClass(activeAckBanner.type)" class="text-xs leading-relaxed">
                <span>{{ activeAckBanner.message }}</span>
              </div>
              <div class="form-actions">
                <a
                  v-if="toSafeHref(activeAckBanner.link, true) !== '#'"
                  :href="toSafeHref(activeAckBanner.link, true)"
                  :target="isExternalBannerLink(activeAckBanner.link) ? '_blank' : undefined"
                  :rel="isExternalBannerLink(activeAckBanner.link) ? 'noopener noreferrer' : undefined"
                  class="btn-outline-sm"
                >
                  <i class="pi pi-external-link text-xs"></i>
                  <span>{{ activeAckBanner.linkLabel || activeAckBanner.link }}</span>
                </a>
                <button
                  type="button"
                  :disabled="isBannerDismissing(activeAckBanner.id)"
                  @click="dismissTopBanner(activeAckBanner)"
                  class="btn-sm font-bold"
                >
                  <i class="pi pi-check text-xs"></i>
                  <span>{{ activeAckBanner.ackLabel || activeAckBanner.dismissLabel || t('App.action.ok') }}</span>
                </button>
              </div>
            </div>
          </div>
        </Teleport>

        <!-- Global Page Footer (Copyright + LegalMng Links + Cookie Preferences) -->
        <footer class="mt-8 pt-4 border-t border-ld flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-muted">
          <span>{{ siteFooter }}</span>
          <div v-if="legalFooterLinks.length" class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
            <template v-for="(item, idx) in legalFooterLinks" :key="item.slug">
              <span v-if="idx > 0" class="text-bordergray dark:text-darkborder">·</span>
              <a
                :href="toSafeHref(item.url || `/legal/${item.slug}`, false)"
                class="hover:text-primary font-medium transition-colors"
              >
                {{ item.title }}
              </a>
            </template>
            <span class="text-bordergray dark:text-darkborder">·</span>
            <button
              type="button"
              @click="showCookiePrefsModal = true"
              class="hover:text-primary font-medium transition-colors cursor-pointer"
            >
              {{ t('LegalMng.cookie_footer_link') }}
            </button>
          </div>
        </footer>
      </main>
    </div>

    <!-- KVKK & GDPR Granular Cookie Preferences Modal (4 Categories) -->
    <Teleport to="body">
      <div
        v-if="showCookiePrefsModal"
        @click.self="showCookiePrefsModal = false"
        class="modal-backdrop"
      >
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="vue-cookie-prefs-title"
          class="w-full max-w-xl rounded-md bg-white dark:bg-dark border border-ld shadow-md dark:shadow-dark-md overflow-hidden flex flex-col max-h-[88vh]"
        >
        <div class="px-6 py-4 border-b border-ld flex items-center justify-between gap-3 bg-lightgray/70 dark:bg-darkgray/20">
          <div class="flex items-center gap-2.5">
            <span class="w-8 h-8 rounded-md bg-lightprimary text-primary dark:bg-darkprimary flex items-center justify-center shrink-0">
              <i class="pi pi-sliders-h text-sm"></i>
            </span>
            <div>
              <h3 id="vue-cookie-prefs-title" class="text-sm sm:text-base font-bold text-ld">{{ t('LegalMng.cookie_banner_title') }}</h3>
              <a
                v-if="cookiePolicyHref"
                :href="cookiePolicyHref"
                class="text-xs font-semibold text-primary hover:underline"
              >
                {{ t('LegalMng.cookie_policy_link') }}
              </a>
            </div>
          </div>
          <button
            type="button"
            @click="showCookiePrefsModal = false"
            :aria-label="t('App.header.close')"
            class="p-1.5 rounded-md text-muted hover:text-ld light-dark-hoverbg cursor-pointer"
          >
            <i class="pi pi-times text-xs"></i>
          </button>
        </div>

        <div class="p-5 sm:p-6 overflow-y-auto space-y-3 text-xs">
          <div class="p-3.5 rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/20 flex items-start justify-between gap-4">
            <div class="space-y-1">
              <div class="font-bold text-ld flex items-center gap-2">
                <i class="pi pi-lock text-success text-xs"></i>
                <span>{{ t('LegalMng.cookie_cat_necessary_title') }}</span>
              </div>
              <p class="text-xs text-muted leading-relaxed">{{ t('LegalMng.cookie_cat_necessary_desc') }}</p>
            </div>
            <span class="px-2.5 py-1 rounded-md bg-lightsuccess text-successemphasis dark:bg-darksuccess dark:text-success text-xs font-bold shrink-0">
              {{ t('LegalMng.cookie_cat_necessary_badge') }}
            </span>
          </div>

          <label class="p-3.5 rounded-md border border-ld hover:border-primary/50 bg-white dark:bg-dark flex items-start justify-between gap-4 cursor-pointer transition">
            <div class="space-y-1">
              <div class="font-bold text-ld">{{ t('LegalMng.cookie_cat_func_title') }}</div>
              <p class="text-xs text-muted leading-relaxed">{{ t('LegalMng.cookie_cat_func_desc') }}</p>
            </div>
            <input v-model="cookiePrefs.functional" type="checkbox" class="form-check-input mt-1 shrink-0" />
          </label>

          <label class="p-3.5 rounded-md border border-ld hover:border-primary/50 bg-white dark:bg-dark flex items-start justify-between gap-4 cursor-pointer transition">
            <div class="space-y-1">
              <div class="font-bold text-ld">{{ t('LegalMng.cookie_cat_analytics_title') }}</div>
              <p class="text-xs text-muted leading-relaxed">{{ t('LegalMng.cookie_cat_analytics_desc') }}</p>
            </div>
            <input v-model="cookiePrefs.analytics" type="checkbox" class="form-check-input mt-1 shrink-0" />
          </label>

          <label class="p-3.5 rounded-md border border-ld hover:border-primary/50 bg-white dark:bg-dark flex items-start justify-between gap-4 cursor-pointer transition">
            <div class="space-y-1">
              <div class="font-bold text-ld">{{ t('LegalMng.cookie_cat_marketing_title') }}</div>
              <p class="text-xs text-muted leading-relaxed">{{ t('LegalMng.cookie_cat_marketing_desc') }}</p>
            </div>
            <input v-model="cookiePrefs.marketing" type="checkbox" class="form-check-input mt-1 shrink-0" />
          </label>
        </div>

        <div class="px-6 py-3.5 border-t border-ld bg-lightgray/70 dark:bg-darkgray/20 flex flex-wrap items-center justify-between gap-2">
          <button type="button" @click="saveCookieConsent('reject')" class="btn-outline text-xs">
            {{ t('LegalMng.cookie_btn_reject_all') }}
          </button>
          <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="saveCookieConsent('custom')" class="btn-outline-primary text-xs">
              {{ t('LegalMng.cookie_btn_save') }}
            </button>
            <button type="button" @click="saveCookieConsent('all')" class="btn text-xs">
              {{ t('LegalMng.cookie_btn_accept_all') }}
            </button>
          </div>
        </div>
      </div>
      </div>
    </Teleport>

    <!-- KVKK & GDPR 3-Button Cookie Banner -->
    <div
      v-if="showCookieBanner && !cookiePrefs.decided"
      role="region"
      :aria-label="t('LegalMng.cookie_banner_title')"
      class="fixed bottom-4 inset-x-4 sm:left-auto sm:right-6 sm:max-w-lg z-40 rounded-md bg-dark text-white border border-darkborder shadow-md p-5 backdrop-blur-md"
    >
      <div class="space-y-3.5">
        <div class="flex items-start gap-3">
          <span class="w-9 h-9 rounded-md bg-lightprimary text-primary flex items-center justify-center shrink-0 mt-0.5">
            <i class="pi pi-shield text-base"></i>
          </span>
          <div class="flex-1 space-y-1">
            <div class="text-xs sm:text-sm font-bold text-white flex items-center justify-between gap-2">
              <span>{{ t('LegalMng.cookie_banner_title') }}</span>
              <a v-if="cookiePolicyHref" :href="cookiePolicyHref" class="text-xs font-semibold text-primary hover:underline">
                {{ t('LegalMng.cookie_policy_link') }}
              </a>
            </div>
            <p class="text-xs text-darklink leading-relaxed">{{ t('LegalMng.cookie_banner_text') }}</p>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1">
          <button type="button" @click="showCookiePrefsModal = true" class="w-full px-3 py-2 rounded-md border border-darkborder hover:border-primary/60 bg-darkgray/40 hover:bg-darkgray/70 text-darklink text-xs font-semibold transition cursor-pointer text-center">
            {{ t('LegalMng.cookie_btn_manage') }}
          </button>
          <button type="button" @click="saveCookieConsent('reject')" class="w-full px-3 py-2 rounded-md border border-darkborder hover:border-primary/60 bg-darkgray/40 hover:bg-darkgray/70 text-white text-xs font-bold transition cursor-pointer text-center">
            {{ t('LegalMng.cookie_btn_reject_all') }}
          </button>
          <button type="button" @click="saveCookieConsent('all')" class="w-full btn text-xs">
            {{ t('LegalMng.cookie_btn_accept_all') }}
          </button>
        </div>
      </div>
    </div>

    <ConfirmDeleteModal
      v-model:isOpen="deleteModal.isOpen"
      :title="deleteModal.title"
      :message="deleteModal.message"
      :itemTitle="deleteModal.itemTitle"
      @confirm="confirmGlobalDelete"
    />
    <ToastStack />
  </div>
</template>
