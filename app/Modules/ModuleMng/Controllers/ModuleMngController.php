<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Libraries\ModuleViewPayloadLibrary;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\ModuleMng\Validation\ModuleMngValidation;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\ThemeMng\Controllers\WebBaseController;

/**
 * ModuleMngController — Module Manager & Lifecycle Controller.
 *
 * Orchestrates Dual-Engine module discovery, lifecycle operations (`Install`, `Update`, `Uninstall`),
 * granular AddTab/menu feature switches, RBAC permission user inspection, Sudo Mode enforcement
 * on destructive mutations, optimistic concurrency conflict guards, and live module settings tabs.
 */
final class ModuleMngController extends WebBaseController
{
    /**
     * View root folder name.
     *
     * @var string
     */
    protected string $viewFolder = 'modulemng';

    /**
     * Checks whether the current request expects a JSON response.
     * @return bool
     */
    protected function wantsJsonResponse(): bool
    {
        return $this->request->isAJAX()
            || $this->request->is('json')
            || str_contains(strtolower($this->request->getHeaderLine('Accept')), 'application/json');
    }

    /**
     * Extracts incoming payload parameters from JSON body or form POST data.
     * @return array<string, mixed>
     */
    protected function extractInputPayload(): array
    {
        return ModuleMngValidation::normalizeInput($this->readJsonOrPostPayload());
    }

    /**
     * Builds a non-cacheable JSON response enriched with rotated CSRF metadata.
     * @param array<string, mixed> $payload    Response data array
     * @param int                  $statusCode HTTP status code
     * @return ResponseInterface
     */
    protected function jsonResponse(array $payload, int $statusCode = 200): ResponseInterface
    {
        $hash                 = csrf_hash();
        $payload['csrfName']  = csrf_token();
        $payload['csrfHash']  = $hash;
        $payload['csrfToken'] = $hash;
        $this->response->noCache();
        $this->response->setHeader(csrf_header(), $hash);

        return $this->response->setStatusCode($statusCode)->setJSON($payload);
    }

    /**
     * Returns an HTTP 422 validation error envelope built from active validator errors.
     * @param string $fallbackLangKey Fallback localization key when validator errors are empty
     * @return ResponseInterface
     */
    protected function validationErrorJson(string $fallbackLangKey): ResponseInterface
    {
        $errors = $this->validator->getErrors();

        return $this->jsonResponse([
            'success' => false,
            'message' => (string) (reset($errors) ?: lang($fallbackLangKey)),
            'errors'  => $errors,
        ], 422);
    }

    /**
     * Returns an HTTP 422 validation error as JSON or redirect flash depending on request type.
     * @param string $fallbackLangKey Fallback localization key when validator errors are empty
     * @param string $redirectPath    Target route path for SSR redirects
     * @return ResponseInterface
     */
    protected function respondValidationFailure(string $fallbackLangKey, string $redirectPath = '/modulemng'): ResponseInterface
    {
        if ($this->wantsJsonResponse()) {
            return $this->validationErrorJson($fallbackLangKey);
        }
        $errors   = $this->validator->getErrors();
        $firstErr = (string) (reset($errors) ?: lang($fallbackLangKey));

        return redirect()->to(site_url($redirectPath))->with('error', $firstErr);
    }

    /**
     * Returns an explicit HTTP 403 RBAC refusal JSON payload (`error_code: FORBIDDEN`).
     * @param string|null $message Optional localized error message
     * @return ResponseInterface
     */
    protected function forbiddenJson(?string $message = null): ResponseInterface
    {
        return $this->jsonResponse([
            'success'    => false,
            'error_code' => 'FORBIDDEN',
            'message'    => $message ?? lang('ModuleMng.unauthorized'),
        ], 403);
    }

    /**
     * Returns an RBAC permission refusal as JSON (`403 FORBIDDEN`) or SSR redirect flash.
     * @param string $redirectPath Target route path for SSR redirects
     * @return ResponseInterface
     */
    protected function respondPermissionDenied(string $redirectPath = '/dashboard'): ResponseInterface
    {
        return $this->wantsJsonResponse()
            ? $this->forbiddenJson()
            : redirect()->to(site_url($redirectPath))->with('error', lang('ModuleMng.unauthorized'));
    }

