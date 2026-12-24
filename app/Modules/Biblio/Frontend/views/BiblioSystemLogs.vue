<script setup>
/**
 * BiblioSystemLogs.vue (Standalone Activity Logs & Audit Trail Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API   : `BiblioSystemApiController::logs()` (`POST /bibliosystem/api/logs`)
 * - SSR Hydration : `window.vueModule === 'bibliosystemlogs'`, `window.vueData`, `window.vueTotal`,
 *                   `window.vuePerPage`, `window.vueSearch`, `window.vueSelectedModule`, `window.vueSelectedAction`, `window.vueFlash`
 * - MPA Cache     : `biblioMemoryCache.logs` (0ms instant navigation)
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import biblioHttp, { isBiblioCancel } from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { biblioMemoryCache, invalidateBiblioCache } from '../utils/biblioCache'
import {
  useToast, consumeBiblioWindowFlash, buildPageNavBtns, formatAuditVal, formatAuditDiffValue
} from '../utils/biblioHelpers'

const { t } = useI18n()
const { addToast, showToast } = useToast()

/**
 * Normalizes a raw `ActivityLog` entity payload (from SSR `window.vueData` or `POST /bibliosystem/api/logs`)
 * so `parsedDetails` and `logRecordName` are always populated for the table and diff modal.
 *
 * @param {Record<string, any>} row
 * @returns {Record<string, any>}
 */
const normalizeLogRow = (row) => {
  if (!row || typeof row !== 'object') return {}
  let parsed = row.parsedDetails && typeof row.parsedDetails === 'object' ? row.parsedDetails : null
  if (!parsed && row.details) {
    if (typeof row.details === 'object') {
      parsed = row.details
    } else if (typeof row.details === 'string') {
      try {
        const decoded = JSON.parse(row.details)
        if (decoded && typeof decoded === 'object') {
          parsed = decoded
        }
      } catch {
        parsed = null
      }
    }
  }
  if (parsed && typeof parsed === 'object' && '_integrity' in parsed) {
    const { _integrity, ...cleanParsed } = parsed
    parsed = cleanParsed
  }
  const newFields = parsed?.new && typeof parsed.new === 'object' ? parsed.new : null
  const recordName = row.logRecordName
    || parsed?.name
    || parsed?.title
    || newFields?.name
    || newFields?.member_card_no
    || (row.record_id ? `#${row.record_id}` : '-')
  return {
    ...row,
    parsedDetails: parsed,
    logRecordName: recordName
  }
}

// SSR Hydration + MPA Memory Cache for 0ms instant render
const hadServerFilter = Boolean(window.vueSearch || window.vueSelectedModule || window.vueSelectedAction)
const ssrLogs = window.vueModule === 'bibliosystemlogs' && Array.isArray(window.vueData)
  ? window.vueData.map(normalizeLogRow)
  : null
const ssrTotal = ssrLogs !== null ? (Number(window.vueTotal) || ssrLogs.length) : 0
if (ssrLogs !== null) {
  if (!hadServerFilter) {
    biblioMemoryCache.logs = [...ssrLogs]
  }
  window.vueData = null
  window.vueModule = null
  window.vueTotal = null
}
const cachedInitialLogs = (!hadServerFilter && ssrLogs) || biblioMemoryCache.logs || null

// Filter State (Rule 3: Start clean on fresh load)
const searchQuery = ref('')
const selectedModule = ref('')
const selectedAction = ref('')
window.vueSearch = null
window.vueSelectedModule = null
window.vueSelectedAction = null

const loading = ref(cachedInitialLogs === null)
const logs = ref(cachedInitialLogs ? [...cachedInitialLogs] : [])
const fallbackLogsTotal = cachedInitialLogs ? cachedInitialLogs.length : 0
const totalRecords = ref(!hadServerFilter && ssrLogs !== null ? ssrTotal : fallbackLogsTotal)
const page = ref(1)
const limit = ref(Number(window.vuePerPage || 10))
if (window.vuePerPage !== undefined) {
  window.vuePerPage = null
}

