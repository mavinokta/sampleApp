<?php

declare(strict_types=1);

namespace Modules\Biblio\Models;

use CodeIgniter\Model;
use Modules\Biblio\Entities\BiblioBook;
use Modules\Biblio\Libraries\BiblioImageStorage;
use Modules\Biblio\Libraries\BiblioTrashService;

/**
 * BiblioBookModel Class (Gold Standard Relational Book Model — Zero Traits)
 *
 * Manages database operations for books (`biblio_books` table), including create, update,
 * soft-delete, filtered listing, relational joins with authors (`biblio_authors`)
 * and categories (`biblio_categories`), and Audit Trail callbacks.
 */
final class BiblioBookModel extends Model
{
    /** @var list<string> Canonical list of Biblio tables tracked in `activity_logs` */
    public const BIBLIO_LOG_MODULES = ['biblio_books', 'biblio_authors', 'biblio_categories', 'biblio_book_images', 'biblio_singing_days', 'biblio_user_profiles'];

    /** @var list<string> Strict whitelist of sortable columns for `ORDER BY` validation (`MDL-03`) */
    public const SORTABLE_COLUMNS = [
        'biblio_books.id',
        'biblio_books.name',
        'biblio_authors.name',
        'biblio_categories.name',
        'biblio_books.isbn',
        'biblio_books.publish_date',
        'biblio_books.editor',
        'biblio_books.is_active',
        'id',
        'name',
        'isbn',
        'publish_date',
        'editor',
        'is_active',
    ];

    /** @var string Database table name */
    protected $table = 'biblio_books';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Entity class returned by queries */
    protected $returnType = BiblioBook::class;

    /** @var bool Whether soft-deletes are enabled */
    protected $useSoftDeletes = true;

    /** @var string Created timestamp column name */
    protected $createdField = 'created_at';

    /** @var string Updated timestamp column name */
    protected $updatedField = 'updated_at';

    /** @var string Soft-delete timestamp column name */
    protected $deletedField = 'deleted_at';

    /** @var bool Mass-assignment protection flag */
    protected $protectFields = true;

    /** @var bool Automatic timestamp management flag */
    protected $useTimestamps = true;

    /** @var string Timestamp storage format */
    protected $dateFormat = 'datetime';

    /** @var list<string> Mass-assignable columns (excludes PK `id` and timestamps) */
    protected $allowedFields = ['name', 'author_id', 'isbn', 'publish_date', 'description', 'category_id', 'editor', 'image', 'is_active'];

    /** @var list<string> Pre-update audit snapshot callbacks */
    protected $beforeUpdate = ['captureOldData'];

    /** @var list<string> Pre-delete audit snapshot callbacks */
    protected $beforeDelete = ['captureOldData'];

    /** @var list<string> Post-insert audit callbacks */
    protected $afterInsert = ['logInsert'];

    /** @var list<string> Post-update audit callbacks */
    protected $afterUpdate = ['logUpdate'];

    /** @var list<string> Post-delete audit callbacks */
    protected $afterDelete = ['logDelete'];

    /**
     * Model callback (`beforeUpdate` / `beforeDelete`): snapshots current row state before update/delete.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function captureOldData(array $data): array
    {
        return ActivityLogModel::captureOldDataFor($this, $data, $this->table, $this->primaryKey, true);
    }

    /**
     * Model callback (`afterInsert`): logs a `create` audit entry.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logInsert(array $data): array
    {
        return ActivityLogModel::logInsertFor($this->table, $data);
    }

    /**
     * Model callback (`afterUpdate`): logs an `update` audit entry when fields changed.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logUpdate(array $data): array
    {
        return ActivityLogModel::logUpdateFor($this->table, $data);
    }

    /**
     * Model callback (`afterDelete`): logs a `delete` audit entry.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logDelete(array $data): array
    {
        return ActivityLogModel::logDeleteFor($this, $this->table, $data, true);
    }

    /**
     * Returns the full activity / change history (audit trail) of a single book record.
     *
     * @param int $recordId Book primary key
     * @param int $limit    Maximum number of log entries to return
     *
     * @return list<array<string, mixed>>
     */
    public function getActivityHistory(int $recordId, int $limit = 30): array
    {
        return (new ActivityLogModel())->getActivityHistoryFor($this->table, $recordId, $limit);
    }

