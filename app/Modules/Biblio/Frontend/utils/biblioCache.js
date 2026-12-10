/**
 * biblioCache.js (Biblio In-Module Memory Cache — Single-Point Invalidation)
 *
 * The `biblioMemoryCache` object lives exclusively inside the `Biblio` module (100% isolated
 * from the core Vue 3 (MPA) shell). Manages and invalidates list caches, dropdown metadata
 * (authors/categories), and by-id record maps through a single helper.
 *
 * @type {Record<string, any>}
 */
export const biblioMemoryCache = {
  books: null,
  booksTotal: 0,
  authors: null,
  authorsTotal: 0,
  categories: null,
  categoriesTotal: 0,
  metaCategories: null,
  metaAuthors: null,
  booksById: {},
  authorsById: {},
  categoriesById: {},
  trash: {},
  trashCounts: null,
  logs: null
}

/**
 * Map of entity names to their corresponding `byId` cache property keys.
 *
 * @type {Record<string, string>}
 */
const BY_ID_KEYS = {
  books: 'booksById',
  authors: 'authorsById',
  categories: 'categoriesById'
}

/**
 * Map of entity names to their corresponding dropdown metadata cache property keys.
 *
 * @type {Record<string, string>}
 */
const META_KEYS = {
  authors: 'metaAuthors',
  categories: 'metaCategories'
}

/**
 * Clears all entries in the specified `biblioMemoryCache` object map in place.
 *
 * @param {string} key
 * @returns {void}
 */
const clearMap = (key) => {
  const map = biblioMemoryCache[key]
  if (map && typeof map === 'object') {
    Object.keys(map).forEach((k) => { delete map[k] })
  } else {
    biblioMemoryCache[key] = {}
  }
}

/**
 * Invalidates either the entire `byId` map (`spec === true`) or specific IDs for an entity.
 *
 * @param {'books'|'authors'|'categories'} entity
 * @param {boolean|number|number[]} [spec]
 * @returns {void}
 */
const applyById = (entity, spec) => {
  if (!spec) return
  const key = BY_ID_KEYS[entity]
  if (spec === true) {
    clearMap(key)
    return
  }
  const ids = Array.isArray(spec) ? spec : [spec]
  const map = biblioMemoryCache[key] || (biblioMemoryCache[key] = {})
  ids.forEach((id) => { delete map[Number(id)] })
}

/**
 * Returns the live by-id map for an entity (`books` | `authors` | `categories`).
 *
 * @param {'books'|'authors'|'categories'} entity
 * @returns {Record<number, object>}
 */
export function getBiblioByIdMap(entity) {
  const key = BY_ID_KEYS[entity]
  if (!biblioMemoryCache[key] || typeof biblioMemoryCache[key] !== 'object') {
    biblioMemoryCache[key] = {}
  }
  return biblioMemoryCache[key]
}

/**
 * Stores book rows into the `booksById` memory map for instant 0ms Edit/Show hydration.
 *
 * @param {Array<Record<string, any>>} rows
 * @returns {void}
 */
export function rememberBiblioBooks(rows) {
  if (!Array.isArray(rows)) return
  const map = getBiblioByIdMap('books')
  rows.forEach((b) => {
    if (b && b.id) map[Number(b.id)] = { ...map[Number(b.id)], ...b }
  })
}

/**
 * Consumes `window.vueCategories` and `window.vueAuthors` SSR globals into `biblioMemoryCache`.
 *
 * @returns {void}
 */
export function hydrateBiblioBookMeta() {
  if (Array.isArray(window.vueCategories)) {
    biblioMemoryCache.metaCategories = window.vueCategories
      .map((c) => ({ id: Number(c.id), name: c.name }))
      .sort((a, b) => String(a.name ?? '').localeCompare(String(b.name ?? ''), 'tr', { sensitivity: 'base', numeric: true }))
    window.vueCategories = null
  }
  if (Array.isArray(window.vueAuthors)) {
    biblioMemoryCache.metaAuthors = window.vueAuthors
      .map((a) => ({ id: Number(a.id), name: a.name }))
      .sort((a, b) => String(a.name ?? '').localeCompare(String(b.name ?? ''), 'tr', { sensitivity: 'base', numeric: true }))
    window.vueAuthors = null
  }
}

/**
 * Invalidates parts of the Biblio MPA memory cache.
 *
 * @param {object} [opts={}]
 * @param {boolean} [opts.all]            Everything (lists, meta, by-id maps, trash, logs).
 * @param {boolean} [opts.books]          Book list page cache.
 * @param {boolean} [opts.authors]        Author list page cache.
 * @param {boolean} [opts.categories]     Category list page cache.
 * @param {boolean} [opts.metaAuthors]    Author dropdown options.
 * @param {boolean} [opts.metaCategories] Category dropdown options.
 * @param {boolean} [opts.logs]           Activity logs cache.
 * @param {true|number|number[]} [opts.booksById]      `true` clears map, ids delete entries.
 * @param {true|number|number[]} [opts.authorsById]
 * @param {true|number|number[]} [opts.categoriesById]
 * @returns {void}
 */
export function invalidateBiblioCache(opts = {}) {
  if (opts.all) {
    biblioMemoryCache.books = null
    biblioMemoryCache.booksTotal = 0
    biblioMemoryCache.authors = null
    biblioMemoryCache.authorsTotal = 0
    biblioMemoryCache.categories = null
    biblioMemoryCache.categoriesTotal = 0
    biblioMemoryCache.metaAuthors = null
    biblioMemoryCache.metaCategories = null
    biblioMemoryCache.trashCounts = null
    biblioMemoryCache.logs = null
    clearMap('booksById')
    clearMap('authorsById')
    clearMap('categoriesById')
    clearMap('trash')
    return
  }
  if (opts.books) {
    biblioMemoryCache.books = null
    biblioMemoryCache.booksTotal = 0
    biblioMemoryCache.trashCounts = null
    biblioMemoryCache.logs = null
    if (biblioMemoryCache.trash) {
      delete biblioMemoryCache.trash.books
    }
  }
  if (opts.authors) {
    biblioMemoryCache.authors = null
    biblioMemoryCache.authorsTotal = 0
    biblioMemoryCache.trashCounts = null
    biblioMemoryCache.logs = null
    if (biblioMemoryCache.trash) {
      delete biblioMemoryCache.trash.authors
    }
  }
  if (opts.categories) {
    biblioMemoryCache.categories = null
    biblioMemoryCache.categoriesTotal = 0
    biblioMemoryCache.trashCounts = null
    biblioMemoryCache.logs = null
    if (biblioMemoryCache.trash) {
      delete biblioMemoryCache.trash.categories
    }
  }
  if (opts.metaAuthors) {
    biblioMemoryCache[META_KEYS.authors] = null
  }
  if (opts.metaCategories) {
    biblioMemoryCache[META_KEYS.categories] = null
  }
  if (opts.logs) {
    biblioMemoryCache.logs = null
  }
  applyById('books', opts.booksById)
  applyById('authors', opts.authorsById)
  applyById('categories', opts.categoriesById)
}
