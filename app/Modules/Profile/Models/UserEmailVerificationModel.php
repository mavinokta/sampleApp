<?php

declare(strict_types=1);

namespace Modules\Profile\Models;

use CodeIgniter\Model;

/**
 * UserEmailVerificationModel (Email Change 6-Digit Code & Token Verification Model)
 *
 * Primary Key (`id`) is excluded from `$allowedFields` per Official CI4 User Guide rules.
 */
final class UserEmailVerificationModel extends Model
{
    /**
     * Maximum failed verification attempts allowed per pending email change code.
     */
    private const MAX_CODE_ATTEMPTS = 5;

    /**
     * Database table name.
     *
     * @var string
     */
    protected $table = 'user_email_verifications';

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
     * Default entity/array return type.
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
     * Whether field protection via `$allowedFields` is active.
     *
     * @var bool
     */
    protected $protectFields = true;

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
     * Updated timestamp column name (append-only verification rows).
     *
     * @var string
     */
    protected $updatedField = '';

    /**
     * Mass-assignable columns (PK and created_at excluded).
     *
     * @var list<string>
     */
    protected $allowedFields = [
        'user_id',
        'current_email',
        'new_email',
        'token',
        'code',
        'expires_at',
        'verified_at',
    ];

    /**
     * Whether empty inserts are permitted.
     *
     * @var bool
     */
    protected bool $allowEmptyInserts = false;

    /**
     * Whether updates only persist modified fields.
     *
     * @var bool
     */
    protected bool $updateOnlyChanged = true;

    /**
     * Clears pending unverified email change rows and attempt counters for the target user.
     *
     * @param int $userId Target user ID
     *
     * @return void
     */
    public function deletePendingForUser(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $existingIds = array_column(
            $this->select('id')
                ->where('user_id', $userId)
                ->where('verified_at IS NULL', null, false)
                ->asArray()
                ->findAll(),
            'id'
        );
        foreach ($existingIds as $oldId) {
            cache()->delete('email_verify_attempts_' . (int) $oldId);
        }

        $this->where('user_id', $userId)
            ->where('verified_at IS NULL', null, false)
            ->delete();
    }

    /**
     * Create a new email change verification record (30-minute validity).
     *
     * @param int    $userId       Target user ID
     * @param string $currentEmail Current email address
     * @param string $newEmail     Requested new email address
     *
     * @return array{token: string, code: string, new_email: string, expires_at: string}
     */
    public function createVerification(int $userId, string $currentEmail, string $newEmail): array
    {
        $this->deletePendingForUser($userId);

        $code      = (string) random_int(100000, 999999);
        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + (30 * 60));

        $this->insert([
            'user_id'       => $userId,
            'current_email' => $currentEmail,
            'new_email'     => $newEmail,
            'token'         => $token,
            'code'          => $code,
            'expires_at'    => $expiresAt,
        ]);