    /**
     * Applies author/category LEFT JOINs and dynamic LIKE/WHERE filters to the book query.
     *
     * @param array<string, mixed> $search  LIKE conditions (`_mode => 'AND'` uses `like()`, otherwise `orLike()`)
     * @param array<string, mixed> $where   WHERE conditions (`array` values use `whereIn()`)
     * @param bool                 $isCount True when building a `COUNT(*)` query
     *
     * @return self
     */
    private function applyBookFilters(array $search = [], array $where = [], bool $isCount = false): self
    {
        $this->join('biblio_authors', 'biblio_books.author_id = biblio_authors.id AND biblio_authors.deleted_at IS NULL', 'left');
        $this->join('biblio_categories', 'biblio_books.category_id = biblio_categories.id AND biblio_categories.deleted_at IS NULL', 'left');
        $this->select($isCount ? 'biblio_books.id' : 'biblio_books.*, biblio_categories.name as category_name, biblio_authors.name as author_name');

        if ($search !== []) {
            $useAnd = ($search['_mode'] ?? '') === 'AND';
            unset($search['_mode']);
            if ($search !== []) {
                $this->groupStart();
                $first = true;
                foreach ($search as $key => $value) {
                    if ($first || $useAnd) {
                        $this->like($key, $value);
                        $first = false;
                    } else {
                        $this->orLike($key, $value);
                    }
                }
                $this->groupEnd();
            }
        }

        foreach ($where as $wKey => $wVal) {
            $qualifiedKey = str_contains($wKey, '.') ? $wKey : ('biblio_books.' . $wKey);
            if (is_array($wVal)) {
                if ($wVal !== []) {
                    $this->whereIn($qualifiedKey, $wVal);
                } else {
                    $this->where('biblio_books.id', 0);
                }
            } else {
                $this->where($qualifiedKey, $wVal);
            }
        }

        return $this;
    }

    /**
     * Returns active books matching dynamic filters, joined with author and category names.
     *
     * @param array<string, mixed> $search LIKE conditions
     * @param array<string, mixed> $where  WHERE conditions
     * @param string               $order  ORDER BY clause
     * @param int                  $limit  Results per page (`1..100`)
     * @param int                  $start  Offset
     *
     * @return list<BiblioBook>
     */
    public function getRecordsAllLike(array $search = [], array $where = [], string $order = '', int $limit = 10, int $start = 0): array
    {
        $this->applyBookFilters($search, $where, false);
        $safeOrder = ActivityLogModel::sanitizeOrderClause($order, self::class, 'biblio_books.name ASC', self::SORTABLE_COLUMNS);

        return $this->orderBy($safeOrder)
            ->orderBy('biblio_books.id', 'ASC')
            ->findAll(min(max($limit, 1), 100), max(0, $start));
    }

    /**
     * Counts active books matching dynamic filters.
     *
     * @param array<string, mixed> $search LIKE conditions
     * @param array<string, mixed> $where  WHERE conditions
     *
     * @return int
     */
    public function countRecordsAllLike(array $search = [], array $where = []): int
    {
        $this->applyBookFilters($search, $where, true);

        return (int) $this->countAllResults();
    }

    /**
     * Returns book records matching the filters for CSV export in chunks of 100.
     *
     * @param array<string, mixed> $search  LIKE conditions
     * @param array<string, mixed> $where   WHERE conditions
     * @param string               $order   ORDER BY clause
     * @param int                  $maxRows Maximum exportable rows
     *
     * @return list<BiblioBook>
     */
    public function getRecordsForExport(array $search = [], array $where = [], string $order = '', int $maxRows = 10000): array
    {
        $cap     = min(max($maxRows, 1), 10000);
        $offset  = 0;
        $allRows = [];

        while ($offset < $cap) {
            $batchLimit = min(100, $cap - $offset);
            $batch      = $this->getRecordsAllLike($search, $where, $order, $batchLimit, $offset);
            if ($batch === []) {
                break;
            }
            array_push($allRows, ...$batch);
            if (count($batch) < $batchLimit) {
                break;
            }
            $offset += $batchLimit;
        }

        return $allRows;
    }

