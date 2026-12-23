<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Module User, Profile & UserMenu Dynamic Tabs Library for ModuleManager.
 *
 * Handles:
 * - Dynamic Profile & UserMng tab data hydration (`getProfileTabsForUser`)
 * - Profile & UserMng tab persistence and audit trail recording (`saveProfileTabForUser`)
 * - Lazy-loading and unread-badge resolution for top-right UserMenu tabs (`loadModuleUserMenuTabs`, `getUserMenuTabs`)
 */
final class ModuleUserTabsLibrary
{
    /**
     * Resolve the official Shield permission keys required to view (`$mode = 'access'`)
     * or save (`$mode = 'action'`) a module-contributed tab.
     *
     * @param array<string, mixed> $mod
     * @param array<string, mixed> $tabDef
     * @param string               $mode
     *
     * @return list<string>
     */
    public static function resolveModuleTabPermissions(array $mod, array $tabDef, string $mode = 'access'): array
    {
        if ($mode === 'action' && ! empty($tabDef['savePermission'])) {
            return array_values(array_filter(array_map('strval', (array) $tabDef['savePermission'])));
        }

        if (! empty($tabDef['permission'])) {
            return array_values(array_filter(array_map('strval', (array) $tabDef['permission'])));
        }

        $rawPerms = array_keys((array) ($mod['auth']['permissions'] ?? []));
        $suffix   = $mode === 'action' ? '.action' : '.access';
        $matched  = [];

        foreach ($rawPerms as $pKey) {
            $pStr = (string) $pKey;
            if (str_ends_with($pStr, $suffix)) {
                $matched[] = $pStr;
            }
        }

        if ($matched === [] && $rawPerms !== []) {
            foreach ($rawPerms as $pKey) {
                $pStr = (string) $pKey;
                if (str_ends_with($pStr, '.access') || str_ends_with($pStr, '.view')) {
                    $matched[] = $pStr;
                }
            }
        }

        if ($matched === []) {
            $modKey = strtolower((string) ($mod['key'] ?? ''));
            if ($modKey !== '') {
                $matched[] = $modKey . $suffix;
            }
        }

        return array_values(array_unique($matched));
    }

