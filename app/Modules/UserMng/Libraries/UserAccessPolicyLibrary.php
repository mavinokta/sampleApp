<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\Shield\Entities\User as ShieldUser;
use Modules\UserMng\Models\UserModel;

/**
 * UserAccessPolicyLibrary — Role Group Localization & Actor Privilege Policy Helpers.
 *
 * Encapsulates Shield role localization, group assignment hierarchy checks,
 * target user management boundaries, and read-only view authorization for `UserMng`.
 */
final class UserAccessPolicyLibrary
{
    /**
     * Returns Shield groups with localized titles and descriptions applied.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getTranslatedGroups(): array
    {
        $authGroupsConfig = config('AuthGroups');
        $groups           = $authGroupsConfig->groups ?? [];

        foreach ($groups as $gName => &$gInfo) {
            $tKey   = "UserMng.groups.{$gName}.title";
            $dKey   = "UserMng.groups.{$gName}.description";
            $tTitle = lang($tKey);
            $tDesc  = lang($dKey);
            if ($tTitle !== $tKey) {
                $gInfo['title'] = $tTitle;
            }
            if ($tDesc !== $dKey) {
                $gInfo['description'] = $tDesc;
            }
        }
        unset($gInfo);

        return $groups;
    }

    /**
     * Checks whether the current actor can open user details (read-only or editable).
     *
     * @param ShieldUser|null $actor Authenticated actor entity
     *
     * @return bool
     */
    public static function canActorViewUser(?ShieldUser $actor): bool
    {
        if ($actor === null) {
            return false;
        }

        return $actor->can('usermng.view') || $actor->can('usermng.action');
    }

    /**
     * Checks whether an acting administrator can assign or manage the given Shield group key.
     *
     * @param ShieldUser $actor    Acting authenticated user
     * @param string     $groupKey Target group slug
     *
     * @return bool
     */
    public static function canActorAssignGroup(ShieldUser $actor, string $groupKey): bool
    {
        if ($actor->inGroup('superadmin')) {
            return true;
        }

        $groupKey = strtolower(trim($groupKey));
        if ($groupKey === '' || $groupKey === 'superadmin') {
            return false;
        }
        if (in_array($groupKey, ['admin', 'developer'], true) && ! $actor->can('users.manage-admins')) {
            return false;
        }

        $authGroups      = config('AuthGroups');
        $effectiveMatrix = setting('AuthGroups.matrix');
        $matrix          = is_array($effectiveMatrix) ? $effectiveMatrix : (array) ($authGroups->matrix ?? []);
        $rawPerms        = (array) ($matrix[$groupKey] ?? ($authGroups->matrix[$groupKey] ?? []));
        $allPermKeys     = array_keys((array) ($authGroups->permissions ?? []));

        foreach ($rawPerms as $pattern) {
            $pattern = (string) $pattern;
            if ($pattern === '' || $pattern === '*') {
                return false;
            }
            if (str_contains($pattern, '*')) {
                $matchedConcrete = [];
                foreach ($allPermKeys as $pKey) {
                    $concrete = (string) $pKey;
                    if (\CodeIgniter\Shield\Authorization\PermissionMatcher::matches($concrete, [$pattern])) {
                        $matchedConcrete[] = $concrete;
                    }
                }
                if ($matchedConcrete === []) {
                    return false;
                }
                foreach ($matchedConcrete as $concrete) {
                    if (! $actor->can($concrete)) {
                        return false;
                    }
                }
                continue;
            }
            if (! $actor->can($pattern)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checks whether an acting administrator holds equal-or-higher privileges than a target user.
     *
     * @param ShieldUser $actor  Acting authenticated user
     * @param ShieldUser $target Target user entity
     *
     * @return bool
     */
    public static function canActorManageUser(ShieldUser $actor, ShieldUser $target): bool
    {
        if ($actor->inGroup('superadmin')) {
            return true;
        }
        if ($target->inGroup('superadmin')) {
            return false;
        }
        if (($target->inGroup('admin') || $target->inGroup('developer')) && ! $actor->can('users.manage-admins')) {
            return false;
        }

        foreach ($target->getGroups() as $group) {
            if (! self::canActorAssignGroup($actor, (string) $group)) {
                return false;
            }
        }

        foreach ($target->getPermissions() as $perm) {
            if (! $actor->can((string) $perm)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determines whether internal admin notes and notes-only audit diffs must be masked
     * when presenting a target user to the current actor (fail-closed for null actors).
     *
     * @param ShieldUser|null $actor     Acting authenticated user (nullable for fail-closed checks)
     * @param ShieldUser      $target    Target user entity
     * @param UserModel       $userModel User model for hierarchy checks
     *
     * @return bool
     */
    public static function shouldMaskUserNotes(?ShieldUser $actor, ShieldUser $target, UserModel $userModel): bool
    {
        if ($actor === null) {
            return true;
        }

        if ($target->inGroup('superadmin') && ! $actor->inGroup('superadmin')) {
            return true;
        }

        $canEditUser = $actor->can('usermng.action') && $userModel->canActorManageUser($actor, $target);
        $canViewUser = $actor->can('usermng.view');

        return ! $canEditUser && ! $canViewUser;
    }
}
