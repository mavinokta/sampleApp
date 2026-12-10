<?php

declare(strict_types=1);

namespace Modules\RoleMng\Libraries;

use CodeIgniter\Shield\Authorization\PermissionMatcher;
use CodeIgniter\Shield\Entities\User as ShieldUser;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\UserMng\Models\UserModel;

/**
 * RoleAccessPolicyLibrary — RBAC Hierarchy, Lockout Prevention & Audit Diff Policies.
 *
 * Centralizes group-matrix edit boundaries (`users.manage-admins`), mandatory core
 * `superadmin` recovery permissions, self-lockout / self-demotion guards, email PII
 * masking for non-superadmin viewers, and role-permission audit diff summaries.
 */
final class RoleAccessPolicyLibrary
{
    /**
     * Core recovery permissions locked against accidental removal from `superadmin`.
     *
     * @var list<string>
     */
    public const MANDATORY_SUPERADMIN_PERMISSIONS = [
        'admin.access',
        'rolemng.access',
        'rolemng.view',
        'rolemng.action',
        'usermng.access',
        'usermng.view',
        'usermng.action',
        'modulemng.access',
        'modulemng.view',
        'modulemng.action',
    ];

    /**
     * Returns the mandatory permissions locked for the given group based on known keys.
     *
     * @param string       $groupName     Normalized Shield group key
     * @param list<string> $knownPermKeys All discovered permission keys from `Config\AuthGroups`
     *
     * @return list<string>
     */
    public static function resolveMandatoryPermissionsForGroup(string $groupName, array $knownPermKeys): array
    {
        if ($groupName !== 'superadmin') {
            return [];
        }

        return array_values(array_intersect(self::MANDATORY_SUPERADMIN_PERMISSIONS, $knownPermKeys));
    }

    /**
     * Expands wildcard (`*`, `scope.*`) permission patterns into sorted unique concrete keys.
     *
     * @param list<string> $rawPermissions     Raw group permission patterns
     * @param list<string> $allPermissionNames All discovered concrete permission keys
     *
     * @return list<string>
     */
    public static function expandPermissionPatterns(array $rawPermissions, array $allPermissionNames): array
    {
        $expanded = [];
        foreach ($rawPermissions as $permPattern) {
            $pattern = (string) $permPattern;
            if ($pattern === '*') {
                foreach ($allPermissionNames as $pName) {
                    $expanded[] = $pName;
                }
                continue;
            }
            if (str_contains($pattern, '*')) {
                $prefix = rtrim(str_replace('*', '', $pattern), '.');
                foreach ($allPermissionNames as $pName) {
                    if ($pName === $prefix || str_starts_with((string) $pName, $prefix . '.')) {
                        $expanded[] = $pName;
                    }
                }
                continue;
            }
            if (in_array($pattern, $allPermissionNames, true)) {
                $expanded[] = $pattern;
            }
        }

        $unique = array_values(array_unique($expanded));
        sort($unique);

        return $unique;
    }

    /**
     * Checks whether the actor can inspect group members, direct permissions, and audit history.
     *
     * @param ShieldUser|null $actor Acting authenticated user
     *
     * @return bool
     */
    public static function canActorViewDetails(?ShieldUser $actor): bool
    {
        if ($actor === null) {
            return false;
        }

        return $actor->can('rolemng.view') || $actor->can('rolemng.action');
    }

    /**
     * Checks whether the actor can follow "Open User" navigation into `UserMng` edit screens.
     *
     * @param ShieldUser|null $actor              Acting authenticated user
     * @param bool            $isTargetSuperAdmin True when the target account belongs to `superadmin`
     *
     * @return bool
     */
    public static function canActorOpenUserEdit(?ShieldUser $actor, bool $isTargetSuperAdmin = false): bool
    {
        if ($actor === null) {
            return false;
        }
        if ($isTargetSuperAdmin && ! $actor->inGroup('superadmin')) {
            return false;
        }

        return $actor->can('usermng.access') && ($actor->can('usermng.view') || $actor->can('usermng.action'));
    }

