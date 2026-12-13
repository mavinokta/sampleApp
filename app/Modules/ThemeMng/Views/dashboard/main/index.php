<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('App.dashboard_page.title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
/**
 * ThemeMng — Dual-Engine View Template (`dashboard/main/index.php`)
 *
 * - Vue Mode  : Includes `dashboard/main/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js dashboard matching `DashboardView.vue`
 *
 * - Called By : `Modules\ThemeMng\Controllers\Home::index()`
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                   $frontendEngine
 * @var string                        $viewFolder
 * @var string                        $subViewFolder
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
 * @var string|null                   $activeLang
 * @var string|null                   $flashError
 * @var string|null                   $flashSuccess
 */
$currentEngine = (string) ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\ThemeMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $brandKey  = $activeBrand ?? 'default';
    $colorKey  = $brandColor ?? 'brand';
    $pageBrand = $siteTitle ?? lang('App.fallback_brand.title');
    $adminFlag        = (bool) ($isAdmin ?? false);
    $showSystemStatus = (bool) ($canViewSystemStatus ?? $adminFlag);
    $isEngineLocked   = (bool) ($engineLocked ?? false);
    $shortcuts        = $adminShortcuts ?? [
        'users'    => false,
        'roles'    => false,
        'modules'  => false,
        'menus'    => false,
        'settings' => false,
        'audit'    => false,
    ];
    $uSummary = $userSummary ?? [
        'username'         => '',
        'groupTitle'       => '',
        'canAnnouncements' => false,
        'canSupport'       => false,
    ];
    $hasAnyQuickAdmin = ! empty($shortcuts['users']) || ! empty($shortcuts['roles']) || ! empty($shortcuts['modules']) || ! empty($shortcuts['menus']);
    $sysStatus     = $systemStatus ?? [];
    $logs          = $recentLogs ?? [];
    $dashTabs      = $moduleDashboardTabs ?? [];
    $flashErrMsg   = trim((string) ($flashError ?? ''));
    $flashSuccMsg  = trim((string) ($flashSuccess ?? ''));
    $formatInt     = static fn (int $n): string => (($activeLang ?? 'tr') === 'en')
        ? number_format($n)
        : number_format($n, 0, ',', '.');

    $dotClass = match ($colorKey) {
        'emerald', 'teal' => 'bg-success',
        'sky', 'cyan'     => 'bg-info',
        'violet', 'purple'=> 'bg-secondary',
        'amber'           => 'bg-warning',
        'rose'            => 'bg-error',
        default           => 'bg-primary',
    };
    ?>
    <!-- Pure HTML View -->
    <div x-data="dashboardPage()" class="py-4 space-y-6 select-text">
        <?php if ($flashErrMsg !== ''): ?>
            <div x-show="showFlashError" class="alert-error justify-between items-center">
                <div class="flex items-center gap-2.5">
                    <i class="pi pi-exclamation-circle text-base shrink-0"></i>
                    <span class="text-xs sm:text-sm font-medium"><?= esc($flashErrMsg) ?></span>
                </div>
                <button
                    type="button"
                    @click="showFlashError = false"
                    aria-label="<?= esc(lang('App.header.close'), 'attr') ?>"
                    class="p-1 rounded-md hover:opacity-75 cursor-pointer shrink-0"
                >
                    <i class="pi pi-times text-xs"></i>
                </button>
            </div>
        <?php endif; ?>

        <?php if ($flashSuccMsg !== ''): ?>
            <div x-show="showFlashSuccess" class="alert-success justify-between items-center">
                <div class="flex items-center gap-2.5">
                    <i class="pi pi-check-circle text-base shrink-0"></i>
                    <span class="text-xs sm:text-sm font-medium"><?= esc($flashSuccMsg) ?></span>
                </div>
                <button
                    type="button"
                    @click="showFlashSuccess = false"
                    aria-label="<?= esc(lang('App.header.close'), 'attr') ?>"
                    class="p-1 rounded-md hover:opacity-75 cursor-pointer shrink-0"
                >
                    <i class="pi pi-times text-xs"></i>
                </button>
            </div>
        <?php endif; ?>
        <!-- Page Header & Breadcrumb -->
        <div class="page-header">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="page-title">
                        <div class="section-icon-box"><i class="pi pi-th-large text-base"></i></div>
                        <span><?= esc(lang('App.dashboard_page.title')) ?></span>
                    </h1>
                    <span class="badge-primary">
                        <span class="w-1.5 h-1.5 rounded-full <?= esc($dotClass, 'attr') ?>"></span>
                        <?= esc($pageBrand) ?>
                    </span>
                </div>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('App.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('App.dashboard')) ?></li>
                        <?php if (! empty($siteSlogan)): ?>
                            <li class="hidden sm:inline text-bordergray dark:text-darkborder">•</li>
                            <li class="hidden sm:inline text-muted"><?= esc($siteSlogan) ?></li>
                        <?php endif; ?>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if (! empty($shortcuts['modules'])): ?>
                    <a href="<?= esc(site_url('/modulemng'), 'attr') ?>" class="btn-outline">
                        <i class="pi pi-box text-xs"></i>
                        <span><?= esc(lang('App.dashboard_page.module_management')) ?></span>
                    </a>
                <?php endif; ?>
                <?php if (! empty($shortcuts['settings'])): ?>
                    <a href="<?= esc(site_url('/settings'), 'attr') ?>" class="btn-outline">
                        <i class="pi pi-sliders-h text-xs"></i>
                        <span><?= esc(lang('App.dashboard_page.system_settings')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (! empty($dashTabs)): ?>
            <!-- Dynamic Dashboard Tabs (`Config/Module.php` dashboardTabs + `Views/addtabs/dashboard/`) -->
            <nav class="tab-bar" role="tablist" aria-label="<?= esc(lang('App.dashboard_page.title'), 'attr') ?>">
                <button
                    type="button"
                    role="tab"
                    id="dash-tab-overview"
                    aria-controls="dash-panel-overview"
                    :aria-selected="activeDashTab === 'overview'"
                    @click="setDashTab('overview')"
                    :class="activeDashTab === 'overview' ? 'tab-item-active' : ''"
                    class="tab-item"
                >
                    <i class="pi pi-th-large text-xs"></i>
                    <span><?= esc(lang('App.dashboard_page.overview_tab')) ?></span>
                </button>
                <?php foreach ($dashTabs as $dTab): ?>
                    <?php $dKey = (string) ($dTab['key'] ?? ''); ?>
                    <button
                        type="button"
                        role="tab"
                        id="dash-tab-<?= esc($dKey, 'attr') ?>"
                        aria-controls="dash-panel-<?= esc($dKey, 'attr') ?>"
                        :aria-selected="activeDashTab === '<?= esc($dKey, 'js') ?>'"
                        @click="setDashTab('<?= esc($dKey, 'js') ?>')"
                        :class="activeDashTab === '<?= esc($dKey, 'js') ?>' ? 'tab-item-active' : ''"
                        class="tab-item"
                    >
                        <i class="<?= esc((string) ($dTab['icon'] ?? 'pi pi-chart-bar'), 'attr') ?> text-xs"></i>
                        <span><?= esc($dTab['title'] ?? $dKey) ?></span>
                        <?php if (! empty($dTab['badge'])): ?>
                            <span class="badge-pill-primary font-mono"><?= esc($dTab['badge']) ?></span>
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </nav>

            <?php foreach ($dashTabs as $dTab): ?>
                <?php $dKey = (string) ($dTab['key'] ?? ''); ?>
                <div
                    role="tabpanel"
                    id="dash-panel-<?= esc($dKey, 'attr') ?>"
                    aria-labelledby="dash-tab-<?= esc($dKey, 'attr') ?>"
                    x-show="activeDashTab === '<?= esc($dKey, 'js') ?>'"
                    x-cloak
                >
                    <?php if (! empty($dTab['view'])): ?>
                        <?= $this->setData(['tab' => $dTab])->include((string) $dTab['view']) ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div
            role="tabpanel"
            id="dash-panel-overview"
            <?= ! empty($dashTabs) ? 'aria-labelledby="dash-tab-overview"' : '' ?>
            x-show="activeDashTab === 'overview'"
            class="space-y-6"
        >
            <?php if (! $adminFlag): ?>
                <!-- Standard User Welcome & Quick Access Card -->
                <div class="card card-body">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start sm:items-center gap-3">
                            <div class="section-icon-box shrink-0">
                                <i class="pi pi-user text-base"></i>
                            </div>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="card-title"><?= esc(lang('App.dashboard_page.welcome_title', [(string) ($uSummary['username'] ?? '')])) ?></h3>
                                    <?php if (! empty($uSummary['groupTitle'])): ?>
                                        <span class="badge-primary"><?= esc((string) $uSummary['groupTitle']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="card-subtitle text-xs mt-0.5"><?= esc(lang('App.dashboard_page.welcome_desc')) ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-4 pt-4 border-t border-ld">
                        <a href="<?= esc(site_url('/profile'), 'attr') ?>" class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all">
                            <i class="pi pi-id-card text-primary"></i>
                            <span class="text-xs font-semibold text-ld"><?= esc(lang('App.dashboard_page.quick_profile')) ?></span>
                        </a>
                        <?php if (! empty($uSummary['canAnnouncements'])): ?>
                            <a href="<?= esc(site_url('/notifymng/inbox'), 'attr') ?>" class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all">
                                <i class="pi pi-megaphone text-secondary"></i>
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('App.dashboard_page.quick_announcements')) ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if (! empty($uSummary['canSupport'])): ?>
                            <a href="<?= esc(site_url('/supportticket'), 'attr') ?>" class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all">
                                <i class="pi pi-headphones text-success"></i>
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('App.dashboard_page.quick_support')) ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (! empty($dashTabs)): ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 md:gap-6">
                    <?php foreach ($dashTabs as $dTab): ?>
                        <?php $dKey = (string) ($dTab['key'] ?? ''); ?>
                        <div class="card card-body flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between">
                                    <div class="w-12 h-12 rounded-md bg-lightprimary dark:bg-darkprimary flex items-center justify-center text-primary">
                                        <i class="<?= esc((string) ($dTab['icon'] ?? 'pi pi-chart-bar'), 'attr') ?> text-lg"></i>
                                    </div>
                                    <?php if (! empty($dTab['badge'])): ?>
                                        <span class="badge-primary">
                                            <?= esc($dTab['badge']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="mt-4">
                                    <span class="text-xs font-medium text-muted"><?= esc($dTab['moduleTitle'] ?? $dTab['module'] ?? '') ?></span>
                                    <h3 class="text-lg font-bold text-ld mt-0.5"><?= esc($dTab['title'] ?? $dKey) ?></h3>
                                    <?php $dDesc = (string) ($dTab['subtitle'] ?? $dTab['description'] ?? ''); ?>
                                    <?php if ($dDesc !== ''): ?>
                                        <p class="text-xs text-muted mt-1 line-clamp-2"><?= esc($dDesc) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="mt-4 pt-3 border-t border-ld flex items-center justify-between">
                                <button
                                    type="button"
                                    @click="setDashTab('<?= esc($dKey, 'js') ?>')"
                                    class="text-xs font-semibold text-primary hover:text-primaryemphasis flex items-center gap-1 cursor-pointer"
                                >
                                    <span><?= esc(lang('App.dashboard_page.open_module_tab')) ?></span>
                                    <i class="pi pi-chevron-right text-xs"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($hasAnyQuickAdmin): ?>
                <!-- Core Administration & Management Quick Access -->
                <div class="card card-body">
                    <div class="flex items-center gap-3 mb-4">
                        <div class="section-icon-box font-bold">
                            <i class="pi pi-cog text-base"></i>
                        </div>
                        <div>
                            <h3 class="card-title"><?= esc(lang('App.dashboard_page.dict_management')) ?></h3>
                            <p class="card-subtitle text-xs"><?= esc(lang('App.dashboard_page.dict_desc')) ?></p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-2">
                        <?php if (! empty($shortcuts['users'])): ?>
                            <a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all">
                                <i class="pi pi-users text-primary"></i>
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('App.dashboard_page.users')) ?> (<?= esc($formatInt((int) ($stats['users'] ?? 0))) ?>)</span>
                            </a>
                        <?php endif; ?>
                        <?php if (! empty($shortcuts['roles'])): ?>
                            <a href="<?= esc(site_url('/rolemng'), 'attr') ?>" class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all">
                                <i class="pi pi-shield text-error"></i>
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('App.dashboard_page.roles_permissions')) ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if (! empty($shortcuts['modules'])): ?>
                            <a href="<?= esc(site_url('/modulemng'), 'attr') ?>" class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all">
                                <i class="pi pi-box text-secondary"></i>
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('App.dashboard_page.module_management')) ?> (<?= esc($formatInt((int) ($stats['active_modules'] ?? 0))) ?>)</span>
                            </a>
                        <?php endif; ?>
                        <?php if (! empty($shortcuts['menus'])): ?>
                            <a href="<?= esc(site_url('/menumng'), 'attr') ?>" class="flex items-center gap-3 p-3.5 rounded-md border border-ld bg-hover transition-all">
                                <i class="pi pi-list text-success"></i>
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('App.dashboard_page.menu_management')) ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($showSystemStatus || ! empty($shortcuts['audit'])): ?>
                <!-- Admin System Status & Recent Activity (Audit Trail) -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <?php if ($showSystemStatus): ?>
                    <div class="<?= ! empty($shortcuts['audit']) ? 'lg:col-span-4' : 'lg:col-span-12' ?> card card-body flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-sm font-bold text-ld flex items-center gap-2">
                                    <i class="pi pi-server text-primary"></i>
                                    <span><?= esc(lang('App.dashboard_page.system_engine_status')) ?></span>
                                </h3>
                                <?php if (! empty($shortcuts['settings'])): ?>
                                    <a href="<?= esc(site_url('/settings'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline"><?= esc(lang('App.settings')) ?></a>
                                <?php endif; ?>
                            </div>
                            <div class="space-y-3 text-xs">
                                <div class="flex items-center justify-between py-2 border-b border-ld">
                                    <span class="text-muted"><?= esc(lang('App.dashboard_page.active_frontend_engine')) ?></span>
                                    <span
                                        class="badge-primary uppercase font-bold inline-flex items-center gap-1"
                                        <?= $isEngineLocked ? 'title="' . esc(lang('App.dashboard_page.engine_locked_hint'), 'attr') . '"' : '' ?>
                                    >
                                        <?php if ($isEngineLocked): ?>
                                            <i class="pi pi-lock text-xs" aria-hidden="true"></i>
                                        <?php endif; ?>
                                        <span><?= esc($sysStatus['engine'] ?? 'html') ?></span>
                                    </span>
                                </div>
                                <div class="flex items-center justify-between py-2 border-b border-ld">
                                    <span class="text-muted"><?= esc(lang('App.dashboard_page.active_platform_theme')) ?></span>
                                    <span class="badge-secondary uppercase font-bold"><?= esc($brandKey) ?></span>
                                </div>
                                <div class="flex items-center justify-between py-2 border-b border-ld">
                                    <span class="text-muted"><?= esc(lang('App.dashboard_page.maintenance_mode')) ?></span>
                                    <?php if (! empty($sysStatus['maintenanceMode'])): ?>
                                        <span class="badge-warning"><?= esc(lang('App.active')) ?></span>
                                    <?php else: ?>
                                        <span class="badge-success"><?= esc(lang('App.dashboard_page.status_normal')) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex items-center justify-between py-2">
                                    <span class="text-muted"><?= esc(lang('App.dashboard_page.new_user_registration')) ?></span>
                                    <?php if (! empty($sysStatus['allowRegistration'])): ?>
                                        <span class="badge-success"><?= esc(lang('App.dashboard_page.status_open')) ?></span>
                                    <?php else: ?>
                                        <span class="badge-error"><?= esc(lang('App.dashboard_page.status_closed')) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (! empty($shortcuts['audit'])): ?>
                    <div class="<?= $showSystemStatus ? 'lg:col-span-8' : 'lg:col-span-12' ?> card card-body">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-sm font-bold text-ld flex items-center gap-2">
                                <i class="pi pi-history text-secondary"></i>
                                <span><?= esc(lang('App.dashboard_page.recent_activities')) ?></span>
                            </h3>
                            <a href="<?= esc(site_url('/auditmng'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline flex items-center gap-1">
                                <span><?= esc(lang('App.dashboard_page.view_all')) ?></span>
                                <i class="pi pi-arrow-right text-xs"></i>
                            </a>
                        </div>
                        <?php if (empty($logs)): ?>
                            <div class="empty-state">
                                <?= esc(lang('App.dashboard_page.no_recent_activity')) ?>
                            </div>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="table-header-row">
                                            <th class="py-2 pr-3 font-semibold"><?= esc(lang('App.dashboard_page.col_action')) ?></th>
                                            <th class="py-2 px-3 font-semibold"><?= esc(lang('App.dashboard_page.col_module_record')) ?></th>
                                            <th class="py-2 px-3 font-semibold"><?= esc(lang('App.dashboard_page.col_user')) ?></th>
                                            <th class="py-2 pl-3 font-semibold text-right"><?= esc(lang('App.dashboard_page.col_date')) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border dark:divide-darkborder">
                                        <?php foreach ($logs as $logItem): ?>
                                            <?php
                                            $row         = is_array($logItem) ? $logItem : (array) $logItem;
                                            $act         = strtolower((string) ($row['action'] ?? 'update'));
                                            $actBadgeCls = match ($act) {
                                                'create'      => 'badge-success',
                                                'update'      => 'badge-warning',
                                                'delete', 'purge' => 'badge-error',
                                                'restore'     => 'badge-primary',
                                                'maintenance' => 'badge-info',
                                                default       => 'badge-neutral',
                                            };
                                            $actLabel = in_array($act, ['create', 'update', 'delete', 'restore', 'purge'], true)
                                                ? lang('App.audit.act_' . $act)
                                                : (string) ($row['action'] ?? '-');
                                            ?>
                                            <tr class="table-row">
                                                <td class="py-2.5 pr-3">
                                                    <span class="<?= esc($actBadgeCls, 'attr') ?> uppercase">
                                                        <?= esc($actLabel) ?>
                                                    </span>
                                                </td>
                                                <td class="py-2.5 px-3 font-medium text-ld">
                                                    <?= esc(($row['module'] ?? '') . ' #' . ($row['record_id'] ?? '')) ?>
                                                    <?php if (! empty($row['record_title'])): ?>
                                                        <span class="text-muted"> — <?= esc($row['record_title']) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="py-2.5 px-3 text-muted">
                                                    <?= esc($row['user_name'] ?? lang('App.system_user')) ?>
                                                </td>
                                                <td class="py-2.5 pl-3 text-right text-muted whitespace-nowrap">
                                                    <?= esc($row['created_at'] ?? '') ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?= $this->include('Modules\ThemeMng\Views\dashboard\main\script') ?>
<?php endif; ?>
<?= $this->endSection() ?>
