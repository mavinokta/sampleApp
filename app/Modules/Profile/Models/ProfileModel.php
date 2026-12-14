<?php

declare(strict_types=1);

namespace Modules\Profile\Models;

use CodeIgniter\Model;
use Modules\Profile\Libraries\ProfileAuditAndIdentityLibrary;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\UserMng\Models\UserModel;

/**
 * Core Account Profile Model Class (Clean Core & Biblio Gold Standard)
 *
 * - Primary Key (`id`) is excluded from `$allowedFields` to prevent mass-assignment vulnerabilities.
 * - Delegates audit, note-masking (`CWE-200`), and identity resolution to `ProfileAuditAndIdentityLibrary`.
 * - Module-specific profile extensions (`rx_user_profiles`, `biblio_user_profiles`, etc.) are managed via `ModuleManager`.
 */
final class ProfileModel extends Model
{
    /**
     * In-memory snapshot buffer for computing `old -> new` audit diffs across callbacks.
     *
     * @var array<string, array<string, mixed>>
     */
    protected static array $oldDataBuffer = [];

    /**
     * Database table name.
     *
     * @var string
     */
    protected $table = 'profiles';

    /**
     * Primary key column name.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Whether the primary key uses auto-increment.
     *
     * @var bool
     */
    protected $useAutoIncrement = true;

    /**
     * Default row return type.
     *
     * @var string
     */
    protected $returnType = 'object';

    /**
     * Whether soft deletes are enabled.
     *
     * @var bool
     */
    protected $useSoftDeletes = false;

    /**
     * Whether mass-assignment field protection is enabled.
     *
     * @var bool
     */
    protected $protectFields = true;

    /**
     * `id` (PK) and automatic timestamps (`created_at`, `updated_at`)
     * are excluded from `$allowedFields` per the Official CI4 User Guide (`models/model.html#allowedfields`).
     *
     * @var list<string>
     */
    protected $allowedFields = [
        'user_id',
        'first_name',
        'last_name',
        'full_name',
        'phone_country_code',
        'phone',
        'age',
        'gender',
        'country',
        'city',
        'nationality',
        'image',
        'notes',
    ];

    /**
     * Whether automatic timestamps are enabled.
     *
     * @var bool
     */
    protected $useTimestamps = true;

    /**
     * Timestamp column format.
     *
     * @var string
     */
    protected $dateFormat = 'datetime';

    /**
     * Created timestamp column name.
     *
     * @var string
     */
    protected $createdField = 'created_at';

    /**
     * Updated timestamp column name.
     *
     * @var string
     */
    protected $updatedField = 'updated_at';

    /**
     * Callbacks executed before insert.
     *
     * @var list<string>
     */
    protected $beforeInsert = ['ensureUniqueUser'];

    /**
     * Callbacks executed after insert.
     *
     * @var list<string>
     */
    protected $afterInsert = ['logInsert'];

    /**
     * Callbacks executed before update.
     *
     * @var list<string>
     */
    protected $beforeUpdate = ['ensureUniqueUser', 'captureOldData'];

    /**
     * Callbacks executed after update.
     *
     * @var list<string>
     */
    protected $afterUpdate = ['logUpdate'];

    /**
     * Callbacks executed before delete.
     *
     * @var list<string>
     */
    protected $beforeDelete = ['captureOldData'];

    /**
     * Callbacks executed after delete.
     *
     * @var list<string>
     */
    protected $afterDelete = ['logDelete'];

    /**
     * Ensures that each user can only have a single profile row without mutating the shared query builder.
     *
     * @param array<string, mixed> $data CI4 model event data
     *
     * @return array<string, mixed>
     */
    protected function ensureUniqueUser(array $data): array
    {
        if (! isset($data['data']['user_id'])) {
            return $data;
        }

        // Skip builder-level updates (`$data['id'] === null`) so we do not match the target row itself;
        // the `UNIQUE KEY unique_user (user_id)` DB constraint still enforces uniqueness atomically.
        if (array_key_exists('id', $data) && $data['id'] === null) {
            return $data;
        }

        $reader = (new self($this->db))->allowCallbacks(false)
            ->where('user_id', $data['data']['user_id']);

        if (! empty($data['id'])) {
            $ids = is_array($data['id']) ? array_values($data['id']) : [$data['id']];
            $reader->whereNotIn($this->primaryKey, $ids);
        }

        if ($reader->first() !== null) {
            throw new \RuntimeException(lang('Profile.profile.exists'));
        }

        return $data;
    }

    /**
     * Finds a profile row by its associated Shield user ID (`user_id`).
     *
     * @param int|string $userId Target Shield user ID
     *
     * @return object|null
     */
    public function findByUserId(int|string $userId): ?object
    {
        $row = $this->where('user_id', (int) $userId)->first();

        return is_object($row) ? $row : null;
    }

    /**
     * Returns all profile rows ordered alphabetically by full name (`full_name ASC`).
     *
     * @return list<object>
     */
    public function getOrderedOwners(): array
    {
        return $this->orderBy('full_name', 'ASC')->findAll();
    }

