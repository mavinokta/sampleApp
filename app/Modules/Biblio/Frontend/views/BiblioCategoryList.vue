<script setup>
/**
 * BiblioCategoryList.vue (Standalone Category List Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API    : `BiblioCategoryApiController` (`POST /bibliocategory/api/list`, `POST /bibliocategory/api/delete/{id}`)
 * - SSR Hydration  : `window.vueModule === 'bibliocategory'`, `window.vueData`, `window.totalRecords`, `window.limit`, `window.vueFlash`
 * - MPA Cache      : `biblioMemoryCache.categories` & `biblioMemoryCache.categoriesById` (0ms instant navigation)
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import { useI18n } from '@/composables/useI18n'
import biblioHttp, { isBiblioCancel } from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { biblioMemoryCache, getBiblioByIdMap, invalidateBiblioCache } from '../utils/biblioCache'
import { useToast, consumeBiblioWindowFlash, buildPageNavBtns } from '../utils/biblioHelpers'

const { t } = useI18n()
const { addToast, showToast } = useToast()

const permissions = ref({
  canBookAccess: window.vuePermissions?.canBookAccess ?? true,
  canAction: window.vuePermissions?.canAction ?? true
})
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

const breadcrumbItems = computed(() => {
  const trail = [{ title: t('Book.home'), url: '/dashboard' }]
  if (permissions.value.canBookAccess) {
    trail.push({ title: t('Book.module_name'), url: '/bibliobook' })
  }
  trail.push({ title: t('Category.module_name') })
  return trail
})

/**
 * Stores category records into the `categoriesById` MPA memory cache map.
 *
 * @param {Array<Record<string, any>>} rows
 * @returns {void}
 */
const rememberCategories = (rows) => {
  const map = getBiblioByIdMap('categories')
  rows.forEach((row) => {
    if (row && row.id !== undefined) {
      map[Number(row.id)] = { ...map[Number(row.id)], ...row }
    }
  })
}

// SSR Hydration + MPA Memory Cache for 0ms instant render
const ssrItems = window.vueModule === 'bibliocategory' && Array.isArray(window.vueData) ? window.vueData : null
const ssrTotal = ssrItems !== null ? (Number(window.totalRecords) || ssrItems.length) : 0
if (ssrItems !== null) {
  biblioMemoryCache.categories = [...ssrItems]
  biblioMemoryCache.categoriesTotal = ssrTotal
  rememberCategories(ssrItems)
  window.vueData = null
  window.vueModule = null
  window.totalRecords = null
}

const cachedInitial = ssrItems || biblioMemoryCache.categories
const loading = ref(cachedInitial === null)
const items = ref(cachedInitial ? [...cachedInitial] : [])
const totalRecords = ref(
  ssrItems !== null
    ? ssrTotal
    : (biblioMemoryCache.categoriesTotal || (cachedInitial ? cachedInitial.length : 0))
)
const page = ref(1)
const limit = ref(Number(window.limit) || 10)
if (window.limit !== undefined) {
  window.limit = null
}

// Filter State (Rule 3: Start clean on fresh load)
const searchPrimary = ref('')
const searchSecondary = ref('')

const totalPages = computed(() => Math.ceil(totalRecords.value / limit.value) || 1)
const pageNavBtns = computed(() => buildPageNavBtns(page.value, totalPages.value, t, 'Book'))
const startRecord = computed(() => totalRecords.value === 0 ? 0 : (page.value - 1) * limit.value + 1)
const endRecord = computed(() => Math.min(page.value * limit.value, totalRecords.value))

let listController = null

/**
 * Fetches the paginated category list (`POST /bibliocategory/api/list`).
 *
 * @param {{ silent?: boolean }} [opts={}]
 * @returns {Promise<void>}
 */
const fetchList = async ({ silent = false } = {}) => {
  if (listController) {
    listController.abort()
  }
  const controller = new AbortController()
  listController = controller

  if (!silent) {
    loading.value = true
  }
  try {
    const params = new URLSearchParams()
    params.append('page', page.value)
    params.append('limit', limit.value)
    if (searchPrimary.value) {
      params.append('name', searchPrimary.value)
    }
    if (searchSecondary.value) {
      params.append('description', searchSecondary.value)
    }

    const res = await biblioHttp.post(BIBLIO_API.category.list, params, { signal: controller.signal })
    if (controller !== listController) {
      return
    }
    if (res.data && res.data.success) {
      const serverPage = Number(res.data.page)
      if (serverPage >= 1 && serverPage !== page.value) {
        page.value = serverPage
      }
      if (res.data.permissions) {
        permissions.value = {
          canBookAccess: res.data.permissions.canBookAccess ?? true,
          canAction: res.data.permissions.canAction ?? true
        }
      }
      items.value = res.data.categories || []
      totalRecords.value = res.data.totalRecords || 0
      if (page.value === 1 && !searchPrimary.value && !searchSecondary.value) {
        biblioMemoryCache.categories = [...items.value]
        biblioMemoryCache.categoriesTotal = totalRecords.value
      }
      rememberCategories(items.value)
    }
  } catch (err) {
    if (isBiblioCancel(err)) return
    addToast({
      type: 'error',
      title: t('Category.toast.error.title'),
      message: t('Book.server_error')
    })
  } finally {
    if (controller === listController) {
      loading.value = false
      listController = null
    }
  }
}