    /**
     * Fetches a paginated page of soft-deleted books for the Recycle Bin screen.
     *
     * @param string $search  Optional search query
     * @param int    $page    1-based page number
     * @param int    $perPage Records per page
     *
     * @return array{records: list<BiblioBook>, total: int, page: int}
     */
    public function getTrashedRecordsPage(string $search, int $page, int $perPage): array
    {
        $page    = max(1, $page);
        $perPage = min(max($perPage, 1), 100);
        $build   = function () use ($search) {
            $builder = $this->onlyDeleted()
                ->select('biblio_books.*, biblio_categories.name as category_name, biblio_authors.name as author_name')
                ->join('biblio_authors', 'biblio_books.author_id = biblio_authors.id', 'left')
                ->join('biblio_categories', 'biblio_books.category_id = biblio_categories.id', 'left');

            if ($search !== '') {
                $builder->groupStart()
                    ->like('biblio_books.name', $search)
                    ->orLike('biblio_books.isbn', $search)
                    ->orLike('biblio_books.id', $search)
                    ->orLike('biblio_authors.name', $search)
                    ->orLike('biblio_categories.name', $search)
                    ->groupEnd();
            }

            return $builder->orderBy('biblio_books.deleted_at', 'DESC')->orderBy('biblio_books.id', 'DESC');
        };

        $records = $build()->paginate($perPage, 'default', $page);
        $total   = $this->pager ? (int) $this->pager->getTotal('default') : count($records);
        if ($records === [] && $total > 0 && $page > 1) {
            $page    = max(1, (int) ceil($total / max(1, $perPage)));
            $records = $build()->paginate($perPage, 'default', $page);
        }

        return [
            'records' => $records,
            'total'   => $total,
            'page'    => $page,
        ];
    }

    /**
     * Retrieves a single book's details joined with its author and category names.
     *
     * @param int|string $id Book ID
     *
     * @return BiblioBook|null Book entity or null if not found
     */
    public function getBookShow(int|string $id): ?BiblioBook
    {
        return $this->select('biblio_books.*, biblio_categories.name as category_name, biblio_authors.name as author_name')
            ->join('biblio_authors', 'biblio_books.author_id = biblio_authors.id AND biblio_authors.deleted_at IS NULL', 'left')
            ->join('biblio_categories', 'biblio_books.category_id = biblio_categories.id AND biblio_categories.deleted_at IS NULL', 'left')
            ->find($id);
    }

    /**
     * Returns a lightweight summary list of the most recently added active books for the Dashboard tab.
     *
     * @param int $limit Maximum number of recent book records to return
     *
     * @return list<array{id: int, name: string, isbn: string, is_active: int}>
     */
    public function getRecentBooksSummary(int $limit = 5): array
    {
        $rows = $this->builder()
            ->select('id, name, isbn, is_active')
            ->where('deleted_at', null)
            ->orderBy('id', 'DESC')
            ->limit(min(max($limit, 1), 50))
            ->get()
            ->getResultArray();

        $summary = [];
        foreach ($rows as $arr) {
            $isbn      = (string) ($arr['isbn'] ?? '');
            $summary[] = [
                'id'        => (int) ($arr['id'] ?? 0),
                'name'      => (string) ($arr['name'] ?? ''),
                'isbn'      => $isbn !== '' ? $isbn : '-',
                'is_active' => (int) ($arr['is_active'] ?? 1),
            ];
        }

        return $summary;
    }

    /**
     * Counts published (`is_active = 1`, non-deleted) books for the public landing catalog.
     *
     * @return int
     */
    public function countPublishedRows(): int
    {
        return (int) $this->where('is_active', 1)->countAllResults();
    }

    /**
     * Returns recently added published (`is_active = 1`) book summaries for the public landing page.
     *
     * @param int $limit Maximum number of records (`1..20`)
     *
     * @return list<array{id: int, name: string, isbn: string, is_active: int}>
     */
    public function getRecentPublishedBooks(int $limit = 6): array
    {
        $rows = $this->builder()
            ->select('id, name, isbn, is_active')
            ->where('deleted_at', null)
            ->where('is_active', 1)
            ->orderBy('id', 'DESC')
            ->limit(min(max($limit, 1), 20))
            ->get()
            ->getResultArray();

        $summary = [];
        foreach ($rows as $arr) {
            $isbn      = (string) ($arr['isbn'] ?? '');
            $summary[] = [
                'id'        => (int) ($arr['id'] ?? 0),
                'name'      => (string) ($arr['name'] ?? ''),
                'isbn'      => $isbn !== '' ? $isbn : '-',
                'is_active' => 1,
            ];
        }

        return $summary;
    }

