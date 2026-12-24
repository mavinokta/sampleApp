<?php
/**
 * Biblio Module — Dashboard Summary AddTab View (HTML + Alpine.js)
 * Path: app/Modules/Biblio/Views/addtabs/dashboard/index.php
 *
 * Rendered via full PSR-4 view namespace (`Modules\Biblio\Views\addtabs\dashboard\index`)
 * inside the `/dashboard` screen when the Biblio Dashboard tab is selected.
 *
 * - Included By : `Modules\Biblio` host layout / tab container
 *
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed>   $tab Tab metadata and `data` payload returned by `BiblioTabDashboardController::getData()`
 */
$tabObj          = is_array($tab ?? null) ? $tab : (is_array($dTab ?? null) ? $dTab : []);
$tabData         = (array) ($tabData ?? ($tabObj['data'] ?? []));
$booksCount      = (int) ($tabData['booksCount'] ?? 0);
$authorsCount    = (int) ($tabData['authorsCount'] ?? 0);
$categoriesCount = (int) ($tabData['categoriesCount'] ?? 0);
$trashedCount    = (int) ($tabData['trashedCount'] ?? 0);
$recentBooks     = (array) ($tabData['recentBooks'] ?? []);
$perms           = (array) ($tabData['permissions'] ?? []);
$canBookAccess   = (bool) ($perms['bookAccess'] ?? false);
$canBookView     = (bool) ($perms['bookView'] ?? false);
$canBookAction   = (bool) ($perms['bookAction'] ?? false);
$canAutAccess    = (bool) ($perms['authorAccess'] ?? false);
$canCatAccess    = (bool) ($perms['categoryAccess'] ?? false);
$canAdminAccess  = (bool) ($perms['adminAccess'] ?? false);
?>
<div class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-md border border-primary/25 bg-lightprimary dark:bg-darkprimary p-5">
        <div class="flex items-start gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-primary text-white shadow-sm">
                <i class="pi pi-book text-lg"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-base font-bold text-ld"><?= esc($tab['title'] ?? lang('BiblioAddTabs.dashboard_tab.title')) ?></h3>
                    <span class="badge-md text-xs font-bold">
                        <i class="pi pi-bolt text-xs"></i> <?= esc(lang('BiblioAddTabs.dashboard_tab.badge')) ?>
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted">
                    <?= esc($tab['subtitle'] ?? lang('BiblioAddTabs.dashboard_tab.subtitle')) ?>
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canBookAccess): ?>
                <a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="btn text-xs gap-1.5">
                    <i class="pi pi-book text-xs"></i> <?= esc(lang('BiblioAddTabs.dashboard_tab.list_btn')) ?>
                </a>
            <?php endif; ?>
            <?php if ($canBookAction): ?>
                <a href="<?= esc(site_url('/bibliobook/add'), 'attr') ?>" class="btn-outline text-xs gap-1.5">
                    <i class="pi pi-plus text-xs"></i> <?= esc(lang('BiblioAddTabs.dashboard_tab.add_btn')) ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- KPI Cards Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="card card-body p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('BiblioAddTabs.dashboard_tab.kpi_books')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightprimary dark:bg-darkprimary text-primary">
                    <i class="pi pi-book"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-ld"><?= esc(number_format($booksCount)) ?></div>
            <?php if ($canBookAccess): ?>
                <p class="mt-1 text-xs text-muted"><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="text-primary hover:underline">/bibliobook →</a></p>
            <?php endif; ?>
        </div>

        <div class="card card-body p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('BiblioAddTabs.dashboard_tab.kpi_authors')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success">
                    <i class="pi pi-user-edit"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-ld"><?= esc(number_format($authorsCount)) ?></div>
            <?php if ($canAutAccess): ?>
                <p class="mt-1 text-xs text-muted"><a href="<?= esc(site_url('/biblioauthor'), 'attr') ?>" class="text-successemphasis dark:text-success hover:underline">/biblioauthor →</a></p>
            <?php endif; ?>
        </div>

        <div class="card card-body p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('BiblioAddTabs.dashboard_tab.kpi_categories')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsecondary dark:bg-darkinfo text-secondary dark:text-info">
                    <i class="pi pi-tags"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-ld"><?= esc(number_format($categoriesCount)) ?></div>
            <?php if ($canCatAccess): ?>
                <p class="mt-1 text-xs text-muted"><a href="<?= esc(site_url('/bibliocategory'), 'attr') ?>" class="text-secondary dark:text-info hover:underline">/bibliocategory →</a></p>
            <?php endif; ?>
        </div>

        <div class="card card-body p-5">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted"><?= esc(lang('BiblioAddTabs.dashboard_tab.kpi_trash')) ?></span>
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning">
                    <i class="pi pi-trash"></i>
                </span>
            </div>
            <div class="mt-3 text-2xl font-extrabold text-ld"><?= esc(number_format($trashedCount)) ?></div>
            <?php if ($canAdminAccess): ?>
                <p class="mt-1 text-xs text-muted"><a href="<?= esc(site_url('/bibliosystem/trash'), 'attr') ?>" class="text-warningemphasis dark:text-warning hover:underline">/bibliosystem/trash →</a></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Books Table Card -->
    <div class="card overflow-hidden">
        <div class="flex items-center justify-between border-b border-ld px-5 py-4">
            <div>
                <h4 class="text-sm font-bold text-ld"><?= esc(lang('BiblioAddTabs.dashboard_tab.recent_title')) ?></h4>
                <p class="text-xs text-muted"><?= esc(lang('BiblioAddTabs.dashboard_tab.recent_subtitle')) ?></p>
            </div>
            <?php if ($canBookAccess): ?>
                <a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline">
                    <?= esc(lang('BiblioAddTabs.dashboard_tab.view_all')) ?> →
                </a>
            <?php endif; ?>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="table-header-row">
                        <th class="py-3 px-4"><?= esc(lang('BiblioAddTabs.dashboard_tab.col_id')) ?></th>
                        <th class="py-3 px-4"><?= esc(lang('BiblioAddTabs.dashboard_tab.col_title')) ?></th>
                        <th class="py-3 px-4"><?= esc(lang('BiblioAddTabs.dashboard_tab.col_isbn')) ?></th>
                        <th class="py-3 px-4"><?= esc(lang('BiblioAddTabs.dashboard_tab.col_status')) ?></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
                    <?php if (empty($recentBooks)): ?>
                        <tr>
                            <td colspan="4" class="py-6 text-center text-muted"><?= esc(lang('BiblioAddTabs.dashboard_tab.empty_records')) ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentBooks as $item): ?>
                            <tr class="table-row">
                                <td class="py-3 px-4 font-mono text-muted">#<?= (int) ($item['id'] ?? 0) ?></td>
                                <td class="py-3 px-4 font-semibold text-ld">
                                    <?php if ($canBookView): ?>
                                        <a href="<?= esc(site_url('/bibliobook/show/' . (int) ($item['id'] ?? 0)), 'attr') ?>" class="hover:text-primary hover:underline transition">
                                            <?= esc($item['name'] ?? '') ?>
                                        </a>
                                    <?php else: ?>
                                        <span><?= esc($item['name'] ?? '') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 font-mono text-muted"><?= esc($item['isbn'] ?? '-') ?></td>
                                <td class="py-3 px-4">
                                    <?php if ((int) ($item['is_active'] ?? 0) === 1): ?>
                                        <span class="inline-flex items-center gap-1 rounded-full bg-lightsuccess dark:bg-darksuccess px-2.5 py-0.5 text-xs font-semibold text-successemphasis dark:text-success">
                                            <span class="h-1.5 w-1.5 rounded-full bg-success"></span> <?= esc(lang('BiblioAddTabs.dashboard_tab.active_lbl')) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1 rounded-full bg-lightgray dark:bg-darkgray/30 px-2.5 py-0.5 text-xs font-semibold text-muted">
                                            <span class="h-1.5 w-1.5 rounded-full bg-bodytext dark:bg-darklink"></span> <?= esc(lang('BiblioAddTabs.dashboard_tab.passive_lbl')) ?>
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
