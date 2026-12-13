<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Models\ProfileModel;
use Modules\Profile\Services\LocationService;
use Modules\UserMng\Handlers\UserCreatedHandler;

/**
 * ProfileViewPayloadLibrary — resolves Shield RBAC flags, safe user projections,
 * Dual-Engine SSR/SPA view payloads, and GDPR/KVKK data export structures.
 */
final class ProfileViewPayloadLibrary
{
    /**
     * Resolves fail-closed `profile.*` RBAC flags for the acting user.
     *
     * @param object|null $user Active Shield user entity
     *
     * @return array{canAccess: bool, canViewDetails: bool, canAction: bool, isSuperAdmin: bool}
     */
    public static function resolveActorFlags(?object $user): array
    {
        if ($user === null) {
            return [
                'canAccess'      => false,
                'canViewDetails' => false,
                'canAction'      => false,
                'isSuperAdmin'   => false,
            ];
        }

        $isSuperAdmin   = method_exists($user, 'inGroup') && $user->inGroup('superadmin');
        $canAccess      = $isSuperAdmin || (method_exists($user, 'can') && $user->can('profile.access'));
        $canViewDetails = $isSuperAdmin || (method_exists($user, 'can') && $user->can('profile.view'));
        $canAction      = $isSuperAdmin || (method_exists($user, 'can') && $user->can('profile.action'));

        return [
            'canAccess'      => $canAccess,
            'canViewDetails' => $canViewDetails,
            'canAction'      => $canAction,
            'isSuperAdmin'   => $isSuperAdmin,
        ];
    }

    /**
     * Projects strictly whitelisted public/self fields from the Shield user entity (`CWE-200` safe).
     * Never exposes `status_message`, `password_hash`, or arbitrary entity attributes.
     *
     * @param object $user      Shield user entity or object
     * @param string $userEmail Resolved email address
     *
     * @return array{id: int, username: string, email: string, active: bool}
     */
    public static function buildSafeUserData(object $user, string $userEmail): array
    {
        return [
            'id'       => (int) ($user->id ?? 0),
            'username' => (string) ($user->username ?? ''),
            'email'    => $userEmail,
            'active'   => (bool) ($user->active ?? true),
        ];
    }

    /**
     * Returns localized gender options in `{code, name}` format for TR/EN forms.
     *
     * @return list<array<string, mixed>>
     */
    public function getGenderOptions(): array
    {
        return [
            ['code' => 'male', 'name' => ['tr' => lang('Profile.gender_male', [], 'tr'), 'en' => lang('Profile.gender_male', [], 'en')]],
            ['code' => 'female', 'name' => ['tr' => lang('Profile.gender_female', [], 'tr'), 'en' => lang('Profile.gender_female', [], 'en')]],
        ];
    }

