<?php

declare(strict_types=1);

namespace Modules\Profile\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Profile\Libraries\ProfileAuditAndIdentityLibrary;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\Profile\Libraries\ProfileSecurityLifecycleLibrary;
use Modules\Profile\Libraries\ProfileViewPayloadLibrary;
use Modules\Profile\Models\ProfileModel;
use Modules\Profile\Models\UserEmailVerificationModel;
use Modules\Profile\Services\LocationService;
use Modules\Profile\Services\ProfileService;
use Modules\Profile\Validation\ProfileValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\UserMng\Models\UserModel;
use Psr\Log\LoggerInterface;

/**
 * ProfileController (Biblio Gold Standard User Profile, Avatar, Password & Location Controller)
 */
final class ProfileController extends WebBaseController
{
    /**
     * Profile database model instance.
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
     * Email verification and Google link model instance.
     *
     * @var UserEmailVerificationModel
     */
    protected UserEmailVerificationModel $verificationModel;

    /**
     * View root folder name.
     *
     * @var string
     */
    protected string $viewFolder = 'profile';

    /**
     * Active sub-view folder name.
     *
     * @var string
     */
    protected string $subViewFolder = 'profile';

    /**
     * Profile data normalization service instance.
     *
     * @var ProfileService
     */
    protected ProfileService $profileService;

    /**
     * Country, city, and state lookup service instance.
     *
     * @var LocationService
     */
    protected LocationService $locationService;

    /**
     * Shared view payload builder library instance.
     *
     * @var ProfileViewPayloadLibrary
     */
    protected ProfileViewPayloadLibrary $payloadLibrary;

    /**
     * Initializes the controller and instantiates Profile models, services, and helpers.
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

        $this->profileModel       = new ProfileModel();
        $this->userModel          = new UserModel();
        $this->verificationModel  = new UserEmailVerificationModel();
        $this->profileService     = service('profileService');
        $this->locationService    = service('locationService');
        $this->payloadLibrary     = new ProfileViewPayloadLibrary();
    }

    /**
     * Checks whether the current request expects a JSON response.
     *
     * @return bool
     */
    protected function wantsJson(): bool
    {
        return $this->wantsJsonResponse();
    }

    /**
     * Returns a non-cacheable JSON response enriched with rotated `X-CSRF-TOKEN` metadata.
     *
     * @param array<string, mixed> $payload    JSON payload array
     * @param int                  $statusCode HTTP status code
     *
     * @return ResponseInterface
     */
    protected function jsonResponse(array $payload, int $statusCode = 200): ResponseInterface
    {
        $hash                = csrf_hash();
        $payload['csrfName'] = csrf_token();
        $payload['csrfHash'] = $hash;

        $this->response->noCache();
        $this->response->setHeader(csrf_header(), $hash);

        return $this->response->setStatusCode($statusCode)->setJSON($payload);
    }

    /**
     * Returns an unauthenticated JSON 401 or login redirect response.
     *
     * @return ResponseInterface
     */
    protected function unauthenticatedResponse(): ResponseInterface
    {
        if ($this->wantsJson()) {
            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.please_login')], 401);
        }

        return redirect()->to(site_url('login'))->with('error', lang('Profile.please_login'));
    }

    /**
     * Returns an explicit RBAC refusal (`403 FORBIDDEN` JSON or SSR dashboard redirect).
     *
     * @param string|null $message     Optional localized error message
     * @param string      $querySuffix Optional redirect suffix for profile SSR errors
     *
     * @return ResponseInterface
     */
    protected function forbiddenResponse(?string $message = null, string $querySuffix = ''): ResponseInterface
    {
        $msg = $message ?? lang('Profile.no_access');
        if ($this->wantsJson()) {
            return $this->jsonResponse([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => $msg,
            ], 403);
        }

        $target = $querySuffix !== '' ? site_url('profile') . $querySuffix : site_url('dashboard');

        return redirect()->to($target)->with('error', $msg);
    }

