<?php
/**
 * Main Layout — Head Assets, Global JS Config & Base Typography (`layout/head_assets.php`)
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View       $this
 * @var string                       $activeLang
 * @var string                       $frontendEngine
 * @var array<string, mixed>|null    $allTranslations
 * @var string|null                  $vueTranslationsUrl
 * @var list<array<string, mixed>>   $dynamicMenuGroups
 * @var list<array<string, mixed>>   $userMenuTabs
 * @var string                       $activeBrand
 * @var string                       $brandColor
 * @var string                       $brandIcon
 * @var string                       $siteTitle
 * @var string                       $siteFooter
 * @var list<array<string, mixed>>   $legalFooterLinks
 * @var string|null                  $cookiePolicyUrl
 * @var bool                         $showCookieBanner
 * @var list<array<string, mixed>>   $bannerAnnouncements
 * @var string                       $siteDefaultTheme
 * @var string                       $siteColorTheme
 * @var bool                         $siteAllowEngineSwitch
 * @var bool                         $siteAllowLanguageSwitch
 * @var bool                         $siteAllowThemeSwitch
 * @var list<string>                 $siteSupportedLanguages
 * @var string                       $siteDefaultLanguage
 * @var list<array<string, mixed>>   $menuLanguages
 * @var list<string>                 $siteSupportedEngines
 * @var string                       $currentUsername
 * @var string                       $currentUserGroupTitle
 * @var string|null                  $faviconDataUri
 * @var array<string, mixed>|null    $viteAssets
 */
$jsonFlags       = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$appBasePath     = rtrim((string) (parse_url(base_url(), PHP_URL_PATH) ?? ''), '/');
$faviconDataUri  = (string) ($faviconDataUri ?? '');
$viteAssets      = $viteAssets ?? \Modules\ThemeMng\Libraries\LayoutViewData::resolveViteAssets();
$alpineAssetPath = trim((string) ($viteAssets['alpineJs'] ?? ''));
$alpineScriptUrl = $alpineAssetPath !== '' ? base_url("dist/{$alpineAssetPath}") : '';
?>
<?php if ($faviconDataUri !== ''): ?>
<link rel="icon" type="image/svg+xml" href="<?= esc($faviconDataUri, 'attr') ?>">
<?php endif; ?>
<!-- Global Config & Boot State for Vue 3 MPA & HTML Engine -->
<script <?= csp_script_nonce() ?>>
    window.__CURRENT_LANG__ = <?= json_encode($activeLang, $jsonFlags) ?>;
    window.__TRANSLATIONS__ = window.__TRANSLATIONS__ || {};
    window.__MENU_GROUPS__ = <?= json_encode($dynamicMenuGroups, $jsonFlags) ?>;
    window.__USER_MENU_TABS__ = <?= json_encode($userMenuTabs, $jsonFlags) ?>;
    window.__SITE_SETTINGS__ = {
        basePath: <?= json_encode($appBasePath, $jsonFlags) ?>,
        activeBrand: <?= json_encode($activeBrand, $jsonFlags) ?>,
        brandColor: <?= json_encode($brandColor, $jsonFlags) ?>,
        brandIcon: <?= json_encode($brandIcon, $jsonFlags) ?>,
        siteTitle: <?= json_encode($siteTitle, $jsonFlags) ?>,
        siteFooter: <?= json_encode($siteFooter, $jsonFlags) ?>,
        legalFooterLinks: <?= json_encode($legalFooterLinks, JSON_UNESCAPED_UNICODE | $jsonFlags) ?>,
        cookiePolicyUrl: <?= json_encode($cookiePolicyUrl ?? '', $jsonFlags) ?>,
        showCookieBanner: <?= json_encode($showCookieBanner, $jsonFlags) ?>,
        bannerAnnouncements: <?= json_encode($bannerAnnouncements ?? [], JSON_UNESCAPED_UNICODE | $jsonFlags) ?>,
        defaultTheme: <?= json_encode($siteDefaultTheme, $jsonFlags) ?>,
        colorTheme: <?= json_encode($siteColorTheme ?? 'Blue_Theme', $jsonFlags) ?>,
        allowEngineSwitch: <?= json_encode($siteAllowEngineSwitch, $jsonFlags) ?>,
        allowLanguageSwitch: <?= json_encode($siteAllowLanguageSwitch, $jsonFlags) ?>,
        allowThemeSwitch: <?= json_encode($siteAllowThemeSwitch, $jsonFlags) ?>,
        supportedLanguages: <?= json_encode($siteSupportedLanguages, $jsonFlags) ?>,
        defaultLanguage: <?= json_encode($siteDefaultLanguage ?? ($siteSupportedLanguages[0] ?? 'tr'), $jsonFlags) ?>,
        menuLanguages: <?= json_encode($menuLanguages, JSON_UNESCAPED_UNICODE | $jsonFlags) ?>,
        supportedEngines: <?= json_encode($siteSupportedEngines, $jsonFlags) ?>,
        csrfTokenName: <?= json_encode(csrf_token(), $jsonFlags) ?>,
        csrfHeaderName: <?= json_encode(csrf_header(), $jsonFlags) ?>,
        alpineScriptUrl: <?= json_encode($alpineScriptUrl, $jsonFlags) ?>,
        currentUsername: <?= json_encode($currentUsername, $jsonFlags) ?>,
        currentUserGroupTitle: <?= json_encode($currentUserGroupTitle, $jsonFlags) ?>,
    };
    window.addEventListener('pageshow', function(event) {
        if (event.persisted) {
            window.location.replace(window.location.href);
        }
    });
    (function() {
        const cfg = window.__SITE_SETTINGS__ || {};
        const def = cfg.defaultTheme || 'light';
        const resolve = (t) => {
            if (t === 'dark') {
                return true;
            }
            if (t === 'light') {
                return false;
            }
            return window.matchMedia('(prefers-color-scheme: dark)').matches;
        };
        const saved = localStorage.getItem('theme');
        let isDark = resolve(def);
        if (cfg.allowThemeSwitch !== false && (saved === 'dark' || saved === 'light')) {
            isDark = saved === 'dark';
        }
        if (isDark) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
        document.documentElement.setAttribute('data-color-theme', cfg.colorTheme || 'Blue_Theme');
    })();