    /**
     * Prepares a profile object for HTML and Vue 3 SPA clients with avatar URLs and `CWE-200` note masking.
     *
     * @param object|null $profile   Profile row object
     * @param bool|null   $maskNotes Optional explicit override; defaults to fail-closed actor check
     *
     * @return object|null
     */
    public function formatForClient(?object $profile, ?bool $maskNotes = null): ?object
    {
        if (! $profile) {
            return null;
        }

        $clientProfile                  = clone $profile;
        $img                            = (string) ($clientProfile->image ?? '');
        $clientProfile->profileImageUrl = $img !== '' ? ProfileImageStorage::url($img) : null;
        $clientProfile->profileThumbUrl = $img !== '' ? ProfileImageStorage::thumbUrl($img) : null;

        $shouldMask = $maskNotes ?? ! ProfileAuditAndIdentityLibrary::canActorSeeAdminNotes();
        if ($shouldMask && property_exists($clientProfile, 'notes')) {
            $clientProfile->notes = null;
        }

        return $clientProfile;
    }

    /**
     * Atomically deletes the profile row, Shield user account, pending verifications,
     * active sessions/tokens, device records, contextual settings, and profile avatar
     * by delegating to `UserModel::deleteUserAccount()` as the single source of truth.
     *
     * @param int|string $profileId Profile primary key
     *
     * @return bool
     */
    public function deleteUserAccount(int|string $profileId): bool
    {
        $account = $this->find($profileId);
        if (! $account) {
            log_message('error', 'Error deleting user account: Account not found');

            return false;
        }

        $targetUserId = (int) ($account->user_id ?? 0);

        return (new UserModel())->deleteUserAccount($targetUserId, (int) $profileId);
    }

    /**
     * Normalizes a scalar/date value for audit comparison (kept for reflection test parity).
     *
     * @param mixed $val Field value
     *
     * @return mixed
     */
    private function normalizeValue(mixed $val): mixed
    {
        return ProfileAuditAndIdentityLibrary::normalizeAuditValue($val);
    }

    /**
     * Model callback (`beforeUpdate` / `beforeDelete`): snapshots affected rows for diffing.
     *
     * @param array<string, mixed> $data CI4 model event data
     *
     * @return array<string, mixed>
     */
    protected function captureOldData(array $data): array
    {
        if (! empty($data['id'])) {
            $ids        = is_array($data['id']) ? array_values($data['id']) : [$data['id']];
            $reader     = (new self($this->db))->allowCallbacks(false);
            $oldRecords = ! empty($this->useSoftDeletes) ? $reader->withDeleted()->find($ids) : $reader->find($ids);

            if (is_array($oldRecords)) {
                $pk = $this->primaryKey ?? 'id';
                foreach ($oldRecords as $oldRecord) {
                    if (! $oldRecord) {
                        continue;
                    }
                    $oldArray = is_object($oldRecord) && method_exists($oldRecord, 'toArray')
                        ? $oldRecord->toArray()
                        : (array) $oldRecord;
                    $recId = $oldArray[$pk] ?? (count($ids) === 1 ? $ids[0] : null);
                    if ($recId !== null) {
                        self::$oldDataBuffer[$this->table . '_' . $recId] = $oldArray;
                    }
                }
            }
        }

        return $data;
    }

    /**
     * Model callback (`afterInsert`): writes a `create` audit log entry.
     *
     * @param array<string, mixed> $data CI4 model event data
     *
     * @return array<string, mixed>
     */
    protected function logInsert(array $data): array
    {
        $db = $this->db;
        if (! empty($data['id']) && ProfileAuditAndIdentityLibrary::isAuditAvailable($db)) {
            $rawNew   = $data['data'] ?? [];
            $cleanNew = [];
            if (is_array($rawNew)) {
                foreach ($rawNew as $k => $v) {
                    if (! in_array((string) $k, ['created_at', 'updated_at', 'deleted_at'], true)) {
                        $cleanNew[$k] = $v;
                    }
                }
            }
            ProfileAuditAndIdentityLibrary::writeProfileActivityLog($db, $this->table, 'create', (int) $data['id'], ['new' => $cleanNew]);
        }

        return $data;
    }

