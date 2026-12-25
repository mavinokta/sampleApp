<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use Modules\UserMng\Controllers\GoogleLoginController;
use Modules\UserMng\Entities\User as UserMngEntity;
use Modules\UserMng\Handlers\UserCreatedHandler;
use Modules\UserMng\Models\UserModel;
use Modules\UserMng\Validation\UserMngValidation;

/**
 * UserMngSelfTestHelperLibrary (`app/Modules/UserMng/Libraries/UserMngSelfTestHelperLibrary.php`).
 *
 * Isolates behavioral entity, handler, validation, model, and file-hygiene verification checks
 * so `UserMngSelfTest.php` stays concise and well below the 700-line / 40 KB module ceiling.
 */
final class UserMngSelfTestHelperLibrary
{
    /**
     * Scans all files in `app/Modules/UserMng` for `< 700` lines, `< 40,000` bytes, and zero `text-[10px]` in UI.
     *
     * @return array{budgetOk: bool, noTinyText: bool}
     */
    public static function auditBudgetAndTypography(): array
    {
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

        $noTinyText = true;
        foreach ([APPPATH . 'Modules/UserMng/Views', APPPATH . 'Modules/UserMng/Frontend'] as $uiDir) {
            $uiIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uiDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($uiIt as $uiFile) {
                if ($uiFile->isFile() && str_contains((string) file_get_contents($uiFile->getPathname()), 'text-[10px]')) {
                    $noTinyText = false;
                }
            }
        }

        return ['budgetOk' => $budgetOk, 'noTinyText' => $noTinyText];
    }

    /**
     * Flattens nested associative language arrays into ordered dot-notated leaf keys.
     *
     * @param array<string, mixed> $arr    Language array
     * @param string               $prefix Key prefix
     *
     * @return list<string>
     */
    public static function flattenKeys(array $arr, string $prefix = ''): array
    {
        $keys = [];
        foreach ($arr as $k => $val) {
            $path = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (is_array($val)) {
                $keys = array_merge($keys, self::flattenKeys($val, $path));
            } else {
                $keys[] = $path;
            }
        }

        return $keys;
    }

    /**
     * Verifies inactive/banned auth block, lifecycle cleanup targets, and Google display-name splitting.
     *
     * @param string $lifecycleSrc Raw source of `UserAccountLifecycleLibrary.php`
     *
     * @return bool
     */
    public static function verifyAuthBlockAndGoogleSplit(string $lifecycleSrc): bool
    {
        $inactiveEntity = new UserMngEntity(['id' => 999991, 'username' => 'inactive_probe', 'active' => 0]);
        $bannedEntity   = new UserMngEntity(['id' => 999992, 'username' => 'banned_probe', 'active' => 1, 'status' => 'banned']);
        $activeEntity   = new UserMngEntity(['id' => 999993, 'username' => 'active_probe', 'active' => 1]);
        $blockBehavior  = UserAccountLifecycleLibrary::isUserBlockedFromAuth($inactiveEntity) === true
            && UserAccountLifecycleLibrary::isUserBlockedFromAuth($bannedEntity) === true
            && UserAccountLifecycleLibrary::isUserBlockedFromAuth($activeEntity) === false;
        $cleanupTargets = str_contains($lifecycleSrc, 'user_email_verifications')
            && ! str_contains($lifecycleSrc, "'user_verifications'");
        $nameMulti      = GoogleLoginController::splitFullNameForProfile('Ahmet Emre YÄ±lmaz', 'ahmet.yilmaz');
        $nameSingle     = GoogleLoginController::splitFullNameForProfile('Ahmet', 'ahmet');
        $nameFallback   = GoogleLoginController::splitFullNameForProfile('', 'john.doe');
        $nameSplitOk    = $nameMulti['first_name'] === 'Ahmet Emre' && $nameMulti['last_name'] === 'YÄ±lmaz'
            && $nameSingle['first_name'] === 'Ahmet' && $nameSingle['last_name'] === ''
            && $nameFallback['first_name'] === 'john' && $nameFallback['last_name'] === 'doe';

        return $blockBehavior && $cleanupTargets && $nameSplitOk;
    }