    /**
     * Generates a unified JSON (Vue 3 SPA / Alpine AJAX) or classic Form Redirect response.
     *
     * @param bool                 $success     Whether the operation succeeded
     * @param string               $message     Feedback message
     * @param int                  $statusCode  HTTP status code
     * @param string               $querySuffix Optional query string suffix for redirect
     * @param array<string, mixed> $extraJson   Additional JSON fields
     *
     * @return ResponseInterface
     */
    protected function respondOrRedirect(bool $success, string $message, int $statusCode = 200, string $querySuffix = '?tab=security', array $extraJson = []): ResponseInterface
    {
        if ($this->wantsJson()) {
            return $this->jsonResponse(array_merge([
                'success' => $success,
                'message' => $message,
            ], $extraJson), $statusCode);
        }

        return redirect()->to(site_url('profile') . $querySuffix)->with($success ? 'success' : 'error', $message);
    }

    /**
     * Builds the full profile view payload for both SSR (`profile()`) and CSR (`apiData()`).
     *
     * @return array<string, mixed>|null
     */
    protected function buildProfileViewPayload(): ?array
    {
        $pendingVerifyToken = trim((string) ($this->request->getGet('verify_token') ?? ''));

        return $this->payloadLibrary->buildPayload(
            $this->profileModel,
            $this->locationService,
            $this->userAccount,
            $this->viewFolder,
            $this->subViewFolder,
            $pendingVerifyToken
        );
    }

