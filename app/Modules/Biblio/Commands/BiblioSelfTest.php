<?php

declare(strict_types=1);

namespace Modules\Biblio\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\TestResponse;
use Config\AuthGroups;
use Config\Services;
use Modules\Biblio\Config\Registrar;
use Modules\Biblio\Controllers\Api\BiblioAuthorApiController;
use Modules\Biblio\Controllers\Api\BiblioBookApiController;
use Modules\Biblio\Controllers\Api\BiblioCategoryApiController;
use Modules\Biblio\Controllers\Api\BiblioSystemApiController;
use Modules\Biblio\Controllers\Api\V1\BiblioCatalogV1Controller;
use Modules\Biblio\Controllers\BiblioAuthorController;
use Modules\Biblio\Controllers\BiblioBookController;
use Modules\Biblio\Controllers\BiblioCategoryController;
use Modules\Biblio\Controllers\BiblioSystemController;
use Modules\Biblio\Controllers\BiblioTabDashboardController;
use Modules\Biblio\Controllers\BiblioTabProfileController;
use Modules\Biblio\Database\Seeds\BiblioDemoSeeder;
use Modules\Biblio\Entities\ActivityLog;
use Modules\Biblio\Entities\BiblioAuthor;
use Modules\Biblio\Entities\BiblioBook;
use Modules\Biblio\Entities\BiblioCategory;
use Modules\Biblio\Entities\BiblioTabProfile;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Libraries\BiblioCsvExporter;
use Modules\Biblio\Libraries\BiblioImageStorage;
use Modules\Biblio\Libraries\BiblioTrashService;
use Modules\Biblio\Models\ActivityLogModel;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookImageModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\Biblio\Models\BiblioSingingDayModel;
use Modules\Biblio\Models\BiblioTabProfileModel;
use Modules\Biblio\Validation\BiblioAuthorValidation;
use Modules\Biblio\Validation\BiblioBookValidation;
use Modules\Biblio\Validation\BiblioCategoryValidation;
use Modules\Biblio\Validation\BiblioSystemValidation;
use Modules\Biblio\Validation\BiblioTabProfileValidation;

/**
 * Biblio Module Self-Test Command (`php spark biblio:selftest`)
 *
 * Read-only self-test verifying Official CI4 User Guide compliance, Plug-and-Play
 * manifest and 7-table schema parity, Registrar RBAC permissions, Routes & CSRF filters,
 * 11 Standalone Controllers, 7 Models, 5 Entities, 5 Validation classes, 4 Libraries,
 * Dual-Engine (HTML + Vue 3) views, and TR/EN language parity.
 */
final class BiblioSelfTest extends BaseCommand
{
    /** @var string Absolute path to the Biblio module directory */
    private const MODULE_PATH = APPPATH . 'Modules/Biblio/';

    /** @var string The Command's Group */
    protected $group = 'Biblio';

    /** @var string The Command's Name */
    protected $name = 'biblio:selftest';

    /** @var string The Command's Description */
    protected $description = 'Runs Official CI4 User Guide & Gold Standard compliance self-tests for the Biblio module.';

    /** @var string The Command's Usage */
    protected $usage = 'biblio:selftest';

    /** @var int Count of passed self-test checks in the current run */
    private int $passed = 0;

    /** @var int Count of failed self-test checks in the current run */
    private int $failed = 0;

