<?php

declare(strict_types=1);

namespace Modules\LegalMng\Libraries;

use Modules\LegalMng\Models\LegalPageModel;
use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * LegalRenderer (Zero-Hook KVKK/GDPR Legal Link, Cookie Consent & Footer Injector Library)
 *
 * Uses Official CodeIgniter 4 Events (`extending/events.html`) to:
 * 1. Inject dynamic `show_in_register = 1` privacy notices, mandatory acceptance checkbox,
 *    and optional marketing consent into `/register` via `auth.register_form`.
 * 2. Append footer legal links, "Cookie Preferences" trigger, preferences modal, and
 *    3-button cookie consent banner into auth footers via `auth.footer`.
 * 3. Inject legal footer links, cookie preferences modal, and 3-button cookie consent
 *    banner into active landing page templates via `landing.rendered`.
 * 4. Populate footer legal links and cookie banner configuration for admin panel layouts
 *    (`layout/tailwind.php` & `AdminLayout.vue`) via `layout.head_state`.
 */
final class LegalRenderer
{
    /**
     * Checks whether the `LegalMng` module folder is enabled.
     *
     * @return bool True when `LegalMng` is active
     */
    public static function isEnabled(): bool
    {
        if (! class_exists(ModuleManager::class)) {
            return false;
        }

        return ModuleManager::isModuleFolderEnabled('LegalMng');
    }

    /**
     * Safely resolves the active locale (`'tr'` | `'en'`) across CLI and Web contexts.
     *
     * @param string|null $locale Optional explicit locale override
     *
     * @return string Normalized lowercase locale code
     */
    public static function resolveLocale(?string $locale = null): string
    {
        if ($locale !== null && $locale !== '') {
            return strtolower($locale);
        }

        if (function_exists('is_cli') && is_cli()) {
            return 'tr';
        }

        try {
            $req        = service('request');
            $cookieLang = method_exists($req, 'getCookie') ? $req->getCookie('language') : null;
            $loc        = session()->get('language') ?? ($cookieLang ?? 'tr');

            return strtolower((string) $loc);
        } catch (\Throwable $e) {
            return 'tr';
        }
    }

    /**
     * Renders the in-page HTML and JS for the 3-button cookie consent banner (`#ci4-cookie-banner`)
     * and the 4-category granular Cookie Preferences modal (`#ci4-cookie-prefs-modal`).
     *
     * @param list<array{id: int, slug: string, title: string, showInFooter: bool, showInRegister: bool, url: string}> $pages
     * @param bool                                                                                                        $showCookieBanner        Whether to render the bottom cookie banner
     * @param string                                                                                                      $locale                  Active locale (`'tr'` | `'en'`)
     * @param bool                                                                                                        $withConsentCheckboxSync Unused (kept for signature compatibility)
     *
     * @return string Rendered HTML and JavaScript snippet
     */
    public static function renderModalAndCookieBarHtml(array $pages = [], bool $showCookieBanner = true, string $locale = 'tr', bool $withConsentCheckboxSync = false): string
    {
        if ($pages === [] && ! $showCookieBanner) {
            return '';
        }

        $loc               = strtolower($locale) === 'en' ? 'en' : 'tr';
        $cookieTitle       = esc(lang('LegalMng.cookie_banner_title', [], $loc));
        $cookieText        = esc(lang('LegalMng.cookie_banner_text', [], $loc));
        $btnAcceptAll      = esc(lang('LegalMng.cookie_btn_accept_all', [], $loc));
        $btnRejectAll      = esc(lang('LegalMng.cookie_btn_reject_all', [], $loc));
        $btnManagePrefs    = esc(lang('LegalMng.cookie_btn_manage', [], $loc));
        $btnSavePrefs      = esc(lang('LegalMng.cookie_btn_save', [], $loc));
        $cookiePolicyLn    = esc(lang('LegalMng.cookie_policy_link', [], $loc));
        $privacyUrl        = esc(site_url('legal/privacy'), 'attr');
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
<div id="ci4-cookie-prefs-modal" onclick="if (event.target === this) window.closeCi4CookiePrefsModal()" class="hidden modal-backdrop">
    <div class="modal-card w-full max-w-xl p-0 overflow-hidden flex flex-col max-h-[88vh]">
        <div class="px-6 py-4 border-b border-ld flex items-center justify-between gap-3 bg-lightgray/70 dark:bg-darkgray/50">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-lightprimary text-primary flex items-center justify-center shrink-0">
                    <i class="pi pi-sliders-h text-sm"></i>
                </span>
                <div>
                    <h3 class="text-sm sm:text-base font-bold text-ld">{$cookieTitle}</h3>
                    <a href="{$privacyUrl}" class="text-xs font-semibold text-primary hover:text-primaryemphasis hover:underline">
                        {$cookiePolicyLn}
                    </a>
                </div>
            </div>
            <button type="button" onclick="window.closeCi4CookiePrefsModal()" class="p-1.5 rounded-lg text-muted hover:text-ld cursor-pointer">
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
            <button type="button" onclick="window.saveCi4CookieConsent('reject')" class="btn-outline px-3.5 py-2 text-xs font-semibold cursor-pointer">
                {$btnRejectAll}
            </button>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" onclick="window.saveCi4CookieConsent('custom')" class="btn-light-primary px-4 py-2 text-xs font-bold cursor-pointer">
                    {$btnSavePrefs}
                </button>
                <button type="button" onclick="window.saveCi4CookieConsent('all')" class="btn px-4 py-2 text-xs font-bold cursor-pointer">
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
                    <a href="{$privacyUrl}" class="text-xs font-semibold text-primary hover:underline">
                        {$cookiePolicyLn}
                    </a>
                </div>
                <p class="text-xs text-darklink leading-relaxed">{$cookieText}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1">
            <button type="button" onclick="window.openCi4CookiePrefsModal()" class="w-full px-3 py-2 rounded-xl border border-ld bg-darkgray text-darklink hover:text-white text-xs font-semibold transition cursor-pointer text-center">
                {$btnManagePrefs}
            </button>
            <button type="button" onclick="window.saveCi4CookieConsent('reject')" class="w-full px-3 py-2 rounded-xl border border-ld bg-darkgray text-white text-xs font-bold transition cursor-pointer text-center">
                {$btnRejectAll}
            </button>
            <button type="button" onclick="window.saveCi4CookieConsent('all')" class="btn w-full px-3 py-2 text-xs font-bold text-center cursor-pointer">
                {$btnAcceptAll}
            </button>
        </div>
    </div>
</div>
HTML;
        }