    /**
     * Verifies an active Sudo Mode session or inline password before destructive mutations.
     * @param array<string, mixed> $input Extracted request payload
     * @return ResponseInterface|null HTTP 428 response when confirmation is required, null when verified
     */
    protected function verifySudoOrRespond(array $input): ?ResponseInterface
    {
        $rawPassword = $input['sudoPassword'] ?? $input['sudo_password'] ?? null;
        $inlinePwd   = is_scalar($rawPassword) ? (string) $rawPassword : null;
        if (! SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
            return $this->jsonResponse([
                'success'      => false,
                'error_code'   => 'SUDO_REQUIRED',
                'sudoRequired' => true,
                'message'      => lang('ModuleMng.sudo_required_msg'),
            ], 428);
        }

        return null;
    }

    /**
     * Returns the current CSRF token details (`GET /modulemng/csrf`).
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        $hash = csrf_hash();

        return $this->jsonResponse([
            'status'     => 'success',
            'success'    => true,
            'tokenName'  => csrf_token(),
            'headerName' => csrf_header(),
            'csrfToken'  => $hash,
            'hash'       => $hash,
        ]);
    }

    /**
     * Renders the Module Management and dynamic module settings tabs screen (Dual-Engine).
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        $user  = auth()->user();
        $flags = ModuleViewPayloadLibrary::resolveActorFlags($user);
        if (! $flags['canAccess']) {
            return redirect()->to(site_url('/dashboard'))->with('error', lang('ModuleMng.no_access'));
        }
        $this->response->noCache();
        $payload  = ModuleViewPayloadLibrary::buildStatePayload($user, true);
        $pageData = array_merge($payload, [
            'title'         => lang('ModuleMng.title'),
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => 'list',
        ]);

        return $this->render("Modules\\ModuleMng\\Views\\{$this->viewFolder}\\index", $pageData);
    }

    /**
     * Returns installed modules, settings tabs, and permitted audit logs as JSON.
     * @return ResponseInterface
     */
    public function apiGet(): ResponseInterface
    {
        $user  = auth()->user();
        $flags = ModuleViewPayloadLibrary::resolveActorFlags($user);
        if (! $flags['canAccess']) {
            return $this->forbiddenJson();
        }

        return $this->jsonResponse(array_merge(['success' => true], ModuleViewPayloadLibrary::buildStatePayload($user, false)));
    }

