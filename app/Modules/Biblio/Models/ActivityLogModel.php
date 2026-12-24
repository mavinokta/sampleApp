<?php

declare(strict_types=1);

namespace Modules\Biblio\Models;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Model;
use Modules\Biblio\Entities\ActivityLog;
use Modules\ModuleMng\Libraries\AuditLogIntegrityLibrary;

/**
 * ActivityLogModel (Gold Standard Centralized Audit Trail Model)
 *
 * Records create, update, delete, restore, and permanent purge operations across modules
 * along with the acting user ID, client IP address, and JSON old/new value diffs (`old -> new`).
 */
final class ActivityLogModel extends Model
{
    /** @var string Database table name */
    protected $table = 'activity_logs';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Entity class returned by queries */
    protected $returnType = ActivityLog::class;

    /** @var bool Whether soft-deletes are enabled */
    protected $useSoftDeletes = false;

    /** @var bool Mass-assignment protection flag */
    protected $protectFields = true;

    /** @var list<string> Mass-assignable columns (excludes PK and timestamps) */
    protected $allowedFields = [
        'user_id',
        'module',
        'action',
        'record_id',
        'details',
        'ip_address',
    ];

    /** @var bool Automatic timestamp management flag */
    protected $useTimestamps = true;

    /** @var string Timestamp storage format */
    protected $dateFormat = 'datetime';

    /** @var string Created timestamp column name */
    protected $createdField = 'created_at';

    /** @var string Updated timestamp column name (unused for append-only logs) */
    protected $updatedField = '';

    /**
     * Snapshot of records taken before update/delete, keyed by `{table}_{id}`.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $oldDataBuffer = [];

    /**
     * Captures the pre-update or pre-delete state of model records into the static snapshot buffer.
     *
     * @param Model                $model          Source CI4 Model instance
     * @param array<string, mixed> $data           CI4 model event data (`id`, `data`, ...)
     * @param string               $table          Database table name
     * @param string               $primaryKey     Primary key column name
     * @param bool                 $useSoftDeletes Whether soft-deletes are enabled on the model
     *
     * @return array<string, mixed> The unchanged event data
     */
    public static function captureOldDataFor(Model $model, array $data, string $table, string $primaryKey, bool $useSoftDeletes = true): array
    {
        if (! empty($data['id'])) {
            $ids = array_values(array_filter(
                is_array($data['id']) ? $data['id'] : [$data['id']],
                static fn (mixed $v): bool => $v !== null && $v !== ''
            ));
            if ($ids === []) {
                return $data;
            }

            $lookupModel = new ($model::class)($model->db);
            $oldRecords  = $useSoftDeletes
                ? $lookupModel->withDeleted()->find($ids)
                : $lookupModel->find($ids);

            if (is_array($oldRecords)) {
                foreach ($oldRecords as $oldRecord) {
                    if (! $oldRecord) {
                        continue;
                    }
                    $oldArray = (is_object($oldRecord) && method_exists($oldRecord, 'toArray')) ? $oldRecord->toArray() : (array) $oldRecord;
                    $recId    = $oldArray[$primaryKey] ?? (count($ids) === 1 ? $ids[0] : null);
                    if ($recId !== null) {
                        self::$oldDataBuffer[$table . '_' . $recId] = $oldArray;
                    }
                }
            }
        }

        return $data;
    }

    /**
     * Logs an `afterInsert` (`create`) model event (excluding timestamp columns).
     *
     * @param string               $table Database table name (`module`)
     * @param array<string, mixed> $data  CI4 model event data
     *
     * @return array<string, mixed> The unchanged event data
     */
    public static function logInsertFor(string $table, array $data): array
    {
        if (! empty($data['id']) && ($data['result'] ?? true) !== false) {
            $rawNew   = $data['data'] ?? [];
            $cleanNew = [];
            if (is_array($rawNew)) {
                foreach ($rawNew as $k => $v) {
                    if (self::isTimestampColumn((string) $k)) {
                        continue;
                    }
                    $cleanNew[$k] = $v;
                }
            }
            (new self())->logActivity($table, 'create', (int) $data['id'], ['new' => $cleanNew]);
        }

        return $data;
    }

