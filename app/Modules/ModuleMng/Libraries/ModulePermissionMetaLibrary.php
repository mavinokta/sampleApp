<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

use CodeIgniter\Shield\Entities\User;
use Config\Database;
use Modules\UserMng\Models\UserModel;

/**
 * ModulePermissionMetaLibrary — Permission Metadata & Direct-User Assignment Helpers.
 *
 * Extracted from `ModuleRbacStatusLibrary` to keep RBAC discovery/status helpers well below
 * the workspace line-count ceiling while preserving identical public static behavior.
 */
final class ModulePermissionMetaLibrary
{
    /**
     * Returns merged permission category labels and icons (Core + Enabled Modules).
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function getPermissionCategoryMeta(): array
    {
        $categories = [
            'usermng' => ['label' => lang('ModuleMng.manager.cat_usermng'), 'icon' => 'pi pi-users'],
            'admin'   => ['label' => lang('ModuleMng.manager.cat_admin'),   'icon' => 'pi pi-shield'],
            'users'   => ['label' => lang('ModuleMng.manager.cat_users'),   'icon' => 'pi pi-user-edit'],
            'beta'    => ['label' => lang('ModuleMng.manager.cat_beta'),    'icon' => 'pi pi-bolt'],
            'profile' => ['label' => lang('ModuleMng.manager.cat_profile'), 'icon' => 'pi pi-user'],
            'menu'    => ['label' => lang('ModuleMng.manager.cat_menu'),    'icon' => 'pi pi-bars'],
            'import'  => ['label' => lang('ModuleMng.manager.cat_import'),  'icon' => 'pi pi-upload'],
        ];

        foreach (ModuleManager::getInstalledModules() as $mod) {
            $modCats = $mod['auth']['categories'] ?? [];
            if (is_array($modCats)) {
                foreach ($modCats as $catKey => $catMeta) {
                    if (is_array($catMeta)) {
                        $categories[(string) $catKey] = [
                            'label' => (string) ($catMeta['label'] ?? $catKey),
                            'icon'  => (string) ($catMeta['icon'] ?? 'pi pi-cog'),
                        ];
                    }
                }
            }
        }

        return $categories;
    }

    /**
     * Checks whether a `Registrar::AuthGroups()` label uses the deferred dot-notation format
     * (`Bundle.registrar.key`) rather than plain text (such as stock Shield English descriptions).
     *
     * @param string $value Raw permission description or group label
     *
     * @return bool
     */
    public static function isDeferredRegistrarKey(string $value): bool
    {
        return preg_match('/^[A-Za-z][A-Za-z0-9_]*\.registrar\.[A-Za-z0-9_]+$/', trim($value)) === 1;
    }

    /**
     * Lazily translates a deferred `Bundle.registrar.key` label using the active runtime locale
     * while returning plain-text strings untouched without triggering `FileLocator` scans.
     *
     * @param string $value Raw registrar label or deferred language key
     *
     * @return string
     */
    public static function translateRegistrarLabel(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        if (self::isDeferredRegistrarKey($trimmed)) {
            return (string) lang($trimmed);
        }

        return $value;
    }

    /**
     * Resolves localized title and description for a Shield group key.
     *
     * Prefers `UserMng.groups.{group}.*` translations for stock Shield groups, then lazily
     * translates deferred module registrar keys (`Bundle.registrar.*`) in the active locale.
     *
     * @param string               $groupKey  Normalized Shield group key
     * @param array<string, mixed> $groupInfo Optional raw `Config\AuthGroups::$groups[$groupKey]` entry
     *
     * @return array{title: string, description: string}
     */
    public static function resolveGroupMeta(string $groupKey, array $groupInfo = []): array
    {
        $titleKey        = "UserMng.groups.{$groupKey}.title";
        $descKey         = "UserMng.groups.{$groupKey}.description";
        $translatedTitle = lang($titleKey);
        $translatedDesc  = lang($descKey);

        $rawTitle = is_string($groupInfo['title'] ?? null) ? $groupInfo['title'] : '';
        $rawDesc  = is_string($groupInfo['description'] ?? null) ? $groupInfo['description'] : '';

        $resolvedRawTitle = self::translateRegistrarLabel($rawTitle);
        $title            = ($translatedTitle !== $titleKey)
            ? $translatedTitle
            : ($resolvedRawTitle !== '' ? $resolvedRawTitle : ucfirst($groupKey));

        $description = ($translatedDesc !== $descKey)
            ? $translatedDesc
            : self::translateRegistrarLabel($rawDesc);

        return [
            'title'       => $title,
            'description' => $description,
        ];
    }

