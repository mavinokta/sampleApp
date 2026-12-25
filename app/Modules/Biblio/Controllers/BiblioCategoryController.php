<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Libraries\BiblioCsvExporter;
use Modules\Biblio\Models\ActivityLogModel;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\Biblio\Validation\BiblioCategoryValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioCategoryController (Standalone Web / HTML + Dual-Engine Controller for Categories — Zero Traits)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Routes (`app/Modules/Biblio/Config/Routes.php` -> `/bibliocategory/*`) dispatch directly to this controller.
 * - Model: `app/Modules/Biblio/Models/BiblioCategoryModel.php`
 * - Libraries: `BiblioBookService`, `BiblioCsvExporter`
 * - Validation: `app/Modules/Biblio/Validation/BiblioCategoryValidation.php`
 * - Views: `app/Modules/Biblio/Views/bibliocategory/{list,add,edit}/index.php`
 * - Paired JSON API Controller: `app/Modules/Biblio/Controllers/Api/BiblioCategoryApiController.php`
 * -----------------------------------------------------------------------------
 */
final class BiblioCategoryController extends WebBaseController
{
    /**
     * Category model instance.
     *
     * @var BiblioCategoryModel
     */
    private BiblioCategoryModel $categoryModel;

    /**
     * Base view folder name and session namespace prefix.
     *
     * @var string
     */
    protected string $viewFolder = 'bibliocategory';

