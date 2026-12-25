<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Libraries\BiblioCsvExporter;
use Modules\Biblio\Models\ActivityLogModel;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookImageModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\Biblio\Models\BiblioSingingDayModel;
use Modules\Biblio\Validation\BiblioBookValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioBookController (Gold Standard Standalone Relational Book Web / HTML Controller — Zero Traits)
 *
 * - Routes     : `app/Modules/Biblio/Config/Routes.php` (`/bibliobook/*`)
 * - Models     : `BiblioBookModel`, `BiblioAuthorModel`, `BiblioCategoryModel`, `BiblioSingingDayModel`, `BiblioBookImageModel`
 * - Libraries  : `BiblioBookService`, `BiblioCsvExporter`
 * - Validation : `app/Modules/Biblio/Validation/BiblioBookValidation.php`
 * - Views      : `app/Modules/Biblio/Views/bibliobook/{list,add,edit,show}/index.php` (+ `content.php`, `script.php`)
 * - Paired API : `app/Modules/Biblio/Controllers/Api/BiblioBookApiController.php`
 */
final class BiblioBookController extends WebBaseController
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
     * Base view folder name and session namespace prefix.
     *
     * @var string
     */
    protected string $viewFolder = 'bibliobook';

    /**
     * Active sub-view folder (`'list'` | `'add'` | `'edit'` | `'show'`).
     *
     * @var string
     */
    private string $subViewFolder = '';

    /**
     * Current 1-based pagination page index restored from session.
     *
     * @var int
     */
    private int $start = 1;

    /**
     * Initializes book, author, category, signing day, and gallery models after `WebBaseController::initController`.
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

        $dataOption  = session()->get($this->getSessionKey('option')) ?? [];
        $this->start = max(1, (int) ($dataOption['bookStart'] ?? 1));
    }

    /**
     * Filters the book list by author ID via clean segment URL (`/bibliobook/authorId/(:num)`).
     *
     * @param int $authorId Target author ID
     *
     * @return string
     */
    public function authorId(int $authorId): string
    {
        return $this->indexByRelationFilter('author_id', $authorId);
    }

    /**
     * Filters the book list by category ID via clean segment URL (`/bibliobook/categoryId/(:num)`).
     *
     * @param int $categoryId Target category ID
     *
     * @return string
     */
    public function categoryId(int $categoryId): string
    {
        return $this->indexByRelationFilter('category_id', $categoryId);
    }

    /**
     * Applies a foreign-key segment filter to session state and renders the first page of the book list.
     *
     * @param string $column Foreign-key column (`author_id` or `category_id`)
     * @param int    $id     Target foreign-key ID
     *
     * @return string
     */
    private function indexByRelationFilter(string $column, int $id): string
    {
        $sessionOption              = session()->get($this->getSessionKey('option')) ?? [];
        $sessionOption['bookStart'] = 1;
        session()->set([
            $this->getSessionKey('like')         => [],
            $this->getSessionKey('like') . 'Sql' => [],
            $this->getSessionKey('where')        => $id > 0 ? [$column => $id] : [],
            $this->getSessionKey('option')       => $sessionOption,
        ]);

        return $this->index(1, true);
    }

    /**
     * Renders the book list screen (HTML + Vue 3 Dual-Engine).
     *
     * @param int  $start                  Current 1-based page number
     * @param bool $preserveRelationFilter Whether called from `/bibliobook/authorId/(:num)` or `/bibliobook/categoryId/(:num)`
     *
     * @return string
     */
    public function index(int $start = 1, bool $preserveRelationFilter = false): string
    {
        $sessionOption = session()->get($this->getSessionKey('option')) ?? [];
        $currentEngine = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');
        $savedOrder = $sessionOption['bookOrder'] ?? null;
        $savedLimit = $sessionOption['bookLimit'] ?? null;
        $dataOption = [
            'bookOrder' => ActivityLogModel::sanitizeOrderClause(
                is_scalar($savedOrder) ? (string) $savedOrder : '',
                self::class,
                'biblio_books.name ASC',
                BiblioBookModel::SORTABLE_COLUMNS
            ),
            'bookLimit' => BiblioBookService::resolvePerPageLimit(is_scalar($savedLimit) ? (int) $savedLimit : null),
            'bookStart' => max(1, $start),
        ];

        if ($this->request->is('post')) {
            $postedLimit = $this->request->getPost('bookLimit');
            if (
                $postedLimit !== null
                && $this->request->getPost('name') === null
                && $this->request->getPost('isbn') === null
                && $this->request->getPost('category_id') === null
                && $this->request->getPost('author_id') === null
                && $this->request->getPost('is_active') === null
                && $this->request->getPost('search') === null
            ) {
                $dataLike                = session()->get($this->getSessionKey('like')) ?? [];
                $dataLikeSql             = session()->get($this->getSessionKey('like') . 'Sql') ?? [];
                $dataWhere               = session()->get($this->getSessionKey('where')) ?? [];
                $dataOption['bookLimit'] = BiblioBookService::resolvePerPageLimit(is_scalar($postedLimit) ? (int) $postedLimit : 0);
                $dataOption['bookStart'] = 1;
            } else {
                $criteria    = $this->bookModel->buildBookFilterCriteria($this->request->getPost());
                $dataLike    = $criteria['dataLike'];
                $dataLikeSql = $criteria['dataLikeSql'];
                $dataWhere   = $criteria['dataWhere'];

                if ($postedLimit !== null) {
                    $dataOption['bookLimit'] = BiblioBookService::resolvePerPageLimit(is_scalar($postedLimit) ? (int) $postedLimit : 0);
                }
                $dataOption['bookStart'] = 1;
            }
            session()->set([
                $this->getSessionKey('like')         => $dataLike,
                $this->getSessionKey('like') . 'Sql' => $dataLikeSql,
                $this->getSessionKey('where')        => $dataWhere,
                $this->getSessionKey('option')       => $dataOption,
            ]);
        } else {
            $dataLike    = session()->get($this->getSessionKey('like')) ?? [];
            $dataLikeSql = session()->get($this->getSessionKey('like') . 'Sql') ?? [];
            $dataWhere   = session()->get($this->getSessionKey('where')) ?? [];

            if (! $preserveRelationFilter && $currentEngine === 'vue') {
                // Rule 3: Start with a clean filter state on initial page load in Vue mode
                $dataLike                = [];
                $dataLikeSql             = [];
                $dataWhere               = [];
                $dataOption['bookStart'] = 1;
                session()->set([
                    $this->getSessionKey('like')         => $dataLike,
                    $this->getSessionKey('like') . 'Sql' => $dataLikeSql,
                    $this->getSessionKey('where')        => $dataWhere,
                ]);
            }

            session()->set([$this->getSessionKey('option') => $dataOption]);
        }

        $this->subViewFolder = 'list';
        $queryLimit          = (int) $dataOption['bookLimit'];
        $bookTotal           = $this->bookModel->countRecordsAllLike($dataLikeSql, $dataWhere);
        $clampedStart        = BiblioBookService::clampPage((int) $dataOption['bookStart'], $bookTotal, $queryLimit);
        if ($clampedStart !== $dataOption['bookStart']) {
            $dataOption['bookStart'] = $clampedStart;
            session()->set([$this->getSessionKey('option') => $dataOption]);
        }
        $queryOffset = ($dataOption['bookStart'] - 1) * $queryLimit;

        $books = $this->bookModel->getRecordsAllLike(
            $dataLikeSql,
            $dataWhere,
            $dataOption['bookOrder'],
            $queryLimit,
            $queryOffset
        );
        $bookRows = count($books);
        $pager    = null;
        if ($currentEngine !== 'vue') {
            $pagerSvc = service('pager');
            $pagerSvc->setPath('/' . $this->viewFolder);
            $pager = $pagerSvc->makeLinks((int) $dataOption['bookStart'], $queryLimit, $bookTotal, 'tailwind', 2);
        }

        $user      = function_exists('auth') ? auth()->user() : null;
        $canAction = $user !== null ? $user->can('book.action') : false;
        $canView   = $canAction || ($user !== null ? $user->can('book.view') : false);

        if (! $canView) {
            foreach ($books as $bookRow) {
                $bookRow->description = '';
                $bookRow->editor      = '';
            }
        }

        $vueBooks = $currentEngine === 'vue' ? $this->bookModel->formatBooksForClient($books) : [];
        if (! $canView && $vueBooks !== []) {
            foreach ($vueBooks as &$vRow) {
                unset($vRow['description'], $vRow['editor']);
            }
            unset($vRow);
        }

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
            'books'         => $books,
            'vueBooks'      => $vueBooks,
            'vueCategories' => $currentEngine === 'vue' ? $this->categoryModel->getDropdownOptions() : [],
            'vueAuthors'    => $currentEngine === 'vue' ? $this->authorModel->getDropdownOptions() : [],
            'dataoption'    => (object) ($dataOption + ['bookRows' => $bookRows, 'bookTotal' => $bookTotal]),
            'datalike'      => (object) $dataLike,
            'datawhere'     => (object) $dataWhere,
            'category'      => $currentEngine === 'vue' ? [] : $this->categoryModel->getAllOrdered(),
            'author'        => $currentEngine === 'vue' ? [] : $this->authorModel->getAllOrdered(),
            'pager'         => $pager,
            'canView'       => $canView,
            'canAction'     => $canAction,
        ]);
    }

    /**
     * Resets all search, filter, and sort criteria in the session and redirects to the book list.
     *
     * @return ResponseInterface
     */
    public function reset(): ResponseInterface
    {
        $session = session();
        $session->remove($this->getSessionKey('like'));
        $session->remove($this->getSessionKey('like') . 'Sql');
        $session->remove($this->getSessionKey('where'));
        $session->remove($this->getSessionKey('option'));

        return redirect()->to($this->viewFolder);
    }

    /**
     * Renders the create book form.
     *
     * @return string
     */
    public function add(): string
    {
        $this->subViewFolder = 'add';
        $currentEngine       = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');
        $user                = function_exists('auth') ? auth()->user() : null;
        $canCreateAuthor     = $user !== null ? $user->can('author.action') : false;
        $canCreateCategory   = $user !== null ? $user->can('category.action') : false;

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'        => $this->viewFolder,
            'subViewFolder'     => $this->subViewFolder,
            'category'          => $currentEngine === 'vue' ? [] : $this->categoryModel->getAllOrdered(),
            'authors'           => $currentEngine === 'vue' ? [] : $this->authorModel->getAllOrdered(),
            'vueCategories'     => $currentEngine === 'vue' ? $this->categoryModel->getDropdownOptions() : [],
            'vueAuthors'        => $currentEngine === 'vue' ? $this->authorModel->getDropdownOptions() : [],
            'canCreateAuthor'   => $canCreateAuthor,
            'canCreateCategory' => $canCreateCategory,
        ]);
    }

    /**
     * Validates and saves a new book submitted from the HTML form along with its cover image, gallery images, and signing days.
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $rawPost    = $this->request->getPost();
        $normalized = BiblioBookValidation::normalizeInput($rawPost);
        $coverFile  = $this->request->getFile('image');
        $hasImage   = $coverFile !== null && $coverFile->getError() !== UPLOAD_ERR_NO_FILE;

        $addUrl = site_url($this->viewFolder . '/add');

        if (! $this->validateData($normalized, BiblioBookValidation::rules(null, $hasImage))) {
            $errs = $this->validator->getErrors();

            return redirect()->to($addUrl)->withInput()->with('error', implode(' ', $errs))->with('errors', $errs);
        }

        $galleryFiles = $this->request->getFileMultiple('gallery_images');
        $galleryError = BiblioBookService::validateGalleryUploadErrors($galleryFiles);
        if ($galleryError !== null) {
            return redirect()->to($addUrl)->withInput()->with('error', $galleryError)->with('errors', ['gallery_images' => $galleryError]);
        }

        $singing = $this->biblioSingingDayModel->parseSingingDays($this->request->getPost('singing_days'));
        if ($singing['error'] !== null) {
            return redirect()->to($addUrl)->withInput()->with('error', $singing['error'])->with('errors', ['singing_days' => $singing['error']]);
        }

        $data   = BiblioBookService::collectPostData($rawPost);
        $result = BiblioBookService::createBookWithRelations(
            $this->bookModel,
            $data,
            $coverFile,
            $galleryFiles,
            $singing['ranges']
        );

        if (! $result['success']) {
            return redirect()->to($addUrl)->withInput()->with('error', $result['message']);
        }

        return redirect()->to($this->viewFolder . '/' . $this->start)->with('success', $result['message']);
    }

    /**
     * Renders the book detail view including gallery images, signing days, and Audit Trail history.
     *
     * @param int $id Book ID
     *
     * @return string|ResponseInterface
     */
    public function show(int $id): string|ResponseInterface
    {
        $this->subViewFolder = 'show';
        $book                = $id > 0 ? $this->bookModel->getBookShow($id) : null;
        if (! isset($book->id)) {
            return redirect()->to($this->viewFolder . '/' . $this->start)->with('error', lang('Book.record_not_found'));
        }

        $currentEngine    = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');
        $galleryImages    = $this->biblioBookImageModel->getFormattedImagesByBookId($id);
        $activityLogs     = $this->bookModel->getActivityHistory($id);
        $singingDays      = $this->biblioSingingDayModel->getByBookId($id);
        $singingDayRanges = $currentEngine === 'vue'
            ? []
            : array_values(array_filter(array_column($this->biblioSingingDayModel->getFormattedByBookId($id, $singingDays), 'range')));

        $user      = function_exists('auth') ? auth()->user() : null;
        $canAction = $user !== null ? $user->can('book.action') : false;

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'       => $this->viewFolder,
            'subViewFolder'    => $this->subViewFolder,
            'book'             => $book,
            'vueBook'          => $currentEngine === 'vue'
                ? $this->bookModel->formatBookDetailForClient($book, $galleryImages, $activityLogs, $singingDays)
                : null,
            'singingDayRanges' => $singingDayRanges,
            'galleryImages'    => $galleryImages,
            'activityLogs'     => $activityLogs,
            'canAction'        => $canAction,
        ]);
    }

    /**
     * Renders the book edit form with existing cover, gallery images, signing days, and Audit Trail history.
     *
     * @param int $id Book ID
     *
     * @return string|ResponseInterface
     */
    public function edit(int $id): string|ResponseInterface
    {
        $this->subViewFolder = 'edit';
        $book                = $id > 0 ? $this->bookModel->getBookShow($id) : null;
        if (! isset($book->id)) {
            return redirect()->to($this->viewFolder . '/' . $this->start)->with('error', lang('Book.record_not_found'));
        }

        $currentEngine    = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');
        $galleryImages    = $this->biblioBookImageModel->getFormattedImagesByBookId($id);
        $activityLogs     = $this->bookModel->getActivityHistory($id);
        $singingDays      = $this->biblioSingingDayModel->getByBookId($id);
        $singingDayRanges = $currentEngine === 'vue'
            ? []
            : array_values(array_filter(array_column($this->biblioSingingDayModel->getFormattedByBookId($id, $singingDays), 'range')));

        $user              = function_exists('auth') ? auth()->user() : null;
        $canCreateAuthor   = $user !== null ? $user->can('author.action') : false;
        $canCreateCategory = $user !== null ? $user->can('category.action') : false;

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'        => $this->viewFolder,
            'subViewFolder'     => $this->subViewFolder,
            'book'              => $book,
            'vueBook'           => $currentEngine === 'vue'
                ? $this->bookModel->formatBookDetailForClient($book, $galleryImages, $activityLogs, $singingDays)
                : null,
            'category'          => $currentEngine === 'vue' ? [] : $this->categoryModel->getAllOrdered(),
            'authors'           => $currentEngine === 'vue' ? [] : $this->authorModel->getAllOrdered(),
            'vueCategories'     => $currentEngine === 'vue' ? $this->categoryModel->getDropdownOptions() : [],
            'vueAuthors'        => $currentEngine === 'vue' ? $this->authorModel->getDropdownOptions() : [],
            'singingDayRanges'  => $singingDayRanges,
            'galleryImages'     => $galleryImages,
            'activityLogs'      => $activityLogs,
            'canCreateAuthor'   => $canCreateAuthor,
            'canCreateCategory' => $canCreateCategory,
        ]);
    }

    /**
     * Validates and updates an existing book record from the HTML form.
     *
     * @param int $id Book ID
     *
     * @return ResponseInterface
     */
    public function update(int $id): ResponseInterface
    {
        $existing = $id > 0 ? $this->bookModel->find($id) : null;
        if (! $existing) {
            return redirect()->to($this->viewFolder . '/' . $this->start)->with('error', lang('Book.record_not_found'));
        }

        $editUrl = site_url($this->viewFolder . '/edit/' . $id);

        if (BiblioBookService::hasConcurrencyConflict($existing->updated_at ?? null, $this->request->getPost('expected_updated_at'))) {
            return redirect()->to($editUrl)->withInput()->with('error', lang('Book.concurrent_update_conflict'));
        }

        $rawPost    = $this->request->getPost();
        $normalized = BiblioBookValidation::normalizeInput($rawPost);
        $coverFile  = $this->request->getFile('image');
        $hasImage   = $coverFile !== null && $coverFile->getError() !== UPLOAD_ERR_NO_FILE;

        if (! $this->validateData($normalized, BiblioBookValidation::rules($id, $hasImage))) {
            $errs = $this->validator->getErrors();

            return redirect()->to($editUrl)->withInput()->with('error', implode(' ', $errs))->with('errors', $errs);
        }

        $galleryFiles = $this->request->getFileMultiple('gallery_images');
        $galleryError = BiblioBookService::validateGalleryUploadErrors($galleryFiles);
        if ($galleryError !== null) {
            return redirect()->to($editUrl)->withInput()->with('error', $galleryError)->with('errors', ['gallery_images' => $galleryError]);
        }

        $singing = $this->biblioSingingDayModel->parseSingingDays($this->request->getPost('singing_days'));
        if ($singing['error'] !== null) {
            return redirect()->to($editUrl)->withInput()->with('error', $singing['error'])->with('errors', ['singing_days' => $singing['error']]);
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

        if (! $result['success']) {
            return redirect()->to($editUrl)->withInput()->with('error', $result['message']);
        }

        return redirect()->to($this->viewFolder . '/' . $this->start)->with('success', $result['message']);
    }

    /**
     * Executes a bulk action (activate, deactivate, or soft-delete) on selected books from the HTML list.
     *
     * @return ResponseInterface
     */
    public function updateall(): ResponseInterface
    {
        $result   = BiblioBookService::executeBulkActionFromPost($this->bookModel, $this->request->getPost());
        $flashKey = $result['success'] ? 'success' : 'error';

        return redirect()
            ->to($this->viewFolder . '/' . $this->start)
            ->with($flashKey, $result['message']);
    }

    /**
     * Soft-deletes a book record and redirects back to the list.
     *
     * @param int $id Book ID
     *
     * @return ResponseInterface
     */
    public function delete(int $id): ResponseInterface
    {
        $book = $id > 0 ? $this->bookModel->find($id) : null;
        if (! $book) {
            return redirect()->to($this->viewFolder . '/' . $this->start)->with('error', lang('Book.record_not_found'));
        }

        if (! $this->bookModel->deleteRecord($id)) {
            return redirect()->to($this->viewFolder . '/' . $this->start)->with('error', lang('Book.delete_error'));
        }

        return redirect()->to($this->viewFolder . '/' . $this->start)->with('success', lang('Book.deleted_success'));
    }

    /**
     * Toggles a book's active/inactive status via AJAX (single unified endpoint shared by HTML + Alpine.js and Vue 3 (MPA)).
     *
     * `POST /bibliobook/active/{id}` body: `is_active` = 1|0|true|false
     * Response: `{ success, message, is_active, updated_at }`
     *
     * @param int $id Book ID
     *
     * @return ResponseInterface
     */
    public function active(int $id): ResponseInterface
    {
        $book = $id > 0 ? $this->bookModel->find($id) : null;
        if (! $book) {
            return $this->csrfJsonResponse(['success' => false, 'message' => lang('Book.record_not_found')], 404);
        }

        $rawActive = $this->request->getPost('is_active') ?? $this->request->getPost('active');
        $active    = is_scalar($rawActive) && in_array((string) $rawActive, ['1', 'true'], true) ? 1 : 0;
        if ($this->bookModel->updateActiveStatus($id, $active)) {
            $updated = $this->bookModel->find($id);

            return $this->csrfJsonResponse([
                'success'    => true,
                'message'    => lang('Book.status_update_success'),
                'is_active'  => (bool) $active,
                'updated_at' => (string) ($updated->updated_at ?? ''),
            ]);
        }

        return $this->csrfJsonResponse(['success' => false, 'message' => lang('Book.status_update_error')], 500);
    }

    /**
     * Exports books matching current active session filters and sort order to CSV.
     *
     * @return ResponseInterface
     */
    public function export(): ResponseInterface
    {
        $dataLikeSql   = session()->get($this->getSessionKey('like') . 'Sql') ?? [];
        $dataWhere     = session()->get($this->getSessionKey('where')) ?? [];
        $sessionOption = session()->get($this->getSessionKey('option')) ?? [];
        $order         = ActivityLogModel::sanitizeOrderClause(
            is_scalar($sessionOption['bookOrder'] ?? null) ? (string) $sessionOption['bookOrder'] : '',
            self::class,
            'biblio_books.name ASC',
            BiblioBookModel::SORTABLE_COLUMNS
        );
        $user           = function_exists('auth') ? auth()->user() : null;
        $canViewDetails = $user !== null && ($user->can('book.action') || $user->can('book.view'));

        return BiblioCsvExporter::exportBooks($this->response, $this->bookModel, $dataLikeSql, $dataWhere, $order, $canViewDetails);
    }
}
