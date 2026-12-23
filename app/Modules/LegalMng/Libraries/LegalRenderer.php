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
     * Safely resolves the active UI locale (`'tr'` | `'en'`) across CLI and Web contexts
     * while respecting `Site.defaultLanguage`, `Site.allowLanguageSwitch`, `Site.supportedLanguages`,
     * and avoiding starting an anonymous PHP session on cookieless guest requests.
     *
     * @param string|null $locale Optional explicit locale override
     *
     * @return string Normalized lowercase locale code
     */
    public static function resolveLocale(?string $locale = null): string
    {
        $defaultLang = 'tr';
        $allowSwitch = true;
        $supported   = ['tr', 'en'];

        try {
            if (function_exists('setting')) {
                $cfgDefault = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr')));
                if ($cfgDefault !== '') {
                    $defaultLang = $cfgDefault;
                }
                $cfgAllow = setting('Site.allowLanguageSwitch');
                if ($cfgAllow !== null) {
                    $allowSwitch = (bool) $cfgAllow;
                }
                $cfgSupported = setting('Site.supportedLanguages');
                if (is_array($cfgSupported) && $cfgSupported !== []) {
                    $supported = array_values(array_map(
                        static fn (mixed $item): string => strtolower(trim((string) $item)),
                        $cfgSupported
                    ));
                }
            }
        } catch (\Throwable $e) {
            $defaultLang = 'tr';
        }

        if ($locale !== null && trim($locale) !== '') {
            $explicit = strtolower(trim($locale));

            return in_array($explicit, $supported, true) ? $explicit : $defaultLang;
        }

        if (function_exists('is_cli') && is_cli()) {
            return $defaultLang;
        }

        if (! $allowSwitch) {
            return $defaultLang;
        }

        try {
            $req         = service('request');
            $cookieLang  = method_exists($req, 'getCookie') ? $req->getCookie('language') : null;
            $sessionLang = null;

            $sessionCookie = function_exists('config') ? (string) (config('Session')->cookieName ?: 'ci_session') : 'ci_session';
            $hasSession    = session_status() === PHP_SESSION_ACTIVE
                || ($sessionCookie !== '' && method_exists($req, 'getCookie') && $req->getCookie($sessionCookie) !== null);
            if ($hasSession) {
                $sessionLang = session()->get('lang') ?? session()->get('language');
            }

            $resolved = strtolower(trim((string) ($sessionLang ?? ($cookieLang ?? $defaultLang))));

            return in_array($resolved, $supported, true) ? $resolved : $defaultLang;
        } catch (\Throwable $e) {
            return $defaultLang;
        }
    }

    /**
     * Renders the in-page HTML and JS for the 3-button cookie consent banner (`#ci4-cookie-banner`)
     * and the 4-category granular Cookie Preferences modal (`#ci4-cookie-prefs-modal`).
     *
     * @param list<array<string, mixed>> $pages                   Active legal pages
     * @param bool                       $showCookieBanner        Whether to render the bottom cookie banner
     * @param string                     $locale                  Active locale (`'tr'` | `'en'`)
     * @param bool                       $withConsentCheckboxSync Unused (kept for signature compatibility)
     *
     * @return string Rendered HTML and JavaScript snippet
     */
    public static function renderModalAndCookieBarHtml(array $pages = [], bool $showCookieBanner = true, string $locale = 'tr', bool $withConsentCheckboxSync = false): string
    {
        return LegalCookieBannerLibrary::renderModalAndCookieBarHtml($pages, $showCookieBanner, $locale);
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
            $loc           = in_array($locale, ['tr', 'en', 'de'], true) ? $locale : 'tr';
            $siteTitle     = (string) ($payload['siteTitle'] ?? '');
            $registerPages = ! empty($policies['requireRegisterConsent'])
                ? $model->getRegisterConsentPages($locale, $siteTitle)
                : [];

            if ($registerPages === [] && ! $showMarketing) {
                return;
            }

            $oldTermsChecked     = '';
            $oldMarketingChecked = '';
            try {
                $sessCookie = function_exists('config') ? (string) (config('Session')->cookieName ?: 'ci_session') : 'ci_session';
                $reqObj     = service('request');
                $hasSession = session_status() === PHP_SESSION_ACTIVE
                    || ($sessCookie !== '' && method_exists($reqObj, 'getCookie') && $reqObj->getCookie($sessCookie) !== null);
                if ($hasSession && function_exists('old')) {
                    $oldTermsChecked     = old('accept_legal_terms') === '1' ? ' checked' : '';
                    $oldMarketingChecked = old('accept_marketing_etk') === '1' ? ' checked' : '';
                }
            } catch (\Throwable $e) {
                $oldTermsChecked     = '';
                $oldMarketingChecked = '';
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
                        required{$oldTermsChecked}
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
                        value="1"{$oldMarketingChecked}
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
            $loc         = in_array($locale, ['tr', 'en', 'de'], true) ? $locale : 'tr';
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
            $loc         = in_array($locale, ['tr', 'en', 'de'], true) ? $locale : 'tr';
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
            $model           = new LegalPageModel();
            $policies        = $model->getPolicySettings();
            $showPanelFooter = ! empty($policies['showPanelFooter']);
            $showBanner      = ! empty($policies['showCookieBanner']);
            $locale          = self::resolveLocale((string) ($payload['activeLang'] ?? ''));
            $siteTitle       = (string) ($payload['siteTitle'] ?? '');
            $pages           = $model->getLightweightLinks($locale, $siteTitle);
            $footerPages     = array_values(array_filter($pages, static fn (array $p): bool => $p['showInFooter']));

            $payload['footerLinks']      = $showPanelFooter ? $footerPages : [];
            $payload['cookiePolicyUrl']  = LegalCookieBannerLibrary::resolveCookiePolicyUrl($pages);
            $payload['showCookieBanner'] = $showBanner;
            $payload['modalHtml']        = ($payload['footerLinks'] !== [] || $showBanner)
                ? LegalCookieBannerLibrary::renderModalAndCookieBarHtml($pages, $showBanner, $locale)
                : '';
        } catch (\Throwable $e) {
            log_message('error', '[LegalRenderer] Failed populating layout head state: ' . $e->getMessage());
        }
    }
}
