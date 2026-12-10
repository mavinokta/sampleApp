<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;
use Modules\UserMng\Libraries\UserAccessPolicyLibrary;
use Modules\UserMng\Models\UserModel;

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
final class UserMngStatusController extends BaseController
{
    /**
     * Redirects the user summary route (`GET /usermng/show/(:num)`) to the user edit screen.
     *
     * @param int|string $userId Target user ID
     * @return RedirectResponse
     */
    public function show(int|string $userId): RedirectResponse
    {
        if (! UserAccessPolicyLibrary::canActorViewUser(auth()->user())) {
            return redirect()->to('usermng')->with('error', lang('UserMng.access_denied'));
        }

        $userModel = new UserModel();
        if (! $userModel->findById((int) $userId)) {
            return redirect()->to('usermng')->with('error', lang('UserMng.user_not_found'));
        }

        return redirect()->to('usermng/edit/' . (int) $userId);
    }
}
