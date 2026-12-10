/**
 * profileHttp.js (Profile Module Shared HTTP Client — Core `createHttpClient` Wrapper)
 *
 * -----------------------------------------------------------------------------
 * - Delegates CSRF synchronization, `403` token refresh, `401`/2FA redirect
 *   handling, `FORBIDDEN` lock detection, and cancel detection to the platform's
 *   shared `@/utils/httpClient`.
 * -----------------------------------------------------------------------------
 */
import { createHttpClient, isRequestCancel } from '@/utils/httpClient'
import { PROFILE_API } from './profileApi'

const profileHttp = createHttpClient({
  csrfUrl: PROFILE_API.csrf
})

/**
 * Checks whether an Axios error was caused by request cancellation (`AbortController`).
 *
 * @param {unknown} err Caught error object
 * @returns {boolean} True when the request was intentionally aborted
 */
export const isProfileCancel = isRequestCancel

export default profileHttp
