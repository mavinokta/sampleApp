<?php
/**
 * LegalMng — HTML + Alpine.js Engine Script (`legalmng/show/script.php`)
 *
 * - Included By : `app/Modules/LegalMng/Views/legalmng/show/index.php`
 * - Provides    : Alpine.js reactive state and tab switcher for LegalMng reader
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                 $siteTitle
 * @var string|null                 $activeLang
 * @var list<array<string, mixed>>  $pages
 * @var array<string, mixed>|null   $currentPage
 * @var bool|null                   $canManage
 */
$legalPublicState = [
    'siteTitle'   => $siteTitle ?? lang('App.fallback_brand.title'),
    'activeLang'  => $activeLang ?? 'tr',
    'pages'       => $pages ?? [],
    'currentPage' => $currentPage ?? null,
    'canManage'   => $canManage ?? false,
    'baseUrl'     => rtrim(site_url('legal'), '/') . '/',
];
$legalPublicJson = json_encode($legalPublicState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
?>
<script <?= csp_script_nonce() ?>>
window.__LEGAL_PUBLIC_STATE__ = <?= $legalPublicJson ?>;

/**
 * Alpine.js state controller for the authenticated legal document viewer.
 *
 * @returns {Object} Reactive pages state and tab switcher
 */
function legalShowPage() {
    const state = window.__LEGAL_PUBLIC_STATE__ || {};
    return {
        siteTitle: state.siteTitle || '<?= esc(lang('App.fallback_brand.title'), 'js') ?>',
        baseUrl: state.baseUrl || '/legal/',
        pages: state.pages || [],
        activeSlug: (state.currentPage && state.currentPage.slug) || 'kvkk',

        /**
         * Synchronizes active slug from browser URL on `popstate` history events.
         *
         * @returns {void}
         */
        init() {
            window.addEventListener('popstate', () => this.syncFromLocation());
            this.syncFromLocation();
        },

        /**
         * Reads the legal slug segment relative to `/legal/` cleanly under subdirectories.
         *
         * @returns {void}
         */
        syncFromLocation() {
            const parts = window.location.pathname.split('/').filter(Boolean);
            const idx = parts.lastIndexOf('legal');
            if (idx >= 0 && parts[idx + 1]) {
                this.activeSlug = decodeURIComponent(parts[idx + 1]).toLowerCase();
            }
        },

        /**
         * Resolve the currently active legal document object.
         *
         * @returns {Object}
         */
        get activeDoc() {
            const target = String(this.activeSlug || '').toLowerCase();
            return this.pages.find(p => String(p.slug || '').toLowerCase() === target) || this.pages[0] || state.currentPage || {};
        },

        /**
         * Activate a legal document tab and update browser URL without page reload.
         *
         * @param {string} slug Target document slug
         * @returns {void}
         */
        selectTab(slug) {
            const cleanSlug = String(slug || '').toLowerCase();
            this.activeSlug = cleanSlug;
            if (window.history && window.history.replaceState) {
                window.history.replaceState({}, '', this.baseUrl + cleanSlug);
            }
            if (this.activeDoc && this.activeDoc.title) {
                document.title = this.activeDoc.title + ' — ' + this.siteTitle;
            }
        }
    };
}
</script>