    /**
     * Returns users directly assigned (`shield_auth_permissions_users`) to a specific RBAC permission.
     * @return ResponseInterface
     */
    public function permissionUsers(): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canViewDetails']) {
            return $this->forbiddenJson();
        }

        $queryInput = ModuleMngValidation::normalizeInput([
            'permission' => (string) ($this->request->getGet('permission') ?? ''),
            'search'     => (string) ($this->request->getGet('search') ?? ''),
        ]);
        if (! $this->validateData($queryInput, ModuleMngValidation::permissionUsersRules())) {
            return $this->validationErrorJson('ModuleMng.invalid_perm_or_user');
        }

        $permission = (string) $queryInput['permission'];
        $search     = (string) $queryInput['search'];
        $page       = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage    = min(max((int) ($this->request->getGet('perPage') ?? 10), 1), 10);

        $result = ModuleManager::getPermissionDirectUsersPaginated($permission, $search, $page, $perPage);

        return $this->jsonResponse(['success' => true, ...$result]);
    }

    /**
     * Revokes a direct permission (`shield_auth_permissions_users`) from a user (`POST /modulemng/revoke-permission-user`).
     * @return ResponseInterface
     */
    public function revokePermissionUser(): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenJson();
        }
        $input          = $this->extractInputPayload();
        $validationData = [
            'permission' => trim((string) ($input['permission'] ?? '')),
            'userId'     => (string) ($input['userId'] ?? ''),
        ];
        if (! $this->validateData($validationData, ModuleMngValidation::revokePermissionUserRules())) {
            return $this->jsonResponse([
                'success' => false,
                'message' => lang('ModuleMng.invalid_perm_or_user'),
                'errors'  => $this->validator->getErrors(),
            ], 422);
        }
        $permission = $validationData['permission'];
        $userId     = (int) $validationData['userId'];
        $res        = ModuleManager::revokeDirectPermissionFromUser($permission, $userId);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity('update', $userId, [
                'name'       => lang('ModuleMng.log_perm_revoked', [$permission, $userId]),
                'permission' => $permission,
                'userId'     => $userId,
            ]);
            $res = array_merge($res, ModuleViewPayloadLibrary::buildStatePayload(auth()->user(), false));

            return $this->jsonResponse($res, 200);
        }
        $status = ! empty($res['forbidden']) ? 403 : 422;
        if ($status === 403) {
            $res['error_code'] = 'FORBIDDEN';
        }

        return $this->jsonResponse($res, $status);
    }

    /**
     * Executes a simple moduleKey-only lifecycle mutation (`install` or `update`).
     * @param string   $moduleKey   Target module identifier
     * @param callable $executor    Callback executing `ModuleManager::{install|update}Module`
     * @param string   $action      Audit log action type
     * @param string   $failLangKey Fallback error language key on validation failure
     * @param string   $logLangKey  Audit title language key
     * @return ResponseInterface
     */
    protected function executeSimpleLifecycleMutation(
        string $moduleKey,
        callable $executor,
        string $action,
        string $failLangKey,
        string $logLangKey
    ): ResponseInterface {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenJson();
        }
        if (! $this->validateData(['moduleKey' => trim($moduleKey)], ModuleMngValidation::toggleModuleRules())) {
            return $this->validationErrorJson($failLangKey);
        }
        $res = $executor($moduleKey);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity($action, 0, [
                'name'      => lang($logLangKey, [$moduleKey]),
                'moduleKey' => $moduleKey,
                'message'   => $res['message'] ?? '',
            ]);
        }

        return $this->respondWithLifecyclePayload($res);
    }

    /**
     * Performs the initial installation (`Install`) of an uninstalled module.
     * @param string $moduleKey Target module identifier
     * @return ResponseInterface
     */
    public function installModule(string $moduleKey): ResponseInterface
    {
        return $this->executeSimpleLifecycleMutation($moduleKey, static fn (string $k): array => ModuleManager::installModule($k), 'install', 'ModuleMng.install_failed', 'ModuleMng.log_module_installed');
    }

    /**
     * Removes a passive non-core module installation record (requires Sudo Mode confirmation).
     *
     * @param string $moduleKey Target module identifier
     *
     * @return ResponseInterface
     */
    public function uninstallModule(string $moduleKey): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenJson();
        }

        $input     = $this->extractInputPayload();
        $purgeFlag = $input['purge'] ?? null;
        $valInput  = ['moduleKey' => trim($moduleKey)];
        if ($purgeFlag !== null) {
            $valInput['purge'] = is_bool($purgeFlag) ? ($purgeFlag ? '1' : '0') : trim((string) $purgeFlag);
        }

        if (! $this->validateData($valInput, ModuleMngValidation::toggleModuleRules())) {
            return $this->validationErrorJson('ModuleMng.uninstall_failed');
        }

        $purgeData     = ModuleMngValidation::parseLooseBool($purgeFlag);
        $normalizedKey = strtolower(trim($moduleKey));
        if (($purgeData || \Modules\ModuleMng\Libraries\ModuleDiscoveryLibrary::isProtectedLifecycleModule($normalizedKey)) && ! $flags['isSuperadmin']) {
            return $this->forbiddenJson();
        }

        $sudoResp = $this->verifySudoOrRespond($input);
        if ($sudoResp !== null) {
            return $sudoResp;
        }

        $res = ModuleManager::uninstallModule($moduleKey, $purgeData);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity($purgeData ? 'purge' : 'delete', 0, [
                'name'      => lang('ModuleMng.log_module_uninstalled', [$moduleKey]),
                'moduleKey' => $moduleKey,
                'purge'     => $purgeData,
                'message'   => $res['message'] ?? '',
            ]);
        }

        return $this->respondWithLifecyclePayload($res);
    }

    /**
     * Performs a database/menu/permission update (`Update`) when a module version increases.
     *
     * @param string $moduleKey Target module identifier
     *
     * @return ResponseInterface
     */
    public function updateModule(string $moduleKey): ResponseInterface
    {
        return $this->executeSimpleLifecycleMutation(
            $moduleKey,
            static fn (string $k): array => ModuleManager::updateModule($k),
            'update',
            'ModuleMng.update_failed',
            'ModuleMng.log_module_updated'
        );
    }

    /**
     * Updates an installed module's metadata in `systemmodules` with optimistic locking.
     *
     * @param string $moduleKey Target module identifier
     *
     * @return ResponseInterface
     */
    public function updateModuleInfo(string $moduleKey): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenJson();
        }

        $input          = $this->extractInputPayload();
        $validationData = ModuleMngValidation::buildUpdateInfoInput($moduleKey, $input);

        if (! $this->validateData($validationData, ModuleMngValidation::updateModuleInfoRules())) {
            return $this->validationErrorJson('ModuleMng.info_save_failed');
        }

        $res = ModuleManager::updateModuleInfo($moduleKey, $validationData);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity('update', 0, [
                'name'      => lang('ModuleMng.log_module_info_edited', [$moduleKey]),
                'moduleKey' => $moduleKey,
                'title'     => $validationData['moduleTitle'],
                'message'   => $res['message'] ?? '',
            ]);
        }

        return $this->respondWithLifecyclePayload($res);
    }

    /**
     * Synchronizes a module's SQL schema (`sql`), menu (`menu`), or RBAC (`rbac`/`all`).
     * Destructive `rbac` and `all` resets require `superadmin` and Sudo Mode confirmation.
     *
     * @param string $moduleKey Target module identifier
     *
     * @return ResponseInterface
     */
    public function syncModule(string $moduleKey): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->respondPermissionDenied();
        }

        $input = $this->extractInputPayload();
        $scope = trim((string) ($input['scope'] ?? 'all')) ?: 'all';

        if (in_array($scope, ['rbac', 'all'], true) && ! $flags['isSuperadmin']) {
            return $this->respondPermissionDenied('/modulemng');
        }

        $validationData = ['moduleKey' => trim($moduleKey), 'scope' => $scope];
        if (! $this->validateData($validationData, ModuleMngValidation::syncModuleRules())) {
            return $this->respondValidationFailure('ModuleMng.sync_failed');
        }

        if (in_array($scope, ['rbac', 'all'], true)) {
            $sudoResp = $this->verifySudoOrRespond($input);
            if ($sudoResp !== null) {
                return $sudoResp;
            }
        }

        $res = ModuleManager::syncModuleSetup($moduleKey, $scope);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity('sync', 0, [
                'name'      => lang('ModuleMng.log_module_synced', [$moduleKey, $scope]),
                'moduleKey' => $moduleKey,
                'scope'     => $scope,
                'message'   => $res['message'] ?? '',
            ]);
        }

        return $this->respondWithLifecyclePayload($res, [], '/modulemng');
    }

    /**
     * Enables or disables a non-core module (protected security modules require Sudo Mode to disable).
     *
     * @param string $moduleKey Target module identifier
     *
     * @return ResponseInterface
     */
    public function toggleModule(string $moduleKey): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->respondPermissionDenied();
        }

        $input      = $this->extractInputPayload();
        $rawEnabled = $input['enabled'] ?? null;
        $enabled    = ModuleMngValidation::parseLooseBool($rawEnabled);
        $valInput   = ['moduleKey' => trim($moduleKey)];
        if ($rawEnabled !== null) {
            $valInput['enabled'] = is_bool($rawEnabled) ? ($rawEnabled ? '1' : '0') : trim((string) $rawEnabled);
        }

        if (! $this->validateData($valInput, ModuleMngValidation::toggleModuleRules())) {
            return $this->respondValidationFailure('ModuleMng.status_failed');
        }

        if (! $enabled && \Modules\ModuleMng\Libraries\ModuleDiscoveryLibrary::isProtectedLifecycleModule($moduleKey)) {
            if (! $flags['isSuperadmin']) {
                return $this->respondPermissionDenied('/modulemng');
            }
            $sudoResp = $this->verifySudoOrRespond($input);
            if ($sudoResp !== null) {
                return $sudoResp;
            }
        }

        $res = ModuleManager::setModuleEnabled($moduleKey, $enabled);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity('status_change', 0, [
                'name'      => lang('ModuleMng.log_module_status', [$moduleKey]),
                'moduleKey' => $moduleKey,
                'enabled'   => $res['enabled'] ?? $enabled,
                'message'   => $res['message'] ?? '',
            ]);
        }

        return $this->respondWithLifecyclePayload($res, ['enabled' => $res['enabled'] ?? $enabled], '/modulemng');
    }

    /**
     * Toggles one of a module's sub-capabilities (`landing`, `dashboard`, `profile`, `usermng`, `usermenu`, `settings`, `menu`).
     *
     * @param string $moduleKey Target module identifier
     *
     * @return ResponseInterface
     */
    public function toggleModuleFeature(string $moduleKey): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenJson();
        }

        $input   = $this->extractInputPayload();
        $feature = trim((string) ($input['feature'] ?? ''));
        $rawFlag = $input['active'] ?? $input['enabled'] ?? null;
        $state   = $rawFlag !== null ? ModuleMngValidation::parseLooseBool($rawFlag) : null;

        $valInput = ['moduleKey' => trim($moduleKey), 'feature' => $feature];
        if ($rawFlag !== null) {
            $valInput['active'] = is_bool($rawFlag) ? ($rawFlag ? '1' : '0') : trim((string) $rawFlag);
        }

        if (! $this->validateData($valInput, ModuleMngValidation::toggleFeatureRules())) {
            return $this->validationErrorJson('ModuleMng.feature_failed');
        }

        $res = ModuleManager::toggleModuleFeature($moduleKey, $feature, $state);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity('status_change', 0, [
                'name'      => lang('ModuleMng.log_module_feature', [$moduleKey, $feature]),
                'moduleKey' => $moduleKey,
                'feature'   => $res['feature'] ?? $feature,
                'active'    => $res['active'] ?? false,
                'message'   => $res['message'] ?? '',
            ]);
        }

        return $this->respondWithLifecyclePayload($res, [
            'feature' => $res['feature'] ?? $feature,
            'active'  => $res['active'] ?? false,
        ]);
    }

    /**
     * Saves settings for a dynamic module management tab (`settingsTabs`) with optimistic locking.
     *
     * @param string $tabKey Settings tab identifier
     *
     * @return ResponseInterface
     */
    public function saveModuleTab(string $tabKey): ResponseInterface
    {
        $flags = ModuleViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->respondPermissionDenied();
        }

        $input    = $this->extractInputPayload();
        $valInput = [
            'tabKey'          => trim($tabKey),
            'expectedTabHash' => trim((string) ($input['expectedTabHash'] ?? '')),
        ];

        if (! $this->validateData($valInput, ModuleMngValidation::saveModuleTabRules())) {
            return $this->respondValidationFailure('ModuleMng.tab_save_failed', '/modulemng?tab=' . urlencode(trim($tabKey)));
        }

        $res = ModuleManager::saveSettingsTab($tabKey, $input);
        if (! empty($res['success'])) {
            $this->logModuleMngActivity('update', 0, [
                'name'    => lang('ModuleMng.log_module_tab', [$tabKey]),
                'tabKey'  => $tabKey,
                'changes' => $res['changes'] ?? [],
            ]);
        }

        return $this->respondWithLifecyclePayload(
            $res,
            ['values' => $res['values'] ?? [], 'valuesHash' => $res['valuesHash'] ?? ''],
            '/modulemng?tab=' . urlencode(trim($tabKey))
        );
    }

    /**
     * Formats mutation results as refreshed JSON state (`200`, `403`, `409`, or `422`) or an SSR redirect flash.
     *
     * @param array<string, mixed> $res          Operation result array from `ModuleManager`
     * @param array<string, mixed> $extra        Optional extra top-level keys
     * @param string|null          $redirectPath Optional redirect target for non-JSON requests
     *
     * @return ResponseInterface
     */
    protected function respondWithLifecyclePayload(array $res, array $extra = [], ?string $redirectPath = null): ResponseInterface
    {
        $isSuccess   = ! empty($res['success']);
        $isForbidden = ! empty($res['forbidden']);
        if ($redirectPath !== null && ! $this->wantsJsonResponse()) {
            $flashType = $isSuccess ? 'message' : 'error';

            return redirect()->to(site_url($redirectPath))->with($flashType, (string) ($res['message'] ?? ''));
        }

        $isConflict = ! empty($res['conflict']);
        if ($isSuccess) {
            $statusCode = 200;
        } elseif ($isForbidden) {
            $statusCode = 403;
        } elseif ($isConflict) {
            $statusCode = 409;
        } else {
            $statusCode = 422;
        }

        $payload = array_merge(
            ModuleViewPayloadLibrary::buildStatePayload(auth()->user(), false),
            $extra,
            ['success' => $isSuccess, 'message' => (string) ($res['message'] ?? '')]
        );
        if ($isForbidden) {
            $payload['error_code'] = 'FORBIDDEN';
        } elseif ($isConflict) {
            $payload['conflict']   = true;
            $payload['error_code'] = 'STALE_DATA';
        }

        return $this->jsonResponse($payload, $statusCode);
    }

    /**
     * Writes a module management activity entry into `activity_logs` via `SystemActivityLogModel`.
     *
     * @param string               $action   Action type (`install` | `delete` | `purge` | `update` | `status_change` | `sync`)
     * @param int                  $recordId Target record ID
     * @param array<string, mixed> $details  JSON-serializable change details
     *
     * @return bool
     */
    protected function logModuleMngActivity(string $action, int $recordId = 0, array $details = []): bool
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return false;
        }

        return SystemActivityLogModel::recordModuleActivity('modulemng', $action, $recordId, $details);
    }
}
