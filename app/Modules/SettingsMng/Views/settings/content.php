<?php
/**
 * SettingsMng — Vue 3 SSR Bridge (`settings/content.php`)
 *
 * - Included By : `Modules\SettingsMng\Views\settings\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\SettingsMng` Vue 3 MPA component
 *
 * @var \CodeIgniter\View\View      $this
 * @var array<string, mixed>|null     $settings
 * @var string|null                   $settingsHash
 * @var string|null                   $hostProfilesHash
 * @var list<array<string, mixed>>    $landingOptions
 * @var list<array<string, string>>   $availableLanguages
 * @var array<string, int|string>     $securityPolicy
 * @var string|null                   $securityPolicyHash
 * @var array<string, mixed>          $coreSecuritySummary
 * @var array<string, mixed>|null     $tgConfig
 * @var list<array<string, mixed>>|null $tgEventGroups
 * @var array<string, mixed>|null     $integrationStatus
 * @var bool                          $isSuperadmin
 * @var bool                          $canAction
 * @var bool                          $canViewDetails
 * @var bool                          $canAccessAuditMng
 * @var list<array<string, mixed>>    $auditHistory
 * @var array<string, mixed>|null     $healthData
 * @var list<array<string, mixed>>    $hostProfiles
 * @var string|null                   $currentHost
 * @var list<array<string, string>>   $optionalModules
 */
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
$csrfPayload = [
    'tokenName'  => csrf_token(),
    'headerName' => csrf_header(),
    'hash'       => csrf_hash(),
];
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'settings';
    window.vuePage = 'main';
    window.vueComponent = 'SiteSettings';
    window.settingsCsrf = <?= json_encode($csrfPayload, $jsonFlags) ?>;
    window.vueData = <?= json_encode([
        'settings'            => $settings ?? [],
        'settingsHash'        => $settingsHash ?? '',
        'hostProfilesHash'    => $hostProfilesHash ?? '',
        'landingOptions'      => $landingOptions ?? [],
        'availableLanguages'  => $availableLanguages ?? [],
        'securityPolicy'      => $securityPolicy ?? [],
        'securityPolicyHash'  => $securityPolicyHash ?? '',
        'coreSecuritySummary' => $coreSecuritySummary ?? [],
        'tgConfig'            => $tgConfig ?? [],
        'tgEventGroups'       => $tgEventGroups ?? [],
        'integrationStatus'   => $integrationStatus ?? [],
        'isSuperadmin'        => (bool) ($isSuperadmin ?? false),
        'canAction'           => (bool) ($canAction ?? false),
        'canViewDetails'      => (bool) ($canViewDetails ?? false),
        'canAccessAuditMng'   => (bool) ($canAccessAuditMng ?? false),
        'auditHistory'        => $auditHistory ?? [],
        'healthData'          => $healthData ?? [],
        'hostProfiles'        => $hostProfiles ?? [],
        'currentHost'         => $currentHost ?? '',
        'optionalModules'     => $optionalModules ?? [],
        'csrfName'            => csrf_token(),
        'csrfHash'            => csrf_hash(),
    ], $jsonFlags) ?>;
</script>
