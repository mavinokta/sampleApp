<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Profile\Models\ProfileModel;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\UserMng\Entities\User;
use Modules\UserMng\Models\UserModel;
use Modules\UserMng\Validation\UserMngValidation;
use Psr\Log\LoggerInterface;

/**
 * UserMngAddController — New User Creation Controller (Biblio Gold Standard)
 *
 * ARCHITECTURAL LINKS:
 * - Routes             : app/Modules/UserMng/Config/Routes.php (`GET /usermng/add`, `POST /usermng/add/save`)
 * - HTML + Alpine View : app/Modules/UserMng/Views/usermng/add/index.php
 * - Vue 3 SPA View     : app/Modules/UserMng/Frontend/views/UserMngAdd.vue
 * - Validation         : Modules\UserMng\Validation\UserMngValidation
 * - Language File      : app/Modules/UserMng/Language/{tr,en}/UserMng.php -> lang('UserMng.xxx')
 */
final class UserMngAddController extends WebBaseController
{
    /**
     * Shield user model instance.
     *
     * @var UserModel
     */
    protected UserModel $userModel;

    /**
     * Profile model instance.
     *
     * @var ProfileModel
     */
    protected ProfileModel $profileModel;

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
    protected string $subViewFolder = 'add';

    /**
     * Initializes the controller and instantiates UserModel and ProfileModel.
     *
     * @param RequestInterface  $request  Current HTTP request instance
     * @param ResponseInterface $response Current HTTP response instance
     * @param LoggerInterface   $logger   PSR-3 logger instance
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->userModel    = new UserModel();
        $this->profileModel = new ProfileModel();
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
     * Renders the new user creation form (`GET /usermng/add`).
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        $actor = auth()->user();
        if (! $actor?->can('usermng.action')) {
            return redirect()->to('usermng')
                ->with('message', 'error')
                ->with('error', lang('UserMng.addmodul.create_denied'));
        }

        $groups = $this->userModel->getTranslatedGroups();
        if (! $actor->inGroup('superadmin')) {
            $groups = array_filter(
                $groups,
                fn (mixed $info, string $gKey): bool => $this->userModel->canActorAssignGroup($actor, $gKey),
                ARRAY_FILTER_USE_BOTH
            );
        }

        $this->response->noCache();

        return $this->render("Modules\\UserMng\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'     => $this->viewFolder,
            'subViewFolder'  => $this->subViewFolder,
            'groups'         => $groups,
            'csrfHeaderName' => (string) (config('Security')->headerName ?? 'X-CSRF-TOKEN'),
        ]);
    }

    /**
     * Processes the new user creation request (`POST /usermng/add/save`).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        if (! auth()->user()?->can('usermng.action')) {
            $msg = lang('UserMng.addmodul.create_denied');
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(403)->setJSON(['success' => false, 'error_code' => 'FORBIDDEN', 'message' => $msg]);
            }

            return redirect()->back()
                ->with('message', 'error')
                ->with('error', $msg);
        }

        $rawPost = $this->request->getPost() ?: [];
        if (empty($rawPost['password_confirm']) && ! empty($rawPost['confirmPassword'])) {
            $rawPost['password_confirm'] = $rawPost['confirmPassword'];
        }
        $input             = UserMngValidation::normalizeInput($rawPost);
        $actor            = auth()->user();
        $isSuperAdmin     = $actor?->inGroup('superadmin') === true;
        $allowedGroupKeys = array_keys($this->userModel->getTranslatedGroups());
        if (! $isSuperAdmin && $actor !== null) {
            $allowedGroupKeys = array_values(array_filter(
                $allowedGroupKeys,
                fn (string $gKey): bool => $this->userModel->canActorAssignGroup($actor, $gKey)
            ));
        }
        if ($allowedGroupKeys === []) {
            $msg = lang('UserMng.addmodul.create_denied');
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(403)->setJSON(['success' => false, 'error_code' => 'FORBIDDEN', 'message' => $msg]);
            }

            return redirect()->back()
                ->withInput()
                ->with('message', 'error')
                ->with('error', $msg);
        }
        $rules = UserMngValidation::createRules($allowedGroupKeys);

        if (! $this->validateData($input, $rules, [], config('Auth')->DBGroup)) {
            $errs   = $this->validator->getErrors();
            $errStr = is_array($errs) ? implode(' ', $errs) : (string) $errs;
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => $errStr,
                    'errors'  => $errs,
                ]);
            }

            return redirect()->back()
                ->withInput()
                ->with('message', 'error')
                ->with('error', $errStr)
                ->with('errors', $errs);
        }

        $user           = new User();
        $user->username = $input['username'];
        $user->email    = $input['email'];
        $user->password = $input['password'];
        $user->active   = ! empty($input['active']) && $input['active'] !== '0' && $input['active'] !== 'false';

        $passwordCheck = service('passwords')->check((string) $input['password'], $user);
        if (! $passwordCheck->isOK()) {
            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => $passwordCheck->reason(),
                ]);
            }

            return redirect()->back()
                ->withInput()
                ->with('message', 'validation')
                ->with('error', $passwordCheck->reason());
        }

        $users = auth()->getProvider();
        $db    = $this->userModel->db;
        $db->transBegin();

        try {

            if (! $users->save($user)) {
                $db->transRollback();
                $modelErrs = $users->errors();
                $errStr    = is_array($modelErrs) ? implode(' ', $modelErrs) : (string) $modelErrs;
                if ($this->isAjaxRequest()) {
                    return $this->response->setStatusCode(422)->setJSON([
                        'success' => false,
                        'message' => $errStr ?: lang('UserMng.addmodul.create_error'),
                    ]);
                }

                return redirect()->back()
                    ->withInput()
                    ->with('message', 'validation')
                    ->with('error', $errStr ?: lang('UserMng.addmodul.create_error'));
            }

            $insertedId  = (int) ($user->id ?? $users->getInsertID());
            $createdUser = $users->findById($insertedId);

            $assignedGroup = (string) (config('AuthGroups')->defaultGroup ?? 'user');
            if ($createdUser) {
                if (! $createdUser->active && ! $createdUser->isBanned()) {
                    $createdUser->ban(null);
                }
                $selectedGroup = (string) ($input['group'] ?? '');
                if ($selectedGroup !== '' && in_array($selectedGroup, $allowedGroupKeys, true)) {
                    $createdUser->syncGroups($selectedGroup);
                    $assignedGroup = $selectedGroup;
                } else {
                    if (! $isSuperAdmin && $actor !== null && ! $this->userModel->canActorAssignGroup($actor, $assignedGroup)) {
                        $assignedGroup = $allowedGroupKeys[0];
                    }
                    $createdUser->syncGroups($assignedGroup);
                }

                $firstName = ($input['first_name'] ?? '') !== '' ? (string) $input['first_name'] : (string) $createdUser->username;
                $lastName  = (string) ($input['last_name'] ?? '');
                $fullName  = trim($firstName . ' ' . $lastName);

                $profile = $this->profileModel->findByUserId($createdUser->id);
                if ($profile) {
                    $this->profileModel->update((int) $profile->id, [
                        'first_name' => $firstName,
                        'last_name'  => $lastName,
                        'full_name'  => $fullName,
                    ]);
                } else {
                    $this->profileModel->insert([
                        'user_id'    => (int) $createdUser->id,
                        'first_name' => $firstName,
                        'last_name'  => $lastName,
                        'full_name'  => $fullName,
                    ]);
                }
            }

            if ($db->transStatus() === false) {
                $db->transRollback();
                if ($this->isAjaxRequest()) {
                    return $this->response->setStatusCode(500)->setJSON([
                        'success' => false,
                        'message' => lang('UserMng.addmodul.create_error'),
                    ]);
                }

                return redirect()->back()->withInput()->with('error', lang('UserMng.addmodul.create_error'));
            }

            $db->transCommit();

            if ($createdUser) {
                $this->userModel->logUserActivity('create', (int) $createdUser->id, [
                    'new' => [
                        'username' => $createdUser->username,
                        'email'    => $input['email'],
                        'group'    => $assignedGroup,
                        'active'   => $createdUser->active ? 1 : 0,
                    ],
                ]);
            }

            if ($this->isAjaxRequest()) {
                return $this->response->setJSON([
                    'success' => true,
                    'userId'  => $insertedId,
                    'message' => lang('UserMng.form.success_text'),
                ]);
            }

            return redirect()->to('usermng')
                ->with('message', 'addsuccess')
                ->with('success', lang('UserMng.form.success_text'));
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'UserMngAddController::save error: ' . $e->getMessage());

            if ($this->isAjaxRequest()) {
                return $this->response->setStatusCode(500)->setJSON([
                    'success' => false,
                    'message' => lang('UserMng.addmodul.create_error'),
                ]);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', lang('UserMng.addmodul.create_error'));
        }
    }
}