    /**
     * Resolves the localized display title for a single Shield group key.
     *
     * @param string      $groupKey Normalized Shield group key
     * @param string|null $rawTitle Optional raw `title` from `Config\AuthGroups::$groups`
     *
     * @return string
     */
    public static function resolveGroupTitle(string $groupKey, ?string $rawTitle = null): string
    {
        return self::resolveGroupMeta($groupKey, ['title' => $rawTitle ?? ''])['title'];
    }

    /**
     * Resolves localized title and description for a permission key (`{category}.{action}`).
     *
     * @param string $permName      Permission key
     * @param string $registrarDesc Optional description or deferred key from `Config/Registrar.php::AuthGroups()`
     *
     * @return array{name: string, title: string, description: string}
     */
    public static function resolvePermissionMeta(string $permName, string $registrarDesc = ''): array
    {
        $parts    = explode('.', $permName, 2);
        $category = $parts[0] ?? $permName;
        $action   = $parts[1] ?? '';

        $permNamesMap    = lang('UserMng.permission_names');
        $permEntry       = (is_array($permNamesMap) && is_array($permNamesMap[$permName] ?? null)) ? $permNamesMap[$permName] : null;
        $translatedTitle = is_string($permEntry['title'] ?? null) ? trim($permEntry['title']) : '';
        $translatedDesc  = is_string($permEntry['description'] ?? null) ? trim($permEntry['description']) : '';

        if ($translatedTitle !== '') {
            $title = $translatedTitle;
        } else {
            $categories = self::getPermissionCategoryMeta();
            $catLabel   = (string) ($categories[$category]['label'] ?? ucfirst($category));
            if (in_array($action, ['access', 'action', 'view'], true)) {
                $suffixKey = "ModuleMng.manager.perm_suffix_{$action}";
                $suffix    = lang($suffixKey);
                $title     = $catLabel . ' — ' . ($suffix !== $suffixKey ? $suffix : ucfirst($action));
            } else {
                $title = $permName;
            }
        }

        $resolvedRegistrarDesc = self::translateRegistrarLabel($registrarDesc);
        if (self::isDeferredRegistrarKey($registrarDesc)) {
            $description = ($resolvedRegistrarDesc !== '' && $resolvedRegistrarDesc !== trim($registrarDesc))
                ? $resolvedRegistrarDesc
                : ($translatedDesc !== '' ? $translatedDesc : $resolvedRegistrarDesc);
        } else {
            $description = ($translatedDesc !== '')
                ? $translatedDesc
                : (($resolvedRegistrarDesc !== '') ? $resolvedRegistrarDesc : $permName);
        }

        return [
            'name'        => $permName,
            'title'       => $title,
            'description' => $description,
        ];
    }

