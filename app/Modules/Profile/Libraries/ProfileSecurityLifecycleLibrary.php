<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Shield\Entities\User as ShieldUser;
use CodeIgniter\Shield\Models\RememberModel;
use Modules\Profile\Models\UserEmailVerificationModel;
use Modules\Profile\Validation\ProfileValidation;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Models\UserModel;

/**
 * ProfileSecurityLifecycleLibrary
 *
 * Encapsulates credential-change revocation/regeneration lifecycle, email verification delivery,
 * and password-vs-OAuth account closure confirmation for Profile controllers.
 */
final class ProfileSecurityLifecycleLibrary
{
    /**
     * Revokes other device sessions, purges temporary pending Shield auth identities
     * (`magic-link`, `email_2fa`, `email_activate`), optionally clears pending email changes,
     * and rotates the active session ID after a password or email change.
     *
     * @param int                        $userId                  Target Shield user ID
     * @param object|null                $user                    Optional Shield user entity
     * @param UserEmailVerificationModel $verificationModel       Email verification model instance
     * @param bool                       $clearPendingEmailChanges Whether to delete unverified email change rows
     *
     * @return void
     */
    public static function hardenAfterCredentialChange(
        int $userId,
        ?object $user,
        UserEmailVerificationModel $verificationModel,
        bool $clearPendingEmailChanges = false
    ): void {
        if ($userId <= 0) {
            return;
        }

        $shieldUser = $user instanceof ShieldUser
            ? $user
            : model(UserModel::class)->findById($userId);

        if ($shieldUser instanceof ShieldUser && class_exists(UserAccountLifecycleLibrary::class)) {
            UserAccountLifecycleLibrary::purgePendingAuthIdentities($shieldUser);
        }

        if ($clearPendingEmailChanges) {
            $verificationModel->deletePendingForUser($userId);
        }

        UserDeviceTracker::revokeAllOtherDevices($userId);

        if ((! function_exists('is_cli') || ! is_cli()) && session_status() === PHP_SESSION_ACTIVE) {
            try {
                session()->regenerate(false);
                UserDeviceTracker::syncCurrentSessionId($userId);
            } catch (\Throwable $e) {
                log_message('warning', '[Profile] Session regeneration skipped after credential change: {msg}', ['msg' => $e->getMessage()]);
            }
        }
    }

    /**
     * Creates a pending email verification record and dispatches the 6-digit code + confirmation link via email.
     * Cleans up the pending record immediately if mail delivery fails.
     *
     * @param int                        $userId            Target Shield user ID
     * @param string                     $currentEmail      Current verified email address
     * @param string                     $newEmail          Requested new email address
     * @param UserEmailVerificationModel $verificationModel Email verification model instance
     *
     * @return bool True when delivered successfully, false otherwise
     */
    public static function sendEmailChangeVerification(
        int $userId,
        string $currentEmail,
        string $newEmail,
        UserEmailVerificationModel $verificationModel
    ): bool {
        $verification = $verificationModel->createVerification($userId, $currentEmail, $newEmail);
        $verifyUrl    = site_url("profile/verify-email/{$verification['token']}");
        $emailService = service('email');
        $emailService->setTo($newEmail);
        $emailService->setSubject(lang('Profile.email_verify_subject'));
        $emailService->setMessage(lang('Profile.email_verify_body', [$verification['code'], $verifyUrl]));

        $sent = false;
        try {
            $sent = (bool) $emailService->send(false);
        } catch (\Throwable $e) {
            log_message('error', '[Profile] Email verification send error: {msg}', ['msg' => $e->getMessage()]);
        }

        if (! $sent) {
            $verificationModel->deletePendingForUser($userId);
            log_message('error', '[Profile] Email verification delivery failed for user {uid}', ['uid' => $userId]);

            return false;
        }

        return true;
    }

