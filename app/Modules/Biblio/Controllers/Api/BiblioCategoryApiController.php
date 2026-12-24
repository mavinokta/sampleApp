<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers\Api;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\Biblio\Validation\BiblioCategoryValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioCategoryApiController (Standalone JSON API Controller for Categories — Zero Traits)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Routes (`app/Modules/Biblio/Config/Routes.php` -> `/bibliocategory/api/*`) dispatch directly to this controller.
 * - Client-Side Consumers: `Frontend/views/{BiblioCategoryList,BiblioCategoryAdd,BiblioCategoryEdit}.vue`,
 *   quick-create modals in `Frontend/views/{BiblioBookAdd,BiblioBookEdit}.vue` (`Frontend/utils/biblioHelpers.js`),
 *   and `Views/bibliobook/{add,edit}/script.php`.
 * -----------------------------------------------------------------------------
 */
final class BiblioCategoryApiController extends WebBaseController
{
    /**
     * Category model instance.
     *
     * @var BiblioCategoryModel
     */
    private BiblioCategoryModel $categoryModel;

    /**
     * Session namespace prefix (`'bibliocategory'`), read by `WebBaseController::getSessionKey()`
     * so JSON API list requests synchronize filter state with `BiblioCategoryController`.
     *
     * @var string
     */
    protected string $viewFolder = 'bibliocategory';

    /**
     * Initializes the category model after `WebBaseController::initController`.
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

        $this->categoryModel = new BiblioCategoryModel();
    }

    /**
     * Returns the paginated, filtered, and sorted category list as JSON.
     *
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $criteria  = $this->categoryModel->buildCategoryFilterCriteria($this->request->getPost());
        $dataLike  = $criteria['dataLike'];
        $dataWhere = $criteria['dataWhere'];

        $rawLimit  = $this->request->getPost('limit');
        $rawPage   = $this->request->getPost('page');
        $rawField  = $this->request->getPost('sortField');
        $rawOrder  = $this->request->getPost('sortOrder');

        $limit        = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0);
        $totalRecords = $this->categoryModel->countRecordsAllLike($dataLike, $dataWhere);
        $page         = BiblioBookService::clampPage(max(1, is_scalar($rawPage) ? (int) $rawPage : 1), $totalRecords, $limit);
        $offset       = ($page - 1) * $limit;
        $order        = $this->categoryModel->resolveSortOrder(
            is_scalar($rawField) && (string) $rawField !== '' ? (string) $rawField : 'name',
            is_scalar($rawOrder) && (string) $rawOrder !== '' ? (string) $rawOrder : 'ASC'
        );

        session()->set([
            $this->getSessionKey('like')   => $dataLike,
            $this->getSessionKey('where')  => $dataWhere,
            $this->getSessionKey('option') => [
                'categoryOrder' => $order,
                'categoryLimit' => $limit,
                'categoryStart' => $page,
            ],
        ]);

        $records   = $this->categoryModel->getRecordsAllLike($dataLike, $dataWhere, $order, $limit, $offset);
        $user      = function_exists('auth') ? auth()->user() : null;
        $canAction = $user !== null ? $user->can('category.action') : false;
        $canView   = $canAction || ($user !== null ? $user->can('category.view') : false);

        if (! $canView) {
            foreach ($records as $rec) {
                $rec->description = '';
            }
        }

        return $this->csrfJsonResponse([
            'success'      => true,
            'categories'   => $records,
            'totalRecords' => $totalRecords,
            'page'         => $page,
            'permissions'  => [
                'canBookAccess' => $user !== null ? $user->can('book.access') : false,
                'canView'       => $canView,
                'canAction'     => $canAction,
            ],
        ]);
    }

    /**
     * Creates a new category record (used by Vue Add view and the Quick Create modal on the Book form).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $rawPost    = $this->request->getPost();
        $normalized = BiblioCategoryValidation::normalizeInput($rawPost);
        $rules      = BiblioCategoryValidation::rules();

        if (! $this->validateData($normalized, $rules)) {
            $errs = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errs),
                'errors'  => $errs,
            ], 422);
        }

        $data = $this->categoryModel->collectPostData($rawPost);
        if (! $this->categoryModel->saveRecord($data)) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Category.create_error'),
            ], 500);
        }

        $newId = (int) $this->categoryModel->getInsertID();

        return $this->csrfJsonResponse([
            'success'  => true,
            'message'  => lang('Category.created_success'),
            'category' => [
                'id'   => $newId,
                'name' => $data['name'],
            ],
        ]);
    }

    /**
     * Returns a single category record payload along with its active book count and Audit Trail history.
     *
     * @param int $id Category primary key
     *
     * @return ResponseInterface
     */
    public function edit(int $id): ResponseInterface
    {
        $categoryData = $this->categoryModel->getDetailWithBookCount($id);
        if ($categoryData === null) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Category.record_not_found'),
            ], 404);
        }

        $user = function_exists('auth') ? auth()->user() : null;

        return $this->csrfJsonResponse([
            'success'      => true,
            'category'     => $categoryData,
            'activityLogs' => $this->categoryModel->getActivityHistory($id),
            'permissions'  => [
                'canBookAccess' => $user !== null ? $user->can('book.access') : false,
            ],
        ]);
    }

    /**
     * Validates and updates an existing category record.
     *
     * @param int $id Category primary key
     *
     * @return ResponseInterface
     */
    public function update(int $id): ResponseInterface
    {
        $category = $id > 0 ? $this->categoryModel->find($id) : null;
        if (! $category) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Category.record_not_found'),
            ], 404);
        }

        if ($this->categoryModel->hasConcurrencyConflict($category, $this->request->getPost('expected_updated_at'))) {
            return $this->csrfJsonResponse([
                'success'  => false,
                'conflict' => true,
                'message'  => lang('Category.concurrent_update_conflict'),
            ], 409);
        }

        $rawPost    = $this->request->getPost();
        $normalized = BiblioCategoryValidation::normalizeInput($rawPost);
        $rules      = BiblioCategoryValidation::rules($id);

        if (! $this->validateData($normalized, $rules)) {
            $errs = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errs),
                'errors'  => $errs,
            ], 422);
        }

        $data = $this->categoryModel->collectPostData($rawPost);
        if (! $this->categoryModel->updateRecord($id, $data)) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Category.update_error'),
            ], 500);
        }

        return $this->csrfJsonResponse([
            'success' => true,
            'message' => lang('Category.updated_success'),
        ]);
    }

    /**
     * Checks book dependencies and soft-deletes the category record.
     *
     * @param int $id Category primary key
     *
     * @return ResponseInterface
     */
    public function delete(int $id): ResponseInterface
    {
        $category = $id > 0 ? $this->categoryModel->find($id) : null;
        if (! $category) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Category.record_not_found'),
            ], 404);
        }

        $dependencies = $this->categoryModel->checkDependenciesBeforeDelete($id);
        if (! $dependencies['status']) {
            return $this->csrfJsonResponse([
                'success' => false,
                'blocked' => true,
                'message' => $dependencies['message'],
            ], 400);
        }

        if (! $this->categoryModel->deleteRecord($id)) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Category.delete_error'),
            ], 500);
        }

        return $this->csrfJsonResponse([
            'success' => true,
            'message' => lang('Category.deleted_success'),
        ]);
    }
}
