<?php

declare(strict_types=1);

namespace Modules\Sample\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\TestResponse;
use Config\AuthGroups;
use Config\Database;
use Config\Services;
use Modules\Sample\Config\Registrar;
use Modules\Sample\Controllers\SampleController;
use Modules\Sample\Controllers\SampleTabDashboardController;
use Modules\Sample\Controllers\SampleTabProfileController;
use Modules\Sample\Entities\SampleItem;
use Modules\Sample\Entities\SampleProfile;
use Modules\Sample\Models\SampleModel;
use Modules\Sample\Models\SampleProfileModel;
use Modules\Sample\Validation\SampleValidation;

/**
 * Sample (Hello World Starter Template) Module Self-Test Command
 *
 * Usage:
 *   php spark sample:selftest
 */
final class SampleSelfTest extends BaseCommand
{
    /** @var string Spark command group */
    protected $group = 'Sample';

    /** @var string Spark command name */
    protected $name = 'sample:selftest';

    /** @var string Spark command usage string */
    protected $usage = 'sample:selftest';

    /** @var string Spark command description */
    protected $description = 'Runs Official CI4 User Guide & snake_case compliance self-tests for the Sample module.';

    /** @var int Number of passed checks */
    private int $passed = 0;

    /** @var int Number of failed checks */
    private int $failed = 0;

    /**
     * Executes the Sample module self-test suite.
     *
     * @param array<int|string, string|null> $params CLI arguments
     *
     * @return int
     */
    public function run(array $params): int
    {
        CLI::write('====================================================================', 'yellow');
        CLI::write('  Sample (Hello World) Module Self-Test (Official CI4 snake_case)   ', 'yellow');
        CLI::write('====================================================================', 'yellow');

        $this->checkManifest();
        $this->checkRegistrarAndAuthGroups();
        $this->checkRoutesAndFilters();
        $this->checkDatabaseSchemaAndModel();
        $this->checkEntityAndValidation();
        $this->checkControllerStandards();
        $this->checkProfileTabHandlerAndSettings();
        $this->checkNoRawSuperglobalsOrCrossModuleCoupling();
        $this->checkDualEngineViewsAndLanding();
        $this->checkFrontendSpaFiles();
        $this->checkFunctionalCrudAndRestore();
        $this->checkPerformance();
        $this->checkLanguageParityAndFileLimits();
        $this->checkRuntimeDomViews();
        $this->checkHardeningRegressions();

        CLI::newLine();
        CLI::write('--------------------------------------------------------------------', 'yellow');
        if ($this->failed === 0) {
            CLI::write("  ALL CHECKS PASSED ({$this->passed}/{$this->passed})", 'green');
            CLI::write('====================================================================', 'yellow');

            return EXIT_SUCCESS;
        }

        $total = $this->passed + $this->failed;
        CLI::write("  FAILED: {$this->failed} failed, {$this->passed}/{$total} passed.", 'red');
        CLI::write('====================================================================', 'yellow');

        return EXIT_ERROR;
    }

