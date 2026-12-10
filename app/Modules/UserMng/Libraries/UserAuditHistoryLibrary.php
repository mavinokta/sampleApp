<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\ModuleMng\Libraries\AuditLogIntegrityLibrary;

/**
 * UserAuditHistoryLibrary — UserMng Audit Logging & History Formatter.
 *
 * Encapsulates `activity_logs` persistence and diff normalization for `UserModel`
 * while keeping `UserModel` slim and focused on Shield user queries.
 */
final class UserAuditHistoryLibrary
{
    /**
     * Checks whether the `activity_logs` table is available on the active connection.
     *
     * @param BaseConnection|null $db Active database connection
     *
     * @return bool
     */
    public static function isAuditAvailable(?BaseConnection $db = null): bool
    {
        try {
            $conn = $db ?? Database::connect();

            return $conn->tableExists('activity_logs');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Writes a user management action entry into `activity_logs`.
     *
     * @param BaseConnection|null       $db      Active database connection
     * @param string                    $action  Action type (`create`, `update`, `delete`, `status`, ...)
     * @param int                       $userId  Target Shield user ID
     * @param array<string, mixed>|null $details Old/new values or description details
     *
     * @return void
     */
    public static function logUserActivity(
        ?BaseConnection $db,
        string $action,
        int $userId,
        ?array $details = null
    ): void {
        if ($userId <= 0 || ! self::isAuditAvailable($db)) {
            return;
        }

        try {
            $conn        = $db ?? Database::connect();
            $actorUserId = (function_exists('auth') && auth()->loggedIn()) ? auth()->id() : null;
            $ipAddr      = '127.0.0.1';
            try {
                $ipAddr = (string) (service('request')->getIPAddress() ?: '127.0.0.1');
            } catch (\Throwable $e) {
                // Keep CLI/test fallback IP when HTTP request service is unavailable
            }

            $detailsJson = AuditLogIntegrityLibrary::encodeProtectedDetails(
                $conn,
                $actorUserId !== null ? (int) $actorUserId : null,
                'shield_users',
                $action,
                $userId,
                $ipAddr,
                $details
            );

            $row = [
                'user_id'    => $actorUserId,
                'module'     => 'shield_users',
                'action'     => $action,
                'record_id'  => $userId,
                'details'    => $detailsJson,
                'ip_address' => $ipAddr,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            $conn->table('activity_logs')->insert($row);
        } catch (\Throwable $e) {
            log_message('error', 'UserAuditHistoryLibrary::logUserActivity error: ' . $e->getMessage());
        }
    }

    /**
     * Normalizes a scalar, array, or DateTime value for audit log diff presentation.
     *
     * @param mixed $val Raw field value
     *
     * @return mixed
     */
    public static function normalizeAuditValue(mixed $val): mixed
    {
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
     * Returns the merged audit trail of a user from `shield_users` and `profiles` logs, newest first.
     *
     * @param BaseConnection|null $db        Active database connection
     * @param int                 $userId    Target Shield user ID
     * @param int|null            $profileId Related profile ID (`profiles.id`)
     * @param int                 $limit     Maximum number of entries (1..100)
     * @param bool                $maskNotes Whether to redact admin notes and notes-only profile rows
     *
     * @return list<array<string, mixed>>
     */
    public static function getUserActivityHistory(
        ?BaseConnection $db,
        int $userId,
        ?int $profileId = null,
        int $limit = 20,
        bool $maskNotes = false
    ): array {
        if (! self::isAuditAvailable($db) || $userId <= 0) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $conn  = $db ?? Database::connect();

        $builder = $conn->table('activity_logs')
            ->select('activity_logs.*')
            ->groupStart()
                ->groupStart()
                    ->where('module', 'shield_users')
                    ->where('record_id', $userId)
                ->groupEnd();

        if ($profileId !== null && $profileId > 0) {
            $builder->orGroupStart()
                ->where('module', 'profiles')
                ->where('record_id', $profileId)
            ->groupEnd();
        }

        $builder->groupEnd()
            ->orderBy('created_at', 'DESC')
            ->limit($limit);

        $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
        if ($conn->tableExists($usersTable)) {
            $builder->select("{$usersTable}.username")
                ->join($usersTable, "{$usersTable}.id = activity_logs.user_id", 'left');
        }

        $rows         = $builder->get()->getResultArray();
        $filteredRows = [];

        foreach ($rows as $row) {
            $details = ! empty($row['details'])
                ? (json_decode((string) $row['details'], true) ?? [])
                : [];
            if (! is_array($details)) {
                $details = [];
            }

            if ($maskNotes) {
                if (isset($details['changes']) && is_array($details['changes'])) {
                    unset($details['changes']['notes']);
                }
                if (isset($details['new']) && is_array($details['new'])) {
                    unset($details['new']['notes']);
                }
                if (isset($details['old']) && is_array($details['old'])) {
                    unset($details['old']['notes']);
                }
                $isProfileUpdate = ($row['module'] ?? '') === 'profiles' && ($row['action'] ?? '') === 'update';
                if ($isProfileUpdate && isset($details['changes']) && is_array($details['changes']) && $details['changes'] === []) {
                    continue;
                }
            }

            if (! empty($details['changes']) && is_array($details['changes'])) {
                foreach ($details['changes'] as $f => $diff) {
                    if (is_array($diff)) {
                        $oldVal = self::normalizeAuditValue($diff['old'] ?? '');
                        $newVal = self::normalizeAuditValue($diff['new'] ?? '');
                        $details['changes'][$f] = [
                            'old' => is_array($oldVal) ? json_encode($oldVal, JSON_UNESCAPED_UNICODE) : (string) $oldVal,
                            'new' => is_array($newVal) ? json_encode($newVal, JSON_UNESCAPED_UNICODE) : (string) $newVal,
                        ];
                    }
                }
            }
            $row['details']  = $details;
            $row['username'] = $row['username'] ?? lang('UserMng.audit_system_user');
            $filteredRows[]  = $row;
        }

        return $filteredRows;
    }

    /**
     * Truncates a pure ISO date or datetime string to `YYYY-MM-DD`.
     *
     * @param string $str Input string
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
}
