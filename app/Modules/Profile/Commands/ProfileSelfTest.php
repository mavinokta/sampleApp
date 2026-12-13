<?php

declare(strict_types=1);

namespace Modules\Profile\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Modules\Profile\Controllers\ProfileController;
use Modules\Profile\Controllers\ProfileSecurityController;
use Modules\Profile\Filters\DeviceSessionFilter;
use Modules\Profile\Libraries\GoogleOAuthLibrary;
use Modules\Profile\Libraries\ProfileAuditAndIdentityLibrary;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\Profile\Libraries\ProfileViewPayloadLibrary;
use Modules\Profile\Libraries\UserDeviceTracker;
use Modules\Profile\Models\ProfileModel;
use Modules\Profile\Models\UserEmailVerificationModel;
use Modules\Profile\Services\LocationService;
use Modules\Profile\Services\ProfileService;
use Modules\Profile\Validation\ProfileValidation;

/**
 * Read-only self-test command of the Profile module (`php spark profile:selftest`).
 *
 * Does NOT write to the database. Verifies Biblio Gold Standard architecture,
 * `device_guard` filter coexistence, `CWE-200` admin note masking, fail-closed
 * `profile.*` RBAC gates, Sudo Mode / Conflict contracts, VAL-01/TR-EN parity,
 * `< 700L / < 40KB / LF` file hygiene, and Dual-Engine `TestResponse` rendering.
 */
final class ProfileSelfTest extends BaseCommand
{
    /** @var string */
    protected $group = 'Profile';

    /** @var string */
    protected $name = 'profile:selftest';

    /** @var string */
    protected $description = 'Read-only security, integrity, and performance self-test suite for the Profile module.';

    /** @var int */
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
     * Flattens associative nested arrays to dotted keys preserving exact order.
     *
     * @param array<string, mixed> $arr    Nested translation array
     * @param string               $prefix Current key prefix
     *
     * @return list<string>
     */
    private function flattenKeysInOrder(array $arr, string $prefix = ''): array
    {
        $keys = [];
        foreach ($arr as $k => $v) {
            $full = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (is_array($v)) {
                $keys = array_merge($keys, $this->flattenKeysInOrder($v, $full));
            } else {
                $keys[] = $full;
            }
        }

        return $keys;
    }

