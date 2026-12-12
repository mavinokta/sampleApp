<?php

declare(strict_types=1);

namespace Modules\UserMng\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User as ShieldUser;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel as ShieldUserModel;
use Config\Database;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\Profile\Models\ProfileModel;
use Modules\UserMng\Libraries\UserAccessPolicyLibrary;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Libraries\UserAuditHistoryLibrary;
use Modules\UserMng\Libraries\UserDetailPayloadLibrary;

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
    /** @var string */
    protected $returnType = 'Modules\UserMng\Entities\User';
    /** @var bool */
    protected $protectFields = true;
    /** @var string */
    protected $dateFormat = 'datetime';

    /**
     * Whitelist of sortable columns (request key => SQL column).
     *
     * @var array<string, string>
     */
    private const ALLOWED_SORT_COLUMNS = [
        'id'         => 'id',
        'username'   => 'username',
        'active'     => 'active',
        'email'      => 'email',
        'first_name' => 'profiles.first_name',
        'last_name'  => 'profiles.last_name',
        'full_name'   => 'profiles.full_name',
        'last_active' => 'last_active',
        'created_at'  => 'created_at',
    ];

    /**
     * `profiles` columns that may be searched with `LIKE` through `$dataLike`.
     *
     * @var list<string>
     */
    private const PROFILE_LIKE_COLUMNS = [
        'first_name',
        'last_name',
        'full_name',
        'phone',
    ];

    /**
     * `profiles` columns that may be matched exactly through `$dataWhere`.
     *
     * @var list<string>
     */
    private const PROFILE_WHERE_COLUMNS = [
        'age',
        'country',
        'city',
        'gender',
    ];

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
        $usersTable      = $this->tables['users'];
        $identitiesTable = $this->tables['identities'];

        $builder       = $this->builder($usersTable);
        $profileSelect = implode(', ', [
            'profiles.id as profile_id',
            'profiles.user_id as profile_user_id',
            'profiles.first_name',
            'profiles.last_name',
            'profiles.full_name',
            'profiles.phone_country_code',
            'profiles.phone',
            'profiles.age',
            'profiles.gender',
            'profiles.country',
            'profiles.city',
            'profiles.nationality',
            'profiles.image',
            'profiles.notes',
        ]);
        $selectCols    = $usersTable . '.*, ' . $profileSelect . ', ' . $identitiesTable . '.secret as email';

        $builder->select($selectCols)
            ->join('profiles', $usersTable . '.id = profiles.user_id', 'left');

        $builder->join(
            $identitiesTable,
            $usersTable . '.id = ' . $identitiesTable . '.user_id AND ' . $identitiesTable . '.type = "email_password"',
            'left'
        );

        $this->applyFiltersToBuilder($builder, $usersTable, $identitiesTable, (array) $dataLike, (array) $dataWhere);

        // Safe whitelisted ORDER BY
        [$sortCol, $sortDir] = $this->parseSafeOrder((string) $order, $usersTable);
        $builder->orderBy($sortCol, $sortDir);

        // Apply pagination limit/offset (Rule 14 Hard Cap <= 100)
        $safeLimit = max(1, min(100, (int) $limit));
        $safeStart = max(0, (int) $start);
        $builder->limit($safeLimit, $safeStart);

        $results = $builder->get()->getResult();

        if (! empty($results)) {
            $userIds     = array_column($results, 'id');
            $groupsQuery = $this->builder($this->tables['groups_users'])
                ->whereIn('user_id', $userIds)
                ->get()
                ->getResultArray();

            $userGroupsMap    = [];
            $authGroupsConfig = config('AuthGroups');

            foreach ($groupsQuery as $gRow) {
                $uId        = $gRow['user_id'];
                $gKey       = (string) $gRow['group'];
                $tKey       = "UserMng.groups.{$gKey}.title";
                $translated = lang($tKey);
                $gTitle     = ($translated !== $tKey)
                    ? $translated
                    : ($authGroupsConfig->groups[$gKey]['title'] ?? ucfirst($gKey));

                if (! isset($userGroupsMap[$uId])) {
                    $userGroupsMap[$uId] = [];
                }
                $userGroupsMap[$uId][] = [
                    'key'   => $gKey,
                    'name'  => $gKey,
                    'title' => $gTitle,
                ];
            }

            $hasImageStorage  = class_exists(ProfileImageStorage::class);
            $userTitleTrans   = lang('UserMng.groups.user.title');
            $defaultUserTitle = $userTitleTrans !== 'UserMng.groups.user.title' ? $userTitleTrans : 'User';

            foreach ($results as &$u) {
                $userGroups = $userGroupsMap[$u->id] ?? [
                    ['key' => 'user', 'name' => 'user', 'title' => $defaultUserTitle],
                ];
                $u->groups      = $userGroups;
                $u->groups_text = implode(', ', array_column($userGroups, 'title'));

                $imgFile = ! empty($u->image) ? (string) $u->image : null;
                if ($hasImageStorage) {
                    $u->profileImageUrl = ProfileImageStorage::url($imgFile);
                    $u->profileThumbUrl = ProfileImageStorage::thumbUrl($imgFile);
                } elseif ($imgFile !== null) {
                    $fallbackUrl        = base_url('uploads/profile/' . $imgFile);
                    $u->profileImageUrl = $fallbackUrl;
                    $u->profileThumbUrl = $fallbackUrl;
                } else {
                    $u->profileImageUrl = null;
                    $u->profileThumbUrl = null;
                }
            }
            unset($u);
            $results = UserDetailPayloadLibrary::enrichUserListBadges($this->db, $results, $this->tables['permissions_users'], $this);
        }

        return $results;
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
        $usersTable      = $this->tables['users'];
        $identitiesTable = $this->tables['identities'];

        $builder = $this->builder($usersTable);
        $builder->select($usersTable . '.id')
            ->join('profiles', $usersTable . '.id = profiles.user_id', 'left')
            ->join(
                $identitiesTable,
                $usersTable . '.id = ' . $identitiesTable . '.user_id AND ' . $identitiesTable . '.type = "email_password"',
                'left'
            );

        $this->applyFiltersToBuilder($builder, $usersTable, $identitiesTable, (array) $dataLike, (array) $dataWhere);

        return (int) $builder->countAllResults();
    }

    /**
     * Applies search (LIKE) and exact-match filters to the query using bound parameters.
     *
     * Only whitelisted keys are honoured: `q`/`search`, `email`, `username`, `status` and
     * `PROFILE_LIKE_COLUMNS` for LIKE; `id`, `active`, `username`, `status`, `group(s)`,
     * and `PROFILE_WHERE_COLUMNS` for exact matches. Any other key
     * is ignored, so hidden `profiles` columns can never be probed through the filters.
     *
     * @param \CodeIgniter\Database\BaseBuilder $builder
     * @param string                            $usersTable      Shield users table name
     * @param string                            $identitiesTable Shield identities table name
     * @param array<string, mixed>              $dataLike        LIKE filters
     * @param array<string, mixed>              $dataWhere       Exact-match filters
     *
     * @return void
     */
    private function applyFiltersToBuilder(BaseBuilder $builder, string $usersTable, string $identitiesTable, array $dataLike, array $dataWhere): void
    {
        $builder->where($usersTable . '.deleted_at', null);

        $validLikes = [];
        foreach ($dataLike as $key => $value) {
            $valStr = trim((string) $value);
            if ($valStr === '') {
                continue;
            }
            if (in_array($key, ['q', 'search'], true)
                || in_array($key, self::PROFILE_LIKE_COLUMNS, true)
                || in_array($key, ['email', 'username', 'status'], true)
            ) {
                $validLikes[$key] = $valStr;
            }
        }

        if (! empty($validLikes)) {
            $builder->groupStart();
            foreach ($validLikes as $key => $valStr) {
                if (in_array($key, ['q', 'search'], true)) {
                    $builder->groupStart()
                        ->like($usersTable . '.username', $valStr)
                        ->orLike('profiles.first_name', $valStr)
                        ->orLike('profiles.last_name', $valStr)
                        ->orLike('profiles.full_name', $valStr)
                        ->orLike($identitiesTable . '.secret', $valStr)
                        ->groupEnd();
                } elseif (in_array($key, self::PROFILE_LIKE_COLUMNS, true)) {
                    $builder->like('profiles.' . $key, $valStr);
                } elseif ($key === 'email') {
                    $builder->like($identitiesTable . '.secret', $valStr);
                } elseif (in_array($key, ['username', 'status'], true)) {
                    $builder->like($usersTable . '.' . $key, $valStr);
                }
            }
            $builder->groupEnd();
        }

        if (! empty($dataWhere)) {
            foreach ($dataWhere as $key => $value) {
                if ($value === '' || $value === null) {
                    continue;
                }
                if (in_array($key, ['group', 'groups'], true)) {
                    $groupsUsersTable = $this->tables['groups_users'];
                    $builder->whereIn($usersTable . '.id', static function ($sub) use ($value, $groupsUsersTable) {
                        return $sub->select('user_id')
                            ->from($groupsUsersTable)
                            ->where('group', (string) $value);
                    });
                } elseif ($key === 'has_direct_perms' && (string) $value === '1') {
                    $permsUsersTable = $this->tables['permissions_users'];
                    $builder->whereIn($usersTable . '.id', static function ($sub) use ($permsUsersTable) {
                        return $sub->select('user_id')->from($permsUsersTable);
                    });
                } elseif (in_array($key, self::PROFILE_WHERE_COLUMNS, true)) {
                    $builder->where('profiles.' . $key, $value);
                } elseif (in_array($key, ['id', 'active', 'username', 'status'], true)) {
                    $builder->where($usersTable . '.' . $key, $value);
                }
            }
        }
    }

    /**
     * Parses an `ORDER BY` expression against the safe column whitelist.
     *
     * @param string $order      `"column DIR"` expression
     * @param string $usersTable Shield users table name
     *
     * @return array{0: string, 1: string} [SQL column, direction]; falls back to username ASC
     */
    private function parseSafeOrder(string $order, string $usersTable): array
    {
        $parts = preg_split('/\s+/', trim($order)) ?: [];
        $col   = $parts[0] ?? 'username';
        $dir   = strtoupper($parts[1] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';

        if (isset(self::ALLOWED_SORT_COLUMNS[$col])) {
            $mapped = self::ALLOWED_SORT_COLUMNS[$col];
            if (in_array($col, ['id', 'username', 'active', 'created_at', 'last_active'], true)) {
                return [$usersTable . '.' . $mapped, $dir];
            }

            return [$mapped, $dir];
        }

        return [$usersTable . '.username', 'ASC'];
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
