<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\UserMng\Libraries\UserAccessPolicyLibrary;
use Modules\UserMng\Models\UserModel;
use Psr\Log\LoggerInterface;

/**
 * UserMngStatusController — User Summary Redirect Controller (Biblio Gold Standard)
 *
 * ARCHITECTURAL LINKS:
 * - Routes        : app/Modules/UserMng/Config/Routes.php (`GET /usermng/show/(:num)`)
 * - Language File : app/Modules/UserMng/Language/{tr,en}/UserMng.php -> lang('UserMng.xxx')
 *
 * CORE RESPONSIBILITIES:
 * 1. Redirects the read-only user summary route (`GET /usermng/show/(:num)`) to the user edit screen
 *    after verifying the `usermng.view` Shield permission.
 */
final class UserMngStatusController extends WebBaseController
{
    /**
     * Shield user model instance.
     *
     * @var UserModel
     */
    protected UserModel $userModel;

    /**
     * Initializes controller dependencies via the official CodeIgniter 4 lifecycle hook.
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

        $this->userModel = new UserModel();
    }

    /**
     * Redirects the user summary route (`GET /usermng/show/(:num)`) to the user edit screen.
     *
     * @param int|string $userId Target user ID
     * @return RedirectResponse
     */
    public function show(int|string $userId): RedirectResponse
    {
        $this->response->noCache();

        if (! UserAccessPolicyLibrary::canActorViewUser(auth()->user())) {
            return redirect()->to('usermng')->with('error', lang('UserMng.access_denied'));
        }

        if (! $this->userModel->findById((int) $userId)) {
            return redirect()->to('usermng')->with('error', lang('UserMng.user_not_found'));
        }

        return redirect()->to('usermng/edit/' . (int) $userId);
    }
}
