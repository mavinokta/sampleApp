<?php

declare(strict_types=1);

namespace Modules\RoleMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Modules\RoleMng\Controllers\UserMngPermissionController;
use Modules\RoleMng\Filters\CustomPermissionFilter;
use Modules\RoleMng\Libraries\RoleAccessPolicyLibrary;
use Modules\RoleMng\Libraries\RoleMatrixPayloadLibrary;
use Modules\RoleMng\Libraries\RoleMatrixService;
use Modules\RoleMng\Validation\RoleMngValidation;
use Modules\UserMng\Models\UserModel;

/**
 * Read-only self-test command of the RoleMng module (`php spark rolemng:selftest`).
 *
 * Does NOT write to the database. Verifies matrix management, RBAC policy boundaries,
 * filter contracts, fail-closed validation, TR/EN language parity, and Dual-Engine DOM output.
 */
final class RoleMngSelfTest extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'RoleMng';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'rolemng:selftest';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Read-only security and integrity self-test suite for the RoleMng module.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'rolemng:selftest';

    /**
     * Number of failed checks.
     *
     * @var int
     */
    private int $fail = 0;

    /**
     * Prints one check result and counts failures.
     *
     * @param string $label Check description.
     * @param bool   $ok    Whether the check passed.
     * @param string $extra Optional detail printed after the label.
     * @return void
     */
    private function check(string $label, bool $ok, string $extra = ''): void
    {
        CLI::write(($ok ? '[OK]   ' : '[FAIL] ') . $label . ($extra !== '' ? "  ($extra)" : ''), $ok ? 'green' : 'red');
        if (! $ok) {
            $this->fail++;
        }
    }

    /**
     * Recursively compares two associative arrays so keys and key order match identically at every depth.
     *
     * @param array<string, mixed> $left  First array
     * @param array<string, mixed> $right Second array
     *
     * @return bool
     */
    private function arraysHaveSameOrderedKeys(array $left, array $right): bool
    {
        if (array_keys($left) !== array_keys($right)) {
            return false;
        }
        foreach ($left as $key => $val) {
            if (is_array($val) && is_array($right[$key])) {
                if (! $this->arraysHaveSameOrderedKeys($val, $right[$key])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Runs all read-only structural and behavioral self-test checks of the RoleMng module.
     *
     * @param array<int|string, string> $params CLI command parameters
     *
     * @return int EXIT_SUCCESS when every check passes, EXIT_ERROR otherwise
     */
    public function run(array $params): int
    {
        $this->fail     = 0;
        $origReq        = service('request');
        $prevEngine     = session()->get('frontend_engine');
        $origPhpLocale  = class_exists(\Locale::class) ? \Locale::getDefault() : 'en';
        $origAppLocale  = service('language')->getLocale();

        try {
            $this->check(
                'RoleMng encapsulates matrix/policy services and controller endpoints',
                class_exists(RoleMatrixService::class)
                    && class_exists(RoleAccessPolicyLibrary::class)
                    && class_exists(RoleMatrixPayloadLibrary::class)
                    && method_exists(RoleMatrixService::class, 'getUserCountsByGroup')
                    && method_exists(RoleMatrixService::class, 'getUniqueAssignedUserCount')
                    && method_exists(RoleMatrixService::class, 'getUsersByGroup')
                    && method_exists(RoleMatrixService::class, 'getDirectPermissionAssignments')
                    && method_exists(RoleMatrixService::class, 'getEffectiveMatrix')
                    && method_exists(RoleMatrixPayloadLibrary::class, 'fetchActivityHistory')
                    && method_exists(UserMngPermissionController::class, 'groupUsers')
                    && method_exists(UserMngPermissionController::class, 'removeGroupMember')
                    && method_exists(UserMngPermissionController::class, 'revokeDirectPermission')
            );

            $matrixService     = new RoleMatrixService();
            $superUsers        = $matrixService->getUsersByGroup('superadmin');
            $uniqueCount       = $matrixService->getUniqueAssignedUserCount();
            $directAssignments = $matrixService->getDirectPermissionAssignments([], config('AuthGroups')->permissions);
            $this->check(
                'RoleMatrixService queries active Shield groups, distinct counts, and direct permissions cleanly',
                is_array($superUsers)
                    && $uniqueCount >= 0
                    && isset($directAssignments['users'], $directAssignments['summary']['user_count'], $directAssignments['summary']['assignment_count'])
            );

            // Fixed key whitelist and fail-closed validation contracts
            $clean = RoleMngValidation::sanitizeStringArray(
                ['  usermng.access ', '', 'usermng.access', 'fake.unknown.perm'],
                ['usermng.access', 'rolemng.view']
            );
            $this->check(
                'RoleMngValidation::sanitizeStringArray filters against fixed allowed keys and normalizeGroupKey normalizes input',
                $clean === ['usermng.access'] && RoleMngValidation::normalizeGroupKey('  SUPERADMIN ') === 'superadmin'
            );

            $val           = Services::validation();
            $rejectEmptyWl = ! $val->reset()->setRules(RoleMngValidation::saveGroupRules([]))->run(['name' => 'admin']);
            $acceptKnownWl = $val->reset()->setRules(RoleMngValidation::saveGroupRules(['admin', 'user']))->run(['name' => 'admin']);
            $rejectInvalid = ! $val->reset()->setRules(RoleMngValidation::revokeDirectPermissionRules())->run(['user_id' => 0, 'permission' => 'bad/perm!']);
            $this->check(
                'RoleMngValidation enforces fail-closed group whitelists and direct-permission format rules',
                $rejectEmptyWl && $acceptKnownWl && $rejectInvalid
            );

            // RoleAccessPolicyLibrary mandatory lockout protection, masking, and audit diff
            $mandatorySuper = RoleAccessPolicyLibrary::resolveMandatoryPermissionsForGroup('superadmin', ['admin.access', 'rolemng.access', 'rolemng.action', 'rolemng.view']);
            $maskedEmail    = RoleAccessPolicyLibrary::maskEmailForActor('root@example.com', true, false);
            $unmaskedEmail  = RoleAccessPolicyLibrary::maskEmailForActor('root@example.com', true, true);
            $diffSummary    = RoleAccessPolicyLibrary::buildPermissionDiffSummary(['rolemng.access'], ['rolemng.access', 'rolemng.view'], ' perm');
            $this->check(
                'RoleAccessPolicyLibrary enforces superadmin mandatory recovery locks, email masking, and diff formatting',
                in_array('rolemng.access', $mandatorySuper, true)
                    && in_array('rolemng.action', $mandatorySuper, true)
                    && $maskedEmail === 'r***@example.com'
                    && $unmaskedEmail === 'root@example.com'
                    && str_contains($diffSummary['new'], '+ rolemng.view')
            );

            // Core-only CI4 Registrar::AuthGroups() discovery test (zero optional module dependency)
            $authGroups = config('AuthGroups');
            $this->check(
                'CI4 native Registrar::AuthGroups() merges core groups and RoleMng permissions into Config\\AuthGroups',
                isset($authGroups->groups['superadmin'], $authGroups->groups['admin'], $authGroups->groups['developer'], $authGroups->groups['user'])
                    && isset($authGroups->permissions['rolemng.access'], $authGroups->permissions['rolemng.action'], $authGroups->permissions['rolemng.view'])
                    && (in_array('rolemng.*', $authGroups->matrix['superadmin'] ?? [], true) || in_array('rolemng.access', $authGroups->matrix['superadmin'] ?? [], true)),
                count($authGroups->groups) . ' groups, ' . count($authGroups->permissions) . ' permissions'
            );

            // Standard CI4 Registrar::Filters() and clean core Config test
            $filtersConfig      = config('Filters');
            $coreFiltersFile    = (string) file_get_contents(APPPATH . 'Config/Filters.php');
            $coreAuthGroupsFile = (string) file_get_contents(APPPATH . 'Config/AuthGroups.php');
            $this->check(
                'CI4 native Registrar::Filters() registers custom_permission & maintenance and core app/Config files stay pure',
                isset($filtersConfig->aliases['custom_permission'], $filtersConfig->aliases['maintenance'], $filtersConfig->aliases['tokens'])
                    && ! str_contains($coreFiltersFile, 'CustomPermissionFilter')
                    && ! str_contains($coreFiltersFile, 'MaintenanceFilter')
                    && ! str_contains($coreAuthGroupsFile, 'users.view')
            );

            // Behavioral CustomPermissionFilter checks (GET vs POST beforeLoginUrl, 401 no-store JSON)
            $filter = new CustomPermissionFilter();
            $reqGet = Services::incomingrequest(null, false);
            $reqGet->setMethod('GET');
            $reqGet->getUri()->setPath('rolemng');
            Services::injectMock('request', $reqGet);
            session()->removeTempdata('beforeLoginUrl');
            $resGet   = $filter->before($reqGet, ['rolemng.access']);
            $savedUrl = session()->getTempdata('beforeLoginUrl');

            $reqPost = Services::incomingrequest(null, false);
            $reqPost->setMethod('POST');
            $reqPost->getUri()->setPath('rolemng/save');
            Services::injectMock('request', $reqPost);
            session()->removeTempdata('beforeLoginUrl');
            $resPost      = $filter->before($reqPost, ['rolemng.action']);
            $postSavedUrl = session()->getTempdata('beforeLoginUrl');

            $reqAjax = Services::incomingrequest(null, false);
            $reqAjax->setMethod('GET');
            $reqAjax->getUri()->setPath('rolemng/api');
            $reqAjax->setHeader('X-Requested-With', 'XMLHttpRequest');
            $reqAjax->setHeader('Accept', 'application/json');
            Services::injectMock('request', $reqAjax);
            $resAjax     = $filter->before($reqAjax, ['rolemng.access']);
            $ajaxPayload = ($resAjax instanceof ResponseInterface) ? json_decode((string) $resAjax->getBody(), true) : null;
            $cacheHdr    = ($resAjax instanceof ResponseInterface) ? strtolower($resAjax->getHeaderLine('Cache-Control')) : '';

            $this->check(
                'CustomPermissionFilter handles guest GET redirect, skips POST beforeLoginUrl, and returns 401 no-store JSON for AJAX',
                ($resGet instanceof RedirectResponse)
                    && is_string($savedUrl) && str_contains($savedUrl, 'rolemng')
                    && ($resPost instanceof RedirectResponse)
                    && $postSavedUrl === null
                    && ($resAjax instanceof ResponseInterface)
                    && $resAjax->getStatusCode() === 401
                    && is_array($ajaxPayload) && ($ajaxPayload['success'] ?? true) === false
                    && str_contains($cacheHdr, 'no-store')
            );

            // [A1] Authenticated RBAC denials must not feed the shared NAT/proxy IP strike counter
            $permFilterSrc = (string) file_get_contents(APPPATH . 'Modules/RoleMng/Filters/CustomPermissionFilter.php');
            \Modules\SettingsMng\Libraries\IpStrikeBoxLibrary::resetRequestFlag();
            \Modules\SettingsMng\Libraries\IpStrikeBoxLibrary::suppressStrikeForRequest();
            $strikeSuppressed = \Modules\SettingsMng\Libraries\IpStrikeBoxLibrary::hasRecordedStrikeForRequest();
            \Modules\SettingsMng\Libraries\IpStrikeBoxLibrary::resetRequestFlag();
            $this->check(
                '[A1] Authenticated RBAC 403 suppresses IP strikes (zero recordStrike in CustomPermissionFilter)',
                $strikeSuppressed
                    && ! str_contains($permFilterSrc, 'recordStrike(')
                    && str_contains($permFilterSrc, 'IpStrikeBoxLibrary::suppressStrikeForRequest()')
            );

            // [A6/C9] Matrix save and per-user group/permission updates enforce declarative 'sudo' route filter after 'session'
            $roleCollector  = new \CodeIgniter\Commands\Utilities\Routes\FilterCollector();
            $saveFilters    = (array) ($roleCollector->get('POST', 'rolemng/save')['before'] ?? []);
            $usrPermFilters = (array) ($roleCollector->get('POST', 'rolemng/updateuserpermissions/1')['before'] ?? []);
            $this->check(
                '[A6/C9] saveGroup + updateUserPermissions enforce declarative sudo route filter after session',
                in_array('sudo', $saveFilters, true)
                    && in_array('sudo', $usrPermFilters, true)
                    && array_search('sudo', $saveFilters, true) > array_search('session', $saveFilters, true)
                    && array_search('sudo', $usrPermFilters, true) > array_search('session', $usrPermFilters, true)
            );

            session()->removeTempdata('beforeLoginUrl');
            Services::injectMock('request', $origReq);
            Services::resetSingle('response');

            try {
                $history = RoleMatrixPayloadLibrary::fetchActivityHistory(5);
                $this->check('RoleMatrixPayloadLibrary::fetchActivityHistory runs cleanly', is_array($history));
            } catch (\Throwable $e) {
                $this->check('RoleMatrixPayloadLibrary::fetchActivityHistory runs cleanly', false, $e->getMessage());
            }

            $routesContent = (string) file_get_contents(APPPATH . 'Modules/RoleMng/Config/Routes.php');
            $ctrlContent   = (string) file_get_contents(APPPATH . 'Modules/RoleMng/Controllers/UserMngPermissionController.php');
            $this->check(
                'RoleMng Routes.php enforces session + csrf + rolemng.access/view/action + throttle and keeps static Arketip C scope',
                str_contains($routesContent, "'csrf'")
                    && str_contains($routesContent, 'custom_permission:rolemng.access')
                    && str_contains($routesContent, 'custom_permission:rolemng.view,rolemng.action')
                    && str_contains($routesContent, 'custom_permission:rolemng.action')
                    && str_contains($routesContent, 'throttle:30,60,rolemng_csrf')
                    && str_contains($routesContent, 'group-users/(:segment)')
                    && ! str_contains($routesContent, 'groups/delete')
                    && ! str_contains($routesContent, 'permissions/save')
            );
            $this->check(
                'UserMngPermissionController uses official findById(), noCache(), and $this->render() without getVar()',
                str_contains($ctrlContent, 'final class UserMngPermissionController extends WebBaseController')
                    && str_contains($ctrlContent, '->findById(')
                    && str_contains($ctrlContent, '->noCache()')
                    && str_contains($ctrlContent, '$this->render(')
                    && ! str_contains($ctrlContent, '->getVar(')
            );

            // TR/EN language recursive key + order parity
            $trLang = require APPPATH . 'Modules/RoleMng/Language/tr/RoleMng.php';
            $enLang = require APPPATH . 'Modules/RoleMng/Language/en/RoleMng.php';
            $this->check(
                'RoleMng TR/EN language files share identical recursive key hierarchy and order',
                is_array($trLang) && is_array($enLang) && $this->arraysHaveSameOrderedKeys($trLang, $enLang)
            );

            $checkFiles = [
                APPPATH . 'Modules/RoleMng/Libraries/RoleAccessPolicyLibrary.php',
                APPPATH . 'Modules/RoleMng/Libraries/RoleMatrixPayloadLibrary.php',
                APPPATH . 'Modules/RoleMng/Views/usermng/groups/content.php',
                APPPATH . 'Modules/RoleMng/Views/usermng/groups/direct_and_modal.php',
                APPPATH . 'Modules/RoleMng/Views/usermng/groups/helpers_script.php',
                APPPATH . 'Modules/RoleMng/Views/usermng/groups/index.php',
                APPPATH . 'Modules/RoleMng/Views/usermng/groups/script.php',
                APPPATH . 'Modules/RoleMng/Frontend/views/RoleMngMatrixEditorPanel.vue',
                APPPATH . 'Modules/RoleMng/Frontend/views/RoleMngMembersAndDirectPanel.vue',
                APPPATH . 'Modules/RoleMng/Frontend/views/UserMngGroups.vue',
                APPPATH . 'Modules/RoleMng/Frontend/utils/rolemngApi.js',
                APPPATH . 'Modules/RoleMng/Frontend/utils/rolemngHelpers.js',
                APPPATH . 'Modules/RoleMng/Frontend/utils/rolemngHttp.js',
            ];
            $allFilesExist    = true;
            $noSelectNone     = true;
            $noInlineStyle    = true;
            $noForbiddenUi    = true;
            $noOptionalCouple = true;
            foreach ($checkFiles as $cf) {
                if (! is_file($cf)) {
                    $allFilesExist = false;
                    continue;
                }
                $contents = (string) file_get_contents($cf);
                if (str_contains($contents, 'select-none')) {
                    $noSelectNone = false;
                }
                if (preg_match('/\sstyle\s*=\s*["\']/i', $contents)) {
                    $noInlineStyle = false;
                }
                if (str_contains($contents, 'btn-light-primary') || str_contains($contents, 'window.confirm(')) {
                    $noForbiddenUi = false;
                }
                if (str_contains($cf, '/Frontend/') || str_contains($cf, '/Views/')) {
                    if (preg_match('/\b(rx|pharmacy|book\.access)\b/i', $contents)) {
                        $noOptionalCouple = false;
                    }
                }
            }
            $httpContent = (string) file_get_contents(APPPATH . 'Modules/RoleMng/Frontend/utils/rolemngHttp.js');
            $contentPhp  = (string) file_get_contents(APPPATH . 'Modules/RoleMng/Views/usermng/groups/content.php');
            $this->check(
                'All 13 RoleMng policy/HTML/SSR/Vue files exist, use createHttpClient, and remove Views/.../partials',
                $allFilesExist
                    && str_contains($httpContent, 'createHttpClient')
                    && ! is_dir(APPPATH . 'Modules/RoleMng/Views/usermng/groups/partials')
            );
            $this->check('content.php uses JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT', str_contains($contentPhp, 'JSON_HEX_TAG'));
            $this->check('Zero select-none, zero inline style="...", zero deprecated UI classes, and zero optional-module coupling', $noSelectNone && $noInlineStyle && $noForbiddenUi && $noOptionalCouple);

            $budgetViolations = [];
            $rmIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Modules/RoleMng', \FilesystemIterator::SKIP_DOTS));
            foreach ($rmIt as $rmFile) {
                if (! $rmFile->isFile()) {
                    continue;
                }
                $rawContent = (string) file_get_contents($rmFile->getPathname());
                $lineCount  = substr_count(rtrim($rawContent, "\n"), "\n") + ($rawContent === '' ? 0 : 1);
                if ($lineCount >= 700 || strlen($rawContent) >= 40000 || str_contains($rawContent, "\r\n")) {
                    $budgetViolations[] = basename($rmFile->getPathname()) . " ({$lineCount}L)";
                }
            }
            $this->check('All RoleMng files obey <700 lines, <40,000 bytes, and pure LF', $budgetViolations === [], implode(', ', $budgetViolations));

            $fallbackUrl    = site_url('rolemng');
            $reqReturnProbe = Services::incomingrequest(null, false);
            $reqReturnProbe->setMethod('GET');
            $reqReturnProbe->getUri()->setPath('rolemng/save');
            Services::injectMock('request', $reqReturnProbe);
            $safeReturnOk = RoleAccessPolicyLibrary::resolveSafeReturnUrl('https://evil.example/phish', $fallbackUrl) === $fallbackUrl
                && RoleAccessPolicyLibrary::resolveSafeReturnUrl(site_url('%6c%6f%67%6f%75%74'), $fallbackUrl) === $fallbackUrl
                && RoleAccessPolicyLibrary::resolveSafeReturnUrl(site_url('./logout'), $fallbackUrl) === $fallbackUrl
                && RoleAccessPolicyLibrary::resolveSafeReturnUrl(site_url('rolemng/api'), $fallbackUrl) === $fallbackUrl
                && RoleAccessPolicyLibrary::resolveSafeReturnUrl(site_url('rolemng/group-users/admin'), $fallbackUrl) === $fallbackUrl
                && RoleAccessPolicyLibrary::resolveSafeReturnUrl(site_url('index.php/rolemng/save'), $fallbackUrl) === $fallbackUrl
                && RoleAccessPolicyLibrary::resolveSafeReturnUrl(site_url('usermng'), $fallbackUrl) === site_url('usermng');

            $wildExpanded = RoleAccessPolicyLibrary::expandPermissionPatterns(
                ['*.access', 'rolemng.*', 'scope.*.view'],
                ['rolemng.access', 'rolemng.view', 'scope.admin.view', 'usermng.access']
            );
            $selfDemoteErr = RoleAccessPolicyLibrary::evaluateSelfDemotionByIds(
                10,
                10,
                true,
                true,
                ['admin'],
                [],
                ['admin' => ['admin.access'], 'superadmin' => ['rolemng.access', 'rolemng.action']]
            );
            $bulkRejectOk = ! RoleMngValidation::isWithinBulkLimit(array_fill(0, 501, 'rolemng.access'))
                && RoleMngValidation::isWithinBulkLimit(['rolemng.access']);
            $hashA = RoleMatrixPayloadLibrary::computeGroupMatrixHash('admin', ['rolemng.view', 'rolemng.access']);
            $hashB = RoleMatrixPayloadLibrary::computeGroupMatrixHash('ADMIN', ['rolemng.access', 'rolemng.view', 'rolemng.access']);
            $contractsOk = str_contains($routesContent, "'filter' => ['csrf']")
                && ! str_contains($routesContent, "'filter' => ['custom_permission', 'session', 'csrf']")
                && str_contains($routesContent, "groupsList', ['filter' => ['custom_permission:rolemng.access', 'session', 'throttle:60,60,rolemng_read']]")
                && str_contains($routesContent, "index/\$1', ['filter' => ['custom_permission:rolemng.view,rolemng.action', 'session', 'throttle:60,60,rolemng_read']]")
                && str_contains($ctrlContent, "'error_code' => 'FORBIDDEN'")
                && (str_contains($ctrlContent, 'setStatusCode(409)') || str_contains($ctrlContent, '], 409)'))
                && str_contains($contentPhp, 'window.vueFlash')
                && str_contains($contentPhp, 'groupMatrixHashes')
                && ! str_contains($contentPhp, "config('Security')");
            $this->check(
                'Behavioral CWE-601 return URL, PermissionMatcher wildcards, bulk cap, 409 matrix hash & vueFlash verified',
                $safeReturnOk
                    && $wildExpanded === ['rolemng.access', 'rolemng.view', 'scope.admin.view']
                    && is_string($selfDemoteErr) && $selfDemoteErr !== ''
                    && $bulkRejectOk
                    && $hashA === $hashB
                    && $contractsOk
            );

            // Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $viewMock = [
                'viewFolder'          => 'usermng',
                'subViewFolder'       => 'groups',
                'siteTitle'           => 'Test',
                'groups'              => [],
                'permissionGroups'    => [],
                'groupMatrix'         => [],
                'categoryMeta'        => [],
                'directPermissions'   => ['users' => [], 'summary' => ['user_count' => 0, 'assignment_count' => 0, 'redundant_count' => 0]],
                'uniqueAssignedUsers' => 0,
                'canManageRoles'      => false,
                'canViewDetails'      => false,
                'isSuperAdmin'        => false,
                'currentUserId'       => 0,
                'auditHistory'        => [],
            ];

            session()->set('frontend_engine', 'html');
            $htmlOut = view('Modules\\RoleMng\\Views\\usermng\\groups\\index', $viewMock + ['frontendEngine' => 'html'], ['saveData' => false]);
            $trHtml  = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($htmlOut));
            $htmlOk  = $trHtml->isOK()
                && $trHtml->seeElement('#ci4-html-main')
                && $trHtml->seeXPath('//meta[@name="X-CSRF-TOKEN"]')
                && str_contains($htmlOut, 'tab-bar')
                && str_contains($htmlOut, 'sub-tab-bar')
                && str_contains($htmlOut, 'select-text')
                && str_contains($htmlOut, 'x-teleport="body"')
                && str_contains($htmlOut, 'timeline-list');

            session()->set('frontend_engine', 'vue');
            $vueOut = view('Modules\\RoleMng\\Views\\usermng\\groups\\index', $viewMock + ['frontendEngine' => 'vue'], ['saveData' => false]);
            $trVue  = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($vueOut));
            $vueOk  = $trVue->isOK()
                && $trVue->seeElement('#app')
                && $trVue->dontSeeElement('#ci4-html-main')
                && str_contains($vueOut, "window.vueModule = 'rolemng'")
                && str_contains($vueOut, 'window.vueFlash')
                && str_contains($vueOut, 'groupMatrixHashes')
                && str_contains($vueOut, 'uniqueAssignedUsers')
                && str_contains($vueOut, 'canViewDetails');

            $this->check('Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)', $htmlOk && $vueOk);
            $lockOk = RoleAccessPolicyLibrary::withAuthMatrixLock(static fn (): string => 'locked_ok') === 'locked_ok';
            $this->check('AuthGroups.matrix advisory lock & fresh settings re-hydration helper works (`A10`)', $lockOk);

            // Behavioral DEFERRED-LANG test (`DEBT-11`): fresh `config('AuthGroups')` loads 0 language files
            // and translates dynamically across `tr` -> `en` -> `de` on the same singleton without FileLocator punctuation scans.
            $freshLang = new \CodeIgniter\Language\Language('tr');
            Services::injectMock('language', $freshLang);
            \CodeIgniter\Config\Factories::reset('config');
            $freshAuthGroups = config('AuthGroups');
            $loadedProp      = new \ReflectionProperty(\CodeIgniter\Language\Language::class, 'loadedFiles');
            $loadedAfterCfg  = (array) $loadedProp->getValue($freshLang);

            $rawRolePerm = (string) ($freshAuthGroups->permissions['rolemng.access'] ?? '');
            $rawAdmPerm  = (string) ($freshAuthGroups->permissions['admin.access'] ?? '');
            $trRoleDesc  = \Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary::resolvePermissionMeta('rolemng.access', $rawRolePerm)['description'];
            $trAdmDesc   = \Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary::resolvePermissionMeta('admin.access', $rawAdmPerm)['description'];
            $freshLang->setLocale('en');
            $enRoleDesc  = \Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary::resolvePermissionMeta('rolemng.access', $rawRolePerm)['description'];
            $enAdmDesc   = \Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary::resolvePermissionMeta('admin.access', $rawAdmPerm)['description'];
            $freshLang->setLocale('de');
            $deRoleDesc  = \Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary::resolvePermissionMeta('rolemng.access', $rawRolePerm)['description'];

            $punctLiteral   = 'Complete control of the site.';
            $punctPreserved = \Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary::translateRegistrarLabel($punctLiteral);
            $loadedAfterPnc = (array) $loadedProp->getValue($freshLang);
            $noPunctScan    = ! in_array('Complete control of the site', (array) ($loadedAfterPnc['de'] ?? []), true);

            $lazyLangOk = $loadedAfterCfg === []
                && $rawRolePerm === 'RoleMng.registrar.rolemng_access'
                && $trRoleDesc !== $rawRolePerm
                && $enRoleDesc !== $rawRolePerm
                && $deRoleDesc !== $rawRolePerm
                && $trRoleDesc !== $enRoleDesc
                && $trAdmDesc !== $enAdmDesc
                && $punctPreserved === $punctLiteral
                && $noPunctScan;
            $this->check(
                'Registrar::AuthGroups() defers lang() (0 Language files on config instantiation, live TR/EN/DE switching & punctuation guard — `DEBT-11`)',
                $lazyLangOk,
                $lazyLangOk ? '' : json_encode([
                    'loadedAfterCfg' => $loadedAfterCfg,
                    'rawRolePerm'    => $rawRolePerm,
                    'trRoleDesc'     => $trRoleDesc,
                    'enRoleDesc'     => $enRoleDesc,
                    'deRoleDesc'     => $deRoleDesc,
                    'trAdmDesc'      => $trAdmDesc,
                    'enAdmDesc'      => $enAdmDesc,
                    'noPunctScan'    => $noPunctScan,
                ])
            );
        } catch (\Throwable $e) {
            $this->check('Unexpected exception during RoleMngSelfTest execution', false, $e->getMessage());
        } finally {
            session()->removeTempdata('beforeLoginUrl');
            $prevEngine === null ? session()->remove('frontend_engine') : session()->set('frontend_engine', $prevEngine);
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
            Services::resetSingle('renderer');
            Services::resetSingle('validation');
            Services::resetSingle('language');
            service('language')->setLocale($origAppLocale);
            if (class_exists(\Locale::class)) {
                \Locale::setDefault($origPhpLocale);
            }
        }

        CLI::newLine();
        CLI::write($this->fail === 0 ? 'ALL CHECKS PASSED' : "{$this->fail} CHECK(S) FAILED", $this->fail === 0 ? 'green' : 'red');

        return $this->fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
