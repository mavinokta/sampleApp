<?php

declare(strict_types=1);

namespace Modules\RoleMng\Libraries;

use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\UserMng\Models\UserModel;

/**
 * RoleMatrixPayloadLibrary — Matrix View Payload Compiler, Optimistic Hash & Audit Writer.
 *
 * Extracted from `UserMngPermissionController` to keep controller files compact while
 * assembling group-permission matrices, actor privilege scopes, SHA-256 concurrency hashes,
 * and HMAC-protected RoleMng audit trail writes.
 */
final class RoleMatrixPayloadLibrary
{
    /**
     * Computes a deterministic order-independent SHA-256 hash for a single group's permission list.
     *
     * @param string            $groupName   Normalized Shield group key
     * @param array<int, mixed> $permissions Concrete expanded permission keys
     *
     * @return string
     */
    public static function computeGroupMatrixHash(string $groupName, array $permissions): string
    {
        $sorted = array_values(array_unique(array_map('strval', $permissions)));
        sort($sorted);

        return hash('sha256', strtolower(trim($groupName)) . ':' . json_encode($sorted));
    }

    /**
     * Builds a map of deterministic optimistic-concurrency SHA-256 hashes indexed by group key.
     *
     * @param array<string, list<string>> $groupMatrix Expanded group-permission matrix
     *
     * @return array<string, string>
     */
    public static function computeGroupMatrixHashes(array $groupMatrix): array
    {
        $hashes = [];
        foreach ($groupMatrix as $gKey => $perms) {
            $hashes[(string) $gKey] = self::computeGroupMatrixHash((string) $gKey, (array) $perms);
        }

        return $hashes;
    }

    /**
     * Compiles expanded group permission arrays indexed by Shield group key.
     *
     * @param RoleMatrixService $matrixService    Role matrix service instance
     * @param object            $authGroupsConfig Merged `Config\AuthGroups` instance
     *
     * @return array<string, list<string>>
     */
    public static function buildExpandedGroupMatrix(RoleMatrixService $matrixService, object $authGroupsConfig): array
    {
        $allPermissionNames = array_keys((array) ($authGroupsConfig->permissions ?? []));
        $effectiveMatrix    = $matrixService->getEffectiveMatrix();
        $groupMatrix        = [];

        foreach (array_keys((array) ($authGroupsConfig->groups ?? [])) as $gName) {
            $gKey               = (string) $gName;
            $rawPerms           = $effectiveMatrix[$gKey] ?? ($authGroupsConfig->matrix[$gKey] ?? []);
            $groupMatrix[$gKey] = RoleAccessPolicyLibrary::expandPermissionPatterns((array) $rawPerms, $allPermissionNames);
        }

        return $groupMatrix;
    }

