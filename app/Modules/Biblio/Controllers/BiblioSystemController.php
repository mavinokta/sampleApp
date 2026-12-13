<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Models\ActivityLogModel;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\Biblio\Validation\BiblioSystemValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioSystemController (Gold Standard System Audit & Trash Bin Controller — Zero Traits)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Routes: `app/Modules/Biblio/Config/Routes.php` (`/bibliosystem/*`)
 * - Models: `ActivityLogModel`, `BiblioBookModel`, `BiblioAuthorModel`, `BiblioCategoryModel`
 * - Library: `BiblioBookService`
 * - Validation: `app/Modules/Biblio/Validation/BiblioSystemValidation.php`
 * - Views (HTML + Alpine.js & Dual-Engine Guard):
 *   - Logs       : `app/Modules/Biblio/Views/bibliosystem/logs/index.php`
 *   - Trash Bin  : `app/Modules/Biblio/Views/bibliosystem/trash/index.php`
 * - Paired JSON API Controller: `app/Modules/Biblio/Controllers/Api/BiblioSystemApiController.php`
 * -----------------------------------------------------------------------------
 */
final class BiblioSystemController extends WebBaseController
{
    /**
     * Book model instance.
     *
     * @var BiblioBookModel
     */
    private BiblioBookModel $bookModel;

    /**
     * Category model instance.
     *
     * @var BiblioCategoryModel
     */
    private BiblioCategoryModel $categoryModel;

    /**
     * Author model instance.
     *
     * @var BiblioAuthorModel
     */
    private BiblioAuthorModel $authorModel;

    /**
     * Centralized activity log model instance.
     *
     * @var ActivityLogModel
     */
    private ActivityLogModel $logModel;

    /**
     * Base view folder name and session namespace prefix.
     *
     * @var string
     */
    protected string $viewFolder = 'bibliosystem';

    /**
     * Active sub-view folder (`'logs'` | `'trash'`).
     *
     * @var string
     */
    private string $subViewFolder = '';

    /**
     * Initializes models used by the system logs and trash bin controller after `WebBaseController::initController`.
     *
     * @param RequestInterface  $request  Current HTTP request instance
     * @param ResponseInterface $response Current HTTP response instance
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->bookModel     = new BiblioBookModel();
        $this->categoryModel = new BiblioCategoryModel();
        $this->authorModel   = new BiblioAuthorModel();
        $this->logModel      = new ActivityLogModel();
    }

    /**
     * Checks whether the current request expects a JSON response.
     *
     * @return bool
     */
    private function wantsJson(): bool
    {
        return $this->request->isAJAX()
            || str_contains(strtolower($this->request->getHeaderLine('Accept')), 'application/json');
    }

    /**
     * Returns the operation result as JSON or a redirect with flash data depending on the request type.
     *
     * @param bool                 $success        Whether the operation succeeded
     * @param string               $message        Localized status or error message
     * @param string               $redirectModule Target trash module slug (`'books'` | `'authors'` | `'categories'`)
     * @param array<string, mixed> $extra          Additional payload fields for JSON responses
     * @param int                  $errorCode      HTTP status code returned on failure
     *
     * @return ResponseInterface
     */
    private function actionResponse(
        bool $success,
        string $message,
        string $redirectModule = '',
        array $extra = [],
        int $errorCode = 400
    ): ResponseInterface {
        if ($this->wantsJson()) {
            $counts = BiblioBookService::getTrashCounts($this->bookModel, $this->authorModel, $this->categoryModel);

            return $this->response
                ->setJSON(array_merge(['success' => $success, 'message' => $message, 'trashCounts' => $counts], $extra))
                ->setStatusCode($success ? 200 : $errorCode);
        }

        $path = "/{$this->viewFolder}/trash" . ($redirectModule !== '' ? "/{$redirectModule}" : '');

        return redirect()->to($path)->with($success ? 'success' : 'error', $message);
    }

    /**
     * Returns a 403 JSON error or dashboard redirect when a Biblio system action is unauthorized.
     *
     * @param string $redirectPath Fallback redirect path for HTML requests
     *
     * @return ResponseInterface|string
     */
    private function denySystemAccess(string $redirectPath = '/dashboard'): ResponseInterface|string
    {
        $msg = lang('App.error_pages.no_access');
        if ($this->wantsJson()) {
            return $this->response->setJSON(['success' => false, 'message' => $msg])->setStatusCode(403);
        }

        return redirect()->to($redirectPath)->with('error', $msg);
    }

