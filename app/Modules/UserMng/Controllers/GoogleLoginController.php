<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Authentication\Authenticators\Session as ShieldSession;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Modules\Profile\Libraries\GoogleOAuthLibrary;
use Modules\Profile\Models\ProfileModel;
use Modules\Profile\Models\UserEmailVerificationModel;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\UserMng\Entities\User;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Models\UserModel;
use Modules\UserMng\Validation\GoogleCompleteValidation;
use Psr\Log\LoggerInterface;

/**
 * GoogleLoginController — Public Google OAuth 2.0 Sign-In, Auto-Link & Consent-Verified Registration
 *
 * ARCHITECTURAL LINKS:
 * - Routes     : app/Modules/UserMng/Config/Routes.php (`GET /auth/google*`, `POST /auth/google/complete`)
 * - Complete   : app/Modules/UserMng/Views/auth/google_complete.php
 * - Validation : Modules\UserMng\Validation\GoogleCompleteValidation
 * - Library    : Modules\Profile\Libraries\GoogleOAuthLibrary
 * - Language   : app/Modules/UserMng/Language/{tr,en}/UserMng.php (`google_auth.*`)
 */
final class GoogleLoginController extends WebBaseController
{
    /**
     * Session key storing the signed CSRF OAuth state for public Google login.
     */
    private const STATE_SESSION_KEY = 'google_login_oauth_state';

    /**
     * Session key holding temporary verified Google profile data before KVKK completion.
     */
    private const PENDING_SESSION_KEY = 'google_pending_register';

    /**
     * Lifetime in seconds (10 minutes) for the pending Google registration session payload.
     */
    private const PENDING_TTL_SECONDS = 600;

    /**
     * Shield-extended user model instance.
     *
     * @var UserModel
     */
    private UserModel $userModel;

    /**
     * Shared Google OAuth 2.0 helper from the Profile module.
     *
     * @var GoogleOAuthLibrary
     */
    private GoogleOAuthLibrary $googleOAuth;

    /**
     * Initializes the controller and core dependencies.
     *
     * @param RequestInterface  $request  Incoming HTTP request
     * @param ResponseInterface $response Outgoing HTTP response
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->userModel   = new UserModel();
        $this->googleOAuth = new GoogleOAuthLibrary();
    }

    /**
     * Starts a guest Google OAuth 2.0 authorization redirect flow (`GET /auth/google`).
     *
     * @return ResponseInterface
     */
    public function redirectToGoogle(): ResponseInterface
    {
        if (auth()->loggedIn()) {
            return redirect()->to(site_url('/dashboard'));
        }

        if (! $this->isGoogleLoginEnabled()) {
            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.disabled_or_unconfigured'));
        }

        $auth = $this->googleOAuth->createAuthorizationSession(
            0,
            site_url('/login'),
            site_url('auth/google/callback')
        );
        if (empty($auth['success']) || empty($auth['authUrl']) || empty($auth['state'])) {
            return redirect()->to(site_url('/login'))
                ->with('error', lang((string) ($auth['errorKey'] ?? 'UserMng.google_auth.oauth_error')));
        }

        session()->remove(self::PENDING_SESSION_KEY);
        session()->set(self::STATE_SESSION_KEY, (string) $auth['state']);

        return redirect()->to((string) $auth['authUrl']);
    }

