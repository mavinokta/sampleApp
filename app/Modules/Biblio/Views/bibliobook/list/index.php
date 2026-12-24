<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Book.list_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Book List View (`bibliobook/list/index.php`)
 *
 * - Called By : `BiblioBookController::index()`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliobook'`, `window.vuePage = 'list'`) -> `BiblioBookList.vue`
 * - HTML Mode : Renders the standalone Book filter bar, table, pagination bar, bulk action bar, modals, and `list/script.php`.
 *
 * @var \CodeIgniter\View\View                        $this
 * @var list<\Modules\Biblio\Entities\BiblioBook>     $books
 * @var list<\Modules\Biblio\Entities\BiblioAuthor>   $author
 * @var list<\Modules\Biblio\Entities\BiblioCategory> $category
 * @var object|null                                   $dataoption
 * @var object|null                                   $datalike
 * @var object|null                                   $datawhere
 * @var string|null                                   $pager
 * @var string                                        $viewFolder
 * @var string                                        $subViewFolder
 * @var string|null                                   $frontendEngine
 * @var string|null                                   $siteTitle
 * @var bool|null                                     $canView
 * @var bool|null                                     $canAction
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canView       = (bool) ($canView ?? false);
$canAction     = isset($canAction) ? (bool) $canAction : (! function_exists('auth') || ! auth()->loggedIn() ? true : (bool) (auth()->user()?->can('book.action') ?? false));
?>
<?php if ($currentEngine === 'vue'): ?>
  <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
  <?php
  $limitVal      = max(1, (int) ($dataoption->bookLimit ?? 10));
  $totalCount    = (int) ($dataoption->bookTotal ?? 0);
  $curPage       = max(1, (int) ($dataoption->bookStart ?? 1));
  $startIdx      = $totalCount === 0 ? 0 : (($curPage - 1) * $limitVal + 1);
  $endIdx        = min($curPage * $limitVal, $totalCount);
  $renderedPager = (string) ($pager ?? '');
  ?>
  <div class="py-4 space-y-6 text-ld" x-data="bookListPage()">

    <!-- Unified Flash & AJAX Toast Notification -->
    <template x-teleport="body">
      <div x-show="toastMessage !== ''" x-transition x-cloak class="fixed top-5 right-5 z-9999 max-w-sm w-full p-4 rounded-xl border shadow-xl flex items-start gap-3" :class="toastType === 'error' ? 'border-error/40 bg-lighterror dark:bg-darkerror' : 'border-success/40 bg-lightsuccess dark:bg-darksuccess'">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 text-sm font-bold" :class="toastType === 'error' ? 'bg-error/15 text-error' : 'bg-success/15 text-success'">
          <i class="pi" :class="toastType === 'error' ? 'pi-exclamation-circle' : 'pi-check-circle'"></i>
        </div>
        <div class="flex-1 min-w-0 pr-2">
          <div class="text-xs font-semibold text-ld">
            <span x-show="toastType === 'error'"><?= esc(lang('Book.toast.error.title')) ?></span>
            <span x-show="toastType !== 'error'"><?= esc(lang('Book.toast.success.title')) ?></span>
          </div>
          <div class="text-xs text-muted mt-0.5 leading-snug" x-text="toastMessage"></div>
        </div>
        <button type="button" @click="toastMessage = ''" class="text-muted hover:text-ld transition-colors p-1 cursor-pointer"><i class="pi pi-times text-xs"></i></button>
      </div>
    </template>

    <!-- Page Header & Breadcrumb (TailwindAdmin Standard) -->
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <div class="section-icon-box"><i class="pi pi-book text-base"></i></div>
          <span><?= esc(lang('Book.list_title')) ?></span>
        </h1>
        <nav class="mt-1">
          <ol class="breadcrumb">
            <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
            <li class="text-muted">/</li>
            <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
            <li class="text-muted">/</li>
            <li class="text-ld font-medium"><?= esc(lang('Book.title')) ?></li>
          </ol>
        </nav>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a href="<?= esc(site_url('/bibliobook/export'), 'attr') ?>" class="btn-outline shrink-0" title="<?= esc(lang('Book.export_csv'), 'attr') ?>">
          <i class="pi pi-download text-xs"></i>
          <span><?= esc(lang('Book.csv_excel')) ?></span>
        </a>
        <?php if ($canAction): ?>
          <a href="<?= esc(site_url('/bibliobook/add'), 'attr') ?>" class="btn shrink-0">
            <i class="pi pi-plus text-xs"></i>
            <span><?= esc(lang('Book.add_new')) ?></span>
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Filters Toolbar -->
    <form action="<?= esc(site_url('/bibliobook'), 'attr') ?>" method="post" class="card p-3.5 sm:p-4">
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
        <div class="lg:col-span-2 relative">
          <i class="pi pi-book absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
          <input type="text" name="name" value="<?= esc($datalike->name ?? '', 'attr') ?>" placeholder="<?= esc(lang('Book.search_book_name'), 'attr') ?>" class="form-control h-10 pl-9 pr-4 text-xs">
        </div>
        <div class="lg:col-span-2 relative">
          <i class="pi pi-hashtag absolute left-3.5 top-1/2 -translate-y-1/2 text-muted text-xs pointer-events-none"></i>
          <input type="text" name="isbn" value="<?= esc($datalike->isbn ?? '', 'attr') ?>" placeholder="<?= esc(lang('Book.search_isbn'), 'attr') ?>" class="form-control h-10 pl-9 pr-4 text-xs">
        </div>
        <div class="lg:col-span-2 relative">
          <select name="category_id" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option value="" class="text-ld dark:bg-dark"><?= esc(lang('Book.all_categories')) ?></option>
            <?php foreach (($category ?? []) as $cat): ?>
              <?php
              $catId   = (int) $cat->id;
              $catName = (string) $cat->name;
              ?>
              <option value="<?= (int) $catId ?>" <?= (isset($datawhere->category_id) && $datawhere->category_id == $catId) ? 'selected' : '' ?> class="text-ld dark:bg-dark"><?= esc($catName) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
        </div>
        <div class="lg:col-span-2 relative">
          <select name="author_id" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option value="" class="text-ld dark:bg-dark"><?= esc(lang('Book.all_authors')) ?></option>
            <?php foreach (($author ?? []) as $aut): ?>
              <?php
              $autId   = (int) $aut->id;
              $autName = (string) $aut->name;
              ?>
              <option value="<?= (int) $autId ?>" <?= (isset($datawhere->author_id) && $datawhere->author_id == $autId) ? 'selected' : '' ?> class="text-ld dark:bg-dark"><?= esc($autName) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
        </div>
        <div class="lg:col-span-2 relative">
          <select name="is_active" class="form-select h-10 px-3 pr-8 text-xs cursor-pointer">
            <option value="" class="text-ld dark:bg-dark"><?= esc(lang('Book.all_statuses')) ?></option>
            <option value="1" <?= (isset($datawhere->is_active) && (string) $datawhere->is_active === '1') ? 'selected' : '' ?> class="text-ld dark:bg-dark"><?= esc(lang('Book.field.active')) ?></option>
            <option value="0" <?= (isset($datawhere->is_active) && (string) $datawhere->is_active === '0') ? 'selected' : '' ?> class="text-ld dark:bg-dark"><?= esc(lang('Book.field.inactive')) ?></option>
          </select>
          <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
        </div>
        <div class="lg:col-span-2 flex items-center gap-2">
          <button type="submit" class="btn flex-1 h-10 text-xs font-medium" title="<?= esc(lang('Book.search'), 'attr') ?>">
            <i class="pi pi-search text-xs"></i>
            <span><?= esc(lang('Book.search')) ?></span>
          </button>
          <a href="<?= esc(site_url('/bibliobook/reset'), 'attr') ?>" class="btn-outline w-10 h-10 p-0 shrink-0" title="<?= esc(lang('Book.reset'), 'attr') ?>">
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
          <form action="<?= esc(site_url('/bibliobook'), 'attr') ?>" method="post" class="inline">
            <?= csrf_field() ?>
            <select name="bookLimit" data-auto-submit="1" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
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

    <!-- Books Data Table -->
    <div class="card overflow-hidden">
      <div class="max-w-full overflow-x-auto custom-scrollbar">
        <table class="min-w-230 w-full border-collapse text-left text-sm text-muted">
          <thead>
            <tr class="table-header-row">
              <?php if ($canAction): ?>
                <th class="w-12 px-4 py-3.5 text-center"><input type="checkbox" :checked="allIds.length > 0 && selectedIds.length === allIds.length" @change="toggleAll()" class="form-check-input cursor-pointer" /></th>
              <?php endif; ?>
              <th class="w-16 px-4 py-3.5"><?= esc(lang('Book.id')) ?></th>
              <th class="w-20 px-4 py-3.5"><?= esc(lang('Book.book_image')) ?></th>
              <th class="px-4 py-3.5"><?= esc(lang('Book.book_name')) ?></th>
              <th class="px-4 py-3.5"><?= esc(lang('Book.book_author_id')) ?></th>
              <th class="px-4 py-3.5"><?= esc(lang('Book.book_category_id')) ?></th>
              <th class="px-4 py-3.5"><?= esc(lang('Book.book_isbn')) ?></th>
              <th class="px-4 py-3.5 text-center"><?= esc(lang('Book.is_active_label')) ?></th>
              <th class="px-4 py-3.5 text-right"><?= esc(lang('Book.actions')) ?></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder">
            <?php if (isset($books) && count($books) > 0) : ?>
              <?php foreach ($books as $book) : ?>
                <?php
                $bIsInitActive = ((int) ($book->is_active ?? 1) === 1);
                $bRowImgUrl    = (string) ($book->thumbUrl ?? '');
                ?>
                <tr class="table-row">
                  <?php if ($canAction): ?>
                    <td class="px-4 py-3 text-center"><input type="checkbox" :value="<?= (int) $book->id ?>" x-model="selectedIds" class="form-check-input cursor-pointer" /></td>
                  <?php endif; ?>
                  <td class="px-4 py-3 font-mono text-xs text-muted">#<?= (int) $book->id ?></td>
                  <td class="px-4 py-3">
                    <?php if ($canView): ?>
                      <?php if ($bRowImgUrl !== ''): ?>
                        <div class="relative group/cover inline-block" @click="openQuickView(<?= (int) $book->id ?>)">
                          <img src="<?= esc($bRowImgUrl, 'attr') ?>" alt="<?= esc((string) ($book->name ?? lang('Book.book_image')), 'attr') ?>" loading="lazy" decoding="async" class="w-11 h-15 object-cover rounded-lg shadow-xs border border-ld transition-transform duration-200 group-hover/cover:scale-110 relative cursor-pointer" data-hide-on-error="1">
                        </div>
                      <?php else: ?>
                        <div @click="openQuickView(<?= (int) $book->id ?>)" class="w-11 h-15 bg-lightgray dark:bg-darkgray border border-dashed border-ld rounded-lg flex items-center justify-center text-muted cursor-pointer"><i class="pi pi-book text-base"></i></div>
                      <?php endif; ?>
                    <?php else: ?>
                      <?php if ($bRowImgUrl !== ''): ?>
                        <div class="relative inline-block">
                          <img src="<?= esc($bRowImgUrl, 'attr') ?>" alt="<?= esc((string) ($book->name ?? lang('Book.book_image')), 'attr') ?>" loading="lazy" decoding="async" class="w-11 h-15 object-cover rounded-lg shadow-xs border border-ld" data-hide-on-error="1">
                        </div>
                      <?php else: ?>
                        <div class="w-11 h-15 bg-lightgray dark:bg-darkgray border border-dashed border-ld rounded-lg flex items-center justify-center text-muted"><i class="pi pi-book text-base"></i></div>
                      <?php endif; ?>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3 font-medium text-ld">
                    <?php if ($canView): ?>
                      <button type="button" @click="openQuickView(<?= (int) $book->id ?>)" class="block truncate max-w-xs font-medium text-sm text-left text-ld hover:text-primary transition-colors cursor-pointer" title="<?= esc($book->name, 'attr') ?>"><?= esc($book->name) ?></button>
                    <?php else: ?>
                      <span class="block truncate max-w-xs font-medium text-sm text-left text-ld" title="<?= esc($book->name, 'attr') ?>"><?= esc($book->name) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3">
                    <?php if (! empty($book->author_id)): ?>
                      <a href="<?= esc(site_url('/bibliobook/authorId/' . (int) $book->author_id), 'attr') ?>" class="inline-flex items-center gap-2.5 group/author cursor-pointer" title="<?= esc(lang('Book.filter_by_author_title'), 'attr') ?>">
                        <span class="w-7 h-7 rounded-full bg-lightprimary dark:bg-darkprimary text-primary font-semibold text-xs flex items-center justify-center shrink-0 group-hover/author:bg-primary group-hover/author:text-white transition-colors"><?= esc(mb_substr((string) ($book->author_name ?: lang('Book.book_author_id')), 0, 1, 'UTF-8')) ?></span>
                        <span class="font-medium text-xs text-ld group-hover/author:text-primary truncate max-w-45 transition-colors"><?= esc($book->author_name ?? '-') ?></span>
                      </a>
                    <?php else: ?>
                      <div class="flex items-center gap-2.5">
                        <span class="w-7 h-7 rounded-full bg-lightprimary dark:bg-darkprimary text-primary font-semibold text-xs flex items-center justify-center shrink-0"><?= esc(mb_substr((string) ($book->author_name ?: lang('Book.book_author_id')), 0, 1, 'UTF-8')) ?></span>
                        <span class="font-medium text-xs text-ld truncate max-w-45" title="<?= esc($book->author_name ?? '-', 'attr') ?>"><?= esc($book->author_name ?? '-') ?></span>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3">
                    <?php if (! empty($book->category_id)): ?>
                      <a href="<?= esc(site_url('/bibliobook/categoryId/' . (int) $book->category_id), 'attr') ?>" class="badge-md hover:bg-primary hover:text-white transition-colors cursor-pointer" title="<?= esc(lang('Book.filter_by_category_title'), 'attr') ?>">
                        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                        <span class="truncate max-w-32.5"><?= esc($book->category_name ?? '-') ?></span>
                      </a>
                    <?php else: ?>
                      <span class="badge-md" title="<?= esc($book->category_name ?? '-', 'attr') ?>">
                        <span class="w-1.5 h-1.5 rounded-full bg-primary"></span>
                        <span class="truncate max-w-32.5"><?= esc($book->category_name ?? '-') ?></span>
                      </span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3">
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-lightgray dark:bg-white/5 font-mono text-xs text-ld">
                      <i class="pi pi-barcode text-xs text-muted"></i>
                      <span><?= esc($book->isbn ?? '-') ?></span>
                    </div>
                  </td>
                  <td class="px-4 py-3 text-center">
                    <?php if ($canAction): ?>
                      <button type="button" @click="toggleStatus(<?= (int) $book->id ?>)" :disabled="Boolean(busyStates[<?= (int) $book->id ?>])" class="inline-flex items-center gap-1.5 cursor-pointer transition disabled:opacity-60 disabled:cursor-wait" title="<?= esc($bIsInitActive ? lang('Book.click_to_deactivate') : lang('Book.click_to_activate'), 'attr') ?>">
                        <span :class="activeStates[<?= (int) $book->id ?>] ? 'badge-success hover:bg-success/20' : 'badge-neutral hover:bg-border/60 dark:hover:bg-white/15'" class="transition <?= $bIsInitActive ? 'badge-success' : 'badge-neutral' ?>">
                          <span :class="activeStates[<?= (int) $book->id ?>] ? 'bg-success' : 'bg-bodytext'" class="w-1.5 h-1.5 rounded-full <?= $bIsInitActive ? 'bg-success' : 'bg-bodytext' ?>"></span>
                          <span x-show="activeStates[<?= (int) $book->id ?>]" <?= $bIsInitActive ? '' : 'x-cloak' ?>><?= esc(lang('Book.field.active')) ?></span>
                          <span x-show="!activeStates[<?= (int) $book->id ?>]" <?= $bIsInitActive ? 'x-cloak' : '' ?>><?= esc(lang('Book.field.inactive')) ?></span>
                        </span>
                      </button>
                    <?php else: ?>
                      <span class="<?= $bIsInitActive ? 'badge-success' : 'badge-neutral' ?>">
                        <span class="w-1.5 h-1.5 rounded-full <?= $bIsInitActive ? 'bg-success' : 'bg-bodytext' ?>"></span>
                        <span><?= esc($bIsInitActive ? lang('Book.field.active') : lang('Book.field.inactive')) ?></span>
                      </span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">
                    <div class="table-actions">
                      <?php if ($canView): ?>
                        <a href="<?= esc(site_url('/bibliobook/show/' . (int) $book->id), 'attr') ?>" class="btn-action-view" title="<?= esc(lang('Book.view'), 'attr') ?>"><i class="pi pi-eye text-xs"></i></a>
                      <?php endif; ?>
                      <?php if ($canAction): ?>
                        <a href="<?= esc(site_url('/bibliobook/edit/' . (int) $book->id), 'attr') ?>" class="btn-action-edit" title="<?= esc(lang('Book.edit'), 'attr') ?>"><i class="pi pi-pencil text-xs"></i></a>
                        <button type="button" data-delete-url="<?= esc(site_url('/bibliobook/delete/' . (int) $book->id), 'attr') ?>" data-delete-title="<?= esc((string) ($book->name ?? ''), 'attr') ?>" @click="openDeleteModal($el)" class="btn-action-delete" title="<?= esc(lang('Book.delete'), 'attr') ?>"><i class="pi pi-trash text-xs"></i></button>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else : ?>
              <tr>
                <td colspan="<?= $canAction ? 9 : 8 ?>" class="py-14 px-4 text-center">
                  <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                    <div class="w-14 h-14 rounded-xl bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center mb-4"><i class="pi pi-search text-xl"></i></div>
                    <h3 class="text-sm font-bold text-ld mb-1"><?= esc(lang('Book.record_not_found')) ?></h3>
                    <p class="text-xs text-muted mb-5 leading-relaxed text-center"><?= esc(lang('Book.no_records')) ?></p>
                    <a href="<?= esc(site_url('/bibliobook/reset'), 'attr') ?>" class="btn-outline h-9 px-4 text-xs font-medium">
                      <i class="pi pi-refresh text-xs"></i>
                      <span><?= esc(lang('Book.reset')) ?></span>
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
            <form action="<?= esc(site_url('/bibliobook'), 'attr') ?>" method="post" class="inline">
              <?= csrf_field() ?>
              <select name="bookLimit" data-auto-submit="1" class="form-select h-8 w-auto px-2.5 py-1 text-xs font-semibold cursor-pointer">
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

    <?php if ($canAction): ?>
      <!-- Bulk Action Bar -->
      <form x-ref="bulkActionForm" x-show="selectedIds.length > 0" x-cloak action="<?= esc(site_url('/bibliobook/updateall'), 'attr') ?>" method="post" class="card border-primary/30 bg-lightprimary dark:bg-darkprimary p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="bulk_delete" x-ref="bulkDeleteInput" value="0">
        <template x-for="id in selectedIds" :key="id"><input type="hidden" name="book_select[]" :value="id"></template>
        <span class="text-xs font-semibold text-primary">
          <?= str_replace('__COUNT__', '<span x-text="selectedIds.length">0</span>', esc(lang('Book.selected_books', ['__COUNT__']))) ?>
        </span>
        <div class="flex flex-wrap items-center gap-2">
          <select name="is_active_select" class="form-select h-9 w-auto px-3 py-1 text-xs">
            <option value=""><?= esc(lang('Book.bulk_select_status')) ?></option>
            <option value="1"><?= esc(lang('Book.bulk_make_active')) ?></option>
            <option value="0"><?= esc(lang('Book.bulk_make_passive')) ?></option>
          </select>
          <select name="category_id" class="form-select h-9 w-auto px-3 py-1 text-xs">
            <option value=""><?= esc(lang('Book.bulk_select_category')) ?></option>
            <?php foreach (($category ?? []) as $cat): ?>
              <?php
              $catId   = (int) $cat->id;
              $catName = (string) $cat->name;
              ?>
              <option value="<?= (int) $catId ?>"><?= esc($catName) ?></option>
            <?php endforeach; ?>
          </select>
          <select name="author_id" class="form-select h-9 w-auto px-3 py-1 text-xs">
            <option value=""><?= esc(lang('Book.bulk_select_author')) ?></option>
            <?php foreach (($author ?? []) as $aut): ?>
              <?php
              $autId   = (int) $aut->id;
              $autName = (string) $aut->name;
              ?>
              <option value="<?= (int) $autId ?>"><?= esc($autName) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" @click="$refs.bulkDeleteInput.value = '0'" class="btn-md bg-success hover:bg-successemphasis h-9 px-3.5 text-xs">
            <i class="pi pi-check text-xs"></i>
            <span><?= esc(lang('Book.bulk_update')) ?></span>
          </button>
          <button type="button" @click="bulkDeleteModalOpen = true" class="btn-error h-9 px-3.5 text-xs font-medium">
            <i class="pi pi-trash text-xs"></i>
            <span><?= esc(lang('Book.bulk_delete')) ?></span>
          </button>
        </div>
      </form>

      <!-- Bulk Delete Confirmation Modal -->
      <template x-teleport="body">
        <div x-show="bulkDeleteModalOpen" @keydown.escape.window="bulkDeleteModalOpen = false" x-transition class="modal-backdrop z-9999" x-cloak>
          <div @click.outside="bulkDeleteModalOpen = false" class="modal-card max-w-md p-6 space-y-5">
            <div class="flex items-start gap-4">
              <div class="w-12 h-12 rounded-xl bg-lighterror dark:bg-darkerror text-error flex items-center justify-center text-xl shrink-0 border border-error/25"><i class="pi pi-exclamation-triangle"></i></div>
              <div>
                <h3 class="text-base font-bold text-ld"><?= esc(lang('Book.delete_confirm_title')) ?></h3>
                <p class="text-xs text-muted mt-1"><?= esc(lang('Book.bulk_delete_confirm')) ?></p>
              </div>
            </div>
            <div class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld font-mono text-xs font-semibold text-ld">
              <?= str_replace('__COUNT__', '<span x-text="selectedIds.length">0</span>', esc(lang('Book.selected_books', ['__COUNT__']))) ?>
            </div>
            <div class="form-actions">
              <button type="button" @click="bulkDeleteModalOpen = false" class="btn-outline w-full sm:w-auto"><?= esc(lang('Book.delete_cancel_button')) ?></button>
              <button type="button" @click="$refs.bulkDeleteInput.value = '1'; $refs.bulkActionForm.submit()" class="btn-error w-full sm:w-auto"><i class="pi pi-trash text-xs"></i><span><?= esc(lang('Book.delete_confirm_button')) ?></span></button>
            </div>
          </div>
        </div>
      </template>

      <!-- Single Delete Confirmation Modal -->
      <template x-teleport="body">
        <div x-show="deleteModalOpen" @keydown.escape.window="deleteModalOpen = false" x-transition class="modal-backdrop z-9999" x-cloak>
          <div @click.outside="deleteModalOpen = false" class="modal-card max-w-md p-6 space-y-5">
            <div class="flex items-start gap-4">
              <div class="w-12 h-12 rounded-xl bg-lighterror dark:bg-darkerror text-error flex items-center justify-center text-xl shrink-0 border border-error/25"><i class="pi pi-exclamation-triangle"></i></div>
            <div>
              <h3 class="text-base font-bold text-ld"><?= esc((string) lang('Book.delete_confirm_title')) ?></h3>
              <p class="text-xs text-muted mt-1"><?= esc((string) lang('Book.confirm_delete')) ?></p>
            </div>
          </div>
          <div class="p-3 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld font-mono text-xs font-semibold text-ld truncate">"<span x-text="deleteTitle"></span>"</div>
          <form method="post" :action="deleteUrl" class="form-actions">
            <?= csrf_field() ?>
            <button type="button" @click="deleteModalOpen = false" class="btn-outline w-full sm:w-auto"><?= esc((string) lang('Book.delete_cancel_button')) ?></button>
            <button type="submit" :disabled="!deleteUrl" class="btn-error w-full sm:w-auto"><i class="pi pi-trash text-xs"></i><span><?= esc((string) lang('Book.delete_confirm_button')) ?></span></button>
          </form>
        </div>
      </div>
    </template>
  <?php endif; ?>

    <!-- Quick-View Modal -->
    <template x-teleport="body">
      <div x-show="quickViewOpen" @keydown.escape.window="if (!lightboxImage) quickViewOpen = false" x-transition class="modal-backdrop z-9998" x-cloak>
        <div @click.outside="quickViewOpen = false" class="modal-card max-w-2xl max-h-[85vh] overflow-y-auto custom-scrollbar p-5 sm:p-6 space-y-5">
          <div class="flex items-center justify-between border-b border-ld pb-4">
            <div class="flex items-center gap-2.5">
              <i class="pi pi-book text-primary text-lg"></i>
              <h3 class="text-base font-bold text-ld" x-text="quickViewBook ? quickViewBook.name : ''"><?= esc(lang('Book.quick_view_title')) ?></h3>
            </div>
            <button type="button" @click="quickViewOpen = false" class="w-8 h-8 rounded-lg bg-lightgray dark:bg-darkgray text-muted hover:text-ld flex items-center justify-center cursor-pointer"><i class="pi pi-times text-xs"></i></button>
          </div>

          <div x-show="quickViewLoading" class="py-12 text-center text-xs text-muted">
            <i class="pi pi-spin pi-spinner text-2xl text-primary mb-2"></i>
            <div><?= esc(lang('Book.loading')) ?></div>
          </div>

          <template x-if="!quickViewLoading && quickViewBook">
            <div class="space-y-5">
              <div class="flex flex-col sm:flex-row sm:items-center gap-4 pb-3 border-b border-ld">
                <template x-if="quickViewBook.image"><img :src="quickViewBook.thumb || quickViewBook.image" :alt="quickViewBook.name" loading="lazy" decoding="async" @click="lightboxImage = quickViewBook.image" class="w-16 h-22 object-cover rounded-lg shadow-xs border border-ld shrink-0 cursor-pointer hover:opacity-90 transition" /></template>
                <template x-if="!quickViewBook.image"><div class="w-16 h-22 rounded-lg bg-lightgray dark:bg-darkgray flex items-center justify-center text-muted shrink-0"><i class="pi pi-book text-2xl"></i></div></template>
                <div>
                  <span class="badge-md" x-text="quickViewBook.category_name || '-'"></span>
                  <h4 class="text-base sm:text-lg font-bold text-ld mt-1" x-text="quickViewBook.name"></h4>
                  <p class="text-xs text-muted"><span x-text="quickViewBook.author_name || '-'"></span> • <?= esc(lang('Book.book_isbn')) ?>: <span x-text="quickViewBook.isbn || '-'"></span></p>
                </div>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-lightgray dark:bg-darkgray/60 p-4 rounded-lg border border-ld">
                <div>
                  <div class="text-xs font-bold uppercase text-muted"><?= esc(lang('Book.book_publish_date')) ?></div>
                  <div class="text-xs font-semibold text-ld mt-0.5" x-text="quickViewBook.publish_date ? quickViewBook.publish_date.split('-').reverse().join('.') : '-'"></div>
                </div>
                <div>
                  <div class="text-xs font-bold uppercase text-muted"><?= esc(lang('Book.book_editor')) ?></div>
                  <div class="text-xs font-semibold text-ld mt-0.5" x-text="quickViewBook.editor || '-'"></div>
                </div>
                <div>
                  <div class="text-xs font-bold uppercase text-muted"><?= esc(lang('Book.is_active_label')) ?></div>
                  <div class="text-xs font-bold mt-0.5" :class="quickViewBook.is_active ? 'text-success' : 'text-muted'">
                    <span x-show="quickViewBook.is_active"><?= esc(lang('Book.field.active')) ?></span>
                    <span x-show="!quickViewBook.is_active"><?= esc(lang('Book.field.inactive')) ?></span>
                  </div>
                </div>
              </div>

              <template x-if="quickViewBook.description">
                <div class="p-3.5 rounded-lg bg-lightgray dark:bg-darkgray/40 border border-ld text-xs text-ld leading-relaxed whitespace-pre-line" x-text="quickViewBook.description"></div>
              </template>

              <div x-show="quickViewSingingDays.length > 0" class="space-y-2">
                <div class="text-xs font-bold text-ld flex items-center gap-1.5"><i class="pi pi-calendar text-primary"></i><span><?= esc(lang('Book.singing_days')) ?></span></div>
                <div class="flex flex-wrap gap-2">
                  <template x-for="(sd, idx) in quickViewSingingDays" :key="idx"><span class="badge-md font-mono font-medium border border-primary/25" x-text="sd.range"></span></template>
                </div>
              </div>

              <div x-show="quickViewGallery.length > 0" class="space-y-2 border-t border-ld pt-4">
                <div class="text-xs font-bold text-ld flex items-center gap-1.5"><i class="pi pi-images text-primary"></i><span><?= esc(lang('Book.gallery_title')) ?> (<span x-text="quickViewGallery.length"></span>)</span></div>
                <div class="grid grid-cols-4 sm:grid-cols-6 gap-2">
                  <template x-for="gImg in quickViewGallery" :key="gImg.id">
                    <button type="button" @click="lightboxImage = gImg.image_url" class="aspect-square rounded-lg overflow-hidden border border-ld bg-lightgray dark:bg-darkgray block cursor-pointer"><img :src="gImg.image_thumb_url || gImg.image_url" alt="<?= esc(lang('Book.gallery_image_alt'), 'attr') ?>" loading="lazy" decoding="async" class="w-full h-full object-cover hover:scale-110 transition-transform" /></button>
                  </template>
                </div>
              </div>

              <div x-show="quickViewLogs.length > 0" class="space-y-2 border-t border-ld pt-4">
                <div class="text-xs font-bold text-ld flex items-center gap-1.5"><i class="pi pi-history text-primary"></i><span><?= esc(lang('BiblioSystem.audit.title')) ?></span></div>
                <div class="space-y-2 max-h-44 overflow-y-auto custom-scrollbar pr-1">
                  <template x-for="log in quickViewLogs" :key="log.id">
                    <div class="p-2.5 rounded-lg bg-lightgray dark:bg-darkgray/50 border border-ld space-y-1.5 text-xs">
                      <div class="flex items-center justify-between gap-2">
                        <span class="badge-md uppercase text-xs font-bold" x-text="log.actionLabel || log.action"></span>
                        <span class="text-ld font-medium" x-text="log.username"></span>
                        <span class="text-xs font-mono text-muted" x-text="log.created_at"></span>
                      </div>
                      <template x-if="log.details && log.details.changes && Object.keys(log.details.changes).length > 0">
                        <div class="space-y-1 pt-1">
                          <template x-for="[field, diff] in Object.entries(log.details.changes)" :key="field">
                            <div class="flex flex-wrap items-center gap-1.5 text-xs bg-white dark:bg-dark px-2 py-1 rounded border border-ld">
                              <span class="font-semibold text-ld" x-text="field + ':'"></span>
                              <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono" x-text="diff.oldFormatted ?? diff.old ?? '<?= esc(lang('BiblioSystem.audit.empty_val'), 'js') ?>'"></span>
                              <i class="pi pi-arrow-right text-xs text-muted"></i>
                              <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono font-semibold" x-text="diff.newFormatted ?? diff.new ?? '<?= esc(lang('BiblioSystem.audit.empty_val'), 'js') ?>'"></span>
                            </div>
                          </template>
                        </div>
                      </template>
                    </div>
                  </template>
                </div>
              </div>

              <div class="form-actions">
                <?php if ($canView): ?>
                  <a :href="'<?= esc(site_url('/bibliobook/show/'), 'attr') ?>' + quickViewBook.id" class="btn-outline"><i class="pi pi-external-link text-xs"></i><span><?= esc(lang('Book.full_detail_page')) ?></span></a>
                <?php endif; ?>
                <?php if ($canAction): ?>
                  <a :href="'<?= esc(site_url('/bibliobook/edit/'), 'attr') ?>' + quickViewBook.id" class="btn"><i class="pi pi-pencil text-xs"></i><span><?= esc(lang('Book.edit')) ?></span></a>
                <?php endif; ?>
              </div>
            </div>
          </template>
        </div>
      </div>
    </template>

    <!-- Full-Screen Image Lightbox Modal -->
    <template x-teleport="body">
      <div x-show="lightboxImage" x-transition x-cloak class="modal-backdrop z-9999 bg-dark/80 backdrop-blur-md" @click.self="lightboxImage = null" @keydown.escape.window="lightboxImage = null">
        <button type="button" @click="lightboxImage = null" class="absolute top-6 right-6 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer"><i class="pi pi-times text-base"></i></button>
        <img :src="lightboxImage" alt="<?= esc(lang('Book.image_preview_alt'), 'attr') ?>" class="max-w-full max-h-[85vh] object-contain rounded-xl shadow-xl border border-white/10" />
      </div>
    </template>

  </div>
    <?= $this->include('Modules\Biblio\Views\bibliobook\list\script') ?>
<?php endif; ?>
<?= $this->endSection() ?>
