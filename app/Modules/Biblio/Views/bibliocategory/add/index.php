<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Category.add_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Category Create View (`bibliocategory/add/index.php`)
 *
 * - Called By : `BiblioCategoryController::add()`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliocategory'`, `window.vuePage = 'add'`) -> `BiblioCategoryAdd.vue`
 * - HTML Mode : Renders the standalone Category create form.
 *
 * @var \CodeIgniter\View\View $this
 * @var string                 $viewFolder
 * @var string                 $subViewFolder
 * @var string|null            $frontendEngine
 * @var string|null            $siteTitle
 * @var bool|null              $canBookAccess
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canBookAccess = (bool) ($canBookAccess ?? false);
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php $valErrors = session()->getFlashdata('errors') ?? []; ?>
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
                    <div class="section-icon-box"><i class="pi pi-plus-circle text-base"></i></div>
                    <span><?= esc((string)lang('Category.add_title')) ?></span>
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
                        <li class="text-ld font-medium"><?= esc(lang('Category.add_new')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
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
                    <?= esc((string)lang('Category.add_title')) ?>
                </h3>
            </div>
            <div class="card-body">
                <form action="<?= esc(site_url('/bibliocategory/save'), 'attr') ?>" method="post" x-data="{ submitting: false }" @submit="submitting = true" class="space-y-6">
                    <?= csrf_field(); ?>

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
                            value="<?= esc(old('name', ''), 'attr') ?>"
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
                        ><?= esc(old('description', '')) ?></textarea>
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
                            <span><?= esc(lang('Category.button.save')) ?></span>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