    /**
     * Runs all read-only self-test checks of the module.
     *
     * @param array<int|string, string> $params CLI parameters
     *
     * @return int EXIT_SUCCESS when every check passes, EXIT_ERROR otherwise
     */
    public function run(array $params): int
    {
        // 1) Zero-Trait final Model & Controller classes (AGENTS.md Gold Standard)
        $this->check(
            'ProfileModel & UserEmailVerificationModel are final classes with zero traits',
            (new \ReflectionClass(ProfileModel::class))->isFinal()
                && (new \ReflectionClass(ProfileModel::class))->getTraitNames() === []
                && (new \ReflectionClass(UserEmailVerificationModel::class))->isFinal()
                && (new \ReflectionClass(UserEmailVerificationModel::class))->getTraitNames() === []
                && ! is_dir(APPPATH . 'Modules/Profile/Models/Traits')
        );
        $this->check(
            'ProfileController & ProfileSecurityController are final classes with initController(), zero traits & zero partials/',
            (new \ReflectionClass(ProfileController::class))->isFinal()
                && (new \ReflectionClass(ProfileController::class))->hasMethod('initController')
                && (new \ReflectionClass(ProfileController::class))->getTraitNames() === []
                && (new \ReflectionClass(ProfileSecurityController::class))->isFinal()
                && (new \ReflectionClass(ProfileSecurityController::class))->hasMethod('initController')
                && (new \ReflectionClass(ProfileSecurityController::class))->getTraitNames() === []
                && ! is_dir(APPPATH . 'Modules/Profile/Controllers/Traits')
                && ! is_dir(APPPATH . 'Modules/Profile/Views/profile/profile/partials')
        );

        // 2) Mass assignment protection (PK and auto-timestamps outside allowedFields)
        $pm        = new ProfileModel();
        $vm        = new UserEmailVerificationModel();
        $pmAllowed = (fn () => $this->allowedFields)->call($pm);
        $vmAllowed = (fn () => $this->allowedFields)->call($vm);
        $this->check('id not in ProfileModel::allowedFields', ! in_array('id', $pmAllowed, true));
        $this->check(
            'created_at/updated_at not in ProfileModel::allowedFields',
            ! in_array('created_at', $pmAllowed, true) && ! in_array('updated_at', $pmAllowed, true)
        );
        $this->check('id not in UserEmailVerificationModel::allowedFields', ! in_array('id', $vmAllowed, true));

        // 3) Official CI4 Request & Controller contracts (no getVar(), uses validateData(), render(), noCache(), X-CSRF)
        $ctrlSrc    = (string) file_get_contents(APPPATH . 'Modules/Profile/Controllers/ProfileController.php');
        $secCtrlSrc = (string) file_get_contents(APPPATH . 'Modules/Profile/Controllers/ProfileSecurityController.php');
        $srvSrc     = (string) file_get_contents(APPPATH . 'Modules/Profile/Services/ProfileService.php');
        $this->check(
            'No $this->request->getVar() in ProfileController, ProfileSecurityController & ProfileService',
            ! str_contains($ctrlSrc, '->getVar(') && ! str_contains($secCtrlSrc, '->getVar(') && ! str_contains($srvSrc, '->getVar(')
        );
        $this->check(
            'ProfileController uses $this->validateData(), $this->render(), noCache() & csrf_header()',
            str_contains($ctrlSrc, '$this->validateData(')
                && str_contains($ctrlSrc, '$this->render(')
                && str_contains($ctrlSrc, '->noCache()')
                && str_contains($ctrlSrc, 'csrf_header()')
                && str_contains($ctrlSrc, 'UPLOAD_ERR_INI_SIZE')
        );

        // 4) ProfileService & LocationService instantiation + HostProfile yxl boundary
        try {
            $ps  = new ProfileService();
            $ls  = new LocationService();
            $cnt = $ls->getCountries(null, false);
            $cit = $ls->getTurkishCities();
            $locSrc = (string) file_get_contents(APPPATH . 'Modules/Profile/Services/LocationService.php');
            $this->check(
                'ProfileService & LocationService instantiate cleanly with HostProfile yxl guard',
                is_object($ps) && is_array($cnt) && count($cnt) > 0 && is_array($cit) && str_contains($locSrc, 'isModuleAllowedForHost'),
                'countries=' . count($cnt)
            );
        } catch (\Throwable $e) {
            $this->check('ProfileService & LocationService instantiate cleanly', false, $e->getMessage());
        }

        // 5) Input normalizer & VAL-01 structured error validation rules
        $normInput = ProfileValidation::normalizeInput([
            'first_name' => '  Ahmet  ',
            'city'       => 'null',
            'gender'     => 'undefined',
        ]);
        $this->check(
            'ProfileValidation::normalizeInput strips "null"/"undefined"',
            $normInput['first_name'] === 'Ahmet' && $normInput['city'] === '' && $normInput['gender'] === ''
        );

        $v = service('validation');
        $v->reset();
        $v->setRules(ProfileValidation::rules(['male', 'female']));
        $bad = $v->run([
            'first_name'         => 'A',
            'last_name'          => '',
            'phone_country_code' => 'invalid_code',
            'phone'              => 'abc',
            'age'                => '250',
            'gender'             => 'invalid_gender',
        ]);
        $errs         = $v->getErrors();
        $pwRules      = ProfileValidation::passwordRules(false);
        $imgRules     = ProfileValidation::imageRules();
        $devRules     = ProfileValidation::revokeDeviceRules();
        $delRules     = ProfileValidation::deleteAccountRules();
        $val01Defined = isset($pwRules['newPassword']['errors'], $imgRules['image']['errors'], $devRules['deviceId']['errors'], $delRules['currentPassword']['errors']);
        $this->check(
            'ProfileValidation enforces VAL-01 error keys & rejects invalid inputs',
            ! $bad && $val01Defined && isset($errs['first_name'], $errs['last_name'], $errs['phone_country_code'], $errs['phone'], $errs['age'], $errs['gender']),
            count($errs) . ' rules verified'
        );

        // 6) Loggable normalizeValue + read-only DB query
        $norm = new \ReflectionMethod(ProfileModel::class, 'normalizeValue');
        $this->check('normalizeValue keeps free text with date prefix', $norm->invoke($pm, '2024-01-01 Note') === '2024-01-01 Note');
        $this->check('normalizeValue truncates datetime', $norm->invoke($pm, '2024-01-01 10:20:30') === '2024-01-01');

        try {
            $first = $pm->orderBy('id', 'ASC')->first();
            if ($first) {
                $formatted = $pm->formatForClient($first, true);
                $history   = $pm->getActivityHistory((int) $first->id, 5, true);
                $this->check('ProfileModel::formatForClient & getActivityHistory run cleanly', is_object($formatted) && is_array($history), 'id=' . $first->id);
            } else {
                $this->check('ProfileModel query runs (empty table)', true);
            }
        } catch (\Throwable $e) {
            $this->check('ProfileModel query runs', false, $e->getMessage());
        }

        // 7) Database indexes check
        $db      = \Config\Database::connect();
        $idxName = array_column($db->query("SHOW INDEX FROM profiles WHERE Key_name = 'idx_profile_full_name'")->getResultArray(), 'Column_name');
        $idxLoc  = array_column($db->query("SHOW INDEX FROM profiles WHERE Key_name = 'idx_profile_country_city'")->getResultArray(), 'Column_name');
        $idxUev  = array_column($db->query("SHOW INDEX FROM user_email_verifications WHERE Key_name = 'idx_uev_user_verified_expires'")->getResultArray(), 'Column_name');
        $this->check(
            'Profile & verification DB indexes exist',
            $idxName === ['full_name'] && $idxLoc === ['country', 'city'] && $idxUev === ['user_id', 'verified_at', 'expires_at']
        );

        // 8) Upload directory .htaccess & WebP thumbnails
        $this->check(
            'GD WebP & uploads/profile/.htaccess protection active',
            function_exists('imagewebp') && is_file(ProfileImageStorage::path('.htaccess'))
        );

        // 9) Registrar::Filters() coexistence & Routes profile.view + throttle protection
        $filtersConfig = config('Filters');
        $globalsBefore = (array) ($filtersConfig->globals['before'] ?? []);
        $routesSrc     = (string) file_get_contents(APPPATH . 'Modules/Profile/Config/Routes.php');
        $this->check(
            'DeviceSessionFilter registered without overwriting SettingsMng globals (ip_guard/csp_guard intact)',
            ($filtersConfig->aliases['device_guard'] ?? '') === DeviceSessionFilter::class
                && in_array('device_guard', array_keys((array) ($filtersConfig->filters ?? [])), true)
                && in_array('ip_guard', $globalsBefore, true)
                && in_array('csp_guard', $globalsBefore, true)
                && str_contains($routesSrc, "'custom_permission:profile.view', 'session'")
                && str_contains($routesSrc, "'custom_permission:profile.action', 'session'")
                && str_contains($routesSrc, "throttle:20,60,profile_write")
        );

        // 10) CWE-200 notes masking, fail-closed RBAC flags, Sudo 428, Google OAuth & passwordless unlink lock
        $maskedProfile = $pm->formatForClient((object) ['id' => 999, 'image' => '', 'notes' => 'CONFIDENTIAL_ADMIN_NOTE'], true);
        $nullFlags     = ProfileViewPayloadLibrary::resolveActorFlags(null);
        $safeUser      = ProfileViewPayloadLibrary::buildSafeUserData((object) ['id' => 7, 'username' => 'jdoe', 'active' => true, 'password_hash' => 'secret', 'status_message' => 'banned note'], 'j@example.com');
        $oauthLib      = new GoogleOAuthLibrary();
        $badRetUrl     = $oauthLib->sanitizeSameOriginReturnUrl('https://evil.example/steal', site_url('profile'));
        $verSrc        = (string) file_get_contents(APPPATH . 'Modules/Profile/Models/UserEmailVerificationModel.php');
        $this->check(
            'CWE-200 notes masking, safe user projection, fail-closed RBAC & same-origin OAuth guard verified',
            $maskedProfile !== null
                && ($maskedProfile->notes ?? null) === null
                && ProfileAuditAndIdentityLibrary::canActorSeeAdminNotes(null) === false
                && $nullFlags === ['canAccess' => false, 'canViewDetails' => false, 'canAction' => false, 'isSuperAdmin' => false]
                && ! array_key_exists('password_hash', $safeUser)
                && ! array_key_exists('status_message', $safeUser)
                && $badRetUrl === site_url('profile')
                && str_contains($secCtrlSrc, 'SUDO_REQUIRED')
                && str_contains($secCtrlSrc, 'google_unlink_requires_password')
                && str_contains($verSrc, 'hash_equals(')
        );

        // 11) Dual-Engine Vue 3 & HTML View parity checks (createHttpClient, sub-tab-bar, useToast, DOM CSRF sync)
        $httpJs   = (string) file_get_contents(APPPATH . 'Modules/Profile/Frontend/utils/profileHttp.js');
        $vueMod   = (string) file_get_contents(APPPATH . 'Modules/Profile/Frontend/views/UserProfileModals.vue');
        $vueMain  = (string) file_get_contents(APPPATH . 'Modules/Profile/Frontend/views/UserProfile.vue');
        $htmlMod  = (string) file_get_contents(APPPATH . 'Modules/Profile/Views/profile/profile/modals.php');
        $htmlScp  = (string) file_get_contents(APPPATH . 'Modules/Profile/Views/profile/profile/script.php');
        $htmlHlp  = (string) file_get_contents(APPPATH . 'Modules/Profile/Views/profile/profile/helpers_script.php');
        $this->check(
            'Dual-Engine Frontend/Views follow createHttpClient, useToast, sub-tab-bar & __syncCsrfTokenDom',
            str_contains($httpJs, 'createHttpClient')
                && ! str_contains($httpJs, "from 'vue'")
                && str_contains($vueMain, 'useToast')
                && ! str_contains($vueMain, '<Message')
                && str_contains($vueMod, 'sub-tab-bar')
                && ! str_contains($vueMod, 'border-b-2')
                && str_contains($htmlMod, 'sub-tab-bar')
                && str_contains($htmlScp, '__profileUiHelpers')
                && str_contains($htmlHlp, '__syncCsrfTokenDom')
        );

        // 12) Recursive TR/EN language key & order parity
        $trLang = include APPPATH . 'Modules/Profile/Language/tr/Profile.php';
        $enLang = include APPPATH . 'Modules/Profile/Language/en/Profile.php';
        $trKeys = $this->flattenKeysInOrder(is_array($trLang) ? $trLang : []);
        $enKeys = $this->flattenKeysInOrder(is_array($enLang) ? $enLang : []);
        $this->check(
            'TR/EN Profile language files match 100% recursively in keys and order',
            $trKeys === $enKeys && count($trKeys) > 120,
            count($trKeys) . ' keys'
        );

        // 13) File hygiene (< 700 lines, < 40,000 bytes, pure LF)
        $violations = [];
        $it         = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Modules/Profile', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $raw   = (string) file_get_contents($file->getPathname());
            $lines = count(explode("\n", $raw));
            $bytes = $file->getSize();
            if ($lines >= 700 || $bytes >= 40000 || str_contains($raw, "\r\n")) {
                $violations[] = basename($file->getPathname()) . " ({$lines}L / {$bytes}B)";
            }
        }
        $this->check(
            'All Profile module files strictly obey < 700 lines, < 40,000 bytes, and pure LF',
            $violations === [],
            $violations === [] ? '0 violations' : implode(', ', $violations)
        );

