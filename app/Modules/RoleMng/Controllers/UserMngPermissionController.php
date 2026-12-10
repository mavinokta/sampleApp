<?php

declare(strict_types=1);

namespace Modules\RoleMng\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\RoleMng\Libraries\RoleAccessPolicyLibrary;
use Modules\RoleMng\Libraries\RoleMatrixService;
use Modules\RoleMng\Validation\RoleMngValidation;
use Modules\UserMng\Models\UserModel;
use Psr\Log\LoggerInterface;

/**
 * UserMngPermissionController (Role & Permission Matrix Management Controller)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURE LINKS:
 * - Static Definitions: `app/Config/AuthGroups.php` + `app/Modules/*\/Config/Module.php` (`ModuleManager`)
 * - Routes: `app/Modules/RoleMng/Config/Routes.php` (`/rolemng`, `/rolemng/api`, `/rolemng/csrf`, `/rolemng/save`, `/rolemng/permissions/(:num)`, `/rolemng/updateuserpermissions/(:num)`)
 * - Views: `app/Modules/RoleMng/Views/usermng/groups/index.php` and `Frontend/views/UserMngGroups.vue`
 *
 * CORE RESPONSIBILITIES:
 * 1. Lists static role groups and permission keys discovered from `Config\AuthGroups` and module manifests.
 * 2. Persists custom group-permission matrix mappings via official Shield `setting('AuthGroups.matrix')`.
 * 3. Assigns groups (`syncGroups`) and direct permissions (`syncPermissions`) to individual users.
 * 4. Records matrix and user permission updates in `activity_logs` via `SystemActivityLogModel`.
 * -----------------------------------------------------------------------------
 */
final class UserMngPermissionController extends BaseController
{
    /**
     * View root folder name.
     *
     * @var string
     */
    protected string $viewFolder = 'usermng';

    /**
     * Active sub-view folder name.
     *
     * @var string
     */
    protected string $subViewFolder = 'groups';

    /**
     * Shield user model instance.
     *
     * @var UserModel
     */
    protected UserModel $userModel;

    /**
     * Initializes the controller and model dependency via the official CodeIgniter 4 lifecycle hook.
     *
     * @param RequestInterface  $request  Current HTTP request instance
     * @param ResponseInterface $response Current HTTP response instance
     * @param LoggerInterface   $logger   PSR-3 logger instance
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->userModel             = new UserModel();
        $this->data['viewFolder']    = $this->viewFolder;
        $this->data['subViewFolder'] = $this->subViewFolder;
        $this->data['title']         = lang('RoleMng.title');
    }

    /**
     * Returns the current CSRF token information as JSON (`GET /rolemng/csrf`).
     *
     * @return ResponseInterface
     */
    public function csrfToken(): ResponseInterface
    {
        $this->response->noCache();

        return $this->response->setJSON([
            'success'    => true,
            'tokenName'  => csrf_token(),
            'headerName' => config('Security')->headerName ?? 'X-CSRF-TOKEN',
            'hash'       => csrf_hash(),
        ]);
    }

    /**
     * Redirects to the permissions tab on the user edit screen (`GET /rolemng/permissions/(:num)`).
     *
     * @param int|string $userId Target user ID
     * @return ResponseInterface|string
     */
    public function index(int|string $userId): ResponseInterface|string
    {
        $actor = auth()->user();
        if (! RoleAccessPolicyLibrary::canActorViewDetails($actor)) {
            return redirect()->back()->with('error', lang('RoleMng.no_access'));
        }

        $user = $this->userModel->findById((int) $userId);
        if (! $user) {
            return redirect()->to('usermng')->with('error', lang('RoleMng.user_not_found'));
        }

        if (! RoleAccessPolicyLibrary::canActorOpenUserEdit($actor, $user->inGroup('superadmin'))) {
            return redirect()->back()->with('error', lang('RoleMng.no_permission'));
        }

        return redirect()->to(site_url('usermng/edit/' . (int) $userId . '?tab=permissions'))
            ->with('active_tab', 'permissions');
    }

