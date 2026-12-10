/**
 * Cross-browser inline 24x18 SVG flag helpers for Vue 3 components (`@/utils/langFlags`).
 */

/**
 * Map of lowercase ISO 639-1 language codes to crisp inline SVG flags.
 *
 * @type {Record<string, string>}
 */
export const LANG_FLAG_SVG_MAP = {
  tr: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#E30A17"/><circle cx="9.2" cy="9" r="4.5" fill="#fff"/><circle cx="10.3" cy="9" r="3.6" fill="#E30A17"/><polygon points="13.5,9 16.9,10.1 14.8,7.2 14.8,10.8 16.9,7.9" fill="#fff"/></svg>',
  en: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#012169"/><path d="M0,0 L24,18 M24,0 L0,18" stroke="#fff" stroke-width="3.2"/><path d="M0,0 L24,18 M24,0 L0,18" stroke="#C8102E" stroke-width="1.6"/><path d="M12,0 V18 M0,9 H24" stroke="#fff" stroke-width="5.2"/><path d="M12,0 V18 M0,9 H24" stroke="#C8102E" stroke-width="3"/></svg>',
  de: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#000"/><rect y="6" width="24" height="6" fill="#DD0000"/><rect y="12" width="24" height="6" fill="#FFCE00"/></svg>',
  fr: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="8" height="18" fill="#002395"/><rect x="8" width="8" height="18" fill="#fff"/><rect x="16" width="8" height="18" fill="#ED2939"/></svg>',
  es: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#AA151B"/><rect y="4.5" width="24" height="9" fill="#F1BF00"/></svg>',
  it: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="8" height="18" fill="#009246"/><rect x="8" width="8" height="18" fill="#fff"/><rect x="16" width="8" height="18" fill="#CE2B37"/></svg>',
  ru: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#fff"/><rect y="6" width="24" height="6" fill="#0039A6"/><rect y="12" width="24" height="6" fill="#D52B1E"/></svg>',
  ar: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#006C35"/><rect x="5" y="11.5" width="14" height="1.8" rx="0.9" fill="#fff"/></svg>',
  nl: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#AE1C28"/><rect y="6" width="24" height="6" fill="#fff"/><rect y="12" width="24" height="6" fill="#21468B"/></svg>',
  pt: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="9.5" height="18" fill="#046A38"/><rect x="9.5" width="14.5" height="18" fill="#DA291C"/><circle cx="9.5" cy="9" r="3.4" fill="#FFE900"/></svg>',
  az: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#00B5E2"/><rect y="6" width="24" height="6" fill="#EF3340"/><rect y="12" width="24" height="6" fill="#509E2F"/><circle cx="11.5" cy="9" r="2.2" fill="#fff"/><circle cx="12.2" cy="9" r="1.7" fill="#EF3340"/></svg>',
  pl: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="9" fill="#fff"/><rect y="9" width="24" height="9" fill="#DC143C"/></svg>',
  uk: '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="9" fill="#005BBB"/><rect y="9" width="24" height="9" fill="#FFD500"/></svg>'
}

/**
 * Fallback globe SVG when no specific flag matches the language code.
 *
 * @type {string}
 */
export const GLOBE_FALLBACK_SVG =
  '<svg class="w-3.5 h-3.5 text-muted shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>'

/**
 * Returns crisp inline SVG flag markup for the specified ISO 639-1 language code.
 *
 * @param {string} code Language code (e.g. `'tr'`, `'en'`, `'de'`).
 * @returns {string} Inline SVG string.
 */
export function getLangFlagSvg(code) {
  const clean = String(code || '').trim().toLowerCase()
  return Object.hasOwn(LANG_FLAG_SVG_MAP, clean) ? LANG_FLAG_SVG_MAP[clean] : GLOBE_FALLBACK_SVG
}

/**
 * Returns an encoded `data:image/svg+xml` URI for the specified ISO 639-1 language code
 * so Vue components can render crisp SVG flags with `<img>` without using `v-html`.
 *
 * @param {string} code Language code (e.g. `'tr'`, `'en'`, `'de'`).
 * @returns {string} Data URI string or empty string when using a fallback icon.
 */
export function getLangFlagDataUri(code) {
  const clean = String(code || '').trim().toLowerCase()
  if (!Object.hasOwn(LANG_FLAG_SVG_MAP, clean)) {
    return ''
  }
  const rawSvg = LANG_FLAG_SVG_MAP[clean].replace(
    '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" ',
    '<svg xmlns="http://www.w3.org/2000/svg" '
  )
  return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(rawSvg)}`
}
