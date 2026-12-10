<script setup>
/**
 * BiblioBookList.vue (Standalone Book List Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API   : `BiblioBookApiController` (`list`, `delete`, `active`, `updateall`, `show`)
 * - SSR Hydration : `window.vueModule === 'bibliobook'`, `window.vueData`, `window.vueCategories`, `window.vueAuthors`
 * - MPA Cache     : `biblioMemoryCache.books`, `metaCategories`, `metaAuthors`, `booksById` (0ms instant navigation)
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import { useI18n } from '@/composables/useI18n'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { biblioMemoryCache, rememberBiblioBooks, hydrateBiblioBookMeta, invalidateBiblioCache } from '../utils/biblioCache'
import {
  useToast, consumeBiblioWindowFlash, getImageUrl, formatDateTR,
  loadBiblioBookMeta, buildPageNavBtns,
  auditActionLabel, auditBadgeClass
} from '../utils/biblioHelpers'
import {
  filterCachedBooks, fetchBookListPage, executeBookStatusToggle, formatAuditDiffValue,
  executeBookBulkUpdate, executeBookBulkDelete, executeSingleBookDelete
} from '../utils/biblioViewUtils'

const { t } = useI18n()
const { showToast } = useToast()

const lightboxImage = ref(null)
const permissions = ref({
  canView: window.vuePermissions?.canView ?? true,
  canAction: window.vuePermissions?.canAction ?? true
})
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

// Initial clean segment URL filter detection (/bibliobook/authorId/13 or /bibliobook/categoryId/13)
const pathMatchAuthor = window.location.pathname.match(/\/bibliobook\/authorId\/(\d+)/i)
const pathMatchCategory = window.location.pathname.match(/\/bibliobook\/categoryId\/(\d+)/i)
const initialAuthorFilter = pathMatchAuthor && Number(pathMatchAuthor[1]) > 0 ? Number(pathMatchAuthor[1]) : null
const initialCategoryFilter = pathMatchCategory && Number(pathMatchCategory[1]) > 0 ? Number(pathMatchCategory[1]) : null
const hasInitialUrlFilter = initialAuthorFilter !== null || initialCategoryFilter !== null

// State (SSR Hydration + MPA Memory Cache for 0ms instant render)
const ssrBooks = window.vueModule === 'bibliobook' && Array.isArray(window.vueData) ? window.vueData : null
const ssrTotal = ssrBooks !== null ? (Number(window.totalRecords) || ssrBooks.length) : 0
if (ssrBooks !== null) {
  window.vueData = null
  window.vueModule = null
  window.totalRecords = null
  if (!hasInitialUrlFilter) {
    biblioMemoryCache.books = [...ssrBooks]
    biblioMemoryCache.booksTotal = ssrTotal
  }
  rememberBiblioBooks(ssrBooks)
}
hydrateBiblioBookMeta()

let cachedInitialBooks = ssrBooks || biblioMemoryCache.books
if (!ssrBooks && cachedInitialBooks && hasInitialUrlFilter) {
  cachedInitialBooks = filterCachedBooks(cachedInitialBooks, initialAuthorFilter, initialCategoryFilter)
}
const hasInitialCategories = Array.isArray(biblioMemoryCache.metaCategories)
const hasInitialAuthors = Array.isArray(biblioMemoryCache.metaAuthors)

const cachedCount = cachedInitialBooks ? cachedInitialBooks.length : 0
const defaultTotalRecords = hasInitialUrlFilter
  ? cachedCount
  : (biblioMemoryCache.booksTotal || cachedCount)

const loading = ref(cachedInitialBooks === null)
const books = ref(cachedInitialBooks ? [...cachedInitialBooks] : [])
const totalRecords = ref(ssrBooks !== null ? ssrTotal : defaultTotalRecords)
const page = ref(1)
const limit = ref(Number(window.limit) || 10)
if (window.limit !== undefined) {
  window.limit = null
}

// Filter State (Rule 3: Start clean on fresh load unless explicit clean segment route is present)
const searchName = ref('')
const searchIsbn = ref('')
const selectedCategory = ref(initialCategoryFilter)
const selectedAuthor = ref(initialAuthorFilter)
const selectedActive = ref(null)
const categories = ref(hasInitialCategories ? [...biblioMemoryCache.metaCategories] : [])
const authors = ref(hasInitialAuthors ? [...biblioMemoryCache.metaAuthors] : [])

const selectedBooks = ref([])
/** Clears selected books. @returns {void} */
const clearSelection = () => {
  selectedBooks.value = []
}

