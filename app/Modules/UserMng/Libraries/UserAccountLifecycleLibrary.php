<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User as ShieldUser;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Modules\Profile\Libraries\UserDeviceTracker;

/**
 * UserAccountLifecycleLibrary
 *
 * Centralizes Shield identity revocation, session/token invalidation, and deleted-user
 * artifact cleanup across deactivation, password changes, and permanent deletion flows.
 */
final class UserAccountLifecycleLibrary
{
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
                UserDeviceTracker::revokeAllOtherDevices($userId);
            } catch (\Throwable $e) {
                log_message('warning', 'Device revocation skipped for user #' . $userId . ': ' . $e->getMessage());
            }
        }

        if ($db instanceof BaseConnection) {
            try {
                if ($db->tableExists('user_devices')) {
                    $db->table('user_devices')->where('user_id', $userId)->delete();
                }
            } catch (\Throwable $e) {
                log_message('warning', 'User devices table cleanup skipped for user #' . $userId . ': ' . $e->getMessage());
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
                if ($db->tableExists('settings')) {
                    $db->table('settings')->where('context', 'user:' . $userId)->delete();
                }
                if ($db->tableExists('user_verifications')) {
                    $db->table('user_verifications')->where('user_id', $userId)->delete();
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Deleted user DB artifact cleanup skipped for user #' . $userId . ': ' . $e->getMessage());
            }
        }
    }
}