    /**
     * Returns a fresh CSRF token for the Profile Vue 3 HTTP client (`GET /profile/csrf`).
     *
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAccess']) {
            return $this->forbiddenResponse();
        }

        return $this->jsonResponse([
            'status'     => 'success',
            'success'    => true,
            'tokenName'  => csrf_token(),
            'headerName' => csrf_header(),
            'hash'       => csrf_hash(),
        ]);
    }

    /**
     * Returns up-to-date profile data as JSON for Vue 3 SPA stale-while-revalidate (`GET /profile/api/data`).
     *
     * @return ResponseInterface
     */
    public function apiData(): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAccess']) {
            return $this->forbiddenResponse();
        }

        $payload = $this->buildProfileViewPayload();
        if (! $payload) {
            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.user_not_found')], 404);
        }

        return $this->jsonResponse([
            'success'            => true,
            'profile'            => $payload['profile'],
            'user'               => $payload['userData'],
            'userEmail'          => $payload['userEmail'],
            'google'             => $payload['googleData'],
            'allCountries'       => $payload['allCountries'],
            'cities'             => $payload['cities'],
            'phoneCodes'         => $payload['phoneCodes'] ?? [],
            'genderOptions'      => $payload['yxlOptions']['gender'] ?? [],
            'moduleProfileTabs'  => $payload['moduleProfileTabs'],
            'auditHistory'       => $payload['auditHistory'],
            'loginHistory'       => $payload['loginHistory'] ?? [],
            'activeDevices'      => $payload['activeDevices'] ?? [],
            'rememberTokenCount' => $payload['rememberTokenCount'] ?? 0,
            'marketingConsent'   => $payload['marketingConsent'] ?? false,
            'canAction'          => $payload['canAction'] ?? false,
            'canViewDetails'     => $payload['canViewDetails'] ?? false,
            'isSuperAdmin'          => $payload['isSuperAdmin'] ?? false,
            'isMagicLogin'          => $payload['isMagicLogin'] ?? false,
            'hasLocalPassword'      => $payload['hasLocalPassword'] ?? true,
            'googleOAuthConfigured' => $payload['googleOAuthConfigured'] ?? false,
            'pendingVerifyToken'    => $payload['pendingVerifyToken'] ?? '',
        ]);
    }

    /**
     * Renders the Dual-Engine Profile view (`GET /profile`).
     *
     * @return ResponseInterface|string
     */
    public function profile(): ResponseInterface|string
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAccess']) {
            return $this->forbiddenResponse();
        }

        $this->response->noCache();
        $this->subViewFolder = 'profile';
        $payload             = $this->buildProfileViewPayload();

        if (! $payload) {
            return redirect()->to(site_url('login'))->with('error', lang('Profile.user_not_found'));
        }

        return $this->render("Modules\\Profile\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", $payload);
    }

    /**
     * Updates the authenticated user's profile fields with optimistic concurrency checking (`POST /profile/update`).
     *
     * @return ResponseInterface
     */
    public function updateProfile(): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenResponse(null, '');
        }

        $userId  = (int) auth()->id();
        $profile = $this->profileModel->findByUserId($userId);

        if (! $profile) {
            return $this->respondOrRedirect(false, lang('Profile.profile_not_found'), 404, '');
        }

        // Optimistic Concurrency Check (`expected_updated_at` / `expectedUpdatedAt`)
        $expectedUpdatedAt = trim((string) (
            $this->request->getPost('expected_updated_at')
            ?? $this->request->getPost('expectedUpdatedAt')
            ?? ''
        ));
        $currentUpdatedAt  = trim((string) ($profile->updated_at ?? ''));
        if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
            if ($this->wantsJson()) {
                return $this->jsonResponse([
                    'success'    => false,
                    'conflict'   => true,
                    'error_code' => 'STALE_DATA',
                    'message'    => lang('Profile.conflict_error'),
                    'profile'    => $this->profileModel->formatForClient($profile),
                ], 409);
            }

            return redirect()->to(site_url('profile'))->with('error', lang('Profile.conflict_error'));
        }

        $genderOptions  = $this->payloadLibrary->getGenderOptions();
        $allowedGenders = array_values(array_filter(array_map(static fn ($opt) => (string) ($opt['code'] ?? ''), $genderOptions)));
        $rules          = ProfileValidation::rules($allowedGenders ?: ['male', 'female']);
        $normalizedPost = ProfileValidation::normalizeInput($this->request->getPost() ?: []);

        if (! $this->validateData($normalizedPost, $rules)) {
            $errors = $this->validator->getErrors();
            if ($this->wantsJson()) {
                return $this->jsonResponse([
                    'success' => false,
                    'message' => implode(' ', $errors) ?: lang('Profile.form_error'),
                    'errors'  => $errors,
                ], 422);
            }

            return redirect()->to(site_url('profile'))->withInput()->with('errors', $errors)->with('error', lang('Profile.form_error'));
        }

        $db = $this->profileModel->db;
        $db->transBegin();

        try {
            $profileData = $this->profileService->prepareProfileData($normalizedPost, $profile);
            $this->profileModel->update($profile->id, $profileData);

            if ($db->transStatus() === false) {
                $db->transRollback();

                throw new \RuntimeException('Database transaction failed while updating profile.');
            }
            $db->transCommit();

            $freshProfile = $this->profileModel->formatForClient($this->profileModel->find($profile->id));
            $auditHistory = $flags['canViewDetails'] ? $this->profileModel->getActivityHistory((int) $profile->id, 15) : [];

            return $this->respondOrRedirect(true, lang('Profile.profile_update_success'), 200, '', [
                'profile'      => $freshProfile,
                'auditHistory' => $auditHistory,
            ]);
        } catch (\Throwable $e) {
            if ($db->transStatus() !== false) {
                $db->transRollback();
            }
            log_message('error', '[Profile] updateProfile failed for user {uid}: {msg}', ['uid' => $userId, 'msg' => $e->getMessage()]);

            if ($this->wantsJson()) {
                return $this->jsonResponse(['success' => false, 'message' => lang('Profile.profile_update_error')], 500);
            }

            return redirect()->to(site_url('profile'))->withInput()->with('error', lang('Profile.profile_update_error'));
        }
    }

    /**
     * Updates the authenticated user's profile avatar image (`POST /profile/updateProfileImage`).
     * Explicitly distinguishes PHP upload size limit errors (`UPLOAD_ERR_INI_SIZE`/`UPLOAD_ERR_FORM_SIZE`).
     *
     * @return ResponseInterface
     */
    public function updateProfileImage(): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenResponse(null, '');
        }

        $userId  = (int) auth()->id();
        $profile = $this->profileModel->findByUserId($userId);

        if (! $profile) {
            return $this->respondOrRedirect(false, lang('Profile.profile_not_found'), 404, '');
        }

        $oldImage      = (string) ($profile->image ?? '');
        $newName       = null;
        $webcamDataUrl = trim((string) ($this->request->getPost('webcam_image') ?? ''));
        $file          = $this->request->getFile('image');

        if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return $this->respondOrRedirect(false, lang('Profile.camera_modal.err_file_size'), 422, '');
            }
            if (! $file->isValid() || $file->hasMoved()) {
                return $this->respondOrRedirect(false, lang('Profile.invalid_file_upload'), 422, '');
            }
            if (! $this->validateData([], ProfileValidation::imageRules())) {
                $errMsg = $this->validator->getError('image') ?: lang('Profile.invalid_file_upload');

                return $this->respondOrRedirect(false, $errMsg, 422, '');
            }
            if (! ProfileImageStorage::ensureDirectory()) {
                return $this->respondOrRedirect(false, lang('Profile.image_save_failed'), 500, '');
            }
            $candidateName = $file->getRandomName();
            if (! $file->move(ProfileImageStorage::path(), $candidateName)) {
                return $this->respondOrRedirect(false, lang('Profile.image_save_failed'), 500, '');
            }
            if (! ProfileImageStorage::isValidImageFile(ProfileImageStorage::path($candidateName))
                || ! ProfileImageStorage::optimizeOriginal($candidateName)
            ) {
                ProfileImageStorage::delete($candidateName);

                return $this->respondOrRedirect(false, lang('Profile.invalid_file_upload'), 422, '');
            }
            ProfileImageStorage::makeThumb($candidateName, false, true);
            $newName = $candidateName;
        } elseif ($webcamDataUrl !== '') {
            $newName = ProfileImageStorage::saveBase64Snapshot($webcamDataUrl);
            if ($newName === null) {
                return $this->respondOrRedirect(false, lang('Profile.invalid_file_upload'), 422, '');
            }
        } else {
            return $this->respondOrRedirect(false, lang('Profile.invalid_file_upload'), 422, '');
        }

        $db = $this->profileModel->db;
        $db->transBegin();

        try {
            $this->profileModel->update($profile->id, ['image' => $newName]);
            if ($db->transStatus() === false) {
                $db->transRollback();
                ProfileImageStorage::delete($newName);

                throw new \RuntimeException('Database transaction failed while updating profile image.');
            }
            $db->transCommit();

            if ($oldImage !== '' && $oldImage !== $newName) {
                ProfileImageStorage::delete($oldImage);
            }

            $freshProfile = $this->profileModel->formatForClient($this->profileModel->find($profile->id));
            $auditHistory = $flags['canViewDetails'] ? $this->profileModel->getActivityHistory((int) $profile->id, 15) : [];

            return $this->respondOrRedirect(true, lang('Profile.image_updated_success'), 200, '', [
                'image'        => $newName,
                'imagePath'    => ProfileImageStorage::url($newName),
                'thumbPath'    => ProfileImageStorage::thumbUrl($newName),
                'updated_at'   => $freshProfile->updated_at ?? null,
                'auditHistory' => $auditHistory,
            ]);
        } catch (\Throwable $e) {
            if ($db->transStatus() !== false) {
                $db->transRollback();
            }
            ProfileImageStorage::delete($newName);
            log_message('error', '[Profile] updateProfileImage failed for user {uid}: {msg}', ['uid' => $userId, 'msg' => $e->getMessage()]);

            return $this->respondOrRedirect(false, lang('Profile.image_upload_failed'), 500, '');
        }
    }

    /**
     * Changes the authenticated user's password after verifying the current password (`POST /profile/changePassword`).
     *
     * @return ResponseInterface
     */
    public function changePassword(): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAction']) {
            return $this->forbiddenResponse(null, '?tab=security');
        }

        $userId          = (int) auth()->id();
        $isMagicLogin    = (bool) session()->getTempdata('magicLogin');
        $hasLocalPwd     = ProfileAuditAndIdentityLibrary::hasLocalPassword($this->profileModel->db, $userId);
        $skipCurrentPwd  = $isMagicLogin || ! $hasLocalPwd;

        $currentPassword = (string) ($this->request->getPost('currentPassword') ?? $this->request->getPost('current_password') ?? '');
        $newPassword     = (string) ($this->request->getPost('newPassword') ?? $this->request->getPost('new_password') ?? '');
        $confirmPassword = (string) ($this->request->getPost('confirmPassword') ?? $this->request->getPost('new_password_confirm') ?? $this->request->getPost('confirm_password') ?? '');

        $validationData = [
            'currentPassword' => $currentPassword,
            'newPassword'     => $newPassword,
            'confirmPassword' => $confirmPassword,
        ];

        if (! $this->validateData($validationData, ProfileValidation::passwordRules($skipCurrentPwd))) {
            $errors   = $this->validator->getErrors();
            $errorMsg = $errors ? implode(', ', $errors) : lang('Profile.validation_error');

            return $this->respondOrRedirect(false, $errorMsg, 422, '?tab=security', ['errors' => $errors]);
        }

        $user = $this->userModel->find($userId);
        if (! $user) {
            return $this->respondOrRedirect(false, lang('Profile.user_not_found'), 404, '?tab=security');
        }

        if (! $skipCurrentPwd && ! $this->verificationModel->verifyUserCurrentPassword($userId, $currentPassword)) {
            return $this->respondOrRedirect(false, lang('Profile.current_password_incorrect'), 422, '?tab=security');
        }

        $passwordCheck = service('passwords')->check($newPassword, $user);
        if (! $passwordCheck->isOK()) {
            return $this->respondOrRedirect(false, $passwordCheck->reason(), 422, '?tab=security');
        }

        try {
            $user->password = $newPassword;
            $this->userModel->save($user);
            ProfileSecurityLifecycleLibrary::hardenAfterCredentialChange($userId, $user, $this->verificationModel, true);

            if ($isMagicLogin) {
                session()->removeTempdata('magicLogin');
            }

            $profile = $this->profileModel->findByUserId($userId);
            if ($profile) {
                $this->profileModel->logSecurityEvent((int) $profile->id, 'password_changed', [
                    'changes' => [
                        'password' => ['old' => '********', 'new' => lang('Profile.password_masked_updated')],
                    ],
                ]);
            }

            $auditHistory = ($flags['canViewDetails'] && $profile)
                ? $this->profileModel->getActivityHistory((int) $profile->id, 15)
                : [];

            return $this->respondOrRedirect(true, lang('Profile.password_update_success'), 200, '?tab=security', [
                'hasLocalPassword' => true,
                'auditHistory'     => $auditHistory,
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[Profile] changePassword failed for user {uid}: {msg}', ['uid' => $userId, 'msg' => $e->getMessage()]);

            return $this->respondOrRedirect(false, lang('Profile.password_update_error'), 500, '?tab=security');
        }
    }

    /**
     * Returns countries matching an optional search query (`GET /profile/countries`).
     *
     * @return ResponseInterface
     */
    public function getCountries(): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAccess']) {
            return $this->forbiddenResponse();
        }

        $this->response->noCache();
        $search  = $this->request->getGet('search');
        $results = $this->locationService->getCountries(is_string($search) ? $search : null);

        if (empty($results)) {
            return $this->jsonResponse(['error' => lang('Profile.countries_load_error')], 404);
        }

        return $this->jsonResponse(['results' => $results, 'pagination' => ['more' => false]]);
    }

    /**
     * Returns cities for a given country code (`GET /profile/cities/(:segment)`).
     *
     * @param string $countryCode ISO-2 country code
     *
     * @return ResponseInterface
     */
    public function getCities(string $countryCode = ''): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAccess']) {
            return $this->forbiddenResponse();
        }

        if ($countryCode === '') {
            return $this->jsonResponse(['error' => lang('Profile.country_code_required')], 400);
        }
        $search  = $this->request->getGet('search');
        $results = $this->locationService->getCities($countryCode, is_string($search) ? $search : null);

        if (empty($results)) {
            return $this->jsonResponse(['error' => lang('Profile.cities_load_error')], 404);
        }

        return $this->jsonResponse(['results' => $results, 'pagination' => ['more' => false]]);
    }

    /**
     * Returns the city/state list of a country for the profile city selector (`GET /profile/states/(:segment)`).
     *
     * @param string $countryCode ISO-2 country code
     *
     * @return ResponseInterface
     */
    public function getStates(string $countryCode = ''): ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return $this->unauthenticatedResponse();
        }
        $flags = ProfileViewPayloadLibrary::resolveActorFlags(auth()->user());
        if (! $flags['canAccess']) {
            return $this->forbiddenResponse();
        }

        $countryCode = strtoupper(trim($countryCode));
        if (! preg_match('/^[A-Z]{2}$/', $countryCode)) {
            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.country_code_required')], 422);
        }

        return $this->jsonResponse([
            'success' => true,
            'states'  => $this->payloadLibrary->formatStates($this->locationService, $countryCode),
        ]);
    }
}
