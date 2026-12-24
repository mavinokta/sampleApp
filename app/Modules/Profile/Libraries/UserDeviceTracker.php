<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use CodeIgniter\HTTP\IncomingRequest;

/**
 * UserDeviceTracker (Authenticated User Device & Session Security Tracker Library)
 *
 * Tracks authenticated user devices/browsers (`Google Chrome · Windows`, `Microsoft Edge · Windows`,
 * `Safari · iOS`, etc.) for Law 5651 & KVKK data security compliance, lists them under `/profile?tab=security`,
 * and allows the user to revoke individual devices or all other active device sessions immediately.
 */
final class UserDeviceTracker
{
    /** @var string In-memory `_ci4_device_id` captured before Shield `Session::logout()` clears session keys */
    private static string $capturedDeviceId = '';

    /** @var string In-memory `session_id()` captured before Shield `Session::logout()` regenerates the session ID */
    private static string $capturedSessionId = '';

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
     * Retrieves the user's device registry map using user-contextual settings (`user:{id}`).
     *
     * @param int $userId Target Shield user ID
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getRawDeviceMap(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $raw = service('settings')->get('Profile.userDevices', 'user:' . $userId);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);

                return is_array($decoded) ? $decoded : [];
            }
            if (is_array($raw)) {
                return $raw;
            }
        } catch (\Throwable $e) {
        }

        return [];
    }

    /**
     * Saves the user's device registry map using user-contextual settings (`user:{id}`).
     *
     * @param int                                 $userId Target Shield user ID
     * @param array<string, array<string, mixed>> $map    Device map keyed by `deviceId`
     *
     * @return void
     */
    public static function saveRawDeviceMap(int $userId, array $map): void
    {
        if ($userId <= 0) {
            return;
        }

        try {
            service('settings')->set(
                'Profile.userDevices',
                json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'user:' . $userId
            );
        } catch (\Throwable $e) {
        }
    }

    /**
     * Retrieves the list of revoked device IDs for the given user using contextual settings (`user:{id}`).
     *
     * @param int $userId Target Shield user ID
     *
     * @return list<string>
     */
    public static function getRevokedDeviceIds(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $raw = service('settings')->get('Profile.revokedDevices', 'user:' . $userId);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);

                return is_array($decoded) ? array_values($decoded) : [];
            }
        } catch (\Throwable $e) {
        }

        return [];
    }

    /**
     * Saves the list of revoked device IDs for the given user using contextual settings (`user:{id}`).
     *
     * @param int          $userId Target Shield user ID
     * @param list<string> $ids    Revoked device IDs
     *
     * @return void
     */
    public static function saveRevokedDeviceIds(int $userId, array $ids): void
    {
        if ($userId <= 0) {
            return;
        }

        $trimmed = array_slice(array_values(array_unique($ids)), -50);
        try {
            service('settings')->set(
                'Profile.revokedDevices',
                json_encode($trimmed, JSON_UNESCAPED_UNICODE),
                'user:' . $userId
            );
        } catch (\Throwable $e) {
        }
    }

    /**
     * Removes all contextual device tracker settings for the given user (GDPR / KVKK purge).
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

        $context = 'user:' . $userId;

        try {
            service('settings')->forget('Profile.userDevices', $context);
            service('settings')->forget('Profile.revokedDevices', $context);
        } catch (\Throwable $e) {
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
        }
    }

    /**
     * Removes the signing-out browser device from `Profile.userDevices` via live or pre-captured device/session ID.
     *
     * @param int $userId Target Shield user ID
     *
     * @return bool True when a device entry was matched and removed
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

            $map = self::getRawDeviceMap($userId);
            if ($devId !== '' && isset($map[$devId])) {
                unset($map[$devId]);
                self::saveRawDeviceMap($userId, $map);

                return true;
            }
            if ($sid !== '') {
                foreach ($map as $key => $info) {
                    if ((string) ($info['sessionId'] ?? '') === $sid) {
                        unset($map[$key]);
                        self::saveRawDeviceMap($userId, $map);

                        return true;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        return false;
    }

    /**
     * Checks whether the current browser session was revoked from another device;
     * updates the device heartbeat if still valid.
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

            $revoked = self::getRevokedDeviceIds($userId);
            if (! $forceNewLogin && in_array($devId, $revoked, true)) {
                // This device was remotely revoked by the user from another session
                $selector = ProfileSecurityLifecycleLibrary::resolveCurrentRememberSelector();
                if ($selector !== '') {
                    ProfileSecurityLifecycleLibrary::revokeRememberTokenBySelector($userId, $selector);
                }
                ProfileSecurityLifecycleLibrary::expireCurrentRememberCookie();

                $sessField = (string) (config('Auth')->sessionConfig['field'] ?? 'user');
                $sess->remove($sessField);
                $sess->remove(['_ci4_device_id', '_ci4_device_synced_at', '_ci4_device_last_sid']);
                $sess->regenerate(true);
                \Config\Services::resetSingle('auth');

                return false;
            }

            if ($forceNewLogin && in_array($devId, $revoked, true)) {
                $revoked = array_values(array_diff($revoked, [$devId]));
                self::saveRevokedDeviceIds($userId, $revoked);
            }

            $nowTs    = time();
            $lastSync = (int) ($sess->get('_ci4_device_synced_at') ?? 0);
            $curSid   = (string) session_id();
            $lastSid  = (string) ($sess->get('_ci4_device_last_sid') ?? '');

            if (! $forceNewLogin && ($nowTs - $lastSync) < 45 && $curSid === $lastSid) {
                return true;
            }

            $req    = service('request');
            $ipAddr = method_exists($req, 'getIPAddress') ? (string) ($req->getIPAddress() ?: '127.0.0.1') : '127.0.0.1';
            $ua     = method_exists($req, 'getUserAgent') ? (string) $req->getUserAgent() : '';
            $parsed = self::parseUserAgent($ua);

            $map               = self::getRawDeviceMap($userId);
            $existingCreatedAt = $map[$devId]['createdAt'] ?? date('Y-m-d H:i:s');
            $currentSelector   = ProfileSecurityLifecycleLibrary::resolveCurrentRememberSelector();
            $rememberSelector  = $currentSelector !== ''
                ? $currentSelector
                : trim((string) ($map[$devId]['rememberSelector'] ?? ''));

            $map[$devId] = [
                'deviceId'         => $devId,
                'sessionId'        => $curSid,
                'rememberSelector' => $rememberSelector,
                'deviceName'       => $parsed['deviceName'],
                'deviceIcon'       => $parsed['deviceIcon'],
                'ipAddress'        => $ipAddr,
                'userAgent'        => mb_substr($ua, 0, 160),
                'createdAt'        => $existingCreatedAt,
                'lastActiveAt'     => date('Y-m-d H:i:s'),
                'type'             => 'session',
            ];

            // Keep at most the latest 15 devices
            if (count($map) > 15) {
                $map = array_slice($map, -15, 15, true);
            }

            self::saveRawDeviceMap($userId, $map);
            $sess->set('_ci4_device_synced_at', $nowTs);
            $sess->set('_ci4_device_last_sid', $curSid);
        } catch (\Throwable $e) {
        }

        return true;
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
     * Synchronizes the current device's stored `sessionId` after `session()->regenerate()`.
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
            $sess  = session();
            $devId = (string) ($sess->get('_ci4_device_id') ?? '');
            $curSid = (string) session_id();
            if ($devId === '' || $curSid === '') {
                return;
            }

            $map = self::getRawDeviceMap($userId);
            if (isset($map[$devId])) {
                $map[$devId]['sessionId']    = $curSid;
                $map[$devId]['lastActiveAt'] = date('Y-m-d H:i:s');
                self::saveRawDeviceMap($userId, $map);
            }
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
        $map          = self::getRawDeviceMap($userId);
        $isFileDriver = self::isFileSessionDriver();
        $expiration   = (int) (config('Session')->expiration ?: 259200);
        $minMtime     = time() - max($expiration, 86400);

        $activeList = [];
        $dirty      = false;

        foreach ($map as $devId => $info) {
            $isCurrent = ($currentDeviceId !== '' && $devId === $currentDeviceId);
            $sid       = (string) ($info['sessionId'] ?? '');
            $devIp     = (string) ($info['ipAddress'] ?? '');

            if (! $isCurrent) {
                if ($isFileDriver && $sid !== '') {
                    $sessFile = self::resolveSessionFilePath($sid, $devIp);
                    if ($sessFile === null || ! is_file($sessFile) || @filemtime($sessFile) < $minMtime) {
                        unset($map[$devId]);
                        $dirty = true;
                        continue;
                    }
                } elseif (! $isFileDriver) {
                    $lastTs = strtotime((string) ($info['lastActiveAt'] ?? ''));
                    if ($lastTs !== false && $lastTs < $minMtime) {
                        unset($map[$devId]);
                        $dirty = true;
                        continue;
                    }
                }
            }

            $activeList[] = [
                'deviceId'     => (string) $devId,
                'deviceName'   => (string) ($info['deviceName'] ?? lang('Profile.device_web_browser')),
                'deviceIcon'   => (string) ($info['deviceIcon'] ?? 'pi-desktop'),
                'ipAddress'    => (string) ($info['ipAddress'] ?? '127.0.0.1'),
                'userAgent'    => (string) ($info['userAgent'] ?? ''),
                'lastActiveAt' => (string) ($info['lastActiveAt'] ?? date('Y-m-d H:i:s')),
                'isCurrent'    => $isCurrent,
                'type'         => 'session',
            ];
        }

        if ($dirty) {
            self::saveRawDeviceMap($userId, $map);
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
        }

        // Current device first, others sorted descending by last active timestamp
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

        $map = self::getRawDeviceMap($userId);
        if (! isset($map[$targetDeviceId])) {
            return false;
        }

        $sid              = (string) ($map[$targetDeviceId]['sessionId'] ?? '');
        $devIp            = (string) ($map[$targetDeviceId]['ipAddress'] ?? '');
        $rememberSelector = trim((string) ($map[$targetDeviceId]['rememberSelector'] ?? ''));
        if ($sid !== '' && $sid !== (string) session_id()) {
            self::deleteSessionRecord($sid, $devIp);
        }
        if ($rememberSelector !== '') {
            ProfileSecurityLifecycleLibrary::revokeRememberTokenBySelector($userId, $rememberSelector);
        }
        unset($map[$targetDeviceId]);
        self::saveRawDeviceMap($userId, $map);

        $revoked   = self::getRevokedDeviceIds($userId);
        $revoked[] = $targetDeviceId;
        self::saveRevokedDeviceIds($userId, $revoked);

        return true;
    }

    /**
     * Revokes device sessions, deletes their session records, and clears Remember-Me/PAT tokens.
     *
     * @param int  $userId            Target Shield user ID
     * @param bool $keepCurrentDevice When false (or when actor != target), revokes 100% of sessions including current
     *
     * @return int Total number of revoked device sessions
     */
    public static function revokeAllOtherDevices(int $userId, bool $keepCurrentDevice = true): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $isSelfActor     = ! is_cli() && function_exists('auth') && auth()->loggedIn() && (int) (auth()->id() ?? 0) === $userId;
        $preserveCurrent = $keepCurrentDevice && $isSelfActor;
        $currentDeviceId = $preserveCurrent ? self::getOrCreateCurrentDeviceId() : '';
        $currentSessId   = $preserveCurrent ? (string) session_id() : '';
        $map             = self::getRawDeviceMap($userId);
        $revoked         = self::getRevokedDeviceIds($userId);
        $sessSavePath    = rtrim((string) (config('Session')->savePath ?: (WRITEPATH . 'session')), '/\\');
        $cookieName      = (string) (config('Session')->cookieName ?: 'ci_session');
        $revokedCount    = 0;

        foreach ($map as $devId => $info) {
            if ($preserveCurrent && $devId === $currentDeviceId) {
                continue;
            }
            $sid   = (string) ($info['sessionId'] ?? '');
            $devIp = (string) ($info['ipAddress'] ?? '');
            if ($sid !== '' && ($currentSessId === '' || $sid !== $currentSessId)) {
                self::deleteSessionRecord($sid, $devIp);
            }
            $revoked[] = (string) $devId;
            unset($map[$devId]);
            $revokedCount++;
        }

        self::saveRawDeviceMap($userId, $map);
        self::saveRevokedDeviceIds($userId, $revoked);

        // Also purge any remaining file-backed session files belonging to this user
        if (self::isFileSessionDriver()) {
            try {
                $pattern     = $sessSavePath . DIRECTORY_SEPARATOR . $cookieName . '*';
                $files       = glob($pattern) ?: [];
                $sessField   = (string) (config('Auth')->sessionConfig['field'] ?? 'user');
                $quotedField = preg_quote($sessField, '/');
                $userPattern = '/' . $quotedField . '\|a:\d+:\{[^|]{0,2048}?s:2:"id";(?:i:' . $userId . ';|s:\d+:"' . $userId . '";)/s';

                foreach ($files as $file) {
                    $base = basename($file);
                    if ($currentSessId !== '' && str_ends_with($base, $currentSessId)) {
                        continue;
                    }
                    $raw = @file_get_contents($file);
                    if (is_string($raw) && preg_match($userPattern, $raw) === 1) {
                        if (@unlink($file)) {
                            $revokedCount++;
                        }
                    }
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Session file scan failed during device revocation: ' . $e->getMessage());
            }
        }

        // Purge Remember-Me and Access Token records via official Shield APIs
        try {
            $user = auth()->getProvider()->findById($userId);
            if ($user instanceof \CodeIgniter\Shield\Entities\User) {
                auth('session')->forget($user);
                $user->revokeAllAccessTokens();
            }
        } catch (\Throwable $e) {
        }

        return $revokedCount;
    }
}