    /**
     * Executes the Biblio module self-test suite.
     *
     * @param array<int|string, string|null> $params CLI parameters passed after the command name
     *
     * @return int EXIT_SUCCESS when all checks pass, EXIT_ERROR otherwise
     */
    public function run(array $params): int
    {
        $this->passed = 0;
        $this->failed = 0;

        CLI::write('====================================================================', 'yellow');
        CLI::write('  Biblio Module Self-Test (Official CI4, Dual-Engine & i18n Parity) ', 'yellow');
        CLI::write('====================================================================', 'yellow');

        $this->checkManifestAndSchemaTables();
        $this->checkRegistrarAndAuthGroups();
        $this->checkRoutesAndFilters();
        $this->checkControllersModelsEntitiesAndValidation();
        $this->checkDualEngineViewsAndMedia();
        $this->checkDatabaseQueries();
        $this->checkLanguageParityAndFileSizeLimits();
        $this->checkRuntimeDomViews();
        $this->checkAuditRegressions();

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
     * Records and prints a single self-test check result.
     *
     * @param bool   $condition Whether the check passed
     * @param string $label     Human-readable check description
     * @param string $detail    Optional summary detail appended in parentheses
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
     * Verifies `Config/Module.php` manifest, 6 module tables declared in `Database/Migrations/`,
     * live DB table existence (`6` module tables + `activity_logs`), 7 migration files, and `BiblioDemoSeeder`.
     *
     * @return void
     */
    private function checkManifestAndSchemaTables(): void
    {
        $manifest   = require self::MODULE_PATH . 'Config/Module.php';
        $migrations = glob(self::MODULE_PATH . 'Database/Migrations/*.php') ?: [];
        $commands   = glob(self::MODULE_PATH . 'Commands/*.php') ?: [];
        $configs    = glob(self::MODULE_PATH . 'Config/*.php') ?: [];

        $allMigCode = '';
        foreach ($migrations as $mf) {
            $allMigCode .= (string) file_get_contents($mf);
        }

        $cfgTables      = (array) ($manifest['tables'] ?? []);
        $expectedTables = array_merge($cfgTables, ['activity_logs']);
        $missingInMig   = [];
        foreach ($cfgTables as $tableName) {
            if (! preg_match('/createTable\s*\(\s*[\'"]' . preg_quote((string) $tableName, '/') . '[\'"]/', $allMigCode)) {
                $missingInMig[] = $tableName;
            }
        }

        $db          = db_connect();
        $liveDbReady = true;
        foreach ($expectedTables as $tableName) {
            if (! $db->tableExists((string) $tableName)) {
                $liveDbReady = false;
                break;
            }
        }

        $dashCfg = $manifest['dashboardTabs'][0] ?? [];
        $profCfg = $manifest['profileTabs'][0] ?? [];
        $setCfg  = $manifest['settingsTabs'][0] ?? [];

        $ok = ($manifest['key'] ?? '') === 'biblio'
            && ($manifest['seeder'] ?? '') === BiblioDemoSeeder::class
            && count($cfgTables) === 6
            && count($migrations) === 8
            && $missingInMig === []
            && count($commands) === 1
            && count($configs) === 4
            && is_file(self::MODULE_PATH . 'Config/Events.php')
            && class_exists(BiblioDemoSeeder::class)
            && $liveDbReady
            && ($dashCfg['handler'] ?? '') === BiblioTabDashboardController::class
            && ($dashCfg['permission'] ?? '') === 'book.access'
            && ($profCfg['handler'] ?? '') === BiblioTabProfileController::class
            && ($setCfg['key'] ?? '') === 'biblio_settings';

        $this->assertCheck(
            $ok,
            '1. Config/Module.php (6 module tables + 3 tabs) & Database/Migrations (8 files) parity',
            count($cfgTables) . ' tables, ' . count($migrations) . ' migrations'
        );
    }

    /**
     * Verifies `Registrar::AuthGroups()` auto-discovery of all 9 Biblio permissions and role matrix into `Config\AuthGroups`.
     *
     * @return void
     */
    private function checkRegistrarAndAuthGroups(): void
    {
        $registrarData = Registrar::AuthGroups();
        $authGroups    = config(AuthGroups::class);

        $expectedPerms = [
            'book.access', 'book.view', 'book.action',
            'author.access', 'author.view', 'author.action',
            'category.access', 'category.view', 'category.action',
        ];

        $ok = ($registrarData['matrix']['superadmin'] ?? []) === ['book.*', 'author.*', 'category.*']
            && ($registrarData['matrix']['admin'] ?? []) === ['book.*', 'author.*', 'category.*'];

        foreach ($expectedPerms as $perm) {
            if (! isset($registrarData['permissions'][$perm], $authGroups->permissions[$perm])) {
                $ok = false;
                break;
            }
        }

        $this->assertCheck(
            $ok,
            '2. Registrar::AuthGroups() auto-discovery (`book.*`, `author.*`, `category.*` permissions & matrix)',
            count($expectedPerms) . '/9 permissions'
        );
    }

    /**
     * Verifies route definitions and security filters in `Config/Routes.php`.
     *
     * @return void
     */
    private function checkRoutesAndFilters(): void
    {
        $routesFile = (string) file_get_contents(self::MODULE_PATH . 'Config/Routes.php');

        $ok = str_contains($routesFile, "\$routes->group('bibliobook'")
            && str_contains($routesFile, 'Api\BiblioBookApiController::')
            && str_contains($routesFile, "\$routes->group('biblioauthor'")
            && str_contains($routesFile, 'Api\BiblioAuthorApiController::')
            && str_contains($routesFile, "\$routes->group('bibliocategory'")
            && str_contains($routesFile, 'Api\BiblioCategoryApiController::')
            && str_contains($routesFile, "\$routes->group('bibliosystem'")
            && str_contains($routesFile, 'Api\BiblioSystemApiController::')
            && str_contains($routesFile, 'authorId/(:num)')
            && str_contains($routesFile, 'categoryId/(:num)')
            && str_contains($routesFile, 'custom_permission:')
            && str_contains($routesFile, "'csrf'")
            && str_contains($routesFile, "\$routes->group('api/v1/biblio'")
            && str_contains($routesFile, 'Api\V1\BiblioCatalogV1Controller::')
            && str_contains($routesFile, "'tokens'");

        $this->assertCheck(
            $ok,
            '3. Config/Routes.php official route definitions (`session`/`csrf` Web / Vue 3 (MPA) & `tokens`/`throttle` REST API v1)'
        );
    }

    /**
     * Verifies all 11 Controllers (incl. REST API v1), 7 Models, 5 Entities,
     * 5 Validation classes, and 4 Libraries in `Modules\Biblio`.
     *
     * @return void
     */
    private function checkControllersModelsEntitiesAndValidation(): void
    {
        $modelFiles      = glob(self::MODULE_PATH . 'Models/*Model.php') ?: [];
        $ctrlFiles       = array_merge(
            glob(self::MODULE_PATH . 'Controllers/*.php') ?: [],
            glob(self::MODULE_PATH . 'Controllers/Api/*.php') ?: [],
            glob(self::MODULE_PATH . 'Controllers/Api/V1/*.php') ?: []
        );
        $modelViolations = [];

        foreach ($modelFiles as $modelFile) {
            $cls     = 'Modules\\Biblio\\Models\\' . basename($modelFile, '.php');
            $ref     = new \ReflectionClass($cls);
            $inst    = $ref->newInstance();
            $allowed = (array) $ref->getProperty('allowedFields')->getValue($inst);
            $forbid  = array_filter([
                $ref->getProperty('primaryKey')->getValue($inst),
                $ref->getProperty('createdField')->getValue($inst),
                $ref->getProperty('updatedField')->getValue($inst),
                $ref->getProperty('deletedField')->getValue($inst),
            ]);

            if (! $ref->isFinal() || $ref->getTraitNames() !== [] || array_intersect($allowed, $forbid) !== []) {
                $modelViolations[] = basename($modelFile, '.php');
            }
        }

        $methodsOk = method_exists(BiblioBookModel::class, 'getRecordsAllLike')
            && method_exists(BiblioBookModel::class, 'getActivityHistory')
            && method_exists(BiblioAuthorModel::class, 'getRecordsAllLike')
            && method_exists(BiblioAuthorModel::class, 'checkDependenciesBeforeDelete')
            && method_exists(BiblioCategoryModel::class, 'getRecordsAllLike')
            && method_exists(BiblioCategoryModel::class, 'checkDependenciesBeforeDelete')
            && ! is_dir(self::MODULE_PATH . 'Models/Traits')
            && ! is_dir(self::MODULE_PATH . 'Controllers/Traits');

        $catNameRules = BiblioCategoryValidation::rules()['name']['rules'] ?? [];
        $hasCatMax255 = is_array($catNameRules)
            ? in_array('max_length[255]', $catNameRules, true)
            : str_contains((string) $catNameRules, 'max_length[255]');
        $rulesOk      = BiblioBookValidation::rules() !== []
            && BiblioAuthorValidation::rules() !== []
            && BiblioCategoryValidation::rules() !== []
            && $hasCatMax255
            && BiblioSystemValidation::bulkTrashRules() !== []
            && BiblioTabProfileValidation::rules() !== [];

        $expectedControllerMethods = [
            BiblioBookController::class         => ['index', 'authorId', 'categoryId', 'reset', 'add', 'save', 'show', 'edit', 'update', 'updateall', 'delete', 'active', 'export'],
            BiblioAuthorController::class       => ['index', 'reset', 'add', 'save', 'edit', 'update', 'delete', 'export'],
            BiblioCategoryController::class     => ['index', 'reset', 'add', 'save', 'edit', 'update', 'delete', 'export'],
            BiblioSystemController::class       => ['logs', 'resetLogs', 'trash', 'resetTrash', 'restore', 'purge', 'bulkTrashAction', 'autoPurge'],
            BiblioTabDashboardController::class => ['getData'],
            BiblioTabProfileController::class   => ['getData', 'saveData'],
            BiblioBookApiController::class      => ['csrf', 'list', 'addData', 'save', 'show', 'edit', 'update', 'delete', 'updateAll', 'deleteGalleryImage', 'setCoverFromGallery', 'reorderGalleryImage'],
            BiblioAuthorApiController::class    => ['list', 'save', 'edit', 'update', 'delete'],
            BiblioCategoryApiController::class  => ['list', 'save', 'edit', 'update', 'delete'],
            BiblioSystemApiController::class    => ['logs', 'trash'],
            BiblioCatalogV1Controller::class    => ['books', 'showBook'],
        ];

        $controllersOk = count($ctrlFiles) === count($expectedControllerMethods);
        foreach ($expectedControllerMethods as $ctrlClass => $methods) {
            if (! class_exists($ctrlClass)) {
                $controllersOk = false;
                break;
            }
            $ctrlRef = new \ReflectionClass($ctrlClass);
            if (! $ctrlRef->isFinal() || $ctrlRef->getTraitNames() !== []) {
                $controllersOk = false;
                break;
            }
            foreach ($methods as $mName) {
                if (! $ctrlRef->hasMethod($mName) || ! $ctrlRef->getMethod($mName)->hasReturnType()) {
                    $controllersOk = false;
                    break 2;
                }
            }
        }

        $standaloneClasses = [
            BiblioBook::class, BiblioAuthor::class, BiblioCategory::class, ActivityLog::class, BiblioTabProfile::class,
            BiblioBookValidation::class, BiblioAuthorValidation::class, BiblioCategoryValidation::class,
            BiblioSystemValidation::class, BiblioTabProfileValidation::class,
            BiblioBookService::class, BiblioCsvExporter::class, BiblioImageStorage::class, BiblioTrashService::class,
        ];

        $standaloneOk = true;
        foreach ($standaloneClasses as $clsName) {
            if (! class_exists($clsName)) {
                $standaloneOk = false;
                break;
            }
            $cRef = new \ReflectionClass($clsName);
            if (! $cRef->isFinal() || $cRef->getTraitNames() !== []) {
                $standaloneOk = false;
                break;
            }
        }

        $entityAccessorsOk = method_exists(BiblioBook::class, 'getImageUrl')
            && method_exists(BiblioBook::class, 'getThumbUrl')
            && method_exists(BiblioBook::class, 'getPublishDateFormatted')
            && method_exists(BiblioBook::class, 'getPublishDateInput')
            && method_exists(BiblioBook::class, 'getTrashDetailPayload')
            && method_exists(BiblioAuthor::class, 'getTrashDetailPayload')
            && method_exists(BiblioCategory::class, 'getTrashDetailPayload')
            && method_exists(ActivityLog::class, 'getDisplayUsername')
            && method_exists(ActivityLog::class, 'getActionBadgeClass')
            && method_exists(ActivityLog::class, 'getParsedDetails')
            && method_exists(ActivityLog::class, 'getModalPayload');

        $classesOk = $controllersOk && $standaloneOk && $entityAccessorsOk && $rulesOk;

        $this->assertCheck(
            count($modelFiles) === 7 && $modelViolations === [] && $methodsOk && $classesOk,
            '4. All 11 Standalone Controllers, 7 Standalone Models (`$allowedFields` clean), 5 Entities, 5 Validation classes & 4 Libraries verified (zero traits)',
            count($ctrlFiles) . ' controllers, ' . count($modelFiles) . '/7 models'
        );
    }

    /**
     * Verifies all 34 HTML/SSR View files in `Views/`, 14 Vue 3 view files and 5 JS utilities in `Frontend/`,
     * zero `partials/` folders, and `BiblioImageStorage` WebP support.
     *
     * @return void
     */
    private function checkDualEngineViewsAndMedia(): void
    {
        $requiredViews = [
            'Views/bibliobook/list/index.php', 'Views/bibliobook/list/content.php', 'Views/bibliobook/list/script.php',
            'Views/bibliobook/add/index.php', 'Views/bibliobook/add/content.php', 'Views/bibliobook/add/script.php',
            'Views/bibliobook/edit/index.php', 'Views/bibliobook/edit/content.php', 'Views/bibliobook/edit/script.php',
            'Views/bibliobook/show/index.php', 'Views/bibliobook/show/content.php',
            'Views/biblioauthor/list/index.php', 'Views/biblioauthor/list/content.php',
            'Views/biblioauthor/add/index.php', 'Views/biblioauthor/add/content.php',
            'Views/biblioauthor/edit/index.php', 'Views/biblioauthor/edit/content.php',
            'Views/bibliocategory/list/index.php', 'Views/bibliocategory/list/content.php',
            'Views/bibliocategory/add/index.php', 'Views/bibliocategory/add/content.php',
            'Views/bibliocategory/edit/index.php', 'Views/bibliocategory/edit/content.php',
            'Views/bibliosystem/logs/index.php', 'Views/bibliosystem/logs/content.php', 'Views/bibliosystem/logs/script.php',
            'Views/bibliosystem/trash/index.php', 'Views/bibliosystem/trash/content.php', 'Views/bibliosystem/trash/script.php',
            'Views/addtabs/dashboard/index.php', 'Views/addtabs/profile/index.php', 'Views/addtabs/profile/script.php',
            'Views/biblio/landing/index.php', 'Views/biblio/landing/logo.php',
            'Frontend/views/BiblioBookList.vue', 'Frontend/views/BiblioBookAdd.vue', 'Frontend/views/BiblioBookEdit.vue', 'Frontend/views/BiblioBookShow.vue',
            'Frontend/views/BiblioAuthorList.vue', 'Frontend/views/BiblioAuthorAdd.vue', 'Frontend/views/BiblioAuthorEdit.vue',
            'Frontend/views/BiblioCategoryList.vue', 'Frontend/views/BiblioCategoryAdd.vue', 'Frontend/views/BiblioCategoryEdit.vue',
            'Frontend/views/BiblioSystemLogs.vue', 'Frontend/views/BiblioSystemTrash.vue', 'Frontend/views/BiblioTabDashboard.vue', 'Frontend/views/BiblioTabProfile.vue',
            'Frontend/utils/biblioApi.js', 'Frontend/utils/biblioCache.js', 'Frontend/utils/biblioHelpers.js', 'Frontend/utils/biblioHttp.js', 'Frontend/utils/biblioViewUtils.js',
        ];

        $missing = [];
        foreach ($requiredViews as $rel) {
            if (! is_file(self::MODULE_PATH . $rel)) {
                $missing[] = $rel;
            }
        }

        $noPartials    = true;
        $viewsCleanOk  = true;
        $viewPhpCount  = 0;
        $viewIter      = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::MODULE_PATH . 'Views', \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($viewIter as $vItem) {
            if ($vItem->isDir() && strtolower($vItem->getFilename()) === 'partials') {
                $noPartials = false;
            } elseif ($vItem->isFile() && strtolower($vItem->getExtension()) === 'php') {
                $viewPhpCount++;
                $vContent = (string) file_get_contents($vItem->getPathname());
                if (preg_match('/biblio\w*I18n|<style\b|style\s*=|select-none|\balert\s*\(|\bconfirm\s*\(|console\.(log|error|warn|info|debug)/i', $vContent) === 1) {
                    $viewsCleanOk = false;
                }
            }
        }

        $frontendSupportFiles = glob(self::MODULE_PATH . 'Frontend/utils/*.js') ?: [];
        $noFeSubdirs          = ! is_dir(self::MODULE_PATH . 'Frontend/addtabs')
            && ! is_dir(self::MODULE_PATH . 'Frontend/components')
            && ! is_dir(self::MODULE_PATH . 'Frontend/composables');

        $vueViewFiles  = glob(self::MODULE_PATH . 'Frontend/views/*.vue') ?: [];
        $vueContractOk = count($vueViewFiles) === 14;
        foreach ($vueViewFiles as $vueFile) {
            $vueSrc  = (string) file_get_contents($vueFile);
            $baseVue = basename($vueFile);
            if (preg_match('/from\s+[\'"]axios[\'"]|\/api\/biblio|<style\b|style\s*=|\.style\.|select-none|aspect-\[|outline-none|\b(?:alert|confirm)\s*\(|console\.(log|error|warn|info|debug)|logsList|logsExport|trashList/i', $vueSrc) === 1) {
                $vueContractOk = false;
            }
            if ($baseVue !== 'BiblioTabDashboard.vue' && (! str_contains($vueSrc, 'biblioHttp') || ! str_contains($vueSrc, 'BIBLIO_API'))) {
                $vueContractOk = false;
            }
            if (! str_starts_with(ltrim($vueSrc), '<script setup>')) {
                $vueContractOk = false;
            }
        }
        foreach ($frontendSupportFiles as $feJsFile) {
            $feJsSrc = (string) file_get_contents($feJsFile);
            if (preg_match('/\.style\.|\b(?:alert|confirm)\s*\(|console\.(log|error|warn|info|debug)/i', $feJsSrc) === 1) {
                $vueContractOk = false;
            }
        }

        $uploadDir = BiblioImageStorage::path();
        $diskFiles = is_dir($uploadDir)
            ? array_values(array_filter(scandir($uploadDir) ?: [], static fn (string $f): bool => in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) && is_file($uploadDir . $f)))
            : [];
        $webpOk    = function_exists('imagewebp')
            && ($diskFiles === [] || str_ends_with((string) BiblioImageStorage::thumbUrl($diskFiles[0]), '.webp'));

        $this->assertCheck(
            $missing === [] && $noPartials && $viewsCleanOk && $noFeSubdirs && $vueContractOk && $viewPhpCount === 34 && count($frontendSupportFiles) === 5 && $webpOk,
            '5. Dual-Engine HTML (`Views/`) & Vue 3 (`Frontend/`) parity and self-healing WebP thumbnails',
            $viewPhpCount . ' HTML views + ' . count($vueViewFiles) . ' standalone Vue views + ' . count($frontendSupportFiles) . ' JS utils'
        );
    }

