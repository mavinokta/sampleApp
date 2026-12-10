/**
 * Biblio Module — Shared View Logic Utilities (`BiblioBookAdd`, `BiblioBookEdit`, `BiblioBookList`, `BiblioBookShow`)
 *
 * Keeps Vue 3 (MPA) SFCs crisp, readable (`DOC-07`), and safely below the file-size ceiling
 * while staying strictly inside the official `Frontend/utils/` layer (`AGENTS.md §0.4`).
 */
import { navigateTo } from '@/composables/usePageRouter'
import biblioHttp, { isBiblioCancel } from './biblioHttp'
import { BIBLIO_API } from './biblioApi'
import { biblioMemoryCache, getBiblioByIdMap, hydrateBiblioBookMeta, invalidateBiblioCache, rememberBiblioBooks } from './biblioCache'
import {
  buildBookFormData,
  compareTR,
  createBiblioUid,
  emptyBookForm,
  formatAuditDiffValue,
  formatAuditVal,
  parseDateToDDMMYYYY,
  revokeBlobUrl,
  toBool,
  toSingingDayRanges,
  toBookFormValues,
  mergeBookFields
} from './biblioHelpers'

export { formatAuditDiffValue }

/**
 * Validates start/end ISO date inputs and appends a `DD.MM.YYYY - DD.MM.YYYY` singing-day range.
 *
 * @param {string[]} list Existing range list
 * @param {string} startDate Start date (`YYYY-MM-DD`)
 * @param {string} endDate End date (`YYYY-MM-DD`)
 * @param {(key: string) => string} t Translator function
 * @returns {{ ok: boolean, list?: string[], error?: string }}
 */
export const addSingingDayRange = (list, startDate, endDate, t) => {
  if (!startDate || !endDate) {
    return { ok: false, error: t('Book.select_date_range_error') }
  }
  if (endDate < startDate) {
    return { ok: false, error: t('Book.invalid_date_range_error') }
  }
  const rangeStr = `${parseDateToDDMMYYYY(startDate)} - ${parseDateToDDMMYYYY(endDate)}`
  if (list.includes(rangeStr)) {
    return { ok: false, error: t('Book.duplicate_date_range_error') }
  }
  return { ok: true, list: [...list, rangeStr] }
}

/**
 * Wraps newly selected `File` objects into blob-backed pending gallery preview items.
 *
 * @param {Array<{ uid: string, file: File, name: string, url: string }>} current Existing pending items
 * @param {FileList|File[]|null|undefined} rawFiles Browser file list
 * @returns {Array<{ uid: string, file: File, name: string, url: string }>}
 */
export const appendPendingGalleryFiles = (current, rawFiles) => {
  const files = Array.from(rawFiles || [])
  if (files.length === 0) {
    return current
  }
  const added = files.map((file) => ({
    uid: createBiblioUid('gal'),
    file,
    name: file.name,
    url: URL.createObjectURL(file)
  }))
  return [...current, ...added]
}

/**
 * Removes a pending gallery item by index and safely revokes its blob URL when unused as cover.
 *
 * @param {Array<{ uid: string, file: File, name: string, url: string }>} current Pending items
 * @param {number} idx Index to remove
 * @param {string|null} coverUrl Current cover preview URL
 * @returns {Array<{ uid: string, file: File, name: string, url: string }>}
 */
export const removePendingGalleryItem = (current, idx, coverUrl) => {
  const item = current[idx]
  if (!item) {
    return current
  }
  const next = current.filter((_, i) => i !== idx)
  if (item.url !== coverUrl) {
    revokeBlobUrl(item.url)
  }
  return next
}

/**
 * Moves a pending gallery upload left (`prev`) or right (`next`).
 *
 * @param {Array<{ uid: string, file: File, name: string, url: string }>} current Pending items
 * @param {number} idx Source index
 * @param {'prev'|'next'} direction Reorder direction
 * @returns {Array<{ uid: string, file: File, name: string, url: string }>}
 */
export const reorderPendingGalleryItem = (current, idx, direction) => {
  const target = direction === 'prev' ? idx - 1 : idx + 1
  if (target < 0 || target >= current.length) {
    return current
  }
  const next = [...current]
  const tmp = next[idx]
  next[idx] = next[target]
  next[target] = tmp
  return next
}

