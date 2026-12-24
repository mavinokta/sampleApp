/**
 * biblioApi.js (Central Endpoint Map for the Biblio Module)
 *
 * All `/bibliobook/...`, `/biblioauthor/...`, `/bibliocategory/...`, and `/bibliosystem/...`
 * URLs are managed from a single place so Vue views never hardcode URL strings.
 */

/**
 * URL-encodes a route segment parameter.
 *
 * @param {string|number} v
 * @returns {string}
 */
const enc = (v) => encodeURIComponent(String(v))

/**
 * Builds the standard simple CRUD endpoint set for a base path (`/biblioauthor`, `/bibliocategory`).
 *
 * @param {string} basePath
 * @returns {{ list: string, save: string, edit: (id: string|number) => string, update: (id: string|number) => string, delete: (id: string|number) => string, export: string, page: string }}
 */
const simpleCrudApi = (basePath) => ({
  list: `${basePath}/api/list`,
  save: `${basePath}/api/save`,
  edit: (id) => `${basePath}/api/edit/${enc(id)}`,
  update: (id) => `${basePath}/api/update/${enc(id)}`,
  delete: (id) => `${basePath}/api/delete/${enc(id)}`,
  export: `${basePath}/export`,
  page: basePath
})

/**
 * Central endpoint map for all Biblio sub-modules (`book`, `author`, `category`, `system`).
 *
 * @type {Record<string, any>}
 */
export const BIBLIO_API = {
  book: {
    page: '/bibliobook',
    csrf: '/bibliobook/csrf',
    byAuthor: (id) => `/bibliobook/authorId/${enc(id)}`,
    byCategory: (id) => `/bibliobook/categoryId/${enc(id)}`,
    list: '/bibliobook/api/list',
    addData: '/bibliobook/api/add-data',
    show: (id) => `/bibliobook/api/show/${enc(id)}`,
    edit: (id) => `/bibliobook/api/edit/${enc(id)}`,
    save: '/bibliobook/api/save',
    update: (id) => `/bibliobook/api/update/${enc(id)}`,
    delete: (id) => `/bibliobook/api/delete/${enc(id)}`,
    active: (id) => `/bibliobook/active/${enc(id)}`, // shared active/passive toggle endpoint (HTML + Vue)
    updateAll: '/bibliobook/api/updateall',
    galleryReorder: (imageId) => `/bibliobook/api/gallery/reorder/${enc(imageId)}`,
    galleryDelete: (imageId) => `/bibliobook/api/gallery/delete/${enc(imageId)}`,
    gallerySetCover: (imageId) => `/bibliobook/api/gallery/set-cover/${enc(imageId)}`,
    export: '/bibliobook/export'
  },
  author: simpleCrudApi('/biblioauthor'),
  category: simpleCrudApi('/bibliocategory'),
  system: {
    logs: '/bibliosystem/api/logs',
    trash: (module) => `/bibliosystem/api/trash/${enc(module)}`,
    trashPage: (module) => `/bibliosystem/trash/${enc(module)}`,
    restore: (module, id) => `/bibliosystem/restore/${enc(module)}/${enc(id)}`,
    purge: (module, id) => `/bibliosystem/purge/${enc(module)}/${enc(id)}`,
    autoPurge: '/bibliosystem/autopurge',
    trashBulk: (module) => `/bibliosystem/trash/bulk/${enc(module)}`
  },
  /**
   * Builds the Profile or UserMng module-tab save URL for `BiblioTabProfile.vue`.
   *
   * @param {string} scope
   * @param {string|number} userId
   * @param {string} [key='biblio_reader']
   * @returns {string}
   */
  tabProfile: (scope, userId, key = 'biblio_reader') =>
    scope === 'usermng' ? `/usermng/module-tab/${enc(userId)}/${enc(key)}` : `/profile/module-tab/${enc(key)}`
}
