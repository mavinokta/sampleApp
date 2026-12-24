<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers\Api;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookImageModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\Biblio\Models\BiblioSingingDayModel;
use Modules\Biblio\Validation\BiblioBookValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioBookApiController (Gold Standard Standalone Book JSON API Controller — Zero Traits)
 *
 * - Routes     : `app/Modules/Biblio/Config/Routes.php` (`/bibliobook/api/*`)
 * - Models     : `BiblioBookModel`, `BiblioAuthorModel`, `BiblioCategoryModel`, `BiblioSingingDayModel`, `BiblioBookImageModel`
 * - Library    : `BiblioBookService`
 * - Validation : `app/Modules/Biblio/Validation/BiblioBookValidation.php`
 * - Consumers  : `Frontend/views/{BiblioBookList,BiblioBookAdd,BiblioBookEdit,BiblioBookShow}.vue` & `Frontend/utils/biblioHelpers.js`
 */
final class BiblioBookApiController extends WebBaseController
{
    /**
     * Book model instance.
     *
     * @var BiblioBookModel
     */
    private BiblioBookModel $bookModel;

    /**
     * Author model instance.
     *
     * @var BiblioAuthorModel
     */
    private BiblioAuthorModel $authorModel;

    /**
     * Category model instance.
     *
     * @var BiblioCategoryModel
     */
    private BiblioCategoryModel $categoryModel;

    /**
     * Book signing days (1-N child table) model instance.
     *
     * @var BiblioSingingDayModel
     */
    private BiblioSingingDayModel $biblioSingingDayModel;

    /**
     * Book gallery images (1-N child table) model instance.
     *
     * @var BiblioBookImageModel
     */
    private BiblioBookImageModel $biblioBookImageModel;

    /**
     * Session namespace prefix (`'bibliobook'`), read by `WebBaseController::getSessionKey()`
     * so JSON API list requests synchronize filter state with `BiblioBookController`.
     *
     * @var string
     */
    protected string $viewFolder = 'bibliobook';

    /**
     * Initializes models used by the book API controller after `WebBaseController::initController`.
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

        $this->bookModel             = new BiblioBookModel();
        $this->authorModel           = new BiblioAuthorModel();
        $this->categoryModel         = new BiblioCategoryModel();
        $this->biblioSingingDayModel = new BiblioSingingDayModel();
        $this->biblioBookImageModel  = new BiblioBookImageModel();
    }

    /**
     * Returns a fresh CSRF token pair for Biblio Vue/AJAX clients (`GET /bibliobook/csrf`).
     *
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        return $this->csrfJsonResponse(['success' => true]);
    }

    /**
     * Returns the paginated, filtered, and sorted book list as JSON.
     *
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $criteria    = $this->bookModel->buildBookFilterCriteria($this->request->getPost());
        $dataLikeSql = $criteria['dataLikeSql'];
        $dataWhere   = $criteria['dataWhere'];

        $rawLimit  = $this->request->getPost('limit');
        $rawPage   = $this->request->getPost('page');
        $rawField  = $this->request->getPost('sortField');
        $rawOrder  = $this->request->getPost('sortOrder');

        $limit        = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 0);
        $totalRecords = $this->bookModel->countRecordsAllLike($dataLikeSql, $dataWhere);
        $page         = BiblioBookService::clampPage(max(1, is_scalar($rawPage) ? (int) $rawPage : 1), $totalRecords, $limit);
        $offset       = ($page - 1) * $limit;
        $order        = $this->bookModel->resolveSortOrder(
            is_scalar($rawField) && (string) $rawField !== '' ? (string) $rawField : 'name',
            is_scalar($rawOrder) && (string) $rawOrder !== '' ? (string) $rawOrder : 'ASC'
        );

        session()->set([
            $this->getSessionKey('like')         => $criteria['dataLike'],
            $this->getSessionKey('like') . 'Sql' => $dataLikeSql,
            $this->getSessionKey('where')        => $dataWhere,
            $this->getSessionKey('option')       => [
                'bookOrder' => $order,
                'bookLimit' => $limit,
                'bookStart' => $page,
            ],
        ]);

        $books     = $this->bookModel->getRecordsAllLike($dataLikeSql, $dataWhere, $order, $limit, $offset);
        $booksData = $this->bookModel->formatBooksForClient($books);
        $user      = function_exists('auth') ? auth()->user() : null;
        $canAction = $user !== null ? $user->can('book.action') : false;
        $canView   = $canAction || ($user !== null ? $user->can('book.view') : false);

        if (! $canView) {
            foreach ($booksData as &$row) {
                unset($row['description'], $row['editor']);
            }
            unset($row);
        }

        return $this->csrfJsonResponse([
            'success'      => true,
            'books'        => $booksData,
            'totalRecords' => $totalRecords,
            'page'         => $page,
            'permissions'  => [
                'canView'   => $canView,
                'canAction' => $canAction,
            ],
        ]);
    }

    /**
     * Returns initial dropdown options (Authors and Categories) and quick-create permissions for book forms.
     *
     * @return ResponseInterface
     */
    public function addData(): ResponseInterface
    {
        $user = function_exists('auth') ? auth()->user() : null;

        return $this->csrfJsonResponse([
            'success'     => true,
            'categories'  => $this->categoryModel->getDropdownOptions(),
            'authors'     => $this->authorModel->getDropdownOptions(),
            'permissions' => [
                'canCreateAuthor'   => $user !== null ? $user->can('author.action') : false,
                'canCreateCategory' => $user !== null ? $user->can('category.action') : false,
            ],
        ]);
    }