    /**
     * Restores a soft-deleted book from the Recycle Bin via `BiblioTrashService`.
     *
     * @param int $id Book ID to restore
     *
     * @return array{ok: bool, code?: int, message?: string}
     */
    public function restoreTrashedRecord(int $id): array
    {
        return (new BiblioTrashService($this))->restoreBook($id);
    }

    /**
     * Permanently purges a soft-deleted book and its relations via `BiblioTrashService`.
     *
     * @param int $id Book ID to permanently delete
     *
     * @return array{ok: bool, code?: int, message?: string}
     */
    public function purgeTrashedRecord(int $id): array
    {
        return (new BiblioTrashService($this))->purgeBook($id);
    }

    /**
     * Unlinks orphaned cover and gallery image files from disk via `BiblioTrashService`.
     *
     * @param list<string> $files Filenames queued for disk unlinking
     *
     * @return void
     */
    public function unlinkOrphanedFiles(array $files): void
    {
        (new BiblioTrashService($this))->unlinkOrphanedFiles($files);
    }

    /**
     * Runs Recycle Bin and Activity Log auto-purge maintenance via `BiblioTrashService`.
     *
     * @param list<string>|null $logModules Allowed `module` table names (defaults to `self::BIBLIO_LOG_MODULES`)
     * @param int               $trashDays  Trash retention period in days
     * @param int|null          $logDays    Activity log retention period in days
     *
     * @return array{ok: bool, trashCleaned: int, logsDeleted: int}
     */
    public function runAutoPurgeMaintenance(?array $logModules = null, int $trashDays = 30, ?int $logDays = null): array
    {
        return (new BiblioTrashService($this))->runAutoPurge($logModules, $trashDays, $logDays);
    }

    /**
     * Builds shared search (`dataLike`, `dataLikeSql`) and filter (`dataWhere`) criteria
     * for Web List, CSV Export, and JSON API List endpoints.
     *
     * @param array<string, mixed> $params Request parameters (POST or GET)
     *
     * @return array{dataLike: array<string, string>, dataLikeSql: array<string, string>, dataWhere: array<string, int>}
     */
    public function buildBookFilterCriteria(array $params): array
    {
        $dataLike    = [];
        $dataLikeSql = [];
        $dataWhere   = [];

        $likeFields = ['name', 'description', 'author_name', 'isbn', 'editor'];
        foreach ($likeFields as $field) {
            $rawValue = $params[$field] ?? '';
            $cleanVal = is_array($rawValue) ? '' : trim(strip_tags((string) $rawValue));
            if ($cleanVal !== '') {
                $dataLike[$field] = $cleanVal;
                $sqlCol           = $field === 'author_name' ? 'biblio_authors.name' : ('biblio_books.' . $field);
                $dataLikeSql[$sqlCol] = $cleanVal;
            }
        }

        if ($dataLikeSql !== []) {
            $dataLikeSql['_mode'] = 'AND';
        } else {
            $rawSearch = $params['search'] ?? '';
            $searchVal = is_array($rawSearch) ? '' : trim(strip_tags((string) $rawSearch));
            if ($searchVal !== '') {
                $dataLike['search'] = $searchVal;
                $searchColumns      = [
                    'biblio_books.name',
                    'biblio_books.description',
                    'biblio_books.isbn',
                    'biblio_books.editor',
                    'biblio_authors.name',
                ];
                foreach ($searchColumns as $col) {
                    $dataLikeSql[$col] = $searchVal;
                }
            }
        }

        $rawCat = $params['category_id'] ?? $params['categoryId'] ?? 0;
        $catVal = is_scalar($rawCat) ? (int) $rawCat : 0;
        if ($catVal > 0) {
            $dataWhere['category_id'] = $catVal;
        }

        $rawAuthor = $params['author_id'] ?? $params['authorId'] ?? 0;
        $authorVal = is_scalar($rawAuthor) ? (int) $rawAuthor : 0;
        if ($authorVal > 0) {
            $dataWhere['author_id'] = $authorVal;
        }

        $actVal = $params['is_active'] ?? $params['active'] ?? null;
        if ($actVal !== null && ! is_array($actVal) && in_array((string) $actVal, ['0', '1'], true)) {
            $dataWhere['is_active'] = (int) $actVal;
        }

        return [
            'dataLike'    => $dataLike,
            'dataLikeSql' => $dataLikeSql,
            'dataWhere'   => $dataWhere,
        ];
    }