    /**
     * Model callback (`afterUpdate`): logs changed columns per updated profile record.
     *
     * @param array<string, mixed> $data CI4 model event data
     *
     * @return array<string, mixed>
     */
    protected function logUpdate(array $data): array
    {
        if (empty($data['id'])) {
            return $data;
        }

        $db            = $this->db;
        $ids           = is_array($data['id']) ? $data['id'] : [$data['id']];
        $new           = $data['data'] ?? [];
        $ignoredFields = array_merge(array_filter([$this->createdField ?? null, $this->updatedField ?? null]), ['created_at', 'updated_at', 'deleted_at']);

        foreach ($ids as $id) {
            $old     = self::$oldDataBuffer[$this->table . '_' . $id] ?? null;
            $changes = [];
            if ($old && is_array($old) && is_array($new)) {
                foreach ($new as $key => $newValue) {
                    if (in_array($key, $ignoredFields, true) || ! array_key_exists($key, $old)) {
                        continue;
                    }
                    $normOld          = $this->normalizeValue($old[$key]);
                    $normNew          = $this->normalizeValue($newValue);
                    $bothScalarOrNull = (is_scalar($normOld) || $normOld === null) && (is_scalar($normNew) || $normNew === null);
                    $hasChanged       = $bothScalarOrNull
                        ? ((string) ($normOld ?? '') !== (string) ($normNew ?? ''))
                        : ($normOld !== $normNew);
                    if ($hasChanged) {
                        $changes[$key] = ['old' => $normOld, 'new' => $normNew];
                    }
                }
            }
            if ($changes !== []) {
                ProfileAuditAndIdentityLibrary::writeProfileActivityLog($db, $this->table, 'update', (int) $id, ['changes' => $changes]);
            }
            unset(self::$oldDataBuffer[$this->table . '_' . $id]);
        }

        return $data;
    }

    /**
     * Model callback (`afterDelete`): logs a `delete` entry per deleted record.
     *
     * @param array<string, mixed> $data CI4 model event data
     *
     * @return array<string, mixed>
     */
    protected function logDelete(array $data): array
    {
        if (! empty($data['id'])) {
            $db  = $this->db;
            $ids = is_array($data['id']) ? $data['id'] : [$data['id']];
            foreach ($ids as $id) {
                $old     = self::$oldDataBuffer[$this->table . '_' . $id] ?? null;
                $details = (is_array($old) && ! empty($old['full_name'])) ? ['name' => (string) $old['full_name']] : null;
                ProfileAuditAndIdentityLibrary::writeProfileActivityLog($db, $this->table, 'delete', (int) $id, $details);
                unset(self::$oldDataBuffer[$this->table . '_' . $id]);
            }
        }

        return $data;
    }

    /**
     * Returns masked activity/change history entries for a profile record.
     *
     * @param int       $recordId  Profile record ID (`id`)
     * @param int       $limit     Maximum entries to return (`1..100`)
     * @param bool|null $maskNotes Optional explicit override for admin note masking
     *
     * @return list<array<string, mixed>>
     */
    public function getActivityHistory(int $recordId, int $limit = 20, ?bool $maskNotes = null): array
    {
        return ProfileAuditAndIdentityLibrary::getActivityHistory($this->db, $this->table, $recordId, $limit, $maskNotes);
    }

    /**
     * Logs a security-sensitive profile event (`password_changed`, `email_changed`, etc.).
     *
     * @param int                  $profileId Profile primary key
     * @param string               $eventKey  Security event identifier
     * @param array<string, mixed> $extra     Additional diff/context metadata
     *
     * @return void
     */
    public function logSecurityEvent(int $profileId, string $eventKey, array $extra = []): void
    {
        if ($profileId <= 0) {
            return;
        }

        ProfileAuditAndIdentityLibrary::writeProfileActivityLog(
            $this->db,
            'profiles',
            'update',
            $profileId,
            array_merge(['event' => $eventKey], $extra)
        );
    }

    /**
     * Resolves the user's email address from Shield entity or `shield_auth_identities`.
     *
     * @param object $user Shield user entity or row object
     *
     * @return string
     */
    public function resolveUserEmail(object $user): string
    {
        return ProfileAuditAndIdentityLibrary::resolveUserEmail($this->db, $user);
    }

    /**
     * Resolves Google OAuth 2.0 connection metadata for the given user.
     *
     * @param object $user Shield user entity or row object
     *
     * @return array{connected: bool, name: string|null, email: string|null, picture: string|null, linked_at: string|null}
     */
    public function getGoogleIdentityData(object $user): array
    {
        return ProfileAuditAndIdentityLibrary::getGoogleIdentityData($this->db, $user);
    }

    /**
     * Retrieves recent login attempts (`shield_auth_logins`) for the user.
     *
     * @param int    $userId    Target Shield user ID
     * @param string $userEmail Resolved user email
     * @param int    $limit     Maximum rows to return
     *
     * @return list<array<string, mixed>>
     */
    public function getUserLoginHistory(int $userId, string $userEmail, int $limit = 10): array
    {
        return ProfileAuditAndIdentityLibrary::getUserLoginHistory($this->db, $userId, $userEmail, $limit);
    }

    /**
     * Fetches the user's legal consent audit logs from `activity_logs`.
     *
     * @param int $userId Target Shield user ID
     * @param int $limit  Maximum rows to return
     *
     * @return list<array<string, mixed>>
     */
    public function getUserLegalConsentLogs(int $userId, int $limit = 25): array
    {
        return ProfileAuditAndIdentityLibrary::getUserLegalConsentLogs($this->db, $userId, $limit);
    }
}
