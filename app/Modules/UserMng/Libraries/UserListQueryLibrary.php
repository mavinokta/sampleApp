<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\Database\BaseBuilder;
use Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\UserMng\Models\UserModel;

/**
 * UserListQueryLibrary — UserMng Account Listing, Parameterized Filter & Safe Sort Query Helper.
 *
 * Encapsulates `getUsersWithAccounts()` and `countUsersWithAccounts()` query construction,
 * whitelisted `ORDER BY` resolution, Shield group hydration, and `ProfileImageStorage` URL enrichment
 * to keep `UserModel` compact and strictly below the 700-line budget.
 */
final class UserListQueryLibrary
{
    /**
     * Whitelist of sortable columns (request key => SQL column).
     *
     * @var array<string, string>
     */
    private const ALLOWED_SORT_COLUMNS = [
        'id'          => 'id',
        'username'    => 'username',
        'active'      => 'active',
        'email'       => 'email',
        'first_name'  => 'profiles.first_name',
        'last_name'   => 'profiles.last_name',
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
     * Fetches paginated users together with their profile, email, groups, and thumbnail URLs.
     *
     * @param UserModel            $userModel UserMng Shield wrapper model
     * @param array<string, mixed> $tables    Shield table map from `UserModel`
     * @param array<string, mixed> $dataLike  LIKE filters
     * @param array<string, mixed> $dataWhere Exact-match filters
     * @param string               $order     `"column DIR"` expression validated against whitelist
     * @param int                  $limit     Page size (clamped to 1..100)
     * @param int                  $start     Offset
     *
     * @return list<object>
     */
    public static function getUsersWithAccounts(
        UserModel $userModel,
        array $tables,
        array $dataLike = [],
        array $dataWhere = [],
        string $order = 'username ASC',
        int $limit = 10,
        int $start = 0
    ): array {
        $usersTable      = (string) ($tables['users'] ?? 'shield_users');
        $identitiesTable = (string) ($tables['identities'] ?? 'shield_auth_identities');
        $groupsTable     = (string) ($tables['groups_users'] ?? 'shield_auth_groups_users');
        $permsTable      = (string) ($tables['permissions_users'] ?? 'shield_auth_permissions_users');

        $builder       = $userModel->db->table($usersTable);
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
        $selectCols = $usersTable . '.*, ' . $profileSelect . ', ' . $identitiesTable . '.secret as email';

        $builder->select($selectCols)
            ->join('profiles', $usersTable . '.id = profiles.user_id', 'left')
            ->join(
                $identitiesTable,
                $usersTable . '.id = ' . $identitiesTable . '.user_id AND ' . $identitiesTable . ".type = 'email_password'",
                'left'
            );

        self::applyFiltersToBuilder($builder, $usersTable, $identitiesTable, $groupsTable, $permsTable, $dataLike, $dataWhere);

        [$sortCol, $sortDir] = self::parseSafeOrder($order, $usersTable);
        $builder->orderBy($sortCol, $sortDir);

        $safeLimit = max(1, min(100, $limit));
        $safeStart = max(0, $start);
        $builder->limit($safeLimit, $safeStart);

        $results = $builder->get()->getResult();
        if ($results === []) {
            return [];
        }

        $userIds     = array_column($results, 'id');
        $groupsQuery = $userModel->db->table($groupsTable)
            ->whereIn('user_id', $userIds)
            ->get()
            ->getResultArray();

        $userGroupsMap    = [];
        $authGroupsConfig = config('AuthGroups');

        foreach ($groupsQuery as $gRow) {
            $uId    = $gRow['user_id'];
            $gKey   = (string) $gRow['group'];
            $gTitle = ModulePermissionMetaLibrary::resolveGroupTitle(
                $gKey,
                is_string($authGroupsConfig->groups[$gKey]['title'] ?? null) ? $authGroupsConfig->groups[$gKey]['title'] : null
            );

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

        return UserDetailPayloadLibrary::enrichUserListBadges($userModel->db, $results, $permsTable, $userModel);
    }

    /**
     * Counts non-deleted users matching the supplied parameterized filters.
     *
     * @param UserModel            $userModel UserMng Shield wrapper model
     * @param array<string, mixed> $tables    Shield table map from `UserModel`
     * @param array<string, mixed> $dataLike  LIKE filters
     * @param array<string, mixed> $dataWhere Exact-match filters
     *
     * @return int
     */
    public static function countUsersWithAccounts(
        UserModel $userModel,
        array $tables,
        array $dataLike = [],
        array $dataWhere = []
    ): int {
        $usersTable      = (string) ($tables['users'] ?? 'shield_users');
        $identitiesTable = (string) ($tables['identities'] ?? 'shield_auth_identities');
        $groupsTable     = (string) ($tables['groups_users'] ?? 'shield_auth_groups_users');
        $permsTable      = (string) ($tables['permissions_users'] ?? 'shield_auth_permissions_users');

        $builder = $userModel->db->table($usersTable);
        $builder->select($usersTable . '.id')
            ->join('profiles', $usersTable . '.id = profiles.user_id', 'left')
            ->join(
                $identitiesTable,
                $usersTable . '.id = ' . $identitiesTable . '.user_id AND ' . $identitiesTable . ".type = 'email_password'",
                'left'
            );

        self::applyFiltersToBuilder($builder, $usersTable, $identitiesTable, $groupsTable, $permsTable, $dataLike, $dataWhere);

        return (int) $builder->countAllResults();
    }

    /**
     * Applies whitelisted search (`LIKE`) and exact-match filters to the query builder.
     *
     * @param BaseBuilder          $builder         Active query builder
     * @param string               $usersTable      Shield users table name
     * @param string               $identitiesTable Shield identities table name
     * @param string               $groupsTable     Shield groups-users pivot table name
     * @param string               $permsTable      Shield direct permissions table name
     * @param array<string, mixed> $dataLike        LIKE filters
     * @param array<string, mixed> $dataWhere       Exact-match filters
     *
     * @return void
     */
    private static function applyFiltersToBuilder(
        BaseBuilder $builder,
        string $usersTable,
        string $identitiesTable,
        string $groupsTable,
        string $permsTable,
        array $dataLike,
        array $dataWhere
    ): void {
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

        if ($validLikes !== []) {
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

        foreach ($dataWhere as $key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            if (in_array($key, ['group', 'groups'], true)) {
                $builder->whereIn($usersTable . '.id', static function ($sub) use ($value, $groupsTable) {
                    return $sub->select('user_id')
                        ->from($groupsTable)
                        ->where('group', (string) $value);
                });
            } elseif ($key === 'has_direct_perms' && (string) $value === '1') {
                $builder->whereIn($usersTable . '.id', static function ($sub) use ($permsTable) {
                    return $sub->select('user_id')->from($permsTable);
                });
            } elseif (in_array($key, self::PROFILE_WHERE_COLUMNS, true)) {
                $builder->where('profiles.' . $key, $value);
            } elseif (in_array($key, ['id', 'active', 'username', 'status'], true)) {
                $builder->where($usersTable . '.' . $key, $value);
            }
        }
    }

    /**
     * Parses an `ORDER BY` expression against the safe column whitelist.
     *
     * @param string $order      `"column DIR"` expression
     * @param string $usersTable Shield users table name
     *
     * @return array{0: string, 1: string} [SQL column, direction]; falls back to `username ASC`
     */
    private static function parseSafeOrder(string $order, string $usersTable): array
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
}