    /**
     * Resolves the Shield action permission required for a given Biblio trash module slug.
     *
     * @param string $module Normalized trash module slug
     *
     * @return string
     */
    private function trashPermissionForModule(string $module): string
    {
        return match ($module) {
            'authors'    => 'author.action',
            'categories' => 'category.action',
            default      => 'book.action',
        };
    }

    /**
     * Renders the Activity Logs Panel (POST + Session filter persistence and clean segment pagination `/bibliosystem/logs/(:num)`).
     *
     * @param int|null $routePage 1-based pagination page index from the URL segment
     *
     * @return ResponseInterface|string
     */
    public function logs(?int $routePage = null): ResponseInterface|string
    {
        $user = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || (! $user->can('book.view') && ! $user->can('author.view') && ! $user->can('category.view'))) {
            return $this->denySystemAccess();
        }
        $sessionKey    = $this->getSessionKey('logsFilter');
        $saved         = session()->get($sessionKey) ?? [];
        $currentEngine = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');

        $module  = is_scalar($saved['module'] ?? null) ? (string) $saved['module'] : '';
        $action  = is_scalar($saved['action'] ?? null) ? (string) $saved['action'] : '';
        $search  = is_scalar($saved['search'] ?? null) ? (string) $saved['search'] : '';
        $perPage = BiblioBookService::resolvePerPageLimit(is_scalar($saved['perPage'] ?? null) ? (int) $saved['perPage'] : 0, true);
        $page    = max(1, (int) ($routePage ?? 1));