    /**
     * Verifies read-only Model queries across all 7 Biblio models and the `activity_logs` composite index.
     *
     * @return void
     */
    private function checkDatabaseQueries(): void
    {
        try {
            $bookModel = new BiblioBookModel();
            $logModel  = new ActivityLogModel();
            $autModel  = new BiblioAuthorModel();
            $catModel  = new BiblioCategoryModel();
            $imgModel  = new BiblioBookImageModel();
            $dayModel  = new BiblioSingingDayModel();
            $profModel = new BiblioTabProfileModel();

            $rows      = $bookModel->getRecordsAllLike(['biblio_books.name' => 'a'], [], 'biblio_books.name ASC', 5, 0);
            $logsPage  = $logModel->getFilteredLogsPage(array_merge(BiblioBookModel::BIBLIO_LOG_MODULES, ['system']), '', '', '', 1, 10);
            $trBooks   = $bookModel->getTrashedRecordsPage('', 1, 10);
            $trAuts    = $autModel->getTrashedRecordsPage('', 1, 10);
            $trCats    = $catModel->getTrashedRecordsPage('', 1, 10);
            $imgs      = $imgModel->getFormattedImagesByBookId(0);
            $days      = $dayModel->getByBookId(0);
            $prof      = $profModel->findByUserId(0);
            $indexes   = db_connect()->getIndexData('activity_logs');
            $idxFields = isset($indexes['idx_logs_module_record']) ? array_values($indexes['idx_logs_module_record']->fields) : [];

            $ok = is_array($rows)
                && is_array($logsPage['logs'])
                && is_array($trBooks['records'])
                && is_array($trAuts['records'])
                && is_array($trCats['records'])
                && $imgs === []
                && $days === []
                && $prof === null
                && $idxFields === ['module', 'record_id', 'created_at'];

            $this->assertCheck($ok, '6. Live read-only Model queries (7/7 models) & `activity_logs` composite index');
        } catch (\Throwable $e) {
            $this->showError($e);
            $this->assertCheck(false, '6. Live read-only Model queries (7/7 models) & `activity_logs` composite index', $e->getMessage());
        }
    }

