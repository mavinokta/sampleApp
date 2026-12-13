<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use CodeIgniter\Database\BaseConnection;
use Modules\ModuleMng\Libraries\AuditLogIntegrityLibrary;

/**
 * ProfileAuditAndIdentityLibrary
 *
 * Encapsulates profile activity audit logging, note-masking rules (`CWE-200`),
 * Shield email/Google OAuth identity lookups, local password presence checks,
 * login history queries, and legal consent log queries for `ProfileModel`.
 */
final class ProfileAuditAndIdentityLibrary
{
    /**
     * Checks whether the acting user is allowed to view internal admin `profiles.notes`.
     * Fails closed to `false` when no actor can be resolved or permissions are absent.
     *
     * @param object|null $actor Optional Shield user entity override
     *
     * @return bool
     */
    public static function canActorSeeAdminNotes(?object $actor = null): bool
    {
        if ($actor === null && function_exists('auth')) {
            try {
                $actor = auth()->loggedIn() ? auth()->user() : null;
            } catch (\Throwable $e) {
                $actor = null;
            }
        }

        if ($actor === null) {
            return false;
        }

        if (method_exists($actor, 'inGroup') && $actor->inGroup('superadmin')) {
            return true;
        }

        return method_exists($actor, 'can')
            && ($actor->can('usermng.view') || $actor->can('usermng.action'));
    }