    /**
     * Logs an `afterUpdate` (`update`) model event by comparing new data against the snapshot buffer.
     *
     * @param string               $table Database table name (`module`)
     * @param array<string, mixed> $data  CI4 model event data
     *
     * @return array<string, mixed> The unchanged event data
     */
    public static function logUpdateFor(string $table, array $data): array
    {
        if (! empty($data['id'])) {
            $ids = is_array($data['id']) ? $data['id'] : [$data['id']];
            if (($data['result'] ?? true) === false) {
                foreach ($ids as $id) {
                    unset(self::$oldDataBuffer[$table . '_' . $id]);
                }

                return $data;
            }

            $logModel = new self();
            $new      = $data['data'] ?? [];

            foreach ($ids as $id) {
                $old     = self::$oldDataBuffer[$table . '_' . $id] ?? null;
                $changes = [];
                if ($old && is_array($old)) {
                    foreach ($new as $key => $newValue) {
                        if (self::isTimestampColumn((string) $key)) {
                            continue;
                        }
                        if (array_key_exists($key, $old)) {
                            $normOld = self::normalizeDiffValue($old[$key]);
                            $normNew = self::normalizeDiffValue($newValue);
                            if (self::hasDiffChanged($normOld, $normNew)) {
                                $changes[$key] = [
                                    'old' => $normOld,
                                    'new' => $normNew,
                                ];
                            }
                        }
                    }
                }

                if (! empty($changes)) {
                    $logModel->logActivity($table, 'update', (int) $id, ['changes' => $changes]);
                }
                unset(self::$oldDataBuffer[$table . '_' . $id]);
            }
        }

        return $data;
    }

    /**
     * Logs an `afterDelete` (`delete`) model event, recording the human-readable `*Name` column when available.
     *
     * @param Model                $model          Source CI4 Model instance
     * @param string               $table          Database table name (`module`)
     * @param array<string, mixed> $data           CI4 model event data
     * @param bool                 $useSoftDeletes Whether soft-deletes are enabled on the model
     *
     * @return array<string, mixed> The unchanged event data
     */
    public static function logDeleteFor(Model $model, string $table, array $data, bool $useSoftDeletes = true): array
    {
        if (! empty($data['id'])) {
            $ids = is_array($data['id']) ? $data['id'] : [$data['id']];
            if (($data['result'] ?? true) === false) {
                foreach ($ids as $id) {
                    unset(self::$oldDataBuffer[$table . '_' . $id]);
                }

                return $data;
            }

            $logModel = new self();
            foreach ($ids as $id) {
                $old = self::$oldDataBuffer[$table . '_' . $id] ?? null;
                if (! $old) {
                    $lookupModel = new ($model::class)($model->db);
                    $rec         = $useSoftDeletes
                        ? $lookupModel->withDeleted()->find($id)
                        : $lookupModel->find($id);
                    if ($rec) {
                        $old = (is_object($rec) && method_exists($rec, 'toArray')) ? $rec->toArray() : (array) $rec;
                    }
                }
                $details = null;
                if (is_array($old)) {
                    foreach ($old as $k => $v) {
                        if (($k === 'name' || str_ends_with((string) $k, 'Name')) && ! empty($v)) {
                            $details = ['name' => (string) $v];
                            break;
                        }
                    }
                }
                $logModel->logActivity($table, 'delete', (int) $id, $details);
                unset(self::$oldDataBuffer[$table . '_' . $id]);
            }
        }

        return $data;
    }