const detailModalOpen = ref(false)
const activeLog = ref(null)
const autoPurgeModalOpen = ref(false)
const purging = ref(false)

const ssrPerms = window.vuePermissions && typeof window.vuePermissions === 'object' ? window.vuePermissions : {}
const permissions = ref({
  canAutoPurge: Boolean(ssrPerms.canAutoPurge),
  canTrash: Boolean(ssrPerms.canTrash)
})
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

/**
 * Opens the JSON diff detail modal for the selected activity log row.
 *
 * @param {Record<string, any>} log
 * @returns {void}
 */
const openDetailModal = (log) => {
  activeLog.value = log
  detailModalOpen.value = true
}

/**
 * Formats an old/new audit diff value for display inside the detail modal.
 *
 * @param {unknown} val
 * @returns {string}
 */
const formatDiffVal = (val) => formatAuditVal(val, t)

const totalPages = computed(() => Math.ceil(totalRecords.value / limit.value) || 1)
const pageNavBtns = computed(() => buildPageNavBtns(page.value, totalPages.value, t, 'Book'))
const startRecord = computed(() => totalRecords.value === 0 ? 0 : (page.value - 1) * limit.value + 1)
const endRecord = computed(() => Math.min(page.value * limit.value, totalRecords.value))

let logsController = null

/**
 * Fetches paginated activity logs from `POST /bibliosystem/api/logs`.
 *
 * @param {{ silent?: boolean }} [opts={}]
 * @returns {Promise<void>}
 */
const fetchLogs = async ({ silent = false } = {}) => {
  if (logsController) {
    logsController.abort()
  }
  const controller = new AbortController()
  logsController = controller

  if (!silent) {
    loading.value = true
  }
  try {
    const params = new URLSearchParams()
    params.append('page', page.value)
    params.append('limit', limit.value)
    if (searchQuery.value.trim()) {
      params.append('search', searchQuery.value.trim())
    }
    if (selectedModule.value) {
      params.append('module', selectedModule.value)
    }
    if (selectedAction.value) {
      params.append('action', selectedAction.value)
    }

    const res = await biblioHttp.post(BIBLIO_API.system.logs, params, { signal: controller.signal })
    if (controller !== logsController) {
      return
    }
    if (res.data && res.data.success) {
      const serverPage = Number(res.data.page)
      if (serverPage >= 1 && serverPage !== page.value) {
        page.value = serverPage
      }
      logs.value = (res.data.logs || []).map(normalizeLogRow)
      totalRecords.value = Number(res.data.total ?? 0)
      if (res.data.permissions && typeof res.data.permissions === 'object') {
        permissions.value = {
          canAutoPurge: Boolean(res.data.permissions.canAutoPurge),
          canTrash: Boolean(res.data.permissions.canTrash)
        }
      }
      if (page.value === 1 && !searchQuery.value.trim() && !selectedModule.value && !selectedAction.value) {
        biblioMemoryCache.logs = [...logs.value]
      }
    }
  } catch (err) {
    if (isBiblioCancel(err)) return
    addToast({
      type: 'error',
      title: t('Book.toast.error.title'),
      message: t('BiblioSystem.logs.load_failed')
    })
  } finally {
    if (controller === logsController) {
      loading.value = false
      logsController = null
    }
  }
}

// Rule 4: Pagination safety watcher
watch(totalPages, (newPages) => {
  if (page.value > newPages) {
    page.value = newPages
    fetchLogs({ silent: true })
  }
})

/**
 * Navigates to the specified page number and reloads logs.
 *
 * @param {number} newPage
 * @returns {void}
 */
const goToPage = (newPage) => {
  if (newPage >= 1 && newPage <= totalPages.value) {
    page.value = newPage
    fetchLogs()
  }
}