const bulkActive = ref(null)
const bulkCategory = ref(null)
const bulkAuthor = ref(null)
const bulkSaving = ref(false)

const totalPages = computed(() => Math.ceil(totalRecords.value / limit.value) || 1)
const recordsSummary = computed(() => {
  const start = totalRecords.value === 0 ? 0 : (page.value - 1) * limit.value + 1
  const end = Math.min(page.value * limit.value, totalRecords.value)
  return t('Book.total_records').replace('{0}', totalRecords.value).replace('{1}', `${start} - ${end}`)
})
const pageNavBtns = computed(() => buildPageNavBtns(page.value, totalPages.value, t, 'Book'))
const isAllSelected = computed(() => books.value.length > 0 && books.value.every((b) => selectedBooks.value.some((sb) => sb.id === b.id)))

/** Toggles selection for all rows on the page. @returns {void} */
const toggleSelectAll = () => {
  const pageIds = new Set(books.value.map((b) => b.id))
  if (isAllSelected.value) {
    selectedBooks.value = selectedBooks.value.filter((sb) => !pageIds.has(sb.id))
  } else {
    const already = new Set(selectedBooks.value.map((sb) => sb.id))
    selectedBooks.value = [...selectedBooks.value, ...books.value.filter((b) => !already.has(b.id))]
  }
}

/** Checks if a book row is selected. @param {Record<string, any>} book @returns {boolean} */
const isBookSelected = (book) => selectedBooks.value.some((b) => b.id === book.id)

/** Toggles selection for a single book row. @param {Record<string, any>} book @returns {void} */
const toggleBookSelection = (book) => {
  const index = selectedBooks.value.findIndex((b) => b.id === book.id)
  if (index >= 0) {
    selectedBooks.value.splice(index, 1)
  } else {
    selectedBooks.value.push(book)
  }
}

let listController = null

/** Loads paginated books from backend API. @param {{ silent?: boolean }} [opts={}] @returns {Promise<void>} */
const fetchBooks = ({ silent = false } = {}) =>
  fetchBookListPage(
    {
      page,
      limit,
      searchName,
      searchIsbn,
      selectedCategory,
      selectedAuthor,
      selectedActive,
      permissions,
      books,
      totalRecords,
      loading,
      showToast,
      t,
      getController: () => listController,
      setController: (ctrl) => {
        listController = ctrl
      }
    },
    silent
  )

watch(totalPages, (newPages) => {
  if (page.value > newPages) {
    page.value = newPages
    clearSelection()
    fetchBooks({ silent: true })
  }
})

/** Navigates to a target page. @param {number} newPage @returns {void} */
const goToPage = (newPage) => {
  if (newPage >= 1 && newPage <= totalPages.value) {
    page.value = newPage
    clearSelection()
    fetchBooks()
  }
}
/** Updates page size and reloads page 1. @param {Event} e @returns {void} */
const onLimitChange = (e) => {
  limit.value = Number(e.target.value)
  page.value = 1
  clearSelection()
  fetchBooks()
}
/** Submits active search filters. @returns {void} */
const handleSearch = () => {
  page.value = 1
  clearSelection()
  fetchBooks()
}

/** Resets all filters and clean URL state. @returns {void} */
const handleReset = () => {
  searchName.value = ''
  searchIsbn.value = ''
  selectedCategory.value = null
  selectedAuthor.value = null
  selectedActive.value = null
  page.value = 1
  clearSelection()
  if (window.location.pathname !== BIBLIO_API.book.page) {
    window.history.replaceState(window.history.state, '', BIBLIO_API.book.page)
  }
  fetchBooks()
}

/** Filters books by author ID via clean segment URL. @param {number|string} authorId @returns {void} */
const filterByAuthor = (authorId) => {
  const idNum = Number(authorId)
  selectedAuthor.value = idNum
  selectedCategory.value = null
  page.value = 1
  clearSelection()
  window.history.replaceState(window.history.state, '', BIBLIO_API.book.byAuthor(idNum))
  fetchBooks()
}