        $html .= <<<HTML
<script>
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

    /**
     * Injects dynamic `show_in_register = 1` privacy notices, mandatory terms acceptance checkbox,
     * and optional marketing opt-in into `/register` via `auth.register_form`.
     *
     * @param \ArrayObject<string, mixed> $payload Event payload containing `html`, `activeLang`, and `siteTitle`
     *
     * @return void
     */
    public static function injectIntoRegisterForm(\ArrayObject $payload): void
    {
        if (! self::isEnabled()) {
            return;
        }

        try {
            $model         = new LegalPageModel();
            $policies      = $model->getPolicySettings();
            $showMarketing = ! empty($policies['showMarketingConsent']);
            $locale        = self::resolveLocale((string) ($payload['activeLang'] ?? ''));
            $loc           = $locale === 'en' ? 'en' : 'tr';
            $siteTitle     = (string) ($payload['siteTitle'] ?? '');
            $registerPages = ! empty($policies['requireRegisterConsent'])
                ? $model->getRegisterConsentPages($locale, $siteTitle)
                : [];

            if ($registerPages === [] && ! $showMarketing) {
                return;
            }

            $noticeHtml = '';
            $termsHtml  = '';

            if ($registerPages !== []) {
                $kvkkPage       = null;
                $agreementPages = [];
                foreach ($registerPages as $rp) {
                    if (strtolower((string) ($rp['slug'] ?? '')) === 'kvkk') {
                        $kvkkPage = $rp;
                    } else {
                        $agreementPages[] = $rp;
                    }
                }

                if ($kvkkPage !== null) {
                    $kvkkPrefix = esc(lang('LegalMng.reg_kvkk_prefix', [], $loc));
                    $kvkkSuffix = esc(lang('LegalMng.reg_kvkk_suffix', [], $loc));
                    $kvkkUrl    = esc(site_url('legal/' . $kvkkPage['slug']), 'attr');
                    $kvkkTitle  = esc($kvkkPage['title']);
                    $noticeHtml = <<<HTML

                <div class="p-3 rounded-md bg-lightgray dark:bg-darkgray/30 border border-ld text-xs text-muted leading-relaxed flex items-start gap-2.5">
                    <i class="pi pi-info-circle text-primary text-xs mt-0.5 shrink-0"></i>
                    <div>
                        {$kvkkPrefix}
                        <a href="{$kvkkUrl}" class="font-bold text-primary hover:underline">{$kvkkTitle}</a>
                        {$kvkkSuffix}
                    </div>
                </div>
HTML;
                }

                $linkPages    = $agreementPages !== [] ? $agreementPages : [$kvkkPage];
                $linkAnchors  = [];
                foreach ($linkPages as $lp) {
                    if (! is_array($lp)) {
                        continue;
                    }
                    $anchorUrl     = esc(site_url('legal/' . $lp['slug']), 'attr');
                    $anchorTitle   = esc($lp['title']);
                    $linkAnchors[] = "<a href=\"{$anchorUrl}\" class=\"font-bold text-primary hover:underline\">{$anchorTitle}</a>";
                }

                $andWord        = esc(lang('LegalMng.reg_and_word', [], $loc));
                $joinedLinks    = self::joinAnchorList($linkAnchors, $andWord);
                $consentSuffix  = esc(lang('LegalMng.reg_consent_label', [], $loc));
                $termsHtml      = <<<HTML

                <label for="accept_legal_terms" class="flex items-start gap-2.5 p-3 rounded-md border border-ld bg-white dark:bg-dark hover:border-primary/60 transition cursor-pointer">
                    <input
                        type="checkbox"
                        id="accept_legal_terms"
                        name="accept_legal_terms"
                        value="1"
                        required
                        class="form-check-input mt-0.5 shrink-0"
                    >
                    <span class="text-xs text-ld leading-snug">
                        {$joinedLinks}
                        {$consentSuffix} <span class="text-error font-bold">*</span>
                    </span>
                </label>
HTML;
            }

            $marketingHtml = '';
            if ($showMarketing) {
                $marketingLabel = esc(lang('LegalMng.reg_marketing_label', [], $loc));
                $marketingHtml  = <<<HTML

                <label for="accept_marketing_etk" class="flex items-start gap-2.5 p-3 rounded-md border border-ld bg-white dark:bg-dark hover:border-primary/60 transition cursor-pointer">
                    <input
                        type="checkbox"
                        id="accept_marketing_etk"
                        name="accept_marketing_etk"
                        value="1"
                        class="form-check-input mt-0.5 shrink-0"
                    >
                    <span class="text-xs text-muted leading-snug">
                        {$marketingLabel}
                    </span>
                </label>
HTML;
            }

            $boxHtml = "\n            <!-- KVKK / GDPR Privacy Notice & Terms Acceptance -->\n            <div class=\"pt-2 space-y-2.5\">{$noticeHtml}{$termsHtml}{$marketingHtml}\n            </div>";

            $payload['html'] = ((string) ($payload['html'] ?? '')) . $boxHtml;
        } catch (\Throwable $e) {
            log_message('error', '[LegalRenderer] Failed injecting register consent box: ' . $e->getMessage());
        }
    }

