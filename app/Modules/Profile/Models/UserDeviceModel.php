<?php

declare(strict_types=1);

namespace Modules\Profile\Models;

use CodeIgniter\Model;
use Modules\Profile\Entities\UserDevice;

/**
 * UserDeviceModel (`user_devices` table).
 *
 * Encapsulates indexed device lookup, upsert, logout cleanup, revocation tombstones,
 * active-device eviction, and one-time lazy migration from legacy `settings` JSON blobs.
 */
final class UserDeviceModel extends Model
{
    /**
     * Maximum number of revoked tombstone rows retained per user.
     *
     * @var int
     */
    public const MAX_REVOKED_TOMBSTONES = 50;

    /**
     * Database table name.
     *
     * @var string
     */
    protected $table = 'user_devices';

    /**
     * Primary key column name.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Whether primary key uses auto-increment.
     *
     * @var bool
     */
    protected $useAutoIncrement = true;

    /**
     * Default row return type.
     *
     * @var string
     */
    protected $returnType = UserDevice::class;

    /**
     * Whether soft deletes are enabled.
     *
     * @var bool
     */
    protected $useSoftDeletes = false;

    /**
     * Whether mass-assignment field protection is active.
     *
     * @var bool
     */
    protected $protectFields = true;

    /**
     * Mass-assignable columns (PK and automatic timestamps excluded).
     *
     * @var list<string>
     */
    protected $allowedFields = [
        'user_id',
        'device_id',
        'session_id',
        'remember_selector',
        'device_name',
        'device_icon',
        'ip_address',
        'user_agent',
        'last_active_at',
        'revoked_at',
    ];

    /**
     * Whether automatic timestamps are enabled.
     *
     * @var bool
     */
    protected $useTimestamps = true;

    /**
     * Timestamp column date format.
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
     * Finds a single device row by the unique `(user_id, device_id)` index.
     *
     * @param int    $userId   Target Shield user ID
     * @param string $deviceId Session device identifier (`dev_*`)
     *
     * @return UserDevice|null
     */
    public function findByUserAndDevice(int $userId, string $deviceId): ?UserDevice
    {
        if ($userId <= 0 || $deviceId === '') {
            return null;
        }

        $row = $this->where('user_id', $userId)
            ->where('device_id', $deviceId)
            ->first();

        return $row instanceof UserDevice ? $row : null;
    }

