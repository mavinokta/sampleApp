<?php

declare(strict_types=1);

namespace Modules\Biblio\Models;

use CodeIgniter\Model;
use Modules\Biblio\Entities\BiblioAuthor;

/**
 * BiblioAuthorModel Class (Gold Standard Reference Model for Authors — Zero Traits)
 *
 * Self-contained CodeIgniter 4 Model for `biblio_authors` with dynamic search/filter queries,
 * `book_count` subquery, pre-delete book dependency checks, Recycle Bin restore/purge, and Audit Trail callbacks.
 */
final class BiblioAuthorModel extends Model
{
    /** @var list<string> Strict whitelist of sortable columns for `ORDER BY` validation (`MDL-03`) */
    public const SORTABLE_COLUMNS = [
        'id',
        'name',
        'biography',
        'book_count',
        'biblio_authors.id',
        'biblio_authors.name',
        'biblio_authors.biography',
    ];

    /** @var string Database table name */
    protected $table = 'biblio_authors';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Entity class returned by queries */
    protected $returnType = BiblioAuthor::class;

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

    /** @var list<string> Mass-assignable columns (excludes PK and timestamps) */
    protected $allowedFields = [
        'name',
        'biography',
    ];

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
     * Returns the full activity / change history (audit trail) of a single author record.
     *
     * @param int $recordId Author primary key
     * @param int $limit    Maximum number of log entries to return
     *
     * @return list<array<string, mixed>>
     */
    public function getActivityHistory(int $recordId, int $limit = 30): array
    {
        return (new ActivityLogModel())->getActivityHistoryFor($this->table, $recordId, $limit);
    }

    /**
     * Applies dynamic LIKE and WHERE filters to the author query.
     *
     * @param array<string, mixed> $search LIKE conditions (`_mode => 'AND'` uses `like()`, otherwise `orLike()`)
     * @param array<string, mixed> $where  WHERE conditions (`[field => value]`)
     * @return self
     */
    private function applyFilters(array $search = [], array $where = []): self
    {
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
            $qualifiedKey = str_contains($wKey, '.') ? $wKey : ('biblio_authors.' . $wKey);
            if (is_array($wVal)) {
                if ($wVal !== []) {
                    $this->whereIn($qualifiedKey, $wVal);
                } else {
                    $this->where('biblio_authors.id', 0);
                }
            } else {
                $this->where($qualifiedKey, $wVal);
            }
        }

