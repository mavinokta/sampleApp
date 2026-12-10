/**
 * CSRF-aware Axios HTTP client wrapper for RoleMng (`app/Modules/RoleMng/Frontend/utils/rolemngHttp.js`).
 */
import axios from 'axios'
import { createHttpClient } from '@/utils/httpClient'
import { ROLEMNG_API } from './rolemngApi'

/**
 * Shared Axios instance configured with RoleMng CSRF refresh URL and window token key.
 */
const rolemngHttp = createHttpClient({
  csrfUrl: ROLEMNG_API.csrf,
  windowCsrfKey: 'rolemngCsrf'
})

/**
 * Checks whether an HTTP error represents an intentionally aborted request.
 *
 * @param {unknown} err Error or cancellation object caught from Axios
 * @returns {boolean}
 */
export const isRoleMngCancel = (err) => {
  return axios.isCancel(err) || err?.code === 'ERR_CANCELED' || err?.name === 'CanceledError'
}

export default rolemngHttp