    /**
     * Verifies User entity, UserCreatedHandler, UserMngValidation, and UserModel behavioral contracts.
     *
     * @param UserModel $um           UserModel instance
     * @param string    $addCtrlSrc   Raw source of `UserMngAddController.php`
     * @param int       $sampleUserId Sample existing user ID (or 0)
     *
     * @return array{entityOk: bool, handlerOk: bool, validationOk: bool, modelOk: bool}
     */
    public static function verifyCoreLayerContracts(UserModel $um, string $addCtrlSrc, int $sampleUserId): array
    {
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

        $normNotes  = UserMngValidation::normalizeInput(['notes' => [], 'first_name' => '  Ayse  ']);
        $uValSvc    = service('validation');
        $uValSvc->reset();
        $badNameRej = ! $uValSvc->setRules(UserMngValidation::profileUpdateRules())->run(['first_name' => '12345', 'last_name' => 'Test']);
        $uValSvc->reset();
        $avatarSrc  = (string) file_get_contents(APPPATH . 'Modules/UserMng/Libraries/UserAvatarUploadLibrary.php');
        $noWithReq  = ! str_contains($avatarSrc, '->withRequest(');

        $umSrc   = (string) file_get_contents(APPPATH . 'Modules/UserMng/Models/UserModel.php');
        $umAvail = ! $um->isUsernameAvailable('') && $um->isUsernameAvailable('nonexistent_probe_' . bin2hex(random_bytes(4)));
        $umClean = str_contains($umSrc, 'protected $returnType = User::class;')
            && str_contains($umSrc, '->withDeleted()')
            && str_contains($umSrc, 'revokeAllSessionsAndTokensForUser($this->db,');

        return [
            'entityOk'     => $accessorOk && $toArrayOk && $factoryOk && $noDirectNew,
            'handlerOk'    => $listenerOk && $guardOk && $idemOk,
            'validationOk' => $normNotes['notes'] === '' && $badNameRej && $noWithReq,
            'modelOk'      => $umAvail && $umClean,
        ];
    }