/**
 * Promotes a pending gallery upload to the book cover slot, pushing any previous pending cover file back to gallery.
 *
 * @param {Array<{ uid: string, file: File, name: string, url: string }>} galleryList Pending items
 * @param {number} idx Index to promote
 * @param {File|null} prevCoverFile Currently queued cover file
 * @param {string|null} prevCoverUrl Current cover preview URL
 * @returns {{ gallery: Array<Record<string, any>>, selectedFile: File, imagePreview: string }|null}
 */
export const promotePendingGalleryToCover = (galleryList, idx, prevCoverFile, prevCoverUrl) => {
  const chosen = galleryList[idx]
  if (!chosen) {
    return null
  }
  const next = galleryList.filter((_, i) => i !== idx)
  if (prevCoverFile && typeof prevCoverUrl === 'string' && prevCoverUrl.startsWith('blob:')) {
    next.push({
      uid: createBiblioUid('gal'),
      file: prevCoverFile,
      name: prevCoverFile.name,
      url: prevCoverUrl
    })
  }
  return {
    gallery: next,
    selectedFile: chosen.file,
    imagePreview: chosen.url
  }
}

/**
 * Filters cached book rows by optional Author ID and Category ID URL segment filters.
 *
 * @param {Array<Record<string, any>>|null} list Cached book list
 * @param {number|null} authorId Route author filter
 * @param {number|null} categoryId Route category filter
 * @returns {Array<Record<string, any>>|null}
 */
export const filterCachedBooks = (list, authorId, categoryId) => {
  if (!Array.isArray(list)) {
    return null
  }
  if (authorId === null && categoryId === null) {
    return [...list]
  }
  return list.filter((b) => {
    if (authorId !== null && Number(b.author_id) !== authorId) {
      return false
    }
    if (categoryId !== null && Number(b.category_id) !== categoryId) {
      return false
    }
    return true
  })
}

/**
 * Merges freshly loaded `add-data` / `show` quick-create permissions with defaults.
 *
 * @param {Record<string, any>|null|undefined} serverPerms API permission flags
 * @param {Record<string, boolean>} current Current permission flags
 * @returns {Record<string, boolean>}
 */
export const mergeQuickPermissions = (serverPerms, current) => {
  if (!serverPerms || typeof serverPerms !== 'object') {
    return current
  }
  return {
    ...current,
    canCreateAuthor: serverPerms.canCreateAuthor ?? current.canCreateAuthor,
    canCreateCategory: serverPerms.canCreateCategory ?? current.canCreateCategory
  }
}

/**
 * Synchronizes Author/Category dropdown caches from an API metadata response payload.
 *
 * @param {Record<string, any>} data API response payload
 * @param {import('vue').Ref<Array<Object>>} categoriesRef Categories ref
 * @param {import('vue').Ref<Array<Object>>} authorsRef Authors ref
 * @returns {void}
 */
export const syncDropdownsFromPayload = (data, categoriesRef, authorsRef) => {
  if (!data || !data.success) {
    return
  }
  if (Array.isArray(data.categories)) {
    categoriesRef.value = data.categories
      .map((c) => ({ id: Number(c.id), name: c.name }))
      .sort((a, b) => compareTR(a.name, b.name))
    biblioMemoryCache.metaCategories = [...categoriesRef.value]
  }
  if (Array.isArray(data.authors)) {
    authorsRef.value = data.authors
      .map((a) => ({ id: Number(a.id), name: a.name }))
      .sort((a, b) => compareTR(a.name, b.name))
    biblioMemoryCache.metaAuthors = [...authorsRef.value]
  }
}

/**
 * Merges fetched server book details into reactive edit state while preserving untouched edits.
 *
 * @param {Record<string, any>} serverBook Fresh book record from server
 * @param {Record<string, any>} state Reactive refs bundle from `BiblioBookEdit.vue`
 * @param {boolean} [force=false] Discard local overrides after HTTP 409 conflict
 * @returns {{ formBase: Record<string, any>, singingDaysBase: string[] }}
 */
