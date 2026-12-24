/**
 * Biblio Module Shared Pure JS & Reactive Toast Helpers
 * (`app/Modules/Biblio/Frontend/utils/biblioHelpers.js`)
 *
 * Provides image URL resolution, Turkish/ISO date formatting, Turkish locale sorting,
 * book FormData/quick-create helpers, audit diff formatting, and the module-wide
 * reactive toast notification queue (`useToast`).
 */
import { useI18n } from '@/composables/useI18n'
import {
  useToast as useCoreToast,
  toastCardClass,
  toastIconBoxClass,
  toastIconName
} from '@/composables/useToast'
import {
  compareTR,
  parseDateToDDMMYYYY,
  parseDateToYYYYMMDD,
  formatDateTR,
  toBool,
  auditBadgeClass,
  auditDotColor,
  formatAuditValue,
  formatAuditDiff
} from '@/utils/formatters'
import biblioHttp from './biblioHttp'
import { BIBLIO_API } from './biblioApi'
import { biblioMemoryCache, invalidateBiblioCache } from './biblioCache'
import { withAppBasePath } from '@/utils/globalCsrf'

export {
  toastCardClass,
  toastIconBoxClass,
  toastIconName,
  compareTR,
  parseDateToDDMMYYYY,
  parseDateToYYYYMMDD,
  formatDateTR,
  toBool,
  auditBadgeClass,
  auditDotColor
}

/**
 * Shared reactive toast notification helper for Biblio Vue 3 views.
 * Delegates storage & global `<ToastStack />` rendering to `@/composables/useToast`
 * while preserving Biblio default toast titles (`Book.toast.success|error.title`).
 *
 * @returns {{
 *   toasts: import('vue').Ref<Array<{id: number, type: string, title: string, message: string}>>,
 *   addToast: (opts: {type?: string, title?: string, message?: string, duration?: number, persist?: boolean}) => void,
 *   removeToast: (id: number) => void,
 *   showToast: (type: string, title: string, message: string, opts?: {persist?: boolean}) => void
 * }}
 */
export function useToast() {
  const { t } = useI18n()
  const core = useCoreToast()

  /**
   * Resolves a default localized title when none was provided and pushes the toast.
   *
   * @param {{ type?: string, title?: string, message?: string, duration?: number, persist?: boolean }} opts
   * @returns {void}
   */
  const addToast = ({ type = 'info', title = '', message = '', duration = 4000, persist = false }) => {
    const resolvedTitle = title || (type === 'error' ? t('Book.toast.error.title') : t('Book.toast.success.title'))
    core.addToast({ type, title: resolvedTitle, message, duration, persist })
  }

  /**
   * Positional shorthand for `addToast`.
   *
   * @param {string} type
   * @param {string} title
   * @param {string} message
   * @param {{ persist?: boolean }} [opts={}]
   * @returns {void}
   */
  const showToast = (type, title, message, { persist = false } = {}) => {
    addToast({ type, title, message, persist })
  }

  return {
    toasts: core.toasts,
    addToast,
    removeToast: core.removeToast,
    showToast
  }
}

/**
 * Consumes `window.vueFlash` injected by SSR `content.php` bridge and triggers a toast if present.
 *
 * @param {(type: string, title: string, message: string) => void} showToast
 * @param {(key: string) => string} t
 * @returns {{ status: string, message: string } | null}
 */
export const consumeBiblioWindowFlash = (showToast, t) => {
  const initialFlash = typeof window !== 'undefined' && window.vueFlash && window.vueFlash.message
    ? { ...window.vueFlash }
    : null
  if (typeof window !== 'undefined' && window.vueFlash) {
    window.vueFlash = null
  }
  if (initialFlash && initialFlash.message && typeof showToast === 'function') {
    const type = initialFlash.status === 'error' ? 'error' : 'success'
    showToast(type, type === 'error' ? t('Book.toast.error.title') : t('Book.toast.success.title'), initialFlash.message)
  }
  return null
}

/** @type {RegExp} */
const IMAGE_EXT_RE = /\.(jpe?g|png|webp|gif|svg|avif|bmp)$/i

/**
 * Extracts the pathname of a (relative or absolute) URL so the extension check
 * is not fooled by query strings or hashes (e.g. `cover.jpg?v=3`).
 *
 * @param {string} str
 * @returns {string}
 */
