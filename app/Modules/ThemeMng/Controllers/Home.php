<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Controllers;

use ArrayObject;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Services\RequestContext;
use Modules\ThemeMng\Libraries\BrandFaviconSvgLibrary;
use Modules\ThemeMng\Libraries\LayoutViewData;
use Modules\ThemeMng\Libraries\ThemeRedirectGuardLibrary;
use Modules\ThemeMng\Libraries\ThemeVueTranslationLibrary;
use Modules\UserMng\Models\UserModel;

/**
 * Home Controller (Core Landing Page, Dashboard & Engine/Language Switcher)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS:
 * - Routes: `app/Modules/ThemeMng/Config/Routes.php` (`/`, `/dashboard`, `/landing`, `/preview-page/*`, `/switch-engine/*`, `/switch-language/*`)
 *   and `Config\Routing::$override404` (`show404`) via `ThemeMng\Config\Registrar::Routing()`
 * - Libraries: `Modules\ModuleMng\Libraries\ModuleManager` (Active landing page & installed module discovery)
 *
 * CORE RESPONSIBILITIES:
 * 1. Serves the active module's landing page (`landing`) to unauthenticated visitors based on domain or site settings.
 * 2. Renders the Dashboard screen with installed module statistics and recent activity logs for authenticated users.
 * 3. Switches the HTML/Vue frontend engine (`switchEngine`) and UI language (`switchLanguage`) according to
 *    Central Site Settings policies (`Site.allowEngineSwitch`, `Site.allowLanguageSwitch`).
 * -----------------------------------------------------------------------------
 */
