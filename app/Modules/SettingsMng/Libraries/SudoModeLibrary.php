<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Modules\ModuleMng\Models\SystemActivityLogModel;

/**
 * SudoModeLibrary — Short-Lived Password Re-Confirmation Window for Destructive Admin Actions.
 *
 * Verifies the active Shield user's current password via `Passwords::verify()` and records a
 * temporary confirmation timestamp inside the authenticated PHP session (default 15 minutes).
 */
final class SudoModeLibrary
{
    /** @var string Session key storing the Sudo confirmation Unix timestamp */
    private const SESSION_TS_KEY = 'security_sudo_confirmed_at';

    /** @var string Session key binding the Sudo confirmation to the confirming user ID */
    private const SESSION_USER_KEY = 'security_sudo_user_id';

    /** @var int Default Sudo confirmation window lifetime in seconds (15 minutes) */
    private const DEFAULT_TTL = 900;

    /**
     * Site settings whose change weakens authentication (`superadmin` + Sudo Mode only).
     *
     * @var list<string>
     */
    public const AUTH_SECURITY_FLAGS = ['force2FA', 'requireEmailActivation', 'allowRegistration', 'allowGoogleLogin'];

    /**
     * Extracts the optional inline Sudo password (`sudo_password` / `sudoPassword`) from a request payload.
     *
     * @param array<string, mixed> $payload Decoded JSON or POST payload
     *
     * @return string|null
     */
    public static function resolveInlinePassword(array $payload): ?string
    {
        $raw = $payload['sudo_password'] ?? $payload['sudoPassword'] ?? null;

        return is_scalar($raw) ? (string) $raw : null;
    }

    /**
     * Returns the standardized `SEC-05` HTTP 428 `SUDO_REQUIRED` JSON payload.
     *
     * @param string|null $customMessage Optional module-specific localized message override
     *
     * @return array{success: false, error_code: string, sudoRequired: true, message: string}
     */
    public static function requiredPayload(?string $customMessage = null): array
    {
        $resolvedMessage = ($customMessage !== null && trim($customMessage) !== '')
            ? $customMessage
            : lang('Settings.sec_policy.sudo_required');

        return [
            'success'      => false,
            'error_code'   => 'SUDO_REQUIRED',
            'sudoRequired' => true,
            'message'      => $resolvedMessage,
        ];
    }

    /**
     * Lists `AUTH_SECURITY_FLAGS` whose submitted value differs from the stored value.
     *
     * Missing submitted keys count as `false`, mirroring `SettingsStateLibrary::persistSettings()`.
     *
     * @param array<string, mixed> $submitted Normalized settings payload
     * @param array<string, mixed> $current   Current `SettingsStateLibrary::getSiteSettings()` snapshot
     *
     * @return list<string>
     */
    public static function changedAuthSecurityFlags(array $submitted, array $current): array
    {
        $changed = [];
        foreach (self::AUTH_SECURITY_FLAGS as $flag) {
            $newRaw = $submitted[$flag] ?? false;
            $newVal = is_bool($newRaw) ? $newRaw : in_array(strtolower(trim((string) $newRaw)), ['1', 'true', 'on', 'yes'], true);
            if ($newVal !== (bool) ($current[$flag] ?? false)) {
                $changed[] = $flag;
            }
        }

        return $changed;
    }

    /**
     * Resolves the active Sudo confirmation TTL in seconds (clamped 300..3600).
     *
     * @param int|null $overrideTtl Optional explicit TTL override
     *
     * @return int
     */
    public static function resolveTtlSeconds(?int $overrideTtl = null): int
    {
        if ($overrideTtl !== null) {
            return max(300, min(3600, $overrideTtl));
        }

        try {
            $minutes = (int) (SecurityPolicyLibrary::getPolicy()['sudoTtlMinutes'] ?? 15);

            return max(300, min(3600, $minutes * 60));
        } catch (\Throwable $e) {
            return self::DEFAULT_TTL;
        }
    }

    /**
     * Checks whether the currently logged-in user holds a valid non-expired Sudo confirmation.
     *
     * @param int|null $ttlSeconds Optional TTL override in seconds
     *
     * @return bool
     */
    public static function isConfirmed(?int $ttlSeconds = null): bool
    {
        return self::remainingSeconds($ttlSeconds) > 0;
    }