        return $this;
    }

    /**
     * Returns active authors matching dynamic filters, including each author's active `book_count`.
     *
     * @param array<string, mixed> $search LIKE conditions
     * @param array<string, mixed> $where  WHERE conditions
     * @param string               $order  ORDER BY clause
     * @param int                  $limit  Results per page (`1..100`)
     * @param int                  $start  Offset
     *
     * @return list<BiblioAuthor>
     */
    public function getRecordsAllLike(array $search = [], array $where = [], string $order = '', int $limit = 10, int $start = 0): array
    {
        $safeLimit = min(max($limit, 1), 100);
        $safeStart = max(0, $start);

        $booksTable   = $this->db->prefixTable('biblio_books');
        $authorsTable = $this->db->prefixTable('biblio_authors');
        $this->select("biblio_authors.*, (SELECT COUNT(*) FROM {$booksTable} b WHERE b.author_id = {$authorsTable}.id AND b.deleted_at IS NULL) as book_count");
        $this->applyFilters($search, $where);

        $safeOrder = ActivityLogModel::sanitizeOrderClause($order, self::class, 'name ASC', self::SORTABLE_COLUMNS);
        $this->orderBy($safeOrder)->orderBy('biblio_authors.id', 'ASC');

        return $this->findAll($safeLimit, $safeStart);
    }

    /**
     * Counts active authors matching dynamic filters.
     *
     * @param array<string, mixed> $search LIKE conditions
     * @param array<string, mixed> $where  WHERE conditions
     * @return int
     */
    public function countRecordsAllLike(array $search = [], array $where = []): int
    {
        $this->select('biblio_authors.id');
        $this->applyFilters($search, $where);

        return (int) $this->countAllResults();
    }

    /**
     * Returns author records matching the filters for CSV export in chunks of 100.
     *
     * @param array<string, mixed> $search  LIKE conditions
     * @param array<string, mixed> $where   WHERE conditions
     * @param string               $order   ORDER BY clause
     * @param int                  $maxRows Maximum exportable rows
     *
     * @return list<BiblioAuthor>
     */
    public function getRecordsForExport(array $search = [], array $where = [], string $order = '', int $maxRows = 10000): array
    {
        $chunkSize = 100;
        $cap       = min(max($maxRows, 1), 10000);
        $offset    = 0;
        $allRows   = [];

        while ($offset < $cap) {
            $batchLimit = min($chunkSize, $cap - $offset);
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
     * Fetches a paginated page of soft-deleted authors for the Recycle Bin screen.
     *
     * @param string $search  Optional search query
     * @param int    $page    1-based page number
     * @param int    $perPage Records per page
     *
     * @return array{records: list<BiblioAuthor>, total: int, page: int}
     */
    public function getTrashedRecordsPage(string $search, int $page, int $perPage): array
    {
        $page    = max(1, $page);
        $perPage = min(max($perPage, 1), 100);
        $build   = function () use ($search) {
            $builder = $this->onlyDeleted();
            if ($search !== '') {
                $builder->groupStart()
                    ->like('name', $search)
                    ->orLike('biography', $search)
                    ->orLike('id', $search)
                    ->groupEnd();
            }

            return $builder->orderBy('biblio_authors.deleted_at', 'DESC')->orderBy('biblio_authors.id', 'DESC');
        };

        $records = $build()->paginate($perPage, 'default', $page);
        $total   = $this->pager ? (int) $this->pager->getTotal('default') : count($records);
        if ($records === [] && $total > 0 && $page > 1) {
            $page    = max(1, (int) ceil($total / max(1, $perPage)));
            $records = $build()->paginate($perPage, 'default', $page);
        }

        return ['records' => $records, 'total' => $total, 'page' => $page];
    }

    /**
     * Returns the number of active (non-deleted) books linked to an author.
     *
     * @param int $authorId Author ID
     * @return int
     */
    public function getActiveBookCount(int $authorId): int
    {
        return (int) $this->builder('biblio_books')
            ->where('author_id', $authorId)
            ->where('deleted_at IS NULL', null, false)
            ->countAllResults();
    }

    /**
     * Checks active and trashed book dependencies before an author is deleted or permanently purged.
     *
     * @param int $authorId Author ID
     *
     * @return array{status: bool, message: string, dependencies: array<string, int>}
     */
    public function checkDependenciesBeforeDelete(int $authorId): array
    {
        $result = [
            'status'       => true,
            'message'      => lang('Author.deleted_success'),
            'dependencies' => [],
        ];

        $activeCount = $this->getActiveBookCount($authorId);
        if ($activeCount > 0) {
            $sampleBooks = $this->builder('biblio_books')
                ->select('name')
                ->where('author_id', $authorId)
                ->where('deleted_at IS NULL', null, false)
                ->limit(3)
                ->get()
                ->getResultArray();

            $names                           = array_column($sampleBooks, 'name');
            $namesStr                        = implode(', ', $names) . ($activeCount > 3 ? '...' : '');
            $result['status']                = false;
            $result['message']               = lang('Author.dependency_active_books', [$activeCount, $namesStr]);
            $result['dependencies']['books'] = $activeCount;

            return $result;
        }

        $trashedCount = (int) $this->builder('biblio_books')
            ->where('author_id', $authorId)
            ->where('deleted_at IS NOT NULL', null, false)
            ->countAllResults();

        if ($trashedCount > 0) {
            $result['status']                        = false;
            $result['message']                       = lang('Author.dependency_trashed_books', [$trashedCount]);
            $result['dependencies']['trashed_books'] = $trashedCount;
        }

        return $result;
    }

    /**
     * Restores a soft-deleted author from the Recycle Bin inside a transaction and writes a `restore` audit log entry.
     *
     * @param int $id Author ID to restore
     *
     * @return array{ok: bool, code?: int, message?: string}
     */
    public function restoreTrashedRecord(int $id): array
    {
        $record = $this->onlyDeleted()->find($id);
        if (! is_object($record)) {
            return ['ok' => false, 'code' => 404, 'message' => lang('BiblioSystem.trash.record_not_found')];
        }

        $this->db->transBegin();
        try {
            if (! $this->builder()->where($this->primaryKey, $id)->update([
                $this->deletedField => null,
                $this->updatedField => date('Y-m-d H:i:s'),
            ])) {
                throw new \RuntimeException('Restore update returned false.');
            }
            (new ActivityLogModel())->logActivity($this->table, 'restore', $id, [
                'name' => $record->name ?? "ID: {$id}",
            ]);
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Restore transaction status is false.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[Biblio] Restore failed ({table}#{id}): {message}', ['table' => $this->table, 'id' => $id, 'message' => $e->getMessage()]);

            return ['ok' => false, 'code' => 500, 'message' => lang('BiblioSystem.trash.restore_failed')];
        }

        return ['ok' => true];
    }

    /**
     * Permanently purges a soft-deleted author (when no books reference it) and writes a `purge` audit log entry.
     *
     * @param int $id Author ID to permanently delete
     *
     * @return array{ok: bool, code?: int, message?: string}
     */
    public function purgeTrashedRecord(int $id): array
    {
        $record = $this->onlyDeleted()->find($id);
        if (! is_object($record)) {
            return ['ok' => false, 'code' => 404, 'message' => lang('BiblioSystem.trash.record_not_found')];
        }

        $dep = $this->checkDependenciesBeforeDelete($id);
        if (! $dep['status']) {
            return ['ok' => false, 'code' => 400, 'message' => $dep['message']];
        }

        $this->db->transBegin();
        try {
            if (! $this->builder()->where($this->primaryKey, $id)->delete()) {
                throw new \RuntimeException('Purge delete returned false.');
            }
            (new ActivityLogModel())->logActivity($this->table, 'purge', $id, [
                'name' => $record->name ?? "ID: {$id}",
            ]);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Purge transaction status is false.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[Biblio] Purge failed ({table}#{id}): {message}', [
                'table'   => $this->table,
                'id'      => $id,
                'message' => $e->getMessage(),
            ]);

            return ['ok' => false, 'code' => 500, 'message' => lang('BiblioSystem.trash.purge_error')];
        }

        return ['ok' => true];
    }

    /**
     * Builds shared search (`dataLike`) and filter (`dataWhere`) criteria for author Web list and JSON API endpoints.
     *
     * @param array<string, mixed> $params Request parameters
     *
     * @return array{dataLike: array<string, string>, dataWhere: array<string, mixed>}
     */
    public function buildAuthorFilterCriteria(array $params): array
    {
        $dataLike = [];
        $nameVal  = is_array($params['name'] ?? null) ? '' : trim(strip_tags((string) ($params['name'] ?? '')));
        $bioVal   = is_array($params['biography'] ?? null) ? '' : trim(strip_tags((string) ($params['biography'] ?? '')));
        $search   = is_array($params['search'] ?? null) ? '' : trim(strip_tags((string) ($params['search'] ?? '')));

        if ($nameVal !== '' || $bioVal !== '') {
            if ($nameVal !== '') {
                $dataLike['name'] = $nameVal;
            }
            if ($bioVal !== '') {
                $dataLike['biography'] = $bioVal;
            }
            if (count($dataLike) > 1) {
                $dataLike['_mode'] = 'AND';
            }
        } elseif ($search !== '') {
            $dataLike['name']      = $search;
            $dataLike['biography'] = $search;
        }

        return ['dataLike' => $dataLike, 'dataWhere' => []];
    }

    /**
     * Sanitizes author form fields from POST data (never accepts `id` PK from POST).
     *
     * @param array<string, mixed> $post Raw POST array
     *
     * @return array{name: string, biography: string}
     */
    public function collectPostData(array $post): array
    {
        $rawName = $post['name'] ?? '';
        $rawBio  = $post['biography'] ?? '';

        return [
            'name'      => is_scalar($rawName) ? trim(strip_tags((string) $rawName)) : '',
            'biography' => is_scalar($rawBio) ? trim(strip_tags((string) $rawBio)) : '',
        ];
    }

    /**
     * Checks for optimistic concurrency conflicts (`expected_updated_at` <-> `updated_at`).
     *
     * @param object $author            Current author entity loaded from database
     * @param mixed  $expectedUpdatedAt Client-submitted `expected_updated_at` timestamp
     * @return bool
     */
    public function hasConcurrencyConflict(object $author, mixed $expectedUpdatedAt): bool
    {
        $expected = is_scalar($expectedUpdatedAt) ? trim((string) $expectedUpdatedAt) : '';
        if ($expected === '' || $expected === 'null' || $expected === 'undefined') {
            return false;
        }
        $current = $author->updated_at ?? '';
        $current = $current instanceof \DateTimeInterface
            ? $current->format('Y-m-d H:i:s')
            : (is_scalar($current) ? trim((string) $current) : '');

        return substr($expected, 0, 19) !== substr($current, 0, 19);
    }

    /**
     * Resolves a validated SQL `ORDER BY` clause for author queries.
     *
     * @param string|null $sortField Requested sort field (`id`, `name`, `biography`, `book_count`)
     * @param string|null $sortOrder Requested sort direction (`ASC` | `DESC`)
     * @return string
     */
    public function resolveSortOrder(?string $sortField, ?string $sortOrder = 'ASC'): string
    {
        $field     = trim((string) ($sortField ?: 'name'));
        $direction = strtoupper(trim((string) ($sortOrder ?: 'ASC')));
        if (! in_array($field, ['id', 'name', 'biography', 'book_count'], true)) {
            $field = 'name';
        }
        if (! in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        return "{$field} {$direction}";
    }

    /**
     * Returns all active author entities ordered alphabetically by name.
     *
     * @return list<BiblioAuthor>
     */
    public function getAllOrdered(): array
    {
        return $this->orderBy('name', 'ASC')->orderBy('id', 'ASC')->findAll();
    }

    /**
     * Returns active authors ordered alphabetically as lightweight `{id, name}` dropdown items.
     *
     * @return list<array{id: int, name: string}>
     */
    public function getDropdownOptions(): array
    {
        $rows = $this->builder()
            ->select('id, name')
            ->where('deleted_at', null)
            ->orderBy('name', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(
            static fn (array $a): array => ['id' => (int) $a['id'], 'name' => (string) $a['name']],
            $rows
        );
    }

    /**
     * Returns a single author record as a normalized array with its active `book_count` attached, or `null` if not found.
     *
     * @param int $id Author primary key
     *
     * @return array<string, mixed>|null
     */
    public function getDetailWithBookCount(int $id): ?array
    {
        $author = $id > 0 ? $this->find($id) : null;
        if (! $author) {
            return null;
        }

        $authorData               = is_object($author) && method_exists($author, 'toArray') ? $author->toArray() : (array) $author;
        $authorData['book_count'] = $this->getActiveBookCount($id);

        return $authorData;
    }

    /**
     * Inserts a new author record while catching unexpected database/constraint exceptions.
     *
     * @param array<string, mixed> $data Validated author data
     * @return bool
     */
    public function saveRecord(array $data): bool
    {
        try {
            return $this->insert($data, false) !== false;
        } catch (\Throwable $e) {
            log_message('error', '[Biblio] Author create failed: {message}', ['message' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Updates an existing author record while catching unexpected database/constraint exceptions.
     *
     * @param int                  $id   Author primary key
     * @param array<string, mixed> $data Validated author data
     * @return bool
     */
    public function updateRecord(int $id, array $data): bool
    {
        try {
            return (bool) $this->update($id, $data);
        } catch (\Throwable $e) {
            log_message('error', '[Biblio] Author update failed (#{id}): {message}', ['id' => $id, 'message' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Soft-deletes an author record while catching unexpected database/constraint exceptions.
     *
     * @param int $id Author primary key
     * @return bool
     */
    public function deleteRecord(int $id): bool
    {
        try {
            return (bool) $this->delete($id);
        } catch (\Throwable $e) {
            log_message('error', '[Biblio] Author delete failed (#{id}): {message}', ['id' => $id, 'message' => $e->getMessage()]);

            return false;
        }
    }
}
