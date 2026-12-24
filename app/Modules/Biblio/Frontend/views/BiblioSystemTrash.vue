<script setup>
/**
 * BiblioSystemTrash.vue (Standalone Trash Bin & Recovery Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API   : `BiblioSystemApiController` (`POST /bibliosystem/api/trash/{module}`, `POST /bibliosystem/restore/{module}/{id}`,
 *                   `POST /bibliosystem/purge/{module}/{id}`, `POST /bibliosystem/trash/bulk/{module}`, `POST /bibliosystem/autopurge`)
 * - SSR Hydration : `window.vueModule === 'bibliosystemtrash'`, `window.vueData`, `window.vueCurrentModule`,
 *                   `window.vueTrashCounts`, `window.vueTotal`, `window.vuePerPage`, `window.vueSearch`, `window.vueFlash`
 * - MPA Cache     : `biblioMemoryCache.trash[module]` & `biblioMemoryCache.trashCounts` (0ms instant navigation)
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import { useI18n } from '@/composables/useI18n'
import biblioHttp, { isBiblioCancel } from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { biblioMemoryCache, invalidateBiblioCache } from '../utils/biblioCache'
import {
  useToast, consumeBiblioWindowFlash,
  buildPageNavBtns, normalizeTrashRow
} from '../utils/biblioHelpers'

const { t } = useI18n()
const { addToast, showToast } = useToast()

const pathMatchModule = window.location.pathname.match(/\/bibliosystem\/trash\/(books|categories|authors)/i)
const currentModule = ref(window.vueCurrentModule || (pathMatchModule ? pathMatchModule[1].toLocaleLowerCase('tr') : 'books'))
if (window.vueCurrentModule) {
  window.vueCurrentModule = null
}
const hadServerSearch = Boolean(window.vueSearch)
if (window.vueSearch !== undefined) {
  window.vueSearch = null
}
const searchQuery = ref('')
const isbnLabel = t('Book.book_isbn')

// SSR Hydration + MPA Memory Cache for 0ms instant render
const ssrTrash = window.vueModule === 'bibliosystemtrash' && Array.isArray(window.vueData)
  ? window.vueData.map((r) => normalizeTrashRow(r, currentModule.value, isbnLabel))
  : null
const ssrTotal = ssrTrash !== null ? (Number(window.vueTotal) || ssrTrash.length) : 0
if (ssrTrash !== null) {
  if (!hadServerSearch) {
    biblioMemoryCache.trash[currentModule.value] = [...ssrTrash]
  }
  window.vueData = null
  window.vueModule = null
  window.vueTotal = null
}
if (window.vueTrashCounts && typeof window.vueTrashCounts === 'object') {
  biblioMemoryCache.trashCounts = { ...window.vueTrashCounts }
  window.vueTrashCounts = null
}

const cachedInitialItems = (!hadServerSearch && ssrTrash) || biblioMemoryCache.trash[currentModule.value] || null
const counts = ref(biblioMemoryCache.trashCounts ? { ...biblioMemoryCache.trashCounts } : { books: 0, categories: 0, authors: 0 })
const loading = ref(cachedInitialItems === null)
const items = ref(cachedInitialItems ? [...cachedInitialItems] : [])
const cachedItemsLen = cachedInitialItems ? cachedInitialItems.length : 0
const fallbackTrashTotal = counts.value[currentModule.value] || cachedItemsLen
const totalRecords = ref(!hadServerSearch && ssrTrash !== null ? ssrTotal : fallbackTrashTotal)
const page = ref(1)
const limit = ref(Number(window.vuePerPage || 10))
if (window.vuePerPage !== undefined) {
  window.vuePerPage = null
}

const detailModalOpen = ref(false)
const selectedItem = ref(null)
const lightboxImage = ref(null)
const autoPurgeModalOpen = ref(false)
const purging = ref(false)
const busy = ref(false)

const ssrPerms = window.vuePermissions && typeof window.vuePermissions === 'object' ? window.vuePermissions : {}
const permissions = ref({
  canAutoPurge: Boolean(ssrPerms.canAutoPurge),
  canViewLogs: Boolean(ssrPerms.canViewLogs)
})
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

const selectedIds = ref([])
/** Clears selected row IDs. @returns {void} */
const clearSelection = () => {
  selectedIds.value = []
}