        if ($this->request->is('post')) {
            $rawLimit = $this->request->getPost('limit');
            if (
                $rawLimit !== null
                && $this->request->getPost('search') === null
                && $this->request->getPost('module') === null
                && $this->request->getPost('action') === null
            ) {
                $perPage = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0, true);
            } else {
                $sanitized = ActivityLogModel::sanitizeLogFilterParams($this->request->getPost());
                $module    = $sanitized['module'];
                $action    = $sanitized['action'];
                $search    = $sanitized['search'];
                if ($rawLimit !== null) {
                    $perPage = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0, true);
                }
            }
            $page = 1;
        } elseif ($currentEngine === 'vue') {
            $module = '';
            $action = '';
            $search = '';
            $page   = 1;
        }

        $allowedLogModules = ['system'];
        if ($user->can('book.view')) {
            $allowedLogModules[] = 'book';
        }
        if ($user->can('author.view')) {
            $allowedLogModules[] = 'author';
        }
        if ($user->can('category.view')) {
            $allowedLogModules[] = 'category';
        }

        $result = $this->logModel->getFilteredLogsPage(
            $allowedLogModules,
            $module,
            $action,
            $search,
            $page,
            $perPage
        );
        $page = (int) ($result['page'] ?? $page);
        session()->set($sessionKey, [
            'module'  => $module,
            'action'  => $action,
            'search'  => $search,
            'perPage' => $perPage,
            'page'    => $page,
        ]);

        $pager = null;
        if ($currentEngine !== 'vue') {
            $pagerSvc = service('pager');
            $pagerSvc->setPath('/bibliosystem/logs');
            $pager = $pagerSvc->makeLinks($page, $perPage, $result['total'], 'tailwind', 3);
        }

        $this->subViewFolder = 'logs';

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'     => $this->viewFolder,
            'subViewFolder'  => $this->subViewFolder,
            'logs'           => $result['logs'],
            'pager'          => $pager,
            'selectedModule' => $module,
            'selectedAction' => $action,
            'search'         => $search,
            'total'          => $result['total'],
            'page'           => $page,
            'perPage'        => $perPage,
        ]);
    }

    /**
     * Resets Activity Logs session filters and redirects to `/bibliosystem/logs`.
     *
     * @return ResponseInterface
     */
    public function resetLogs(): ResponseInterface
    {
        $user = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || (! $user->can('book.view') && ! $user->can('author.view') && ! $user->can('category.view'))) {
            return redirect()->to('/dashboard')->with('error', lang('App.error_pages.no_access'));
        }

        session()->remove($this->getSessionKey('logsFilter'));

        return redirect()->to('/bibliosystem/logs');
    }

    /**
     * Renders the Trash Bin Panel (POST + Session filter persistence and clean segment pagination `/bibliosystem/trash/(:segment)/(:num)`).
     *
     * @param string   $module    Target trash module (`'books'` | `'authors'` | `'categories'`)
     * @param int|null $routePage 1-based pagination page index from the URL segment
     *
     * @return ResponseInterface|string
     */
    public function trash(string $module = 'books', ?int $routePage = null): ResponseInterface|string
    {
        $module = BiblioBookService::normalizeTrashModule($module);
        $user   = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || ! $user->can($this->trashPermissionForModule($module))) {
            return $this->denySystemAccess();
        }
        $sessionKey    = $this->getSessionKey('trashFilter_' . $module);
        $saved         = session()->get($sessionKey) ?? [];
        $currentEngine = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');

        $search  = is_scalar($saved['search'] ?? null) ? (string) $saved['search'] : '';
        $perPage = BiblioBookService::resolvePerPageLimit(is_scalar($saved['perPage'] ?? null) ? (int) $saved['perPage'] : 0, true);
        $page    = max(1, (int) ($routePage ?? 1));

        if ($this->request->is('post')) {
            $rawLimit = $this->request->getPost('limit');
            if ($rawLimit !== null && $this->request->getPost('search') === null) {
                $perPage = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0, true);
            } else {
                $search = BiblioBookService::sanitizeTrashSearch($this->request->getPost('search'));
                if ($rawLimit !== null) {
                    $perPage = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0, true);
                }
            }
            $page = 1;
        } elseif ($currentEngine === 'vue') {
            $search = '';
            $page   = 1;
        }

        $model  = BiblioBookService::resolveTrashModel($module, $this->bookModel, $this->authorModel, $this->categoryModel);
        $result = $model
            ? $model->getTrashedRecordsPage($search, $page, $perPage)
            : ['records' => [], 'total' => 0, 'page' => 1];
        $page = (int) ($result['page'] ?? $page);

        session()->set($sessionKey, [
            'search'  => $search,
            'perPage' => $perPage,
            'page'    => $page,
        ]);

        $pager = null;
        if ($currentEngine !== 'vue') {
            $pagerSvc = service('pager');
            $pagerSvc->setPath('/bibliosystem/trash/' . $module);
            $pager = $pagerSvc->makeLinks($page, $perPage, $result['total'], 'tailwind', 4);
        }

        $this->subViewFolder = 'trash';

        $allTrashIds = array_values(array_filter(array_map(
            static fn ($r): int => (int) ($r->trashId ?? 0),
            $result['records']
        )));
        $typeLabel = match ($module) {
            'authors'    => (string) lang('BiblioSystem.trash.type_author'),
            'categories' => (string) lang('BiblioSystem.trash.type_category'),
            default      => (string) lang('BiblioSystem.trash.type_book'),
        };

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
            'currentModule' => $module,
            'typeLabel'     => $typeLabel,
            'allTrashIds'   => $allTrashIds,
            'trashCounts'   => BiblioBookService::getTrashCounts($this->bookModel, $this->authorModel, $this->categoryModel),
            'records'       => $result['records'],
            'pager'         => $pager,
            'search'        => $search,
            'total'         => $result['total'],
            'page'          => $page,
            'perPage'       => $perPage,
        ]);
    }

    /**
     * Resets Trash Bin session search filter and redirects to `/bibliosystem/trash/{module}`.
     *
     * @param string $module Target trash module (`'books'` | `'authors'` | `'categories'`)
     *
     * @return ResponseInterface
     */
    public function resetTrash(string $module = 'books'): ResponseInterface
    {
        $module = BiblioBookService::normalizeTrashModule($module);
        $user   = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || ! $user->can($this->trashPermissionForModule($module))) {
            return redirect()->to('/dashboard')->with('error', lang('App.error_pages.no_access'));
        }

        session()->remove($this->getSessionKey('trashFilter_' . $module));

        return redirect()->to('/bibliosystem/trash/' . $module);
    }

    /**
     * Restores a soft-deleted record (`POST`).
     *
     * @param string $module Target trash module (`'books'` | `'authors'` | `'categories'`)
     * @param int    $id     Primary key of the soft-deleted record
     *
     * @return ResponseInterface
     */
    public function restore(string $module, int $id): ResponseInterface
    {
        $model = BiblioBookService::resolveTrashModel($module, $this->bookModel, $this->authorModel, $this->categoryModel);
        if (! $model) {
            return $this->actionResponse(false, lang('BiblioSystem.trash.invalid_module'));
        }
        $module = BiblioBookService::normalizeTrashModule($module);
        $user   = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || ! $user->can($this->trashPermissionForModule($module))) {
            return $this->actionResponse(false, lang('App.error_pages.no_access'), $module, [], 403);
        }
        if ($id <= 0) {
            return $this->actionResponse(false, lang('BiblioSystem.trash.record_not_found'), $module, [], 404);
        }

        $result = $model->restoreTrashedRecord($id);

        return $result['ok']
            ? $this->actionResponse(true, lang('BiblioSystem.trash.restore_success'), $module)
            : $this->actionResponse(false, $result['message'], $module, [], (int) ($result['code'] ?? 400));
    }

    /**
     * Permanently purges a soft-deleted record (`POST`).
     *
     * @param string $module Target trash module (`'books'` | `'authors'` | `'categories'`)
     * @param int    $id     Primary key of the soft-deleted record
     *
     * @return ResponseInterface
     */
    public function purge(string $module, int $id): ResponseInterface
    {
        $model = BiblioBookService::resolveTrashModel($module, $this->bookModel, $this->authorModel, $this->categoryModel);
        if (! $model) {
            return $this->actionResponse(false, lang('BiblioSystem.trash.invalid_module'));
        }
        $module = BiblioBookService::normalizeTrashModule($module);
        $user   = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || ! $user->can($this->trashPermissionForModule($module))) {
            return $this->actionResponse(false, lang('App.error_pages.no_access'), $module, [], 403);
        }
        if ($id <= 0) {
            return $this->actionResponse(false, lang('BiblioSystem.trash.record_not_found'), $module, [], 404);
        }

        $result = $model->purgeTrashedRecord($id);

        return $result['ok']
            ? $this->actionResponse(true, lang('BiblioSystem.trash.purge_success'), $module)
            : $this->actionResponse(false, $result['message'], $module, [], (int) ($result['code'] ?? 400));
    }

    /**
     * Applies bulk restore (`restore`) or bulk permanent deletion (`purge`) to selected records in the trash bin.
     *
     * @param string $module Target trash module (`'books'` | `'authors'` | `'categories'`)
     *
     * @return ResponseInterface
     */
    public function bulkTrashAction(string $module): ResponseInterface
    {
        $model = BiblioBookService::resolveTrashModel($module, $this->bookModel, $this->authorModel, $this->categoryModel);
        if (! $model) {
            return $this->actionResponse(false, lang('BiblioSystem.trash.invalid_module'));
        }
        $module = BiblioBookService::normalizeTrashModule($module);
        $user   = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || ! $user->can($this->trashPermissionForModule($module))) {
            return $this->actionResponse(false, lang('App.error_pages.no_access'), $module, [], 403);
        }

        $ids       = BiblioBookService::sanitizePositiveIds($this->request->getPost('ids'));
        $rawAction = $this->request->getPost('bulkAction');
        $action    = is_scalar($rawAction) ? strtolower(trim((string) $rawAction)) : '';

        if ($ids === [] || ! $this->validateData(['bulkAction' => $action], BiblioSystemValidation::bulkTrashRules())) {
            return $this->actionResponse(false, lang('BiblioSystem.trash.invalid_param'), $module);
        }
        if (count($ids) > BiblioBookService::BULK_MAX_ITEMS) {
            return $this->actionResponse(false, lang('BiblioSystem.trash.bulk_too_many', [BiblioBookService::BULK_MAX_ITEMS]), $module);
        }

        $res = BiblioBookService::executeBulkTrashAction($model, $ids, $action);

        return $this->actionResponse(
            $res['success'],
            $res['message'],
            $module,
            ['processed' => $res['processed'], 'skipped' => $res['skipped']]
        );
    }

    /**
     * Purges trash bin records older than 30 days and activity logs belonging strictly to the Biblio module (`POST`).
     *
     * @return ResponseInterface
     */
    public function autoPurge(): ResponseInterface
    {
        $user = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        $canAutoPurge = $user !== null && (
            $user->inGroup('superadmin')
            || (
                $user->can('book.action')
                && $user->can('author.action')
                && $user->can('category.action')
                && $user->can('auditmng.action')
            )
        );
        if (! $canAutoPurge) {
            return $this->actionResponse(false, lang('App.error_pages.no_access'), '', [], 403);
        }

        $res     = $this->bookModel->runAutoPurgeMaintenance();
        $success = (bool) $res['ok'];
        $message = $success
            ? lang('BiblioSystem.trash.autopurge_success', [$res['trashCleaned'], $res['logsDeleted']])
            : lang('BiblioSystem.trash.purge_error');

        if ($this->wantsJson()) {
            return $this->actionResponse($success, $message, '', [], 500);
        }

        return redirect()->back()->with($success ? 'success' : 'error', $message);
    }
}
