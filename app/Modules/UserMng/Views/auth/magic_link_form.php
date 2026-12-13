<?= $this->extend(config('Auth')->views['layout']) ?>

<?= $this->section('title') ?><?= esc(lang('UserMng.auth_page.forgot_title')) ?><?= $this->endSection() ?>

<?= $this->section('main') ?>
<?php
/**
 * UserMng Magic Link Request Form View (`auth/magic_link_form.php`)
 *
 * - Called By : `CodeIgniter\Shield\Controllers\MagicLinkController::loginView()`
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $loginHref
 * @var string|null            $currentUserEmail
 */
$loginHref        = (string) ($loginHref ?? url_to('login'));
$currentUserEmail = (string) ($currentUserEmail ?? (auth()->user()->email ?? ''));
?>
<div class="w-full max-w-md">
    <!-- Magic Link / Forgot Password Card -->
    <div class="card p-8 sm:p-10 relative shadow-md">
        <!-- Logo & Header -->
        <div class="text-center mb-8">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>

            <div class="section-icon-box w-12 h-12 mx-auto mt-6 text-xl">
                <i class="pi pi-key"></i>
            </div>

            <h2 class="mt-4 text-xl font-bold text-ld">
                <?= esc(lang('UserMng.auth_page.forgot_heading')) ?>
            </h2>
            <p class="mt-1.5 text-xs text-muted leading-relaxed max-w-xs mx-auto">
                <?= esc(lang('UserMng.auth_page.forgot_subtitle')) ?>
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

        <?php if (session('message') !== null) : ?>
            <div class="mb-5 alert-success text-xs">
                <i class="pi pi-check-circle text-base text-success shrink-0 mt-0.5"></i>
                <div class="leading-relaxed"><?= esc(session('message')) ?></div>
            </div>
        <?php endif ?>

        <!-- Form -->
        <form action="<?= esc((string) url_to('magic-link'), 'attr') ?>" method="post" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault(); return; } submitting = true" class="space-y-4">
            <?= csrf_field() ?>

            <!-- Email Input -->
            <div>
                <label for="email" class="form-label text-xs uppercase tracking-wider mb-2">
                    <?= esc(lang('Auth.email')) ?>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                        <i class="pi pi-envelope text-sm"></i>
                    </span>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        inputmode="email"
                        autocomplete="email"
                        maxlength="254"
                        placeholder="<?= esc(lang('UserMng.auth_page.email_placeholder'), 'attr') ?>"
                        value="<?= esc(old('email', $currentUserEmail ?? null), 'attr') ?>"
                        required
                        class="form-control pl-10 pr-4 py-2.5 text-sm"
                    >
                </div>
            </div>

            <!-- Submit Button -->
            <button type="submit" :disabled="submitting" class="btn w-full mt-2 py-3 px-4 font-semibold text-sm">
                <i :class="submitting ? 'pi pi-spin pi-spinner' : 'pi pi-send'" class="text-sm"></i>
                <span><?= esc(lang('UserMng.auth_page.send_magic_link')) ?></span>
            </button>
        </form>

        <!-- Back to Login Link -->
        <div class="mt-6 pt-6 border-t border-ld text-center">
            <a href="<?= esc((string) $loginHref, 'attr') ?>" class="inline-flex items-center gap-2 text-xs font-semibold text-primary hover:text-primaryemphasis">
                <i class="pi pi-arrow-left text-xs"></i>
                <span><?= esc(lang('Auth.backToLogin')) ?></span>
            </a>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