const isAllSelected = computed(() => {
  if (!items.value || items.value.length === 0) {
    return false
  }
  return items.value.every((row) => selectedIds.value.includes(row.id))
})

/** Toggles selection for all rows on the current page. @returns {void} */
const toggleSelectAll = () => {
  const pageIds = items.value.map((r) => r.id)
  if (isAllSelected.value) {
    selectedIds.value = selectedIds.value.filter((id) => !pageIds.includes(id))
  } else {
    selectedIds.value = Array.from(new Set([...selectedIds.value, ...pageIds]))
  }
}

/**
 * Toggles selection state for a single trash row ID.
 *
 * @param {number} id
 * @returns {void}
 */
const toggleRowSelect = (id) => {
  const idx = selectedIds.value.indexOf(id)
  if (idx >= 0) {
    selectedIds.value.splice(idx, 1)
  } else {
    selectedIds.value.push(id)
  }
}

const totalPages = computed(() => Math.ceil(totalRecords.value / limit.value) || 1)
const pageNavBtns = computed(() => buildPageNavBtns(page.value, totalPages.value, t, 'Book'))
const startRecord = computed(() => totalRecords.value === 0 ? 0 : (page.value - 1) * limit.value + 1)
const endRecord = computed(() => Math.min(page.value * limit.value, totalRecords.value))
const totalDeletedCount = computed(() => Number(counts.value.books || 0) + Number(counts.value.authors || 0) + Number(counts.value.categories || 0))

let trashController = null

/**
 * Fetches soft-deleted records for the active module tab (`POST /bibliosystem/api/trash/{module}`).
 *
 * @param {string} [mod=currentModule.value]
 * @param {{ silent?: boolean }} [opts={}]
 * @returns {Promise<void>}
 */
const fetchTrash = async (mod = currentModule.value, { silent = false } = {}) => {
  if (trashController) {
    trashController.abort()
  }
  const controller = new AbortController()
  trashController = controller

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

    const res = await biblioHttp.post(BIBLIO_API.system.trash(mod), params, { signal: controller.signal })
    if (controller !== trashController) {
      return
    }
    if (res.data && res.data.success) {
      const resolvedMod = res.data.currentModule || mod
      currentModule.value = resolvedMod
      const serverPage = Number(res.data.page)
      if (serverPage >= 1 && serverPage !== page.value) {
        page.value = serverPage
      }
      const rawRows = res.data.records || []
      items.value = rawRows.map((r) => normalizeTrashRow(r, resolvedMod, isbnLabel))
      totalRecords.value = Number(res.data.total ?? 0)
      counts.value = res.data.trashCounts || counts.value
      if (res.data.permissions && typeof res.data.permissions === 'object') {
        permissions.value = {
          canAutoPurge: Boolean(res.data.permissions.canAutoPurge),
          canViewLogs: Boolean(res.data.permissions.canViewLogs)
        }
      }
      biblioMemoryCache.trashCounts = { ...counts.value }
      if (page.value === 1 && !searchQuery.value.trim()) {
        biblioMemoryCache.trash[resolvedMod] = [...items.value]
      }
    }
  } catch (err) {
    if (isBiblioCancel(err)) return
    addToast({ type: 'error', title: t('Book.toast.error.title'), message: t('BiblioSystem.trash.load_failed') })
  } finally {
    if (controller === trashController) {
      loading.value = false
      trashController = null
    }
  }
}

// Rule 4: Pagination safety watcher
watch(totalPages, (newPages) => {
  if (page.value > newPages) {
    page.value = newPages
    clearSelection()
    fetchTrash(currentModule.value, { silent: true })
  }
})

/**
 * Switches the active trash tab (`books` | `categories` | `authors`) with 0ms memory cache hydration.
 *
 * @param {string} mod
 * @returns {void}
 */
const switchTab = (mod) => {
  currentModule.value = mod
  page.value = 1
  clearSelection()
  window.history.replaceState(window.history.state, '', BIBLIO_API.system.trashPage(mod))
  const cachedTab = !searchQuery.value.trim() ? biblioMemoryCache.trash[mod] : null
  if (Array.isArray(cachedTab)) {
    items.value = [...cachedTab]
    totalRecords.value = counts.value[mod] || cachedTab.length
    loading.value = false
    fetchTrash(mod, { silent: true })
  } else {
    fetchTrash(mod)
  }
}