export const applyServerBookToEditState = (serverBook, state, force = false) => {
  const fresh = toBookFormValues(serverBook)
  state.book.value = mergeBookFields(state.book.value, state.formBase, fresh, force)
  state.expectedUpdatedAt.value = serverBook.updated_at ? String(serverBook.updated_at) : ''

  if (force || (!state.selectedFile.value && !state.imageRemoved.value)) {
    if (force) {
      state.releaseCoverPreview()
      state.selectedFile.value = null
      state.imageRemoved.value = false
    }
    state.imagePreview.value = serverBook.image || null
  }
  if (force && state.galleryPreviews.value.length > 0) {
    state.galleryPreviews.value.forEach((item) => revokeBlobUrl(item.url))
    state.galleryPreviews.value = []
  }
  state.existingGallery.value = serverBook.gallery_images || []

  const freshDays = toSingingDayRanges(serverBook.singing_days)
  const sameDays =
    state.singingDays.value.length === state.singingDaysBase.length &&
    state.singingDays.value.every((v, i) => v === state.singingDaysBase[i])

  if (force) {
    state.singingDays.value = freshDays
  } else if (!state.serverSynced.value && !state.initialHasDays) {
    state.singingDays.value = Array.from(new Set([...freshDays, ...state.singingDays.value]))
  } else if (sameDays) {
    state.singingDays.value = freshDays
  }

  state.activityLogs.value = serverBook.activity_logs || []
  state.serverSynced.value = true

  return {
    formBase: fresh,
    singingDaysBase: [...freshDays]
  }
}

/**
 * Performs an optimistic active/inactive toggle on a book row and synchronizes caches.
 *
 * @param {Record<string, any>} book Target book row object
 * @param {Set<number>} togglingIds Active request lock set
 * @param {(type: string, title: string, message: string) => void} showToast Toast notifier
 * @param {(key: string) => string} t Translator function
 * @returns {Promise<void>}
 */
export const executeBookStatusToggle = async (book, togglingIds, showToast, t) => {
  const bookId = Number(book.id)
  if (togglingIds.has(bookId)) {
    return
  }
  togglingIds.add(bookId)
  const previous = toBool(book.is_active)
  const newStatus = !previous
  book.is_active = newStatus

  try {
    const params = new URLSearchParams({ is_active: newStatus ? '1' : '0' })
    const res = await biblioHttp.post(BIBLIO_API.book.active(bookId), params)
    if (res.data && res.data.success) {
      const confirmed = typeof res.data.is_active === 'boolean' ? res.data.is_active : newStatus
      const updatedAt = res.data.updated_at || book.updated_at || ''
      book.is_active = confirmed
      if (updatedAt) {
        book.updated_at = updatedAt
      }
      invalidateBiblioCache({ books: true, logs: true })
      const map = getBiblioByIdMap('books')
      if (map[bookId]) {
        map[bookId].is_active = confirmed
        if (updatedAt) {
          map[bookId].updated_at = updatedAt
        }
      }
      showToast('success', t('Book.toast.status.success_title'), res.data.message || t('Book.status_update_success'))
    } else {
      book.is_active = previous
      showToast('error', t('Book.toast.status.error_title'), res.data?.message || t('Book.status_update_error'))
    }
  } catch (err) {
    book.is_active = previous
    showToast('error', t('Book.toast.status.server_error_title'), err.response?.data?.message || t('Book.status_update_error'))
  } finally {
    togglingIds.delete(bookId)
  }
}

/**
 * Fetches paginated books from `POST /bibliobook/api/list` with AbortController safety.
 *
 * @param {Record<string, any>} ctx State refs and abort tracker from `BiblioBookList.vue`
 * @param {boolean} [silent=false] Skip spinner on silent background refresh
 * @returns {Promise<void>}
 */
