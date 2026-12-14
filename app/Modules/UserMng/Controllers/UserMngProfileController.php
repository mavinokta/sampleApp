<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\Profile\Models\ProfileModel;
use Modules\Profile\Services\LocationService;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\UserMng\Libraries\UserAccessPolicyLibrary;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Libraries\UserAvatarUploadLibrary;
use Modules\UserMng\Libraries\UserDetailPayloadLibrary;
use Modules\UserMng\Models\UserModel;
use Modules\UserMng\Validation\UserMngValidation;
use Psr\Log\LoggerInterface;

/**
 * ============================================================================
 * UserMngProfileController — user profile and role/permission editing controller
 * ============================================================================
 *
 * ARCHITECTURE LINKS:
 * - HTML + Alpine View : app/Modules/UserMng/Views/usermng/edit/index.php
 * - Vue 3 SPA View     : app/Modules/UserMng/Frontend/views/UserMngEdit.vue
 * - Image storage      : Modules\Profile\Libraries\ProfileImageStorage (WebP thumbnail & validation)
 * - Validation         : Modules\UserMng\Validation\UserMngValidation
 * - Language file      : app/Modules/UserMng/Language/{tr,en}/UserMng.php -> lang('UserMng.xxx')
 *
 * CORE RESPONSIBILITIES:
 * 1. Serves the user edit screen (`index`) and the 0ms SPA revalidation endpoint (`apiDetail`).
 * 2. Updates personal details (`updateProfile`) with optimistic concurrency (`expectedUpdatedAt` -> 409 Conflict)
 *    inside a DB transaction.
 * 3. Validates the profile photo (`updateProfileImage`) with `ProfileImageStorage`,
 *    generates a WebP thumbnail and removes old files only after the DB commit.
 * 4. Saves admin notes (`updateNotes`) and dynamic module tabs (`saveModuleTab`).
 * ============================================================================
 */