    /**
     * Validates and saves a new book record along with its cover image, gallery images, and signing days.
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $rawPost    = $this->request->getPost();
        $normalized = BiblioBookValidation::normalizeInput($rawPost);
        $coverFile  = $this->request->getFile('image');
        $hasImage   = $coverFile !== null && $coverFile->getError() !== UPLOAD_ERR_NO_FILE;

        if (! $this->validateData($normalized, BiblioBookValidation::rules(null, $hasImage))) {
            $errs = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errs),
                'errors'  => $errs,
            ], 422);
        }

        $galleryFiles = $this->request->getFileMultiple('gallery_images');
        $galleryError = BiblioBookService::validateGalleryUploadErrors($galleryFiles);
        if ($galleryError !== null) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => $galleryError,
                'errors'  => ['gallery_images' => $galleryError],
            ], 422);
        }

        $singing = $this->biblioSingingDayModel->parseSingingDays($this->request->getPost('singing_days'));
        if ($singing['error'] !== null) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => $singing['error'],
                'errors'  => ['singing_days' => $singing['error']],
            ], 422);
        }

        $data   = BiblioBookService::collectPostData($rawPost);
        $result = BiblioBookService::createBookWithRelations(
            $this->bookModel,
            $data,
            $coverFile,
            $galleryFiles,
            $singing['ranges']
        );

        $code = (int) ($result['code'] ?? 200);
        unset($result['code']);

        return $this->csrfJsonResponse($result, $code);
    }

    /**
     * Returns single book details (including gallery, signing days, and activity logs).
     *
     * @param int $id Book ID
     *
     * @return ResponseInterface
     */
    public function show(int $id): ResponseInterface
    {
        $book = $id > 0 ? $this->bookModel->getBookShow($id) : null;
        if (! $book) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Book.record_not_found'),
            ], 404);
        }

        $user = function_exists('auth') ? auth()->user() : null;

        return $this->csrfJsonResponse([
            'success'     => true,
            'book'        => $this->bookModel->formatBookDetailForClient($book),
            'permissions' => [
                'canAction'         => $user !== null ? $user->can('book.action') : false,
                'canCreateAuthor'   => $user !== null ? $user->can('author.action') : false,
                'canCreateCategory' => $user !== null ? $user->can('category.action') : false,
            ],
        ]);
    }

    /**
     * Returns single book details for the edit form.
     *
     * @param int $id Book ID
     *
     * @return ResponseInterface
     */
    public function edit(int $id): ResponseInterface
    {
        return $this->show($id);
    }

    /**
     * Validates and updates an existing book (with optimistic concurrency check via `expected_updated_at`).
     *
     * @param int $id Book ID
     *
     * @return ResponseInterface
     */
    public function update(int $id): ResponseInterface
    {
        $existing = $id > 0 ? $this->bookModel->find($id) : null;
        if (! $existing) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Book.record_not_found'),
            ], 404);
        }

        if (BiblioBookService::hasConcurrencyConflict($existing->updated_at ?? null, $this->request->getPost('expected_updated_at'))) {
            return $this->csrfJsonResponse([
                'success'  => false,
                'conflict' => true,
                'message'  => lang('Book.concurrent_update_conflict'),
            ], 409);
        }

        $rawPost    = $this->request->getPost();
        $normalized = BiblioBookValidation::normalizeInput($rawPost);
        $coverFile  = $this->request->getFile('image');
        $hasImage   = $coverFile !== null && $coverFile->getError() !== UPLOAD_ERR_NO_FILE;

        if (! $this->validateData($normalized, BiblioBookValidation::rules($id, $hasImage))) {
            $errs = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errs),
                'errors'  => $errs,
            ], 422);
        }

        $galleryFiles = $this->request->getFileMultiple('gallery_images');
        $galleryError = BiblioBookService::validateGalleryUploadErrors($galleryFiles);
        if ($galleryError !== null) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => $galleryError,
                'errors'  => ['gallery_images' => $galleryError],
            ], 422);
        }

        $singing = $this->biblioSingingDayModel->parseSingingDays($this->request->getPost('singing_days'));
        if ($singing['error'] !== null) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => $singing['error'],
                'errors'  => ['singing_days' => $singing['error']],
            ], 422);
        }

        $data        = BiblioBookService::collectPostData($rawPost);
        $rawRemove   = $this->request->getPost('remove_image');
        $removeImage = is_scalar($rawRemove) && (string) $rawRemove === '1';
        $result      = BiblioBookService::updateBookWithRelations(
            $this->bookModel,
            $id,
            $existing,
            $data,
            $coverFile,
            $removeImage,
            $galleryFiles,
            $singing['ranges']
        );

        $code = (int) ($result['code'] ?? 200);
        unset($result['code']);

        return $this->csrfJsonResponse($result, $code);
    }

    /**
     * Moves a book to the trash bin (Soft-Delete).
     *
     * @param int $id Book ID
     *
     * @return ResponseInterface
     */
    public function delete(int $id): ResponseInterface
    {
        $book = $id > 0 ? $this->bookModel->find($id) : null;
        if (! $book) {
            return $this->csrfJsonResponse(['success' => false, 'message' => lang('Book.record_not_found')], 404);
        }

        if (! $this->bookModel->deleteRecord($id)) {
            return $this->csrfJsonResponse(['success' => false, 'message' => lang('Book.delete_error')], 500);
        }

        return $this->csrfJsonResponse([
            'success' => true,
            'message' => lang('Book.deleted_success'),
        ]);
    }

    // NOTE: Active/passive toggling uses a single endpoint -> `POST /bibliobook/active/{id}`
    // (`BiblioBookController::active`, shared by HTML + Vue; AGENTS.md Rule #9).

    /**
     * Performs bulk update or bulk soft-delete on selected books.
     *
     * @return ResponseInterface
     */
    public function updateAll(): ResponseInterface
    {
        $result = BiblioBookService::executeBulkActionFromPost($this->bookModel, $this->request->getPost());

        return $this->csrfJsonResponse([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['code']);
    }

    /**
     * Deletes a single gallery image inside a transaction and removes the file from disk if unused elsewhere.
     *
     * @param int $imageId Gallery image ID
     *
     * @return ResponseInterface
     */
    public function deleteGalleryImage(int $imageId): ResponseInterface
    {
        $result = $this->biblioBookImageModel->deleteGalleryImage($imageId, $this->bookModel);
        $code   = $result['code'];
        unset($result['code']);

        return $this->csrfJsonResponse($result, $code);
    }

    /**
     * Promotes a gallery image to main cover image (swapping the previous cover into the gallery) in a single transaction.
     *
     * @param int $imageId Gallery image ID
     *
     * @return ResponseInterface
     */
    public function setCoverFromGallery(int $imageId): ResponseInterface
    {
        $result = $this->biblioBookImageModel->promoteToBookCover($imageId, $this->bookModel);
        $code   = $result['code'];
        unset($result['code']);

        return $this->csrfJsonResponse($result, $code);
    }

    /**
     * Moves a gallery image one position left (`prev`) or right (`next`) within a single transaction.
     *
     * @param int $imageId Gallery image ID
     *
     * @return ResponseInterface
     */
    public function reorderGalleryImage(int $imageId): ResponseInterface
    {
        $rawDir    = $this->request->getPost('direction');
        $direction = is_scalar($rawDir) ? strtolower(trim((string) $rawDir)) : '';
        if (! $this->validateData(['direction' => $direction], BiblioBookValidation::reorderGalleryRules())) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Book.update_error'),
            ], 422);
        }

        $result = $this->biblioBookImageModel->reorderImage($imageId, $direction, $this->bookModel);
        $code   = $result['code'];
        unset($result['code']);

        return $this->csrfJsonResponse($result, $code);
    }
}