    /**
     * Joins localized legal document anchors grammatically with commas and a final conjunction.
     *
     * @param list<string> $anchors Escaped anchor HTML snippets
     * @param string       $andWord Escaped conjunction (`ve` / `and`)
     *
     * @return string
     */
    private static function joinAnchorList(array $anchors, string $andWord): string
    {
        $count = count($anchors);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $anchors[0];
        }
        if ($count === 2) {
            return $anchors[0] . ' ' . $andWord . ' ' . $anchors[1];
        }

        $last  = array_pop($anchors);
        $front = implode(', ', $anchors);

        return $front . ' ' . $andWord . ' ' . $last;
    }

    /**
     * Appends footer legal links, cookie preferences button, and cookie banner to `auth/layout.php` via `auth.footer`.
     *
     * @param \ArrayObject<string, mixed> $payload Event payload containing `html`, `activeLang`, and `siteTitle`
     *
     * @return void
     */
    public static function injectIntoAuthFooter(\ArrayObject $payload): void
    {
        if (! self::isEnabled()) {
            return;
        }

        try {
            $model       = new LegalPageModel();
            $policies    = $model->getPolicySettings();
            $locale      = self::resolveLocale((string) ($payload['activeLang'] ?? ''));
            $loc         = $locale === 'en' ? 'en' : 'tr';
            $siteTitle   = (string) ($payload['siteTitle'] ?? '');
            $pages       = $model->getLightweightLinks($locale, $siteTitle);
            $footerPages = array_values(array_filter($pages, static fn (array $p): bool => $p['showInFooter']));

            if ($footerPages === [] && empty($policies['showCookieBanner'])) {
                return;
            }

            $links = [];
            foreach ($footerPages as $fp) {
                $title   = esc($fp['title']);
                $url     = esc(site_url('legal/' . $fp['slug']), 'attr');
                $links[] = "<a href=\"{$url}\" class=\"hover:text-primary font-medium transition-colors\">{$title}</a>";
            }

            $cookiePrefsLabel = esc(lang('LegalMng.cookie_footer_link', [], $loc));
            $links[]          = "<button type=\"button\" onclick=\"return window.openCi4CookiePrefsModal()\" class=\"hover:text-primary font-medium transition-colors cursor-pointer\">{$cookiePrefsLabel}</button>";

            $linksBar = '<div class="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-xs text-muted">'
                . implode('<span class="text-ld opacity-50">·</span>', $links)
                . '</div>';

            $modalHtml = self::renderModalAndCookieBarHtml($pages, (bool) $policies['showCookieBanner'], $locale, true);

            $payload['html'] = ((string) ($payload['html'] ?? '')) . $linksBar . $modalHtml;
        } catch (\Throwable $e) {
            log_message('error', '[LegalRenderer] Failed injecting auth footer: ' . $e->getMessage());
        }
    }

    /**
     * Injects legal footer links, cookie preferences button, and cookie consent banner
     * into active landing page templates via the `landing.rendered` event.
     *
     * @param \ArrayObject<string, mixed> $payload Event payload containing `html`, `moduleKey`, and `activeLanding`
     *
     * @return void
     */
    public static function injectIntoLandingPayload(\ArrayObject $payload): void
    {
        if (! self::isEnabled()) {
            return;
        }

        $html = (string) ($payload['html'] ?? '');
        if ($html === '') {
            return;
        }

        try {
            $model       = new LegalPageModel();
            $policies    = $model->getPolicySettings();
            $locale      = self::resolveLocale();
            $loc         = $locale === 'en' ? 'en' : 'tr';
            $activeLand  = is_array($payload['activeLanding'] ?? null) ? $payload['activeLanding'] : [];
            $siteTitle   = (string) ($activeLand['siteTitle'] ?? '');
            $pages       = $model->getLightweightLinks($locale, $siteTitle);
            $footerPages = array_values(array_filter($pages, static fn (array $p): bool => $p['showInFooter']));

            if ($footerPages === [] && empty($policies['showCookieBanner'])) {
                return;
            }

            if ($footerPages !== []) {
                $links = [];
                foreach ($footerPages as $fp) {
                    $title   = esc($fp['title']);
                    $url     = esc(site_url('legal/' . $fp['slug']), 'attr');
                    $links[] = "<a href=\"{$url}\" class=\"hover:text-primary font-medium transition-colors\">{$title}</a>";
                }

                $cookiePrefsLabel = esc(lang('LegalMng.cookie_footer_link', [], $loc));
                $links[]          = "<button type=\"button\" onclick=\"return window.openCi4CookiePrefsModal()\" class=\"hover:text-primary font-medium transition-colors cursor-pointer\">{$cookiePrefsLabel}</button>";

                $legalFooterStrip = "\n        <div class=\"max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 mt-4 border-t border-ld flex flex-wrap items-center justify-center gap-x-4 gap-y-1.5 text-xs text-muted\">\n            "
                    . implode("\n            <span class=\" opacity-40\">·</span>\n            ", $links)
                    . "\n        </div>\n    ";

                if (stripos($html, '</footer>') !== false) {
                    $html = preg_replace('/<\/footer>/i', $legalFooterStrip . '</footer>', $html, 1) ?? $html;
                }
            }

            $modalAndCookieHtml = self::renderModalAndCookieBarHtml($pages, (bool) $policies['showCookieBanner'], $locale, false);
            if (stripos($html, '</body>') !== false) {
                $html = preg_replace('/(?=<\/body>)/i', $modalAndCookieHtml . "\n", $html, 1) ?? $html;
            } else {
                $html .= "\n" . $modalAndCookieHtml;
            }

            $payload['html'] = $html;
        } catch (\Throwable $e) {
            log_message('error', '[LegalRenderer] Failed injecting landing footer: ' . $e->getMessage());
        }
    }

    /**
     * Populates footer legal links and cookie preferences modal HTML for admin layouts (`layout.head_state`).
     *
     * @param \ArrayObject<string, mixed> $payload Event payload containing `activeLang` and `siteTitle`
     *
     * @return void
     */
    public static function populateLayoutHeadState(\ArrayObject $payload): void
    {
        if (! self::isEnabled()) {
            return;
        }

        try {
            $model    = new LegalPageModel();
            $policies = $model->getPolicySettings();
            if (! $policies['showPanelFooter']) {
                return;
            }

            $locale      = self::resolveLocale((string) ($payload['activeLang'] ?? ''));
            $siteTitle   = (string) ($payload['siteTitle'] ?? '');
            $pages       = $model->getLightweightLinks($locale, $siteTitle);
            $footerPages = array_values(array_filter($pages, static fn (array $p): bool => $p['showInFooter']));

            $payload['footerLinks']      = $footerPages;
            $payload['showCookieBanner'] = $policies['showCookieBanner'];
            $payload['modalHtml']        = self::renderModalAndCookieBarHtml($pages, (bool) $policies['showCookieBanner'], $locale, false);
        } catch (\Throwable $e) {
            log_message('error', '[LegalRenderer] Failed populating layout head state: ' . $e->getMessage());
        }
    }
}