/**
 * Resets pagination to page 1 when the per-page limit changes.
 *
 * @returns {void}
 */
const onLimitChange = () => {
  page.value = 1
  fetchLogs()
}

/**
 * Applies current search/module/action filters starting from page 1.
 *
 * @returns {void}
 */
const handleSearch = () => {
  page.value = 1
  fetchLogs()
}

/**
 * Clears all search/module/action filters and reloads page 1.
 *
 * @returns {void}
 */
const resetFilters = () => {
  searchQuery.value = ''
  selectedModule.value = ''
  selectedAction.value = ''
  page.value = 1
  fetchLogs()
}

/**
 * Executes the 30-day auto-purge maintenance action (`POST /bibliosystem/autopurge`).
 *
 * @returns {Promise<void>}
 */
const handleConfirmAutoPurge = async () => {
  if (purging.value) return
  purging.value = true
  try {
    const res = await biblioHttp.post(BIBLIO_API.system.autoPurge)
    if (res.data && res.data.success) {
      invalidateBiblioCache({ all: true })
      addToast({
        type: 'success',
        title: t('Book.toast.success.title'),
        message: res.data.message
      })
      autoPurgeModalOpen.value = false
      fetchLogs()
    } else {
      addToast({
        type: 'error',
        title: t('Book.toast.error.title'),
        message: res.data?.message || t('BiblioSystem.trash.purge_error')
      })
    }
  } catch (err) {
    addToast({
      type: 'error',
      title: t('Book.toast.error.title'),
      message: err.response?.data?.message || t('BiblioSystem.trash.purge_error')
    })
  } finally {
    purging.value = false
  }
}

/**
 * Returns localized label and badge class for an activity log module identifier.
 *
 * @param {string} mod
 * @returns {{ label: string, class: string }}
 */
const moduleBadge = (mod) => {
  if (mod === 'biblio_books') return { label: t('Book.module_name'), class: 'badge-md' }
  if (mod === 'biblio_authors') return { label: t('Author.module_name'), class: 'badge-info' }
  if (mod === 'biblio_categories') return { label: t('Category.module_name'), class: 'badge-warning' }
  if (mod === 'biblio_book_images') return { label: t('Book.gallery_title'), class: 'badge-md' }
  if (mod === 'biblio_singing_days') return { label: t('Book.singing_days'), class: 'badge-success' }
  if (mod === 'biblio_user_profiles') return { label: t('BiblioAddTabs.profile_tab.title'), class: 'badge-info' }
  if (mod === 'biblio_system' || mod === 'system') return { label: t('BiblioSystem.logs.system'), class: 'badge-neutral' }
  return { label: mod, class: 'badge-neutral' }
}

/**
 * Returns localized label and badge class for an activity log action identifier.
 *
 * @param {string} act
 * @returns {{ label: string, class: string }}
 */
const actionBadge = (act) => {
  if (act === 'create') return { label: t('BiblioSystem.logs.act_create'), class: 'badge-success' }
  if (act === 'update') return { label: t('BiblioSystem.logs.act_update'), class: 'badge-warning' }
  if (act === 'delete') return { label: t('BiblioSystem.logs.act_delete'), class: 'badge-error' }
  if (act === 'restore') return { label: t('BiblioSystem.logs.act_restore'), class: 'badge-md' }
  if (act === 'purge') return { label: t('BiblioSystem.logs.act_force_delete'), class: 'badge-error' }
  if (act === 'maintenance') return { label: t('BiblioSystem.logs.action_maintenance'), class: 'badge-neutral' }
  return { label: act, class: 'badge-neutral' }
}

/**
 * Closes open modals when Escape key is pressed.
 *
 * @param {KeyboardEvent} e
 * @returns {void}
 */
