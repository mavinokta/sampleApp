<?php

declare(strict_types=1);

namespace Modules\RoleMng\Libraries;

use CodeIgniter\Shield\Entities\User as ShieldUser;
use Config\Database;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\UserMng\Models\UserModel;

/**
 * RoleMatrixService (`app/Modules/RoleMng/Libraries/RoleMatrixService.php`)
 *
 * Manages group-permission matrix overrides via official CodeIgniter Shield + Settings
 * integration (`setting('AuthGroups.matrix')`) and queries active group member counts,
 * group member lists, and direct user permission assignments from Shield tables.
 */
final class RoleMatrixService
{
    /**
     * Returns active (non-deleted) user counts grouped by Shield group key.
     *
     * @return array<string, int>
     */
    public function getUserCountsByGroup(): array
    {
        $tables           = config('Auth')->tables;
        $groupsUsersTable = $tables['groups_users'] ?? 'shield_auth_groups_users';
        $usersTable       = $tables['users'] ?? 'shield_users';
        $db               = Database::connect();

        if (! $db->tableExists($groupsUsersTable) || ! $db->tableExists($usersTable)) {
            return [];
        }

        $rows = $db->table($groupsUsersTable . ' gu')
            ->select('gu.group, COUNT(gu.user_id) as count')
            ->join($usersTable . ' u', 'u.id = gu.user_id', 'inner')
            ->where('u.deleted_at', null)
            ->groupBy('gu.group')
            ->get()
            ->getResultArray();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['group']] = (int) $row['count'];
        }

        return $counts;
    }

    /**
     * Returns the count of distinct active users that belong to at least one Shield group.
     *
     * @return int
     */
    public function getUniqueAssignedUserCount(): int
    {
        $tables           = config('Auth')->tables;
        $groupsUsersTable = $tables['groups_users'] ?? 'shield_auth_groups_users';
        $usersTable       = $tables['users'] ?? 'shield_users';
        $db               = Database::connect();

        if (! $db->tableExists($groupsUsersTable) || ! $db->tableExists($usersTable)) {
            return 0;
        }

        $row = $db->table($groupsUsersTable . ' gu')
            ->select('COUNT(DISTINCT gu.user_id) as unique_count')
            ->join($usersTable . ' u', 'u.id = gu.user_id', 'inner')
            ->where('u.deleted_at', null)
            ->get()
            ->getRowArray();

        return (int) ($row['unique_count'] ?? 0);
    }

    /**
     * Returns active (non-deleted) member records assigned to the specified Shield group,
     * enriched with email, profile full name, and all group memberships per user.
     *
     * @param string $groupName Target Shield group key
     *
     * @return list<array<string, mixed>>
     */
    public function getUsersByGroup(string $groupName): array
    {
        $tables           = config('Auth')->tables;
        $groupsUsersTable = $tables['groups_users'] ?? 'shield_auth_groups_users';
        $usersTable       = $tables['users'] ?? 'shield_users';
        $identitiesTable  = $tables['identities'] ?? 'shield_auth_identities';
        $db               = Database::connect();

        if (! $db->tableExists($groupsUsersTable) || ! $db->tableExists($usersTable)) {
            return [];
        }

        $hasProfiles   = $db->tableExists('profiles');
        $hasIdentities = $db->tableExists($identitiesTable);

        $selectParts = [
            'u.id',
            'u.username',
            'u.active',
            'gu.created_at as assigned_at',
            $hasProfiles ? 'p.full_name' : "'' as full_name",
            $hasIdentities ? 'MAX(ai.secret) as email' : "'' as email",
        ];

        $builder = $db->table($groupsUsersTable . ' gu')
            ->select(implode(', ', $selectParts))
            ->join($usersTable . ' u', 'u.id = gu.user_id', 'inner');

        if ($hasProfiles) {
            $builder->join('profiles p', 'p.user_id = u.id', 'left');
        }
        if ($hasIdentities) {
            $builder->join($identitiesTable . ' ai', "ai.user_id = u.id AND ai.type = 'email_password'", 'left');
        }

        $builder->where('gu.group', $groupName)
            ->where('u.deleted_at', null)
            ->groupBy(array_filter([
                'u.id',
                'u.username',
                'u.active',
                'gu.created_at',
                $hasProfiles ? 'p.full_name' : null,
            ]))
            ->orderBy('u.username', 'ASC');

        $rows = $builder->get()->getResultArray();
        if ($rows === []) {
            return [];
        }

        $userIds   = array_values(array_unique(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows)));
        $groupsMap = $this->getGroupsMapForUsers($db, $groupsUsersTable, $userIds);

        $members = [];
        foreach ($rows as $row) {
            $uid        = (int) ($row['id'] ?? 0);
            $userGroups = $groupsMap[$uid] ?? [$groupName];
            $members[]  = [
                'id'            => $uid,
                'username'      => (string) ($row['username'] ?? ''),
                'full_name'     => trim((string) ($row['full_name'] ?? '')),
                'email'         => trim((string) ($row['email'] ?? '')),
                'active'        => (int) ($row['active'] ?? 0) === 1,
                'assigned_at'   => (string) ($row['assigned_at'] ?? ''),
                'groups'        => $userGroups,
                'is_superadmin' => in_array('superadmin', $userGroups, true),
            ];
        }

        return $members;
    }

    /**
     * Returns all active users that have direct Shield permission overrides (`permissions_users`),
     * flagging permissions already covered by their role groups as `redundant` and evaluating
     * actor-scoped PII masking, edit-link visibility, and per-permission revocation flags.
     *
     * @param array<string, list<string>> $groupMatrix       Expanded group-to-permissions map
     * @param array<string, string>       $allPermissionsMap All known permission keys mapped to descriptions
     * @param ShieldUser|null             $actor             Authenticated actor viewing the list
     * @param UserModel|null              $userModel         User model for hierarchy checks
     *
     * @return array{users: list<array<string, mixed>>, summary: array{user_count: int, assignment_count: int, redundant_count: int}}
     */
    public function getDirectPermissionAssignments(
        array $groupMatrix,
        array $allPermissionsMap,
        ?ShieldUser $actor = null,
        ?UserModel $userModel = null
    ): array {
        $tables           = config('Auth')->tables;
        $permsUsersTable  = $tables['permissions_users'] ?? 'shield_auth_permissions_users';
        $groupsUsersTable = $tables['groups_users'] ?? 'shield_auth_groups_users';
        $usersTable       = $tables['users'] ?? 'shield_users';
        $identitiesTable  = $tables['identities'] ?? 'shield_auth_identities';
        $db               = Database::connect();

        if (! $db->tableExists($permsUsersTable) || ! $db->tableExists($usersTable)) {
            return [
                'users'   => [],
                'summary' => ['user_count' => 0, 'assignment_count' => 0, 'redundant_count' => 0],
            ];
        }

        $hasProfiles   = $db->tableExists('profiles');
        $hasIdentities = $db->tableExists($identitiesTable);

        $selectParts = [
            'u.id',
            'u.username',
            'u.active',
            'pu.permission',
            'pu.created_at as assigned_at',
            $hasProfiles ? 'p.full_name' : "'' as full_name",
            $hasIdentities ? 'MAX(ai.secret) as email' : "'' as email",
        ];

        $builder = $db->table($permsUsersTable . ' pu')
            ->select(implode(', ', $selectParts))
            ->join($usersTable . ' u', 'u.id = pu.user_id', 'inner');

        if ($hasProfiles) {
            $builder->join('profiles p', 'p.user_id = u.id', 'left');
        }
        if ($hasIdentities) {
            $builder->join($identitiesTable . ' ai', "ai.user_id = u.id AND ai.type = 'email_password'", 'left');
        }

        $builder->where('u.deleted_at', null)
            ->groupBy(array_filter([
                'u.id',
                'u.username',
                'u.active',
                'pu.permission',
                'pu.created_at',
                $hasProfiles ? 'p.full_name' : null,
            ]))
            ->orderBy('u.username', 'ASC')
            ->orderBy('pu.permission', 'ASC');

        $rows = $builder->get()->getResultArray();
        if ($rows === []) {
            return [
                'users'   => [],
                'summary' => ['user_count' => 0, 'assignment_count' => 0, 'redundant_count' => 0],
            ];
        }

        $userIds          = array_values(array_unique(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows)));
        $groupsMap        = $this->getGroupsMapForUsers($db, $groupsUsersTable, $userIds);
        $resolvedUserMod  = $userModel ?? new UserModel();
        $isActorSuper     = $actor?->inGroup('superadmin') ?? false;
        $canRoleAction    = $actor?->can('rolemng.action') ?? false;
        $actorId          = (int) ($actor?->id ?? 0);
        $groupAssignCache = [];

        $groupedUsers    = [];
        $assignmentCount = 0;
        $redundantCount  = 0;

        foreach ($rows as $row) {
            $uid     = (int) ($row['id'] ?? 0);
            $permKey = (string) ($row['permission'] ?? '');
            if ($uid <= 0 || $permKey === '') {
                continue;
            }

            if (! isset($groupedUsers[$uid])) {
                $userGroups    = $groupsMap[$uid] ?? [];
                $isTargetSuper = in_array('superadmin', $userGroups, true);
                $inherited     = [];
                foreach ($userGroups as $gKey) {
                    foreach ((array) ($groupMatrix[$gKey] ?? []) as $gPerm) {
                        $inherited[(string) $gPerm] = true;
                    }
                }

                $rawEmail = trim((string) ($row['email'] ?? ''));

                $groupedUsers[$uid] = [
                    'id'            => $uid,
                    'username'      => (string) ($row['username'] ?? ''),
                    'full_name'     => trim((string) ($row['full_name'] ?? '')),
                    'email'         => RoleAccessPolicyLibrary::maskEmailForActor($rawEmail, $isTargetSuper, $isActorSuper),
                    'active'        => (int) ($row['active'] ?? 0) === 1,
                    'groups'        => $userGroups,
                    'is_superadmin' => $isTargetSuper,
                    'can_view_user' => RoleAccessPolicyLibrary::canActorOpenUserEdit($actor, $isTargetSuper),
                    'inheritedMap'  => $inherited,
                    'permissions'   => [],
                ];
            }

            $meta        = ModuleManager::resolvePermissionMeta($permKey, (string) ($allPermissionsMap[$permKey] ?? ''));
            $isRedundant = isset($groupedUsers[$uid]['inheritedMap'][$permKey]);
            if ($isRedundant) {
                $redundantCount++;
            }
            $assignmentCount++;

            $groupedUsers[$uid]['permissions'][] = [
                'key'         => $permKey,
                'title'       => (string) ($meta['title'] ?? $permKey),
                'category'    => explode('.', $permKey)[0],
                'description' => (string) ($meta['description'] ?? ''),
                'assigned_at' => (string) ($row['assigned_at'] ?? ''),
                'redundant'   => $isRedundant,
                'can_revoke'  => false,
            ];
        }

        $usersList = [];
        foreach ($groupedUsers as $uid => $entry) {
            unset($entry['inheritedMap']);
            $directKeys = array_values(array_map(static fn (array $p): string => (string) $p['key'], $entry['permissions']));
            $canManage  = $actor !== null
                && $canRoleAction
                && RoleAccessPolicyLibrary::canActorManageUserRow($actor, $resolvedUserMod, $entry['groups'], $directKeys, $groupAssignCache);

            foreach ($entry['permissions'] as &$permItem) {
                if (! $canManage) {
                    $permItem['can_revoke'] = false;
                    continue;
                }
                $permKey    = (string) $permItem['key'];
                $actorHolds = $isActorSuper || ($actor !== null && $actor->can($permKey));
                if (! $actorHolds) {
                    $permItem['can_revoke'] = false;
                    continue;
                }
                $remainingDirect = array_values(array_diff($directKeys, [$permKey]));
                $selfErr         = RoleAccessPolicyLibrary::evaluateSelfDemotionByIds(
                    $actorId,
                    (int) $uid,
                    $isActorSuper,
                    $canRoleAction,
                    $entry['groups'],
                    $remainingDirect,
                    $groupMatrix
                );
                $permItem['can_revoke'] = ($selfErr === null);
            }
            unset($permItem);

            $usersList[] = $entry;
        }

        return [
            'users'   => $usersList,
            'summary' => [
                'user_count'       => count($usersList),
                'assignment_count' => $assignmentCount,
                'redundant_count'  => $redundantCount,
            ],
        ];
    }

    /**
     * Fetches assigned Shield group keys for a list of user IDs.
     *
     * @param \CodeIgniter\Database\BaseConnection $db
     * @param string                               $groupsUsersTable
     * @param list<int>                            $userIds
     *
     * @return array<int, list<string>>
     */
    private function getGroupsMapForUsers(\CodeIgniter\Database\BaseConnection $db, string $groupsUsersTable, array $userIds): array
    {
        if ($userIds === [] || ! $db->tableExists($groupsUsersTable)) {
            return [];
        }

        $groupRows = $db->table($groupsUsersTable)
            ->select('user_id, group')
            ->whereIn('user_id', $userIds)
            ->orderBy('group', 'ASC')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($groupRows as $gr) {
            $uid         = (int) ($gr['user_id'] ?? 0);
            $map[$uid][] = (string) ($gr['group'] ?? '');
        }

        return $map;
    }

    /**
     * Fetches direct Shield permission keys for a list of user IDs.
     *
     * @param \CodeIgniter\Database\BaseConnection $db              Database connection
     * @param string                               $permsUsersTable Shield user-permissions table name
     * @param list<int>                            $userIds         Target user IDs
     *
     * @return array<int, list<string>>
     */
    private function getDirectPermsMapForUsers(\CodeIgniter\Database\BaseConnection $db, string $permsUsersTable, array $userIds): array
    {
        if ($userIds === [] || ! $db->tableExists($permsUsersTable)) {
            return [];
        }

        $permRows = $db->table($permsUsersTable)
            ->select('user_id, permission')
            ->whereIn('user_id', $userIds)
            ->orderBy('permission', 'ASC')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($permRows as $pr) {
            $uid         = (int) ($pr['user_id'] ?? 0);
            $perm        = (string) ($pr['permission'] ?? '');
            if ($uid > 0 && $perm !== '') {
                $map[$uid][] = $perm;
            }
        }

        return $map;
    }

    /**
     * Returns the effective group-permission matrix (`setting('AuthGroups.matrix')` with config fallback).
     *
     * @return array<string, list<string>>
     */
    public function getEffectiveMatrix(): array
    {
        $matrix = setting('AuthGroups.matrix');
        if (! is_array($matrix)) {
            $matrix = (array) (config('AuthGroups')->matrix ?? []);
        }

        return $matrix;
    }

    /**
     * Replaces all permission mappings for a given group in official `setting('AuthGroups.matrix')`,
     * enforcing mandatory `superadmin` recovery permissions to prevent self-lockout.
     *
     * @param string       $groupName   Target group key
     * @param list<string> $permissions Sanitized permission keys
     *
     * @return list<string>|null Persisted permission keys, or null on storage failure
     */
    public function replaceGroupPermissions(string $groupName, array $permissions): ?array
    {
        try {
            $knownPerms    = array_keys((array) (config('AuthGroups')->permissions ?? []));
            $mandatory     = RoleAccessPolicyLibrary::resolveMandatoryPermissionsForGroup($groupName, $knownPerms);
            $mergedPerms   = array_values(array_unique(array_merge($permissions, $mandatory)));
            sort($mergedPerms);

            RoleAccessPolicyLibrary::withAuthMatrixLock(function () use ($groupName, $mergedPerms): void {
                $matrix             = $this->getEffectiveMatrix();
                $matrix[$groupName] = $mergedPerms;
                service('settings')->set('AuthGroups.matrix', $matrix);
            });
            return $mergedPerms;
        } catch (\Throwable $e) {
            log_message('error', '[RoleMng] Failed to persist group matrix: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Builds group members with masked `email`, `can_view_user`, and hierarchy-accurate `can_remove` flags.
     *
     * @param string                      $groupName      Normalized Shield group key
     * @param ShieldUser                  $actor          Authenticated actor user
     * @param string                      $defaultGroup   Default Shield fallback group key
     * @param UserModel|null              $userModel      User model for hierarchy checks
     * @param array<string, list<string>> $expandedMatrix Expanded group matrix for self-lockout checks
     *
     * @return list<array<string, mixed>>
     */
    public function buildEnrichedGroupMembers(
        string $groupName,
        ShieldUser $actor,
        string $defaultGroup,
        ?UserModel $userModel = null,
        array $expandedMatrix = []
    ): array {
        $resolvedUserMod  = $userModel ?? new UserModel();
        $groupPolicy      = RoleAccessPolicyLibrary::evaluateGroupMatrixEditPolicy($actor, $groupName, $resolvedUserMod);
        $isActorSuper     = $actor->inGroup('superadmin');
        $canRoleAction    = $actor->can('rolemng.action');
        $actorId          = (int) ($actor->id ?? 0);
        $members          = $this->getUsersByGroup($groupName);

        if ($members === []) {
            return [];
        }

        $tables          = config('Auth')->tables;
        $permsUsersTable = $tables['permissions_users'] ?? 'shield_auth_permissions_users';
        $memberIds       = array_values(array_filter(array_map(static fn (array $m): int => (int) ($m['id'] ?? 0), $members)));
        $directPermsMap  = $this->getDirectPermsMapForUsers(Database::connect(), $permsUsersTable, $memberIds);
        $groupAssignCache = [];

        foreach ($members as &$member) {
            $isTargetSuper = ! empty($member['is_superadmin']);
            $memberId      = (int) ($member['id'] ?? 0);
            $memberGroups  = array_values(array_map('strval', (array) ($member['groups'] ?? [])));
            $memberDirect  = $directPermsMap[$memberId] ?? [];
            $groupCount    = count($memberGroups);

            $member['email']         = RoleAccessPolicyLibrary::maskEmailForActor((string) ($member['email'] ?? ''), $isTargetSuper, $isActorSuper);
            $member['can_view_user'] = RoleAccessPolicyLibrary::canActorOpenUserEdit($actor, $isTargetSuper);

            if (! $groupPolicy['allowed'] || ($groupName === $defaultGroup && $groupCount <= 1)) {
                $member['can_remove'] = false;
                continue;
            }

            $canManage = RoleAccessPolicyLibrary::canActorManageUserRow($actor, $resolvedUserMod, $memberGroups, $memberDirect, $groupAssignCache);
            if (! $canManage) {
                $member['can_remove'] = false;
                continue;
            }

            $remainingGroups = array_values(array_filter(
                $memberGroups,
                static fn (string $g): bool => $g !== $groupName
            ));
            if ($remainingGroups === []) {
                $remainingGroups = [$defaultGroup];
            }

            $selfErr = RoleAccessPolicyLibrary::evaluateSelfDemotionByIds(
                $actorId,
                $memberId,
                $isActorSuper,
                $canRoleAction,
                $remainingGroups,
                $memberDirect,
                $expandedMatrix
            );
            $member['can_remove'] = ($selfErr === null);
        }
        unset($member);

        return $members;
    }

    /**
     * Removes a target user from a Shield group via official `$target->removeGroup()`,
     * enforcing superadmin/hierarchy boundaries and preventing self-lockout or orphan lockouts.
     *
     * @param ShieldUser                  $actor          Authenticated administrator performing the action
     * @param ShieldUser                  $target         Target user entity
     * @param string                      $group          Normalized Shield group key to remove
     * @param string                      $defaultGroup   Default fallback group key
     * @param UserModel                   $userModel      User management model for hierarchy checks
     * @param array<string, list<string>> $expandedMatrix Expanded group matrix for self-lockout checks
     *
     * @return array{ok: bool, status: int, message: string, changes?: array<string, mixed>}
     */
    public function removeUserFromGroup(
        ShieldUser $actor,
        ShieldUser $target,
        string $group,
        string $defaultGroup,
        UserModel $userModel,
        array $expandedMatrix = []
    ): array {
        $groupPolicy = RoleAccessPolicyLibrary::evaluateGroupMatrixEditPolicy($actor, $group, $userModel);
        if (! $groupPolicy['allowed'] || ! $userModel->canActorManageUser($actor, $target)) {
            return ['ok' => false, 'status' => 403, 'message' => lang('RoleMng.no_permission')];
        }

        $currentGroups = $target->getGroups();
        if (! in_array($group, $currentGroups, true)) {
            return ['ok' => false, 'status' => 404, 'message' => lang('RoleMng.member_not_in_group')];
        }
        if (count($currentGroups) <= 1 && $group === $defaultGroup) {
            return ['ok' => false, 'status' => 422, 'message' => lang('RoleMng.cannot_remove_only_default_group')];
        }

        $remainingGroups = array_values(array_filter(
            $currentGroups,
            static fn (string $g): bool => $g !== $group
        ));
        if ($remainingGroups === [] && in_array($group, $currentGroups, true) && $group !== $defaultGroup) {
            $remainingGroups = [$defaultGroup];
        }

        $selfErr = RoleAccessPolicyLibrary::evaluateSelfDemotionGuard(
            $actor,
            $target,
            $remainingGroups,
            $target->getPermissions(),
            $expandedMatrix
        );
        if ($selfErr !== null) {
            return ['ok' => false, 'status' => 422, 'message' => $selfErr];
        }

        try {
            if (count($currentGroups) <= 1 && in_array($group, $currentGroups, true) && $group !== $defaultGroup) {
                $target->addGroup($defaultGroup);
            }
            $target->removeGroup($group);

            // Revoke Bearer PATs so downgraded scopes cannot persist for 90 days
            try {
                $target->revokeAllAccessTokens();
            } catch (\Throwable $tokenErr) {
                log_message('warning', '[RoleMng] Access token revocation skipped for user #' . (int) ($target->id ?? 0) . ': ' . $tokenErr->getMessage());
            }

            return [
                'ok'      => true,
                'status'  => 200,
                'message' => lang('RoleMng.member_removed_success'),
                'changes' => [
                    'groups' => [
                        'old' => implode(', ', $currentGroups),
                        'new' => implode(', ', $target->getGroups()),
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            log_message('error', '[RoleMng] Failed to remove group member: ' . $e->getMessage());

            return ['ok' => false, 'status' => 500, 'message' => lang('RoleMng.member_remove_error')];
        }
    }

    /**
     * Revokes a direct permission override from a user via official `$target->removePermission()`.
     *
     * @param ShieldUser                  $actor          Authenticated administrator performing the action
     * @param ShieldUser                  $target         Target user entity
     * @param string                      $permission     Permission key to revoke
     * @param UserModel                   $userModel      User management model for hierarchy checks
     * @param array<string, list<string>> $expandedMatrix Expanded group matrix for self-lockout checks
     *
     * @return array{ok: bool, status: int, message: string, changes?: array<string, mixed>}
     */
    public function revokeUserDirectPermission(
        ShieldUser $actor,
        ShieldUser $target,
        string $permission,
        UserModel $userModel,
        array $expandedMatrix = []
    ): array {
        $isActorSuper = $actor->inGroup('superadmin');
        if (! $userModel->canActorManageUser($actor, $target) || (! $isActorSuper && ! $actor->can($permission))) {
            return ['ok' => false, 'status' => 403, 'message' => lang('RoleMng.no_permission')];
        }

        $oldDirect = $target->getPermissions();
        if (! in_array($permission, $oldDirect, true)) {
            return ['ok' => false, 'status' => 404, 'message' => lang('RoleMng.perm_not_assigned')];
        }

        $remainingDirect = array_values(array_diff($oldDirect, [$permission]));
        $selfErr         = RoleAccessPolicyLibrary::evaluateSelfDemotionGuard(
            $actor,
            $target,
            $target->getGroups(),
            $remainingDirect,
            $expandedMatrix
        );
        if ($selfErr !== null) {
            return ['ok' => false, 'status' => 422, 'message' => $selfErr];
        }

        try {
            $target->removePermission($permission);

            // Revoke Bearer PATs so revoked direct permissions take effect immediately for desktop clients
            try {
                $target->revokeAllAccessTokens();
            } catch (\Throwable $tokenErr) {
                log_message('warning', '[RoleMng] Access token revocation skipped for user #' . (int) ($target->id ?? 0) . ': ' . $tokenErr->getMessage());
            }

            return [
                'ok'      => true,
                'status'  => 200,
                'message' => lang('RoleMng.perm_revoked_success'),
                'changes' => [
                    'direct_permissions' => [
                        'old' => implode(', ', $oldDirect) ?: '-',
                        'new' => implode(', ', $target->getPermissions()) ?: '-',
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            log_message('error', '[RoleMng] Failed to revoke direct permission: ' . $e->getMessage());

            return ['ok' => false, 'status' => 500, 'message' => lang('RoleMng.perm_revoke_error')];
        }
    }

    /**
     * Returns the audit trail of the role & permission matrix (`rolemng`), newest first.
     *
     * @param int $limit Maximum number of entries (1..100)
     *
     * @return list<array<string, mixed>>
     */
    public function getRoleActivityHistory(int $limit = 20): array
    {
        return RoleAccessPolicyLibrary::fetchNormalizedActivityHistory($limit);
    }
}
