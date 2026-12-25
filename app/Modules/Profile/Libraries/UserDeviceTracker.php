<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use Modules\Profile\Entities\UserDevice;
use Modules\Profile\Models\UserDeviceModel;

/**
 * UserDeviceTracker (Authenticated User Device & Session Security Tracker Library)
 *
 * Tracks authenticated user devices/browsers (`Google Chrome · Windows`, `Microsoft Edge · Windows`,
 * `Safari · iOS`, etc.) in the indexed `user_devices` table for Law 5651 & KVKK security compliance,
 * lists them under `/profile?tab=security`, and revokes individual or all other device sessions in O(1).
 */
final class UserDeviceTracker
{
    /**
     * Maximum number of concurrently active (non-revoked) devices retained per user.
     *
     * @var int
     */
    public const MAX_ACTIVE_DEVICES = 15;

    /**
     * In-memory `_ci4_device_id` captured before Shield `Session::logout()` clears session keys.
     *
     * @var string
     */
    private static string $capturedDeviceId = '';

    /**
     * In-memory `session_id()` captured before Shield `Session::logout()` regenerates the session ID.
     *
     * @var string
     */
    private static string $capturedSessionId = '';

    /**
     * Resets per-request captured logout identifiers (safe for FrankenPHP Worker Mode between requests).
     *
     * @return void
     */
    public static function resetRuntimeState(): void
    {
        self::$capturedDeviceId  = '';
        self::$capturedSessionId = '';
    }

    /**
     * Parses readable Browser, Operating System, and Icon metadata from a User-Agent string.
     *
     * @param string $ua Raw HTTP `User-Agent` header value
     *
     * @return array{deviceName: string, deviceIcon: string, browser: string, os: string}
     */
    public static function parseUserAgent(string $ua): array
    {
        return ProfileSecurityLifecycleLibrary::parseUserAgent($ua);
    }

    /**
     * Removes all tracked `user_devices` rows and any legacy contextual device settings
     * for the given user (GDPR / KVKK permanent account erasure).
     *
     * @param int $userId Target Shield user ID
     *
     * @return void
     */
    public static function purgeUserSettings(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        try {
            (new UserDeviceModel())->purgeAllForUser($userId);
        } catch (\Throwable $e) {
            // Non-fatal during account cleanup
        }

        $context = 'user:' . $userId;
        try {
            service('settings')->forget('Profile.userDevices', $context);
            service('settings')->forget('Profile.revokedDevices', $context);
        } catch (\Throwable $e) {
            // Non-fatal when legacy settings keys are absent
        }
    }

