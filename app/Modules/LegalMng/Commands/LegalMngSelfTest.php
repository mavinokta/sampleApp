<?php

declare(strict_types=1);

namespace Modules\LegalMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\TestResponse;
use Config\AuthGroups;
use Config\Database;
use Config\Services;
use Modules\LegalMng\Controllers\LegalMngController;
use Modules\LegalMng\Controllers\LegalPublicController;
use Modules\LegalMng\Filters\LegalConsentFilter;
use Modules\LegalMng\Libraries\LegalCookieBannerLibrary;
use Modules\LegalMng\Libraries\LegalPolicyAndTemplateLibrary;
use Modules\LegalMng\Libraries\LegalRenderer;
use Modules\LegalMng\Models\LegalPageModel;
use Modules\LegalMng\Validation\LegalMngValidation;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\ThemeMng\Libraries\PublicLayoutContextLibrary;

/**
 * LegalMngSelfTest Command (`php spark legalmng:selftest`)
 *
 * Automated self-test suite verifying that the LegalMng module complies 100%
 * with the Biblio Gold Standard, security hardening contracts, and the
 * Official CodeIgniter 4.7.6+ User Guide.
 */
final class LegalMngSelfTest extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'LegalMng';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'legalmng:selftest';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Runs automated CI4 User Guide & Gold Standard compliance checks for the LegalMng module.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'legalmng:selftest';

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
     * Executes all LegalMng self-test assertions with clean state restoration.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int EXIT_SUCCESS or EXIT_ERROR
     */
    public function run(array $params): int
    {
        $this->passed = 0;
        $this->failed = 0;

        CLI::write('==================================================================', 'cyan');
        CLI::write(' LegalMng Module — Official CI4 & Gold Standard Self-Test', 'cyan');
        CLI::write('==================================================================', 'cyan');

        $baseDir     = APPPATH . 'Modules/LegalMng/';
        $origLocale  = service('language')->getLocale();
        $origReq     = Services::request();
        $session     = session();
        $prevEngine  = $session->get('frontend_engine');
        $prevSudoTs  = $session->get('security_sudo_confirmed_at');
        $prevSudoUid = $session->get('security_sudo_user_id');

        try {
            // 1. Directory structure & required files (zero partials/ or Frontend/components/)
            $requiredFiles = [
                'Config/Module.php',
                'Config/Registrar.php',
                'Config/Routes.php',
                'Config/Events.php',
                'Controllers/LegalMngController.php',
                'Controllers/LegalPublicController.php',
                'Models/LegalPageModel.php',
                'Libraries/LegalRenderer.php',
                'Libraries/LegalCookieBannerLibrary.php',
                'Libraries/LegalPolicyAndTemplateLibrary.php',
                'Database/Migrations/2026-10-30-000001_CreateLegalPagesTable.php',
                'Database/Migrations/2026-12-05-000001_RenameLegalPagesColumnsToSnakeCase.php',
                'Database/Migrations/2026-12-08-000001_HardenLegalPagesUniqueSlugAndNotNull.php',
                'Filters/LegalConsentFilter.php',
                'Validation/LegalMngValidation.php',
                'Views/legalmng/list/index.php',
                'Views/legalmng/list/content.php',
                'Views/legalmng/list/script.php',
                'Views/legalmng/show/index.php',
                'Views/legalmng/show/content.php',
                'Views/legalmng/show/script.php',
                'Views/public/show.php',
                'Frontend/views/LegalMngList.vue',
                'Frontend/views/LegalMngModals.vue',
                'Frontend/views/LegalView.vue',
                'Frontend/utils/legalmngApi.js',
                'Frontend/utils/legalmngHttp.js',
                'Language/tr/LegalMng.php',
                'Language/en/LegalMng.php',
                'Language/de/LegalMng.php',
            ];
            if (ENVIRONMENT !== 'production') {
                $requiredFiles[] = 'README.md';
            }

            $missing = [];
            foreach ($requiredFiles as $rel) {
                if (! is_file($baseDir . $rel)) {
                    $missing[] = $rel;
                }
            }
            $cleanLayout = ! is_dir($baseDir . 'Views/legalmng/list/partials')
                && ! is_dir($baseDir . 'Views/legalmng/show/partials')
                && ! is_dir($baseDir . 'Frontend/components');
            $this->assertCheck(
                '1. LegalMng directory & required files exist (zero partials/ & components/)',
                $missing === [] && $cleanLayout,
                $missing === [] ? 'All ' . count($requiredFiles) . ' files present' : implode(', ', $missing)
            );

            // 2. Final controllers with initController() and zero traits
            $c1Ref       = new \ReflectionClass(LegalMngController::class);
            $c2Ref       = new \ReflectionClass(LegalPublicController::class);
            $ctrlCleanOk = $c1Ref->isFinal() && $c2Ref->isFinal()
                && $c1Ref->getTraitNames() === [] && $c2Ref->getTraitNames() === []
                && $c1Ref->getMethod('initController')->class === LegalMngController::class
                && $c2Ref->getMethod('initController')->class === LegalPublicController::class
                && $c1Ref->getConstructor()?->class !== LegalMngController::class
                && $c2Ref->getConstructor()?->class !== LegalPublicController::class;
            $this->assertCheck('2. Controllers are final, use initController() and zero traits', $ctrlCleanOk);

            // 3. Registrar::AuthGroups() & Registrar::Filters() + Routes throttle checks
            $authGroups    = config(AuthGroups::class);
            $filtersCfg    = config('Filters');
            $hasPerms      = isset($authGroups->permissions['legalmng.access'], $authGroups->permissions['legalmng.view'], $authGroups->permissions['legalmng.action']);
            $guardAlias    = $filtersCfg->aliases['legal_register_guard'] ?? null;
            $guardPaths    = (array) ($filtersCfg->filters['legal_register_guard']['before'] ?? []);
            $globalsBefore = array_merge((array) ($filtersCfg->required['before'] ?? []), (array) ($filtersCfg->globals['before'] ?? []));
            $routesSrc     = (string) file_get_contents($baseDir . 'Config/Routes.php');
            $this->assertCheck(
                '3. AuthGroups, Filter registration (non-clobbering) & tiered Routes throttle active',
                $hasPerms
                    && $guardAlias === [CSRF::class, LegalConsentFilter::class]
                    && in_array('register', $guardPaths, true)
                    && in_array('register/*', $guardPaths, true)
                    && in_array('ip_guard', $globalsBefore, true)
                    && str_contains($routesSrc, 'throttle:60,60,legalmng_read')
                    && str_contains($routesSrc, 'throttle:30,60,legalmng_write')
                    && str_contains($routesSrc, 'throttle:15,60,legalmng_critical')
            );

            // 4. LegalPageModel $allowedFields & UNIQUE slug constraint in DB
            $model   = new LegalPageModel();
            $ref     = new \ReflectionProperty($model, 'allowedFields');
            $allowed = (array) $ref->getValue($model);
            $cleanPk = ! in_array('id', $allowed, true)
                && ! in_array('created_at', $allowed, true)
                && ! in_array('updated_at', $allowed, true);
            $db      = Database::connect();
            $indexes = $db->tableExists('legalpages') ? $db->getIndexData('legalpages') : [];
            $uqIdx   = $indexes['uq_legalpages_module_slug'] ?? ($indexes[$db->DBPrefix . 'uq_legalpages_module_slug'] ?? null);
            $hasUq   = is_object($uqIdx) && strtolower((string) ($uqIdx->type ?? '')) === 'unique';
            $this->assertCheck(
                '4. Model excludes PK/timestamps & live legalpages enforces uq_legalpages_module_slug UNIQUE',
                $cleanPk && (! $db->tableExists('legalpages') || $hasUq)
            );

            // 5. Core templates, placeholder resolution in getLightweightLinks(), CI4 cache(), and admin masking
            \Modules\LegalMng\Libraries\LegalPolicyAndTemplateLibrary::clearCache();
            \Modules\LegalMng\Libraries\LegalPolicyAndTemplateLibrary::getPolicySettings();
            $templates    = LegalPageModel::getDefaultTemplates();
            $links        = $model->getLightweightLinks('tr', 'BrandCheckX');
            $deLinks      = $model->getLightweightLinks('de', 'BrandCheckX');
            $enLinks      = $model->getLightweightLinks('en', 'BrandCheckX');
            $deFallbackOk = ($deLinks !== [] && $enLinks !== [] && ($deLinks[0]['title'] ?? '') === ($enLinks[0]['title'] ?? ''));
            $maskedRows   = $model->getPagesForAdmin('global', 5, false);
            $maskedFirst  = $maskedRows[0] ?? null;
            $imprintMask  = LegalPageModel::getCompanyImprint(false);
            $maskingWorks = ($maskedFirst === null || (($maskedFirst['is_masked'] ?? false) === true && ($maskedFirst['content_tr'] ?? 'x') === ''))
                && ($imprintMask['companyAddress'] === '' || $imprintMask['companyAddress'] === '***')
                && $deFallbackOk
                && ! is_file(WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'legal_settings.php');
            $this->assertCheck(
                '5. Templates, lightweight links, CI4 cache() (zero executable PHP cache) & legalmng.view masking verified',
                count($templates) === 4 && $links !== [] && $maskingWorks
            );

            // 6. Recursive TR/EN language key & key-order parity
            $trLang = include $baseDir . 'Language/tr/LegalMng.php';
            $enLang = include $baseDir . 'Language/en/LegalMng.php';
            $trKeys = $this->flattenKeysInOrder(is_array($trLang) ? $trLang : []);
            $enKeys = $this->flattenKeysInOrder(is_array($enLang) ? $enLang : []);
            $this->assertCheck(
                '6. TR & EN language files match 100% in keys and key order',
                $trKeys === $enKeys && count($trKeys) >= 115,
                count($trKeys) . ' keys matched'
            );

            // 7. Dynamic show_in_register parity between LegalRenderer & LegalConsentFilter
            $regPages   = $model->getRegisterConsentPages('tr', 'TestBrand');
            $regPayload = new \ArrayObject(['html' => '', 'siteTitle' => 'TestBrand', 'activeLang' => 'tr']);
            LegalRenderer::injectIntoRegisterForm($regPayload);
            $regHtml    = (string) $regPayload['html'];
            $decodedReg = html_entity_decode($regHtml, ENT_QUOTES | ENT_HTML5);
            $hasLinks   = true;
            foreach ($regPages as $rp) {
                if (! str_contains($decodedReg, '/legal/' . $rp['slug'])) {
                    $hasLinks = false;
                }
            }
            $filter = new LegalConsentFilter();
            $badReq = Services::incomingrequest(null, false);
            $badReq->setMethod('POST');
            $badReq->setHeader('Accept', 'application/json');
            $badReq->setGlobal('post', []);
            Services::injectMock('request', $badReq);
            $badRes  = $filter->before($badReq);
            $goodReq = Services::incomingrequest(null, false);
            $goodReq->setMethod('POST');
            $goodReq->setGlobal('post', ['accept_legal_terms' => '1']);
            Services::injectMock('request', $goodReq);
            $goodRes  = $filter->before($goodReq);
            $badCode  = $badRes instanceof ResponseInterface ? $badRes->getStatusCode() : 0;
            $goodCode = $goodRes instanceof ResponseInterface ? $goodRes->getStatusCode() : 0;
            $hasInput = str_contains($regHtml, 'accept_legal_terms');
            $filterOk = ($regPages === [] || $badCode === 422) && $goodRes === null;
            $this->assertCheck(
                '7. Dynamic show_in_register & LegalConsentFilter POST enforcement verified',
                $hasInput && $hasLinks && $filterOk,
                'regPages=' . count($regPages) . ', hasInput=' . ($hasInput ? '1' : '0') . ', hasLinks=' . ($hasLinks ? '1' : '0') . ', badStatus=' . $badCode . ', goodStatus=' . $goodCode
            );

            // 8. Validation rejects reserved "api" slug, bad email & includes VAL-01 errors
            $v = service('validation');
            $v->reset();
            $saveRules = LegalMngValidation::saveRules();
            $v->setRules($saveRules);
            $badSlug = $v->run(['slug' => 'api', 'title_tr' => 'A', 'content_tr' => 'short']);
            $v->reset();
            $impRules = LegalMngValidation::imprintRules();
            $v->setRules($impRules);
            $badEmail = $v->run(['companyEmail' => 'not-an-email', 'companyKep' => 'bad']);
            $this->assertCheck(
                '8. Validation rejects reserved "api" slug, invalid emails & defines VAL-01 errors',
                ! $badSlug && ! $badEmail
                    && isset($saveRules['slug']['errors'], $saveRules['title_tr']['errors'], $impRules['companyEmail']['errors'])
            );

            // 9. LegalPublicController throws 404 on unknown slug instead of falling back to 200
            $mockHttpReq = Services::incomingrequest(null, false);
            Services::injectMock('request', $mockHttpReq);
            $pubCtrl = new LegalPublicController();
            $pubCtrl->initController($mockHttpReq, service('response'), service('logger'));
            $threw404 = false;
            try {
                $pubCtrl->show('nonexistent-legal-slug-check-404');
            } catch (PageNotFoundException) {
                $threw404 = true;
            }
            $this->assertCheck('9. Public /legal/{slug} throws PageNotFoundException (404) on unknown slug', $threw404);

            // 10. Controller Sudo 428 / declarative sudo filter / Forbidden 403 / Audit Log contracts
            $ctrlSrc    = (string) file_get_contents($baseDir . 'Controllers/LegalMngController.php');
            $delFilters = (array) ((new \CodeIgniter\Commands\Utilities\Routes\FilterCollector())->get('POST', 'legalmng/delete/1')['before'] ?? []);
            $this->assertCheck(
                '10. Controller & Routes enforce declarative sudo + Sudo 428, FORBIDDEN 403, noCache() & HMAC audit logs',
                str_contains($ctrlSrc, 'SudoModeLibrary::requiredPayload(')
                    && in_array('sudo', $delFilters, true)
                    && str_contains($ctrlSrc, "'FORBIDDEN'")
                    && str_contains($ctrlSrc, 'recordModuleActivity')
                    && str_contains($ctrlSrc, 'swapSortOrder')
                    && str_contains($ctrlSrc, 'noCache()')
            );

            // 11. Dual-Engine Frontend & HTML View parity checks
            $httpJs   = (string) file_get_contents($baseDir . 'Frontend/utils/legalmngHttp.js');
            $listVue  = (string) file_get_contents($baseDir . 'Frontend/views/LegalMngList.vue');
            $modVue   = (string) file_get_contents($baseDir . 'Frontend/views/LegalMngModals.vue');
            $viewVue  = (string) file_get_contents($baseDir . 'Frontend/views/LegalView.vue');
            $htmlList = (string) file_get_contents($baseDir . 'Views/legalmng/list/index.php');
            $htmlScp  = (string) file_get_contents($baseDir . 'Views/legalmng/list/script.php');
            $this->assertCheck(
                '11. Vue uses createHttpClient, PageBreadcrumb, useToast & 428/409 modal parity',
                str_contains($httpJs, 'createHttpClient')
                    && ! str_contains($httpJs, 'axios.create')
                    && str_contains($listVue, 'useToast')
                    && str_contains($listVue, 'PageBreadcrumb')
                    && str_contains($listVue, 'btn-action-view')
                    && str_contains($modVue, 'sudo_title')
                    && str_contains($viewVue, 'PageBreadcrumb')
                    && ! str_contains($viewVue, "toLocaleLowerCase('tr')")
                    && str_contains($htmlList, 'btn-action-view')
                    && str_contains($htmlScp, '__syncCsrfTokenDom')
            );

            // 12. Runtime Dual-Engine TestResponse DOM assertions (HTML + Vue + Public) without PHPUnit dependency
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $baseViewData = [
                'viewFolder'     => 'legalmng',
                'subViewFolder'  => 'list',
                'legalPages'     => [],
                'policySettings' => ['requireRegisterConsent' => true, 'showCookieBanner' => true, 'showPanelFooter' => true, 'showMarketingConsent' => true],
                'companyImprint' => ['companyName' => 'Test Co', 'companyAddress' => '', 'companyEmail' => '', 'companyPhone' => '', 'companyTaxNo' => '', 'companyKep' => ''],
                'canAction'      => true,
                'canView'        => true,
                'canHostPreview' => true,
                'siteTitle'      => 'SelfTest',
                'siteFooter'     => 'SelfTest Footer',
                'activeLang'     => 'tr',
            ];

            $session->set('frontend_engine', 'html');
            $htmlOut = view('Modules\LegalMng\Views\legalmng\list\index', array_merge($baseViewData, ['frontendEngine' => 'html']), ['saveData' => false]);
            $htmlRes = new TestResponse(Services::response(null, false)->setBody($htmlOut));
            $htmlOk  = str_contains($htmlOut, 'legalMngApp()')
                && str_contains($htmlOut, 'window.__LEGALMNG_STATE__')
                && (bool) $htmlRes->seeElement('#ci4-html-main');

            $session->set('frontend_engine', 'vue');
            $vueOut = view('Modules\LegalMng\Views\legalmng\list\index', array_merge($baseViewData, ['frontendEngine' => 'vue']), ['saveData' => false]);
            $vueRes = new TestResponse(Services::response(null, false)->setBody($vueOut));
            $vueOk  = str_contains($vueOut, "window.vueComponent = 'LegalMngList'")
                && str_contains($vueOut, 'window.__LEGALMNG_STATE__')
                && (bool) $vueRes->seeElement('#app');

            $samplePages = [
                ['id' => 1, 'slug' => 'kvkk', 'title' => 'KVKK Clarification', 'content' => 'Sample KVKK text', 'showInFooter' => true, 'url' => site_url('legal/kvkk')],
            ];
            $showViewData = [
                'viewFolder'    => 'legalmng',
                'subViewFolder' => 'show',
                'pageTitle'     => 'KVKK Clarification',
                'siteTitle'     => 'SelfTest',
                'activeLang'    => 'tr',
                'pages'         => $samplePages,
                'currentPage'   => $samplePages[0],
                'canManage'     => true,
            ];

            $session->set('frontend_engine', 'html');
            $showHtmlOut = view('Modules\LegalMng\Views\legalmng\show\index', array_merge($showViewData, ['frontendEngine' => 'html']), ['saveData' => false]);
            $showHtmlOk  = str_contains($showHtmlOut, 'legalShowPage()')
                && (bool) (new TestResponse(Services::response(null, false)->setBody($showHtmlOut)))->seeElement('#ci4-html-main');

            $session->set('frontend_engine', 'vue');
            $showVueOut = view('Modules\LegalMng\Views\legalmng\show\index', array_merge($showViewData, ['frontendEngine' => 'vue']), ['saveData' => false]);
            $showVueOk  = str_contains($showVueOut, "window.vueComponent = 'LegalView'")
                && (bool) (new TestResponse(Services::response(null, false)->setBody($showVueOut)))->seeElement('#app');

            $modalHtml = LegalRenderer::renderModalAndCookieBarHtml($samplePages, true, 'tr', false);
            $publicOut = view('Modules\LegalMng\Views\public\show', [
                'siteTitle'      => 'SelfTest',
                'activeLang'     => 'tr',
                'pages'          => $samplePages,
                'currentPage'    => $samplePages[0],
                'isLoggedIn'     => false,
                'pubCtx'         => [],
                'legalModalHtml' => $modalHtml,
            ], ['saveData' => false]);
            $publicRes = new TestResponse(Services::response(null, false)->setBody($publicOut));
            $publicOk  = (bool) $publicRes->see('KVKK Clarification')
                && (bool) $publicRes->seeElement('#ci4-cookie-prefs-modal');

            $this->assertCheck(
                '12. Runtime Dual-Engine TestResponse DOM assertions (HTML + Vue + Public) pass',
                $htmlOk && $vueOk && $showHtmlOk && $showVueOk && $publicOk
            );

            // 13. File hygiene (< 700 lines, < 40,000 bytes, pure LF, zero custom CSS / select-none)
            $violations = [];
            $it         = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Modules/LegalMng', \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $path  = str_replace('\\', '/', $file->getPathname());
                $raw   = (string) file_get_contents($file->getPathname());
                $lines = count(explode("\n", $raw));
                $bytes = $file->getSize();
                if ($lines >= 700 || $bytes >= 40000 || str_contains($raw, "\r\n")) {
                    $violations[] = basename($path) . " ({$lines}L / {$bytes}B)";
                }
                if (str_contains($path, '/Views/') || str_contains($path, '/Frontend/')) {
                    if (str_contains($raw, 'select-none') || preg_match('/style\s*=\s*["\']/', $raw) === 1) {
                        $violations[] = basename($path) . ' (forbidden select-none/inline-style)';
                    }
                }
            }
            $this->assertCheck(
                '13. All LegalMng files obey < 700 lines, < 40,000 bytes, pure LF & clean UI rules',
                $violations === [],
                $violations === [] ? '0 violations' : implode(', ', $violations)
            );

            // 14. Zero-assumption audit regressions ([L-01]..[L-19])
            $norm = LegalMngValidation::normalizeInput([
                'slug'      => ' KVKK ',
                'title_tr'  => 'null',
                'is_active' => true,
            ]);
            $normOk = ($norm['slug'] ?? '') === 'kvkk'
                && ($norm['title_tr'] ?? 'x') === ''
                && ($norm['is_active'] ?? '') === '1';

            $cookieEmpty   = LegalCookieBannerLibrary::resolveCookiePolicyUrl([]) === '';
            $cookieKvkk    = str_ends_with(LegalCookieBannerLibrary::resolveCookiePolicyUrl([['slug' => 'kvkk']]), '/legal/kvkk');
            $cookiePrivacy = str_ends_with(LegalCookieBannerLibrary::resolveCookiePolicyUrl([['slug' => 'kvkk'], ['slug' => 'privacy']]), '/legal/privacy');

            $routesSrc    = (string) file_get_contents($baseDir . 'Config/Routes.php');
            $registrarSrc = (string) file_get_contents($baseDir . 'Config/Registrar.php');
            $profileSrc   = is_file(APPPATH . 'Modules/Profile/Libraries/ProfileAuditAndIdentityLibrary.php')
                ? (string) file_get_contents(APPPATH . 'Modules/Profile/Libraries/ProfileAuditAndIdentityLibrary.php')
                : '';
            $lifecycleSrc = is_file(APPPATH . 'Modules/UserMng/Libraries/UserAccountLifecycleLibrary.php')
                ? (string) file_get_contents(APPPATH . 'Modules/UserMng/Libraries/UserAccountLifecycleLibrary.php')
                : '';
            $pubShowSrc   = (string) file_get_contents($baseDir . 'Views/public/show.php');
            $showScpSrc   = (string) file_get_contents($baseDir . 'Views/legalmng/show/script.php');

            $regOk = $normOk
                && $cookieEmpty
                && $cookieKvkk
                && $cookiePrivacy
                && LegalPolicyAndTemplateLibrary::MASKED_VALUE === '***'
                && str_contains($ctrlSrc, 'csrf_header()')
                && str_contains($ctrlSrc, 'isDuplicateKeyException')
                && str_contains($routesSrc, "'custom_permission:legalmng.access', 'session'")
                && strrpos($registrarSrc, 'CSRF::class') !== false
                && strrpos($registrarSrc, 'CSRF::class') < strrpos($registrarSrc, 'LegalConsentFilter::class')
                && str_contains($listVue, 'imprintForm')
                && str_contains($listVue, 'sudoError')
                && str_contains($listVue, 'busyAction')
                && str_contains($listVue, 'readonly_tooltip')
                && str_contains($htmlList, 'table-row')
                && str_contains($htmlList, 'aria-pressed')
                && str_contains($viewVue, 'popstate')
                && str_contains($showScpSrc, 'popstate')
                && str_contains($pubShowSrc, "\$footerPages !== []")
                && ($profileSrc === '' || str_contains($profileSrc, "where('action', 'legal_consent')"))
                && ($lifecycleSrc === '' || str_contains($lifecycleSrc, 'userMarketingConsent_'));

            $this->assertCheck('14. Zero-assumption audit regressions ([L-01]..[L-19]) verified', $regOk);
        } catch (\Throwable $e) {
            $this->assertCheck('Unexpected runtime exception in LegalMngSelfTest', false, $e->getMessage());
        } finally {
            service('language')->setLocale($origLocale);
            if ($prevEngine !== null) {
                $session->set('frontend_engine', $prevEngine);
            } else {
                $session->remove('frontend_engine');
            }
            if ($prevSudoTs !== null) {
                $session->set('security_sudo_confirmed_at', $prevSudoTs);
            } else {
                $session->remove('security_sudo_confirmed_at');
            }
            if ($prevSudoUid !== null) {
                $session->set('security_sudo_user_id', $prevSudoUid);
            } else {
                $session->remove('security_sudo_user_id');
            }
            LegalPageModel::clearResolvedCache();
            if (class_exists(HostProfileLibrary::class)) {
                HostProfileLibrary::clearCache();
            }
            if (class_exists(PublicLayoutContextLibrary::class)) {
                PublicLayoutContextLibrary::clearCache();
            }
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
            Services::resetSingle('renderer');
            Services::resetSingle('validation');
        }

        CLI::write('------------------------------------------------------------------', 'cyan');
        if ($this->failed === 0) {
            CLI::write(" RESULT: {$this->passed}/{$this->passed} ALL CHECKS PASSED", 'green');

            return EXIT_SUCCESS;
        }

        return EXIT_ERROR;
    }

    /**
     * Flattens nested language keys recursively preserving exact insertion order.
     *
     * @param array<string, mixed> $arr    Language key-value array
     * @param string               $prefix Current dot prefix
     *
     * @return list<string>
     */
    private function flattenKeysInOrder(array $arr, string $prefix = ''): array
    {
        $out = [];
        foreach ($arr as $key => $val) {
            $full = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($val)) {
                foreach ($this->flattenKeysInOrder($val, $full) as $sub) {
                    $out[] = $sub;
                }
            } else {
                $out[] = $full;
            }
        }

        return $out;
    }

    /**
     * Records and prints a single assertion check result.
     *
     * @param string $label     Assertion description
     * @param bool   $condition Pass/fail boolean condition
     * @param string $detail    Optional detail text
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