    /**
     * Returns paginated users directly assigned (`shield_auth_permissions_users`) to a specific RBAC permission.
     *
     * @param string $permission Target permission key
     * @param string $search     Search filter (applied when at least 3 chars)
     * @param int    $page       1-based page index
     * @param int    $perPage    Items per page (clamped 1..10)
     *
     * @return array{permission: string, overallTotal: int, total: int, page: int, perPage: int, totalPages: int, users: list<array<string, mixed>>}
     */
    public static function getPermissionDirectUsersPaginated(
        string $permission,
        string $search = '',
        int $page = 1,
        int $perPage = 10
    ): array {
        $permission  = trim($permission);
        $search      = trim($search);
        $perPage     = min(max($perPage, 1), 10);
        $page        = max(1, $page);
        $emptyResult = [
            'permission' => $permission, 'overallTotal' => 0, 'total' => 0,
            'page' => 1, 'perPage' => $perPage, 'totalPages' => 1, 'users' => [],
        ];

        if ($permission === '') {
            return $emptyResult;
        }

        try {
            $db             = Database::connect();
            $shieldTables   = config('Auth')->tables;
            $permsUsersTbl  = $shieldTables['permissions_users'] ?? 'shield_auth_permissions_users';
            $groupsUsersTbl = $shieldTables['groups_users'] ?? 'shield_auth_groups_users';
            $usersTbl       = $shieldTables['users'] ?? 'shield_users';

            if (! $db->tableExists($permsUsersTbl) || ! $db->tableExists($usersTbl)) {
                return $emptyResult;
            }

            $hasProfiles = $db->tableExists('profiles');
            $hasGroups   = $db->tableExists($groupsUsersTbl);

            // 1. Overall total users assigned this permission directly
            $overallTotal = (int) $db->table($permsUsersTbl . ' pu')
                ->join($usersTbl . ' u', 'u.id = pu.user_id', 'inner')
                ->where('pu.permission', $permission)
                ->where('u.deleted_at IS NULL')
                ->countAllResults();

            if ($overallTotal === 0) {
                return $emptyResult;
            }

            // 2. Filtered query (apply search only if at least 3 characters)
            $applySearch = mb_strlen($search, 'UTF-8') >= 3;

            $countBuilder = $db->table($permsUsersTbl . ' pu')
                ->join($usersTbl . ' u', 'u.id = pu.user_id', 'inner')
                ->where('pu.permission', $permission)
                ->where('u.deleted_at IS NULL');

            if ($hasProfiles) {
                $countBuilder->join('profiles p', 'p.user_id = pu.user_id', 'left');
            }

            if ($applySearch) {
                $countBuilder->groupStart()->like('u.username', $search);
                if ($hasProfiles) {
                    $countBuilder->orLike('p.full_name', $search)
                        ->orLike('p.first_name', $search)
                        ->orLike('p.last_name', $search);
                }
                $countBuilder->groupEnd();
            }

            $total      = (int) $countBuilder->countAllResults();
            $totalPages = max(1, (int) ceil($total / $perPage));
            if ($page > $totalPages) {
                $page = $totalPages;
            }
            $offset = ($page - 1) * $perPage;

            $dataBuilder = $db->table($permsUsersTbl . ' pu')
                ->select('pu.user_id, u.username')
                ->join($usersTbl . ' u', 'u.id = pu.user_id', 'inner')
                ->where('pu.permission', $permission)
                ->where('u.deleted_at IS NULL');

            if ($hasProfiles) {
                $dataBuilder->select('p.full_name, p.first_name, p.last_name')
                    ->join('profiles p', 'p.user_id = pu.user_id', 'left');
            }

            if ($applySearch) {
                $dataBuilder->groupStart()->like('u.username', $search);
                if ($hasProfiles) {
                    $dataBuilder->orLike('p.full_name', $search)
                        ->orLike('p.first_name', $search)
                        ->orLike('p.last_name', $search);
                }
                $dataBuilder->groupEnd();
            }

            $rows = $dataBuilder->orderBy('u.username', 'ASC')->limit($perPage, $offset)->get()->getResultArray();

            $userIds = [];
            foreach ($rows as $r) {
                $uid = (int) ($r['user_id'] ?? 0);
                if ($uid > 0) {
                    $userIds[] = $uid;
                }
            }

            $groupsByUser = [];
            if ($hasGroups && ! empty($userIds)) {
                $gRows = $db->table($groupsUsersTbl)
                    ->select('user_id, group')
                    ->whereIn('user_id', array_values(array_unique($userIds)))
                    ->get()
                    ->getResultArray();
                foreach ($gRows as $gRow) {
                    $gUid  = (int) ($gRow['user_id'] ?? 0);
                    $gName = (string) ($gRow['group'] ?? '');
                    if ($gUid > 0 && $gName !== '') {
                        $groupsByUser[$gUid][] = $gName;
                    }
                }
            }

            $actor           = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
            $actorIsSuper    = $actor instanceof User && $actor->inGroup('superadmin');
            $actorCanUserMng = $actor instanceof User && $actor->can('usermng.access');
            $actorCanRevoke  = $actor instanceof User && $actor->can('modulemng.action') && $actor->can($permission);

            $users = [];
            foreach ($rows as $r) {
                $uid = (int) ($r['user_id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                $uName    = (string) ($r['username'] ?? ('user#' . $uid));
                $fullName = trim((string) ($r['full_name'] ?? ''))
                    ?: trim(((string) ($r['first_name'] ?? '')) . ' ' . ((string) ($r['last_name'] ?? '')))
                    ?: $uName;
                $userGroups      = array_values(array_unique($groupsByUser[$uid] ?? []));
                $targetIsSuper   = in_array('superadmin', $userGroups, true);
                $canManageTarget = ! $targetIsSuper || $actorIsSuper;

                $users[] = [
                    'userId'    => $uid,
                    'username'  => $uName,
                    'fullName'  => $fullName,
                    'groups'    => $userGroups,
                    'canRevoke' => $actorCanRevoke && $canManageTarget,
                    'editUrl'   => ($actorCanUserMng && $canManageTarget) ? site_url('usermng/edit/' . $uid . '?tab=permissions') : '',
                ];
            }

            return [
                'permission'   => $permission,
                'overallTotal' => $overallTotal,
                'total'        => $total,
                'page'         => $page,
                'perPage'      => $perPage,
                'totalPages'   => $totalPages,
                'users'        => $users,
            ];
        } catch (\Throwable $e) {
            return $emptyResult;
        }
    }

    /**
     * Revokes a directly assigned permission (`shield_auth_permissions_users`) from a user via Shield API.
     *
     * @param string $permission Permission key to revoke
     * @param int    $userId     Target Shield user ID
     *
     * @return array{success: bool, forbidden?: bool, message: string, remainingCount?: int}
     */
    public static function revokeDirectPermissionFromUser(string $permission, int $userId): array
    {
        $permission = trim($permission);
        if ($permission === '' || $userId <= 0) {
            return ['success' => false, 'message' => lang('ModuleMng.invalid_perm_or_user')];
        }

        $actor = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        if (! ($actor instanceof User) || ! $actor->can('modulemng.action') || ! $actor->can($permission)) {
            return ['success' => false, 'forbidden' => true, 'message' => lang('ModuleMng.unauthorized')];
        }

        try {
            $targetUser = model(UserModel::class)->findById($userId);
            if ($targetUser === null) {
                return ['success' => false, 'message' => lang('ModuleMng.invalid_perm_or_user')];
            }
            if ($targetUser->inGroup('superadmin') && ! $actor->inGroup('superadmin')) {
                return ['success' => false, 'forbidden' => true, 'message' => lang('ModuleMng.unauthorized')];
            }

            if ((int) $actor->id === (int) $targetUser->id && $permission === 'modulemng.action') {
                $matrix = (array) ((function_exists('setting') ? setting('AuthGroups.matrix') : null) ?? config('AuthGroups')->matrix ?? []);
                $keptByGroup = false;
                foreach ($actor->getGroups() as $grp) {
                    $gPerms = array_map('strval', (array) ($matrix[$grp] ?? []));
                    if (\CodeIgniter\Shield\Authorization\PermissionMatcher::matches($permission, $gPerms)) {
                        $keptByGroup = true;
                        break;
                    }
                }
                if (! $keptByGroup) {
                    return ['success' => false, 'forbidden' => true, 'message' => lang('ModuleMng.self_revoke_lockout_err')];
                }
            }

            $targetUser->removePermission($permission);
            if (method_exists($targetUser, 'revokeAllAccessTokens')) {
                try {
                    $targetUser->revokeAllAccessTokens();
                } catch (\Throwable $tokenErr) {
                    log_message('warning', '[ModulePermissionMetaLibrary] Access token revocation skipped for user #{uid}: {msg}', [
                        'uid' => $userId,
                        'msg' => $tokenErr->getMessage(),
                    ]);
                }
            }

            $db            = Database::connect();
            $shieldTables  = config('Auth')->tables;
            $permsUsersTbl = $shieldTables['permissions_users'] ?? 'shield_auth_permissions_users';
            $usersTbl      = $shieldTables['users'] ?? 'shield_users';
            $remaining     = 0;
            if ($db->tableExists($permsUsersTbl) && $db->tableExists($usersTbl)) {
                $remaining = (int) $db->table($permsUsersTbl . ' pu')
                    ->join($usersTbl . ' u', 'u.id = pu.user_id', 'inner')
                    ->where('pu.permission', $permission)
                    ->where('u.deleted_at IS NULL')
                    ->countAllResults();
            }

            ModuleManager::clearCache();

            return ['success' => true, 'message' => lang('ModuleMng.perm_revoked_msg'), 'remainingCount' => $remaining];
        } catch (\Throwable $e) {
            log_message('error', '[ModulePermissionMetaLibrary] revokeDirectPermissionFromUser failed: {msg}', ['msg' => $e->getMessage()]);

            return ['success' => false, 'message' => rtrim((string) lang('ModuleMng.perm_revoke_err', ['']), ': ')];
        }
    }
}
