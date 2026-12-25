import Alpine from 'alpinejs'

/**
 * Self-Hosted Alpine.js v3 Browser Bootstrap Entry (`frontend/src/alpine-entry.js`)
 *
 * Mirrors official `alpinejs/builds/cdn.js` semantics (`window.Alpine = Alpine` + `queueMicrotask` start)
 * so SSR HTML + Alpine.js views and `ZeroBuildHtmlFallback.vue` run 100% from `'self'` without
 * `https://cdn.jsdelivr.net` in `Content-Security-Policy` (`A3a`).
 *
 * When dynamically loaded by `ZeroBuildHtmlFallback.vue` (`window.__CI4_DEFER_ALPINE_AUTOSTART__ === true`),
 * attaches `window.Alpine` without walking the outer Vue `#app` tree (the fallback container calls
 * `Alpine.initTree(containerRef.value)` explicitly).
 */
if (typeof window !== 'undefined') {
  window.Alpine = Alpine

  if (!window.__CI4_DEFER_ALPINE_AUTOSTART__) {
    queueMicrotask(() => {
      if (document.body) {
        Alpine.start()
      } else {
        document.addEventListener('DOMContentLoaded', () => Alpine.start(), { once: true })
      }
    })
  }
}
