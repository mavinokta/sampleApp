<?php

declare(strict_types=1);

namespace Modules\LegalMng\Libraries;

/**
 * LegalCookieBannerLibrary — Granular 4-Category Cookie Preferences Modal & 3-Button Banner Renderer.
 *
 * Extracted from `LegalRenderer` so public/panel cookie consent rendering, subdirectory-safe
 * legal URL generation, and dynamic cookie-policy fallback resolution stay modular and concise.
 */
final class LegalCookieBannerLibrary
{
    /**
     * Builds a subdirectory-safe root-relative `/legal/{slug}` URL path using `site_url()`.
     *
     * @param string $slug Legal document slug
     *
     * @return string Root-relative URL starting with `/`
     */
    public static function resolveRelativeLegalUrl(string $slug): string
    {
        $cleanSlug = ltrim(strtolower(trim($slug)), '/');
        if ($cleanSlug === '') {
            return '/legal/privacy';
        }

        $fallback = '/legal/' . $cleanSlug;
        if (! function_exists('site_url')) {
            return $fallback;
        }

        try {
            $parsedPath = (string) (parse_url(site_url('legal/' . $cleanSlug), PHP_URL_PATH) ?: '');
            if ($parsedPath !== '' && str_starts_with($parsedPath, '/')) {
                return $parsedPath;
            }
        } catch (\Throwable $e) {
            return $fallback;
        }

        return $fallback;
    }

    /**
     * Resolves the best active cookie/privacy policy URL from active legal pages
     * (`privacy` -> `kvkk` -> first active page), returning `''` when none exist
     * so cookie banners never emit a broken `404` link.
     *
     * @param list<array<string, mixed>> $pages Active lightweight or full legal page list
     *
     * @return string Root-relative policy URL or empty string when unavailable
     */
    public static function resolveCookiePolicyUrl(array $pages): string
    {
        if ($pages === []) {
            return '';
        }

        $bySlug = [];
        $first  = '';
        foreach ($pages as $page) {
            if (! is_array($page)) {
                continue;
            }
            $slug = strtolower(trim((string) ($page['slug'] ?? '')));
            if ($slug === '') {
                continue;
            }
            $bySlug[$slug] = self::resolveRelativeLegalUrl($slug);
            if ($first === '') {
                $first = $bySlug[$slug];
            }
        }

        if (isset($bySlug['privacy'])) {
            return $bySlug['privacy'];
        }
        if (isset($bySlug['kvkk'])) {
            return $bySlug['kvkk'];
        }

        return $first;
    }

