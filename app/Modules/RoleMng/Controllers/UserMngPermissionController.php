<?php

declare(strict_types=1);

namespace Modules\RoleMng\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Libraries\ModulePermissionMetaLibrary;
use Modules\RoleMng\Libraries\RoleAccessPolicyLibrary;
use Modules\RoleMng\Libraries\RoleMatrixPayloadLibrary;
use Modules\RoleMng\Libraries\RoleMatrixService;
use Modules\RoleMng\Validation\RoleMngValidation;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\ThemeMng\Controllers\WebBaseController;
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
 * 2. Persists custom group-permission matrix mappings via official Shield `setting('AuthGroups.matrix')` with 409 lock.
 * 3. Assigns groups (`syncGroups`) and direct permissions (`syncPermissions`) to individual users and revokes demoted PATs.
 * 4. Records matrix and user permission updates in `activity_logs` via `RoleMatrixPayloadLibrary`.
 * -----------------------------------------------------------------------------
 */
final class UserMngPermissionController extends WebBaseController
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
     *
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
     * Redirects back to a validated same-origin application URL (`CTL-02` CWE-601 hardening).
     *
     * @param string $fallbackPath Fallback internal path segment when no safe return URL exists
     *
     * @return RedirectResponse
     */
    private function safeRedirectBack(string $fallbackPath = 'rolemng'): RedirectResponse
    {
        $rawPrevUrl  = (string) previous_url();
        $rawPrevHost = (string) (parse_url($rawPrevUrl, PHP_URL_HOST) ?? '');
        $safeTarget  = RoleAccessPolicyLibrary::resolveSafeReturnUrl(
            $rawPrevHost !== '' ? $rawPrevUrl : '',
            site_url($fallbackPath)
        );

        return redirect()->to($safeTarget);
    }

    /**
     * Emits a unified `HTTP 403` JSON `FORBIDDEN` envelope or safe web redirect with flash error.
     *
     * @param string $message      Localized denial message
     * @param string $fallbackPath Fallback path segment for non-AJAX redirects
     * @param bool   $jsonOnly     Forces a JSON response even when `isAJAX()` is false
     *
     * @return ResponseInterface
     */
    private function respondForbidden(string $message, string $fallbackPath = 'rolemng', bool $jsonOnly = false): ResponseInterface
    {
        if ($jsonOnly || $this->wantsJsonResponse()) {
            return $this->csrfJsonResponse([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => $message,
            ], 403);
        }

        return $this->safeRedirectBack($fallbackPath)->with('error', $message);
    }

    /**
     * Enforces a fresh Sudo Mode confirmation (`SEC-05`, `[A6]`) before privilege mutations,
     * accepting an inline `sudo_password` and emitting HTTP 428 `SUDO_REQUIRED` for JSON clients.
     *
     * @param array<string, mixed> $input        Decoded JSON or POST payload
     * @param string               $fallbackPath Fallback path segment for non-AJAX redirects
     *
     * @return ResponseInterface|null Null when the mutation may proceed
     */
    private function requireSudo(array $input, string $fallbackPath): ?ResponseInterface
    {
        if (SudoModeLibrary::ensureConfirmedOrVerify(SudoModeLibrary::resolveInlinePassword($input))) {
            return null;
        }

        if ($this->wantsJsonResponse()) {
            return $this->csrfJsonResponse(SudoModeLibrary::requiredPayload(), 428);
        }

        return $this->safeRedirectBack($fallbackPath)->with('error', lang('Settings.sec_policy.sudo_required'));
    }

    /**
     * Returns the current CSRF token information as JSON (`GET /rolemng/csrf`).
     *
     * @return ResponseInterface
     */
    public function csrfToken(): ResponseInterface
    {
        return $this->csrfJsonResponse([
            'success'    => true,
            'tokenName'  => csrf_token(),
            'headerName' => csrf_header(),
            'hash'       => csrf_hash(),
        ]);
    }

    /**
     * Redirects to the permissions tab on the user edit screen (`GET /rolemng/permissions/(:num)`).
     *
     * @param int|string $userId Target user ID
     *
     * @return ResponseInterface|string
     */
    public function index(int|string $userId): ResponseInterface|string
    {
        $this->response->noCache();

        $actor = auth()->user();
        if (! RoleAccessPolicyLibrary::canActorViewDetails($actor)) {
            return $this->safeRedirectBack('rolemng')->with('error', lang('RoleMng.no_access'));
        }

        $user = $this->userModel->findById((int) $userId);
        if (! $user) {
            return redirect()->to(site_url('usermng'))->with('error', lang('RoleMng.user_not_found'));
        }

        if (! RoleAccessPolicyLibrary::canActorOpenUserEdit($actor, $user->inGroup('superadmin'))) {
            return $this->safeRedirectBack('rolemng')->with('error', lang('RoleMng.no_permission'));
        }

        return redirect()->to(site_url('usermng/edit/' . (int) $userId . '?tab=permissions'))
            ->with('active_tab', 'permissions');
    }

    /**
     * Updates an individual user's groups and direct permissions (`POST /rolemng/updateuserpermissions/(:num)`).
     *
     * @param int|string $userId Target user ID
     *
     * @return ResponseInterface
     */
    public function updateUserPermissions(int|string $userId): ResponseInterface
    {
        $this->response->noCache();

        $actor = auth()->user();
        if (! $actor?->can('rolemng.action')) {
            return $this->respondForbidden(lang('RoleMng.access_denied'), 'usermng/edit/' . (int) $userId);
        }

        $user = $this->userModel->findById((int) $userId);
        if (! $user) {
            if (! $this->request->isAJAX()) {
                return $this->safeRedirectBack('usermng')->with('error', lang('RoleMng.user_not_found'));
            }

            return $this->csrfJsonResponse(['success' => false, 'message' => lang('RoleMng.user_not_found')], 404);
        }

        $isSuperAdmin = $actor->inGroup('superadmin');
        if (! $this->userModel->canActorManageUser($actor, $user)) {
            return $this->respondForbidden(lang('RoleMng.no_permission'), 'usermng/edit/' . (int) $userId);
        }

        $input          = $this->readJsonOrPostPayload();
        $postedGroups   = $input['groups'] ?? [];
        $rawPostedPerms = $input['permissions'] ?? [];
        if (! RoleMngValidation::isWithinBulkLimit($postedGroups) || ! RoleMngValidation::isWithinBulkLimit($rawPostedPerms)) {
            $limitMsg = lang('RoleMng.validation.bulk_limit_exceeded');
            if (! $this->wantsJsonResponse()) {
                return $this->safeRedirectBack('usermng/edit/' . (int) $userId)->with('error', $limitMsg);
            }

            return $this->csrfJsonResponse(['success' => false, 'message' => $limitMsg], 422);
        }

        $authGroups    = config('AuthGroups');
        $allowedGroups = array_keys($authGroups->groups);
        if (! $isSuperAdmin) {
            $allowedGroups = array_values(array_filter(
                $allowedGroups,
                fn (string $gKey): bool => $this->userModel->canActorAssignGroup($actor, $gKey)
            ));
        }

        if (is_array($postedGroups)) {
            foreach ($postedGroups as $gKey) {
                if (is_string($gKey) && $gKey !== '' && ! in_array($gKey, $allowedGroups, true)) {
                    return $this->respondForbidden(lang('RoleMng.no_permission'), 'usermng/edit/' . (int) $userId);
                }
            }
        }

        $sudoGate = $this->requireSudo($input, 'usermng/edit/' . (int) $userId);
        if ($sudoGate !== null) {
            return $sudoGate;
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

            $validPermissions = RoleMngValidation::sanitizeStringArray($rawPostedPerms, $validPermKeys);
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

            $expandedMatrix = RoleMatrixPayloadLibrary::buildExpandedGroupMatrix(new RoleMatrixService(), $authGroups);
            $selfErr        = RoleAccessPolicyLibrary::evaluateSelfDemotionGuard(
                $actor,
                $user,
                $groups,
                $validPermissions,
                $expandedMatrix
            );
            if ($selfErr !== null) {
                if (! $this->request->isAJAX()) {
                    return $this->safeRedirectBack('usermng/edit/' . (int) $userId)->with('error', $selfErr);
                }

                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => $selfErr,
                ], 422);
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
                RoleMatrixPayloadLibrary::recordUserRoleActivity((int) $user->id, ['changes' => $changes]);
            }

            // Revoke Bearer PATs whenever any group or direct permission is removed
            if (array_diff($oldGroups, $newGroups) !== [] || array_diff($oldPerms, $newPerms) !== []) {
                try {
                    $user->revokeAllAccessTokens();
                } catch (\Throwable $tokenErr) {
                    log_message('warning', '[RoleMng] Access token revocation skipped for user #' . (int) $user->id . ': ' . $tokenErr->getMessage());
                }
            }

            RoleAccessPolicyLibrary::clearAuthorizationCaches();

            if (! $this->request->isAJAX()) {
                return redirect()->to(site_url('usermng/edit/' . (int) $user->id . '?tab=permissions'))
                    ->with('active_tab', 'permissions')
                    ->with('success', lang('RoleMng.user_perms_updated'));
            }

            return $this->csrfJsonResponse([
                'success'           => true,
                'message'           => lang('RoleMng.user_perms_updated'),
                'savedGroups'       => $newGroups,
                'savedPermissions'  => $newPerms,
                'moduleProfileTabs' => ModuleManager::getProfileTabsForUser((int) $user->id, 'usermng'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'UserMngPermissionController::updateUserPermissions error: ' . $e->getMessage());
            $errMsg = rtrim(lang('RoleMng.user_perms_error'), ': ');

            if (! $this->wantsJsonResponse()) {
                return $this->safeRedirectBack('usermng/edit/' . (int) $userId)->with('error', $errMsg);
            }

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => $errMsg,
            ], 500);
        }
    }

    /**
     * Renders the Group & Permission Matrix page (`GET /rolemng`).
     *
     * @return ResponseInterface|string
     */
    public function groupsList(): ResponseInterface|string
    {
        if (! auth()->user()?->can('rolemng.access')) {
            return $this->safeRedirectBack('/dashboard')->with('error', lang('RoleMng.no_access'));
        }

        $this->response->noCache();
        $payload = RoleMatrixPayloadLibrary::buildGroupsMatrixPayload($this->userModel);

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
            return $this->respondForbidden(lang('RoleMng.access_denied'), 'rolemng', true);
        }

        $payload            = RoleMatrixPayloadLibrary::buildGroupsMatrixPayload($this->userModel);
        $payload['success'] = true;

        return $this->csrfJsonResponse($payload);
    }

    /**
     * Updates the permission matrix of the selected static role group (`POST /rolemng/save`).
     *
     * @return ResponseInterface
     */
    public function saveGroup(): ResponseInterface
    {
        $this->response->noCache();

        $actor = auth()->user();
        if (! $actor?->can('rolemng.action')) {
            return $this->respondForbidden(lang('RoleMng.access_denied'));
        }

        $input          = $this->readJsonOrPostPayload();
        $isSuperAdmin   = $actor->inGroup('superadmin');
        $rawName        = $input['name'] ?? '';
        $name           = RoleMngValidation::normalizeGroupKey(is_scalar($rawName) ? (string) $rawName : '');
        $rawPostedPerms = $input['permissions'] ?? [];
        $authGroups     = config('AuthGroups');
        $allowedGroups  = array_keys($authGroups->groups);

        if (! $this->validateData(['name' => $name], RoleMngValidation::saveGroupRules($allowedGroups))) {
            $errMsg = $this->validator->getError('name') ?: lang('RoleMng.group_not_found');
            if ($this->wantsJsonResponse()) {
                return $this->csrfJsonResponse(['success' => false, 'message' => $errMsg], 422);
            }

            return $this->safeRedirectBack('rolemng')->with('error', $errMsg);
        }

        if (! RoleMngValidation::isWithinBulkLimit($rawPostedPerms)) {
            $limitMsg = lang('RoleMng.validation.bulk_limit_exceeded');
            if ($this->wantsJsonResponse()) {
                return $this->csrfJsonResponse(['success' => false, 'message' => $limitMsg], 422);
            }

            return $this->safeRedirectBack('rolemng')->with('error', $limitMsg);
        }

        $editPolicy = RoleAccessPolicyLibrary::evaluateGroupMatrixEditPolicy($actor, $name, $this->userModel);
        if (! $editPolicy['allowed']) {
            $deniedMsg = $editPolicy['reason'] !== '' ? $editPolicy['reason'] : lang('RoleMng.no_permission');

            return $this->respondForbidden($deniedMsg);
        }

        $sudoGate = $this->requireSudo($input, 'rolemng');
        if ($sudoGate !== null) {
            return $sudoGate;
        }

        $matrixService  = new RoleMatrixService();
        $expandedMatrix = RoleMatrixPayloadLibrary::buildExpandedGroupMatrix($matrixService, $authGroups);
        $oldPerms       = $expandedMatrix[$name] ?? [];

        // Optimistic concurrency check (`CTL-06`) before mutating `AuthGroups.matrix`
        $rawExpected  = $input['expected_matrix_hash'] ?? '';
        $expectedHash = trim(is_scalar($rawExpected) ? (string) $rawExpected : '');
        $currentHash  = RoleMatrixPayloadLibrary::computeGroupMatrixHash($name, $oldPerms);
        if ($expectedHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
            if ($this->wantsJsonResponse()) {
                $fresh = RoleMatrixPayloadLibrary::buildGroupsMatrixPayload($this->userModel);

                return $this->csrfJsonResponse([
                    'success'           => false,
                    'conflict'          => true,
                    'message'           => lang('RoleMng.matrix_conflict_error'),
                    'groups'            => $fresh['groups'],
                    'groupMatrix'       => $fresh['groupMatrix'],
                    'groupMatrixHashes' => $fresh['groupMatrixHashes'],
                    'directPermissions' => $fresh['directPermissions'],
                    'auditHistory'      => $fresh['auditHistory'],
                ], 409);
            }

            return redirect()->to(site_url('rolemng'))->with('error', lang('RoleMng.matrix_conflict_error'));
        }

        $allowedPerms   = array_keys($authGroups->permissions);
        $sanitizedPerms = RoleMngValidation::sanitizeStringArray($rawPostedPerms, $allowedPerms);
        $mandatoryPerms = RoleAccessPolicyLibrary::resolveMandatoryPermissionsForGroup($name, $allowedPerms);
        $sanitizedPerms = array_values(array_unique(array_merge($sanitizedPerms, $mandatoryPerms)));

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
            if ($this->wantsJsonResponse()) {
                return $this->csrfJsonResponse(['success' => false, 'message' => $lockoutMsg], 422);
            }

            return $this->safeRedirectBack('rolemng')->with('error', $lockoutMsg);
        }

        $savedPerms = $matrixService->replaceGroupPermissions($name, $sanitizedPerms);
        if ($savedPerms === null) {
            if ($this->wantsJsonResponse()) {
                return $this->csrfJsonResponse(['success' => false, 'message' => lang('RoleMng.group_save_error')], 500);
            }

            return $this->safeRedirectBack('rolemng')->with('error', lang('RoleMng.group_save_error'));
        }

        RoleAccessPolicyLibrary::clearAuthorizationCaches();

        if ($oldPerms !== $savedPerms) {
            $permSuffix = ' ' . mb_strtolower((string) lang('RoleMng.permission_sfx'), 'UTF-8');
            RoleMatrixPayloadLibrary::recordRoleActivity('update', 0, [
                'changes' => [
                    "{$name}.permissions" => RoleAccessPolicyLibrary::buildPermissionDiffSummary($oldPerms, $savedPerms, $permSuffix),
                ],
            ]);
        }

        if ($this->wantsJsonResponse()) {
            $payload = RoleMatrixPayloadLibrary::buildGroupsMatrixPayload($this->userModel);

            return $this->csrfJsonResponse([
                'success'           => true,
                'message'           => lang('RoleMng.group_saved_success'),
                'groups'            => $payload['groups'],
                'groupMatrix'       => $payload['groupMatrix'],
                'groupMatrixHashes' => $payload['groupMatrixHashes'],
                'savedPermissions'  => $savedPerms,
                'directPermissions' => $payload['directPermissions'],
                'auditHistory'      => $payload['auditHistory'],
            ]);
        }

        return redirect()->to(site_url('rolemng'))->with('success', lang('RoleMng.group_saved_success'));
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
            return $this->respondForbidden(lang('RoleMng.access_denied'), 'rolemng', true);
        }

        $this->response->noCache();
        $cleanGroup = RoleMngValidation::normalizeGroupKey($groupName);
        $authGroups = config('AuthGroups');
        $groupInfo  = $authGroups->groups[$cleanGroup] ?? null;
        if ($cleanGroup === '' || ! is_array($groupInfo) || $actor === null) {
            return $this->csrfJsonResponse(['success' => false, 'message' => lang('RoleMng.group_not_found')], 404);
        }

        $matrixService  = new RoleMatrixService();
        $expandedMatrix = RoleMatrixPayloadLibrary::buildExpandedGroupMatrix($matrixService, $authGroups);
        $members        = $matrixService->buildEnrichedGroupMembers(
            $cleanGroup,
            $actor,
            (string) ($authGroups->defaultGroup ?? 'user'),
            $this->userModel,
            $expandedMatrix
        );

        $groupTitle = ModulePermissionMetaLibrary::resolveGroupTitle($cleanGroup, is_string($groupInfo['title'] ?? null) ? $groupInfo['title'] : null);

        return $this->csrfJsonResponse([
            'success' => true,
            'group'   => ['name' => $cleanGroup, 'title' => $groupTitle],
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
            return $this->respondForbidden(lang('RoleMng.no_permission'), 'rolemng', true);
        }

        $input      = $this->readJsonOrPostPayload();
        $authGroups = config('AuthGroups');
        $rawUid     = $input['user_id'] ?? 0;
        $rawGroup   = $input['group'] ?? '';
        $userId     = is_scalar($rawUid) ? (int) $rawUid : 0;
        $group      = RoleMngValidation::normalizeGroupKey(is_scalar($rawGroup) ? (string) $rawGroup : '');

        if (! $this->validateData(['user_id' => $userId, 'group' => $group], RoleMngValidation::removeGroupMemberRules(array_keys($authGroups->groups)))) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('RoleMng.member_remove_error'),
                'errors'  => $this->validator->getErrors(),
            ], 422);
        }

        $user = $this->userModel->findById($userId);
        if (! $user) {
            return $this->csrfJsonResponse(['success' => false, 'message' => lang('RoleMng.user_not_found')], 404);
        }

        $service        = new RoleMatrixService();
        $expandedMatrix = RoleMatrixPayloadLibrary::buildExpandedGroupMatrix($service, $authGroups);
        $defaultGroup   = (string) ($authGroups->defaultGroup ?? 'user');
        $result         = $service->removeUserFromGroup($actor, $user, $group, $defaultGroup, $this->userModel, $expandedMatrix);
        if (! $result['ok']) {
            return $this->csrfJsonResponse(['success' => false, 'message' => $result['message']], (int) $result['status']);
        }

        RoleMatrixPayloadLibrary::recordUserRoleActivity((int) $user->id, ['changes' => $result['changes'] ?? []]);
        RoleAccessPolicyLibrary::clearAuthorizationCaches();
        $payload = RoleMatrixPayloadLibrary::buildGroupsMatrixPayload($this->userModel);

        return $this->csrfJsonResponse([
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
            return $this->respondForbidden(lang('RoleMng.no_permission'), 'rolemng', true);
        }

        $input      = $this->readJsonOrPostPayload();
        $rawUid     = $input['user_id'] ?? 0;
        $rawPerm    = $input['permission'] ?? '';
        $userId     = is_scalar($rawUid) ? (int) $rawUid : 0;
        $permission = trim(strip_tags(is_scalar($rawPerm) ? (string) $rawPerm : ''));

        if (! $this->validateData(['user_id' => $userId, 'permission' => $permission], RoleMngValidation::revokeDirectPermissionRules())) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('RoleMng.perm_revoke_error'),
                'errors'  => $this->validator->getErrors(),
            ], 422);
        }

        $user = $this->userModel->findById($userId);
        if (! $user) {
            return $this->csrfJsonResponse(['success' => false, 'message' => lang('RoleMng.user_not_found')], 404);
        }

        $service        = new RoleMatrixService();
        $expandedMatrix = RoleMatrixPayloadLibrary::buildExpandedGroupMatrix($service, config('AuthGroups'));
        $result         = $service->revokeUserDirectPermission($actor, $user, $permission, $this->userModel, $expandedMatrix);
        if (! $result['ok']) {
            return $this->csrfJsonResponse(['success' => false, 'message' => $result['message']], (int) $result['status']);
        }

        RoleMatrixPayloadLibrary::recordUserRoleActivity((int) $user->id, ['changes' => $result['changes'] ?? []]);
        RoleAccessPolicyLibrary::clearAuthorizationCaches();
        $payload = RoleMatrixPayloadLibrary::buildGroupsMatrixPayload($this->userModel);

        return $this->csrfJsonResponse([
            'success'           => true,
            'message'           => $result['message'],
            'directPermissions' => $payload['directPermissions'],
            'auditHistory'      => $payload['auditHistory'],
        ]);
    }
}
