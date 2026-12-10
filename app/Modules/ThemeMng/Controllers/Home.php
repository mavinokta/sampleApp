<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Controllers;

use App\Controllers\BaseController;
use ArrayObject;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\ThemeMng\Libraries\LayoutViewData;
use Modules\UserMng\Models\UserModel;

/**
 * Home Controller (Core Landing Page, Dashboard & Engine/Language Switcher)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS:
 * - Routes: `app/Modules/ThemeMng/Config/Routes.php` (`/`, `/dashboard`, `/landing`, `/preview-page/*`, `/switch-engine/*`, `/switch-language/*`)
 * - Libraries: `Modules\ModuleMng\Libraries\ModuleManager` (Active landing page & installed module discovery)
 *
 * CORE RESPONSIBILITIES:
 * 1. Serves the active module's landing page (`landing`) to unauthenticated visitors based on domain or site settings.
 * 2. Renders the Dashboard screen with installed module statistics and recent activity logs for authenticated users.
 * 3. Switches the HTML/Vue frontend engine (`switchEngine`) and UI language (`switchLanguage`) according to
 *    Central Site Settings policies (`Site.allowEngineSwitch`, `Site.allowLanguageSwitch`).
 * -----------------------------------------------------------------------------
 */
final class Home extends BaseController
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
        $requestedTheme = $overrideTheme ?: $this->request->getGet('theme');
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
            $html = view($resolvedView, [
                'publicCtx' => LayoutViewData::resolvePublicContext(null, $overrideTheme),
            ]);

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
                ! $actor->inGroup('superadmin')
                && ! $actor->can('theme.access')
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
                return view('Modules\UserMng\Views\auth\login', $previewData);

            case 'register':
                return view('Modules\UserMng\Views\auth\register', $previewData);

            case 'forgot':
            case 'forgot-password':
            case 'magic-link':
                return view('Modules\UserMng\Views\auth\magic_link_form', $previewData);

            case '404':
                return view('Modules\ThemeMng\Views\errors\html\error_404', array_merge($previewData, [
                    'message' => lang('App.preview_404_msg'),
                ]));

            case '400':
                return view('Modules\ThemeMng\Views\errors\html\error_400', array_merge($previewData, [
                    'message' => lang('App.preview_400_msg'),
                ]));

            case '500':
                return view('Modules\ThemeMng\Views\errors\html\production', $previewData);

            case 'maintenance':
            case 'bakim':
                return view('Modules\SettingsMng\Views\maintenance', $previewData);

            default:
                return view('Modules\ThemeMng\Views\errors\html\error_404', $previewData);
        }
    }

    /**
     * Returns a fresh session-bound CSRF token for authenticated Vue 3 / HTML AJAX retries.
     *
     * @return ResponseInterface
     */
    public function csrfRefresh(): ResponseInterface
    {
        $this->response->noCache();

        return $this->response->setJSON([
            'status'     => 'ok',
            'csrfToken'  => csrf_token(),
            'csrfHash'   => csrf_hash(),
            'hash'       => csrf_hash(),
            'tokenName'  => csrf_token(),
            'headerName' => config('Security')->headerName,
        ]);
    }

    /**
     * Renders the active Landing Page for guests at `/` or the authenticated Dashboard screen (`/dashboard`).
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        $routePath = strtolower(trim(uri_string(), '/'));
        if (! auth()->loggedIn()) {
            $authenticator = auth('session')->getAuthenticator();
            if (method_exists($authenticator, 'isPending') && $authenticator->isPending()) {
                return redirect()->route('auth-action-show');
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
            'menus'    => $isHostModAllowed('menumng') && $user !== null && $user->can('menumng.access'),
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

        $activeLang   = LayoutViewData::resolveActiveLanguage();
        $systemStatus = [];
        if ($isAdmin) {
            $systemStatus = [
                'engine'            => session()->get('frontend_engine') ?? (setting('Site.defaultEngine') ?? 'html'),
                'lang'              => $activeLang,
                'theme'             => setting('Site.defaultTheme') ?? 'light',
                'maintenanceMode'   => (bool) (setting('Site.maintenanceMode') ?? false),
                'allowRegistration' => (bool) (setting('Site.allowRegistration') ?? true),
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
            'viewFolder'          => $viewFolder,
            'subViewFolder'       => $subViewFolder,
            'activeLang'          => $activeLang,
            'activeBrand'         => $activeBrand,
            'brandColor'          => $brandColor,
            'brandIcon'           => $brandIcon,
            'siteTitle'           => $siteTitle,
            'siteSlogan'          => $siteSlogan,
            'isAdmin'             => $isAdmin,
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
     * Verifies that GET switcher requests are real same-origin/top-level navigations (not prefetch/CSRF subresources).
     *
     * @return bool
     */
    private function isSafeSwitcherRequest(): bool
    {
        if (strtoupper($this->request->getMethod()) === 'POST') {
            return true;
        }

        $purpose = strtolower(trim($this->request->getHeaderLine('Purpose') . ' ' . $this->request->getHeaderLine('Sec-Purpose')));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }

        $fetchSite = strtolower(trim($this->request->getHeaderLine('Sec-Fetch-Site')));
        if ($fetchSite !== '' && ! in_array($fetchSite, ['same-origin', 'same-site', 'none'], true)) {
            return false;
        }

        $fetchDest = strtolower(trim($this->request->getHeaderLine('Sec-Fetch-Dest')));
        if ($fetchDest !== '' && $fetchDest !== 'document') {
            return false;
        }

        return true;
    }

    /**
     * Switches the active frontend engine (`html` | `vue`) according to Central Site Settings policies.
     *
     * @param string $engine Target frontend engine (`'html'` or `'vue'`)
     * @return ResponseInterface
     */
    public function switchEngine(string $engine = 'html'): ResponseInterface
    {
        if (! $this->isSafeSwitcherRequest()) {
            return redirect()->to($this->resolveSafePreviousUrl());
        }

        $allowSwitch = (bool) (setting('Site.allowEngineSwitch') ?? true);
        $supported   = (array) (setting('Site.supportedEngines') ?? ['html', 'vue']);
        $default     = setting('Site.defaultEngine') ?? 'html';

        if (! $allowSwitch) {
            $engine = $default;
        } else {
            $engine = in_array($engine, $supported, true) ? $engine : $default;
        }

        if (function_exists('auth') && auth()->loggedIn()) {
            session()->set('frontend_engine', $engine);
        }

        return redirect()->to($this->resolveSafePreviousUrl());
    }

    /**
     * Resolves a validated same-origin previous URL, falling back to the application root.
     *
     * Prevents CWE-601 Open Redirect, credential/userinfo spoofing, auth/logout traps,
     * and preserves client-side query parameters (such as `?tab=...`) from `Referer`.
     *
     * @return string Safe local redirect target URL
     */
    private function resolveSafePreviousUrl(): string
    {
        $fallback  = (function_exists('auth') && auth()->loggedIn()) ? site_url('/dashboard') : site_url('/');
        $referer   = trim((string) $this->request->getHeaderLine('Referer'));
        $prev      = $referer !== '' ? $referer : trim((string) previous_url());
        if ($prev === '' || str_contains($prev, 'switch-')) {
            return $fallback;
        }

        $targetParts = parse_url($prev);
        $baseParts   = parse_url(site_url('/'));
        if (! is_array($targetParts) || ! is_array($baseParts)) {
            return $fallback;
        }

        if (isset($targetParts['user']) || isset($targetParts['pass'])) {
            return $fallback;
        }

        $scheme = strtolower((string) ($targetParts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return $fallback;
        }

        $targetHost = strtolower((string) ($targetParts['host'] ?? ''));
        $baseHost   = strtolower((string) ($baseParts['host'] ?? ''));
        if ($targetHost === '' || $baseHost === '' || $targetHost !== $baseHost) {
            return $fallback;
        }

        $targetPort = (int) ($targetParts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $baseScheme = strtolower((string) ($baseParts['scheme'] ?? 'http'));
        $basePort   = (int) ($baseParts['port'] ?? ($baseScheme === 'https' ? 443 : 80));
        if ($targetPort !== $basePort) {
            return $fallback;
        }

        $rawPath  = (string) ($targetParts['path'] ?? '/');
        $basePath = rtrim((string) ($baseParts['path'] ?? ''), '/');
        if ($basePath !== '') {
            if ($rawPath === $basePath) {
                $rawPath = '/';
            } elseif (str_starts_with($rawPath, $basePath . '/')) {
                $rawPath = substr($rawPath, strlen($basePath)) ?: '/';
            } else {
                return $fallback;
            }
        }

        $decodedPath = $rawPath;
        for ($pass = 0; $pass < 3; $pass++) {
            $nextPath = rawurldecode($decodedPath);
            if ($nextPath === $decodedPath) {
                break;
            }
            $decodedPath = $nextPath;
        }
        if (preg_match('/[\x00-\x1f\x7f\\\\]/', $decodedPath)) {
            return $fallback;
        }

        $segments = [];
        foreach (explode('/', $decodedPath) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                return $fallback;
            }
            $segments[] = $part;
        }
        while ($segments !== [] && strtolower($segments[0]) === 'index.php') {
            array_shift($segments);
        }
        $cleanRel = implode('/', $segments);

        if ($cleanRel !== '') {
            if (
                preg_match('#^(?:switch-|login/verify-magic-link(?:/|$)|auth/a/(?:handle|verify)(?:/|$))#i', $cleanRel)
                || preg_match('#(?:^|/)(?:logout|csp-report|save|update|store|delete|remove|restore|purge|active|bulk-delete|bulk-restore|revoke|mark-read|mark-all-read|csrf)(?:/|$)#i', $cleanRel)
            ) {
                return $fallback;
            }

            $isLoggedIn = function_exists('auth') && auth()->loggedIn();
            if ($isLoggedIn && preg_match('#^(?:login|register|forgot-password|sifremi-unuttum|magic-link)(?:/|$)#i', $cleanRel)) {
                return $fallback;
            }

            if (preg_match('#^auth/a/show(?:/|$)#i', $cleanRel)) {
                $isPendingAction = function_exists('auth') && auth('session')->getAuthenticator()->isPending();
                if (! $isPendingAction) {
                    return $fallback;
                }
            }
        }

        $query = (string) ($targetParts['query'] ?? '');

        return site_url($cleanRel) . ($query !== '' ? '?' . $query : '');
    }

    /**
     * Switches the active UI language (`tr` | `en` | ...) according to Central Site Settings policies.
     *
     * @param string $lang Target locale code
     * @return ResponseInterface
     */
    public function switchLanguage(string $lang = 'tr'): ResponseInterface
    {
        if (! $this->isSafeSwitcherRequest()) {
            return redirect()->to($this->resolveSafePreviousUrl());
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

        $hasSessionCookie = $this->request->getCookie(config('Session')->cookieName) !== null;
        if (session_status() === PHP_SESSION_ACTIVE || (function_exists('auth') && auth()->loggedIn()) || $hasSessionCookie) {
            session()->set('language', $lang);
            session()->set('lang', $lang);
        }

        $validLocales = array_values(array_unique(array_merge(['en', 'tr'], $supported)));
        $this->request->setValidLocales($validLocales)->setLocale($lang);
        service('language')->setLocale($lang);
        $this->response->setCookie([
            'name'   => 'language',
            'value'  => $lang,
            'expire' => 86400 * 365,
            'path'   => '',
        ]);

        return redirect()
            ->to($this->resolveSafePreviousUrl())
            ->withCookies();
    }
}
