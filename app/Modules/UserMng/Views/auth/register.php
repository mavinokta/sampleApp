<?= $this->extend(config('Auth')->views['layout']) ?>

<?= $this->section('title') ?><?= esc(lang('Auth.register')) ?><?= $this->endSection() ?>

<?= $this->section('main') ?>
<?php
/**
 * UserMng Registration View (`auth/register.php`)
 *
 * - Called By : `CodeIgniter\Shield\Controllers\RegisterController::registerView()`
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $siteTitle
 * @var string|null            $authRegisterFormHtml
 * @var string|null            $loginHref
 */
$regSiteTitle         = (string) ($siteTitle ?? (setting('Site.siteTitle') ?: lang('App.fallback_brand.title')));
$allowReg             = (bool) (setting('Site.allowRegistration') ?? setting('Auth.allowRegistration') ?? true);
$allowGoogleLogin     = (bool) (setting('Site.allowGoogleLogin') ?? setting('Auth.allowGoogleLogin') ?? true);
$showGoogleRegister   = $allowReg && $allowGoogleLogin && trim((string) view_cell('Modules\ThemeMng\Libraries\LayoutViewData::renderGoogleOAuthReady')) === '1';
$loginHref            = (string) ($loginHref ?? url_to('login'));
$authRegisterFormHtml = (string) ($authRegisterFormHtml ?? view_cell('Modules\ThemeMng\Libraries\LayoutViewData::renderRegisterExtra', ['siteTitle' => $regSiteTitle]));
?>
<div class="w-full max-w-md">
    <!-- Register Card -->
    <div class="card p-8 sm:p-10 relative shadow-md">
        <!-- Logo & Header -->
        <div class="text-center mb-8">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>
            <h2 class="mt-6 text-xl font-bold text-ld">
                <?= esc(lang('Auth.register')) ?>
            </h2>
            <p class="mt-1 text-xs text-muted">
                <?= esc(lang('UserMng.auth_page.register_subtitle', [$regSiteTitle])) ?>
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

        <!-- Register Form -->
        <form
            action="<?= esc((string) url_to('register'), 'attr') ?>"
            method="post"
            class="space-y-4"
            x-data="{ showPass: false, showConfirmPass: false, password: '', passwordConfirm: '', submitting: false }"
            @submit="if (submitting || password !== passwordConfirm) { $event.preventDefault(); return; } submitting = true"
        >
            <?= csrf_field() ?>

            <!-- Username -->
            <div>
                <label for="username" class="form-label text-xs uppercase tracking-wider mb-2">
                    <?= esc(lang('Auth.username')) ?>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                        <i class="pi pi-user text-sm"></i>
                    </span>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        inputmode="text"
                        autocomplete="username"
                        minlength="3"
                        maxlength="30"
                        pattern="[a-zA-Z0-9\.]+"
                        placeholder="<?= esc(lang('UserMng.auth_page.username_placeholder'), 'attr') ?>"
                        value="<?= esc(old('username'), 'attr') ?>"
                        required
                        class="form-control pl-10 pr-4 py-2.5 text-sm"
                    >
                </div>
            </div>

            <!-- Email -->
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
                        value="<?= esc(old('email'), 'attr') ?>"
                        required
                        class="form-control pl-10 pr-4 py-2.5 text-sm"
                    >
                </div>
            </div>

            <!-- Password -->
            <div>
                <label for="password" class="form-label text-xs uppercase tracking-wider mb-2">
                    <?= esc(lang('Auth.password')) ?>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                        <i class="pi pi-lock text-sm"></i>
                    </span>
                    <input
                        :type="showPass ? 'text' : 'password'"
                        id="password"
                        name="password"
                        x-model="password"
                        inputmode="text"
                        autocomplete="new-password"
                        minlength="8"
                        maxlength="72"
                        placeholder="••••••••"
                        required
                        class="form-control pl-10 pr-10 py-2.5 text-sm"
                    >
                    <button
                        type="button"
                        @click="showPass = !showPass"
                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-muted hover:text-ld cursor-pointer"
                        :title="showPass ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
                        :aria-label="showPass ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
                    >
                        <i class="pi" :class="showPass ? 'pi-eye-slash' : 'pi-eye'"></i>
                    </button>
                </div>
                <p class="mt-1.5 text-xs text-muted leading-relaxed"><?= esc(lang('App.password_requirements')) ?></p>
            </div>

            <!-- Password Confirm -->
            <div>
                <label for="password_confirm" class="form-label text-xs uppercase tracking-wider mb-2">
                    <?= esc(lang('Auth.passwordConfirm')) ?>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                        <i class="pi pi-lock text-sm"></i>
                    </span>
                    <input
                        :type="showConfirmPass ? 'text' : 'password'"
                        id="password_confirm"
                        name="password_confirm"
                        x-model="passwordConfirm"
                        inputmode="text"
                        autocomplete="new-password"
                        minlength="8"
                        maxlength="72"
                        placeholder="••••••••"
                        required
                        class="form-control pl-10 pr-10 py-2.5 text-sm"
                    >
                    <button
                        type="button"
                        @click="showConfirmPass = !showConfirmPass"
                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-muted hover:text-ld cursor-pointer"
                        :title="showConfirmPass ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
                        :aria-label="showConfirmPass ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
                    >
                        <i class="pi" :class="showConfirmPass ? 'pi-eye-slash' : 'pi-eye'"></i>
                    </button>
                </div>
                <p x-show="passwordConfirm !== '' && password !== passwordConfirm" x-cloak class="mt-1.5 text-xs font-medium text-error">
                    <?= esc(lang('UserMng.addmodul.password_confirm_matches')) ?>
                </p>
            </div>

            <!-- Official CI4 Event Point (`auth.register_form`): Injects KVKK Privacy Notice & Mandatory Terms Consent Checkbox when LegalMng is active -->
            <?= $authRegisterFormHtml ?>

            <!-- Submit Button -->
            <button type="submit" :disabled="submitting || (passwordConfirm !== '' && password !== passwordConfirm)" class="btn w-full mt-4 py-3 px-4 font-semibold text-sm">
                <i class="pi pi-user-plus text-sm"></i>
                <span><?= esc(lang('Auth.register')) ?></span>
            </button>
        </form>

        <?php if ($showGoogleRegister) : ?>
            <div class="my-5 flex items-center gap-3">
                <div class="h-px flex-1 bg-bordergray dark:bg-darkborder"></div>
                <span class="text-xs font-medium text-muted uppercase tracking-wider"><?= esc(lang('UserMng.google_auth.or_divider')) ?></span>
                <div class="h-px flex-1 bg-bordergray dark:bg-darkborder"></div>
            </div>
            <a href="<?= esc(site_url('auth/google'), 'attr') ?>" class="btn-outline w-full py-3 px-4 font-semibold text-sm">
                <i class="pi pi-google text-sm"></i>
                <span><?= esc(lang('UserMng.google_auth.continue_with_google')) ?></span>
            </a>
        <?php endif ?>

        <!-- Login Link -->
        <div class="mt-6 pt-6 border-t border-ld text-center">
            <span class="text-xs text-muted">
                <?= esc(lang('Auth.haveAccount')) ?>
                <a href="<?= esc((string) $loginHref, 'attr') ?>" class="font-semibold text-primary hover:text-primaryemphasis ml-1">
                    <?= esc(lang('Auth.login')) ?>
                </a>
            </span>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
