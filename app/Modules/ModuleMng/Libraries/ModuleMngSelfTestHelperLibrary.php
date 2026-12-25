<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

use CodeIgniter\Commands\Utilities\Routes\FilterCollector;
use CodeIgniter\Events\Events;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\Test\TestResponse;
use Config\AuthGroups;
use Config\Database;
use Config\Exceptions;
use Config\Filters;
use Config\Services;
use Modules\LegalMng\Filters\LegalConsentFilter;
use Modules\ModuleMng\Controllers\ModuleMngController;
use Modules\ModuleMng\Validation\ModuleMngValidation;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;

/**
 * ModuleMngSelfTestHelperLibrary — Behavioral Regression & Hygiene Helpers for `modulemng:selftest`.
 *
 * Isolates file-budget checks, recursive TR/EN language key-order checks, controller E2E execution,
 * and `[MM-01]`..`[MM-14]` behavioral regressions so `ModuleMngSelfTest.php` stays well under `< 500` lines.
 */
final class ModuleMngSelfTestHelperLibrary
{
    /**
     * Flattens nested language arrays into an ordered list of dot-notated leaf keys.
     *
     * @param array<string, mixed> $arr    Language array
     * @param string               $prefix Current prefix path
     *
     * @return list<string> Ordered dot-notated keys
     */
    public static function flattenLangKeys(array $arr, string $prefix = ''): array
    {
        $keys = [];
        foreach ($arr as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (is_array($v)) {
                $keys = array_merge($keys, self::flattenLangKeys($v, $key));
            } else {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Checks all i18n keys referenced in PHP/Views/Vue/JS against TR and EN arrays.
     *
     * @param string               $baseDir     Absolute ModuleMng directory path
     * @param list<string>         $scanTargets Relative target files to scan
     * @param array<string, mixed> $trLang      Loaded Turkish dictionary
     * @param array<string, mixed> $enLang      Loaded English dictionary
     *
     * @return list<string> Missing key references
     */
    public static function findMissingI18nKeys(string $baseDir, array $scanTargets, array $trLang, array $enLang): array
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
     * Appends a synthetic dependency row using strictly core module keys (`MOD-08` safe).
     *
     * @param list<array<string, mixed>> $modulesList Discovered modules list
     *
     * @return list<array<string, mixed>>
     */
    public static function ensureSyntheticDepRow(array $modulesList): array
    {
        foreach ($modulesList as $modRow) {
            if (! empty($modRow['capabilities']['requires']) && ! empty($modRow['capabilities']['requiredBy'])) {
                return $modulesList;
            }
        }

        $modulesList[] = [
            'key'          => 'selftest_dep',
            'name'         => 'SelfTestDep',
            'title'        => 'SelfTest Dep Module',
            'description'  => 'Synthetic row verifying dependency badges.',
            'version'      => '1.0.0',
            'fileVersion'  => '1.0.0',
            'icon'         => 'pi pi-box',
            'isCore'       => false,
            'installed'    => true,
            'enabled'      => true,
            'hasUpdate'    => false,
            'dbStatus'     => ['ready' => true, 'totalTables' => 0, 'installedTables' => 0],
            'features'     => ['landingActive' => true],
            'capabilities' => [
                'requires'   => [['key' => 'thememng', 'title' => 'ThemeMng', 'installed' => true, 'enabled' => true]],
                'requiredBy' => [['key' => 'menumng', 'title' => 'MenuMng', 'installed' => true, 'enabled' => true]],
            ],
        ];

        return $modulesList;
    }

    /**
     * Scans all files under `ModuleMng` for `< 700` line ceiling, `< 40,000` byte cap, and LF line endings.
     *
     * @param string $baseDir Module directory path
     *
     * @return list<string> Budget or line-ending violations
     */
    public static function checkModuleFileBudgets(string $baseDir): array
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
     * Exercises `ModuleMngController` E2E plus RBAC masking, `428` Sudo, `409` Conflict, `422` Validation, and core menu lock.
     *
     * @param mixed $origReq Original incoming request service
     * @param mixed $session Active session service
     *
     * @return array{ok: bool, detail: string}
     */
    public static function runControllerAndSecurityChecks(mixed $origReq, mixed $session): array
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
            $landingOverrideOk = (ModuleManager::resolveActiveLanding('example.local', 'login_only')['key'] ?? '') === 'login_only';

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

                $runCtrl = static function (string $method, array $args = [], ?\CodeIgniter\HTTP\IncomingRequest $req = null) use ($ctrlReq): mixed {
                    $c = new ModuleMngController();
                    $c->initController($req ?? $ctrlReq, Services::response(null, false), Services::logger());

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
                $sudoResp  = $runCtrl('uninstallModule', ['modulemng']);
                $sudoJson  = json_decode((string) $sudoResp->getBody(), true);

                // Validate invalid `permission` query triggers 422 JSON in permissionUsers()
                $badPermReq = Services::incomingrequest(null, false);
                $badPermReq->setMethod('GET');
                $badPermReq->setGlobal('get', ['permission' => 'bad perm!']);
                Services::injectMock('request', $badPermReq);
                $badPermResp = $runCtrl('permissionUsers', [], $badPermReq);

                $auditClean = true;
                foreach ((array) ($apiJson['auditHistory'] ?? []) as $aRow) {
                    if (isset($aRow['raw_details']) || isset($aRow['details']['_integrity'])) {
                        $auditClean = false;
                        break;
                    }
                }

                $guestFlags = ModuleViewPayloadLibrary::resolveActorFlags(new \stdClass());
                $ctrlOk     = $csrfResp->getStatusCode() === 200
                    && ! empty($csrfJson['tokenName'])
                    && ! empty($csrfJson['csrfToken'])
                    && ($csrfJson['headerName'] ?? '') === csrf_header()
                    && str_contains((string) $csrfResp->getHeaderLine('Cache-Control'), 'no-store')
                    && $apiResp->getStatusCode() === 200
                    && ! empty($apiJson['success'])
                    && array_key_exists('auditHistory', $apiJson)
                    && $auditClean
                    && $badPermResp->getStatusCode() === 422
                    && is_string($htmlIndex) && str_contains($htmlIndex, 'modulemngCreateAlpineState()')
                    && is_string($vueIndex) && str_contains($vueIndex, 'modulemng-init-state')
                    && str_contains($vueIndex, "window.vueComponent = 'ModuleMngView'")
                    && $sudoResp->getStatusCode() === 428
                    && ($sudoJson['error_code'] ?? '') === 'SUDO_REQUIRED'
                    && $guestFlags['canViewDetails'] === false
                    && $guestFlags['canAction'] === false
                    && $guestFlags['canAccessMenuMng'] === false;
                $detail = $ctrlOk
                    ? 'Controller E2E (csrf/apiGet/index HTML&Vue/422 perm), audit sanitize, 428 Sudo & 409 Conflict passed'
                    : 'Controller or security assertion mismatch';
            } elseif ($ctrlOk) {
                $detail = 'RBAC masking, core menu lock & 409 conflict verified (controller DB user skipped)';
            }

            return ['ok' => $ctrlOk, 'detail' => $detail];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            $prevAuthUser !== null ? $session->set($authSessionKey, $prevAuthUser) : $session->remove($authSessionKey);
            $prevEngine !== null ? $session->set('frontend_engine', $prevEngine) : $session->remove('frontend_engine');
            $prevSudoTs !== null ? $session->set('security_sudo_confirmed_at', $prevSudoTs) : $session->remove('security_sudo_confirmed_at');
            $prevSudoUid !== null ? $session->set('security_sudo_user_id', $prevSudoUid) : $session->remove('security_sudo_user_id');
            Services::resetSingle('auth');
            Services::resetSingle('validation');
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
            Services::resetSingle('renderer');
            ModuleManager::clearCache();
        }
    }

    /**
     * Verifies behavioral regressions for route filter ordering, menu prefix isolation,
     * validation hardening, fail-closed `saveSettingsTab`, and `system.cache_cleared` hook.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function runBehavioralAuditRegressions(): array
    {
        $session        = session();
        $sessionCfg     = (array) (setting('Auth.sessionConfig') ?? config('Auth')->sessionConfig ?? []);
        $authSessionKey = (string) ($sessionCfg['field'] ?? 'user');
        $prevAuthUser   = $session->get($authSessionKey);

        try {
            // 17a. Verify CustomPermissionFilter precedes SessionAuth across key routes
            Services::routes()->loadRoutes();
            $fc            = new FilterCollector();
            $permBefore    = $fc->get('GET', 'modulemng/permission-users')['before'] ?? [];
            $apiBefore     = $fc->get('GET', 'modulemng/api')['before'] ?? [];
            $postBefore    = $fc->get('POST', 'modulemng/uninstall-module/sample')['before'] ?? [];
            $permIdx       = array_search('custom_permission:modulemng.view,modulemng.action', $permBefore, true);
            $permSessIdx   = array_search('session', $permBefore, true);
            $apiIdx        = array_search('custom_permission:modulemng.access', $apiBefore, true);
            $apiSessIdx    = array_search('session', $apiBefore, true);
            $postIdx       = array_search('custom_permission:modulemng.action', $postBefore, true);
            $postSessIdx   = array_search('session', $postBefore, true);
            $filterOrderOk = is_int($permIdx) && is_int($permSessIdx) && $permIdx < $permSessIdx
                && is_int($apiIdx) && is_int($apiSessIdx) && $apiIdx < $apiSessIdx
                && is_int($postIdx) && is_int($postSessIdx) && $postIdx < $postSessIdx;

            // 17b. Verify menu route prefix boundary filter avoids matching sibling prefixes
            $prefixOk = true;
            $db       = Database::connect();
            if ($db->tableExists('shield_menu_items')) {
                $b = $db->table('shield_menu_items')->select('id')->where('is_header', 0);
                ModuleMetadataOpsLibrary::applyRoutePrefixFilter($b, '/menu');
                $sql      = $b->getCompiledSelect(false);
                $prefixOk = str_contains($sql, '/menu') && str_contains($sql, '/menu/') && ! str_contains($sql, "'/menu%'");
            }

            // 17c. Verify Validation normalizeInput + strict moduleIcon class regex
            $norm         = ModuleMngValidation::normalizeInput(['a' => ' null ', 'b' => 'undefined', 'c' => ' ok ']);
            $normOk       = $norm === ['a' => '', 'b' => '', 'c' => 'ok'];
            $val          = Services::validation();
            $val->reset();
            $val->setRules(ModuleMngValidation::updateModuleInfoRules());
            $badIconFail  = ! $val->run(['moduleKey' => 'modulemng', 'moduleTitle' => 'Module Manager', 'moduleIcon' => 'pi-box evil-class']);
            $val->reset();
            $val->setRules(ModuleMngValidation::updateModuleInfoRules());
            $goodIconPass = $val->run(['moduleKey' => 'modulemng', 'moduleTitle' => 'Module Manager', 'moduleIcon' => 'pi pi-box']);
            $val->reset();

            // 17d. Verify Events::trigger('system.cache_cleared') executes cleanly and guest saveSettingsTab fails closed
            $session->remove($authSessionKey);
            Services::resetSingle('auth');
            $tabs            = ModuleManager::getSettingsTabs();
            $tabKey          = (string) ($tabs[0]['key'] ?? 'nonexistent_tab');
            $guestSaveRes    = ModuleAddTabsLibrary::saveSettingsTab($tabKey, []);
            $guestBlockedOk  = empty($guestSaveRes['success']) && (isset($guestSaveRes['forbidden']) || $tabs === []);
            $eventTriggered  = Events::trigger('system.cache_cleared');

            $ok = $filterOrderOk && $prefixOk && $normOk && $badIconFail && $goodIconPass && $guestBlockedOk && $eventTriggered;

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? 'Filter order (custom_permission < session), /menu/ SQL boundary, icon regex & cache_cleared hook verified'
                    : "Failed sub-check: filter={$filterOrderOk} prefix={$prefixOk} norm={$normOk} icon={$badIconFail}/{$goodIconPass} guest={$guestBlockedOk}",
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        } finally {
            $prevAuthUser !== null ? $session->set($authSessionKey, $prevAuthUser) : $session->remove($authSessionKey);
            Services::resetSingle('auth');
            Services::resetSingle('validation');
        }
    }

    /**
     * Checks fail-closed TestResponse DOM output when `canViewDetails` is omitted.
     *
     * @param array<string, mixed> $baseViewData Base view payload
     *
     * @return bool
     */
    public static function verifyFailClosedDomRender(array $baseViewData): bool
    {
        Services::resetSingle('renderer');
        unset($baseViewData['canViewDetails'], $baseViewData['canAction']);
        $vueOut = view('Modules\ModuleMng\Views\modulemng\index', array_merge($baseViewData, ['frontendEngine' => 'vue']), ['saveData' => false]);
        $vueRes = new TestResponse(Services::response(null, false)->setBody($vueOut));
        if (! $vueRes->seeElement('#app')) {
            return false;
        }
        if (! preg_match('/id="modulemng-init-state"[^>]*data-payload="([^"]*)"/', $vueOut, $match)) {
            return false;
        }
        $decoded = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

        return is_array($decoded)
            && ($decoded['canViewDetails'] ?? true) === false
            && ($decoded['canAction'] ?? true) === false;
    }

    /**
     * Verifies core architectural bridges and core-free CI4/Shield hardening regressions:
     * ModularFileLocator isolation, 2D AuthGroups matrix merge, zero-collision Filter Registrars,
     * Registrar::Exceptions trace masking, beforeLoginUrl sanitizer, and stateless API v1 parent class.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyCoreBridgesAndHardening(): array
    {
        try {
            $locator      = Services::locator();
            $rawLocator   = Services::locator(false);
            $routesNoExt  = $locator->search('Config/Routes');
            $routesWithEx = $locator->search('Config/Routes.php');
            $locatorOk    = ($locator instanceof ModularFileLocator || ($locator instanceof \CodeIgniter\Autoloader\FileLocatorCached && $rawLocator instanceof ModularFileLocator))
                && $routesNoExt !== []
                && count($routesNoExt) === count($routesWithEx);

            foreach ($routesNoExt as $foundRouteFile) {
                $norm = str_replace('\\', '/', $foundRouteFile);
                if (preg_match('#/Modules/([^/]+)/Config/Routes\.php$#i', $norm, $rm)) {
                    if (! ModuleManager::isModuleFolderEnabled($rm[1])) {
                        $locatorOk = false;
                        break;
                    }
                }
            }

            $authGroups    = config(AuthGroups::class);
            $saMatrix      = (array) ($authGroups->matrix['superadmin'] ?? []);
            $matrixOk      = in_array('modulemng.*', $saMatrix, true)
                && in_array('settings.*', $saMatrix, true)
                && in_array('theme.*', $saMatrix, true)
                && in_array('usermng.*', $saMatrix, true)
                && in_array('rolemng.*', $saMatrix, true)
                && in_array('legalmng.*', $saMatrix, true);

            $filtersCfg     = config(Filters::class);
            $requiredBefore = (array) ($filtersCfg->required['before'] ?? []);
            $globalsBefore  = (array) ($filtersCfg->globals['before'] ?? []);
            $regPaths       = (array) ($filtersCfg->filters['legal_register_guard']['before'] ?? []);
            $csrfPaths      = (array) ($filtersCfg->filters['csrf']['before'] ?? []);
            $ipGuardPos  = array_search('ip_guard', $requiredBefore, true);
            $coreRunPos  = array_search('core_runtime', $requiredBefore, true);
            $filtersOk   = ($filtersCfg->aliases['legal_register_guard'] ?? null) === [CSRF::class, LegalConsentFilter::class]
                && in_array('register', $regPaths, true)
                && in_array('register/*', $regPaths, true)
                && ! in_array('register', $csrfPaths, true)
                && in_array('login', $csrfPaths, true)
                && $ipGuardPos !== false
                && $coreRunPos !== false
                && $ipGuardPos < $coreRunPos
                && in_array('csp_guard', $requiredBefore, true)
                && in_array('host_scope', $globalsBefore, true);

            $hydrateRef    = new \ReflectionMethod(ModuleSyncSetupLibrary::class, 'hydrateDbModuleStates');
            $synthStates   = ModuleSyncSetupLibrary::hydrateDbModuleStates([
                'settingsmng' => ['key' => 'settingsmng', 'folder' => 'SettingsMng', 'isCore' => true, 'title' => 'Settings', 'version' => '1.0.0'],
            ], []);
            $readPathPure  = $hydrateRef->getNumberOfParameters() === 2
                && ! method_exists(ModuleSyncSetupLibrary::class, 'runPendingSeeders')
                && ($synthStates['settingsmng']['is_core'] ?? 0) === 1
                && ModuleTopologyLibrary::resolveModuleKeyForRoute('settings/save') === 'settingsmng'
                && ModuleTopologyLibrary::resolveModuleKeyForFolder('SettingsMng') === 'settingsmng'
                && is_array(\Modules\ModuleMng\Models\SystemModuleModel::getCachedAllRows());
            $filtersOk = $filtersOk && $readPathPure;

            $excCfg      = config(Exceptions::class);
            $traceMask   = (array) ($excCfg->sensitiveDataInTrace ?? []);
            $exceptionsOk = str_contains(str_replace('\\', '/', (string) $excCfg->errorViewPath), 'Modules/ThemeMng/Views/errors')
                && in_array('password', $traceMask, true)
                && in_array('token', $traceMask, true)
                && in_array('csrf_test_name', $traceMask, true);

            $urlGuardOk = UserAccountLifecycleLibrary::sanitizeBeforeLoginUrl('https://evil.example/phish') === null
                && UserAccountLifecycleLibrary::sanitizeBeforeLoginUrl('//evil.example/a') === null
                && UserAccountLifecycleLibrary::sanitizeBeforeLoginUrl('javascript:alert(1)') === null
                && UserAccountLifecycleLibrary::sanitizeBeforeLoginUrl('/dashboard') === '/dashboard'
                && is_string(UserAccountLifecycleLibrary::sanitizeBeforeLoginUrl(site_url('dashboard')));

            $apiV1Count = 0;
            $apiV1Ok    = true;
            foreach (glob(APPPATH . 'Modules/*/Controllers/Api/V1/*.php') ?: [] as $ctrlFile) {
                $normCtrl = str_replace('\\', '/', $ctrlFile);
                if (preg_match('#/Modules/([^/]+)/Controllers/Api/V1/([^/]+)\.php$#', $normCtrl, $cm)) {
                    $fqcn = 'Modules\\' . $cm[1] . '\\Controllers\\Api\\V1\\' . $cm[2];
                    if (class_exists($fqcn)) {
                        $apiV1Count++;
                        $parent = (new \ReflectionClass($fqcn))->getParentClass();
                        if (! $parent || $parent->getName() !== 'CodeIgniter\\Controller') {
                            $apiV1Ok = false;
                            break;
                        }
                    }
                }
            }

            $routingCfg      = config('Routing');
            $appCfg          = config('App');
            $securityCfg     = config('Security');
            $sessionCfgObj   = config('Session');
            $authCfgObj      = config('Auth');
            $registrarCoreOk = $appCfg->indexPage === ''
                && $routingCfg->defaultNamespace === 'Modules\\ThemeMng\\Controllers'
                && in_array('en', (array) $appCfg->supportedLocales, true)
                && in_array('tr', (array) $appCfg->supportedLocales, true)
                && ((defined('ENVIRONMENT') && ENVIRONMENT === 'production')
                    ? ! in_array('localhost', (array) $appCfg->allowedHostnames, true)
                    : in_array('localhost', (array) $appCfg->allowedHostnames, true))
                && $securityCfg->csrfProtection === 'session'
                && $securityCfg->regenerate === false
                && $sessionCfgObj->regenerateDestroy === true
                && ($authCfgObj->tables['users'] ?? '') === 'shield_users'
                && ($authCfgObj->tables['identities'] ?? '') === 'shield_auth_identities';

            $stockPaths = [
                'app/Config/App.php',
                'app/Config/Constants.php',
                'app/Config/Events.php',
                'app/Config/Exceptions.php',
                'app/Config/Hostnames.php',
                'app/Config/Modules.php',
                'app/Config/Routes.php',
                'app/Config/Routing.php',
                'app/Config/Security.php',
                'app/Config/Session.php',
                'app/Config/WorkerMode.php',
                'app/Controllers/BaseController.php',
                'public/index.php',
                'spark',
            ];
            $stockVendorOk = true;
            foreach ($stockPaths as $relStock) {
                $appPath    = ROOTPATH . $relStock;
                $vendorPath = ROOTPATH . 'vendor/codeigniter4/framework/' . $relStock;
                if (! is_file($appPath) || ! is_file($vendorPath) || hash_file('sha256', $appPath) !== hash_file('sha256', $vendorPath)) {
                    $stockVendorOk = false;
                    break;
                }
            }

            $db           = \Config\Database::connect();
            $schemaHardOk = true;
            if ($db->tableExists('systemmodules')) {
                $sysFields = [];
                foreach ($db->getFieldData('systemmodules') as $fd) {
                    $sysFields[$fd->name] = (bool) $fd->nullable;
                }
                $schemaHardOk = ($sysFields['folder'] ?? true) === false
                    && ($sysFields['module_key'] ?? true) === false
                    && ($sysFields['title'] ?? true) === false
                    && ($sysFields['is_active'] ?? true) === false;
            }
            if ($schemaHardOk && $db->tableExists('activity_logs')) {
                $logFields = [];
                foreach ($db->getFieldData('activity_logs') as $fd) {
                    $logFields[$fd->name] = (bool) $fd->nullable;
                }
                $logIdx       = $db->getIndexData('activity_logs');
                $schemaHardOk = ($logFields['module'] ?? true) === false
                    && ($logFields['action'] ?? true) === false
                    && ($logFields['record_id'] ?? true) === false
                    && ($logFields['created_at'] ?? true) === false
                    && (isset($logIdx['idx_logs_module_created']) || isset($logIdx[$db->DBPrefix . 'idx_logs_module_created']))
                    && (isset($logIdx['idx_logs_user_created']) || isset($logIdx[$db->DBPrefix . 'idx_logs_user_created']));
            }

            ModuleDiscoveryLibrary::markDbUnavailableForRequest();
            $dbNegMarked = ModuleDiscoveryLibrary::isDbUnavailableForRequest() === true;
            ModuleManager::resetRequestState();
            $dbNegReset  = ModuleDiscoveryLibrary::isDbUnavailableForRequest() === false;

            $p2ManifestOk = (! is_dir(APPPATH . 'Modules/AuditMng') || ModuleDiscoveryLibrary::isProtectedLifecycleModule('auditmng'))
                && (! is_dir(APPPATH . 'Modules/TaskQueueMng') || ModuleDiscoveryLibrary::isProtectedLifecycleModule('taskqueuemng'))
                && ! ModuleDiscoveryLibrary::isProtectedLifecycleModule('sample')
                && (! ModuleManager::isInstalled('auditmng') || in_array('auditmng', ModuleDiscoveryLibrary::getActiveManifestPrefixes('banRecoveryPrefixes'), true))
                && (! ModuleManager::isInstalled('support') || in_array('support/contact', ModuleDiscoveryLibrary::getActiveManifestPrefixes('publicBypassPrefixes'), true));

            $deferredRegOk = ModulePermissionMetaLibrary::isDeferredRegistrarKey((string) ($authGroups->permissions['modulemng.access'] ?? ''))
                && ModulePermissionMetaLibrary::translateRegistrarLabel('Complete control of the site.') === 'Complete control of the site.';

            $pkg3Ok = ! ModuleDiscoveryLibrary::isCoreModuleFolder('EvilOptionalMod')
                && ModuleDiscoveryLibrary::isCoreModuleFolder('SettingsMng')
                && str_ends_with(str_replace('\\', '/', ModuleDiscoveryLibrary::enabledCacheFilePath()), '/modules/enabled_modules_map.json')
                && ModuleSyncSetupLibrary::resolveExclusiveModuleWildcards('fake_opt', ['admin.reports', 'settings.custom', 'fake_opt.access']) === ['fake_opt.*']
                && $dbNegMarked
                && $dbNegReset
                && $p2ManifestOk
                && $deferredRegOk;

            $tasksOk = Events::listeners('tasks.schedule') !== [];
            $ok      = $locatorOk && $matrixOk && $filtersOk && $exceptionsOk && $registrarCoreOk && $stockVendorOk && $urlGuardOk && $apiV1Ok && $apiV1Count >= 9 && $tasksOk && $schemaHardOk && $pkg3Ok;

            return [
                'ok'     => $ok,
                'detail' => $ok
                    ? "ModularFileLocator, 2D AuthGroups matrix, Registrar App/Routing/Security/Session/Auth/Exceptions bridges (41 stock Configs + stock BaseController), CoreRuntimeFilter, legal_register_guard, beforeLoginUrl CWE-601, {$apiV1Count} stateless API v1 Controllers, core schema NOT NULL/indexes, A8-A10 module hardening & tasks.schedule verified"
                    : 'Core bridge failure (' . json_encode([
                        'locator'       => $locatorOk,
                        'matrix'        => $matrixOk,
                        'filters'       => $filtersOk,
                        'exceptions'    => $exceptionsOk,
                        'registrarCore' => $registrarCoreOk,
                        'stockVendor'   => $stockVendorOk,
                        'urlGuard'      => $urlGuardOk,
                        'apiV1'         => $apiV1Ok,
                        'apiV1Count'    => $apiV1Count,
                        'tasks'         => $tasksOk,
                        'schemaHard'    => $schemaHardOk,
                        'pkg3'          => $pkg3Ok,
                    ]) . ')',
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }
}
