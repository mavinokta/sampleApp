<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\Shield\Entities\User as ShieldUser;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Services\LocationService;
use Modules\UserMng\Models\UserModel;

/**
 * UserDetailPayloadLibrary — builds SSR and SPA detail payloads for `UserMngProfileController`.
 */
final class UserDetailPayloadLibrary
{
    /**
     * Builds the shared data payload for the user edit screen and its SPA API.
     *
     * @param UserModel       $userModel       UserMng Shield wrapper model
     * @param LocationService $locationService Location lookup service
     * @param int             $userId          Target Shield user ID
     * @param string          $viewFolder      Active view root folder name
     * @param string          $subViewFolder   Active sub-view folder name
     * @param string          $activeTab       Active tab name resolved from flashdata or query string
     * @return array<string, mixed>|null
     */
    public function buildDetailPayload(
        UserModel $userModel,
        LocationService $locationService,
        int $userId,
        string $viewFolder,
        string $subViewFolder,
        string $activeTab
    ): ?array {
        [$user, $profile] = $userModel->resolveUserAndProfile($userId, false);
        if (! $user || ! $profile) {
            return null;
        }

        $actor          = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        $canEditUser    = false;
        $canManagePerms = false;
        if ($actor !== null) {
            $canEditUser    = $actor->can('usermng.action') && $userModel->canActorManageUser($actor, $user);
            $canManagePerms = $canEditUser && $actor->can('rolemng.action');
        }
        $canMaskNotes = UserAccessPolicyLibrary::shouldMaskUserNotes($actor, $user, $userModel);
        if ($canMaskNotes) {
            $profile->notes = '';
        }
        self::hydrateSplitNameFromFullName($profile);
        if ($activeTab === 'permissions' && ! $canManagePerms) {
            $activeTab = 'profile';
        }

        $userEmail = $userModel->resolveUserEmailById((int) $user->id);
        $userObj   = self::buildClientUserSummary($user, $userEmail, $canEditUser, $canManagePerms);

        $countryCode = (string) ($profile->country ?? '');
        $countryName = '';
        $cityName    = '';
        $stateName   = '';

        if ($countryCode !== '') {
            $countryName = $locationService->getCountryName($countryCode);
            if (! empty($profile->city)) {
                $cityObj = $locationService->getCityName($countryCode, (string) $profile->city);
                if (is_object($cityObj)) {
                    $cityName  = (string) ($cityObj->text ?? '');
                    $stateName = (string) ($cityObj->state ?? '');
                }
            }
        }

        $phoneCodes   = $locationService->getCountriesWithPhoneCodes();
        $allCountries = $locationService->getCountries(null, true);
        if ($countryCode === '') {
            $cities = [];
        } elseif (strtoupper($countryCode) === 'TR') {
            $cities = $locationService->getTurkishCities();
        } else {
            $cities = $locationService->getStatesByCountry($countryCode);
        }

        $authGroupsConfig = config('AuthGroups');
        $allPermissions   = $authGroupsConfig->permissions ?? [];
        $permissionGroups = [];

        foreach ($allPermissions as $name => $description) {
            $group = explode('.', (string) $name)[0];
            if (! isset($permissionGroups[$group])) {
                $permissionGroups[$group] = [];
            }

            $permissionGroups[$group][] = ModuleManager::resolvePermissionMeta((string) $name, (string) $description);
        }

        $allTranslatedGroups = $userModel->getTranslatedGroups();
        $shieldGroups        = $allTranslatedGroups;
        if ($actor === null) {
            $shieldGroups = [];
        } elseif (! $actor->inGroup('superadmin')) {
            $shieldGroups = array_filter(
                $shieldGroups,
                static fn (mixed $info, string $gKey): bool => $userModel->canActorAssignGroup($actor, $gKey),
                ARRAY_FILTER_USE_BOTH
            );
        }
        $auditHistory    = $userModel->getUserActivityHistory((int) $user->id, (int) $profile->id, 20, $canMaskNotes);
        $effectiveMatrix = setting('AuthGroups.matrix');
        if (! is_array($effectiveMatrix)) {
            $effectiveMatrix = (array) ($authGroupsConfig->matrix ?? []);
        }

        return [
            'viewFolder'             => $viewFolder,
            'subViewFolder'          => $subViewFolder,
            'activeTab'              => $activeTab,
            'user'                   => $userObj,
            'profile'                => $profile,
            'selectedCountry'        => [
                'id'   => $profile->country ?? '',
                'text' => $countryName,
            ],
            'selectedCity'           => [
                'id'   => $profile->city ?? '',
                'text' => $cityName . ($stateName !== '' ? ' (' . $stateName . ')' : ''),
            ],
            'phoneCodes'             => $phoneCodes,
            'allCountries'           => $allCountries,
            'cities'                 => $cities,
            'groups'                 => $allTranslatedGroups,
            'shieldAllGroups'        => $shieldGroups,
            'shieldUserGroups'       => array_values($user->getGroups()),
            'shieldPermissionGroups' => $permissionGroups,
            'shieldUserPermissions'  => array_values($user->getPermissions()),
            'shieldMatrix'           => $effectiveMatrix,
            'yxlOptions'             => [
                'gender' => $userModel->getGenderOptions(),
            ],
            'moduleProfileTabs'      => ModuleManager::getProfileTabsForUser((int) $user->id, 'usermng'),
            'shieldCategoryMeta'     => ModuleManager::getPermissionCategoryMeta(),
            'auditHistory'           => $auditHistory,
            'canEditUser'            => $canEditUser,
            'csrfHeaderName'         => (string) (config('Security')->headerName ?? 'X-CSRF-TOKEN'),
        ];
    }

