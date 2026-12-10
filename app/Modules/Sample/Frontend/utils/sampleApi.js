/**
 * Sample Module — Centralized API & Navigation Endpoint Constants
 *
 * @type {{
 *   STATE: string,
 *   CSRF: string,
 *   SAVE: string,
 *   PAGE: string,
 *   DASHBOARD: string,
 *   LANDING: string,
 *   PROFILE_TAB: string,
 *   USERMNG_TAB: (userId: number|string) => string,
 *   ACTIVE: (id?: number) => string,
 *   TAB_PROFILE: (scope: string, userId: number|string, tabKey: string) => string
 * }}
 */
export const SAMPLE_API = {
  STATE: '/sample/api',
  CSRF: '/sample/csrf',
  SAVE: '/sample/save',
  PAGE: '/sample',
  DASHBOARD: '/dashboard',
  LANDING: '/landing?theme=sample',
  PROFILE_TAB: '/profile?tab=sample_hello',

  /**
   * Builds the UserMng edit tab navigation URL for a target user ID.
   *
   * @param {number|string} userId Target Shield user ID
   * @returns {string} Target URL path
   */
  USERMNG_TAB: (userId) => `/usermng/edit/${encodeURIComponent(String(userId))}?tab=sample_hello`,

  /**
   * Builds the live active-status toggle endpoint for a Sample record.
   *
   * @param {number} [id=1] Sample record ID
   * @returns {string} Endpoint URL path
   */
  ACTIVE: (id = 1) => `/sample/active/${id}`,

  /**
   * Builds the module-tab endpoint for Profile or UserMng scopes.
   *
   * @param {string} scope Active host scope (`profile` or `usermng`)
   * @param {number|string} userId Target user ID
   * @param {string} tabKey Module tab key (`sample_hello`)
   * @returns {string} Endpoint URL path
   */
  TAB_PROFILE: (scope, userId, tabKey) =>
    scope === 'usermng'
      ? `/usermng/module-tab/${userId}/${tabKey}`
      : `/profile/module-tab/${tabKey}`
}
