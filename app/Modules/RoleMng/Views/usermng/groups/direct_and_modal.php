<?php
/**
 * RoleMng — Direct Permissions Tab, Audit Trail Tab, Group Members Modal & Confirm Modal (`usermng/groups/direct_and_modal.php`)
 *
 * - Included By : `app/Modules/RoleMng/Views/usermng/groups/index.php`
 * - Engine      : Pure HTML + Alpine.js
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<!-- TAB 2: Direct Per-User Permission Overrides -->
<div x-show="activeTab === 'direct'" x-cloak class="card card-body p-6 space-y-5">
    <div class="page-header border-b border-ld pb-4">
        <div class="flex items-center gap-3 min-w-0">
            <div class="section-icon-box-warning"><i class="pi pi-user-plus text-base"></i></div>
            <div class="min-w-0">
                <h2 class="section-title"><?= esc(lang('RoleMng.direct_heading')) ?></h2>
                <p class="section-subtitle mt-0.5"><?= esc(lang('RoleMng.direct_subtitle')) ?></p>
            </div>
        </div>
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 shrink-0">
            <div class="relative w-full sm:w-64">
                <i class="pi pi-search input-icon-left"></i>
                <input
                    x-model="directSearchQuery"
                    type="text"
                    maxlength="100"
                    aria-label="<?= esc(lang('RoleMng.search_direct_placeholder'), 'attr') ?>"
                    placeholder="<?= esc(lang('RoleMng.search_direct_placeholder'), 'attr') ?>"
                    class="form-control pl-9 pr-7 py-2 text-xs"
                />
                <button
                    x-show="directSearchQuery"
                    type="button"
                    @click="directSearchQuery = ''"
                    aria-label="<?= esc(lang('RoleMng.clear_all'), 'attr') ?>"
                    class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
                >
                    <i class="pi pi-times"></i>
                </button>
            </div>
            <nav class="sub-tab-bar" role="tablist">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="directFilterMode === 'all'"
                    @click="directFilterMode = 'all'"
                    :class="directFilterMode === 'all' ? 'sub-tab-item-active' : ''"
                    class="sub-tab-item"
                ><?= esc(lang('RoleMng.filter_all')) ?></button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="directFilterMode === 'extra'"
                    @click="directFilterMode = 'extra'"
                    :class="directFilterMode === 'extra' ? 'sub-tab-item-active' : ''"
                    class="sub-tab-item"
                ><?= esc(lang('RoleMng.filter_extra_only')) ?></button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="directFilterMode === 'redundant'"
                    @click="directFilterMode = 'redundant'"
                    :class="directFilterMode === 'redundant' ? 'sub-tab-item-active' : ''"
                    class="sub-tab-item"
                ><?= esc(lang('RoleMng.filter_redundant_only')) ?></button>
            </nav>
        </div>
    </div>

    <div x-show="!canViewDetails" x-cloak class="alert-info items-center text-xs">
        <i class="pi pi-info-circle text-sm shrink-0"></i>
        <span><?= esc(lang('RoleMng.view_details_restricted')) ?></span>
    </div>

    <div x-show="canViewDetails" class="overflow-x-auto rounded-md border border-ld">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="table-header-row">
                    <th class="py-3.5 px-4"><?= esc(lang('RoleMng.col_user')) ?></th>
                    <th class="py-3.5 px-4"><?= esc(lang('RoleMng.col_roles')) ?></th>
                    <th class="py-3.5 px-4"><?= esc(lang('RoleMng.col_direct_perms')) ?></th>
                    <th class="py-3.5 px-4 text-right w-28"><?= esc(lang('RoleMng.col_actions')) ?></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
                <tr x-show="filteredDirectUsers.length === 0">
                    <td colspan="4" class="empty-state"><?= esc(lang('RoleMng.direct_empty')) ?></td>
                </tr>
                <template x-for="dUser in filteredDirectUsers" :key="dUser.id">
                    <tr class="table-row bg-white dark:bg-dark">
                        <td class="py-3.5 px-4 align-top">
                            <div class="font-bold text-ld" x-text="dUser.full_name || dUser.username"></div>
                            <div class="font-mono text-muted mt-0.5" x-text="'@' + dUser.username + (dUser.email ? ' · ' + dUser.email : '')"></div>
                        </td>
                        <td class="py-3.5 px-4 align-top">
                            <div class="flex flex-wrap gap-1">
                                <template x-for="gName in (dUser.groups || [])" :key="gName">
                                    <span class="badge-primary font-mono" x-text="'@' + gName"></span>
                                </template>
                            </div>
                        </td>
                        <td class="py-3.5 px-4 align-top">
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="dPerm in (dUser.permissions || [])" :key="dPerm.key">
                                    <div
                                        :class="dPerm.redundant ? 'bg-lightwarning dark:bg-darkwarning border-warning/40 text-warningemphasis dark:text-warning' : 'bg-lightprimary border-primary/20 text-primary'"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border text-xs"
                                    >
                                        <span class="font-mono font-bold" x-text="dPerm.key"></span>
                                        <span
                                            :title="dPerm.redundant ? '<?= esc(lang('RoleMng.badge_redundant_hint'), 'js') ?>' : ''"
                                            class="opacity-80"
                                            x-text="'(' + (dPerm.redundant ? '<?= esc(lang('RoleMng.badge_redundant'), 'js') ?>' : '<?= esc(lang('RoleMng.badge_extra'), 'js') ?>') + ')'"
                                        ></span>
                                        <button
                                            x-show="Boolean(dPerm.can_revoke)"
                                            type="button"
                                            @click="requestRevokeDirectPermission(dUser, dPerm.key)"
                                            title="<?= esc(lang('RoleMng.revoke_perm_btn'), 'attr') ?>"
                                            aria-label="<?= esc(lang('RoleMng.revoke_perm_btn'), 'attr') ?>"
                                            class="ml-0.5 hover:text-error transition-colors cursor-pointer p-0.5"
                                        >
                                            <i class="pi pi-times text-xs"></i>
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </td>
                        <td class="py-3.5 px-4 text-right align-top whitespace-nowrap">
                            <div class="table-actions">
                                <a
                                    x-show="Boolean(dUser.can_view_user)"
                                    :href="urls.userEditBase + '/' + dUser.id"
                                    title="<?= esc(lang('RoleMng.go_to_user_btn'), 'attr') ?>"
                                    aria-label="<?= esc(lang('RoleMng.go_to_user_btn'), 'attr') ?>"
                                    class="btn-action-edit"
                                >
                                    <i class="pi pi-user-edit text-xs"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</div>

<!-- TAB 3: Role & Permission Audit Trail -->
<div x-show="activeTab === 'audit'" x-cloak class="card card-body p-6 space-y-5">
    <div class="page-header border-b border-ld pb-4">
        <div class="flex items-center gap-3 min-w-0">
            <div class="section-icon-box-secondary"><i class="pi pi-history text-base"></i></div>
            <div class="min-w-0">
                <h2 class="section-title"><?= esc(lang('RoleMng.audit_heading')) ?></h2>
                <p class="section-subtitle mt-0.5"><?= esc(lang('RoleMng.audit_subtitle')) ?></p>
            </div>
        </div>
    </div>

    <div x-show="!canViewDetails" x-cloak class="alert-info items-center text-xs">
        <i class="pi pi-info-circle text-sm shrink-0"></i>
        <span><?= esc(lang('RoleMng.view_details_restricted')) ?></span>
    </div>

    <div x-show="canViewDetails && auditHistory.length === 0" class="empty-state">
        <?= esc(lang('RoleMng.audit_empty')) ?>
    </div>

    <div x-show="canViewDetails && auditHistory.length > 0" class="timeline-list">
        <template x-for="(log, idx) in auditHistory" :key="log.id || idx">
            <div class="timeline-card">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span :class="auditBadgeClass(log.action)" x-text="log.action"></span>
                        <span class="text-xs font-mono font-semibold text-ld" x-text="'@' + (log.username || '<?= esc(lang('RoleMng.audit_system_user'), 'js') ?>')"></span>
                    </div>
                    <span class="text-xs font-mono text-muted" x-text="formatDateTR(log.created_at)"></span>
                </div>
                <template x-for="(diff, field) in ((log.details && log.details.changes) ? log.details.changes : {})" :key="field">
                    <div class="diff-row">
                        <span class="font-semibold text-ld" x-text="field + ':'"></span>
                        <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono" x-text="formatAuditDiffValue(diff, 'old')"></span>
                        <i class="pi pi-arrow-right text-xs text-muted"></i>
                        <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono font-semibold" x-text="formatAuditDiffValue(diff, 'new')"></span>
                    </div>
                </template>
            </div>
        </template>
    </div>
</div>

<!-- Group Members Modal -->
<template x-teleport="body">
    <div x-show="membersModal.open" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="!confirmModal.open && (membersModal.open = false)" @click.self="membersModal.open = false" class="modal-backdrop">
        <div class="modal-card max-w-3xl w-full p-6 space-y-4">
            <div class="page-header border-b border-ld pb-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="section-icon-box"><i class="pi pi-users text-base"></i></div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-ld truncate" x-text="(membersModal.group ? (membersModal.group.title || membersModal.group.name) : '') + ' — <?= esc(lang('RoleMng.members_modal_title'), 'js') ?>'"></h3>
                        <p class="text-xs font-mono text-muted" x-text="membersModal.group ? ('@' + membersModal.group.name + ' · ' + filteredMembers.length + ' <?= esc(lang('RoleMng.person_sfx'), 'js') ?>') : ''"></p>
                    </div>
                </div>
                <button type="button" @click="membersModal.open = false" aria-label="<?= esc(lang('RoleMng.cancel_btn'), 'attr') ?>" class="text-muted hover:text-ld p-1.5 cursor-pointer">
                    <i class="pi pi-times text-sm"></i>
                </button>
            </div>

            <div class="relative">
                <i class="pi pi-search input-icon-left"></i>
                <input
                    x-model="membersModal.search"
                    type="text"
                    maxlength="100"
                    aria-label="<?= esc(lang('RoleMng.search_member_placeholder'), 'attr') ?>"
                    placeholder="<?= esc(lang('RoleMng.search_member_placeholder'), 'attr') ?>"
                    class="form-control pl-9 pr-7 py-2 text-xs"
                />
                <button
                    x-show="membersModal.search"
                    type="button"
                    @click="membersModal.search = ''"
                    aria-label="<?= esc(lang('RoleMng.clear_all'), 'attr') ?>"
                    class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
                >
                    <i class="pi pi-times"></i>
                </button>
            </div>

            <div x-show="membersModal.loading" class="py-8 text-center text-xs text-muted">
                <i class="pi pi-spin pi-spinner mr-1.5"></i>
                <span><?= esc(lang('RoleMng.loading_members')) ?></span>
            </div>

            <div x-show="!membersModal.loading" class="max-h-96 overflow-y-auto divide-y divide-border dark:divide-darkborder rounded-md border border-ld">
                <div x-show="filteredMembers.length === 0" class="empty-state">
                    <?= esc(lang('RoleMng.members_modal_empty')) ?>
                </div>
                <template x-for="member in filteredMembers" :key="member.id">
                    <div class="p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-dark">
                        <div class="min-w-0 space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="text-xs font-bold text-ld" x-text="member.full_name || member.username"></span>
                                <span class="font-mono text-xs text-muted" x-text="'@' + member.username"></span>
                                <span :class="member.active ? 'badge-success' : 'badge-neutral'" x-text="member.active ? '<?= esc(lang('RoleMng.status_active'), 'js') ?>' : '<?= esc(lang('RoleMng.status_passive'), 'js') ?>'"></span>
                            </div>
                            <div class="text-xs text-muted flex items-center gap-3 flex-wrap">
                                <span x-show="member.email" x-text="member.email"></span>
                                <span x-show="member.assigned_at" x-text="'<?= esc(lang('RoleMng.assigned_at_col'), 'js') ?>: ' + String(member.assigned_at).slice(0, 10)"></span>
                            </div>
                        </div>
                        <div class="table-actions shrink-0">
                            <a
                                x-show="Boolean(member.can_view_user)"
                                :href="urls.userEditBase + '/' + member.id"
                                title="<?= esc(lang('RoleMng.go_to_user_btn'), 'attr') ?>"
                                aria-label="<?= esc(lang('RoleMng.go_to_user_btn'), 'attr') ?>"
                                class="btn-action-edit"
                            >
                                <i class="pi pi-user-edit text-xs"></i>
                            </a>
                            <button
                                x-show="member.can_remove"
                                type="button"
                                @click="requestRemoveGroupMember(member)"
                                title="<?= esc(lang('RoleMng.remove_from_group_btn'), 'attr') ?>"
                                aria-label="<?= esc(lang('RoleMng.remove_from_group_btn'), 'attr') ?>"
                                class="btn-action-delete"
                            >
                                <i class="pi pi-user-minus text-xs"></i>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>

<!-- Confirmation Modal -->
<template x-teleport="body">
    <div x-show="confirmModal.open" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="confirmModal.open && !confirmModal.busy && (confirmModal.open = false)" @click.self="!confirmModal.busy && (confirmModal.open = false)" class="modal-backdrop">
        <div class="modal-card max-w-md w-full p-6 space-y-4">
            <div class="flex items-start gap-3">
                <div class="section-icon-box-error shrink-0"><i class="pi pi-exclamation-triangle text-base"></i></div>
                <div class="space-y-1">
                    <h3 class="text-sm font-bold text-ld" x-text="confirmModal.title"></h3>
                    <p class="text-xs text-muted leading-relaxed" x-text="confirmModal.desc"></p>
                    <div class="text-xs font-mono font-bold text-primary pt-1" x-text="confirmModal.detail"></div>
                </div>
            </div>
            <div class="form-actions">
                <button type="button" @click="confirmModal.open = false" :disabled="confirmModal.busy" class="btn-outline">
                    <span><?= esc(lang('RoleMng.cancel_btn')) ?></span>
                </button>
                <button type="button" @click="executeConfirmAction()" :disabled="confirmModal.busy" class="btn-error">
                    <i :class="confirmModal.busy ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
                    <span x-text="confirmModal.confirmLabel || '<?= esc(lang('RoleMng.confirm_btn'), 'js') ?>'"></span>
                </button>
            </div>
        </div>
    </div>
</template>

<!-- Sudo Mode Confirmation Modal (`428 SUDO_REQUIRED`) -->
<template x-teleport="body">
    <div x-show="sudoModal.open" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="sudoModal.open && !saving && (sudoModal.open = false)" @click.self="!saving && (sudoModal.open = false)" class="modal-backdrop">
        <div class="modal-card max-w-md p-6 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
                    <div>
                        <h3 class="text-base font-bold text-ld"><?= esc(lang('App.sudo.title')) ?></h3>
                        <p class="text-xs text-muted mt-0.5"><?= esc(lang('App.sudo.desc')) ?></p>
                    </div>
                </div>
                <button type="button" @click="sudoModal.open = false" aria-label="<?= esc(lang('RoleMng.cancel_btn'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer">
                    <i class="pi pi-times text-base"></i>
                </button>
            </div>
            <div @keydown.enter.prevent="sudoModal.password.trim() ? saveGroup(sudoModal.password) : (sudoModal.error = '<?= esc(lang('App.sudo.required'), 'js') ?>')" class="space-y-4">
                <div>
                    <label for="rolemng-sudo-pwd" class="form-label"><?= esc(lang('Settings.sec_policy.sudo_password_label')) ?></label>
                    <input id="rolemng-sudo-pwd" type="password" maxlength="72" x-model="sudoModal.password" autocomplete="current-password" class="form-control text-sm">
                    <p x-show="sudoModal.error !== ''" x-cloak class="form-error mt-1" x-text="sudoModal.error"></p>
                </div>
                <div class="form-actions">
                    <button type="button" @click="sudoModal.open = false" :disabled="saving" class="btn-outline">
                        <span><?= esc(lang('RoleMng.cancel_btn')) ?></span>
                    </button>
                    <button type="button" @click="sudoModal.password.trim() ? saveGroup(sudoModal.password) : (sudoModal.error = '<?= esc(lang('App.sudo.required'), 'js') ?>')" :disabled="saving" class="btn">
                        <i :class="saving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
                        <span><?= esc(lang('App.sudo.confirm_btn')) ?></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