    /**
     * Renders the in-page HTML and JS for the 3-button cookie consent banner (`#ci4-cookie-banner`)
     * and the 4-category granular Cookie Preferences modal (`#ci4-cookie-prefs-modal`).
     *
     * @param list<array<string, mixed>> $pages            Active legal pages for resolving the cookie policy link
     * @param bool                       $showCookieBanner Whether to render the bottom cookie banner
     * @param string                     $locale           Active locale (`'tr'` | `'en'`)
     *
     * @return string Rendered HTML and vanilla JavaScript snippet
     */
    public static function renderModalAndCookieBarHtml(
        array $pages = [],
        bool $showCookieBanner = true,
        string $locale = 'tr'
    ): string {
        if ($pages === [] && ! $showCookieBanner) {
            return '';
        }

        $normLocale        = strtolower(trim($locale));
        $loc               = in_array($normLocale, ['tr', 'en', 'de'], true) ? $normLocale : 'tr';
        $cookieTitle       = esc(lang('LegalMng.cookie_banner_title', [], $loc));
        $cookieText        = esc(lang('LegalMng.cookie_banner_text', [], $loc));
        $btnAcceptAll      = esc(lang('LegalMng.cookie_btn_accept_all', [], $loc));
        $btnRejectAll      = esc(lang('LegalMng.cookie_btn_reject_all', [], $loc));
        $btnManagePrefs    = esc(lang('LegalMng.cookie_btn_manage', [], $loc));
        $btnSavePrefs      = esc(lang('LegalMng.cookie_btn_save', [], $loc));
        $cookiePolicyLn    = esc(lang('LegalMng.cookie_policy_link', [], $loc));
        $closeAriaLabel    = esc(lang('App.header.close', [], $loc), 'attr');
        $resolvedPolicyUrl = self::resolveCookiePolicyUrl($pages);
        $policyLinkHtml    = $resolvedPolicyUrl !== ''
            ? '<a href="' . esc($resolvedPolicyUrl, 'attr') . '" class="text-xs font-semibold text-primary hover:text-primaryemphasis hover:underline">' . $cookiePolicyLn . '</a>'
            : '';
        $catNecessaryTitle = esc(lang('LegalMng.cookie_cat_necessary_title', [], $loc));
        $catNecessaryBadge = esc(lang('LegalMng.cookie_cat_necessary_badge', [], $loc));
        $catNecessaryDesc  = esc(lang('LegalMng.cookie_cat_necessary_desc', [], $loc));
        $catFuncTitle      = esc(lang('LegalMng.cookie_cat_func_title', [], $loc));
        $catFuncDesc       = esc(lang('LegalMng.cookie_cat_func_desc', [], $loc));
        $catAnalyticsTitle = esc(lang('LegalMng.cookie_cat_analytics_title', [], $loc));
        $catAnalyticsDesc  = esc(lang('LegalMng.cookie_cat_analytics_desc', [], $loc));
        $catMarketingTitle = esc(lang('LegalMng.cookie_cat_marketing_title', [], $loc));
        $catMarketingDesc  = esc(lang('LegalMng.cookie_cat_marketing_desc', [], $loc));

        $html = <<<HTML
<!-- KVKK & GDPR Granular Cookie Preferences Modal (4 Categories) -->
<div id="ci4-cookie-prefs-modal" data-cookie-action="backdrop" class="hidden modal-backdrop">
    <div role="dialog" aria-modal="true" class="modal-card w-full max-w-xl p-0 overflow-hidden flex flex-col max-h-[88vh]">
        <div class="px-6 py-4 border-b border-ld flex items-center justify-between gap-3 bg-lightgray/70 dark:bg-darkgray/50">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-lightprimary text-primary flex items-center justify-center shrink-0">
                    <i class="pi pi-sliders-h text-sm"></i>
                </span>
                <div>
                    <h3 class="text-sm sm:text-base font-bold text-ld">{$cookieTitle}</h3>
                    {$policyLinkHtml}
                </div>
            </div>
            <button type="button" data-cookie-action="close" aria-label="{$closeAriaLabel}" class="p-1.5 rounded-lg text-muted hover:text-ld cursor-pointer">
                <i class="pi pi-times text-xs"></i>
            </button>
        </div>

        <div class="p-5 sm:p-6 overflow-y-auto space-y-3 text-xs">
            <div class="p-3.5 rounded-xl border border-ld bg-lightgray/70 dark:bg-darkgray/40 flex items-start justify-between gap-4">
                <div class="space-y-1">
                    <div class="font-bold text-ld flex items-center gap-2">
                        <i class="pi pi-lock text-success text-xs"></i>
                        <span>{$catNecessaryTitle}</span>
                    </div>
                    <p class="text-xs text-muted leading-relaxed">{$catNecessaryDesc}</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success text-xs font-bold shrink-0">
                    {$catNecessaryBadge}
                </span>
            </div>

            <label for="ci4-cookie-chk-functional" class="p-3.5 rounded-xl border border-ld hover:border-primary/50 bg-white dark:bg-dark flex items-start justify-between gap-4 cursor-pointer transition">
                <div class="space-y-1">
                    <div class="font-bold text-ld">{$catFuncTitle}</div>
                    <p class="text-xs text-muted leading-relaxed">{$catFuncDesc}</p>
                </div>
                <input type="checkbox" id="ci4-cookie-chk-functional" class="form-check-input mt-1 shrink-0 cursor-pointer">
            </label>

            <label for="ci4-cookie-chk-analytics" class="p-3.5 rounded-xl border border-ld hover:border-primary/50 bg-white dark:bg-dark flex items-start justify-between gap-4 cursor-pointer transition">
                <div class="space-y-1">
                    <div class="font-bold text-ld">{$catAnalyticsTitle}</div>
                    <p class="text-xs text-muted leading-relaxed">{$catAnalyticsDesc}</p>
                </div>
                <input type="checkbox" id="ci4-cookie-chk-analytics" class="form-check-input mt-1 shrink-0 cursor-pointer">
            </label>

            <label for="ci4-cookie-chk-marketing" class="p-3.5 rounded-xl border border-ld hover:border-primary/50 bg-white dark:bg-dark flex items-start justify-between gap-4 cursor-pointer transition">
                <div class="space-y-1">
                    <div class="font-bold text-ld">{$catMarketingTitle}</div>
                    <p class="text-xs text-muted leading-relaxed">{$catMarketingDesc}</p>
                </div>
                <input type="checkbox" id="ci4-cookie-chk-marketing" class="form-check-input mt-1 shrink-0 cursor-pointer">
            </label>
        </div>

        <div class="px-6 py-3.5 border-t border-ld bg-lightgray/70 dark:bg-darkgray/50 flex flex-wrap items-center justify-between gap-2">
            <button type="button" data-cookie-action="reject" class="btn-outline px-3.5 py-2 text-xs font-semibold cursor-pointer">
                {$btnRejectAll}
            </button>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-cookie-action="custom" class="btn-light-primary px-4 py-2 text-xs font-bold cursor-pointer">
                    {$btnSavePrefs}
                </button>
                <button type="button" data-cookie-action="all" class="btn px-4 py-2 text-xs font-bold cursor-pointer">
                    {$btnAcceptAll}
                </button>
            </div>
        </div>
    </div>
</div>
HTML;

        if ($showCookieBanner) {
            $html .= <<<HTML
<!-- KVKK & GDPR 3-Button Cookie Consent Banner -->
<div id="ci4-cookie-banner" class="hidden fixed bottom-4 inset-x-4 sm:left-auto sm:right-6 sm:max-w-lg z-40 rounded-2xl bg-dark text-white border border-darkborder shadow-2xl p-5 backdrop-blur-md">
    <div class="space-y-3.5">
        <div class="flex items-start gap-3">
            <span class="w-9 h-9 rounded-xl bg-lightprimary/20 text-primary flex items-center justify-center shrink-0 mt-0.5">
                <i class="pi pi-shield text-base"></i>
            </span>
            <div class="flex-1 space-y-1">
                <div class="text-xs sm:text-sm font-bold text-white flex items-center justify-between gap-2">
                    <span>{$cookieTitle}</span>
                    {$policyLinkHtml}
                </div>
                <p class="text-xs text-darklink leading-relaxed">{$cookieText}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1">
            <button type="button" data-cookie-action="open" class="w-full px-3 py-2 rounded-xl border border-ld bg-darkgray text-darklink hover:text-white text-xs font-semibold transition cursor-pointer text-center">
                {$btnManagePrefs}
            </button>
            <button type="button" data-cookie-action="reject" class="w-full px-3 py-2 rounded-xl border border-ld bg-darkgray text-white text-xs font-bold transition cursor-pointer text-center">
                {$btnRejectAll}
            </button>
            <button type="button" data-cookie-action="all" class="btn w-full px-3 py-2 text-xs font-bold text-center cursor-pointer">
                {$btnAcceptAll}
            </button>
        </div>
    </div>
</div>
HTML;
        }

        $nonceAttr = function_exists('csp_script_nonce') ? csp_script_nonce() : '';
        $scriptTag = $nonceAttr !== '' ? '<script ' . $nonceAttr . '>' : '<script>';
        $html .= <<<HTML
{$scriptTag}
(function() {
    var STORAGE_KEY = 'ci4_cookie_consent_v2';

    window.getCi4CookieConsent = function() {
        try {
            var raw = localStorage.getItem(STORAGE_KEY);
            if (raw) {
                var parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') {
                    return parsed;
                }
            }
        } catch (e) {}
        return { decided: false, necessary: true, functional: false, analytics: false, marketing: false };
    };

    window.openCi4CookiePrefsModal = function() {
        var prefs = window.getCi4CookieConsent();
        var fEl = document.getElementById('ci4-cookie-chk-functional');
        var aEl = document.getElementById('ci4-cookie-chk-analytics');
        var mEl = document.getElementById('ci4-cookie-chk-marketing');
        if (fEl) {
            fEl.checked = !!prefs.functional;
        }
        if (aEl) {
            aEl.checked = !!prefs.analytics;
        }
        if (mEl) {
            mEl.checked = !!prefs.marketing;
        }
        var m = document.getElementById('ci4-cookie-prefs-modal');
        if (m) {
            m.classList.remove('hidden');
        }
        return false;
    };

    window.closeCi4CookiePrefsModal = function() {
        var m = document.getElementById('ci4-cookie-prefs-modal');
        if (m) {
            m.classList.add('hidden');
        }
    };

    window.handleCi4CookieBackdropClick = function(ev) {
        if (ev && ev.target === document.getElementById('ci4-cookie-prefs-modal')) {
            window.closeCi4CookiePrefsModal();
        }
    };

    window.saveCi4CookieConsent = function(mode) {
        var consent = {
            decided: true,
            necessary: true,
            functional: false,
            analytics: false,
            marketing: false,
            updatedAt: new Date().toISOString()
        };
        if (mode === 'all') {
            consent.functional = true;
            consent.analytics = true;
            consent.marketing = true;
        } else if (mode === 'custom') {
            var fEl = document.getElementById('ci4-cookie-chk-functional');
            var aEl = document.getElementById('ci4-cookie-chk-analytics');
            var mEl = document.getElementById('ci4-cookie-chk-marketing');
            consent.functional = !!(fEl && fEl.checked);
            consent.analytics = !!(aEl && aEl.checked);
            consent.marketing = !!(mEl && mEl.checked);
        }
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(consent));
            var secureSuffix = window.location.protocol === 'https:' ? '; Secure' : '';
            document.cookie = 'ci4_cookie_consent=' + encodeURIComponent(JSON.stringify({
                n: 1,
                f: consent.functional ? 1 : 0,
                a: consent.analytics ? 1 : 0,
                m: consent.marketing ? 1 : 0
            })) + '; path=/; max-age=31536000; SameSite=Lax' + secureSuffix;
        } catch (e) {}
        var b = document.getElementById('ci4-cookie-banner');
        if (b) {
            b.classList.add('hidden');
        }
        window.closeCi4CookiePrefsModal();
        try {
            window.dispatchEvent(new CustomEvent('ci4:cookie-consent-updated', { detail: consent }));
        } catch (e) {}
    };

    document.addEventListener('click', function(ev) {
        var el = ev.target && ev.target.closest ? ev.target.closest('[data-cookie-action]') : null;
        if (!el) {
            return;
        }
        var action = el.getAttribute('data-cookie-action');
        if (action === 'backdrop') {
            if (ev.target === el) {
                window.handleCi4CookieBackdropClick(ev);
            }
            return;
        }
        if (action === 'open') {
            window.openCi4CookiePrefsModal();
        } else if (action === 'close') {
            window.closeCi4CookiePrefsModal();
        } else if (action === 'reject' || action === 'custom' || action === 'all') {
            window.saveCi4CookieConsent(action);
        }
    });

    document.addEventListener('keydown', function(ev) {
        if (ev.key === 'Escape') {
            var m = document.getElementById('ci4-cookie-prefs-modal');
            if (m && !m.classList.contains('hidden')) {
                window.closeCi4CookiePrefsModal();
            }
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        var b = document.getElementById('ci4-cookie-banner');
        if (b) {
            var current = window.getCi4CookieConsent();
            if (!current.decided) {
                b.classList.remove('hidden');
            }
        }
    });
})();
</script>
HTML;

        return $html;
    }
}
