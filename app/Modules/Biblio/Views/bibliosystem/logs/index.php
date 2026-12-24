<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('BiblioSystem.logs.title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Activity Logs View (`bibliosystem/logs/index.php`)
 *
 * - Called By : `BiblioSystemController::logs()`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliosystemlogs'`, `window.vuePage = 'list'`) -> `BiblioSystemLogs.vue`
 * - HTML Mode : Renders the standalone Activity Logs filter bar, table, pagination bar, modals, and `logs/script.php`.
 *
 * @var \CodeIgniter\View\View                     $this
 * @var list<\Modules\Biblio\Entities\ActivityLog> $logs
 * @var string                                     $selectedModule
 * @var string                                     $selectedAction
 * @var string                                     $search
 * @var int                                        $page
 * @var int                                        $perPage
 * @var int                                        $total
 * @var string                                     $pager
 * @var string                                     $viewFolder
 * @var string                                     $subViewFolder
 * @var string|null                                $frontendEngine
 * @var string|null                                $siteTitle
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $successMsg    = session()->getFlashdata('success');
    $errorMsg      = session()->getFlashdata('error');
    $limitVal      = max(1, (int) ($perPage ?? 10));
    $totalCount    = (int) ($total ?? 0);
    $curPage       = max(1, (int) ($page ?? 1));
    $startIdx      = $totalCount === 0 ? 0 : (($curPage - 1) * $limitVal + 1);
    $endIdx        = min($curPage * $limitVal, $totalCount);
    $renderedPager = (string) ($pager ?? '');
    ?>
    <div class="py-4 space-y-6 text-ld" x-data="systemLogsPage()">

        <!-- Flash Toast Notifications -->
        <?php if ($successMsg): ?>
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition class="fixed top-5 right-5 z-9999 max-w-sm w-full p-4 rounded-xl border border-success/40 bg-lightsuccess dark:bg-darksuccess shadow-xl flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-success/15 text-success flex items-center justify-center shrink-0 text-sm font-bold">
                    <i class="pi pi-check-circle"></i>
                </div>
                <div class="flex-1 min-w-0 pr-2">
                    <div class="text-xs font-semibold text-ld"><?= esc(lang('Book.toast.success.title')) ?></div>
                    <div class="text-xs text-muted mt-0.5 leading-snug"><?= esc($successMsg) ?></div>
                </div>
                <button type="button" @click="show = false" class="text-muted hover:text-ld transition-colors p-1 cursor-pointer">
                    <i class="pi pi-times text-xs"></i>
                </button>
            </div>
        <?php endif; ?>

        <?php if ($errorMsg): ?>
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition class="fixed top-5 right-5 z-9999 max-w-sm w-full p-4 rounded-xl border border-error/40 bg-lighterror dark:bg-darkerror shadow-xl flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-error/15 text-error flex items-center justify-center shrink-0 text-sm font-bold">
                    <i class="pi pi-exclamation-circle"></i>
                </div>
                <div class="flex-1 min-w-0 pr-2">
                    <div class="text-xs font-semibold text-ld"><?= esc(lang('Book.toast.error.title')) ?></div>
                    <div class="text-xs text-muted mt-0.5 leading-snug"><?= esc($errorMsg) ?></div>
                </div>
                <button type="button" @click="show = false" class="text-muted hover:text-ld transition-colors p-1 cursor-pointer">
                    <i class="pi pi-times text-xs"></i>
                </button>
            </div>
        <?php endif; ?>

        <!-- Page Header & Breadcrumb (TailwindAdmin Standard) -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-history text-base"></i></div>
                    <span><?= esc(lang('BiblioSystem.logs.title')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('BiblioSystem.logs.title')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if (! empty($canAutoPurge)): ?>
                    <button type="button" @click="autoPurgeModalOpen = true" class="btn-light-warning w-full sm:w-auto">
                        <i class="pi pi-bolt text-xs"></i>
                        <span><?= esc(lang('BiblioSystem.logs.autopurge_btn')) ?></span>
                    </button>
                <?php endif; ?>
                <?php if (! empty($canTrash)): ?>
                    <a href="<?= esc(site_url('/bibliosystem/trash'), 'attr') ?>" class="btn-light-error w-full sm:w-auto">
                        <i class="pi pi-trash text-xs"></i>
                        <span><?= esc(lang('BiblioSystem.trash.title')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filters Toolbar -->
        <form action="<?= esc(site_url('/bibliosystem/logs'), 'attr') ?>" method="post" class="card p-3 sm:p-3.5">
            <?= csrf_field() ?>
            <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                <div class="flex-1 min-w-45 relative">
                    <i class="pi pi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
                    <input
                        type="text"
                        name="search"
                        value="<?= esc($search ?? '', 'attr') ?>"
                        placeholder="<?= esc(lang('BiblioSystem.logs.search_placeholder'), 'attr') ?>"
                        class="form-control h-10 pl-9 pr-3 text-xs"
                    >
                </div>

                <div class="w-full sm:w-48 shrink-0">
                    <select name="module" class="form-select h-10 px-3 text-xs font-medium cursor-pointer">
                        <option value=""><?= esc(lang('BiblioSystem.logs.all_modules')) ?></option>
                        <option value="biblio_books" <?= ($selectedModule ?? '') === 'biblio_books' ? 'selected' : '' ?>><?= esc(lang('Book.module_name')) ?></option>
                        <option value="biblio_authors" <?= ($selectedModule ?? '') === 'biblio_authors' ? 'selected' : '' ?>><?= esc(lang('Author.module_name')) ?></option>
                        <option value="biblio_categories" <?= ($selectedModule ?? '') === 'biblio_categories' ? 'selected' : '' ?>><?= esc(lang('Category.module_name')) ?></option>
                        <option value="biblio_book_images" <?= ($selectedModule ?? '') === 'biblio_book_images' ? 'selected' : '' ?>><?= esc(lang('Book.gallery_title')) ?></option>
                        <option value="biblio_singing_days" <?= ($selectedModule ?? '') === 'biblio_singing_days' ? 'selected' : '' ?>><?= esc(lang('Book.singing_days')) ?></option>
                        <option value="biblio_user_profiles" <?= ($selectedModule ?? '') === 'biblio_user_profiles' ? 'selected' : '' ?>><?= esc(lang('BiblioAddTabs.profile_tab.title')) ?></option>
                        <option value="biblio_system" <?= ($selectedModule ?? '') === 'biblio_system' ? 'selected' : '' ?>><?= esc(lang('BiblioSystem.logs.system')) ?></option>
                    </select>
                </div>

                <div class="w-full sm:w-40 shrink-0">
                    <select name="action" class="form-select h-10 px-3 text-xs font-medium cursor-pointer">
                        <option value=""><?= esc(lang('BiblioSystem.logs.all_actions')) ?></option>
                        <option value="create" <?= ($selectedAction ?? '') === 'create' ? 'selected' : '' ?>><?= esc(lang('BiblioSystem.logs.action_create')) ?></option>
                        <option value="update" <?= ($selectedAction ?? '') === 'update' ? 'selected' : '' ?>><?= esc(lang('BiblioSystem.logs.action_update')) ?></option>
                        <option value="delete" <?= ($selectedAction ?? '') === 'delete' ? 'selected' : '' ?>><?= esc(lang('BiblioSystem.logs.action_delete')) ?></option>
                        <option value="restore" <?= ($selectedAction ?? '') === 'restore' ? 'selected' : '' ?>><?= esc(lang('BiblioSystem.logs.action_restore')) ?></option>
                        <option value="purge" <?= ($selectedAction ?? '') === 'purge' ? 'selected' : '' ?>><?= esc(lang('BiblioSystem.logs.action_purge')) ?></option>
                        <option value="maintenance" <?= ($selectedAction ?? '') === 'maintenance' ? 'selected' : '' ?>><?= esc(lang('BiblioSystem.logs.action_maintenance')) ?></option>
                    </select>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="submit" class="btn h-10 flex-1 sm:flex-initial px-4 text-xs font-semibold" title="<?= esc(lang('Book.search'), 'attr') ?>">
                        <i class="pi pi-search text-xs"></i>
                        <span><?= esc(lang('Book.search')) ?></span>
                    </button>
                    <a href="<?= esc(site_url('/bibliosystem/logs/reset'), 'attr') ?>" class="btn-outline w-10 h-10 p-0 shrink-0" title="<?= esc(lang('Book.reset'), 'attr') ?>">
                        <i class="pi pi-refresh text-xs"></i>
                    </a>
                </div>
            </div>
        </form>

        <!-- Top Pagination Bar -->
        <div class="card flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 sm:px-5 py-3 text-xs text-muted">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-1.5">
                    <span class="font-medium"><?= esc(lang('Book.per_page')) ?></span>
                    <form action="<?= esc(site_url('/bibliosystem/logs'), 'attr') ?>" method="post" class="inline">
                        <?= csrf_field() ?>
                        <select name="limit" data-auto-submit="1" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
                            <?php foreach ([10, 15, 20, 50, 100] as $opt): ?>
                                <option value="<?= (int) $opt ?>" <?= $limitVal === $opt ? 'selected' : '' ?>><?= (int) $opt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
                <span><?= esc(lang('Book.total_records', [$totalCount, "{$startIdx} - {$endIdx}"])) ?></span>
            </div>
            <div><?= $renderedPager ?></div>
        </div>

        <!-- Logs Data Table (Matches BiblioSystemLogs.vue structure 100%) -->
        <div class="card overflow-hidden">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full min-w-230 border-collapse text-left text-sm text-muted">
                    <thead>
                        <tr class="table-header-row">
                            <th class="w-16 px-4 py-3.5"><?= esc(lang('Book.id')) ?></th>
                            <th class="w-1/5 px-4 py-3.5"><?= esc(lang('BiblioSystem.logs.col_user')) ?></th>
                            <th class="w-28 px-4 py-3.5"><?= esc(lang('BiblioSystem.logs.col_module')) ?></th>
                            <th class="w-28 px-4 py-3.5"><?= esc(lang('BiblioSystem.logs.col_action')) ?></th>
                            <th class="w-24 px-4 py-3.5"><?= esc(lang('BiblioSystem.logs.col_record_id')) ?></th>
                            <th class="w-1/4 px-4 py-3.5"><?= esc(lang('BiblioSystem.logs.col_details')) ?></th>
                            <th class="w-32 px-4 py-3.5"><?= esc(lang('BiblioSystem.logs.col_ip')) ?></th>
                            <th class="w-40 px-4 py-3.5"><?= esc(lang('BiblioSystem.logs.col_date')) ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border dark:divide-darkborder">
                        <?php if (!empty($logs)): ?>
                            <?php foreach ($logs as $log): ?>
                                <?php
                                    $uName            = $log->displayUsername;
                                    $parsedDetails    = $log->parsedDetails;
                                    $logModalPayload  = $log->modalPayload;
                                ?>
                                <tr class="table-row">
                                    <td class="px-4 py-3 font-mono text-xs text-muted">
                                        #<?= (int) $log->id ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="w-7 h-7 rounded-full bg-lightprimary dark:bg-darkprimary text-primary border border-primary/25 flex items-center justify-center font-bold text-xs shrink-0">
                                                <?= esc(mb_strtoupper(mb_substr($uName, 0, 1, 'UTF-8'), 'UTF-8')) ?>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="block text-xs font-semibold text-ld truncate" title="<?= esc($uName, 'attr') ?>"><?= esc($uName) ?></span>
                                                <span class="block text-xs text-muted font-mono truncate" title="<?= esc((string) ($log->email ?? ''), 'attr') ?>"><?= esc((string) ($log->email ?? '')) ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="font-semibold border <?= esc($log->moduleBadgeClass, 'attr') ?>">
                                            <?= esc($log->moduleLabel) ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="font-semibold border <?= esc($log->actionBadgeClass, 'attr') ?>">
                                            <?= esc($log->actionLabel) ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 font-mono text-xs text-muted">
                                        #<?= (int) ($log->record_id ?? 0) ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php if (!empty($parsedDetails['changes']) && is_array($parsedDetails['changes'])): ?>
                                            <button
                                                type="button"
                                                data-payload="<?= esc(json_encode($logModalPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'attr') ?>"
                                                @click="openLogModal(JSON.parse($el.dataset.payload))"
                                                class="btn-light-info"
                                            >
                                                <i class="pi pi-eye text-xs"></i>
                                                <span><?= esc(lang('BiblioSystem.logs.fields_changed', [count($parsedDetails['changes'])])) ?></span>
                                            </button>
                                        <?php elseif (!empty($parsedDetails['new']) && is_array($parsedDetails['new'])): ?>
                                            <button
                                                type="button"
                                                data-payload="<?= esc(json_encode($logModalPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'attr') ?>"
                                                @click="openLogModal(JSON.parse($el.dataset.payload))"
                                                class="btn-light-success px-2.5 py-1 text-xs font-semibold"
                                            >
                                                <i class="pi pi-plus-circle text-xs"></i>
                                                <span><?= esc(lang('BiblioSystem.logs.new_record_data')) ?></span>
                                            </button>
                                        <?php elseif (!empty($parsedDetails['name']) || !empty($parsedDetails['message'])): ?>
                                            <span class="text-xs font-medium text-ld">
                                                <?= esc((string) ($parsedDetails['name'] ?? $parsedDetails['message'])) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-xs text-muted truncate block max-w-xs">
                                                <?= esc((string) ($log->details ?: '-')) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 font-mono text-xs text-muted whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-lightgray dark:bg-darkgray text-ld">
                                            <i class="pi pi-globe text-xs text-muted"></i>
                                            <span><?= esc((string) ($log->ip_address ?: '-')) ?></span>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-muted whitespace-nowrap">
                                        <?= esc((string) ($log->created_at ?? '-')) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-muted">
                                    <div class="flex flex-col items-center gap-2">
                                        <i class="pi pi-history text-3xl text-muted"></i>
                                        <span class="text-xs font-semibold"><?= esc(lang('BiblioSystem.logs.not_found')) ?></span>
                                        <?php if (($search ?? '') !== '' || ($selectedModule ?? '') !== '' || ($selectedAction ?? '') !== ''): ?>
                                            <a href="<?= esc(site_url('/bibliosystem/logs/reset'), 'attr') ?>" class="btn-outline h-9 px-3.5 text-xs font-medium mt-1">
                                                <i class="pi pi-refresh text-xs"></i>
                                                <span><?= esc(lang('Book.reset')) ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Bottom Pagination Bar -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-t border-ld bg-lightgray/50 dark:bg-darkgray/30 px-4 sm:px-5 py-3.5 text-xs text-muted">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-1.5">
                        <span class="font-medium"><?= esc(lang('Book.per_page')) ?></span>
                        <form action="<?= esc(site_url('/bibliosystem/logs'), 'attr') ?>" method="post" class="inline">
                            <?= csrf_field() ?>
                            <select name="limit" data-auto-submit="1" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
                                <?php foreach ([10, 15, 20, 50, 100] as $opt): ?>
                                    <option value="<?= (int) $opt ?>" <?= $limitVal === $opt ? 'selected' : '' ?>><?= (int) $opt ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <span><?= esc(lang('Book.total_records', [$totalCount, "{$startIdx} - {$endIdx}"])) ?></span>
                </div>
                <div><?= $renderedPager ?></div>
            </div>
        </div>

        <!-- Log Details Modal -->
        <template x-teleport="body">
            <div x-show="detailModalOpen" x-cloak class="modal-backdrop z-9999" @click.self="detailModalOpen = false" @keydown.escape.window="detailModalOpen = false">
                <div class="modal-card max-w-2xl p-6 space-y-4 max-h-[85vh] flex flex-col">
                    <div class="flex items-center justify-between border-b border-ld pb-3">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-lg bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center">
                                <i class="pi pi-history text-sm"></i>
                            </span>
                            <div>
                                <h3 class="text-sm font-bold text-ld"><?= esc(lang('BiblioSystem.logs.detail_modal_title')) ?> (#<span x-text="selectedLog?.id"></span>)</h3>
                                <p class="text-xs text-muted">
                                    <span x-text="selectedLog?.username"></span> • <span x-text="selectedLog?.module"></span> • <span class="font-mono" x-text="selectedLog?.ipAddress || '-'"></span> • <span x-text="selectedLog?.createdAt"></span>
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="detailModalOpen = false" class="text-muted hover:text-ld cursor-pointer">
                            <i class="pi pi-times text-xs"></i>
                        </button>
                    </div>

                    <div class="overflow-y-auto custom-scrollbar flex-1 space-y-3 pr-1">
                        <!-- Field Changes Comparison Table -->
                        <template x-if="selectedLog?.details?.changes">
                            <div class="overflow-x-auto rounded-lg border border-ld">
                                <table class="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr class="table-header-row">
                                            <th class="px-3.5 py-2.5"><?= esc(lang('BiblioSystem.logs.col_field')) ?></th>
                                            <th class="px-3.5 py-2.5"><?= esc(lang('BiblioSystem.logs.col_old_val')) ?></th>
                                            <th class="px-3.5 py-2.5"><?= esc(lang('BiblioSystem.logs.col_new_val')) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border dark:divide-darkborder">
                                        <template x-for="(diff, field) in selectedLog.details.changes" :key="field">
                                            <tr>
                                                <td class="px-3.5 py-2.5 font-mono font-semibold text-ld" x-text="field"></td>
                                                <td class="px-3.5 py-2.5 font-mono text-error line-through break-all" x-text="formatDiffVal(diff.old)"></td>
                                                <td class="px-3.5 py-2.5 font-mono text-success font-semibold break-all" x-text="formatDiffVal(diff.new)"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </template>

                        <!-- Newly Created Fields Table -->
                        <template x-if="selectedLog?.details?.new">
                            <div class="overflow-x-auto rounded-lg border border-ld">
                                <table class="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr class="table-header-row">
                                            <th class="px-3.5 py-2.5"><?= esc(lang('BiblioSystem.logs.col_field')) ?></th>
                                            <th class="px-3.5 py-2.5"><?= esc(lang('BiblioSystem.logs.col_val')) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border dark:divide-darkborder">
                                        <template x-for="(val, field) in selectedLog.details.new" :key="field">
                                            <tr>
                                                <td class="px-3.5 py-2.5 font-mono font-semibold text-ld" x-text="field"></td>
                                                <td class="px-3.5 py-2.5 font-mono text-ld break-all" x-text="formatDiffVal(val)"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                    </div>

                    <div class="form-actions">
                        <button type="button" @click="detailModalOpen = false" class="btn-outline">
                            <?= esc(lang('BiblioSystem.logs.close')) ?>
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Auto-Purge (30 Days) Confirmation Modal -->
        <template x-teleport="body">
            <div x-show="autoPurgeModalOpen" x-cloak class="modal-backdrop z-9999" @click.self="autoPurgeModalOpen = false" @keydown.escape.window="autoPurgeModalOpen = false">
                <div class="modal-card max-w-md p-6 text-center space-y-5">
                    <div class="w-14 h-14 rounded-full bg-lightwarning dark:bg-darkwarning text-warning flex items-center justify-center mx-auto">
                        <i class="pi pi-bolt text-2xl"></i>
                    </div>
                    <div class="space-y-2">
                        <h3 class="text-lg font-semibold text-ld"><?= esc(lang('BiblioSystem.logs.autopurge_title')) ?></h3>
                        <p class="text-xs text-muted">
                            <?= esc(lang('BiblioSystem.logs.autopurge_desc')) ?>
                        </p>
                    </div>
                    <form method="post" action="<?= esc(site_url('/bibliosystem/autopurge'), 'attr') ?>" class="form-actions sm:justify-center">
                        <?= csrf_field() ?>
                        <button type="button" @click="autoPurgeModalOpen = false" class="btn-outline w-full sm:w-auto flex-1">
                            <?= esc(lang('Book.cancel')) ?>
                        </button>
                        <button type="submit" class="btn-md bg-warning hover:bg-warningemphasis w-full sm:w-auto flex-1">
                            <i class="pi pi-check text-xs"></i>
                            <span><?= esc(lang('BiblioSystem.logs.autopurge_confirm')) ?></span>
                        </button>
                    </form>
                </div>
            </div>
        </template>

    </div>
    <?= $this->include('Modules\Biblio\Views\bibliosystem\logs\script') ?>
<?php endif; ?>

<?= $this->endSection() ?>