    /**
     * Checks whether the central `activity_logs` table is available.
     *
     * @param BaseConnection $db Active database connection
     *
     * @return bool
     */
    public static function isAuditAvailable(BaseConnection $db): bool
    {
        try {
            return $db->tableExists('activity_logs');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Inserts one integrity-protected row into `activity_logs`.
     *
     * @param BaseConnection            $db       Active database connection
     * @param string                    $module   Log module key
     * @param string                    $action   Action identifier (`create`, `update`, `delete`, ...)
     * @param int                       $recordId Target record ID
     * @param array<string, mixed>|null $details  Extra JSON details
     *
     * @return void
     */
    public static function writeProfileActivityLog(
        BaseConnection $db,
        string $module,
        string $action,
        int $recordId,
        ?array $details = null
    ): void {
        if (! self::isAuditAvailable($db)) {
            return;
        }

        try {
            $userId = (function_exists('auth') && auth()->loggedIn()) ? auth()->id() : null;
            $ipAddr = '127.0.0.1';
            try {
                $ipAddr = (string) (service('request')->getIPAddress() ?: '127.0.0.1');
            } catch (\Throwable $e) {
            }

            $encodedDetails = AuditLogIntegrityLibrary::encodeProtectedDetails(
                $db,
                $userId !== null ? (int) $userId : null,
                $module,
                $action,
                $recordId,
                $ipAddr,
                $details
            );

            $db->table('activity_logs')->insert([
                'user_id'    => $userId,
                'module'     => $module,
                'action'     => $action,
                'record_id'  => $recordId,
                'details'    => $encodedDetails,
                'ip_address' => $ipAddr,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[Profile] Audit log error: ' . $e->getMessage());
        }
    }

    /**
     * Normalizes a field value for audit comparison and display.
     * Only pure date or datetime strings are shortened to `YYYY-MM-DD`.
     *
     * @param mixed $val Raw field value
     *
     * @return mixed Normalized scalar/value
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
     * Truncates a string to `YYYY-MM-DD` when it represents a pure date or timestamp.
     *
     * @param string $str Input string
     *
     * @return string
     */
    public static function truncateIfPureDate(string $str): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?)?$/', $str)) {
            return substr($str, 0, 10);
        }

        return $str;
    }

    /**
     * Fetches activity history entries for a profile record, masking admin-only `notes` changes when required.
     *
     * @param BaseConnection $db        Active database connection
     * @param string         $table     Profile table name (`profiles`)
     * @param int            $recordId  Profile record primary key
     * @param int            $limit     Maximum rows to fetch (`1..100`)
     * @param bool|null      $maskNotes Explicit override; defaults to fail-closed actor note check
     *
     * @return list<array<string, mixed>>
     */
    public static function getActivityHistory(
        BaseConnection $db,
        string $table,
        int $recordId,
        int $limit = 20,
        ?bool $maskNotes = null
    ): array {
        if ($recordId <= 0 || ! self::isAuditAvailable($db)) {
            return [];
        }

        $shouldMask = $maskNotes ?? ! self::canActorSeeAdminNotes();
        $limit      = max(1, min(100, $limit));
        $builder    = $db->table('activity_logs')
            ->select('activity_logs.*')
            ->where('module', $table)
            ->where('record_id', $recordId)
            ->orderBy('created_at', 'DESC')
            ->limit($limit);

        $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
        if ($db->tableExists($usersTable)) {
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

            if ($shouldMask) {
                if (isset($details['changes']) && is_array($details['changes'])) {
                    unset($details['changes']['notes']);
                }
                if (isset($details['new']) && is_array($details['new'])) {
                    unset($details['new']['notes']);
                }
                if (isset($details['old']) && is_array($details['old'])) {
                    unset($details['old']['notes']);
                }
                $isProfileUpdate = ($row['module'] ?? '') === $table && ($row['action'] ?? '') === 'update';
                if ($isProfileUpdate && isset($details['changes']) && is_array($details['changes']) && $details['changes'] === [] && empty($details['event'])) {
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
            $row['username'] = $row['username'] ?? lang('Profile.audit_system_user');
            $filteredRows[]  = $row;
        }

        return $filteredRows;
    }

    /**
     * Resolves the user's email address from the Shield entity or `shield_auth_identities`.
     *
     * @param BaseConnection $db   Active database connection
     * @param object         $user Shield user entity or row object
     *
     * @return string
     */
    public static function resolveUserEmail(BaseConnection $db, object $user): string
    {
        $identitiesTable = config('Auth')->tables['identities'] ?? 'shield_auth_identities';
        $userEmail       = '';

        if (method_exists($user, 'getEmail') && ! empty($user->getEmail())) {
            $userEmail = (string) $user->getEmail();
        }
        if ($userEmail === '' && $db->tableExists($identitiesTable)) {
            $emailIdent = $db->table($identitiesTable)
                ->where('user_id', $user->id)
                ->where('type', 'email_password')
                ->get()
                ->getRow();
            $userEmail = $emailIdent ? (string) ($emailIdent->secret ?? '') : '';
        }
        if ($userEmail === '' && ! empty($user->email)) {
            $userEmail = (string) $user->email;
        }
        if (method_exists($user, 'setEmail')) {
            $user->setEmail($userEmail);
        }
        $user->email = $userEmail;

        return $userEmail;
    }

    /**
     * Checks whether the user has a non-empty local password hash (`email_password` identity `secret2`).
     *
     * @param BaseConnection $db     Active database connection
     * @param int            $userId Target Shield user ID
     *
     * @return bool
     */
    public static function hasLocalPassword(BaseConnection $db, int $userId): bool
    {
        $identitiesTable = config('Auth')->tables['identities'] ?? 'shield_auth_identities';
        if ($userId <= 0 || ! $db->tableExists($identitiesTable)) {
            return false;
        }

        $identity = $db->table($identitiesTable)
            ->select('secret2')
            ->where('user_id', $userId)
            ->where('type', 'email_password')
            ->get()
            ->getRow();

        return $identity !== null && trim((string) ($identity->secret2 ?? '')) !== '';
    }

    /**
     * Resolves Google OAuth 2.0 connection metadata for the given user.
     *
     * @param BaseConnection $db   Active database connection
     * @param object         $user Shield user entity or row object
     *
     * @return array{connected: bool, name: string|null, email: string|null, picture: string|null, linked_at: string|null}
     */
    public static function getGoogleIdentityData(BaseConnection $db, object $user): array
    {
        $identitiesTable = config('Auth')->tables['identities'] ?? 'shield_auth_identities';
        $googleIdentity  = null;

        if (method_exists($user, 'getIdentity')) {
            $googleIdentity = $user->getIdentity('google');
        } elseif ($db->tableExists($identitiesTable)) {
            $googleIdentity = $db->table($identitiesTable)
                ->where('user_id', $user->id)
                ->where('type', 'google')
                ->get()
                ->getRow();
        }

        if ($googleIdentity) {
            $extra = json_decode((string) ($googleIdentity->extra ?? '{}'), true) ?: [];
            $resolvedEmail = null;
            if (isset($extra['email'])) {
                $resolvedEmail = (string) $extra['email'];
            } elseif (isset($googleIdentity->secret)) {
                $resolvedEmail = (string) $googleIdentity->secret;
            }

            return [
                'connected' => true,
                'name'      => (string) ($googleIdentity->name ?: ($extra['name'] ?? lang('Profile.google_account'))),
                'email'     => $resolvedEmail,
                'picture'   => isset($extra['picture']) ? (string) $extra['picture'] : null,
                'linked_at' => isset($googleIdentity->created_at) ? (string) $googleIdentity->created_at : null,
            ];
        }

        return [
            'connected' => false,
            'name'      => null,
            'email'     => null,
            'picture'   => null,
            'linked_at' => null,
        ];
    }

    /**
     * Retrieves recent login attempts (`shield_auth_logins`) for the user.
     *
     * @param BaseConnection $db        Active database connection
     * @param int            $userId    Target Shield user ID
     * @param string         $userEmail Resolved user email
     * @param int            $limit     Maximum rows to return
     *
     * @return list<array<string, mixed>>
     */
    public static function getUserLoginHistory(
        BaseConnection $db,
        int $userId,
        string $userEmail,
        int $limit = 10
    ): array {
        if ($userId <= 0) {
            return [];
        }

        try {
            $loginsTable = config('Auth')->tables['logins'] ?? 'shield_auth_logins';
            if (! $db->tableExists($loginsTable)) {
                return [];
            }

            $limit   = max(1, min(50, $limit));
            $builder = $db->table($loginsTable)
                ->groupStart()
                    ->where('user_id', $userId);
            if ($userEmail !== '') {
                $builder->orWhere('identifier', $userEmail);
            }
            $rows = $builder->groupEnd()
                ->orderBy('date', 'DESC')
                ->limit($limit)
                ->get()
                ->getResultArray();

            $result = [];
            foreach ($rows as $r) {
                $ua       = (string) ($r['user_agent'] ?? '');
                $result[] = [
                    'id'        => (int) ($r['id'] ?? 0),
                    'ipAddress' => (string) ($r['ip_address'] ?? '127.0.0.1'),
                    'userAgent' => mb_substr($ua, 0, 120),
                    'date'      => (string) ($r['date'] ?? ''),
                    'success'   => (bool) ($r['success'] ?? false),
                ];
            }

            return $result;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Fetches the user's legal consent audit logs from `activity_logs`.
     *
     * @param BaseConnection $db     Active database connection
     * @param int            $userId Target user ID
     * @param int            $limit  Maximum rows to return (`1..100`)
     *
     * @return list<array<string, mixed>>
     */
    public static function getUserLegalConsentLogs(BaseConnection $db, int $userId, int $limit = 25): array
    {
        if ($userId <= 0 || ! self::isAuditAvailable($db)) {
            return [];
        }

        return $db->table('activity_logs')
            ->groupStart()
                ->where('module', 'legal_consent')
                ->where('user_id', $userId)
            ->groupEnd()
            ->orGroupStart()
                ->where('module', 'legalmng')
                ->where('action', 'legal_consent')
                ->groupStart()
                    ->where('user_id', $userId)
                    ->orWhere('record_id', $userId)
                ->groupEnd()
            ->groupEnd()
            ->orderBy('created_at', 'DESC')
            ->limit(max(1, min(100, $limit)))
            ->get()
            ->getResultArray();
    }
}