    /**
     * Updates an individual user's groups and direct permissions (`POST /rolemng/updateuserpermissions/(:num)`).
     *
     * @param int|string $userId Target user ID
     * @return ResponseInterface
     */
    public function updateUserPermissions(int|string $userId): ResponseInterface
    {
        $actor = auth()->user();
        if (! $actor?->can('rolemng.action')) {
            if (! $this->request->isAJAX()) {
                return redirect()->back()->with('error', lang('RoleMng.access_denied'));
            }

            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('RoleMng.access_denied')]);
        }

        $user = $this->userModel->findById((int) $userId);
        if (! $user) {
            if (! $this->request->isAJAX()) {
                return redirect()->back()->with('error', lang('RoleMng.user_not_found'));
            }

            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => lang('RoleMng.user_not_found')]);
        }

        $isSuperAdmin = $actor->inGroup('superadmin');
        if (! $this->userModel->canActorManageUser($actor, $user)) {
            if (! $this->request->isAJAX()) {
                return redirect()->back()->with('error', lang('RoleMng.no_permission'));
            }

            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('RoleMng.no_permission')]);
        }

        $authGroups    = config('AuthGroups');
        $allowedGroups = array_keys($authGroups->groups);
        if (! $isSuperAdmin) {
            $allowedGroups = array_values(array_filter(
                $allowedGroups,
                fn (string $gKey): bool => $this->userModel->canActorAssignGroup($actor, $gKey)
            ));
        }

        $postedGroups = $this->request->getPost('groups') ?? [];
        if (is_array($postedGroups)) {
            foreach ($postedGroups as $gKey) {
                if (is_string($gKey) && $gKey !== '' && ! in_array($gKey, $allowedGroups, true)) {
                    if (! $this->request->isAJAX()) {
                        return redirect()->back()->with('error', lang('RoleMng.no_permission'));
                    }

                    return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('RoleMng.no_permission')]);
                }
            }
        }

        try {
            $validPermKeys = array_keys($authGroups->permissions);
            $defaultGroup  = (string) ($authGroups->defaultGroup ?? 'user');

            $oldGroups = $user->getGroups();
            $oldPerms  = $user->getPermissions();

            $groups = RoleMngValidation::sanitizeStringArray($postedGroups, $allowedGroups);
            if (! $isSuperAdmin) {
                foreach ($oldGroups as $existingGroup) {
                    $existingKey = (string) $existingGroup;
                    if (! in_array($existingKey, $allowedGroups, true) && ! in_array($existingKey, $groups, true)) {
                        $groups[] = $existingKey;
                    }
                }
            }
            if ($groups === []) {
                $groups = [$defaultGroup];
            }

            $validPermissions = RoleMngValidation::sanitizeStringArray($this->request->getPost('permissions') ?? [], $validPermKeys);
            if (! $isSuperAdmin) {
                $allowedForActor = array_values(array_filter(
                    $validPermissions,
                    static fn (string $perm): bool => in_array($perm, $oldPerms, true) || $actor->can($perm)
                ));
                foreach ($oldPerms as $existingPerm) {
                    if (! $actor->can($existingPerm) && ! in_array($existingPerm, $allowedForActor, true)) {
                        $allowedForActor[] = $existingPerm;
                    }
                }
                $validPermissions = array_values(array_unique($allowedForActor));
            }

            $expandedMatrix = $this->buildExpandedGroupMatrix(new RoleMatrixService(), $authGroups);
            $selfErr        = RoleAccessPolicyLibrary::evaluateSelfDemotionGuard(
                $actor,
                $user,
                $groups,
                $validPermissions,
                $expandedMatrix
            );
            if ($selfErr !== null) {
                if (! $this->request->isAJAX()) {
                    return redirect()->back()->with('error', $selfErr);
                }

                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => $selfErr,
                ]);
            }

            $user->syncGroups(...$groups);

            if ($validPermissions !== []) {
                $user->syncPermissions(...$validPermissions);
            } else {
                $user->syncPermissions();
            }

            $newGroups = $user->getGroups();
            $newPerms  = $user->getPermissions();
            $changes   = [];

            if ($oldGroups !== $newGroups) {
                $changes['groups'] = [
                    'old' => implode(', ', $oldGroups),
                    'new' => implode(', ', $newGroups),
                ];
            }
            if ($oldPerms !== $newPerms) {
                $changes['permissions'] = [
                    'old' => implode(', ', $oldPerms),
                    'new' => implode(', ', $newPerms),
                ];
            }
            if ($changes !== []) {
                $this->logUserRoleActivity((int) $user->id, ['changes' => $changes]);
            }

            RoleAccessPolicyLibrary::clearAuthorizationCaches();

            if (! $this->request->isAJAX()) {
                return redirect()->to(site_url('usermng/edit/' . (int) $user->id . '?tab=permissions'))
                    ->with('active_tab', 'permissions')
                    ->with('success', lang('RoleMng.user_perms_updated'));
            }

            return $this->response->setJSON([
                'success'           => true,
                'message'           => lang('RoleMng.user_perms_updated'),
                'moduleProfileTabs' => ModuleManager::getProfileTabsForUser((int) $user->id, 'usermng'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'UserMngPermissionController::updateUserPermissions error: ' . $e->getMessage());
            $errMsg = rtrim(lang('RoleMng.user_perms_error'), ': ');

            if (! $this->request->isAJAX()) {
                return redirect()->back()->with('error', $errMsg);
            }

            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => $errMsg,
            ]);
        }
    }

    /**
     * Compiles expanded group permission arrays indexed by Shield group key.
     *
     * @param RoleMatrixService $matrixService    Role matrix service instance
     * @param object            $authGroupsConfig Merged `Config\AuthGroups` instance
     *
     * @return array<string, list<string>>
     */
    private function buildExpandedGroupMatrix(RoleMatrixService $matrixService, object $authGroupsConfig): array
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
     * Compiles groups, permissions, and current matrix mappings from `Config\AuthGroups` and `Config/Module.php`.
     *
     * @return array<string, mixed>
     */
    protected function buildGroupsMatrixPayload(): array
    {
        $matrixService    = new RoleMatrixService();
        $authGroupsConfig = config('AuthGroups');
        $actor            = auth()->user();
        $canViewDetails   = RoleAccessPolicyLibrary::canActorViewDetails($actor);

        // Fetch active user counts per group and distinct assigned active user count
        $userCounts          = $matrixService->getUserCountsByGroup();
        $uniqueAssignedUsers = $matrixService->getUniqueAssignedUserCount();

        // Group static permissions by category
        $allPermissionNames = array_keys($authGroupsConfig->permissions);
        sort($allPermissionNames);

        // Build static groups list enriched with hierarchy editability & mandatory locks
        $groups = [];
        foreach ($authGroupsConfig->groups as $gName => $gInfo) {
            $gKey            = (string) $gName;
            $titleKey        = "UserMng.groups.{$gKey}.title";
            $descKey         = "UserMng.groups.{$gKey}.description";
            $translatedTitle = lang($titleKey);
            $translatedDesc  = lang($descKey);
            $editPolicy      = RoleAccessPolicyLibrary::evaluateGroupMatrixEditPolicy($actor, $gKey, $this->userModel);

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
            $pDesc    = (string) ($authGroupsConfig->permissions[$pName] ?? '');
            $category = explode('.', (string) $pName)[0];
            if (! isset($permissionGroups[$category])) {
                $permissionGroups[$category] = [];
            }

            $permissionGroups[$category][] = ModuleManager::resolvePermissionMeta((string) $pName, $pDesc);
        }

        $groupMatrix       = $this->buildExpandedGroupMatrix($matrixService, $authGroupsConfig);
        $directPermissions = $canViewDetails
            ? $matrixService->getDirectPermissionAssignments($groupMatrix, (array) $authGroupsConfig->permissions, $actor, $this->userModel)
            : ['users' => [], 'summary' => ['user_count' => 0, 'assignment_count' => 0, 'redundant_count' => 0]];
        $auditHistory      = $canViewDetails ? $this->getRoleActivityHistory(20) : [];

        return [
            'groups'              => $groups,
            'permissionGroups'    => $permissionGroups,
            'groupMatrix'         => $groupMatrix,
            'categoryMeta'        => ModuleManager::getPermissionCategoryMeta(),
            'directPermissions'   => $directPermissions,
            'uniqueAssignedUsers' => $uniqueAssignedUsers,
            'canManageRoles'      => (bool) ($actor?->can('rolemng.action')),
            'canViewDetails'      => $canViewDetails,
            'isSuperAdmin'        => (bool) ($actor?->inGroup('superadmin')),
            'currentUserId'       => (int) (auth()->id() ?? 0),
            'auditHistory'        => $auditHistory,
        ];
    }

    /**
     * Renders the Group & Permission Matrix page (`GET /rolemng`).
     *
     * @return ResponseInterface|string
     */
    public function groupsList(): ResponseInterface|string
    {
        if (! auth()->user()?->can('rolemng.access')) {
            return redirect()->back()->with('error', lang('RoleMng.no_access'));
        }

        $this->response->noCache();
        $payload = $this->buildGroupsMatrixPayload();

        return $this->render('Modules\RoleMng\Views\usermng\groups\index', array_merge($payload, [
            'viewFolder'    => 'usermng',
            'subViewFolder' => 'groups',
        ]));
    }

    /**
     * SPA Stale-While-Revalidate JSON API endpoint (`GET /rolemng/api`).
     *
     * @return ResponseInterface
     */
    public function apiGroups(): ResponseInterface
    {
        if (! auth()->user()?->can('rolemng.access')) {
            return $this->response->noCache()->setStatusCode(403)->setJSON([
                'success' => false,
                'message' => lang('RoleMng.access_denied'),
            ]);
        }

        $this->response->noCache();
        $payload            = $this->buildGroupsMatrixPayload();
        $payload['success'] = true;

        return $this->response->setJSON($payload);
    }

    /**
     * Updates the permission matrix of the selected static role group (`POST /rolemng/save`).
     *
     * @return ResponseInterface
     */
    public function saveGroup(): ResponseInterface
    {
        $actor = auth()->user();
        if (! $actor?->can('rolemng.action')) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('RoleMng.access_denied')]);
            }

            return redirect()->back()->with('error', lang('RoleMng.access_denied'));
        }

        $isSuperAdmin  = $actor->inGroup('superadmin');
        $name          = RoleMngValidation::normalizeGroupKey((string) ($this->request->getPost('name') ?? ''));
        $authGroups    = config('AuthGroups');
        $allowedGroups = array_keys($authGroups->groups);

        if (! $this->validateData(['name' => $name], RoleMngValidation::saveGroupRules($allowedGroups))) {
            $errMsg = $this->validator->getError('name') ?: lang('RoleMng.group_not_found');
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => $errMsg]);
            }

            return redirect()->back()->with('error', $errMsg);
        }

        $editPolicy = RoleAccessPolicyLibrary::evaluateGroupMatrixEditPolicy($actor, $name, $this->userModel);
        if (! $editPolicy['allowed']) {
            $deniedMsg = $editPolicy['reason'] !== '' ? $editPolicy['reason'] : lang('RoleMng.no_permission');
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => $deniedMsg]);
            }

            return redirect()->back()->with('error', $deniedMsg);
        }

        $allowedPerms   = array_keys($authGroups->permissions);
        $sanitizedPerms = RoleMngValidation::sanitizeStringArray($this->request->getPost('permissions') ?? [], $allowedPerms);
        $mandatoryPerms = RoleAccessPolicyLibrary::resolveMandatoryPermissionsForGroup($name, $allowedPerms);
        $sanitizedPerms = array_values(array_unique(array_merge($sanitizedPerms, $mandatoryPerms)));

        $matrixService  = new RoleMatrixService();
        $expandedMatrix = $this->buildExpandedGroupMatrix($matrixService, $authGroups);
        $oldPerms       = $expandedMatrix[$name] ?? [];

        if (! $isSuperAdmin) {
            $filteredPerms = array_values(array_filter(
                $sanitizedPerms,
                static fn (string $perm): bool => in_array($perm, $oldPerms, true) || $actor->can($perm)
            ));
            foreach ($oldPerms as $existingPerm) {
                if (! $actor->can($existingPerm) && ! in_array($existingPerm, $filteredPerms, true)) {
                    $filteredPerms[] = $existingPerm;
                }
            }
            $sanitizedPerms = array_values(array_unique($filteredPerms));
        }

        sort($sanitizedPerms);
        sort($oldPerms);

        if (RoleAccessPolicyLibrary::wouldLockOutActorFromRoleMng($actor, $name, $sanitizedPerms, $expandedMatrix)) {
            $lockoutMsg = lang('RoleMng.cannot_self_lockout_rolemng');
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => $lockoutMsg]);
            }

            return redirect()->back()->with('error', $lockoutMsg);
        }

        $savedPerms = $matrixService->replaceGroupPermissions($name, $sanitizedPerms);
        if ($savedPerms === null) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => lang('RoleMng.group_save_error')]);
            }

            return redirect()->back()->with('error', lang('RoleMng.group_save_error'));
        }

        RoleAccessPolicyLibrary::clearAuthorizationCaches();

        if ($oldPerms !== $savedPerms) {
            $permSuffix = ' ' . mb_strtolower((string) lang('RoleMng.permission_sfx'), 'UTF-8');
            $this->logRoleActivity('update', 0, [
                'changes' => [
                    "{$name}.permissions" => RoleAccessPolicyLibrary::buildPermissionDiffSummary($oldPerms, $savedPerms, $permSuffix),
                ],
            ]);
        }

        if ($this->request->isAJAX()) {
            $payload = $this->buildGroupsMatrixPayload();

            return $this->response->setJSON([
                'success'           => true,
                'message'           => lang('RoleMng.group_saved_success'),
                'groups'            => $payload['groups'],
                'savedPermissions'  => $savedPerms,
                'directPermissions' => $payload['directPermissions'],
                'auditHistory'      => $payload['auditHistory'],
            ]);
        }

        return redirect()->to('rolemng')->with('success', lang('RoleMng.group_saved_success'));
    }

    /**
     * Returns active members belonging to the specified Shield group (`GET /rolemng/group-users/{group}`).
     *
     * @param string $groupName Raw Shield group key
     *
     * @return ResponseInterface
     */
    public function groupUsers(string $groupName): ResponseInterface
    {
        $actor = auth()->user();
        if (! RoleAccessPolicyLibrary::canActorViewDetails($actor)) {
            return $this->response->noCache()->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('RoleMng.access_denied')]);
        }

        $this->response->noCache();
        $cleanGroup = RoleMngValidation::normalizeGroupKey($groupName);
        $authGroups = config('AuthGroups');
        $groupInfo  = $authGroups->groups[$cleanGroup] ?? null;
        if ($cleanGroup === '' || ! is_array($groupInfo) || $actor === null) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => lang('RoleMng.group_not_found')]);
        }

        $titleKey        = "UserMng.groups.{$cleanGroup}.title";
        $translatedTitle = lang($titleKey);
        $matrixService   = new RoleMatrixService();
        $expandedMatrix  = $this->buildExpandedGroupMatrix($matrixService, $authGroups);
        $members         = $matrixService->buildEnrichedGroupMembers(
            $cleanGroup,
            $actor,
            (string) ($authGroups->defaultGroup ?? 'user'),
            $this->userModel,
            $expandedMatrix
        );

        return $this->response->setJSON([
            'success' => true,
            'group'   => ['name' => $cleanGroup, 'title' => ($translatedTitle !== $titleKey) ? $translatedTitle : ($groupInfo['title'] ?? ucfirst($cleanGroup))],
            'members' => $members,
        ]);
    }

    /**
     * Removes a user from the specified Shield group via official `$user->removeGroup()` (`POST /rolemng/remove-group-member`).
     *
     * @return ResponseInterface
     */
    public function removeGroupMember(): ResponseInterface
    {
        $actor = auth()->user();
        if (! $actor?->can('rolemng.action')) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('RoleMng.no_permission')]);
        }

        $authGroups = config('AuthGroups');
        $userId     = (int) ($this->request->getPost('user_id') ?? 0);
        $group      = RoleMngValidation::normalizeGroupKey((string) ($this->request->getPost('group') ?? ''));

        if (! $this->validateData(['user_id' => $userId, 'group' => $group], RoleMngValidation::removeGroupMemberRules(array_keys($authGroups->groups)))) {
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => lang('RoleMng.member_remove_error'),
                'errors'  => $this->validator->getErrors(),
            ]);
        }

        $user = $this->userModel->findById($userId);
        if (! $user) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => lang('RoleMng.user_not_found')]);
        }

        $service        = new RoleMatrixService();
        $expandedMatrix = $this->buildExpandedGroupMatrix($service, $authGroups);
        $defaultGroup   = (string) ($authGroups->defaultGroup ?? 'user');
        $result         = $service->removeUserFromGroup($actor, $user, $group, $defaultGroup, $this->userModel, $expandedMatrix);
        if (! $result['ok']) {
            return $this->response->setStatusCode($result['status'])->setJSON(['success' => false, 'message' => $result['message']]);
        }

        $this->logUserRoleActivity((int) $user->id, ['changes' => $result['changes'] ?? []]);
        RoleAccessPolicyLibrary::clearAuthorizationCaches();
        $payload = $this->buildGroupsMatrixPayload();

        return $this->response->setJSON([
            'success'             => true,
            'message'             => $result['message'],
            'members'             => $service->buildEnrichedGroupMembers($group, $actor, $defaultGroup, $this->userModel, $expandedMatrix),
            'groups'              => $payload['groups'],
            'uniqueAssignedUsers' => $payload['uniqueAssignedUsers'],
            'directPermissions'   => $payload['directPermissions'],
            'auditHistory'        => $payload['auditHistory'],
        ]);
    }

    /**
     * Revokes a direct user permission via official `$user->removePermission()` (`POST /rolemng/revoke-direct-permission`).
     *
     * @return ResponseInterface
     */
    public function revokeDirectPermission(): ResponseInterface
    {
        $actor = auth()->user();
        if (! $actor?->can('rolemng.action')) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('RoleMng.no_permission')]);
        }

        $userId     = (int) ($this->request->getPost('user_id') ?? 0);
        $permission = trim(strip_tags((string) ($this->request->getPost('permission') ?? '')));

        if (! $this->validateData(['user_id' => $userId, 'permission' => $permission], RoleMngValidation::revokeDirectPermissionRules())) {
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => lang('RoleMng.perm_revoke_error'),
                'errors'  => $this->validator->getErrors(),
            ]);
        }

        $user = $this->userModel->findById($userId);
        if (! $user) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => lang('RoleMng.user_not_found')]);
        }

        $service        = new RoleMatrixService();
        $expandedMatrix = $this->buildExpandedGroupMatrix($service, config('AuthGroups'));
        $result         = $service->revokeUserDirectPermission($actor, $user, $permission, $this->userModel, $expandedMatrix);
        if (! $result['ok']) {
            return $this->response->setStatusCode($result['status'])->setJSON(['success' => false, 'message' => $result['message']]);
        }

        $this->logUserRoleActivity((int) $user->id, ['changes' => $result['changes'] ?? []]);
        RoleAccessPolicyLibrary::clearAuthorizationCaches();
        $payload = $this->buildGroupsMatrixPayload();

        return $this->response->setJSON([
            'success'           => true,
            'message'           => $result['message'],
            'directPermissions' => $payload['directPermissions'],
            'auditHistory'      => $payload['auditHistory'],
        ]);
    }

    /**
     * Writes a role / permission management action to `activity_logs` via `SystemActivityLogModel`.
     *
     * @param string                    $action   Action type (`create`, `update`, `delete`)
     * @param int                       $recordId Record ID (or 0)
     * @param array<string, mixed>|null $details  `['changes' => [$field => ['old' => ..., 'new' => ...]]]`
     *
     * @return void
     */
    protected function logRoleActivity(string $action, int $recordId = 0, ?array $details = null): void
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return;
        }

        SystemActivityLogModel::recordModuleActivity('rolemng', $action, $recordId, $details);
    }

    /**
     * Logs a user-specific role / permission update under both the `shield_users` and `rolemng` modules.
     *
     * @param int                       $userId  Shield user ID
     * @param array<string, mixed>|null $details Change details
     *
     * @return void
     */
    protected function logUserRoleActivity(int $userId, ?array $details = null): void
    {
        if (! class_exists(SystemActivityLogModel::class) || $userId <= 0) {
            return;
        }

        SystemActivityLogModel::recordModuleActivity('shield_users', 'update', $userId, $details);
        SystemActivityLogModel::recordModuleActivity('rolemng', 'update', $userId, $details);
    }

    /**
     * Returns the audit trail of the role & permission matrix (`rolemng`), newest first.
     *
     * @param int $limit Maximum number of entries (1..100)
     *
     * @return list<array<string, mixed>>
     */
    private function getRoleActivityHistory(int $limit = 20): array
    {
        return (new RoleMatrixService())->getRoleActivityHistory($limit);
    }
}
