<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('UserMng.new_user')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * UserMng — Dual-Engine View Template (`usermng/add/index.php`)
 *
 * - Vue Mode  : Includes `usermng/add/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js view
 *
 * - Called By : `Modules\UserMng\Controllers\*Controller`
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $frontendEngine
 * @var string                 $viewFolder
 * @var string                 $subViewFolder
 * @var string|null            $siteTitle
 * @var array<string, mixed>|null $groups
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\UserMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
        $oldActive         = old('active', '1');
        $initialActive     = ((string) $oldActive !== '0');
        $firstGroupKey     = (is_array($groups ?? null) && $groups !== []) ? (string) array_key_first($groups) : 'user';
        $oldGroup          = old('group', $firstGroupKey);
        $groupDescriptions = [];
        foreach ((is_array($groups ?? null) ? $groups : []) as $gk => $gi) {
            if (is_array($gi) && ! empty($gi['description'])) {
                $groupDescriptions[(string) $gk] = (string) $gi['description'];
            }
        }
    ?>
    <div
        class="py-4 space-y-6 text-ld select-text"
        x-data="userMngAddApp(<?= $initialActive ? 'true' : 'false' ?>, '<?= esc((string) $oldGroup, 'js') ?>')"
        data-group-descriptions="<?= esc((string) json_encode($groupDescriptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), 'attr') ?>"
    >
        <!-- Flash Notifications -->
        <?php if (session('errors')): ?>
            <div class="alert-error flex-col items-start gap-1">
                <div class="flex items-center gap-2 font-semibold text-sm">
                    <i class="pi pi-exclamation-circle"></i>
                    <span><?= esc(lang('App.status.error')) ?></span>
                </div>
                <ul class="list-disc list-inside text-xs pl-7 space-y-0.5">
                    <?php foreach ((array) session('errors') as $error): ?>
                        <li><?= esc($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php elseif (session('error')): ?>
            <div class="alert-error text-xs font-semibold">
                <i class="pi pi-exclamation-circle"></i>
                <span><?= esc(session('error')) ?></span>
            </div>
        <?php endif; ?>

        <div x-show="ajaxError !== ''" x-cloak class="alert-error text-xs font-semibold">
            <i class="pi pi-exclamation-circle"></i>
            <span x-text="ajaxError"></span>
        </div>

        <!-- Page Header & Action Bar -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-user-plus text-base"></i></div>
                    <span><?= esc(lang('UserMng.new_user')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('App.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li><a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('UserMng.module_name')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('UserMng.new_user')) ?></li>
                    </ol>
                </nav>
            </div>

            <div class="flex items-center gap-2">
                <a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="btn-outline">
                    <i class="pi pi-arrow-left text-xs"></i>
                    <span><?= esc(lang('App.action.back')) ?></span>
                </a>
            </div>
        </div>

        <!-- Add Form Container -->
        <div class="card card-body">
            <form id="userAddForm" x-ref="userAddForm" action="<?= esc(site_url('usermng/add/save'), 'attr'); ?>" method="post" @submit.prevent="submitForm()" class="space-y-6">
                <?= csrf_field(); ?>
                <input type="hidden" name="active" :value="isActive ? 1 : 0">
                <input type="hidden" name="sudo_password" :value="sudoModal.password">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Column 1: Account Details -->
                    <div class="space-y-4">
                        <h3 class="text-sm font-bold text-ld border-b border-ld pb-2 flex items-center gap-2">
                            <i class="pi pi-user text-primary text-xs"></i>
                            <span><?= esc(lang('UserMng.basic_info_title')) ?></span>
                        </h3>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="form-label text-xs"><?= esc(lang('UserMng.name')) ?> <span class="text-error">*</span></label>
                                <input type="text" name="first_name" minlength="2" maxlength="50" value="<?= esc(old('first_name'), 'attr') ?>" placeholder="<?= esc(lang('UserMng.name'), 'attr') ?>" required class="form-control text-xs">
                            </div>
                            <div class="space-y-1">
                                <label class="form-label text-xs"><?= esc(lang('UserMng.lastName')) ?> <span class="text-error">*</span></label>
                                <input type="text" name="last_name" minlength="2" maxlength="50" value="<?= esc(old('last_name'), 'attr') ?>" placeholder="<?= esc(lang('UserMng.lastName'), 'attr') ?>" required class="form-control text-xs">
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label class="form-label text-xs"><?= esc(lang('UserMng.username')) ?> <span class="text-error">*</span></label>
                            <input type="text" name="username" minlength="3" maxlength="30" pattern="[a-zA-Z0-9\.]+" value="<?= esc(old('username'), 'attr') ?>" placeholder="<?= esc(lang('UserMng.auth_page.username_placeholder'), 'attr') ?>" class="form-control text-xs" required>
                        </div>

                        <div class="space-y-1">
                            <label class="form-label text-xs"><?= esc(lang('UserMng.email')) ?> <span class="text-error">*</span></label>
                            <input type="email" name="email" maxlength="254" value="<?= esc(old('email'), 'attr') ?>" placeholder="<?= esc(lang('UserMng.email'), 'attr') ?>" class="form-control text-xs" required>
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs text-muted"><?= esc(lang('UserMng.min_8_chars_placeholder')) ?></span>
                                <div class="flex items-center gap-1.5">
                                    <button type="button" @click="generatePassword()" class="btn-outline-sm text-xs">
                                        <i class="pi pi-key text-xs"></i>
                                        <span><?= esc(lang('UserMng.generate_password_btn')) ?></span>
                                    </button>
                                    <button type="button" x-show="password !== ''" x-cloak @click="copyPassword()" class="btn-outline-sm text-xs">
                                        <i :class="passwordCopied ? 'pi pi-check text-success' : 'pi pi-copy'" class="text-xs"></i>
                                        <span x-text="passwordCopied ? '<?= esc(lang('UserMng.password_copied'), 'js') ?>' : '<?= esc(lang('UserMng.copy_password_btn'), 'js') ?>'"></span>
                                    </button>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <label class="form-label text-xs"><?= esc(lang('UserMng.password')) ?> <span class="text-error">*</span></label>
                                    <div class="relative">
                                        <input :type="showPassword ? 'text' : 'password'" name="password" x-model="password" placeholder="••••••••" minlength="8" maxlength="72" class="form-control pr-9 text-xs" required>
                                        <button type="button" @click="showPassword = !showPassword" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1" :title="showPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'" :aria-label="showPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'">
                                            <i :class="showPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="space-y-1">
                                    <label class="form-label text-xs"><?= esc(lang('UserMng.password_confirm')) ?> <span class="text-error">*</span></label>
                                    <div class="relative">
                                        <input :type="showPassword ? 'text' : 'password'" name="password_confirm" x-model="passwordConfirm" placeholder="••••••••" minlength="8" maxlength="72" class="form-control pr-9 text-xs" required>
                                        <button type="button" @click="showPassword = !showPassword" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1" :title="showPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'" :aria-label="showPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'">
                                            <i :class="showPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <p x-show="passwordConfirm !== '' && password !== passwordConfirm" x-cloak class="text-xs font-medium text-error"><?= esc(lang('UserMng.addmodul.password_confirm_matches')) ?></p>
                            <p class="text-xs text-muted leading-relaxed"><?= esc(lang('App.password_requirements')) ?></p>
                        </div>
                    </div>

                    <!-- Column 2: Permissions & Role -->
                    <div class="space-y-4">
                        <h3 class="text-sm font-bold text-ld border-b border-ld pb-2 flex items-center gap-2">
                            <i class="pi pi-shield text-primary text-xs"></i>
                            <span><?= esc(lang('UserMng.account_settings')) ?></span>
                        </h3>

                        <div class="space-y-1">
                            <label class="form-label text-xs"><?= esc(lang('UserMng.user_group')) ?></label>
                            <select name="group" x-model="selectedGroup" class="form-select text-xs">
                                <?php if (!empty($groups) && is_array($groups)): ?>
                                    <?php foreach ($groups as $gKey => $gInfo): ?>
                                        <option value="<?= esc($gKey, 'attr') ?>" <?= $oldGroup === (string) $gKey ? 'selected' : '' ?>>
                                            <?= esc(is_array($gInfo) ? ($gInfo['title'] ?? $gKey) : $gKey) ?> (<?= esc((string) $gKey) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="user"><?= esc(lang('UserMng.groups.user.title')) ?> (user)</option>
                                <?php endif; ?>
                            </select>
                            <p x-show="groupDescriptions[selectedGroup]" x-cloak class="text-xs text-muted leading-relaxed pt-0.5" x-text="groupDescriptions[selectedGroup]"></p>
                        </div>

                        <!-- Active Status Toggle (Clickable Label & Card) -->
                        <div @click="isActive = !isActive" class="flex items-center justify-between surface-box cursor-pointer hover:border-primary/40 transition">
                            <div>
                                <span class="text-xs font-bold text-ld block"><?= esc(lang('UserMng.user_account_active')) ?></span>
                                <span class="text-xs text-muted" x-text="isActive ? '<?= esc(lang('UserMng.user_can_login'), 'js') ?>' : '<?= esc(lang('UserMng.user_account_passive'), 'js') ?>'"></span>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="isActive ? 'true' : 'false'"
                                aria-label="<?= esc(lang('UserMng.user_account_active'), 'attr') ?>"
                                :class="isActive ? 'bg-primary' : 'bg-bodytext/40 dark:bg-darkgray'"
                                class="toggle-track"
                            >
                                <span
                                    :class="isActive ? 'ml-5' : 'ml-0'"
                                    class="toggle-thumb"
                                ></span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Bottom Actions -->
                <div class="form-actions">
                    <a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="btn-outline"><?= esc(lang('App.action.cancel')) ?></a>
                    <button type="submit" :disabled="submitting || (passwordConfirm !== '' && password !== passwordConfirm)" class="btn">
                        <i :class="submitting ? 'pi pi-spin pi-spinner' : 'pi pi-user-plus'" class="text-xs"></i>
                        <span><?= esc(lang('UserMng.addmodul.create_user')) ?></span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Sudo Mode Confirmation Modal (`428 SUDO_REQUIRED`) -->
        <template x-teleport="body">
            <div x-show="sudoModal.open" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="sudoModal.open && !submitting && (sudoModal.open = false)" @click.self="!submitting && (sudoModal.open = false)" class="modal-backdrop">
                <div class="modal-card max-w-md p-6 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
                            <div>
                                <h3 class="text-base font-bold text-ld"><?= esc(lang('App.sudo.title')) ?></h3>
                                <p class="text-xs text-muted mt-0.5"><?= esc(lang('App.sudo.desc')) ?></p>
                            </div>
                        </div>
                        <button type="button" @click="sudoModal.open = false" aria-label="<?= esc(lang('App.action.cancel'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer">
                            <i class="pi pi-times text-base"></i>
                        </button>
                    </div>
                    <div @keydown.enter.prevent="confirmAddSudo()" class="space-y-4">
                        <div>
                            <label for="usermng-add-sudo-pwd" class="form-label"><?= esc(lang('Settings.sec_policy.sudo_password_label')) ?></label>
                            <input id="usermng-add-sudo-pwd" type="password" maxlength="72" x-model="sudoModal.password" autocomplete="current-password" class="form-control text-sm">
                            <p x-show="sudoModal.error !== ''" x-cloak class="form-error mt-1" x-text="sudoModal.error"></p>
                        </div>
                        <div class="form-actions">
                            <button type="button" @click="sudoModal.open = false" :disabled="submitting" class="btn-outline">
                                <span><?= esc(lang('App.action.cancel')) ?></span>
                            </button>
                            <button type="button" @click="confirmAddSudo()" :disabled="submitting" class="btn">
                                <i :class="submitting ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
                                <span><?= esc(lang('App.sudo.confirm_btn')) ?></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
    <?= $this->include('Modules\UserMng\Views\usermng\add\script') ?>
<?php endif; ?>

<?= $this->endSection() ?>