final class Home extends WebBaseController
{
    /**
     * Safely count active (non-deleted) records for a module model only if that
     * module/class is installed and its underlying table exists.
     *
     * @param string $modelClass Fully qualified model class name
     * @return int
     */
    protected function safeCount(string $modelClass): int
    {
        if (! class_exists($modelClass)) {
            return 0;
        }

        try {
            $model = new $modelClass();
            if (method_exists($model, 'countUsersWithAccounts')) {
                return (int) $model->countUsersWithAccounts();
            }

            return (int) $model->countAll();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Resolve and render the active Landing Page based on domain, query/route preview parameter,
     * or Admin Site Settings using each installed module's `Config/Module.php` manifest.
     *
     * @param string|null $overrideTheme Explicit landing theme key override
     * @return ResponseInterface|string
     */
    protected function renderActiveLanding(?string $overrideTheme = null): ResponseInterface|string
    {
        $host           = strtolower((string) $this->request->getServer('HTTP_HOST'));
        $uriPath        = strtolower(trim(uri_string(), '/'));
        $isPreviewRoute = $overrideTheme !== null
            || $uriPath === 'landing'
            || str_starts_with($uriPath, 'landing/')
            || str_starts_with($uriPath, 'preview-page');
        $requestedTheme = $overrideTheme;
        if ($requestedTheme === null && $isPreviewRoute) {
            $requestedTheme = $this->request->getGet('theme');
        }
        $requestedTheme = is_string($requestedTheme) && trim($requestedTheme) !== ''
            ? strtolower(trim($requestedTheme))
            : null;

        // Enforce active Host Profile boundaries on /landing/{theme} and ?theme= overrides
        if ($requestedTheme !== null && class_exists(HostProfileLibrary::class)) {
            $hostProfile = HostProfileLibrary::resolveProfileForHost($host);
            if ($hostProfile !== null) {
                $candLanding   = ModuleManager::resolveActiveLanding('', $requestedTheme);
                $pinnedLanding = strtolower(trim((string) ($hostProfile['landingTheme'] ?? '')));
                $candModKey    = strtolower(trim((string) ($candLanding['moduleKey'] ?? $candLanding['key'] ?? '')));
                $isAllowed     = ($pinnedLanding === '' || $pinnedLanding === $requestedTheme)
                    && ($candModKey === '' || $candModKey === 'login_only' || HostProfileLibrary::isModuleAllowedForHost($candModKey, $host));

                if (! $isAllowed) {
                    if ($overrideTheme !== null) {
                        throw PageNotFoundException::forPageNotFound();
                    }
                    $requestedTheme = null;
                    $overrideTheme  = null;
                }
            }
        }

        // If an explicit preview theme (?theme=biblio or /landing/biblio) is requested,
        // bypass domain keyword matching so the requested module's landing page always renders.
        $activeLanding = $requestedTheme !== null
            ? ModuleManager::resolveActiveLanding('', $requestedTheme)
            : ModuleManager::resolveActiveLanding($host);

        if (($activeLanding['key'] ?? '') === 'login_only' || ($activeLanding['view'] ?? '') === 'login_only') {
            return redirect()->to(site_url('login'));
        }

        $viewName     = (string) ($activeLanding['view'] ?? 'landing/fallback');
        $locator      = service('locator');
        $resolvedView = null;
        if ($locator->locateFile($viewName, 'Views') !== false) {
            $resolvedView = $viewName;
        } elseif ($locator->locateFile('landing/fallback', 'Views') !== false) {
            $resolvedView = 'Modules\ThemeMng\Views\landing\fallback';
        }

        if ($resolvedView !== null) {
            $html = $this->render($resolvedView, [
                'publicCtx' => LayoutViewData::resolvePublicContext(null, $requestedTheme),
            ], ['saveData' => false]);

            /**
             * OFFICIAL CI4 EVENT HOOK (`landing.rendered` — `extending/events.html`):
             * -----------------------------------------------------------------------
             * All landing pages are rendered from this single central point and trigger
             * the `landing.rendered` event so business modules (`Biblio`, `Rx`, `Medlax`,
             * `Sample`, `Yxl`, etc.) never need custom `if (class_exists(...))` hooks inside
             * their own `landing/index.php` templates.
             *
             * Listening modules (`app/Modules/{ModuleName}/Config/Events.php` — e.g. `FaqMng`)
             * automatically inject their sections (such as the `#faq` accordion before `</footer>`)
             * into `$payload['html']` only when installed and active.
             */
            $payload = new ArrayObject([
                'html'          => $html,
                'activeLanding' => $activeLanding,
                'moduleKey'     => (string) ($activeLanding['moduleKey'] ?? $activeLanding['key'] ?? ''),
                'landingKey'    => (string) ($activeLanding['key'] ?? ''),
                'color'         => (string) ($activeLanding['color'] ?? 'brand'),
            ]);
            Events::trigger('landing.rendered', $payload);

            return (string) $payload['html'];
        }

        return redirect()->to(site_url('login'));
    }

    /**
     * Renders the public landing page for the requested or default theme (`GET /landing/(:segment)`).
     *
     * @param string|null $theme Optional landing theme slug
     * @return ResponseInterface|string
     */
    public function landing(?string $theme = null): ResponseInterface|string
    {
        return $this->renderActiveLanding($theme);
    }

    /**
     * Preview public/auth/error pages (login, register, forgot-password, 404, 400, 500, maintenance)
     * with a specific module's brand theme (?theme=biblio, medlax, farma, sample, yxl) even while logged in.
     *
     * @param string $page Target preview page identifier
     * @return ResponseInterface|string
     */
    public function previewPage(string $page = 'login'): ResponseInterface|string
    {
        $actor = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        if (
            $actor === null
            || (
                ! $actor->can('theme.access')
                && ! $actor->can('theme.view')
                && ! $actor->can('modulemng.access')
                && ! $actor->can('settings.access')
                && ! $actor->can('legalmng.access')
            )
        ) {
            return redirect()->to(site_url('dashboard'))->with('error', lang('App.error_pages.no_access'));
        }

        $this->response->noCache();

        $page        = strtolower(trim($page));
        $publicCtx   = LayoutViewData::resolvePublicContext();
        $previewData = array_merge($publicCtx, [
            'publicCtx' => $publicCtx,
            'pubCtx'    => $publicCtx,
        ]);

        switch ($page) {
            case 'landing':
                return $this->renderActiveLanding();

            case 'login':
                return $this->render('Modules\UserMng\Views\auth\login', $previewData, ['saveData' => false]);

            case 'register':
                return $this->render('Modules\UserMng\Views\auth\register', $previewData, ['saveData' => false]);

            case 'forgot':
            case 'forgot-password':
            case 'magic-link':
                return $this->render('Modules\UserMng\Views\auth\magic_link_form', $previewData, ['saveData' => false]);

            case '404':
                return $this->render('Modules\ThemeMng\Views\errors\html\error_404', array_merge($previewData, [
                    'message' => lang('App.preview_404_msg'),
                ]), ['saveData' => false]);

            case '400':
                return $this->render('Modules\ThemeMng\Views\errors\html\error_400', array_merge($previewData, [
                    'message' => lang('App.preview_400_msg'),
                ]), ['saveData' => false]);

            case '500':
                return $this->render('Modules\ThemeMng\Views\errors\html\production', $previewData, ['saveData' => false]);

            case 'maintenance':
            case 'bakim':
                return $this->render('Modules\SettingsMng\Views\maintenance', array_merge($previewData, [
                    'authLayout' => config('Auth')->views['layout'] ?? '\CodeIgniter\Shield\Views\layout',
                ]), ['saveData' => false]);

            default:
                $this->response->setStatusCode(404);

                return $this->render('Modules\ThemeMng\Views\errors\html\error_404', $previewData, ['saveData' => false]);
        }
    }

    /**
     * Official CI4 404 Override handler (`Config\Routing::$override404` — `incoming/routing.html#404-override`).
     *
     * Invoked by `CodeIgniter::display404errors()` for unrouted URIs and thrown `PageNotFoundException`s so the
     * response returns through the normal pipeline and `$required['after']` filters (`secureheaders`, `csp_guard`,
     * `ip_guard`) still emit security headers and 404 strikes. Returns JSON for AJAX, JSON `Accept`, and `api/` paths.
     *
     * @param string $message Internal exception message (rendered only outside production by the view)
     * @return ResponseInterface|string
     */
    public function show404(string $message = ''): ResponseInterface|string
    {
        $this->response->noCache()->setStatusCode(404);

        if (RequestContext::current()->wantsJson($this->request)) {
            return $this->response->setJSON([
                'status'     => 'error',
                'success'    => false,
                'error_code' => 'NOT_FOUND',
                'message'    => lang('App.error_pages.404_title'),
            ]);
        }

        if ($this->isLightweightProbe404()) {
            return $this->response
                ->setContentType('text/plain', 'UTF-8')
                ->setBody('404 Not Found');
        }

        return $this->render('Modules\ThemeMng\Views\errors\html\error_404', ['message' => $message], ['saveData' => false]);
    }

    /**
     * Determines whether a 404 request targets a static asset, dotfile, scanner script probe,
     * `HEAD` request, or non-HTML `Accept` resource so it can be answered with a lightweight
     * `text/plain` 404 response without rendering HTML layouts or querying settings/views.
     *
     * @return bool
     */
    private function isLightweightProbe404(): bool
    {
        if (strtoupper($this->request->getMethod()) === 'HEAD') {
            return true;
        }

        $normPath = RequestContext::current()->normalizedPath($this->request);
        if ($normPath !== '') {
            if (str_starts_with($normPath, '.') || str_contains($normPath, '/.')) {
                return true;
            }

            $lastSeg = (string) substr($normPath, (int) strrpos('/' . $normPath, '/'));
            if (preg_match('/\.(?:ico|png|jpe?g|gif|webp|svg|avif|css|m?js|map|woff2?|ttf|eot|otf|txt|xml|json|webmanifest|pdf|zip|tar|gz|sql|bak|env|ini|log|ya?ml|phtml|php|aspx?|jsp|cgi|sh)$/i', $lastSeg) === 1) {
                return true;
            }
        }

        $accept = strtolower(trim($this->request->getHeaderLine('Accept')));
        if ($accept !== '' && ! str_contains($accept, 'text/html') && ! str_contains($accept, 'application/xhtml+xml')) {
            if (! str_contains($accept, '*/*')) {
                return true;
            }

            if (preg_match('#^\s*(?:image/|text/css|audio/|video/|font/|application/(?:javascript|x-javascript|wasm))#i', $accept) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns a fresh session-bound CSRF token for authenticated Vue 3 / HTML AJAX retries.
     *
     * @return ResponseInterface
     */
    public function csrfRefresh(): ResponseInterface
    {
        $hash       = csrf_hash();
        $headerName = csrf_header();

        $this->response->noCache();
        $this->response->setHeader($headerName, $hash);

        return $this->response->setJSON([
            'status'     => 'ok',
            'csrfToken'  => $hash,
            'csrfHash'   => $hash,
            'hash'       => $hash,
            'tokenName'  => csrf_token(),
            'headerName' => $headerName,
        ]);
    }

    /**
     * Renders the active Landing Page for guests at `/` or the authenticated Dashboard screen (`/dashboard`).
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        $routePath     = strtolower(trim(uri_string(), '/'));
        $canUseSession = $this->hasSessionOrAuthCookie();
        if (! $canUseSession || ! auth()->loggedIn()) {
            if ($canUseSession) {
                $authenticator = auth('session')->getAuthenticator();
                if (method_exists($authenticator, 'isPending') && $authenticator->isPending()) {
                    return redirect()->route('auth-action-show');
                }
            }
            if ($routePath === '' || $routePath === 'home') {
                return $this->renderActiveLanding();
            }

            return redirect()->to(site_url('login'));
        }

        if ($routePath === '' || $routePath === 'home') {
            $sessionCheck = (new \CodeIgniter\Shield\Filters\SessionAuth())->before($this->request);
            if ($sessionCheck instanceof ResponseInterface) {
                return $sessionCheck;
            }
        }

        $this->response->noCache();

        $viewFolder    = 'dashboard';
        $subViewFolder = 'main';

        $host          = strtolower((string) $this->request->getServer('HTTP_HOST'));
        $activeLanding = ModuleManager::resolveActiveLanding($host);
        $activeBrand   = (string) ($activeLanding['key'] ?? 'default');
        if ($activeBrand === 'login_only') {
            $activeBrand = 'default';
        }

        $isCoreLanding = ($activeLanding['moduleKey'] ?? 'core') === 'core';
        $fallbackTitle = (string) ($activeLanding['siteTitle'] ?? lang('App.fallback_brand.title'));
        $siteTitle     = $fallbackTitle;
        if ($isCoreLanding) {
            $configuredTitle = (string) (setting('Site.siteTitle') ?? '');
            if ($configuredTitle !== '') {
                $siteTitle = $configuredTitle;
            }
        }
        $fallbackSlogan = (string) ($activeLanding['siteSlogan'] ?? lang('App.fallback_brand.slogan'));
        $siteSlogan     = $fallbackSlogan;
        if ($isCoreLanding) {
            $configuredSlogan = (string) (setting('Site.siteSlogan') ?? '');
            if ($configuredSlogan !== '') {
                $siteSlogan = $configuredSlogan;
            }
        }

        if (class_exists(HostProfileLibrary::class)) {
            $activeHostProfile = HostProfileLibrary::resolveProfileForHost($host);
            if ($activeHostProfile !== null && ! empty($activeHostProfile['siteTitle'])) {
                $siteTitle = (string) $activeHostProfile['siteTitle'];
            }
        }

        $brandColor        = (string) ($activeLanding['color'] ?? 'brand');
        $brandIcon         = (string) ($activeLanding['icon'] ?? 'grid');
        $installedModules  = ModuleManager::getInstallationMap();
        $isHostModAllowed  = static fn (string $modKey): bool => ! class_exists(HostProfileLibrary::class)
            || HostProfileLibrary::isModuleAllowedForHost($modKey, $host);
        $canHostAdmin      = $isHostModAllowed('settingsmng') || $isHostModAllowed('usermng');

        $user           = (auth()->loggedIn() && auth()->user()) ? auth()->user() : null;
        $isAdmin        = $user !== null && $canHostAdmin && ($user->can('admin.access') || $user->can('admin.settings'));
        $userIdentity   = LayoutViewData::resolveCurrentUserIdentity();
        $userGroupTitle = $userIdentity['groupTitle'];

        $adminShortcuts = [
            'users'    => $isHostModAllowed('usermng') && $user !== null && $user->can('usermng.access'),
            'roles'    => $isHostModAllowed('rolemng') && $user !== null && $user->can('rolemng.access'),
            'modules'  => $isHostModAllowed('modulemng') && $user !== null && $user->can('modulemng.access'),
            'menus'    => $isHostModAllowed('menumng') && $user !== null && $user->can('menu.access'),
            'settings' => $isHostModAllowed('settingsmng') && $user !== null && $user->can('settings.access'),
            'audit'    => ! empty($installedModules['auditmng']) && $isHostModAllowed('auditmng') && $user !== null && $user->can('auditmng.access'),
        ];

        $userSummary = [
            'username'         => $user !== null ? (string) ($user->username ?? '') : '',
            'groupTitle'       => $userGroupTitle,
            'canAnnouncements' => ! empty($installedModules['notifymng']) && $isHostModAllowed('notifymng'),
            'canSupport'       => ! empty($installedModules['support']) && $isHostModAllowed('support') && $user !== null && $user->can('support.access'),
        ];

        // Core system statistics (business module stats live inside each module's AddTabs/DashboardTab)
        $stats = [
            'users'          => ($adminShortcuts['users'] || $isAdmin) ? $this->safeCount(UserModel::class) : 0,
            'active_modules' => count(ModuleManager::getInstalledModules()),
            'core_modules'   => count(ModuleManager::REQUIRED_CORE_MODULES),
        ];

        $recentLogs = [];
        if ($adminShortcuts['audit'] && class_exists(SystemActivityLogModel::class)) {
            $recentLogs = (new SystemActivityLogModel())->getRecentDashboardLogs(5, lang('App.system_user'));
        }

        $activeLang          = LayoutViewData::resolveActiveLanguage();
        $canViewSystemStatus = $isAdmin || (
            $user !== null
            && $canHostAdmin
            && (
                $user->can('settings.access')
                || $user->can('settings.view')
                || $user->can('theme.access')
                || $user->can('theme.view')
            )
        );
        $supportedEngines = array_values(array_unique(array_filter(
            array_map(static fn ($e): string => strtolower(trim((string) $e)), (array) (setting('Site.supportedEngines') ?? ['html', 'vue'])),
            static fn (string $e): bool => in_array($e, ['html', 'vue'], true)
        )));
        if ($supportedEngines === []) {
            $supportedEngines = ['html'];
        }
        $engineLocked = ! (bool) (setting('Site.allowEngineSwitch') ?? true) || count($supportedEngines) <= 1;

        $systemStatus = [];
        if ($canViewSystemStatus) {
            $systemStatus = [
                'engine'            => LayoutViewData::resolveActiveEngine(),
                'engineLocked'      => $engineLocked,
                'lang'              => $activeLang,
                'theme'             => (string) (setting('Site.defaultTheme') ?? 'light'),
                'maintenanceMode'   => (bool) (setting('Site.maintenanceMode') ?? false),
                'allowRegistration' => (bool) (setting('Site.allowRegistration') ?? setting('Auth.allowRegistration') ?? true),
            ];
        }

        $moduleDashboardTabs = ModuleManager::getDashboardTabs();
        $rawTab              = $this->request->getGet('tab');
        $reqTab              = is_string($rawTab) ? trim($rawTab) : 'overview';
        $validTabs           = array_merge(['overview'], array_column($moduleDashboardTabs, 'key'));
        $initialTab          = in_array($reqTab, $validTabs, true) ? $reqTab : 'overview';
        $flashError          = (string) (session()->getFlashdata('error') ?? '');
        $flashSuccess        = (string) (session()->getFlashdata('message') ?? session()->getFlashdata('success') ?? '');

        $pageData = [
            'title'               => lang('App.home') . ' - ' . $siteTitle,
            'frontendEngine'      => LayoutViewData::resolveActiveEngine(),
            'viewFolder'          => $viewFolder,
            'subViewFolder'       => $subViewFolder,
            'activeLang'          => $activeLang,
            'activeBrand'         => $activeBrand,
            'brandColor'          => $brandColor,
            'brandIcon'           => $brandIcon,
            'siteTitle'           => $siteTitle,
            'siteSlogan'          => $siteSlogan,
            'isAdmin'             => $isAdmin,
            'canViewSystemStatus' => $canViewSystemStatus,
            'engineLocked'        => $engineLocked,
            'adminShortcuts'      => $adminShortcuts,
            'userSummary'         => $userSummary,
            'stats'               => $stats,
            'recentLogs'          => $recentLogs,
            'systemStatus'        => $systemStatus,
            'moduleDashboardTabs' => $moduleDashboardTabs,
            'initialTab'          => $initialTab,
            'flashError'          => $flashError,
            'flashSuccess'        => $flashSuccess,
        ];

        return $this->render("Modules\\ThemeMng\\Views\\{$viewFolder}\\{$subViewFolder}\\index", $pageData);
    }

    /**
     * Switches the active frontend engine (`html` | `vue`) according to Central Site Settings policies.
     *
     * @param string $engine Target frontend engine (`'html'` or `'vue'`)
     * @return ResponseInterface
     */
    public function switchEngine(string $engine = 'html'): ResponseInterface
    {
        $this->response->noCache();
        if (! ThemeRedirectGuardLibrary::isSafeSwitcherRequest($this->request)) {
            return redirect()->to(ThemeRedirectGuardLibrary::resolveSafePreviousUrl($this->request))->noCache();
        }

        $engine      = strtolower(trim($engine));
        $allowSwitch = (bool) (setting('Site.allowEngineSwitch') ?? true);
        $supported   = array_values(array_unique(array_filter(
            array_map(static fn ($e): string => strtolower(trim((string) $e)), (array) (setting('Site.supportedEngines') ?? ['html', 'vue'])),
            static fn (string $e): bool => in_array($e, ['html', 'vue'], true)
        )));
        $default = strtolower(trim((string) (setting('Site.defaultEngine') ?? 'html')));
        if (! in_array($default, ['html', 'vue'], true)) {
            $default = 'html';
        }
        if ($supported === []) {
            $supported = [$default];
        }

        if (! $allowSwitch) {
            $engine = in_array($default, $supported, true) ? $default : $supported[0];
        } else {
            $fallback = in_array($default, $supported, true) ? $default : $supported[0];
            $engine   = in_array($engine, $supported, true) ? $engine : $fallback;
        }

        if (function_exists('auth') && auth()->loggedIn()) {
            session()->set('frontend_engine', $engine);
        }

        return redirect()->to(ThemeRedirectGuardLibrary::resolveSafePreviousUrl($this->request))->noCache();
    }

    /**
     * Switches the active UI language (`tr` | `en` | ...) according to Central Site Settings policies.
     *
     * @param string $lang Target locale code
     * @return ResponseInterface
     */
    public function switchLanguage(string $lang = 'tr'): ResponseInterface
    {
        $this->response->noCache();
        if (! ThemeRedirectGuardLibrary::isSafeSwitcherRequest($this->request)) {
            return redirect()->to(ThemeRedirectGuardLibrary::resolveSafePreviousUrl($this->request))->noCache();
        }

        $lang        = strtolower(trim($lang));
        $allowSwitch = (bool) (setting('Site.allowLanguageSwitch') ?? true);
        $rawSup      = (array) (setting('Site.supportedLanguages') ?? ['tr', 'en']);
        $supported   = array_values(array_unique(array_filter(
            array_map(static fn ($c): string => strtolower(trim((string) $c)), $rawSup),
            static fn (string $c): bool => (bool) preg_match('/^[a-z]{2,5}$/', $c)
        )));
        $default = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr'))) ?: 'tr';
        if ($supported === []) {
            $supported = [$default];
        }

        if (! $allowSwitch) {
            $lang = $default;
        } else {
            $lang = in_array($lang, $supported, true) ? $lang : $default;
        }

        if ($this->hasSessionOrAuthCookie()) {
            session()->set('language', $lang);
            session()->set('lang', $lang);
        }

        $validLocales = array_values(array_unique(array_merge(['en', 'tr'], $supported)));
        $this->request->setValidLocales($validLocales)->setLocale($lang);
        service('language')->setLocale($lang);
        $this->response->setCookie([
            'name'     => 'language',
            'value'    => $lang,
            'expire'   => 86400 * 365,
            'path'     => config('Cookie')->path ?: '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $this->request->isSecure() || (bool) config('Cookie')->secure,
        ]);

        return redirect()
            ->to(ThemeRedirectGuardLibrary::resolveSafePreviousUrl($this->request))
            ->noCache()
            ->withCookies();
    }

    /**
     * Serves the dynamic brand/module SVG favicon (`GET /favicon.svg`) resolved for the active
     * domain, Host Profile, or landing theme without starting anonymous guest sessions.
     *
     * @return ResponseInterface
     */
    public function favicon(): ResponseInterface
    {
        $rawTheme      = $this->request->getGet('theme');
        $overrideTheme = is_string($rawTheme) && trim($rawTheme) !== '' ? strtolower(trim($rawTheme)) : null;
        $publicCtx     = LayoutViewData::resolvePublicContext(null, $overrideTheme, false);
        $svg           = (string) ($publicCtx['faviconSvg'] ?? '');
        if ($svg === '') {
            $svg = BrandFaviconSvgLibrary::buildSvg(
                (array) ($publicCtx['activeLanding'] ?? []),
                (string) ($publicCtx['siteColorTheme'] ?? 'Blue_Theme'),
                (string) ($publicCtx['siteTitle'] ?? 'CI4Shield')
            );
        }

        return $this->response
            ->setStatusCode(200)
            ->setContentType('image/svg+xml')
            ->setHeader('Cache-Control', 'public, max-age=3600')
            ->setHeader('Vary', 'Host')
            ->setBody($svg);
    }

    /**
     * Serves a sessionless, content-hashed, immutable Vue 3 translation bundle (`GET /i18n/{locale}/{scope}.{hash}.js`).
     *
     * Enforces supported locale and host-scoped module whitelists (`SEC-09`), answers conditional `If-None-Match`
     * probes with `304 Not Modified`, and falls back to `no-store` on rolling-deploy hash skew.
     *
     * @param string $locale     Requested ISO locale code
     * @param string $bundleSpec Versioned bundle filename (`{scope}.{16-hex-hash}.js`)
     *
     * @return ResponseInterface
     */
    public function translationsBundle(string $locale, string $bundleSpec): ResponseInterface
    {
        $cleanLang = strtolower(trim($locale));
        $supported = ThemeVueTranslationLibrary::resolveSupportedLanguages();
        if (preg_match('/\A[a-z]{2,5}\z/', $cleanLang) !== 1 || ! in_array($cleanLang, $supported, true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (preg_match('/\A([a-z][a-z0-9_]{1,39})\.([a-f0-9]{16})\.js\z/', strtolower(trim($bundleSpec)), $m) !== 1) {
            throw PageNotFoundException::forPageNotFound();
        }

        $scope         = $m[1];
        $requestedHash = $m[2];
        $host          = strtolower((string) ($this->request->getServer('HTTP_HOST') ?? ''));
        $installedMods = ModuleManager::getInstalledModules();

        if (! isset($installedMods[$scope])
            || (class_exists(HostProfileLibrary::class) && ! HostProfileLibrary::isModuleAllowedForHost($scope, $host))
        ) {
            throw PageNotFoundException::forPageNotFound();
        }

        $bundle      = ThemeVueTranslationLibrary::resolveCompiledBundle($cleanLang, $scope, $installedMods, $host);
        $hashMatches = hash_equals($bundle['hash'], $requestedHash);

        $this->response
            ->setContentType('application/javascript', 'UTF-8')
            ->setHeader('Vary', 'Host');

        if ($hashMatches) {
            $this->response->setCache([
                'public',
                'max-age' => 31536000,
                'immutable',
                'etag'    => '"' . $bundle['hash'] . '"',
            ]);

            if (ThemeVueTranslationLibrary::matchesIfNoneMatch($this->request->getHeaderLine('If-None-Match'), $bundle['hash'])) {
                return $this->response->setStatusCode(304)->setBody('');
            }

            return $this->response->setStatusCode(200)->setBody($bundle['js']);
        }

        return $this->response->noCache()->setStatusCode(200)->setBody($bundle['js']);
    }
}