// Rule 4: Pagination safety watcher
watch(totalPages, (newPages) => {
  if (page.value > newPages) {
    page.value = newPages
    fetchList({ silent: true })
  }
})

/**
 * @param {number} newPage
 * @returns {void}
 */
const goToPage = (newPage) => {
  if (newPage >= 1 && newPage <= totalPages.value) {
    page.value = newPage
    fetchList()
  }
}

/** Reloads category list from page 1 when page size changes. @returns {void} */
const onLimitChange = () => {
  page.value = 1
  fetchList()
}

/** Applies category search filters from page 1. @returns {void} */
const handleSearch = () => {
  page.value = 1
  fetchList()
}

/** Clears category search filters and reloads page 1. @returns {void} */
const handleReset = () => {
  searchPrimary.value = ''
  searchSecondary.value = ''
  page.value = 1
  fetchList()
}

const deleteModalState = ref({
  isOpen: false,
  title: '',
  itemTitle: '',
  onConfirm: null
})

/** Runs the pending delete callback and closes the modal. @returns {void} */
const executeDelete = () => {
  if (deleteModalState.value.onConfirm) {
    deleteModalState.value.onConfirm()
  }
  deleteModalState.value.isOpen = false
}

/**
 * Opens the delete confirmation modal for a category row.
 *
 * @param {Record<string, any>} row
 * @returns {void}
 */
const handleDeleteItem = (row) => {
  const rowId = row.id
  const rowTitle = row.name
  deleteModalState.value = {
    isOpen: true,
    title: t('Category.delete'),
    itemTitle: rowTitle,
    onConfirm: async () => {
      try {
        const res = await biblioHttp.post(BIBLIO_API.category.delete(rowId))
        if (res.data && res.data.success) {
          addToast({
            type: 'success',
            title: t('Category.toast.delete.title'),
            message: res.data.message || t('Category.deleted_success')
          })
          invalidateBiblioCache({
            categories: true,
            metaCategories: true,
            categoriesById: [rowId]
          })
          if (items.value.length === 1 && page.value > 1) {
            page.value -= 1
          }
          await fetchList({ silent: true })
        } else {
          const isBlocked = res.data?.blocked || Number(res.data?.dependentBookCount || 0) > 0
          addToast({
            type: 'error',
            title: isBlocked ? t('Category.have_dependencies') : t('Category.toast.error.title'),
            message: res.data?.message || t('Category.delete_error'),
            duration: isBlocked ? 6500 : 4000
          })
        }
      } catch (err) {
        const isBlocked = Boolean(err.response?.data?.blocked)
        addToast({
          type: 'error',
          title: isBlocked ? t('Category.have_dependencies') : t('Category.toast.error.title'),
          message: err.response?.data?.message || t('Category.delete_error'),
          duration: isBlocked ? 6500 : 4000
        })
      }
    }
  }
}

onMounted(() => {
  consumeBiblioWindowFlash(showToast, t)
  if (ssrItems === null) {
    fetchList({ silent: cachedInitial !== null })
  }
})

onUnmounted(() => {
  if (listController) {
    listController.abort()
  }
})
</script>