</script>

<!-- Google Fonts: DM Sans & Outfit -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<!-- Compiled Vite Production CSS (Instant render, zero FOUT unstyled flash) -->
<?php
    $hasViteCss = ! empty($viteAssets['hasCss']);
    foreach (($viteAssets['css'] ?? []) as $cssFile) {
        echo '<link rel="stylesheet" href="' . esc(base_url("dist/{$cssFile}"), 'attr') . '">' . "\n";
    }
?>

<?php if (! $hasViteCss): ?>
<?= $this->include('Modules\ThemeMng\Views\layout\tailwind_cdn_fallback', ['debug' => false]) ?>
<?php endif; ?>

<?php if ($frontendEngine === 'vue'): ?>
<?php if (! empty($vueTranslationsUrl)): ?>
<!-- Cacheable Content-Hashed Vue 3 Translations Bundle (Executes before Vite ES module boot) -->
<script <?= csp_script_nonce() ?> defer src="<?= esc((string) $vueTranslationsUrl, 'attr') ?>"></script>
<?php endif; ?>
<?php else: ?>
<!-- Alpine.js (Self-hosted Vite bundle; loaded only in HTML + Alpine mode) -->
<?= $this->include('Modules\ThemeMng\Views\layout\alpine_script', ['debug' => false]) ?>
<?php endif; ?>

