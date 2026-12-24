/**
 * biblioHttp.js (Biblio Shared HTTP Client — Thin Wrapper on Core `@/utils/httpClient`)
 *
 * Delegates all CodeIgniter 4 `X-Requested-With` and `X-CSRF-TOKEN` header/meta synchronization
 * to the shared core `createHttpClient()` factory.
 */
import { createHttpClient, isRequestCancel } from '@/utils/httpClient'
import { BIBLIO_API } from './biblioApi'

/**
 * True when the error was produced by an aborted / superseded request.
 *
 * @param {unknown} err Caught error value
 * @returns {boolean}
 */
export const isBiblioCancel = isRequestCancel

/** @type {import('axios').AxiosInstance} */
const biblioHttp = createHttpClient({ csrfUrl: BIBLIO_API.book.csrf })

export default biblioHttp
