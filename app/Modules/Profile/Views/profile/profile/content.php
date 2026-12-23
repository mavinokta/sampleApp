<?php
/**
 * Profile — Vue 3 SSR Bridge (`profile/profile/content.php`)
 *
 * - Included By : `Modules\Profile\Views\profile\profile\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\Profile` Vue 3 SPA component (`UserProfile.vue`)
 *
 * @var \CodeIgniter\View\View      $this
 * @var object|array<string, mixed> $profile
 * @var object|array<string, mixed> $user
 * @var array<string, mixed>|null   $userData
 * @var string|null                 $userEmail
 * @var array<string, mixed>|null   $googleData
 * @var list<array<string, mixed>>  $allCountries
 * @var list<mixed>                 $cities
 * @var list<array<string, mixed>>  $phoneCodes
 * @var array<string, mixed>|null   $yxlOptions
 * @var list<array<string, mixed>>  $moduleProfileTabs
 * @var list<array<string, mixed>>  $auditHistory
 * @var list<array<string, mixed>>  $loginHistory
 * @var list<array<string, mixed>>  $activeDevices
 * @var int|null                    $rememberTokenCount
 * @var bool|null                   $marketingConsent
 * @var bool|null                   $canAction
 * @var bool|null                   $canViewDetails
 * @var bool|null                   $isSuperAdmin
 * @var bool|null                   $isMagicLogin
 * @var bool|null                   $hasLocalPassword
 * @var bool|null                   $googleOAuthConfigured
 * @var string|null                 $pendingVerifyToken
 */
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
$csrfPayload = [
    'tokenName'  => csrf_token(),
    'headerName' => csrf_header(),
    'hash'       => csrf_hash(),
];
$safeUser = $userData ?? [
    'id'       => is_object($user ?? null) ? (int) ($user->id ?? 0) : (int) ($user['id'] ?? 0),
    'username' => is_object($user ?? null) ? (string) ($user->username ?? '') : (string) ($user['username'] ?? ''),
    'email'    => (string) ($userEmail ?? ''),
];
$flashSuccess = session()->getFlashdata('status') ?? session()->getFlashdata('success') ?? session()->getFlashdata('message');
$flashErrors  = session()->getFlashdata('errors');
$flashError   = session()->getFlashdata('error');
if ($flashError === null && ! empty($flashErrors)) {
    $flashError = implode(' ', (array) $flashErrors);
}
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'profile';
    window.vuePage = 'index';
    window.vueComponent = 'UserProfile';
    window.profileCsrf = <?= json_encode($csrfPayload, $jsonFlags) ?>;
    window.vueData = <?= json_encode([
        'profile'               => $profile ?? [],
        'user'                  => $safeUser,
        'userEmail'             => $userEmail ?? '',
        'google'                => $googleData ?? null,
        'siteUrl'               => site_url(),
        'allCountries'          => $allCountries ?? [],
        'cities'                => $cities ?? [],
        'phoneCodes'            => $phoneCodes ?? [],
        'genderOptions'         => $yxlOptions['gender'] ?? [],
        'moduleProfileTabs'     => $moduleProfileTabs ?? [],
        'auditHistory'          => $auditHistory ?? [],
        'loginHistory'          => $loginHistory ?? [],
        'activeDevices'         => $activeDevices ?? [],
        'rememberTokenCount'    => $rememberTokenCount ?? 0,
        'marketingConsent'      => $marketingConsent ?? false,
        'canAction'             => ! empty($canAction),
        'canViewDetails'        => ! empty($canViewDetails),
        'isSuperAdmin'          => ! empty($isSuperAdmin),
        'isMagicLogin'          => ! empty($isMagicLogin),
        'hasLocalPassword'      => $hasLocalPassword ?? true,
        'googleOAuthConfigured' => ! empty($googleOAuthConfigured),
        'pendingVerifyToken'    => $pendingVerifyToken ?? '',
        'flash'                 => [
            'success' => $flashSuccess !== null ? (string) $flashSuccess : '',
            'error'   => $flashError !== null ? (string) $flashError : '',
        ],
    ], $jsonFlags) ?>;
</script>
