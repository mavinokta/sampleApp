<?php

declare(strict_types=1);

namespace Modules\UserMng\Controllers;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\UserMng\Libraries\UserAccessPolicyLibrary;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Libraries\UserDetailPayloadLibrary;
use Modules\UserMng\Models\UserModel;
use Psr\Log\LoggerInterface;

/**
 * ============================================================================
 * UserMngListController — user list, filtering and quick status controller
 * ============================================================================
 *
 * ARCHITECTURE LINKS:
 * - HTML + Alpine View : app/Modules/UserMng/Views/usermng/list/index.php
 * - Vue 3 SPA View     : app/Modules/UserMng/Frontend/views/UserMngList.vue
 * - Language file      : app/Modules/UserMng/Language/{tr,en}/UserMng.php -> lang('UserMng.xxx')
 *
 * CORE RESPONSIBILITIES:
 * 1. Paginates and filters the user list for both engines (HTML + Vue 3 SPA).
 * 2. Serves the `apiList` JSON endpoint for 0ms SPA stale-while-revalidate.
 * 3. Runs user deletion (`delete`) and live active/passive toggling (`active`) as CSRF-protected
 *    POST requests with a transaction and an audit trail entry.
 * ============================================================================
 */
final class UserMngListController extends WebBaseController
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
    protected string $subViewFolder = 'list';

    /**
     * Shield user model instance.
     *
     * @var UserModel
     */
    protected UserModel $userModel;

    /**
     * Initializes models and shared view state via the official CodeIgniter 4 lifecycle hook.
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
     * Lists users (HTML + Vue 3 dual engine) with the search filters and options kept in the session.
     *
     * @param int $page Page number
     * @return ResponseInterface|string
     */
    public function index(int $page = 1): ResponseInterface|string
    {
        $pager = service('pager');

        $dataLike   = [];
        $dataWhere  = [];
        $dataOption = [
            'limit'   => 10,
            'orderBy' => 'id ASC',
        ];

        $savedOption = session()->get('userDataOption') ?? [];
        if (! empty($savedOption) && is_array($savedOption)) {
            $dataOption = array_merge($dataOption, $savedOption);
        }

        if ($this->request->is('post')) {
            $postData  = $this->request->getPost() ?: [];
            $postLimit = $postData['userLimit'] ?? $postData['limit'] ?? null;
            $postOrder = isset($postData['orderBy']) ? trim((string) $postData['orderBy']) : null;
            unset($postData[csrf_token()], $postData['csrf_test_name'], $postData['userLimit'], $postData['limit'], $postData['orderBy']);

            $isOptionOnlyPost = (($postLimit !== null || $postOrder !== null) && empty($postData));

            if ($postOrder !== null && preg_match('/^(id|username|full_name|email|last_active|active)\s+(ASC|DESC)$/i', $postOrder, $m)) {
                $dataOption['orderBy'] = strtolower($m[1]) . ' ' . strtoupper($m[2]);
            }

            if ($isOptionOnlyPost) {
                $dataLike  = session()->get('userDataLike') ?? [];
                $dataWhere = session()->get('userDataWhere') ?? [];
                if ($postLimit !== null) {
                    $dataOption['limit'] = max(1, min(100, (int) $postLimit ?: 10));
                }
            } else {
                if ($postLimit !== null) {
                    $dataOption['limit'] = max(1, min(100, (int) $postLimit ?: 10));
                }

                $whereFields = [
                    'age',
                    'country',
                    'gender',
                    'city',
                    'active',
                    'group',
                    'has_direct_perms',
                ];

                $likeFields = [
                    'q',
                    'username',
                    'first_name',
                    'last_name',
                    'full_name',
                    'email',
                    'phone',
                ];

                $dataWhere = [];
                $dataLike  = [];

                foreach ($postData as $field => $value) {
                    if ($value !== '' && $value !== null) {
                        if (in_array($field, $whereFields, true)) {
                            $dataWhere[$field] = $value;
                        } elseif (in_array($field, $likeFields, true)) {
                            $dataLike[$field] = $value;
                        }
                    }
                }
            }

            $page = 1;
            session()->set([
                'userDataLike'   => $dataLike,
                'userDataWhere'  => $dataWhere,
                'userDataOption' => $dataOption,
                'userLimit'      => $dataOption['limit'],
            ]);
        } else {
            $currentEngine = session()->get('frontend_engine') ?? ($this->data['frontendEngine'] ?? 'html');
            if ($currentEngine === 'vue' && $page <= 1) {
                // Rule 3: Start with a clean filter state on fresh page load in Vue mode
                $dataLike  = [];
                $dataWhere = [];
                session()->set([
                    'userDataLike'  => $dataLike,
                    'userDataWhere' => $dataWhere,
                ]);
            } else {
                $dataLike  = session()->get('userDataLike') ?? [];
                $dataWhere = session()->get('userDataWhere') ?? [];
            }
        }

        $limitParam = (int) ($dataOption['limit'] ?? session()->get('userLimit') ?? 10);
        $limitParam = max(1, min(100, $limitParam));
        session()->set('userLimit', $limitParam);
        $dataOption['limit'] = $limitParam;

        if ($page < 1) {
            $page = 1;
        }

        $offset              = ($page - 1) * $limitParam;
        $dataOption['start'] = $offset;

        $total = $this->userModel->countUsersWithAccounts($dataLike, $dataWhere);
        $users = $this->userModel->getUsersWithAccounts(
            $dataLike,
            $dataWhere,
            (string) ($dataOption['orderBy'] ?? 'id ASC'),
            $limitParam,
            $offset
        );

        $pager->setPath('usermng');
        $pagerHtml = $pager->makeLinks($page, $limitParam, $total, 'tailwind', 2);

        $translatedGroups = $this->userModel->getTranslatedGroups();
        $groupsList       = [];
        foreach ($translatedGroups as $gKey => $gInfo) {
            $groupsList[] = [
                'key'   => $gKey,
                'name'  => $gKey,
                'title' => $gInfo['title'] ?? ucfirst((string) $gKey),
            ];
        }

        $actor          = auth()->user();
        $canAction      = $actor !== null && $actor->can('usermng.action');
        $canView        = UserAccessPolicyLibrary::canActorViewUser($actor);
        $canRoles       = $actor !== null && $actor->can('rolemng.access');
        $canManageRoles = $actor !== null && $actor->can('rolemng.action');

        $this->response->noCache();

        return $this->render("Modules\\UserMng\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", [
            'viewFolder'     => $this->viewFolder,
            'subViewFolder'  => $this->subViewFolder,
            'users'          => $users,
            'groups'         => $groupsList,
            'summary'        => UserDetailPayloadLibrary::getListSummaryCounts($this->userModel),
            'pager'          => $pagerHtml,
            'pagerHtml'      => $pagerHtml,
            'total'          => $total,
            'dataOption'     => $dataOption,
            'dataLike'       => $dataLike,
            'dataWhere'      => $dataWhere,
            'search'         => (string) ($dataLike['q'] ?? ''),
            'canAction'      => $canAction,
            'canView'        => $canView,
            'canRoles'       => $canRoles,
            'canManageRoles' => $canManageRoles,
            'localeCode'     => $this->request->getLocale(),
            'csrfHeaderName' => csrf_header(),
        ]);
    }

    /**
     * 0ms SPA stale-while-revalidate user list JSON endpoint (`GET /usermng/api/list`).
     *
     * @return ResponseInterface
     */
    public function apiList(): ResponseInterface
    {
        $actor  = auth()->user();
        $users  = [];
        $offset = 0;
        do {
            $batch = $this->userModel->getUsersWithAccounts([], [], 'id ASC', 100, $offset);
            foreach ($batch as $row) {
                $users[] = $row;
            }
            $offset += 100;
        } while (count($batch) === 100 && count($users) < 5000);

        $translatedGroups = $this->userModel->getTranslatedGroups();
        $groupsList       = [];
        foreach ($translatedGroups as $gKey => $gInfo) {
            $groupsList[] = [
                'key'   => $gKey,
                'name'  => $gKey,
                'title' => $gInfo['title'] ?? ucfirst((string) $gKey),
            ];
        }

        return $this->csrfJsonResponse([
            'success'        => true,
            'users'          => $users,
            'groups'         => $groupsList,
            'summary'        => UserDetailPayloadLibrary::getListSummaryCounts($this->userModel),
            'total'          => count($users),
            'canAction'      => $actor !== null && $actor->can('usermng.action'),
            'canView'        => UserAccessPolicyLibrary::canActorViewUser($actor),
            'canRoles'       => $actor !== null && $actor->can('rolemng.access'),
            'canManageRoles' => $actor !== null && $actor->can('rolemng.action'),
        ]);
    }

    /**
     * Returns the current CSRF token (`GET /usermng/csrf` — used by SPA/AJAX when a token expires).
     *
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        return $this->csrfJsonResponse([
            'success'    => true,
            'tokenName'  => csrf_token(),
            'headerName' => csrf_header(),
            'hash'       => csrf_hash(),
        ]);
    }

    /**
     * Clears the user list filters from the session and returns to the list.
     *
     * @return ResponseInterface
     */
    public function reset(): ResponseInterface
    {
        session()->remove('userDataLike');
        session()->remove('userDataWhere');
        session()->remove('userDataOption');

        return redirect()->to('usermng');
    }

    /**
     * Exports the user list as CSV with a UTF-8 BOM and formula-injection protection (`GET /usermng/export`).
     *
     * @return ResponseInterface
     */
    public function export(): ResponseInterface
    {
        $this->response->noCache();

        if (! UserAccessPolicyLibrary::canActorViewUser(auth()->user())) {
            return redirect()->to('usermng')->with('error', lang('UserMng.access_denied'));
        }

        $q              = trim((string) ($this->request->getGet('q') ?? ''));
        $email          = trim((string) ($this->request->getGet('email') ?? ''));
        $group          = trim((string) ($this->request->getGet('group') ?? ''));
        $activeParam    = $this->request->getGet('active');
        $active         = $activeParam !== null ? trim((string) $activeParam) : '';
        $directParam    = trim((string) ($this->request->getGet('has_direct_perms') ?? ''));
        $exportAll      = trim((string) ($this->request->getGet('export_all') ?? '')) === '1';
        $hasQueryFilter = ($q !== '' || $email !== '' || $group !== '' || $active !== '' || $directParam !== '');

        if ($hasQueryFilter || $exportAll) {
            $dataLike  = array_filter(['q' => $q, 'email' => $email], static fn (string $v): bool => $v !== '');
            $dataWhere = [];
            if ($group !== '') {
                $dataWhere['group'] = $group;
            }
            if ($active === '0' || $active === '1') {
                $dataWhere['active'] = $active;
            }
            if ($directParam === '1') {
                $dataWhere['has_direct_perms'] = '1';
            }
        } else {
            $dataLike  = (array) (session()->get('userDataLike') ?? []);
            $dataWhere = (array) (session()->get('userDataWhere') ?? []);
        }

        $rawOrderBy  = str_ireplace('fullName ', 'full_name ', trim((string) ($this->request->getGet('orderBy') ?? '')));
        $exportOrder = (string) ((session()->get('userDataOption')['orderBy'] ?? null) ?: 'id ASC');
        if ($rawOrderBy !== '' && preg_match('/^(id|username|full_name|email|last_active|active)\s+(ASC|DESC)$/i', $rawOrderBy, $m)) {
            $exportOrder = strtolower($m[1]) . ' ' . strtoupper($m[2]);
        }

        $users  = [];
        $offset = 0;
        do {
            $batch = $this->userModel->getUsersWithAccounts((array) $dataLike, (array) $dataWhere, $exportOrder, 100, $offset);
            foreach ($batch as $row) {
                $users[] = $row;
            }
            $offset += 100;
        } while (count($batch) === 100 && count($users) < 5000);

        $filename = 'users_export_' . date('YmdHis') . '.csv';

        $headers = [
            lang('UserMng.id'),
            lang('UserMng.username'),
            lang('UserMng.name_surname'),
            lang('UserMng.email'),
            lang('UserMng.user_group'),
            lang('UserMng.status'),
        ];

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map(fn ($v): string => $this->sanitizeCsvCell($v), $headers), ',', '"', '\\');

        foreach ($users as $u) {
            $fullName = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->full_name ?? '-');
            $row      = [
                (string) ($u->id ?? ''),
                (string) ($u->username ?? ''),
                $fullName,
                (string) ($u->email ?? ''),
                (string) ($u->groups_text ?? '-'),
                ! empty($u->active) ? lang('UserMng.active') : lang('UserMng.inactive'),
            ];
            fputcsv($handle, array_map(fn ($v): string => $this->sanitizeCsvCell($v), $row), ',', '"', '\\');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $this->response
            ->noCache()
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($csv);
    }

    /**
     * Neutralizes a cell value against CSV / formula injection (`=`, `+`, `-`, `@`, TAB, CR).
     * Private so it can never be served as a URL action (CI4 "Protecting Methods").
     *
     * @param mixed $value Raw CSV cell value
     * @return string
     */
    private function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        $str = (string) $value;
        if ($str !== '' && ! is_numeric($str)) {
            $trimmed   = (string) preg_replace('/^[\p{Z}\p{C}]+/u', '', $str);
            $firstRaw  = $str[0];
            $firstTrim = $trimmed !== '' ? $trimmed[0] : '';
            if (
                in_array($firstRaw, ['=', '+', '-', '@', "\t", "\r", "\n"], true)
                || in_array($firstTrim, ['=', '+', '-', '@', "\t", "\r", "\n"], true)
            ) {
                return "'" . $str;
            }
        }

        return $str;
    }

    /**
     * Deletes a user account and its profile (`POST /usermng/delete/(:num)`).
     * Accepts either a `user_id` or a `profiles.id`; deleting your own account is blocked.
     *
     * @param int|string $id Target `user_id` or `profiles.id`
     * @return ResponseInterface
     */
    public function delete(int|string $id): ResponseInterface
    {
        if (! auth()->user()?->can('usermng.action')) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success'    => false,
                    'error_code' => 'FORBIDDEN',
                    'message'    => lang('UserMng.delete_denied'),
                ], 403);
            }

            return redirect()->to('usermng')->with('error', lang('UserMng.delete_denied'));
        }

        [$user, $profile] = $this->userModel->resolveUserAndProfile($id);
        if (! $user && ! $profile) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('UserMng.user_not_found'),
                ], 404);
            }

            return redirect()->to('usermng')->with('error', lang('UserMng.user_not_found'));
        }

        $actor        = auth()->user();
        $targetUserId = $user ? (int) $user->id : (int) ($profile->user_id ?? 0);
        if ($user !== null && ($actor === null || ! $this->userModel->canActorManageUser($actor, $user))) {
            $msg = lang('UserMng.delete_denied');
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success'    => false,
                    'error_code' => 'FORBIDDEN',
                    'message'    => $msg,
                ], 403);
            }

            return redirect()->to('usermng')->with('error', $msg);
        }

        if ($targetUserId > 0 && $targetUserId === (int) auth()->id()) {
            $msg = lang('UserMng.delete_denied');
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => $msg,
                ], 422);
            }

            return redirect()->to('usermng')->with('error', $msg);
        }

        // Account deletion requires a fresh Sudo Mode confirmation (`SEC-05`, `[A6]`)
        if (! SudoModeLibrary::ensureConfirmedOrVerify(SudoModeLibrary::resolveInlinePassword($this->readJsonOrPostPayload()))) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse(SudoModeLibrary::requiredPayload(), 428);
            }

            return redirect()->to('usermng')->with('error', lang('Settings.sec_policy.sudo_required'));
        }

        $deleted = $this->userModel->deleteUserAccount(
            $targetUserId,
            $profile && ! empty($profile->id) ? (int) $profile->id : null
        );
        if ($deleted) {
            if ($this->isAjaxRequest()) {
                return $this->csrfJsonResponse([
                    'success'   => true,
                    'deletedId' => $targetUserId ?: (int) $id,
                    'message'   => lang('UserMng.delete_success'),
                ]);
            }

            return redirect()->to('usermng')->with('success', lang('UserMng.delete_success'));
        }

        if ($this->isAjaxRequest()) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('UserMng.delete_error'),
            ], 500);
        }

        return redirect()->to('usermng')->with('error', lang('UserMng.delete_error'));
    }

    /**
     * Live active/passive toggle from the list table (`POST /usermng/active/(:num)`).
     *
     * @param int $id Target Shield user ID
     * @return ResponseInterface
     */
    public function active(int $id): ResponseInterface
    {
        if (! auth()->user()?->can('usermng.action')) {
            return $this->csrfJsonResponse([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => lang('UserMng.edit_denied'),
            ], 403);
        }

        $user = $this->userModel->findById($id);
        if (! $user) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('UserMng.user_not_found'),
            ], 404);
        }

        $actor = auth()->user();
        if ($actor === null || ! $this->userModel->canActorManageUser($actor, $user)) {
            return $this->csrfJsonResponse([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => lang('UserMng.edit_denied'),
            ], 403);
        }

        $oldActive = (int) ($user->active ?? 0);
        $payload   = $this->readJsonOrPostPayload();
        $postData  = $payload['data'] ?? null;
        if ($postData === null) {
            $active = $oldActive ? 0 : 1;
        } else {
            $active = ($postData === 'true' || $postData === '1' || $postData === 1 || $postData === true) ? 1 : 0;
        }

        // Prevent deactivating your own session
        if ($id === (int) auth()->id() && $active === 0) {
            return $this->csrfJsonResponse([
                'success' => false,
                'active'  => $oldActive,
                'message' => lang('UserMng.edit_denied'),
            ], 422);
        }

        if (UserAccountLifecycleLibrary::syncUserActiveAndBanState($this->userModel, $user, $active === 1)) {
            if ($oldActive !== $active) {
                $this->userModel->logUserActivity('update', $id, [
                    'changes' => [
                        'active' => [
                            'old' => (string) $oldActive,
                            'new' => (string) $active,
                        ],
                    ],
                ]);
                if ($active === 0) {
                    UserAccountLifecycleLibrary::revokeAllSessionsAndTokensForUser($this->userModel->db, $id, $user);
                    Events::trigger('user.deactivated', $id);
                }
            }

            return $this->csrfJsonResponse([
                'success' => true,
                'active'  => $active,
                'message' => lang('UserMng.status_update_success'),
            ]);
        }

        return $this->csrfJsonResponse([
            'success' => false,
            'message' => lang('UserMng.status_update_error'),
        ], 500);
    }
}
