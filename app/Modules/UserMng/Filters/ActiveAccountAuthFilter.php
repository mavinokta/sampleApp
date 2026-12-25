<?php

declare(strict_types=1);

namespace Modules\UserMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User as ShieldUser;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Models\UserModel;

/**
 * ActiveAccountAuthFilter — Enforces active/unbanned status on Shield login & Magic Link flows.
 *
 * Covers legacy `active = 0` rows without a `banned` status as well as Shield's vendor
 * `MagicLinkController` (which does not check `isBanned()` or `active` natively).
 */
final class ActiveAccountAuthFilter implements FilterInterface
{
    /**
     * Checks Shield login, forgot-password, and magic-link endpoints against blocked accounts.
     *
     * @param RequestInterface  $request   Current HTTP request instance
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|null
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $isSelfTest = function_exists('is_cli') && is_cli() && ($arguments[0] ?? '') === 'selftest_active_auth';
        if ((function_exists('is_cli') && is_cli() && ! $isSelfTest) || ! ($request instanceof IncomingRequest)) {
            return null;
        }

        $path   = HostProfileLibrary::normalizeRoutePath((string) $request->getUri()->getPath());
        $method = strtoupper($request->getMethod());

        if ($method === 'POST' && $path === 'login') {
            $email    = trim((string) ($request->getPost('email') ?? ''));
            $password = (string) ($request->getPost('password') ?? '');
            if ($email === '' || $password === '') {
                return null;
            }

            $user = (new UserModel())->findByCredentials(['email' => $email]);
            if (
                $user instanceof ShieldUser
                && UserAccountLifecycleLibrary::isUserBlockedFromAuth($user)
                && ! $user->isBanned()
                && $user->password_hash !== null
                && $user->password_hash !== ''
                && service('passwords')->verify($password, $user->password_hash)
            ) {
                return redirect()->route('login')
                    ->withInput()
                    ->with('error', lang('UserMng.google_auth.account_inactive'));
            }

            return null;
        }

        if ($method === 'POST' && in_array($path, ['forgot-password', 'login/magic-link'], true)) {
            if (! setting('Auth.allowMagicLinkLogins')) {
                return null;
            }

            $email = trim((string) ($request->getPost('email') ?? ''));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return null;
            }

            $user = (new UserModel())->findByCredentials(['email' => $email]);
            if ($user instanceof ShieldUser && (UserAccountLifecycleLibrary::isUserBlockedFromAuth($user) || ! $user->active)) {
                // Return the same neutral confirmation view as Shield's MagicLinkController
                // without creating a token or sending mail, preventing account enumeration
                // and blocking pre-account takeover of unactivated registrations (`[A5]`).
                $messageView = (string) (setting('Auth.views')['magic-link-message'] ?? '\Modules\UserMng\Views\auth\magic_link_message');

                return service('response')
                    ->setStatusCode(200)
                    ->setBody(view($messageView));
            }

            return null;
        }

        if ($method === 'GET' && ($path === 'login/verify-magic-link' || str_ends_with($path, 'verify-magic-link'))) {
            $token = trim((string) ($request->getGet('token') ?? ''));
            if ($token === '') {
                return null;
            }

            $identityModel = model(UserIdentityModel::class);
            $identity      = $identityModel->getIdentityBySecret(Session::ID_TYPE_MAGIC_LINK, $token);
            if ($identity === null) {
                return null;
            }

            $user = (new UserModel())->findById((int) $identity->user_id);
            if (! $user instanceof ShieldUser || UserAccountLifecycleLibrary::isUserBlockedFromAuth($user) || ! $user->active) {
                $identityModel->delete($identity->id);

                return redirect()->route('login')
                    ->with('error', lang('UserMng.google_auth.account_inactive'));
            }
        }

        return null;
    }

    /**
     * After-filter hook (unused).
     *
     * @param RequestInterface  $request   Current HTTP request instance
     * @param ResponseInterface $response  Outgoing HTTP response instance
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|null
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
