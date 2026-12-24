<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Author.edit_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Author Edit View (`biblioauthor/edit/index.php`)
 *
 * - Called By : `BiblioAuthorController::edit($id)`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'biblioauthor'`, `window.vuePage = 'edit'`) -> `BiblioAuthorEdit.vue`
 * - HTML Mode : Renders the standalone Author edit form and Audit Trail timeline.
 *
 * @var \CodeIgniter\View\View                $this
 * @var \Modules\Biblio\Entities\BiblioAuthor $author
 * @var list<array<string, mixed>>            $activityLogs
 * @var string                              $viewFolder
 * @var string                              $subViewFolder
 * @var string|null                         $frontendEngine
 * @var string|null                         $siteTitle
 * @var bool|null                           $canBookAccess
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canBookAccess = (bool) ($canBookAccess ?? false);
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $valErrors        = session()->getFlashdata('errors') ?? [];
    $authorId         = (int) $author->id;
    $authorName       = (string) $author->name;
    $authorBiography  = (string) ($author->biography ?? '');
    $bookCount        = (int) ($author->book_count ?? 0);
    $authorUpdatedAt  = (string) ($author->updated_at ?? '');
    $logsList         = $activityLogs ?? [];
    ?>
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
                    <div class="section-icon-box"><i class="pi pi-user-edit text-base"></i></div>
                    <span><?= esc((string)lang('Author.edit_title')) . ': ' . esc($authorName) ?></span>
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
                        <li class="text-ld font-medium"><?= $authorName !== '' ? esc($authorName) : esc(lang('Author.edit')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if ($canBookAccess): ?>
                    <a
                        href="<?= esc(site_url('/bibliobook/authorId/' . (int)$authorId), 'attr') ?>"
                        class="btn-light-primary"
                        title="<?= esc(lang('Author.list_books_by_author'), 'attr') ?>"
                    >
                        <i class="pi pi-book text-xs"></i>
                        <span><?= esc(lang('Author.view_books')) ?></span>
                        <span class="badge-pill-primary">
                            <?= (int) $bookCount ?>
                        </span>
                    </a>
                <?php endif; ?>
                <a href="<?= esc(site_url('/biblioauthor'), 'attr') ?>" class="btn-outline">
                    <i class="pi pi-arrow-left text-xs"></i>
                    <span><?= esc(lang('Author.back')) ?></span>
                </a>
            </div>
        </div>

        <!-- Form Section -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <?= esc((string)lang('Author.edit_title')) ?>
                </h3>
            </div>
            <div class="card-body">
                <form action="<?= esc(site_url('/biblioauthor/update/' . (int)$authorId), 'attr') ?>" method="post" x-data="{ submitting: false }" @submit="submitting = true" class="space-y-6">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="expected_updated_at" value="<?= esc((string) ($authorUpdatedAt ?? ''), 'attr') ?>">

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
                            value="<?= esc(old('name', $authorName), 'attr') ?>"
                            placeholder="<?= esc(lang('Author.field.name.placeholder'), 'attr') ?>"
                            required
                            class="form-control <?= isset($valErrors['name']) ? 'border-error' : '' ?>"
                        />
                        <?php if (isset($valErrors['name'])): ?>
                            <p class="form-error"><?= esc($valErrors['name']) ?></p>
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
                            class="form-control <?= isset($valErrors['biography']) ? 'border-error' : '' ?>"
                        ><?= esc(old('biography', $authorBiography)) ?></textarea>
                        <?php if (isset($valErrors['biography'])): ?>
                            <p class="form-error"><?= esc($valErrors['biography']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Submit Buttons -->
                    <div class="form-actions">
                        <a href="<?= esc(site_url('/biblioauthor'), 'attr') ?>" class="btn-outline">
                            <?= esc(lang('Author.cancel')) ?>
                        </a>
                        <button type="submit" :disabled="submitting" class="btn">
                            <i class="pi text-xs" :class="submitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                            <span><?= esc(lang('Author.update')) ?></span>
                        </button>
                    </div>

                </form>
            </div>
        </div>

        <!-- Record-Level Audit Trail Timeline -->
        <div class="card card-body space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ld pb-3">
                <div class="flex items-center gap-2.5">
                    <span class="section-icon-box">
                        <i class="pi pi-history text-sm"></i>
                    </span>
                    <div>
                        <h3 class="text-sm font-semibold text-ld"><?= esc(lang('BiblioSystem.audit.title')) ?></h3>
                        <p class="card-subtitle"><?= esc(lang('BiblioSystem.audit.subtitle')) ?></p>
                    </div>
                </div>
                <span class="badge-neutral">
                    <?= esc(lang('BiblioSystem.audit.ops_count', [count($logsList)])) ?>
                </span>
            </div>

            <?php if (empty($logsList)): ?>
                <div class="empty-state">
                    <i class="pi pi-info-circle text-lg block"></i>
                    <p><?= esc(lang('BiblioSystem.audit.empty')) ?></p>
                </div>
            <?php else: ?>
                <div class="timeline-list custom-scrollbar">
                    <?php foreach ($logsList as $log): ?>
                        <div class="timeline-card">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0 <?= esc((string) ($log['dotClass'] ?? 'bg-darklink'), 'attr') ?>"></span>
                                    <span class="<?= esc((string) ($log['badgeClass'] ?? 'badge-neutral'), 'attr') ?> uppercase">
                                        <?= esc((string) ($log['actionLabel'] ?? $log['action'] ?? '')) ?>
                                    </span>
                                    <span class="text-xs font-medium text-ld flex items-center gap-1">
                                        <i class="pi pi-user text-xs text-muted"></i>
                                        <?= esc($log['username'] ?? lang('BiblioSystem.logs.system')) ?>
                                    </span>
                                    <?php if (! empty($log['ip_address'])): ?>
                                        <span class="badge-neutral font-mono">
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
                                        <div class="diff-row">
                                            <span class="font-semibold text-ld"><?= esc((string) $field) ?>:</span>
                                            <span class="badge-error line-through font-mono">
                                                <?= esc((string) ($diff['oldFormatted'] ?? $diff['old'] ?? lang('BiblioSystem.audit.empty_val'))) ?>
                                            </span>
                                            <i class="pi pi-arrow-right text-xs text-muted"></i>
                                            <span class="badge-success font-mono">
                                                <?= esc((string) ($diff['newFormatted'] ?? $diff['new'] ?? lang('BiblioSystem.audit.empty_val'))) ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