export const fetchBookListPage = async (ctx, silent = false) => {
  if (ctx.getController()) {
    ctx.getController().abort()
  }
  const controller = new AbortController()
  ctx.setController(controller)
  if (!silent) {
    ctx.loading.value = true
  }

  try {
    const params = new URLSearchParams({
      page: String(ctx.page.value),
      limit: String(ctx.limit.value)
    })
    if (ctx.searchName.value) {
      params.append('name', ctx.searchName.value)
    }
    if (ctx.searchIsbn.value) {
      params.append('isbn', ctx.searchIsbn.value)
    }
    if (ctx.selectedCategory.value) {
      params.append('category_id', String(ctx.selectedCategory.value))
    }
    if (ctx.selectedAuthor.value) {
      params.append('author_id', String(ctx.selectedAuthor.value))
    }
    if (ctx.selectedActive.value !== null && ctx.selectedActive.value !== undefined) {
      params.append('is_active', String(ctx.selectedActive.value))
    }

    const res = await biblioHttp.post(BIBLIO_API.book.list, params, { signal: controller.signal })
    if (controller !== ctx.getController()) {
      return
    }
    if (res.data && res.data.success) {
      const serverPage = Number(res.data.page)
      if (serverPage >= 1 && serverPage !== ctx.page.value) {
        ctx.page.value = serverPage
      }
      if (res.data.permissions) {
        ctx.permissions.value = {
          canView: res.data.permissions.canView ?? false,
          canAction: res.data.permissions.canAction ?? false
        }
      }
      ctx.books.value = res.data.books || []
      ctx.totalRecords.value = res.data.totalRecords || 0
      const isDefaultFirstPage =
        ctx.page.value === 1 &&
        !ctx.searchName.value &&
        !ctx.searchIsbn.value &&
        !ctx.selectedCategory.value &&
        !ctx.selectedAuthor.value &&
        ctx.selectedActive.value === null
      if (isDefaultFirstPage) {
        biblioMemoryCache.books = [...ctx.books.value]
        biblioMemoryCache.booksTotal = ctx.totalRecords.value
      }
      rememberBiblioBooks(ctx.books.value)
    }
  } catch (err) {
    if (isBiblioCancel(err)) {
      return
    }
    ctx.showToast('error', '', ctx.t('Book.server_error'))
  } finally {
    if (controller === ctx.getController()) {
      ctx.loading.value = false
      ctx.setController(null)
    }
  }
}

/**
 * Resolves SSR/cache hydration state for `BiblioBookEdit.vue`.
 *
 * @param {number} itemId Book ID from route or `window.itemId`
 * @returns {Record<string, any>} Initial hydration state and normalized book payload
 */
export const resolveBookEditBootstrap = (itemId) => {
  const ssrBook = window.vueBook && typeof window.vueBook === 'object' ? window.vueBook : null
  if (ssrBook !== null) {
    window.vueBook = null
    if (ssrBook.id) {
      getBiblioByIdMap('books')[Number(ssrBook.id)] = ssrBook
    }
  }
  hydrateBiblioBookMeta()
  const initialBook = ssrBook || (itemId ? getBiblioByIdMap('books')[itemId] : null) || null
  const initialHasDays = initialBook !== null && Array.isArray(initialBook.singing_days)
  const bookForm = initialBook ? toBookFormValues(initialBook) : emptyBookForm()
  const days = initialHasDays ? toSingingDayRanges(initialBook.singing_days) : []
  return {
    initialBook,
    serverSynced: ssrBook !== null && Array.isArray(ssrBook.singing_days),
    bookForm,
    formBase: { ...bookForm },
    expectedUpdatedAt: initialBook?.updated_at ? String(initialBook.updated_at) : '',
    imagePreview: initialBook ? (initialBook.image || null) : null,
    existingGallery: initialBook ? (initialBook.gallery_images || []) : [],
    initialHasDays,
    singingDays: days,
    singingDaysBase: [...days],
    activityLogs: initialBook ? (initialBook.activity_logs || []) : []
  }
}

/**
 * Executes a persisted gallery mutation (`reorder`, `delete`, or `set-cover`) and syncs edit state.
 *
 * @param {Record<string, any>} ctx Mutation context and reactive refs
 * @returns {Promise<void>}
 */
export const executeSavedGalleryMutation = async (ctx) => {
  if (ctx.galleryBusy.value) {
    return
  }
  ctx.galleryBusy.value = true
  try {
    const res = await biblioHttp.post(ctx.url, ctx.params)
    if (res.data && res.data.success) {
      ctx.existingGallery.value = res.data.gallery_images || []
      if (res.data.updated_at) {
        ctx.expectedUpdatedAt.value = String(res.data.updated_at)
      }
      if (Array.isArray(res.data.activity_logs)) {
        ctx.activityLogs.value = res.data.activity_logs
      }
      if (ctx.onSuccess) {
        ctx.onSuccess(res.data)
      }
      invalidateBiblioCache({ books: true, booksById: ctx.itemId ? [ctx.itemId] : undefined })
      ctx.showToast('success', ctx.successTitle, res.data.message || ctx.successFallback)
    } else {
      ctx.showToast('error', ctx.t('Book.toast.error.title'), res.data?.message || ctx.errorFallback)
    }
  } catch (err) {
    ctx.showToast('error', ctx.t('Book.toast.error.title'), err.response?.data?.message || ctx.t('Book.server_error'))
  } finally {
    ctx.galleryBusy.value = false
  }
}