    /**
     * Returns the remaining Sudo window duration in seconds, or `0` if expired/unconfirmed.
     *
     * @param int|null $ttlSeconds Optional TTL override in seconds
     *
     * @return int
     */
    public static function remainingSeconds(?int $ttlSeconds = null): int
    {
        if (! function_exists('auth') || ! auth()->loggedIn()) {
            return 0;
        }

        $actorId = (int) (auth()->id() ?? 0);
        if ($actorId <= 0) {
            return 0;
        }

        $session     = session();
        $confirmedAt = (int) ($session->get(self::SESSION_TS_KEY) ?? 0);
        $sudoUserId  = (int) ($session->get(self::SESSION_USER_KEY) ?? 0);
        if ($confirmedAt <= 0 || $sudoUserId !== $actorId) {
            return 0;
        }

        $ttl       = self::resolveTtlSeconds($ttlSeconds);
        $remaining = ($confirmedAt + $ttl) - time();

        return $remaining > 0 ? $remaining : 0;
    }

    /**
     * Verifies the current user's Shield password and opens a fresh Sudo confirmation window.
     *
     * @param string   $password   Plaintext password submitted for re-confirmation
     * @param int|null $ttlSeconds Optional TTL override in seconds
     *
     * @return bool
     */
    public static function verifyAndConfirm(string $password, ?int $ttlSeconds = null): bool
    {
        if ($password === '' || ! function_exists('auth') || ! auth()->loggedIn()) {
            return false;
        }

        $maxBytes = (config('Auth')->hashAlgorithm === PASSWORD_BCRYPT) ? 72 : 4096;
        if (strlen($password) > $maxBytes) {
            return false;
        }

        $user = auth()->user();
        if ($user === null || (int) ($user->id ?? 0) <= 0) {
            return false;
        }

        $actorId   = (int) $user->id;
        $throttler = service('throttler');
        if (! $throttler->check('sudo_verify_u_' . $actorId, 5, MINUTE)) {
            return false;
        }

        /** @var UserIdentityModel $identityModel */
        $identityModel = model(UserIdentityModel::class);
        $identity      = $identityModel->getIdentityByType($user, Session::ID_TYPE_EMAIL_PASSWORD);
        if ($identity === null || empty($identity->secret2)) {
            return false;
        }

        if (! service('passwords')->verify($password, (string) $identity->secret2)) {
            if (class_exists(SystemActivityLogModel::class)) {
                SystemActivityLogModel::recordModuleActivity('security', 'sudo_failed', $actorId, [
                    'action_type' => 'sudo_failed',
                    'ttl_minutes' => (int) round(self::resolveTtlSeconds($ttlSeconds) / 60),
                ]);
            }

            return false;
        }

        $ttl = self::resolveTtlSeconds($ttlSeconds);
        session()->set([
            self::SESSION_TS_KEY   => time(),
            self::SESSION_USER_KEY => $actorId,
        ]);

        SystemActivityLogModel::recordModuleActivity('security', 'sudo_confirm', $actorId, [
            'ttl_seconds' => $ttl,
        ]);

        return true;
    }

    /**
     * Ensures the session holds a valid Sudo confirmation, falling back to inline password verification.
     *
     * @param string|null $inlinePassword Optional password provided in the destructive request payload
     * @param int|null    $ttlSeconds     Optional TTL override in seconds
     *
     * @return bool
     */
    public static function ensureConfirmedOrVerify(?string $inlinePassword = null, ?int $ttlSeconds = null): bool
    {
        if (self::isConfirmed($ttlSeconds)) {
            return true;
        }

        if ($inlinePassword !== null && $inlinePassword !== '') {
            return self::verifyAndConfirm($inlinePassword, $ttlSeconds);
        }

        return false;
    }

    /**
     * Revokes the current user's Sudo confirmation state from the PHP session.
     *
     * @return void
     */
    public static function revoke(): void
    {
        session()->remove([self::SESSION_TS_KEY, self::SESSION_USER_KEY]);
    }
}