const onKeydown = (e) => {
  if (e.key === 'Escape') {
    if (detailModalOpen.value) {
      detailModalOpen.value = false
    } else if (autoPurgeModalOpen.value && !purging.value) {
      autoPurgeModalOpen.value = false
    }
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  consumeBiblioWindowFlash(showToast, t)
  if (ssrLogs === null || hadServerFilter) {
    fetchLogs({ silent: cachedInitialLogs !== null })
  }
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  if (logsController) {
    logsController.abort()
  }
})
</script>

<template>
  <div class="py-4 space-y-6">
    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb
      icon="pi pi-history"
      :pageTitle="t('BiblioSystem.logs.title')"
      :items="[
        { title: t('Book.home'), url: '/dashboard' },
        { title: t('Book.module_name'), url: '/bibliobook' },
        { title: t('BiblioSystem.logs.title') }
      ]"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <button v-if="permissions.canAutoPurge" type="button" @click="autoPurgeModalOpen = true" class="btn-light-warning">
            <i class="pi pi-bolt text-xs"></i>
            <span>{{ t('BiblioSystem.logs.autopurge_btn') }}</span>
          </button>

          <a v-if="permissions.canTrash" href="/bibliosystem/trash" class="btn-light-error">
            <i class="pi pi-trash text-xs"></i>
            <span>{{ t('BiblioSystem.trash.title') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Filters Toolbar -->
    <div class="card p-3.5 sm:p-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
        <div class="sm:col-span-2 lg:col-span-5 relative">
          <i class="pi pi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
          <input
            type="text"
            v-model="searchQuery"
            :placeholder="t('BiblioSystem.logs.search_placeholder')"
            @keyup.enter="handleSearch"
            class="form-control h-10 pl-9 pr-4 text-xs"
          />
        </div>
        <div class="lg:col-span-3 relative">
          <select v-model="selectedModule" @change="handleSearch" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option value="">{{ t('BiblioSystem.logs.all_modules') }}</option>
            <option value="biblio_books">{{ t('Book.module_name') }}</option>
            <option value="biblio_authors">{{ t('Author.module_name') }}</option>
            <option value="biblio_categories">{{ t('Category.module_name') }}</option>
            <option value="biblio_book_images">{{ t('Book.gallery_title') }}</option>
            <option value="biblio_singing_days">{{ t('Book.singing_days') }}</option>
            <option value="biblio_user_profiles">{{ t('BiblioAddTabs.profile_tab.title') }}</option>
            <option value="biblio_system">{{ t('BiblioSystem.logs.system') }}</option>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted">
            <i class="pi pi-chevron-down text-xs"></i>
          </span>
        </div>
        <div class="lg:col-span-2 relative">
          <select v-model="selectedAction" @change="handleSearch" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option value="">{{ t('BiblioSystem.logs.all_actions') }}</option>
            <option value="create">{{ t('BiblioSystem.logs.action_create') }}</option>
            <option value="update">{{ t('BiblioSystem.logs.action_update') }}</option>
            <option value="delete">{{ t('BiblioSystem.logs.action_delete') }}</option>
            <option value="restore">{{ t('BiblioSystem.logs.action_restore') }}</option>
            <option value="purge">{{ t('BiblioSystem.logs.action_purge') }}</option>
            <option value="maintenance">{{ t('BiblioSystem.logs.action_maintenance') }}</option>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted">
            <i class="pi pi-chevron-down text-xs"></i>
          </span>
        </div>
        <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
          <button type="button" @click="handleSearch" class="btn flex-1 h-10 text-xs font-medium">
            <i class="pi pi-search text-xs"></i>
            <span>{{ t('Book.search') }}</span>
          </button>
          <button type="button" @click="resetFilters" class="btn-outline w-10 h-10 p-0 shrink-0" :title="t('Book.reset')">
            <i class="pi pi-refresh text-xs"></i>
          </button>
        </div>
      </div>
    </div>

    <!-- Top Pagination Bar -->
    <div class="card flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 sm:px-5 py-3 text-xs text-muted">
      <div class="flex flex-wrap items-center gap-3">
        <div class="flex items-center gap-1.5">
          <span class="font-medium">{{ t('Book.per_page') }}</span>
          <select
            :value="limit"
            @change="(e) => { limit = Number(e.target.value); onLimitChange() }"
            class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer"
          >
            <option v-for="n in [10, 15, 20, 50, 100]" :key="n" :value="n">{{ n }}</option>
          </select>
        </div>
        <span>{{ t('Book.total_records').replace('{0}', totalRecords).replace('{1}', `${startRecord} - ${endRecord}`) }}</span>
      </div>
      <div class="flex items-center gap-1">
        <button v-for="btn in pageNavBtns.slice(0, 2)" :key="`top-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title">
          <i :class="btn.icon"></i>
        </button>
        <span class="px-3 text-xs font-medium text-ld">{{ t('Book.pagination.page') }} {{ page }} / {{ totalPages }}</span>
        <button v-for="btn in pageNavBtns.slice(2)" :key="`top-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title">
          <i :class="btn.icon"></i>
        </button>
      </div>
    </div>

    <!-- Table Card -->
    <div class="card overflow-hidden">
      <div class="max-w-full overflow-x-auto custom-scrollbar">
        <table class="min-w-215 w-full border-collapse text-left text-sm text-muted">
          <thead>
            <tr class="table-header-row">
              <th class="w-16 px-4 py-3.5">{{ t('BiblioSystem.logs.col_id') }}</th>
              <th class="w-40 px-4 py-3.5">{{ t('BiblioSystem.logs.col_user') }}</th>
              <th class="w-36 px-4 py-3.5">{{ t('BiblioSystem.logs.col_module') }}</th>
              <th class="w-32 px-4 py-3.5">{{ t('BiblioSystem.logs.col_action') }}</th>
              <th class="w-24 px-4 py-3.5">{{ t('BiblioSystem.logs.col_record_id') }}</th>
              <th class="px-4 py-3.5">{{ t('BiblioSystem.logs.col_details') }}</th>
              <th class="w-36 px-4 py-3.5">{{ t('BiblioSystem.logs.col_ip') }}</th>
              <th class="w-40 px-4 py-3.5">{{ t('BiblioSystem.logs.col_date') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder">
            <tr v-if="loading">
              <td colspan="8" class="px-5 py-8 text-center text-muted">
                <div class="flex items-center justify-center gap-2">
                  <i class="pi pi-spin pi-spinner text-primary text-lg"></i>
                  <span>{{ t('Book.loading') }}</span>
                </div>
              </td>
            </tr>

            <tr v-else-if="logs.length === 0">
              <td colspan="8" class="py-14 px-4 text-center">
                <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                  <div class="w-14 h-14 rounded-xl bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center mb-4">
                    <i class="pi pi-history text-xl"></i>
                  </div>
                  <h3 class="text-sm font-bold text-ld mb-1">{{ t('BiblioSystem.logs.not_found') }}</h3>
                  <p class="text-xs text-muted mb-4 text-center">{{ t('Book.no_records') }}</p>
                  <button
                    v-if="searchQuery || selectedModule || selectedAction"
                    type="button"
                    @click="resetFilters"
                    class="btn-outline h-9 px-4 text-xs font-medium cursor-pointer"
                  >
                    <i class="pi pi-refresh text-xs"></i>
                    <span>{{ t('Book.reset') }}</span>
                  </button>
                </div>
              </td>
            </tr>

            <tr v-else v-for="log in logs" :key="log.id" class="table-row">
              <td class="px-4 py-3 font-mono text-xs text-muted">
                #{{ log.id }}
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <span class="w-7 h-7 rounded-full bg-lightprimary dark:bg-darkprimary text-primary font-semibold text-xs flex items-center justify-center shrink-0">
                    {{ (log.username || t('BiblioSystem.logs.system')).charAt(0).toLocaleUpperCase('tr') }}
                  </span>
                  <div class="min-w-0">
                    <span class="font-medium text-xs text-ld truncate max-w-30 block">
                      {{ log.username || t('BiblioSystem.logs.system') }}
                    </span>
                    <span v-if="log.email" class="text-xs text-muted truncate max-w-36 block">
                      {{ log.email }}
                    </span>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3">
                <span :class="moduleBadge(log.module).class">
                  {{ moduleBadge(log.module).label }}
                </span>
              </td>
              <td class="px-4 py-3">
                <span :class="actionBadge(log.action).class">
                  {{ actionBadge(log.action).label }}
                </span>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-muted">
                #{{ Number(log.record_id || 0) }}
              </td>
              <td class="px-4 py-3">
                <button
                  v-if="log.parsedDetails && (log.parsedDetails.changes || log.parsedDetails.new)"
                  type="button"
                  @click="openDetailModal(log)"
                  class="btn-light-info"
                >
                  <i class="pi pi-eye text-xs"></i>
                  <span>{{ log.parsedDetails.changes ? t('BiblioSystem.logs.fields_changed').replace('{0}', Object.keys(log.parsedDetails.changes).length) : t('BiblioSystem.logs.new_record_data') }}</span>
                </button>
                <span v-else-if="log.parsedDetails?.name || log.parsedDetails?.message" class="text-xs font-medium text-ld">
                  {{ log.parsedDetails.name || log.parsedDetails.message }}
                </span>
                <span v-else class="text-muted text-xs truncate block max-w-xs">
                  {{ log.details || '-' }}
                </span>
              </td>
              <td class="px-4 py-3">
                <span class="badge-neutral font-mono">{{ log.ip_address || '-' }}</span>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-muted whitespace-nowrap">
                {{ log.created_at || '-' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Bottom Pagination Bar -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-t border-ld bg-lightgray/50 dark:bg-darkgray/30 px-4 sm:px-5 py-3.5 text-xs text-muted">
        <div class="flex flex-wrap items-center gap-3">
          <div class="flex items-center gap-1.5">
            <span class="font-medium">{{ t('Book.per_page') }}</span>
            <select
              :value="limit"
              @change="(e) => { limit = Number(e.target.value); onLimitChange() }"
              class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer"
            >
              <option v-for="n in [10, 15, 20, 50, 100]" :key="n" :value="n">{{ n }}</option>
            </select>
          </div>
          <span>{{ t('Book.total_records').replace('{0}', totalRecords).replace('{1}', `${startRecord} - ${endRecord}`) }}</span>
        </div>
        <div class="flex items-center gap-1">
          <button v-for="btn in pageNavBtns.slice(0, 2)" :key="`bot-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title">
            <i :class="btn.icon"></i>
          </button>
          <span class="px-3 text-xs font-medium text-ld">{{ t('Book.pagination.page') }} {{ page }} / {{ totalPages }}</span>
          <button v-for="btn in pageNavBtns.slice(2)" :key="`bot-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title">
            <i :class="btn.icon"></i>
          </button>
        </div>
      </div>
    </div>

    <!-- Log Details Diff Modal -->
    <div v-if="detailModalOpen && activeLog" class="modal-backdrop z-9999" @click.self="detailModalOpen = false">
      <div class="modal-card max-w-2xl p-6 space-y-4 max-h-[85vh] flex flex-col">
        <div class="flex items-center justify-between border-b border-ld pb-3">
          <div class="flex items-center gap-2.5">
            <span class="w-8 h-8 rounded-lg bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center">
              <i class="pi pi-history text-sm"></i>
            </span>
            <div>
              <h3 class="text-sm font-bold text-ld">{{ t('BiblioSystem.logs.detail_modal_title') }} (#{{ activeLog.id }})</h3>
              <p class="text-xs text-muted">
                {{ activeLog.username || t('BiblioSystem.logs.system') }} • {{ moduleBadge(activeLog.module).label }} • <span class="font-mono">{{ activeLog.ip_address || '-' }}</span> • {{ activeLog.created_at }}
              </p>
            </div>
          </div>
          <button type="button" @click="detailModalOpen = false" class="text-muted hover:text-ld cursor-pointer">
            <i class="pi pi-times text-xs"></i>
          </button>
        </div>

        <div class="overflow-y-auto custom-scrollbar flex-1 space-y-3 pr-1">
          <!-- Field Changes Comparison Table -->
          <div v-if="activeLog.parsedDetails?.changes" class="overflow-x-auto rounded-lg border border-ld">
            <table class="w-full text-left text-xs border-collapse">
              <thead>
                <tr class="table-header-row">
                  <th class="px-3.5 py-2.5">{{ t('BiblioSystem.logs.col_field') }}</th>
                  <th class="px-3.5 py-2.5">{{ t('BiblioSystem.logs.col_old_val') }}</th>
                  <th class="px-3.5 py-2.5">{{ t('BiblioSystem.logs.col_new_val') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-border dark:divide-darkborder">
                <tr v-for="(diff, field) in activeLog.parsedDetails.changes" :key="field">
                  <td class="px-3.5 py-2.5 font-mono font-semibold text-ld">{{ field }}</td>
                  <td class="px-3.5 py-2.5 font-mono text-error line-through break-all">{{ formatAuditDiffValue(diff, 'old', t) }}</td>
                  <td class="px-3.5 py-2.5 font-mono text-success font-semibold break-all">{{ formatAuditDiffValue(diff, 'new', t) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Newly Created Fields Table -->
          <div v-if="activeLog.parsedDetails?.new" class="overflow-x-auto rounded-lg border border-ld">
            <table class="w-full text-left text-xs border-collapse">
              <thead>
                <tr class="table-header-row">
                  <th class="px-3.5 py-2.5">{{ t('BiblioSystem.logs.col_field') }}</th>
                  <th class="px-3.5 py-2.5">{{ t('BiblioSystem.logs.col_val') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-border dark:divide-darkborder">
                <tr v-for="(val, field) in activeLog.parsedDetails.new" :key="field">
                  <td class="px-3.5 py-2.5 font-mono font-semibold text-ld">{{ field }}</td>
                  <td class="px-3.5 py-2.5 font-mono text-ld break-all">{{ formatDiffVal(val) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="form-actions">
          <button type="button" @click="detailModalOpen = false" class="btn-outline">
            {{ t('BiblioSystem.logs.close') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Auto-Purge Confirmation Modal -->
    <div v-if="autoPurgeModalOpen" class="modal-backdrop z-9999" @click.self="() => { if (!purging) autoPurgeModalOpen = false }">
      <div class="modal-card max-w-md p-6 text-center space-y-5">
        <div class="w-14 h-14 rounded-full bg-lightwarning dark:bg-darkwarning text-warning flex items-center justify-center mx-auto">
          <i class="pi pi-bolt text-2xl"></i>
        </div>
        <div class="space-y-2">
          <h3 class="text-lg font-semibold text-ld">{{ t('BiblioSystem.logs.autopurge_title') }}</h3>
          <p class="text-xs text-muted">
            {{ t('BiblioSystem.logs.autopurge_desc') }}
          </p>
        </div>
        <div class="form-actions sm:justify-center">
          <button type="button" :disabled="purging" @click="autoPurgeModalOpen = false" class="btn-outline w-full sm:w-auto flex-1">
            {{ t('Book.cancel') }}
          </button>
          <button type="button" :disabled="purging" @click="handleConfirmAutoPurge" class="btn-md bg-warning hover:bg-warningemphasis w-full sm:w-auto flex-1">
            <i :class="purging ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i>
            <span>{{ t('BiblioSystem.logs.autopurge_confirm') }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
