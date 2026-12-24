<?php
/**
 * Sample Module — Dashboard Tab View (`app/Modules/Sample/Views/addtabs/dashboard/index.php`).
 *
 * - Included By : `Modules\ThemeMng\Views\dashboard\main\index` (`ModuleAddTabsLibrary::getDashboardTabs()`)
 *
 * @var array<string, mixed>|null $tab
 * @var array<string, mixed>|null $dTab
 * @var array<string, mixed>|null $tabData
 * @var \CodeIgniter\View\View    $this
 */
$resolvedTab     = is_array($tab ?? null) ? $tab : (is_array($dTab ?? null) ? $dTab : []);
$resolvedData    = is_array($tabData ?? null) ? $tabData : (array) ($resolvedTab['data'] ?? []);
$totalItems      = (int) ($resolvedData['totalItems'] ?? 0);
$activeItems     = (int) ($resolvedData['activeItems'] ?? 0);
$trashedItems    = (int) ($resolvedData['trashedItems'] ?? 0);
$profileCount    = (int) ($resolvedData['profileCount'] ?? 0);
$canAccessSample = (bool) ($resolvedData['canAccessSample'] ?? false);
$recentItems     = (array) ($resolvedData['recentItems'] ?? []);
?>
<div class="space-y-6">
    <!-- Top Info & Quick Action Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-md border border-primary/20 bg-lightprimary dark:bg-darkprimary p-5">
        <div class="flex items-start gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-primary text-white">
                <i class="pi pi-sparkles text-lg"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-base font-bold text-ld"><?= esc($resolvedTab['title'] ?? lang('SampleAddTabs.dashboard_tab.title')) ?></h3>
                    <span class="inline-flex items-center gap-1 rounded-full bg-white/80 dark:bg-dark/60 px-2.5 py-0.5 text-xs font-bold text-primary">
                        <i class="pi pi-bolt text-xs"></i> <?= esc(lang('SampleAddTabs.dashboard_tab.badge')) ?>
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted">
                    <?= esc($resolvedTab['subtitle'] ?? lang('SampleAddTabs.dashboard_tab.subtitle')) ?>
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canAccessSample): ?>
                <a href="<?= esc(site_url('/sample'), 'attr') ?>" class="btn text-xs gap-1.5">
                    <i class="pi pi-list text-xs"></i> <?= esc(lang('SampleAddTabs.dashboard_tab.list_btn')) ?>
                </a>
            <?php endif; ?>
            <a href="<?= esc(site_url('/landing?theme=sample'), 'attr') ?>" target="_blank" rel="noopener noreferrer" class="btn-outline text-xs gap-1.5">
                <i class="pi pi-external-link text-xs"></i> <?= esc(lang('SampleAddTabs.dashboard_tab.preview_landing_btn')) ?>
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="card p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_total_title')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightprimary dark:bg-darkprimary text-primary">
                    <i class="pi pi-box"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-ld"><?= number_format($totalItems) ?></div>
            <p class="mt-1 text-xs text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_source_model')) ?></p>
        </div>

        <div class="card p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_active_title')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success">
                    <i class="pi pi-check-circle"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-successemphasis dark:text-success"><?= number_format($activeItems) ?></div>
            <p class="mt-1 text-xs text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_active_sub')) ?></p>
        </div>

        <div class="card p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_trash_title')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning">
                    <i class="pi pi-trash"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-ld"><?= number_format($trashedItems) ?></div>
            <p class="mt-1 text-xs text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_trash_sub')) ?></p>
        </div>

        <div class="card p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_prof_title')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsecondary dark:bg-darksecondary/30 text-secondary">
                    <i class="pi pi-users"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-ld"><?= number_format($profileCount) ?></div>
            <p class="mt-1 text-xs text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.kpi_prof_sub')) ?></p>
        </div>
    </div>

    <!-- Recent Sample Records Table -->
    <div class="card overflow-hidden">
        <div class="flex items-center justify-between border-b border-ld px-5 py-4">
            <div>
                <h4 class="text-sm font-bold text-ld"><?= esc(lang('SampleAddTabs.dashboard_tab.recent_title')) ?></h4>
                <p class="text-xs text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.recent_subtitle')) ?></p>
            </div>
            <?php if ($canAccessSample): ?>
                <a href="<?= esc(site_url('/sample'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline">
                    <?= esc(lang('SampleAddTabs.dashboard_tab.view_all_link')) ?> →
                </a>
            <?php endif; ?>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="table-header-row">
                        <th class="py-3 px-4"><?= esc(lang('SampleAddTabs.dashboard_tab.col_id')) ?></th>
                        <th class="py-3 px-4"><?= esc(lang('SampleAddTabs.dashboard_tab.col_title')) ?></th>
                        <th class="py-3 px-4"><?= esc(lang('SampleAddTabs.dashboard_tab.field_desc_label')) ?></th>
                        <th class="py-3 px-4"><?= esc(lang('SampleAddTabs.dashboard_tab.last_sql_update')) ?></th>
                        <th class="py-3 px-4"><?= esc(lang('SampleAddTabs.dashboard_tab.col_status')) ?></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
                    <?php if ($recentItems === []): ?>
                        <tr>
                            <td colspan="5" class="py-6 text-center text-muted"><?= esc(lang('SampleAddTabs.dashboard_tab.empty_records')) ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentItems as $item): ?>
                            <?php
                                $itemDesc = (string) ($item['description'] ?? '');
                                $itemUpd  = (string) ($item['updated_at'] ?? '');
                            ?>
                            <tr class="table-row">
                                <td class="py-3 px-4 font-mono text-muted">#<?= (int) ($item['id'] ?? 0) ?></td>
                                <td class="py-3 px-4 font-semibold text-ld"><?= esc((string) ($item['name'] ?? '')) ?></td>
                                <td class="py-3 px-4 text-muted max-w-md truncate"><?= esc($itemDesc !== '' ? $itemDesc : '-') ?></td>
                                <td class="py-3 px-4 font-mono text-muted"><?= esc($itemUpd !== '' ? $itemUpd : '-') ?></td>
                                <td class="py-3 px-4">
                                    <?php if ((int) ($item['is_active'] ?? 0) === 1): ?>
                                        <span class="badge-success rounded-full">
                                            <?= esc(lang('SampleAddTabs.dashboard_tab.active')) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-neutral rounded-full">
                                            <?= esc(lang('SampleAddTabs.dashboard_tab.passive')) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
