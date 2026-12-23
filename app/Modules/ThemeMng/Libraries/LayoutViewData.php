<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

use ArrayObject;
use CodeIgniter\Events\Events;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Throwable;

/**
 * Prepares shared layout data for `layout/tailwind.php` and its partials
 * (`head_assets`, `header`, `sidebar`, `footer`) so that View templates
 * remain pure presentation files per Official CodeIgniter 4 User Guide (`outgoing/views.html`).
 */
final class LayoutViewData
{
    /**
     * Valid TailwindAdmin color themes.
     *
     * @var list<string>
     */
    public const COLOR_THEMES = [
        'Blue_Theme',
        'Aqua_Theme',
        'Purple_Theme',
        'Green_Theme',
        'Cyan_Theme',
        'Orange_Theme',
    ];

    /**
     * Stores the user's pre-fallback frontend engine during an `X-Hybrid-Html-Fallback: 1` request.
     *
     * @var string|null
     */
    private static ?string $hybridOriginalEngine = null;

    /**
     * Tracks whether the session previously held an explicit `frontend_engine` key before fallback.
     *
     * @var bool|null
     */
    private static ?bool $hybridHadSessionKey = null;

    /**
     * Guards against registering duplicate PHP shutdown restoration callbacks in long-lived workers.
     *
     * @var bool
     */
    private static bool $hybridShutdownRegistered = false;

    /**
     * Activates temporary HTML fallback rendering for a single Vue 3 hybrid-fallback request
     * and guarantees restoration even when an exception skips `post_system`.
     *
     * @return void
     */
    public static function activateHybridFallback(): void
    {
        if (self::$hybridHadSessionKey === null) {
            self::$hybridHadSessionKey  = session()->has('frontend_engine');
            self::$hybridOriginalEngine = self::$hybridHadSessionKey ? (string) session()->get('frontend_engine') : null;
        }

        session()->set('frontend_engine', 'html');

        if (! self::$hybridShutdownRegistered) {
            self::$hybridShutdownRegistered = true;
            register_shutdown_function([self::class, 'restoreHybridFallback']);
        }
    }

    /**
     * Restores the user's original frontend engine after a hybrid HTML fallback request finishes.
     *
     * @return void
     */
    public static function restoreHybridFallback(): void
    {
        if (self::$hybridHadSessionKey === null) {
            return;
        }

        $hadKey                     = self::$hybridHadSessionKey;
        $original                   = self::$hybridOriginalEngine;
        self::$hybridHadSessionKey  = null;
        self::$hybridOriginalEngine = null;

        try {
            if ($hadKey && $original !== null && $original !== '') {
                session()->set('frontend_engine', $original);
            } else {
                session()->remove('frontend_engine');
            }
        } catch (Throwable $e) {
            // Ignore shutdown teardown errors when session storage is already closed
        }
    }

    /**
     * Resolves the active frontend engine (`html` or `vue`) honoring hybrid fallback and Site Settings policies.
     *
     * @param string|null $override Optional explicit engine override
     *
     * @return string
     */
    public static function resolveActiveEngine(?string $override = null): string
    {
        if (self::$hybridHadSessionKey !== null) {
            return 'html';
        }

        $defaultEngine = 'html';
        $allowSwitch   = true;
        $supported     = ['html', 'vue'];
        try {
            $rawDefault    = strtolower(trim((string) (setting('Site.defaultEngine') ?? 'html')));
            $defaultEngine = in_array($rawDefault, ['html', 'vue'], true) ? $rawDefault : 'html';
            $allowSwitch   = (bool) (setting('Site.allowEngineSwitch') ?? true);
            $rawSup        = (array) (setting('Site.supportedEngines') ?? ['html', 'vue']);
            $cleanSup      = array_values(array_unique(array_filter(
                array_map(static fn ($e): string => strtolower(trim((string) $e)), $rawSup),
                static fn (string $e): bool => in_array($e, ['html', 'vue'], true)
            )));
            $supported     = $cleanSup !== [] ? $cleanSup : [$defaultEngine];
            if (! in_array($defaultEngine, $supported, true)) {
                $defaultEngine = $supported[0];
            }
        } catch (Throwable $e) {
            // Preserve safe defaults when Settings storage is unavailable
        }

        if (! $allowSwitch) {
            return $defaultEngine;
        }

        $rawCandidate = '';
        if ($override !== null && trim($override) !== '') {
            $rawCandidate = $override;
        } else {
            try {
                if (is_cli() || session_status() === PHP_SESSION_ACTIVE || (function_exists('auth') && auth()->loggedIn())) {
                    $rawCandidate = (string) (session()->get('frontend_engine') ?? '');
                }
            } catch (Throwable $e) {
                $rawCandidate = '';
            }
        }

        $candidate = strtolower(trim($rawCandidate));

        return in_array($candidate, $supported, true) ? $candidate : $defaultEngine;
    }

