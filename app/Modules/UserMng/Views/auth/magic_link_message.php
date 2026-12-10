<?= $this->extend(config('Auth')->views['layout']) ?>

<?= $this->section('title') ?><?= esc(lang('Auth.useMagicLink')) ?><?= $this->endSection() ?>

<?= $this->section('main') ?>
<?php
/**
 * UserMng Magic Link Sent Confirmation View (`auth/magic_link_message.php`)
 *
 * - Called By : `CodeIgniter\Shield\Controllers\MagicLinkController::loginAction()`
 *
 * @var \CodeIgniter\View\View $this
 * @var int|null               $magicLinkLifetimeMinutes
 * @var string|null            $loginHref
 */
$magicLinkLifetimeMinutes = (int) ($magicLinkLifetimeMinutes ?? ((int) (setting('Auth.magicLinkLifetime') ?? 3600) / 60));
$loginHref                = (string) ($loginHref ?? url_to('login'));
?>
<div class="w-full max-w-md">
    <!-- Success Notification Card -->
    <div class="card p-8 sm:p-10 relative shadow-md text-center">
        <!-- Logo -->
        <div class="text-center mb-6">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>
        </div>

        <!-- Success Animated Icon -->
        <div class="w-16 h-16 rounded-full bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success mx-auto mb-5 flex items-center justify-center text-2xl border border-success/25 shadow-sm">
            <i class="pi pi-envelope"></i>
        </div>

        <h2 class="text-xl font-bold text-ld mb-2">
            <?= esc(lang('Auth.checkYourEmail')) ?>
        </h2>

        <p class="text-xs sm:text-sm text-muted leading-relaxed mb-6">
            <?= esc(lang('Auth.magicLinkDetails', [$magicLinkLifetimeMinutes ?? 60])) ?>
        </p>

        <div class="surface-box text-xs text-muted mb-6 text-left flex items-start gap-2.5">
            <i class="pi pi-info-circle text-primary text-sm shrink-0 mt-0.5"></i>
            <div>
                <?= esc(lang('UserMng.auth_page.spam_notice')) ?>
            </div>
        </div>

        <a href="<?= esc($loginHref, 'attr') ?>" class="btn w-full py-3 px-4 font-semibold text-sm">
            <i class="pi pi-arrow-left text-xs"></i>
            <span><?= esc(lang('Auth.backToLogin')) ?></span>
        </a>
    </div>
</div>
<?= $this->endSection() ?>
