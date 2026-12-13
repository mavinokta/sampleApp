<?php

declare(strict_types=1);

namespace Modules\UserMng\Models;

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User as ShieldUser;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel as ShieldUserModel;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\Profile\Models\ProfileModel;
use Modules\UserMng\Libraries\UserAccessPolicyLibrary;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Libraries\UserAuditHistoryLibrary;
use Modules\UserMng\Libraries\UserListQueryLibrary;

/**
 * UserModel (main user model of the UserMng module — Biblio gold standard)
 *
 * Extends CodeIgniter Shield's `UserModel` and adds:
 * - user queries joined with `profiles` and the Shield identities table (`getUsersWithAccounts`),
 * - self-contained audit trail logging (`logUserActivity`, `getUserActivityHistory`) with zero traits,
 * - parameterized filtering with column whitelists, a safe `ORDER BY` whitelist and
 *   `ProfileImageStorage` WebP thumbnail URL enrichment.
 */
final class UserModel extends ShieldUserModel
{
    /**
     * Shield user entity return class.
     *
     * @var string
     */
    protected $returnType = 'Modules\UserMng\Entities\User';

    /**
     * Enforces `$allowedFields` protection on model writes.
     *
     * @var bool
     */
    protected $protectFields = true;

    /**
     * Storage timestamp format.
     *
     * @var string
     */
    protected $dateFormat = 'datetime';

    /**
     * Removes the PK and automatic timestamp fields from Shield's `$allowedFields`.
     *
     * @return void
     */
    protected function initialize(): void
    {
        parent::initialize();

        // The PK (id) and automatic timestamps are excluded from mass assignment (CI4 User Guide models/model.html#allowedfields)
        $this->allowedFields = array_values(array_diff(
            $this->allowedFields,
            ['id', 'created_at', 'updated_at', 'deleted_at']
        ));
    }