/** Filters books by category ID via clean segment URL. @param {number|string} categoryId @returns {void} */
const filterByCategory = (categoryId) => {
  const idNum = Number(categoryId)
  selectedCategory.value = idNum
  selectedAuthor.value = null
  page.value = 1
  clearSelection()
  window.history.replaceState(window.history.state, '', BIBLIO_API.book.byCategory(idNum))
  fetchBooks()
}

const quickViewBook = ref(null)
const quickViewLoading = ref(false)
let quickViewReqId = 0

/** Opens book quick-view drawer and hydrates details. @param {Record<string, any>} book @returns {Promise<void>} */
const openQuickView = async (book) => {
  if (!permissions.value.canView) {
    return
  }
  const reqId = ++quickViewReqId
  quickViewBook.value = { ...book, activity_logs: [] }
  quickViewLoading.value = true
  try {
    const res = await biblioHttp.get(BIBLIO_API.book.show(book.id))
    if (reqId !== quickViewReqId) {
      return
    }
    if (res.data && res.data.success) {
      quickViewBook.value = res.data.book
    }
  } catch {
    if (reqId === quickViewReqId) {
      quickViewBook.value = null
      showToast('error', '', t('Book.server_error'))
    }
  } finally {
    if (reqId === quickViewReqId) {
      quickViewLoading.value = false
    }
  }
}

const deleteModalState = ref({ isOpen: false, title: '', itemTitle: '', onConfirm: null })

/** Executes confirmed delete action and closes modal. @returns {void} */
const executeDelete = () => {
  if (deleteModalState.value.onConfirm) {
    deleteModalState.value.onConfirm()
  }
  deleteModalState.value.isOpen = false
}

/** Invalidates memory caches after book mutations. @param {Array<number|string>} [bookIds=[]] @returns {void} */
const invalidateAfterBookMutation = (bookIds = []) =>
  invalidateBiblioCache({ books: true, authors: true, categories: true, authorsById: true, categoriesById: true, booksById: bookIds.map(Number) })

const togglingIds = new Set()
/** Optimistically toggles active status for a book. @param {Record<string, any>} book @returns {Promise<void>} */
const toggleActive = (book) => {
  if (!permissions.value.canAction) {
    return Promise.resolve()
  }
  return executeBookStatusToggle(book, togglingIds, showToast, t)
}

/** Applies bulk field updates to selected books. @returns {Promise<void>} */
const handleBulkUpdate = () => executeBookBulkUpdate({
  selectedBooks,
  bulkSaving,
  bulkActive,
  bulkCategory,
  bulkAuthor,
  showToast,
  t,
  invalidateAfterBookMutation,
  clearSelection,
  fetchBooks
})

/** Opens bulk delete confirmation modal. @returns {void} */
const handleBulkDelete = () => executeBookBulkDelete({
  selectedBooks,
  deleteModalState,
  bulkSaving,
  books,
  page,
  showToast,
  t,
  invalidateAfterBookMutation,
  clearSelection,
  fetchBooks
})

/** Opens delete confirmation modal for one book. @param {Record<string, any>} book @returns {void} */
const handleDeleteBook = (book) => executeSingleBookDelete(book, {
  deleteModalState,
  selectedBooks,
  books,
  page,
  showToast,
  t,
  invalidateAfterBookMutation,
  fetchBooks
})

/** Closes lightbox or quick-view modal on Escape. @param {KeyboardEvent} e @returns {void} */
const onKeydown = (e) => {
  if (e.key === 'Escape') {
    if (lightboxImage.value) {
      lightboxImage.value = null
    } else if (quickViewBook.value) {
      quickViewBook.value = null
    }
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  consumeBiblioWindowFlash(showToast, t)
  if (!hasInitialCategories || !hasInitialAuthors) {
    loadBiblioBookMeta(categories, authors)
  }
  if (ssrBooks === null) {
    fetchBooks({ silent: cachedInitialBooks !== null })
  }
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  if (listController) {
    listController.abort()
  }
  quickViewReqId++
})
</script>

