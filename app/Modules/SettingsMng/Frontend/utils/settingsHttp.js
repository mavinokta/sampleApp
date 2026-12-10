/**
 * SettingsMng Axios HTTP Client (`settingsHttp.js`)
 *
 * Thin module wrapper around the core CSRF-aware Axios factory (`@/utils/httpClient`).
 * Automatically attaches `X-CSRF-TOKEN` & `X-Requested-With`, syncs rotated CSRF hashes,
 * and retries once on HTTP 403 CSRF expiration via `SETTINGS_API.csrf`.
 */
import { createHttpClient, syncCsrfMetaHeader as syncCoreCsrfMetaHeader } from '@/utils/httpClient'
import { SETTINGS_API } from './settingsApi'

/**
 * Synchronizes rotated CSRF response headers into DOM meta tags and `window.settingsCsrf`.
 *
 * @param {Record<string, string>|undefined|null} headers Response headers dictionary
 * @returns {void}
 */
export function syncCsrfMetaHeader(headers) {
  syncCoreCsrfMetaHeader(headers, 'settingsCsrf')
}

/** @type {import('axios').AxiosInstance} */
const settingsHttp = createHttpClient({
  csrfUrl: SETTINGS_API.csrf,
  windowCsrfKey: 'settingsCsrf'
})

export default settingsHttp