/**
 * Validates optimistic lock state and submits the book update form (`POST /bibliobook/api/update/{id}`).
 *
 * @param {Record<string, any>} ctx Book edit reactive state and callbacks
 * @returns {Promise<void>}
 */
export const submitBookEditForm = async (ctx) => {
  if (ctx.saving.value) {
    return
  }
  ctx.saving.value = true
  ctx.errors.value = {}
  ctx.errorMsg.value = ''

  if (ctx.itemId && !ctx.serverSynced.value) {
    await ctx.fetchBookDetails()
    if (!ctx.serverSynced.value) {
      ctx.errorMsg.value = ctx.t('Book.server_error')
      ctx.showToast('error', ctx.t('Book.toast.error.title'), ctx.errorMsg.value)
      ctx.saving.value = false
      return
    }
  }

  const formData = buildBookFormData({
    book: ctx.book.value,
    editMode: true,
    expectedUpdatedAt: ctx.expectedUpdatedAt.value,
    selectedFile: ctx.selectedFile.value,
    imageRemoved: ctx.imageRemoved.value,
    galleryPreviews: ctx.galleryPreviews.value,
    singingDays: ctx.singingDays.value
  })

  try {
    const res = await biblioHttp.post(BIBLIO_API.book.update(ctx.itemId), formData)
    if (res.data && res.data.success) {
      const msg = res.data.message || ctx.t('Book.updated_success')
      const hasSkipped = Array.isArray(res.data.skippedFiles) && res.data.skippedFiles.length > 0
      ctx.showToast(hasSkipped ? 'warning' : 'success', ctx.t('Book.toast.success.title'), msg, { persist: true })
      invalidateBiblioCache({
        books: true,
        authors: true,
        categories: true,
        authorsById: true,
        categoriesById: true,
        booksById: ctx.itemId ? [ctx.itemId] : undefined
      })
      navigateTo(BIBLIO_API.book.page)
    } else {
      ctx.errors.value = res.data?.errors || {}
      ctx.errorMsg.value = res.data?.message || ctx.t('Book.update_error')
      ctx.showToast('error', ctx.t('Book.toast.error.title'), ctx.errorMsg.value)
    }
  } catch (err) {
    const data = err.response?.data
    if (err.response?.status === 409 || data?.conflict) {
      ctx.errorMsg.value = data?.message || ctx.t('Book.conflict_error')
      ctx.showToast('error', ctx.t('Book.toast.error.title'), ctx.errorMsg.value)
      await ctx.fetchBookDetails({ force: true })
    } else if (data?.errors) {
      ctx.errors.value = data.errors
      ctx.errorMsg.value = data.message || ctx.t('Book.validation_error')
      ctx.showToast('error', ctx.t('Book.toast.error.title'), ctx.errorMsg.value)
    } else {
      ctx.errorMsg.value = data?.message || ctx.t('Book.update_error')
      ctx.showToast('error', ctx.t('Book.toast.error.title'), ctx.errorMsg.value)
    }
  } finally {
    ctx.saving.value = false
  }
}

/**
 * Posts bulk book update or bulk soft-delete request (`POST /bibliobook/api/updateall`).
 *
 * @param {Array<number|string>} ids Selected book IDs
 * @param {Record<string, any>} opts Bulk field options (`bulkDelete`, `bulkActive`, `bulkCategory`, `bulkAuthor`)
 * @returns {Promise<import('axios').AxiosResponse>}
 */
export const postBookBulkMutation = (ids, opts = {}) => {
  const params = new URLSearchParams()
  ids.forEach((id) => params.append('book_select[]', String(id)))
  if (opts.bulkDelete) {
    params.append('bulk_delete', '1')
  } else {
    if (opts.bulkActive !== null && opts.bulkActive !== '') {
      params.append('is_active_select', String(opts.bulkActive))
    }
    if (opts.bulkCategory) {
      params.append('category_id', String(opts.bulkCategory))
    }
    if (opts.bulkAuthor) {
      params.append('author_id', String(opts.bulkAuthor))
    }
  }
  return biblioHttp.post(BIBLIO_API.book.updateAll, params)
}

/**
 * Applies bulk status/author/category changes to selected book rows and refreshes the table.
 *
 * @param {Record<string, any>} ctx Reactive list context from `BiblioBookList.vue`
 * @returns {Promise<void>}
 */
