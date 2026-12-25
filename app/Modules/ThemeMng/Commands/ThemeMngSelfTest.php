<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\AuthGroups;
use Config\Exceptions;
use Config\Pager;

/**
 * ThemeMngSelfTest Command (`php spark thememng:selftest`)
 *
 * Verifies that the ThemeMng core module (Archetype C — Master Theme, Layout, Pager, Error & Dashboard Shell)
 * complies 100% with the Official CodeIgniter 4 User Guide and Biblio Gold Standard rules.
 */
final class ThemeMngSelfTest extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'ThemeMng';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'thememng:selftest';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Runs automated CI4 User Guide & Gold Standard compliance checks for the ThemeMng module.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'thememng:selftest';

    /**
     * Number of passed checks.
     *
     * @var int
     */
    private int $passed = 0;

    /**
     * Number of failed checks.
     *
     * @var int
     */
    private int $failed = 0;

    /**
     * Executes all ThemeMng self-test assertions.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int `EXIT_SUCCESS` when all checks pass, `EXIT_ERROR` otherwise
     */
    public function run(array $params): int
    {
        $this->passed = 0;
        $this->failed = 0;

        CLI::write('==================================================================', 'cyan');
        CLI::write(' ThemeMng Module — Official CI4 & Gold Standard Self-Test', 'cyan');
        CLI::write('==================================================================', 'cyan');

        $baseDir = APPPATH . 'Modules/ThemeMng/';

        // 1. Directory & Required Files, Size Budget (< 780 lines / < 44,500 bytes), and LF Line Endings Check
        $requiredFiles = [
            'Config/Module.php',
            'Config/Registrar.php',
            'Config/Routes.php',
            'Config/Events.php',
            'Controllers/Home.php',
            'Controllers/WebBaseController.php',
            'Libraries/BrandFaviconSvgLibrary.php',
            'Libraries/LangFlagSvgLibrary.php',
            'Libraries/LayoutViewData.php',
            'Libraries/PublicLayoutContextLibrary.php',
            'Libraries/SidebarThemeLibrary.php',
            'Libraries/ThemeRedirectGuardLibrary.php',
            'Libraries/ThemeVueTranslationLibrary.php',
            'Libraries/ThemeMngSelfTestHelperLibrary.php',
            'Views/layout/tailwind.php',
            'Views/layout/head_assets.php',
            'Views/layout/header.php',
            'Views/layout/header_banners.php',
            'Views/layout/header_engine_theme.php',
            'Views/layout/header_language_switcher.php',
            'Views/layout/header_notification_bell.php',
            'Views/layout/header_user_menu.php',
            'Views/layout/sidebar.php',
            'Views/layout/footer.php',
            'Views/layout/global_delete_modal.php',
            'Views/layout/logo.php',
            'Views/layout/alpine_script.php',
            'Views/layout/tailwind_cdn_fallback.php',
            'Views/landing/fallback.php',
            'Views/pager/tailwind.php',
            'Views/errors/html/error_404.php',
            'Views/errors/html/error_400.php',
            'Views/errors/html/production.php',
            'Views/errors/cli/error_404.php',
            'Views/errors/cli/error_exception.php',
            'Views/errors/cli/production.php',
            'Views/dashboard/main/index.php',
            'Views/dashboard/main/content.php',
            'Views/dashboard/main/script.php',
            'Frontend/views/DashboardView.vue',
            'Language/tr/App.php',
            'Language/en/App.php',
            'Language/de/App.php',
            'Language/tr/ThemeMng.php',
            'Language/en/ThemeMng.php',
            'Language/de/ThemeMng.php',
        ];
        if (ENVIRONMENT !== 'production') {
            $requiredFiles[] = 'README.md';
        }
        $coreShellFiles = [
            ROOTPATH . 'frontend/src/composables/useTheme.js',
            ROOTPATH . 'frontend/src/utils/sidebarTheme.js',
        ];

        $missingFiles = [];
        foreach ($requiredFiles as $rel) {
            if (! is_file($baseDir . $rel)) {
                $missingFiles[] = $rel;
            }
        }
        $budgetScan = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::scanModuleBudget($baseDir, $coreShellFiles);
        $this->assertCheck(
            '1. ThemeMng recursive directory, core helpers, <700L/<40KB budgets & LF endings verified',
            empty($missingFiles) && $budgetScan['ok'],
            empty($missingFiles) ? $budgetScan['detail'] : ('Missing: ' . implode(', ', $missingFiles) . ' | ' . $budgetScan['detail'])
        );

        // 2. Registrar::AuthGroups(), Routing(), Pager(), Exceptions(), and All ThemeMng Routes Check
        $authGroups = config(AuthGroups::class);
        $routingCfg = config(\Config\Routing::class);
        $pagerCfg   = config(Pager::class);
        $excCfg     = config(Exceptions::class);
        $getRoutes  = service('routes')->getRoutes('GET');
        $postRoutes = service('routes')->getRoutes('POST');
        $rootTarget = $getRoutes['/'] ?? ($getRoutes[''] ?? null);
        $hasRootRt  = is_string($rootTarget) && str_contains($rootTarget, 'Modules\\ThemeMng\\Controllers\\Home::index');
        $hasRoutes  = isset(
            $getRoutes['dashboard'],
            $getRoutes['dashboard/csrf'],
            $getRoutes['i18n/([^/]+)/([^/]+)'],
            $getRoutes['landing'],
            $getRoutes['landing/([^/]+)'],
            $getRoutes['preview-page/([^/]+)'],
            $getRoutes['switch-language/([^/]+)'],
            $postRoutes['switch-engine/([^/]+)'],
            $postRoutes['switch-language/([^/]+)']
        ) && ! isset($getRoutes['switch-engine/([^/]+)']);
        $hasReg = isset($authGroups->permissions['theme.access'], $authGroups->permissions['theme.action'], $authGroups->permissions['theme.view'])
            && $routingCfg->defaultNamespace === 'Modules\\ThemeMng\\Controllers'
            && isset($pagerCfg->templates['tailwind'])
            && str_contains($pagerCfg->templates['tailwind'], 'ThemeMng')
            && str_contains($excCfg->errorViewPath, 'ThemeMng')
            && $hasRootRt
            && $hasRoutes;
        $this->assertCheck(
            '2. Registrar::AuthGroups(), Routing(), Pager(), Exceptions() & all ThemeMng routes active',
            $hasReg,
            $hasReg ? 'Routing defaultNamespace, tailwind pager, errorViewPath, GET/POST switchers, /dashboard/csrf & theme.* active' : 'Registrar or route check failed'
        );

        // 3. Official CSRF Meta Tag in Master Layout (Views/layout/tailwind.php)
        $layoutContent = (string) file_get_contents($baseDir . 'Views/layout/tailwind.php');
        $hasCsrfMeta   = str_contains($layoutContent, 'csrf_meta()');
        $this->assertCheck(
            '3. Master layout (Views/layout/tailwind.php) outputs official CI4 csrf_meta()',
            $hasCsrfMeta,
            $hasCsrfMeta ? 'csrf_meta() active' : 'Missing csrf_meta()'
        );

        // 4. Dual-Engine Guard & Zero Partials in Dashboard View
        $dashIndex = (string) file_get_contents($baseDir . 'Views/dashboard/main/index.php');
        $hasDual   = str_contains($dashIndex, "\$currentEngine === 'vue'")
            && ! is_dir($baseDir . 'Views/dashboard/main/partials');
        $this->assertCheck(
            '4. Dashboard view (Views/dashboard/main/index.php) enforces Dual-Engine guard with zero partials',
            $hasDual,
            $hasDual ? 'HTML + Vue 3 SPA guard active & zero partials' : 'Missing dual-engine guard or partials dir exists'
        );

        // 5. Zero Raw Superglobals in Home Controller
        $homeSrc  = (string) file_get_contents($baseDir . 'Controllers/Home.php');
        $codeOnly = '';
        foreach (token_get_all($homeSrc) as $tok) {
            if (is_array($tok) && in_array($tok[0], [\T_COMMENT, \T_DOC_COMMENT], true)) {
                continue;
            }
            $codeOnly .= is_array($tok) ? $tok[1] : $tok;
        }
        $hasSuperglobals = (bool) preg_match('/\$_(GET|POST|REQUEST|SERVER)\b/', $codeOnly);
        $this->assertCheck(
            '5. Zero raw superglobals ($_GET/$_POST/$_SERVER) in ThemeMng\Controllers\Home',
            ! $hasSuperglobals,
            ! $hasSuperglobals ? '100% CI4 IncomingRequest API used' : 'Found raw superglobal'
        );

        // 6. Recursive Language Key Parity & Order Check (TR & EN across ThemeMng & App)
        $trLang  = (array) (include $baseDir . 'Language/tr/ThemeMng.php');
        $enLang  = (array) (include $baseDir . 'Language/en/ThemeMng.php');
        $trApp   = (array) (include $baseDir . 'Language/tr/App.php');
        $enApp   = (array) (include $baseDir . 'Language/en/App.php');
        $flatten = static function (array $arr, string $prefix = '') use (&$flatten): array {
            $out = [];
            foreach ($arr as $k => $v) {
                $key = $prefix === '' ? (string) $k : $prefix . '.' . $k;
                if (is_array($v)) {
                    $out += $flatten($v, $key);
                } else {
                    $out[$key] = $v;
                }
            }

            return $out;
        };
        $langOk = array_keys($flatten($trLang)) === array_keys($flatten($enLang))
            && array_keys($flatten($trApp)) === array_keys($flatten($enApp));
        $this->assertCheck(
            '6. Language files (TR & EN) have 100% recursive key parity (ThemeMng & App)',
            $langOk,
            $langOk ? (count($flatten($trLang)) . ' ThemeMng + ' . count($flatten($trApp)) . ' App leaf keys matched') : 'Recursive key mismatch'
        );

        // 7. Official CI4 TestResponse & DOMParser Runtime View Check (`testing/response.html`) with Session Isolation
        $origReq    = service('request');
        $origLocale = service('language')->getLocale();
        $hadEngine  = session()->has('frontend_engine');
        $prevEngine = session()->get('frontend_engine');
        try {
            \Config\Services::injectMock('request', \Config\Services::incomingrequest(null, false));
            \Config\Services::resetSingle('security');

            $commonDashData = [
                'viewFolder'          => 'dashboard',
                'subViewFolder'       => 'main',
                'activeLang'          => 'tr',
                'activeBrand'         => 'default',
                'brandColor'          => 'violet',
                'brandIcon'           => 'pi pi-th-large',
                'siteTitle'           => 'SelfTest Portal',
                'siteSlogan'          => 'Modular Portal',
                'isAdmin'             => true,
                'adminShortcuts'      => ['users' => true, 'roles' => true, 'modules' => true, 'menus' => true, 'settings' => true, 'audit' => true],
                'userSummary'         => ['username' => 'tester', 'groupTitle' => 'Admin', 'canAnnouncements' => true, 'canSupport' => true],
                'stats'               => ['users' => 12, 'active_modules' => 8, 'core_modules' => 8],
                'recentLogs'          => [],
                'systemStatus'        => ['engine' => 'html', 'maintenanceMode' => false, 'allowRegistration' => true],
                'moduleDashboardTabs' => [],
                'initialTab'          => 'overview',
                'flashError'          => 'Access Denied Flash Test',
                'flashSuccess'        => '',
            ];

            session()->set('frontend_engine', 'html');
            $htmlOut  = view('Modules\ThemeMng\Views\dashboard\main\index', array_merge($commonDashData, [
                'frontendEngine' => 'html',
            ]), ['saveData' => false]);
            $htmlResp = clone service('response');
            $htmlResp->setStatusCode(200)->setBody($htmlOut);
            $trHtml = new \CodeIgniter\Test\TestResponse($htmlResp);

            session()->set('frontend_engine', 'vue');
            $vueOut  = view('Modules\ThemeMng\Views\dashboard\main\index', array_merge($commonDashData, [
                'frontendEngine' => 'vue',
            ]), ['saveData' => false]);
            $vueResp = clone service('response');
            $vueResp->setStatusCode(200)->setBody($vueOut);
            $trVue = new \CodeIgniter\Test\TestResponse($vueResp);

            $htmlDecoded = html_entity_decode($htmlOut, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $vueDecoded  = html_entity_decode($vueOut, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $pagerHtml   = service('pager')->makeLinks(2, 10, 45, 'tailwind');
            $domOk       = $trHtml->isOK()
                && $trHtml->seeElement('#ci4-html-main')
                && $trHtml->seeXPath('//meta[@name="' . csrf_header() . '"]')
                && $trHtml->see('Access Denied Flash Test')
                && str_contains($htmlDecoded, '/dist/assets/alpine-')
                && ! str_contains($htmlDecoded, 'cdn.jsdelivr.net')
                && str_contains($pagerHtml, 'aria-label=')
                && $trVue->isOK()
                && $trVue->seeElement('#app')
                && $trVue->dontSeeElement('#ci4-html-main')
                && str_contains($vueOut, 'window.__TRANSLATIONS__ = window.__TRANSLATIONS__ || {};')
                && (bool) preg_match('#<script\s+nonce="[^"]+"\s+defer\s+src="[^"]*/i18n/[a-z]{2,5}/thememng\.[a-f0-9]{16}\.js"></script>#', $vueDecoded)
                && str_contains($vueOut, "window.vueComponent = 'DashboardView'")
                && str_contains($vueOut, 'Access Denied Flash Test');

            $this->assertCheck(
                '7. Official CI4 TestResponse & DOMParser runtime View + Pager + Flash verification (HTML & Vue SPA modes)',
                $domOk,
                $domOk ? 'HTML/Vue dashboard DOM, flash error alert, CSRF meta & tailwind pager aria-labels verified' : 'DOM assertion failed'
            );
        } catch (\Throwable $e) {
            $this->assertCheck('7. Official CI4 TestResponse & DOMParser runtime View + Pager + Flash verification', false, $e->getMessage());
        } finally {
            \Config\Services::injectMock('request', $origReq);
            \Config\Services::resetSingle('security');
            service('language')->setLocale($origLocale);
            \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
            if ($hadEngine) {
                session()->set('frontend_engine', $prevEngine);
            } else {
                session()->remove('frontend_engine');
            }
        }

        // 8. Error Views (`error_400`, `error_404`, `production`) render cleanly via non-View ExceptionHandler include
        $origReqErr    = service('request');
        $origLocaleErr = service('language')->getLocale();
        try {
            \Config\Services::injectMock('request', \Config\Services::incomingrequest(null, false));
            \Config\Services::resetSingle('security');

            $dummyHandler = new class {
                /**
                 * Evaluates an error template via raw `include`, matching `BaseExceptionHandler::render()`.
                 *
                 * @param string $filePath Error template path
                 *
                 * @return string
                 */
                public function renderFile(string $filePath): string
                {
                    $message = 'SelfTest Error';
                    ob_start();
                    include $filePath;

                    return (string) ob_get_clean();
                }
            };

            $errorFiles = ['error_400.php', 'error_404.php', 'production.php'];
            $errOk      = true;
            foreach ($errorFiles as $ef) {
                $html = $dummyHandler->renderFile($baseDir . 'Views/errors/html/' . $ef);
                if (! str_contains($html, '<!DOCTYPE html>') || ! str_contains($html, '</html>')) {
                    $errOk = false;
                }
            }

            $this->assertCheck(
                '8. Error views (error_400, error_404, production) render under non-View ExceptionHandler context',
                $errOk,
                $errOk ? '3/3 HTML error views rendered without View::$this binding' : 'One or more error views failed'
            );
        } catch (\Throwable $e) {
            $this->assertCheck(
                '8. Error views (error_400, error_404, production) render under non-View ExceptionHandler context',
                false,
                $e->getMessage()
            );
        } finally {
            \Config\Services::injectMock('request', $origReqErr);
            \Config\Services::resetSingle('security');
            service('language')->setLocale($origLocaleErr);
            \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
        }

        // 9. Color theme whitelist validation and zero-FOUC propagation via LayoutViewData
        $origLocaleColor = service('language')->getLocale();
        $allValidColors  = true;
        foreach (\Modules\ThemeMng\Libraries\LayoutViewData::COLOR_THEMES as $ctKey) {
            if (\Modules\ThemeMng\Libraries\LayoutViewData::resolveValidColorTheme($ctKey) !== $ctKey) {
                $allValidColors = false;
            }
        }
        $fallbackColorOk = \Modules\ThemeMng\Libraries\LayoutViewData::resolveValidColorTheme('Neon_Theme') === 'Blue_Theme';
        $layoutBuilt     = \Modules\ThemeMng\Libraries\LayoutViewData::build('tr', 'html');
        $publicCtxBuilt  = \Modules\ThemeMng\Libraries\LayoutViewData::resolvePublicContext();
        service('language')->setLocale($origLocaleColor);
        \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
        $colorOk = $allValidColors
            && $fallbackColorOk
            && isset($layoutBuilt['siteDefaultLanguage'])
            && in_array($layoutBuilt['siteColorTheme'] ?? '', \Modules\ThemeMng\Libraries\LayoutViewData::COLOR_THEMES, true)
            && in_array($publicCtxBuilt['siteColorTheme'] ?? '', \Modules\ThemeMng\Libraries\LayoutViewData::COLOR_THEMES, true);
        $this->assertCheck(
            '9. LayoutViewData validates 6 TailwindAdmin color themes and exposes siteColorTheme in build & public contexts',
            $colorOk,
            $colorOk ? '6 official themes + Blue_Theme fallback verified' : 'Color theme resolution failed'
        );

        // 10. Dual-Engine Sidebar Submenu Icon & Color Parity (`sidebar.php` + `AppSidebar.vue`)
        $sidebarHtmlTpl = (string) file_get_contents($baseDir . 'Views/layout/sidebar.php');
        $sidebarVueTpl  = (string) file_get_contents(ROOTPATH . 'frontend/src/components/layout/AppSidebar.vue');
        $hasIconBinding = str_contains($sidebarHtmlTpl, '$mapToPrimeIcon($item[\'icon\']')
            && str_contains($sidebarHtmlTpl, '$getSubItemBtnClass($itemColor')
            && ! str_contains($sidebarHtmlTpl, 'w-2 h-2 rounded-full')
            && str_contains($sidebarVueTpl, 'mapToPrimeIcon(item.icon')
            && str_contains($sidebarVueTpl, 'getSubItemBtnClass(')
            && ! str_contains($sidebarVueTpl, 'w-2 h-2 rounded-full');

        $sidebarRendered = view('Modules\ThemeMng\Views\layout\sidebar', array_merge($layoutBuilt, [
            'dynamicMenuGroups' => [
                [
                    'title'      => 'Test Group',
                    'icon'       => 'pi pi-cog',
                    'color'      => 'brand',
                    'route_path' => '',
                    'items'      => [
                        [
                            'name'  => 'Menu Lang Test',
                            'path'  => '/menumng',
                            'icon'  => 'pi pi-globe',
                            'color' => 'sky',
                        ],
                    ],
                ],
            ],
        ]), ['saveData' => false]);

        $submenuIconsOk = $hasIconBinding
            && str_contains($sidebarRendered, 'pi-globe')
            && str_contains($sidebarRendered, 'bg-lightinfo')
            && str_contains($sidebarRendered, 'text-info')
            && str_contains($sidebarRendered, 'Menu Lang Test');

        $this->assertCheck(
            '10. Sidebar submenu items render assigned PrimeIcons & colors in both HTML & Vue 3 shells',
            $submenuIconsOk,
            $submenuIconsOk ? 'Dynamic submenu icons & colors (pi-globe, sky/info) verified in sidebar.php & AppSidebar.vue' : 'Submenu icon/color binding or render check failed'
        );

        // 11. Hybrid HTML Fallback Restore & Menu Active Path Parity
        $hadEngine2  = session()->has('frontend_engine');
        $prevEngine2 = session()->get('frontend_engine');
        try {
            session()->set('frontend_engine', 'vue');
            \Modules\ThemeMng\Libraries\LayoutViewData::activateHybridFallback();
            $midEngine = session()->get('frontend_engine');
            \Modules\ThemeMng\Libraries\LayoutViewData::restoreHybridFallback();
            $afterEngine = session()->get('frontend_engine');
        } finally {
            if ($hadEngine2) {
                session()->set('frontend_engine', $prevEngine2);
            } else {
                session()->remove('frontend_engine');
            }
        }

        $resolveGroupMethod = new \ReflectionMethod(
            \Modules\ThemeMng\Libraries\LayoutViewData::class,
            'resolveActiveMenuGroupIndex'
        );
        $sampleGroups = [
            [
                'route_path' => '',
                'items'      => [
                    ['path' => '/bibliobook'],
                ],
            ],
        ];
        $matchedGroupIdx   = $resolveGroupMethod->invoke(null, $sampleGroups, 'bibliobook/trash');
        $unmatchedGroupIdx = $resolveGroupMethod->invoke(null, $sampleGroups, 'profile');

        $menuParityOk = \Modules\ThemeMng\Libraries\LayoutViewData::isMenuPathActive('dashboard', '/') === true
            && \Modules\ThemeMng\Libraries\LayoutViewData::isMenuPathActive('bibliobook/trash', '/bibliobook') === true
            && $matchedGroupIdx === 0
            && $unmatchedGroupIdx === -1
            && ($midEngine ?? '') === 'html'
            && ($afterEngine ?? '') === 'vue';

        $this->assertCheck(
            '11. Hybrid fallback engine lifecycle & sidebar route active-state parity verified',
            $menuParityOk,
            $menuParityOk
                ? 'activate/restoreHybridFallback, / <-> dashboard, /trash & activeGroupIdx=-1 verified'
                : 'Mismatch: mid=' . ($midEngine ?? '') . ' after=' . ($afterEngine ?? '') . ' matched=' . (string) $matchedGroupIdx . ' unmatched=' . (string) $unmatchedGroupIdx
        );

        // 12. Redirect guard (/logout & CWE-601 protection, prefetch rejection) & landing segment logo context
        $origReqPrev    = service('request');
        $origLocalePrev = service('language')->getLocale();
        $redirectOk     = false;
        $landingSegOk   = false;
        try {
            $redirectOk = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verifyRedirectGuard();

            $segReq = \Config\Services::incomingrequest(null, false);
            $segReq->getUri()->setPath('landing/default');
            \Config\Services::injectMock('request', $segReq);
            $segCtx       = \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::resolvePublicContext();
            $landingSegOk = ($segCtx['previewTheme'] ?? '') === 'default';
        } catch (\Throwable $e) {
            $redirectOk   = false;
            $landingSegOk = false;
        } finally {
            \Config\Services::resetSingle('uri');
            \Config\Services::injectMock('request', $origReqPrev);
            \Config\Services::resetSingle('security');
            service('language')->setLocale($origLocalePrev);
            \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
        }

        $this->assertCheck(
            '12. Redirect path normalization, prefetch guard & /landing/{theme} segment context verified',
            $redirectOk && $landingSegOk,
            ($redirectOk && $landingSegOk)
                ? '/logout & external redirect vectors blocked, prefetch rejected & /landing/default resolved'
                : 'redirectOk=' . ($redirectOk ? '1' : '0') . ' landingSegOk=' . ($landingSegOk ? '1' : '0')
        );

        // 13..17. Behavioral Regression Suite (`ThemeMngSelfTestHelperLibrary`)
        $csrfCheck = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verifyCsrfRefreshContract();
        $this->assertCheck('13. Home::csrfRefresh() token, dynamic header & no-store contract verified', $csrfCheck['ok'], $csrfCheck['detail']);

        $notFoundCheck = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verify404OverrideContract();
        $this->assertCheck('13b. Routing::$override404 -> Home::show404 HTML/JSON 404 contract verified', $notFoundCheck['ok'], $notFoundCheck['detail']);

        $engineCheck = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verifyEngineResolutionAndHybridRestore();
        $this->assertCheck('14. LayoutViewData::resolveActiveEngine(), null-session hybrid restore & engine lock verified', $engineCheck['ok'], $engineCheck['detail']);

        $previewCheck = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verifyPreviewPageAndLayout();
        $this->assertCheck('15. Home::previewPage(maintenance) TailwindAdmin layout & unknown 404 status verified', $previewCheck['ok'], $previewCheck['detail']);

        $pubCtxCheck = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verifyPublicContextGoogleLoginAndCacheClear();
        $this->assertCheck('16. PublicLayoutContextLibrary Site.allowGoogleLogin & system.cache_cleared verified', $pubCtxCheck['ok'], $pubCtxCheck['detail']);

        $bellDashCheck = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verifyNotificationBellAndCustomRoleDashboard();
        $this->assertCheck('17. Notification bell URL sanitization/ARIA & custom-role Dashboard audit grid verified', $bellDashCheck['ok'], $bellDashCheck['detail']);

        $vueShellCheck = \Modules\ThemeMng\Libraries\ThemeMngSelfTestHelperLibrary::verifyCoreVueShellIntegrity(
            ROOTPATH . 'frontend/src',
            ROOTPATH . 'frontend/vite.config.js'
        );
        $this->assertCheck('18. Core Vue 3 MPA shell (frontend/src) budgets, security & ARIA parity verified', $vueShellCheck['ok'], $vueShellCheck['detail']);

        // 19. Stock CI4 BaseController/Routes SHA-256 parity & WebBaseController Reflection-free session-key contract
        $webBaseRef   = new \ReflectionClass(\Modules\ThemeMng\Controllers\WebBaseController::class);
        $homeInstance = new \Modules\ThemeMng\Controllers\Home();
        $sessKeyRef   = new \ReflectionMethod(\Modules\ThemeMng\Controllers\WebBaseController::class, 'getSessionKey');
        $viewPropRef  = new \ReflectionProperty(\Modules\ThemeMng\Controllers\WebBaseController::class, 'viewFolder');
        $viewPropRef->setValue($homeInstance, 'thememngpanel');
        $derivedKey = (string) $sessKeyRef->invoke($homeInstance, 'Like');
        $viewPropRef->setValue($homeInstance, 'thememng');
        $exactKey   = (string) $sessKeyRef->invoke($homeInstance, 'Where');
        $stockBaseOk = hash_file('sha256', APPPATH . 'Controllers/BaseController.php') === hash_file('sha256', ROOTPATH . 'vendor/codeigniter4/framework/app/Controllers/BaseController.php')
            && hash_file('sha256', APPPATH . 'Config/Routes.php') === hash_file('sha256', ROOTPATH . 'vendor/codeigniter4/framework/app/Config/Routes.php')
            && $webBaseRef->isAbstract()
            && $webBaseRef->getParentClass() !== false
            && $webBaseRef->getParentClass()->getName() === \CodeIgniter\Controller::class
            && $derivedKey === 'panelDataLike'
            && $exactKey === 'thememngDataWhere';
        $this->assertCheck(
            '19. Stock BaseController.php & Routes.php SHA-256 parity + WebBaseController session-key contract verified',
            $stockBaseOk,
            $stockBaseOk ? '100% stock CI4 BaseController/Routes + panelDataLike & thememngDataWhere verified' : 'Stock SHA-256 or WebBaseController contract mismatch'
        );

        // 20. BrandFaviconSvgLibrary dynamic palette/module SVG generation, fail-closed XSS guard & Home::favicon()
        $corePurpleSvg = \Modules\ThemeMng\Libraries\BrandFaviconSvgLibrary::buildSvg(['moduleKey' => 'core'], 'Purple_Theme', 'CI4Shield');
        $biblioSkySvg  = \Modules\ThemeMng\Libraries\BrandFaviconSvgLibrary::buildSvg(['moduleKey' => 'biblio', 'color' => 'sky', 'icon' => 'pi pi-book'], 'Blue_Theme', 'Biblio');
        $xssBlockedSvg = \Modules\ThemeMng\Libraries\BrandFaviconSvgLibrary::buildSvg([
            'moduleKey'  => 'evil',
            'faviconSvg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        ], 'Blue_Theme', 'Evil');
        $favReq  = \Config\Services::incomingrequest(null, false);
        $favResp = \Config\Services::response(null, false);
        $favHome = new \Modules\ThemeMng\Controllers\Home();
        $favHome->initController($favReq, $favResp, \Config\Services::logger());
        $favOut = $favHome->favicon();
        \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
        $faviconOk = str_contains($corePurpleSvg, '#763EBD')
            && str_contains($biblioSkySvg, '#0EA5E9')
            && ! str_contains($xssBlockedSvg, '<script')
            && $favOut->getStatusCode() === 200
            && str_contains($favOut->getHeaderLine('Content-Type'), 'image/svg+xml')
            && str_starts_with((string) $favOut->getBody(), '<svg');
        $this->assertCheck(
            '20. Dynamic BrandFaviconSvgLibrary (core palettes, module icons, XSS guard) & GET /favicon.svg verified',
            $faviconOk,
            $faviconOk ? 'Purple_Theme, Biblio sky book, fail-closed SVG sanitizer & image/svg+xml verified' : 'BrandFaviconSvgLibrary or Home::favicon() failed'
        );

        // 21. ZeroBuildHtmlFallback.vue CSP nonce gate & A3a self-hosted Alpine bundle (zero cdn.jsdelivr.net)
        $fallbackSrc      = (string) file_get_contents(ROOTPATH . 'frontend/src/components/common/ZeroBuildHtmlFallback.vue');
        $alpineTagDecoded = html_entity_decode(view('Modules\ThemeMng\Views\layout\alpine_script', [], ['saveData' => false]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $fallbackCspOk    = str_contains($fallbackSrc, 'getActiveDocumentNonce')
            && str_contains($fallbackSrc, 'extractNonceFromCspHeaders')
            && str_contains($fallbackSrc, 'isTrustedInlineScript')
            && str_contains($fallbackSrc, 'parsedNonce === trustedNonce')
            && ! str_contains($fallbackSrc, 'cdn.jsdelivr.net')
            && str_contains($alpineTagDecoded, '/dist/assets/alpine-')
            && ! str_contains($alpineTagDecoded, 'cdn.jsdelivr.net');
        $this->assertCheck(
            '21. ZeroBuildHtmlFallback.vue CSP nonce gate & self-hosted /dist/assets/alpine-*.js loader verified',
            $fallbackCspOk,
            $fallbackCspOk ? 'Nonce-matching gate + self-hosted Alpine Vite bundle (0 cdn.jsdelivr.net) verified' : 'CSP nonce or self-hosted Alpine check failed'
        );

        // 22. Cacheable content-hashed Vue 3 i18n bundle endpoint (`GET /i18n/{locale}/{scope}.{hash}.js`, DEBT-12)
        $i18nOk = false;
        try {
            $mods   = \Modules\ModuleMng\Libraries\ModuleManager::getInstalledModules();
            $bundle = \Modules\ThemeMng\Libraries\ThemeVueTranslationLibrary::resolveCompiledBundle('tr', 'thememng', $mods);
            $spec   = 'thememng.' . $bundle['hash'] . '.js';
            $mkCtl  = static function (?string $ifNoneMatch = null): array {
                $r = \Config\Services::incomingrequest(null, false);
                if ($ifNoneMatch !== null) {
                    $r->setHeader('If-None-Match', $ifNoneMatch);
                }
                $resp = \Config\Services::response(null, false);
                $ctl  = new \Modules\ThemeMng\Controllers\Home();
                $ctl->initController($r, $resp, \Config\Services::logger());

                return [$ctl, $resp];
            };
            [$ctl200] = $mkCtl();
            $out200   = $ctl200->translationsBundle('tr', $spec);
            $cc200    = $out200->getHeaderLine('Cache-Control');
            [$ctl304] = $mkCtl('"' . $bundle['hash'] . '"');
            $out304   = $ctl304->translationsBundle('tr', $spec);
            [$ctlSkw] = $mkCtl();
            $outSkw   = $ctlSkw->translationsBundle('tr', 'thememng.0000000000000000.js');
            $bad404   = 0;
            foreach ([['zz', $spec], ['tr', 'nonexistent_mod.' . $bundle['hash'] . '.js']] as [$bl, $bs]) {
                try {
                    [$ctlBad] = $mkCtl();
                    $ctlBad->translationsBundle($bl, $bs);
                } catch (\CodeIgniter\Exceptions\PageNotFoundException $e) {
                    $bad404++;
                }
            }
            \CodeIgniter\Events\Events::trigger('system.cache_cleared');
            $i18nOk = $out200->getStatusCode() === 200
                && str_contains($out200->getHeaderLine('Content-Type'), 'application/javascript')
                && str_contains($cc200, 'public') && str_contains($cc200, 'max-age=31536000') && str_contains($cc200, 'immutable')
                && ! str_contains($cc200, 'public=1') && ! str_contains($cc200, 'immutable=1')
                && $out200->getHeaderLine('ETag') === '"' . $bundle['hash'] . '"'
                && $out200->getHeaderLine('Vary') === 'Host'
                && str_starts_with((string) $out200->getBody(), 'window.__TRANSLATIONS__=Object.assign(')
                && $out304->getStatusCode() === 304 && (string) $out304->getBody() === ''
                && $outSkw->getStatusCode() === 200 && str_contains(strtolower($outSkw->getHeaderLine('Cache-Control')), 'no-store')
                && $bad404 === 2;
        } catch (\Throwable $e) {
            $i18nOk = false;
        }
        $this->assertCheck(
            '22. Cacheable content-hashed /i18n/{locale}/{scope}.{hash}.js bundle (immutable, 304 ETag, skew no-store, 404) verified',
            $i18nOk,
            $i18nOk ? '200 immutable + ETag + Vary: Host, 304 If-None-Match, skew no-store & 404 guards verified' : 'i18n bundle contract failed'
        );

        CLI::write('------------------------------------------------------------------', 'cyan');
        if ($this->failed === 0) {
            CLI::write(" RESULT: {$this->passed}/{$this->passed} ALL CHECKS PASSED", 'green');

            return EXIT_SUCCESS;
        }

        CLI::write(" RESULT: {$this->passed} passed, {$this->failed} failed", 'red');

        return EXIT_ERROR;
    }

    /**
     * Records and prints one self-test check result.
     *
     * @param string $label     Check description
     * @param bool   $condition Whether the check passed
     * @param string $detail    Optional detail message
     *
     * @return void
     */
    private function assertCheck(string $label, bool $condition, string $detail = ''): void
    {
        if ($condition) {
            $this->passed++;
            CLI::write(" [PASS] {$label}" . ($detail !== '' ? " — {$detail}" : ''), 'green');
        } else {
            $this->failed++;
            CLI::write(" [FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : ''), 'red');
        }
    }
}