    /**
     * Returns the `_ci4_device_id` value of the current session (generating one if absent).
     *
     * @return string Active session device identifier
     */
    public static function getOrCreateCurrentDeviceId(): string
    {
        try {
            $sess  = session();
            $devId = (string) ($sess->get('_ci4_device_id') ?? '');
            if ($devId === '') {
                $devId = 'dev_' . bin2hex(random_bytes(8));
                $sess->set('_ci4_device_id', $devId);
            }

            if ($devId !== '') {
                self::$capturedDeviceId = $devId;
            }
            $sid = (string) session_id();
            if ($sid !== '') {
                self::$capturedSessionId = $sid;
            }

            return $devId;
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Captures `_ci4_device_id` and `session_id()` in memory before controller execution so `Events::on('logout')`
     * can remove the device after Shield `Session::logout()` clears `$_SESSION` (cookie-less safe `[KI-21]`).
     *
     * @return void
     */
    public static function capturePreLogoutDevice(): void
    {
        try {
            if (! is_cli() && session_status() !== PHP_SESSION_ACTIVE) {
                $req        = service('request');
                $cookieName = (string) (config('Session')->cookieName ?: 'ci_session');
                if (! ($req instanceof IncomingRequest) || $cookieName === '' || $req->getCookie($cookieName) === null) {
                    return;
                }
            }
            $devId = (string) (session()->get('_ci4_device_id') ?? '');
            if ($devId !== '') {
                self::$capturedDeviceId = $devId;
            }
            $sid = (string) session_id();
            if ($sid !== '') {
                self::$capturedSessionId = $sid;
            }
        } catch (\Throwable $e) {
            // Non-fatal when session is unavailable
        }
    }

    /**
     * Removes the signing-out browser device from `user_devices` via live or pre-captured device/session ID.
     *
     * @param int $userId Target Shield user ID
     *
     * @return bool True when an active device entry was matched and removed
     */
    public static function removeCurrentDeviceOnLogout(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        try {
            $hasSess   = is_cli() || session_status() === PHP_SESSION_ACTIVE;
            $liveDevId = $hasSess ? (string) (session()->get('_ci4_device_id') ?? '') : '';
            $devId     = $liveDevId !== '' ? $liveDevId : self::$capturedDeviceId;
            $sid       = self::$capturedSessionId;

            self::$capturedDeviceId  = '';
            self::$capturedSessionId = '';

            return (new UserDeviceModel())->deleteActiveOnLogout($userId, $devId, $sid);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Checks whether the current browser session was revoked from another device using the
     * unique `(user_id, device_id)` index; updates the single device row heartbeat at most every 45s.
     *
     * @param int  $userId        Target Shield user ID
     * @param bool $forceNewLogin When true, clears any previous revocation on this device after a fresh login
     *
     * @return bool `true` if the session is valid, `false` if remotely revoked
     */
    public static function verifyAndTouchCurrentDevice(int $userId, bool $forceNewLogin = false): bool
    {
        if ($userId <= 0) {
            return true;
        }

        try {
            $sess  = session();
            $devId = self::getOrCreateCurrentDeviceId();
            if ($devId === '') {
                return true;
            }

            $model  = new UserDeviceModel();
            $device = $model->findByUserAndDevice($userId, $devId);

            if ($device === null && ! (bool) ($sess->get('_ci4_dev_tbl_migrated') ?? false)) {
                $model->importLegacySettingsIfPresent($userId);
                $sess->set('_ci4_dev_tbl_migrated', true);
                $device = $model->findByUserAndDevice($userId, $devId);
            }

            if ($device !== null && ! $forceNewLogin && $device->isRevoked()) {
                $selector = ProfileSecurityLifecycleLibrary::resolveCurrentRememberSelector();
                if ($selector !== '') {
                    ProfileSecurityLifecycleLibrary::revokeRememberTokenBySelector($userId, $selector);
                }
                ProfileSecurityLifecycleLibrary::expireCurrentRememberCookie();

                $sessField = (string) (config('Auth')->sessionConfig['field'] ?? 'user');
                $sess->remove($sessField);
                $sess->remove(['_ci4_device_id', '_ci4_device_synced_at', '_ci4_device_last_sid', '_ci4_dev_tbl_migrated']);
                $sess->regenerate(true);
                \Config\Services::resetSingle('auth');

                return false;
            }

            $nowTs    = time();
            $lastSync = (int) ($sess->get('_ci4_device_synced_at') ?? 0);
            $curSid   = (string) session_id();
            $lastSid  = (string) ($sess->get('_ci4_device_last_sid') ?? '');

            if ($device !== null && ! $forceNewLogin && ($nowTs - $lastSync) < 45 && $curSid === $lastSid) {
                return true;
            }

            $req              = service('request');
            $ipAddr           = method_exists($req, 'getIPAddress') ? (string) ($req->getIPAddress() ?: '127.0.0.1') : '127.0.0.1';
            $ua               = method_exists($req, 'getUserAgent') ? (string) $req->getUserAgent() : '';
            $parsed           = self::parseUserAgent($ua);
            $currentSelector  = ProfileSecurityLifecycleLibrary::resolveCurrentRememberSelector();
            $existingSelector = $device instanceof UserDevice ? trim((string) ($device->remember_selector ?? '')) : '';
            $rememberSelector = $currentSelector !== '' ? $currentSelector : $existingSelector;
            $nowStr           = date('Y-m-d H:i:s', $nowTs);

            $model->upsertActiveDevice($userId, $devId, [
                'session_id'        => $curSid !== '' ? $curSid : null,
                'remember_selector' => $rememberSelector !== '' ? $rememberSelector : null,
                'device_name'       => mb_substr($parsed['deviceName'], 0, 120),
                'device_icon'       => mb_substr($parsed['deviceIcon'], 0, 40),
                'ip_address'        => mb_substr($ipAddr, 0, 45),
                'user_agent'        => mb_substr($ua, 0, 255),
                'last_active_at'    => $nowStr,
            ]);

            if ($device === null || $forceNewLogin) {
                self::evictExcessActiveDevices($model, $userId, $devId, $nowStr);
            }

            $sess->set('_ci4_device_synced_at', $nowTs);
            $sess->set('_ci4_device_last_sid', $curSid);
            $sess->set('_ci4_dev_tbl_migrated', true);
        } catch (\Throwable $e) {
            // Fail-open on transient DB errors to avoid locking out active sessions
        }

        return true;
    }

    /**
     * Evicts oldest active devices beyond `MAX_ACTIVE_DEVICES` by deleting their backing session
     * and remember-me selector and marking them revoked so no untracked active sessions remain.
     *
     * @param UserDeviceModel $model           Active device model
     * @param int             $userId          Target Shield user ID
     * @param string          $currentDeviceId Current device ID to preserve
     * @param string          $nowStr          Formatted `Y-m-d H:i:s` timestamp
     *
     * @return void
     */
    private static function evictExcessActiveDevices(UserDeviceModel $model, int $userId, string $currentDeviceId, string $nowStr): void
    {
        $active = $model->findActiveByUser($userId);
        if (count($active) <= self::MAX_ACTIVE_DEVICES) {
            return;
        }

        $overflow = array_slice($active, self::MAX_ACTIVE_DEVICES);
        $curSid   = (string) session_id();
        foreach ($overflow as $oldDevice) {
            if ((string) $oldDevice->device_id === $currentDeviceId) {
                continue;
            }
            $sid = trim((string) ($oldDevice->session_id ?? ''));
            if ($sid !== '' && $sid !== $curSid) {
                self::deleteSessionRecord($sid, (string) ($oldDevice->ip_address ?? ''));
            }
            $selector = trim((string) ($oldDevice->remember_selector ?? ''));
            if ($selector !== '') {
                ProfileSecurityLifecycleLibrary::revokeRememberTokenBySelector($userId, $selector);
            }
            $model->markRevokedById((int) $oldDevice->id, $nowStr);
        }

        $model->pruneExcessRevokedRows($userId);
    }

    /**
     * Checks whether the active CodeIgniter session configuration uses `FileHandler`.
     *
     * @return bool
     */
    private static function isFileSessionDriver(): bool
    {
        $driver = (string) (config('Session')->driver ?? \CodeIgniter\Session\Handlers\FileHandler::class);

        return is_a($driver, \CodeIgniter\Session\Handlers\FileHandler::class, true);
    }

    /**
     * Deletes a single session entry from the active storage backend (`FileHandler` or `DatabaseHandler`).
     *
     * @param string $sid       PHP session ID
     * @param string $ipAddress Stored client IP address for `Session::$matchIP` matching
     *
     * @return void
     */
    private static function deleteSessionRecord(string $sid, string $ipAddress = ''): void
    {
        if ($sid === '') {
            return;
        }

        if (self::isFileSessionDriver()) {
            $sessFile = self::resolveSessionFilePath($sid, $ipAddress);
            if ($sessFile !== null && is_file($sessFile)) {
                @unlink($sessFile);
            }

            return;
        }

        ProfileSecurityLifecycleLibrary::deleteDatabaseSessionRecord($sid, $ipAddress);
    }

    /**
     * Resolves the filesystem path of a session file for `FileHandler` including optional `matchIP` hash prefix.
     *
     * @param string $sid       PHP session ID
     * @param string $ipAddress Stored client IP address for `Session::$matchIP` hashing
     *
     * @return string|null Absolute path when `FileHandler` is active and `$sid` is non-empty, null otherwise
     */
    private static function resolveSessionFilePath(string $sid, string $ipAddress = ''): ?string
    {
        if ($sid === '' || ! self::isFileSessionDriver()) {
            return null;
        }

        $sessConfig   = config('Session');
        $sessSavePath = rtrim((string) ($sessConfig->savePath ?: (WRITEPATH . 'session')), '/\\');
        $cookieName   = (string) ($sessConfig->cookieName ?: 'ci_session');
        $matchIp      = (bool) ($sessConfig->matchIP ?? false);
        $ipPrefix     = ($matchIp && $ipAddress !== '') ? md5($ipAddress) : '';

        return $sessSavePath . DIRECTORY_SEPARATOR . $cookieName . $ipPrefix . $sid;
    }

    /**
     * Synchronizes the current device's stored `session_id` after `session()->regenerate()`.
     *
     * @param int $userId Target Shield user ID
     *
     * @return void
     */
    public static function syncCurrentSessionId(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        try {
            $sess   = session();
            $devId  = (string) ($sess->get('_ci4_device_id') ?? '');
            $curSid = (string) session_id();
            if ($devId === '' || $curSid === '') {
                return;
            }

            (new UserDeviceModel())->syncSessionId($userId, $devId, $curSid, date('Y-m-d H:i:s'));
            $sess->set('_ci4_device_last_sid', $curSid);
            $sess->set('_ci4_device_synced_at', time());
        } catch (\Throwable $e) {
            // Keep existing device entry on transient session errors
        }
    }

    /**
     * Returns the user's active devices and "Remember Me" sessions.
     *
     * @param int $userId Target Shield user ID
     *
     * @return list<array<string, mixed>>
     */
    public static function getActiveDevices(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $isSelfViewer    = ! is_cli() && function_exists('auth') && auth()->loggedIn() && (int) (auth()->id() ?? 0) === $userId;
        $currentDeviceId = '';
        if ($isSelfViewer) {
            self::verifyAndTouchCurrentDevice($userId, false);
            $currentDeviceId = self::getOrCreateCurrentDeviceId();
        }

        $model = new UserDeviceModel();
        $model->importLegacySettingsIfPresent($userId);

        $rows         = $model->findActiveByUser($userId);
        $isFileDriver = self::isFileSessionDriver();
        $expiration   = (int) (config('Session')->expiration ?: 259200);
        $minMtime     = time() - max($expiration, 86400);
        $activeList   = [];

        foreach ($rows as $row) {
            $devId     = (string) $row->device_id;
            $isCurrent = ($currentDeviceId !== '' && $devId === $currentDeviceId);
            $sid       = trim((string) ($row->session_id ?? ''));
            $devIp     = (string) ($row->ip_address ?? '');

            if (! $isCurrent) {
                if ($isFileDriver && $sid !== '') {
                    $sessFile = self::resolveSessionFilePath($sid, $devIp);
                    if ($sessFile === null || ! is_file($sessFile) || @filemtime($sessFile) < $minMtime) {
                        $model->delete((int) $row->id);
                        continue;
                    }
                } elseif (! $isFileDriver) {
                    $lastTs = strtotime((string) ($row->last_active_at ?? ''));
                    if ($lastTs !== false && $lastTs < $minMtime) {
                        $model->delete((int) $row->id);
                        continue;
                    }
                }
            }

            $activeList[] = [
                'deviceId'     => $devId,
                'deviceName'   => (string) ($row->device_name ?: lang('Profile.device_web_browser')),
                'deviceIcon'   => (string) ($row->device_icon ?: 'pi-desktop'),
                'ipAddress'    => (string) ($row->ip_address ?: '127.0.0.1'),
                'userAgent'    => (string) ($row->user_agent ?? ''),
                'lastActiveAt' => (string) ($row->last_active_at ?: date('Y-m-d H:i:s')),
                'isCurrent'    => $isCurrent,
                'type'         => 'session',
            ];
        }

        // Also include active "Remember Me" tokens via Shield RememberModel
        try {
            $rememberModel = model(\CodeIgniter\Shield\Models\RememberModel::class);
            $remRows       = $rememberModel
                ->where('user_id', $userId)
                ->where('expires >=', date('Y-m-d H:i:s'))
                ->orderBy('id', 'DESC')
                ->asArray()
                ->findAll();

            foreach ($remRows as $rRow) {
                $remId        = (int) ($rRow['id'] ?? 0);
                $activeList[] = [
                    'deviceId'     => 'rem_' . $remId,
                    'deviceName'   => lang('Profile.device_remember_token', [$remId]),
                    'deviceIcon'   => 'pi-key',
                    'ipAddress'    => '—',
                    'userAgent'    => lang('Profile.device_expires_prefix') . (string) ($rRow['expires'] ?? ''),
                    'lastActiveAt' => (string) ($rRow['updated_at'] ?? $rRow['created_at'] ?? ''),
                    'isCurrent'    => false,
                    'type'         => 'remember_token',
                ];
            }
        } catch (\Throwable $e) {
            // Non-fatal if RememberModel is unavailable
        }

        usort($activeList, static function (array $a, array $b): int {
            if ($a['isCurrent'] !== $b['isCurrent']) {
                return $a['isCurrent'] ? -1 : 1;
            }

            return strcmp((string) ($b['lastActiveAt'] ?? ''), (string) ($a['lastActiveAt'] ?? ''));
        });

        return $activeList;
    }

    /**
     * Revokes a single device session or "Remember Me" token.
     *
     * @param int    $userId         Target Shield user ID
     * @param string $targetDeviceId Device ID (`dev_*`) or Remember-Me token ID (`rem_*`)
     *
     * @return bool True when revoked
     */
    public static function revokeSingleDevice(int $userId, string $targetDeviceId): bool
    {
        if ($userId <= 0 || $targetDeviceId === '') {
            return false;
        }

        $currentDeviceId = self::getOrCreateCurrentDeviceId();
        if ($targetDeviceId === $currentDeviceId) {
            return false;
        }

        if (str_starts_with($targetDeviceId, 'rem_')) {
            $remId = (int) substr($targetDeviceId, 4);
            if ($remId <= 0) {
                return false;
            }

            try {
                $rememberModel = model(\CodeIgniter\Shield\Models\RememberModel::class);
                $rememberModel
                    ->where('id', $remId)
                    ->where('user_id', $userId)
                    ->delete();

                return true;
            } catch (\Throwable $e) {
                return false;
            }
        }

        $model = new UserDeviceModel();
        $model->importLegacySettingsIfPresent($userId);

        $device = $model->findByUserAndDevice($userId, $targetDeviceId);
        if ($device === null || $device->isRevoked()) {
            return false;
        }

        $sid              = trim((string) ($device->session_id ?? ''));
        $devIp            = (string) ($device->ip_address ?? '');
        $rememberSelector = trim((string) ($device->remember_selector ?? ''));
        if ($sid !== '' && $sid !== (string) session_id()) {
            self::deleteSessionRecord($sid, $devIp);
        }
        if ($rememberSelector !== '') {
            ProfileSecurityLifecycleLibrary::revokeRememberTokenBySelector($userId, $rememberSelector);
        }

        $model->markRevokedById((int) $device->id, date('Y-m-d H:i:s'));
        $model->pruneExcessRevokedRows($userId);

        return true;
    }

    /**
     * Revokes device sessions in O(K) via `user_devices`, deletes their backing session records,
     * marks revocation tombstones (`revoked_at`), and purges other devices' Remember-Me tokens
     * while preserving the current device's `remember_selector` and Bearer PATs by default (`[A4]`).
     *
     * @param int  $userId             Target Shield user ID
     * @param bool $keepCurrentDevice  When false (or when actor != target), revokes 100% of sessions including current
     * @param bool $revokeAccessTokens When true, also revokes all Bearer Personal Access Tokens (`shield_auth_tokens`)
     *
     * @return int Total number of revoked device sessions
     */
    public static function revokeAllOtherDevices(int $userId, bool $keepCurrentDevice = true, bool $revokeAccessTokens = false): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $isSelfActor       = ! is_cli() && function_exists('auth') && auth()->loggedIn() && (int) (auth()->id() ?? 0) === $userId;
        $preserveCurrent   = $keepCurrentDevice && $isSelfActor;
        $currentDeviceId   = $preserveCurrent ? self::getOrCreateCurrentDeviceId() : '';
        $currentSessId     = $preserveCurrent ? (string) session_id() : '';
        $preservedSelector = $preserveCurrent ? ProfileSecurityLifecycleLibrary::resolveCurrentRememberSelector() : '';

        $model = new UserDeviceModel();
        $model->importLegacySettingsIfPresent($userId);

        $activeRows   = $model->findActiveByUser($userId);
        $nowStr       = date('Y-m-d H:i:s');
        $revokedCount = 0;

        foreach ($activeRows as $row) {
            if ($preserveCurrent && (string) $row->device_id === $currentDeviceId) {
                if ($preservedSelector === '') {
                    $preservedSelector = trim((string) ($row->remember_selector ?? ''));
                }

                continue;
            }

            $sid   = trim((string) ($row->session_id ?? ''));
            $devIp = (string) ($row->ip_address ?? '');
            if ($sid !== '' && ($currentSessId === '' || $sid !== $currentSessId)) {
                self::deleteSessionRecord($sid, $devIp);
            }

            $selector = trim((string) ($row->remember_selector ?? ''));
            if ($selector !== '') {
                ProfileSecurityLifecycleLibrary::revokeRememberTokenBySelector($userId, $selector);
            }

            $model->markRevokedById((int) $row->id, $nowStr);
            $revokedCount++;
        }

        $model->pruneExcessRevokedRows($userId);

        // Purge any remaining/orphan Remember-Me tokens except the preserved current device selector
        try {
            $rememberModel = model(\CodeIgniter\Shield\Models\RememberModel::class);
            $remBuilder    = $rememberModel->where('user_id', $userId);
            if ($preserveCurrent && $preservedSelector !== '') {
                $remBuilder->where('selector !=', $preservedSelector);
            }
            $remBuilder->delete();
        } catch (\Throwable $e) {
            // Non-fatal if RememberModel is unavailable
        }

        if ($revokeAccessTokens) {
            try {
                $user = auth()->getProvider()->findById($userId);
                if ($user instanceof \CodeIgniter\Shield\Entities\User) {
                    $user->revokeAllAccessTokens();
                }
            } catch (\Throwable $e) {
                // Non-fatal if Shield provider is unavailable
            }
        }

        return $revokedCount;
    }
}
