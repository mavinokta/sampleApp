<?php

declare(strict_types=1);

namespace Modules\Profile\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Libraries\GoogleOAuthLibrary;
use Modules\Profile\Libraries\ProfileAuditAndIdentityLibrary;
use Modules\Profile\Libraries\ProfileViewPayloadLibrary;
use Modules\Profile\Libraries\UserDeviceTracker;
use Modules\Profile\Models\ProfileModel;
use Modules\Profile\Models\UserEmailVerificationModel;
use Modules\Profile\Validation\ProfileValidation;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\UserMng\Models\UserModel;
use Psr\Log\LoggerInterface;

/**
 * ProfileSecurityController (Biblio Gold Standard Security, OAuth, Dynamic Tab & KVKK/GDPR Controller)
 *
 * Handles Email Change & 6-Digit Verification (with Sudo Mode protection), Google OAuth 2.0 Link/Unlink,
 * Dynamic Module Profile Tab saves, and KVKK/GDPR security endpoints for the Profile module.
 */
final class ProfileSecurityController extends BaseController
{
    /** @var ProfileModel */
    protected ProfileModel $profileModel;

    /** @var UserEmailVerificationModel */
    protected UserEmailVerificationModel $verificationModel;

    /** @var GoogleOAuthLibrary */
    protected GoogleOAuthLibrary $googleOAuth;

    /** @var ProfileViewPayloadLibrary */
    protected ProfileViewPayloadLibrary $payloadLibrary;

    /**
     * Initializes the controller and instantiates Profile, Verification, and OAuth helpers.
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

        $this->profileModel      = new ProfileModel();
        $this->verificationModel = new UserEmailVerificationModel();
        $this->googleOAuth       = new GoogleOAuthLibrary();
        $this->payloadLibrary    = new ProfileViewPayloadLibrary();
    }

    /**
     * Checks whether the current request expects a JSON response.
     *
     * @return bool
     */
    protected function wantsJson(): bool
    {
        return $this->request->isAJAX()
            || ($this->request->hasHeader('X-Requested-With') && $this->request->header('X-Requested-With')->getValue() === 'XMLHttpRequest')
            || str_contains(strtolower($this->request->getHeaderLine('Accept')), 'application/json');
    }