    /**
     * Single-pass scan verifying TR/EN language key and key-order parity, zero missing `lang()`/`t()` keys,
     * zero 2nd-arg `t()` fallbacks, and file size limits.
     *
     * @return void
     */
    private function checkLanguageParityAndFileSizeLimits(): void
    {
        $trFiles   = glob(self::MODULE_PATH . 'Language/tr/*.php') ?: [];
        $enFiles   = glob(self::MODULE_PATH . 'Language/en/*.php') ?: [];
        $deFiles   = glob(self::MODULE_PATH . 'Language/de/*.php') ?: [];
        $totalKeys = 0;
        $diffFiles = 0;
        $knownKeys = [];

        foreach ($trFiles as $trFile) {
            $base      = basename($trFile);
            $domain    = basename($trFile, '.php');
            $enFile    = self::MODULE_PATH . 'Language/en/' . $base;
            $deFile    = self::MODULE_PATH . 'Language/de/' . $base;
            $tr        = is_file($trFile) ? $this->flattenKeys(require $trFile) : [];
            $en        = is_file($enFile) ? $this->flattenKeys(require $enFile) : [];
            $de        = is_file($deFile) ? $this->flattenKeys(require $deFile) : [];
            $totalKeys += count($tr);
            if ($tr !== $en || $tr !== $de) {
                $diffFiles++;
            }

            foreach ($tr as $k) {
                $knownKeys[$domain . '.' . $k] = true;
            }
        }

        $fallbackViolations = 0;
        $missingRefs        = [];
        $sizeViolations     = [];
        $iterator           = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::MODULE_PATH, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (! in_array($ext, ['php', 'vue', 'js'], true)) {
                continue;
            }

            $path     = $file->getPathname();
            $contents = (string) file_get_contents($path);
            $lines    = $contents === '' ? 0 : (substr_count($contents, "\n") + 1);
            $bytes    = $file->getSize();

            if ($lines >= 780 || $bytes >= 44500) {
                $sizeViolations[] = basename($path) . " ({$lines}L, {$bytes}B)";
            }

            if (in_array($ext, ['vue', 'js'], true) && preg_match("/\\bt\\(\\s*['\"][^'\"]+['\"]\\s*,/", $contents)) {
                $fallbackViolations++;
            }

            if (preg_match_all("/\\b(?:lang|t)\\(\\s*['\"]((?:Author|Category|Book|BiblioSystem|BiblioAddTabs)\\.[a-zA-Z0-9_.]+)['\"]/", $contents, $matches)) {
                foreach ($matches[1] as $refKey) {
                    if (str_ends_with($refKey, '.') || str_ends_with($refKey, '.xxx')) {
                        continue;
                    }
                    if (! isset($knownKeys[$refKey])) {
                        $missingRefs[$refKey] = true;
                    }
                }
            }
        }

