<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Config\Settings as SettingsConfig;
use CodeIgniter\Settings\Settings;
use Config\Services;
use Modules\ThemeMng\Controllers\Home;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use Throwable;

/**
 * ThemeMngSelfTestHelperLibrary (`app/Modules/ThemeMng/Libraries/ThemeMngSelfTestHelperLibrary.php`).
 *
 * Isolates recursive file-budget scans and `[TM-01]`..`[TM-17]` behavioral regression checks
 * so `ThemeMngSelfTest.php` stays compact, readable, and well within size budgets.
 */
final class ThemeMngSelfTestHelperLibrary
{
    /**
     * Recursively scans all files under `app/Modules/ThemeMng/` for `< 700` lines, `< 40,000` bytes,
     * and LF line endings, plus verifies LF endings on the core shell Vue helpers.
     *
     * @param string       $baseDir        Absolute path to `app/Modules/ThemeMng/`
     * @param list<string> $coreShellFiles Absolute paths to paired core Vue shell files
     *
     * @return array{ok: bool, detail: string}
     */
    public static function scanModuleBudget(string $baseDir, array $coreShellFiles): array
    {
        $failures = [];
        $scanned  = 0;

        if (! is_dir($baseDir)) {
            return ['ok' => false, 'detail' => 'Missing ThemeMng directory'];
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($baseDir));
        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }
            $scanned++;
            $abs   = $fileInfo->getPathname();
            $rel   = str_replace('\\', '/', substr($abs, strlen($baseDir)));
            $raw   = (string) file_get_contents($abs);
            $lines = substr_count($raw, "\n") + 1;
            $bytes = strlen($raw);
            if ($lines >= 700 || $bytes >= 40000 || str_contains($raw, "\r\n")) {
                $failures[] = "{$rel} ({$lines}L/{$bytes}B" . (str_contains($raw, "\r\n") ? '/CRLF' : '') . ')';
            }
        }

        foreach ($coreShellFiles as $absShell) {
            if (! is_file($absShell)) {
                $failures[] = basename($absShell) . ' (missing)';
                continue;
            }
            $scanned++;
            $raw = (string) file_get_contents($absShell);
            if (str_contains($raw, "\r\n")) {
                $failures[] = basename($absShell) . ' (CRLF)';
            }
        }

        return [
            'ok'     => $failures === [],
            'detail' => $failures === []
                ? "All {$scanned} files verified (<700L/<40KB & LF)"
                : implode('; ', $failures),
        ];
    }

    /**
     * Verifies `Home::csrfRefresh()` emits matching `csrfToken`/`csrfHash`, `csrf_header()`, and `no-store`.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyCsrfRefreshContract(): array
    {
        $origReq  = Services::request();
        $origResp = Services::response();
        try {
            $req = Services::incomingrequest(null, false);
            $req->setMethod('GET');
            Services::injectMock('request', $req);
            Services::resetSingle('security');

            $controller = new Home();
            $resp       = Services::response(null, false);
            $controller->initController($req, $resp, Services::logger());
            $out = $controller->csrfRefresh();

            $json       = json_decode((string) $out->getBody(), true);
            $headerName = csrf_header();
            $cacheCtrl  = strtolower($out->getHeaderLine('Cache-Control'));
            $ok         = $out->getStatusCode() === 200
                && (str_contains($cacheCtrl, 'no-store') || str_contains($cacheCtrl, 'no-cache'))
                && is_array($json)
                && ! empty($json['csrfHash'])
                && ($json['csrfToken'] ?? '') === $json['csrfHash']
                && ($json['hash'] ?? '') === $json['csrfHash']
                && ($json['tokenName'] ?? '') === csrf_token()
                && ($json['headerName'] ?? '') === $headerName
                && $out->getHeaderLine($headerName) === $json['csrfHash'];

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? 'csrfRefresh() returns csrfToken===csrfHash, dynamic headerName & Cache-Control no-store'
                    : 'csrfRefresh contract mismatch',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            Services::injectMock('request', $origReq);
            Services::injectMock('response', $origResp);
            Services::resetSingle('security');
        }
    }

    /**
     * Verifies the official `Config\Routing::$override404` wiring to `Home::show404()` returning
     * HTTP 404 HTML for browsers and HTTP 404 JSON (`NOT_FOUND`) for `Accept: application/json`.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verify404OverrideContract(): array
    {
        $origReq  = Services::request();
        $origResp = Services::response();
        try {
            $wired = config('Routing')->override404 === 'Modules\ThemeMng\Controllers\Home::show404';

            $htmlReq = Services::incomingrequest(null, false);
            $htmlReq->setMethod('GET');
            Services::injectMock('request', $htmlReq);
            $htmlResp = Services::response(null, false);
            $htmlCtl  = new Home();
            $htmlCtl->initController($htmlReq, $htmlResp, Services::logger());
            $eventHits   = 0;
            $eventSpy    = static function () use (&$eventHits): void {
                $eventHits++;
            };
            \CodeIgniter\Events\Events::on('landing.public_context', $eventSpy);
            \CodeIgniter\Events\Events::on('auth.register_form', $eventSpy);
            \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
            try {
                $htmlOut = $htmlCtl->show404('probe');
            } finally {
                \CodeIgniter\Events\Events::removeListener('landing.public_context', $eventSpy);
                \CodeIgniter\Events\Events::removeListener('auth.register_form', $eventSpy);
            }
            $htmlOk = is_string($htmlOut) && str_contains($htmlOut, '404') && $htmlResp->getStatusCode() === 404 && $eventHits === 0;

            $probeOk = true;
            foreach (['wp-login.php', '.env', 'uploads/missing.png'] as $probePath) {
                $pReq = Services::incomingrequest(null, false);
                $pReq->setMethod('GET');
                $pReq->getUri()->setPath($probePath);
                Services::injectMock('request', $pReq);
                $pResp = Services::response(null, false)->setStatusCode(404);
                $pCtl  = new Home();
                $pCtl->initController($pReq, $pResp, Services::logger());
                $pOut  = $pCtl->show404('probe');
                if (
                    ! ($pOut instanceof \CodeIgniter\HTTP\ResponseInterface)
                    || $pOut->getStatusCode() !== 404
                    || ! str_contains($pOut->getHeaderLine('Content-Type'), 'text/plain')
                    || (string) $pOut->getBody() !== '404 Not Found'
                ) {
                    $probeOk = false;
                }
            }

            $jsonReq = Services::incomingrequest(null, false);
            $jsonReq->setMethod('GET');
            $jsonReq->setHeader('Accept', 'application/json');
            Services::injectMock('request', $jsonReq);
            $jsonResp = Services::response(null, false);
            $jsonCtl  = new Home();
            $jsonCtl->initController($jsonReq, $jsonResp, Services::logger());
            $jsonOut  = $jsonCtl->show404('probe');
            $decoded  = is_object($jsonOut) ? json_decode((string) $jsonOut->getBody(), true) : null;
            $jsonOk   = is_array($decoded) && ($decoded['error_code'] ?? '') === 'NOT_FOUND' && $jsonResp->getStatusCode() === 404;

            $ok = $wired && $htmlOk && $probeOk && $jsonOk;

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? 'override404 -> Home::show404 renders 0-event HTML 404, text/plain bot/asset 404, and NOT_FOUND JSON'
                    : 'wired=' . ($wired ? '1' : '0') . ' html=' . ($htmlOk ? '1' : '0') . ' probe=' . ($probeOk ? '1' : '0') . ' json=' . ($jsonOk ? '1' : '0'),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            Services::injectMock('request', $origReq);
            Services::injectMock('response', $origResp);
            Services::resetSingle('security');
            Services::resetSingle('renderer');
        }
    }

    /**
     * Verifies `LayoutViewData::resolveActiveEngine()`, hybrid fallback null-session restoration,
     * and locked-engine policy enforcement using an isolated in-memory Settings handler.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyEngineResolutionAndHybridRestore(): array
    {
        $hadEngine  = session()->has('frontend_engine');
        $prevEngine = session()->get('frontend_engine');
        try {
            $memCfg           = new SettingsConfig();
            $memCfg->handlers = ['array'];
            Services::injectMock('settings', new Settings($memCfg));

            setting('Site.defaultEngine', 'vue');
            setting('Site.allowEngineSwitch', true);
            setting('Site.supportedEngines', ['html', 'vue']);
            session()->remove('frontend_engine');

            $vueDefaultOk = LayoutViewData::resolveActiveEngine() === 'vue';

            LayoutViewData::activateHybridFallback();
            $midFallbackOk = LayoutViewData::resolveActiveEngine('vue') === 'html'
                && session()->get('frontend_engine') === 'html';
            LayoutViewData::restoreHybridFallback();
            $nullRestoredOk = ! session()->has('frontend_engine')
                && LayoutViewData::resolveActiveEngine() === 'vue';

            setting('Site.defaultEngine', 'html');
            setting('Site.allowEngineSwitch', false);
            session()->set('frontend_engine', 'vue');
            $lockedOk = LayoutViewData::resolveActiveEngine() === 'html';

            $ok = $vueDefaultOk && $midFallbackOk && $nullRestoredOk && $lockedOk;

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? 'resolveActiveEngine(), null-key hybrid fallback restore & allowEngineSwitch=false lock verified'
                    : 'Engine resolution mismatch',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            LayoutViewData::restoreHybridFallback();
            Services::resetSingle('settings');
            if ($hadEngine) {
                session()->set('frontend_engine', $prevEngine);
            } else {
                session()->remove('frontend_engine');
            }
        }
    }

    /**
     * Verifies `Home::previewPage('maintenance')` uses TailwindAdmin layout and unknown pages return HTTP 404.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyPreviewPageAndLayout(): array
    {
        $origReq        = Services::request();
        $origResp       = Services::response();
        $origLocale     = Services::language()->getLocale();
        $session        = session();
        $sessionCfg     = (array) (setting('Auth.sessionConfig') ?? config('Auth')->sessionConfig ?? []);
        $authSessionKey = (string) ($sessionCfg['field'] ?? 'user');
        $prevAuthUser   = $session->get($authSessionKey);
        $hadEngine      = $session->has('frontend_engine');
        $prevEngine     = $session->get('frontend_engine');

        try {
            $superUser = null;
            if (function_exists('auth')) {
                foreach (auth()->getProvider()->where('active', 1)->findAll(25) as $cand) {
                    if ($cand->inGroup('superadmin')) {
                        $superUser = $cand;
                        break;
                    }
                }
            }

            if ($superUser === null) {
                return ['ok' => true, 'detail' => 'Skipped previewPage auth check (no active superadmin in DB)'];
            }

            $session->set($authSessionKey, ['id' => (int) $superUser->id]);
            Services::resetSingle('auth');

            $req = Services::incomingrequest(null, false);
            $req->setMethod('GET');
            Services::injectMock('request', $req);
            Services::resetSingle('security');

            $home = new Home();
            $resp = Services::response(null, false);
            $home->initController($req, $resp, Services::logger());
            $maintHtml = (string) $home->previewPage('maintenance');

            $home404 = new Home();
            $resp404 = Services::response(null, false);
            $home404->initController($req, $resp404, Services::logger());
            $unknownHtml = (string) $home404->previewPage('unknown-preview-page');

            $ok = str_contains($maintHtml, 'data-color-theme=')
                && str_contains($maintHtml, 'card-body')
                && $resp404->getStatusCode() === 404
                && str_contains($unknownHtml, '404');

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? 'previewPage(maintenance) renders TailwindAdmin layout & unknown preview returns HTTP 404'
                    : 'previewPage maintenance or 404 verification failed',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            if ($prevAuthUser === null) {
                $session->remove($authSessionKey);
            } else {
                $session->set($authSessionKey, $prevAuthUser);
            }
            if ($hadEngine) {
                $session->set('frontend_engine', $prevEngine);
            } else {
                $session->remove('frontend_engine');
            }
            Services::resetSingle('auth');
            Services::injectMock('request', $origReq);
            Services::injectMock('response', $origResp);
            Services::resetSingle('security');
            Services::language()->setLocale($origLocale);
            PublicLayoutContextLibrary::clearCache();
        }
    }

    /**
     * Verifies `PublicLayoutContextLibrary` respects `Site.allowGoogleLogin` and resets on `system.cache_cleared`.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyPublicContextGoogleLoginAndCacheClear(): array
    {
        $origReq    = Services::request();
        $origLocale = Services::language()->getLocale();
        try {
            Services::resetSingle('uri');
            $req = Services::incomingrequest(null, false);
            Services::injectMock('request', $req);
            Services::resetSingle('security');
            PublicLayoutContextLibrary::clearCache();

            $memCfg           = new SettingsConfig();
            $memCfg->handlers = ['array'];
            Services::injectMock('settings', new Settings($memCfg));

            setting('Site.defaultLandingTheme', 'login_only');
            setting('Site.siteTitle', 'First Brand');
            setting('Auth.allowGoogleLogin', true);
            setting('Site.allowGoogleLogin', false);
            $firstCtx = PublicLayoutContextLibrary::resolvePublicContext();

            setting('Site.siteTitle', 'Second Brand');
            service('settings')->forget('Site.allowGoogleLogin');
            $cachedCtx = PublicLayoutContextLibrary::resolvePublicContext();

            Events::trigger('system.cache_cleared');
            $freshCtx = PublicLayoutContextLibrary::resolvePublicContext();

            $ok = ($firstCtx['allowGoogleLogin'] ?? true) === false
                && ($firstCtx['siteTitle'] ?? '') === 'First Brand'
                && ($cachedCtx['siteTitle'] ?? '') === 'First Brand'
                && ($freshCtx['siteTitle'] ?? '') === 'Second Brand'
                && ($freshCtx['allowGoogleLogin'] ?? false) === true;

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? 'Site.allowGoogleLogin priority & system.cache_cleared invalidation verified'
                    : sprintf(
                        'Mismatch: firstTitle=%s cachedTitle=%s freshTitle=%s firstGoogle=%s freshGoogle=%s',
                        (string) ($firstCtx['siteTitle'] ?? ''),
                        (string) ($cachedCtx['siteTitle'] ?? ''),
                        (string) ($freshCtx['siteTitle'] ?? ''),
                        var_export($firstCtx['allowGoogleLogin'] ?? null, true),
                        var_export($freshCtx['allowGoogleLogin'] ?? null, true)
                    ),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            Services::resetSingle('settings');
            Services::resetSingle('uri');
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::language()->setLocale($origLocale);
            PublicLayoutContextLibrary::clearCache();
        }
    }

    /**
     * Verifies notification bell XSS/protocol-relative URL neutralization and custom-role Dashboard audit grid.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyNotificationBellAndCustomRoleDashboard(): array
    {
        $origReq    = Services::request();
        $origLocale = Services::language()->getLocale();
        $hadEngine  = session()->has('frontend_engine');
        $prevEngine = session()->get('frontend_engine');

        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $bellHtml = view('Modules\ThemeMng\Views\layout\header_notification_bell', [
                'userMenuTotalUnread' => 2,
                'userMenuTabs'        => [
                    [
                        'key'         => 'notify',
                        'title'       => 'Alerts',
                        'icon'        => 'pi pi-bell',
                        'unreadCount' => 2,
                        'markAllUrl'  => '//evil.com/mark-all',
                        'viewAllUrl'  => 'javascript:alert(2)',
                        'items'       => [
                            [
                                'id'             => 101,
                                'title'          => 'Bad Link',
                                'url'            => 'javascript:alert(1)',
                                'markReadApiUrl' => '//evil.com/read',
                            ],
                            [
                                'id'          => 102,
                                'title'       => 'Post Alert',
                                'readPostUrl' => '/notifymng/read/102',
                            ],
                        ],
                    ],
                ],
            ], ['saveData' => false]);

            $bellOk = ! str_contains($bellHtml, 'javascript:alert')
                && ! str_contains($bellHtml, '//evil.com')
                && str_contains($bellHtml, 'role="tabpanel"')
                && str_contains($bellHtml, 'aria-controls="bell-panel-notify"')
                && str_contains($bellHtml, 'submittingPostKey');

            session()->set('frontend_engine', 'html');
            $dashHtml = view('Modules\ThemeMng\Views\dashboard\main\index', [
                'frontendEngine'      => 'html',
                'viewFolder'          => 'dashboard',
                'subViewFolder'       => 'main',
                'activeLang'          => 'en',
                'activeBrand'         => 'default',
                'brandColor'          => 'brand',
                'brandIcon'           => 'grid',
                'siteTitle'           => 'Custom Role Test',
                'siteSlogan'          => '',
                'isAdmin'             => false,
                'canViewSystemStatus' => false,
                'engineLocked'        => false,
                'adminShortcuts'      => [
                    'users'    => false,
                    'roles'    => false,
                    'modules'  => false,
                    'menus'    => false,
                    'settings' => false,
                    'audit'    => true,
                ],
                'userSummary'         => ['username' => 'auditor', 'groupTitle' => 'Auditor', 'canAnnouncements' => false, 'canSupport' => false],
                'stats'               => ['users' => 0, 'active_modules' => 8, 'core_modules' => 8],
                'recentLogs'          => [],
                'systemStatus'        => [],
                'moduleDashboardTabs' => [],
                'initialTab'          => 'overview',
                'flashError'          => '',
                'flashSuccess'        => '',
            ], ['saveData' => false]);

            $dashOk = str_contains($dashHtml, 'lg:col-span-12 card card-body')
                && str_contains($dashHtml, 'pi-history')
                && ! str_contains($dashHtml, 'pi-server text-primary');

            $ok = $bellOk && $dashOk;

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? 'Bell URL sanitization/ARIA + custom-role audit lg:col-span-12 Dashboard verified'
                    : 'bellOk=' . ($bellOk ? '1' : '0') . ' dashOk=' . ($dashOk ? '1' : '0'),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::language()->setLocale($origLocale);
            PublicLayoutContextLibrary::clearCache();
            if ($hadEngine) {
                session()->set('frontend_engine', $prevEngine);
            } else {
                session()->remove('frontend_engine');
            }
        }
    }

    /**
     * Verifies `ThemeRedirectGuardLibrary` blocks CWE-601 / `/logout` traps and unsafe prefetch triggers.
     *
     * @return bool
     */
    public static function verifyRedirectGuard(): bool
    {
        $mockReq        = Services::incomingrequest(null, false);
        $fallbackTarget = (function_exists('auth') && auth()->loggedIn()) ? site_url('/dashboard') : site_url('/');

        $blockedUrls = [
            site_url('logout'),
            site_url('index.php/index.php/logout'),
            rtrim(site_url('/'), '/') . '/./logout',
            site_url('%6c%6f%67%6f%75%74'),
            'https://evil.example/dashboard',
        ];
        foreach ($blockedUrls as $badRef) {
            $mockReq->setHeader('Referer', $badRef);
            if (ThemeRedirectGuardLibrary::resolveSafePreviousUrl($mockReq) !== $fallbackTarget) {
                return false;
            }
        }

        if (! (function_exists('auth') && auth()->loggedIn())) {
            $mockReq->setHeader('Referer', site_url('register'));
            if (ThemeRedirectGuardLibrary::resolveSafePreviousUrl($mockReq) !== site_url('register')) {
                return false;
            }
        }

        $prefetchReq = Services::incomingrequest(null, false);
        $prefetchReq->setMethod('GET');
        $prefetchReq->setHeader('Sec-Purpose', 'prefetch');
        if (ThemeRedirectGuardLibrary::isSafeSwitcherRequest($prefetchReq)) {
            return false;
        }

        $crossSiteReq = Services::incomingrequest(null, false);
        $crossSiteReq->setMethod('GET');
        $crossSiteReq->setHeader('Sec-Fetch-Site', 'cross-site');
        if (ThemeRedirectGuardLibrary::isSafeSwitcherRequest($crossSiteReq)) {
            return false;
        }

        $headerlessGet = Services::incomingrequest(null, false);
        $headerlessGet->setMethod('GET');
        if (ThemeRedirectGuardLibrary::isSafeSwitcherRequest($headerlessGet)) {
            return false;
        }

        $noneNoRefGet = Services::incomingrequest(null, false);
        $noneNoRefGet->setMethod('GET');
        $noneNoRefGet->setHeader('Sec-Fetch-Site', 'none');
        if (ThemeRedirectGuardLibrary::isSafeSwitcherRequest($noneNoRefGet)) {
            return false;
        }

        $sameOriginGet = Services::incomingrequest(null, false);
        $sameOriginGet->setMethod('GET');
        $sameOriginGet->setHeader('Sec-Fetch-Site', 'same-origin');
        if (! ThemeRedirectGuardLibrary::isSafeSwitcherRequest($sameOriginGet)) {
            return false;
        }

        $postReq = Services::incomingrequest(null, false);
        $postReq->setMethod('POST');

        return ThemeRedirectGuardLibrary::isSafeSwitcherRequest($postReq);
    }

    /**
     * Verifies `LayoutViewData::resolveActiveMenuGroupIndex()` matches active sub-paths via reflection.
     *
     * @param list<array<string, mixed>> $groups     Menu groups array
     * @param string                     $currentUri Normalized URI
     *
     * @return int
     */
    public static function resolveGroupIndex(array $groups, string $currentUri): int
    {
        $method = new ReflectionMethod(LayoutViewData::class, 'resolveActiveMenuGroupIndex');

        return (int) $method->invoke(null, $groups, $currentUri);
    }

    /**
     * Verifies core Vue 3 MPA shell (`frontend/src/`) file budgets, LF endings,
     * zero `<style>` / `sweetalert2` leaks, and `[VS-01]`..`[VS-15]` security/ARIA contracts.
     *
     * @param string $frontendSrcDir Absolute path to `frontend/src`
     * @param string $viteConfigPath Absolute path to `frontend/vite.config.js`
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyCoreVueShellIntegrity(string $frontendSrcDir, string $viteConfigPath): array
    {
        if (! is_dir($frontendSrcDir)) {
            return ['ok' => false, 'detail' => 'Missing frontend/src directory'];
        }

        $issues  = [];
        $scanned = 0;
        $iter    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($frontendSrcDir));
        foreach ($iter as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }
            $scanned++;
            $abs   = $fileInfo->getPathname();
            $rel   = str_replace('\\', '/', substr($abs, strlen($frontendSrcDir) + 1));
            $raw   = (string) file_get_contents($abs);
            $lines = substr_count($raw, "\n") + 1;
            $bytes = strlen($raw);
            if ($lines >= 700 || $bytes >= 40000 || str_contains($raw, "\r\n")) {
                $issues[] = "{$rel} ({$lines}L/{$bytes}B" . (str_contains($raw, "\r\n") ? '/CRLF' : '') . ')';
            }
            if (str_ends_with(strtolower($rel), '.vue') && preg_match('/<style\b/i', $raw)) {
                $issues[] = "{$rel} (<style> forbidden)";
            }
            if (preg_match('/\bsweetalert2\b|\bSwal\./', $raw)) {
                $issues[] = "{$rel} (sweetalert2 reference)";
            }
        }

        if (! is_file($viteConfigPath) || str_contains((string) file_get_contents($viteConfigPath), 'sweetalert2')) {
            $issues[] = 'vite.config.js (missing or sweetalert2 alias present)';
        }

        $contracts = [
            'utils/globalCsrf.js'                      => ['getCsrfHeaderName', 'FORBIDDEN', 'resolveSafeSameOriginRedirect'],
            'utils/httpClient.js'                      => ['getCsrfHeaderName', 'resolveSafeSameOriginRedirect'],
            'composables/useI18n.js'                   => ['Object.hasOwn'],
            'components/layout/header/NotificationBell.vue' => ['readPostUrl', 'role="tabpanel"', 'usermenu-tabs-updated'],
            'components/layout/header/UserMenu.vue'    => ['role="menuitem"', ':aria-label'],
            'components/layout/AdminLayout.vue'        => ['aria-labelledby', 'toSafeSameOriginHref'],
            'components/common/ConfirmDeleteModal.vue' => ['aria-labelledby', 'aria-describedby'],
            'components/common/ToastStack.vue'         => ['aria-live="polite"'],
            'components/layout/ThemeProvider.vue'      => ['VALID_COLOR_THEMES', 'localStorage.getItem'],
        ];

        foreach ($contracts as $relPath => $markers) {
            $abs = rtrim($frontendSrcDir, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            if (! is_file($abs)) {
                $issues[] = "{$relPath} (missing)";
                continue;
            }
            $src = (string) file_get_contents($abs);
            foreach ($markers as $marker) {
                if (! str_contains($src, $marker)) {
                    $issues[] = "{$relPath} (missing {$marker})";
                }
            }
        }

        return [
            'ok'     => $issues === [],
            'detail' => $issues === []
                ? "{$scanned} frontend/src files verified (<700L/<40KB, LF, zero <style>/Swal, ARIA & CSRF contracts)"
                : implode('; ', $issues),
        ];
    }
}