    /**
     * Extracts incoming request parameters from JSON body or form POST data.
     *
     * @return array<string, mixed>
     */
    protected function extractInputPayload(): array
    {
        $contentType = strtolower($this->request->getHeaderLine('Content-Type'));
        if ($this->request->is('json') || str_contains($contentType, 'application/json')) {
            return (array) ($this->request->getJSON(true) ?? []);
        }

        return (array) ($this->request->getPost() ?? []);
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
     * Returns an explicit RBAC refusal (`403 FORBIDDEN` JSON or SSR redirect).
     *
     * @param string|null $message     Optional localized error message
     * @param string      $querySuffix Optional query suffix on `/profile`
     *
     * @return ResponseInterface
     */
    protected function forbiddenResponse(?string $message = null, string $querySuffix = '?tab=security'): ResponseInterface
    {
        $msg = $message ?? lang('Profile.no_access');
        if ($this->wantsJson()) {
            return $this->jsonResponse(['success' => false, 'error_code' => 'FORBIDDEN', 'message' => $msg], 403);
        }

        return redirect()->to(site_url('profile') . $querySuffix)->with('error', $msg);
    }

    /**
     * Resolves the authenticated Shield user and enforces the required `profile.*` capability.
     *
     * @param string $flagKey     Required RBAC flag (`canAccess`, `canViewDetails`, `canAction`)
     * @param string $querySuffix Redirect suffix for SSR error flashes
     *
     * @return array{0: ?object, 1: array<string, bool>, 2: ?ResponseInterface}
     */
    protected function resolveAuthorizedContext(string $flagKey = 'canAction', string $querySuffix = '?tab=security'): array
    {
        $user = auth()->user();
        if (! $user) {
            return [null, [], $this->unauthenticatedResponse()];
        }

        $flags = ProfileViewPayloadLibrary::resolveActorFlags($user);
        if (empty($flags[$flagKey])) {
            return [$user, $flags, $this->forbiddenResponse(null, $querySuffix)];
        }

        return [$user, $flags, null];
    }

    /**
     * Generates a unified JSON or SSR Redirect response.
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
            return $this->jsonResponse(array_merge(['success' => $success, 'message' => $message], $extraJson), $statusCode);
        }

        return redirect()->to(site_url('profile') . $querySuffix)->with($success ? 'success' : 'error', $message);
    }

    /**
     * Logs a security-related profile event and returns updated audit history when permitted.
     *
     * @param int                  $userId         Shield user ID
     * @param string               $eventKey       Security event identifier
     * @param array<string, mixed> $changes        Diff metadata array
     * @param bool                 $canViewDetails Whether `profile.view` allows returning history
     *
     * @return list<array<string, mixed>>
     */
    protected function recordSecurityAudit(int $userId, string $eventKey, array $changes, bool $canViewDetails): array
    {
        $profile = $this->profileModel->findByUserId($userId);
        if (! $profile) {
            return [];
        }

        $this->profileModel->logSecurityEvent((int) $profile->id, $eventKey, ['changes' => $changes]);

        return $canViewDetails ? $this->profileModel->getActivityHistory((int) $profile->id, 15) : [];
    }

    /**
     * Finalizes a verified email change by revoking other devices, recording audit history, and returning response.
     *
     * @param object $verified       Verified token/code row (`user_id`, `current_email`, `new_email`)
     * @param bool   $canViewDetails Whether `profile.view` allows returning history
     *
     * @return ResponseInterface
     */
    protected function finalizeVerifiedEmailChange(object $verified, bool $canViewDetails): ResponseInterface
    {
        $uid = (int) $verified->user_id;
        UserDeviceTracker::revokeAllOtherDevices($uid);
        $auditHistory = $this->recordSecurityAudit(
            $uid,
            'email_changed',
            ['email' => ['old' => (string) ($verified->current_email ?? ''), 'new' => (string) $verified->new_email]],
            $canViewDetails
        );

        return $this->respondOrRedirect(true, lang('Profile.profile_page.email_verified'), 200, '?tab=security', [
            'new_email'    => $verified->new_email,
            'auditHistory' => $auditHistory,
        ]);
    }

    /**
     * Initiates an email change request (`POST /profile/requestEmailChange`).
     * Enforces Sudo Mode (`428 SUDO_REQUIRED`) and cleans up pending rows if SMTP delivery fails.
     *
     * @return ResponseInterface
     */
    public function requestEmailChange(): ResponseInterface
    {
        [$user, , $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $input    = $this->extractInputPayload();
        $newEmail = strtolower(trim((string) ($input['new_email'] ?? '')));
        if (! $this->validateData(['new_email' => $newEmail], ProfileValidation::emailChangeRules())) {
            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.invalid_email')], 422);
        }

        $currentEmail = strtolower(trim($this->profileModel->resolveUserEmail($user)));
        if ($newEmail === $currentEmail) {
            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.email_same_as_current')], 422);
        }

        $uid = (int) $user->id;
        if ($this->verificationModel->isEmailInUseByAnotherUser($newEmail, $uid)) {
            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.profile_page.email_in_use')], 422);
        }

        $isMagicLogin = (bool) session()->getTempdata('magicLogin');
        $hasLocalPwd  = ProfileAuditAndIdentityLibrary::hasLocalPassword($this->profileModel->db, $uid);
        if (! $isMagicLogin && $hasLocalPwd) {
            $rawPwd    = $input['sudoPassword'] ?? $input['currentPassword'] ?? null;
            $inlinePwd = is_scalar($rawPwd) ? (string) $rawPwd : null;
            if (! SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
                return $this->jsonResponse([
                    'success'      => false,
                    'error_code'   => 'SUDO_REQUIRED',
                    'sudoRequired' => true,
                    'message'      => lang('Profile.sudo_required_msg'),
                ], 428);
            }
        }

        $verification = $this->verificationModel->createVerification($uid, $currentEmail, $newEmail);
        $verifyUrl    = site_url("profile/verify-email/{$verification['token']}");
        $emailService = service('email');
        $emailService->setTo($newEmail);
        $emailService->setSubject(lang('Profile.email_verify_subject'));
        $emailService->setMessage(lang('Profile.email_verify_body', [$verification['code'], $verifyUrl]));

        $sent = false;
        try {
            $sent = (bool) $emailService->send(false);
        } catch (\Throwable $e) {
            log_message('error', '[Profile] Email verification send error: {msg}', ['msg' => $e->getMessage()]);
        }
        if (! $sent) {
            $this->verificationModel->deletePendingForUser($uid);
            log_message('error', '[Profile] Email verification delivery failed for user {uid}', ['uid' => $uid]);

            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.email_send_failed')], 500);
        }

        return $this->jsonResponse(['success' => true, 'message' => lang('Profile.profile_page.verification_sent'), 'new_email' => $newEmail]);
    }

    /**
     * Verifies the 6-digit email verification code (`POST /profile/verifyEmail`) and revokes other devices.
     *
     * @return ResponseInterface
     */
    public function verifyEmail(): ResponseInterface
    {
        [$user, $flags, $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $code = trim((string) ($this->request->getPost('code') ?? ''));
        if (! $this->validateData(['code' => $code], ProfileValidation::verifyEmailCodeRules())) {
            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.verification_code_required')], 422);
        }

        try {
            $verified = $this->verificationModel->verifyAndApplyCode((int) $user->id, $code);
            if (! $verified) {
                return $this->jsonResponse(['success' => false, 'message' => lang('Profile.profile_page.invalid_code')], 422);
            }

            return $this->finalizeVerifiedEmailChange($verified, $flags['canViewDetails']);
        } catch (\Throwable $e) {
            log_message('error', '[Profile] verifyEmail failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonResponse(['success' => false, 'message' => lang('Profile.unexpected_error')], 500);
        }
    }

    /**
     * Redirects a tokenized email verification link (`GET /profile/verify-email/(:segment)`) without state mutation.
     *
     * @param string $token Email verification token
     *
     * @return ResponseInterface
     */
    public function verifyEmailLink(string $token): ResponseInterface
    {
        [, , $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null) {
            return $guardErr;
        }

        $cleanToken = trim($token);
        if ($cleanToken === '') {
            return redirect()->to(site_url('profile') . '?tab=security')->with('error', lang('Profile.profile_page.invalid_code'));
        }

        return redirect()->to(site_url('profile') . '?tab=security&verify_token=' . rawurlencode($cleanToken));
    }

    /**
     * Verifies an email change token via POST (`POST /profile/verify-email/(:segment)`) and revokes other devices.
     *
     * @param string $token Email verification token
     *
     * @return ResponseInterface
     */
    public function confirmVerifyEmailLink(string $token): ResponseInterface
    {
        [$user, $flags, $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $cleanToken = trim($token);
        if ($cleanToken === '') {
            return $this->respondOrRedirect(false, lang('Profile.profile_page.invalid_code'), 422, '?tab=security');
        }

        try {
            $verified = $this->verificationModel->verifyAndApplyToken($cleanToken, (int) $user->id);
            if (! $verified) {
                return $this->respondOrRedirect(false, lang('Profile.profile_page.invalid_code'), 422, '?tab=security');
            }

            return $this->finalizeVerifiedEmailChange($verified, $flags['canViewDetails']);
        } catch (\Throwable $e) {
            log_message('error', '[Profile] confirmVerifyEmailLink failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->respondOrRedirect(false, lang('Profile.unexpected_error'), 500, '?tab=security');
        }
    }

    /**
     * Initiates Google OAuth 2.0 account linking (`GET /profile/google/connect`).
     *
     * @return ResponseInterface
     */
    public function googleConnect(): ResponseInterface
    {
        [$user, , $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? redirect()->to(site_url('login'));
        }

        $sessionData = $this->googleOAuth->createAuthorizationSession((int) $user->id, site_url('profile') . '?tab=security');
        if (empty($sessionData['success'])) {
            return redirect()->to(site_url('profile') . '?tab=security')->with('error', lang((string) ($sessionData['errorKey'] ?? 'Profile.google_oauth_missing')));
        }

        session()->set('google_oauth_state', (string) $sessionData['state']);

        return redirect()->to((string) $sessionData['authUrl']);
    }

    /**
     * Handles the Google OAuth 2.0 callback (`GET /profile/google/callback`).
     *
     * @return ResponseInterface
     */
    public function googleCallback(): ResponseInterface
    {
        [$actor, $flags, $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $actor === null) {
            return $guardErr ?? redirect()->to(site_url('login'));
        }

        $code          = (string) ($this->request->getGet('code') ?? '');
        $state         = (string) ($this->request->getGet('state') ?? '');
        $error         = (string) ($this->request->getGet('error') ?? '');
        $expectedState = (string) (session()->get('google_oauth_state') ?? '');
        session()->remove('google_oauth_state');

        $defaultReturn = site_url('profile') . '?tab=security';
        $stateCheck    = $this->googleOAuth->verifyCallbackState($state, $expectedState, (int) $actor->id, $defaultReturn);
        $returnUrl     = $stateCheck['returnUrl'];

        if (! $stateCheck['valid'] || $error !== '' || $code === '') {
            return redirect()->to($returnUrl)->with('error', lang('Profile.profile_page.google_link_error'));
        }

        try {
            $gp = $this->googleOAuth->exchangeCodeForUserInfo($code);
            $this->verificationModel->linkGoogleIdentity((int) $actor->id, $gp['googleId'], $gp['name'], $gp['email'], $gp['picture'], $gp['accessToken']);
            $this->recordSecurityAudit(
                (int) $actor->id,
                'google_connected',
                ['googleOAuth' => ['old' => lang('Profile.oauth_not_connected'), 'new' => (string) ($gp['email'] ?: $gp['name'])]],
                $flags['canViewDetails']
            );

            return redirect()->to($returnUrl)->with('success', lang('Profile.profile_page.google_link_success'));
        } catch (\Throwable $e) {
            log_message('error', '[Profile] Google callback error: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->to($returnUrl)->with('error', lang('Profile.profile_page.google_link_error'));
        }
    }

    /**
     * Unlinks the Google OAuth 2.0 identity (`POST /profile/google/disconnect`) if a local password exists.
     *
     * @return ResponseInterface
     */
    public function googleDisconnect(): ResponseInterface
    {
        [$user, $flags, $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $uid = (int) $user->id;
        if (! ProfileAuditAndIdentityLibrary::hasLocalPassword($this->profileModel->db, $uid)) {
            return $this->respondOrRedirect(false, lang('Profile.google_unlink_requires_password'), 422, '?tab=security');
        }

        $this->verificationModel->unlinkGoogleIdentity($uid);
        $auditHistory = $this->recordSecurityAudit($uid, 'google_disconnected', ['googleOAuth' => ['old' => lang('Profile.oauth_connected'), 'new' => lang('Profile.oauth_disconnected')]], $flags['canViewDetails']);

        return $this->respondOrRedirect(true, lang('Profile.profile_page.google_unlink_success'), 200, '?tab=security', [
            'google'       => ['connected' => false, 'name' => null, 'email' => null, 'picture' => null, 'linked_at' => null],
            'auditHistory' => $auditHistory,
        ]);
    }

    /**
     * Saves data submitted for a dynamic module profile tab (`POST /profile/module-tab/(:segment)`).
     *
     * @param string $tabKey Module profile tab identifier
     *
     * @return ResponseInterface
     */
    public function saveModuleTab(string $tabKey = ''): ResponseInterface
    {
        [$user, , $guardErr] = $this->resolveAuthorizedContext('canAction', '?tab=' . rawurlencode($tabKey));
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $result = ModuleManager::saveProfileTabForUser($tabKey, (int) $user->id, $this->extractInputPayload(), 'profile');
        if ($this->wantsJson()) {
            $status = 200;
            if (empty($result['success'])) {
                $msg = (string) ($result['message'] ?? '');
                if (! empty($result['conflict'])) {
                    $status               = 409;
                    $result['error_code'] = 'STALE_DATA';
                } elseif (str_contains($msg, lang('RoleMng.no_permission')) || str_contains($msg, lang('UserMng.edit_denied'))) {
                    $status               = 403;
                    $result['error_code'] = 'FORBIDDEN';
                } else {
                    $status = 422;
                }
            }

            return $this->jsonResponse($result, $status);
        }

        $flashType = ! empty($result['success']) ? 'success' : 'error';

        return redirect()->to(site_url('profile') . '?tab=' . rawurlencode($tabKey))
            ->with($flashType, $result['message'] ?? lang('Profile.unexpected_error'));
    }

    /**
     * Exports the user's account, profile, consent, login history, and masked activity records (`GET /profile/exportData`).
     *
     * @return ResponseInterface
     */
    public function exportPersonalData(): ResponseInterface
    {
        [$user, , $guardErr] = $this->resolveAuthorizedContext('canViewDetails');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $userId        = (int) ($user->id ?? 0);
        $exportPayload = $this->payloadLibrary->buildPersonalDataExportPayload($user, $this->profileModel, $this->request->getIPAddress());
        $this->recordSecurityAudit($userId, 'personal_data_exported', ['dataExport' => ['old' => '—', 'new' => 'JSON (' . date('Y-m-d H:i') . ')']], true);

        $filename = 'personal_data_export_user_' . $userId . '_' . date('Ymd_His') . '.json';
        $jsonBody = json_encode($exportPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $this->response->noCache();

        return $this->response
            ->setHeader('Content-Type', 'application/json; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($jsonBody);
    }

    /**
     * Toggles commercial electronic message consent (Law No. 6563 ETK) via POST.
     *
     * @return ResponseInterface
     */
    public function toggleMarketingConsent(): ResponseInterface
    {
        [$user, $flags, $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $userId   = (int) ($user->id ?? 0);
        $oldState = $this->payloadLibrary->getUserMarketingConsent($userId);
        $newState = ! $oldState;

        try {
            service('settings')->set('LegalMng.userMarketingConsent', $newState ? 1 : 0, 'user:' . $userId);
        } catch (\Throwable $e) {
            return $this->respondOrRedirect(false, lang('Profile.unexpected_error'), 500, '?tab=security');
        }

        $auditHistory = $this->recordSecurityAudit(
            $userId,
            'marketing_consent_updated',
            ['marketingConsent' => ['old' => $oldState ? lang('Profile.profile_page.consent_active') : lang('Profile.profile_page.consent_passive'), 'new' => $newState ? lang('Profile.profile_page.consent_active') : lang('Profile.profile_page.consent_passive')]],
            $flags['canViewDetails']
        );

        $msg = $newState ? lang('Profile.profile_page.marketing_consent_enabled') : lang('Profile.profile_page.marketing_consent_disabled');

        return $this->respondOrRedirect(true, $msg, 200, '?tab=security', ['marketingConsent' => $newState, 'auditHistory' => $auditHistory]);
    }

    /**
     * Terminates all active device sessions and Remember-Me/PAT tokens except the current device.
     *
     * @return ResponseInterface
     */
    public function revokeOtherSessions(): ResponseInterface
    {
        [$user, $flags, $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $userId        = (int) ($user->id ?? 0);
        $revokedCount  = UserDeviceTracker::revokeAllOtherDevices($userId);
        $auditHistory  = $this->recordSecurityAudit($userId, 'sessions_revoked', ['activeDevices' => ['old' => '+' . $revokedCount, 'new' => '1']], $flags['canViewDetails']);
        $activeDevices = UserDeviceTracker::getActiveDevices($userId);

        return $this->respondOrRedirect(true, lang('Profile.profile_page.sessions_revoked_success'), 200, '?tab=security', ['activeDevices' => $activeDevices, 'rememberTokenCount' => 0, 'auditHistory' => $auditHistory]);
    }

    /**
     * Terminates a single selected device session or Remember-Me token.
     *
     * @return ResponseInterface
     */
    public function revokeSingleDevice(): ResponseInterface
    {
        [$user, $flags, $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        $postData = ['deviceId' => trim((string) ($this->request->getPost('deviceId') ?? ''))];
        if (! $this->validateData($postData, ProfileValidation::revokeDeviceRules())) {
            return $this->respondOrRedirect(false, lang('Profile.validation.device_id_invalid'), 422, '?tab=security');
        }

        $userId       = (int) ($user->id ?? 0);
        $ok           = UserDeviceTracker::revokeSingleDevice($userId, $postData['deviceId']);
        $auditHistory = $ok
            ? $this->recordSecurityAudit($userId, 'device_revoked', ['deviceSession' => ['old' => $postData['deviceId'], 'new' => 'revoked']], $flags['canViewDetails'])
            : ($flags['canViewDetails'] ? $this->profileModel->getActivityHistory((int) ($this->profileModel->findByUserId($userId)->id ?? 0), 15) : []);

        $activeDevices     = UserDeviceTracker::getActiveDevices($userId);
        $otherDevicesCount = count(array_filter($activeDevices, static fn (array $d): bool => empty($d['isCurrent'])));

        return $this->respondOrRedirect(true, lang('Profile.profile_page.device_revoked_success'), 200, '?tab=security', ['activeDevices' => $activeDevices, 'rememberTokenCount' => $otherDevicesCount, 'auditHistory' => $auditHistory]);
    }

    /**
     * KVKK Art. 11 & GDPR Art. 17 Account Closure (`POST /profile/deleteAccount`).
     * Superadmin self-deletion is strictly forbidden (`403 FORBIDDEN`).
     *
     * @return ResponseInterface
     */
    public function deleteMyAccount(): ResponseInterface
    {
        [$user, , $guardErr] = $this->resolveAuthorizedContext('canAction');
        if ($guardErr !== null || $user === null) {
            return $guardErr ?? $this->unauthenticatedResponse();
        }

        if (method_exists($user, 'inGroup') && $user->inGroup('superadmin')) {
            return $this->forbiddenResponse(lang('Profile.profile_page.superadmin_delete_blocked'));
        }

        $postData = ['currentPassword' => (string) ($this->request->getPost('currentPassword') ?? '')];
        if (! $this->validateData($postData, ProfileValidation::deleteAccountRules())) {
            $errors = $this->validator->getErrors();

            return $this->respondOrRedirect(false, (string) reset($errors), 422, '?tab=security');
        }

        $userId = (int) ($user->id ?? 0);
        if (! $this->verificationModel->verifyUserCurrentPassword($userId, $postData['currentPassword'])) {
            return $this->respondOrRedirect(false, lang('Profile.current_password_incorrect'), 422, '?tab=security');
        }

        $profile   = $this->profileModel->findByUserId($userId);
        $profileId = (int) ($profile->id ?? 0);

        if ($profileId > 0) {
            $this->profileModel->logSecurityEvent($profileId, 'account_closed_by_user', ['changes' => ['accountStatus' => ['old' => 'active', 'new' => 'deleted_by_owner']]]);
            $deleted = $this->profileModel->deleteUserAccount($profileId);
        } else {
            $deleted = (new UserModel())->deleteUserAccount($userId);
        }

        if (! $deleted) {
            return $this->respondOrRedirect(false, lang('Profile.unexpected_error'), 500, '?tab=security');
        }

        try {
            auth()->logout();
            session()->destroy();
        } catch (\Throwable $e) {
        }

        if ($this->wantsJson()) {
            return $this->jsonResponse(['success' => true, 'message' => lang('Profile.profile_page.account_deleted_success'), 'redirectUrl' => site_url('login')]);
        }

        return redirect()->to(site_url('login'))->with('message', lang('Profile.profile_page.account_deleted_success'));
    }
}
