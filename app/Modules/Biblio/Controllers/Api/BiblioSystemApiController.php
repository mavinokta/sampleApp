<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers\Api;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Models\ActivityLogModel;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioSystemApiController (Standalone JSON API Controller for System Logs & Trash Bin — Zero Traits)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Routes (`app/Modules/Biblio/Config/Routes.php` -> `/bibliosystem/api/*`)
 *   dispatch directly to this controller.
 * - Client-Side Consumers:
 *   - `Frontend/views/BiblioSystemLogs.vue` (`POST /bibliosystem/api/logs`)
 *   - `Frontend/views/BiblioSystemTrash.vue` (`POST /bibliosystem/api/trash/{module}`)
 * - Paired Web Controller: `app/Modules/Biblio/Controllers/BiblioSystemController.php`
 * -----------------------------------------------------------------------------
 */
final class BiblioSystemApiController extends WebBaseController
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
     * Initializes models used by the system logs and trash bin API controller after `WebBaseController::initController`.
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
     * Returns the server-paginated activity logs list as JSON for the Vue 3 (MPA) engine.
     *
     * @return ResponseInterface
     */
    public function logs(): ResponseInterface
    {
        $user = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        if ($user === null || (! $user->can('book.view') && ! $user->can('author.view') && ! $user->can('category.view'))) {
            return $this->response->setJSON([
                'success' => false,
                'message' => lang('App.error_pages.no_access'),
            ])->setStatusCode(403);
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

        $sanitized = ActivityLogModel::sanitizeLogFilterParams($this->request->getPost());
        $rawPage   = $this->request->getPost('page');
        $rawLimit  = $this->request->getPost('limit');
        $page      = max(1, is_scalar($rawPage) ? (int) $rawPage : 1);
        $perPage   = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0, true);

        $result = $this->logModel->getFilteredLogsPage(
            $allowedLogModules,
            $sanitized['module'],
            $sanitized['action'],
            $sanitized['search'],
            $page,
            $perPage
        );

        return $this->response->setJSON([
            'success' => true,
            'logs'    => $result['logs'],
            'total'   => $result['total'],
            'page'    => (int) ($result['page'] ?? $page),
            'limit'   => $perPage,
        ]);
    }

    /**
     * Returns the server-paginated trash bin list as JSON for the Vue 3 (MPA) engine.
     *
     * @param string $module Target trash module (`books` | `authors` | `categories`)
     *
     * @return ResponseInterface
     */
    public function trash(string $module = 'books'): ResponseInterface
    {
        $module = BiblioBookService::normalizeTrashModule($module);
        $user   = function_exists('auth') && auth()->loggedIn() ? auth()->user() : null;
        $perm   = match ($module) {
            'authors'    => 'author.action',
            'categories' => 'category.action',
            default      => 'book.action',
        };
        if ($user === null || ! $user->can($perm)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => lang('App.error_pages.no_access'),
            ])->setStatusCode(403);
        }

        $search   = BiblioBookService::sanitizeTrashSearch($this->request->getPost('search'));
        $rawPage  = $this->request->getPost('page');
        $rawLimit = $this->request->getPost('limit');
        $page     = max(1, is_scalar($rawPage) ? (int) $rawPage : 1);
        $perPage  = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0, true);

        $model  = BiblioBookService::resolveTrashModel($module, $this->bookModel, $this->authorModel, $this->categoryModel);
        $result = $model ? $model->getTrashedRecordsPage($search, $page, $perPage) : ['records' => [], 'total' => 0, 'page' => 1];

        return $this->response->setJSON([
            'success'       => true,
            'records'       => $result['records'],
            'total'         => $result['total'],
            'page'          => (int) ($result['page'] ?? $page),
            'limit'         => $perPage,
            'currentModule' => $module,
            'trashCounts'   => BiblioBookService::getTrashCounts($this->bookModel, $this->authorModel, $this->categoryModel),
        ]);
    }
}