<template>
  <div class="py-4 space-y-6">
    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb icon="pi pi-book" :pageTitle="t('Book.list_title')" :items="[{ title: t('Book.home'), url: '/dashboard' }, { title: t('Book.title') }]">
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <a :href="BIBLIO_API.book.export" class="btn-outline" :title="t('Book.export_csv')"><i class="pi pi-download text-xs"></i><span>{{ t('Book.csv_excel') }}</span></a>
          <a v-if="permissions.canAction" href="/bibliobook/add" class="btn"><i class="pi pi-plus text-xs"></i><span>{{ t('Book.add_new') }}</span></a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Filters Toolbar -->
    <div class="card p-3.5 sm:p-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
        <div class="lg:col-span-2 relative"><i class="pi pi-book absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i><input type="text" v-model="searchName" :placeholder="t('Book.search_book_name')" @keyup.enter="handleSearch" class="form-control h-10 pl-9 pr-4 text-xs" /></div>
        <div class="lg:col-span-2 relative"><i class="pi pi-hashtag absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i><input type="text" v-model="searchIsbn" :placeholder="t('Book.search_isbn')" @keyup.enter="handleSearch" class="form-control h-10 pl-9 pr-4 text-xs" /></div>
        <div class="lg:col-span-2 relative">
          <select v-model="selectedCategory" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option :value="null" class="text-ld dark:bg-dark">{{ t('Book.all_categories') }}</option>
            <option v-for="c in categories" :key="c.id" :value="c.id" class="text-ld dark:bg-dark">{{ c.name }}</option>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
        </div>
        <div class="lg:col-span-2 relative">
          <select v-model="selectedAuthor" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option :value="null" class="text-ld dark:bg-dark">{{ t('Book.all_authors') }}</option>
            <option v-for="a in authors" :key="a.id" :value="a.id" class="text-ld dark:bg-dark">{{ a.name }}</option>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
        </div>
        <div class="lg:col-span-2 relative">
          <select v-model="selectedActive" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option :value="null" class="text-ld dark:bg-dark">{{ t('Book.all_statuses') }}</option>
            <option :value="1" class="text-ld dark:bg-dark">{{ t('Book.field.active') }}</option>
            <option :value="0" class="text-ld dark:bg-dark">{{ t('Book.field.inactive') }}</option>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
        </div>
        <div class="lg:col-span-2 flex items-center gap-2">
          <button type="button" @click="handleSearch" class="btn flex-1 h-10 text-xs font-medium"><i class="pi pi-search text-xs"></i><span>{{ t('Book.search') }}</span></button>
          <button type="button" @click="handleReset" class="btn-outline w-10 h-10 p-0 shrink-0" :title="t('Book.reset')"><i class="pi pi-refresh text-xs"></i></button>
        </div>
      </div>
    </div>

    <!-- Top Pagination Bar -->
    <div class="card flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 sm:px-5 py-3 text-xs text-muted">
      <div class="flex flex-wrap items-center gap-3">
        <div class="flex items-center gap-1.5">
          <span class="font-medium">{{ t('Book.per_page') }}</span>
          <select :value="limit" @change="onLimitChange" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
            <option v-for="n in [10, 15, 20, 50, 100]" :key="n" :value="n">{{ n }}</option>
          </select>
        </div>
        <span>{{ recordsSummary }}</span>
      </div>
      <div class="flex items-center gap-1">
        <button v-for="btn in pageNavBtns.slice(0, 2)" :key="btn.key" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
        <span class="px-3 text-xs font-medium text-ld">{{ t('Book.pagination.page') }} {{ page }} / {{ totalPages }}</span>
        <button v-for="btn in pageNavBtns.slice(2)" :key="btn.key" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
      </div>
    </div>

    <!-- Data Table Section -->
    <div class="card overflow-hidden">
      <div class="max-w-full overflow-x-auto custom-scrollbar">
        <table class="min-w-230 w-full border-collapse text-left text-sm text-muted">
          <thead>
            <tr class="table-header-row">
              <th v-if="permissions.canAction" class="w-12 px-4 py-3.5 text-center"><input type="checkbox" :checked="isAllSelected" @change="toggleSelectAll" class="form-check-input cursor-pointer" /></th>
              <th class="w-16 px-4 py-3.5">{{ t('Book.id') }}</th>
              <th class="w-20 px-4 py-3.5">{{ t('Book.book_image') }}</th>
              <th class="w-2/6 px-4 py-3.5">{{ t('Book.book_name') }}</th>
              <th class="w-1/5 px-4 py-3.5">{{ t('Book.book_author_id') }}</th>
              <th class="w-1/6 px-4 py-3.5">{{ t('Book.book_category_id') }}</th>
              <th class="w-36 px-4 py-3.5">{{ t('Book.book_isbn') }}</th>
              <th class="w-24 px-4 py-3.5 text-center">{{ t('Book.is_active_label') }}</th>
              <th class="w-32 px-4 py-3.5 text-right">{{ t('Book.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder">
            <tr v-if="loading">
              <td :colspan="permissions.canAction ? 9 : 8" class="px-5 py-8 text-center text-muted">
                <div class="flex items-center justify-center gap-2"><i class="pi pi-spin pi-spinner text-primary text-lg"></i><span>{{ t('Book.loading') }}</span></div>
              </td>
            </tr>

            <tr v-else-if="books.length === 0">
              <td :colspan="permissions.canAction ? 9 : 8" class="py-14 px-4 text-center">
                <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                  <div class="w-14 h-14 rounded-xl bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center mb-4"><i class="pi pi-search text-xl"></i></div>
                  <h3 class="text-sm font-bold text-ld mb-1">{{ t('Book.record_not_found') }}</h3>
                  <p class="text-xs text-muted mb-5 leading-relaxed text-center">{{ t('Book.no_records') }}</p>
                  <button type="button" @click="handleReset" class="btn-outline h-10 text-xs font-medium cursor-pointer"><i class="pi pi-refresh text-xs"></i><span>{{ t('Book.reset') }}</span></button>
                </div>
              </td>
            </tr>

            <tr v-else v-for="book in books" :key="book.id" class="light-dark-hoverbg transition-colors">
              <td v-if="permissions.canAction" class="px-4 py-3 text-center"><input type="checkbox" :checked="isBookSelected(book)" @change="toggleBookSelection(book)" class="form-check-input cursor-pointer" /></td>
              <td class="px-4 py-3 font-mono text-xs text-muted">#{{ book.id }}</td>
              <td class="px-4 py-3">
                <div
                  class="relative group/cover inline-block"
                  :class="permissions.canView ? 'cursor-pointer' : ''"
                  @click="permissions.canView && openQuickView(book)"
                  :title="permissions.canView ? t('Book.quick_view_title') : book.name"
                >
                  <img
                    v-if="book.image"
                    :src="getImageUrl(book.thumb || book.image)"
                    :alt="t('Book.book_image')"
                    loading="lazy"
                    decoding="async"
                    :class="permissions.canView ? 'group-hover/cover:scale-110 cursor-pointer' : ''"
                    class="w-11 h-15 object-cover rounded-lg shadow-xs border border-ld transition-transform duration-200 relative"
                    @error="(e) => e.target.classList.add('hidden')"
                  />
                  <div v-else :class="permissions.canView ? 'cursor-pointer' : ''" class="w-11 h-15 bg-lightgray dark:bg-darkgray border border-dashed border-ld rounded-lg flex items-center justify-center text-muted">
                    <i class="pi pi-book text-base"></i>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3 font-medium text-ld">
                <button v-if="permissions.canView" type="button" @click="openQuickView(book)" class="block truncate max-w-xs font-medium text-sm text-left text-ld hover:text-primary transition-colors cursor-pointer" :title="book.name">{{ book.name }}</button>
                <span v-else class="block truncate max-w-xs font-medium text-sm text-ld" :title="book.name">{{ book.name }}</span>
              </td>
              <td class="px-4 py-3">
                <button type="button" :disabled="!book.author_id" @click="book.author_id && filterByAuthor(book.author_id)" class="flex items-center gap-2.5 group text-left enabled:cursor-pointer" :title="book.author_id ? `${book.author_name || ''} — ${t('Book.filter_by_author_title')}` : book.author_name">
                  <span class="w-7 h-7 rounded-full bg-lightprimary dark:bg-darkprimary text-primary font-semibold text-xs flex items-center justify-center shrink-0 group-enabled:group-hover:bg-primary group-enabled:group-hover:text-white transition-colors">{{ (book.author_name || t('Book.book_author_id')).charAt(0).toLocaleUpperCase('tr') }}</span>
                  <span class="font-medium text-xs text-ld group-enabled:group-hover:text-primary truncate max-w-45 transition-colors">{{ book.author_name || '-' }}</span>
                </button>
              </td>
              <td class="px-4 py-3">
                <button type="button" :disabled="!book.category_id" @click="book.category_id && filterByCategory(book.category_id)" class="badge-md enabled:hover:bg-primary/20 transition-colors enabled:cursor-pointer" :title="book.category_id ? `${book.category_name || ''} — ${t('Book.filter_by_category_title')}` : book.category_name">
                  <span class="w-1.5 h-1.5 rounded-full bg-primary"></span><span class="truncate max-w-32.5">{{ book.category_name || '-' }}</span>
                </button>
              </td>
              <td class="px-4 py-3">
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-lightgray dark:bg-white/5 font-mono text-xs text-ld"><i class="pi pi-barcode text-xs text-muted"></i><span>{{ book.isbn || '-' }}</span></div>
              </td>
              <td class="px-4 py-3 text-center">
                <button v-if="permissions.canAction" type="button" @click="toggleActive(book)" :class="[book.is_active ? 'badge-success hover:bg-success/20' : 'badge-neutral hover:bg-border/60 dark:hover:bg-white/15', 'transition cursor-pointer']" :title="book.is_active ? t('Book.click_to_deactivate') : t('Book.click_to_activate')">
                  <span class="w-1.5 h-1.5 rounded-full" :class="book.is_active ? 'bg-success' : 'bg-bodytext'"></span>
                  <span>{{ book.is_active ? t('Book.field.active') : t('Book.field.inactive') }}</span>
                </button>
                <span v-else :class="book.is_active ? 'badge-success' : 'badge-neutral'">
                  <span class="w-1.5 h-1.5 rounded-full" :class="book.is_active ? 'bg-success' : 'bg-bodytext'"></span>
                  <span>{{ book.is_active ? t('Book.field.active') : t('Book.field.inactive') }}</span>
                </span>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <div class="table-actions">
                  <a v-if="permissions.canView" :href="`/bibliobook/show/${book.id}`" class="btn-action-view" :title="t('Book.view')"><i class="pi pi-eye text-xs"></i></a>
                  <a v-if="permissions.canAction" :href="`/bibliobook/edit/${book.id}`" class="btn-action-edit" :title="t('Book.edit')"><i class="pi pi-pencil text-xs"></i></a>
                  <button type="button" v-if="permissions.canAction" @click="handleDeleteBook(book)" class="btn-action-delete" :title="t('Book.delete')"><i class="pi pi-trash text-xs"></i></button>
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
            <select :value="limit" @change="onLimitChange" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
              <option v-for="n in [10, 15, 20, 50, 100]" :key="n" :value="n">{{ n }}</option>
            </select>
          </div>
          <span>{{ recordsSummary }}</span>
        </div>
        <div class="flex items-center gap-1">
          <button v-for="btn in pageNavBtns.slice(0, 2)" :key="btn.key" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
          <span class="px-3 text-xs font-medium text-ld">{{ t('Book.pagination.page') }} {{ page }} / {{ totalPages }}</span>
          <button v-for="btn in pageNavBtns.slice(2)" :key="btn.key" type="button" @click="goToPage(btn.p)" :disabled="btn.dis || loading" class="btn-icon-outline" :title="btn.title"><i :class="btn.icon"></i></button>
        </div>
      </div>
    </div>

    <!-- Bulk Action Bar -->
    <div v-if="permissions.canAction && selectedBooks.length > 0" class="card border-primary/30 bg-lightprimary dark:bg-darkprimary p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <span class="text-xs font-semibold text-primary">{{ t('Book.selected_books').replace('{0}', selectedBooks.length) }}</span>
      <div class="flex flex-wrap items-center gap-2">
        <select v-model="bulkActive" class="form-select h-9 w-auto px-3 py-1 text-xs cursor-pointer"><option :value="null">{{ t('Book.bulk_select_status') }}</option><option :value="1">{{ t('Book.bulk_make_active') }}</option><option :value="0">{{ t('Book.bulk_make_passive') }}</option></select>
        <select v-model="bulkCategory" class="form-select h-9 w-auto px-3 py-1 text-xs cursor-pointer"><option :value="null">{{ t('Book.bulk_select_category') }}</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
        <select v-model="bulkAuthor" class="form-select h-9 w-auto px-3 py-1 text-xs cursor-pointer"><option :value="null">{{ t('Book.bulk_select_author') }}</option><option v-for="a in authors" :key="a.id" :value="a.id">{{ a.name }}</option></select>
        <button type="button" :disabled="bulkSaving" @click="handleBulkUpdate" class="btn-md bg-success hover:bg-successemphasis h-9 px-3.5 text-xs"><i :class="bulkSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Book.bulk_update') }}</span></button>
        <button type="button" :disabled="bulkSaving" @click="handleBulkDelete" class="btn-error h-9 px-3.5 text-xs"><i class="pi pi-trash text-xs"></i><span>{{ t('Book.bulk_delete') }}</span></button>
      </div>
    </div>

    <!-- Quick-View Modal (Details & Audit Trail) -->
    <div v-if="quickViewBook" class="modal-backdrop z-9998" @click.self="quickViewBook = null">
      <div class="modal-card max-w-2xl max-h-[85vh] overflow-y-auto custom-scrollbar p-5 sm:p-6 space-y-5">
        <div class="flex items-start justify-between gap-4 border-b border-ld pb-4">
          <div class="flex flex-col sm:flex-row sm:items-center gap-4">
            <img v-if="quickViewBook.image" :src="getImageUrl(quickViewBook.thumb || quickViewBook.image)" :alt="quickViewBook.name || t('Book.book_image')" decoding="async" @click="lightboxImage = getImageUrl(quickViewBook.image)" class="w-16 h-22 object-cover rounded-lg shadow-xs border border-ld shrink-0 cursor-pointer hover:opacity-90 transition" />
            <div v-else class="w-16 h-22 rounded-lg bg-lightgray dark:bg-darkgray flex items-center justify-center text-muted shrink-0"><i class="pi pi-book text-2xl"></i></div>
            <div>
              <span class="badge-md">{{ quickViewBook.category_name || '-' }}</span>
              <h3 class="text-base sm:text-lg font-bold text-ld mt-1">{{ quickViewBook.name }}</h3>
              <p class="text-xs text-muted">{{ quickViewBook.author_name || '-' }} • {{ t('Book.book_isbn') }}: {{ quickViewBook.isbn || '-' }}</p>
            </div>
          </div>
          <button type="button" @click="quickViewBook = null" class="w-8 h-8 shrink-0 rounded-lg bg-lightgray dark:bg-darkgray text-muted hover:text-ld flex items-center justify-center cursor-pointer"><i class="pi pi-times text-xs"></i></button>
        </div>

        <div v-if="quickViewLoading" class="py-8 text-center text-xs text-muted"><i class="pi pi-spin pi-spinner text-primary mr-2"></i> {{ t('Book.loading') }}</div>
        <div v-else class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld"><span class="text-muted block text-xs uppercase font-bold">{{ t('Book.book_publish_date') }}</span><span class="font-semibold text-ld">{{ formatDateTR(quickViewBook.publish_date) }}</span></div>
            <div class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld"><span class="text-muted block text-xs uppercase font-bold">{{ t('Book.book_editor') }}</span><span class="font-semibold text-ld">{{ quickViewBook.editor || '-' }}</span></div>
            <div class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld"><span class="text-muted block text-xs uppercase font-bold">{{ t('Book.is_active_label') }}</span><span :class="quickViewBook.is_active ? 'text-success font-bold' : 'text-muted font-bold'">{{ quickViewBook.is_active ? t('Book.field.active') : t('Book.field.inactive') }}</span></div>
          </div>

          <div v-if="quickViewBook.description" class="p-3.5 rounded-lg bg-lightgray dark:bg-darkgray/40 border border-ld text-xs text-ld leading-relaxed whitespace-pre-line">{{ quickViewBook.description }}</div>

          <div v-if="quickViewBook.singing_days && quickViewBook.singing_days.length > 0" class="space-y-2 border-t border-ld pt-3">
            <div class="text-xs font-bold text-ld flex items-center gap-1.5"><i class="pi pi-calendar text-primary"></i><span>{{ t('Book.singing_days') }}</span></div>
            <div class="flex flex-wrap gap-2"><span v-for="sd in quickViewBook.singing_days" :key="sd.id || sd.range" class="badge-md font-mono font-medium">{{ sd.range }}</span></div>
          </div>

          <div v-if="quickViewBook.gallery_images && quickViewBook.gallery_images.length > 0" class="space-y-2 border-t border-ld pt-3">
            <div class="text-xs font-bold text-ld flex items-center gap-1.5"><i class="pi pi-images text-primary"></i><span>{{ t('Book.gallery_count').replace('{0}', quickViewBook.gallery_images.length) }}</span></div>
            <div class="grid grid-cols-4 sm:grid-cols-6 gap-2">
              <button v-for="gImg in quickViewBook.gallery_images" :key="gImg.id" type="button" @click="lightboxImage = gImg.image_url" class="aspect-square rounded-lg overflow-hidden border border-ld bg-lightgray dark:bg-darkgray block cursor-pointer"><img :src="gImg.image_thumb_url || gImg.image_url" :alt="t('Book.gallery_image_alt')" loading="lazy" decoding="async" class="w-full h-full object-cover hover:scale-110 transition-transform" /></button>
            </div>
          </div>

          <!-- Audit History Timeline inside Quick-View -->
          <div class="card card-body space-y-3">
            <div class="flex items-center justify-between border-b border-ld pb-2.5">
              <span class="text-xs font-semibold text-ld">{{ t('BiblioSystem.audit.title') }}</span>
              <span class="badge-neutral">{{ t('BiblioSystem.audit.ops_count').replace('{0}', (quickViewBook.activity_logs || []).length) }}</span>
            </div>
            <div v-if="!quickViewBook.activity_logs || quickViewBook.activity_logs.length === 0" class="py-4 text-center text-xs text-muted">{{ t('BiblioSystem.audit.empty') }}</div>
            <div v-else class="space-y-2 max-h-48 overflow-y-auto custom-scrollbar pr-1">
              <div v-for="log in quickViewBook.activity_logs" :key="log.id" class="rounded-lg border border-ld bg-lightgray dark:bg-darkgray p-3.5 space-y-2">
                <div class="flex items-center justify-between text-xs">
                  <div class="flex items-center gap-2"><span :class="auditBadgeClass(log.action)">{{ auditActionLabel(log.action, t) }}</span><span class="font-semibold text-ld">{{ log.username || t('BiblioSystem.logs.system') }}</span></div>
                  <span class="font-mono text-muted">{{ log.created_at }}</span>
                </div>
                <div v-if="log.details && log.details.changes" class="space-y-1">
                  <div v-for="(diff, field) in log.details.changes" :key="field" class="flex flex-wrap items-center gap-1 text-xs">
                    <span class="font-semibold text-ld">{{ field }}:</span>
                    <span class="line-through text-error bg-lighterror dark:bg-darkerror px-1 rounded font-mono">{{ formatAuditDiffValue(diff, 'old', t) }}</span><i class="pi pi-arrow-right text-xs text-muted"></i><span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1 rounded font-mono font-medium">{{ formatAuditDiffValue(diff, 'new', t) }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="form-actions">
            <a v-if="permissions.canView" :href="`/bibliobook/show/${quickViewBook.id}`" class="btn-outline">{{ t('Book.full_detail_page') }}</a>
            <a v-if="permissions.canAction" :href="`/bibliobook/edit/${quickViewBook.id}`" class="btn">{{ t('Book.edit') }}</a>
          </div>
        </div>
      </div>
    </div>

    <!-- Fullscreen Image Lightbox Modal -->
    <div v-if="lightboxImage" class="modal-backdrop z-9999 bg-dark/80 backdrop-blur-md" @click.self="lightboxImage = null">
      <div class="relative max-w-3xl w-full flex flex-col items-center">
        <button type="button" @click="lightboxImage = null" class="absolute -top-10 right-0 w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer"><i class="pi pi-times text-sm"></i></button>
        <img :src="lightboxImage" :alt="quickViewBook?.name || t('Book.book_image')" class="max-h-[80vh] w-auto rounded-xl shadow-xl border border-white/10 object-contain" />
      </div>
    </div>

    <ConfirmDeleteModal :isOpen="deleteModalState.isOpen" :title="deleteModalState.title" :description="t('Book.soft_delete_desc')" :itemTitle="deleteModalState.itemTitle" :cancelLabel="t('Book.delete_cancel_button')" :confirmLabel="t('Book.delete_confirm_button')" @close="deleteModalState.isOpen = false" @confirm="executeDelete" />
  </div>
</template>
