/**
 * Central endpoint map for the RoleMng Vue 3 module (`app/Modules/RoleMng/Frontend/utils/rolemngApi.js`).
 */

/**
 * Relative backend route constants consumed by RoleMng HTTP requests and navigation links.
 *
 * @type {{
 *   page: string,
 *   api: string,
 *   csrf: string,
 *   saveGroup: string,
 *   groupUsers: string,
 *   removeGroupMember: string,
 *   revokeDirectPermission: string,
 *   userEditBase: string
 * }}
 */
export const ROLEMNG_API = {
  page: '/rolemng',
  api: '/rolemng/api',
  csrf: '/rolemng/csrf',
  saveGroup: '/rolemng/save',
  groupUsers: '/rolemng/group-users',
  removeGroupMember: '/rolemng/remove-group-member',
  revokeDirectPermission: '/rolemng/revoke-direct-permission',
  userEditBase: '/usermng/edit'
}

export default ROLEMNG_API
