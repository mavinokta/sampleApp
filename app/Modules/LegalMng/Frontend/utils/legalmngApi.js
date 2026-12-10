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

export default LEGALMNG_API