<template>
  <div class="py-4 space-y-6">
    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb
      icon="pi pi-tags"
      :pageTitle="t('Category.list_title')"
      :items="breadcrumbItems"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <a :href="BIBLIO_API.category.export" class="btn-outline" :title="t('Book.export_csv')">
            <i class="pi pi-download text-xs"></i>
            <span>{{ t('Book.csv_excel') }}</span>
          </a>
          <a v-if="permissions.canAction" href="/bibliocategory/add" class="btn">
            <i class="pi pi-plus text-xs"></i>
            <span>{{ t('Category.add_new') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Filters Toolbar -->
    <div class="card p-3.5 sm:p-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
        <div class="lg:col-span-5 relative">
          <i class="pi pi-tag absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
          <input
            type="text"
            v-model="searchPrimary"
            :placeholder="t('Category.search_name_placeholder')"
            @keyup.enter="handleSearch"
            class="form-control h-10 pl-9 pr-4 text-xs"
          />
        </div>
        <div class="lg:col-span-5 relative">
          <i class="pi pi-align-left absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
          <input
            type="text"
            v-model="searchSecondary"
            :placeholder="t('Category.search_description_placeholder')"
            @keyup.enter="handleSearch"
            class="form-control h-10 pl-9 pr-4 text-xs"
          />
        </div>
        <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
          <button type="button" @click="handleSearch" class="btn flex-1 h-10 text-xs font-medium">
            <i class="pi pi-search text-xs"></i>
            <span>{{ t('Category.button.search') }}</span>
          </button>
          <button type="button" @click="handleReset" class="btn-outline w-10 h-10 p-0 shrink-0" :title="t('Category.button.reset')">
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
            <option :value="10">10</option>
            <option :value="15">15</option>
            <option :value="20">20</option>
            <option :value="50">50</option>
            <option :value="100">100</option>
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

    <!-- Table Section -->
    <div class="card overflow-hidden">
      <div class="max-w-full overflow-x-auto custom-scrollbar">
        <table class="min-w-160 w-full border-collapse text-left text-sm text-muted">
          <thead>
            <tr class="table-header-row">
              <th class="w-20 px-5 py-3.5">{{ t('BiblioSystem.logs.col_id') }}</th>
              <th class="w-1/3 px-5 py-3.5">{{ t('Category.category_name') }}</th>
              <th class="w-1/3 px-5 py-3.5">{{ t('Category.category_description') }}</th>
              <th class="w-36 px-5 py-3.5 text-center">{{ t('Category.book_count') }}</th>
              <th class="w-32 px-5 py-3.5 text-right">{{ t('Category.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder">
            <tr v-if="loading">
              <td colspan="5" class="px-5 py-8 text-center text-muted">
                <div class="flex items-center justify-center gap-2">
                  <i class="pi pi-spin pi-spinner text-primary text-lg"></i>
                  <span>{{ t('Book.loading') }}</span>
                </div>
              </td>
            </tr>

            <tr v-else-if="items.length === 0">
              <td colspan="5" class="py-14 px-4 text-center">
                <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                  <div class="w-14 h-14 rounded-xl bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center mb-4">
                    <i class="pi pi-search text-xl"></i>
                  </div>
                  <h3 class="text-sm font-bold text-ld mb-1">{{ t('Category.record_not_found') }}</h3>
                  <p class="text-xs text-muted mb-5 leading-relaxed text-center">
                    {{ t('Category.no_records') }}
                  </p>
                  <button type="button" @click="handleReset" class="btn-outline h-9 px-4 text-xs font-medium cursor-pointer">
                    <i class="pi pi-refresh text-xs"></i>
                    <span>{{ t('Category.button.reset') }}</span>
                  </button>
                </div>
              </td>
            </tr>

            <tr v-else v-for="row in items" :key="row.id" class="light-dark-hoverbg transition-colors">
              <td class="px-5 py-3.5 font-mono text-xs text-muted">
                #{{ row.id }}
              </td>
              <td class="px-5 py-3.5 font-medium text-ld">
                <span class="block truncate max-w-65" :title="row.name">{{ row.name }}</span>
              </td>
              <td class="px-5 py-3.5 text-muted">
                <div class="line-clamp-2 text-xs text-muted">
                  {{ String(row.description || '').replace(/<[^>]*>/g, '').trim() || '-' }}
                </div>
              </td>
              <td class="px-5 py-3.5 text-center">
                <a
                  v-if="permissions.canBookAccess"
                  :href="`/bibliobook/categoryId/${row.id}`"
                  :class="Number(row.book_count || 0) > 0 ? 'badge-md hover:bg-primary/20 transition-colors' : 'badge-neutral hover:bg-border/50 transition-colors'"
                  :title="t('Category.list_books_by_category')"
                >
                  <i class="pi pi-book text-xs"></i>
                  <span>{{ t('Category.books_badge').replace('{0}', Number(row.book_count || 0)) }}</span>
                </a>
                <span v-else :class="Number(row.book_count || 0) > 0 ? 'badge-md' : 'badge-neutral'">
                  <i class="pi pi-book text-xs"></i>
                  <span>{{ t('Category.books_badge').replace('{0}', Number(row.book_count || 0)) }}</span>
                </span>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <div v-if="permissions.canAction" class="table-actions">
                  <a :href="`/bibliocategory/edit/${row.id}`" class="btn-action-edit" :title="t('Category.edit')">
                    <i class="pi pi-pencil text-xs"></i>
                  </a>
                  <button
                    type="button"
                    @click="handleDeleteItem(row)"
                    class="btn-action-delete"
                    :title="t('Category.delete')"
                  >
                    <i class="pi pi-trash text-xs"></i>
                  </button>
                </div>
                <span v-else class="text-xs text-muted">-</span>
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
              <option :value="10">10</option>
              <option :value="15">15</option>
              <option :value="20">20</option>
              <option :value="50">50</option>
              <option :value="100">100</option>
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

    <ConfirmDeleteModal
      :isOpen="deleteModalState.isOpen"
      :title="deleteModalState.title"
      :description="t('Category.soft_delete_desc')"
      :itemTitle="deleteModalState.itemTitle"
      :cancelLabel="t('Category.delete_cancel_button')"
      :confirmLabel="t('Category.delete_confirm_button')"
      @close="deleteModalState.isOpen = false"
      @confirm="executeDelete"
    />
  </div>
</template>
