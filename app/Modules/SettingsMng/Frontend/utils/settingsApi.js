/**
 * Central API Endpoint Map for the Settings Module.
 */
export const SETTINGS_API = {
  index: '/settings',
  csrf: '/settings/csrf',
  apiGet: '/settings/api',
  apiSave: '/settings/api/save',
  setLanding: '/settings/set-landing',
  clearCache: '/settings/clear-cache',
  saveHostProfiles: '/settings/host-profiles',
  saveSecurityPolicy: '/settings/security-policy',
  saveTelegram: '/settings/telegram/save',
  testTelegram: '/settings/telegram/test'
}