    /**
     * Verify whether the given Shield User has permission for a module's contributed tab.
     *
     * @param \CodeIgniter\Shield\Entities\User|null $user
     * @param array<string, mixed>                   $mod
     * @param array<string, mixed>                   $tabDef
     * @param string                                 $mode
     *
     * @return bool
     */
    public static function checkUserModuleTabPermission(
        ?\CodeIgniter\Shield\Entities\User $user,
        array $mod,
        array $tabDef,
        string $mode = 'access'
    ): bool {
        if ($user === null) {
            return false;
        }

        try {
            $perms = self::resolveModuleTabPermissions($mod, $tabDef, $mode);
            if (in_array('*', $perms, true)) {
                return true;
            }

            foreach ($perms as $perm) {
                if ($perm !== '' && $user->can($perm)) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Gather all dynamic User/Profile tabs declared by enabled modules for a given scope ('profile' | 'usermng'),
     * enriched with resolved select options and the target user's current database values.
     *
     * @param int    $userId
     * @param string $scope
     *
     * @return list<array<string, mixed>>
     */
    public static function getProfileTabsForUser(int $userId, string $scope = 'profile'): array
    {
        $tabs               = [];
        $modules            = ModuleManager::getAllDiscoveredModules();
        $db                 = \Config\Database::connect();
        $req                = function_exists('service') ? service('request') : null;
        $rawTab             = ($req !== null && method_exists($req, 'getGet')) ? $req->getGet('tab') : null;
        $requestedTab       = is_string($rawTab) ? trim($rawTab) : '';
        $actor              = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        $targetUser         = ModuleAddTabsLibrary::resolveShieldUserById($userId);
        $canPreviewDisabled = ($actor instanceof \CodeIgniter\Shield\Entities\User) && $actor->can('modulemng.access');

        foreach ($modules as $modKey => $mod) {
            if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
                && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost((string) $modKey)
            ) {
                continue;
            }
            $hasTabForScope = $scope === 'usermng'
                ? (! empty($mod['hasUsermngTab']) || ! empty($mod['hasProfileTab']))
                : ! empty($mod['hasProfileTab']);
            if (! $hasTabForScope) {
                continue;
            }

            $featureFlagKey = $scope === 'usermng' ? 'usermngActive' : 'profileActive';
            $isScopeActive  = ! empty($mod['enabled']) && ! empty($mod['features'][$featureFlagKey]);
            if (! $isScopeActive && (! $canPreviewDisabled || $requestedTab === '')) {
                continue;
            }

            $profileTabs = $scope === 'usermng'
                ? ModuleAddTabsLibrary::loadModuleUserMngTabs($mod)
                : ModuleAddTabsLibrary::loadModuleProfileTabs($mod);
            if ($profileTabs === []) {
                continue;
            }

            foreach ($profileTabs as $tabDef) {
                $tabKey = (string) ($tabDef['key'] ?? '');
                if (! $isScopeActive && $requestedTab !== $tabKey) {
                    continue;
                }

                $scopes = (array) ($tabDef['scopes'] ?? ['profile', 'usermng']);
                if (! in_array($scope, $scopes, true)) {
                    continue;
                }

                // Target user RBAC check (Option A — Full Isolation):
                // Only render tabs for modules that the target user is permitted to access.
                if (! ModuleAddTabsLibrary::checkUserModuleTabPermission($targetUser, $mod, $tabDef, 'access')) {
                    continue;
                }

                // Acting admin RBAC check in UserMng scope:
                // Ensure the acting admin also has access to this module.
                if ($scope === 'usermng'
                    && $actor instanceof \CodeIgniter\Shield\Entities\User
                    && ! ModuleAddTabsLibrary::checkUserModuleTabPermission($actor, $mod, $tabDef, 'access')) {
                    continue;
                }

                // 1. Sub-View / Handler Architecture (Preferred)
                $handlerClass = (string) ($tabDef['handler'] ?? '');
                if ($handlerClass !== '' && class_exists($handlerClass) && method_exists($handlerClass, 'getData')) {
                    try {
                        $tabData = (array) $handlerClass::getData($userId, $scope);
                    } catch (\Throwable $e) {
                        log_message('error', '[ModuleUserTabsLibrary] Handler getData failed ({handler}): {msg}', [
                            'handler' => $handlerClass,
                            'msg'     => $e->getMessage(),
                        ]);
                        continue;
                    }
                    $valuesMap        = (array) ($tabData['values'] ?? []);
                    $headerBadgeField = (string) ($tabDef['headerBadgeField'] ?? '');
                    $headerBadgeValue = (string) ($tabData['headerBadge'] ?? ($headerBadgeField !== '' ? ($valuesMap[$headerBadgeField] ?? '') : ''));
                    $tabKeyItem       = (string) $tabDef['key'];
                    $tabView          = (string) ($tabDef['view'] ?? '');
                    $vueComp          = (string) ($tabDef['vueComponent'] ?? '');
                    $fallbackHtml     = '';

                    if ($tabView !== '' && ($vueComp === '' || ! ModuleDiscoveryLibrary::isVueComponentBuilt($vueComp))) {
                        try {
                            $fallbackHtml = view($tabView, [
                                'mTab'         => ['key' => $tabKeyItem, 'moduleKey' => $modKey, 'data' => $tabData],
                                'tabData'      => $tabData,
                                'user'         => $targetUser,
                                'targetUserId' => $userId,
                                'scope'        => $scope,
                            ], ['saveData' => false]);
                        } catch (\Throwable $e) {
                            $fallbackHtml = '';
                        }
                    }

                    $tabs[] = [
                        'key' => $tabKeyItem, 'moduleKey' => $modKey,
                        'moduleTitle' => (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($modKey)),
                        'title' => (string) ($tabDef['title'] ?? $tabKeyItem), 'subtitle' => (string) ($tabDef['subtitle'] ?? ''),
                        'icon' => (string) ($tabDef['icon'] ?? 'pi pi-box'), 'badge' => (string) ($tabDef['badge'] ?? ''),
                        'headerBadgeField' => $headerBadgeField, 'headerBadge' => $headerBadgeValue,
                        'color' => (string) ($mod['color'] ?? 'brand'), 'view' => $tabView,
                        'vueComponent' => $vueComp,
                        'data' => $tabData, 'values' => $valuesMap, 'fields' => [], 'fallbackHtml' => $fallbackHtml,
                    ];
                    continue;
                }

                $table      = (string) ($tabDef['table'] ?? '');
                $userColumn = (string) ($tabDef['userColumn'] ?? 'user_id');
                $rowValues  = [];

                if ($userId > 0 && $table !== '' && $db->tableExists($table)) {
                    try {
                        $row = $db->table($table)->where($userColumn, $userId)->get()->getRowArray();
                        if (is_array($row)) {
                            $rowValues = $row;
                        }
                    } catch (\Throwable $e) {
                        $rowValues = [];
                    }
                }

                $resolvedFields = [];
                foreach ((array) ($tabDef['fields'] ?? []) as $field) {
                    $fName   = (string) ($field['name'] ?? '');
                    $fType   = (string) ($field['type'] ?? 'text');
                    $options = [];

                    if ($fType === 'select_table' && ! empty($field['optionsTable'])) {
                        $optTable = (string) $field['optionsTable'];
                        $valCol   = (string) ($field['valueColumn'] ?? 'id');
                        $lblCol   = (string) ($field['labelColumn'] ?? 'name');
                        if ($db->tableExists($optTable)) {
                            try {
                                $rows = $db->table($optTable)->select("{$valCol}, {$lblCol}")->orderBy($lblCol, 'ASC')->limit(500)->get()->getResultArray();
                                foreach ($rows as $r) {
                                    $options[] = ['value' => (string) ($r[$valCol] ?? ''), 'label' => (string) ($r[$lblCol] ?? '')];
                                }
                            } catch (\Throwable $e) {
                                $options = [];
                            }
                        }
                    }

                    $placeholder = (string) ($field['placeholder'] ?? '');
                    if ($fType === 'select_table' && $placeholder !== '') {
                        array_unshift($options, ['value' => '', 'label' => $placeholder]);
                    }

                    $resolvedFields[] = [
                        'name' => $fName, 'label' => (string) ($field['label'] ?? $fName),
                        'type' => $fType === 'select_table' ? 'select' : $fType, 'placeholder' => $placeholder,
                        'readonly' => (bool) ($field['readonly'] ?? false), 'colSpan' => (int) ($field['colSpan'] ?? 1),
                        'options' => $options, 'value' => (string) ($rowValues[$fName] ?? ''),
                    ];
                }

                $valuesMap = [];
                foreach ($resolvedFields as $rf) {
                    $valuesMap[$rf['name']] = $rf['value'];
                }

                $headerBadgeField = (string) ($tabDef['headerBadgeField'] ?? '');
                $headerBadgeValue = ($headerBadgeField !== '' && ! empty($valuesMap[$headerBadgeField])) ? (string) $valuesMap[$headerBadgeField] : '';

                $tabs[] = [
                    'key' => (string) $tabDef['key'], 'moduleKey' => $modKey,
                    'moduleTitle' => (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($modKey)),
                    'title' => (string) ($tabDef['title'] ?? $tabDef['key']), 'subtitle' => (string) ($tabDef['subtitle'] ?? ''),
                    'icon' => (string) ($tabDef['icon'] ?? 'pi pi-box'), 'badge' => (string) ($tabDef['badge'] ?? ucfirst($modKey)),
                    'headerBadgeField' => $headerBadgeField, 'headerBadge' => $headerBadgeValue,
                    'color' => (string) ($mod['color'] ?? 'brand'), 'fields' => $resolvedFields, 'values' => $valuesMap,
                ];
            }
        }

        return $tabs;
    }

    /**
     * Persist form values for a specific module profile/usermng tab
     * into that module's dedicated database table and sync any legacy columns in `profiles`.
     *
     * @param string               $tabKey
     * @param int                  $userId
     * @param array<string, mixed> $inputData
     * @param string               $scope
     *
     * @return array{success: bool, message: string, values?: array<string, string>}
     */
    public static function saveProfileTabForUser(string $tabKey, int $userId, array $inputData, string $scope = 'profile'): array
    {
        if ($userId <= 0) {
            return ['success' => false, 'message' => lang('ModuleMng.invalid_user_id')];
        }

        $modules  = ModuleManager::getInstalledModules();
        $foundTab = null;
        $foundMod = null;

        foreach ($modules as $modKey => $mod) {
            if (empty($mod['hasProfileTab']) && empty($mod['hasUsermngTab'])) {
                continue;
            }
            $candidateTabs = $scope === 'usermng'
                ? array_merge(ModuleAddTabsLibrary::loadModuleUserMngTabs($mod), ModuleAddTabsLibrary::loadModuleProfileTabs($mod))
                : array_merge(ModuleAddTabsLibrary::loadModuleProfileTabs($mod), ModuleAddTabsLibrary::loadModuleUserMngTabs($mod));
            foreach ($candidateTabs as $tabDef) {
                $scopes = (array) ($tabDef['scopes'] ?? ['profile', 'usermng']);
                if (! in_array($scope, $scopes, true)) {
                    continue;
                }
                if (($tabDef['key'] ?? '') === $tabKey) {
                    $foundTab = $tabDef;
                    $foundMod = $mod;
                    break 2;
                }
            }
        }

        if (! $foundTab || ! $foundMod) {
            return ['success' => false, 'message' => lang('ModuleMng.profile_tab_missing')];
        }

        $foundModKey = strtolower((string) ($foundMod['key'] ?? ''));
        if ($foundModKey !== ''
            && class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
            && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost($foundModKey)
        ) {
            return ['success' => false, 'forbidden' => true, 'message' => lang('RoleMng.no_permission')];
        }

        $actor = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        if (! ($actor instanceof \CodeIgniter\Shield\Entities\User)) {
            return ['success' => false, 'forbidden' => true, 'message' => lang('RoleMng.no_permission')];
        }

        $targetUser = ModuleAddTabsLibrary::resolveShieldUserById($userId);

        if ($targetUser !== null && $targetUser->inGroup('superadmin') && ! $actor->inGroup('superadmin')) {
            return ['success' => false, 'forbidden' => true, 'message' => lang('UserMng.edit_denied')];
        }

        if (! ModuleAddTabsLibrary::checkUserModuleTabPermission($targetUser, $foundMod, $foundTab, 'access')) {
            return ['success' => false, 'forbidden' => true, 'message' => lang('RoleMng.no_permission')];
        }

        if ($scope === 'usermng') {
            $canAdminSave = $actor->can('usermng.action') && ModuleAddTabsLibrary::checkUserModuleTabPermission($actor, $foundMod, $foundTab, 'access');
            if (! $canAdminSave) {
                return ['success' => false, 'forbidden' => true, 'message' => lang('ModuleMng.unauthorized')];
            }
        } else {
            $isOwnProfile    = ((int) $actor->id === $userId) && $actor->can('profile.action');
            $isAdminOverride = $actor->can('usermng.action') && ModuleAddTabsLibrary::checkUserModuleTabPermission($actor, $foundMod, $foundTab, 'access');
            if (! $isOwnProfile && ! $isAdminOverride) {
                return ['success' => false, 'forbidden' => true, 'message' => lang('ModuleMng.unauthorized')];
            }
        }

        $inputData = \Modules\ModuleMng\Validation\ModuleMngValidation::normalizeInput($inputData);

        // 1. Sub-View / Handler Architecture (Preferred)
        $handlerClass = (string) ($foundTab['handler'] ?? '');
        if ($handlerClass !== '' && class_exists($handlerClass) && method_exists($handlerClass, 'saveData')) {
            return (array) $handlerClass::saveData($userId, $inputData, $scope);
        }

        $table      = (string) ($foundTab['table'] ?? '');
        $userColumn = (string) ($foundTab['userColumn'] ?? 'user_id');
        $db         = \Config\Database::connect();

        if ($table === '' || ! $db->tableExists($table)) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.table_missing', [$table])];
        }

        $tabRules = \Modules\ModuleMng\Validation\ModuleMngValidation::buildSettingsTabRules($foundTab);
        if ($tabRules !== []) {
            $normalizedInput = [];
            foreach ($inputData as $k => $v) {
                $normalizedInput[(string) $k] = is_scalar($v) ? trim((string) $v) : '';
            }
            $validation = service('validation');
            $validation->reset();
            $validation->setRules($tabRules);
            if (! $validation->run($normalizedInput)) {
                return [
                    'success' => false,
                    'message' => implode(' ', $validation->getErrors()),
                ];
            }
        }

        $saveRow    = [];
        $legacySync = [];

        foreach ((array) ($foundTab['fields'] ?? []) as $field) {
            $fName = (string) ($field['name'] ?? '');
            if ($fName === '' || ! empty($field['readonly'])) {
                continue;
            }

            if (array_key_exists($fName, $inputData)) {
                $val             = is_scalar($inputData[$fName]) ? trim((string) $inputData[$fName]) : '';
                $saveRow[$fName] = ($val === '') ? null : $val;

                if (! empty($field['syncLegacyColumn'])) {
                    $legacySync[(string) $field['syncLegacyColumn']] = $saveRow[$fName];
                }
            }
        }

        try {
            $db->transBegin();
            $existing = $db->table($table)->where($userColumn, $userId)->get()->getRowArray();

            if ($existing) {
                if (! empty($saveRow)) {
                    $saveRow['updated_at'] = date('Y-m-d H:i:s');
                    $db->table($table)->where($userColumn, $userId)->update($saveRow);
                }
            } else {
                $saveRow[$userColumn]  = $userId;
                $saveRow['created_at'] = date('Y-m-d H:i:s');
                $saveRow['updated_at'] = date('Y-m-d H:i:s');

                $db->table($table)->insert($saveRow);
            }

            // Sync legacy columns on `profiles` table if applicable
            if (! empty($legacySync) && $db->tableExists('profiles')) {
                $db->table('profiles')->where('user_id', $userId)->update($legacySync);
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return ['success' => false, 'message' => rtrim((string) lang('ModuleMng.profile_save_err'), ': ')];
            }
            $db->transCommit();

            // Record in HMAC-protected Audit Trail if SystemActivityLogModel is available (zero cross-module dependency)
            if (class_exists(\Modules\ModuleMng\Models\SystemActivityLogModel::class)) {
                \Modules\ModuleMng\Models\SystemActivityLogModel::recordModuleActivity(
                    (string) ($foundMod['key'] ?? $tabKey),
                    'update',
                    $userId,
                    [
                        'name' => ($foundTab['title'] ?? $tabKey) . ' (User #' . $userId . ')',
                        'new'  => $saveRow,
                    ]
                );
            }

            $updatedRow = $db->table($table)->where($userColumn, $userId)->get()->getRowArray() ?: [];
            $valuesOut  = [];
            foreach ((array) ($foundTab['fields'] ?? []) as $f) {
                $fn = (string) ($f['name'] ?? '');
                if ($fn !== '') {
                    $valuesOut[$fn] = (string) ($updatedRow[$fn] ?? '');
                }
            }

            return ['success' => true, 'message' => ($foundTab['title'] ?? lang('ModuleMng.module_default_label')) . lang('ModuleMng.profile_saved_sfx'), 'values' => $valuesOut];
        } catch (\Throwable $e) {
            if ($db->connID) {
                $db->transRollback();
            }
            log_message('error', '[ModuleUserTabsLibrary] saveProfileTabForUser failed: {msg}', ['msg' => $e->getMessage()]);

            return ['success' => false, 'message' => rtrim((string) lang('ModuleMng.profile_save_err'), ': ')];
        }
    }

    /**
     * Load user-menu tab definitions declared in `Config/Module.php` (`usermenuTabs`).
     *
     * @param array<string, mixed> $mod
     *
     * @return list<array<string, mixed>>
     */
    public static function loadModuleUserMenuTabs(array $mod): array
    {
        return ! empty($mod['usermenuTabs']) && is_array($mod['usermenuTabs'])
            ? array_values($mod['usermenuTabs'])
            : [];
    }

    /**
     * Gather all active top-right `UserMenu` notification tabs (`AddTabs/UserMenuTab/`) for the current user.
     * Returns all permitted tabs enriched with their current `unreadCount` and preview items.
     *
     * @param int|null $userId
     *
     * @return list<array<string, mixed>>
     */
    public static function getUserMenuTabs(?int $userId = null): array
    {
        $resolvedUserId = $userId ?? (int) (function_exists('auth') && auth()->loggedIn() ? (auth()->id() ?? 0) : 0);
        if ($resolvedUserId <= 0) {
            return [];
        }

        $tabs       = [];
        $modules    = ModuleManager::getInstalledModules();
        $targetUser = ModuleAddTabsLibrary::resolveShieldUserById($resolvedUserId);

        foreach ($modules as $modKey => $mod) {
            if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
                && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost((string) $modKey)
            ) {
                continue;
            }
            if (empty($mod['hasUsermenuTab']) || empty($mod['features']['usermenuActive'])) {
                continue;
            }

            $userMenuTabs = self::loadModuleUserMenuTabs($mod);
            foreach ($userMenuTabs as $tabDef) {
                if (! ModuleAddTabsLibrary::checkUserModuleTabPermission($targetUser, $mod, $tabDef, 'access')) {
                    continue;
                }

                $handlerClass = (string) ($tabDef['handler'] ?? '');
                if ($handlerClass === '' || ! class_exists($handlerClass) || ! method_exists($handlerClass, 'getData')) {
                    continue;
                }

                try {
                    $tabData = (array) $handlerClass::getData($resolvedUserId);
                } catch (\Throwable $e) {
                    $tabData = [];
                }

                $unreadCount = (int) ($tabData['unreadCount'] ?? 0);

                $tabs[] = [
                    'key'          => (string) ($tabDef['key'] ?? $modKey),
                    'moduleKey'    => (string) $modKey,
                    'moduleTitle'  => (string) ($mod['title'] ?? $mod['name'] ?? ucfirst((string) $modKey)),
                    'title'        => (string) ($tabDef['title'] ?? ($mod['title'] ?? ucfirst((string) $modKey))),
                    'icon'         => ModuleManager::normalizeIconClass((string) ($tabDef['icon'] ?? ($mod['icon'] ?? 'pi pi-bell'))),
                    'color'        => (string) ($tabDef['color'] ?? ($mod['color'] ?? 'brand')),
                    'unreadCount'  => $unreadCount,
                    'items'        => array_values((array) ($tabData['items'] ?? [])),
                    'markAllUrl'   => (string) ($tabData['markAllUrl'] ?? ''),
                    'viewAllUrl'   => (string) ($tabData['viewAllUrl'] ?? ''),
                    'viewAllLabel' => (string) ($tabData['viewAllLabel'] ?? ''),
                    'view'         => (string) ($tabDef['view'] ?? ''),
                    'vueComponent' => (string) ($tabDef['vueComponent'] ?? ''),
                    'data'         => $tabData,
                ];
            }
        }

        return $tabs;
    }
}

