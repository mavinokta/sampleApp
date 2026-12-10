<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\Profile\Models\ProfileModel;
use Modules\Profile\Services\LocationService;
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
final class UserMngProfileController extends BaseController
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
        $this->locationService = new LocationService();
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
            return $this->response->setStatusCode(403)->setJSON([
                'success' => false,
                'message' => lang('UserMng.access_denied'),
            ]);
        }

        $payload = $this->buildDetailPayload((int) $userId);
        if (! $payload) {
            return $this->response->setStatusCode(404)->setJSON([
                'success' => false,
                'message' => lang('UserMng.user_not_found'),
            ]);
        }

        unset($payload['viewFolder'], $payload['subViewFolder']);
        $payload['success'] = true;
        $this->response->noCache();

        return $this->response->setJSON($payload);
    }

    /**
     * Checks whether the incoming request expects an AJAX / JSON response.
     *
     * @return bool
     */
    protected function isAjaxRequest(): bool
    {
        return $this->request->isAJAX()
            || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
    }

    /**
     * Returns JSON on AJAX requests or redirects back with a flash error message.
     *
     * @param int    $status  HTTP status code for AJAX response
     * @param string $message Localized feedback message
     * @return ResponseInterface
     */
    private function respondFail(int $status, string $message): ResponseInterface
    {
        if ($this->isAjaxRequest()) {
            return $this->response->setStatusCode($status)->setJSON(['success' => false, 'message' => $message]);
        }

        return redirect()->back()->with('error', $message);
    }

    /**
     * Updates the user's basic profile details (and the uploaded image, if any) (`POST /usermng/updateprofile/(:num)`).
     *
     * @param int|string $id `profiles.id` or `user_id`
     * @return ResponseInterface
     */
    public function updateProfile(int|string $id): ResponseInterface
    {
        $actor = auth()->user();
        if (! $actor?->can('usermng.action')) {
            return $this->respondFail(403, lang('UserMng.edit_denied'));
        }

        [$user, $profile] = $this->userModel->resolveUserAndProfile($id, true);
        if (! $user || ! $profile) {
            return $this->respondFail(404, lang('UserMng.profile_not_found'));
        }

        if (! $this->userModel->canActorManageUser($actor, $user)) {
            return $this->respondFail(403, lang('UserMng.edit_denied'));
        }

        $input = UserMngValidation::normalizeInput($this->request->getPost() ?: []);

        // Optimistic Concurrency Control (409 Conflict)
        $expectedUpdatedAt = (string) ($input['expected_updated_at'] ?? $input['expectedUpdatedAt'] ?? '');
        $currentUpdatedAt  = (string) ($profile->updated_at ?? '');
        if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
            $conflictMsg = lang('UserMng.optimistic_conflict');

            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(409)->setJSON([
                    'success'  => false,
                    'conflict' => true,
                    'message'  => $conflictMsg,
                    'profile'  => $this->userModel->enrichProfileImageUrls($profile),
                ]);
            }

            return redirect()->back()->with('error', $conflictMsg);
        }

        $genderOptions = $this->userModel->getGenderOptions();
        $genderCodes   = array_map(static fn ($opt) => (string) ($opt['code'] ?? ''), $genderOptions);
        $rules         = UserMngValidation::profileUpdateRules($genderCodes);

        if (! $this->validateData($input, $rules)) {
            $errors = $this->validator->getErrors();
            $errStr = is_array($errors) ? implode(' ', $errors) : (string) $errors;
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => $errStr ?: lang('UserMng.form_validation_error'),
                    'errors'  => $errors,
                ]);
            }

            return redirect()->back()->withInput()->with('error', $errStr)->with('errors', $errors);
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

                return $this->response->setStatusCode($uploadRes['status'])->setJSON($errPayload);
            }

            return redirect()->back()->withInput()->with('error', $uploadRes['message']);
        }
        $newImageName = $uploadRes['fileName'];

        $db = $this->profileModel->db;
        $db->transBegin();

        try {
            $profileNationality = (string) ($input['nationality'] ?? '');
            if ($profileNationality === '') {
                $profileNationality = (string) ($input['country'] ?? '');
            }

            $firstName = (string) ($input['first_name'] ?? '');
            $lastName  = (string) ($input['last_name'] ?? '');

            $profileData = [
                'first_name'         => $firstName,
                'last_name'          => $lastName,
                'full_name'          => trim($firstName . ' ' . $lastName),
                'phone_country_code' => ($input['phone_country_code'] ?? '') !== '' ? $input['phone_country_code'] : null,
                'phone'              => ($input['phone'] ?? '') !== '' ? $input['phone'] : null,
                'age'                => ($input['age'] ?? '') !== '' ? (int) $input['age'] : null,
                'gender'             => ($input['gender'] ?? '') !== '' ? $input['gender'] : null,
                'country'            => ($input['country'] ?? '') !== '' ? $input['country'] : null,
                'city'               => ($input['city'] ?? '') !== '' ? $input['city'] : null,
                'nationality'        => $profileNationality !== '' ? $profileNationality : null,
            ];

            if ($newImageName !== null) {
                $profileData['image'] = $newImageName;
            }

            $this->profileModel->update((int) $profile->id, $profileData);

            // User active status (prevent deactivating your own account)
            $oldActive = (int) ($user->active ?? 0);
            $newActive = (! empty($input['active']) && $input['active'] !== '0' && $input['active'] !== 'false') ? 1 : 0;
            if ((int) $user->id === (int) auth()->id() && $newActive === 0) {
                $newActive = 1;
            }

            if ($oldActive !== $newActive) {
                $this->userModel->update((int) $user->id, ['active' => $newActive]);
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
                    return $this->response->setStatusCode(500)->setJSON([
                        'success' => false,
                        'message' => lang('UserMng.ajax_error'),
                    ]);
                }

                return redirect()->back()->with('error', lang('UserMng.ajax_error'));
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
                return $this->response->setJSON([
                    'success'      => true,
                    'message'      => lang('UserMng.profile_update_success'),
                    'profile'      => $updatedProfile,
                    'user'         => [
                        'id'                     => (int) $user->id,
                        'username'               => (string) ($user->username ?? ''),
                        'email'                  => $this->userModel->resolveUserEmailById((int) $user->id),
                        'active'                 => (bool) $newActive,
                        'is_self'                => ((int) $user->id === (int) (auth()->id() ?? 0)),
                        'can_edit'               => true,
                        'is_readonly'            => false,
                        'can_manage_permissions' => $actor->can('rolemng.action'),
                    ],
                    'auditHistory' => $auditHistory,
                ]);
            }

            return redirect()->back()->with('success', lang('UserMng.profile_update_success'));
        } catch (\Throwable $e) {
            $db->transRollback();
            if ($newImageName !== null) {
                ProfileImageStorage::deleteImageWithThumb($newImageName);
            }
            log_message('error', 'UserMngProfileController::updateProfile error: ' . $e->getMessage());

            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(500)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.ajax_error'),
                ]);
            }

            return redirect()->back()->with('error', lang('UserMng.ajax_error'));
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
        $actor = auth()->user();
        if (! $actor?->can('usermng.action')) {
            return $this->response->setStatusCode(403)->setJSON([
                'success' => false,
                'message' => lang('UserMng.access_denied'),
            ]);
        }

        [$user, $profile] = $this->userModel->resolveUserAndProfile($id, true);

        if (! $user || ! $profile) {
            return $this->response->setStatusCode(404)->setJSON([
                'success' => false,
                'message' => lang('UserMng.profile_not_found'),
            ]);
        }

        if (! $this->userModel->canActorManageUser($actor, $user)) {
            return $this->response->setStatusCode(403)->setJSON([
                'success' => false,
                'message' => lang('UserMng.edit_denied'),
            ]);
        }

        $oldImageName = ! empty($profile->image) ? (string) $profile->image : null;
        $newImageName = null;

        // 1) Base64 camera capture (JSON or POST)
        $contentType = $this->request->getHeaderLine('Content-Type');
        $jsonBody    = str_contains($contentType, 'application/json') ? ($this->request->getJSON(true) ?? []) : [];
        $base64Data  = (string) ($jsonBody['image_base64'] ?? $this->request->getPost('image_base64') ?? '');

        if ($base64Data !== '') {
            try {
                $newImageName = ProfileImageStorage::storeBase64Image($base64Data);
            } catch (\Throwable $e) {
                log_message('error', 'UserMngProfileController::updateProfileImage base64 error: ' . $e->getMessage());

                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.ajax_error'),
                ]);
            }
        } else {
            // 2) Multipart file upload (`image` or `photo`)
            $uploadRes = UserAvatarUploadLibrary::processUploadedAvatar($this->request, true);
            if (! $uploadRes['attempted']) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.no_file_uploaded'),
                ]);
            }
            if (! $uploadRes['ok']) {
                $errPayload = ['success' => false, 'message' => $uploadRes['message']];
                if ($uploadRes['errors'] !== []) {
                    $errPayload['errors'] = $uploadRes['errors'];
                }

                return $this->response->setStatusCode($uploadRes['status'])->setJSON($errPayload);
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

                return $this->response->setStatusCode(500)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.ajax_error'),
                ]);
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            ProfileImageStorage::deleteImageWithThumb($newImageName);
            log_message('error', 'UserMngProfileController::updateProfileImage DB error: ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => lang('UserMng.ajax_error'),
            ]);
        }

        if ($oldImageName !== null && $oldImageName !== $newImageName) {
            ProfileImageStorage::deleteImageWithThumb($oldImageName);
        }

        $updatedProfile = $this->profileModel->find((int) $profile->id);
        if ($updatedProfile) {
            $updatedProfile = $this->userModel->enrichProfileImageUrls($updatedProfile);
        }
        $auditHistory = $this->userModel->getUserActivityHistory((int) $user->id, (int) $profile->id, 20);

        return $this->response->setJSON([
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
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => lang('UserMng.country_code_required'),
            ]);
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

        return $this->response->setJSON(['success' => true, 'states' => $result]);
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
        $actor = auth()->user();
        if (! $actor?->can('usermng.action')) {
            return $this->respondFail(403, lang('UserMng.access_denied'));
        }

        [$user, $profile] = $this->userModel->resolveUserAndProfile($id, true);
        if (! $user || ! $profile) {
            return $this->respondFail(404, lang('UserMng.profile_not_found'));
        }

        if (! $this->userModel->canActorManageUser($actor, $user)) {
            return $this->respondFail(403, lang('UserMng.edit_denied'));
        }

        $input             = UserMngValidation::normalizeInput($this->request->getPost() ?: []);
        $expectedUpdatedAt = (string) ($input['expected_updated_at'] ?? $input['expectedUpdatedAt'] ?? '');
        $currentUpdatedAt  = (string) ($profile->updated_at ?? '');
        if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
            $conflictMsg = lang('UserMng.optimistic_conflict');
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(409)->setJSON([
                    'success'   => false,
                    'conflict'  => true,
                    'message'   => $conflictMsg,
                    'updatedAt' => $currentUpdatedAt,
                    'profile'   => $this->userModel->enrichProfileImageUrls($profile),
                ]);
            }

            return redirect()->back()->with('active_tab', 'notes')->with('error', $conflictMsg);
        }
        if (! $this->validateData($input, UserMngValidation::notesRules())) {
            $errStr = implode(' ', $this->validator->getErrors());
            return $this->respondFail(422, $errStr ?: lang('UserMng.form_validation_error'));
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
            return $this->response->setJSON([
                'success'      => true,
                'message'      => lang('UserMng.notes_saved_success'),
                'profile'      => $updatedProfile,
                'auditHistory' => $auditHistory,
            ]);
        }

        return redirect()->back()->with('active_tab', 'notes')->with('success', lang('UserMng.notes_saved_success'));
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
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(403)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.access_denied'),
                ]);
            }

            return redirect()->back()->with('error', lang('UserMng.access_denied'));
        }

        $targetUser = $this->userModel->findById((int) $userId);
        if ($targetUser === null) {
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.user_not_found'),
                ]);
            }

            return redirect()->back()->with('error', lang('UserMng.user_not_found'));
        }

        if (! $this->userModel->canActorManageUser($actor, $targetUser)) {
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(403)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.edit_denied'),
                ]);
            }

            return redirect()->back()->with('error', lang('UserMng.edit_denied'));
        }

        $contentType = $this->request->getHeaderLine('Content-Type');
        $rawInput    = str_contains($contentType, 'application/json')
            ? ($this->request->getJSON(true) ?? [])
            : ($this->request->getPost() ?: []);
        $input       = UserMngValidation::normalizeInput($rawInput);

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
            return $this->response->setJSON($result);
        }

        if (! empty($result['success'])) {
            return redirect()->back()->with('active_tab', $tabKey)->with('success', $result['message']);
        }

        return redirect()->back()->with('active_tab', $tabKey)->with('error', $result['message']);
    }
}
