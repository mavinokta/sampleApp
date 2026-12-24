<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Author.add_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Author Create View (`biblioauthor/add/index.php`)
 *
 * - Called By : `BiblioAuthorController::add()`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'biblioauthor'`, `window.vuePage = 'add'`) -> `BiblioAuthorAdd.vue`
 * - HTML Mode : Renders the standalone Author create form.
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
                    <p class="font-medium text-ld"><?= esc(session()->getFlashdata('error') ?: lang('Author.toast.warning.message')) ?></p>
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
                    <div class="section-icon-box"><i class="pi pi-user-plus text-base"></i></div>
                    <span><?= esc((string)lang('Author.add_title')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <?php if ($canBookAccess): ?>
                            <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
                            <li class="text-muted">/</li>
                        <?php endif; ?>
                        <li><a href="<?= esc(site_url('/biblioauthor'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Author.module_name')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('Author.add_new')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="<?= esc(site_url('/biblioauthor'), 'attr') ?>" class="btn-outline">
                    <i class="pi pi-arrow-left text-xs"></i>
                    <span><?= esc(lang('Author.back')) ?></span>
                </a>
            </div>
        </div>

        <!-- Form Section -->
        <div class="card">
            <div class="px-6 py-5 border-b border-ld">
                <h3 class="card-title">
                    <?= esc((string)lang('Author.add_title')) ?>
                </h3>
            </div>
            <div class="card-body">
                <form action="<?= esc(site_url('/biblioauthor/save'), 'attr') ?>" method="post" x-data="{ submitting: false }" @submit="submitting = true" class="space-y-6">
                    <?= csrf_field(); ?>

                    <!-- Author Name -->
                    <div>
                        <label for="name" class="form-label">
                            <?= esc(lang('Author.author_name')) ?> <span class="text-error">*</span>
                        </label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            maxlength="255"
                            value="<?= esc(old('name', ''), 'attr') ?>"
                            placeholder="<?= esc(lang('Author.field.name.placeholder'), 'attr') ?>"
                            required
                            class="form-control <?= isset($valErrors['name']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>"
                        />
                        <?php if (isset($valErrors['name'])): ?>
                            <p class="mt-1.5 text-xs text-error"><?= esc($valErrors['name']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Author Biography -->
                    <div>
                        <label for="biography" class="form-label">
                            <?= esc(lang('Author.author_biography')) ?>
                        </label>
                        <textarea
                            id="biography"
                            name="biography"
                            maxlength="1000"
                            rows="8"
                            placeholder="<?= esc(lang('Author.biography_help_text'), 'attr') ?>"
                            class="form-control <?= isset($valErrors['biography']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>"
                        ><?= esc(old('biography', '')) ?></textarea>
                        <?php if (isset($valErrors['biography'])): ?>
                            <p class="mt-1.5 text-xs text-error"><?= esc($valErrors['biography']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Submit Buttons -->
                    <div class="form-actions">
                        <a href="<?= esc(site_url('/biblioauthor'), 'attr') ?>" class="btn-outline">
                            <?= esc(lang('Author.cancel')) ?>
                        </a>
                        <button type="submit" :disabled="submitting" class="btn">
                            <i class="pi text-xs" :class="submitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                            <span><?= esc(lang('Author.button.save')) ?></span>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
