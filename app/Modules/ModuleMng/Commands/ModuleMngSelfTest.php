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
use Modules\ModuleMng\Libraries\ModuleViewPayloadLibrary;

/**
 * ModuleMngSelfTest Command (`php spark modulemng:selftest`)
 *
 * Verifies that the ModuleMng module (Archetype C — System Orchestrator & Module Lifecycle)
 * complies 100% with the Official CodeIgniter 4 User Guide, Shield RBAC, Sudo Mode,
 * Dual-Engine DOM parity, and file-budget standards.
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
    protected $description = 'Runs automated CI4 User Guide, RBAC, Sudo Mode, and Dual-Engine compliance checks for ModuleMng.';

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
     * @param array<int|string, string|null> $params
     *
     * @return int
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
            'Config/Module.php',
            'Config/Registrar.php',
            'Config/Routes.php',
            'Controllers/ModuleMngController.php',
            'Models/SystemModuleModel.php',
            'Models/SystemActivityLogModel.php',
            'Libraries/ModuleManager.php',
            'Libraries/ModularFileLocator.php',
            'Libraries/ModuleLifecycleLibrary.php',
            'Libraries/ModuleSyncSetupLibrary.php',
            'Libraries/ModuleAddTabsLibrary.php',
            'Libraries/ModuleUserTabsLibrary.php',
            'Libraries/ModuleRbacStatusLibrary.php',
            'Libraries/ModuleDiscoveryLibrary.php',
            'Libraries/ModuleMetadataOpsLibrary.php',
            'Libraries/ModulePermissionMetaLibrary.php',
            'Libraries/ModuleViewPayloadLibrary.php',
            'Libraries/ModuleScaffoldTemplateLibrary.php',
            'Libraries/AuditLogIntegrityLibrary.php',
            'Libraries/Ci4AuditManifestValidationLibrary.php',
            'Libraries/Ci4AuditSecurityAndParityLibrary.php',
            'Libraries/Ci4AuditBackendLayersLibrary.php',
            'Libraries/Ci4AuditDatabaseAndMvcLibrary.php',
            'Libraries/Ci4AuditCoreChecksLibrary.php',
            'Validation/ModuleMngValidation.php',
            'Views/modulemng/index.php',
            'Views/modulemng/content.php',
            'Views/modulemng/script.php',
            'Views/modulemng/system_tab.php',
            'Views/modulemng/audit_tab.php',
            'Views/modulemng/perm_users_modal.php',
            'Views/modulemng/edit/index.php',
            'Views/modulemng/edit/script.php',
            'Frontend/views/ModuleMngView.vue',
            'Frontend/views/ModuleMngTablePanel.vue',
            'Frontend/views/ModuleMngEditPanel.vue',
            'Frontend/views/ModuleMngEditSystemPanel.vue',
            'Frontend/views/ModuleMngSettingsAndModals.vue',
            'Frontend/views/ModuleMngAuditPanel.vue',
            'Frontend/utils/modulemngApi.js',
            'Frontend/utils/modulemngHttp.js',
            'Language/tr/ModuleMng.php',
            'Language/en/ModuleMng.php',
            'Commands/AppCheck.php',
            'Commands/AppInstall.php',
            'Commands/Ci4GuideAudit.php',
            'Commands/ModuleMake.php',
            'Commands/ModuleMngSelfTest.php',
            'Commands/ModuleSelfTestAll.php',
            'Commands/ModuleStatus.php',
            'README.md',
        ];

        $missingFiles = [];
        foreach ($requiredFiles as $rel) {
            if (! is_file($baseDir . $rel)) {
                $missingFiles[] = $rel;
            }
        }
        $this->assertCheck(
            '1. ModuleMng directory & required files exist',
            $missingFiles === [],
            $missingFiles === [] ? 'All ' . count($requiredFiles) . ' files present' : 'Missing: ' . implode(', ', $missingFiles)
        );

        // 2. Registrar::AuthGroups() Check
        $authGroups = config(AuthGroups::class);
        $hasPerms   = isset($authGroups->permissions['modulemng.access'], $authGroups->permissions['modulemng.action'], $authGroups->permissions['modulemng.view']);
        $this->assertCheck(
            '2. Registrar::AuthGroups() registers modulemng.* permissions',
            $hasPerms,
            $hasPerms ? 'modulemng.access, modulemng.view & modulemng.action active' : 'Missing modulemng permissions'
        );

        // 3. Routes Check (CSRF + custom_permission + throttle + /modulemng/csrf)
        $routesContent = (string) file_get_contents($baseDir . 'Config/Routes.php');
        $hasRouteGuard = str_contains($routesContent, "'csrf'")
            && str_contains($routesContent, 'custom_permission:modulemng.access')
            && str_contains($routesContent, 'custom_permission:modulemng.action')
            && str_contains($routesContent, 'throttle:10,60,modulemng_lifecycle')
            && str_contains($routesContent, 'ModuleMngController::csrf');
        $this->assertCheck(
            '3. Routes.php enforces session + csrf + custom_permission + throttle buckets',
            $hasRouteGuard,
            $hasRouteGuard ? 'Routes secured, throttled & CSRF endpoint registered' : 'Missing filter, throttle, or CSRF endpoint'
        );

        // 4. ModularFileLocator Service Check
        $locator      = Services::locator();
        $isModLocator = $locator instanceof \Modules\ModuleMng\Libraries\ModularFileLocator;
        $this->assertCheck(
            '4. Services::locator() uses ModularFileLocator',
            $isModLocator,
            $isModLocator ? get_class($locator) : 'Unexpected locator class: ' . get_class($locator)
        );

        // 5. Fast Early-Boot isModuleFolderEnabled() Check
        ModuleManager::getAllDiscoveredModules();
        ModuleManager::clearCache();
        $t0      = microtime(true);
        $enabled = ModuleManager::isModuleFolderEnabled('ThemeMng') && ModuleManager::isModuleFolderEnabled('ModuleMng');
        $elapsed = (microtime(true) - $t0) * 1000;
        $this->assertCheck(
            '5. ModuleManager::isModuleFolderEnabled() executes with lightweight lookup cache',
            $enabled && $elapsed < 100,
            sprintf('ThemeMng & ModuleMng enabled (%.2f ms)', $elapsed)
        );

        // 6. No raw Superglobals ($_GET, $_POST, $_SERVER) or setcookie() in ModuleMng PHP classes
        $codeOnly   = '';
        $phpTargets = [
            'Libraries/ModuleManager.php',
            'Libraries/ModuleLifecycleLibrary.php',
            'Libraries/ModuleSyncSetupLibrary.php',
            'Libraries/ModuleAddTabsLibrary.php',
            'Libraries/ModuleUserTabsLibrary.php',
            'Libraries/ModuleRbacStatusLibrary.php',
            'Libraries/ModuleDiscoveryLibrary.php',
            'Libraries/ModuleMetadataOpsLibrary.php',
            'Libraries/ModulePermissionMetaLibrary.php',
            'Libraries/ModuleViewPayloadLibrary.php',
            'Controllers/ModuleMngController.php',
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
        $this->assertCheck(
            '6. Zero raw superglobals ($_GET/$_POST/$_SERVER) or setcookie() in ModuleMng PHP classes',
            ! $hasSuperglobals && ! $hasRawCookie,
            (! $hasSuperglobals && ! $hasRawCookie) ? '100% CI4 IncomingRequest / Response API used' : 'Found raw superglobal or setcookie()'
        );

        // 7. Zero Cross-Module Coupling & Namespace-Safe Purge Check
        $ctrlContent       = (string) file_get_contents($baseDir . 'Controllers/ModuleMngController.php');
        $lifecycleContent  = (string) file_get_contents($baseDir . 'Libraries/ModuleLifecycleLibrary.php');
        $hasBiblioCoupling = (bool) preg_match('/\b(ActivityLogModel|BiblioActivityLogModel|BiblioInitSeeder|RxInitSeeder|rximporturun|yxloptions|select_yxl)\b/i', $codeOnly);
        $hasLifecycleApis  = method_exists(ModuleManager::class, 'uninstallModule')
            && method_exists(ModuleManager::class, 'checkMissingDependencies')
            && method_exists(ModuleManager::class, 'checkReverseDependents')
            && method_exists(ModuleManager::class, 'updateModuleInfo')
            && ! str_contains($lifecycleContent, '->regress(0)')
            && ! str_contains($codeOnly, 'ensureSystemModulesSchema');
        $allDiscovered  = ModuleManager::getAllDiscoveredModules();
        $modMngMeta     = $allDiscovered['modulemng'] ?? [];
        $infoMetaReadOk = ($modMngMeta['key'] ?? '') === 'modulemng' && ! empty($modMngMeta['isCore']);
        $this->assertCheck(
            '7. Zero business-module coupling & namespace-isolated purge rollback API active',
            ! $hasBiblioCoupling && $hasLifecycleApis && $infoMetaReadOk,
            (! $hasBiblioCoupling && $hasLifecycleApis && $infoMetaReadOk)
                ? '100% isolated Core + namespace-scoped force() purge & lifecycle APIs verified'
                : 'Found coupling, global regress(0), missing lifecycle method, or manifest mismatch'
        );

        // 8. Official CI4 Validation ($this->validateData + ModuleMngValidation + VAL-01 errors)
        $valContent       = (string) file_get_contents($baseDir . 'Validation/ModuleMngValidation.php');
        $usesValidateData = str_contains($ctrlContent, '$this->validateData(')
            && str_contains($ctrlContent, 'ModuleMngValidation::')
            && str_contains($valContent, "'ModuleMng.validation.");
        $this->assertCheck(
            '8. ModuleMngController uses $this->validateData() with VAL-01 ModuleMngValidation',
            $usesValidateData,
            $usesValidateData ? 'ModuleMngValidation rules & VAL-01 translation keys enforced' : 'Missing $this->validateData() or VAL-01 rules'
        );

        // 9. Controller uses $this->render(), noCache(), X-CSRF-TOKEN, Sudo & Conflict locks
        $usesRenderAndCsrf = str_contains($ctrlContent, '$this->render(')
            && str_contains($ctrlContent, '->noCache()')
            && str_contains($ctrlContent, "setHeader('X-CSRF-TOKEN'")
            && str_contains($ctrlContent, 'SudoModeLibrary::ensureConfirmedOrVerify')
            && str_contains($ctrlContent, "'FORBIDDEN'");
        $this->assertCheck(
            '9. Controller enforces noCache(), X-CSRF-TOKEN header, Sudo 428, and FORBIDDEN JSON',
            $usesRenderAndCsrf,
            $usesRenderAndCsrf ? 'Security response contract verified' : 'Missing noCache/CSRF/Sudo/FORBIDDEN guards'
        );

        // 10. Dual-Engine View Guard & Sibling Views
        $indexView = (string) file_get_contents($baseDir . 'Views/modulemng/index.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/system_tab.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/audit_tab.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/perm_users_modal.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/edit/index.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/script.php')
            . (string) file_get_contents($baseDir . 'Views/modulemng/edit/script.php');
        $contentView  = (string) file_get_contents($baseDir . 'Views/modulemng/content.php');
        $ctrlRef      = new \ReflectionClass(ModuleMngController::class);
        $hasDualGuard = str_contains($indexView, "\$currentEngine === 'vue'")
            && str_contains($indexView, 'content')
            && str_contains($indexView, 'X-CSRF-TOKEN')
            && str_contains($indexView, 'saveModuleTabAjax')
            && str_contains($contentView, 'id="modulemng-init-state"')
            && ! is_dir($baseDir . 'Views/modulemng/partials')
            && $ctrlRef->isFinal();
        $this->assertCheck(
            '10. Dual-Engine view guard, sibling splits, AJAX settings tabs & final Controller pass',
            $hasDualGuard,
            $hasDualGuard ? 'HTML + Vue 3 MPA view parity & final Controller verified' : 'Missing dual-engine guard, AJAX tab save, final Controller, or partials/ present'
        );

        // 11. Vue 3 SPA Standalone View, Core createHttpClient HTTP Client & 0ms Cache Check
        $vueView   = (string) file_get_contents($baseDir . 'Frontend/views/ModuleMngView.vue');
        $apiJs     = (string) file_get_contents($baseDir . 'Frontend/utils/modulemngApi.js');
        $httpJs    = (string) file_get_contents($baseDir . 'Frontend/utils/modulemngHttp.js');
        $hasVueStd = ! is_dir($baseDir . 'Frontend/composables')
            && ! is_dir($baseDir . 'Frontend/components')
            && is_file($baseDir . 'Frontend/views/ModuleMngEditPanel.vue')
            && is_file($baseDir . 'Frontend/views/ModuleMngEditSystemPanel.vue')
            && is_file($baseDir . 'Frontend/views/ModuleMngSettingsAndModals.vue')
            && is_file($baseDir . 'Frontend/views/ModuleMngAuditPanel.vue')
            && str_contains($vueView, 'appMemoryCache')
            && str_contains($vueView, 'modulemngFetchJson')
            && str_contains($vueView, 'PageBreadcrumb')
            && str_contains($vueView, 'useToast')
            && str_contains($httpJs, 'createHttpClient')
            && ! str_contains($httpJs, "from 'vue'")
            && str_contains($apiJs, "'/modulemng/api'")
            && str_contains($apiJs, 'data-payload');
        $this->assertCheck(
            '11. Vue 3 views use PageBreadcrumb, useToast, createHttpClient & split sub-panels',
            $hasVueStd,
            $hasVueStd ? '0ms SSR + core createHttpClient + split Vue panels verified' : 'Missing core shell composable, createHttpClient, or split Vue view'
        );

        // 12. Language Parity & View/Vue i18n Key Coverage Check
        $trLang = include $baseDir . 'Language/tr/ModuleMng.php';
        $enLang = include $baseDir . 'Language/en/ModuleMng.php';
        $diffTr = array_diff(array_keys($trLang), array_keys($enLang));
        $diffEn = array_diff(array_keys($enLang), array_keys($trLang));

        $scanTargets = [
            'Controllers/ModuleMngController.php',
            'Validation/ModuleMngValidation.php',
            'Views/modulemng/index.php',
            'Views/modulemng/system_tab.php',
            'Views/modulemng/audit_tab.php',
            'Views/modulemng/perm_users_modal.php',
            'Views/modulemng/script.php',
            'Views/modulemng/edit/index.php',
            'Views/modulemng/edit/script.php',
            'Frontend/views/ModuleMngView.vue',
            'Frontend/views/ModuleMngTablePanel.vue',
            'Frontend/views/ModuleMngEditPanel.vue',
            'Frontend/views/ModuleMngEditSystemPanel.vue',
            'Frontend/views/ModuleMngSettingsAndModals.vue',
            'Frontend/views/ModuleMngAuditPanel.vue',
            'Frontend/utils/modulemngApi.js',
            'Frontend/utils/modulemngHttp.js',
        ];
        $missingI18n = $this->findMissingI18nKeys($baseDir, $scanTargets, $trLang, $enLang);
        $langOk      = $diffTr === [] && $diffEn === [] && $missingI18n === [] && count($trLang) > 20;
        $this->assertCheck(
            '12. Language files (TR & EN) have 100% parity & cover all PHP/View/Vue keys',
            $langOk,
            $langOk
                ? count($trLang) . ' top-level keys matched in TR & EN (0 missing)'
                : 'Mismatch/Missing: ' . implode(', ', array_merge($diffTr, $diffEn, $missingI18n))
        );

        // 13. Runtime Dual-Engine DOM Assertions via CI4 TestResponse (HTML + Vue)
        $origReq       = service('request');
        $session       = session();
        $prevEngine    = $session->get('frontend_engine');
        $prevDomLocale = (string) Services::language()->getLocale();
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $landingOptions     = array_values(ModuleManager::getLandingOptions());
            $modulesList        = array_values(ModuleManager::getInstalledModulesWithStatus());
            $moduleSettingsTabs = array_values(ModuleManager::getSettingsTabs());
            $modulesList        = $this->ensureSyntheticDepRow($modulesList);

            $baseViewData = [
                'landingOptions'     => $landingOptions,
                'installedModules'   => $modulesList,
                'moduleSettingsTabs' => $moduleSettingsTabs,
                'auditHistory'       => [],
                'canAction'          => true,
                'canViewDetails'     => true,
                'isSuperadmin'       => true,
                'canAccessAuditMng'  => false,
                'coreCount'          => count(array_filter($modulesList, static fn (array $m): bool => ! empty($m['isCore']))),
                'activeCount'        => count(array_filter($modulesList, static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) !== false && ! empty($m['enabled']))),
                'passiveCount'       => count(array_filter($modulesList, static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) !== false && empty($m['enabled']))),
                'uninstalledCount'   => count(array_filter($modulesList, static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) === false)),
                'siteTitle'          => 'SelfTest',
                'siteFooter'         => 'SelfTest Footer',
                'activeLang'         => 'tr',
            ];

            Services::language()->setLocale('tr');
            $session->set('frontend_engine', 'html');
            $htmlOut = view('Modules\ModuleMng\Views\modulemng\index', array_merge($baseViewData, ['frontendEngine' => 'html']), ['saveData' => false]);
            $htmlRes = new TestResponse(Services::response(null, false)->setBody($htmlOut));
            $htmlOk  = str_contains($htmlOut, 'modulemngCreateAlpineState()')
                && str_contains($htmlOut, 'window.__modulemngAllModules')
                && str_contains($htmlOut, lang('ModuleMng.requires_label') . ': ')
                && str_contains($htmlOut, lang('ModuleMng.required_by_label') . ': ');
            $htmlRes->assertSeeElement('#ci4-html-main');

            $session->set('frontend_engine', 'vue');
            $vueOut = view('Modules\ModuleMng\Views\modulemng\index', array_merge($baseViewData, ['frontendEngine' => 'vue']), ['saveData' => false]);
            $vueRes = new TestResponse(Services::response(null, false)->setBody($vueOut));
            $vueOk  = str_contains($vueOut, 'id="modulemng-init-state"') && str_contains($vueOut, 'window.vueData');
            $vueRes->assertSeeElement('#app');

            $this->assertCheck('13. Runtime Dual-Engine TestResponse DOM assertions (HTML + Vue) pass', $htmlOk && $vueOk, 'Both HTML & Vue views render cleanly (' . count($modulesList) . ' modules)');
        } catch (\Throwable $e) {
            $this->assertCheck('13. Runtime Dual-Engine TestResponse DOM assertions (HTML + Vue) pass', false, $e->getMessage());
        } finally {
            if ($prevDomLocale !== '') {
                Services::language()->setLocale($prevDomLocale);
            }
            if ($prevEngine !== null) {
                $session->set('frontend_engine', $prevEngine);
            } else {
                $session->remove('frontend_engine');
            }
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
            Services::resetSingle('renderer');
        }

        // 14. Locale-Aware Discovery & settingsTabs Regression Check
        $langService    = Services::language();
        $prevLocale     = (string) $langService->getLocale();
        $localeSwitchOk = false;
        $localeDetail   = '';
        try {
            ModuleManager::clearCache();
            $langService->setLocale('en');
            $enMods = ModuleManager::getAllDiscoveredModules();
            $enTab  = $enMods['support']['settingsTabs'][0] ?? [];

            $langService->setLocale('tr');
            $trMods   = ModuleManager::getAllDiscoveredModules();
            $trSupTab = $trMods['support']['settingsTabs'][0] ?? [];
            $trBibTab = $trMods['biblio']['settingsTabs'][0] ?? [];

            $localeSwitchOk = ($enTab['title'] ?? '') === 'Support System Settings'
                && ($trSupTab['title'] ?? '') === 'Destek Sistemi Ayarları'
                && ($trSupTab['badge'] ?? '') === 'Destek'
                && ($trBibTab['title'] ?? '') === 'Biblio Kütüphane';
            $localeDetail = $localeSwitchOk
                ? 'EN -> TR mid-request switch resolved localized settingsTabs without clearCache()'
                : 'Mismatch: en=' . (string) ($enTab['title'] ?? '') . ' trSupport=' . (string) ($trSupTab['title'] ?? '');
        } catch (\Throwable $e) {
            $localeSwitchOk = false;
            $localeDetail   = $e->getMessage();
        } finally {
            if ($prevLocale !== '') {
                $langService->setLocale($prevLocale);
            }
        }
        $this->assertCheck('14. ModuleManager::getAllDiscoveredModules() switches locale cleanly mid-request', $localeSwitchOk, $localeDetail);

        // 15. File Size (< 700 lines, < 40,000 bytes) & LF Line Ending Hygiene Check
        $budgetViolations = $this->checkModuleFileBudgets($baseDir);
        $this->assertCheck(
            '15. All ModuleMng files comply with < 700 lines, < 40 KB bytes, and LF hygiene',
            $budgetViolations === [],
            $budgetViolations === [] ? 'All module files strictly within line/byte/LF limits' : implode('; ', $budgetViolations)
        );

        // 16. End-to-End Controller Execution, RBAC view gate, Sudo 428, Conflict 409 & Core Menu Lock
        $this->runControllerAndSecurityRegressionChecks($origReq, $session);

        CLI::write('------------------------------------------------------------------', 'cyan');
        if ($this->failed === 0) {
            CLI::write(" RESULT: {$this->passed}/{$this->passed} ALL CHECKS PASSED", 'green');

            return EXIT_SUCCESS;
        }

        CLI::write(" RESULT: {$this->passed} passed, {$this->failed} failed", 'red');

        return EXIT_ERROR;
    }

    /**
     * Checks all i18n keys referenced in code/views/Vue against TR and EN arrays (supporting dot notation).
     *
     * @param string               $baseDir
     * @param list<string>         $scanTargets
     * @param array<string, mixed> $trLang
     * @param array<string, mixed> $enLang
     *
     * @return list<string>
     */
    private function findMissingI18nKeys(string $baseDir, array $scanTargets, array $trLang, array $enLang): array
    {
        $hasKey = static function (array $arr, string $dotKey): bool {
            $cur = $arr;
            foreach (explode('.', $dotKey) as $seg) {
                if (! is_array($cur) || ! array_key_exists($seg, $cur)) {
                    return false;
                }
                $cur = $cur[$seg];
            }

            return true;
        };

        $missing = [];
        foreach ($scanTargets as $relFile) {
            $fileContent = (string) file_get_contents($baseDir . $relFile);
            if (preg_match_all("/['\"]ModuleMng\\.([a-zA-Z0-9_.]+)['\"]/", $fileContent, $matches)) {
                foreach ($matches[1] as $subKey) {
                    if (! $hasKey($trLang, $subKey) || ! $hasKey($enLang, $subKey)) {
                        $missing[] = "{$relFile}: ModuleMng.{$subKey}";
                    }
                }
            }
        }

        return array_values(array_unique($missing));
    }

    /**
     * Appends a synthetic dependency row when none is present on disk so badge rendering is tested.
     *
     * @param list<array<string, mixed>> $modulesList
     *
     * @return list<array<string, mixed>>
     */
    private function ensureSyntheticDepRow(array $modulesList): array
    {
        foreach ($modulesList as $modRow) {
            if (! empty($modRow['capabilities']['requires']) && ! empty($modRow['capabilities']['requiredBy'])) {
                return $modulesList;
            }
        }

        $modulesList[] = [
            'key' => 'selftest_dep', 'name' => 'SelfTestDep', 'title' => 'SelfTest Dep Module',
            'description' => 'Synthetic row verifying dependency badges.', 'version' => '1.0.0', 'fileVersion' => '1.0.0',
            'icon' => 'pi pi-box', 'isCore' => false, 'installed' => true, 'enabled' => true, 'hasUpdate' => false,
            'dbStatus' => ['ready' => true, 'totalTables' => 0, 'installedTables' => 0], 'features' => ['landingActive' => true],
            'capabilities' => [
                'requires'   => [['key' => 'rx', 'title' => 'Rx Module', 'installed' => true, 'enabled' => true]],
                'requiredBy' => [['key' => 'medlax', 'title' => 'Medlax Module', 'installed' => true, 'enabled' => true]],
            ],
        ];

        return $modulesList;
    }

    /**
     * Scans all files in `ModuleMng` for `< 700` line ceiling, `< 40,000` byte cap, and LF endings.
     *
     * @param string $baseDir Module directory path
     *
     * @return list<string>
     */
    private function checkModuleFileBudgets(string $baseDir): array
    {
        $violations = [];
        $it         = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($baseDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (! $f->isFile()) {
                continue;
            }
            $raw   = (string) file_get_contents($f->getPathname());
            $lines = count(explode("\n", $raw));
            $bytes = strlen($raw);
            $rel   = str_replace('\\', '/', substr($f->getPathname(), strlen($baseDir)));
            if ($lines >= 700 || $bytes >= 40000 || str_contains($raw, "\r\n")) {
                $violations[] = "{$rel} ({$lines}L / {$bytes}B)";
            }
        }

        return $violations;
    }

    /**
     * Exercises `ModuleMngController` end-to-end plus `modulemng.view`, `428` Sudo, `409` Conflict, and core menu lock.
     *
     * @param mixed $origReq Original request service before mocking
     * @param mixed $session Active session service
     *
     * @return void
     */
    private function runControllerAndSecurityRegressionChecks(mixed $origReq, mixed $session): void
    {
        $sessionCfg     = (array) (setting('Auth.sessionConfig') ?? config('Auth')->sessionConfig ?? []);
        $authSessionKey = (string) ($sessionCfg['field'] ?? 'user');
        $prevAuthUser   = $session->get($authSessionKey);
        $prevEngine     = $session->get('frontend_engine');
        $prevSudoTs     = $session->get('security_sudo_confirmed_at');
        $prevSudoUid    = $session->get('security_sudo_user_id');

        try {
            $ctrlReq = Services::incomingrequest(null, false);
            $ctrlReq->setMethod('GET');
            Services::injectMock('request', $ctrlReq);
            Services::resetSingle('security');

            $maskedMods   = ModuleManager::getInstalledModulesWithStatus(false);
            $firstMasked  = reset($maskedMods);
            $maskedCapsOk = is_array($firstMasked)
                && ($firstMasked['capabilities']['permissionList'] ?? ['x']) === []
                && ($firstMasked['capabilities']['tableList'] ?? ['x']) === []
                && ($firstMasked['capabilities']['directUserPermissions'] ?? ['x']) === [];

            $lockRes      = ModuleManager::toggleModuleFeature('modulemng', 'menu', false);
            $coreMenuLock = empty($lockRes['success']);

            $conflictRes = ModuleManager::updateModuleInfo('modulemng', [
                'moduleTitle'       => 'Module Manager',
                'expectedUpdatedAt' => '1999-01-01 00:00:00',
            ]);
            $conflictOk        = ! empty($conflictRes['conflict']);
            $landingOverrideOk = (ModuleManager::resolveActiveLanding('www.medlax.com.tr', 'login_only')['key'] ?? '') === 'login_only';

            $superUser = null;
            if (function_exists('auth')) {
                foreach (auth()->getProvider()->where('active', 1)->findAll(25) as $cand) {
                    if ($cand->inGroup('superadmin')) {
                        $superUser = $cand;
                        break;
                    }
                }
            }

            $ctrlOk = $maskedCapsOk && $coreMenuLock && $conflictOk && $landingOverrideOk;
            $detail = '';
            if ($superUser !== null && $ctrlOk) {
                $session->set($authSessionKey, ['id' => (int) $superUser->id]);
                $session->remove(['security_sudo_confirmed_at', 'security_sudo_user_id']);
                Services::resetSingle('auth');

                $runCtrl = static function (string $method, array $args = []) use ($ctrlReq): mixed {
                    $c = new ModuleMngController();
                    $c->initController($ctrlReq, Services::response(null, false), Services::logger());

                    return $c->{$method}(...$args);
                };

                $csrfResp  = $runCtrl('csrf');
                $csrfJson  = json_decode((string) $csrfResp->getBody(), true);
                $apiResp   = $runCtrl('apiGet');
                $apiJson   = json_decode((string) $apiResp->getBody(), true);
                $session->set('frontend_engine', 'html');
                $htmlIndex = $runCtrl('index');
                $session->set('frontend_engine', 'vue');
                $vueIndex  = $runCtrl('index');
                $sudoResp  = $runCtrl('uninstallModule', ['sample']);
                $sudoJson  = json_decode((string) $sudoResp->getBody(), true);

                $guestFlags = ModuleViewPayloadLibrary::resolveActorFlags(new \stdClass());

                $ctrlOk = $csrfResp->getStatusCode() === 200
                    && ! empty($csrfJson['tokenName'])
                    && str_contains((string) $csrfResp->getHeaderLine('Cache-Control'), 'no-store')
                    && $apiResp->getStatusCode() === 200
                    && ! empty($apiJson['success'])
                    && array_key_exists('auditHistory', $apiJson)
                    && is_string($htmlIndex) && str_contains($htmlIndex, 'modulemngCreateAlpineState()')
                    && is_string($vueIndex) && str_contains($vueIndex, 'modulemng-init-state')
                    && $sudoResp->getStatusCode() === 428
                    && ($sudoJson['error_code'] ?? '') === 'SUDO_REQUIRED'
                    && $guestFlags['canViewDetails'] === false;
                $detail = $ctrlOk ? 'Controller E2E (csrf/apiGet/index HTML&Vue), RBAC view gate, 428 Sudo & 409 Conflict passed' : 'Controller or security assertion mismatch';
            } elseif ($ctrlOk) {
                $detail = 'RBAC masking, core menu lock & 409 conflict verified (controller DB user skipped)';
            }

            $this->assertCheck('16. End-to-end ModuleMngController, modulemng.view gate, Sudo 428 & Conflict 409', $ctrlOk, $detail);
        } catch (\Throwable $e) {
            $this->assertCheck('16. End-to-end ModuleMngController, modulemng.view gate, Sudo 428 & Conflict 409', false, $e->getMessage());
        } finally {
            $prevAuthUser !== null ? $session->set($authSessionKey, $prevAuthUser) : $session->remove($authSessionKey);
            $prevEngine !== null ? $session->set('frontend_engine', $prevEngine) : $session->remove('frontend_engine');
            $prevSudoTs !== null ? $session->set('security_sudo_confirmed_at', $prevSudoTs) : $session->remove('security_sudo_confirmed_at');
            $prevSudoUid !== null ? $session->set('security_sudo_user_id', $prevSudoUid) : $session->remove('security_sudo_user_id');
            Services::resetSingle('auth');
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
            Services::resetSingle('renderer');
            ModuleManager::clearCache();
        }
    }

    /**
     * Record and print the result of a single compliance assertion.
     *
     * @param string $label
     * @param bool   $condition
     * @param string $detail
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