export const executeBookBulkUpdate = async (ctx) => {
  if (ctx.selectedBooks.value.length === 0) {
    ctx.showToast('info', ctx.t('Book.toast.warning.title'), ctx.t('Book.no_books_selected'))
    return
  }
  if (ctx.bulkSaving.value) {
    return
  }
  ctx.bulkSaving.value = true
  try {
    const ids = ctx.selectedBooks.value.map((b) => b.id)
    const res = await postBookBulkMutation(ids, {
      bulkDelete: false,
      bulkActive: ctx.bulkActive.value,
      bulkCategory: ctx.bulkCategory.value,
      bulkAuthor: ctx.bulkAuthor.value
    })
    if (res.data && res.data.success) {
      ctx.showToast('success', ctx.t('Book.toast.update.title'), res.data.message || ctx.t('Book.bulk_update_success'))
      ctx.invalidateAfterBookMutation(ids)
      ctx.clearSelection()
      ctx.bulkActive.value = null
      ctx.bulkCategory.value = null
      ctx.bulkAuthor.value = null
      await ctx.fetchBooks()
    } else {
      ctx.showToast('error', '', res.data?.message || ctx.t('Book.bulk_update_error'))
    }
  } catch (err) {
    ctx.showToast('error', '', err.response?.data?.message || ctx.t('Book.bulk_update_error'))
  } finally {
    ctx.bulkSaving.value = false
  }
}

/**
 * Confirms and executes bulk soft-delete for all selected book rows.
 *
 * @param {Record<string, any>} ctx Reactive list context from `BiblioBookList.vue`
 * @returns {void}
 */
export const executeBookBulkDelete = (ctx) => {
  if (ctx.selectedBooks.value.length === 0) {
    return
  }
  ctx.deleteModalState.value = {
    isOpen: true,
    title: ctx.t('Book.bulk_delete_confirm'),
    itemTitle: ctx.t('Book.selected_books').replace('{0}', ctx.selectedBooks.value.length),
    onConfirm: async () => {
      if (ctx.bulkSaving.value) {
        return
      }
      ctx.bulkSaving.value = true
      try {
        const ids = ctx.selectedBooks.value.map((b) => b.id)
        const res = await postBookBulkMutation(ids, { bulkDelete: true })
        if (res.data && res.data.success) {
          ctx.showToast('success', ctx.t('Book.toast.delete.title'), res.data.message || ctx.t('Book.deleted_success'))
          ctx.invalidateAfterBookMutation(ids)
          if (ids.length >= ctx.books.value.length && ctx.page.value > 1) {
            ctx.page.value -= 1
          }
          ctx.clearSelection()
          await ctx.fetchBooks()
        } else {
          ctx.showToast('error', '', res.data?.message || ctx.t('Book.delete_error'))
        }
      } catch (err) {
        ctx.showToast('error', '', err.response?.data?.message || ctx.t('Book.delete_error'))
      } finally {
        ctx.bulkSaving.value = false
      }
    }
  }
}

/**
 * Confirms and deletes a single book row (`POST /bibliobook/api/delete/{id}`).
 *
 * @param {Record<string, any>} book Target book row
 * @param {Record<string, any>} ctx Reactive list context from `BiblioBookList.vue`
 * @returns {void}
 */
export const executeSingleBookDelete = (book, ctx) => {
  ctx.deleteModalState.value = {
    isOpen: true,
    title: ctx.t('Book.delete_title'),
    itemTitle: book.author_name ? `${book.name} (${book.author_name})` : book.name,
    onConfirm: async () => {
      try {
        const res = await biblioHttp.post(BIBLIO_API.book.delete(book.id))
        if (res.data && res.data.success) {
          ctx.showToast('success', ctx.t('Book.toast.delete.title'), res.data.message || ctx.t('Book.deleted_success'))
          ctx.invalidateAfterBookMutation([book.id])
          ctx.selectedBooks.value = ctx.selectedBooks.value.filter((sb) => sb.id !== book.id)
          if (ctx.books.value.length === 1 && ctx.page.value > 1) {
            ctx.page.value -= 1
          }
          await ctx.fetchBooks({ silent: true })
        } else {
          ctx.showToast('error', '', res.data?.message || ctx.t('Book.delete_error'))
        }
      } catch (err) {
        ctx.showToast('error', '', err.response?.data?.message || ctx.t('Book.delete_error'))
      }
    }
  }
}
