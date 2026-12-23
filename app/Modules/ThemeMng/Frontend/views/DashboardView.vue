<script setup>
/**
 * DashboardView.vue (ThemeMng Platform Overview & Dynamic Module Dashboard View)
 *
 * Renders the central admin dashboard with dynamically discovered module Dashboard AddTabs,
 * quick administration links, engine status, and recent audit trail entries.
 */
import { ref, computed, defineAsyncComponent, onMounted, onUnmounted } from 'vue'
import ZeroBuildHtmlFallback from '@/components/common/ZeroBuildHtmlFallback.vue'
import { useI18n } from '@/composables/useI18n'
import { usePageRouter } from '@/composables/usePageRouter'
import { useToast } from '@/composables/useToast'
import { auditBadgeClass, resolveBcp47Locale } from '@/utils/formatters'
import { withAppBasePath } from '@/utils/globalCsrf'

const { t, currentLang } = useI18n()
const { showToast } = useToast()
const { navigateTo, appMemoryCache } = usePageRouter()

// Auto-discover module Dashboard AddTab components lazily
const moduleDashTabFiles = import.meta.glob([
  '../../../../Modules/*/Frontend/views/*Tab*.vue'
])
const moduleDashTabMap = {}
for (const path in moduleDashTabFiles) {
  const compName = path.split('/').pop().replace(/\.vue$/, '')
  moduleDashTabMap[compName] = defineAsyncComponent(moduleDashTabFiles[path])
}

/**
 * Resolves a lazily loaded module Dashboard AddTab component by name.
 *
 * @param {string} compName Registered component basename
 * @returns {import('vue').Component|null} Async Vue component or null
 */
function resolveDashboardTabComponent(compName) {
  return compName && moduleDashTabMap[compName] ? moduleDashTabMap[compName] : null
}

const rawWindowData = window.vueData && Object.keys(window.vueData).length > 0 ? window.vueData : null
if (rawWindowData) {
  appMemoryCache.set('dashboard:main', { ...rawWindowData, flashError: '', flashSuccess: '' })
}
const rawData = rawWindowData || appMemoryCache.get('dashboard:main') || {}
const rawFlashError = String(rawData.flashError || '').trim()
const rawFlashSuccess = String(rawData.flashSuccess || '').trim()
if (window.vueModule === 'dashboard' && typeof window.vueData !== 'undefined') {
  window.vueData = null
}

/**
 * Resolves the TailwindAdmin dot background utility for the active brand.
 *
 * @param {string} color Brand color key
 * @returns {string}
 */
function brandDotClass(color) {
  const map = {
    emerald: 'bg-success',
    teal: 'bg-success',
    sky: 'bg-info',
    cyan: 'bg-info',
    violet: 'bg-secondary',
    purple: 'bg-secondary',
    amber: 'bg-warning',
    rose: 'bg-error'
  }
  return Object.hasOwn(map, color) ? map[color] : 'bg-primary'
}

const activeBrand = ref(rawData.activeBrand || 'default')
const brandColor = ref(rawData.brandColor || 'brand')
const siteTitle = ref(rawData.siteTitle || t('App.fallback_brand.title'))
const siteSlogan = ref(rawData.siteSlogan || '')
const isAdmin = ref(Boolean(rawData.isAdmin))
const canViewSystemStatus = ref(Boolean(rawData.canViewSystemStatus ?? rawData.isAdmin))
const engineLocked = ref(Boolean(rawData.engineLocked))
const adminShortcuts = ref(rawData.adminShortcuts || {
  users: false,
  roles: false,
  modules: false,
  menus: false,
  settings: false,
  audit: false
})
const userSummary = ref(rawData.userSummary || {
  username: '',
  groupTitle: '',
  canAnnouncements: false,
  canSupport: false
})
const hasAnyQuickAdmin = computed(() => Boolean(
  adminShortcuts.value.users
  || adminShortcuts.value.roles
  || adminShortcuts.value.modules
  || adminShortcuts.value.menus
))
const stats = ref(rawData.stats || {})
const recentLogs = ref(Array.isArray(rawData.recentLogs) ? rawData.recentLogs : [])
const systemStatus = ref(rawData.systemStatus || {})
const moduleDashboardTabs = ref(Array.isArray(rawData.moduleDashboardTabs) ? rawData.moduleDashboardTabs : [])