    /**
     * Evaluates whether the actor is permitted to edit the matrix or membership of a target group.
     *
     * @param ShieldUser|null $actor     Acting authenticated user
     * @param string          $groupName Normalized Shield group key
     * @param UserModel       $userModel User model for hierarchy checks
     *
     * @return array{allowed: bool, reason: string}
     */
    public static function evaluateGroupMatrixEditPolicy(?ShieldUser $actor, string $groupName, UserModel $userModel): array
    {
        if ($actor === null || ! $actor->can('rolemng.action')) {
            return [
                'allowed' => false,
                'reason'  => lang('RoleMng.readonly_reason_no_action'),
            ];
        }

        if ($actor->inGroup('superadmin')) {
            return ['allowed' => true, 'reason' => ''];
        }

        if ($groupName === 'superadmin') {
            return [
                'allowed' => false,
                'reason'  => lang('RoleMng.readonly_reason_superadmin'),
            ];
        }

        if (in_array($groupName, ['admin', 'developer'], true) && ! $actor->can('users.manage-admins')) {
            return [
                'allowed' => false,
                'reason'  => lang('RoleMng.readonly_reason_manage_admins'),
            ];
        }

        if (! $userModel->canActorAssignGroup($actor, $groupName)) {
            return [
                'allowed' => false,
                'reason'  => lang('RoleMng.readonly_reason_scope_exceeds'),
            ];
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * Checks whether saving the proposed group matrix would lock the acting user out of RoleMng.
     *
     * @param ShieldUser                  $actor              Acting authenticated user
     * @param string                      $editedGroupName    Normalized group key being edited
     * @param list<string>                $proposedGroupPerms Proposed permission keys for `$editedGroupName`
     * @param array<string, list<string>> $expandedMatrix     Current expanded group matrix map
     *
     * @return bool
     */
    public static function wouldLockOutActorFromRoleMng(
        ShieldUser $actor,
        string $editedGroupName,
        array $proposedGroupPerms,
        array $expandedMatrix
    ): bool {
        if (! $actor->can('rolemng.access') || ! $actor->can('rolemng.action')) {
            return false;
        }

        $actorGroups = $actor->getGroups();
        if (! in_array($editedGroupName, $actorGroups, true)) {
            return false;
        }

        $simulatedMatrix                   = $expandedMatrix;
        $simulatedMatrix[$editedGroupName] = $proposedGroupPerms;

        return ! self::grantsSupportRoleMngAccess($actorGroups, $actor->getPermissions(), $simulatedMatrix);
    }

    /**
     * Guards against self-demotion that removes the actor's own `superadmin` group or RoleMng access.
     *
     * @param ShieldUser                  $actor               Acting authenticated user
     * @param ShieldUser                  $target              Target user entity
     * @param list<string>                $proposedGroups      Target groups after mutation
     * @param list<string>                $proposedDirectPerms Target direct permissions after mutation
     * @param array<string, list<string>> $expandedMatrix      Current expanded group matrix map
     *
     * @return string|null Localized refusal reason when blocked, null when allowed
     */
    public static function evaluateSelfDemotionGuard(
        ShieldUser $actor,
        ShieldUser $target,
        array $proposedGroups,
        array $proposedDirectPerms,
        array $expandedMatrix
    ): ?string {
        return self::evaluateSelfDemotionByIds(
            (int) ($actor->id ?? 0),
            (int) ($target->id ?? 0),
            $actor->inGroup('superadmin'),
            $actor->can('rolemng.access') && $actor->can('rolemng.action'),
            $proposedGroups,
            $proposedDirectPerms,
            $expandedMatrix
        );
    }

    /**
     * Evaluates self-demotion guard using scalar user attributes and simulated post-mutation grants.
     *
     * @param int                         $actorId                Acting user ID
     * @param int                         $targetId               Target user ID
     * @param bool                        $actorIsSuperAdmin      Whether the actor belongs to `superadmin`
     * @param bool                        $actorHasRoleMngAction  Whether the actor currently holds `rolemng.access` and `rolemng.action`
     * @param list<string>                $proposedGroups         Target groups after mutation
     * @param list<string>                $proposedDirectPerms    Target direct permissions after mutation
     * @param array<string, list<string>> $expandedMatrix         Current expanded group matrix map
     *
     * @return string|null Localized refusal reason when blocked, null when allowed
     */
    public static function evaluateSelfDemotionByIds(
        int $actorId,
        int $targetId,
        bool $actorIsSuperAdmin,
        bool $actorHasRoleMngAction,
        array $proposedGroups,
        array $proposedDirectPerms,
        array $expandedMatrix
    ): ?string {
        if ($actorId <= 0 || $actorId !== $targetId) {
            return null;
        }

        if ($actorIsSuperAdmin && ! in_array('superadmin', $proposedGroups, true)) {
            return lang('RoleMng.cannot_remove_self_superadmin');
        }

        if ($actorHasRoleMngAction) {
            if (! self::grantsSupportRoleMngAccess($proposedGroups, $proposedDirectPerms, $expandedMatrix)) {
                return lang('RoleMng.cannot_self_lockout_rolemng');
            }
        }

        return null;
    }

    /**
     * Masks email PII for `superadmin` targets when viewed by a non-superadmin administrator.
     *
     * @param string $email              Raw email address
     * @param bool   $isTargetSuperAdmin Whether the target user belongs to `superadmin`
     * @param bool   $isActorSuperAdmin  Whether the viewing actor belongs to `superadmin`
     *
     * @return string
     */
    public static function maskEmailForActor(string $email, bool $isTargetSuperAdmin, bool $isActorSuperAdmin): string
    {
        if ($email === '' || $isActorSuperAdmin || ! $isTargetSuperAdmin || ! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $prefix           = mb_substr($local, 0, 1, 'UTF-8');

        return $prefix . '***@' . $domain;
    }

    /**
     * Formats an audit-log diff payload listing counts plus added/removed permission keys.
     *
     * @param list<string> $oldPerms   Previous group permissions
     * @param list<string> $newPerms   Updated group permissions
     * @param string       $permSuffix Localized permission count suffix (prefixed with space)
     *
     * @return array{old: string, new: string}
     */
    public static function buildPermissionDiffSummary(array $oldPerms, array $newPerms, string $permSuffix): array
    {
        $removed = array_values(array_diff($oldPerms, $newPerms));
        $added   = array_values(array_diff($newPerms, $oldPerms));

        $oldSummary = count($oldPerms) . $permSuffix;
        if ($removed !== []) {
            $preview     = implode(', ', array_slice($removed, 0, 6));
            $extra       = count($removed) > 6 ? ', +' . (count($removed) - 6) : '';
            $oldSummary .= ' (- ' . $preview . $extra . ')';
        }

        $newSummary = count($newPerms) . $permSuffix;
        if ($added !== []) {
            $preview     = implode(', ', array_slice($added, 0, 6));
            $extra       = count($added) > 6 ? ', +' . (count($added) - 6) : '';
            $newSummary .= ' (+ ' . $preview . $extra . ')';
        }

        return [
            'old' => $oldSummary,
            'new' => $newSummary,
        ];
    }

    /**
     * Clears cached module and sidebar menu authorization trees after role/permission changes.
     *
     * @return void
     */
    public static function clearAuthorizationCaches(): void
    {
        ModuleManager::clearCache();
        if (class_exists(MenuModel::class)) {
            MenuModel::clearCache();
        }
    }

    /**
     * Evaluates whether an acting admin equals or outranks a target user described by groups and direct permissions.
     *
     * @param ShieldUser          $actor            Acting authenticated user
     * @param UserModel           $userModel        User model for group assignment policy
     * @param list<string>        $userGroups       Target user's Shield groups
     * @param list<string>        $userDirectPerms  Target user's direct permissions
     * @param array<string, bool> $groupAssignCache Per-request cache of `canActorAssignGroup()` results
     *
     * @return bool
     */
    public static function canActorManageUserRow(
        ShieldUser $actor,
        UserModel $userModel,
        array $userGroups,
        array $userDirectPerms,
        array &$groupAssignCache
    ): bool {
        if ($actor->inGroup('superadmin')) {
            return true;
        }
        if (in_array('superadmin', $userGroups, true)) {
            return false;
        }
        if ((in_array('admin', $userGroups, true) || in_array('developer', $userGroups, true)) && ! $actor->can('users.manage-admins')) {
            return false;
        }

        foreach ($userGroups as $gKey) {
            if (! array_key_exists($gKey, $groupAssignCache)) {
                $groupAssignCache[$gKey] = $userModel->canActorAssignGroup($actor, (string) $gKey);
            }
            if (! $groupAssignCache[$gKey]) {
                return false;
            }
        }

        foreach ($userDirectPerms as $perm) {
            if (! $actor->can((string) $perm)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Fetches and normalizes the RoleMng audit trail (`rolemng`), newest entries first.
     *
     * @param int $limit Maximum number of entries (1..100)
     *
     * @return list<array<string, mixed>>
     */
    public static function fetchNormalizedActivityHistory(int $limit = 20): array
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return [];
        }

        $rows = SystemActivityLogModel::getModuleActivityHistory('rolemng', $limit, lang('RoleMng.audit_system_user'));
        foreach ($rows as &$row) {
            $details = is_array($row['details'] ?? null) ? $row['details'] : [];
            if (! empty($details['changes']) && is_array($details['changes'])) {
                foreach ($details['changes'] as $field => $diff) {
                    if (is_array($diff)) {
                        $oldVal = self::normalizeAuditValue($diff['old'] ?? '');
                        $newVal = self::normalizeAuditValue($diff['new'] ?? '');
                        $details['changes'][$field] = [
                            'old' => is_array($oldVal) ? json_encode($oldVal, JSON_UNESCAPED_UNICODE) : (string) $oldVal,
                            'new' => is_array($newVal) ? json_encode($newVal, JSON_UNESCAPED_UNICODE) : (string) $newVal,
                        ];
                    }
                }
            }
            $row['details'] = $details;
        }
        unset($row);

        return $rows;
    }

    /**
     * Normalizes an audit trail field value for comparison and display.
     *
     * @param mixed $val Raw audit field value
     *
     * @return mixed
     */
    private static function normalizeAuditValue(mixed $val): mixed
    {
        if ($val instanceof \DateTimeInterface) {
            return $val->format('Y-m-d');
        }
        if (is_object($val) && method_exists($val, '__toString')) {
            return self::truncateIfPureDate((string) $val);
        }
        if (is_array($val) && isset($val['date'])) {
            return self::truncateIfPureDate((string) $val['date']);
        }
        if (is_string($val)) {
            return self::truncateIfPureDate(trim($val));
        }

        return $val;
    }

    /**
     * Returns `YYYY-MM-DD` when the string is a pure date or date-time, otherwise the string unchanged.
     *
     * @param string $str Candidate date or text value
     *
     * @return string
     */
    private static function truncateIfPureDate(string $str): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?)?$/', $str)) {
            return substr($str, 0, 10);
        }

        return $str;
    }

    /**
     * Checks whether a set of groups + direct permissions grants both `rolemng.access` and `rolemng.action`.
     *
     * @param list<string>                $groups         Candidate Shield group keys
     * @param list<string>                $directPerms    Candidate direct permissions
     * @param array<string, list<string>> $expandedMatrix Group-to-permissions matrix
     *
     * @return bool
     */
    private static function grantsSupportRoleMngAccess(array $groups, array $directPerms, array $expandedMatrix): bool
    {
        $effective = $directPerms;
        foreach ($groups as $gKey) {
            foreach ((array) ($expandedMatrix[$gKey] ?? []) as $perm) {
                $effective[] = (string) $perm;
            }
        }
        $effective = array_values(array_unique($effective));

        return PermissionMatcher::matches('rolemng.access', $effective)
            && PermissionMatcher::matches('rolemng.action', $effective);
    }
}