    /**
     * Validates owner confirmation before permanent self-service account closure.
     * Requires `currentPassword` when a local password exists, or matching `confirmIdentity`
     * (account email or username) for Google-OAuth-only accounts without a local password.
     *
     * @param BaseConnection             $db                Active database connection
     * @param UserEmailVerificationModel $verificationModel Email verification model instance
     * @param object                     $user              Authenticated Shield user entity
     * @param string                     $resolvedEmail     Resolved primary email address
     * @param array<string, mixed>       $input             Normalized POST/JSON payload
     *
     * @return string|null Localized error message on failure, or null when confirmed
     */
    public static function validateAccountClosureConfirmation(
        BaseConnection $db,
        UserEmailVerificationModel $verificationModel,
        object $user,
        string $resolvedEmail,
        array $input
    ): ?string {
        $userId      = (int) ($user->id ?? 0);
        $hasLocalPwd = ProfileAuditAndIdentityLibrary::hasLocalPassword($db, $userId);
        $validation  = service('validation');
        $validation->reset();

        if ($hasLocalPwd) {
            $data = ['currentPassword' => (string) ($input['currentPassword'] ?? '')];
            $validation->setRules(ProfileValidation::deleteAccountRules(true));
            if (! $validation->run($data)) {
                $errors = $validation->getErrors();

                return (string) reset($errors);
            }
            if (! $verificationModel->verifyUserCurrentPassword($userId, $data['currentPassword'])) {
                return lang('Profile.current_password_incorrect');
            }

            return null;
        }

        $candidate = trim((string) ($input['confirmIdentity'] ?? $input['currentPassword'] ?? ''));
        $validation->setRules(ProfileValidation::deleteAccountRules(false));
        if (! $validation->run(['confirmIdentity' => $candidate])) {
            $errors = $validation->getErrors();

            return (string) reset($errors);
        }

        $lowerCandidate = strtolower($candidate);
        $lowerEmail     = strtolower(trim($resolvedEmail));
        $lowerUsername  = strtolower(trim((string) ($user->username ?? '')));
        $matchesEmail   = $lowerEmail !== '' && hash_equals($lowerEmail, $lowerCandidate);
        $matchesUser    = $lowerUsername !== '' && hash_equals($lowerUsername, $lowerCandidate);

        if (! $matchesEmail && ! $matchesUser) {
            return lang('Profile.validation.delete_identity_mismatch');
        }

        return null;
    }

    /**
     * Deletes a single session row from `DatabaseHandler` storage (`ci_sessions`) when configured.
     *
     * @param string $sid       PHP session ID
     * @param string $ipAddress Stored client IP address for `Session::$matchIP` matching
     *
     * @return void
     */
    public static function deleteDatabaseSessionRecord(string $sid, string $ipAddress = ''): void
    {
        if ($sid === '') {
            return;
        }

        $sessConfig = config('Session');
        $driver     = (string) ($sessConfig->driver ?? \CodeIgniter\Session\Handlers\FileHandler::class);
        if (! is_a($driver, \CodeIgniter\Session\Handlers\DatabaseHandler::class, true)) {
            return;
        }

        $table = (string) ($sessConfig->savePath ?? '');
        if ($table === '') {
            return;
        }

        try {
            $cookieName = (string) ($sessConfig->cookieName ?: 'ci_session');
            $db         = \Config\Database::connect($sessConfig->DBGroup ?? null);
            $builder    = $db->table($table)->where('id', $cookieName . ':' . $sid);
            if ((bool) ($sessConfig->matchIP ?? false) && $ipAddress !== '') {
                $builder->where('ip_address', $ipAddress);
            }
            $builder->delete();
        } catch (\Throwable $e) {
            log_message('warning', 'Database session cleanup skipped: ' . $e->getMessage());
        }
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
        $browser = lang('Profile.device_web_browser');
        if (stripos($ua, 'Edg/') !== false || stripos($ua, 'Edge/') !== false) {
            $browser = 'Microsoft Edge';
        } elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) {
            $browser = 'Opera';
        } elseif (stripos($ua, 'Brave') !== false) {
            $browser = 'Brave';
        } elseif (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false) {
            $browser = 'Google Chrome';
        } elseif (stripos($ua, 'Firefox/') !== false) {
            $browser = 'Mozilla Firefox';
        } elseif (stripos($ua, 'Safari/') !== false && stripos($ua, 'Chrome/') === false) {
            $browser = 'Apple Safari';
        }

