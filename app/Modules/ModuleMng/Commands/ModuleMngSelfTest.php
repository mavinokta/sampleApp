<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\TestResponse;
use Config\AuthGroups;
use Config\Services;
use Modules\ModuleMng\Controllers\ModuleMngController;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Libraries\ModuleMngSelfTestHelperLibrary;

/**
 * ModuleMngSelfTest Command (`php spark modulemng:selftest`)
 *
 * Verifies that the ModuleMng module (Archetype C — System Orchestrator & Module Lifecycle)
 * complies 100% with the Official CodeIgniter 4 User Guide, Shield RBAC, Sudo Mode,
 * Dual-Engine DOM parity, behavioral regressions, and file-budget standards.
 */
final class ModuleMngSelfTest extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'ModuleMng';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'modulemng:selftest';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Runs automated CI4 User Guide, RBAC, Sudo Mode, behavioral, and Dual-Engine compliance checks for ModuleMng.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'modulemng:selftest';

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
     * Execute the ModuleMng self-test suite.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int Exit code
     */
    public function run(array $params): int
    {
        $this->passed = 0;
        $this->failed = 0;

        CLI::write('==================================================================', 'cyan');
        CLI::write(' ModuleMng Module — Official CI4 & Gold Standard Self-Test', 'cyan');
        CLI::write('==================================================================', 'cyan');

        $baseDir = APPPATH . 'Modules/ModuleMng/';

        // 1. Directory & File Structure Check
        $requiredFiles = [
            'Config/Module.php', 'Config/Registrar.php', 'Config/Routes.php', 'Config/Events.php',
            'Controllers/ModuleMngController.php', 'Models/SystemModuleModel.php', 'Models/SystemActivityLogModel.php',
            'Libraries/ModuleManager.php', 'Libraries/ModularFileLocator.php', 'Libraries/ModuleLifecycleLibrary.php',
            'Libraries/ModuleSyncSetupLibrary.php', 'Libraries/ModuleAddTabsLibrary.php', 'Libraries/ModuleUserTabsLibrary.php',
            'Libraries/ModuleRbacStatusLibrary.php', 'Libraries/ModuleDiscoveryLibrary.php', 'Libraries/ModuleTopologyLibrary.php', 'Libraries/ModuleMetadataOpsLibrary.php',
            'Libraries/ModulePermissionMetaLibrary.php', 'Libraries/ModuleViewPayloadLibrary.php',
            'Libraries/ModuleScaffoldTemplateLibrary.php', 'Libraries/ModuleMngSelfTestHelperLibrary.php',
            'Libraries/AuditLogIntegrityLibrary.php', 'Libraries/Ci4AuditManifestValidationLibrary.php',
            'Libraries/Ci4AuditSecurityAndParityLibrary.php', 'Libraries/Ci4AuditBackendLayersLibrary.php',
            'Libraries/Ci4AuditDatabaseAndMvcLibrary.php', 'Libraries/Ci4AuditCoreChecksLibrary.php',
            'Validation/ModuleMngValidation.php', 'Views/modulemng/index.php', 'Views/modulemng/content.php',
            'Views/modulemng/helpers_script.php', 'Views/modulemng/script.php', 'Views/modulemng/system_tab.php',
            'Views/modulemng/audit_tab.php', 'Views/modulemng/perm_users_modal.php',
            'Views/modulemng/edit/index.php', 'Views/modulemng/edit/script.php',
            'Frontend/views/ModuleMngView.vue', 'Frontend/views/ModuleMngTablePanel.vue',
            'Frontend/views/ModuleMngEditPanel.vue', 'Frontend/views/ModuleMngEditSystemPanel.vue',
            'Frontend/views/ModuleMngSettingsAndModals.vue', 'Frontend/views/ModuleMngAuditPanel.vue',
            'Frontend/utils/modulemngApi.js', 'Frontend/utils/modulemngActions.js', 'Frontend/utils/modulemngHttp.js',
            'Language/tr/ModuleMng.php', 'Language/en/ModuleMng.php', 'Language/de/ModuleMng.php',
            'Commands/AppCheck.php', 'Commands/AppInstall.php', 'Commands/Ci4GuideAudit.php',
            'Commands/ModuleMake.php', 'Commands/ModuleMngSelfTest.php', 'Commands/ModuleSelfTestAll.php',
            'Commands/ModuleStatus.php',
        ];
        if (ENVIRONMENT !== 'production') {
            $requiredFiles[] = 'README.md';
        }
        $missingFiles = [];
        foreach ($requiredFiles as $rel) {
            if (! is_file($baseDir . $rel)) {
                $missingFiles[] = $rel;
            }
        }
        $this->assertCheck('1. ModuleMng directory & required files exist', $missingFiles === [], $missingFiles === [] ? 'All ' . count($requiredFiles) . ' files present' : 'Missing: ' . implode(', ', $missingFiles));

        // 2. Registrar::AuthGroups() Check
        $authGroups = config(AuthGroups::class);
        $hasPerms   = isset($authGroups->permissions['modulemng.access'], $authGroups->permissions['modulemng.action'], $authGroups->permissions['modulemng.view']);
        $this->assertCheck('2. Registrar::AuthGroups() registers modulemng.* permissions', $hasPerms, $hasPerms ? 'modulemng.access, modulemng.view & modulemng.action active' : 'Missing modulemng permissions');

        // 3. Routes Check
        $routesContent = (string) file_get_contents($baseDir . 'Config/Routes.php');
        $hasRouteGuard = str_contains($routesContent, "'csrf'")
            && str_contains($routesContent, 'custom_permission:modulemng.access')
            && str_contains($routesContent, 'custom_permission:modulemng.view,modulemng.action')
            && str_contains($routesContent, 'custom_permission:modulemng.action')
            && str_contains($routesContent, 'throttle:10,60,modulemng_lifecycle')
            && str_contains($routesContent, 'ModuleMngController::csrf');
        $this->assertCheck('3. Routes.php enforces custom_permission -> session + csrf + throttle buckets', $hasRouteGuard, $hasRouteGuard ? 'Routes secured, ordered, throttled & CSRF endpoint registered' : 'Missing filter or ordering');

        // 4. ModularFileLocator Service Check
        $locator      = Services::locator();
        $isModLocator = $locator instanceof \Modules\ModuleMng\Libraries\ModularFileLocator;
        $this->assertCheck('4. Services::locator() uses ModularFileLocator', $isModLocator, $isModLocator ? get_class($locator) : get_class($locator));

        // 5. Fast Early-Boot isModuleFolderEnabled() Check
        ModuleManager::getAllDiscoveredModules();
        ModuleManager::clearCache();
        $t0      = microtime(true);
        $enabled = ModuleManager::isModuleFolderEnabled('ThemeMng') && ModuleManager::isModuleFolderEnabled('ModuleMng');
        $elapsed = (microtime(true) - $t0) * 1000;
        $this->assertCheck('5. ModuleManager::isModuleFolderEnabled() executes with lightweight lookup cache', $enabled && $elapsed < 100, sprintf('ThemeMng & ModuleMng enabled (%.2f ms)', $elapsed));

        // 6. No raw Superglobals or setcookie()
        $codeOnly   = '';
        $phpTargets = [
            'Libraries/ModuleManager.php', 'Libraries/ModuleLifecycleLibrary.php', 'Libraries/ModuleSyncSetupLibrary.php',
            'Libraries/ModuleAddTabsLibrary.php', 'Libraries/ModuleUserTabsLibrary.php', 'Libraries/ModuleRbacStatusLibrary.php',
            'Libraries/ModuleDiscoveryLibrary.php', 'Libraries/ModuleTopologyLibrary.php', 'Libraries/ModuleMetadataOpsLibrary.php', 'Libraries/ModulePermissionMetaLibrary.php',
            'Libraries/ModuleViewPayloadLibrary.php', 'Controllers/ModuleMngController.php',
        ];
        foreach ($phpTargets as $relPhp) {
            $src = (string) file_get_contents($baseDir . $relPhp);
            foreach (token_get_all($src) as $tok) {
                if (is_array($tok) && in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $codeOnly .= is_array($tok) ? $tok[1] : $tok;
            }
        }
        $hasSuperglobals = (bool) preg_match('/\$_(GET|POST|REQUEST|SERVER)\b/', $codeOnly);
        $hasRawCookie    = (bool) preg_match('/(?<!->)\bsetcookie\s*\(/i', $codeOnly);
        $this->assertCheck('6. Zero raw superglobals or setcookie() in ModuleMng PHP classes', ! $hasSuperglobals && ! $hasRawCookie, (! $hasSuperglobals && ! $hasRawCookie) ? '100% CI4 IncomingRequest / Response API used' : 'Found superglobal/setcookie');

        // 7. Zero Business-Module Coupling & Namespace-Safe Purge Check
        $ctrlContent       = (string) file_get_contents($baseDir . 'Controllers/ModuleMngController.php');
        $lifecycleContent  = (string) file_get_contents($baseDir . 'Libraries/ModuleLifecycleLibrary.php');
        $hasBiblioCoupling = (bool) preg_match('/\b(ActivityLogModel|BiblioActivityLogModel|BiblioInitSeeder|RxInitSeeder|rximporturun|yxloptions|select_yxl)\b/i', $codeOnly);
        $hasLifecycleApis  = method_exists(ModuleManager::class, 'uninstallModule') && ! str_contains($lifecycleContent, '->regress(0)') && ! str_contains($codeOnly, 'ensureSystemModulesSchema');
        $modMngMeta        = ModuleManager::getAllDiscoveredModules()['modulemng'] ?? [];
        $infoMetaReadOk    = ($modMngMeta['key'] ?? '') === 'modulemng' && ! empty($modMngMeta['isCore']);
        $this->assertCheck('7. Zero business-module coupling & namespace-isolated purge rollback API active', ! $hasBiblioCoupling && $hasLifecycleApis && $infoMetaReadOk, '100% isolated Core + namespace-scoped force() purge');

        // 8. Official CI4 Validation
        $valContent       = (string) file_get_contents($baseDir . 'Validation/ModuleMngValidation.php');
        $usesValidateData = str_contains($ctrlContent, '$this->validateData(') && str_contains($ctrlContent, 'ModuleMngValidation::') && str_contains($valContent, "'ModuleMng.validation.");
        $this->assertCheck('8. ModuleMngController uses $this->validateData() with VAL-01 ModuleMngValidation', $usesValidateData, $usesValidateData ? 'ModuleMngValidation rules & VAL-01 keys enforced' : 'Missing validation');

        // 9. Controller uses $this->render(), noCache(), csrf_header(), Sudo & FORBIDDEN
        $uninstFilters     = (array) ((new \CodeIgniter\Commands\Utilities\Routes\FilterCollector())->get('POST', 'modulemng/uninstall-module/sample')['before'] ?? []);
        $usesRenderAndCsrf = str_contains($ctrlContent, '$this->render(')
            && str_contains($ctrlContent, '->noCache()')
            && str_contains($ctrlContent, 'setHeader(csrf_header()')
            && str_contains($ctrlContent, 'SudoModeLibrary::ensureConfirmedOrVerify')
            && str_contains($ctrlContent, 'SudoModeLibrary::requiredPayload(')
            && in_array('sudo', $uninstFilters, true)
            && str_contains($ctrlContent, "'FORBIDDEN'");
        $this->assertCheck('9. Controller enforces noCache(), csrf_header(), Sudo 428, and FORBIDDEN JSON', $usesRenderAndCsrf, $usesRenderAndCsrf ? 'Security response contract verified' : 'Missing security guards');

        // 10. Dual-Engine View Guard & Sibling Views
        $indexView = (string) file_get_contents($baseDir . 'Views/modulemng/index.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/helpers_script.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/system_tab.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/audit_tab.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/perm_users_modal.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/edit/index.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/script.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/edit/script.php');
        $contentView  = (string) file_get_contents($baseDir . 'Views/modulemng/content.php');
        $ctrlRef      = new \ReflectionClass(ModuleMngController::class);
        $hasDualGuard = str_contains($indexView, "\$currentEngine === 'vue'")
            && str_contains($indexView, 'csrf_header()')
            && str_contains($indexView, 'saveModuleTabAjax')
            && str_contains($contentView, 'id="modulemng-init-state"')
            && str_contains($contentView, "window.vueComponent = 'ModuleMngView'")
            && ! is_dir($baseDir . 'Views/modulemng/partials')
            && $ctrlRef->isFinal();
        $this->assertCheck('10. Dual-Engine view guard, sibling splits, AJAX settings tabs & final Controller pass', $hasDualGuard, $hasDualGuard ? 'HTML + Vue 3 MPA view parity & final Controller verified' : 'View guard mismatch');

        // 11. Vue 3 MPA Views & Core createHttpClient Check
        $vueView   = (string) file_get_contents($baseDir . 'Frontend/views/ModuleMngView.vue');
        $actionsJs = (string) file_get_contents($baseDir . 'Frontend/utils/modulemngActions.js');
        $apiJs     = (string) file_get_contents($baseDir . 'Frontend/utils/modulemngApi.js');
        $httpJs    = (string) file_get_contents($baseDir . 'Frontend/utils/modulemngHttp.js');
        $hasVueStd = ! is_dir($baseDir . 'Frontend/composables') && ! is_dir($baseDir . 'Frontend/components')
            && str_contains($vueView, 'appMemoryCache.get(') && str_contains($actionsJs, '.set(')
            && str_contains($vueView, 'modulemngFetchJson') && str_contains($vueView, 'PageBreadcrumb') && str_contains($vueView, 'useToast')
            && str_contains($httpJs, 'createHttpClient') && ! str_contains($httpJs, "from 'vue'")
            && str_contains($apiJs, "'/modulemng/api'") && str_contains($apiJs, 'data-payload');
        $this->assertCheck('11. Vue 3 views use PageBreadcrumb, useToast, appMemoryCache.get/set & createHttpClient', $hasVueStd, $hasVueStd ? '0ms SSR + core createHttpClient + split Vue panels verified' : 'Vue standard mismatch');

        // 12. Recursive Language Key & Exact Order Parity + Reference Coverage
        $trLang       = include $baseDir . 'Language/tr/ModuleMng.php';
        $enLang       = include $baseDir . 'Language/en/ModuleMng.php';
        $trFlat       = ModuleMngSelfTestHelperLibrary::flattenLangKeys($trLang);
        $enFlat       = ModuleMngSelfTestHelperLibrary::flattenLangKeys($enLang);
        $scanTargets  = [
            'Controllers/ModuleMngController.php', 'Validation/ModuleMngValidation.php',
            'Views/modulemng/index.php', 'Views/modulemng/system_tab.php', 'Views/modulemng/audit_tab.php',
            'Views/modulemng/perm_users_modal.php', 'Views/modulemng/helpers_script.php', 'Views/modulemng/script.php',
            'Views/modulemng/edit/index.php', 'Views/modulemng/edit/script.php',
            'Frontend/views/ModuleMngView.vue', 'Frontend/views/ModuleMngTablePanel.vue',
            'Frontend/views/ModuleMngEditPanel.vue', 'Frontend/views/ModuleMngEditSystemPanel.vue',
            'Frontend/views/ModuleMngSettingsAndModals.vue', 'Frontend/views/ModuleMngAuditPanel.vue',
            'Frontend/utils/modulemngApi.js', 'Frontend/utils/modulemngActions.js', 'Frontend/utils/modulemngHttp.js',
        ];
        $missingI18n = ModuleMngSelfTestHelperLibrary::findMissingI18nKeys($baseDir, $scanTargets, $trLang, $enLang);
        $langOk      = $trFlat === $enFlat && $missingI18n === [] && count($trFlat) > 50;
        $this->assertCheck('12. Language files (TR & EN) have 100% recursive key/order parity & zero missing references', $langOk, $langOk ? count($trFlat) . ' recursive keys matched in exact order (0 missing)' : 'Missing/mismatch: ' . implode(', ', $missingI18n));

        // 13. Runtime Dual-Engine DOM Assertions via PHPUnit-free CI4 TestResponse (HTML + Vue + Fail-Closed)
        $origReq       = service('request');
        $session       = session();
        $prevEngine    = $session->get('frontend_engine');
        $prevDomLocale = (string) Services::language()->getLocale();
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $modulesList = ModuleMngSelfTestHelperLibrary::ensureSyntheticDepRow(array_values(ModuleManager::getInstalledModulesWithStatus()));
            $baseView    = [
                'landingOptions' => array_values(ModuleManager::getLandingOptions()), 'installedModules' => $modulesList,
                'moduleSettingsTabs' => array_values(ModuleManager::getSettingsTabs()), 'auditHistory' => [],
                'canAction' => true, 'canViewDetails' => true, 'isSuperadmin' => true, 'canAccessAuditMng' => false,
                'coreCount' => 8, 'activeCount' => 0, 'passiveCount' => 0, 'uninstalledCount' => 0,
                'siteTitle' => 'SelfTest', 'siteFooter' => 'SelfTest Footer', 'activeLang' => 'tr',
            ];

            Services::language()->setLocale('tr');
            $session->set('frontend_engine', 'html');
            $htmlOut = view('Modules\ModuleMng\Views\modulemng\index', array_merge($baseView, ['frontendEngine' => 'html']), ['saveData' => false]);
            $htmlRes = new TestResponse(Services::response(null, false)->setBody($htmlOut));
            $htmlOk  = $htmlRes->seeElement('#ci4-html-main')
                && str_contains($htmlOut, 'modulemngCreateAlpineState()')
                && str_contains($htmlOut, 'window.__modulemngAllModules')
                && str_contains($htmlOut, 'window.__modulemngBadgeLabels')
                && str_contains($htmlOut, 'getScopeBadges(');

            $session->set('frontend_engine', 'vue');
            $vueOut = view('Modules\ModuleMng\Views\modulemng\index', array_merge($baseView, ['frontendEngine' => 'vue']), ['saveData' => false]);
            $vueRes = new TestResponse(Services::response(null, false)->setBody($vueOut));
            $vueOk  = $vueRes->seeElement('#app') && str_contains($vueOut, 'id="modulemng-init-state"') && str_contains($vueOut, 'window.vueData');

            $failClosedOk = ModuleMngSelfTestHelperLibrary::verifyFailClosedDomRender($baseView);
            $this->assertCheck('13. Runtime Dual-Engine TestResponse DOM assertions (HTML, Vue & fail-closed)', $htmlOk && $vueOk && $failClosedOk, 'HTML & Vue views + fail-closed bridge render cleanly (' . count($modulesList) . ' modules)');
        } catch (\Throwable $e) {
            $this->assertCheck('13. Runtime Dual-Engine TestResponse DOM assertions (HTML, Vue & fail-closed)', false, $e->getMessage());
        } finally {
            if ($prevDomLocale !== '') {
                Services::language()->setLocale($prevDomLocale);
            }
            $prevEngine !== null ? $session->set('frontend_engine', $prevEngine) : $session->remove('frontend_engine');
            Services::injectMock('request', $origReq);
            Services::resetSingle('validation');
            Services::resetSingle('security');
            Services::resetSingle('response');
            Services::resetSingle('renderer');
        }

        // 14. MOD-08 Compliant Locale-Aware Core Discovery Regression Check (EN -> TR mid-request)
        $langService    = Services::language();
        $prevLocale     = (string) $langService->getLocale();
        $localeSwitchOk = false;
        $localeDetail   = '';
        try {
            ModuleManager::clearCache();
            $langService->setLocale('en');
            $enMods  = ModuleManager::getAllDiscoveredModules();
            $enTitle = (string) ($enMods['modulemng']['manifestDefaults']['title'] ?? '');
            $langService->setLocale('tr');
            $trMods         = ModuleManager::getAllDiscoveredModules();
            $trTitle        = (string) ($trMods['modulemng']['manifestDefaults']['title'] ?? '');
            $localeSwitchOk = $enTitle === 'Module Manager' && $trTitle === 'Modül Yöneticisi';
            $localeDetail   = $localeSwitchOk ? 'Core EN -> TR mid-request switch resolved localized manifests without clearCache()' : "Mismatch: en={$enTitle} tr={$trTitle}";
        } catch (\Throwable $e) {
            $localeDetail = $e->getMessage();
        } finally {
            if ($prevLocale !== '') {
                $langService->setLocale($prevLocale);
            }
        }
        $this->assertCheck('14. ModuleManager::getAllDiscoveredModules() switches locale cleanly mid-request (core-safe)', $localeSwitchOk, $localeDetail);

        // 15. File Size (< 700 lines, < 40,000 bytes) & LF Line Ending Hygiene Check
        $budgetViolations = ModuleMngSelfTestHelperLibrary::checkModuleFileBudgets($baseDir);
        $this->assertCheck('15. All ModuleMng files comply with < 700 lines, < 40 KB bytes, and LF hygiene', $budgetViolations === [], $budgetViolations === [] ? 'All module files strictly within line/byte/LF limits' : implode('; ', $budgetViolations));

        // 16. End-to-End Controller Execution, RBAC Gate, Sudo 428 & Conflict 409
        $ctrlRes = ModuleMngSelfTestHelperLibrary::runControllerAndSecurityChecks($origReq, $session);
        $this->assertCheck('16. End-to-end ModuleMngController, RBAC gate, 422 perm, Sudo 428 & Conflict 409', $ctrlRes['ok'], $ctrlRes['detail']);

        // 17. Behavioral Audit Regressions ([MM-01]..[MM-14])
        $behRes = ModuleMngSelfTestHelperLibrary::runBehavioralAuditRegressions();
        $this->assertCheck('17. Behavioral audit regressions (filter order, prefix boundary, validation & cache_cleared hook)', $behRes['ok'], $behRes['detail']);

        // 18. Core Architectural Bridges, Filter Non-Collision & Core-Free Hardening Regressions
        $bridgeRes = ModuleMngSelfTestHelperLibrary::verifyCoreBridgesAndHardening();
        $this->assertCheck('18. Core bridges (locator, AuthGroups 2D matrix, legal_register_guard, traceMask, beforeLoginUrl & API v1)', $bridgeRes['ok'], $bridgeRes['detail']);

        // 19. CLI BaseCommand Contract Regression (ModuleStatus EXIT_ERROR on invalid action/missing key & --purge key parsing)
        $statusCmd      = new ModuleStatus(Services::logger(), $this->commands);
        $io             = new \CodeIgniter\Test\Mock\MockInputOutput();
        CLI::setInputOutput($io);
        try {
            $badActionCode  = $statusCmd->run(['invalid_action_probe']);
            $missingKeyCode = $statusCmd->run(['enable']);
        } finally {
            CLI::resetInputOutput();
        }
        $statusSrc = (string) file_get_contents($baseDir . 'Commands/ModuleStatus.php');
        $cliOk     = $badActionCode === EXIT_ERROR
            && $missingKeyCode === EXIT_ERROR
            && str_contains($statusSrc, "array_key_exists('purge', \$params)")
            && str_contains($statusSrc, 'protected $arguments')
            && str_contains($statusSrc, 'protected $options');
        $this->assertCheck('19. ModuleStatus returns EXIT_ERROR on bad action/missing key and parses --purge via $params key', $cliOk, $cliOk ? 'EXIT_ERROR & BaseCommand help metadata verified' : 'CLI contract mismatch');

        CLI::write('------------------------------------------------------------------', 'cyan');
        if ($this->failed === 0) {
            CLI::write(" RESULT: {$this->passed}/{$this->passed} ALL CHECKS PASSED", 'green');

            return EXIT_SUCCESS;
        }
        CLI::write(" RESULT: {$this->passed} passed, {$this->failed} failed", 'red');

        return EXIT_ERROR;
    }

    /**
     * Record and print the result of a single compliance assertion.
     *
     * @param string $label     Check label
     * @param bool   $condition Assertion result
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
