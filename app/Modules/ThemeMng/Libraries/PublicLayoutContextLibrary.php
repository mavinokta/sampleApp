<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

use ArrayObject;
use CodeIgniter\Events\Events;
use Modules\ModuleMng\Libraries\ModuleManager;
use Throwable;

/**
 * PublicLayoutContextLibrary — ThemeMng Helper for Public, Landing & Auth Layout Payloads.
 *
 * Resolves cached public branding, active landing theme overrides, registration policies,
 * and View Cell hooks (`auth.footer`, `auth.register_form`, `landing.public_context`)
 * without bloating `LayoutViewData`.
 */
final class PublicLayoutContextLibrary
{
    /**
     * Request-local cache for resolved public context payloads.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $publicContextCache = [];

    /**
     * Clears the request-local public layout context cache (primarily for CLI test isolation).
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$publicContextCache = [];
        LayoutViewData::clearViteAssetsCache();
    }

    /**
     * Resolves all shared variables needed by public landing, error, legal, and Shield auth views.
     *
     * @param string|null $explicitLogoHref  Optional explicit logo URL override
     * @param string|null $overrideTheme     Optional route-level landing theme override
     * @param bool        $includePageEvents When false, skips `landing.public_context`, `auth.footer`,
     *                                       and `auth.register_form` events for lightweight error/logo/favicon rendering
     *
     * @return array<string, mixed>
     */
    public static function resolvePublicContext(?string $explicitLogoHref = null, ?string $overrideTheme = null, bool $includePageEvents = true): array
    {
        $request        = function_exists('service') ? service('request') : null;
        $activeLang     = LayoutViewData::resolveActiveLanguage();
        $host           = $request instanceof \CodeIgniter\HTTP\IncomingRequest
            ? strtolower((string) ($request->getServer('HTTP_HOST') ?? ''))
            : '';
        $uriPath        = '';
        try {
            $uriPath = strtolower(trim(uri_string(), '/'));
        } catch (Throwable $e) {
            $uriPath = '';
        }

        $isPreviewRoute = $overrideTheme !== null
            || $uriPath === 'landing'
            || str_starts_with($uriPath, 'landing/')
            || str_starts_with($uriPath, 'preview-page');
        $rawTheme = $overrideTheme;
        if ($rawTheme === null && str_starts_with($uriPath, 'landing/')) {
            $segment = substr($uriPath, strlen('landing/'));
            if ($segment !== '' && ! str_contains($segment, '/')) {
                $rawTheme = $segment;
            }
        }
        if ($rawTheme === null && $isPreviewRoute && $request instanceof \CodeIgniter\HTTP\IncomingRequest) {
            $rawTheme = $request->getGet('theme');
        }
        $previewTheme = '';
        if (is_string($rawTheme) && trim($rawTheme) !== '') {
            $previewTheme = strtolower(trim($rawTheme));
        }

        $activeHostProfile = null;
        try {
            if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)) {
                $activeHostProfile = \Modules\SettingsMng\Libraries\HostProfileLibrary::resolveProfileForHost($host);
            }
            if ($previewTheme !== '' && $activeHostProfile !== null && class_exists(ModuleManager::class)) {
                $candLanding   = ModuleManager::resolveActiveLanding('', $previewTheme);
                $pinnedLanding = strtolower(trim((string) ($activeHostProfile['landingTheme'] ?? '')));
                $candModKey    = strtolower(trim((string) ($candLanding['moduleKey'] ?? $candLanding['key'] ?? '')));
                $allowPreview  = ($pinnedLanding === '' || $pinnedLanding === $previewTheme)
                    && ($candModKey === '' || $candModKey === 'login_only' || \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost($candModKey, $host));
                if (! $allowPreview) {
                    $previewTheme = '';
                }
            }
        } catch (Throwable $e) {
            $activeHostProfile = null;
        }

        $actorInfo        = self::resolveSafeActor($request);
        $isLoggedIn       = $actorInfo['isLoggedIn'];
        $authActorId      = $actorInfo['actorId'];
        $currentUserEmail = $actorInfo['email'];
        $baseKey          = $host . '|' . $previewTheme . '|' . $activeLang . '|' . $authActorId;
        $fullCacheKey     = $baseKey . '|full';
        $cacheKey         = $baseKey . ($includePageEvents ? '|full' : '|min');

        if (! $includePageEvents && isset(self::$publicContextCache[$fullCacheKey])) {
            $cached = self::$publicContextCache[$fullCacheKey];
            if ($explicitLogoHref !== null) {
                $cached['resolvedHref'] = $explicitLogoHref;
            }

            return $cached;
        }

        if (isset(self::$publicContextCache[$cacheKey])) {
            $cached = self::$publicContextCache[$cacheKey];
            if ($explicitLogoHref !== null) {
                $cached['resolvedHref'] = $explicitLogoHref;
            }

            return $cached;
        }

        $activeLanding = [];
        try {
            if (class_exists(ModuleManager::class)) {
                $activeLanding = $previewTheme !== ''
                    ? ModuleManager::resolveActiveLanding('', $previewTheme)
                    : ModuleManager::resolveActiveLanding($host);
            }
        } catch (Throwable $e) {
            $activeLanding = [];
        }

        $defaultBrandTitle = self::safeLang('App.fallback_brand.title', 'CI4Shield');
        $defaultBrandSlog  = self::safeLang('App.fallback_brand.slogan', '');
        $defaultBrandEmail = self::safeLang('App.fallback_brand.email', 'info@example.com');
        $rightsReserved    = self::safeLang('UserMng.auth_page.all_rights_reserved', 'All rights reserved.');

        $isCoreLanding  = ($activeLanding['moduleKey'] ?? 'core') === 'core';
        $fallbackTitle  = (string) ($activeLanding['siteTitle'] ?? $defaultBrandTitle);
        $fallbackSlog   = (string) ($activeLanding['siteSlogan'] ?? $defaultBrandSlog);
        $siteTitle      = $fallbackTitle;
        $siteSlogan     = $fallbackSlog;
        $baseFooter     = '© ' . date('Y') . ' ' . $siteTitle;
        $siteFooter     = $baseFooter;
        $authBaseFoot   = $baseFooter . '. ' . $rightsReserved;
        $authSiteFooter = $authBaseFoot;
        $fallbackEmail  = ($activeLanding['siteEmail'] ?? '') !== ''
            ? (string) $activeLanding['siteEmail']
            : $defaultBrandEmail;
        $siteEmail                = $fallbackEmail;
        $sitePhone                = '';
        $defTheme                 = 'light';
        $siteColorTheme           = 'Blue_Theme';
        $allowTheme               = true;
        $allowLang                = true;
        $supportedLangs           = ['tr', 'en'];
        $allowReg                 = true;
        $allowGoogleLogin         = false;
        $allowMagicLinkLogins     = false;
        $allowRemembering         = false;
        $magicLinkLifetimeMinutes = 60;

        try {
            if ($previewTheme === '' && $isCoreLanding) {
                $siteTitle      = (string) (setting('Site.siteTitle') ?: $fallbackTitle);
                $siteSlogan     = (string) (setting('Site.siteSlogan') ?: $fallbackSlog);
                $baseFooter     = '© ' . date('Y') . ' ' . $siteTitle;
                $siteFooter     = (string) (setting('Site.siteFooter') ?: $baseFooter);
                $authBaseFoot   = $baseFooter . '. ' . $rightsReserved;
                $authSiteFooter = (string) (setting('Site.siteFooter') ?: $authBaseFoot);
            }
            $configuredSiteEmail = trim((string) (setting('Site.siteEmail') ?? ''));
            if ($configuredSiteEmail !== '') {
                $siteEmail = $configuredSiteEmail;
            } elseif ($isCoreLanding) {
                $siteEmail = $fallbackEmail;
            }
            $sitePhone      = (string) (setting('Site.sitePhone') ?? '');
            $defTheme       = (string) (setting('Site.defaultTheme') ?? 'light');
            $siteColorTheme = LayoutViewData::resolveValidColorTheme((string) (setting('Site.defaultColorTheme') ?? 'Blue_Theme'));

            if ($previewTheme === '' && $activeHostProfile !== null) {
                if (! empty($activeHostProfile['siteTitle'])) {
                    $siteTitle      = (string) $activeHostProfile['siteTitle'];
                    $siteFooter     = '© ' . date('Y') . ' ' . $siteTitle;
                    $authSiteFooter = $siteFooter . '. ' . $rightsReserved;
                }
                if (! empty($activeHostProfile['colorTheme'])) {
                    $siteColorTheme = LayoutViewData::resolveValidColorTheme((string) $activeHostProfile['colorTheme']);
                }
            }
            $allowTheme  = (bool) (setting('Site.allowThemeSwitch') ?? true);
            $allowLang   = (bool) (setting('Site.allowLanguageSwitch') ?? true);
            $rawSupLangs = (array) (setting('Site.supportedLanguages') ?? ['tr', 'en']);
            $cleanSup    = array_values(array_unique(array_filter(
                array_map(static fn ($c): string => strtolower(trim((string) $c)), $rawSupLangs),
                static fn (string $c): bool => (bool) preg_match('/^[a-z]{2,5}$/', $c)
            )));
            $supportedLangs           = $cleanSup !== [] ? $cleanSup : [$activeLang];
            $allowReg                 = (bool) (setting('Site.allowRegistration') ?? setting('Auth.allowRegistration') ?? true);
            $allowGoogleLogin         = (bool) (setting('Site.allowGoogleLogin') ?? setting('Auth.allowGoogleLogin') ?? true);
            $allowMagicLinkLogins     = (bool) (setting('Auth.allowMagicLinkLogins') ?? false);
            $sessionConfig            = (array) (setting('Auth.sessionConfig') ?? []);
            $allowRemembering         = (bool) ($sessionConfig['allowRemembering'] ?? false);
            $magicLinkLifetimeMinutes = (int) (((int) (setting('Auth.magicLinkLifetime') ?? 3600)) / 60);
        } catch (Throwable $e) {
            // Preserve safe static fallbacks when Settings storage or DB is unavailable
        }

        $forgotHref   = self::safeRouteOrSite($previewTheme !== '' ? 'preview-page/forgot-password?theme=' . urlencode($previewTheme) : '', 'magic-link', '/login/magic-link');
        $registerHref = self::safeRouteOrSite($previewTheme !== '' ? 'preview-page/register?theme=' . urlencode($previewTheme) : '', 'register', '/register');
        $loginHref    = self::safeRouteOrSite($previewTheme !== '' ? 'preview-page/login?theme=' . urlencode($previewTheme) : '', 'login', '/login');

        $themeQuery    = $previewTheme !== '' ? ('/landing?theme=' . urlencode($previewTheme)) : '/';
        $defaultHref   = self::safeSiteUrl($themeQuery, '/');
        $logoView      = (string) ($activeLanding['logoView'] ?? '');
        $canRenderLogo = false;
        if ($logoView !== '') {
            try {
                $locator       = service('locator');
                $canRenderLogo = $locator && $locator->locateFile($logoView, 'Views') !== false;
            } catch (Throwable $e) {
                $canRenderLogo = false;
            }
        }

        $helloTitle           = 'Hello World!';
        $helloMsg             = '';
        $enablePublicCatalog  = true;
        $publicSummary        = [];
        $publicBooks          = [];
        $authFooterHtml       = '';
        $authRegisterFormHtml = '';

        if ($includePageEvents) {
            $publicCtxEvent = new ArrayObject([
                'activeLanding'       => $activeLanding,
                'helloTitle'          => $helloTitle,
                'helloMsg'            => $helloMsg,
                'enablePublicCatalog' => $enablePublicCatalog,
                'publicSummary'       => $publicSummary,
                'publicBooks'         => $publicBooks,
            ]);
            try {
                Events::trigger('landing.public_context', $publicCtxEvent);
            } catch (Throwable $e) {
                // Preserve default landing payload when event subscribers are unavailable
            }

            $helloTitle          = (string) ($publicCtxEvent['helloTitle'] ?? 'Hello World!');
            $helloMsg            = (string) ($publicCtxEvent['helloMsg'] ?? '');
            $enablePublicCatalog = (bool) ($publicCtxEvent['enablePublicCatalog'] ?? true);
            $publicSummary       = is_array($publicCtxEvent['publicSummary'] ?? null) ? $publicCtxEvent['publicSummary'] : [];
            $publicBooks         = is_array($publicCtxEvent['publicBooks'] ?? null) ? $publicCtxEvent['publicBooks'] : [];

            try {
                $authFooterPayload = new ArrayObject([
                    'html'       => '',
                    'siteTitle'  => $siteTitle,
                    'activeLang' => $activeLang,
                ]);
                Events::trigger('auth.footer', $authFooterPayload);
                $authFooterHtml = (string) ($authFooterPayload['html'] ?? '');

                $regFormPayload = new ArrayObject([
                    'html'       => '',
                    'siteTitle'  => $siteTitle,
                    'activeLang' => $activeLang,
                ]);
                Events::trigger('auth.register_form', $regFormPayload);
                $authRegisterFormHtml = (string) ($regFormPayload['html'] ?? '');
            } catch (Throwable $e) {
                // Ignore optional auth layout extension failures
            }
        }

        $homeUrl    = $isLoggedIn ? self::safeSiteUrl('dashboard', '/dashboard') : self::safeSiteUrl('/', '/');
        $refreshUrl = $homeUrl;
        try {
            $candidateRefresh = current_url();
            if (is_string($candidateRefresh) && $candidateRefresh !== '') {
                $refreshUrl = $candidateRefresh;
            }
        } catch (Throwable $e) {
            $refreshUrl = $homeUrl;
        }

        $resolved = [
            'activeLang'               => $activeLang,
            'currentLang'              => $activeLang,
            'previewTheme'             => $previewTheme,
            'activeLanding'            => $activeLanding,
            'isCoreLanding'            => $isCoreLanding,
            'siteTitle'                => $siteTitle,
            'authSiteTitle'            => $siteTitle,
            'siteSlogan'               => $siteSlogan,
            'siteFooter'               => $siteFooter,
            'authSiteFooter'           => $authSiteFooter,
            'authFooterHtml'           => $authFooterHtml,
            'authRegisterFormHtml'     => $authRegisterFormHtml,
            'siteEmail'                => $siteEmail,
            'sitePhone'                => $sitePhone,
            'defTheme'                 => $defTheme,
            'siteColorTheme'           => $siteColorTheme,
            'faviconSvg'               => BrandFaviconSvgLibrary::buildSvg($activeLanding, $siteColorTheme, $siteTitle),
            'faviconDataUri'           => BrandFaviconSvgLibrary::buildDataUri($activeLanding, $siteColorTheme, $siteTitle),
            'authDefaultTheme'         => $defTheme,
            'landDefaultTheme'         => $defTheme,
            'allowTheme'               => $allowTheme,
            'authAllowThemeSwitch'     => $allowTheme,
            'landAllowThemeSwitch'     => $allowTheme,
            'allowLang'                => $allowLang,
            'authAllowLangSwitch'      => $allowLang,
            'landAllowLangSwitch'      => $allowLang,
            'supportedLangs'           => $supportedLangs,
            'suppLangs'                => $supportedLangs,
            'authSupportedLangs'       => $supportedLangs,
            'landSupportedLangs'       => $supportedLangs,
            'allowReg'                 => $allowReg,
            'landAllowReg'             => $allowReg,
            'allowGoogleLogin'         => $allowGoogleLogin,
            'allowMagicLinkLogins'     => $allowMagicLinkLogins,
            'allowRemembering'         => $allowRemembering,
            'magicLinkLifetimeMinutes' => $magicLinkLifetimeMinutes,
            'isLoggedIn'               => $isLoggedIn,
            'currentUserEmail'         => $currentUserEmail,
            'homeUrl'                  => $homeUrl,
            'refreshUrl'               => $refreshUrl,
            'forgotHref'               => $forgotHref,
            'registerHref'             => $registerHref,
            'loginHref'                => $loginHref,
            'resolvedHref'             => $defaultHref,
            'logoView'                 => $logoView,
            'canRender'                => $canRenderLogo,
            'helloTitle'               => $helloTitle,
            'helloMsg'                 => $helloMsg,
            'enablePublicCatalog'      => $enablePublicCatalog,
            'publicSummary'            => $publicSummary,
            'publicBooks'              => $publicBooks,
            'errTitle'                 => self::safeLang('App.error_pages.500_title', 'Error'),
            'errDesc'                  => self::safeLang('App.error_pages.500_desc', 'An unexpected error occurred.'),
            'btnRefresh'               => self::safeLang('App.error_pages.refresh_page', 'Refresh'),
            'btnHome'                  => self::safeLang('App.error_pages.go_home', 'Home'),
            'viteAssets'               => LayoutViewData::resolveViteAssets(),
        ];

        self::$publicContextCache[$cacheKey] = $resolved;

        if ($explicitLogoHref !== null) {
            $resolved['resolvedHref'] = $explicitLogoHref;
        }

        return $resolved;
    }

    /**
     * Resolves the current actor state without starting sessions on anonymous requests or crashing when DB is down.
     *
     * @param object|null $request Active request instance
     *
     * @return array{isLoggedIn: bool, actorId: string, email: string}
     */
    private static function resolveSafeActor(?object $request): array
    {
        $guest = [
            'isLoggedIn' => false,
            'actorId'    => 'guest',
            'email'      => '',
        ];

        if (! function_exists('auth')) {
            return $guest;
        }

        try {
            $canCheckAuth = session_status() === PHP_SESSION_ACTIVE;
            if (! $canCheckAuth && ! headers_sent() && $request instanceof \CodeIgniter\HTTP\IncomingRequest) {
                $sessionCookieName = (string) (config('Session')->cookieName ?? 'ci_session');
                $authSessionCfg    = (array) (config('Auth')->sessionConfig ?? []);
                $rememberCookie    = (string) ($authSessionCfg['rememberCookieName'] ?? 'remember');
                if (
                    ($sessionCookieName !== '' && $request->getCookie($sessionCookieName) !== null)
                    || ($rememberCookie !== '' && $request->getCookie($rememberCookie) !== null)
                ) {
                    $canCheckAuth = true;
                }
            }

            if (! $canCheckAuth || ! auth('session')->loggedIn()) {
                return $guest;
            }

            $user = auth('session')->user();

            return [
                'isLoggedIn' => true,
                'actorId'    => (string) (auth('session')->id() ?? 'guest'),
                'email'      => $user !== null ? (string) ($user->email ?? '') : '',
            ];
        } catch (Throwable $e) {
            return $guest;
        }
    }

    /**
     * Evaluates `lang()` safely during database or translation outages.
     *
     * @param string $key      Translation key
     * @param string $fallback Fallback text if translation lookup fails
     *
     * @return string
     */
    private static function safeLang(string $key, string $fallback): string
    {
        try {
            $val = lang($key);

            return is_string($val) && $val !== '' ? $val : $fallback;
        } catch (Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Evaluates `site_url()` safely during fallback error rendering.
     *
     * @param string $uri      Relative URI
     * @param string $fallback Fallback path
     *
     * @return string
     */
    private static function safeSiteUrl(string $uri, string $fallback): string
    {
        try {
            return site_url($uri);
        } catch (Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Resolves either a preview path or named route URL safely during error rendering.
     *
     * @param string $previewUri Relative preview URI when previewing a theme
     * @param string $routeName  Named route fallback
     * @param string $fallback   Static path fallback if URL helpers fail
     *
     * @return string
     */
    private static function safeRouteOrSite(string $previewUri, string $routeName, string $fallback): string
    {
        try {
            if ($previewUri !== '') {
                return site_url($previewUri);
            }

            return url_to($routeName);
        } catch (Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Renders extra registration form sections contributed via the `auth.register_form` CI4 event.
     *
     * @param array<string, mixed> $params Optional view cell parameters (`siteTitle`)
     *
     * @return string
     */
    public static function renderRegisterExtra(array $params = []): string
    {
        $siteTitle = (string) ($params['siteTitle'] ?? '');
        if ($siteTitle === '') {
            try {
                $siteTitle = (string) (setting('Site.siteTitle') ?: self::safeLang('App.fallback_brand.title', 'CI4Shield'));
            } catch (Throwable $e) {
                $siteTitle = self::safeLang('App.fallback_brand.title', 'CI4Shield');
            }
        }
        $activeLang = LayoutViewData::resolveActiveLanguage();

        try {
            $payload = new ArrayObject([
                'html'       => '',
                'siteTitle'  => $siteTitle,
                'activeLang' => $activeLang,
            ]);
            Events::trigger('auth.register_form', $payload);

            return (string) ($payload['html'] ?? '');
        } catch (Throwable $e) {
            return '';
        }
    }
}
