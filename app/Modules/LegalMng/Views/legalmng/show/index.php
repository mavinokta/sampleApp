<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(($currentPage['title'] ?? lang('LegalMng.page_title')) . ' — ' . ($siteTitle ?? lang('App.fallback_brand.title'))) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
/**
 * LegalMng Document Reader View (`legalmng/show/index.php`)
 *
 * - Called By : `LegalMng\Controllers\LegalPublicController::show()` (authenticated mode)
 * - Vue Mode  : Includes `legalmng/show/content.php`
 * - HTML Mode : Renders the tabbed legal document viewer + `legalmng/show/script.php`
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                 $frontendEngine
 * @var string                      $viewFolder
 * @var string                      $subViewFolder
 * @var string|null                 $siteTitle
 * @var bool|null                   $canManage
 * @var array<string, mixed>|null   $currentPage
 * @var list<array<string, mixed>>  $pages
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\LegalMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <div x-data="legalShowPage()" class="py-4 space-y-6 select-text">
        <!-- Page Header & Breadcrumb -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-verified text-base"></i></div>
                    <span x-text="activeDoc.title"><?= esc($currentPage['title'] ?? '') ?></span>
                </h1>
                <p class="page-subtitle"><?= esc(lang('LegalMng.show_subtitle')) ?></p>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li>
                            <a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link inline-flex items-center gap-1.5">
                                <i class="pi pi-home text-xs"></i>
                                <span><?= esc(lang('LegalMng.breadcrumb_home')) ?></span>
                            </a>
                        </li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium" x-text="activeDoc.title"><?= esc($currentPage['title'] ?? '') ?></li>
                    </ol>
                </nav>
            </div>

            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <button type="button" data-print-page="1" class="btn-outline">
                    <i class="pi pi-print text-xs"></i>
                    <span><?= esc(lang('LegalMng.public_print_btn')) ?></span>
                </button>

                <?php if (! empty($canManage)): ?>
                    <a href="<?= esc(site_url('/legalmng'), 'attr') ?>" class="btn">
                        <i class="pi pi-cog text-xs"></i>
                        <span><?= esc(lang('LegalMng.show_manage_btn')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Navigation Tabs across Legal Pages -->
        <nav class="tab-bar print:hidden" role="tablist">
            <?php foreach (($pages ?? []) as $p): ?>
                <button
                    type="button"
                    role="tab"
                    @click="selectTab('<?= esc($p['slug'], 'js') ?>')"
                    :aria-selected="String(activeDoc.slug || '').toLowerCase() === '<?= esc(strtolower((string) $p['slug']), 'js') ?>' ? 'true' : 'false'"
                    :class="String(activeDoc.slug || '').toLowerCase() === '<?= esc(strtolower((string) $p['slug']), 'js') ?>' ? 'tab-item-active' : ''"
                    class="tab-item"
                >
                    <i class="pi pi-file text-xs"></i>
                    <span><?= esc($p['title']) ?></span>
                </button>
            <?php endforeach; ?>
        </nav>

        <!-- Document Content Card -->
        <article class="card card-body sm:p-10 space-y-6">
            <div class="border-b border-ld pb-5 page-header">
                <div>
                    <span class="badge-md text-xs mb-2">
                        <i class="pi pi-shield text-xs"></i>
                        <span><?= esc(lang('LegalMng.public_official_doc_badge')) ?></span>
                    </span>
                    <h2 class="text-lg sm:text-xl font-extrabold text-ld" x-text="activeDoc.title">
                        <?= esc($currentPage['title'] ?? '') ?>
                    </h2>
                </div>
                <span class="text-xs font-medium text-muted">
                    <?= esc($siteTitle ?? 'Platform') ?>
                </span>
            </div>

            <div class="text-sm text-ld leading-relaxed whitespace-pre-line font-sans" x-text="activeDoc.content"><?= esc($currentPage['content'] ?? '') ?></div>
        </article>
    </div>
    <?= $this->include('Modules\LegalMng\Views\legalmng\show\script') ?>
<?php endif; ?>
<?= $this->endSection() ?>