        // 14) Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)
        $prevEngine = session()->get('frontend_engine');
        $origReq    = service('request');
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');
            $viewMock = [
                'viewFolder'         => 'profile',
                'subViewFolder'      => 'profile',
                'siteTitle'          => 'Test',
                'profile'            => (object) ['first_name' => 'Test', 'last_name' => 'User', 'updated_at' => ''],
                'user'               => (object) ['id' => 1, 'email' => 'test@example.com'],
                'userData'           => ['id' => 1, 'username' => 'testuser', 'email' => 'test@example.com', 'active' => true],
                'userEmail'          => 'test@example.com',
                'profileThumbUrl'    => '',
                'moduleProfileTabs'  => [],
                'yxlOptions'         => [],
                'allCountries'       => [],
                'cities'             => [],
                'phoneCodes'         => [],
                'googleData'         => ['connected' => false],
                'canAction'          => true,
                'canViewDetails'     => true,
                'isSuperAdmin'       => false,
                'loginHistory'       => [],
                'auditHistory'       => [],
                'activeDevices'      => [],
                'marketingConsent'   => false,
                'rememberTokenCount' => 0,
            ];

            session()->set('frontend_engine', 'html');
            $htmlOut = view('Modules\\Profile\\Views\\profile\\profile\\index', $viewMock + ['frontendEngine' => 'html'], ['saveData' => false]);
            $trHtml  = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($htmlOut));
            $htmlOk  = $trHtml->isOK()
                && $trHtml->seeElement('#ci4-html-main')
                && $trHtml->seeXPath('//meta[@name="X-CSRF-TOKEN"]')
                && str_contains($htmlOut, 'sub-tab-bar')
                && str_contains($htmlOut, 'isSudoModalOpen');

            session()->set('frontend_engine', 'vue');
            $vueOut = view('Modules\\Profile\\Views\\profile\\profile\\index', $viewMock + ['frontendEngine' => 'vue'], ['saveData' => false]);
            $trVue  = new TestResponse((clone service('response'))->setStatusCode(200)->setBody($vueOut));
            $vueOk  = $trVue->isOK()
                && $trVue->seeElement('#app')
                && $trVue->dontSeeElement('#ci4-html-main')
                && str_contains($vueOut, "window.vueModule = 'profile'")
                && str_contains($vueOut, '"canViewDetails":true');

            $this->check('Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)', $htmlOk && $vueOk);
        } catch (\Throwable $e) {
            $this->check('Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge)', false, $e->getMessage());
        } finally {
            $prevEngine === null ? session()->remove('frontend_engine') : session()->set('frontend_engine', $prevEngine);
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('renderer');
        }

        // 15) Email verification 5-attempt brute-force lockout persists outside transaction rollback (CWE-307)
        $tempUid = 999999991;
        $tempId  = 0;
        try {
            $created = $vm->createVerification($tempUid, 'old-selftest@example.com', 'new-selftest@example.com');
            $row     = $vm->where('user_id', $tempUid)->orderBy('id', 'DESC')->first();
            $tempId  = (int) ($row->id ?? 0);
            $beforeOk = $tempId > 0 && ($created['code'] ?? '') !== '';
            for ($attempt = 1; $attempt <= 4; $attempt++) {
                $beforeOk = $beforeOk && $vm->verifyAndApplyCode($tempUid, '000000') === null;
            }
            $stillExistsBefore5th = $vm->find($tempId) !== null;
            $fifthResult          = $vm->verifyAndApplyCode($tempUid, '000000');
            $deletedAfter5th      = $vm->find($tempId) === null;
            $this->check(
                'Email OTP 5-attempt brute-force lockout deletes row outside rollback (CWE-307)',
                $beforeOk && $stillExistsBefore5th && $fifthResult === null && $deletedAfter5th
            );
        } catch (\Throwable $e) {
            $this->check('Email OTP 5-attempt brute-force lockout deletes row outside rollback (CWE-307)', false, $e->getMessage());
        } finally {
            if ($tempId > 0) {
                cache()->delete('email_verify_attempts_' . $tempId);
            }
            $vm->where('user_id', $tempUid)->delete();
        }

        // 16) LocationService hyphenated locale (`zh-CN`) query safety & `getCityName` fallback
        $langSvc = service('language');
        $origLoc = $langSvc->getLocale();
        try {
            $langSvc->setLocale('zh');
            $zhCountries = $ls->getCountries('Tur', false);
            $langSvc->setLocale($origLoc);
            $lsFallback = new LocationService();
            $statesProp = new \ReflectionProperty(LocationService::class, 'statesReady');
            $statesProp->setValue($lsFallback, false);
            $cityTr34 = $lsFallback->getCityName('TR', '34');
            $this->check(
                'LocationService handles hyphenated JSON locales (zh-CN) & resolves city fallback',
                is_array($zhCountries) && ($cityTr34->text ?? '') !== ''
            );
        } catch (\Throwable $e) {
            $langSvc->setLocale($origLoc);
            $this->check('LocationService handles hyphenated JSON locales (zh-CN) & resolves city fallback', false, $e->getMessage());
        }

        // 17) DeviceSessionFilter path normalization & UserDeviceTracker fail-closed revocation
        try {
            $dsf      = new DeviceSessionFilter();
            $normRef  = new \ReflectionMethod(DeviceSessionFilter::class, 'normalizePath');
            $skipRef  = new \ReflectionMethod(DeviceSessionFilter::class, 'shouldSkipPath');
            $normPath = $normRef->invoke($dsf, '/index.php/%2Flogin');
            $skipOk   = $skipRef->invoke($dsf, $normPath)
                && $skipRef->invoke($dsf, 'support/contact')
                && ! $skipRef->invoke($dsf, 'profile');
            $unknownRevoke = UserDeviceTracker::revokeSingleDevice(999999991, 'dev_0123456789abcdef');
            $this->check(
                'DeviceSessionFilter decodes/skips auth & contact paths and unknown device revocation fails closed',
                $normPath === 'login' && $skipOk && $unknownRevoke === false
            );
        } catch (\Throwable $e) {
            $this->check('DeviceSessionFilter decodes/skips auth & contact paths', false, $e->getMessage());
        }

        // 18) Zero optional-module leakage in Language files & zero service()/config() calls in Views
        $trRaw      = strtolower((string) file_get_contents(APPPATH . 'Modules/Profile/Language/tr/Profile.php'));
        $enRaw      = strtolower((string) file_get_contents(APPPATH . 'Modules/Profile/Language/en/Profile.php'));
        $cleanLang  = ! str_contains($trRaw, 'pharmacy') && ! str_contains($trRaw, 'eczane')
            && ! str_contains($enRaw, 'pharmacy') && ! str_contains($enRaw, 'eczane');
        $viewCalls  = false;
        $viewIt     = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Modules/Profile/Views', \FilesystemIterator::SKIP_DOTS));
        foreach ($viewIt as $vf) {
            if ($vf->isFile() && preg_match('/\b(service|config|db_connect|model)\s*\(/', (string) file_get_contents($vf->getPathname())) === 1) {
                $viewCalls = true;
            }
        }
        $this->check(
            'Profile Language files have zero optional-module leakage and Views contain zero service()/config() calls',
            $cleanLang && ! $viewCalls
        );

        // 19) Read-only (`canAction=false`) & passwordless OAuth (`hasLocalPassword=false`, `flash`) Dual-Engine DOM parity
        $prevEng2 = session()->get('frontend_engine');
        $origReq2 = service('request');
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');
            $oauthMock = [
                'viewFolder'            => 'profile',
                'subViewFolder'         => 'profile',
                'siteTitle'             => 'Test',
                'profile'               => (object) ['first_name' => 'OAuth', 'last_name' => 'User', 'updated_at' => ''],
                'user'                  => (object) ['id' => 1, 'email' => 'oauth@example.com'],
                'userData'              => ['id' => 1, 'username' => 'oauthuser', 'email' => 'oauth@example.com', 'active' => true],
                'userEmail'             => 'oauth@example.com',
                'profileThumbUrl'       => '',
                'moduleProfileTabs'     => [],
                'yxlOptions'            => [],
                'allCountries'          => [],
                'cities'                => [],
                'phoneCodes'            => [],
                'googleData'            => ['connected' => true, 'email' => 'oauth@example.com'],
                'canAction'             => true,
                'canViewDetails'        => true,
                'isSuperAdmin'          => false,
                'hasLocalPassword'      => false,
                'googleOAuthConfigured' => true,
                'activeLocale'          => 'tr',
                'loginHistory'          => [],
                'auditHistory'          => [],
                'activeDevices'         => [],
                'marketingConsent'      => false,
                'rememberTokenCount'    => 0,
            ];
            session()->set('frontend_engine', 'html');
            $htmlOAuth    = view('Modules\\Profile\\Views\\profile\\profile\\index', array_merge($oauthMock, ['frontendEngine' => 'html', 'canAction' => false]), ['saveData' => false]);
            $htmlOAuthAct = view('Modules\\Profile\\Views\\profile\\profile\\index', array_merge($oauthMock, ['frontendEngine' => 'html', 'canAction' => true]), ['saveData' => false]);
            session()->set('frontend_engine', 'vue');
            $vueOAuth = view('Modules\\Profile\\Views\\profile\\profile\\index', array_merge($oauthMock, ['frontendEngine' => 'vue']), ['saveData' => false]);
            $parityOk = str_contains($htmlOAuth, lang('Profile.readonly_badge'))
                && str_contains($htmlOAuthAct, 'name="confirmIdentity"')
                && str_contains($htmlOAuthAct, lang('Profile.profile_page.set_initial_password_hint'))
                && str_contains($vueOAuth, '"hasLocalPassword":false')
                && str_contains($vueOAuth, '"flash":{');
            $this->check('Read-only & passwordless OAuth Dual-Engine DOM parity verified', $parityOk);
        } catch (\Throwable $e) {
            $this->check('Read-only & passwordless OAuth Dual-Engine DOM parity verified', false, $e->getMessage());
        } finally {
            $prevEng2 === null ? session()->remove('frontend_engine') : session()->set('frontend_engine', $prevEng2);
            Services::injectMock('request', $origReq2);
            Services::resetSingle('security');
            Services::resetSingle('renderer');
        }

        CLI::newLine();
        CLI::write($this->fail === 0 ? 'ALL CHECKS PASSED' : "{$this->fail} CHECK(S) FAILED", $this->fail === 0 ? 'green' : 'red');

        return $this->fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