const urlTab = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null
const validTabKeys = ['overview', ...moduleDashboardTabs.value.map((t) => t.key)]
const initialKey = urlTab || rawData.initialTab || 'overview'
const activeDashTab = ref(validTabKeys.includes(initialKey) ? initialKey : 'overview')

/**
 * Activates a dashboard tab and synchronizes the `?tab=` URL query parameter.
 *
 * @param {string} tabKey Target dashboard tab key
 * @returns {void}
 */
function setDashTab(tabKey) {
  const safeKey = validTabKeys.includes(tabKey) ? tabKey : 'overview'
  activeDashTab.value = safeKey
  if (typeof window !== 'undefined' && window.history && window.history.replaceState) {
    const url = new URL(window.location.href)
    if (!safeKey || safeKey === 'overview') {
      url.searchParams.delete('tab')
    } else {
      url.searchParams.set('tab', safeKey)
    }
    window.history.replaceState({}, '', url.pathname + url.search + url.hash)
  }
}

/**
 * Formats a numeric counter using locale thousands separators.
 *
 * @param {number|string} val Input counter
 * @returns {string} Formatted integer string
 */
function formatNumber(val) {
  return Number(val || 0).toLocaleString(resolveBcp47Locale(currentLang.value))
}

/**
 * Returns TailwindAdmin badge utility classes for a dashboard audit action.
 *
 * @param {string} action Audit log action string
 * @returns {string} Tailwind class list
 */
function actionClass(action) {
  return auditBadgeClass(String(action || '').toLocaleLowerCase('tr'))
}

/**
 * Synchronizes `activeDashTab` when navigating with browser Back/Forward (`popstate`).
 *
 * @returns {void}
 */
function handleDashPopState() {
  const qTab = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null
  const nextKey = qTab || rawData.initialTab || 'overview'
  activeDashTab.value = validTabKeys.includes(nextKey) ? nextKey : 'overview'
}

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('popstate', handleDashPopState)
  }
  if (rawFlashError !== '') {
    showToast('error', t('App.status.error'), rawFlashError)
  }
  if (rawFlashSuccess !== '') {
    showToast('success', t('App.status.success'), rawFlashSuccess)
  }
})

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('popstate', handleDashPopState)
  }
})

/**
 * Resolves the localized display label for a dashboard audit action.
 *
 * @param {string} action Raw audit action key
 * @returns {string} Localized label
 */