    /**
     * Resolves a validated SQL `ORDER BY` clause from a client sort field and direction.
     *
     * @param string|null $sortField Requested sort field key
     * @param string|null $sortOrder Requested sort direction (`ASC` | `DESC`)
     *
     * @return string
     */
    public function resolveSortOrder(?string $sortField, ?string $sortOrder = 'ASC'): string
    {
        $field     = trim((string) ($sortField ?: 'name'));
        $direction = strtoupper(trim((string) ($sortOrder ?: 'ASC')));
        if (! in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        $sortFieldMap = [
            'id'            => 'biblio_books.id',
            'name'          => 'biblio_books.name',
            'author_name'   => 'biblio_authors.name',
            'category_name' => 'biblio_categories.name',
            'isbn'          => 'biblio_books.isbn',
            'publish_date'  => 'biblio_books.publish_date',
            'editor'        => 'biblio_books.editor',
            'is_active'     => 'biblio_books.is_active',
        ];

        if (isset($sortFieldMap[$field])) {
            return "{$sortFieldMap[$field]} {$direction}";
        }

        return 'biblio_books.name ASC';
    }

    /**
     * Formats a single book record's base fields into a normalized client array.
     *
     * @param object $obj Book entity or row object
     *
     * @return array<string, mixed>
     */
    private function formatBookBaseRow(object $obj): array
    {
        $rawDate = $obj->publish_date ?? '';
        if ($rawDate instanceof \DateTimeInterface) {
            $pubDate = $rawDate->format('Y-m-d');
        } else {
            $pubDate = BiblioSingingDayModel::parseToDbDate((string) $rawDate) ?? '';
        }

        $imageName = ! empty($obj->image) ? (string) $obj->image : '';

        return [
            'id'            => (int) ($obj->id ?? 0),
            'name'          => $obj->name ?? '',
            'author_id'     => ! empty($obj->author_id) ? (int) $obj->author_id : null,
            'author_name'   => $obj->author_name ?? '',
            'isbn'          => $obj->isbn ?? '',
            'publish_date'  => $pubDate,
            'description'   => $obj->description ?? '',
            'category_id'   => ! empty($obj->category_id) ? (int) $obj->category_id : null,
            'category_name' => $obj->category_name ?? '',
            'editor'        => $obj->editor ?? '',
            'image'         => $imageName !== '' ? BiblioImageStorage::url($imageName) : null,
            'thumb'         => $imageName !== '' ? BiblioImageStorage::thumbUrl($imageName) : null,
            'is_active'     => (int) ($obj->is_active ?? 0) === 1 || ($obj->is_active ?? false) === true,
            'updated_at'    => (string) ($obj->updated_at ?? ''),
        ];
    }

    /**
     * Normalizes a list of book records into a standard array format for Vue 3 (`window.vueData` and `/api/list`).
     *
     * @param array<int, object|array<string, mixed>> $books Book entity or row list
     *
     * @return list<array<string, mixed>>
     */
    public function formatBooksForClient(array $books): array
    {
        return array_map(
            fn ($book): array => $this->formatBookBaseRow(is_array($book) ? (object) $book : $book),
            $books
        );
    }

    /**
     * Prepares a single book record (with gallery images, signing days, and activity logs) for Vue 3 (`window.vueBook`, `/api/show`, `/api/edit`).
     *
     * @param object|array<string, mixed>     $book          Book entity or row
     * @param list<array<string, mixed>>|null $galleryImages Pre-fetched formatted gallery images
     * @param list<array<string, mixed>>|null $activityLogs  Pre-fetched activity log entries
     * @param array<int, mixed>|null          $singingDays   Pre-fetched signing day rows
     *
     * @return array<string, mixed>
     */
    public function formatBookDetailForClient(object|array $book, ?array $galleryImages = null, ?array $activityLogs = null, ?array $singingDays = null): array
    {
        $row    = $this->formatBookBaseRow(is_array($book) ? (object) $book : $book);
        $bookId = $row['id'];

        $row['singing_days']   = (new BiblioSingingDayModel())->getFormattedByBookId($bookId, $singingDays);
        $row['gallery_images'] = $galleryImages ?? (new BiblioBookImageModel())->getFormattedImagesByBookId($bookId);
        $row['activity_logs']  = $activityLogs ?? $this->getActivityHistory($bookId);

        return $row;
    }

    /**
     * Records changes in related book tables (`galleryImages`, `singingDays`) into the book's Audit Trail.
     *
     * @param int                                              $bookId    Book ID
     * @param array<string, array{old: ?string, new: ?string}> $relations Field -> `['old' => ..., 'new' => ...]` map
     *
     * @return void
     */
    public function logBookRelationChanges(int $bookId, array $relations): void
    {
        if ($bookId <= 0) {
            return;
        }

        $changes = [];
        foreach ($relations as $field => $pair) {
            $oldVal = trim((string) ($pair['old'] ?? ''));
            $newVal = trim((string) ($pair['new'] ?? ''));
            if ($oldVal !== $newVal) {
                $changes[$field] = [
                    'old' => $oldVal !== '' ? $oldVal : null,
                    'new' => $newVal !== '' ? $newVal : null,
                ];
            }
        }

        if ($changes !== []) {
            (new ActivityLogModel())->logActivity('biblio_books', 'update', $bookId, ['changes' => $changes]);
        }
    }

    /**
     * Executes bulk update or bulk soft-delete on existing books inside a single database transaction.
     *
     * @param list<int>            $bookSelect Selected book IDs
     * @param bool                 $isDelete   Whether to soft-delete (`true`) or update (`false`)
     * @param array<string, mixed> $updateData Column updates when `$isDelete === false`
     *
     * @return array{success: bool, code: int, message: string}
     */
    public function executeBulkAction(array $bookSelect, bool $isDelete, array $updateData = []): array
    {
        if ($bookSelect === []) {
            return [
                'success' => false,
                'code'    => 400,
                'message' => lang('Book.no_books_selected'),
            ];
        }

        $existingIds = array_map('intval', $this->select('id')->whereIn('id', $bookSelect)->findColumn('id') ?? []);
        if ($existingIds === []) {
            return [
                'success' => false,
                'code'    => 404,
                'message' => lang('Book.record_not_found'),
            ];
        }

        $this->db->transBegin();
        $processed = count($existingIds);

        try {
            $ok = $isDelete ? $this->delete($existingIds) : $this->update($existingIds, $updateData);
            if ($ok === false || $this->db->transStatus() === false) {
                throw new \RuntimeException('Bulk transaction failed.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message(
                'error',
                '[Biblio] Bulk action failed: {message}',
                ['message' => $e->getMessage()]
            );

            return [
                'success' => false,
                'code'    => 500,
                'message' => lang('Book.bulk_action_error'),
            ];
        }

        $msgKey = $isDelete ? 'Book.bulk_delete_success' : 'Book.bulk_update_count_success';

        return [
            'success' => true,
            'code'    => 200,
            'message' => lang($msgKey, [$processed]),
        ];
    }

    /**
     * Soft-deletes a book record while catching unexpected database/constraint exceptions.
     *
     * @param int $id Book primary key
     *
     * @return bool
     */
    public function deleteRecord(int $id): bool
    {
        try {
            return (bool) $this->delete($id);
        } catch (\Throwable $e) {
            log_message(
                'error',
                '[Biblio] Book delete failed (#{id}): {message}',
                ['id' => $id, 'message' => $e->getMessage()]
            );

            return false;
        }
    }

    /**
     * Updates a book's active/inactive status while catching unexpected database/constraint exceptions.
     *
     * @param int $id     Book primary key
     * @param int $active `1` or `0`
     *
     * @return bool
     */
    public function updateActiveStatus(int $id, int $active): bool
    {
        try {
            return (bool) $this->update($id, ['is_active' => $active]);
        } catch (\Throwable $e) {
            log_message(
                'error',
                '[Biblio] Book status update failed (#{id}): {message}',
                ['id' => $id, 'message' => $e->getMessage()]
            );

            return false;
        }
    }
}