    /**
     * Creates a new Shield user and its related `profiles` row inside a single transaction.
     *
     * @param array<string, mixed> $userData    Shield user fields (`username`, `email`, `password`, ...)
     * @param array<string, mixed> $profileData Optional `profiles` fields
     *
     * @return \CodeIgniter\Shield\Entities\User|null The created user, or null on failure
     */
    public function create(array $userData, array $profileData = []): ?\CodeIgniter\Shield\Entities\User
    {
        $this->db->transBegin();

        try {
            // Shield has no `create()`; the official flow is createNewUser() + save() + findById()
            if (! $this->save($this->createNewUser($userData))) {
                $this->db->transRollback();
                log_message('error', 'Error creating user: ' . json_encode($this->errors()));

                return null;
            }

            $user = $this->findById((int) $this->getInsertID());

            if ($user && ! empty($profileData) && isset($user->id)) {
                $profileModel           = new ProfileModel();
                $profileData['user_id'] = (int) $user->id;

                if (! $profileModel->insert($profileData)) {
                    $this->db->transRollback();
                    log_message('error', 'Error creating user profile: ' . json_encode($profileModel->errors()));

                    return null;
                }
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return null;
            }

            $this->db->transCommit();
            if ($user && isset($user->id)) {
                $this->logUserActivity('create', (int) $user->id, [
                    'new' => [
                        'username' => $user->username ?? '',
                        'active'   => (int) ($user->active ?? 1),
                    ],
                ]);
            }

            return $user;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'Error creating user: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Deletes a user account and its profile inside a transaction; after commit it also
     * removes the profile image and its WebP thumbnail, if any.
     *
     * `$userId` takes precedence. To delete an orphan profile (one without a user), pass
     * `$userId = 0` and the `$profileId`. The two IDs are never guessed from a single parameter;
     * otherwise a `profiles.id` equal to another user's id could delete the wrong account.
     *
     * @param int      $userId    Shield user ID, or 0 for an orphan profile
     * @param int|null $profileId Profile ID (`profiles.id`, used only when `$userId` is 0)
     *
     * @return bool True when the account was deleted
     */
    public function deleteUserAccount(int $userId, ?int $profileId = null): bool
    {
        if ($userId <= 0 && ($profileId ?? 0) <= 0) {
            return false;
        }

        $profileModel = new ProfileModel();
        $user         = $userId > 0 ? $this->findById($userId) : null;
        $profile      = null;

        if ($user) {
            $profile = $profileModel->findByUserId((int) $user->id);
        } elseif ($userId <= 0 && ($profileId ?? 0) > 0) {
            $profile = $profileModel->find($profileId);
            if ($profile && ! empty($profile->user_id)) {
                $user = $this->findById((int) $profile->user_id);
            }
        }

        if (! $user && ! $profile) {
            log_message('error', 'Error deleting user account: User/Profile not found (userId=' . $userId . ', profileId=' . (int) $profileId . ')');

            return false;
        }

        $targetUserId  = $user ? (int) $user->id : (int) ($profile->user_id ?? 0);
        $deletedName   = $user ? (string) ($user->username ?? '') : (string) ($profile->full_name ?? '');
        $oldImage      = $profile && ! empty($profile->image) ? (string) $profile->image : null;

        $this->db->transBegin();

        try {
            if ($profile && ! empty($profile->id)) {
                $profileModel->delete((int) $profile->id);
            }

            if ($user && ! empty($user->id)) {
                UserAccountLifecycleLibrary::purgePendingAuthIdentities($user);
                if (function_exists('auth')) {
                    auth('session')->forget($user);
                }
                $user->revokeAllAccessTokens();
                $this->delete((int) $user->id, true);
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return false;
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'Error deleting user account: ' . $e->getMessage());

            return false;
        }

        if ($oldImage !== null && class_exists(ProfileImageStorage::class)) {
            ProfileImageStorage::deleteImageWithThumb($oldImage);
        }

        if ($targetUserId > 0) {
            UserAccountLifecycleLibrary::revokeAllSessionsAndTokensForUser(null, $targetUserId);
            UserAccountLifecycleLibrary::purgeDeletedUserArtifacts($this->db, $targetUserId);
            $this->logUserActivity('delete', $targetUserId, ['name' => $deletedName]);
            Events::trigger('user.deleted', $targetUserId);
        }

        return true;
    }

    /**
     * Lists users together with their profile, email, groups and image thumbnail URLs.
     *
     * @param array<string, mixed> $dataLike  LIKE filters (see `applyFiltersToBuilder()`)
     * @param array<string, mixed> $dataWhere Exact-match filters (see `applyFiltersToBuilder()`)
     * @param string               $order     `"column DIR"`; the column must be in `ALLOWED_SORT_COLUMNS`
     * @param int                  $limit     Page size (clamped to 1..100)
     * @param int                  $start     Offset
     *
     * @return list<object>
     */
    public function getUsersWithAccounts(
        array $dataLike = [],
        array $dataWhere = [],
        string $order = 'username ASC',
        int $limit = 10,
        int $start = 0
    ): array {
        return UserListQueryLibrary::getUsersWithAccounts($this, $this->tables, $dataLike, $dataWhere, $order, $limit, $start);
    }

    /**
     * Returns the total number of users matching the filters.
     *
     * @param array<string, mixed> $dataLike  LIKE filters
     * @param array<string, mixed> $dataWhere Exact-match filters
     *
     * @return int
     */
    public function countUsersWithAccounts(array $dataLike = [], array $dataWhere = []): int
    {
        return UserListQueryLibrary::countUsersWithAccounts($this, $this->tables, $dataLike, $dataWhere);
    }

    /**
     * Returns whether the `activity_logs` table exists; logging is skipped silently when it does not.
     *
     * @return bool
     */
    protected function isAuditAvailable(): bool
    {
        return UserAuditHistoryLibrary::isAuditAvailable($this->db);
    }

    /**
     * Writes a user management action to `activity_logs`.
     *
     * @param string                    $action  Action type (`create`, `update`, `delete`, `status`, `password_reset`, ...)
     * @param int                       $userId  Target Shield user ID
     * @param array<string, mixed>|null $details Old/new values or description details
     *
     * @return void
     */
    public function logUserActivity(string $action, int $userId, ?array $details = null): void
    {
        UserAuditHistoryLibrary::logUserActivity($this->db, $action, $userId, $details);
    }

    /**
     * Normalizes a value for comparison / log display.
     * Only complete date / date-time values are shortened to `YYYY-MM-DD`.
     *
     * @param mixed $val
     *
     * @return mixed
     */
    protected function normalizeAuditValue(mixed $val): mixed
    {
        return UserAuditHistoryLibrary::normalizeAuditValue($val);
    }

    /**
     * Returns the merged audit trail of a user from both the Shield users and the `profiles` logs, newest first.
     *
     * @param int      $userId    Target Shield user ID
     * @param int|null $profileId Related profile ID (`profiles.id`)
     * @param int      $limit     Maximum number of entries (1..100)
     * @param bool     $maskNotes Whether to mask admin notes and notes-only profile rows
     *
     * @return list<array<string, mixed>>
     */
    public function getUserActivityHistory(int $userId, ?int $profileId = null, int $limit = 20, bool $maskNotes = false): array
    {
        return UserAuditHistoryLibrary::getUserActivityHistory($this->db, $userId, $profileId, $limit, $maskNotes);
    }

    /**
     * Resolves a user's email address by Shield user ID, falling back to `shield_auth_identities`.
     *
     * @param int $userId Shield user ID
     *
     * @return string
     */
    public function resolveUserEmailById(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        $user = $this->findById($userId);
        if ($user && method_exists($user, 'getEmail') && ! empty($user->getEmail())) {
            return (string) $user->getEmail();
        }

        $identitiesTable = $this->tables['identities'] ?? 'shield_auth_identities';
        if (! $this->db->tableExists($identitiesTable)) {
            return '';
        }

        $identityRow = $this->builder($identitiesTable)
            ->where('user_id', $userId)
            ->where('type', 'email_password')
            ->get()
            ->getRow();

        return $identityRow ? (string) ($identityRow->secret ?? $identityRow->name ?? '') : '';
    }

    /**
     * Returns localized gender select options.
     *
     * @return list<array<string, mixed>>
     */
    public function getGenderOptions(): array
    {
        return [
            ['code' => 'male', 'name' => ['tr' => lang('UserMng.gender_male', [], 'tr'), 'en' => lang('UserMng.gender_male', [], 'en')]],
            ['code' => 'female', 'name' => ['tr' => lang('UserMng.gender_female', [], 'tr'), 'en' => lang('UserMng.gender_female', [], 'en')]],
        ];
    }

    /**
     * Returns Shield groups with localized titles and descriptions applied.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getTranslatedGroups(): array
    {
        return UserAccessPolicyLibrary::getTranslatedGroups();
    }

    /**
     * Attaches `profileImageUrl` and `profileThumbUrl` properties to the profile object.
     *
     * @param object $profile Profile record object
     *
     * @return object
     */
    public function enrichProfileImageUrls(object $profile): object
    {
        $profileModel = new ProfileModel();
        if (method_exists($profileModel, 'formatForClient')) {
            return $profileModel->formatForClient($profile);
        }

        $imgFile = ! empty($profile->image) ? (string) $profile->image : null;
        if (class_exists(ProfileImageStorage::class)) {
            $profile->profileImageUrl = ProfileImageStorage::url($imgFile);
            $profile->profileThumbUrl = ProfileImageStorage::thumbUrl($imgFile);
        } else {
            $url                      = $imgFile ? base_url('uploads/profile/' . $imgFile) : null;
            $profile->profileImageUrl = $url;
            $profile->profileThumbUrl = $url;
        }

        return $profile;
    }

    /**
     * Resolves a Shield user and their `profiles` row strictly by Shield user ID.
     * Creates a missing profile row in the database only when `$autoCreateProfile` is `true`.
     *
     * @param int|string|null $userId            Target Shield user ID
     * @param bool            $autoCreateProfile When `true`, inserts a missing profile row for write paths
     *
     * @return array{0: ?object, 1: ?object} `[$user, $profile]`
     */
    public function resolveUserAndProfile(int|string|null $userId, bool $autoCreateProfile = false): array
    {
        $numId = (int) $userId;
        if ($numId <= 0) {
            return [null, null];
        }

        $user = $this->findById($numId);
        if (! $user instanceof ShieldUser) {
            return [null, null];
        }

        $profileModel = new ProfileModel();
        $profile      = $profileModel->findByUserId((int) $user->id);
        $firstName    = ! empty($user->username) ? (string) $user->username : 'User';

        if (! $profile && $autoCreateProfile) {
            $profileModel->insert([
                'user_id'    => (int) $user->id,
                'first_name' => $firstName,
                'full_name'  => $firstName,
            ]);
            $profile = $profileModel->findByUserId((int) $user->id);
        } elseif (! $profile) {
            $profile = (object) [
                'id'         => 0,
                'user_id'    => (int) $user->id,
                'first_name' => $firstName,
                'last_name'  => '',
                'full_name'  => $firstName,
                'image'      => null,
                'notes'      => '',
                'updated_at' => null,
            ];
        }

        $profile = $this->enrichProfileImageUrls($profile);

        return [$user, $profile];
    }

    /**
     * Checks whether an acting administrator can assign or manage the given Shield group key.
     *
     * @param ShieldUser $actor    Acting authenticated user
     * @param string     $groupKey Target group slug
     * @return bool
     */
    public function canActorAssignGroup(ShieldUser $actor, string $groupKey): bool
    {
        return UserAccessPolicyLibrary::canActorAssignGroup($actor, $groupKey);
    }

    /**
     * Checks whether an acting administrator holds equal-or-higher privileges than a target user.
     *
     * @param ShieldUser $actor  Acting authenticated user
     * @param ShieldUser $target Target user entity
     * @return bool
     */
    public function canActorManageUser(ShieldUser $actor, ShieldUser $target): bool
    {
        return UserAccessPolicyLibrary::canActorManageUser($actor, $target);
    }

    /**
     * Resolves an existing Shield user linked to the given Google OAuth `sub` identifier.
     *
     * @param string $googleId Google user subject ID (`sub`)
     *
     * @return ShieldUser|null
     */
    public function findUserByGoogleIdentity(string $googleId): ?ShieldUser
    {
        if ($googleId === '') {
            return null;
        }

        $identityModel = model(UserIdentityModel::class);
        $identity      = $identityModel
            ->where('type', 'google')
            ->where('secret', $googleId)
            ->first();

        if ($identity === null || empty($identity->user_id)) {
            return null;
        }

        return $this->findById((int) $identity->user_id);
    }

    /**
     * Checks whether a candidate username is currently unused in Shield's `users` table.
     *
     * @param string $username Normalized candidate username
     *
     * @return bool
     */
    public function isUsernameAvailable(string $username): bool
    {
        return $this->where('username', $username)->first() === null;
    }
}
