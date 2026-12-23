<?= $this->extend(config('Auth')->views['layout']) ?>

<?= $this->section('title') ?><?= esc(lang('UserMng.google_auth.complete_title')) ?><?= $this->endSection() ?>

<?= $this->section('main') ?>
<?php
/**
 * UserMng Google Registration Completion View (`auth/google_complete.php`)
 *
 * - Called By : `Modules\UserMng\Controllers\GoogleLoginController::completeView()`
 *
 * @var \CodeIgniter\View\View $this
 * @var string                 $email
 * @var string                 $fullName
 * @var string                 $suggestedUsername
 * @var string|null            $siteTitle
 * @var string|null            $authRegisterFormHtml
 */
$regSiteTitle         = (string) ($siteTitle ?? (setting('Site.siteTitle') ?: lang('App.fallback_brand.title')));
$authRegisterFormHtml = (string) ($authRegisterFormHtml ?? view_cell('Modules\ThemeMng\Libraries\LayoutViewData::renderRegisterExtra', ['siteTitle' => $regSiteTitle]));
?>
<div class="w-full max-w-md">
    <!-- Complete Google Registration Card -->
    <div class="card p-8 sm:p-10 relative shadow-md">
        <!-- Logo & Header -->
        <div class="text-center mb-8">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>
            <h2 class="mt-6 text-xl font-bold text-ld">
                <?= esc(lang('UserMng.google_auth.complete_title')) ?>
            </h2>
            <p class="mt-1 text-xs text-muted">
                <?= esc(lang('UserMng.google_auth.complete_subtitle')) ?>
            </p>
        </div>

        <!-- Error & Alert Messages -->
        <?php if (session('error') !== null) : ?>
            <div class="mb-5 alert-error text-xs">
                <i class="pi pi-exclamation-circle text-base text-error shrink-0 mt-0.5"></i>
                <div class="leading-relaxed"><?= esc(session('error')) ?></div>
            </div>
        <?php elseif (session('errors') !== null) : ?>
            <div class="mb-5 alert-error text-xs">
                <i class="pi pi-exclamation-circle text-base text-error shrink-0 mt-0.5"></i>
                <div class="leading-relaxed">
                    <?php if (is_array(session('errors'))) : ?>
                        <ul class="list-disc list-inside space-y-0.5">
                            <?php foreach (session('errors') as $error) : ?>
                                <li><?= esc($error) ?></li>
                            <?php endforeach ?>
                        </ul>
                    <?php else : ?>
                        <?= esc(session('errors')) ?>
                    <?php endif ?>
                </div>
            </div>
        <?php endif ?>

        <form action="<?= esc(site_url('auth/google/complete'), 'attr') ?>" method="post" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault(); return; } submitting = true" class="space-y-4">
            <?= csrf_field() ?>

            <!-- Verified Google Email (Readonly Display) -->
            <div>
                <label for="google_email" class="form-label text-xs uppercase tracking-wider mb-2">
                    <?= esc(lang('UserMng.google_auth.verified_email_label')) ?>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                        <i class="pi pi-google text-sm"></i>
                    </span>
                    <input
                        type="email"
                        id="google_email"
                        value="<?= esc($email, 'attr') ?>"
                        readonly
                        class="form-control pl-10 py-2.5 text-sm bg-lightgray dark:bg-darkgray/40 opacity-85"
                    >
                </div>
                <?php if ($fullName !== '') : ?>
                    <p class="mt-1.5 text-xs text-ld font-medium"><?= esc($fullName) ?></p>
                <?php endif ?>
                <p class="mt-1 text-xs text-muted leading-relaxed"><?= esc(lang('UserMng.google_auth.verified_email_hint')) ?></p>
            </div>

            <!-- Username -->
            <div>
                <label for="username" class="form-label text-xs uppercase tracking-wider mb-2">
                    <?= esc(lang('UserMng.google_auth.username_label')) ?>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                        <i class="pi pi-user text-sm"></i>
                    </span>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        value="<?= esc(old('username', $suggestedUsername), 'attr') ?>"
                        inputmode="text"
                        autocomplete="username"
                        minlength="3"
                        maxlength="30"
                        pattern="[a-zA-Z0-9\.]+"
                        required
                        class="form-control pl-10 py-2.5 text-sm"
                    >
                </div>
                <p class="mt-1.5 text-xs text-muted leading-relaxed"><?= esc(lang('UserMng.google_auth.username_hint')) ?></p>
            </div>

            <!-- Official CI4 Event Point (`auth.register_form`): Injects LegalMng KVKK & Terms checkboxes -->
            <?= $authRegisterFormHtml ?>

            <!-- Submit Button -->
            <button type="submit" :disabled="submitting" class="btn w-full mt-4 py-3 px-4 font-semibold text-sm">
                <i class="pi pi-check-circle text-sm"></i>
                <span><?= esc(lang('UserMng.google_auth.complete_submit')) ?></span>
            </button>
        </form>

        <!-- Back to Login -->
        <div class="mt-6 pt-6 border-t border-ld text-center">
            <a href="<?= esc(site_url('/login'), 'attr') ?>" class="text-xs font-semibold text-primary hover:text-primaryemphasis">
                <?= esc(lang('UserMng.google_auth.cancel_back')) ?>
            </a>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
