<script setup>
/**
 * LegalView.vue (LegalMng Public Legal Documents & KVKK Viewer)
 *
 * Displays public legal documents (KVKK, Terms of Use, Privacy, Cookie Policy)
 * with tab switching, popstate synchronization, and print support.
 */
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { usePageRouter, navigateTo } from '@/composables/usePageRouter'
import { useI18n } from '@/composables/useI18n'
import { toSafeHref } from '@/utils/formatters'
import { withAppBasePath } from '@/utils/globalCsrf'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { legalmngFetchJson, isLegalMngCancel } from '../utils/legalmngHttp'
import LEGALMNG_API from '../utils/legalmngApi'

const { currentPage: routeSlug } = usePageRouter()
const { t } = useI18n()

const ssrState = (typeof window !== 'undefined' && window.__LEGAL_PUBLIC_STATE__) ? window.__LEGAL_PUBLIC_STATE__ : null
if (typeof window !== 'undefined' && window.__LEGAL_PUBLIC_STATE__) {
  window.__LEGAL_PUBLIC_STATE__ = null
}

const siteTitle = ref(ssrState?.siteTitle || t('App.fallback_brand.title'))
const activeLang = ref(ssrState?.activeLang || document.documentElement.lang || 'tr')
const pages = ref(Array.isArray(ssrState?.pages) ? ssrState.pages : [])
const canManage = ref(Boolean(ssrState?.canManage))
const activeSlug = ref(ssrState?.currentPage?.slug || routeSlug.value || 'kvkk')

let listController = null

/**
 * Resolve the currently selected public legal document.
 *
 * @returns {Object}
 */
const activeDoc = computed(() => {
  const target = String(activeSlug.value || '').toLowerCase()
  return (
    pages.value.find((p) => String(p.slug || '').toLowerCase() === target) ||
    pages.value[0] ||
    ssrState?.currentPage || {
      slug: activeSlug.value,
      title: '',
      content: ''
    }
  )
})

/**
 * Synchronize `activeSlug` from browser URL path when navigating history (`popstate`).
 *
 * @returns {void}
 */
const syncSlugFromLocation = () => {
  if (typeof window === 'undefined') {
    return
  }
  const pathParts = window.location.pathname.split('/').filter(Boolean)
  const legalIdx = pathParts.lastIndexOf('legal')
  if (legalIdx >= 0 && pathParts[legalIdx + 1]) {
    activeSlug.value = decodeURIComponent(pathParts[legalIdx + 1]).toLowerCase()
  }
}

/**
 * Switch the active legal document tab and push updated history URL.
 *
 * @param {string} slug Legal document slug
 * @returns {void}
 */
const selectTab = (slug) => {
  activeSlug.value = String(slug || '').toLowerCase()
  const matched = pages.value.find((p) => String(p.slug || '').toLowerCase() === activeSlug.value)
  const nextUrl = toSafeHref(matched?.url || `/legal/${activeSlug.value}`, false)
  if (typeof window !== 'undefined' && window.history && window.history.replaceState && nextUrl !== '#') {
    window.history.replaceState({}, '', nextUrl)
  }
  if (typeof document !== 'undefined' && activeDoc.value?.title) {
    document.title = `${activeDoc.value.title} — ${siteTitle.value}`
  }
}

/**
 * Open the browser print dialog for the currently viewed legal document.
 *
 * @returns {void}
 */
const printPage = () => {
  if (typeof window !== 'undefined' && typeof window.print === 'function') {
    window.print()
  }
}

watch(
  () => routeSlug.value,
  (newSlug) => {
    if (newSlug && newSlug !== 'list' && newSlug !== 'index') {
      activeSlug.value = String(newSlug).toLowerCase()
    }
  }
)

onMounted(async () => {
  if (typeof window !== 'undefined') {
    window.addEventListener('popstate', syncSlugFromLocation)
  }
  syncSlugFromLocation()

  listController = new AbortController()
  try {
    const { ok, data } = await legalmngFetchJson(LEGALMNG_API.publicList, { signal: listController.signal })
    if (ok && data?.success && Array.isArray(data.pages)) {
      pages.value = data.pages
      if (data.siteTitle) {
        siteTitle.value = data.siteTitle
      }
      if (data.activeLang) {
        activeLang.value = data.activeLang
      }
      if (typeof data.canManage === 'boolean') {
        canManage.value = data.canManage
      }
    }
  } catch (err) {
    if (!isLegalMngCancel(err)) {
      // Keep hydrated SSR pages
    }
  }
})

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('popstate', syncSlugFromLocation)
  }
  if (listController) {
    listController.abort()
  }
})
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <PageBreadcrumb
      icon="pi pi-verified"
      :pageTitle="activeDoc.title || t('LegalMng.page_title')"
      :subtitle="t('LegalMng.show_subtitle')"
      :items="[{ title: activeDoc.title || t('LegalMng.page_title') }]"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2 print:hidden">
          <button
            type="button"
            @click="printPage"
            class="btn-outline"
          >
            <i class="pi pi-print text-xs"></i>
            <span>{{ t('LegalMng.public_print_btn') }}</span>
          </button>

          <a
            v-if="canManage"
            :href="withAppBasePath('/legalmng')"
            @click.prevent="navigateTo('/legalmng')"
            class="btn"
          >
            <i class="pi pi-cog text-xs"></i>
            <span>{{ t('LegalMng.show_manage_btn') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Navigation Tabs across Legal Pages -->
    <nav class="tab-bar print:hidden" role="tablist">
      <button
        v-for="p in pages"
        :key="p.slug"
        type="button"
        role="tab"
        :aria-selected="activeDoc.slug === p.slug ? 'true' : 'false'"
        @click="selectTab(p.slug)"
        :class="activeDoc.slug === p.slug ? 'tab-item-active' : ''"
        class="tab-item"
      >
        <i class="pi pi-file text-xs"></i>
        <span>{{ p.title }}</span>
      </button>
    </nav>

    <!-- Document Content Card -->
    <article class="card card-body sm:p-10 space-y-6">
      <div class="border-b border-ld pb-5 page-header">
        <div>
          <span class="badge-md text-xs mb-2">
            <i class="pi pi-shield text-xs"></i>
            <span>{{ t('LegalMng.public_official_doc_badge') }}</span>
          </span>
          <h2 class="text-lg sm:text-xl font-extrabold text-ld">
            {{ activeDoc.title }}
          </h2>
        </div>
        <span class="text-xs font-medium text-muted">
          {{ siteTitle }}
        </span>
      </div>

      <div class="text-sm text-ld leading-relaxed whitespace-pre-line font-sans">{{ activeDoc.content }}</div>
    </article>
  </div>
</template>
