<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Book.show_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Book Detail View (`bibliobook/show/index.php`)
 *
 * - Called By : `BiblioBookController::show($id)`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliobook'`, `window.vuePage = 'show'`) -> `BiblioBookShow.vue`
 * - HTML Mode : Renders the standalone Book detail view, gallery, signing days, Audit Trail timeline, and lightbox modal.
 *
 * @var \CodeIgniter\View\View              $this
 * @var \Modules\Biblio\Entities\BiblioBook $book
 * @var list<array<string, mixed>>          $galleryImages
 * @var list<string>                        $singingDayRanges
 * @var list<array<string, mixed>>          $activityLogs
 * @var string                              $viewFolder
 * @var string                              $subViewFolder
 * @var string|null                         $frontendEngine
 * @var string|null                         $siteTitle
 * @var bool|null                           $canAction
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canAction     = (bool) ($canAction ?? false);
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $bId           = (int) ($book->id ?? 0);
    $bName         = (string) ($book->name ?? '');
    $bAuthorId     = $book->author_id ?? null;
    $bCategoryId   = $book->category_id ?? null;
    $bAuthorName   = (string) ($book->author_name ?? '-');
    $bCategoryName = (string) ($book->category_name ?? '-');
    $bDesc         = (string) ($book->description ?? '');
    $bIsbn         = (string) ($book->isbn ?? '-');
    $bPublishDate  = (string) ($book->publishDateFormatted ?? '-');
    $bEditor       = (string) ($book->editor ?? '-');
    $bActive       = (bool) ($book->is_active ?? true);
    $bImageUrl     = (string) ($book->imageUrl ?? '');
    $rangesList    = $singingDayRanges ?? [];
    $logsList      = $activityLogs ?? [];
    ?>
    <div class="py-4 space-y-6 text-ld" x-data="{ lightboxImage: null }">

        <!-- Page Header & Action Bar -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-book text-base"></i></div>
                    <span><?= esc($bName) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc($bName) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="btn-outline">
                    <i class="pi pi-arrow-left text-xs"></i>
                    <span><?= esc(lang('Book.back')) ?></span>
                </a>
                <?php if ($canAction): ?>
                    <a href="<?= esc(site_url('/bibliobook/edit/' . (int) $bId), 'attr') ?>" class="btn">
                        <i class="pi pi-pencil text-xs"></i>
                        <span><?= esc(lang('Book.edit')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Details Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- Left Column: Cover & Status -->
            <div class="lg:col-span-1 space-y-6">
                <div class="card card-body text-center">
                    <div class="w-full aspect-3/4 bg-lightgray dark:bg-darkgray/50 border border-ld rounded-lg overflow-hidden shadow-xs flex items-center justify-center relative">
                        <?php if ($bImageUrl !== ''): ?>
                            <img src="<?= esc($bImageUrl, 'attr') ?>" alt="<?= esc(lang('Book.book_image'), 'attr') ?>" loading="lazy" decoding="async" @click="lightboxImage = <?= esc(json_encode($bImageUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES), 'attr') ?>" class="w-full h-full object-cover cursor-pointer hover:scale-105 transition-transform duration-300" />
                        <?php else: ?>
                            <div class="text-muted p-4 flex flex-col items-center gap-2">
                                <i class="pi pi-image text-4xl"></i>
                                <span class="text-xs font-medium"><?= esc(lang('Book.no_cover_image')) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (! empty($galleryImages)): ?>
                        <div class="mt-4 pt-4 border-t border-ld text-left space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold text-ld flex items-center gap-1.5">
                                    <i class="pi pi-images text-primary text-xs"></i>
                                    <span><?= esc(lang('Book.gallery_title')) ?></span>
                                </span>
                                <span class="text-xs font-medium text-muted"><?= esc(lang('Book.gallery_count', [count($galleryImages)])) ?></span>
                            </div>
                            <div class="grid grid-cols-4 gap-2">
                                <?php foreach ($galleryImages as $gImg): ?>
                                    <?php $gUrl = (string) ($gImg['image_url'] ?? ''); ?>
                                    <?php $gThumb = (string) (($gImg['image_thumb_url'] ?? '') ?: $gUrl); ?>
                                    <?php if ($gUrl !== ''): ?>
                                        <div @click="lightboxImage = <?= esc(json_encode($gUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES), 'attr') ?>" class="aspect-square rounded-lg overflow-hidden border border-ld bg-lightgray dark:bg-darkgray cursor-pointer group">
                                            <img src="<?= esc($gThumb, 'attr') ?>" alt="<?= esc(lang('Book.gallery_image_alt'), 'attr') ?>" loading="lazy" decoding="async" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-200" />
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="mt-5 flex justify-center items-center gap-2 pt-3 border-t border-ld">
                        <span class="text-xs font-medium text-muted"><?= esc(lang('Book.field.status')) ?>:</span>
                        <span class="<?= $bActive ? 'badge-success' : 'badge-neutral' ?>">
                            <span class="w-1.5 h-1.5 rounded-full <?= $bActive ? 'bg-success' : 'bg-bodytext' ?>"></span>
                            <?= esc($bActive ? lang('Book.field.active') : lang('Book.field.inactive')) ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Right Column: Specs, Description & Audit Trail Timeline -->
            <div class="lg:col-span-2 space-y-6">
                <div class="card card-body space-y-6">
                    <div>
                        <h2 class="text-xl font-bold text-ld sm:text-2xl"><?= esc($bName) ?></h2>
                        <p class="text-sm font-medium text-primary mt-1">
                            <?= esc(lang('Book.book_author_id')) ?>:
                            <?php if ($bAuthorId): ?>
                                <a href="<?= esc(site_url('/bibliobook/authorId/' . (int) $bAuthorId), 'attr') ?>" class="hover:underline"><?= esc($bAuthorName) ?></a>
                            <?php else: ?>
                                <?= esc($bAuthorName) ?>
                            <?php endif; ?>
                        </p>
                    </div>

                    <!-- Specs Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-lightgray dark:bg-darkgray/50 border border-ld p-4 rounded-lg text-xs">
                        <div>
                            <span class="font-medium text-muted"><?= esc(lang('Book.book_category_id')) ?>:</span>
                            <?php if ($bCategoryId): ?>
                                <a href="<?= esc(site_url('/bibliobook/categoryId/' . (int) $bCategoryId), 'attr') ?>" class="ml-2 font-semibold text-ld hover:text-primary hover:underline transition-colors"><?= esc($bCategoryName) ?></a>
                            <?php else: ?>
                                <span class="ml-2 font-semibold text-ld"><?= esc($bCategoryName) ?></span>
                            <?php endif; ?>
                        </div>
                        <div>
                            <span class="font-medium text-muted"><?= esc(lang('Book.book_isbn')) ?>:</span>
                            <span class="ml-2 font-mono text-ld"><?= esc($bIsbn) ?></span>
                        </div>
                        <div>
                            <span class="font-medium text-muted"><?= esc(lang('Book.book_publish_date')) ?>:</span>
                            <span class="ml-2 font-semibold text-ld"><?= esc($bPublishDate) ?></span>
                        </div>
                        <div>
                            <span class="font-medium text-muted"><?= esc(lang('Book.book_editor')) ?>:</span>
                            <span class="ml-2 font-semibold text-ld"><?= esc($bEditor) ?></span>
                        </div>
                    </div>

                    <!-- Description -->
                    <div>
                        <h3 class="text-sm font-semibold text-ld border-b border-ld pb-2 mb-3"><?= esc(lang('Book.book_description')) ?></h3>
                        <p class="text-xs text-ld leading-relaxed whitespace-pre-line">
                            <?= esc($bDesc ?: '-') ?>
                        </p>
                    </div>

                    <!-- Singing Days -->
                    <div>
                        <h3 class="text-sm font-semibold text-ld border-b border-ld pb-2 mb-3"><?= esc(lang('Book.singing_days')) ?></h3>
                        <?php if (! empty($rangesList)): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <?php foreach ($rangesList as $range): ?>
                                    <div class="bg-lightprimary dark:bg-darkprimary border border-primary/25 px-3.5 py-2.5 rounded-lg flex items-center gap-2">
                                        <i class="pi pi-calendar text-primary text-xs"></i>
                                        <span class="font-mono text-xs text-primary"><?= esc((string) $range) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-xs text-muted">
                                <?= esc(lang('Book.no_singing_days')) ?>
                            </p>
                        <?php endif; ?>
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

        </div>

        <!-- Fullscreen Lightbox Modal -->
        <template x-teleport="body">
            <div x-show="lightboxImage" x-transition x-cloak class="modal-backdrop z-9999 bg-dark/80 backdrop-blur-md" @click.self="lightboxImage = null" @keydown.escape.window="lightboxImage = null">
                <div class="relative max-w-3xl w-full flex flex-col items-center">
                    <button type="button" @click="lightboxImage = null" class="absolute -top-10 right-0 w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer">
                        <i class="pi pi-times text-sm"></i>
                    </button>
                    <img :src="lightboxImage" alt="<?= esc(lang('Book.image_preview_alt'), 'attr') ?>" class="max-h-[80vh] w-auto rounded-xl shadow-xl border border-white/10 object-contain" />
                </div>
            </div>
        </template>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
