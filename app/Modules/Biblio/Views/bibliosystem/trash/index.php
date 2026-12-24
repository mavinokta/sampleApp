<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('BiblioSystem.trash.title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Recycle Bin View (`bibliosystem/trash/index.php`)
 *
 * - Called By : `BiblioSystemController::trash($module)`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliosystemtrash'`, `window.vuePage = 'list'`) -> `BiblioSystemTrash.vue`
 * - HTML Mode : Renders the standalone Recycle Bin tabs, search bar, table, pagination bar, modals, and `trash/script.php`.
 *
 * @var \CodeIgniter\View\View                                                                                                     $this
 * @var list<\Modules\Biblio\Entities\BiblioBook|\Modules\Biblio\Entities\BiblioAuthor|\Modules\Biblio\Entities\BiblioCategory> $records
 * @var list<int>                                                                                                                  $allTrashIds
 * @var string                                                                                                                     $currentModule
 * @var string                                                                                                                     $typeLabel
 * @var array{books: int, authors: int, categories: int}                                                                           $trashCounts
 * @var string                                                                                                                     $search
 * @var int                                                                                                                        $page
 * @var int                                                                                                                        $perPage
 * @var int                                                                                                                        $total
 * @var string                                                                                                                     $pager
 * @var string                                                                                                                     $viewFolder
 * @var string                                                                                                                     $subViewFolder
 * @var string|null                                                                                                                $frontendEngine
 * @var string|null                                                                                                                $siteTitle
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $successMsg    = session()->getFlashdata('success');
    $errorMsg      = session()->getFlashdata('error');
    $tCounts       = $trashCounts ?? ['books' => 0, 'authors' => 0, 'categories' => 0];
    $curMod        = $currentModule ?? 'books';
    $curSearch     = $search ?? '';
    $limitVal      = max(1, (int) ($perPage ?? 10));
    $totalCount    = (int) ($total ?? 0);
    $curPage       = max(1, (int) ($page ?? 1));
    $startIdx      = $totalCount === 0 ? 0 : (($curPage - 1) * $limitVal + 1);
    $endIdx        = min($curPage * $limitVal, $totalCount);
    $renderedPager = (string) ($pager ?? '');
    ?>
    <div
        class="py-4 space-y-6 text-ld"
        data-payload="<?= esc(json_encode($allTrashIds ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), 'attr') ?>"
        x-data="biblioTrashPage(JSON.parse($el.dataset.payload || '[]'))"
    >

        <!-- Flash Toast Notifications -->
        <?php if ($successMsg): ?>
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition class="fixed top-5 right-5 z-9999 max-w-sm w-full p-4 rounded-xl border border-success/40 bg-lightsuccess dark:bg-darksuccess shadow-xl flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-success/15 text-success flex items-center justify-center shrink-0 text-sm font-bold"><i class="pi pi-check-circle"></i></div>
                <div class="flex-1 min-w-0 pr-2">
                    <div class="text-xs font-semibold text-ld"><?= esc(lang('Book.toast.success.title')) ?></div>
                    <div class="text-xs text-muted mt-0.5 leading-snug"><?= esc($successMsg) ?></div>
                </div>
                <button type="button" @click="show = false" class="text-muted hover:text-ld transition-colors p-1 cursor-pointer"><i class="pi pi-times text-xs"></i></button>
            </div>
        <?php endif; ?>

        <?php if ($errorMsg): ?>
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition class="fixed top-5 right-5 z-9999 max-w-sm w-full p-4 rounded-xl border border-error/40 bg-lighterror dark:bg-darkerror shadow-xl flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-error/15 text-error flex items-center justify-center shrink-0 text-sm font-bold"><i class="pi pi-exclamation-circle"></i></div>
                <div class="flex-1 min-w-0 pr-2">
                    <div class="text-xs font-semibold text-ld"><?= esc(lang('Book.toast.error.title')) ?></div>
                    <div class="text-xs text-muted mt-0.5 leading-snug"><?= esc($errorMsg) ?></div>
                </div>
                <button type="button" @click="show = false" class="text-muted hover:text-ld transition-colors p-1 cursor-pointer"><i class="pi pi-times text-xs"></i></button>
            </div>
        <?php endif; ?>

        <!-- Page Header & Breadcrumb (TailwindAdmin Standard) -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box-error"><i class="pi pi-trash text-base"></i></div>
                    <span><?= esc(lang('BiblioSystem.trash.title')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('BiblioSystem.trash.title')) ?></li>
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
                <?php if (! empty($canViewLogs)): ?>
                    <a href="<?= esc(site_url('/bibliosystem/logs'), 'attr') ?>" class="btn-outline w-full sm:w-auto">
                        <i class="pi pi-history text-xs"></i>
                        <span><?= esc(lang('BiblioSystem.logs.title')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Navigation Tabs for Trash Modules -->
        <nav class="tab-bar">
            <a href="<?= esc(site_url('/bibliosystem/trash/books'), 'attr') ?>" class="tab-item <?= $curMod === 'books' ? 'tab-item-active' : '' ?>">
                <i class="pi pi-book text-xs"></i>
                <span><?= esc(lang('BiblioSystem.trash.deleted_books')) ?></span>
                <span class="badge-neutral font-mono"><?= (int) ($tCounts['books'] ?? 0) ?></span>
            </a>
            <a href="<?= esc(site_url('/bibliosystem/trash/authors'), 'attr') ?>" class="tab-item <?= $curMod === 'authors' ? 'tab-item-active' : '' ?>">
                <i class="pi pi-user-edit text-xs"></i>
                <span><?= esc(lang('BiblioSystem.trash.deleted_authors')) ?></span>
                <span class="badge-neutral font-mono"><?= (int) ($tCounts['authors'] ?? 0) ?></span>
            </a>
            <a href="<?= esc(site_url('/bibliosystem/trash/categories'), 'attr') ?>" class="tab-item <?= $curMod === 'categories' ? 'tab-item-active' : '' ?>">
                <i class="pi pi-tags text-xs"></i>
                <span><?= esc(lang('BiblioSystem.trash.deleted_categories')) ?></span>
                <span class="badge-neutral font-mono"><?= (int) ($tCounts['categories'] ?? 0) ?></span>
            </a>
        </nav>

        <!-- Search Input Card -->
        <form action="<?= esc(site_url('/bibliosystem/trash/' . $curMod), 'attr') ?>" method="post" class="card p-3.5 sm:p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <?= csrf_field() ?>
            <div class="relative flex-1 w-full max-w-lg flex items-center gap-2">
                <div class="relative flex-1">
                    <i class="pi pi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
                    <input type="text" name="search" value="<?= esc($curSearch, 'attr') ?>" placeholder="<?= esc(lang('BiblioSystem.trash.search_placeholder'), 'attr') ?>" class="form-control h-10 pl-9 pr-4 text-xs">
                </div>
                <button type="submit" class="btn h-10 px-4 text-xs font-medium shrink-0">
                    <i class="pi pi-search text-xs"></i>
                    <span><?= esc(lang('Book.search')) ?></span>
                </button>
                <?php if ($curSearch !== ''): ?>
                    <a href="<?= esc(site_url('/bibliosystem/trash/reset/' . rawurlencode((string) $curMod)), 'attr') ?>" class="btn-outline h-10 px-3.5 text-xs font-medium shrink-0" title="<?= esc(lang('BiblioSystem.trash.clear_search'), 'attr') ?>">
                        <i class="pi pi-refresh text-xs"></i>
                        <span><?= esc(lang('Book.reset')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
            <div class="text-xs text-muted font-medium"><?= esc(lang('BiblioSystem.trash.total_deleted', [(int)($tCounts['books'] ?? 0) + (int)($tCounts['authors'] ?? 0) + (int)($tCounts['categories'] ?? 0)])) ?></div>
        </form>

        <!-- Top Pagination Bar -->
        <div class="card flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 sm:px-5 py-3 text-xs text-muted">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-1.5">
                    <span class="font-medium"><?= esc(lang('Book.per_page')) ?></span>
                    <form action="<?= esc(site_url('/bibliosystem/trash/' . $curMod), 'attr') ?>" method="post" class="inline">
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

        <!-- Data Table -->
        <div class="card overflow-hidden">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full min-w-190 border-collapse text-left text-sm text-muted">
                    <thead>
                        <tr class="table-header-row">
                            <th class="w-12 px-4 py-3.5 text-center"><input type="checkbox" :checked="allIds.length > 0 && selectedIds.length === allIds.length" @change="toggleAll()" class="form-check-input cursor-pointer" /></th>
                            <th class="w-20 px-4 py-3.5"><?= esc(lang('Book.id')) ?></th>
                            <th class="w-2/5 px-4 py-3.5"><?= esc(lang('BiblioSystem.trash.col_title')) ?></th>
                            <th class="w-1/5 px-4 py-3.5"><?= esc(lang('BiblioSystem.trash.col_type')) ?></th>
                            <th class="w-40 px-4 py-3.5"><?= esc(lang('BiblioSystem.trash.col_deleted_at')) ?></th>
                            <th class="w-56 px-4 py-3.5 text-right"><?= esc(lang('Category.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border dark:divide-darkborder">
                        <?php if (!empty($records)): ?>
                            <?php foreach ($records as $r): ?>
                                <?php
                                    $recId         = (int) $r->trashId;
                                    $recTitle      = $r->trashTitle;
                                    $recAuthor     = (string) ($r->author_name ?? '');
                                    $recCategory   = (string) ($r->category_name ?? '');
                                    $recDeletedAt  = $r->deletedAtFormatted;
                                    $detailPayload = $r->trashDetailPayload;
                                ?>
                                <tr class="table-row">
                                    <td class="px-4 py-3 text-center"><input type="checkbox" :value="<?= (int) $recId ?>" x-model="selectedIds" class="form-check-input cursor-pointer" /></td>
                                    <td class="px-4 py-3 font-mono text-xs text-muted">#<?= (int) $recId ?></td>
                                    <td class="px-4 py-3 font-semibold text-ld">
                                        <button type="button" data-payload="<?= esc(json_encode($detailPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'attr') ?>" @click="openDetailModal(JSON.parse($el.dataset.payload))" class="text-left font-semibold text-ld hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('BiblioSystem.trash.click_detail'), 'attr') ?>"><?= esc($recTitle) ?></button>
                                        <?php if ($curMod === 'books' && ($recAuthor || $recCategory)): ?>
                                            <span class="block text-xs font-normal text-muted mt-0.5"><?= esc($recAuthor) ?><?= ($recAuthor && $recCategory) ? ' • ' : '' ?><?= esc($recCategory) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3"><span class="badge-error border border-error/25"><?= esc((string) ($typeLabel ?? '')) ?></span></td>
                                    <td class="px-4 py-3 text-xs text-muted whitespace-nowrap"><?= esc($recDeletedAt) ?></td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <div class="table-actions">
                                            <button type="button" data-payload="<?= esc(json_encode($detailPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'attr') ?>" @click="openDetailModal(JSON.parse($el.dataset.payload))" class="btn-action-view" title="<?= esc(lang('BiblioSystem.logs.col_details'), 'attr') ?>"><i class="pi pi-eye text-xs"></i></button>
                                            <form method="post" action="<?= esc($detailPayload['restoreUrl'], 'attr') ?>" class="inline-flex">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn-action-restore" title="<?= esc(lang('BiblioSystem.trash.restore'), 'attr') ?>"><i class="pi pi-undo text-xs"></i></button>
                                            </form>
                                            <button type="button" data-delete-url="<?= esc(site_url('/bibliosystem/purge/' . rawurlencode((string)$curMod) . '/' . $recId), 'attr') ?>" data-delete-title="<?= esc($recTitle, 'attr') ?>" @click="openDeleteModal($el)" class="btn-action-delete" title="<?= esc(lang('BiblioSystem.trash.purge'), 'attr') ?>"><i class="pi pi-trash text-xs"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-muted">
                                    <div class="flex flex-col items-center gap-2">
                                        <i class="pi pi-trash text-3xl text-muted"></i>
                                        <span class="text-xs font-semibold"><?= esc(lang('BiblioSystem.trash.empty_msg')) ?></span>
                                        <?php if ($curSearch !== ''): ?>
                                            <a href="<?= esc(site_url('/bibliosystem/trash/reset/' . rawurlencode((string) $curMod)), 'attr') ?>" class="btn-outline h-9 px-3.5 text-xs font-medium mt-1">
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
                        <form action="<?= esc(site_url('/bibliosystem/trash/' . $curMod), 'attr') ?>" method="post" class="inline">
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

        <!-- Bulk Action Bar -->
        <form x-ref="bulkTrashForm" x-show="selectedIds.length > 0" x-cloak action="<?= esc(site_url('/bibliosystem/trash/bulk/' . $curMod), 'attr') ?>" method="post" class="card border-primary/30 bg-lightprimary dark:bg-darkprimary p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <?= csrf_field() ?>
            <input type="hidden" name="bulkAction" x-ref="bulkTrashActionInput" value="restore">
            <template x-for="id in selectedIds" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <span class="text-xs font-semibold text-primary"><?= str_replace('__COUNT__', '<span x-text="selectedIds.length">0</span>', esc(lang('BiblioSystem.trash.selected_records', ['__COUNT__']))) ?></span>
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" @click="$refs.bulkTrashActionInput.value = 'restore'" class="btn-md bg-success hover:bg-successemphasis h-9 px-3.5 text-xs"><i class="pi pi-refresh text-xs"></i><span><?= esc(lang('BiblioSystem.trash.bulk_restore')) ?></span></button>
                <button type="button" @click="bulkPurgeModalOpen = true" class="btn-error h-9 px-3.5 text-xs font-medium"><i class="pi pi-trash text-xs"></i><span><?= esc(lang('BiblioSystem.trash.bulk_purge')) ?></span></button>
            </div>
        </form>

        <!-- Bulk Purge Confirmation Modal -->
        <template x-teleport="body">
            <div x-show="bulkPurgeModalOpen" x-cloak class="modal-backdrop z-9999" @click.self="bulkPurgeModalOpen = false" @keydown.escape.window="bulkPurgeModalOpen = false">
                <div class="modal-card max-w-md p-6 space-y-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-10 h-10 rounded-lg bg-lighterror dark:bg-darkerror text-error flex items-center justify-center shrink-0"><i class="pi pi-exclamation-triangle text-base"></i></div>
                        <div class="space-y-1">
                            <h3 class="text-sm font-bold text-ld"><?= esc(lang('BiblioSystem.trash.bulk_purge_confirm_title')) ?></h3>
                            <p class="text-xs text-muted leading-relaxed"><?= esc(lang('BiblioSystem.trash.bulk_purge_confirm_desc')) ?></p>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2.5 pt-2">
                        <button type="button" @click="bulkPurgeModalOpen = false" class="btn-outline h-9 px-4 text-xs font-medium"><?= esc(lang('Book.cancel')) ?></button>
                        <button type="button" @click="$refs.bulkTrashActionInput.value = 'purge'; $refs.bulkTrashForm.submit()" class="btn-error h-9 px-4 text-xs font-semibold"><?= esc(lang('BiblioSystem.trash.purge_confirm_btn')) ?></button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Deleted Record Detail Modal -->
        <template x-teleport="body">
            <div x-show="detailModalOpen && selectedItem" x-cloak class="modal-backdrop z-9998" @click.self="detailModalOpen = false" @keydown.escape.window="detailModalOpen = false">
                <div class="modal-card max-w-lg p-5 sm:p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-ld pb-3">
                        <h3 class="text-base font-bold text-ld"><?= esc(lang('BiblioSystem.trash.deleted_detail_title')) ?></h3>
                        <button type="button" @click="detailModalOpen = false" class="w-8 h-8 rounded-lg bg-lightgray dark:bg-darkgray text-muted hover:text-ld flex items-center justify-center cursor-pointer"><i class="pi pi-times text-xs"></i></button>
                    </div>

                    <template x-if="selectedItem && selectedItem.type === 'books'">
                        <div class="space-y-4">
                            <div class="flex flex-col sm:flex-row items-start gap-4">
                                <template x-if="selectedItem.image">
                                    <div class="w-24 h-32 rounded-lg overflow-hidden shrink-0 border border-ld shadow-xs bg-lightgray dark:bg-darkgray flex items-center justify-center"><img :src="selectedItem.image" :alt="selectedItem.title" loading="lazy" decoding="async" class="w-full h-full object-cover" /></div>
                                </template>
                                <template x-if="!selectedItem.image">
                                    <div class="w-24 h-32 rounded-lg overflow-hidden shrink-0 border border-ld bg-lightgray dark:bg-darkgray flex items-center justify-center text-3xl">📚</div>
                                </template>
                                <div class="space-y-1.5 flex-1 min-w-0">
                                    <h4 class="font-bold text-base text-ld leading-snug" x-text="selectedItem.title"></h4>
                                    <p x-show="selectedItem.author" class="text-xs text-primary font-medium">✍️ <span x-text="selectedItem.author"></span></p>
                                    <p x-show="selectedItem.category" class="text-xs text-muted">📂 <span x-text="selectedItem.category"></span></p>
                                    <span class="badge-error mt-2"><?= esc(lang('BiblioSystem.logs.col_module')) ?>: <span x-text="selectedItem.typeLabel"></span></span>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-3 border-t border-ld text-xs">
                                <div x-show="selectedItem.isbn" class="bg-lightgray dark:bg-darkgray/60 p-2.5 rounded-lg border border-ld"><span class="text-muted block font-medium mb-0.5"><?= esc(lang('Book.book_isbn')) ?></span><span class="font-mono font-semibold text-ld" x-text="selectedItem.isbn"></span></div>
                                <div x-show="selectedItem.publishDate" class="bg-lightgray dark:bg-darkgray/60 p-2.5 rounded-lg border border-ld"><span class="text-muted block font-medium mb-0.5"><?= esc(lang('Book.book_publish_date')) ?></span><span class="font-semibold text-ld" x-text="selectedItem.publishDate"></span></div>
                                <div x-show="selectedItem.editor" class="bg-lightgray dark:bg-darkgray/60 p-2.5 rounded-lg border border-ld"><span class="text-muted block font-medium mb-0.5"><?= esc(lang('Book.book_editor')) ?></span><span class="font-semibold text-ld" x-text="selectedItem.editor"></span></div>
                                <div class="bg-lighterror dark:bg-darkerror p-2.5 rounded-lg border border-error/25"><span class="text-error block font-medium mb-0.5"><?= esc(lang('BiblioSystem.trash.col_deleted_at')) ?></span><span class="font-mono font-semibold text-erroremphasis dark:text-error" x-text="selectedItem.deleted_at"></span></div>
                            </div>

                            <div x-show="selectedItem.description" class="pt-3 border-t border-ld">
                                <span class="text-muted block text-xs font-medium mb-1"><?= esc(lang('Book.book_description')) ?></span>
                                <p class="text-xs text-ld leading-relaxed bg-lightgray dark:bg-darkgray/40 p-3 rounded-lg border border-ld max-h-40 overflow-y-auto custom-scrollbar" x-text="selectedItem.description"></p>
                            </div>
                        </div>
                    </template>

                    <template x-if="selectedItem && selectedItem.type !== 'books'">
                        <div class="space-y-3">
                            <h4 class="font-bold text-base text-ld" x-text="selectedItem.title"></h4>
                            <div x-show="selectedItem.description" class="text-xs text-ld leading-relaxed bg-lightgray dark:bg-darkgray/40 p-3 rounded-lg border border-ld" x-text="selectedItem.description"></div>
                            <div class="bg-lighterror dark:bg-darkerror p-2.5 rounded-lg border border-error/25 text-xs">
                                <span class="text-error block font-medium mb-0.5"><?= esc(lang('BiblioSystem.trash.col_deleted_at')) ?></span>
                                <span class="font-mono font-semibold text-erroremphasis dark:text-error" x-text="selectedItem.deleted_at"></span>
                            </div>
                        </div>
                    </template>

                    <div class="form-actions">
                        <button type="button" @click="detailModalOpen = false" class="btn-outline"><?= esc(lang('BiblioSystem.logs.close')) ?></button>
                        <form method="post" :action="selectedItem ? selectedItem.restoreUrl : ''" class="flex">
                            <?= csrf_field() ?>
                            <button type="submit" :disabled="!selectedItem" class="btn-md bg-success hover:bg-successemphasis w-full disabled:opacity-60"><i class="pi pi-undo text-xs"></i><span><?= esc(lang('BiblioSystem.trash.restore')) ?></span></button>
                        </form>
                    </div>
                </div>
            </div>
        </template>

        <!-- Single Permanent Purge Confirmation Modal -->
        <template x-teleport="body">
            <div x-show="deleteModalOpen" x-transition class="modal-backdrop z-9999" x-cloak @keydown.escape.window="deleteModalOpen = false">
                <div @click.outside="deleteModalOpen = false" x-show="deleteModalOpen" x-transition class="modal-card max-w-md p-6 space-y-5">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-xl bg-lighterror dark:bg-darkerror text-error flex items-center justify-center text-xl shrink-0 border border-error/25"><i class="pi pi-exclamation-triangle"></i></div>
                        <div>
                            <h3 class="text-base font-bold text-ld"><?= esc((string) lang('BiblioSystem.trash.purge_confirm_title')) ?></h3>
                            <p class="text-xs text-muted mt-1"><?= esc((string) lang('BiblioSystem.trash.purge_confirm_desc')) ?></p>
                        </div>
                    </div>
                    <div class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld font-mono text-xs font-semibold text-ld truncate">"<span x-text="deleteTitle"></span>"</div>
                    <form method="post" :action="deleteUrl" class="form-actions">
                        <?= csrf_field() ?>
                        <button type="button" @click="deleteModalOpen = false" class="btn-outline w-full sm:w-auto"><?= esc((string) lang('Book.cancel')) ?></button>
                        <button type="submit" :disabled="!deleteUrl" class="btn-error w-full sm:w-auto"><i class="pi pi-trash text-xs"></i><span><?= esc((string) lang('BiblioSystem.trash.purge_confirm_btn')) ?></span></button>
                    </form>
                </div>
            </div>
        </template>

        <!-- Auto-Purge (30 Days) Confirmation Modal -->
        <template x-teleport="body">
            <div x-show="autoPurgeModalOpen" x-cloak class="modal-backdrop z-9999" @click.self="autoPurgeModalOpen = false" @keydown.escape.window="autoPurgeModalOpen = false">
                <div class="modal-card max-w-md p-6 text-center space-y-5">
                    <div class="w-14 h-14 rounded-full bg-lightwarning dark:bg-darkwarning text-warning flex items-center justify-center mx-auto"><i class="pi pi-bolt text-2xl"></i></div>
                    <div class="space-y-2">
                        <h3 class="text-lg font-semibold text-ld"><?= esc(lang('BiblioSystem.logs.autopurge_title')) ?></h3>
                        <p class="text-xs text-muted"><?= esc(lang('BiblioSystem.logs.autopurge_desc')) ?></p>
                    </div>
                    <form method="post" action="<?= esc(site_url('/bibliosystem/autopurge'), 'attr') ?>" class="form-actions sm:justify-center">
                        <?= csrf_field() ?>
                        <button type="button" @click="autoPurgeModalOpen = false" class="btn-outline w-full sm:w-auto flex-1"><?= esc(lang('Book.cancel')) ?></button>
                        <button type="submit" class="btn-md bg-warning hover:bg-warningemphasis w-full sm:w-auto flex-1"><i class="pi pi-check text-xs"></i><span><?= esc(lang('BiblioSystem.logs.autopurge_confirm')) ?></span></button>
                    </form>
                </div>
            </div>
        </template>

    </div>
    <?= $this->include('Modules\Biblio\Views\bibliosystem\trash\script') ?>
<?php endif; ?>

<?= $this->endSection() ?>
