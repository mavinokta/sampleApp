<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Category.list_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Category List View (`bibliocategory/list/index.php`)
 *
 * - Called By : `BiblioCategoryController::index()`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliocategory'`, `window.vuePage = 'list'`) -> `BiblioCategoryList.vue`
 * - HTML Mode : Renders the standalone Category filter bar, table, pagination bar, and delete modal.
 *
 * @var \CodeIgniter\View\View                         $this
 * @var list<\Modules\Biblio\Entities\BiblioCategory>  $categorys
 * @var object                                         $dataoption
 * @var object|null                                    $datalike
 * @var string                                         $pager
 * @var string                                         $viewFolder
 * @var string                                         $subViewFolder
 * @var string|null                                    $frontendEngine
 * @var string|null                                    $siteTitle
 * @var bool|null                                      $canBookAccess
 * @var bool|null                                      $canAction
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canBookAccess = (bool) ($canBookAccess ?? true);
$canAction     = (bool) ($canAction ?? true);
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $successMsg   = session()->getFlashdata('success');
    $errorMsg     = session()->getFlashdata('error');
    $limitVal     = max(1, (int) ($dataoption->categoryLimit ?? 10));
    $totalCount   = (int) ($dataoption->categoryTotal ?? 0);
    $curPage      = max(1, (int) ($dataoption->categoryStart ?? 1));
    $startIdx     = $totalCount === 0 ? 0 : (($curPage - 1) * $limitVal + 1);
    $endIdx       = min($curPage * $limitVal, $totalCount);
    $renderedPager = (string) ($pager ?? '');
    ?>
    <div class="py-4 space-y-6 text-ld" x-data="{ deleteModalOpen: false, deleteUrl: '', deleteTitle: '' }">

        <!-- Flash Toast Notifications -->
        <?php if ($successMsg): ?>
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition class="fixed top-5 right-5 z-9999 max-w-sm w-full p-4 rounded-xl border border-success/40 bg-lightsuccess dark:bg-darksuccess shadow-xl flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-success/15 text-success flex items-center justify-center shrink-0 text-sm font-bold">
                    <i class="pi pi-check-circle"></i>
                </div>
                <div class="flex-1 min-w-0 pr-2">
                    <div class="text-xs font-semibold text-ld"><?= esc(lang('Category.toast.success.title')) ?></div>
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
                    <div class="text-xs font-semibold text-ld"><?= esc(lang('Category.toast.error.title')) ?></div>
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
                    <div class="section-icon-box"><i class="pi pi-tags text-base"></i></div>
                    <span><?= esc(lang('Category.list_title')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <?php if ($canBookAccess): ?>
                            <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
                            <li class="text-muted">/</li>
                        <?php endif; ?>
                        <li class="text-ld font-medium"><?= esc(lang('Category.module_name')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="<?= esc(site_url('/bibliocategory/export'), 'attr') ?>" class="btn-outline shrink-0" title="<?= esc(lang('Book.export_csv'), 'attr') ?>">
                    <i class="pi pi-download text-xs"></i>
                    <span><?= esc(lang('Book.csv_excel')) ?></span>
                </a>
                <?php if ($canAction): ?>
                    <a href="<?= esc(site_url('/bibliocategory/add'), 'attr') ?>" class="btn shrink-0">
                        <i class="pi pi-plus text-xs"></i>
                        <span><?= esc(lang('Category.add_new')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filters Toolbar -->
        <form action="<?= esc(site_url('/bibliocategory'), 'attr') ?>" method="post" class="card p-3.5 sm:p-4">
            <?= csrf_field(); ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
                <div class="lg:col-span-5 relative">
                    <i class="pi pi-tag absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
                    <input type="text" name="name" value="<?= esc($datalike->name ?? '', 'attr') ?>" placeholder="<?= esc(lang('Category.search_name_placeholder'), 'attr') ?>" class="form-control h-10 pl-9 pr-4 text-xs" />
                </div>
                <div class="lg:col-span-5 relative">
                    <i class="pi pi-align-left absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
                    <input type="text" name="description" value="<?= esc($datalike->description ?? '', 'attr') ?>" placeholder="<?= esc(lang('Category.search_description_placeholder'), 'attr') ?>" class="form-control h-10 pl-9 pr-4 text-xs" />
                </div>
                <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
                    <button type="submit" class="btn flex-1 h-10 text-xs font-medium" title="<?= esc(lang('Category.button.search'), 'attr') ?>">
                        <i class="pi pi-search text-xs"></i>
                        <span><?= esc(lang('Category.button.search')) ?></span>
                    </button>
                    <a href="<?= esc(site_url('/bibliocategory/reset'), 'attr') ?>" class="btn-outline w-10 h-10 p-0 shrink-0" title="<?= esc(lang('Category.button.reset'), 'attr') ?>">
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
                    <form action="<?= esc(site_url('/bibliocategory'), 'attr') ?>" method="post" class="inline">
                        <?= csrf_field() ?>
                        <select name="categoryLimit" onchange="this.form.submit()" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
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

        <!-- Table Section -->
        <div class="card overflow-hidden">
            <div class="max-w-full overflow-x-auto custom-scrollbar">
                <table class="min-w-160 w-full border-collapse text-left text-sm text-muted">
                    <thead>
                        <tr class="table-header-row">
                            <th class="w-20 px-5 py-3.5"><?= esc(lang('Book.id')) ?></th>
                            <th class="w-1/3 px-5 py-3.5"><?= esc(lang('Category.category_name')) ?></th>
                            <th class="w-1/3 px-5 py-3.5"><?= esc(lang('Category.category_description')) ?></th>
                            <th class="w-36 px-5 py-3.5 text-center"><?= esc(lang('Category.book_count')) ?></th>
                            <?php if ($canAction): ?>
                                <th class="w-32 px-5 py-3.5 text-right"><?= esc(lang('Category.actions')) ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border dark:divide-darkborder">
                        <?php if (!empty($categorys) && count($categorys) > 0): ?>
                            <?php foreach ($categorys as $row): ?>
                                <?php
                                    $categoryId          = (int) $row->id;
                                    $categoryName        = (string) $row->name;
                                    $categoryDescription = (string) ($row->description ?? '');
                                    $bookCount           = (int) ($row->book_count ?? 0);
                                ?>
                                <tr class="light-dark-hoverbg transition-colors">
                                    <td class="px-5 py-3.5 font-mono text-xs text-muted">#<?= (int) $categoryId ?></td>
                                    <td class="px-5 py-3.5 font-medium text-ld">
                                        <span class="block truncate max-w-65" title="<?= esc($categoryName, 'attr') ?>"><?= esc($categoryName) ?></span>
                                    </td>
                                    <td class="px-5 py-3.5 text-muted">
                                        <div class="line-clamp-2 text-xs text-muted">
                                            <?= esc(trim((string) $categoryDescription) ?: '-') ?>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3.5 text-center">
                                        <?php if ($canBookAccess): ?>
                                            <a href="<?= esc(site_url('/bibliobook/categoryId/' . (int)$categoryId), 'attr') ?>" class="transition-colors <?= $bookCount > 0 ? 'badge-md hover:bg-primary/20' : 'badge-neutral hover:bg-border/50 dark:hover:bg-white/15' ?>" title="<?= esc(lang('Category.list_books_by_category'), 'attr') ?>">
                                                <i class="pi pi-book text-xs"></i>
                                                <span><?= esc(lang('Category.books_badge', [$bookCount])) ?></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="<?= $bookCount > 0 ? 'badge-md' : 'badge-neutral' ?>">
                                                <i class="pi pi-book text-xs"></i>
                                                <span><?= esc(lang('Category.books_badge', [$bookCount])) ?></span>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($canAction): ?>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <div class="table-actions">
                                                <a href="<?= esc(site_url('/bibliocategory/edit/' . (int)$categoryId), 'attr') ?>" class="btn-action-edit" title="<?= esc(lang('Category.edit'), 'attr') ?>">
                                                    <i class="pi pi-pencil text-xs"></i>
                                                </a>
                                                <button type="button" data-delete-url="<?= esc(site_url('/bibliocategory/delete/' . (int)$categoryId), 'attr') ?>" data-delete-title="<?= esc((string)$categoryName, 'attr') ?>" @click="deleteUrl = $el.dataset.deleteUrl; deleteTitle = $el.dataset.deleteTitle; deleteModalOpen = true" class="btn-action-delete" title="<?= esc(lang('Category.delete'), 'attr') ?>">
                                                    <i class="pi pi-trash text-xs"></i>
                                                </button>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?= $canAction ? 5 : 4 ?>" class="py-14 px-4 text-center">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                                        <div class="w-14 h-14 rounded-xl bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center mb-4">
                                            <i class="pi pi-search text-xl"></i>
                                        </div>
                                        <h3 class="text-sm font-bold text-ld mb-1"><?= esc(lang('Category.record_not_found')) ?></h3>
                                        <p class="text-xs text-muted mb-5 leading-relaxed text-center"><?= esc(lang('Category.no_records')) ?></p>
                                        <a href="<?= esc(site_url('/bibliocategory/reset'), 'attr') ?>" class="btn-outline h-9 px-4 text-xs font-medium cursor-pointer">
                                            <i class="pi pi-refresh text-xs"></i>
                                            <span><?= esc(lang('Category.button.reset')) ?></span>
                                        </a>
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
                        <form action="<?= esc(site_url('/bibliocategory'), 'attr') ?>" method="post" class="inline">
                            <?= csrf_field() ?>
                            <select name="categoryLimit" onchange="this.form.submit()" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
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

        <!-- Delete Confirmation Modal -->
        <template x-teleport="body">
            <div
                x-show="deleteModalOpen"
                @keydown.escape.window="deleteModalOpen = false"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="modal-backdrop z-9999"
                x-cloak
            >
                <div
                    @click.outside="deleteModalOpen = false"
                    x-show="deleteModalOpen"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-150"
                    x-transition:leave-start="opacity-100 scale-100"
                    x-transition:leave-end="opacity-0 scale-95"
                    class="modal-card max-w-md p-6 space-y-5"
                >
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-xl bg-lighterror dark:bg-darkerror text-error flex items-center justify-center text-xl shrink-0 border border-error/25">
                            <i class="pi pi-exclamation-triangle"></i>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-ld"><?= esc((string) lang('Category.delete_confirm_title')) ?></h3>
                            <p class="text-xs text-muted mt-1"><?= esc((string) lang('Category.confirm_delete')) ?></p>
                        </div>
                    </div>

                    <div class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld font-mono text-xs font-semibold text-ld truncate">
                        "<span x-text="deleteTitle"></span>"
                    </div>

                    <form method="post" :action="deleteUrl" class="form-actions">
                        <?= csrf_field() ?>
                        <button type="button" @click="deleteModalOpen = false" class="btn-outline w-full sm:w-auto">
                            <?= esc((string) lang('Category.delete_cancel_button')) ?>
                        </button>
                        <button type="submit" :disabled="!deleteUrl" class="btn-error w-full sm:w-auto">
                            <i class="pi pi-trash text-xs"></i>
                            <span><?= esc((string) lang('Category.delete_confirm_button')) ?></span>
                        </button>
                    </form>
                </div>
            </div>
        </template>

    </div>
<?php endif; ?>

<?= $this->endSection() ?>
