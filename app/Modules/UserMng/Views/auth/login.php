<?= $this->extend(config('Auth')->views['layout']) ?>

<?= $this->section('title') ?><?= esc(lang('Auth.login')) ?><?= $this->endSection() ?>

<?= $this->section('main') ?>
<?php
/**
 * UserMng Login View (`auth/login.php`)
 *
 * - Called By : `CodeIgniter\Shield\Controllers\LoginController::loginView()`
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null              $allowMagicLinkLogins
 * @var bool|null              $allowRemembering
 * @var bool|null              $allowReg
 * @var string|null            $forgotHref
 * @var string|null            $registerHref
 */
$sessionConfig        = (array) (setting('Auth.sessionConfig') ?? []);
$allowMagicLinkLogins = (bool) ($allowMagicLinkLogins ?? (setting('Auth.allowMagicLinkLogins') ?? false));
$allowRemembering     = (bool) ($allowRemembering ?? ($sessionConfig['allowRemembering'] ?? false));
$allowReg             = (bool) ($allowReg ?? (setting('Site.allowRegistration') ?? setting('Auth.allowRegistration') ?? true));
$allowGoogleLogin     = (bool) (setting('Site.allowGoogleLogin') ?? setting('Auth.allowGoogleLogin') ?? true);
$showGoogleLogin      = $allowGoogleLogin && trim((string) view_cell('Modules\ThemeMng\Libraries\LayoutViewData::renderGoogleOAuthReady')) === '1';
$forgotHref           = (string) ($forgotHref ?? url_to('magic-link'));
$registerHref         = (string) ($registerHref ?? url_to('register'));
?>
<div class="w-full max-w-md">
    <!-- Login Card -->
    <div class="card p-8 sm:p-10 relative shadow-md">
        <!-- Logo & Header -->
        <div class="text-center mb-8">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>
            <h2 class="mt-6 text-xl font-bold text-ld">
                <?= esc(lang('Auth.login')) ?>
            </h2>
            <p class="mt-1 text-xs text-muted">
                <?= esc(lang('UserMng.auth_page.login_subtitle')) ?>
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
        <form action="<?= esc((string) url_to('login'), 'attr') ?>" method="post" class="space-y-4" x-data="{ showPass: false, submitting: false }" @submit="if (submitting) { $event.preventDefault(); return; } submitting = true">
            <?= csrf_field() ?>

            <!-- Email / Username Input -->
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

            <!-- Password Input -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <label for="password" class="form-label text-xs uppercase tracking-wider mb-0">
                        <?= esc(lang('Auth.password')) ?>
                    </label>
                    <?php if (! empty($allowMagicLinkLogins)) : ?>
                        <a href="<?= esc((string) $forgotHref, 'attr') ?>" class="text-xs font-medium text-primary hover:text-primaryemphasis">
                            <?= esc(lang('Auth.forgotPassword')) ?>
                        </a>
                    <?php endif ?>
                </div>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                        <i class="pi pi-lock text-sm"></i>
                    </span>
                    <input
                        :type="showPass ? 'text' : 'password'"
                        id="password"
                        name="password"
                        inputmode="text"
                        autocomplete="current-password"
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
            </div>

            <!-- Remember Me -->
            <?php if (! empty($allowRemembering)): ?>
                <div class="flex items-center pt-1">
                    <input
                        type="checkbox"
                        id="remember"
                        name="remember"
                        <?php if (old('remember')): ?> checked<?php endif ?>
                        class="form-check-input"
                    >
                    <label for="remember" class="ml-2 block text-xs text-ld cursor-pointer">
                        <?= esc(lang('Auth.rememberMe')) ?>
                    </label>
                </div>
            <?php endif; ?>

            <!-- Submit Button -->
            <button type="submit" :disabled="submitting" class="btn w-full mt-4 py-3 px-4 font-semibold text-sm">
                <i :class="submitting ? 'pi pi-spin pi-spinner' : 'pi pi-sign-in'" class="text-sm"></i>
                <span><?= esc(lang('Auth.login')) ?></span>
            </button>
        </form>

        <?php if ($showGoogleLogin) : ?>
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

        <!-- Register Link -->
        <?php if (! empty($allowReg)) : ?>
            <div class="mt-6 pt-6 border-t border-ld text-center">
                <span class="text-xs text-muted">
                    <?= esc(lang('Auth.needAccount')) ?>
                    <a href="<?= esc((string) $registerHref, 'attr') ?>" class="font-semibold text-primary hover:text-primaryemphasis ml-1">
                        <?= esc(lang('Auth.register')) ?>
                    </a>
                </span>
            </div>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>