    /**
     * Handles Google's OAuth 2.0 callback for existing login, verified-email auto-link, or new consent signup.
     *
     * @return ResponseInterface
     */
    public function callback(): ResponseInterface
    {
        if (auth()->loggedIn()) {
            return redirect()->to(site_url('/dashboard'));
        }

        if (! $this->isGoogleLoginEnabled()) {
            session()->remove(self::STATE_SESSION_KEY);

            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.disabled_or_unconfigured'));
        }

        $oauthError    = trim((string) $this->request->getGet('error'));
        $code          = trim((string) $this->request->getGet('code'));
        $returnedState = trim((string) $this->request->getGet('state'));
        $expectedState = (string) session()->get(self::STATE_SESSION_KEY);
        session()->remove(self::STATE_SESSION_KEY);

        if ($oauthError !== '') {
            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.cancelled'));
        }

        $stateCheck = $this->googleOAuth->verifyCallbackState(
            $returnedState,
            $expectedState,
            0,
            site_url('/login')
        );
        if (empty($stateCheck['valid']) || $code === '') {
            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.invalid_state'));
        }

        try {
            $userInfo = $this->googleOAuth->exchangeCodeForUserInfo($code, site_url('auth/google/callback'));
        } catch (\Throwable $e) {
            log_message('error', '[UserMng] Google OAuth token/userinfo exchange failed: ' . $e->getMessage());

            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.oauth_error'));
        }

        $email         = isset($userInfo['email']) ? strtolower(trim((string) $userInfo['email'])) : '';
        $emailVerified = ! empty($userInfo['emailVerified']);
        $googleId      = trim((string) ($userInfo['googleId'] ?? ''));
        $name          = trim((string) ($userInfo['name'] ?? ''));
        $picture       = isset($userInfo['picture']) ? trim((string) $userInfo['picture']) : null;

        if (! $emailVerified || $email === '' || $googleId === '') {
            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.unverified_email'));
        }

        // 1) Existing account already linked by Google `sub` ID (even if its primary email differs)
        $linkedUser = $this->userModel->findUserByGoogleIdentity($googleId);
        if ($linkedUser instanceof \CodeIgniter\Shield\Entities\User) {

            if ($this->isAccountBlocked($linkedUser)) {
                return redirect()->to(site_url('/login'))
                    ->with('error', lang('UserMng.google_auth.account_inactive'));
            }

            return $this->signInAndRedirect($linkedUser, lang('UserMng.google_auth.login_success'));
        }

        // 2) Existing account sharing the exact verified Google email -> auto-link Google identity
        $emailUser = $this->userModel->findByCredentials(['email' => $email]);
        if ($emailUser instanceof \CodeIgniter\Shield\Entities\User) {
            if ($this->isAccountBlocked($emailUser)) {
                return redirect()->to(site_url('/login'))
                    ->with('error', lang('UserMng.google_auth.account_inactive'));
            }

            try {
                (new UserEmailVerificationModel())->linkGoogleIdentity(
                    (int) $emailUser->id,
                    $googleId,
                    $name !== '' ? $name : $email,
                    $email,
                    $picture,
                    ''
                );
            } catch (\RuntimeException $e) {
                log_message('warning', '[UserMng] Google identity auto-link conflict: ' . $e->getMessage());

                return redirect()->to(site_url('/login'))
                    ->with('error', lang('UserMng.google_auth.link_conflict'));
            }

            return $this->signInAndRedirect($emailUser, lang('UserMng.google_auth.login_success'));
        }

        // 3) New visitor -> require KVKK/terms acceptance when public registration is enabled
        if (! $this->isRegistrationEnabled()) {
            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.registration_disabled'));
        }

        session()->set(self::PENDING_SESSION_KEY, [
            'google_id'          => $googleId,
            'email'              => $email,
            'name'               => $name,
            'picture'            => $picture,
            'suggested_username' => $this->buildUsernameSuggestion($email, $name),
            'created_at'         => time(),
        ]);

        return redirect()->to(site_url('auth/google/complete'));
    }

    /**
     * Renders the username & KVKK consent completion screen (`GET /auth/google/complete`).
     *
     * @return ResponseInterface|string
     */
    public function completeView(): ResponseInterface|string
    {
        if (auth()->loggedIn()) {
            return redirect()->to(site_url('/dashboard'));
        }

        if (! $this->isGoogleLoginEnabled() || ! $this->isRegistrationEnabled()) {
            session()->remove(self::PENDING_SESSION_KEY);

            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.registration_disabled'));
        }

        $pending = $this->getValidPendingPayload();
        if ($pending === null) {
            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.session_expired'));
        }

        return $this->render('Modules\UserMng\Views\auth\google_complete', [
            'email'             => (string) $pending['email'],
            'fullName'          => (string) ($pending['name'] ?? ''),
            'suggestedUsername' => (string) $pending['suggested_username'],
        ]);
    }

