<?php
/**
 * UserMng — Delete User Confirmation Modal View (`usermng/list/delete_modal.php`)
 *
 * - Included By : `Modules\UserMng\Views\usermng\list\index`
 * - State Owner : `userMngListApp` Alpine.js state factory (`usermng/list/script.php`)
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<!-- Delete Confirmation Modal -->
<template x-teleport="body">
    <div
        x-show="deleteModalOpen"
        @keydown.escape.window="if (!deleting) { deleteModalOpen = false }"
        @click.self="if (!deleting) { deleteModalOpen = false }"
        x-transition.opacity
        class="modal-backdrop"
        x-cloak
    >
        <div x-show="deleteModalOpen" x-transition role="dialog" aria-modal="true" class="modal-card max-w-md space-y-5">
            <div class="flex items-start gap-4">
                <div class="section-icon-box-error w-12 h-12 text-xl">
                    <i class="pi pi-exclamation-triangle"></i>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-ld"><?= esc(lang('UserMng.delete_user')) ?></h3>
                    <p class="text-xs text-muted mt-1"><?= esc(lang('UserMng.delete_confirm')) ?></p>
                </div>
            </div>

            <div class="p-3 rounded-xl bg-lightgray/70 dark:bg-darkgray/50 border border-ld font-mono text-xs font-semibold text-ld truncate">
                "<span x-text="deleteTitle"></span>"
            </div>

            <form method="post" :action="deleteUrl" @submit.prevent="submitDelete()" class="form-actions">
                <?= csrf_field() ?>
                <button type="button" :disabled="deleting" @click="deleteModalOpen = false" class="btn-outline w-full sm:w-auto">
                    <?= esc(lang('App.action.cancel')) ?>
                </button>
                <button type="submit" :disabled="!deleteUrl || deleting" class="btn-error w-full sm:w-auto">
                    <i :class="deleting ? 'pi pi-spin pi-spinner' : 'pi pi-trash'" class="text-xs"></i>
                    <span><?= esc(lang('UserMng.delete')) ?></span>
                </button>
            </form>
        </div>
    </div>
</template>

<!-- Sudo Mode Confirmation Modal (`428 SUDO_REQUIRED`) -->
<template x-teleport="body">
    <div x-show="sudoModal.open" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="sudoModal.open && !deleting && (sudoModal.open = false)" @click.self="!deleting && (sudoModal.open = false)" class="modal-backdrop">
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
            <div @keydown.enter.prevent="sudoModal.password.trim() ? submitDelete(sudoModal.password) : (sudoModal.error = '<?= esc(lang('App.sudo.required'), 'js') ?>')" class="space-y-4">
                <div>
                    <label for="usermng-list-sudo-pwd" class="form-label"><?= esc(lang('Settings.sec_policy.sudo_password_label')) ?></label>
                    <input id="usermng-list-sudo-pwd" type="password" maxlength="72" x-model="sudoModal.password" autocomplete="current-password" class="form-control text-sm">
                    <p x-show="sudoModal.error !== ''" x-cloak class="form-error mt-1" x-text="sudoModal.error"></p>
                </div>
                <div class="form-actions">
                    <button type="button" @click="sudoModal.open = false" :disabled="deleting" class="btn-outline">
                        <span><?= esc(lang('App.action.cancel')) ?></span>
                    </button>
                    <button type="button" @click="sudoModal.password.trim() ? submitDelete(sudoModal.password) : (sudoModal.error = '<?= esc(lang('App.sudo.required'), 'js') ?>')" :disabled="deleting" class="btn-error">
                        <i :class="deleting ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
                        <span><?= esc(lang('App.sudo.confirm_btn')) ?></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