        $os         = lang('Profile.device_desktop_os');
        $deviceIcon = 'pi-desktop';
        if (stripos($ua, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false || stripos($ua, 'iOS') !== false) {
            $os         = 'iOS';
            $deviceIcon = 'pi-mobile';
        } elseif (stripos($ua, 'Android') !== false) {
            $os         = 'Android';
            $deviceIcon = 'pi-mobile';
        } elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) {
            $os = 'macOS';
        } elseif (stripos($ua, 'Linux') !== false) {
            $os = 'Linux';
        }

        return [
            'deviceName' => $browser . ' · ' . $os,
            'deviceIcon' => $deviceIcon,
            'browser'    => $browser,
            'os'         => $os,
        ];
    }

    /**
     * Extracts the Shield remember-me token selector (`selector:validator`) from the active request or queued response cookie.
     *
     * @return string Non-secret hex selector string, or empty string when absent
     */
    public static function resolveCurrentRememberSelector(): string
    {
        try {
            $cookieName = (string) (setting('Auth.sessionConfig')['rememberCookieName'] ?? 'remember');
            if ($cookieName === '') {
                return '';
            }

            $cookiePrefix = (string) (setting('Cookie.prefix') ?? config('Cookie')->prefix ?? '');
            $prefixedName = $cookiePrefix . $cookieName;
            $rawToken     = '';
            $req          = service('request');
            if ($req instanceof IncomingRequest) {
                $rawToken = (string) ($req->getCookie($prefixedName) ?? '');
                if ($rawToken === '' && $cookiePrefix !== '') {
                    $rawToken = (string) ($req->getCookie($cookieName) ?? '');
                }
            }

            if ($rawToken === '') {
                $respCookie = service('response')->getCookie($cookieName, $cookiePrefix);
                if ($respCookie !== null) {
                    $rawToken = (string) $respCookie->getValue();
                }
            }

            if ($rawToken === '' || ! str_contains($rawToken, ':')) {
                return '';
            }

            [$selector] = explode(':', $rawToken, 2);
            $selector   = trim($selector);

            return preg_match('/\A[a-f0-9]{16,64}\z/i', $selector) === 1 ? $selector : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Deletes a single Shield remember-me token row by selector for the given user via `RememberModel`.
     *
     * @param int    $userId   Target Shield user ID
     * @param string $selector Remember-me selector value
     *
     * @return void
     */
    public static function revokeRememberTokenBySelector(int $userId, string $selector): void
    {
        if ($userId <= 0 || $selector === '') {
            return;
        }

        try {
            $rememberModel = model(RememberModel::class);
            $rememberModel
                ->where('user_id', $userId)
                ->where('selector', $selector)
                ->delete();
        } catch (\Throwable $e) {
        }
    }

    /**
     * Expires the Shield remember-me cookie on the outgoing HTTP response.
     *
     * @return void
     */
    public static function expireCurrentRememberCookie(): void
    {
        try {
            $cookieName = (string) (setting('Auth.sessionConfig')['rememberCookieName'] ?? 'remember');
            if ($cookieName === '') {
                return;
            }

            service('response')->deleteCookie(
                $cookieName,
                (string) (setting('Cookie.domain') ?? ''),
                (string) (setting('Cookie.path') ?? '/'),
                (string) (setting('Cookie.prefix') ?? '')
            );
        } catch (\Throwable $e) {
        }
    }
}