function actionLabel(action) {
  const act = String(action || '').toLocaleLowerCase('tr')
  if (['create', 'update', 'delete', 'restore', 'purge'].includes(act)) {
    return t(`App.audit.act_${act}`)
  }
  return action || '-'
}
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <!-- Page Header & Breadcrumb -->
    <div class="page-header">
      <div>
        <div class="flex flex-wrap items-center gap-2.5">
          <h1 class="page-title">
            <div class="section-icon-box"><i class="pi pi-th-large text-base"></i></div>
            <span>{{ t('App.dashboard_page.title') }}</span>
          </h1>
          <span class="badge-primary">
            <span
              class="w-1.5 h-1.5 rounded-full"
              :class="brandDotClass(brandColor)"
            ></span>
            {{ siteTitle }}
          </span>
        </div>
        <nav class="mt-1">
          <ol class="breadcrumb">
            <li><a :href="withAppBasePath('/dashboard')" @click.prevent="navigateTo('/dashboard')" class="breadcrumb-link">{{ t('App.home') }}</a></li>
            <li class="text-muted">/</li>
            <li class="text-ld font-medium">{{ t('App.dashboard') }}</li>
            <template v-if="siteSlogan">
              <li class="hidden sm:inline text-bordergray dark:text-darkborder">•</li>
              <li class="hidden sm:inline text-muted">{{ siteSlogan }}</li>
            </template>
          </ol>
        </nav>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a v-if="adminShortcuts.modules" :href="withAppBasePath('/modulemng')" @click.prevent="navigateTo('/modulemng')" class="btn-outline">
          <i class="pi pi-box text-xs"></i>
          <span>{{ t('App.dashboard_page.module_management') }}</span>
        </a>
        <a v-if="adminShortcuts.settings" :href="withAppBasePath('/settings')" @click.prevent="navigateTo('/settings')" class="btn-outline">
          <i class="pi pi-sliders-h text-xs"></i>
          <span>{{ t('App.dashboard_page.system_settings') }}</span>
        </a>
      </div>
    </div>

    <!-- Dynamic Dashboard Tabs (`Config/Module.php` dashboardTabs + `Frontend/views/*Tab*.vue`) -->
    <nav v-if="moduleDashboardTabs.length > 0" class="tab-bar" role="tablist" :aria-label="t('App.dashboard_page.title')">
      <button
        type="button"
        role="tab"
        id="dash-tab-overview"
        aria-controls="dash-panel-overview"
        :aria-selected="activeDashTab === 'overview'"
        @click="setDashTab('overview')"
        :class="activeDashTab === 'overview' ? 'tab-item-active' : ''"
        class="tab-item"
      >
        <i class="pi pi-th-large text-xs"></i>
        <span>{{ t('App.dashboard_page.overview_tab') }}</span>
      </button>

      <button
        v-for="dTab in moduleDashboardTabs"
        :key="dTab.key"
        type="button"
        role="tab"
        :id="'dash-tab-' + dTab.key"
        :aria-controls="'dash-panel-' + dTab.key"
        :aria-selected="activeDashTab === dTab.key"
        @click="setDashTab(dTab.key)"
        :class="activeDashTab === dTab.key ? 'tab-item-active' : ''"
        class="tab-item"
      >
        <i :class="[dTab.icon || 'pi pi-chart-bar', 'text-xs']"></i>
        <span>{{ dTab.title }}</span>
        <span v-if="dTab.badge" class="badge-pill-primary font-mono">{{ dTab.badge }}</span>
      </button>
    </nav>

    <!-- Active Module Dashboard AddTab Content -->
    <template v-for="dTab in moduleDashboardTabs" :key="'panel-' + dTab.key">
      <div
        v-if="activeDashTab === dTab.key"
        role="tabpanel"
        :id="'dash-panel-' + dTab.key"
        :aria-labelledby="'dash-tab-' + dTab.key"
      >
        <component
          :is="resolveDashboardTabComponent(dTab.vueComponent)"
          v-if="resolveDashboardTabComponent(dTab.vueComponent)"
          :tab="dTab"
        />
        <ZeroBuildHtmlFallback
          v-else-if="dTab.fallbackHtml"
          :viewName="dTab.view || dTab.vueComponent || dTab.key"
          :html="dTab.fallbackHtml"
        />
      </div>
    </template>

    <div
      v-show="activeDashTab === 'overview'"
      role="tabpanel"
      id="dash-panel-overview"
      :aria-labelledby="moduleDashboardTabs.length > 0 ? 'dash-tab-overview' : undefined"
      class="space-y-6"
    >
      <!-- Standard User Welcome & Quick Access Card -->
      <div v-if="!isAdmin" class="card card-body">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div class="flex items-start sm:items-center gap-3">
            <div class="section-icon-box shrink-0">
              <i class="pi pi-user text-base"></i>
            </div>
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="card-title">{{ t('App.dashboard_page.welcome_title').replace('{0}', userSummary.username || '') }}</h3>
                <span v-if="userSummary.groupTitle" class="badge-primary">{{ userSummary.groupTitle }}</span>
              </div>
              <p class="card-subtitle text-xs mt-0.5">{{ t('App.dashboard_page.welcome_desc') }}</p>
            </div>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-4 pt-4 border-t border-ld">
          <a
            :href="withAppBasePath('/profile')"
            @click.prevent="navigateTo('/profile')"
            class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all"
          >
            <i class="pi pi-id-card text-primary"></i>
            <span class="text-xs font-semibold text-ld">{{ t('App.dashboard_page.quick_profile') }}</span>
          </a>
          <a
            v-if="userSummary.canAnnouncements"
            :href="withAppBasePath('/notifymng/inbox')"
            @click.prevent="navigateTo('/notifymng/inbox')"
            class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all"
          >
            <i class="pi pi-megaphone text-secondary"></i>
            <span class="text-xs font-semibold text-ld">{{ t('App.dashboard_page.quick_announcements') }}</span>
          </a>
          <a
            v-if="userSummary.canSupport"
            :href="withAppBasePath('/supportticket')"
            @click.prevent="navigateTo('/supportticket')"
            class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all"
          >
            <i class="pi pi-headphones text-success"></i>
            <span class="text-xs font-semibold text-ld">{{ t('App.dashboard_page.quick_support') }}</span>
          </a>
        </div>
      </div>

      <!-- Dynamic Module Summary Cards (`Config/Module.php` dashboardTabs) -->
      <div
        v-if="moduleDashboardTabs.length > 0"
        class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 md:gap-6"
      >
        <div
          v-for="dTab in moduleDashboardTabs"
          :key="'card-' + dTab.key"
          class="card card-body flex flex-col justify-between"
        >
          <div>
            <div class="flex items-center justify-between">
              <div class="w-12 h-12 rounded-md bg-lightprimary dark:bg-darkprimary flex items-center justify-center text-primary">
                <i :class="[dTab.icon || 'pi pi-chart-bar', 'text-lg']"></i>
              </div>
              <span v-if="dTab.badge" class="badge-primary">
                {{ dTab.badge }}
              </span>
            </div>
            <div class="mt-4">
              <span class="text-xs font-medium text-muted">{{ dTab.moduleTitle || dTab.module }}</span>
              <h3 class="text-lg font-bold text-ld mt-0.5">{{ dTab.title }}</h3>
              <p v-if="dTab.subtitle || dTab.description" class="text-xs text-muted mt-1 line-clamp-2">
                {{ dTab.subtitle || dTab.description }}
              </p>
            </div>
          </div>
          <div class="mt-4 pt-3 border-t border-ld flex items-center justify-between">
            <button
              type="button"
              @click="setDashTab(dTab.key)"
              class="text-xs font-semibold text-primary hover:text-primaryemphasis flex items-center gap-1 cursor-pointer"
            >
              <span>{{ t('App.dashboard_page.open_module_tab') }}</span>
              <i class="pi pi-chevron-right text-xs"></i>
            </button>
          </div>
        </div>
      </div>

      <!-- Core Administration & Management Quick Access -->
      <div v-if="hasAnyQuickAdmin" class="card card-body">
        <div class="flex items-center gap-3 mb-4">
          <div class="section-icon-box font-bold">
            <i class="pi pi-cog text-base"></i>
          </div>
          <div>
            <h3 class="card-title">
              {{ t('App.dashboard_page.dict_management') }}
            </h3>
            <p class="card-subtitle text-xs">
              {{ t('App.dashboard_page.dict_desc') }}
            </p>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-2">
          <a
            v-if="adminShortcuts.users"
            :href="withAppBasePath('/usermng')"
            @click.prevent="navigateTo('/usermng')"
            class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all"
          >
            <i class="pi pi-users text-primary"></i>
            <span class="text-xs font-semibold text-ld">
              {{ t('App.dashboard_page.users') }} ({{ formatNumber(stats.users) }})
            </span>
          </a>
          <a
            v-if="adminShortcuts.roles"
            :href="withAppBasePath('/rolemng')"
            @click.prevent="navigateTo('/rolemng')"
            class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all"
          >
            <i class="pi pi-shield text-error"></i>
            <span class="text-xs font-semibold text-ld">
              {{ t('App.dashboard_page.roles_permissions') }}
            </span>
          </a>
          <a
            v-if="adminShortcuts.modules"
            :href="withAppBasePath('/modulemng')"
            @click.prevent="navigateTo('/modulemng')"
            class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all"
          >
            <i class="pi pi-box text-secondary"></i>
            <span class="text-xs font-semibold text-ld">
              {{ t('App.dashboard_page.module_management') }} ({{ formatNumber(stats.active_modules) }})
            </span>
          </a>
          <a
            v-if="adminShortcuts.menus"
            :href="withAppBasePath('/menumng')"
            @click.prevent="navigateTo('/menumng')"
            class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all"
          >
            <i class="pi pi-list text-success"></i>
            <span class="text-xs font-semibold text-ld">
              {{ t('App.dashboard_page.menu_management') }}
            </span>
          </a>
        </div>
      </div>

      <!-- Admin System Status & Recent Activity (Audit Trail) -->
      <div v-if="canViewSystemStatus || adminShortcuts.audit" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div
          v-if="canViewSystemStatus"
          class="card card-body flex flex-col justify-between"
          :class="adminShortcuts.audit ? 'lg:col-span-4' : 'lg:col-span-12'"
        >
          <div>
            <div class="flex items-center justify-between mb-4">
              <h3 class="text-sm font-bold text-ld flex items-center gap-2">
                <i class="pi pi-server text-primary"></i>
                <span>{{ t('App.dashboard_page.system_engine_status') }}</span>
              </h3>
              <a v-if="adminShortcuts.settings" :href="withAppBasePath('/settings')" @click.prevent="navigateTo('/settings')" class="text-xs font-semibold text-primary hover:underline">
                {{ t('App.settings') }}
              </a>
            </div>
            <div class="space-y-3 text-xs">
              <div class="flex items-center justify-between py-2 border-b border-ld">
                <span class="text-muted">
                  {{ t('App.dashboard_page.active_frontend_engine') }}
                </span>
                <span
                  class="badge-primary uppercase font-bold inline-flex items-center gap-1"
                  :title="engineLocked ? t('App.dashboard_page.engine_locked_hint') : undefined"
                >
                  <i v-if="engineLocked" class="pi pi-lock text-xs" aria-hidden="true"></i>
                  <span>{{ systemStatus.engine || 'vue' }}</span>
                </span>
              </div>
              <div class="flex items-center justify-between py-2 border-b border-ld">
                <span class="text-muted">
                  {{ t('App.dashboard_page.active_platform_theme') }}
                </span>
                <span class="badge-secondary uppercase font-bold">
                  {{ activeBrand }}
                </span>
              </div>
              <div class="flex items-center justify-between py-2 border-b border-ld">
                <span class="text-muted">
                  {{ t('App.dashboard_page.maintenance_mode') }}
                </span>
                <span
                  v-if="systemStatus.maintenanceMode"
                  class="badge-warning"
                >
                  {{ t('App.active') }}
                </span>
                <span
                  v-else
                  class="badge-success"
                >
                  {{ t('App.dashboard_page.status_normal') }}
                </span>
              </div>
              <div class="flex items-center justify-between py-2">
                <span class="text-muted">
                  {{ t('App.dashboard_page.new_user_registration') }}
                </span>
                <span
                  v-if="systemStatus.allowRegistration"
                  class="badge-success"
                >
                  {{ t('App.dashboard_page.status_open') }}
                </span>
                <span
                  v-else
                  class="badge-error"
                >
                  {{ t('App.dashboard_page.status_closed') }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <div
          v-if="adminShortcuts.audit"
          class="card card-body"
          :class="canViewSystemStatus ? 'lg:col-span-8' : 'lg:col-span-12'"
        >
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-sm font-bold text-ld flex items-center gap-2">
              <i class="pi pi-history text-secondary"></i>
              <span>{{ t('App.dashboard_page.recent_activities') }}</span>
            </h3>
            <a
              :href="withAppBasePath('/auditmng')"
              @click.prevent="navigateTo('/auditmng')"
              class="text-xs font-semibold text-primary hover:underline flex items-center gap-1"
            >
              <span>{{ t('App.dashboard_page.view_all') }}</span>
              <i class="pi pi-arrow-right text-xs"></i>
            </a>
          </div>
          <div v-if="!recentLogs.length" class="empty-state">
            {{ t('App.dashboard_page.no_recent_activity') }}
          </div>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="table-header-row">
                  <th class="py-2 pr-3 font-semibold">{{ t('App.dashboard_page.col_action') }}</th>
                  <th class="py-2 px-3 font-semibold">{{ t('App.dashboard_page.col_module_record') }}</th>
                  <th class="py-2 px-3 font-semibold">{{ t('App.dashboard_page.col_user') }}</th>
                  <th class="py-2 pl-3 font-semibold text-right">{{ t('App.dashboard_page.col_date') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-border dark:divide-darkborder">
                <tr v-for="log in recentLogs" :key="log.id" class="table-row">
                  <td class="py-2.5 pr-3">
                    <span
                      class="uppercase"
                      :class="actionClass(log.action)"
                    >
                      {{ actionLabel(log.action) }}
                    </span>
                  </td>
                  <td class="py-2.5 px-3 font-medium text-ld">
                    {{ log.module || '' }} #{{ log.record_id || '' }}
                    <span v-if="log.record_title" class="text-muted"> — {{ log.record_title }}</span>
                  </td>
                  <td class="py-2.5 px-3 text-muted">
                    {{ log.user_name || t('App.system_user') }}
                  </td>
                  <td class="py-2.5 pl-3 text-right text-muted whitespace-nowrap">
                    {{ log.created_at || '' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
