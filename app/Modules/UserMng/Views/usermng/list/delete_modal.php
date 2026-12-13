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

            <form method="post" :action="deleteUrl" @submit="if (deleting) { $event.preventDefault(); return; } deleting = true" class="form-actions">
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