final class UserMngProfileController extends WebBaseController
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
    protected string $subViewFolder = 'edit';

    /**
     * Profile model instance.
     *
     * @var ProfileModel
     */
    protected ProfileModel $profileModel;

    /**
     * Shield user model instance.
     *
     * @var UserModel
     */
    protected UserModel $userModel;

    /**
     * Country and city lookup service.
     *
     * @var LocationService
     */
    protected LocationService $locationService;

    /**
     * Initializes models and shared services via the official CodeIgniter 4 lifecycle hook.
     *
     * @param RequestInterface  $request  Current HTTP request instance
     * @param ResponseInterface $response Current HTTP response instance
     * @param LoggerInterface   $logger   PSR-3 logger instance
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->profileModel    = new ProfileModel();
        $this->userModel       = new UserModel();
        $this->locationService = service('locationService');
    }

    /**
     * Builds the shared data payload for the user edit screen and its SPA API.
     *
     * @param int $userId Target Shield user ID
     * @return array<string, mixed>|null
     */
    protected function buildDetailPayload(int $userId): ?array
    {
        $activeTab = (string) (session()->getFlashdata('active_tab') ?: ($this->request->getGet('tab') ?? ''));

        return (new UserDetailPayloadLibrary())->buildDetailPayload(
            $this->userModel,
            $this->locationService,
            $userId,
            $this->viewFolder,
            $this->subViewFolder,
            $activeTab
        );
    }

    /**
     * Shows the user edit screen (`GET /usermng/edit/(:num)`).
     *
     * @param int|string $userId Target Shield user ID
     * @return ResponseInterface|string
     */
    public function index(int|string $userId): ResponseInterface|string
    {
        $actor = auth()->user();
        if (! UserAccessPolicyLibrary::canActorViewUser($actor)) {
            return redirect()->to('usermng')->with('error', lang('UserMng.access_denied'));
        }

        $payload = $this->buildDetailPayload((int) $userId);
        if (! $payload) {
            return redirect()->to('usermng')->with('error', lang('UserMng.user_not_found'));
        }

        $this->response->noCache();

        return $this->render("Modules\\UserMng\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", $payload);
    }

    /**
     * 0ms SPA stale-while-revalidate user detail JSON endpoint (`GET /usermng/api/detail/(:num)`).
     *
     * @param int|string $userId Target Shield user ID
     * @return ResponseInterface
     */
    public function apiDetail(int|string $userId): ResponseInterface
    {
        $actor = auth()->user();
        if (! UserAccessPolicyLibrary::canActorViewUser($actor)) {
            return $this->csrfJsonResponse([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => lang('UserMng.access_denied'),
            ], 403);
        }

        $payload = $this->buildDetailPayload((int) $userId);
        if (! $payload) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('UserMng.user_not_found'),
            ], 404);
        }

        unset($payload['viewFolder'], $payload['subViewFolder']);
        $payload['success'] = true;

        return $this->csrfJsonResponse($payload);
    }

    /**
     * Checks whether the incoming request expects an AJAX / JSON response.
     *
     * @return bool
     */
    protected function isAjaxRequest(): bool
    {
        return $this->wantsJsonResponse();
    }

    /**
     * Redirects deterministically to the user edit page or user list without trusting `HTTP_REFERER`.
     *
     * @param int         $userId Target Shield user ID (`0` falls back to `/usermng`)
     * @param string|null $tab    Optional tab flash key
     *
     * @return RedirectResponse
     */
    private function editRedirect(int $userId, ?string $tab = null): RedirectResponse
    {
        $target   = $userId > 0 ? site_url('usermng/edit/' . $userId) : site_url('usermng');
        $redirect = redirect()->to($target);

        return $tab !== null ? $redirect->with('active_tab', $tab) : $redirect;
    }

    /**
     * Authorizes the acting user, resolves target user + profile rows, and enforces role hierarchy.
     *
     * @param int|string $id              Target Shield user ID
     * @param string     $missingPermKey  Language key when actor lacks `usermng.action`
     * @param bool       $ajaxOnly        When true, always emits JSON error responses
     *
     * @return array{0: mixed, 1: object|null, 2: object|null, 3: ResponseInterface|null}
     */
    private function resolveManageableTarget(
        int|string $id,
        string $missingPermKey = 'UserMng.edit_denied',
        bool $ajaxOnly = false
    ): array {
        $actor = auth()->user();
        if (! $actor?->can('usermng.action')) {
            return [$actor, null, null, $this->failGuardResponse(403, lang($missingPermKey), $ajaxOnly)];
        }

        [$user, $profile] = $this->userModel->resolveUserAndProfile($id, true);
        if (! $user || ! $profile) {
            return [$actor, null, null, $this->failGuardResponse(404, lang('UserMng.profile_not_found'), $ajaxOnly)];
        }

        if (! $this->userModel->canActorManageUser($actor, $user)) {
            return [$actor, $user, $profile, $this->failGuardResponse(403, lang('UserMng.edit_denied'), $ajaxOnly)];
        }

        return [$actor, $user, $profile, null];
    }

    /**
     * Emits a JSON or redirect error response honoring `$ajaxOnly`.
     *
     * @param int    $status         HTTP status code
     * @param string $message        Localized error message
     * @param bool   $ajaxOnly       Forces JSON output when true
     * @param int    $redirectUserId Target Shield user ID for deterministic redirect (`0` falls back to `/usermng`)
     *
     * @return ResponseInterface
     */
    private function failGuardResponse(int $status, string $message, bool $ajaxOnly = false, int $redirectUserId = 0): ResponseInterface
    {
        if (! $ajaxOnly && ! $this->isAjaxRequest()) {
            return $this->editRedirect($redirectUserId)->with('error', $message);
        }

        return $this->csrfJsonResponse(['success' => false, 'message' => $message], $status);
    }

    /**
     * Checks optimistic concurrency timestamp (`expectedUpdatedAt`) and returns a 409/redirect response on mismatch.
     *
     * @param array<string, mixed> $input            Normalized request input
     * @param object               $profile          Current profile entity
     * @param int                  $userId           Target Shield user ID for deterministic redirect
     * @param bool                 $includeUpdatedAt Includes top-level `updatedAt` key when true
     * @param string|null          $redirectTab      Optional tab flashdata key for HTML redirects
     *
     * @return ResponseInterface|null
     */
    private function checkOptimisticConflict(
        array $input,
        object $profile,
        int $userId,
        bool $includeUpdatedAt = false,
        ?string $redirectTab = null
    ): ?ResponseInterface {
        $expectedUpdatedAt = (string) ($input['expected_updated_at'] ?? $input['expectedUpdatedAt'] ?? '');
        $currentUpdatedAt  = (string) ($profile->updated_at ?? '');
        if ($expectedUpdatedAt === '' || $currentUpdatedAt === '' || $expectedUpdatedAt === $currentUpdatedAt) {
            return null;
        }

        $conflictMsg = lang('UserMng.optimistic_conflict');
        if ($this->isAjaxRequest()) {
            $body = [
                'success'  => false,
                'conflict' => true,
                'message'  => $conflictMsg,
                'profile'  => $this->userModel->enrichProfileImageUrls($profile),
            ];
            if ($includeUpdatedAt) {
                $body['updatedAt'] = $currentUpdatedAt;
            }

            return $this->csrfJsonResponse($body, 409);
        }

        return $this->editRedirect($userId, $redirectTab)->with('error', $conflictMsg);
    }

    /**
     * Updates the user's basic profile details (and the uploaded image, if any) (`POST /usermng/updateprofile/(:num)`).
     *
     * @param int|string $id `profiles.id` or `user_id`
     * @return ResponseInterface
     */
    public function updateProfile(int|string $id): ResponseInterface
    {
        [$actor, $user, $profile, $guardErr] = $this->resolveManageableTarget($id);
        if ($guardErr !== null || ! $user || ! $profile || ! $actor) {
            return $guardErr ?? $this->failGuardResponse(403, lang('UserMng.edit_denied'));
        }

        $input = UserMngValidation::normalizeInput($this->readJsonOrPostPayload());

        $conflictResp = $this->checkOptimisticConflict($input, $profile, (int) $user->id);
        if ($conflictResp !== null) {
            return $conflictResp;
        }

        $genderOptions = $this->userModel->getGenderOptions();
        $genderCodes   = array_map(static fn ($opt) => (string) ($opt['code'] ?? ''), $genderOptions);
        $rules         = UserMngValidation::profileUpdateRules($genderCodes);

        if (! $this->validateData($input, $rules)) {
            $errors = $this->validator->getErrors();
            $errStr = is_array($errors) ? implode(' ', $errors) : (string) $errors;
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => $errStr ?: lang('UserMng.form_validation_error'),
                    'errors'  => $errors,
                ], 422);
            }

            return $this->editRedirect((int) $user->id)->withInput()->with('error', $errStr)->with('errors', $errors);
        }

        // Process optional avatar upload via shared validation & storage helper
        $oldImageName = ! empty($profile->image) ? (string) $profile->image : null;
        $uploadRes    = UserAvatarUploadLibrary::processUploadedAvatar($this->request, false);
        if (! $uploadRes['ok']) {
            if ($this->isAjaxRequest()) {
                $errPayload = ['success' => false, 'message' => $uploadRes['message']];
                if ($uploadRes['errors'] !== []) {
                    $errPayload['errors'] = $uploadRes['errors'];
                }

                return $this->csrfJsonResponse($errPayload, (int) $uploadRes['status']);
            }

            return $this->editRedirect((int) $user->id)->withInput()->with('error', $uploadRes['message']);
        }
        $newImageName = $uploadRes['fileName'];

        $db = $this->profileModel->db;
        $db->transBegin();

        try {
            $profileData = UserDetailPayloadLibrary::extractProfileUpdateData($input, $newImageName);

            $this->profileModel->update((int) $profile->id, $profileData);

            // User active status (prevent deactivating your own account)
            $oldActive = (int) ($user->active ?? 0);
            $newActive = (! empty($input['active']) && $input['active'] !== '0' && $input['active'] !== 'false') ? 1 : 0;
            if ((int) $user->id === (int) auth()->id() && $newActive === 0) {
                $newActive = 1;
            }

            if ($oldActive !== $newActive) {
                UserAccountLifecycleLibrary::syncUserActiveAndBanState($this->userModel, $user, $newActive === 1);
                $this->userModel->logUserActivity('update', (int) $user->id, [
                    'changes' => [
                        'active' => [
                            'old' => (string) $oldActive,
                            'new' => (string) $newActive,
                        ],
                    ],
                ]);
            }

            if ($db->transStatus() === false) {
                $db->transRollback();
                if ($newImageName !== null) {
                    ProfileImageStorage::deleteImageWithThumb($newImageName);
                }
                if ($this->isAjaxRequest()) {
                    return $this->csrfJsonResponse([
                        'success' => false,
                        'message' => lang('UserMng.ajax_error'),
                    ], 500);
                }

                return $this->editRedirect((int) $user->id)->with('error', lang('UserMng.ajax_error'));
            }

            $db->transCommit();

            if ($oldActive !== $newActive && $newActive === 0) {
                UserAccountLifecycleLibrary::revokeAllSessionsAndTokensForUser($db, (int) $user->id, $user);
                Events::trigger('user.deactivated', (int) $user->id);
            }

            // After the commit, remove the old image and its WebP thumbnail
            if ($newImageName !== null && $oldImageName !== null && $oldImageName !== $newImageName) {
                ProfileImageStorage::deleteImageWithThumb($oldImageName);
            }

            $updatedProfile = $this->profileModel->find((int) $profile->id);
            if ($updatedProfile) {
                $updatedProfile = $this->userModel->enrichProfileImageUrls($updatedProfile);
            }
            $auditHistory = $this->userModel->getUserActivityHistory((int) $user->id, (int) $profile->id, 20);

            if ($this->isAjaxRequest()) {
                $email   = $this->userModel->resolveUserEmailById((int) $user->id);
                $userObj = UserDetailPayloadLibrary::buildClientUserSummary(
                    $user,
                    $email,
                    true,
                    $actor->can('rolemng.action')
                );
                $userObj->active = (bool) $newActive;

                return $this->csrfJsonResponse([
                    'success'      => true,
                    'message'      => lang('UserMng.profile_update_success'),
                    'profile'      => $updatedProfile,
                    'user'         => $userObj,
                    'auditHistory' => $auditHistory,
                ]);
            }

            return $this->editRedirect((int) $user->id)->with('success', lang('UserMng.profile_update_success'));
        } catch (\Throwable $e) {
            $db->transRollback();
            if ($newImageName !== null) {
                ProfileImageStorage::deleteImageWithThumb($newImageName);
            }
            log_message('error', 'UserMngProfileController::updateProfile error: ' . $e->getMessage());

            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('UserMng.ajax_error'),
                ], 500);
            }

            return $this->editRedirect((int) $user->id)->with('error', lang('UserMng.ajax_error'));
        }
    }

    /**
     * Updates the user's profile photo from a file upload or a base64 camera capture
     * (`POST /usermng/updateProfileImage/(:num)`).
     *
     * @param int|string $id Route `profiles.id` or `user_id`
     * @return ResponseInterface
     */
    public function updateProfileImage(int|string $id = 0): ResponseInterface
    {
        [$actor, $user, $profile, $guardErr] = $this->resolveManageableTarget($id, 'UserMng.access_denied', true);
        if ($guardErr !== null || ! $user || ! $profile || ! $actor) {
            return $guardErr ?? $this->failGuardResponse(403, lang('UserMng.access_denied'), true);
        }

        $oldImageName = ! empty($profile->image) ? (string) $profile->image : null;
        $newImageName = null;

        // 1) Base64 camera capture (JSON or POST)
        $payload    = $this->readJsonOrPostPayload();
        $rawBase64  = $payload['image_base64'] ?? '';
        $base64Data = is_scalar($rawBase64) ? (string) $rawBase64 : '';

        if ($base64Data !== '') {
            try {
                $newImageName = ProfileImageStorage::storeBase64Image($base64Data);
            } catch (\Throwable $e) {
                log_message('error', 'UserMngProfileController::updateProfileImage base64 error: ' . $e->getMessage());

                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('UserMng.ajax_error'),
                ], 422);
            }
        } else {
            // 2) Multipart file upload (`image` or `photo`)
            $uploadRes = UserAvatarUploadLibrary::processUploadedAvatar($this->request, true);
            if (! $uploadRes['attempted']) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('UserMng.no_file_uploaded'),
                ], 422);
            }
            if (! $uploadRes['ok']) {
                $errPayload = ['success' => false, 'message' => $uploadRes['message']];
                if ($uploadRes['errors'] !== []) {
                    $errPayload['errors'] = $uploadRes['errors'];
                }

                return $this->csrfJsonResponse($errPayload, (int) $uploadRes['status']);
            }
            $newImageName = $uploadRes['fileName'];
        }

        $db = $this->profileModel->db;
        $db->transBegin();

        try {
            $this->profileModel->update((int) $profile->id, ['image' => $newImageName]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                ProfileImageStorage::deleteImageWithThumb($newImageName);

                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('UserMng.ajax_error'),
                ], 500);
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            ProfileImageStorage::deleteImageWithThumb($newImageName);
            log_message('error', 'UserMngProfileController::updateProfileImage DB error: ' . $e->getMessage());

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('UserMng.ajax_error'),
            ], 500);
        }

        if ($oldImageName !== null && $oldImageName !== $newImageName) {
            ProfileImageStorage::deleteImageWithThumb($oldImageName);
        }

        $updatedProfile = $this->profileModel->find((int) $profile->id);
        if ($updatedProfile) {
            $updatedProfile = $this->userModel->enrichProfileImageUrls($updatedProfile);
        }
        $auditHistory = $this->userModel->getUserActivityHistory((int) $user->id, (int) $profile->id, 20);

        return $this->csrfJsonResponse([
            'success'      => true,
            'message'      => lang('UserMng.image_updated_success'),
            'image'        => $newImageName,
            'imagePath'    => ProfileImageStorage::url($newImageName),
            'thumbPath'    => ProfileImageStorage::thumbUrl($newImageName),
            'updated_at'   => $updatedProfile->updated_at ?? null,
            'auditHistory' => $auditHistory,
        ]);
    }

    /**
     * Returns the city/state list for a country code (`GET /usermng/states/(:segment)`).
     *
     * @param string $countryCode ISO2 country code
     * @return ResponseInterface
     */
    public function getStatesByCountry(string $countryCode = ''): ResponseInterface
    {
        $countryCode = strtoupper(trim($countryCode));
        if (! preg_match('/^[A-Z]{2}$/', $countryCode)) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('UserMng.country_code_required'),
            ], 422);
        }

        $states = $countryCode === 'TR'
            ? $this->locationService->getTurkishCities()
            : $this->locationService->getStatesByCountry($countryCode);

        $result = [];
        foreach ($states as $state) {
            $result[] = [
                'id'   => $state['id'],
                'name' => $state['name'] ?? $state['text'] ?? '',
                'text' => $state['text'] ?? $state['name'] ?? '',
            ];
        }

        return $this->csrfJsonResponse(['success' => true, 'states' => $result]);
    }

    /**
     * Updates the admin notes (`POST /usermng/updatenotes/(:num)`).
     * Works safely with either a `profiles.id` or a `user_id`.
     *
     * @param int|string $id `profiles.id` or `user_id`
     * @return ResponseInterface
     */
    public function updateNotes(int|string $id): ResponseInterface
    {
        [$actor, $user, $profile, $guardErr] = $this->resolveManageableTarget($id, 'UserMng.access_denied');
        if ($guardErr !== null || ! $user || ! $profile || ! $actor) {
            return $guardErr ?? $this->failGuardResponse(403, lang('UserMng.access_denied'));
        }

        $input        = UserMngValidation::normalizeInput($this->readJsonOrPostPayload());
        $conflictResp = $this->checkOptimisticConflict($input, $profile, (int) $user->id, true, 'notes');
        if ($conflictResp !== null) {
            return $conflictResp;
        }
        if (! $this->validateData($input, UserMngValidation::notesRules())) {
            $errStr = implode(' ', $this->validator->getErrors());

            return $this->failGuardResponse(422, $errStr ?: lang('UserMng.form_validation_error'), false, (int) $user->id);
        }

        $notes = (string) ($input['notes'] ?? '');
        $this->profileModel->update((int) $profile->id, [
            'notes' => $notes,
        ]);

        $updatedProfile = $this->profileModel->find((int) $profile->id);
        if ($updatedProfile) {
            $updatedProfile = $this->userModel->enrichProfileImageUrls($updatedProfile);
        }
        $auditHistory = $this->userModel->getUserActivityHistory((int) $user->id, (int) $profile->id, 20);

        if ($this->isAjaxRequest()) {
            return $this->csrfJsonResponse([
                'success'      => true,
                'message'      => lang('UserMng.notes_saved_success'),
                'profile'      => $updatedProfile,
                'auditHistory' => $auditHistory,
            ]);
        }

        return $this->editRedirect((int) $user->id, 'notes')->with('success', lang('UserMng.notes_saved_success'));
    }

    /**
     * Saves a dynamic module profile tab for the managed user (`POST /usermng/module-tab/(:num)/(:segment)`).
     *
     * @param int|string $userId Target Shield user ID
     * @param string     $tabKey Module profile tab identifier
     * @return ResponseInterface
     */
    public function saveModuleTab(int|string $userId, string $tabKey = ''): ResponseInterface
    {
        $actor = auth()->user();
        if (! $actor?->can('usermng.action')) {
            return $this->failGuardResponse(403, lang('UserMng.access_denied'));
        }

        $targetUser = $this->userModel->findById((int) $userId);
        if ($targetUser === null) {
            return $this->failGuardResponse(404, lang('UserMng.user_not_found'));
        }

        if (! $this->userModel->canActorManageUser($actor, $targetUser)) {
            return $this->failGuardResponse(403, lang('UserMng.edit_denied'));
        }

        $input  = UserMngValidation::normalizeInput($this->readJsonOrPostPayload());
        $result = ModuleManager::saveProfileTabForUser($tabKey, (int) $userId, $input, 'usermng');
        if (! empty($result['success'])) {
            $this->userModel->logUserActivity('update', (int) $userId, [
                'changes' => [
                    'module_tab_' . $tabKey => [
                        'old' => '-',
                        'new' => 'updated',
                    ],
                ],
            ]);
            $profile                = $this->profileModel->findByUserId((int) $userId);
            $result['auditHistory'] = $this->userModel->getUserActivityHistory(
                (int) $userId,
                $profile ? (int) $profile->id : null,
                20
            );
        }

        if ($this->isAjaxRequest()) {
            if (! empty($result['success'])) {
                return $this->csrfJsonResponse($result);
            }

            $statusCode = (int) ($result['status'] ?? 422);
            if ($statusCode < 400 || $statusCode > 599) {
                $statusCode = 422;
            }

            return $this->csrfJsonResponse($result, $statusCode);
        }

        $flashKey = ! empty($result['success']) ? 'success' : 'error';

        return $this->editRedirect((int) $userId, $tabKey)->with($flashKey, $result['message']);
    }
}
