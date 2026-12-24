<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Category.edit_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Category Edit View (`bibliocategory/edit/index.php`)
 *
 * - Called By : `BiblioCategoryController::edit($id)`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliocategory'`, `window.vuePage = 'edit'`) -> `BiblioCategoryEdit.vue`
 * - HTML Mode : Renders the standalone Category edit form and Audit Trail timeline.
 *
 * @var \CodeIgniter\View\View                  $this
 * @var \Modules\Biblio\Entities\BiblioCategory $category
 * @var list<array<string, mixed>>              $activityLogs
 * @var string                                $viewFolder
 * @var string                                $subViewFolder
 * @var string|null                           $frontendEngine
 * @var string|null                           $siteTitle
 * @var bool|null                             $canBookAccess
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canBookAccess = (bool) ($canBookAccess ?? false);
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $valErrors           = session()->getFlashdata('errors') ?? [];
    $categoryId          = (int) $category->id;
    $categoryName        = (string) $category->name;
    $categoryDescription = (string) ($category->description ?? '');
    $bookCount           = (int) ($category->book_count ?? 0);
    $categoryUpdatedAt   = (string) ($category->updated_at ?? '');
    $logsList            = $activityLogs ?? [];
    ?>
    <div class="py-4 space-y-6 text-ld">

        <!-- Validation Error Alert -->
        <?php if (session()->getFlashdata('error') || !empty($valErrors)): ?>
            <div class="alert-error">
                <i class="pi pi-exclamation-triangle text-error text-base shrink-0 mt-0.5"></i>
                <div class="space-y-1">
                    <p class="font-medium text-ld"><?= esc(session()->getFlashdata('error') ?: lang('Category.toast.warning.message')) ?></p>
                    <?php if (!empty($valErrors) && is_array($valErrors)): ?>
                        <ul class="list-disc list-inside text-xs space-y-0.5">
                            <?php foreach ($valErrors as $err): ?>
                                <li><?= esc($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Page Header & Action Bar -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-tag text-base"></i></div>
                    <span><?= esc((string)lang('Category.edit_title')) . ': ' . esc($categoryName) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <?php if ($canBookAccess): ?>
                            <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
                            <li class="text-muted">/</li>
                        <?php endif; ?>
                        <li><a href="<?= esc(site_url('/bibliocategory'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Category.module_name')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= $categoryName !== '' ? esc($categoryName) : esc(lang('Category.edit')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if ($canBookAccess): ?>
                    <a
                        href="<?= esc(site_url('/bibliobook/categoryId/' . (int)$categoryId), 'attr') ?>"
                        class="btn-light-primary"
                        title="<?= esc(lang('Category.list_books_by_category'), 'attr') ?>"
                    >
                        <i class="pi pi-book text-xs"></i>
                        <span><?= esc(lang('Category.view_books')) ?></span>
                        <span class="badge-pill-primary">
                            <?= (int) $bookCount ?>
                        </span>
                    </a>
                <?php endif; ?>
                <a href="<?= esc(site_url('/bibliocategory'), 'attr') ?>" class="btn-outline">
                    <i class="pi pi-arrow-left text-xs"></i>
                    <span><?= esc(lang('Category.back')) ?></span>
                </a>
            </div>
        </div>

        <!-- Form Section -->
        <div class="card">
            <div class="px-6 py-5 border-b border-ld">
                <h3 class="card-title">
                    <?= esc((string)lang('Category.edit_title')) ?>
                </h3>
            </div>
            <div class="card-body">
                <form action="<?= esc(site_url('/bibliocategory/update/' . (int)$categoryId), 'attr') ?>" method="post" x-data="{ submitting: false }" @submit="submitting = true" class="space-y-6">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="expected_updated_at" value="<?= esc((string) ($categoryUpdatedAt ?? ''), 'attr') ?>">

                    <!-- Category Name -->
                    <div>
                        <label for="name" class="form-label">
                            <?= esc(lang('Category.category_name')) ?> <span class="text-error">*</span>
                        </label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            maxlength="255"
                            value="<?= esc(old('name', $categoryName), 'attr') ?>"
                            placeholder="<?= esc(lang('Category.field.name.placeholder'), 'attr') ?>"
                            required
                            class="form-control <?= isset($valErrors['name']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>"
                        />
                        <?php if (isset($valErrors['name'])): ?>
                            <p class="mt-1.5 text-xs text-error"><?= esc($valErrors['name']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Category Description -->
                    <div>
                        <label for="description" class="form-label">
                            <?= esc(lang('Category.category_description')) ?>
                        </label>
                        <textarea
                            id="description"
                            name="description"
                            maxlength="1000"
                            rows="4"
                            placeholder="<?= esc(lang('Category.description_help_text'), 'attr') ?>"
                            class="form-control <?= isset($valErrors['description']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>"
                        ><?= esc(old('description', $categoryDescription)) ?></textarea>
                        <?php if (isset($valErrors['description'])): ?>
                            <p class="mt-1.5 text-xs text-error"><?= esc($valErrors['description']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Submit Buttons -->
                    <div class="form-actions">
                        <a href="<?= esc(site_url('/bibliocategory'), 'attr') ?>" class="btn-outline">
                            <?= esc(lang('Category.cancel')) ?>
                        </a>
                        <button type="submit" :disabled="submitting" class="btn">
                            <i class="pi text-xs" :class="submitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                            <span><?= esc(lang('Category.update')) ?></span>
                        </button>
                    </div>

                </form>
            </div>
        </div>

        <!-- Record-Level Audit Trail Timeline -->
        <div class="card card-body space-y-4">
            <div class="flex items-center justify-between border-b border-ld pb-3">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center">
                        <i class="pi pi-history text-sm"></i>
                    </span>
                    <div>
                        <h3 class="text-sm font-semibold text-ld"><?= esc(lang('BiblioSystem.audit.title')) ?></h3>
                        <p class="text-xs text-muted"><?= esc(lang('BiblioSystem.audit.subtitle')) ?></p>
                    </div>
                </div>
                <span class="badge-neutral">
                    <?= esc(lang('BiblioSystem.audit.ops_count', [count($logsList)])) ?>
                </span>
            </div>

            <?php if (empty($logsList)): ?>
                <div class="py-8 text-center text-xs text-muted">
                    <i class="pi pi-info-circle text-lg mb-1.5 block"></i>
                    <?= esc(lang('BiblioSystem.audit.empty')) ?>
                </div>
            <?php else: ?>
                <div class="relative pl-5 space-y-4 before:content-[''] before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border dark:before:bg-darkborder max-h-72 overflow-y-auto custom-scrollbar pr-2">
                    <?php foreach ($logsList as $log): ?>
                        <div class="relative group">
                            <span class="absolute -left-4.25 top-1.5 w-3 h-3 rounded-full ring-4 <?= esc((string) ($log['dotClass'] ?? 'bg-bodytext ring-lightgray dark:ring-darkgray'), 'attr') ?>"></span>
                            <div class="rounded-lg border border-ld bg-lightgray/70 dark:bg-darkgray/50 p-3.5 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="<?= esc((string) ($log['badgeClass'] ?? 'badge-neutral'), 'attr') ?> text-xs uppercase">
                                            <?= esc((string) ($log['actionLabel'] ?? $log['action'] ?? '')) ?>
                                        </span>
                                        <span class="text-xs font-medium text-ld flex items-center gap-1">
                                            <i class="pi pi-user text-xs text-muted"></i>
                                            <?= esc($log['username'] ?? lang('BiblioSystem.logs.system')) ?>
                                        </span>
                                        <?php if (! empty($log['ip_address'])): ?>
                                            <span class="px-2 py-0.5 rounded bg-white dark:bg-dark font-mono text-xs text-muted flex items-center gap-1">
                                                <i class="pi pi-globe text-xs text-muted"></i>
                                                <?= esc($log['ip_address']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="text-xs font-mono text-muted">
                                        <?= esc($log['created_at'] ?? '') ?>
                                    </span>
                                </div>
                                <?php if (! empty($log['details']['message'])): ?>
                                    <p class="text-xs text-ld pt-1"><?= esc((string) $log['details']['message']) ?></p>
                                <?php endif; ?>
                                <?php if (! empty($log['details']['changes']) && is_array($log['details']['changes'])): ?>
                                    <div class="space-y-1.5 pt-1">
                                        <?php foreach ($log['details']['changes'] as $field => $diff): ?>
                                            <div class="flex flex-wrap items-center gap-1.5 text-xs bg-white dark:bg-dark px-2.5 py-1.5 rounded-lg border border-ld">
                                                <span class="font-semibold text-ld"><?= esc((string) $field) ?>:</span>
                                                <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono text-xs">
                                                    <?= esc((string) ($diff['oldFormatted'] ?? $diff['old'] ?? lang('BiblioSystem.audit.empty_val'))) ?>
                                                </span>
                                                <i class="pi pi-arrow-right text-xs text-muted"></i>
                                                <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono text-xs font-semibold">
                                                    <?= esc((string) ($diff['newFormatted'] ?? $diff['new'] ?? lang('BiblioSystem.audit.empty_val'))) ?>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