    /**
     * Finalizes account creation, LegalMng KVKK/ETK consent, Google identity link, and Shield sign-in.
     *
     * @return ResponseInterface
     */
    public function completeSubmit(): ResponseInterface
    {
        if (auth()->loggedIn()) {
            return redirect()->to(site_url('/dashboard'));
        }

        if (! $this->isGoogleLoginEnabled() || ! $this->isRegistrationEnabled()) {
            session()->remove(self::PENDING_SESSION_KEY);

            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.registration_disabled'));
        }

        $pending = $this->getValidPendingPayload();
        if ($pending === null) {
            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.session_expired'));
        }

        $usernameInput = trim((string) $this->request->getPost('username'));
        if (! $this->validateData(['username' => $usernameInput], GoogleCompleteValidation::rules())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $email    = (string) $pending['email'];
        $googleId = (string) $pending['google_id'];
        $name     = (string) ($pending['name'] ?? '');
        $picture  = isset($pending['picture']) ? (string) $pending['picture'] : null;

        // Guard against race conditions where the same email/Google ID was linked meanwhile
        if ($this->userModel->findByCredentials(['email' => $email]) !== null
            || $this->userModel->findUserByGoogleIdentity($googleId) !== null
        ) {
            session()->remove(self::PENDING_SESSION_KEY);

            return redirect()->to(site_url('/login'))
                ->with('error', lang('UserMng.google_auth.link_conflict'));
        }

        $user = $this->createGoogleUser($email, $usernameInput, $name, $googleId, $picture);
        if (! $user instanceof \CodeIgniter\Shield\Entities\User) {
            return redirect()->back()->withInput()
                ->with('error', lang('UserMng.google_auth.create_failed'));
        }

        session()->remove(self::PENDING_SESSION_KEY);

        // Fire Shield register event so LegalMng records KVKK/marketing consents and AuditMng logs alert
        Events::trigger('register', $user);

        return $this->signInAndRedirect($user, lang('UserMng.google_auth.register_success'));
    }

    /**
     * Creates the Shield user, email identity (empty secret2), default group, profile row, and Google link.
     *
     * @param string      $email    Verified Google email address
     * @param string      $username Validated unique username
     * @param string      $name     Display name from Google profile
     * @param string      $googleId Google OAuth `sub` identifier
     * @param string|null $picture  Optional Google avatar URL
     *
     * @return \CodeIgniter\Shield\Entities\User|null
     */
    private function createGoogleUser(
        string $email,
        string $username,
        string $name,
        string $googleId,
        ?string $picture
    ): ?\CodeIgniter\Shield\Entities\User {
        $db = $this->userModel->db;
        $db->transBegin();

        try {
            $newUser = new User([
                'username' => $username,
                'active'   => 1,
            ]);

            if (! $this->userModel->save($newUser)) {
                $db->transRollback();
                log_message('error', '[UserMng] Failed creating Google user row: ' . json_encode($this->userModel->errors()));

                return null;
            }

            $user = $this->userModel->findById((int) $this->userModel->getInsertID());
            if (! $user instanceof \CodeIgniter\Shield\Entities\User || empty($user->id)) {
                $db->transRollback();

                return null;
            }

            // Store email identity with an empty hash so password login is blocked until a local password is set
            $identityModel = model(UserIdentityModel::class);
            $identityModel->insert([
                'user_id' => (int) $user->id,
                'type'    => ShieldSession::ID_TYPE_EMAIL_PASSWORD,
                'secret'  => $email,
                'secret2' => '',
            ]);

            $this->userModel->addToDefaultGroup($user);

            $nameParts    = self::splitFullNameForProfile($name, $username);
            $profileModel = new ProfileModel();
            $profileModel->insert([
                'user_id'    => (int) $user->id,
                'first_name' => $nameParts['first_name'],
                'last_name'  => $nameParts['last_name'],
                'full_name'  => $nameParts['full_name'],
            ]);

            (new UserEmailVerificationModel())->linkGoogleIdentity(
                (int) $user->id,
                $googleId,
                $nameParts['full_name'],
                $email,
                $picture,
                ''
            );

            if ($db->transStatus() === false) {
                $db->transRollback();

                return null;
            }

            $db->transCommit();
            $this->userModel->logUserActivity('create', (int) $user->id, [
                'new' => [
                    'username' => $username,
                    'active'   => 1,
                    'provider' => 'google',
                ],
            ]);

            return $this->userModel->findById((int) $user->id);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', '[UserMng] Google user registration failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Completes Shield session authentication for the resolved user and redirects to the dashboard.
     *
     * @param \CodeIgniter\Shield\Entities\User $user    Active Shield user entity
     * @param string                            $message Flash confirmation message
     *
     * @return ResponseInterface
     */
    private function signInAndRedirect(\CodeIgniter\Shield\Entities\User $user, string $message): ResponseInterface
    {
        /** @var ShieldSession $authenticator */
        $authenticator = auth('session')->getAuthenticator();
        if ($authenticator->isPending()) {
            $authenticator->logout();
        }

        // Remove any lingering pre-auth action identities when verified via Google OAuth
        $identityModel = model(UserIdentityModel::class);
        $identityModel->deleteIdentitiesByType($user, 'email_activate');
        $identityModel->deleteIdentitiesByType($user, 'email_2fa');
        $user->identities = null;

        $authenticator->login($user);

        return redirect()->to(site_url('/dashboard'))->with('message', $message);
    }

    /**
     * Returns whether the pending Google registration payload exists and is within TTL.
     *
     * @return array<string, mixed>|null
     */
    private function getValidPendingPayload(): ?array
    {
        $pending = session()->get(self::PENDING_SESSION_KEY);
        if (! is_array($pending) || empty($pending['google_id']) || empty($pending['email'])) {
            return null;
        }

        $age = time() - (int) ($pending['created_at'] ?? 0);
        if ($age < 0 || $age > self::PENDING_TTL_SECONDS) {
            session()->remove(self::PENDING_SESSION_KEY);

            return null;
        }

        return $pending;
    }

    /**
     * Generates a valid unique `[a-z0-9.]` username suggestion from the Google email/name.
     *
     * @param string $email Google email address
     * @param string $name  Google display name
     *
     * @return string
     */
    private function buildUsernameSuggestion(string $email, string $name): string
    {
        $localPart = strstr($email, '@', true);
        $rawBase   = $localPart !== false && $localPart !== '' ? $localPart : $name;
        $cleaned   = strtolower((string) preg_replace('/[^a-zA-Z0-9\.]+/', '', $rawBase));
        $cleaned   = trim((string) preg_replace('/\.{2,}/', '.', $cleaned), '.');

        if (strlen($cleaned) < 3) {
            $cleaned = 'user.' . substr(hash('sha256', $email), 0, 6);
        }
        $base      = substr($cleaned, 0, 24);
        $candidate = $base;
        $suffix    = 1;

        while (! $this->userModel->isUsernameAvailable($candidate)) {
            $candidate = substr($base, 0, 24) . (string) $suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Splits a Google OAuth display name (or username fallback) into `first_name`, `last_name`, and `full_name`.
     *
     * @param string $rawName          Raw Google display name
     * @param string $fallbackUsername Fallback chosen username
     *
     * @return array{first_name: string, last_name: string, full_name: string}
     */
    public static function splitFullNameForProfile(string $rawName, string $fallbackUsername): array
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $rawName));
        if ($clean === '') {
            $fromUser = trim(str_replace('.', ' ', $fallbackUsername));
            $clean    = $fromUser !== '' ? $fromUser : 'User';
        }

        $clean = mb_substr($clean, 0, 100);
        $parts = preg_split('/\s+/u', $clean) ?: [];
        if (count($parts) >= 2) {
            $lastName  = mb_substr((string) array_pop($parts), 0, 50);
            $firstName = mb_substr(implode(' ', $parts), 0, 50);
        } else {
            $firstName = mb_substr((string) ($parts[0] ?? 'User'), 0, 50);
            $lastName  = '';
        }

        $fullName = trim($firstName . ' ' . $lastName);
        if ($fullName === '') {
            $fullName = $clean;
        }

        return [
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'full_name'  => mb_substr($fullName, 0, 100),
        ];
    }

    /**
     * Checks whether the Shield account is banned or inactive.
     *
     * @param \CodeIgniter\Shield\Entities\User $user Shield user entity
     *
     * @return bool
     */
    private function isAccountBlocked(\CodeIgniter\Shield\Entities\User $user): bool
    {
        return UserAccountLifecycleLibrary::isUserBlockedFromAuth($user);
    }

    /**
     * Checks whether public Google OAuth login is enabled and server credentials exist.
     *
     * @return bool
     */
    private function isGoogleLoginEnabled(): bool
    {
        $enabled = (bool) (setting('Site.allowGoogleLogin') ?? setting('Auth.allowGoogleLogin') ?? true);

        return $enabled && $this->googleOAuth->isConfigured();
    }

    /**
     * Checks whether new public user registration is allowed by site settings.
     *
     * @return bool
     */
    private function isRegistrationEnabled(): bool
    {
        return (bool) (setting('Site.allowRegistration') ?? setting('Auth.allowRegistration') ?? true);
    }
}