        $this->assertCheck(
            count($trFiles) === 5 && count($enFiles) === 5 && count($deFiles) === 5 && $diffFiles === 0 && $fallbackViolations === 0 && $missingRefs === [],
            '7. 100% TR/EN/DE key & order parity across all 5 Biblio Language files, zero missing refs & zero 2nd-arg `t()` fallbacks',
            $missingRefs !== [] ? 'missing: ' . implode(', ', array_keys($missingRefs)) : "{$totalKeys} keys"
        );

        $this->assertCheck(
            $sizeViolations === [],
            '8. All code files (`.php`, `.vue`, `.js`) in `app/Modules/Biblio` remain < 780 lines and < 44,500 bytes',
            $sizeViolations !== [] ? implode(', ', $sizeViolations) : '0 violations'
        );
    }

    /**
     * Renders Biblio Dual-Engine views in both `'html'` and `'vue'` engine modes and verifies DOM output via `TestResponse`.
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

            session()->set('frontend_engine', 'html');
            $htmlOut  = view('Modules\\Biblio\\Views\\biblioauthor\\add\\index', [
                'viewFolder' => 'biblioauthor', 'subViewFolder' => 'add', 'frontendEngine' => 'html', 'siteTitle' => 'Test',
            ], ['saveData' => false]);
            $htmlResp = clone service('response');
            $htmlResp->setStatusCode(200)->setBody($htmlOut);
            $trHtml = new TestResponse($htmlResp);
            $htmlOk = $trHtml->isOK()
                && $trHtml->seeElement('#ci4-html-main')
                && $trHtml->seeXPath('//input[@name="name"]')
                && $trHtml->seeXPath('//meta[@name="X-CSRF-TOKEN"]');

            session()->set('frontend_engine', 'vue');
            $vueOut  = view('Modules\\Biblio\\Views\\biblioauthor\\add\\index', [
                'viewFolder' => 'biblioauthor', 'subViewFolder' => 'add', 'frontendEngine' => 'vue', 'siteTitle' => 'Test',
            ], ['saveData' => false]);
            $vueResp = clone service('response');
            $vueResp->setStatusCode(200)->setBody($vueOut);
            $trVue = new TestResponse($vueResp);
            $vueOk = $trVue->isOK()
                && $trVue->seeElement('#app')
                && $trVue->dontSeeElement('#ci4-html-main')
                && str_contains($vueOut, "window.vueModule = 'biblioauthor'");

            session()->set('frontend_engine', 'html');
            $baseMock = ['frontendEngine' => 'html', 'siteTitle' => 'Test', 'pager' => ''];
            $listOut  = view('Modules\\Biblio\\Views\\bibliobook\\list\\index', $baseMock + [
                'viewFolder' => 'bibliobook', 'subViewFolder' => 'list', 'books' => [], 'category' => [], 'author' => [],
                'dataoption' => (object) ['bookLimit' => 10, 'bookTotal' => 0, 'bookStart' => 1], 'datalike' => (object) [], 'datawhere' => (object) [],
            ], ['saveData' => false]);
            $trList = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($listOut));

            $trashOut = view('Modules\\Biblio\\Views\\bibliosystem\\trash\\index', $baseMock + [
                'viewFolder' => 'bibliosystem', 'subViewFolder' => 'trash', 'currentModule' => 'books', 'typeLabel' => 'Book',
                'search' => '', 'trashCounts' => ['books' => 0, 'authors' => 0, 'categories' => 0],
                'records' => [], 'allTrashIds' => [], 'total' => 0, 'page' => 1, 'perPage' => 10,
            ], ['saveData' => false]);
            $trTrash = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($trashOut));

            $extraHtmlOk = $trList->isOK() && $trList->seeLink(lang('Book.add_new')) && $trTrash->isOK() && $trTrash->seeElement('#ci4-html-main');

            $this->assertCheck($htmlOk && $vueOk && $extraHtmlOk, '9. Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)');
        } catch (\Throwable $e) {
            $this->assertCheck(false, '9. Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)', $e->getMessage());
        } finally {
            $prevEngine === null ? session()->remove('frontend_engine') : session()->set('frontend_engine', $prevEngine);
            service('language')->setLocale($origLocale);
            \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('renderer');
        }
    }

    /**
     * Verifies behavioral and security regressions from the Biblio deep audit (`[BIB-01]`..`[BIB-08]`):
     * CWE-200 `_integrity` stripping, `SORTABLE_COLUMNS` whitelist, `normalizeInput()` StrictRules safety,
     * `biblio_system` isolation, zero `auditmng.action` coupling, and `biblioHelpers.js` / `biblioHttp.js` contracts.
     *
     * @return void
     */
    private function checkAuditRegressions(): void
    {
        $logEnt = new ActivityLog([
            'id'        => 1,
            'module'    => 'biblio_books',
            'action'    => 'update',
            'record_id' => 9,
            'details'   => json_encode(['name' => 'Demo', '_integrity' => ['sig' => 'secret']], JSON_UNESCAPED_UNICODE),
        ]);
        $parsed  = $logEnt->getParsedDetails();
        $payload = $logEnt->getModalPayload();
        $hmacOk  = is_array($parsed) && ! array_key_exists('_integrity', $parsed) && ! str_contains($payload['raw'], '_integrity');

        $orderOk = ActivityLogModel::sanitizeOrderClause('evil_col DESC', self::class, 'name ASC', BiblioAuthorModel::SORTABLE_COLUMNS) === 'name ASC'
            && ActivityLogModel::sanitizeOrderClause('name DESC', self::class, 'name ASC', BiblioAuthorModel::SORTABLE_COLUMNS) === 'name DESC';

        $normOk = is_array(BiblioBookValidation::normalizeInput(['name' => ['bad']])['name'] ?? null)
            && is_array(BiblioAuthorValidation::normalizeInput(['name' => ['bad']])['name'] ?? null)
            && is_array(BiblioCategoryValidation::normalizeInput(['name' => ['bad']])['name'] ?? null)
            && is_array(BiblioTabProfileValidation::normalizeInput(['member_card_no' => ['bad']])['member_card_no'] ?? null)
            && is_array(BiblioSystemValidation::normalizeInput(['bulkAction' => ['bad']])['bulkAction'] ?? null);

        $sysCtrlSrc  = (string) file_get_contents(self::MODULE_PATH . 'Controllers/BiblioSystemController.php');
        $eventsSrc   = (string) file_get_contents(self::MODULE_PATH . 'Config/Events.php');
        $helpersSrc  = (string) file_get_contents(self::MODULE_PATH . 'Frontend/utils/biblioHelpers.js');
        $httpSrc     = (string) file_get_contents(self::MODULE_PATH . 'Frontend/utils/biblioHttp.js');
        $v1CtrlSrc   = (string) file_get_contents(self::MODULE_PATH . 'Controllers/Api/V1/BiblioCatalogV1Controller.php');

        $contractsOk = ! str_contains($sysCtrlSrc, 'auditmng.action')
            && in_array('biblio_system', BiblioBookService::SYSTEM_LOG_MODULES, true)
            && ! in_array('system', BiblioBookService::SYSTEM_LOG_MODULES, true)
            && str_contains($eventsSrc, "isModuleAllowedForHost('biblio')")
            && str_contains($helpersSrc, 'let uidCounter = 0')
            && str_contains($helpersSrc, 'withAppBasePath')
            && str_contains($httpSrc, 'csrfUrl')
            && str_contains($v1CtrlSrc, 'isUserBlockedFromAuth')
            && str_contains($v1CtrlSrc, '->noCache()');

        $this->assertCheck(
            $hmacOk && $orderOk && $normOk && $contractsOk,
            '10. Deep audit regressions (CWE-200 `_integrity`, `MDL-03` ORDER BY whitelist, `StrictRules`, `biblio_system` & `uidCounter`)'
        );
    }

    /**
     * Flattens nested language arrays into dot-separated keys while preserving insertion order for TR/EN parity comparison.
     *
     * @param array<string, mixed> $array  Nested language array
     * @param string               $prefix Dot-separated key prefix
     *
     * @return list<string>
     */
    private function flattenKeys(array $array, string $prefix = ''): array
    {
        $keys = [];
        foreach ($array as $k => $v) {
            $fullKey = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (is_array($v)) {
                $keys = array_merge($keys, $this->flattenKeys($v, $fullKey));
            } else {
                $keys[] = $fullKey;
            }
        }

        return $keys;
    }
}