const extractPathname = (str) => {
  try {
    const base = typeof window !== 'undefined' ? window.location.origin : 'http://localhost'
    return new URL(str, base).pathname
  } catch {
    return str.split(/[?#]/)[0]
  }
}

/**
 * Resolves a book cover or gallery image path into a full browser URL, data URI or blob URL.
 *
 * @param {string|null|undefined} image
 * @returns {string|null}
 */
export const getImageUrl = (image) => {
  if (!image || typeof image !== 'string') return null
  const str = image.trim()
  if (!str) return null
  if (str.startsWith('data:image') || str.startsWith('blob:')) return str
  if (!IMAGE_EXT_RE.test(extractPathname(str))) return null
  if (str.startsWith('http://') || str.startsWith('https://')) return str
  if (str.startsWith('/')) return withAppBasePath(str)
  if (str.startsWith('uploads/')) return withAppBasePath('/' + str)
  return withAppBasePath('/uploads/bibliobooks/' + str)
}

/** @type {number} Monotonic counter used to generate unique client-side keys for preview items */
let uidCounter = 0

/**
 * Generates a unique client-side identifier string for temporary UI items (e.g. gallery previews).
 *
 * @param {string} [prefix='b'] Optional identifier prefix
 * @returns {string}
 */
export const createBiblioUid = (prefix = 'b') => {
  uidCounter += 1
  return `${prefix}_${Date.now().toString(36)}_${uidCounter}`
}

/**
 * Single-slot auto-clearing message timer (avoids overlapping setTimeout leaks).
 *
 * @param {import('vue').Ref<string>} targetRef
 * @param {number} duration
 * @returns {{ show: (msg: string) => void, clear: () => void }}
 */
export const createMessageTimer = (targetRef, duration = 3000) => {
  let timer = null
  /**
   * Cancels any active message timer.
   *
   * @returns {void}
   */
  const clear = () => {
    if (timer) clearTimeout(timer)
    timer = null
  }
  /**
   * Assigns a message to `targetRef` and schedules automatic clearing after `duration` ms.
   *
   * @param {string} msg
   * @returns {void}
   */
  const show = (msg) => {
    clear()
    targetRef.value = msg
    timer = setTimeout(() => {
      targetRef.value = ''
      timer = null
    }, duration)
  }
  return { show, clear }
}

/**
 * Checks whether a URL string is a browser `blob:` object URL and revokes it safely.
 *
 * @param {string|null|undefined} url
 * @returns {void}
 */
export const revokeBlobUrl = (url) => {
  if (typeof url === 'string' && url.startsWith('blob:')) {
    try { URL.revokeObjectURL(url) } catch { /* noop */ }
  }
}

/**
 * Returns a fresh empty book form object for `BiblioBookAdd.vue` / `BiblioBookEdit.vue`.
 *
 * @returns {Record<string, any>}
 */
export const emptyBookForm = () => ({
  name: '',
  author_id: null,
  category_id: null,
  isbn: '',
  publish_date: '',
  editor: '',
  description: '',
  is_active: true
})

/**
 * Builds a `FormData` payload for `POST /bibliobook/api/save` or `POST /bibliobook/api/update/{id}`.
 *
 * @param {Record<string, any>} opts
 * @returns {FormData}
 */
export const buildBookFormData = ({
  book,
  editMode = false,
  expectedUpdatedAt = '',
  selectedFile = null,
  imageRemoved = false,
  galleryPreviews = [],
  singingDays = []
}) => {
  const formData = new FormData()
  formData.append('name', book.name ?? '')
  formData.append('author_id', book.author_id ?? '')
  formData.append('category_id', book.category_id ?? '')
  formData.append('isbn', book.isbn ?? '')
  formData.append('publish_date', book.publish_date ?? '')
  formData.append('editor', book.editor ?? '')
  formData.append('description', book.description ?? '')
  formData.append('is_active', toBool(book.is_active) ? '1' : '0')

  if (editMode && expectedUpdatedAt) {
    formData.append('expected_updated_at', expectedUpdatedAt)
  }
  if (selectedFile) {
    formData.append('image', selectedFile)
  } else if (editMode && imageRemoved) {
    formData.append('remove_image', '1')
  }
  galleryPreviews.forEach((item) => {
    if (item && item.file) formData.append('gallery_images[]', item.file)
  })
  singingDays.forEach((day, index) => {
    formData.append(`singing_days[${index}]`, day)
  })
  return formData
}

/**
 * Returns localized label for an audit trail action (`create`, `update`, `delete`, `restore`, `purge`).
 *
 * @param {string} action
 * @param {(key: string) => string} t
 * @returns {string}
 */
export const auditActionLabel = (action, t) => {
  const map = {
    create: t('BiblioSystem.audit.act_create'),
    update: t('BiblioSystem.audit.act_update'),
    delete: t('BiblioSystem.audit.act_delete'),
    restore: t('BiblioSystem.audit.act_restore'),
    purge: t('BiblioSystem.audit.act_purge'),
    maintenance: t('BiblioSystem.logs.action_maintenance')
  }
  return map[action] || action
}

/**
 * Formats a field value for Audit Trail diff display (`old -> new`).
 *
 * @param {unknown} val
 * @param {(key: string) => string} t
 * @returns {string}
 */
export const formatAuditVal = (val, t) => formatAuditValue(val, {
  emptyLabel: t('BiblioSystem.audit.empty_val'),
  activeLabel: t('Book.field.active'),
  inactiveLabel: t('Book.field.inactive')
})

/**
 * Formats an audit diff endpoint (`old` or `new`), preferring pre-formatted server labels.
 *
 * @param {Record<string, any>|null|undefined} diff Field change diff object
 * @param {'old'|'new'} side Diff side to format
 * @param {(key: string) => string} t Translator function
 * @returns {string}
 */
export const formatAuditDiffValue = (diff, side, t) => formatAuditDiff(diff, side, {
  emptyLabel: t('BiblioSystem.audit.empty_val'),
  activeLabel: t('Book.field.active'),
  inactiveLabel: t('Book.field.inactive')
})

/**
 * Returns the TailwindAdmin timeline dot class for an audit trail action.
 *
 * @param {string} action
 * @returns {string}
 */
export const auditDotClass = (action) => {
  const map = {
    create: 'bg-success ring-success/20',
    update: 'bg-warning ring-warning/20',
    delete: 'bg-error ring-error/20',
    purge: 'bg-error ring-error/20',
    restore: 'bg-primary ring-primary/20',
    maintenance: 'bg-info ring-info/20'
  }
  const color = map[action] || 'bg-bodytext ring-border dark:ring-darkborder'
  return `absolute -left-4.25 top-1.5 w-3 h-3 rounded-full ring-4 transition-transform group-hover:scale-125 ${color}`
}

/**
 * Returns the standard TailwindAdmin form input class list with validation error state.
 *
 * @param {boolean} hasError
 * @returns {string[]}
 */
export const inputFieldClass = (hasError) => [
  'form-control',
  hasError ? 'border-error focus:border-error focus:ring-error/20' : ''
]

/**
 * Returns the standard TailwindAdmin form select class list with validation error and placeholder state.
 *
 * @param {boolean} hasError
 * @param {boolean} hasValue
 * @returns {string[]}
 */
export const selectFieldClass = (hasError, hasValue) => [
  'form-select cursor-pointer',
  hasError ? 'border-error focus:border-error focus:ring-error/20' : '',
  hasValue ? 'text-ld' : 'text-muted'
]

/**
 * Returns the standard TailwindAdmin form textarea class list with validation error state.
 *
 * @param {boolean} hasError
 * @returns {string[]}
 */
export const textareaFieldClass = (hasError) => [
  'form-control',
  hasError ? 'border-error focus:border-error focus:ring-error/20' : ''
]

/**
 * Loads categories and authors metadata (`GET /bibliobook/api/add-data`) with MPA memory cache support.
 *
 * @param {import('vue').Ref<Array<Object>>} categoriesRef
 * @param {import('vue').Ref<Array<Object>>} authorsRef
 * @param {((perms: Record<string, any>) => void)|null} [onPermissions=null]
 * @returns {Promise<void>}
 */
export const loadBiblioBookMeta = async (categoriesRef, authorsRef, onPermissions = null) => {
  if (biblioMemoryCache.metaCategories !== null && biblioMemoryCache.metaAuthors !== null) {
    categoriesRef.value = [...biblioMemoryCache.metaCategories]
    authorsRef.value = [...biblioMemoryCache.metaAuthors]
    return
  }
  try {
    const res = await biblioHttp.get(BIBLIO_API.book.addData)
    if (res.data && res.data.success) {
      categoriesRef.value = (res.data.categories || [])
        .map((c) => ({ id: Number(c.id), name: c.name }))
        .sort((a, b) => compareTR(a.name, b.name))
      authorsRef.value = (res.data.authors || [])
        .map((a) => ({ id: Number(a.id), name: a.name }))
        .sort((a, b) => compareTR(a.name, b.name))
      biblioMemoryCache.metaCategories = [...categoriesRef.value]
      biblioMemoryCache.metaAuthors = [...authorsRef.value]
      if (res.data.permissions && typeof onPermissions === 'function') {
        onPermissions(res.data.permissions)
      }
    }
  } catch { /* non-blocking */ }
}

/**
 * Submits quick-create Author or Category from Book Add/Edit modal and selects the newly created item.
 *
 * @param {Record<string, any>} opts
 * @returns {Promise<{ ok: boolean, error: string }>}
 */
export const submitQuickBookEntity = async ({ type, name, desc, authorsRef, categoriesRef, bookRef, t, showToast }) => {
  const isAuthor = type === 'author'
  if (!name.trim()) {
    return { ok: false, error: isAuthor ? t('Author.field.name.required') : t('Category.field.name.required') }
  }
  try {
    const params = new URLSearchParams()
    if (isAuthor) {
      params.append('name', name.trim())
      params.append('biography', desc.trim())
    } else {
      params.append('name', name.trim())
      params.append('description', desc.trim())
    }
    const res = await biblioHttp.post(isAuthor ? BIBLIO_API.author.save : BIBLIO_API.category.save, params)
    if (isAuthor && res.data?.success && res.data?.author) {
      const created = { id: Number(res.data.author.id), name: res.data.author.name }
      authorsRef.value = [...authorsRef.value, created].sort((a, b) => compareTR(a.name, b.name))
      biblioMemoryCache.metaAuthors = [...authorsRef.value]
      invalidateBiblioCache({ authors: true })
      bookRef.value = { ...bookRef.value, author_id: created.id }
      showToast('success', t('Author.toast.success.title'), t('Author.created_success'))
      return { ok: true, error: '' }
    }
    if (!isAuthor && res.data?.success && res.data?.category) {
      const created = { id: Number(res.data.category.id), name: res.data.category.name }
      categoriesRef.value = [...categoriesRef.value, created].sort((a, b) => compareTR(a.name, b.name))
      biblioMemoryCache.metaCategories = [...categoriesRef.value]
      invalidateBiblioCache({ categories: true })
      bookRef.value = { ...bookRef.value, category_id: created.id }
      showToast('success', t('Category.toast.success.title'), t('Category.created_success'))
      return { ok: true, error: '' }
    }
    const errs = res.data?.errors
    const fallback = isAuthor ? t('Author.create_error') : t('Category.create_error')
    return { ok: false, error: errs ? Object.values(errs).join(' ') : (res.data?.message || fallback) }
  } catch (err) {
    const errs = err.response?.data?.errors
    const fallback = isAuthor ? t('Author.create_error') : t('Category.create_error')
    return { ok: false, error: errs ? Object.values(errs).join(' ') : (err.response?.data?.message || fallback) }
  }
}

/**
 * Returns a TailwindAdmin flash alert banner class string (`error` | `success`).
 *
 * @param {string} status
 * @returns {string}
 */
export const flashBannerClass = (status) => {
  if (status === 'error') {
    return 'border-error/40 bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error flex items-center justify-between gap-3 rounded-md border px-4 py-3 text-xs font-semibold shadow-xs'
  }
  return 'border-success/40 bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success flex items-center justify-between gap-3 rounded-md border px-4 py-3 text-xs font-semibold shadow-xs'
}

/**
 * Maps a raw book API/SSR payload object into reactive edit form fields.
 *
 * @param {Record<string, any>} [b={}]
 * @returns {Record<string, any>}
 */
export const toBookFormValues = (b = {}) => ({
  name: b.name ?? '',
  author_id: b.author_id ? Number(b.author_id) : null,
  category_id: b.category_id ? Number(b.category_id) : null,
  isbn: b.isbn ?? '',
  publish_date: parseDateToYYYYMMDD(b.publish_date),
  editor: b.editor ?? '',
  description: b.description ?? '',
  is_active: toBool(b.is_active)
})

/**
 * Normalizes signing day entries into clean display range strings (`dd.mm.yyyy - dd.mm.yyyy`).
 *
 * @param {Array<any>} days
 * @returns {string[]}
 */
export const toSingingDayRanges = (days) => (Array.isArray(days) ? days : [])
  .map((sd) => (sd && typeof sd === 'object' ? sd.range : sd))
  .filter(Boolean)

/**
 * Applies a 3-way field merge between untouched form values and fresh server fields.
 *
 * @param {Record<string, any>} currentValues
 * @param {Record<string, any>} baseValues
 * @param {Record<string, any>} freshValues
 * @param {boolean} [force=false]
 * @returns {Record<string, any>}
 */
export const mergeBookFields = (currentValues, baseValues, freshValues, force = false) => {
  const merged = { ...currentValues }
  Object.keys(freshValues).forEach((key) => {
    if (force || merged[key] === baseValues[key]) {
      merged[key] = freshValues[key]
    }
  })
  return merged
}

/**
 * Normalizes a raw soft-deleted entity row (`BiblioBook`, `BiblioAuthor`, or `BiblioCategory`)
 * into a unified recycle bin item structure.
 *
 * @param {Record<string, any>} row
 * @param {string} mod
 * @param {string} [isbnLabel='ISBN']
 * @returns {Record<string, any>}
 */
export const normalizeTrashRow = (row, mod, isbnLabel = 'ISBN') => {
  if (!row || typeof row !== 'object') {
    return {}
  }
  if (row.id !== undefined && row.title !== undefined && row.deleted_at !== undefined) {
    return { ...row, type: row.type || mod }
  }
  const type = row.type || mod
  if (type === 'books') {
    const author = row.author_name || row.author || ''
    const category = row.category_name || row.category || ''
    const isbn = row.isbn || ''
    const subtitleParts = [author, category, isbn ? `${isbnLabel}: ${isbn}` : ''].filter(Boolean)
    return {
      id: Number(row.id || 0),
      type: 'books',
      title: row.name || row.title || '-',
      subtitle: subtitleParts.join(' • ') || '-',
      deleted_at: row.deleted_at || '-',
      author,
      category,
      isbn,
      editor: row.editor || '',
      publishDate: row.publish_date ? formatDateTR(row.publish_date) : (row.publishDate || ''),
      description: row.description || '',
      image: getImageUrl(row.image)
    }
  }
  if (type === 'categories') {
    const desc = String(row.description || '').replace(/<[^>]*>/g, '').trim()
    return {
      id: Number(row.id || 0),
      type: 'categories',
      title: row.name || row.title || '-',
      subtitle: desc || '-',
      deleted_at: row.deleted_at || '-',
      description: desc
    }
  }
  const bio = String(row.biography || row.description || '').replace(/<[^>]*>/g, '').trim()
  return {
    id: Number(row.id || 0),
    type: 'authors',
    title: row.name || row.title || '-',
    subtitle: bio || '-',
    deleted_at: row.deleted_at || '-',
    description: bio
  }
}

/**
 * Builds pagination navigation button definitions for Biblio list and trash toolbars.
 *
 * @param {number} page
 * @param {number} totalPages
 * @param {(key: string) => string} t
 * @param {string} [prefix='Book']
 * @returns {Array<{ key: string, p: number, dis: boolean, title: string, icon: string }>}
 */
export const buildPageNavBtns = (page, totalPages, t, prefix = 'Book') => [
  { key: 'f', p: 1, dis: page <= 1, title: t(`${prefix}.pagination.first`), icon: 'pi pi-angle-double-left text-xs' },
  { key: 'p', p: page - 1, dis: page <= 1, title: t(`${prefix}.pagination.prev`), icon: 'pi pi-angle-left text-xs' },
  { key: 'n', p: page + 1, dis: page >= totalPages, title: t(`${prefix}.pagination.next`), icon: 'pi pi-angle-right text-xs' },
  { key: 'l', p: totalPages, dis: page >= totalPages, title: t(`${prefix}.pagination.last`), icon: 'pi pi-angle-double-right text-xs' }
]

