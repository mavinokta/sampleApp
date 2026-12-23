/**
 * Core Shell Pure Formatting & Audit Trail Utilities (`frontend/src/utils/formatters.js`)
 *
 * Module-agnostic helpers for Turkish locale string sorting, ISO/DD.MM.YYYY date conversion,
 * boolean normalization, and TailwindAdmin Audit Trail badge/dot/diff rendering.
 */

import { withAppBasePath } from './globalCsrf'

/**
 * Turkish-aware, numeric-aware string comparison (`09-frontend-vue-spa.md` FE-05).
 *
 * @param {unknown} a First value
 * @param {unknown} b Second value
 * @returns {number}
 */
export const compareTR = (a, b) => String(a ?? '').localeCompare(String(b ?? ''), 'tr', {
  sensitivity: 'base',
  numeric: true
})

/**
 * Extracts `{ y, m, d }` components from an ISO, `DD.MM.YYYY`, or Date string.
 *
 * @param {string|Date|null|undefined} dateVal Input date
 * @returns {{ y: string, m: string, d: string }|null}
 */
export function extractDateParts(dateVal) {
  if (!dateVal) {
    return null
  }
  const raw = (typeof dateVal === 'object' && dateVal.date) ? dateVal.date : dateVal
  const str = String(raw).trim()
  if (!str) {
    return null
  }
  if (/^\d{4}-\d{2}-\d{2}/.test(str)) {
    const [y, m, d] = str.substring(0, 10).split('-')
    return { y, m, d }
  }
  const matchTR = str.match(/^(\d{1,2})[./-](\d{1,2})[./-](\d{4})/)
  if (matchTR) {
    return { y: matchTR[3], m: matchTR[2].padStart(2, '0'), d: matchTR[1].padStart(2, '0') }
  }
  const dt = new Date(str)
  if (!Number.isNaN(dt.getTime())) {
    return {
      y: String(dt.getFullYear()),
      m: String(dt.getMonth() + 1).padStart(2, '0'),
      d: String(dt.getDate()).padStart(2, '0')
    }
  }
  return null
}

/**
 * Formats any supported date string into `DD.MM.YYYY` (Turkish display format).
 *
 * @param {string|Date|null|undefined} dateVal Input date
 * @returns {string}
 */
export const parseDateToDDMMYYYY = (dateVal) => {
  const parts = extractDateParts(dateVal)
  if (parts) {
    return `${parts.d}.${parts.m}.${parts.y}`
  }
  return dateVal ? String(dateVal).trim() : ''
}

/**
 * Formats any supported date string into `YYYY-MM-DD` for `<input type="date">`.
 *
 * @param {string|Date|null|undefined} dateVal Input date
 * @returns {string}
 */
export const parseDateToYYYYMMDD = (dateVal) => {
  const parts = extractDateParts(dateVal)
  return parts ? `${parts.y}-${parts.m}-${parts.d}` : ''
}

/**
 * Formats a date string into `DD.MM.YYYY` or returns `'-'` when empty.
 *
 * @param {string|null|undefined} dateStr Input date
 * @returns {string}
 */
export const formatDateTR = (dateStr) => {
  const formatted = parseDateToDDMMYYYY(dateStr)
  return formatted || '-'
}

/**
 * Normalizes any flag representation (`1`, `'1'`, `true`, `'true'`) into a strict boolean.
 *
 * @param {unknown} value Raw flag value
 * @returns {boolean}
 */
export const toBool = (value) => value === true || value === 1 || value === '1' || value === 'true'

/**
 * Returns the TailwindAdmin badge class for an Audit Trail action.
 *
 * @param {string} action Audit action (`create`, `update`, `delete`, `purge`, `restore`, `maintenance`)
 * @returns {string}
 */
export const auditBadgeClass = (action) => {
  const map = {
    create: 'badge-success',
    update: 'badge-warning',
    delete: 'badge-error',
    purge: 'badge-error',
    restore: 'badge-primary',
    maintenance: 'badge-info'
  }
  return map[action] || 'badge-neutral'
}

/**
 * Returns the semantic dot background class for an inline Audit Trail timeline row.
 *
 * @param {string} action Audit action (`create`, `update`, `delete`, `purge`, `restore`, `maintenance`)
 * @returns {string}
 */