/**
 * Navigates to a specific trash page.
 *
 * @param {number} newPage
 * @returns {void}
 */
const goToPage = (newPage) => {
  if (newPage >= 1 && newPage <= totalPages.value) {
    page.value = newPage
    clearSelection()
    fetchTrash(currentModule.value)
  }
}

/** Reloads trash rows from page 1 after page size changes. @returns {void} */
const onLimitChange = () => {
  page.value = 1
  clearSelection()
  fetchTrash(currentModule.value)
}
/** Executes trash search from page 1. @returns {void} */
const handleSearch = () => {
  page.value = 1
  clearSelection()
  fetchTrash(currentModule.value)
}
/** Resets trash search filter and reloads page 1. @returns {void} */
const resetSearch = () => {
  searchQuery.value = ''
  page.value = 1
  clearSelection()
  fetchTrash(currentModule.value)
}
/** Opens the soft-deleted item detail modal. @param {Record<string, any>} item @returns {void} */
const openDetails = (item) => { selectedItem.value = item; detailModalOpen.value = true }

const purgeModal = ref({ isOpen: false, item: null, isBulk: false })
/** Opens permanent purge confirmation modal for one item. @param {Record<string, any>} item @returns {void} */
const confirmPurge = (item) => { purgeModal.value = { isOpen: true, item, isBulk: false } }

/** Opens permanent purge confirmation modal for selected items. @returns {void} */
const confirmBulkPurge = () => {
  if (selectedIds.value.length === 0) return
  purgeModal.value = {
    isOpen: true,
    item: { id: 0, type: currentModule.value, title: t('BiblioSystem.trash.selected_records').replace('{0}', selectedIds.value.length) },
    isBulk: true
  }
}

/**
 * Executes bulk restore or bulk permanent purge (`POST /bibliosystem/trash/bulk/{module}`).
 *
 * @param {'restore'|'purge'} action
 * @returns {Promise<void>}
 */
const executeBulkAction = async (action) => {
  if (selectedIds.value.length === 0 || busy.value) return
  busy.value = true
  try {
    const params = new URLSearchParams()
    params.append('bulkAction', action)
    selectedIds.value.forEach((id) => params.append('ids[]', id))

    const res = await biblioHttp.post(BIBLIO_API.system.trashBulk(currentModule.value), params)
    if (res.data && res.data.success) {
      counts.value = res.data.trashCounts || counts.value
      if (res.data.permissions && typeof res.data.permissions === 'object') {
        permissions.value = {
          canAutoPurge: Boolean(res.data.permissions.canAutoPurge),
          canViewLogs: Boolean(res.data.permissions.canViewLogs)
        }
      }
      invalidateBiblioCache({ all: true })
      addToast({ type: 'success', title: action === 'restore' ? t('BiblioSystem.trash.restore') : t('Book.toast.delete.title'), message: res.data.message })
      clearSelection()
      await fetchTrash(currentModule.value, { silent: true })
    } else {
      addToast({ type: 'error', title: t('Book.toast.error.title'), message: res.data?.message || t('Book.server_error') })
    }
  } catch (err) {
    addToast({ type: 'error', title: t('Book.toast.error.title'), message: err.response?.data?.message || t('Book.server_error') })
  } finally {
    busy.value = false
  }
}

/** Restores all currently selected trash items. @returns {Promise<void>} */
const handleBulkRestore = () => executeBulkAction('restore')

/**
 * Restores a single soft-deleted record (`POST /bibliosystem/restore/{module}/{id}`).
 *
 * @param {Record<string, any>} item
 * @returns {Promise<void>}
 */