    /**
     * Returns the full activity / change history (audit trail) of a single record in `$module`.
     *
     * @param string $module   Module table name (`biblio_books`, `biblio_authors`, `biblio_categories`, etc.)
     * @param int    $recordId Record ID
     * @param int    $limit    Maximum number of log entries
     *
     * @return list<array<string, mixed>> Newest first; each row has a decoded `details` array and a `username`
     */
    public function getActivityHistoryFor(string $module, int $recordId, int $limit = 30): array
    {
        $usersTable = config('Auth')->tables['users'] ?? 'shield_users';

        $rows = $this->builder()
            ->select("activity_logs.*, {$usersTable}.username")
            ->join($usersTable, "{$usersTable}.id = activity_logs.user_id", 'left')
            ->where('module', $module)
            ->where('record_id', $recordId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $rawJson = (string) ($row['details'] ?? '');
            $details = $rawJson !== ''
                ? (json_decode($rawJson, true) ?? [])
                : [];
            if (is_array($details)) {
                unset($details['_integrity']);
            }
            $safeRawJson = is_array($details) && $details !== []
                ? (string) json_encode($details, JSON_UNESCAPED_UNICODE)
                : '';
            if (! empty($details['changes']) && is_array($details['changes'])) {
                foreach ($details['changes'] as $f => $diff) {
                    if (is_array($diff)) {
                        $oldVal                 = self::normalizeDiffValue($diff['old'] ?? '');
                        $newVal                 = self::normalizeDiffValue($diff['new'] ?? '');
                        $details['changes'][$f] = [
                            'old'          => is_array($oldVal) ? json_encode($oldVal, JSON_UNESCAPED_UNICODE) : (string) $oldVal,
                            'new'          => is_array($newVal) ? json_encode($newVal, JSON_UNESCAPED_UNICODE) : (string) $newVal,
                            'oldFormatted' => self::formatAuditDisplayValue($diff['old'] ?? ''),
                            'newFormatted' => self::formatAuditDisplayValue($diff['new'] ?? ''),
                        ];
                    }
                }
            }
            $actionMeta         = self::resolveActionBadgeMeta((string) ($row['action'] ?? 'update'));
            $row['raw_details'] = $safeRawJson;
            $row['details']     = $details;
            $row['username']    = $row['username'] ?? lang('BiblioSystem.logs.system');
            $row['dotClass']    = $actionMeta['dotClass'];
            $row['badgeClass']  = $actionMeta['badgeClass'];
            $row['actionLabel'] = $actionMeta['actionLabel'];
        }
        unset($row);

        return $rows;
    }

