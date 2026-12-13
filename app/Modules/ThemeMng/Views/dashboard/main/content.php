<?php
/**
 * ThemeMng — Vue 3 SSR Bridge (`dashboard/main/content.php`)
 *
 * - Included By : `Modules\ThemeMng\Views\dashboard\main\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\ThemeMng` Vue 3 SPA component
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                   $activeBrand
 * @var string|null                   $brandColor
 * @var string|null                   $brandIcon
 * @var string|null                   $siteTitle
 * @var string|null                   $siteSlogan
 * @var bool|null                     $isAdmin
 * @var bool|null                     $canViewSystemStatus
 * @var bool|null                     $engineLocked
 * @var array<string, bool>|null      $adminShortcuts
 * @var array<string, mixed>|null     $userSummary
 * @var array<string, mixed>|null     $stats
 * @var list<array<string, mixed>>    $recentLogs
 * @var array<string, mixed>|null     $systemStatus
 * @var list<array<string, mixed>>    $moduleDashboardTabs
 * @var string|null                   $initialTab
 * @var string|null                   $flashError
 * @var string|null                   $flashSuccess
 */
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'dashboard';
    window.vuePage = 'main';
    window.vueComponent = 'DashboardView';
    window.vueData = <?= json_encode([
        'activeBrand'         => $activeBrand ?? 'default',
        'brandColor'          => $brandColor ?? 'brand',
        'brandIcon'           => $brandIcon ?? 'grid',
        'siteTitle'           => $siteTitle ?? lang('App.fallback_brand.title'),
        'siteSlogan'          => $siteSlogan ?? '',
        'isAdmin'             => $isAdmin ?? false,
        'canViewSystemStatus' => $canViewSystemStatus ?? false,
        'engineLocked'        => $engineLocked ?? false,
        'adminShortcuts'      => $adminShortcuts ?? [],
        'userSummary'         => $userSummary ?? [],
        'stats'               => $stats ?? [],
        'recentLogs'          => $recentLogs ?? [],
        'systemStatus'        => $systemStatus ?? [],
        'moduleDashboardTabs' => $moduleDashboardTabs ?? [],
        'initialTab'          => $initialTab ?? 'overview',
        'flashError'          => $flashError ?? '',
        'flashSuccess'        => $flashSuccess ?? '',
    ], $jsonFlags) ?>;
</script>
