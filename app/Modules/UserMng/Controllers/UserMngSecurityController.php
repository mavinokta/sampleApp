<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Profile\Libraries\UserDeviceTracker;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Models\UserModel;
use Modules\UserMng\Validation\UserMngValidation;
use Psr\Log\LoggerInterface;

/**
 * UserMngSecurityController — User Password & Security Controller (Biblio Gold Standard)
 *
 * ARCHITECTURAL LINKS:
 * - Routes        : app/Modules/UserMng/Config/Routes.php (`POST /usermng/changepassword`)
 * - Validation    : Modules\UserMng\Validation\UserMngValidation
 * - Language File : app/Modules/UserMng/Language/{tr,en}/UserMng.php -> lang('UserMng.xxx')
 *
 * CORE RESPONSIBILITIES:
 * 1. Safely updates a target user's password by an administrator (via both AJAX/SPA and HTML form POST)
 *    and writes an Audit Trail (`activity_logs`) entry.
 */
final class UserMngSecurityController extends WebBaseController
{
    /**
     * Shield user model instance.
     *
     * @var UserModel
     */
    protected UserModel $userModel;

    /**
     * Initializes the controller and instantiates UserModel.
     *
     * @param RequestInterface  $request  Current HTTP request instance
     * @param ResponseInterface $response Current HTTP response instance
     * @param LoggerInterface   $logger   PSR-3 logger instance
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->userModel = new UserModel();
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
     * Changes a user's password on behalf of an administrator (`POST /usermng/changepassword/(:num)`).
     *
     * @param int|string $id Target Shield user ID from route segment
     * @return ResponseInterface
     */
    public function changePassword(int|string $id = 0): ResponseInterface
    {
        $targetUserId = (int) $id;

        if (! auth()->user()?->can('usermng.action')) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success'    => false,
                    'error_code' => 'FORBIDDEN',
                    'message'    => lang('UserMng.edit_denied'),
                ], 403);
            }

            return $this->securityRedirect($targetUserId, 'error', lang('UserMng.edit_denied'));
        }

        $userId           = $targetUserId;
        [$user, $profile] = $this->userModel->resolveUserAndProfile($userId, false);
        if (! $user) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('UserMng.user_not_found'),
                ], 404);
            }

            return $this->securityRedirect($targetUserId, 'error', lang('UserMng.user_not_found'));
        }

        $actor = auth()->user();
        if (! $actor || ! $this->userModel->canActorManageUser($actor, $user)) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success'    => false,
                    'error_code' => 'FORBIDDEN',
                    'message'    => lang('UserMng.edit_denied'),
                ], 403);
            }

            return $this->securityRedirect((int) $user->id, 'error', lang('UserMng.edit_denied'));
        }

        $rawPayload = $this->readJsonOrPostPayload();

        // Require current password verification when an administrator updates their own password here
        $isSelf = ((int) $user->id === (int) (auth()->id() ?? 0));
        if ($isSelf) {
            $rawCurPwd       = $rawPayload['currentPassword'] ?? $rawPayload['current_password'] ?? '';
            $currentPassword = is_scalar($rawCurPwd) ? (string) $rawCurPwd : '';
            if (trim($currentPassword) === '') {
                $reqErr = lang('UserMng.security_tab.current_password_required');
                if ($this->isAjaxRequest()) {
                    return $this->csrfJsonResponse([
                        'success' => false,
                        'message' => $reqErr,
                    ], 422);
                }

                return $this->securityRedirect((int) $user->id, 'error', $reqErr);
            }

            $storedHash = (string) ($user->getPasswordHash() ?? '');
            if ($storedHash === '' || ! service('passwords')->verify($currentPassword, $storedHash)) {
                $badCurErr = lang('UserMng.security_tab.current_password_incorrect');
                if ($this->isAjaxRequest()) {
                    return $this->csrfJsonResponse([
                        'success' => false,
                        'message' => $badCurErr,
                    ], 422);
                }

                return $this->securityRedirect((int) $user->id, 'error', $badCurErr);
            }
        } elseif (! SudoModeLibrary::ensureConfirmedOrVerify(SudoModeLibrary::resolveInlinePassword($rawPayload))) {
            // Resetting another account's password requires a fresh Sudo Mode confirmation (`SEC-05`, `[A6]`)
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse(SudoModeLibrary::requiredPayload(), 428);
            }

            return $this->securityRedirect((int) $user->id, 'error', lang('Settings.sec_policy.sudo_required'));
        }

        $postData = UserMngValidation::normalizeInput($rawPayload);

        if (empty($postData['newPassword']) && ! empty($postData['password'])) {
            $postData['newPassword'] = $postData['password'];
        }
        if (empty($postData['confirmPassword']) && ! empty($postData['pass_confirm'])) {
            $postData['confirmPassword'] = $postData['pass_confirm'];
        }

        $rules = UserMngValidation::passwordRules();
        if (! $this->validateData($postData, $rules)) {
            $errMsg = $this->validator->getErrors()
                ? implode(' ', $this->validator->getErrors())
                : lang('UserMng.form.error_text');

            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => $errMsg,
                ], 422);
            }

            return $this->securityRedirect((int) $user->id, 'error', $errMsg);
        }

        $newPassword   = (string) ($postData['newPassword'] ?? '');
        $passwordCheck = service('passwords')->check($newPassword, $user);
        if (! $passwordCheck->isOK()) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => $passwordCheck->reason(),
                ], 422);
            }

            return $this->securityRedirect((int) $user->id, 'error', $passwordCheck->reason());
        }

        try {
            $user->password = $newPassword;
            $this->userModel->save($user);
            UserAccountLifecycleLibrary::purgePendingAuthIdentities($user);
            if ($isSelf) {
                UserDeviceTracker::revokeAllOtherDevices((int) $user->id);
            } else {
                UserAccountLifecycleLibrary::revokeAllSessionsAndTokensForUser($this->userModel->db, (int) $user->id, $user);
            }

            $this->userModel->logUserActivity('update', (int) $user->id, [
                'changes' => [
                    'password' => [
                        'old' => '********',
                        'new' => lang('UserMng.password_reset_by_admin'),
                    ],
                ],
            ]);

            $auditHistory = $this->userModel->getUserActivityHistory(
                (int) $user->id,
                $profile ? (int) $profile->id : null,
                20
            );

            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success'      => true,
                    'message'      => lang('UserMng.security_tab.password_success'),
                    'auditHistory' => $auditHistory,
                ]);
            }

            return $this->securityRedirect((int) $user->id, 'success', lang('UserMng.security_tab.password_success'));
        } catch (\Throwable $e) {
            log_message('error', 'UserMngSecurityController::changePassword error: ' . $e->getMessage());

            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('UserMng.security_tab.password_error'),
                ], 500);
            }

            return $this->securityRedirect((int) $user->id, 'error', lang('UserMng.security_tab.password_error'));
        }
    }

    /**
     * Redirects HTML form submissions back to the Security tab of the user edit page with flash status.
     *
     * @param int    $userId   Target Shield user ID (falls back to `/usermng` when `<= 0`)
     * @param string $flashKey Session flash key (`'success'` or `'error'`)
     * @param string $message  Localized status message
     *
     * @return ResponseInterface
     */
    private function securityRedirect(int $userId, string $flashKey, string $message): ResponseInterface
    {
        if ($userId > 0) {
            return redirect()
                ->to(site_url('usermng/edit/' . $userId))
                ->with('active_tab', 'security')
                ->with($flashKey, $message);
        }

        return redirect()
            ->to(site_url('usermng'))
            ->with($flashKey, $message);
    }
}