    /**
     * Resolves the TailwindAdmin semantic badge utility class for a Shield group key.
     *
     * @param string $groupKey Normalized Shield group key (e.g. 'superadmin', 'admin', 'developer').
     *
     * @return string Semantic badge class name defined in theme-components.css.
     */
    public static function resolveGroupBadgeClass(string $groupKey): string
    {
        return match (strtolower(trim($groupKey))) {
            'superadmin' => 'badge-error',
            'admin'      => 'badge-primary',
            'developer'  => 'badge-secondary',
            'beta'       => 'badge-warning',
            'user'       => 'badge-neutral',
            default      => 'badge-info',
        };
    }

    /**
     * Enriches user list rows with group badge classes, direct Shield permissions, management flags, and formatted last_active.
     *
     * @param \CodeIgniter\Database\BaseConnection $db                    Active database connection.
     * @param array<int, object>                   $users                 User entities/objects from UserModel::getUsersWithAccounts().
     * @param string                               $permissionsUsersTable Table name for direct user permissions.
     * @param UserModel|null                       $userModel             Optional UserModel instance for privilege checks.
     *
     * @return array<int, object> Enriched user list rows.
     */
    public static function enrichUserListBadges(
        \CodeIgniter\Database\BaseConnection $db,
        array $users,
        string $permissionsUsersTable,
        ?UserModel $userModel = null
    ): array {
        if ($users === []) {
            return $users;
        }

        $actor          = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        $actorId        = $actor !== null ? (int) ($actor->id ?? 0) : 0;
        $canViewDetails = $actor !== null && UserAccessPolicyLibrary::canActorViewUser($actor);

        $userIds = array_values(array_unique(array_filter(array_map(
            static fn ($u): int => (int) ($u->id ?? 0),
            $users
        ))));

        $directPermsMap = [];
        if ($userIds !== [] && $permissionsUsersTable !== '' && $db->tableExists($permissionsUsersTable)) {
            $permRows = $db->table($permissionsUsersTable)
                ->select('user_id, permission')
                ->whereIn('user_id', $userIds)
                ->orderBy('permission', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($permRows as $row) {
                $uid  = (int) ($row['user_id'] ?? 0);
                $perm = trim((string) ($row['permission'] ?? ''));
                if ($uid > 0 && $perm !== '') {
                    $directPermsMap[$uid][] = $perm;
                }
            }
        }

        foreach ($users as $u) {
            $groups    = is_array($u->groups ?? null) ? $u->groups : [];
            $groupKeys = [];
            foreach ($groups as &$g) {
                if (is_array($g)) {
                    $gKey             = (string) ($g['key'] ?? $g['name'] ?? 'user');
                    $g['badge_class'] = self::resolveGroupBadgeClass($gKey);
                    $groupKeys[]      = $gKey;
                } elseif (is_object($g)) {
                    $gKey           = (string) ($g->key ?? $g->name ?? 'user');
                    $g->badge_class = self::resolveGroupBadgeClass($gKey);
                    $groupKeys[]    = $gKey;
                }
            }
            unset($g);
            $u->groups = $groups;

            $uid                        = (int) ($u->id ?? 0);
            $directPerms                = array_values(array_unique($directPermsMap[$uid] ?? []));
            $u->direct_permissions      = $directPerms;
            $u->direct_permission_count = count($directPerms);
            $u->is_self                 = $actorId > 0 && $uid === $actorId;
            $u->can_manage              = self::canActorManageListRow($actor, $userModel, $groupKeys, $directPerms);

            $rawLastActive          = (string) ($u->last_active ?? '');
            $lastActiveTs           = $rawLastActive !== '' ? strtotime($rawLastActive) : false;
            $u->last_active_display = $lastActiveTs !== false ? date('d.m.Y H:i', $lastActiveTs) : null;

            // Minimize sensitive profile data in list payloads (`notes` is never rendered in list views)
            $u->notes = null;
            if (! $canViewDetails) {
                $u->phone_country_code = null;
                $u->phone              = null;
                $u->age                = null;
                $u->gender             = null;
                $u->country            = null;
                $u->city               = null;
                $u->nationality        = null;
            }
        }

        return $users;
    }

    /**
     * Checks whether the current actor can manage a list row based on its role groups and direct permissions.
     *
     * @param ShieldUser|null  $actor       Authenticated actor entity (null in CLI/test context).
     * @param UserModel|null   $userModel   UserModel helper for group assignment checks.
     * @param array<int,string> $groupKeys  Group slugs assigned to the row user.
     * @param array<int,string> $directPerms Direct permissions assigned to the row user.
     *
     * @return bool
     */
    private static function canActorManageListRow(
        ?ShieldUser $actor,
        ?UserModel $userModel,
        array $groupKeys,
        array $directPerms
    ): bool {
        if ($actor === null || $userModel === null) {
            return false;
        }
        if ($actor->inGroup('superadmin')) {
            return true;
        }
        if (in_array('superadmin', $groupKeys, true)) {
            return false;
        }
        if ((in_array('admin', $groupKeys, true) || in_array('developer', $groupKeys, true)) && ! $actor->can('users.manage-admins')) {
            return false;
        }
        foreach ($groupKeys as $gKey) {
            if (! $userModel->canActorAssignGroup($actor, $gKey)) {
                return false;
            }
        }
        foreach ($directPerms as $perm) {
            if (! $actor->can($perm)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Computes KPI summary counts across non-deleted users for the UserMng list header.
     *
     * @param UserModel $userModel UserMng model holding DB connection and Shield table map.
     *
     * @return array{total: int, active: int, inactive: int, direct_perms: int}
     */
    public static function getListSummaryCounts(UserModel $userModel): array
    {
        $db         = $userModel->db;
        $authTables = (array) (config('Auth')->tables ?? []);
        $usersTable = (string) ($authTables['users'] ?? 'shield_users');
        $permsTable = (string) ($authTables['permissions_users'] ?? 'shield_auth_permissions_users');

        $total    = (int) $db->table($usersTable)->where('deleted_at', null)->countAllResults();
        $active   = (int) $db->table($usersTable)->where('deleted_at', null)->where('active', 1)->countAllResults();
        $inactive = max(0, $total - $active);

        $directPerms = 0;
        if ($permsTable !== '' && $db->tableExists($permsTable)) {
            $directPerms = (int) $db->table($permsTable . ' pu')
                ->select('pu.user_id')
                ->distinct()
                ->join($usersTable . ' u', 'u.id = pu.user_id', 'inner')
                ->where('u.deleted_at', null)
                ->countAllResults();
        }

        return [
            'total'        => $total,
            'active'       => $active,
            'inactive'     => $inactive,
            'direct_perms' => $directPerms,
        ];
    }

    /**
     * Prefills `first_name` and `last_name` from `full_name` in memory when an existing profile
     * (such as legacy Google OAuth registrations) only has `full_name` populated.
     *
     * @param object $profile Profile entity or stdClass row
     *
     * @return void
     */
    public static function hydrateSplitNameFromFullName(object $profile): void
    {
        $firstName = trim((string) ($profile->first_name ?? ''));
        $fullName  = trim((string) preg_replace('/\s+/u', ' ', (string) ($profile->full_name ?? '')));
        if ($firstName !== '' || $fullName === '') {
            return;
        }

        $parts = preg_split('/\s+/u', $fullName) ?: [];
        if (count($parts) >= 2) {
            $profile->last_name  = mb_substr((string) array_pop($parts), 0, 50);
            $profile->first_name = mb_substr(implode(' ', $parts), 0, 50);
        } elseif (isset($parts[0])) {
            $profile->first_name = mb_substr((string) $parts[0], 0, 50);
        }
    }

    /**
     * Builds the client-safe user summary object shared by `buildDetailPayload()` and `updateProfile()`.
     *
     * @param ShieldUser $user                   Target Shield user entity
     * @param string     $email                  Resolved email address
     * @param bool       $canEditUser            Whether the actor can edit the target user
     * @param bool       $canManagePermissions   Whether the actor can manage target permissions
     *
     * @return object
     */
    public static function buildClientUserSummary(
        ShieldUser $user,
        string $email,
        bool $canEditUser,
        bool $canManagePermissions
    ): object {
        return (object) [
            'id'                     => (int) $user->id,
            'username'               => (string) ($user->username ?? ''),
            'email'                  => $email,
            'active'                 => (bool) $user->active,
            'is_self'                => ((int) $user->id === (int) (auth()->id() ?? 0)),
            'can_edit'               => $canEditUser,
            'is_readonly'            => ! $canEditUser,
            'can_manage_permissions' => $canManagePermissions,
        ];
    }

    /**
     * Extracts normalized profile columns ready for `ProfileModel::update()`.
     *
     * @param array<string, mixed> $input        Normalized request input
     * @param string|null          $newImageName Newly uploaded avatar filename, if any
     *
     * @return array<string, mixed>
     */
    public static function extractProfileUpdateData(array $input, ?string $newImageName): array
    {
        $nationality = (string) ($input['nationality'] ?? '');
        if ($nationality === '') {
            $nationality = (string) ($input['country'] ?? '');
        }

        $firstName = (string) ($input['first_name'] ?? '');
        $lastName  = (string) ($input['last_name'] ?? '');

        $data = [
            'first_name'         => $firstName,
            'last_name'          => $lastName,
            'full_name'          => trim($firstName . ' ' . $lastName),
            'phone_country_code' => ($input['phone_country_code'] ?? '') !== '' ? $input['phone_country_code'] : null,
            'phone'              => ($input['phone'] ?? '') !== '' ? $input['phone'] : null,
            'age'                => ($input['age'] ?? '') !== '' ? (int) $input['age'] : null,
            'gender'             => ($input['gender'] ?? '') !== '' ? $input['gender'] : null,
            'country'            => ($input['country'] ?? '') !== '' ? $input['country'] : null,
            'city'               => ($input['city'] ?? '') !== '' ? $input['city'] : null,
            'nationality'        => $nationality !== '' ? $nationality : null,
        ];

        if ($newImageName !== null) {
            $data['image'] = $newImageName;
        }

        return $data;
    }
}