    /**
     * Compiles groups, permissions, optimistic matrix hashes, direct overrides, and audit history
     * from `Config\AuthGroups` and active module manifests for Dual-Engine RoleMng views.
     *
     * @param UserModel $userModel User management model for hierarchy policy checks
     *
     * @return array<string, mixed>
     */
    public static function buildGroupsMatrixPayload(UserModel $userModel): array
    {
        $matrixService    = new RoleMatrixService();
        $authGroupsConfig = config('AuthGroups');
        $actor            = auth()->user();
        $canViewDetails   = RoleAccessPolicyLibrary::canActorViewDetails($actor);
        $isSuperAdmin     = (bool) ($actor?->inGroup('superadmin'));

        $userCounts          = $matrixService->getUserCountsByGroup();
        $uniqueAssignedUsers = $matrixService->getUniqueAssignedUserCount();

        $allPermissionNames = array_keys($authGroupsConfig->permissions);
        sort($allPermissionNames);

        $groups = [];
        foreach ($authGroupsConfig->groups as $gName => $gInfo) {
            $gKey            = (string) $gName;
            $titleKey        = "UserMng.groups.{$gKey}.title";
            $descKey         = "UserMng.groups.{$gKey}.description";
            $translatedTitle = lang($titleKey);
            $translatedDesc  = lang($descKey);
            $editPolicy      = RoleAccessPolicyLibrary::evaluateGroupMatrixEditPolicy($actor, $gKey, $userModel);

            $groups[] = [
                'name'               => $gKey,
                'title'              => ($translatedTitle !== $titleKey) ? $translatedTitle : ($gInfo['title'] ?? ucfirst($gKey)),
                'description'        => ($translatedDesc !== $descKey) ? $translatedDesc : ($gInfo['description'] ?? ''),
                'user_count'         => $userCounts[$gKey] ?? 0,
                'can_edit'           => $editPolicy['allowed'],
                'readonly_reason'    => $editPolicy['reason'],
                'locked_permissions' => RoleAccessPolicyLibrary::resolveMandatoryPermissionsForGroup($gKey, $allPermissionNames),
            ];
        }

        $permissionGroups = [];
        foreach ($allPermissionNames as $pName) {
            $permKey  = (string) $pName;
            $pDesc    = (string) ($authGroupsConfig->permissions[$permKey] ?? '');
            $category = explode('.', $permKey)[0];
            if (! isset($permissionGroups[$category])) {
                $permissionGroups[$category] = [];
            }

            $meta              = ModuleManager::resolvePermissionMeta($permKey, $pDesc);
            $meta['actor_can'] = $isSuperAdmin || ($actor !== null && $actor->can($permKey));

            $permissionGroups[$category][] = $meta;
        }

        $groupMatrix       = self::buildExpandedGroupMatrix($matrixService, $authGroupsConfig);
        $groupMatrixHashes = self::computeGroupMatrixHashes($groupMatrix);
        $directPermissions = $canViewDetails
            ? $matrixService->getDirectPermissionAssignments($groupMatrix, (array) $authGroupsConfig->permissions, $actor, $userModel)
            : ['users' => [], 'summary' => ['user_count' => 0, 'assignment_count' => 0, 'redundant_count' => 0]];
        $auditHistory      = $canViewDetails ? self::fetchActivityHistory(20) : [];

        return [
            'groups'              => $groups,
            'permissionGroups'    => $permissionGroups,
            'groupMatrix'         => $groupMatrix,
            'groupMatrixHashes'   => $groupMatrixHashes,
            'categoryMeta'        => ModuleManager::getPermissionCategoryMeta(),
            'directPermissions'   => $directPermissions,
            'uniqueAssignedUsers' => $uniqueAssignedUsers,
            'canManageRoles'      => (bool) ($actor?->can('rolemng.action')),
            'canViewDetails'      => $canViewDetails,
            'isSuperAdmin'        => $isSuperAdmin,
            'currentUserId'       => (int) (auth()->id() ?? 0),
            'auditHistory'        => $auditHistory,
            'csrfHeaderName'      => csrf_header(),
        ];
    }

    /**
     * Records a RoleMng group-matrix mutation entry in `activity_logs`.
     *
     * @param string                    $action   Action type (`create`, `update`, `delete`)
     * @param int                       $recordId Target record ID (or `0`)
     * @param array<string, mixed>|null $details  Change diff payload
     *
     * @return void
     */
    public static function recordRoleActivity(string $action, int $recordId = 0, ?array $details = null): void
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return;
        }

        SystemActivityLogModel::recordModuleActivity('rolemng', $action, $recordId, $details);
    }

    /**
     * Records a user-scoped role or permission update under both `shield_users` and `rolemng`.
     *
     * @param int                       $userId  Target Shield user ID
     * @param array<string, mixed>|null $details Change diff payload
     *
     * @return void
     */
    public static function recordUserRoleActivity(int $userId, ?array $details = null): void
    {
        if (! class_exists(SystemActivityLogModel::class) || $userId <= 0) {
            return;
        }

        SystemActivityLogModel::recordModuleActivity('shield_users', 'update', $userId, $details);
        SystemActivityLogModel::recordModuleActivity('rolemng', 'update', $userId, $details);
    }

    /**
     * Fetches the normalized RoleMng audit trail, newest entries first.
     *
     * @param int $limit Maximum number of rows (`1..100`)
     *
     * @return list<array<string, mixed>>
     */
    public static function fetchActivityHistory(int $limit = 20): array
    {
        return RoleAccessPolicyLibrary::fetchNormalizedActivityHistory($limit);
    }
}