export const auditDotColor = (action) => {
  const map = {
    create: 'bg-success',
    update: 'bg-warning',
    delete: 'bg-error',
    purge: 'bg-error',
    restore: 'bg-primary',
    maintenance: 'bg-info'
  }
  return map[action] || 'bg-darklink'
}

/**
 * Formats a scalar, boolean, or date object value for Audit Trail diff output.
 *
 * @param {unknown} val Raw value
 * @param {{ emptyLabel?: string, activeLabel?: string, inactiveLabel?: string }} [labels={}] Localized fallback labels
 * @returns {string}
 */
export const formatAuditValue = (val, { emptyLabel = '-', activeLabel = '1', inactiveLabel = '0' } = {}) => {
  if (val === null || val === undefined || val === '') {
    return emptyLabel
  }
  if (typeof val === 'boolean') {
    return val ? activeLabel : inactiveLabel
  }
  if (typeof val === 'object') {
    if (val.date) {
      return String(val.date).slice(0, 10)
    }
    return JSON.stringify(val)
  }
  return String(val)
}

/**
 * Formats one side (`old` or `new`) of a structured Audit Trail change diff,
 * preferring pre-formatted server strings (`oldFormatted` / `newFormatted`).
 *
 * @param {Record<string, any>|null|undefined} diff Field change object
 * @param {'old'|'new'} side Diff side to format
 * @param {{ emptyLabel?: string, activeLabel?: string, inactiveLabel?: string }} [labels={}] Localized fallback labels
 * @returns {string}
 */
export const formatAuditDiff = (diff, side, labels = {}) => {
  if (!diff || typeof diff !== 'object') {
    return labels.emptyLabel ?? '-'
  }
  const formattedKey = side === 'old' ? 'oldFormatted' : 'newFormatted'
  const preformatted = diff[formattedKey]
  if (preformatted !== undefined && preformatted !== null && String(preformatted) !== '') {
    return String(preformatted)
  }
  return formatAuditValue(diff[side], labels)
}

/**
 * Resolves a BCP-47 locale tag (`tr-TR`, `de-DE`, `en-US`) for trilingual formatting and casing.
 * Only Turkish (`tr`) uses `'tr-TR'` so German/English initials never receive Turkish dotted `İ`.
 *
 * @param {string|null|undefined} langCode Active ISO 639-1 language code
 * @returns {string} BCP-47 locale tag
 */
export const resolveBcp47Locale = (langCode) => {
  const clean = String(langCode || 'tr').trim().toLowerCase()
  if (clean === 'tr') {
    return 'tr-TR'
  }
  if (clean === 'de') {
    return 'de-DE'
  }
  return 'en-US'
}

/**
 * Validates that a link target is a safe root-relative internal path, same-origin HTTP(S) URL,
 * or explicit external HTTP(S) URL when `allowExternal` is true.
 * Blocks `javascript:`, `data:`, `vbscript:`, and protocol-relative (`//`) links.
 *
 * @param {string|null|undefined} rawUrl Candidate href string
 * @param {boolean} [allowExternal=false] Whether cross-origin `http://` / `https://` URLs are permitted
 * @returns {string} Sanitized URL or `'#'`
 */
export const toSafeHref = (rawUrl, allowExternal = false) => {
  const clean = String(rawUrl || '').trim()
  if (clean === '' || clean === '#') {
    return '#'
  }
  if (/^\/(?!\/)/.test(clean)) {
    return withAppBasePath(clean)
  }
  if (/^https?:\/\//i.test(clean)) {
    if (allowExternal) {
      return clean
    }
    return toSafeSameOriginHref(clean)
  }
  return '#'
}

/**
 * Validates that a link target is a safe root-relative path or same-origin HTTP(S) URL.
 *
 * @param {string|null|undefined} rawUrl Candidate href string
 * @returns {string} Sanitized same-origin URL or `'#'`
 */
export const toSafeSameOriginHref = (rawUrl) => {
  const clean = String(rawUrl || '').trim()
  if (clean === '' || clean === '#') {
    return '#'
  }
  if (/^\/(?!\/)/.test(clean)) {
    return withAppBasePath(clean)
  }
  if (typeof window !== 'undefined' && window.location && /^https?:\/\//i.test(clean)) {
    try {
      const parsed = new URL(clean, window.location.origin)
      if ((parsed.protocol === 'http:' || parsed.protocol === 'https:') && parsed.origin === window.location.origin) {
        return parsed.href
      }
    } catch {
      return '#'
    }
  }
  return '#'
}
