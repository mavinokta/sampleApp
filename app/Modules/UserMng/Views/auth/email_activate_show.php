<?= $this->extend(config('Auth')->views['layout']) ?>

<?= $this->section('title') ?><?= esc(lang('Auth.emailActivateTitle')) ?><?= $this->endSection() ?>

<?= $this->section('main') ?>
<?php
/**
 * UserMng Email Activation View (`auth/email_activate_show.php`)
 *
 * - Called By : `CodeIgniter\Shield\Authentication\Actions\EmailActivator::show()`
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<div class="w-full max-w-md">
    <div class="card p-8 sm:p-10 relative shadow-md">
        <!-- Logo & Header -->
        <div class="text-center mb-8">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>

            <div class="section-icon-box-success w-12 h-12 mx-auto mt-6 text-xl">
                <i class="pi pi-check-square"></i>
            </div>

            <h2 class="mt-4 text-xl font-bold text-ld">
                <?= esc(lang('Auth.emailActivateTitle')) ?>
            </h2>
            <p class="mt-1.5 text-xs text-muted leading-relaxed max-w-xs mx-auto">
                <?= esc(lang('UserMng.auth_page.activate_subtitle')) ?>
            </p>
        </div>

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

        <form action="<?= esc((string) url_to('auth-action-verify'), 'attr') ?>" method="post" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault(); return; } submitting = true" class="space-y-4">
            <?= csrf_field() ?>

            <div>
                <label for="floatingTokenInput" class="form-label text-xs uppercase tracking-wider mb-2 text-center">
                    <?= esc(lang('UserMng.auth_page.code_label')) ?>
                </label>
                <input
                    type="text"
                    id="floatingTokenInput"
                    name="token"
                    placeholder="000000"
                    minlength="6"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]*"
                    autocomplete="one-time-code"
                    value="<?= esc(old('token'), 'attr') ?>"
                    autofocus
                    required
                    class="form-control px-4 py-3 text-center text-lg tracking-widest font-mono font-bold"
                >
            </div>

            <button type="submit" :disabled="submitting" class="btn w-full mt-2 py-3 px-4 font-semibold text-sm">
                <i :class="submitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-sm"></i>
                <span><?= esc(lang('Auth.confirm')) ?></span>
            </button>
        </form>

        <div class="mt-6 pt-6 border-t border-ld text-center">
            <a href="<?= esc((string) url_to('logout'), 'attr') ?>" class="inline-flex items-center gap-2 text-xs font-semibold text-primary hover:text-primaryemphasis">
                <i class="pi pi-arrow-left text-xs"></i>
                <span><?= esc(lang('Auth.backToLogin')) ?></span>
            </a>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
