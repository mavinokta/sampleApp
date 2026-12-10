<?php

declare(strict_types=1);

namespace Modules\Sample\Libraries;

use CodeIgniter\Model;
use Config\Database;

/**
 * Self-contained audit trail logger and diff reader for the Sample module (`activity_logs`).
 */
final class SampleAuditLogger
{
    /**
     * In-memory snapshot buffer for pre-update/delete diffing.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $oldDataBuffer = [];

    /**
     * Returns whether the shared `activity_logs` table exists in the database.
     *
     * @return bool
     */
    public static function isAuditAvailable(): bool
    {
        try {
            return Database::connect()->tableExists('activity_logs');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Captures previous field values via a fresh lookup instance without mutating `$model`'s builder state.
     *
     * @param Model                $model          Source CI4 Model instance
     * @param array<string, mixed> $data           CI4 model event data (`id`, `data`, ...)
     * @param string               $table          Database table name
     * @param string               $primaryKey     Primary key column name
     * @param bool                 $useSoftDeletes Whether soft-deletes are enabled on the model
     *
     * @return array<string, mixed>
     */
    public static function captureOldDataFor(Model $model, array $data, string $table, string $primaryKey, bool $useSoftDeletes = true): array
    {
        if (! empty($data['id'])) {
            $ids        = is_array($data['id']) ? array_values($data['id']) : [$data['id']];
            $lookupFQCN = $model::class;
            /** @var Model $lookup */
            $lookup     = new $lookupFQCN($model->db);
            $oldRecords = $useSoftDeletes
                ? $lookup->withDeleted()->find($ids)
                : $lookup->find($ids);

            if (is_array($oldRecords)) {
                foreach ($oldRecords as $oldRecord) {
                    if (! $oldRecord) {
                        continue;
                    }
                    $oldArray = is_object($oldRecord) && method_exists($oldRecord, 'toArray')
                        ? $oldRecord->toArray()
                        : (array) $oldRecord;
                    $recId = $oldArray[$primaryKey] ?? (count($ids) === 1 ? $ids[0] : null);
                    if ($recId !== null) {
                        self::$oldDataBuffer[$table . '_' . $recId] = $oldArray;
                    }
                }
            }
        }

        return $data;
    }

    /**
     * Logs a `create` audit entry after a successful insert.
     *
     * @param string               $table Database table name
     * @param array<string, mixed> $data  CI4 model event data
     *
     * @return array<string, mixed>
     */
    public static function logInsertFor(string $table, array $data): array
    {
        if (($data['result'] ?? true) !== false && ! empty($data['id']) && self::isAuditAvailable()) {
            $id       = is_array($data['id']) ? (int) reset($data['id']) : (int) $data['id'];
            $rawNew   = is_array($data['data'] ?? null) ? $data['data'] : [];
            $cleanNew = [];
            foreach ($rawNew as $k => $v) {
                if (preg_match('/_at$/', (string) $k)) {
                    continue;
                }
                $cleanNew[$k] = $v;
            }
            self::writeAuditLog($table, 'create', $id, ['new' => $cleanNew]);
        }

        return $data;
    }

    /**
     * Logs an `update` audit diff entry after a successful update.
     *
     * @param string               $table         Database table name
     * @param array<string, mixed> $data          CI4 model event data
     * @param list<string>         $ignoredFields Ignored timestamp column names
     *
     * @return array<string, mixed>
     */
    public static function logUpdateFor(string $table, array $data, array $ignoredFields = []): array
    {
        if (empty($data['id'])) {
            return $data;
        }

        $ids = is_array($data['id']) ? $data['id'] : [$data['id']];
        if (($data['result'] ?? true) === false) {
            foreach ($ids as $id) {
                unset(self::$oldDataBuffer[$table . '_' . $id]);
            }

            return $data;
        }

        $new = is_array($data['data'] ?? null) ? $data['data'] : [];

        foreach ($ids as $id) {
            $old     = self::$oldDataBuffer[$table . '_' . $id] ?? null;
            $changes = [];
            if ($old && is_array($old)) {
                foreach ($new as $key => $newValue) {
                    if (in_array($key, $ignoredFields, true) || preg_match('/_at$/', (string) $key)) {
                        continue;
                    }
                    if (array_key_exists($key, $old)) {
                        $oldValue = $old[$key];
                        $normOld  = self::normalizeAuditValue($oldValue);
                        $normNew  = self::normalizeAuditValue($newValue);
                        if (($oldValue === null) !== ($newValue === null) || $normOld !== $normNew) {
                            $changes[$key] = [
                                'old' => $normOld,
                                'new' => $normNew,
                            ];
                        }
                    }
                }
            }

            if (! empty($changes) && self::isAuditAvailable()) {
                self::writeAuditLog($table, 'update', (int) $id, ['changes' => $changes]);
            }
            unset(self::$oldDataBuffer[$table . '_' . $id]);
        }

        return $data;
    }

    /**
     * Logs a `delete` audit entry after a successful delete.
     *
     * @param string               $table Database table name
     * @param array<string, mixed> $data  CI4 model event data
     *
     * @return array<string, mixed>
     */
    public static function logDeleteFor(string $table, array $data): array
    {
        if (empty($data['id'])) {
            return $data;
        }

        $ids = is_array($data['id']) ? $data['id'] : [$data['id']];
        if (($data['result'] ?? true) === false) {
            foreach ($ids as $id) {
                unset(self::$oldDataBuffer[$table . '_' . $id]);
            }

            return $data;
        }

        foreach ($ids as $id) {
            $old     = self::$oldDataBuffer[$table . '_' . $id] ?? null;
            $details = null;
            if (is_array($old)) {
                foreach ($old as $k => $v) {
                    if (in_array((string) $k, ['name', 'signature'], true) && ! empty($v)) {
                        $details = ['name' => (string) $v];
                        break;
                    }
                }
            }
            if (self::isAuditAvailable()) {
                self::writeAuditLog($table, 'delete', (int) $id, $details);
            }
            unset(self::$oldDataBuffer[$table . '_' . $id]);
        }

        return $data;
    }

    /**
     * Writes an audit log entry directly to the shared `activity_logs` table.
     *
     * @param string                    $module   Target module or table name
     * @param string                    $action   Action type (`create`, `update`, `delete`)
     * @param int                       $recordId Target record ID
     * @param array<string, mixed>|null $details  Extra details stored as JSON
     *
     * @return void
     */
    public static function writeAuditLog(string $module, string $action, int $recordId, ?array $details = null): void
    {
        try {
            $db = Database::connect();
            if (! $db->tableExists('activity_logs')) {
                return;
            }

            $userId = null;
            if (function_exists('auth')) {
                try {
                    $userId = auth()->id();
                } catch (\Throwable $e) {
                    $userId = null;
                }
            }

            $ipAddress = '127.0.0.1';
            try {
                $request   = service('request');
                $ipAddress = (string) ($request->getIPAddress() ?: '127.0.0.1');
            } catch (\Throwable $e) {
            }

            $row = [
                'user_id'    => $userId,
                'module'     => $module,
                'action'     => $action,
                'record_id'  => $recordId,
                'details'    => $details !== null
                    ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : null,
                'ip_address' => $ipAddress,
                'created_at' => date('Y-m-d H:i:s'),
            ];

            $db->table('activity_logs')->insert($row);
        } catch (\Throwable $e) {
            log_message('debug', 'SampleAuditLogger audit log skipped: ' . $e->getMessage());
        }
    }

    /**
     * Returns the full activity / change history of a record for the specified table.
     *
     * @param string $table    Target table name (`sample_items` or `sample_profiles`)
     * @param int    $recordId Record ID (`id`)
     * @param int    $limit    Maximum number of log entries (`1..100`)
     *
     * @return list<array<string, mixed>>
     */
    public static function getActivityHistoryFor(string $table, int $recordId, int $limit = 20): array
    {
        if (! self::isAuditAvailable()) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $db    = Database::connect();

        $builder = $db->table('activity_logs')
            ->select('activity_logs.*')
            ->where('module', $table)
            ->where('record_id', $recordId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limit);

        $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
        if ($db->tableExists($usersTable)) {
            $builder->select("{$usersTable}.username")
                ->join($usersTable, "{$usersTable}.id = activity_logs.user_id", 'left');
        }

        $rows = $builder->get()->getResultArray();
        foreach ($rows as &$row) {
            $details = ! empty($row['details'])
                ? (json_decode((string) $row['details'], true) ?? [])
                : [];
            if (! empty($details['changes']) && is_array($details['changes'])) {
                foreach ($details['changes'] as $f => $diff) {
                    if (is_array($diff)) {
                        $details['changes'][$f] = [
                            'old' => self::normalizeAuditValue($diff['old'] ?? ''),
                            'new' => self::normalizeAuditValue($diff['new'] ?? ''),
                        ];
                    }
                }
            }
            $row['details']  = $details;
            $row['username'] = $row['username'] ?? lang('Sample.view.system_user');
        }
        unset($row);

        return $rows;
    }

    /**
     * Normalizes a field value into a clean string for diff comparison and UI display.
     *
     * @param mixed $val Raw field value
     *
     * @return string
     */
    private static function normalizeAuditValue(mixed $val): string
    {
        if ($val === null) {
            return '';
        }
        if (is_bool($val)) {
            return $val ? '1' : '0';
        }
        if ($val instanceof \DateTimeInterface) {
            $time = $val->format('H:i:s');

            return $time === '00:00:00' ? $val->format('Y-m-d') : $val->format('Y-m-d H:i:s');
        }
        if (is_array($val)) {
            if (isset($val['date'])) {
                $dateStr = (string) $val['date'];

                return str_contains($dateStr, '00:00:00') ? substr($dateStr, 0, 10) : substr($dateStr, 0, 19);
            }

            return json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }
        if (is_object($val) && method_exists($val, '__toString')) {
            return trim((string) $val);
        }

        return trim((string) $val);
    }
}