const handleRestore = async (item) => {
  if (!item || busy.value) return
  busy.value = true
  try {
    const res = await biblioHttp.post(BIBLIO_API.system.restore(item.type, item.id))
    if (res.data && res.data.success) {
      items.value = items.value.filter((i) => i.id !== item.id)
      selectedIds.value = selectedIds.value.filter((id) => id !== item.id)
      totalRecords.value = Math.max(0, totalRecords.value - 1)
      counts.value = res.data.trashCounts || counts.value
      if (res.data.permissions && typeof res.data.permissions === 'object') {
        permissions.value = {
          canAutoPurge: Boolean(res.data.permissions.canAutoPurge),
          canViewLogs: Boolean(res.data.permissions.canViewLogs)
        }
      }
      invalidateBiblioCache({ all: true })
      detailModalOpen.value = false
      addToast({ type: 'success', title: t('BiblioSystem.trash.restore'), message: res.data.message || t('BiblioSystem.trash.restore_success') })
      if (items.value.length === 0 && page.value > 1) {
        page.value -= 1
      }
      await fetchTrash(currentModule.value, { silent: true })
    } else {
      addToast({ type: 'error', title: t('Book.toast.error.title'), message: res.data?.message || t('BiblioSystem.trash.restore_failed') })
    }
  } catch (err) {
    addToast({ type: 'error', title: t('Book.toast.error.title'), message: err.response?.data?.message || t('BiblioSystem.trash.restore_failed') })
  } finally {
    busy.value = false
  }
}

/**
 * Permanently purges the confirmed record or selected batch.
 *
 * @returns {Promise<void>}
 */
const executePurge = async () => {
  if (purgeModal.value.isBulk) {
    purgeModal.value.isOpen = false
    await executeBulkAction('purge')
    return
  }
  const item = purgeModal.value.item
  purgeModal.value.isOpen = false
  if (!item || busy.value) return

  busy.value = true
  try {
    const res = await biblioHttp.post(BIBLIO_API.system.purge(item.type, item.id))
    if (res.data && res.data.success) {
      items.value = items.value.filter((i) => i.id !== item.id)
      selectedIds.value = selectedIds.value.filter((id) => id !== item.id)
      totalRecords.value = Math.max(0, totalRecords.value - 1)
      counts.value = res.data.trashCounts || counts.value
      if (res.data.permissions && typeof res.data.permissions === 'object') {
        permissions.value = {
          canAutoPurge: Boolean(res.data.permissions.canAutoPurge),
          canViewLogs: Boolean(res.data.permissions.canViewLogs)
        }
      }
      invalidateBiblioCache({ all: true })
      detailModalOpen.value = false
      addToast({ type: 'success', title: t('Book.toast.delete.title'), message: res.data.message || t('BiblioSystem.trash.purge_success') })
      if (items.value.length === 0 && page.value > 1) {
        page.value -= 1
      }
      await fetchTrash(currentModule.value, { silent: true })
    } else {
      addToast({ type: 'error', title: t('Book.toast.error.title'), message: res.data?.message || t('BiblioSystem.trash.purge_error') })
    }
  } catch (err) {
    addToast({ type: 'error', title: t('Book.toast.error.title'), message: err.response?.data?.message || t('BiblioSystem.trash.purge_error') })
  } finally {
    busy.value = false
  }
}

/**
 * Executes 30-day auto-purge maintenance (`POST /bibliosystem/autopurge`).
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
      addToast({ type: 'success', title: t('Book.toast.success.title'), message: res.data.message })
      counts.value = res.data.trashCounts || counts.value
      if (res.data.permissions && typeof res.data.permissions === 'object') {
        permissions.value = {
          canAutoPurge: Boolean(res.data.permissions.canAutoPurge),
          canViewLogs: Boolean(res.data.permissions.canViewLogs)
        }
      }
      autoPurgeModalOpen.value = false
      fetchTrash(currentModule.value)
    } else {
      addToast({ type: 'error', title: t('Book.toast.error.title'), message: res.data?.message || t('BiblioSystem.trash.purge_error') })
    }
  } catch (err) {
    addToast({ type: 'error', title: t('Book.toast.error.title'), message: err.response?.data?.message || t('BiblioSystem.trash.purge_error') })
  } finally {
    purging.value = false
  }
}

/**
 * @param {string} type
 * @returns {string}
 */
const typeLabel = (type) => {
  if (type === 'books') return t('Book.module_name')
  if (type === 'categories') return t('Category.module_name')
  if (type === 'authors') return t('Author.module_name')
  return type
}

const moduleTabs = computed(() => [
  { key: 'books', icon: 'pi pi-book', label: t('BiblioSystem.trash.deleted_books'), count: counts.value.books || 0 },
  { key: 'authors', icon: 'pi pi-user-edit', label: t('BiblioSystem.trash.deleted_authors'), count: counts.value.authors || 0 },
  { key: 'categories', icon: 'pi pi-tags', label: t('BiblioSystem.trash.deleted_categories'), count: counts.value.categories || 0 }
])