    /**
     * Active sub-view folder (`'list'` | `'add'` | `'edit'`).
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
     * Initializes the category model and restores the active pagination start index after `WebBaseController::initController`.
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
        $dataOption          = session()->get($this->getSessionKey('option')) ?? [];
        $this->start         = max(1, (int) ($dataOption['categoryStart'] ?? 1));
    }

    /**
     * Renders the category list screen (HTML + Vue 3 Dual-Engine).
     *
     * @param int $start Current pagination page number
     *
     * @return string
     */
    public function index(int $start = 1): string
    {
        $sessionOption = session()->get($this->getSessionKey('option')) ?? [];
        $currentEngine = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');
        $savedOrder = $sessionOption['categoryOrder'] ?? null;
        $savedLimit = $sessionOption['categoryLimit'] ?? null;
        $dataOption = [
            'categoryOrder' => ActivityLogModel::sanitizeOrderClause(
                is_scalar($savedOrder) ? (string) $savedOrder : '',
                self::class,
                'name ASC',
                BiblioCategoryModel::SORTABLE_COLUMNS
            ),
            'categoryLimit' => BiblioBookService::resolvePerPageLimit(is_scalar($savedLimit) ? (int) $savedLimit : null),
            'categoryStart' => max(1, $start),
        ];

        if ($this->request->is('post')) {
            $postedLimit = $this->request->getPost('categoryLimit');
            if (
                $postedLimit !== null
                && $this->request->getPost('name') === null
                && $this->request->getPost('description') === null
                && $this->request->getPost('search') === null
            ) {
                $dataLike                    = session()->get($this->getSessionKey('like')) ?? [];
                $dataWhere                   = session()->get($this->getSessionKey('where')) ?? [];
                $dataOption['categoryLimit'] = BiblioBookService::resolvePerPageLimit(is_scalar($postedLimit) ? (int) $postedLimit : 0);
                $dataOption['categoryStart'] = 1;
            } else {
                $criteria  = $this->categoryModel->buildCategoryFilterCriteria($this->request->getPost());
                $dataLike  = $criteria['dataLike'];
                $dataWhere = $criteria['dataWhere'];

                if ($postedLimit !== null) {
                    $dataOption['categoryLimit'] = BiblioBookService::resolvePerPageLimit(is_scalar($postedLimit) ? (int) $postedLimit : 0);
                }
                $dataOption['categoryStart'] = 1;
            }
            session()->set([
                $this->getSessionKey('like')   => $dataLike,
                $this->getSessionKey('where')  => $dataWhere,
                $this->getSessionKey('option') => $dataOption,
            ]);
        } else {
            $dataLike  = session()->get($this->getSessionKey('like')) ?? [];
            $dataWhere = session()->get($this->getSessionKey('where')) ?? [];

            if ($currentEngine === 'vue') {
                // Rule 3: Start with a clean filter state on fresh page load in Vue mode
                $dataLike                    = [];
                $dataWhere                   = [];
                $dataOption['categoryStart'] = 1;
                session()->set([
                    $this->getSessionKey('like')  => $dataLike,
                    $this->getSessionKey('where') => $dataWhere,
                ]);
            }

            session()->set([$this->getSessionKey('option') => $dataOption]);
        }

        $this->subViewFolder = 'list';
        $queryLimit          = (int) $dataOption['categoryLimit'];
        $recordTotal         = $this->categoryModel->countRecordsAllLike($dataLike, $dataWhere);
        $clampedStart        = BiblioBookService::clampPage((int) $dataOption['categoryStart'], $recordTotal, $queryLimit);
        if ($clampedStart !== $dataOption['categoryStart']) {
            $dataOption['categoryStart'] = $clampedStart;
            session()->set([$this->getSessionKey('option') => $dataOption]);
        }
        $queryOffset = ($dataOption['categoryStart'] - 1) * $queryLimit;

        $records = $this->categoryModel->getRecordsAllLike(
            $dataLike,
            $dataWhere,
            $dataOption['categoryOrder'],
            $queryLimit,
            $queryOffset
        );
        $recordRows = count($records);
        $pager      = null;
        if ($currentEngine !== 'vue') {
            $pagerSvc = service('pager');
            $pagerSvc->setPath('/' . $this->viewFolder);
            $pager = $pagerSvc->makeLinks((int) $dataOption['categoryStart'], $queryLimit, $recordTotal, 'tailwind', 2);
        }

        $user          = function_exists('auth') ? auth()->user() : null;
        $canBookAccess = $user !== null ? $user->can('book.access') : false;
        $canAction     = $user !== null ? $user->can('category.action') : false;
        $canView       = $canAction || ($user !== null ? $user->can('category.view') : false);

        if (! $canView) {
            foreach ($records as $rec) {
                $rec->description = '';
            }
        }

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
            'categorys'     => $records,
            'dataoption'    => (object) ($dataOption + [
                'categoryRows'  => $recordRows,
                'categoryTotal' => $recordTotal,
            ]),
            'datalike'      => (object) $dataLike,
            'datawhere'     => (object) $dataWhere,
            'pager'         => $pager,
            'canBookAccess' => $canBookAccess,
            'canView'       => $canView,
            'canAction'     => $canAction,
        ]);
    }

    /**
     * Resets all active category search filters in session.
     *
     * @return ResponseInterface
     */
    public function reset(): ResponseInterface
    {
        $session = session();
        $session->remove($this->getSessionKey('like'));
        $session->remove($this->getSessionKey('where'));
        $session->remove($this->getSessionKey('option'));

        return redirect()->to($this->viewFolder);
    }

    /**
     * Renders the create category form.
     *
     * @return string
     */
    public function add(): string
    {
        $this->subViewFolder = 'add';
        $user                = function_exists('auth') ? auth()->user() : null;
        $canBookAccess       = $user !== null ? $user->can('book.access') : false;

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
            'canBookAccess' => $canBookAccess,
        ]);
    }

    /**
     * Validates and saves a new category record.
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

            return redirect()->to(site_url($this->viewFolder . '/add'))
                ->withInput()
                ->with('error', implode(' ', $errs))
                ->with('errors', $errs);
        }

        $data = $this->categoryModel->collectPostData($rawPost);
        if (! $this->categoryModel->saveRecord($data)) {
            return redirect()->to(site_url($this->viewFolder . '/add'))
                ->withInput()
                ->with('error', lang('Category.create_error'));
        }

        return redirect()
            ->to($this->viewFolder . '/' . $this->start)
            ->with('success', lang('Category.created_success'));
    }

    /**
     * Renders the edit category form along with active book count and Audit Trail history.
     *
     * @param int $id Category primary key
     *
     * @return string|ResponseInterface
     */
    public function edit(int $id): string|ResponseInterface
    {
        $this->subViewFolder = 'edit';
        $category            = $id > 0 ? $this->categoryModel->find($id) : null;
        if (! isset($category->id)) {
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Category.record_not_found'));
        }

        $category->book_count = $this->categoryModel->getActiveBookCount($id);
        $user                 = function_exists('auth') ? auth()->user() : null;
        $canBookAccess        = $user !== null ? $user->can('book.access') : false;

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
            'category'      => $category,
            'vueRecord'     => array_merge($category->toArray(), ['book_count' => $category->book_count]),
            'activityLogs'  => $this->categoryModel->getActivityHistory($id),
            'canBookAccess' => $canBookAccess,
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
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Category.record_not_found'));
        }

        if ($this->categoryModel->hasConcurrencyConflict($category, $this->request->getPost('expected_updated_at'))) {
            return redirect()->to(site_url($this->viewFolder . '/edit/' . $id))
                ->withInput()
                ->with('error', lang('Category.concurrent_update_conflict'));
        }

        $rawPost    = $this->request->getPost();
        $normalized = BiblioCategoryValidation::normalizeInput($rawPost);
        $rules      = BiblioCategoryValidation::rules($id);

        if (! $this->validateData($normalized, $rules)) {
            $errs = $this->validator->getErrors();

            return redirect()->to(site_url($this->viewFolder . '/edit/' . $id))
                ->withInput()
                ->with('error', implode(' ', $errs))
                ->with('errors', $errs);
        }

        $data = $this->categoryModel->collectPostData($rawPost);
        if (! $this->categoryModel->updateRecord($id, $data)) {
            return redirect()->to(site_url($this->viewFolder . '/edit/' . $id))
                ->withInput()
                ->with('error', lang('Category.update_error'));
        }

        return redirect()
            ->to($this->viewFolder . '/' . $this->start)
            ->with('success', lang('Category.updated_success'));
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
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Category.record_not_found'));
        }

        $dependencies = $this->categoryModel->checkDependenciesBeforeDelete($id);
        if (! $dependencies['status']) {
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', $dependencies['message'] ?? lang('Category.have_dependencies'));
        }

        if (! $this->categoryModel->deleteRecord($id)) {
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Category.delete_error'));
        }

        return redirect()
            ->to($this->viewFolder . '/' . $this->start)
            ->with('success', lang('Category.deleted_success'));
    }

    /**
     * Exports category records matching active session filters and sort order as a CSV file.
     *
     * @return ResponseInterface
     */
    public function export(): ResponseInterface
    {
        $dataLike      = session()->get($this->getSessionKey('like')) ?? [];
        $dataWhere     = session()->get($this->getSessionKey('where')) ?? [];
        $sessionOption = session()->get($this->getSessionKey('option')) ?? [];
        $order         = ActivityLogModel::sanitizeOrderClause(
            is_scalar($sessionOption['categoryOrder'] ?? null) ? (string) $sessionOption['categoryOrder'] : '',
            self::class,
            'name ASC',
            BiblioCategoryModel::SORTABLE_COLUMNS
        );
        $user           = function_exists('auth') ? auth()->user() : null;
        $canViewDetails = $user !== null && ($user->can('category.action') || $user->can('category.view'));

        return BiblioCsvExporter::exportCategories($this->response, $this->categoryModel, $dataLike, $dataWhere, $order, $canViewDetails);
    }
}
