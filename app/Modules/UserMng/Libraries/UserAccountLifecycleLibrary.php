<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User as ShieldUser;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Modules\Profile\Libraries\UserDeviceTracker;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\UserMng\Models\UserModel;

/**
 * UserAccountLifecycleLibrary
 *
 * Centralizes Shield identity revocation, session/token invalidation, active/ban synchronization,
 * and deleted-user artifact cleanup across deactivation, password changes, and permanent deletion flows.
 */
final class UserAccountLifecycleLibrary
{
    /**
     * Returns whether the Shield user owns a non-empty local `email_password` hash (`secret2`).
     *
     * Google auto-linking is restricted to password-less accounts because registration without email
     * activation lets anyone pre-create a password account for a foreign email address.
     *
     * @param ShieldUser $user Shield user matched by verified email
     *
     * @return bool
     */
    public static function hasLocalPasswordCredential(ShieldUser $user): bool
    {
        /** @var UserIdentityModel $identityModel */
        $identityModel = model(UserIdentityModel::class);
        $identity      = $identityModel->getIdentityByType($user, Session::ID_TYPE_EMAIL_PASSWORD);

        return $identity !== null && trim((string) ($identity->secret2 ?? '')) !== '';
    }

    /**
     * Checks whether an inactive user account holds an active Shield registration activation identity
     * (`email_activate`) while an `*Activator` registration action is configured in `Auth.actions['register']`.
     *
     * Distinguishes genuinely pending post-registration accounts (which Shield's `Session::attempt()`
     * must route to `/auth/a/show`) from admin-deactivated `active = 0` accounts.
     *
     * @param ShieldUser $user Target Shield user entity
     *
     * @return bool
     */
    public static function hasPendingEmailActivation(ShieldUser $user): bool
    {
        if ($user->isBanned() || $user->active || (int) ($user->id ?? 0) <= 0) {
            return false;
        }

        $actions        = function_exists('setting') ? (array) (setting('Auth.actions') ?? []) : [];
        $registerAction = (string) ($actions['register'] ?? '');
        if ($registerAction === '' || ! str_contains($registerAction, 'Activator')) {
            return false;
        }

        try {
            /** @var UserIdentityModel $identityModel */
            $identityModel = model(UserIdentityModel::class);

            return $identityModel->getIdentityByType($user, Session::ID_TYPE_EMAIL_ACTIVATE) !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Checks whether a Shield user account is blocked from signing in (banned or admin-deactivated).
     *
     * Preserves Shield's pending activation state (`active = 0` with an active `email_activate` identity)
     * strictly for `POST /login` so Shield can prompt `/auth/a/show`, while blocking deactivated accounts.
     *
     * @param ShieldUser $user Target Shield user entity
     *
     * @return bool
     */
    public static function isUserBlockedFromAuth(ShieldUser $user): bool
    {
        if ($user->isBanned()) {
            return true;
        }

        if (! $user->active) {
            return ! self::hasPendingEmailActivation($user);
        }

        return false;
    }

    /**
     * Synchronizes both `active` and Shield's official `Bannable` status (`banned` / `null`) for a user.
     *
     * Ensures admin-deactivated accounts are rejected across Shield password login, Remember-Me,
     * Bearer Access Tokens, and Magic Link flows using Shield's built-in `ban()`/`unBan()` API.
     *
     * @param UserModel  $userModel UserMng Shield user model
     * @param ShieldUser $user      Target Shield user entity
     * @param bool       $isActive  Target active flag (`true` = active/unbanned, `false` = inactive/banned)
     *
     * @return bool
     */
    public static function syncUserActiveAndBanState(UserModel $userModel, ShieldUser $user, bool $isActive): bool
    {
        try {
            $user->active = $isActive;

            if (! $isActive) {
                if (! $user->isBanned()) {
                    $user->ban(null);

                    return true;
                }
            } elseif ($user->isBanned()) {
                $user->unBan();

                return true;
            }

            if ($user->hasChanged()) {
                return (bool) $userModel->save($user);
            }

            return true;
        } catch (\Throwable $e) {
            log_message('error', 'Account active/ban synchronization failed for user #' . (int) ($user->id ?? 0) . ': ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Deletes pending temporary authentication identities (magic link, email 2FA, activation)
     * for the target user using Shield's official identity model API.
     *
     * @param ShieldUser $user Target Shield user entity
     *
     * @return void
     */
    public static function purgePendingAuthIdentities(ShieldUser $user): void
    {
        if (empty($user->id)) {
            return;
        }

        try {
            $identityModel = model(UserIdentityModel::class);
            if ($identityModel instanceof UserIdentityModel) {
                $identityModel->deleteIdentitiesByType($user, Session::ID_TYPE_MAGIC_LINK);
                $identityModel->deleteIdentitiesByType($user, Session::ID_TYPE_EMAIL_2FA);
                $identityModel->deleteIdentitiesByType($user, Session::ID_TYPE_EMAIL_ACTIVATE);
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Pending auth identity purge failed for user #' . (int) $user->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Revokes active sessions, remember-me selectors, pending temporary identities,
     * registered devices, and Bearer access tokens for the specified user.
     *
     * @param BaseConnection|null $db     Database connection (optional)
     * @param int                 $userId Target Shield user ID
     * @param ShieldUser|null     $user   Preloaded Shield user entity if available
     *
     * @return void
     */
    public static function revokeAllSessionsAndTokensForUser(?BaseConnection $db, int $userId, ?ShieldUser $user = null): void
    {
        if ($userId <= 0) {
            return;
        }

        $targetUser = $user;
        if (! $targetUser instanceof ShieldUser && function_exists('auth')) {
            try {
                $resolved   = auth()->getProvider()->findById($userId);
                $targetUser = $resolved instanceof ShieldUser ? $resolved : null;
            } catch (\Throwable $e) {
                $targetUser = null;
            }
        }

        if ($targetUser instanceof ShieldUser) {
            self::purgePendingAuthIdentities($targetUser);

            if (function_exists('auth')) {
                try {
                    auth('session')->forget($targetUser);
                } catch (\Throwable $e) {
                    log_message('warning', 'Remember-me purge skipped for user #' . $userId . ': ' . $e->getMessage());
                }
            }

            try {
                $targetUser->revokeAllAccessTokens();
            } catch (\Throwable $e) {
                log_message('warning', 'Access token revocation skipped for user #' . $userId . ': ' . $e->getMessage());
            }
        }

        if (class_exists(UserDeviceTracker::class)) {
            try {
                UserDeviceTracker::revokeAllOtherDevices($userId, false);
            } catch (\Throwable $e) {
                log_message('warning', 'Device revocation skipped for user #' . $userId . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * Purges user-scoped settings and verification rows after permanent user deletion.
     *
     * @param BaseConnection|null $db     Database connection (optional)
     * @param int                 $userId Deleted Shield user ID
     *
     * @return void
     */
    public static function purgeDeletedUserArtifacts(?BaseConnection $db, int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        if (class_exists(UserDeviceTracker::class)) {
            try {
                UserDeviceTracker::purgeUserSettings($userId);
            } catch (\Throwable $e) {
                log_message('warning', 'User device settings purge skipped for user #' . $userId . ': ' . $e->getMessage());
            }
        }

        try {
            service('settings')->forget('LegalMng.userMarketingConsent', 'user:' . $userId);
        } catch (\Throwable $e) {
            log_message('warning', 'Legal consent setting purge skipped for user #' . $userId . ': ' . $e->getMessage());
        }

        if ($db instanceof BaseConnection) {
            try {
                $settingsTable = (string) (config('Settings')->database['table'] ?? 'settings');
                if ($settingsTable !== '' && $db->tableExists($settingsTable)) {
                    $db->table($settingsTable)->where('context', 'user:' . $userId)->delete();
                    $db->table($settingsTable)
                        ->where('class', 'LegalMng')
                        ->where('key', 'userMarketingConsent_' . $userId)
                        ->delete();
                    if (class_exists(\Modules\SettingsMng\Handlers\CachedDatabaseHandler::class)) {
                        \Modules\SettingsMng\Handlers\CachedDatabaseHandler::invalidateContext('user:' . $userId);
                        \Modules\SettingsMng\Handlers\CachedDatabaseHandler::invalidateContext(null);
                    }
                }
                if ($db->tableExists('user_email_verifications')) {
                    $db->table('user_email_verifications')->where('user_id', $userId)->delete();
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Deleted user DB artifact cleanup skipped for user #' . $userId . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * Validates a stored Shield `beforeLoginUrl` tempdata value against same-origin and allowed-host
     * boundaries (CWE-601 prevention) before `Config\Auth::loginRedirect()` reads it.
     *
     * @param string|null $rawUrl Raw tempdata redirect target
     *
     * @return string|null Validated local or allowed-host URL, or `null` when unsafe/invalid
     */
    public static function sanitizeBeforeLoginUrl(?string $rawUrl): ?string
    {
        if (! is_string($rawUrl)) {
            return null;
        }

        $candidate = trim($rawUrl);
        if ($candidate === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $candidate) === 1) {
            return null;
        }

        if (str_starts_with($candidate, '/') && ! str_starts_with($candidate, '//')) {
            return $candidate;
        }

        if (! preg_match('#^https?://#i', $candidate)) {
            return null;
        }

        $parts = parse_url($candidate);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower(trim((string) ($parts['host'] ?? ''), '.'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        $baseParts = function_exists('site_url') ? parse_url(site_url('/')) : false;
        if (is_array($baseParts)) {
            $baseScheme = strtolower((string) ($baseParts['scheme'] ?? 'http'));
            $baseHost   = strtolower(trim((string) ($baseParts['host'] ?? ''), '.'));
            $targetPort = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
            $basePort   = (int) ($baseParts['port'] ?? ($baseScheme === 'https' ? 443 : 80));
            if ($baseHost !== '' && $host === $baseHost && $targetPort === $basePort) {
                return $candidate;
            }
        }

        $hostWithPort = $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        if (class_exists(HostProfileLibrary::class) && HostProfileLibrary::isRequestHostAllowed($hostWithPort)) {
            return $candidate;
        }

        return null;
    }
}