/**
 * @param {KeyboardEvent} e
 * @returns {void}
 */
const onKeydown = (e) => {
  if (e.key === 'Escape') {
    if (lightboxImage.value) {
      lightboxImage.value = null
    } else if (detailModalOpen.value) {
      detailModalOpen.value = false
    } else if (autoPurgeModalOpen.value && !purging.value) {
      autoPurgeModalOpen.value = false
    }
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  consumeBiblioWindowFlash(showToast, t)
  if (ssrTrash === null || hadServerSearch) {
    fetchTrash(currentModule.value, { silent: cachedInitialItems !== null })
  }
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  if (trashController) {
    trashController.abort()
  }
})
</script>

<template>
  <div class="py-4 space-y-6">
    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb icon="pi pi-trash" iconBoxClass="section-icon-box-error" :pageTitle="t('BiblioSystem.trash.title')" :items="[{ title: t('Book.home'), url: '/dashboard' }, { title: t('Book.module_name'), url: '/bibliobook' }, { title: t('BiblioSystem.trash.title') }]">
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <button v-if="permissions.canAutoPurge" type="button" @click="autoPurgeModalOpen = true" class="btn-light-warning">
            <i class="pi pi-bolt text-xs"></i><span>{{ t('BiblioSystem.logs.autopurge_btn') }}</span>
          </button>
          <a v-if="permissions.canViewLogs" href="/bibliosystem/logs" class="btn-outline">
            <i class="pi pi-history text-xs"></i><span>{{ t('BiblioSystem.logs.title') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Module Tabs -->
    <nav class="tab-bar">
      <button v-for="tab in moduleTabs" :key="tab.key" type="button" @click="switchTab(tab.key)" :class="[currentModule === tab.key ? 'tab-item-active' : '', 'tab-item']">
        <i :class="[tab.icon, 'text-xs']"></i>
        <span>{{ tab.label }}</span>
        <span class="badge-neutral font-mono">{{ tab.count }}</span>
      </button>
    </nav>

    <!-- Search Input Card -->
    <div class="card p-3.5 sm:p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="relative flex-1 w-full max-w-lg flex items-center gap-2">
        <div class="relative flex-1">
          <i class="pi pi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
          <input type="text" v-model="searchQuery" :placeholder="t('BiblioSystem.trash.search_placeholder')" @keyup.enter="handleSearch" class="form-control h-10 pl-9 pr-4 text-xs" />
        </div>
        <button type="button" @click="handleSearch" class="btn h-10 px-4 text-xs font-medium shrink-0">
          <i class="pi pi-search text-xs"></i><span>{{ t('Book.search') }}</span>
        </button>
        <button v-if="searchQuery" type="button" @click="resetSearch" class="btn-outline h-10 px-3.5 text-xs font-medium shrink-0" :title="t('BiblioSystem.trash.clear_search')">
          <i class="pi pi-refresh text-xs"></i><span>{{ t('Book.reset') }}</span>
        </button>
      </div>
      <div class="text-xs text-muted font-medium">{{ t('BiblioSystem.trash.total_deleted').replace('{0}', totalDeletedCount) }}</div>
    </div>

    <!-- Top Pagination Bar -->
    <div class="card flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 sm:px-5 py-3 text-xs text-muted">
      <div class="flex flex-wrap items-center gap-3">
        <div class="flex items-center gap-1.5">
          <span class="font-medium">{{ t('Book.per_page') }}</span>
          <select :value="limit" @change="(e) => { limit = Number(e.target.value); onLimitChange() }" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer"><option v-for="n in [10, 15, 20, 50, 100]" :key="n" :value="n">{{ n }}</option></select>
        </div>
        <span>{{ t('Book.total_records').replace('{0}', totalRecords).replace('{1}', `${startRecord} - ${endRecord}`) }}</span>
      </div>
      <div class="flex items-center gap-1">
        <button v-for="btn in pageNavBtns.slice(0, 2)" :key="`top-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
        <span class="px-3 text-xs font-medium text-ld">{{ t('Book.pagination.page') }} {{ page }} / {{ totalPages }}</span>
        <button v-for="btn in pageNavBtns.slice(2)" :key="`top-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
      </div>
    </div>

    <!-- Table Card -->
    <div class="card overflow-hidden">
      <div class="max-w-full overflow-x-auto custom-scrollbar">
        <table class="min-w-190 w-full border-collapse text-left text-sm text-muted">
          <thead>
            <tr class="table-header-row">
              <th class="w-12 px-4 py-3.5 text-center">
                <input type="checkbox" :checked="isAllSelected" @change="toggleSelectAll" class="form-check-input cursor-pointer h-4 w-4" />
              </th>
              <th class="w-20 px-4 py-3.5">{{ t('BiblioSystem.logs.col_id') }}</th>
              <th class="w-2/5 px-4 py-3.5">{{ t('BiblioSystem.trash.col_title') }}</th>
              <th class="w-1/5 px-4 py-3.5">{{ t('BiblioSystem.trash.col_type') }}</th>
              <th class="w-40 px-4 py-3.5">{{ t('BiblioSystem.trash.col_deleted_at') }}</th>
              <th class="w-56 px-4 py-3.5 text-right">{{ t('Book.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder">
            <tr v-if="loading">
              <td colspan="6" class="px-5 py-8 text-center text-muted">
                <div class="flex items-center justify-center gap-2"><i class="pi pi-spin pi-spinner text-primary text-lg"></i><span>{{ t('Book.loading') }}</span></div>
              </td>
            </tr>

            <tr v-else-if="items.length === 0">
              <td colspan="6" class="py-14 px-4 text-center">
                <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                  <div class="w-14 h-14 rounded-xl bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center mb-4"><i class="pi pi-trash text-xl"></i></div>
                  <h3 class="text-sm font-bold text-ld mb-1">{{ t('BiblioSystem.trash.empty_msg') }}</h3>
                  <p class="text-xs text-muted mb-4 text-center">{{ t('Book.no_records') }}</p>
                  <button v-if="searchQuery" type="button" @click="resetSearch" class="btn-outline h-10 text-xs font-medium cursor-pointer">
                    <i class="pi pi-refresh text-xs"></i><span>{{ t('Book.reset') }}</span>
                  </button>
                </div>
              </td>
            </tr>

            <tr v-else v-for="row in items" :key="`${row.type}_${row.id}`" class="table-row">
              <td class="px-4 py-3 text-center">
                <input type="checkbox" :checked="selectedIds.includes(row.id)" @change="toggleRowSelect(row.id)" class="form-check-input cursor-pointer h-4 w-4" />
              </td>
              <td class="px-4 py-3 font-mono text-xs text-muted">#{{ row.id }}</td>
              <td class="px-4 py-3">
                <button type="button" @click="openDetails(row)" class="font-semibold text-ld hover:text-primary transition-colors cursor-pointer text-left">{{ row.title }}</button>
                <div class="text-xs text-muted mt-0.5 line-clamp-1">{{ row.subtitle }}</div>
              </td>
              <td class="px-4 py-3">
                <span class="badge-error border border-error/25">{{ typeLabel(row.type) }}</span>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-muted whitespace-nowrap">
                {{ row.deletedAtFormatted || row.deleted_at }}
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <div class="table-actions">
                  <button type="button" @click="openDetails(row)" class="btn-action-view" :title="t('BiblioSystem.logs.col_details')"><i class="pi pi-eye text-xs"></i></button>
                  <button type="button" :disabled="busy" @click="handleRestore(row)" class="btn-action-restore" :title="t('BiblioSystem.trash.restore')"><i class="pi pi-undo text-xs"></i></button>
                  <button type="button" :disabled="busy" @click="confirmPurge(row)" class="btn-action-delete" :title="t('BiblioSystem.trash.purge')"><i class="pi pi-trash text-xs"></i></button>
                </div>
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
            <select :value="limit" @change="(e) => { limit = Number(e.target.value); onLimitChange() }" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
              <option v-for="n in [10, 15, 20, 50, 100]" :key="n" :value="n">{{ n }}</option>
            </select>
          </div>
          <span>{{ t('Book.total_records').replace('{0}', totalRecords).replace('{1}', `${startRecord} - ${endRecord}`) }}</span>
        </div>
        <div class="flex items-center gap-1">
          <button v-for="btn in pageNavBtns.slice(0, 2)" :key="`bot-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
          <span class="px-3 text-xs font-medium text-ld">{{ t('Book.pagination.page') }} {{ page }} / {{ totalPages }}</span>
          <button v-for="btn in pageNavBtns.slice(2)" :key="`bot-${btn.key}`" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
        </div>
      </div>
    </div>

    <!-- Bulk Action Bar -->
    <div v-if="selectedIds.length > 0" class="card border-primary/30 bg-lightprimary dark:bg-darkprimary p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex items-center gap-2 text-xs font-semibold text-primary"><i class="pi pi-check-square text-sm"></i><span>{{ t('BiblioSystem.trash.selected_records').replace('{0}', selectedIds.length) }}</span></div>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" :disabled="busy" @click="handleBulkRestore" class="btn-md bg-success hover:bg-successemphasis h-9 px-3.5 text-xs"><i class="pi pi-refresh text-xs"></i><span>{{ t('BiblioSystem.trash.bulk_restore') }}</span></button>
        <button type="button" :disabled="busy" @click="confirmBulkPurge" class="btn-error h-9 px-3.5 text-xs"><i class="pi pi-trash text-xs"></i><span>{{ t('BiblioSystem.trash.bulk_purge') }}</span></button>
      </div>
    </div>

    <!-- Deleted Record Detail Modal -->
    <div v-if="detailModalOpen && selectedItem" class="modal-backdrop z-9998" @click.self="detailModalOpen = false">
      <div class="modal-card max-w-lg p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-ld pb-3">
          <h3 class="text-base font-bold text-ld">{{ t('BiblioSystem.trash.deleted_detail_title') }}</h3>
          <button type="button" @click="detailModalOpen = false" class="w-8 h-8 shrink-0 rounded-lg bg-lightgray dark:bg-darkgray text-muted hover:text-ld flex items-center justify-center cursor-pointer"><i class="pi pi-times text-xs"></i></button>
        </div>

        <!-- Book Details -->
        <div v-if="selectedItem.type === 'books'" class="space-y-4">
          <div class="flex flex-col sm:flex-row items-start gap-4">
            <div v-if="selectedItem.image" class="w-24 h-32 rounded-lg overflow-hidden shrink-0 border border-ld shadow-xs bg-lightgray dark:bg-darkgray flex items-center justify-center">
              <img :src="selectedItem.image" :alt="selectedItem.title" decoding="async" @click="lightboxImage = selectedItem.image" @error="(e) => e.target.classList.add('hidden')" class="w-full h-full object-cover cursor-pointer hover:scale-105 transition-transform duration-200" :title="t('Book.zoom_image')" />
            </div>
            <div v-else class="w-24 h-32 rounded-lg overflow-hidden shrink-0 border border-ld bg-lightgray dark:bg-darkgray flex items-center justify-center text-3xl">📚</div>
            <div class="space-y-1.5 flex-1 min-w-0">
              <h4 class="font-bold text-base text-ld leading-snug">{{ selectedItem.title }}</h4>
              <p v-if="selectedItem.author" class="text-sm text-primary font-medium">✍️ {{ selectedItem.author }}</p>
              <p v-if="selectedItem.category" class="text-xs text-muted">📂 {{ selectedItem.category }}</p>
              <span class="badge-error mt-2">
                {{ t('BiblioSystem.logs.col_module') }}: {{ typeLabel(selectedItem.type) }}
              </span>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-3 border-t border-ld text-xs">
            <div v-if="selectedItem.isbn" class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld">
              <span class="text-muted block font-medium mb-0.5">{{ t('Book.book_isbn') }}</span>
              <span class="font-mono font-semibold text-ld">{{ selectedItem.isbn }}</span>
            </div>
            <div v-if="selectedItem.publishDate" class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld">
              <span class="text-muted block font-medium mb-0.5">{{ t('Book.book_publish_date') }}</span>
              <span class="font-semibold text-ld">{{ selectedItem.publishDate }}</span>
            </div>
            <div v-if="selectedItem.editor" class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld">
              <span class="text-muted block font-medium mb-0.5">{{ t('Book.book_editor') }}</span>
              <span class="font-semibold text-ld">{{ selectedItem.editor }}</span>
            </div>
            <div class="bg-lighterror dark:bg-darkerror p-2.5 rounded-lg border border-error/25">
              <span class="text-error block font-medium mb-0.5">{{ t('BiblioSystem.trash.col_deleted_at') }}</span>
              <span class="font-mono font-semibold text-erroremphasis dark:text-error">{{ selectedItem.deletedAtFormatted || selectedItem.deleted_at }}</span>
            </div>
          </div>

          <div v-if="selectedItem.description" class="pt-3 border-t border-ld">
            <span class="text-muted block text-xs font-medium mb-1">{{ t('Book.book_description') }}</span>
            <p class="text-xs text-ld leading-relaxed bg-lightgray dark:bg-darkgray/40 p-3 rounded-lg border border-ld max-h-40 overflow-y-auto custom-scrollbar">{{ selectedItem.description }}</p>
          </div>
        </div>

        <!-- Category / Author Details -->
        <div v-else class="space-y-3">
          <h4 class="font-bold text-base text-ld">{{ selectedItem.title }}</h4>
          <div v-if="selectedItem.description" class="text-xs text-ld leading-relaxed bg-lightgray dark:bg-darkgray/40 p-3 rounded-lg border border-ld">{{ selectedItem.description }}</div>
          <div class="bg-lighterror dark:bg-darkerror p-2.5 rounded-lg border border-error/25 text-xs">
            <span class="text-error block font-medium mb-0.5">{{ t('BiblioSystem.trash.col_deleted_at') }}</span>
            <span class="font-mono font-semibold text-erroremphasis dark:text-error">{{ selectedItem.deletedAtFormatted || selectedItem.deleted_at }}</span>
          </div>
        </div>

        <div class="form-actions">
          <button type="button" @click="detailModalOpen = false" class="btn-outline">{{ t('BiblioSystem.logs.close') }}</button>
          <button type="button" :disabled="busy" @click="handleRestore(selectedItem)" class="btn-md bg-success hover:bg-successemphasis">
            <i class="pi pi-undo text-xs"></i><span>{{ t('BiblioSystem.trash.restore') }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Fullscreen Image Lightbox Modal -->
    <div v-if="lightboxImage" class="modal-backdrop z-9999 bg-dark/80 backdrop-blur-md" @click.self="lightboxImage = null">
      <div class="relative max-w-3xl w-full flex flex-col items-center">
        <button type="button" @click="lightboxImage = null" class="absolute -top-10 right-0 w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer"><i class="pi pi-times text-sm"></i></button>
        <img :src="lightboxImage" :alt="selectedItem?.title || t('Book.book_image')" class="max-h-[80vh] w-auto rounded-xl shadow-xl border border-white/10 object-contain" />
      </div>
    </div>

    <ConfirmDeleteModal
      :isOpen="purgeModal.isOpen"
      :title="t('BiblioSystem.trash.purge_confirm_title')"
      :description="t('BiblioSystem.trash.purge_confirm_desc')"
      :itemTitle="purgeModal.item?.title || ''"
      :cancelLabel="t('Book.delete_cancel_button')"
      :confirmLabel="t('BiblioSystem.trash.purge_confirm_btn')"
      @close="purgeModal.isOpen = false"
      @confirm="executePurge"
    />

    <!-- Auto-Purge Confirmation Modal -->
    <div v-if="autoPurgeModalOpen" class="modal-backdrop z-9999" @click.self="() => { if (!purging) autoPurgeModalOpen = false }">
      <div class="modal-card max-w-md p-6 text-center space-y-5">
        <div class="w-14 h-14 rounded-full bg-lightwarning dark:bg-darkwarning text-warning flex items-center justify-center mx-auto"><i class="pi pi-bolt text-2xl"></i></div>
        <div class="space-y-2">
          <h3 class="text-lg font-semibold text-ld">{{ t('BiblioSystem.logs.autopurge_title') }}</h3>
          <p class="text-xs text-muted">{{ t('BiblioSystem.logs.autopurge_desc') }}</p>
        </div>
        <div class="form-actions sm:justify-center">
          <button type="button" :disabled="purging" @click="autoPurgeModalOpen = false" class="btn-outline w-full sm:w-auto flex-1">{{ t('Book.cancel') }}</button>
          <button type="button" :disabled="purging" @click="handleConfirmAutoPurge" class="btn-md bg-warning hover:bg-warningemphasis w-full sm:w-auto flex-1">
            <i :class="purging ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('BiblioSystem.logs.autopurge_confirm') }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
