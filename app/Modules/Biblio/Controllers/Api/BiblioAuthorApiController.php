<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers\Api;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Validation\BiblioAuthorValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioAuthorApiController (Standalone JSON API Controller for Authors — Zero Traits)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Routes (`app/Modules/Biblio/Config/Routes.php` -> `/biblioauthor/api/*`) dispatch directly to this controller.
 * - Client-Side Consumers: `Frontend/views/{BiblioAuthorList,BiblioAuthorAdd,BiblioAuthorEdit}.vue`,
 *   quick-create modals in `Frontend/views/{BiblioBookAdd,BiblioBookEdit}.vue` (`Frontend/utils/biblioHelpers.js`),
 *   and `Views/bibliobook/{add,edit}/script.php`.
 * -----------------------------------------------------------------------------
 */
final class BiblioAuthorApiController extends WebBaseController
{
    /**
     * Author model instance.
     *
     * @var BiblioAuthorModel
     */
    private BiblioAuthorModel $authorModel;

    /**
     * Session namespace prefix (`'biblioauthor'`), read by `WebBaseController::getSessionKey()`
     * so JSON API list requests synchronize filter state with `BiblioAuthorController`.
     *
     * @var string
     */
    protected string $viewFolder = 'biblioauthor';

    /**
     * Initializes the author model after `WebBaseController::initController`.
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

        $this->authorModel = new BiblioAuthorModel();
    }

    /**
     * Returns the paginated, filtered, and sorted author list as JSON.
     *
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $criteria  = $this->authorModel->buildAuthorFilterCriteria($this->request->getPost());
        $dataLike  = $criteria['dataLike'];
        $dataWhere = $criteria['dataWhere'];

        $rawLimit  = $this->request->getPost('limit');
        $rawPage   = $this->request->getPost('page');
        $rawField  = $this->request->getPost('sortField');
        $rawOrder  = $this->request->getPost('sortOrder');

        $limit        = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0);
        $totalRecords = $this->authorModel->countRecordsAllLike($dataLike, $dataWhere);
        $page         = BiblioBookService::clampPage(max(1, is_scalar($rawPage) ? (int) $rawPage : 1), $totalRecords, $limit);
        $offset       = ($page - 1) * $limit;
        $order        = $this->authorModel->resolveSortOrder(
            is_scalar($rawField) && (string) $rawField !== '' ? (string) $rawField : 'name',
            is_scalar($rawOrder) && (string) $rawOrder !== '' ? (string) $rawOrder : 'ASC'
        );

        session()->set([
            $this->getSessionKey('like')   => $dataLike,
            $this->getSessionKey('where')  => $dataWhere,
            $this->getSessionKey('option') => [
                'authorOrder' => $order,
                'authorLimit' => $limit,
                'authorStart' => $page,
            ],
        ]);

        $records   = $this->authorModel->getRecordsAllLike($dataLike, $dataWhere, $order, $limit, $offset);
        $user      = function_exists('auth') ? auth()->user() : null;
        $canAction = $user !== null ? $user->can('author.action') : false;
        $canView   = $canAction || ($user !== null ? $user->can('author.view') : false);

        if (! $canView) {
            foreach ($records as $rec) {
                $rec->biography = '';
            }
        }

        return $this->csrfJsonResponse([
            'success'      => true,
            'authors'      => $records,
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
     * Creates a new author record (used by Vue Add view and the Quick Create modal on the Book form).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $rawPost    = $this->request->getPost();
        $normalized = BiblioAuthorValidation::normalizeInput($rawPost);
        $rules      = BiblioAuthorValidation::rules();

        if (! $this->validateData($normalized, $rules)) {
            $errs = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errs),
                'errors'  => $errs,
            ], 422);
        }

        $data = $this->authorModel->collectPostData($rawPost);
        if (! $this->authorModel->saveRecord($data)) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Author.create_error'),
            ], 500);
        }

        $newId = (int) $this->authorModel->getInsertID();

        return $this->csrfJsonResponse([
            'success' => true,
            'message' => lang('Author.created_success'),
            'author'  => [
                'id'   => $newId,
                'name' => $data['name'],
            ],
        ]);
    }

    /**
     * Returns a single author record payload along with its active book count and Audit Trail history.
     *
     * @param int $id Author primary key
     *
     * @return ResponseInterface
     */
    public function edit(int $id): ResponseInterface
    {
        $authorData = $this->authorModel->getDetailWithBookCount($id);
        if ($authorData === null) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Author.record_not_found'),
            ], 404);
        }

        $user = function_exists('auth') ? auth()->user() : null;

        return $this->csrfJsonResponse([
            'success'      => true,
            'author'       => $authorData,
            'activityLogs' => $this->authorModel->getActivityHistory($id),
            'permissions'  => [
                'canBookAccess' => $user !== null ? $user->can('book.access') : false,
            ],
        ]);
    }

    /**
     * Validates and updates an existing author record.
     *
     * @param int $id Author primary key
     *
     * @return ResponseInterface
     */
    public function update(int $id): ResponseInterface
    {
        $author = $id > 0 ? $this->authorModel->find($id) : null;
        if (! $author) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Author.record_not_found'),
            ], 404);
        }

        if ($this->authorModel->hasConcurrencyConflict($author, $this->request->getPost('expected_updated_at'))) {
            return $this->csrfJsonResponse([
                'success'  => false,
                'conflict' => true,
                'message'  => lang('Author.concurrent_update_conflict'),
            ], 409);
        }

        $rawPost    = $this->request->getPost();
        $normalized = BiblioAuthorValidation::normalizeInput($rawPost);
        $rules      = BiblioAuthorValidation::rules($id);

        if (! $this->validateData($normalized, $rules)) {
            $errs = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errs),
                'errors'  => $errs,
            ], 422);
        }

        $data = $this->authorModel->collectPostData($rawPost);
        if (! $this->authorModel->updateRecord($id, $data)) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Author.update_error'),
            ], 500);
        }

        return $this->csrfJsonResponse([
            'success' => true,
            'message' => lang('Author.updated_success'),
        ]);
    }

    /**
     * Checks book dependencies and soft-deletes the author record.
     *
     * @param int $id Author primary key
     *
     * @return ResponseInterface
     */
    public function delete(int $id): ResponseInterface
    {
        $author = $id > 0 ? $this->authorModel->find($id) : null;
        if (! $author) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Author.record_not_found'),
            ], 404);
        }

        $dependencies = $this->authorModel->checkDependenciesBeforeDelete($id);
        if (! $dependencies['status']) {
            return $this->csrfJsonResponse([
                'success' => false,
                'blocked' => true,
                'message' => $dependencies['message'],
            ], 400);
        }

        if (! $this->authorModel->deleteRecord($id)) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Author.delete_error'),
            ], 500);
        }

        return $this->csrfJsonResponse([
            'success' => true,
            'message' => lang('Author.deleted_success'),
        ]);
    }
}
