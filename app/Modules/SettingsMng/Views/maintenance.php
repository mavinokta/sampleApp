<?= $this->extend((string) ($authLayout ?? '\CodeIgniter\Shield\Views\layout')) ?>

<?= $this->section('title') ?><?= esc(lang('App.error_pages.maint_title')) ?><?= $this->endSection() ?>

<?= $this->section('main') ?>
<?php
/**
 * SettingsMng Maintenance Mode View (`maintenance.php`)
 *
 * - Called By : `Modules\SettingsMng\Controllers\MaintenanceController::index()`
 *
 * @var \CodeIgniter\View\View    $this
 * @var string|null               $authLayout
 * @var array<string, mixed>|null $publicCtx
 */
$publicCtx = is_array($publicCtx ?? null) ? $publicCtx : [];
$siteTitle = (string) ($publicCtx['siteTitle'] ?? lang('App.fallback_brand.title'));
$siteEmail = (string) ($publicCtx['siteEmail'] ?? '');
$sitePhone = (string) ($publicCtx['sitePhone'] ?? '');
?>
<div class="w-full max-w-lg text-center">
    <div class="card card-body p-8 sm:p-12 shadow-xl relative overflow-hidden">
        
        <!-- Ambient Glow -->
        <div class="absolute -top-24 -left-24 w-48 h-48 bg-lightprimary rounded-full blur-2xl pointer-events-none"></div>
        <div class="absolute -bottom-24 -right-24 w-48 h-48 bg-lightwarning dark:bg-darkwarning/40 rounded-full blur-2xl pointer-events-none"></div>

        <!-- Logo -->
        <div class="mb-8 flex justify-center">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>
        </div>

        <!-- Graphic / Icon Badge -->
        <div class="mx-auto mb-6 w-20 h-20 rounded-md bg-lightwarning dark:bg-darkwarning border border-warning/30 text-warningemphasis dark:text-warning flex items-center justify-center">
            <i class="pi pi-cog pi-spin text-4xl"></i>
        </div>

        <!-- Heading -->
        <h1 class="text-2xl sm:text-3xl font-bold text-ld tracking-tight">
            <?= esc(lang('App.error_pages.maint_title')) ?>
        </h1>

        <!-- Description -->
        <p class="mt-3 text-xs sm:text-sm text-muted leading-relaxed max-w-md mx-auto">
            <?= esc(lang('App.error_pages.maint_desc', [$siteTitle])) ?>
        </p>

        <!-- Status Badge -->
        <div class="mt-6 inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-lightwarning dark:bg-darkwarning border border-warning/30 text-xs font-semibold text-warningemphasis dark:text-warning">
            <span class="w-2 h-2 rounded-full bg-warning animate-pulse"></span>
            <span><?= esc(lang('App.error_pages.maint_badge')) ?></span>
        </div>

        <!-- Actions -->
        <div class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-3">
            <a 
                href="<?= esc(site_url('maintenance'), 'attr') ?>" 
                class="w-full sm:w-auto btn-outline text-xs gap-2"
            >
                <i class="pi pi-refresh text-xs"></i>
                <span><?= esc(lang('App.error_pages.refresh_page')) ?></span>
            </a>

            <a 
                href="<?= esc(site_url('login'), 'attr') ?>" 
                class="w-full sm:w-auto btn text-xs gap-2 cursor-pointer"
            >
                <i class="pi pi-shield text-xs"></i>
                <span><?= esc(lang('App.error_pages.admin_login')) ?></span>
            </a>
        </div>

        <!-- Help Info -->
        <?php if ($siteEmail !== '' || $sitePhone !== ''): ?>
            <div class="mt-8 pt-6 border-t border-ld text-xs text-muted flex flex-wrap items-center justify-center gap-3">
                <?php if ($siteEmail !== ''): ?>
                    <span>
                        <?= esc(lang('App.error_pages.support_contact')) ?>
                        <a href="mailto:<?= esc($siteEmail, 'attr') ?>" class="text-primary hover:underline font-semibold"><?= esc($siteEmail) ?></a>
                    </span>
                <?php endif; ?>
                <?php if ($siteEmail !== '' && $sitePhone !== ''): ?>
                    <span>•</span>
                <?php endif; ?>
                <?php if ($sitePhone !== ''): ?>
                    <a href="tel:<?= esc(preg_replace('/\s+/', '', $sitePhone), 'attr') ?>" class="text-muted hover:text-primary font-semibold"><?= esc($sitePhone) ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    </div>
</div>
<?= $this->endSection() ?>
