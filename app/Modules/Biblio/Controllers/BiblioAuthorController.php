<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Libraries\BiblioCsvExporter;
use Modules\Biblio\Models\ActivityLogModel;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Validation\BiblioAuthorValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * BiblioAuthorController (Standalone Web / HTML + Dual-Engine Controller for Authors — Zero Traits)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Routes (`app/Modules/Biblio/Config/Routes.php` -> `/biblioauthor/*`) dispatch directly to this controller.
 * - Model: `app/Modules/Biblio/Models/BiblioAuthorModel.php`
 * - Libraries: `BiblioBookService`, `BiblioCsvExporter`
 * - Validation: `app/Modules/Biblio/Validation/BiblioAuthorValidation.php`
 * - Views: `app/Modules/Biblio/Views/biblioauthor/{list,add,edit}/index.php`
 * - Paired JSON API Controller: `app/Modules/Biblio/Controllers/Api/BiblioAuthorApiController.php`
 * -----------------------------------------------------------------------------
 */
final class BiblioAuthorController extends WebBaseController
{
    /**
     * Author model instance.
     *
     * @var BiblioAuthorModel
     */
    private BiblioAuthorModel $authorModel;

    /**
     * Base view folder name and session namespace prefix.
     *
     * @var string
     */
    protected string $viewFolder = 'biblioauthor';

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
     * Initializes the author model and restores the active pagination start index after `WebBaseController::initController`.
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
        $dataOption        = session()->get($this->getSessionKey('option')) ?? [];
        $this->start       = max(1, (int) ($dataOption['authorStart'] ?? 1));
    }

    /**
     * Renders the author list screen (HTML + Vue 3 Dual-Engine).
     *
     * @param int $start Current pagination page number
     *
     * @return string
     */
    public function index(int $start = 1): string
    {
        $sessionOption = session()->get($this->getSessionKey('option')) ?? [];
        $currentEngine = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');
        $savedOrder = $sessionOption['authorOrder'] ?? null;
        $savedLimit = $sessionOption['authorLimit'] ?? null;
        $dataOption = [
            'authorOrder' => ActivityLogModel::sanitizeOrderClause(
                is_scalar($savedOrder) ? (string) $savedOrder : '',
                self::class,
                'name ASC',
                BiblioAuthorModel::SORTABLE_COLUMNS
            ),
            'authorLimit' => BiblioBookService::resolvePerPageLimit(is_scalar($savedLimit) ? (int) $savedLimit : null),
            'authorStart' => max(1, $start),
        ];

        if ($this->request->is('post')) {
            $postedLimit = $this->request->getPost('authorLimit');
            if (
                $postedLimit !== null
                && $this->request->getPost('name') === null
                && $this->request->getPost('biography') === null
                && $this->request->getPost('search') === null
            ) {
                $dataLike                  = session()->get($this->getSessionKey('like')) ?? [];
                $dataWhere                 = session()->get($this->getSessionKey('where')) ?? [];
                $dataOption['authorLimit'] = BiblioBookService::resolvePerPageLimit(is_scalar($postedLimit) ? (int) $postedLimit : 0);
                $dataOption['authorStart'] = 1;
            } else {
                $criteria  = $this->authorModel->buildAuthorFilterCriteria($this->request->getPost());
                $dataLike  = $criteria['dataLike'];
                $dataWhere = $criteria['dataWhere'];

                if ($postedLimit !== null) {
                    $dataOption['authorLimit'] = BiblioBookService::resolvePerPageLimit(is_scalar($postedLimit) ? (int) $postedLimit : 0);
                }
                $dataOption['authorStart'] = 1;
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
                $dataLike                  = [];
                $dataWhere                 = [];
                $dataOption['authorStart'] = 1;
                session()->set([
                    $this->getSessionKey('like')  => $dataLike,
                    $this->getSessionKey('where') => $dataWhere,
                ]);
            }

            session()->set([$this->getSessionKey('option') => $dataOption]);
        }

        $this->subViewFolder = 'list';
        $queryLimit          = (int) $dataOption['authorLimit'];
        $recordTotal         = $this->authorModel->countRecordsAllLike($dataLike, $dataWhere);
        $clampedStart        = BiblioBookService::clampPage((int) $dataOption['authorStart'], $recordTotal, $queryLimit);
        if ($clampedStart !== $dataOption['authorStart']) {
            $dataOption['authorStart'] = $clampedStart;
            session()->set([$this->getSessionKey('option') => $dataOption]);
        }
        $queryOffset = ($dataOption['authorStart'] - 1) * $queryLimit;

        $records = $this->authorModel->getRecordsAllLike(
            $dataLike,
            $dataWhere,
            $dataOption['authorOrder'],
            $queryLimit,
            $queryOffset
        );
        $recordRows = count($records);
        $pager      = null;
        if ($currentEngine !== 'vue') {
            $pagerSvc = service('pager');
            $pagerSvc->setPath('/' . $this->viewFolder);
            $pager = $pagerSvc->makeLinks((int) $dataOption['authorStart'], $queryLimit, $recordTotal, 'tailwind', 2);
        }

        $user          = function_exists('auth') ? auth()->user() : null;
        $canBookAccess = $user !== null ? $user->can('book.access') : false;
        $canAction     = $user !== null ? $user->can('author.action') : false;
        $canView       = $canAction || ($user !== null ? $user->can('author.view') : false);

        if (! $canView) {
            foreach ($records as $rec) {
                $rec->biography = '';
            }
        }

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
            'authors'       => $records,
            'dataoption'    => (object) ($dataOption + [
                'authorRows'  => $recordRows,
                'authorTotal' => $recordTotal,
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
     * Resets all active author search filters in session.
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
     * Renders the create author form.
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
     * Validates and saves a new author record.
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

            return redirect()->to(site_url($this->viewFolder . '/add'))
                ->withInput()
                ->with('error', implode(' ', $errs))
                ->with('errors', $errs);
        }

        $data = $this->authorModel->collectPostData($rawPost);
        if (! $this->authorModel->saveRecord($data)) {
            return redirect()->to(site_url($this->viewFolder . '/add'))
                ->withInput()
                ->with('error', lang('Author.create_error'));
        }

        return redirect()
            ->to($this->viewFolder . '/' . $this->start)
            ->with('success', lang('Author.created_success'));
    }

    /**
     * Renders the edit author form along with active book count and Audit Trail history.
     *
     * @param int $id Author primary key
     *
     * @return string|ResponseInterface
     */
    public function edit(int $id): string|ResponseInterface
    {
        $this->subViewFolder = 'edit';
        $author              = $id > 0 ? $this->authorModel->find($id) : null;
        if (! isset($author->id)) {
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Author.record_not_found'));
        }

        $author->book_count = $this->authorModel->getActiveBookCount($id);
        $user               = function_exists('auth') ? auth()->user() : null;
        $canBookAccess      = $user !== null ? $user->can('book.access') : false;

        return $this->render("Modules\\Biblio\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
            'author'        => $author,
            'vueRecord'     => array_merge($author->toArray(), ['book_count' => $author->book_count]),
            'activityLogs'  => $this->authorModel->getActivityHistory($id),
            'canBookAccess' => $canBookAccess,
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
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Author.record_not_found'));
        }

        if ($this->authorModel->hasConcurrencyConflict($author, $this->request->getPost('expected_updated_at'))) {
            return redirect()->to(site_url($this->viewFolder . '/edit/' . $id))
                ->withInput()
                ->with('error', lang('Author.concurrent_update_conflict'));
        }

        $rawPost    = $this->request->getPost();
        $normalized = BiblioAuthorValidation::normalizeInput($rawPost);
        $rules      = BiblioAuthorValidation::rules($id);

        if (! $this->validateData($normalized, $rules)) {
            $errs = $this->validator->getErrors();

            return redirect()->to(site_url($this->viewFolder . '/edit/' . $id))
                ->withInput()
                ->with('error', implode(' ', $errs))
                ->with('errors', $errs);
        }

        $data = $this->authorModel->collectPostData($rawPost);
        if (! $this->authorModel->updateRecord($id, $data)) {
            return redirect()->to(site_url($this->viewFolder . '/edit/' . $id))
                ->withInput()
                ->with('error', lang('Author.update_error'));
        }

        return redirect()
            ->to($this->viewFolder . '/' . $this->start)
            ->with('success', lang('Author.updated_success'));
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
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Author.record_not_found'));
        }

        $dependencies = $this->authorModel->checkDependenciesBeforeDelete($id);
        if (! $dependencies['status']) {
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', $dependencies['message'] ?? lang('Author.have_dependencies'));
        }

        if (! $this->authorModel->deleteRecord($id)) {
            return redirect()
                ->to($this->viewFolder . '/' . $this->start)
                ->with('error', lang('Author.delete_error'));
        }

        return redirect()
            ->to($this->viewFolder . '/' . $this->start)
            ->with('success', lang('Author.deleted_success'));
    }

    /**
     * Exports author records matching active session filters and sort order as a CSV file.
     *
     * @return ResponseInterface
     */
    public function export(): ResponseInterface
    {
        $dataLike      = session()->get($this->getSessionKey('like')) ?? [];
        $dataWhere     = session()->get($this->getSessionKey('where')) ?? [];
        $sessionOption = session()->get($this->getSessionKey('option')) ?? [];
        $order         = ActivityLogModel::sanitizeOrderClause(
            is_scalar($sessionOption['authorOrder'] ?? null) ? (string) $sessionOption['authorOrder'] : '',
            self::class,
            'name ASC',
            BiblioAuthorModel::SORTABLE_COLUMNS
        );
        $user           = function_exists('auth') ? auth()->user() : null;
        $canViewDetails = $user !== null && ($user->can('author.action') || $user->can('author.view'));

        return BiblioCsvExporter::exportAuthors($this->response, $this->authorModel, $dataLike, $dataWhere, $order, $canViewDetails);
    }
}
