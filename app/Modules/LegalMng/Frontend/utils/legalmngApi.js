/**
 * legalmngApi.js (LegalMng Module Central Endpoint Map & SWR Cache)
 *
 * Manages all `/legalmng/...` and `/legal/...` endpoint paths and the in-memory
 * SWR cache for the Dual-Engine Vue 3 administration view.
 */

const enc = (v) => encodeURIComponent(String(v))

export const LEGALMNG_API = {
  state: '/legalmng/state',
  csrf: '/legalmng/csrf',
  save: '/legalmng/save',
  update: (id) => `/legalmng/update/${enc(id)}`,
  active: (id) => `/legalmng/active/${enc(id)}`,
  reorder: (id) => `/legalmng/reorder/${enc(id)}`,
  delete: (id) => `/legalmng/delete/${enc(id)}`,
  toggleSetting: '/legalmng/toggle-setting',
  saveImprint: '/legalmng/save-imprint',
  seedDefaults: '/legalmng/seed-defaults',
  publicList: '/legal/api/list'
}

export const legalmngStateCache = {
  data: null
}

/**
 * Merges updated slices into the in-memory SWR state cache so SPA navigation stays fresh.
 *
 * @param {Record<string, any>} patch Partial state keys to merge
 * @returns {void}
 */
export function syncLegalmngCache(patch) {
  legalmngStateCache.data = {
    ...(legalmngStateCache.data || {}),
    ...(patch || {})
  }
}

/**
 * Returns a fresh default corporate imprint object.
 *
 * @returns {{ companyName: string, companyAddress: string, companyEmail: string, companyPhone: string, companyTaxNo: string, companyKep: string }}
 */
export function createEmptyImprint() {
  return {
    companyName: '',
    companyAddress: '',
    companyEmail: '',
    companyPhone: '',
    companyTaxNo: '',
    companyKep: ''
  }
}

/**
 * Builds an editable legal page form payload from a row or creates a fresh default draft.
 *
 * @param {Record<string, any>|null} row       Existing row or null
 * @param {number}                   nextOrder Fallback sort order for new pages
 * @returns {Record<string, any>}
 */
export function createPageForm(row = null, nextOrder = 1) {
  if (row) {
    return {
      id: Number(row.id),
      module_key: 'global',
      slug: row.slug || 'about',
      title_tr: row.title_tr || '',
      content_tr: row.content_tr || '',
      title_en: row.title_en || '',
      content_en: row.content_en || '',
      show_in_footer: Number(row.show_in_footer ?? 1),
      show_in_register: Number(row.show_in_register ?? 0),
      sort_order: Number(row.sort_order || 1),
      is_active: Number(row.is_active ?? 1),
      updated_at: row.updated_at || ''
    }
  }

  return {
    id: 0,
    module_key: 'global',
    slug: 'custom-page',
    title_tr: '',
    content_tr: '',
    title_en: '',
    content_en: '',
    show_in_footer: 1,
    show_in_register: 0,
    sort_order: nextOrder,
    is_active: 1,
    updated_at: ''
  }
}

export default LEGALMNG_API