    /**
     * Builds the full profile view payload for both SSR (`profile()`) and CSR (`apiData()`).
     *
     * @param ProfileModel       $profileModel       Profile model instance
     * @param LocationService    $locationService    Location lookup service
     * @param UserCreatedHandler $userCreatedHandler Lazy profile row initializer
     * @param object|null        $userAccount        Preloaded account profile object from BaseController
     * @param string             $viewFolder         Active view root folder name
     * @param string             $subViewFolder      Active sub-view folder name
     * @param string             $pendingVerifyToken Pending email verification token from query string
     *
     * @return array<string, mixed>|null
     */
    public function buildPayload(
        ProfileModel $profileModel,
        LocationService $locationService,
        UserCreatedHandler $userCreatedHandler,
        ?object $userAccount,
        string $viewFolder,
        string $subViewFolder,
        string $pendingVerifyToken = ''
    ): ?array {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        $flags       = self::resolveActorFlags($user);
        $accountData = ($userAccount && (int) ($userAccount->user_id ?? 0) === (int) $user->id)
            ? $userAccount
            : $profileModel->findByUserId($user->id);
        if (! $accountData) {
            $userCreatedHandler->handle($user);
            $accountData = $profileModel->findByUserId($user->id);
        }
        $accountData = $profileModel->formatForClient($accountData);

        $countryName = '';
        $cityName    = '';
        $stateName   = '';
        if (! empty($accountData->country)) {
            $countryName = $locationService->getCountryName((string) $accountData->country);
            if (! empty($accountData->city)) {
                $cityObj = $locationService->getCityName((string) $accountData->country, (string) $accountData->city);
                if (is_object($cityObj)) {
                    $cityName  = (string) ($cityObj->text ?? '');
                    $stateName = (string) ($cityObj->state ?? '');
                }
            }
        }

        $phoneCodes   = $locationService->getCountriesWithPhoneCodes();
        $allCountries = $locationService->getCountries(null, true);
        $cities       = $this->formatStates($locationService, (string) (($accountData->country ?? '') ?: 'TR'));
        $yxlOptions   = ['gender' => $this->getGenderOptions()];

        $userEmail  = $profileModel->resolveUserEmail($user);
        $userData   = self::buildSafeUserData($user, $userEmail);
        $googleData = $profileModel->getGoogleIdentityData($user);

        $uid               = (int) ($user->id ?? 0);
        $rawDevices        = UserDeviceTracker::getActiveDevices($uid);
        $activeDevices     = $flags['canViewDetails'] ? $rawDevices : $this->maskDeviceSensitiveFields($rawDevices);
        $otherDevicesCount = count(array_filter($activeDevices, static fn (array $d): bool => empty($d['isCurrent'])));

        $auditHistory = ($flags['canViewDetails'] && ! empty($accountData->id))
            ? $profileModel->getActivityHistory((int) $accountData->id, 15)
            : [];
        $loginHistory = $flags['canViewDetails']
            ? $profileModel->getUserLoginHistory($uid, $userEmail, 10)
            : [];

        $marketingConsent      = $this->getUserMarketingConsent($uid);
        $isMagicLogin          = (bool) session()->getTempdata('magicLogin');
        $hasLocalPassword      = ProfileAuditAndIdentityLibrary::hasLocalPassword($profileModel->db, $uid);
        $googleOAuthConfigured = (new GoogleOAuthLibrary())->isConfigured();
        $activeLocale          = (string) (service('language')->getLocale() ?: 'tr');

        return [
            'viewFolder'            => $viewFolder,
            'subViewFolder'         => $subViewFolder,
            'profile'               => $accountData,
            'profileThumbUrl'       => ProfileImageStorage::thumbUrl((string) ($accountData->image ?? '')),
            'user'                  => $user,
            'shield_user'           => $user,
            'userEmail'             => $userEmail,
            'userData'              => $userData,
            'googleData'            => $googleData,
            'selectedCountry'       => ['id' => $accountData->country ?? '', 'text' => $countryName],
            'selectedCity'          => ['id' => $accountData->city ?? '', 'text' => $cityName . ($stateName !== '' ? ' (' . $stateName . ')' : '')],
            'phoneCodes'            => $phoneCodes,
            'allCountries'          => $allCountries,
            'cities'                => $cities,
            'yxlOptions'            => $yxlOptions,
            'moduleProfileTabs'     => ModuleManager::getProfileTabsForUser($uid, 'profile'),
            'auditHistory'          => $auditHistory,
            'loginHistory'          => $loginHistory,
            'activeDevices'         => $activeDevices,
            'rememberTokenCount'    => $otherDevicesCount,
            'marketingConsent'      => $marketingConsent,
            'canAction'             => $flags['canAction'],
            'canViewDetails'        => $flags['canViewDetails'],
            'isSuperAdmin'          => $flags['isSuperAdmin'],
            'isMagicLogin'          => $isMagicLogin,
            'hasLocalPassword'      => $hasLocalPassword,
            'googleOAuthConfigured' => $googleOAuthConfigured,
            'activeLocale'          => $activeLocale,
            'pendingVerifyToken'    => trim($pendingVerifyToken),
        ];
    }

