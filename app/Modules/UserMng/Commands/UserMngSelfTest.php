<?php

declare(strict_types=1);

namespace Modules\UserMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Modules\LegalMng\Filters\LegalConsentFilter;
use Modules\Profile\Libraries\GoogleOAuthLibrary;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\UserMng\Entities\User as UserMngEntity;
use Modules\UserMng\Controllers\GoogleLoginController;
use Modules\UserMng\Controllers\UserMngAddController;
use Modules\UserMng\Controllers\UserMngListController;
use Modules\UserMng\Controllers\UserMngProfileController;
use Modules\UserMng\Controllers\UserMngSecurityController;
use Modules\UserMng\Controllers\UserMngStatusController;
use Modules\UserMng\Filters\ActiveAccountAuthFilter;
use Modules\UserMng\Handlers\UserCreatedHandler;
use Modules\UserMng\Libraries\UserAccessPolicyLibrary;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;
use Modules\UserMng\Libraries\UserAvatarUploadLibrary;
use Modules\UserMng\Libraries\UserDetailPayloadLibrary;
use Modules\UserMng\Libraries\UserListQueryLibrary;
use Modules\UserMng\Models\UserModel;
use Modules\UserMng\Validation\GoogleCompleteValidation;
use Modules\UserMng\Validation\UserMngValidation;

/**
 * Read-only self-test command of the UserMng module (`php spark usermng:selftest`).
 *
 * Does NOT write to the database. Verifies that the Biblio & Profile gold-standard security /
 * integrity / performance rules (standalone `final class` controllers with `initController()`,
 * zero traits, zero intermediate BaseController, zero screen `partials/`, PK mass-assignment protection,
 * input normalization, validation rules, safe sorting/filtering in `getUsersWithAccounts`,
 * `ProfileImageStorage` integration and view security patterns) are all in place.
 */