    /**
     * Validates a color theme key against the official TailwindAdmin palette whitelist.
     *
     * @param string|null $theme Candidate color theme key
     *
     * @return string Valid color theme key (`Blue_Theme` fallback)
     */
    public static function resolveValidColorTheme(?string $theme): string
    {
        $candidate = trim((string) $theme);

        return in_array($candidate, self::COLOR_THEMES, true) ? $candidate : 'Blue_Theme';
    }

    /**
     * Builds the complete layout view data array for the admin shell (`layout/tailwind.php`).
     *
     * @param string|null $activeLang     Optional active locale override
     * @param string|null $frontendEngine Optional frontend engine override (`html` or `vue`)
     *
     * @return array<string, mixed>
     */
    public static function build(?string $activeLang = null, ?string $frontendEngine = null): array
    {
        $activeLang      = $activeLang !== null && $activeLang !== '' ? $activeLang : self::resolveActiveLanguage();
        $frontendEngine  = self::resolveActiveEngine($frontendEngine);
        $installedMods   = ModuleManager::getInstalledModules();
        $allTranslations = $frontendEngine === 'vue'
            ? ThemeVueTranslationLibrary::buildActiveModuleVueTranslations($activeLang, $installedMods)
            : [];

        $req               = function_exists('service') ? service('request') : null;
        $host              = $req instanceof \CodeIgniter\HTTP\IncomingRequest ? strtolower((string) ($req->getServer('HTTP_HOST') ?? '')) : '';
        $activeLanding     = ModuleManager::resolveActiveLanding($host);
        $activeBrand       = ($activeLanding['key'] ?? 'default') === 'login_only' ? 'default' : ($activeLanding['key'] ?? 'default');
        $brandColor        = (string) ($activeLanding['color'] ?? 'brand');
        $brandIcon         = (string) ($activeLanding['icon'] ?? 'grid');
        $isCoreLanding     = ($activeLanding['moduleKey'] ?? 'core') === 'core';
        $landingSiteTitle  = (string) ($activeLanding['siteTitle'] ?? lang('App.fallback_brand.title'));
        $siteTitle         = $landingSiteTitle;
        if ($isCoreLanding) {
            $configuredTitle = (string) (setting('Site.siteTitle') ?? '');
            if ($configuredTitle !== '') {
                $siteTitle = $configuredTitle;
            }
        }
        $siteFooter = '© ' . date('Y') . ' ' . $siteTitle;
        if ($isCoreLanding) {
            $configuredFooter = (string) (setting('Site.siteFooter') ?? '');
            if ($configuredFooter !== '') {
                $siteFooter = $configuredFooter;
            }
        }
        $siteDefaultTheme  = setting('Site.defaultTheme') ?? 'light';
        $siteColorTheme    = self::resolveValidColorTheme((string) (setting('Site.defaultColorTheme') ?? 'Blue_Theme'));

        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)) {
            $activeHostProfile = \Modules\SettingsMng\Libraries\HostProfileLibrary::resolveProfileForHost($host);
            if ($activeHostProfile !== null) {
                if (! empty($activeHostProfile['siteTitle'])) {
                    $siteTitle  = (string) $activeHostProfile['siteTitle'];
                    $siteFooter = '© ' . date('Y') . ' ' . $siteTitle;
                }
                if (! empty($activeHostProfile['colorTheme'])) {
                    $siteColorTheme = self::resolveValidColorTheme((string) $activeHostProfile['colorTheme']);
                }
            }
        }
        $siteAllowEngineSwitch   = (bool) (setting('Site.allowEngineSwitch') ?? true);
        $siteAllowLanguageSwitch = (bool) (setting('Site.allowLanguageSwitch') ?? true);
        $siteAllowThemeSwitch    = (bool) (setting('Site.allowThemeSwitch') ?? true);
        $defaultSiteLang        = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr'))) ?: 'tr';
        $rawSupportedLanguages  = (array) (setting('Site.supportedLanguages') ?? ['tr', 'en']);
        $siteSupportedLanguages = array_values(array_unique(array_filter(array_map(
            static fn ($c): string => strtolower(trim((string) $c)),
            $rawSupportedLanguages
        ))));
        if ($siteSupportedLanguages === []) {
            $siteSupportedLanguages = [$defaultSiteLang];
        }
        $siteSupportedEngines  = array_values((array) (setting('Site.supportedEngines') ?? ['html', 'vue']));
        $identity              = self::resolveCurrentUserIdentity();
        $currentUsername       = $identity['username'];
        $currentUserGroupTitle = $identity['groupTitle'];

        $userMenuTabs        = [];
        $userMenuTotalUnread = 0;
        try {
            $userMenuTabs = ModuleManager::getUserMenuTabs((int) (auth()->id() ?? 0));
            foreach ($userMenuTabs as $umTab) {
                $userMenuTotalUnread += (int) ($umTab['unreadCount'] ?? 0);
            }
        } catch (Throwable $e) {
            $userMenuTabs        = [];
            $userMenuTotalUnread = 0;
        }

        $dynamicMenuGroups = [];
        $allDefaultLangs   = [
            'tr' => ['code' => 'tr', 'name' => ['tr' => 'Türkçe', 'en' => 'Turkish', 'de' => 'Türkisch'], 'order' => 1, 'status' => 1],
            'en' => ['code' => 'en', 'name' => ['tr' => 'İngilizce', 'en' => 'English', 'de' => 'Englisch'], 'order' => 2, 'status' => 1],
            'de' => ['code' => 'de', 'name' => ['tr' => 'Almanca', 'en' => 'German', 'de' => 'Deutsch'], 'order' => 3, 'status' => 1],
        ];
        $menuLangByCode    = [];
        try {
            $menuModel         = new MenuModel();
            $dynamicMenuGroups = $menuModel->getTreeForUser();
            foreach ($menuModel->getMenuLanguages(true) as $mLang) {
                $mCode = strtolower(trim((string) ($mLang['code'] ?? '')));
                if ($mCode !== '') {
                    $menuLangByCode[$mCode] = $mLang;
                }
            }
        } catch (Throwable $e) {
            $dynamicMenuGroups = [];
        }

        // Filter header switcher languages strictly by Admin Site Settings (`Site.supportedLanguages`)
        $menuLanguages = [];
        foreach ($siteSupportedLanguages as $idx => $sCode) {
            if (isset($menuLangByCode[$sCode])) {
                $entry = $menuLangByCode[$sCode];
            } elseif (isset($allDefaultLangs[$sCode])) {
                $entry = $allDefaultLangs[$sCode];
            } else {
                $entry = [
                    'code'   => $sCode,
                    'name'   => ['tr' => strtoupper($sCode), 'en' => strtoupper($sCode)],
                    'order'  => $idx + 1,
                    'status' => 1,
                ];
            }
            $entry['flagSvg'] = LangFlagSvgLibrary::getSvg($sCode);
            $menuLanguages[]  = $entry;
        }

        $layoutHeadPayload = new ArrayObject([
            'footerLinks'         => [],
            'cookiePolicyUrl'     => '',
            'modalHtml'           => '',
            'showCookieBanner'    => false,
            'bannerAnnouncements' => [],
            'siteTitle'           => $siteTitle,
            'activeLang'          => $activeLang,
        ]);
        try {
            Events::trigger('layout.head_state', $layoutHeadPayload);
        } catch (Throwable $e) {
        }
        $legalFooterLinks    = is_array($layoutHeadPayload['footerLinks']) ? $layoutHeadPayload['footerLinks'] : [];
        $cookiePolicyUrl     = (string) ($layoutHeadPayload['cookiePolicyUrl'] ?? '');
        $legalModalHtml      = (string) ($layoutHeadPayload['modalHtml'] ?? '');
        $showCookieBanner    = (bool) ($layoutHeadPayload['showCookieBanner'] ?? false);
        $bannerAnnouncements = is_array($layoutHeadPayload['bannerAnnouncements'] ?? null) ? $layoutHeadPayload['bannerAnnouncements'] : [];

        $currentUri      = trim(uri_string(), '/');
        $bestMatchedPath = self::resolveBestMatchingMenuPath($dynamicMenuGroups, $currentUri);
        $isPathActive    = static fn ($path): bool => self::isMenuPathActive($currentUri, (string) $path, $bestMatchedPath);
        $activeGroupIdx  = self::resolveActiveMenuGroupIndex($dynamicMenuGroups, $currentUri, $bestMatchedPath);

        $hdrTheme = SidebarThemeLibrary::getHeaderBrandTheme($brandColor);

        return [
            'frontendEngine'          => $frontendEngine,
            'activeLang'              => $activeLang,
            'activeLangFlagSvg'       => LangFlagSvgLibrary::getSvg((string) $activeLang),
            'allTranslations'         => $allTranslations,
            'activeLanding'           => $activeLanding,
            'activeBrand'             => $activeBrand,
            'brandColor'              => $brandColor,
            'brandIcon'               => $brandIcon,
            'brandIconClass'          => ModuleManager::normalizeIconClass($brandIcon),
            'faviconDataUri'          => BrandFaviconSvgLibrary::buildDataUri($activeLanding, $siteColorTheme, $siteTitle),
            'siteTitle'               => $siteTitle,
            'siteFooter'              => $siteFooter,
            'siteDefaultTheme'        => $siteDefaultTheme,
            'siteColorTheme'          => $siteColorTheme,
            'siteAllowEngineSwitch'   => $siteAllowEngineSwitch,
            'siteAllowLanguageSwitch' => $siteAllowLanguageSwitch,
            'siteAllowThemeSwitch'    => $siteAllowThemeSwitch,
            'siteDefaultLanguage'     => $defaultSiteLang,
            'siteSupportedLanguages'  => $siteSupportedLanguages,
            'siteSupportedEngines'    => $siteSupportedEngines,
            'currentUsername'         => $currentUsername,
            'currentUserGroupTitle'   => $currentUserGroupTitle,
            'userMenuTabs'            => $userMenuTabs,
            'userMenuTotalUnread'     => $userMenuTotalUnread,
            'dynamicMenuGroups'       => $dynamicMenuGroups,
            'menuLanguages'           => $menuLanguages,
            'legalFooterLinks'        => $legalFooterLinks,
            'cookiePolicyUrl'         => $cookiePolicyUrl,
            'legalModalHtml'          => $legalModalHtml,
            'showCookieBanner'        => $showCookieBanner,
            'bannerAnnouncements'     => $bannerAnnouncements,
            'isPathActive'            => $isPathActive,
            'activeGroupIdx'          => $activeGroupIdx,
            'mapToPrimeIcon'          => [SidebarThemeLibrary::class, 'mapToPrimeIcon'],
            'getGroupBtnClass'        => [SidebarThemeLibrary::class, 'getGroupBtnClass'],
            'getGroupIconClass'       => [SidebarThemeLibrary::class, 'getGroupIconClass'],
            'getSubItemBtnClass'      => [SidebarThemeLibrary::class, 'getSubItemBtnClass'],
            'getSubItemIconClass'     => [SidebarThemeLibrary::class, 'getSubItemIconClass'],
            'hdrTheme'                => $hdrTheme,
            'viteAssets'              => self::resolveViteAssets(),
        ];
    }

    /**
     * Resolves the authenticated user's display username and localized primary group label.
     *
     * @return array{username: string, groupTitle: string}
     */
    public static function resolveCurrentUserIdentity(): array
    {
        $username   = '';
        $groupTitle = '';

        try {
            if (function_exists('auth') && auth()->loggedIn() && auth()->user() !== null) {
                $username   = (string) (auth()->user()->username ?? lang('App.header.system_admin'));
                $groupTitle = lang('App.header.system_admin');
                $groups     = auth()->user()->getGroups();
                $firstGroup = (string) ($groups[0] ?? 'user');
                $agConfig   = config('AuthGroups');
                $titleKey   = "UserMng.groups.{$firstGroup}.title";
                $translated = lang($titleKey);

                if ($translated !== $titleKey) {
                    $groupTitle = $translated;
                } elseif (! empty($agConfig->groups[$firstGroup]['title'])) {
                    $groupTitle = (string) $agConfig->groups[$firstGroup]['title'];
                } else {
                    $groupTitle = ucfirst($firstGroup);
                }
            }
        } catch (Throwable $e) {
            // Preserve default fallback labels when auth or config services are unavailable
        }

        return [
            'username'   => (string) $username,
            'groupTitle' => $groupTitle,
        ];
    }

    /**
     * Resolves compiled Vite CSS & JS bundle paths from `public/dist/.vite/manifest.json`
     * so View files never perform raw filesystem reads (`file_get_contents`).
     *
     * @return array{hasCss: bool, css: list<string>, js: string}
     */
    public static function resolveViteAssets(): array
    {
        $css    = [];
        $js     = 'assets/index-CyxgTleD.js';
        $mPath  = FCPATH . 'dist/.vite/manifest.json';
        if (is_file($mPath)) {
            $manifest = json_decode((string) file_get_contents($mPath), true);
            if (! empty($manifest['index.html']['css']) && is_array($manifest['index.html']['css'])) {
                foreach ($manifest['index.html']['css'] as $cssFile) {
                    $css[] = (string) $cssFile;
                }
            }
            if (! empty($manifest['index.html']['file'])) {
                $js = (string) $manifest['index.html']['file'];
            }
        }

        return [
            'hasCss' => $css !== [],
            'css'    => $css,
            'js'     => $js,
        ];
    }

    /**
     * Resolves the active language from session, request cookie, or site settings
     * while enforcing the configured switch policy and supported language whitelist.
     *
     * @return string
     */
    public static function resolveActiveLanguage(): string
    {
        $default     = 'tr';
        $allowSwitch = true;
        $supported   = ['tr', 'en'];

        try {
            $rawDef = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr')));
            if (preg_match('/^[a-z]{2,5}$/', $rawDef)) {
                $default = $rawDef;
            }
            $allowSwitch = (bool) (setting('Site.allowLanguageSwitch') ?? true);
            $rawSup      = (array) (setting('Site.supportedLanguages') ?? [$default, 'en']);
            $cleanSup    = array_values(array_unique(array_filter(
                array_map(static fn ($c): string => strtolower(trim((string) $c)), $rawSup),
                static fn (string $c): bool => (bool) preg_match('/^[a-z]{2,5}$/', $c)
            )));
            $supported = $cleanSup !== [] ? $cleanSup : [$default];
        } catch (Throwable $e) {
            // Preserve safe defaults when Settings service is unavailable
        }

        $lang = $default;
        if ($allowSwitch) {
            $cookieLang     = '';
            $sessionLang    = '';
            $canReadSession = session_status() === PHP_SESSION_ACTIVE;

            try {
                helper('cookie');
                $cookieLang = (string) (get_cookie('language') ?? '');
                if (! $canReadSession && ! headers_sent() && function_exists('service')) {
                    $req = service('request');
                    if ($req instanceof \CodeIgniter\HTTP\IncomingRequest) {
                        $sessionCookieName = (string) (config('Session')->cookieName ?? 'ci_session');
                        if ($sessionCookieName !== '' && $req->getCookie($sessionCookieName) !== null) {
                            $canReadSession = true;
                        }
                    }
                }
                if ($canReadSession) {
                    $sessionLang = (string) (session()->get('language') ?? (session()->get('lang') ?? ''));
                }
            } catch (Throwable $e) {
                $sessionLang = '';
            }

            $candidateRaw = $sessionLang !== '' ? $sessionLang : $cookieLang;
            $candidate    = strtolower(trim($candidateRaw));
            if (preg_match('/^[a-z]{2,5}$/', $candidate) && in_array($candidate, $supported, true)) {
                $lang = $candidate;
            }
        }

        if (function_exists('service')) {
            try {
                $request = service('request');
                if ($request instanceof \CodeIgniter\HTTP\IncomingRequest) {
                    $validLocales = array_values(array_unique(array_merge(['en', 'tr'], $supported)));
                    $request->setValidLocales($validLocales)->setLocale($lang);
                }
                service('language')->setLocale($lang);
            } catch (Throwable $e) {
                // Keep resolved locale string even if request or language service fails during error rendering
            }
        }

        return $lang;
    }

    /**
     * Resolves all shared context variables for public, landing, auth, logo, and maintenance views
     * so that View templates remain 100% free of `service('request')` and Model queries (`outgoing/views.html`).
     *
     * @param string|null $explicitLogoHref Optional explicit logo URL override
     * @param string|null $overrideTheme    Optional route-level landing theme override
     *
     * @return array<string, mixed>
     */
    public static function resolvePublicContext(?string $explicitLogoHref = null, ?string $overrideTheme = null): array
    {
        return PublicLayoutContextLibrary::resolvePublicContext($explicitLogoHref, $overrideTheme);
    }

    /**
     * Official CI4 View Cell renderer for extra registration form sections (`auth.register_form`).
     *
     * @param array<string, mixed> $params Optional view cell parameters (`siteTitle`)
     *
     * @return string
     */
    public function renderRegisterExtra(array $params = []): string
    {
        return PublicLayoutContextLibrary::renderRegisterExtra($params);
    }

    /**
     * Checks whether a sidebar route path matches the current normalized request URI.
     *
     * Determines whether a sidebar menu item path is active for the current URI using
     * exact match or longest-prefix matching across the rendered menu tree.
     *
     * @param string      $currentUri      Normalized current URI without leading/trailing slashes
     * @param string      $menuPath        Candidate menu item path
     * @param string|null $bestMatchedPath Optional pre-computed longest matching menu path
     *
     * @return bool
     */
    public static function isMenuPathActive(string $currentUri, string $menuPath, ?string $bestMatchedPath = null): bool
    {
        $cleanPath = trim(ltrim($menuPath, '/'), '/');
        if ($bestMatchedPath !== null) {
            if ($cleanPath === $bestMatchedPath) {
                return true;
            }

            return ($bestMatchedPath === '' && $cleanPath === 'dashboard')
                || ($bestMatchedPath === 'dashboard' && $cleanPath === '');
        }

        if ($currentUri === $cleanPath
            || ($currentUri === '' && $cleanPath === 'dashboard')
            || ($currentUri === 'dashboard' && $cleanPath === '')
        ) {
            return true;
        }

        return $cleanPath !== '' && str_starts_with($currentUri, $cleanPath . '/');
    }

    /**
     * Resolves the single best (exact or longest segment-prefix) matching menu path
     * from the sidebar groups so child routes (`/medlax/sessions`, `/medlax/licenses`)
     * keep their parent module menu item active without separate sidebar entries.
     *
     * @param list<array<string, mixed>> $groups     Normalized sidebar menu groups
     * @param string                     $currentUri Normalized current URI
     *
     * @return string|null Best matching normalized menu path, or `null` when none match
     */
    public static function resolveBestMatchingMenuPath(array $groups, string $currentUri): ?string
    {
        $candidates = [];
        foreach ($groups as $group) {
            if (! empty($group['items']) && is_array($group['items'])) {
                foreach ($group['items'] as $item) {
                    $p = trim(ltrim((string) ($item['path'] ?? ''), '/'), '/');
                    if ($p !== '' && $p !== '#') {
                        $candidates[] = $p;
                    }
                }
            } elseif (! empty($group['route_path'])) {
                $p = trim(ltrim((string) $group['route_path'], '/'), '/');
                if ($p !== '' && $p !== '#') {
                    $candidates[] = $p;
                }
            }
        }

        $best = null;
        foreach ($candidates as $cand) {
            if ($currentUri === $cand
                || ($currentUri === '' && $cand === 'dashboard')
                || ($currentUri === 'dashboard' && $cand === '')
            ) {
                return $cand;
            }
            if (str_starts_with($currentUri, $cand . '/')) {
                if ($best === null || strlen($cand) > strlen($best)) {
                    $best = $cand;
                }
            }
        }

        return $best;
    }

    /**
     * Simple CI4 View Cell returning `'1'` when Google OAuth is configured and ready for Auth views.
     *
     * @return string `'1'` when configured, empty string otherwise
     */
    public static function renderGoogleOAuthReady(): string
    {
        try {
            if (! class_exists(\Modules\Profile\Libraries\GoogleOAuthLibrary::class)) {
                return '';
            }

            return (new \Modules\Profile\Libraries\GoogleOAuthLibrary())->isConfigured() ? '1' : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * Finds the array index of the sidebar group containing the active route.
     *
     * @param list<array<string, mixed>> $groups          Normalized sidebar menu groups
     * @param string                     $currentUri      Normalized current URI
     * @param string|null                $bestMatchedPath Optional pre-computed longest matching menu path
     *
     * @return int Zero-based active group index, or `-1` when no item matches
     */
    protected static function resolveActiveMenuGroupIndex(array $groups, string $currentUri, ?string $bestMatchedPath = null): int
    {
        foreach ($groups as $gIndex => $group) {
            if (! empty($group['items'])) {
                foreach ($group['items'] as $item) {
                    if (self::isMenuPathActive($currentUri, (string) ($item['path'] ?? ''), $bestMatchedPath)) {
                        return (int) $gIndex;
                    }
                }
            } elseif (! empty($group['route_path']) && self::isMenuPathActive($currentUri, (string) $group['route_path'], $bestMatchedPath)) {
                return (int) $gIndex;
            }
        }

        return -1;
    }
}