    /**
     * Builds the structured GDPR / KVKK personal data portability export payload with masked admin notes.
     *
     * @param object       $user         Authenticated Shield user entity
     * @param ProfileModel $profileModel Profile model instance
     * @param string       $ipAddress    Client IP address requesting export
     *
     * @return array<string, mixed>
     */
    public function buildPersonalDataExportPayload(object $user, ProfileModel $profileModel, string $ipAddress): array
    {
        $userId      = (int) ($user->id ?? 0);
        $userEmail   = $profileModel->resolveUserEmail($user);
        $accountData = $profileModel->findByUserId($userId);
        $maskedObj   = $profileModel->formatForClient($accountData);
        $profileArr  = $maskedObj
            ? (method_exists($maskedObj, 'toArray') ? $maskedObj->toArray() : (array) $maskedObj)
            : [];
        if (! ProfileAuditAndIdentityLibrary::canActorSeeAdminNotes($user)) {
            unset($profileArr['notes']);
        }
        $profileId = (int) ($accountData->id ?? 0);

        return [
            'exportMeta' => [
                'standard'   => 'Personal Data Portability Export (JSON)',
                'exportedAt' => date('c'),
                'exportedIp' => $ipAddress,
            ],
            'account' => [
                'id'               => $userId,
                'username'         => (string) ($user->username ?? ''),
                'email'            => $userEmail,
                'groups'           => method_exists($user, 'getGroups') ? $user->getGroups() : [],
                'marketingConsent' => $this->getUserMarketingConsent($userId),
                'createdAt'        => (string) ($user->created_at ?? ''),
                'updatedAt'        => (string) ($user->updated_at ?? ''),
            ],
            'profile'            => $profileArr,
            'moduleExtensions'   => ModuleManager::getProfileTabsForUser($userId, 'profile'),
            'legalConsentLogs'   => $profileModel->getUserLegalConsentLogs($userId, 25),
            'recentLoginHistory' => $profileModel->getUserLoginHistory($userId, $userEmail, 25),
            'profileAuditTrail'  => $profileId > 0 ? $profileModel->getActivityHistory($profileId, 50) : [],
        ];
    }

    /**
     * Checks whether the user has opted into commercial electronic messages (Law No. 6563 ETK).
     *
     * @param int $userId Target user ID
     *
     * @return bool
     */
    public function getUserMarketingConsent(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        try {
            $val = service('settings')->get('LegalMng.userMarketingConsent', 'user:' . $userId);

            return $val === true || $val === 1 || $val === '1' || $val === 'true';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Loads the states of a country and normalizes them to `{id, name, text}`.
     *
     * @param LocationService $locationService Location lookup service
     * @param string          $countryCode     ISO-2 country code
     *
     * @return list<array{id: string, name: string, text: string}>
     */
    public function formatStates(LocationService $locationService, string $countryCode): array
    {
        $states = strtoupper($countryCode) === 'TR'
            ? $locationService->getTurkishCities()
            : $locationService->getStatesByCountry($countryCode);

        $result = [];
        foreach ($states as $state) {
            $name     = (string) ($state['name'] ?? $state['text'] ?? '');
            $result[] = [
                'id'   => (string) ($state['id'] ?? ''),
                'name' => $name,
                'text' => $name,
            ];
        }

        return $result;
    }

    /**
     * Redacts IP addresses and User-Agent details from active device records when `profile.view` is absent.
     *
     * @param list<array<string, mixed>> $devices Raw active devices list
     *
     * @return list<array<string, mixed>>
     */
    private function maskDeviceSensitiveFields(array $devices): array
    {
        $masked = [];
        foreach ($devices as $dev) {
            $dev['ipAddress'] = '—';
            $dev['userAgent'] = '';
            $masked[]         = $dev;
        }

        return $masked;
    }
}