    /**
     * Behaviorally verifies `GoogleLoginController` Shield `Email2FA` (`Site.force2FA` / `Auth.actions['login']`),
     * `beforeLoginUrl` via `config('Auth')->loginRedirect()`, `LoginModel` (`shield_auth_logins`) recording,
     * and zero `redirect()->back()` inside a rolled-back transaction so zero test rows persist.
     *
     * @param UserModel $um UserModel instance
     *
     * @return bool
     */
    public static function verifyGoogleLoginSecurityContracts(UserModel $um): bool
    {
        $ctrlPath = APPPATH . 'Modules/UserMng/Controllers/GoogleLoginController.php';
        $ctrlSrc  = (string) file_get_contents($ctrlPath);
        if (str_contains($ctrlSrc, 'redirect()->back(')) {
            return false;
        }

        $db                = $um->db;
        $origReq           = service('request');
        $origRes           = service('response');
        $origSession       = service('session');
        $sessionCfg        = config('Session');
        $mockSession       = new \CodeIgniter\Test\Mock\MockSession(
            new \CodeIgniter\Session\Handlers\ArrayHandler($sessionCfg, '0.0.0.0'),
            $sessionCfg
        );
        $mockSession->setLogger(service('logger'));
        $authCfg           = config('Auth');
        $origActions       = $authCfg->actions;
        $sessionField      = (string) (setting('Auth.sessionConfig')['field'] ?? 'user');
        $origSessionUser   = $origSession->get($sessionField);
        $probeEmailNormal  = 'google.probe.' . bin2hex(random_bytes(4)) . '@ci4shield.test';
        $probeEmailTwoFa   = 'google.2fa.' . bin2hex(random_bytes(4)) . '@ci4shield.test';

        $db->transBegin();

        try {
            \Config\Services::injectMock('session', $mockSession);
            \Config\Services::resetSingle('auth');
            \Config\Services::resetSingle('security');

            $probeEntity = $um->createNewUser([
                'username' => 'gprobe.' . substr(bin2hex(random_bytes(5)), 0, 10),
                'active'   => 1,
            ]);
            if (! $um->save($probeEntity)) {
                return false;
            }
            $probeUser = $um->findById((int) $um->getInsertID());
            if (! $probeUser instanceof \CodeIgniter\Shield\Entities\User) {
                return false;
            }

            $idModel = model(\CodeIgniter\Shield\Models\UserIdentityModel::class);
            $idModel->insert([
                'user_id' => (int) $probeUser->id,
                'type'    => \CodeIgniter\Shield\Authentication\Authenticators\Session::ID_TYPE_EMAIL_PASSWORD,
                'secret'  => $probeEmailNormal,
                'secret2' => '',
            ]);
            $probeUser = $um->findById((int) $probeUser->id);

            $mockReq = \Config\Services::incomingrequest(null, false);
            \Config\Services::injectMock('request', $mockReq);

            $ctrl = new GoogleLoginController();
            $ctrl->initController($mockReq, service('response'), service('logger'));
            $signIn = (new \ReflectionMethod($ctrl, 'signInAndRedirect'))->getClosure($ctrl);

            // 1) force2FA OFF (`Auth.actions['login'] = null`) + valid `beforeLoginUrl`
            service('settings')->set('Auth.actions', ['register' => null, 'login' => null]);
            $authCfg->actions['login'] = null;
            $expectedTarget            = site_url('profile');
            session()->setTempdata('beforeLoginUrl', $expectedTarget, 300);

            $resNormal = $signIn($probeUser, $probeEmailNormal, 'ok');
            /** @var \CodeIgniter\Shield\Authentication\Authenticators\Session $authSession */
            $authSession = auth('session')->getAuthenticator();
            $locNormal   = $resNormal->getHeaderLine('Location');
            $normalOk    = $authSession->loggedIn() === true
                && $authSession->isPending() === false
                && $mockSession->didRegenerate === true
                && $locNormal === $expectedTarget
                && session()->getTempdata('beforeLoginUrl') === null;

            $loginsTable = $authCfg->tables['logins'] ?? 'shield_auth_logins';
            $loginRowOk  = $db->table($loginsTable)
                ->where('id_type', GoogleLoginController::ID_TYPE_GOOGLE)
                ->where('identifier', $probeEmailNormal)
                ->where('user_id', (int) $probeUser->id)
                ->where('success', 1)
                ->countAllResults() === 1;

            // 2) force2FA ON (`Auth.actions['login'] = Email2FA::class`) -> MUST stage pending 2FA, NOT full login
            service('settings')->set('Auth.actions', [
                'register' => null,
                'login'    => \CodeIgniter\Shield\Authentication\Actions\Email2FA::class,
            ]);
            $authCfg->actions['login'] = \CodeIgniter\Shield\Authentication\Actions\Email2FA::class;

            $resTwoFa    = $signIn($probeUser, $probeEmailTwoFa, 'ok');
            $authAfter   = auth('session')->getAuthenticator();
            $locTwoFa    = $resTwoFa->getHeaderLine('Location');
            $twoFaId     = $idModel->getIdentityByType(
                $probeUser,
                \CodeIgniter\Shield\Authentication\Authenticators\Session::ID_TYPE_EMAIL_2FA
            );
            $twoFaOk     = $authAfter->isPending() === true
                && $authAfter->loggedIn() === false
                && str_contains($locTwoFa, 'auth/a/show')
                && $twoFaId !== null;

            // 3) Pre-account takeover guard: auto-link only password-less accounts (`secret2 === ''`)
            $noPwdOk = \Modules\UserMng\Libraries\UserAccountLifecycleLibrary::hasLocalPasswordCredential($probeUser) === false;
            $idModel->where('user_id', (int) $probeUser->id)
                ->where('type', \CodeIgniter\Shield\Authentication\Authenticators\Session::ID_TYPE_EMAIL_PASSWORD)
                ->set('secret2', service('passwords')->hash('Selftest#' . bin2hex(random_bytes(4))))
                ->update();
            $pwdUser    = $um->findById((int) $probeUser->id);
            $pwdGuardOk = $pwdUser instanceof \CodeIgniter\Shield\Entities\User
                && \Modules\UserMng\Libraries\UserAccountLifecycleLibrary::hasLocalPasswordCredential($pwdUser) === true
                && str_contains($ctrlSrc, "lang('UserMng.google_auth.link_requires_password')");

            // 4) C13: Shield per-request recordActiveDate disabled + ActiveDateThrottleFilter throttles at 300s
            $filtersCfg      = config('Filters');
            $c13RegistrarOk  = (bool) ($authCfg->recordActiveDate ?? true) === false
                && isset($filtersCfg->aliases['active_date_throttle'])
                && in_array('*', (array) ($filtersCfg->filters['active_date_throttle']['after'] ?? []), true);
            $throttleFilter  = new \Modules\UserMng\Filters\ActiveDateThrottleFilter();
            $mockSession->remove(\Modules\UserMng\Filters\ActiveDateThrottleFilter::SESSION_STAMP_KEY);
            $mockSession->set($sessionField, ['id' => (int) $probeUser->id]);
            \Config\Services::resetSingle('auth');
            $throttleFilter->after($mockReq, service('response'), ['selftest_active_date']);
            $stamp1 = (int) ($mockSession->get(\Modules\UserMng\Filters\ActiveDateThrottleFilter::SESSION_STAMP_KEY) ?? 0);
            $throttleFilter->after($mockReq, service('response'), ['selftest_active_date']);
            $stamp2 = (int) ($mockSession->get(\Modules\UserMng\Filters\ActiveDateThrottleFilter::SESSION_STAMP_KEY) ?? 0);
            $c13Ok  = $c13RegistrarOk && $stamp1 > 0 && $stamp2 === $stamp1;

            // 5) [A5] Unactivated account with `email_activate` identity allows login->activator but blocks forgot-password magic-link pre-takeover
            $unactEmail  = 'unact.' . bin2hex(random_bytes(4)) . '@ci4shield.test';
            $unactEntity = $um->createNewUser([
                'username' => 'uprobe.' . substr(bin2hex(random_bytes(5)), 0, 10),
                'active'   => 0,
            ]);
            $a5Ok = false;
            if ($um->save($unactEntity)) {
                $unactUser = $um->findById((int) $um->getInsertID());
                if ($unactUser instanceof \CodeIgniter\Shield\Entities\User) {
                    $idModel->insert([
                        'user_id' => (int) $unactUser->id,
                        'type'    => \CodeIgniter\Shield\Authentication\Authenticators\Session::ID_TYPE_EMAIL_PASSWORD,
                        'secret'  => $unactEmail,
                        'secret2' => service('passwords')->hash('Selftest#' . bin2hex(random_bytes(4))),
                    ]);
                    $idModel->insert([
                        'user_id' => (int) $unactUser->id,
                        'type'    => \CodeIgniter\Shield\Authentication\Authenticators\Session::ID_TYPE_EMAIL_ACTIVATE,
                        'secret'  => '123456',
                    ]);
                    service('settings')->set('Auth.actions', [
                        'register' => \CodeIgniter\Shield\Authentication\Actions\EmailActivator::class,
                        'login'    => null,
                    ]);
                    $unactUser = $um->findById((int) $unactUser->id);
                    $pendingOk = $unactUser instanceof \CodeIgniter\Shield\Entities\User
                        && UserAccountLifecycleLibrary::hasPendingEmailActivation($unactUser) === true
                        && UserAccountLifecycleLibrary::isUserBlockedFromAuth($unactUser) === false;

                    $forgotReq = new \CodeIgniter\HTTP\IncomingRequest(
                        config('App'),
                        new \CodeIgniter\HTTP\SiteURI(config('App'), 'forgot-password'),
                        null,
                        new \CodeIgniter\HTTP\UserAgent()
                    );
                    $forgotReq->setMethod('POST');
                    $forgotReq->setGlobal('post', ['email' => $unactEmail]);
                    $forgotRes = (new \Modules\UserMng\Filters\ActiveAccountAuthFilter())->before($forgotReq, ['selftest_active_auth']);
                    $noMagicId = $unactUser instanceof \CodeIgniter\Shield\Entities\User
                        && $idModel->getIdentityByType($unactUser, \CodeIgniter\Shield\Authentication\Authenticators\Session::ID_TYPE_MAGIC_LINK) === null;
                    $a5Ok = $pendingOk && $forgotRes instanceof \CodeIgniter\HTTP\ResponseInterface && $forgotRes->getStatusCode() === 200 && $noMagicId;
                }
            }

            return $normalOk && $loginRowOk && $twoFaOk && $noPwdOk && $pwdGuardOk && $c13Ok && $a5Ok && $db->transStatus() !== false;
        } finally {
            $db->transRollback();
            $authCfg->actions = $origActions;
            foreach (array_keys($mockSession->get()) as $sKey) {
                $mockSession->remove((string) $sKey);
            }
            \Config\Services::injectMock('session', $origSession);
            if ($origSessionUser === null) {
                $origSession->remove($sessionField);
            } else {
                $origSession->set($sessionField, $origSessionUser);
            }
            $origSession->removeTempdata('beforeLoginUrl');
            \Config\Services::resetSingle('settings');
            \Config\Services::resetSingle('auth');
            \Config\Services::resetSingle('security');
            \Config\Services::injectMock('request', $origReq);
            \Config\Services::injectMock('response', $origRes);
        }
    }
}