    /**
     * Returns all non-revoked (`revoked_at IS NULL`) devices for the user ordered by latest activity.
     *
     * @param int $userId Target Shield user ID
     *
     * @return list<UserDevice>
     */
    public function findActiveByUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $rows = $this->where('user_id', $userId)
            ->where('revoked_at IS NULL', null, false)
            ->orderBy('last_active_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Inserts or updates an active device row for `(user_id, device_id)`, handling concurrent inserts safely.
     *
     * @param int                  $userId     Target Shield user ID
     * @param string               $deviceId   Session device identifier
     * @param array<string, mixed> $attributes Column values to persist
     *
     * @return void
     */
    public function upsertActiveDevice(int $userId, string $deviceId, array $attributes): void
    {
        if ($userId <= 0 || $deviceId === '') {
            return;
        }

        $existing = $this->findByUserAndDevice($userId, $deviceId);
        $payload  = array_merge($attributes, [
            'user_id'    => $userId,
            'device_id'  => $deviceId,
            'revoked_at' => null,
        ]);

        if ($existing !== null) {
            $this->update((int) $existing->id, $payload);

            return;
        }

        try {
            $this->insert($payload, false);
        } catch (\Throwable $e) {
            // Handle concurrent tab insert race on uq_user_devices_user_device
            $retry = $this->findByUserAndDevice($userId, $deviceId);
            if ($retry !== null) {
                $this->update((int) $retry->id, $payload);
            }
        }
    }

    /**
     * Updates `session_id` and `last_active_at` on an existing non-revoked device after session regeneration.
     *
     * @param int    $userId    Target Shield user ID
     * @param string $deviceId  Session device identifier
     * @param string $sessionId Rotated PHP session ID
     * @param string $now       Formatted `Y-m-d H:i:s` timestamp
     *
     * @return void
     */
    public function syncSessionId(int $userId, string $deviceId, string $sessionId, string $now): void
    {
        if ($userId <= 0 || $deviceId === '' || $sessionId === '') {
            return;
        }

        $existing = $this->findByUserAndDevice($userId, $deviceId);
        if ($existing !== null && ! $existing->isRevoked()) {
            $this->update((int) $existing->id, [
                'session_id'     => $sessionId,
                'last_active_at' => $now,
            ]);
        }
    }

    /**
     * Deletes an active (non-revoked) device row on explicit logout by `device_id` or fallback `session_id`.
     * Never deletes `revoked_at IS NOT NULL` tombstones.
     *
     * @param int    $userId    Target Shield user ID
     * @param string $deviceId  Captured device identifier
     * @param string $sessionId Captured PHP session ID
     *
     * @return bool True when an active device row was matched and removed
     */
    public function deleteActiveOnLogout(int $userId, string $deviceId, string $sessionId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        if ($deviceId !== '') {
            $row = $this->where('user_id', $userId)
                ->where('device_id', $deviceId)
                ->where('revoked_at IS NULL', null, false)
                ->first();
            if ($row instanceof UserDevice) {
                $this->delete((int) $row->id);

                return true;
            }
        }

        if ($sessionId !== '') {
            $row = $this->where('user_id', $userId)
                ->where('session_id', $sessionId)
                ->where('revoked_at IS NULL', null, false)
                ->first();
            if ($row instanceof UserDevice) {
                $this->delete((int) $row->id);

                return true;
            }
        }

        return false;
    }

    /**
     * Marks a single device row as revoked and clears its session/remember pointers.
     *
     * @param int    $id  Device primary key
     * @param string $now Formatted `Y-m-d H:i:s` timestamp
     *
     * @return bool
     */
    public function markRevokedById(int $id, string $now): bool
    {
        if ($id <= 0) {
            return false;
        }

        return (bool) $this->update($id, [
            'session_id'        => null,
            'remember_selector' => null,
            'revoked_at'        => $now,
        ]);
    }

    /**
     * Keeps at most `$keepLimit` newest revoked tombstone rows for the given user.
     *
     * @param int $userId    Target Shield user ID
     * @param int $keepLimit Maximum revoked tombstones to retain
     *
     * @return void
     */
    public function pruneExcessRevokedRows(int $userId, int $keepLimit = self::MAX_REVOKED_TOMBSTONES): void
    {
        if ($userId <= 0 || $keepLimit < 1) {
            return;
        }

        $revokedIds = array_column(
            $this->select('id')
                ->where('user_id', $userId)
                ->where('revoked_at IS NOT NULL', null, false)
                ->orderBy('revoked_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->asArray()
                ->findAll(),
            'id'
        );

        if (count($revokedIds) <= $keepLimit) {
            return;
        }

        $staleIds = array_map('intval', array_slice($revokedIds, $keepLimit));
        if ($staleIds !== []) {
            $this->whereIn('id', $staleIds)->delete();
        }
    }

    /**
     * Permanently deletes all device rows for a deleted user (KVKK / GDPR account erasure).
     *
     * @param int $userId Deleted Shield user ID
     *
     * @return void
     */
    public function purgeAllForUser(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $this->where('user_id', $userId)->delete();
    }

    /**
     * Clears all stored `remember_selector` bindings across `user_devices` when global `force2FA`
     * enforcement invalidates existing persistent Remember-Me tokens (`[A6]`).
     *
     * @return void
     */
    public function clearAllRememberSelectors(): void
    {
        $this->where('remember_selector IS NOT NULL', null, false)
            ->set(['remember_selector' => null])
            ->update();
    }

    /**
     * One-time lazy migration of legacy `Profile.userDevices` / `Profile.revokedDevices`
     * `settings` rows (`context = 'user:{id}'`) into `user_devices`, then removes the legacy keys.
     *
     * @param int $userId Target Shield user ID
     *
     * @return bool True when legacy rows were found and imported
     */
    public function importLegacySettingsIfPresent(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        $settingsTable = (string) (config('Settings')->database['table'] ?? 'settings');
        if ($settingsTable === '' || ! $this->db->tableExists($settingsTable)) {
            return false;
        }

        $context = 'user:' . $userId;
        $rows    = $this->builder($settingsTable)
            ->select('key, value')
            ->where('class', 'Profile')
            ->where('context', $context)
            ->whereIn('key', ['userDevices', 'revokedDevices'])
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return false;
        }

        $activeMap  = [];
        $revokedIds = [];
        foreach ($rows as $row) {
            $decoded = json_decode((string) ($row['value'] ?? ''), true);
            if (! is_array($decoded)) {
                continue;
            }
            if (($row['key'] ?? '') === 'userDevices') {
                $activeMap = $decoded;
            } elseif (($row['key'] ?? '') === 'revokedDevices') {
                $revokedIds = array_values(array_filter(array_map('strval', $decoded)));
            }
        }

        $now = date('Y-m-d H:i:s');
        foreach ($activeMap as $devKey => $info) {
            if (! is_array($info)) {
                continue;
            }
            $devId = trim((string) ($info['deviceId'] ?? $devKey));
            if ($devId === '' || $this->findByUserAndDevice($userId, $devId) !== null) {
                continue;
            }
            $isRevoked = in_array($devId, $revokedIds, true);
            try {
                $this->insert([
                    'user_id'           => $userId,
                    'device_id'         => mb_substr($devId, 0, 40),
                    'session_id'        => $isRevoked ? null : (trim((string) ($info['sessionId'] ?? '')) ?: null),
                    'remember_selector' => $isRevoked ? null : (trim((string) ($info['rememberSelector'] ?? '')) ?: null),
                    'device_name'       => mb_substr((string) ($info['deviceName'] ?? 'Web Browser'), 0, 120),
                    'device_icon'       => mb_substr((string) ($info['deviceIcon'] ?? 'pi-desktop'), 0, 40),
                    'ip_address'        => mb_substr((string) ($info['ipAddress'] ?? '127.0.0.1'), 0, 45),
                    'user_agent'        => mb_substr((string) ($info['userAgent'] ?? ''), 0, 255),
                    'last_active_at'    => (string) ($info['lastActiveAt'] ?? $now),
                    'revoked_at'        => $isRevoked ? $now : null,
                ], false);
            } catch (\Throwable $e) {
                // Skip invalid or racing legacy entries safely
            }
        }

        foreach ($revokedIds as $revId) {
            $cleanId = trim($revId);
            if ($cleanId === '' || $this->findByUserAndDevice($userId, $cleanId) !== null) {
                continue;
            }
            try {
                $this->insert([
                    'user_id'           => $userId,
                    'device_id'         => mb_substr($cleanId, 0, 40),
                    'session_id'        => null,
                    'remember_selector' => null,
                    'device_name'       => 'Revoked Device',
                    'device_icon'       => 'pi-desktop',
                    'ip_address'        => '127.0.0.1',
                    'user_agent'        => null,
                    'last_active_at'    => $now,
                    'revoked_at'        => $now,
                ], false);
            } catch (\Throwable $e) {
                // Skip invalid or racing legacy tombstones safely
            }
        }

        try {
            service('settings')->forget('Profile.userDevices', $context);
            service('settings')->forget('Profile.revokedDevices', $context);
        } catch (\Throwable $e) {
            $this->builder($settingsTable)
                ->where('class', 'Profile')
                ->where('context', $context)
                ->whereIn('key', ['userDevices', 'revokedDevices'])
                ->delete();
            if (class_exists(\Modules\SettingsMng\Handlers\CachedDatabaseHandler::class)) {
                \Modules\SettingsMng\Handlers\CachedDatabaseHandler::invalidateContext($context);
            }
        }

        $this->pruneExcessRevokedRows($userId);

        return true;
    }
}