final class UserMngSelfTest extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'UserMng';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'usermng:selftest';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Read-only security, integrity, and performance self-test suite for the UserMng module.';

    /**
     * Number of failed checks.
     *
     * @var int
     */
    private int $fail = 0;

    /**
     * Prints one check result and counts failures.
     *
     * @param string $label Check description
     * @param bool   $ok    Whether the check passed
     * @param string $extra Optional detail printed after the label
     *
     * @return void
     */
    private function check(string $label, bool $ok, string $extra = ''): void
    {
        CLI::write(($ok ? '[OK]   ' : '[FAIL] ') . $label . ($extra !== '' ? "  ($extra)" : ''), $ok ? 'green' : 'red');
        if (! $ok) {
            $this->fail++;
        }
    }

    /**
     * Runs all read-only UserMng self-test checks.
     *
     * @param array<int|string, string> $params
     * @return int
     */
    public function run(array $params): int
    {
        // 1) Zero-Trait final UserModel & Controllers (AGENTS.md Gold Standard)
        $ctrlClasses = [
            GoogleLoginController::class,
            UserMngListController::class,
            UserMngAddController::class,
            UserMngProfileController::class,
            UserMngSecurityController::class,
            UserMngStatusController::class,
        ];
        $allFinalZeroTrait = (new \ReflectionClass(UserModel::class))->isFinal()
            && (new \ReflectionClass(UserModel::class))->getTraitNames() === []
            && (new \ReflectionClass(UserAccessPolicyLibrary::class))->isFinal()
            && (new \ReflectionClass(UserAccessPolicyLibrary::class))->getTraitNames() === []
            && (new \ReflectionClass(UserAvatarUploadLibrary::class))->isFinal()
            && (new \ReflectionClass(UserAvatarUploadLibrary::class))->getTraitNames() === []
            && (new \ReflectionClass(UserListQueryLibrary::class))->isFinal()
            && (new \ReflectionClass(UserListQueryLibrary::class))->getTraitNames() === []
            && (new \ReflectionClass(ActiveAccountAuthFilter::class))->isFinal()
            && (new \ReflectionClass(ActiveAccountAuthFilter::class))->getTraitNames() === []
            && ! is_dir(APPPATH . 'Modules/UserMng/Models/Traits')
            && ! is_file(APPPATH . 'Modules/UserMng/Controllers/UserMngBaseController.php')
            && ! is_file(APPPATH . 'Modules/UserMng/Controllers/AuthController.php')
            && ! is_dir(APPPATH . 'Modules/UserMng/Views/usermng/add/partials')
            && ! is_dir(APPPATH . 'Modules/UserMng/Views/usermng/list/partials')
            && ! is_dir(APPPATH . 'Modules/UserMng/Views/usermng/edit/partials');
        foreach ($ctrlClasses as $cc) {
            $rc = new \ReflectionClass($cc);
            if (! $rc->isFinal() || $rc->getTraitNames() !== []) {
                $allFinalZeroTrait = false;
            }
        }
        $this->check(
            'UserModel and all 5 UserMng controllers are final classes with zero traits & zero screen partials',
            $allFinalZeroTrait
        );

        // 2) Mass assignment protection (id and auto-timestamps outside allowedFields per CI4 User Guide)
        $um        = new UserModel();
        $umAllowed = (fn () => $this->allowedFields)->call($um);
        $this->check('id not in UserModel::allowedFields', ! in_array('id', $umAllowed, true));
        $this->check(
            'created_at/updated_at/deleted_at not in UserModel::allowedFields',
            ! in_array('created_at', $umAllowed, true)
                && ! in_array('updated_at', $umAllowed, true)
                && ! in_array('deleted_at', $umAllowed, true)
        );

        // 2b) Official CI4 Controller, Filter & Request patterns
        $ctrlFiles = [
            APPPATH . 'Modules/UserMng/Controllers/UserMngListController.php',
            APPPATH . 'Modules/UserMng/Controllers/UserMngAddController.php',
            APPPATH . 'Modules/UserMng/Controllers/UserMngProfileController.php',
            APPPATH . 'Modules/UserMng/Controllers/UserMngSecurityController.php',
            APPPATH . 'Modules/UserMng/Controllers/UserMngStatusController.php',
        ];
        $noGetVar   = true;
        $noRawExit  = true;
        $usesRender = true;
        foreach ($ctrlFiles as $cf) {
            $src = (string) file_get_contents($cf);
            if (str_contains($src, '->getVar(')) {
                $noGetVar = false;
            }
            if (preg_match('/\b(exit|die)\s*(;|\()/i', $src) || preg_match('/(?<!->)\bheader\s*\(/i', $src)) {
                $noRawExit = false;
            }
        }
        foreach ([
            APPPATH . 'Modules/UserMng/Controllers/UserMngListController.php',
            APPPATH . 'Modules/UserMng/Controllers/UserMngAddController.php',
            APPPATH . 'Modules/UserMng/Controllers/UserMngProfileController.php',
        ] as $viewCtrl) {
            if (! str_contains((string) file_get_contents($viewCtrl), '$this->render(')) {
                $usesRender = false;
            }
        }
        $routesSrc = (string) file_get_contents(APPPATH . 'Modules/UserMng/Config/Routes.php');
        $this->check('No $this->request->getVar() in UserMng controllers', $noGetVar);
        $this->check('No raw header()/exit/die in UserMng controllers (CI4 Filter & ResponseInterface standard)', $noRawExit);
        $this->check('UserMng view controllers use $this->render()', $usesRender);
        $this->check(
            'UserMng Routes.php uses official custom_permission filters for view/action routes',
            str_contains($routesSrc, 'custom_permission:usermng.access')
                && str_contains($routesSrc, 'custom_permission:usermng.view,usermng.action')
                && str_contains($routesSrc, 'custom_permission:usermng.action')
        );
        $filtersConfig = config(\Config\Filters::class);
        $csrfBefore    = (array) ($filtersConfig->filters['csrf']['before'] ?? []);
        $regGuardPaths = (array) ($filtersConfig->filters['legal_register_guard']['before'] ?? []);
        $regGuardAlias = $filtersConfig->aliases['legal_register_guard'] ?? null;
        $this->check(
            'UserMng Registrar::Filters() enforces CSRF, active_account_auth & auth-rates on Shield auth routes',
            in_array('login', $csrfBefore, true)
                && in_array('login/*', $csrfBefore, true)
                && ! in_array('register', $csrfBefore, true)
                && in_array('auth/a/*', $csrfBefore, true)
                && $regGuardAlias === [CSRF::class, LegalConsentFilter::class]
                && in_array('register', $regGuardPaths, true)
                && in_array('register/*', $regGuardPaths, true)
                && in_array('forgot-password', (array) ($filtersConfig->filters['active_account_auth']['before'] ?? []), true)
                && ! in_array('sifremi-unuttum', (array) ($filtersConfig->filters['active_account_auth']['before'] ?? []), true)
                && ! in_array('auth/*', (array) ($filtersConfig->filters['auth-rates']['before'] ?? []), true)
        );

        // 3) Input normalizer ("null" / "undefined" -> "")
        $normInput = UserMngValidation::normalizeInput([
            'first_name' => '  Zeynep  ',
            'city'       => 'null',
            'gender'     => 'undefined',
            'groups'     => ['admin', 'user'],
        ]);
        $this->check(
            'UserMngValidation::normalizeInput strips "null"/"undefined" and preserves arrays',
            $normInput['first_name'] === 'Zeynep'
                && $normInput['city'] === ''
                && $normInput['gender'] === ''
                && $normInput['groups'] === ['admin', 'user']
        );

        // 4) Validation rules check (read-only)
        $v = service('validation');
        $v->reset();
        $v->setRules(UserMngValidation::createRules(['user', 'admin']));
        $badCreate = $v->run([
            'first_name' => 'A',
            'last_name'  => '',
            'username'   => 'ab',
            'email'      => 'not-an-email',
            'password'   => 'short',
            'group'      => 'invalid_group',
        ]);
        $createErrs = $v->getErrors();
        $this->check(
            'UserMngValidation::createRules rejects invalid user creation payload',
            ! $badCreate && isset($createErrs['first_name'], $createErrs['last_name'], $createErrs['username'], $createErrs['email'], $createErrs['password'], $createErrs['group']),
            count($createErrs) . ' rules verified'
        );

        $v->reset();
        $v->setRules(UserMngValidation::profileUpdateRules());
        $badProfile = $v->run([
            'first_name' => 'A',
            'last_name'  => '',
            'age'        => '200',
            'gender'     => 'invalid',
        ]);
        $profileErrs = $v->getErrors();
        $this->check(
            'UserMngValidation::profileUpdateRules rejects invalid profile update payload',
            ! $badProfile && isset($profileErrs['first_name'], $profileErrs['last_name'], $profileErrs['age'], $profileErrs['gender']),
            count($profileErrs) . ' rules verified'
        );

        // 5) UserModel::getUsersWithAccounts query & safe SQL ordering/filtering (read-only)
        try {
            $rows = $um->getUsersWithAccounts(
                ['q' => ''],
                ['group' => 'admin'],
                'users.id DESC; DROP TABLE users;--',
                5,
                0
            );
            $count = $um->countUsersWithAccounts(['q' => ''], []);
            $this->check(
                'UserModel::getUsersWithAccounts & countUsersWithAccounts execute safely with parameterized filters and whitelisted ORDER BY',
                is_array($rows) && is_int($count),
                "total={$count}, sample=" . count($rows)
            );
        } catch (\Throwable $e) {
            $this->check('UserModel::getUsersWithAccounts & countUsersWithAccounts execute safely', false, $e->getMessage());
        }

        // 6) Audit history query (read-only)
        try {
            $firstUser    = $um->orderBy('id', 'ASC')->first();
            $sampleUserId = (int) ($firstUser->id ?? 1);
            $history      = $um->getUserActivityHistory($sampleUserId, null, 5);
            $this->check('UserModel::getUserActivityHistory runs cleanly', is_array($history), "userId={$sampleUserId}");
        } catch (\Throwable $e) {
            $this->check('UserModel::getUserActivityHistory runs cleanly', false, $e->getMessage());
        }

        // 7) Views compliance check (no custom style="", no select-none across admin & auth views)
        $viewFiles = [
            APPPATH . 'Modules/UserMng/Views/auth/layout.php',
            APPPATH . 'Modules/UserMng/Views/auth/login.php',
            APPPATH . 'Modules/UserMng/Views/auth/register.php',
            APPPATH . 'Modules/UserMng/Views/auth/magic_link_form.php',
            APPPATH . 'Modules/UserMng/Views/auth/magic_link_message.php',
            APPPATH . 'Modules/UserMng/Views/auth/email_2fa_show.php',
            APPPATH . 'Modules/UserMng/Views/auth/email_2fa_verify.php',
            APPPATH . 'Modules/UserMng/Views/auth/email_activate_show.php',
            APPPATH . 'Modules/UserMng/Views/auth/google_complete.php',
            APPPATH . 'Modules/UserMng/Views/usermng/list/content.php',
            APPPATH . 'Modules/UserMng/Views/usermng/list/delete_modal.php',
            APPPATH . 'Modules/UserMng/Views/usermng/list/filters_strip.php',
            APPPATH . 'Modules/UserMng/Views/usermng/list/index.php',
            APPPATH . 'Modules/UserMng/Views/usermng/list/script.php',
            APPPATH . 'Modules/UserMng/Views/usermng/add/content.php',
            APPPATH . 'Modules/UserMng/Views/usermng/add/index.php',
            APPPATH . 'Modules/UserMng/Views/usermng/add/script.php',
            APPPATH . 'Modules/UserMng/Views/usermng/edit/content.php',
            APPPATH . 'Modules/UserMng/Views/usermng/edit/helpers_script.php',
            APPPATH . 'Modules/UserMng/Views/usermng/edit/index.php',
            APPPATH . 'Modules/UserMng/Views/usermng/edit/permissions_panel.php',
            APPPATH . 'Modules/UserMng/Views/usermng/edit/security_panel.php',
            APPPATH . 'Modules/UserMng/Views/usermng/edit/script.php',
        ];
        $allViewsExist    = true;
        $noSelectNone     = true;
        $noInlineStyle    = true;
        $noBrowserConfirm = true;
        foreach ($viewFiles as $vf) {
            if (! is_file($vf)) {
                $allViewsExist = false;
                continue;
            }
            $contents = (string) file_get_contents($vf);
            if (str_contains($contents, 'select-none')) {
                $noSelectNone = false;
            }
            if (preg_match('/style\s*=\s*["\']/i', $contents)) {
                $noInlineStyle = false;
            }
            if (preg_match('/onsubmit\s*=\s*["\']return\s+confirm/i', $contents)) {
                $noBrowserConfirm = false;
            }
        }
        $this->check('All 23 UserMng HTML/SSR & Auth view files exist', $allViewsExist);
        $this->check('No select-none in UserMng views (Universal Blue Drag Text Selection)', $noSelectNone);
        $this->check('No inline style="..." in UserMng views (Strict No-Custom-CSS)', $noInlineStyle);
        $this->check('No browser confirm() in UserMng HTML views (Biblio delete_confirm_modal parity)', $noBrowserConfirm);

        // 7a) Admin user creation isolation, device revocation on deactivation/deletion & self-password verification
        $addCtrlSrc  = (string) file_get_contents(APPPATH . 'Modules/UserMng/Controllers/UserMngAddController.php');
        $listCtrlSrc = (string) file_get_contents(APPPATH . 'Modules/UserMng/Controllers/UserMngListController.php');
        $profCtrlSrc = (string) file_get_contents(APPPATH . 'Modules/UserMng/Controllers/UserMngProfileController.php');
        $secCtrlSrc  = (string) file_get_contents(APPPATH . 'Modules/UserMng/Controllers/UserMngSecurityController.php');
        $userModSrc  = (string) file_get_contents(APPPATH . 'Modules/UserMng/Models/UserModel.php');
        $this->check(
            'UserMngAddController::save does not emit synthetic self-registration KVKK events',
            ! str_contains($addCtrlSrc, "Events::trigger('register'")
        );
        $lifecycleSrc = (string) file_get_contents(APPPATH . 'Modules/UserMng/Libraries/UserAccountLifecycleLibrary.php');
        $this->check(
            'Deactivation, password change, and deletion invoke UserAccountLifecycleLibrary revocation and purge helpers',
            str_contains($listCtrlSrc, 'UserAccountLifecycleLibrary::revokeAllSessionsAndTokensForUser(')
                && str_contains($profCtrlSrc, 'UserAccountLifecycleLibrary::revokeAllSessionsAndTokensForUser(')
                && str_contains($secCtrlSrc, 'UserAccountLifecycleLibrary::purgePendingAuthIdentities(')
                && str_contains($userModSrc, 'UserAccountLifecycleLibrary::purgePendingAuthIdentities(')
                && str_contains($userModSrc, 'UserAccountLifecycleLibrary::revokeAllSessionsAndTokensForUser(')
                && str_contains($userModSrc, 'UserAccountLifecycleLibrary::purgeDeletedUserArtifacts(')
                && str_contains($lifecycleSrc, 'UserDeviceTracker::revokeAllOtherDevices(')
                && str_contains($lifecycleSrc, 'UserDeviceTracker::purgeUserSettings(')
        );
        $this->check(
            'UserMngSecurityController verifies currentPassword when an admin updates their own password',
            str_contains($secCtrlSrc, '$isSelf') && str_contains($secCtrlSrc, "service('passwords')->verify(")
        );

        // 7d) File line/byte budget headroom check across UserMng
        $budgetOk = true;
        $uIt      = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Modules/UserMng', \FilesystemIterator::SKIP_DOTS));
        foreach ($uIt as $uf) {
            if (! $uf->isFile()) {
                continue;
            }
            $uRaw   = (string) file_get_contents($uf->getPathname());
            $uLines = substr_count(rtrim($uRaw, "\n"), "\n") + 1;
            if ($uLines >= 700 || strlen($uRaw) >= 40000) {
                $budgetOk = false;
            }
        }
        $this->check('All files in app/Modules/UserMng stay under <700 lines and <40,000 bytes', $budgetOk);
        $authLogoutOk = true;
        foreach ([
            APPPATH . 'Modules/UserMng/Views/auth/email_2fa_show.php',
            APPPATH . 'Modules/UserMng/Views/auth/email_2fa_verify.php',
            APPPATH . 'Modules/UserMng/Views/auth/email_activate_show.php',
        ] as $authActionView) {
            if (! str_contains((string) file_get_contents($authActionView), "url_to('logout')")) {
                $authLogoutOk = false;
            }
        }
        $this->check('Pending Auth action views link Back to Login via url_to(\'logout\') to clear pending session state', $authLogoutOk);

        // 7c) List payload strips private admin notes universally
        $maskedRows = UserDetailPayloadLibrary::enrichUserListBadges(
            $um->db,
            [(object) ['id' => 999999, 'username' => 'probe', 'notes' => 'secret-admin-note', 'groups' => []]],
            ''
        );
        $this->check(
            'UserDetailPayloadLibrary::enrichUserListBadges masks admin notes from list payloads',
            isset($maskedRows[0]) && $maskedRows[0]->notes === null
        );

        // 7b) TR/EN language key symmetry & zero optional module group leakage
        $trLang = require APPPATH . 'Modules/UserMng/Language/tr/UserMng.php';
        $enLang = require APPPATH . 'Modules/UserMng/Language/en/UserMng.php';
        $langOk = is_array($trLang) && is_array($enLang)
            && array_keys($trLang) === array_keys($enLang)
            && ! isset($trLang['groups']['rx'])
            && ! isset($enLang['groups']['rx'])
            && isset($trLang['perm_panel'], $enLang['perm_panel'])
            && array_keys($trLang['perm_panel']) === array_keys($enLang['perm_panel']);
        $this->check('TR & EN UserMng language files have symmetric keys and zero optional module leakage', $langOk);

        // 8) CSV Formula Injection protection (Biblio CSV export parity)
        $listCtrl = new UserMngListController();
        // sanitizeCsvCell() is protected (not routable), so call it through reflection
        $sanitize = (new \ReflectionMethod($listCtrl, 'sanitizeCsvCell'))->getClosure($listCtrl);
        $this->check(
            'CSV formula injection neutralized in UserMngListController::sanitizeCsvCell',
            $sanitize('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")"
                && $sanitize('+SUM(A1)') === "'+SUM(A1)"
                && $sanitize('-12') === '-12'
                && $sanitize('admin') === 'admin'
        );

        // 9) ProfileImageStorage availability & method parity
        $this->check(
            'ProfileImageStorage methods available for UserMng avatars',
            class_exists(ProfileImageStorage::class)
                && method_exists(ProfileImageStorage::class, 'validateUploadedFile')
                && method_exists(ProfileImageStorage::class, 'storeUploadedFile')
                && method_exists(ProfileImageStorage::class, 'storeBase64Image')
                && method_exists(ProfileImageStorage::class, 'deleteImageWithThumb')
        );

        // 10) Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)
        $origReq    = service('request');
        $origLocale = \Locale::getDefault();
        $prevEngine = session()->get('frontend_engine');
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $viewMock = [
                'viewFolder'     => 'usermng',
                'subViewFolder'  => 'list',
                'siteTitle'      => 'Test',
                'users'          => [],
                'search'         => '',
                'dataLike'       => [],
                'dataWhere'      => [],
                'dataOption'     => ['limit' => 10],
                'total'          => 0,
                'pagerHtml'      => '',
                'pager'          => '',
                'canAction'      => true,
                'canView'        => true,
                'canRoles'       => true,
                'canManageRoles' => true,
            ];

            session()->set('frontend_engine', 'html');
            $htmlOut = view('Modules\\UserMng\\Views\\usermng\\list\\index', $viewMock + ['frontendEngine' => 'html'], ['saveData' => false]);
            $trHtml  = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($htmlOut));
            $htmlOk  = $trHtml->isOK() && $trHtml->seeElement('#ci4-html-main') && $trHtml->seeXPath('//meta[@name="X-CSRF-TOKEN"]');

            $addOut  = view('Modules\\UserMng\\Views\\usermng\\add\\index', ['viewFolder' => 'usermng', 'subViewFolder' => 'add', 'siteTitle' => 'Test', 'groups' => [], 'frontendEngine' => 'html'], ['saveData' => false]);
            $trAdd   = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($addOut));
            $addOk   = $trAdd->isOK() && $trAdd->seeElement('#userAddForm');

            $roEditOut = view('Modules\\UserMng\\Views\\usermng\\edit\\index', [
                'viewFolder'    => 'usermng',
                'subViewFolder' => 'edit',
                'siteTitle'     => 'Test',
                'user'          => (object) ['id' => 99, 'username' => 'auditor', 'email' => 'a@example.com', 'active' => 1, 'is_self' => false, 'is_readonly' => true, 'can_edit' => false, 'can_manage_permissions' => false],
                'profile'       => (object) ['id' => 99, 'first_name' => 'Read', 'last_name' => 'Only'],
                'canEditUser'   => false,
                'frontendEngine' => 'html',
            ], ['saveData' => false]);
            $trEditRo = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($roEditOut));
            $roEditOk = $trEditRo->isOK() && str_contains($roEditOut, lang('UserMng.readonly_badge')) && ! str_contains($roEditOut, lang('UserMng.security.update'));

            session()->set('frontend_engine', 'vue');
            $vueOut = view('Modules\\UserMng\\Views\\usermng\\list\\index', $viewMock + ['frontendEngine' => 'vue'], ['saveData' => false]);
            $trVue  = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($vueOut));
            $vueOk  = $trVue->isOK()
                && $trVue->seeElement('#app')
                && $trVue->dontSeeElement('#ci4-html-main')
                && str_contains($vueOut, "window.vueModule = 'usermng'");

            $this->check('Runtime Dual-Engine DOM assertions (`TestResponse` list, add, read-only edit & Vue bridge)', $htmlOk && $addOk && $roEditOk && $vueOk);
        } catch (\Throwable $e) {
            $this->check('Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)', false, $e->getMessage());
        } finally {
            \Locale::setDefault($origLocale);
            $prevEngine === null ? session()->remove('frontend_engine') : session()->set('frontend_engine', $prevEngine);
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('renderer');
            Services::resetSingle('language');
        }

        // 11) Fail-closed null-actor policy checks
        $dummySuper = new UserMngEntity(['id' => 999999, 'username' => 'dummy_super']);
        $this->check(
            'Fail-closed policy for null actor (canActorViewUser=false, shouldMaskUserNotes=true, list badge can_manage=false)',
            UserAccessPolicyLibrary::canActorViewUser(null) === false
                && UserAccessPolicyLibrary::shouldMaskUserNotes(null, $dummySuper, $um) === true
                && isset($maskedRows[0]) && $maskedRows[0]->can_manage === false
        );

        // 12) Validation edge cases: empty allowedGroups fails closed & password max-length enforced
        $emptyRules = UserMngValidation::createRules([]);
        $v->reset();
        $v->setRules(['group' => $emptyRules['group']]);
        $emptyGroupOk   = $v->run(['group' => 'user']);
        $emptyGroupErrs = $v->getErrors();

        $v->reset();
        $v->setRules(UserMngValidation::passwordRules());
        $longPassword = str_repeat('Aa1!', 75);
        $longPassOk   = $v->run([
            'newPassword'     => $longPassword,
            'confirmPassword' => $longPassword,
        ]);
        $longPassErrs = $v->getErrors();

        $this->check(
            'Validation edge cases: empty allowedGroups fails closed and >max password length is rejected',
            ! $emptyGroupOk && isset($emptyGroupErrs['group']) && ! $longPassOk && isset($longPassErrs['newPassword'])
        );

        // 13) Strict ID resolution without profile-ID fallback or read mutation
        try {
            $missingPair = $um->resolveUserAndProfile(999999999, false);
            $this->check(
                'UserModel::resolveUserAndProfile(999999999, false) strictly returns [null, null]',
                $missingPair === [null, null]
            );
        } catch (\Throwable $e) {
            $this->check('UserModel::resolveUserAndProfile(999999999, false) strictly returns [null, null]', false, $e->getMessage());
        }

        // 14) Frontend HTTP wrapper delegation & typography guard
        $httpJs     = (string) file_get_contents(APPPATH . 'Modules/UserMng/Frontend/utils/usermngHttp.js');
        $noTinyText = true;
        foreach ([APPPATH . 'Modules/UserMng/Views', APPPATH . 'Modules/UserMng/Frontend'] as $uiDir) {
            $uiIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uiDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($uiIt as $uiFile) {
                if ($uiFile->isFile() && str_contains((string) file_get_contents($uiFile->getPathname()), 'text-[10px]')) {
                    $noTinyText = false;
                }
            }
        }
        $this->check(
            'usermngHttp.js delegates to createHttpClient and Views/Frontend contain zero text-[10px]',
            str_contains($httpJs, 'createHttpClient(') && $noTinyText
        );

        // 15) Recursive TR/EN leaf key order equality
        $flattenKeys = static function (array $arr, string $prefix = '') use (&$flattenKeys): array {
            $keys = [];
            foreach ($arr as $k => $val) {
                $path = $prefix === '' ? (string) $k : $prefix . '.' . $k;
                if (is_array($val)) {
                    $keys = array_merge($keys, $flattenKeys($val, $path));
                } else {
                    $keys[] = $path;
                }
            }
            return $keys;
        };
        $this->check(
            'Recursive TR/EN UserMng language leaf keys match in exact order',
            $flattenKeys($trLang) === $flattenKeys($enLang)
        );

        // 16) Public Google OAuth routes, validation rules, and GoogleOAuthLibrary redirect override
        $routesCollection = service('routes')->loadRoutes();
        $getRoutes        = $routesCollection->getRoutes('GET');
        $postRoutes       = $routesCollection->getRoutes('POST');
        $gRoutesOk        = isset($getRoutes['auth/google'], $getRoutes['auth/google/callback'], $getRoutes['auth/google/complete'], $postRoutes['auth/google/complete']);
        $gRules           = GoogleCompleteValidation::rules();
        $gLib             = new GoogleOAuthLibrary();
        $gSession         = $gLib->createAuthorizationSession(0, site_url('/login'), site_url('auth/google/callback'));
        $gAuthUrlOk       = ! $gLib->isConfigured() || (! empty($gSession['success']) && str_contains((string) ($gSession['authUrl'] ?? ''), urlencode(site_url('auth/google/callback'))));
        $this->check(
            'Public Google OAuth routes, username validation rules, and custom callback URI override verified',
            $gRoutesOk && isset($gRules['username']) && $gAuthUrlOk
        );

        // 17) Behavioral inactive/banned auth block & lifecycle artifact cleanup contract
        $inactiveEntity = new UserMngEntity(['id' => 999991, 'username' => 'inactive_probe', 'active' => 0]);
        $bannedEntity   = new UserMngEntity(['id' => 999992, 'username' => 'banned_probe', 'active' => 1, 'status' => 'banned']);
        $activeEntity   = new UserMngEntity(['id' => 999993, 'username' => 'active_probe', 'active' => 1]);
        $blockBehavior  = UserAccountLifecycleLibrary::isUserBlockedFromAuth($inactiveEntity) === true
            && UserAccountLifecycleLibrary::isUserBlockedFromAuth($bannedEntity) === true
            && UserAccountLifecycleLibrary::isUserBlockedFromAuth($activeEntity) === false;
        $cleanupTargets = str_contains($lifecycleSrc, 'user_email_verifications')
            && ! str_contains($lifecycleSrc, "'user_verifications'");
        $nameMulti      = GoogleLoginController::splitFullNameForProfile('Ahmet Emre Yılmaz', 'ahmet.yilmaz');
        $nameSingle     = GoogleLoginController::splitFullNameForProfile('Ahmet', 'ahmet');
        $nameFallback   = GoogleLoginController::splitFullNameForProfile('', 'john.doe');
        $nameSplitOk    = $nameMulti['first_name'] === 'Ahmet Emre' && $nameMulti['last_name'] === 'Yılmaz'
            && $nameSingle['first_name'] === 'Ahmet' && $nameSingle['last_name'] === ''
            && $nameFallback['first_name'] === 'john' && $nameFallback['last_name'] === 'doe';
        $this->check(
            'Inactive/banned auth block, user_email_verifications cleanup & Google name split verified',
            $blockBehavior && $cleanupTargets && $nameSplitOk
        );

        // 18) CSV export RBAC gate, FORBIDDEN error_code contract & Vue SSR window.vueFlash bridge
        $exportFilterOk = str_contains($routesSrc, "export', 'UserMngListController::export', ['filter' => ['custom_permission:usermng.view,usermng.action'");
        $forbiddenOk    = str_contains($listCtrlSrc, "'error_code' => 'FORBIDDEN'")
            && str_contains($addCtrlSrc, "'error_code' => 'FORBIDDEN'")
            && str_contains($profCtrlSrc, "'error_code' => 'FORBIDDEN'")
            && str_contains($secCtrlSrc, "'error_code' => 'FORBIDDEN'");
        session()->setFlashdata('error', 'probe_flash_err');
        $origFlashReq = service('request');
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');
            $listBridgeOut = view('Modules\\UserMng\\Views\\usermng\\list\\content', ['users' => [], 'groups' => [], 'summary' => []], ['saveData' => false]);
            session()->setFlashdata('error', 'probe_flash_err');
            $editBridgeOut = view('Modules\\UserMng\\Views\\usermng\\edit\\content', ['user' => (object) ['id' => 1], 'profile' => (object) ['id' => 1]], ['saveData' => false]);
            $flashBridgeOk = str_contains($listBridgeOut, 'window.vueFlash') && str_contains($listBridgeOut, 'probe_flash_err')
                && str_contains($editBridgeOut, 'window.vueFlash') && str_contains($editBridgeOut, 'probe_flash_err');
        } finally {
            Services::injectMock('request', $origFlashReq);
            Services::resetSingle('security');
            Services::resetSingle('renderer');
            session()->remove('error');
        }
        $this->check(
            'Export RBAC gate, JSON FORBIDDEN error_code contract & Vue window.vueFlash bridge verified',
            $exportFilterOk && $forbiddenOk && $flashBridgeOk
        );

        // 19) Behavioral User entity contract: zero N+1 magic accessors, official toArray($onlyChanged) & Shield createNewUser()
        $plainEntity  = new UserMngEntity(['id' => 999994, 'username' => 'entity_probe']);
        $joinedEntity = new UserMngEntity(['id' => 999995, 'username' => 'joined_probe', 'full_name' => 'Joined Probe']);
        $plainEntity->syncOriginal();
        $accessorOk   = ! method_exists(UserMngEntity::class, 'getFullName')
            && ! isset($plainEntity->full_name)
            && $joinedEntity->full_name === 'Joined Probe';
        $onlyChanged  = $plainEntity->toArray(true);
        $fullArray    = $plainEntity->toArray();
        $toArrayOk    = $onlyChanged === [] && ! array_key_exists('email', $fullArray) && ($fullArray['username'] ?? null) === 'entity_probe';
        $factoryUser  = model(UserModel::class)->createNewUser(['username' => 'factory_probe', 'active' => 1]);
        $factoryOk    = $factoryUser instanceof UserMngEntity && $factoryUser->username === 'factory_probe' && $factoryUser->active === true;
        $noDirectNew  = ! preg_match('/new\s+(?:\\\\?Modules\\\\UserMng\\\\Entities\\\\)?User\s*\(/', $addCtrlSrc . (string) file_get_contents(APPPATH . 'Modules/UserMng/Controllers/GoogleLoginController.php'));
        $this->check(
            'User entity: no N+1 getFullName() accessor, official toArray($onlyChanged) & Shield createNewUser() factory verified',
            $accessorOk && $toArrayOk && $factoryOk && $noDirectNew
        );

        // 20) Behavioral UserCreatedHandler contract: official callable register listener, no-op guards & idempotency
        \CodeIgniter\Events\Events::initialize();
        $listenerOk   = in_array([UserCreatedHandler::class, 'handle'], \CodeIgniter\Events\Events::listeners('register'), true);
        $profileTable = db_connect()->table('profiles');
        $profileCount = static fn (int $uid): int => (int) db_connect()->table('profiles')->where('user_id', $uid)->countAllResults();
        $totalBefore  = (int) $profileTable->countAllResults();
        UserCreatedHandler::handle(null);
        UserCreatedHandler::handle((object) ['id' => 0, 'username' => 'zero_probe']);
        $guardOk      = (int) db_connect()->table('profiles')->countAllResults() === $totalBefore;
        $idemOk       = true;
        if ($sampleUserId > 0 && $profileCount($sampleUserId) === 1) {
            UserCreatedHandler::handle((object) ['id' => $sampleUserId, 'username' => 'idem_probe']);
            $idemOk = $profileCount($sampleUserId) === 1;
        }
        $this->check(
            'UserCreatedHandler: callable register listener, null/zero-id no-op guards & idempotent single profile row verified',
            $listenerOk && $guardOk && $idemOk
        );

        // 21) Behavioral UserMngValidation contract: empty-array scalar normalization, name regex_match parity & zero withRequest()
        $normNotes  = UserMngValidation::normalizeInput(['notes' => [], 'first_name' => '  Ayse  ']);
        $uValSvc    = service('validation');
        $uValSvc->reset();
        $badNameRej = ! $uValSvc->setRules(UserMngValidation::profileUpdateRules())->run(['first_name' => '12345', 'last_name' => 'Test']);
        $uValSvc->reset();
        $avatarSrc  = (string) file_get_contents(APPPATH . 'Modules/UserMng/Libraries/UserAvatarUploadLibrary.php');
        $noWithReq  = ! str_contains($avatarSrc, '->withRequest(');
        $this->check(
            'UserMngValidation: empty-array normalization, first_name regex_match parity & zero deprecated withRequest() verified',
            $normNotes['notes'] === '' && $badNameRej && $noWithReq
        );

        // 22) Behavioral UserModel contract: isUsernameAvailable empty/case-insensitive check & ::class returnType
        $umSrc    = (string) file_get_contents(APPPATH . 'Modules/UserMng/Models/UserModel.php');
        $umAvail  = ! $um->isUsernameAvailable('') && $um->isUsernameAvailable('nonexistent_probe_' . bin2hex(random_bytes(4)));
        $umClean  = str_contains($umSrc, 'protected $returnType = User::class;')
            && str_contains($umSrc, '->withDeleted()')
            && str_contains($umSrc, 'revokeAllSessionsAndTokensForUser($this->db,');
        $this->check('UserModel: ::class returnType, withDeleted() username check & $this->db device revocation verified', $umAvail && $umClean);

        CLI::newLine();
        CLI::write($this->fail === 0 ? 'ALL CHECKS PASSED' : "{$this->fail} CHECK(S) FAILED", $this->fail === 0 ? 'green' : 'red');

        return $this->fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