        return [
            'token'      => $token,
            'code'       => $code,
            'new_email'  => $newEmail,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Validates a candidate code or token against the user's latest active verification row
     * outside any database transaction so brute-force lockout deletions (`MAX_CODE_ATTEMPTS`)
     * cannot be rolled back (`CWE-307`).
     *
     * @param int    $userId      Target user ID
     * @param string $codeOrToken Submitted 6-digit code or verification token
     * @param bool   $tokenOnly   When true, only compares against the full verification token
     *
     * @return object|null Matched record on success, or null when invalid/locked out
     */
    private function validateAttemptOutsideTransaction(int $userId, string $codeOrToken, bool $tokenOnly = false): ?object
    {
        $codeOrToken = trim($codeOrToken);
        if ($codeOrToken === '' || $userId <= 0) {
            return null;
        }

        $now    = date('Y-m-d H:i:s');
        $record = $this->where('user_id', $userId)
            ->where('verified_at IS NULL', null, false)
            ->where('expires_at >=', $now)
            ->orderBy('id', 'DESC')
            ->first();

        if (! $record) {
            return null;
        }

        $cacheKey = 'email_verify_attempts_' . (int) $record->id;
        $matched  = (! $tokenOnly && strlen($codeOrToken) <= 10)
            ? hash_equals((string) ($record->code ?? ''), $codeOrToken)
            : hash_equals((string) ($record->token ?? ''), $codeOrToken);

        if (! $matched) {
            $attempts = ((int) (cache()->get($cacheKey) ?? 0)) + 1;
            if ($attempts >= self::MAX_CODE_ATTEMPTS) {
                $this->delete($record->id);
                cache()->delete($cacheKey);
            } else {
                cache()->save($cacheKey, $attempts, 1800);
            }

            return null;
        }

        cache()->delete($cacheKey);

        return $record;
    }

    /**
     * Verify an email verification request by 6-digit code or token for a given user.
     *
     * @param int    $userId      Target user ID
     * @param string $codeOrToken 6-digit verification code or token string
     *
     * @return object|null
     */
    public function verify(int $userId, string $codeOrToken): ?object
    {
        $record = $this->validateAttemptOutsideTransaction($userId, $codeOrToken, false);
        if (! $record) {
            return null;
        }

        $this->update($record->id, [
            'verified_at' => date('Y-m-d H:i:s'),
        ]);

        return $record;
    }

    /**
     * Verify by token bound strictly to the authenticated user ID (for direct email link clicks).
     *
     * @param string $token  Verification token string
     * @param int    $userId Authenticated user ID
     *
     * @return object|null
     */
    public function verifyByToken(string $token, int $userId): ?object
    {
        $record = $this->validateAttemptOutsideTransaction($userId, $token, true);
        if (! $record) {
            return null;
        }

        $this->update($record->id, [
            'verified_at' => date('Y-m-d H:i:s'),
        ]);

        return $record;
    }

    /**
     * Checks whether the given email address is already used by another user in `shield_auth_identities`.
     *
     * @param string $email         Target email address
     * @param int    $excludeUserId Current user ID to exclude
     *
     * @return bool
     */
    public function isEmailInUseByAnotherUser(string $email, int $excludeUserId): bool
    {
        $identitiesTable = config('Auth')->tables['identities'] ?? 'shield_auth_identities';
        if (! $this->db->tableExists($identitiesTable)) {
            return false;
        }

        return $this->builder($identitiesTable)
            ->where('type', 'email_password')
            ->where('secret', $email)
            ->where('user_id !=', $excludeUserId)
            ->countAllResults() > 0;
    }

    /**
     * Verifies a 6-digit email verification code and updates the user's Shield email identity inside a transaction.
     * Failed attempts and 5th-attempt lockout deletions execute outside the transaction so they cannot roll back.
     *
     * @param int    $userId Target user ID
     * @param string $code   6-digit verification code
     *
     * @return object|null Verified record on success, or null when invalid
     */
    public function verifyAndApplyCode(int $userId, string $code): ?object
    {
        $record = $this->validateAttemptOutsideTransaction($userId, $code, false);
        if (! $record) {
            return null;
        }

        return $this->finalizeVerifiedRecordInTransaction($record);
    }

    /**
     * Verifies an email verification token from a link for the authenticated user and updates the Shield email identity inside a transaction.
     *
     * @param string $token  Verification token string
     * @param int    $userId Authenticated user ID
     *
     * @return object|null Verified record on success, or null when invalid
     */
    public function verifyAndApplyToken(string $token, int $userId): ?object
    {
        $record = $this->validateAttemptOutsideTransaction($userId, $token, true);
        if (! $record) {
            return null;
        }

        return $this->finalizeVerifiedRecordInTransaction($record);
    }

    /**
     * Persists the `verified_at` timestamp and updates Shield's user email identity inside an atomic transaction.
     *
     * @param object $record Matched pending verification row
     *
     * @return object|null Verified record on commit, or null on rollback
     */
    private function finalizeVerifiedRecordInTransaction(object $record): ?object
    {
        $this->db->transBegin();

        try {
            $this->update($record->id, [
                'verified_at' => date('Y-m-d H:i:s'),
            ]);

            if (! $this->applyEmailToUserTables((int) $record->user_id, (string) $record->new_email)) {
                $this->db->transRollback();

                return null;
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return null;
            }
            $this->db->transCommit();

            return $record;
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }

            throw $e;
        }
    }

