<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers\Api\V1;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Libraries\BiblioBookService;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Psr\Log\LoggerInterface;

/**
 * BiblioCatalogV1Controller (External Desktop & Mobile REST API v1 — Zero Traits)
 *
 * Exposes Shield Bearer Personal Access Token (`tokens`) + rate-limited (`throttle`)
 * read-only catalog endpoints for desktop/mobile clients (`/api/v1/biblio/*`).
 */
final class BiblioCatalogV1Controller extends Controller
{
    /**
     * Book model instance.
     *
     * @var BiblioBookModel
     */
    private BiblioBookModel $bookModel;

    /**
     * Initializes models and runtime locale without starting a web session.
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

        SettingsStateLibrary::syncRuntimeLocale($request);
        $this->bookModel = new BiblioBookModel();
    }

    /**
     * `GET /api/v1/biblio/books` — Returns a paginated, filtered, and sorted book catalog list.
     *
     * @return ResponseInterface
     */
    public function books(): ResponseInterface
    {
        $deny = $this->authorizeApiUser('book.access');
        if ($deny !== null) {
            return $deny;
        }

        $query       = $this->request->getGet();
        $criteria    = $this->bookModel->buildBookFilterCriteria(is_array($query) ? $query : []);
        $dataLikeSql = $criteria['dataLikeSql'];
        $dataWhere   = $criteria['dataWhere'];

        $rawLimit  = $this->request->getGet('limit');
        $rawPage   = $this->request->getGet('page');
        $rawField  = $this->request->getGet('sort_field');
        $rawOrder  = $this->request->getGet('sort_order');

        $limit  = BiblioBookService::resolvePerPageLimit(is_scalar($rawLimit) ? (int) $rawLimit : 20, false);
        $total  = $this->bookModel->countRecordsAllLike($dataLikeSql, $dataWhere);
        $page   = BiblioBookService::clampPage(max(1, is_scalar($rawPage) ? (int) $rawPage : 1), $total, $limit);
        $offset = ($page - 1) * $limit;
        $order  = $this->bookModel->resolveSortOrder(
            is_scalar($rawField) && (string) $rawField !== '' ? (string) $rawField : 'name',
            is_scalar($rawOrder) && (string) $rawOrder !== '' ? (string) $rawOrder : 'ASC'
        );

        $books          = $this->bookModel->getRecordsAllLike($dataLikeSql, $dataWhere, $order, $limit, $offset);
        $user           = function_exists('auth') ? auth('tokens')->user() : null;
        $canViewDetails = $user !== null
            && $user->can('book.view')
            && ($user->tokenCan('book.view') || $user->tokenCan('*'));

        $items = $this->bookModel->formatBooksForClient($books);
        if (! $canViewDetails) {
            foreach ($items as &$item) {
                unset($item['description'], $item['editor']);
            }
            unset($item);
        }

        return $this->response->noCache()->setJSON([
            'status'     => true,
            'data'       => $items,
            'pagination' => [
                'current_page' => $page,
                'per_page'     => $limit,
                'total'        => $total,
                'total_pages'  => max(1, (int) ceil($total / max(1, $limit))),
            ],
        ]);
    }

    /**
     * `GET /api/v1/biblio/books/(:num)` — Returns full details for a single book record.
     *
     * @param int $id Target book primary key
     *
     * @return ResponseInterface
     */
    public function showBook(int $id = 0): ResponseInterface
    {
        $deny = $this->authorizeApiUser('book.view');
        if ($deny !== null) {
            return $deny;
        }

        $book = $id > 0 ? $this->bookModel->getBookShow($id) : null;
        if (! $book) {
            return $this->response->noCache()->setStatusCode(404)->setJSON([
                'status'  => false,
                'message' => lang('Book.record_not_found'),
            ]);
        }

        return $this->response->noCache()->setJSON([
            'status' => true,
            'data'   => $this->bookModel->formatBookDetailForClient($book),
        ]);
    }

    /**
     * Verifies stateless Shield Bearer PAT user, account lifecycle state, user-level permission, and token scope.
     *
     * @param string $permission Required Shield permission (`book.access` | `book.view`)
     *
     * @return ResponseInterface|null Error JSON response (`401`/`403`) or `null` when authorized
     */
    private function authorizeApiUser(string $permission): ?ResponseInterface
    {
        $user = function_exists('auth') ? auth('tokens')->user() : null;
        if ($user === null) {
            return $this->response->noCache()->setStatusCode(401)->setJSON([
                'status'  => false,
                'message' => lang('BiblioSystem.api.unauthorized'),
            ]);
        }

        if (UserAccountLifecycleLibrary::isUserBlockedFromAuth($user)) {
            return $this->response->noCache()->setStatusCode(403)->setJSON([
                'status'  => false,
                'message' => lang('BiblioSystem.api.forbidden'),
            ]);
        }

        $token         = $user->currentAccessToken();
        $hasTokenScope = $token !== null && ($user->tokenCan($permission) || $user->tokenCan('*'));

        if (! $user->can($permission) || ! $hasTokenScope) {
            return $this->response->noCache()->setStatusCode(403)->setJSON([
                'status'  => false,
                'message' => lang('BiblioSystem.api.forbidden'),
            ]);
        }

        return null;
    }
}