    /**
     * Records a pass/fail check result and prints it to CLI output.
     *
     * @param bool   $condition Check pass state
     * @param string $label     Display label
     * @param string $detail    Optional detail string
     *
     * @return void
     */
    private function assertCheck(bool $condition, string $label, string $detail = ''): void
    {
        if ($condition) {
            $this->passed++;
            CLI::write("  [PASS] {$label}" . ($detail !== '' ? " ({$detail})" : ''), 'green');
        } else {
            $this->failed++;
            CLI::write("  [FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : ''), 'red');
        }
    }

    /**
     * Verifies Config/Module.php manifest and tab controller classes.
     *
     * @return void
     */
    private function checkManifest(): void
    {
        $manifestPath = APPPATH . 'Modules/Sample/Config/Module.php';
        $manifest     = is_file($manifestPath) ? require $manifestPath : [];

        $hasCoreKeys = is_array($manifest)
            && ($manifest['key'] ?? '') === 'sample'
            && ($manifest['name'] ?? '') === 'Sample'
            && ($manifest['tables'] ?? []) === ['sample_items', 'sample_profiles']
            && ! empty($manifest['menus'])
            && ! empty($manifest['landing'])
            && ! empty($manifest['dashboardTabs'])
            && ! empty($manifest['profileTabs'])
            && (($manifest['profileTabs'][0]['scopes'] ?? []) === ['profile', 'usermng'])
            && ! isset($manifest['usermngTabs'])
            && ! empty($manifest['settingsTabs'])
            && class_exists(SampleTabDashboardController::class)
            && class_exists(SampleTabProfileController::class);

        $this->assertCheck(
            $hasCoreKeys,
            '1. Config/Module.php (`sample_items`, `sample_profiles`) & SampleTab{Dashboard,Profile}Controller manifest integrity'
        );
    }

    /**
     * Verifies Registrar::AuthGroups() auto-discovery into Config\AuthGroups.
     *
     * @return void
     */
    private function checkRegistrarAndAuthGroups(): void
    {
        $registrarData = Registrar::AuthGroups();
        $authGroups    = config(AuthGroups::class);

        $ok = isset($registrarData['groups']['sample_user'])
            && isset($registrarData['permissions']['sample.access'])
            && isset($registrarData['permissions']['sample.action'])
            && isset($registrarData['permissions']['sample.view'])
            && isset($authGroups->groups['sample_user'])
            && isset($authGroups->permissions['sample.access']);

        $this->assertCheck(
            $ok,
            '2. Registrar::AuthGroups() auto-discovery into Config\\AuthGroups (`sample_user` & `sample.*` permissions)'
        );
    }

    /**
     * Verifies Config/Routes.php route definitions and filters.
     *
     * @return void
     */
    private function checkRoutesAndFilters(): void
    {
        $routesFile = (string) file_get_contents(APPPATH . 'Modules/Sample/Config/Routes.php');
        $routes     = Services::routes();
        $routes->loadRoutes();

        $getRoutes  = $routes->getRoutes('GET');
        $postRoutes = $routes->getRoutes('POST');

        $ok = isset($getRoutes['sample'])
            && isset($getRoutes['sample/api'])
            && ! isset($getRoutes['sample/state'])
            && isset($getRoutes['sample/csrf'])
            && isset($postRoutes['sample/save'])
            && (isset($postRoutes['sample/active/(:num)']) || isset($postRoutes['sample/active/([0-9]+)']))
            && str_contains($routesFile, "['custom_permission:sample.access', 'session']")
            && str_contains($routesFile, "['custom_permission:sample.action', 'session', 'throttle:")
            && str_contains($routesFile, "'filter' => ['csrf']")
            && ! str_contains($routesFile, "['session', 'csrf']");

        $this->assertCheck(
            $ok,
            '3. Config/Routes.php official route definitions (`/sample/*`) with `csrf`, `custom_permission < session` & `throttle`'
        );
    }

    /**
     * Verifies SampleModel and SampleProfileModel database tables, strict `$allowedFields`, and zero traits.
     *
     * @return void
     */
    private function checkDatabaseSchemaAndModel(): void
    {
        $model        = new SampleModel();
        $profileModel = new SampleProfileModel();
        $item         = $model->getHelloRecord();
        $db           = Database::connect();

        $ref     = new \ReflectionClass($model);
        $allowed = $ref->getProperty('allowedFields');
        $fields  = $allowed->getValue($model);

        $profRef     = new \ReflectionClass($profileModel);
        $profAllowed = $profRef->getProperty('allowedFields');
        $profFields  = $profAllowed->getValue($profileModel);

        $noPkOrTimestampsInAllowed = ! in_array('id', $fields, true)
            && ! in_array('created_at', $fields, true)
            && ! in_array('updated_at', $fields, true)
            && ! in_array('deleted_at', $fields, true)
            && ! in_array('id', $profFields, true)
            && ! in_array('created_at', $profFields, true)
            && ! in_array('updated_at', $profFields, true);

        $ok = $db->tableExists('sample_items')
            && $db->tableExists('sample_profiles')
            && $item instanceof SampleItem
            && class_exists(SampleProfile::class)
            && $noPkOrTimestampsInAllowed
            && $ref->isFinal()
            && $profRef->isFinal()
            && $ref->getTraitNames() === []
            && $profRef->getTraitNames() === []
            && ! is_dir(APPPATH . 'Modules/Sample/Models/Traits')
            && method_exists($model, 'getActivityHistory')
            && method_exists($model, 'getDashboardTabData')
            && method_exists($profileModel, 'getActivityHistory')
            && method_exists($profileModel, 'getProfileTabData')
            && method_exists($profileModel, 'saveProfileTabData');

        $this->assertCheck(
            $ok,
            '4. SampleModel & SampleProfileModel (`sample_items`, `sample_profiles`, strict `$allowedFields`, final classes with zero traits + `getActivityHistory`)'
        );
    }

    /**
     * Verifies SampleItem / SampleProfile entities and SampleValidation rules.
     *
     * @return void
     */
    private function checkEntityAndValidation(): void
    {
        $saveRules    = SampleValidation::getSaveRules();
        $profileRules = SampleValidation::getProfileRules();
        $validation   = Services::validation();

        $validation->reset();
        $validPass = $validation->setRules($saveRules)->run([
            'name'        => 'Hello World!',
            'description' => 'Sample welcome description',
            'is_active'   => '1',
        ]);

        $validation->reset();
        $invalidFail = ! $validation->setRules($saveRules)->run([
            'name'        => 'A',
            'description' => 'Test',
            'is_active'   => '9',
        ]);

        $entityRef  = new \ReflectionClass(SampleItem::class);
        $profEntRef = new \ReflectionClass(SampleProfile::class);
        $itemArr    = (new SampleModel())->getHelloRecord()->toArray();

        $ok = isset($saveRules['name'], $saveRules['description'], $saveRules['is_active'])
            && isset($profileRules['signature'], $profileRules['note'])
            && $entityRef->isFinal()
            && $profEntRef->isFinal()
            && ($entityRef->getDefaultProperties()['datamap'] ?? []) === []
            && isset($itemArr['id'], $itemArr['name'], $itemArr['is_active'])
            && ! isset($itemArr['sampleName'])
            && ! method_exists(SampleValidation::class, 'getRules')
            && $validPass
            && $invalidFail;

        $this->assertCheck(
            $ok,
            '5. SampleItem & SampleProfile final Entities (native `snake_case` keys in `toArray()`, zero `$datamap`) & SampleValidation rules'
        );
    }

    /**
     * Verifies SampleController official CI4 standards and zero traits across all Sample controllers.
     *
     * @return void
     */
    private function checkControllerStandards(): void
    {
        $ctrlSource  = (string) file_get_contents(APPPATH . 'Modules/Sample/Controllers/SampleController.php');
        $ctrlClasses = [
            SampleController::class,
            SampleTabDashboardController::class,
            SampleTabProfileController::class,
        ];
        $allFinalZeroTraits = ! is_dir(APPPATH . 'Modules/Sample/Controllers/Traits');
        foreach ($ctrlClasses as $ctrlClass) {
            if (! class_exists($ctrlClass)) {
                $allFinalZeroTraits = false;
                break;
            }
            $ref = new \ReflectionClass($ctrlClass);
            if (! $ref->isFinal() || $ref->getTraitNames() !== []) {
                $allFinalZeroTraits = false;
                break;
            }
        }

        $sampleCtrlRef = new \ReflectionClass(SampleController::class);
        $usesInitCtrl  = $sampleCtrlRef->getMethod('initController')->getDeclaringClass()->getName() === SampleController::class
            && (! $sampleCtrlRef->hasMethod('__construct') || $sampleCtrlRef->getMethod('__construct')->getDeclaringClass()->getName() !== SampleController::class);

        $ok = $allFinalZeroTraits
            && $usesInitCtrl
            && method_exists(SampleController::class, 'index')
            && method_exists(SampleController::class, 'api')
            && method_exists(SampleController::class, 'csrf')
            && method_exists(SampleController::class, 'save')
            && method_exists(SampleController::class, 'active')
            && str_contains($ctrlSource, '$this->validateData(')
            && str_contains($ctrlSource, '$this->render(')
            && str_contains($ctrlSource, '$this->csrfJsonResponse(')
            && ! str_contains($ctrlSource, '->getVar(');

        $this->assertCheck(
            $ok,
            '6. Sample Controllers official CI4 standards (3 `final class` controllers with zero traits, `initController()`, `$this->validateData()`, `$this->render()`, `csrf()` endpoint, no `getVar()`)'
        );
    }

    /**
     * Verifies SampleTabProfileController and SampleTabDashboardController integration.
     *
     * @return void
     */
    private function checkProfileTabHandlerAndSettings(): void
    {
        $data     = SampleTabProfileController::getData(1, 'profile');
        $dashData = SampleTabDashboardController::getData();
        $ok       = is_array($data)
            && isset($data['values']['signature'], $data['values']['note'])
            && ! isset($data['values']['profileSignature'])
            && array_key_exists('sampleItem', $data)
            && ($data['scope'] ?? '') === 'profile'
            && isset($dashData['totalItems'], $dashData['activeItems'], $dashData['trashedItems'], $dashData['profileCount'], $dashData['recentItems']);

        $this->assertCheck(
            $ok,
            '7. SampleTab{Profile,Dashboard}Controller (`getData` & `saveData` integration with `SampleModel` & `SampleProfileModel`)'
        );
    }

    /**
     * Verifies absence of raw superglobals, raw header()/exit(), and cross-module coupling.
     *
     * @return void
     */
    private function checkNoRawSuperglobalsOrCrossModuleCoupling(): void
    {
        $phpFiles = [
            APPPATH . 'Modules/Sample/Controllers/SampleController.php',
            APPPATH . 'Modules/Sample/Controllers/SampleTabDashboardController.php',
            APPPATH . 'Modules/Sample/Controllers/SampleTabProfileController.php',
            APPPATH . 'Modules/Sample/Models/SampleModel.php',
            APPPATH . 'Modules/Sample/Models/SampleProfileModel.php',
            APPPATH . 'Modules/Sample/Libraries/SampleAuditLogger.php',
            APPPATH . 'Modules/Sample/Config/Module.php',
            APPPATH . 'Modules/Sample/Validation/SampleValidation.php',
            APPPATH . 'Modules/Sample/Entities/SampleItem.php',
            APPPATH . 'Modules/Sample/Entities/SampleProfile.php',
            APPPATH . 'Modules/Sample/Views/sample/list/index.php',
            APPPATH . 'Modules/Sample/Views/sample/list/content.php',
            APPPATH . 'Modules/Sample/Views/sample/list/script.php',
            APPPATH . 'Modules/Sample/Views/sample/landing/index.php',
            APPPATH . 'Modules/Sample/Views/addtabs/dashboard/index.php',
            APPPATH . 'Modules/Sample/Views/addtabs/profile/index.php',
            APPPATH . 'Modules/Sample/Views/addtabs/profile/script.php',
        ];

        $violations = [];
        foreach ($phpFiles as $file) {
            if (! is_file($file)) {
                $violations[] = basename($file) . ' missing';
                continue;
            }
            $code = $this->stripPhpComments((string) file_get_contents($file));
            if (preg_match('/\$_(GET|POST|REQUEST|SERVER|COOKIE|FILES)\b/', $code, $m)) {
                $violations[] = basename($file) . ' uses raw ' . $m[0];
            }
            if (preg_match('/(?<!->)\b(setcookie|header|exit|die)\s*\(/i', $code, $m)) {
                $violations[] = basename($file) . ' uses raw ' . $m[1] . '()';
            }
            if (str_contains($code, 'Modules\\AuditMng')) {
                $violations[] = basename($file) . ' couples to optional AuditMng';
            }
        }

        $this->assertCheck(
            $violations === [],
            '8. Zero raw superglobals (`$_GET`/`$_POST`/`$_COOKIE`), raw `header()`/`exit()`, or optional `AuditMng` coupling',
            $violations === [] ? '0 violations' : implode(', ', $violations)
        );
    }

    /**
     * Verifies Dual-Engine HTML views guard, script separation, zero partials, zero `*I18n` JS objects, and CSRF parity.
     *
     * @return void
     */
    private function checkDualEngineViewsAndLanding(): void
    {
        $listIndex   = (string) file_get_contents(APPPATH . 'Modules/Sample/Views/sample/list/index.php')
            . (string) file_get_contents(APPPATH . 'Modules/Sample/Views/sample/list/script.php');
        $listContent = (string) file_get_contents(APPPATH . 'Modules/Sample/Views/sample/list/content.php');
        $landingView = (string) file_get_contents(APPPATH . 'Modules/Sample/Views/sample/landing/index.php');
        $profileView = (string) file_get_contents(APPPATH . 'Modules/Sample/Views/addtabs/profile/index.php');

        $ok = ! is_dir(APPPATH . 'Modules/Sample/Views/sample/list/partials')
            && str_contains($listIndex, "session()->get('frontend_engine')")
            && str_contains(str_replace('\\', '/', $listIndex), 'sample/list/content')
            && str_contains(str_replace('\\', '/', $listIndex), 'sample/list/script')
            && ! str_contains(str_replace('\\', '/', $listIndex), 'partials/')
            && ! str_contains($listIndex, 'sampleListI18n')
            && str_contains($listIndex, 'sampleListPage(')
            && str_contains($listIndex, 'csrf_field()')
            && str_contains($listIndex, 'X-CSRF-TOKEN')
            && str_contains($listContent, "window.vueModule = 'sample'")
            && str_contains($landingView, 'if (! $hasViteCss):')
            && str_contains($profileView, 'csrf_field()');

        $this->assertCheck(
            $ok,
            '9. Dual-Engine HTML views (`list/{index,content,script}.php` with zero `partials/` or `*I18n`, `landing/index.php`, `Views/addtabs/profile/index.php`) guard & CSRF parity'
        );
    }

    /**
     * Verifies Vue 3 (MPA) frontend files and composable cache usage.
     *
     * @return void
     */
    private function checkFrontendSpaFiles(): void
    {
        $apiFile  = APPPATH . 'Modules/Sample/Frontend/utils/sampleApi.js';
        $httpFile = APPPATH . 'Modules/Sample/Frontend/utils/sampleHttp.js';
        $viewFile = APPPATH . 'Modules/Sample/Frontend/views/SampleView.vue';
        $dashFile = APPPATH . 'Modules/Sample/Frontend/views/SampleTabDashboard.vue';
        $tabFile  = APPPATH . 'Modules/Sample/Frontend/views/SampleTabProfile.vue';

        $viewSrc = (string) file_get_contents($viewFile);
        $httpSrc = (string) file_get_contents($httpFile);
        $ok      = ! is_dir(APPPATH . 'Modules/Sample/Frontend/examples')
            && ! is_dir(APPPATH . 'Modules/Sample/Frontend/composables')
            && ! is_dir(APPPATH . 'Modules/Sample/Frontend/addtabs')
            && is_file($apiFile)
            && is_file($httpFile)
            && is_file($viewFile)
            && is_file($dashFile)
            && is_file($tabFile)
            && str_starts_with(ltrim($viewSrc), '<script setup>')
            && str_starts_with(ltrim((string) file_get_contents($dashFile)), '<script setup>')
            && str_starts_with(ltrim((string) file_get_contents($tabFile)), '<script setup>')
            && str_contains($viewSrc, 'appMemoryCache')
            && str_contains($viewSrc, 'useToast')
            && ! str_contains($viewSrc, 'fixed top-20 right-4')
            && str_contains($httpSrc, 'createHttpClient')
            && str_contains($viewSrc, 'navigateTo')
            && str_contains((string) file_get_contents($tabFile), 'sampleFetchJson');

        $this->assertCheck(
            $ok,
            '10. Vue 3 standalone architecture (`<script setup>` first, `createHttpClient`, `useToast`, `appMemoryCache`)'
        );
    }

    /**
     * Executes a live update and restoration test on `sample_items` Record #1.
     *
     * @return void
     */
    private function checkFunctionalCrudAndRestore(): void
    {
        $db            = \Config\Database::connect();
        $model         = new SampleModel();
        $original      = $model->getHelloRecord();
        $recordId      = (int) ($original->id ?? 1);
        $origName      = (string) ($original->name ?? 'Hello World!');
        $origAct       = (int) ($original->is_active ?? 1);
        $origUpdatedAt = (string) ($original->updated_at ?? '');
        $hasAuditTable = $db->tableExists('activity_logs');
        $maxLogId      = $hasAuditTable
            ? (int) ($db->table('activity_logs')->selectMax('id')->get()->getRow('id') ?? 0)
            : 0;

        $testName = 'Hello SelfTest ' . random_int(100, 999);
        $model->update($recordId, [
            'name'      => $testName,
            'is_active' => $origAct === 1 ? 0 : 1,
        ]);

        $updated = $model->getHelloRecord();
        $passed  = ($updated->name === $testName)
            && ((int) $updated->is_active === ($origAct === 1 ? 0 : 1));

        // Restore original state and remove synthetic selftest audit entries
        $model->update($recordId, [
            'name'      => $origName,
            'is_active' => $origAct,
        ]);
        if ($origUpdatedAt !== '') {
            $db->table('sample_items')->where('id', $recordId)->update(['updated_at' => $origUpdatedAt]);
        }
        if ($hasAuditTable) {
            $db->table('activity_logs')
                ->where('module', 'sample_items')
                ->where('record_id', $recordId)
                ->where('id >', $maxLogId)
                ->delete();
        }

        $this->assertCheck(
            $passed,
            '11. Functional SQL update & state restoration on `sample_items` (Record #1)'
        );
    }

    /**
     * Benchmarks SampleModel::getHelloRecord() query execution time.
     *
     * @return void
     */
    private function checkPerformance(): void
    {
        $model = new SampleModel();
        $t0    = microtime(true);
        $model->getHelloRecord();
        $elapsedMs = round((microtime(true) - $t0) * 1000, 2);

        $this->assertCheck(
            $elapsedMs < 100.0,
            '12. SampleModel::getHelloRecord() query performance (< 100 ms)',
            "{$elapsedMs} ms"
        );
    }

    /**
     * Verifies 100% TR/EN language key & order parity and file size limits (`< 780` lines / `< 44,500` bytes).
     *
     * @return void
     */
    private function checkLanguageParityAndFileLimits(): void
    {
        $langParityOk = true;
        foreach (glob(APPPATH . 'Modules/Sample/Language/tr/*.php') ?: [] as $trPath) {
            $base   = basename($trPath);
            $enPath = APPPATH . 'Modules/Sample/Language/en/' . $base;
            $dePath = APPPATH . 'Modules/Sample/Language/de/' . $base;
            if (! is_file($enPath) || ! is_file($dePath)) {
                $langParityOk = false;
                break;
            }
            $trKeys = $this->flattenKeys(require $trPath);
            $enKeys = $this->flattenKeys(require $enPath);
            $deKeys = $this->flattenKeys(require $dePath);
            if ($trKeys !== $enKeys || $trKeys !== $deKeys) {
                $langParityOk = false;
                break;
            }
        }

        $it          = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Modules/Sample', \FilesystemIterator::SKIP_DOTS));
        $hasFallback = false;
        $sizeViol    = [];
        foreach ($it as $f) {
            if (! $f->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', $f->getPathname());
            $ext  = strtolower($f->getExtension());
            if (in_array($ext, ['vue', 'js'], true)) {
                if (preg_match("/\\bt\\(\\s*['\"][^'\"]+['\"]\\s*,/", (string) file_get_contents($path))) {
                    $hasFallback = true;
                }
            }
            $lines = count(file($path) ?: []);
            $bytes = $f->getSize();
            if ($lines >= 780 || $bytes >= 44500) {
                $sizeViol[] = $f->getFilename() . " ({$lines}L, {$bytes}B)";
            }
        }

        $this->assertCheck(
            $langParityOk && ! $hasFallback && $sizeViol === [],
            '13. 100% TR/EN/DE Language key & order parity, zero 2nd-arg `t()` fallbacks, and all files < 780 lines / < 44,500 bytes',
            $sizeViol === [] ? '0 violations' : implode(', ', $sizeViol)
        );
    }

    /**
     * Renders Sample Dual-Engine views in `'html'` and `'vue'` modes and verifies DOM output via `TestResponse`.
     *
     * @return void
     */
    private function checkRuntimeDomViews(): void
    {
        $origReq    = service('request');
        $origLocale = service('language')->getLocale();
        $prevEngine = session()->get('frontend_engine');
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $item     = (new SampleModel())->getHelloRecord()->toArray();
            $baseData = [
                'title'               => lang('Sample.title'),
                'viewFolder'          => 'sample',
                'subViewFolder'       => 'list',
                'item'                => $item,
                'profileAddon'        => [],
                'currentUserId'       => 0,
                'canView'             => true,
                'canAction'           => true,
                'canManageUsers'      => false,
                'showDeveloperBanner' => true,
                'activityHistory'     => [],
            ];

            session()->set('frontend_engine', 'html');
            $htmlOut  = view('Modules\\Sample\\Views\\sample\\list\\index', array_merge($baseData, ['frontendEngine' => 'html']), ['saveData' => false]);
            $htmlResp = clone service('response');
            $htmlResp->setStatusCode(200)->setBody($htmlOut);
            $trHtml = new TestResponse($htmlResp);
            $htmlOk = $trHtml->isOK()
                && $trHtml->seeElement('#ci4-html-main')
                && $trHtml->seeXPath('//input[@name="name"]')
                && $trHtml->seeXPath('//meta[@name="X-CSRF-TOKEN"]');

            session()->set('frontend_engine', 'vue');
            $vueOut  = view('Modules\\Sample\\Views\\sample\\list\\index', array_merge($baseData, ['frontendEngine' => 'vue']), ['saveData' => false]);
            $vueResp = clone service('response');
            $vueResp->setStatusCode(200)->setBody($vueOut);
            $trVue = new TestResponse($vueResp);
            $vueOk = $trVue->isOK()
                && $trVue->seeElement('#app')
                && $trVue->dontSeeElement('#ci4-html-main')
                && str_contains($vueOut, "window.vueModule = 'sample'");

            $this->assertCheck($htmlOk && $vueOk, '14. Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)');
        } catch (\Throwable $e) {
            $this->assertCheck(false, '14. Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)', $e->getMessage());
        } finally {
            $prevEngine === null ? session()->remove('frontend_engine') : session()->set('frontend_engine', $prevEngine);
            service('language')->setLocale($origLocale);
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('renderer');
            if (class_exists(\Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::class)) {
                \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
            }
        }
    }

    /**
     * Verifies `[SMP-01]`..`[SMP-07]` schema, array-injection, HMAC integrity stripping, and dashboard fallback regressions.
     *
     * @return void
     */
    private function checkHardeningRegressions(): void
    {
        $db        = Database::connect();
        $sigNotNull = false;
        foreach ($db->getFieldData('sample_profiles') as $col) {
            if ($col->name === 'signature' && ! $col->nullable) {
                $sigNotNull = true;
                break;
            }
        }

        $norm = SampleValidation::normalizeInput(['name' => ['injected'], 'description' => [], 'is_active' => '1']);
        $val  = Services::validation();
        $val->reset();
        $arrayRejected = $norm['description'] === ''
            && is_array($norm['name'])
            && ! $val->setRules(SampleValidation::getSaveRules())->run($norm);

        $loggerSrc = (string) file_get_contents(APPPATH . 'Modules/Sample/Libraries/SampleAuditLogger.php');
        $hmacOk    = str_contains($loggerSrc, 'SystemActivityLogModel::recordModuleActivity(')
            && str_contains($loggerSrc, "unset(\$details['_integrity'])");

        $dashFallback = view('Modules\\Sample\\Views\\addtabs\\dashboard\\index', [
            'dTab'    => ['key' => 'sample_dashboard', 'data' => ['totalItems' => 7]],
            'tabData' => ['totalItems' => 7, 'activeItems' => 5, 'trashedItems' => 1, 'profileCount' => 3, 'canAccessSample' => false, 'recentItems' => []],
        ], ['saveData' => false]);
        $fallbackOk = str_contains($dashFallback, '>7<') && ! str_contains($dashFallback, site_url('/sample'));

        $this->assertCheck(
            $sigNotNull && $arrayRejected && $hmacOk && $fallbackOk,
            '15. Hardening regressions (`[SMP-01]`..`[SMP-07]`: `signature NOT NULL`, array 422, HMAC + `_integrity` strip, dashboard fallback)'
        );
    }

    /**
     * Flattens a nested language array into dot-notated keys preserving insertion order.
     *
     * @param array<string, mixed> $arr    Nested language array
     * @param string               $prefix Current key prefix
     *
     * @return list<string>
     */
    private function flattenKeys(array $arr, string $prefix = ''): array
    {
        $keys = [];
        foreach ($arr as $k => $v) {
            $full = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (is_array($v)) {
                $keys = array_merge($keys, $this->flattenKeys($v, $full));
            } else {
                $keys[] = $full;
            }
        }

        return $keys;
    }

    /**
     * Strips PHP comments and docblocks from source code for static token inspection.
     *
     * @param string $source Raw PHP source string
     *
     * @return string
     */
    private function stripPhpComments(string $source): string
    {
        $tokens = token_get_all($source);
        $output = '';
        foreach ($tokens as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $output .= $token[1];
            } else {
                $output .= $token;
            }
        }

        return $output;
    }
}