    /**
     * Updates the user's email address via the official Shield UserModel API
     * and synchronizes the in-memory `auth()->user()` entity for the current request.
     * Re-checks email uniqueness inside the active transaction to prevent TOCTOU races.
     *
     * @param int    $userId   Target user ID
     * @param string $newEmail Verified email address
     *
     * @return bool
     */
    private function applyEmailToUserTables(int $userId, string $newEmail): bool
    {
        if ($this->isEmailInUseByAnotherUser($newEmail, $userId)) {
            return false;
        }

        $userModel  = model(\Modules\UserMng\Models\UserModel::class);
        $shieldUser = $userModel->findById($userId);
        if ($shieldUser === null) {
            return false;
        }

        $shieldUser->setEmail($newEmail);
        $userModel->save($shieldUser);

        if (function_exists('auth') && auth()->loggedIn() && (int) (auth()->id() ?? 0) === $userId) {
            $activeUser = auth()->user();
            if ($activeUser !== null && method_exists($activeUser, 'setEmail')) {
                $activeUser->setEmail($newEmail);
            }
        }

        return true;
    }

    /**
     * Links or updates a Google OAuth 2.0 identity via Shield's official `UserIdentityModel` (leaving `secret2` null).
     *
     * @param int         $userId        Target Shield user ID
     * @param string      $googleId      Google subject identifier (`sub`)
     * @param string      $googleName    Display name from Google profile
     * @param string|null $googleEmail   Email address from Google profile
     * @param string|null $googlePicture Avatar URL from Google profile
     * @param string      $accessToken   Unused OAuth token placeholder (kept for signature compatibility; `secret2` is stored as `null`)
     *
     * @return void
     */
    public function linkGoogleIdentity(
        int $userId,
        string $googleId,
        string $googleName,
        ?string $googleEmail,
        ?string $googlePicture,
        string $accessToken = ''
    ): void {
        $identityModel = model(\CodeIgniter\Shield\Models\UserIdentityModel::class);
        $existingOther = $identityModel
            ->where('type', 'google')
            ->where('secret', $googleId)
            ->where('user_id !=', $userId)
            ->first();

        if ($existingOther !== null) {
            throw new \RuntimeException(lang('Profile.profile_page.email_in_use'));
        }

        $this->db->transBegin();

        try {
            $identityModel
                ->where('user_id', $userId)
                ->where('type', 'google')
                ->delete();

            $identityModel->insert([
                'user_id' => $userId,
                'type'    => 'google',
                'name'    => $googleName,
                'secret'  => $googleId,
                'secret2' => null,
                'extra'   => json_encode([
                    'email'   => $googleEmail,
                    'name'    => $googleName,
                    'picture' => $googlePicture,
                ]),
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                throw new \RuntimeException('Failed to link Google identity.');
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }

            throw $e;
        }
    }

    /**
     * Unlinks any Google OAuth 2.0 identity from the specified user ID via Shield's `UserIdentityModel`.
     *
     * @param int $userId Target user ID
     *
     * @return void
     */
    public function unlinkGoogleIdentity(int $userId): void
    {
        model(\CodeIgniter\Shield\Models\UserIdentityModel::class)
            ->where('user_id', $userId)
            ->where('type', 'google')
            ->delete();
    }

    /**
     * Verifies a user's current plain-text password against their `email_password` Shield identity.
     *
     * @param int    $userId        Target user ID
     * @param string $plainPassword Plain-text password to verify
     *
     * @return bool
     */
    public function verifyUserCurrentPassword(int $userId, string $plainPassword): bool
    {
        $identitiesTable = config('Auth')->tables['identities'] ?? 'shield_auth_identities';
        if ($userId <= 0 || $plainPassword === '' || ! $this->db->tableExists($identitiesTable)) {
            return false;
        }

        $identity = $this->builder($identitiesTable)
            ->where('user_id', $userId)
            ->where('type', 'email_password')
            ->get()
            ->getRow();

        if (! $identity) {
            return false;
        }

        return service('passwords')->verify($plainPassword, (string) ($identity->secret2 ?? ''));
    }
}