    /**
     * Formats an audit trail field value for human-readable display in Views.
     *
     * @param mixed $val Raw old or new value stored in `details`
     *
     * @return string
     */
    private static function formatAuditDisplayValue(mixed $val): string
    {
        if ($val === null || $val === '') {
            return lang('BiblioSystem.audit.empty_val');
        }
        if (is_bool($val)) {
            return $val ? lang('Book.field.active') : lang('Book.field.inactive');
        }
        if (is_array($val)) {
            if (isset($val['date'])) {
                return substr((string) $val['date'], 0, 10);
            }

            return (string) json_encode($val, JSON_UNESCAPED_UNICODE);
        }
        if (! is_scalar($val) && ! (is_object($val) && method_exists($val, '__toString'))) {
            return (string) json_encode($val, JSON_UNESCAPED_UNICODE);
        }
        $str = trim((string) $val);
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $str)) {
            return substr($str, 0, 10);
        }

        return $str;
    }

    /**
     * Resolves timeline dot classes, badge classes, and localized label for an audit log action.
     *
     * @param string $action Action key (`create`, `update`, `delete`, `restore`, `purge`)
     *
     * @return array{dotClass: string, badgeClass: string, actionLabel: string}
     */
    public static function resolveActionBadgeMeta(string $action): array
    {
        return match ($action) {
            'create' => [
                'dotClass'    => 'bg-success ring-success/20',
                'badgeClass'  => 'badge-success',
                'actionLabel' => lang('BiblioSystem.audit.act_create'),
            ],
            'update' => [
                'dotClass'    => 'bg-warning ring-warning/20',
                'badgeClass'  => 'badge-warning',
                'actionLabel' => lang('BiblioSystem.audit.act_update'),
            ],
            'delete', 'purge' => [
                'dotClass'    => 'bg-error ring-error/20',
                'badgeClass'  => 'badge-error',
                'actionLabel' => lang($action === 'purge' ? 'BiblioSystem.audit.act_purge' : 'BiblioSystem.audit.act_delete'),
            ],
            'restore' => [
                'dotClass'    => 'bg-primary ring-primary/20',
                'badgeClass'  => 'badge-md',
                'actionLabel' => lang('BiblioSystem.audit.act_restore'),
            ],
            'maintenance' => [
                'dotClass'    => 'bg-darklink ring-border dark:ring-darkborder',
                'badgeClass'  => 'badge-neutral',
                'actionLabel' => lang('BiblioSystem.logs.action_maintenance'),
            ],
            default => [
                'dotClass'    => 'bg-darklink ring-border dark:ring-darkborder',
                'badgeClass'  => 'badge-neutral',
                'actionLabel' => $action,
            ],
        };
    }

    /**
     * Resolves badge classes and localized display label for an activity log module (`module`).
     *
     * @param string $module Module table identifier (`biblio_books`, `biblio_authors`, `biblio_categories`, etc.)
     *
     * @return array{badgeClass: string, moduleLabel: string}
     */
    public static function resolveModuleBadgeMeta(string $module): array
    {
        return match ($module) {
            'biblio_books', 'bibliobooks' => [
                'badgeClass'  => 'badge-md',
                'moduleLabel' => (string) lang('Book.module_name'),
            ],
            'biblio_authors', 'biblioauthors' => [
                'badgeClass'  => 'badge-info',
                'moduleLabel' => (string) lang('Author.module_name'),
            ],
            'biblio_categories', 'bibliocategorys' => [
                'badgeClass'  => 'badge-warning',
                'moduleLabel' => (string) lang('Category.module_name'),
            ],
            'biblio_book_images', 'bibliobookimages' => [
                'badgeClass'  => 'badge-md',
                'moduleLabel' => (string) lang('Book.gallery_title'),
            ],
            'biblio_singing_days', 'bibliosingingdays' => [
                'badgeClass'  => 'badge-success',
                'moduleLabel' => (string) lang('Book.singing_days'),
            ],
            'biblio_user_profiles' => [
                'badgeClass'  => 'badge-info',
                'moduleLabel' => (string) lang('BiblioAddTabs.profile_tab.title'),
            ],
            'biblio_system', 'system' => [
                'badgeClass'  => 'badge-neutral',
                'moduleLabel' => (string) lang('BiblioSystem.logs.system'),
            ],
            default => [
                'badgeClass'  => 'badge-neutral',
                'moduleLabel' => $module !== '' ? $module : '-',
            ],
        };
    }

    /**
     * Validates an ORDER BY clause against syntax rules and an optional strict column whitelist
     * before it reaches the query builder (`MDL-03`).
     *
     * @param string       $order          Requested ORDER BY clause
     * @param string       $callerClass    Calling Model class name for warning logs
     * @param string       $fallback       Fallback clause when `$order` is rejected
     * @param list<string> $allowedColumns Optional strict column whitelist (e.g. `['name', 'biblio_books.id']`)
     *
     * @return string Safe ORDER BY clause
     */
    public static function sanitizeOrderClause(
        string $order,
        string $callerClass = self::class,
        string $fallback = '',
        array $allowedColumns = []
    ): string {
        $order = trim($order);
        if ($order === '') {
            return $fallback;
        }

        $pattern = '/^([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?)(?:\s+(ASC|DESC))?$/i';
        foreach (explode(',', $order) as $part) {
            $trimmedPart = trim($part);
            if (! preg_match($pattern, $trimmedPart, $matches)) {
                log_message('warning', 'Rejected unsafe ORDER BY clause in {class}: {order}', [
                    'class' => $callerClass,
                    'order' => $order,
                ]);

                return $fallback;
            }
            if ($allowedColumns !== [] && ! in_array($matches[1], $allowedColumns, true)) {
                log_message('warning', 'Rejected non-whitelisted ORDER BY column in {class}: {order}', [
                    'class' => $callerClass,
                    'order' => $order,
                ]);

                return $fallback;
            }
        }

        return $order;
    }

    /**
     * Returns true when a column name is a timestamp or soft-delete column.
     *
     * @param string $field Column name to check
     *
     * @return bool
     */
    private static function isTimestampColumn(string $field): bool
    {
        return (bool) preg_match('/(CreatedAt|UpdatedAt|DeletedAt|_at)$/', $field);
    }

    /**
     * Normalizes a value for comparison / logging.
     * Only values that are a COMPLETE date or date-time (`YYYY-MM-DD` or `YYYY-MM-DD HH:MM[:SS][.uuuuuu]`)
     * are shortened to `YYYY-MM-DD`; free text that merely starts with a date (e.g. "2024-01-01 Memoirs") is kept.
     *
     * @param mixed $val Raw field value to normalize
     *
     * @return mixed
     */
    private static function normalizeDiffValue(mixed $val): mixed
    {
        if (is_bool($val)) {
            return $val ? 1 : 0;
        }
        if ($val instanceof \DateTimeInterface) {
            return $val->format('Y-m-d');
        }
        if (is_object($val) && method_exists($val, '__toString')) {
            return self::truncateIfPureDate((string) $val);
        }
        if (is_array($val) && isset($val['date'])) {
            return self::truncateIfPureDate((string) $val['date']);
        }
        if (is_string($val)) {
            return self::truncateIfPureDate(trim($val));
        }

        return $val;
    }

    /**
     * Compares two normalized values without PHP loose numeric-string (`'01' == '1'`) or `0 == null` pitfalls.
     *
     * @param mixed $old Normalized old value
     * @param mixed $new Normalized new value
     *
     * @return bool True when the value meaningfully changed
     */
    private static function hasDiffChanged(mixed $old, mixed $new): bool
    {
        if (is_array($old) || is_array($new)) {
            return $old !== $new;
        }

        $oldStr = ($old === null || $old === '') ? '' : (string) $old;
        $newStr = ($new === null || $new === '') ? '' : (string) $new;

        return $oldStr !== $newStr;
    }

    /**
     * Returns `YYYY-MM-DD` when the string is a pure date / date-time, otherwise the string unchanged.
     *
     * @param string $str Candidate date or text string
     *
     * @return string
     */
    private static function truncateIfPureDate(string $str): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?)?$/', $str)) {
            return substr($str, 0, 10);
        }

        return $str;
    }

    /**
     * Inserts a new activity / audit trail record into the database.
     *
     * @param string                   $module   Module or table name (`biblio_books`, `biblio_authors`, `system`, etc.)
     * @param string                   $action   Action type (`create`, `update`, `delete`, `restore`, `purge`, `maintenance`)
     * @param int                      $recordId Target record ID
     * @param array<string,mixed>|null $details  Change details (`changes`, `new`, `name`, `stats`)
     * @return bool
     */
    public function logActivity(string $module, string $action, int $recordId, ?array $details = null): bool
    {
        $ipAddress = '127.0.0.1';
        try {
            $req = service('request');
            if ($req instanceof IncomingRequest) {
                $ipAddress = $req->getIPAddress();
            }
        } catch (\Throwable) {
            $ipAddress = '127.0.0.1';
        }

        $userId = function_exists('auth') ? auth()->id() : null;
        $data   = [
            'user_id'    => $userId,
            'module'     => $module,
            'action'     => $action,
            'record_id'  => $recordId,
            'details'    => AuditLogIntegrityLibrary::encodeProtectedDetails($this->db, $userId !== null ? (int) $userId : null, $module, $action, $recordId, $ipAddress, $details),
            'ip_address' => $ipAddress,
        ];

        return $this->insert($data) !== false;
    }

    /**
     * Fetches a filtered, paginated page of activity logs and the total count.
     *
     * @param list<string> $allowedModules Allowed `module` values
     * @param string       $module         Optional specific `module` filter
     * @param string       $action         Optional `action` filter
     * @param string       $search         Optional free-text search query
     * @param int          $page           1-based page number
     * @param int          $perPage        Records per page
     *
     * @return array{logs: list<ActivityLog>, total: int, page: int}
     */
    public function getFilteredLogsPage(array $allowedModules, string $module, string $action, string $search, int $page, int $perPage): array
    {
        if ($allowedModules === [] || ($module !== '' && ! in_array($module, $allowedModules, true))) {
            return ['logs' => [], 'total' => 0, 'page' => 1];
        }
        $perPage = min(max($perPage, 1), 100);

        $authTables      = config('Auth')->tables ?? [];
        $usersTable      = $authTables['users'] ?? 'shield_users';
        $identitiesTable = $authTables['identities'] ?? 'shield_auth_identities';

        $buildQuery = function () use ($allowedModules, $module, $action, $search, $usersTable, $identitiesTable) {
            $builder = $this->builder()
                ->select("activity_logs.*, {$usersTable}.username, {$identitiesTable}.secret as email")
                ->join($usersTable, "{$usersTable}.id = activity_logs.user_id", 'left')
                ->join(
                    $identitiesTable,
                    "{$identitiesTable}.user_id = activity_logs.user_id AND {$identitiesTable}.type = " . $this->db->escape('email_password'),
                    'left'
                )
                ->whereIn('activity_logs.module', $allowedModules);

            if ($module !== '') {
                $builder->where('activity_logs.module', $module);
            }
            if ($action !== '') {
                $builder->where('activity_logs.action', $action);
            }
            if ($search !== '') {
                $builder->groupStart()
                    ->like("{$usersTable}.username", $search)
                    ->orLike("{$identitiesTable}.secret", $search)
                    ->orLike('activity_logs.details', $search)
                    ->orLike('activity_logs.module', $search)
                    ->orLike('activity_logs.action', $search)
                    ->orLike('activity_logs.record_id', $search)
                    ->orLike('activity_logs.ip_address', $search)
                    ->groupEnd();
            }

            return $builder->orderBy('activity_logs.created_at', 'DESC')->orderBy('activity_logs.id', 'DESC');
        };

        $total   = (int) $buildQuery()->countAllResults();
        $maxPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page    = min(max(1, $page), $maxPage);
        $logs    = $buildQuery()->limit($perPage, ($page - 1) * $perPage)->get()->getResult($this->returnType);

        return ['logs' => $logs, 'total' => $total, 'page' => $page];
    }

    /**
     * Returns a user's recent activity log entries and total action count for the given modules.
     *
     * @param int          $userId  Target user ID
     * @param list<string> $modules Allowed `module` table names
     * @param int          $limit   Maximum number of recent log entries to return
     *
     * @return array{recentLogs: list<array{id: int, module: string, action: string, recordName: string, createdAt: string}>, userActionCount: int}
     */
    public function getUserRecentLogsSummary(int $userId, array $modules, int $limit = 5): array
    {
        if ($userId <= 0 || $modules === []) {
            return ['recentLogs' => [], 'userActionCount' => 0];
        }

        $userActionCount = (int) $this->builder()
            ->where('user_id', $userId)
            ->whereIn('module', $modules)
            ->countAllResults();

        $logRows = $this->builder()
            ->where('user_id', $userId)
            ->whereIn('module', $modules)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(min(max($limit, 1), 50))
            ->get()
            ->getResultArray();

        $recentLogs = [];
        foreach ($logRows as $arr) {
            $details    = json_decode((string) ($arr['details'] ?? '{}'), true);
            $newRow     = is_array($details['new'] ?? null) ? $details['new'] : [];
            $recordName = $details['name']
                ?? $newRow['name']
                ?? $newRow['bookName']
                ?? $newRow['authorName']
                ?? $newRow['categoryName']
                ?? $newRow['member_card_no']
                ?? ('#' . ($arr['record_id'] ?? ''));
            $recentLogs[] = [
                'id'         => (int) ($arr['id'] ?? 0),
                'module'     => (string) ($arr['module'] ?? ''),
                'action'     => (string) ($arr['action'] ?? ''),
                'recordName' => (string) $recordName,
                'createdAt'  => (string) ($arr['created_at'] ?? ''),
            ];
        }

        return [
            'recentLogs'      => $recentLogs,
            'userActionCount' => $userActionCount,
        ];
    }

    /**
     * Deletes activity log rows belonging to the given modules that are older than `$dateLimit`.
     *
     * @param list<string> $modules   Target `module` table names
     * @param string       $dateLimit Cutoff timestamp (`Y-m-d H:i:s`)
     *
     * @return int Number of deleted activity log rows
     */
    public function purgeLogsOlderThan(array $modules, string $dateLimit): int
    {
        if ($modules === []) {
            return 0;
        }

        $this->builder()
            ->whereIn('module', $modules)
            ->where('created_at <', $dateLimit)
            ->delete();

        return (int) $this->db->affectedRows();
    }

    /**
     * Sanitizes and truncates activity log filter parameters (`module`, `action`, `search`) from request input.
     *
     * @param array<string, mixed> $params Raw request parameters
     *
     * @return array{module: string, action: string, search: string}
     */
    public static function sanitizeLogFilterParams(array $params): array
    {
        $clean = static fn (string $key, int $max): string => is_scalar($params[$key] ?? null)
            ? mb_substr(trim((string) $params[$key]), 0, $max)
            : '';

        return [
            'module' => $clean('module', 100),
            'action' => $clean('action', 50),
            'search' => $clean('search', 200),
        ];
    }
}