<script <?= csp_script_nonce() ?>>
    /**
     * Synchronizes a rotated CSRF token across `<meta name="X-CSRF-TOKEN">`, hidden `<form>` inputs, and globals.
     *
     * @param {string} nextToken Fresh CSRF token hash
     * @returns {void}
     */
    window.__syncCsrfTokenDom = function(nextToken) {
        if (!nextToken) {
            return;
        }
        const clean = String(nextToken);
        const headerName = (window.__SITE_SETTINGS__ && window.__SITE_SETTINGS__.csrfHeaderName) || 'X-CSRF-TOKEN';
        const meta = document.querySelector('meta[name="' + headerName + '"]') || document.querySelector('meta[name="X-CSRF-TOKEN"]');
        if (meta) {
            meta.setAttribute('content', clean);
        }
        window.csrfHash = clean;
        const fieldName = (window.__SITE_SETTINGS__ && window.__SITE_SETTINGS__.csrfTokenName) || 'csrf_test_name';
        document.querySelectorAll('input[name="' + fieldName + '"]').forEach((inp) => {
            inp.value = clean;
        });
    };

    window.__DELETE_MODAL_DEFAULTS__ = {
        title: <?= json_encode(lang('App.header.delete_title'), JSON_UNESCAPED_UNICODE | $jsonFlags) ?>,
        message: <?= json_encode(lang('App.header.delete_confirm'), JSON_UNESCAPED_UNICODE | $jsonFlags) ?>
    };

    /**
     * Dispatch the global HTML-mode delete confirmation modal event.
     *
     * @param {Event|null} event Triggering DOM event
     * @param {string} url Target delete endpoint
     * @param {string} [title] Modal title text
     * @param {string} [message] Confirmation body text
     * @param {string} [method='POST'] HTTP method ('POST' or 'GET')
     * @param {string} [itemTitle=''] Optional record identifier displayed in preview box
     * @returns {boolean} Always false to prevent immediate navigation
     */
    function confirmDeleteAction(event, url, title = window.__DELETE_MODAL_DEFAULTS__.title, message = window.__DELETE_MODAL_DEFAULTS__.message, method = 'POST', itemTitle = '') {
        if (event) {
            event.preventDefault();
            if (event.stopPropagation) {
                event.stopPropagation();
            }
        }
        window.dispatchEvent(new CustomEvent('open-delete-modal', {
            detail: { url: url, title: title, message: message, method: method, itemTitle: itemTitle }
        }));
        return false;
    }

    /**
     * Global CSP-safe delegated UI event handlers replacing inline `on*=` HTML attributes.
     */
    document.addEventListener('change', (ev) => {
        const el = ev.target && ev.target.closest ? ev.target.closest('[data-auto-submit]') : null;
        if (el && el.form) {
            el.form.submit();
        }
    });
    document.addEventListener('error', (ev) => {
        const el = ev.target;
        if (el && el.nodeType === 1 && el.hasAttribute('data-hide-on-error')) {
            el.classList.add('hidden');
        }
    }, true);
    document.addEventListener('click', (ev) => {
        const target = ev.target && ev.target.closest ? ev.target : null;
        if (!target) {
            return;
        }
        const clearEl = target.closest('[data-clear-session-keys]');
        if (clearEl) {
            try {
                const keys = (clearEl.getAttribute('data-clear-session-keys') || '').split(',');
                keys.forEach((k) => {
                    const key = k.trim();
                    if (key) {
                        sessionStorage.removeItem(key);
                    }
                });
            } catch (e) {}
        }
        if (target.closest('[data-print-page]')) {
            window.print();
            return;
        }
        if (target.closest('[data-open-cookie-prefs]')) {
            ev.preventDefault();
            if (typeof window.openCi4CookiePrefsModal === 'function') {
                window.openCi4CookiePrefsModal();
            }
            return;
        }
        const copyEl = target.closest('[data-copy-text]');
        if (copyEl && typeof window.copyTextToClipboard === 'function') {
            window.copyTextToClipboard(copyEl.getAttribute('data-copy-text') || '');
            return;
        }
        const delEl = target.closest('[data-confirm-delete-url]');
        if (delEl) {
            confirmDeleteAction(
                ev,
                delEl.getAttribute('data-confirm-delete-url') || '',
                delEl.getAttribute('data-confirm-delete-title') || window.__DELETE_MODAL_DEFAULTS__.title,
                delEl.getAttribute('data-confirm-delete-desc') || window.__DELETE_MODAL_DEFAULTS__.message,
                delEl.getAttribute('data-confirm-delete-method') || 'POST',
                delEl.getAttribute('data-confirm-delete-item') || ''
            );
        }
    });
</script>
