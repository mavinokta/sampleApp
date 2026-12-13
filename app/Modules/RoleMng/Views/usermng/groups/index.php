<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('RoleMng.title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>


<?php
/**
 * RoleMng — Dual-Engine View Template (`usermng/groups/index.php`)
 *
 * - Vue Mode  : Includes `usermng/groups/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js view + `usermng/groups/script.php`
 *
 * - Called By : `Modules\RoleMng\Controllers\*Controller`
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $frontendEngine
 * @var string                 $viewFolder
 * @var string                 $subViewFolder
 * @var string|null            $siteTitle
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\RoleMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>

    <div
        x-data="roleMngGroupsPage()"
        class="py-4 space-y-6 font-sans text-ld select-text"
    >
        <!-- Floating Toast Container -->
        <div class="fixed top-5 right-5 z-9999 flex flex-col gap-2 max-w-sm pointer-events-none">
            <template x-for="toast in toasts" :key="toast.id">
                <div :class="toastCardClass(toast.type)">
                    <div :class="toastIconBoxClass(toast.type)"><i :class="toastIconName(toast.type)"></i></div>
                    <div class="flex-1 min-w-0 pr-2">
                        <div class="text-xs font-bold text-ld" x-text="toast.title"></div>
                        <div class="text-xs text-muted mt-0.5 leading-snug" x-text="toast.message"></div>
                    </div>
                    <button type="button" @click="removeToast(toast.id)" aria-label="<?= esc(lang('RoleMng.cancel_btn'), 'attr') ?>" class="text-muted hover:text-ld transition-colors p-1 cursor-pointer">
                        <i class="pi pi-times text-xs"></i>
                    </button>
                </div>
            </template>
        </div>

        <!-- Flash Feedback Banners -->
        <?php if ($flashOk = session()->getFlashdata('status') ?? session()->getFlashdata('success')): ?>
        <div class="alert-success items-center text-xs font-bold"><i class="pi pi-check-circle text-base shrink-0"></i><span><?= esc((string) $flashOk) ?></span></div>
        <?php endif; ?>
        <?php if ($flashErr = session()->getFlashdata('error')): ?>
        <div class="alert-error items-center text-xs font-bold"><i class="pi pi-exclamation-triangle text-base shrink-0"></i><span><?= esc((string) $flashErr) ?></span></div>
        <?php endif; ?>

        <!-- Page Header & Action Bar -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-shield text-base"></i></div>
                    <span><?= esc(lang('RoleMng.title')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('App.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li><span><?= esc(lang('RoleMng.manifest.menu_header')) ?></span></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('RoleMng.breadcrumb')) ?></li>
                    </ol>
                </nav>
            </div>
        </div>

        <!-- Stat Metric Cards Bar -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="card card-body p-4 flex items-center justify-between">
                <div>
                    <span class="block text-xs font-semibold text-muted uppercase tracking-wider"><?= esc(lang('RoleMng.defined_role_groups')) ?></span>
                    <span class="text-2xl font-extrabold text-ld mt-1 block font-mono" x-text="groups.length"></span>
                </div>
                <div class="section-icon-box w-12 h-12 text-xl">
                    <i class="pi pi-users"></i>
                </div>
            </div>

            <div class="card card-body p-4 flex items-center justify-between">
                <div>
                    <span class="block text-xs font-semibold text-muted uppercase tracking-wider"><?= esc(lang('RoleMng.system_module_permissions')) ?></span>
                    <span class="text-2xl font-extrabold text-secondary mt-1 block font-mono" x-text="totalPermissionsCount"></span>
                </div>
                <div class="section-icon-box-secondary w-12 h-12 text-xl">
                    <i class="pi pi-key"></i>
                </div>
            </div>

            <div class="card card-body p-4 flex items-center justify-between">
                <div>
                    <span class="block text-xs font-semibold text-muted uppercase tracking-wider"><?= esc(lang('RoleMng.active_assignments')) ?></span>
                    <div class="flex items-baseline gap-2 mt-1">
                        <span class="text-2xl font-extrabold text-successemphasis dark:text-success block font-mono" x-text="uniqueAssignedUsers + ' <?= esc(lang('RoleMng.users_sfx'), 'js') ?>'"></span>
                        <span class="text-xs font-mono text-muted" x-text="'· ' + totalRoleAssignments + ' <?= esc(lang('RoleMng.assignments_sub_sfx'), 'js') ?>'"></span>
                    </div>
                </div>
                <div class="section-icon-box-success w-12 h-12 text-xl">
                    <i class="pi pi-shield"></i>
                </div>
            </div>

            <button
                type="button"
                @click="setActiveTab('direct')"
                class="card card-body p-4 flex items-center justify-between text-left hover:border-warning/60 transition-colors cursor-pointer"
            >
                <div>
                    <span class="block text-xs font-semibold text-muted uppercase tracking-wider"><?= esc(lang('RoleMng.direct_perms_stat')) ?></span>
                    <div class="flex items-baseline gap-2 mt-1">
                        <span class="text-2xl font-extrabold text-warningemphasis dark:text-warning block font-mono" x-text="(directPermissions.summary ? directPermissions.summary.user_count : 0) + ' <?= esc(lang('RoleMng.person_sfx'), 'js') ?>'"></span>
                        <span class="text-xs font-mono text-muted" x-text="'· ' + (directPermissions.summary ? directPermissions.summary.assignment_count : 0) + ' <?= esc(lang('RoleMng.direct_perms_stat_sub'), 'js') ?>'"></span>
                    </div>
                </div>
                <div class="section-icon-box-warning w-12 h-12 text-xl">
                    <i class="pi pi-user-plus"></i>
                </div>
            </button>
        </div>

        <!-- Primary Navigation Tabs -->
        <nav class="tab-bar" role="tablist">
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'matrix'"
                @click="setActiveTab('matrix')"
                :class="activeTab === 'matrix' ? 'tab-item-active' : ''"
                class="tab-item"
            >
                <i class="pi pi-shield text-xs"></i>
                <span><?= esc(lang('RoleMng.tab_matrix')) ?></span>
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'direct'"
                @click="setActiveTab('direct')"
                :class="activeTab === 'direct' ? 'tab-item-active' : ''"
                class="tab-item"
            >
                <i class="pi pi-user-plus text-xs"></i>
                <span><?= esc(lang('RoleMng.tab_direct_perms')) ?></span>
                <span class="badge-warning font-mono" x-text="directPermissions.summary ? directPermissions.summary.assignment_count : 0"></span>
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'audit'"
                @click="setActiveTab('audit')"
                :class="activeTab === 'audit' ? 'tab-item-active' : ''"
                class="tab-item"
            >
                <i class="pi pi-history text-xs"></i>
                <span><?= esc(lang('RoleMng.tab_audit')) ?></span>
                <span class="badge-secondary font-mono" x-text="auditHistory.length"></span>
            </button>
        </nav>

        <!-- TAB 1: Fixed Shield Group Cards & Permission Matrix -->
        <div x-show="activeTab === 'matrix'" class="space-y-6">
        <div class="card card-body p-5 space-y-4">
            <div class="page-header border-b border-ld pb-3">
                <div class="flex items-center gap-2">
                    <i class="pi pi-shield text-primary text-base"></i>
                    <h3 class="text-base font-bold text-ld"><?= esc(lang('RoleMng.shield_groups_heading')) ?></h3>
                    <span class="badge-primary font-mono" x-text="filteredGroups.length + ' <?= esc(lang('RoleMng.group_sfx'), 'js') ?>'"></span>
                </div>

                <div class="relative w-full sm:w-64">
                    <i class="pi pi-search input-icon-left z-10"></i>
                    <input
                        x-model="groupSearchQuery"
                        type="text"
                        maxlength="100"
                        aria-label="<?= esc(lang('RoleMng.search_group_placeholder'), 'attr') ?>"
                        placeholder="<?= esc(lang('RoleMng.search_group_placeholder'), 'attr') ?>"
                        class="form-control pl-9 pr-7 py-2 text-xs"
                    />
                    <button
                        x-show="groupSearchQuery"
                        type="button"
                        @click="groupSearchQuery = ''"
                        aria-label="<?= esc(lang('RoleMng.clear_all'), 'attr') ?>"
                        class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
                    >
                        <i class="pi pi-times"></i>
                    </button>
                </div>
            </div>

            <div x-show="filteredGroups.length === 0" class="empty-state">
                <?= esc(lang('App.no_records')) ?>
            </div>
            <div x-show="filteredGroups.length > 0" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
                <template x-for="group in filteredGroups" :key="group.name">
                    <div
                        role="button"
                        tabindex="0"
                        @click="selectGroup(group)"
                        @keydown.enter.prevent="selectGroup(group)"
                        @keydown.space.prevent="selectGroup(group)"
                        :class="selectedGroup && selectedGroup.name === group.name
                            ? 'border-primary bg-lightprimary text-primary ring-2 ring-primary/30'
                            : 'border-ld bg-white dark:bg-dark text-ld hover:border-primary/40'"
                        class="p-3.5 rounded-md border-2 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1.5 relative overflow-hidden focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary/40"
                    >
                        <div
                            x-show="selectedGroup && selectedGroup.name === group.name"
                            class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-primary text-white flex items-center justify-center text-xs shadow z-10"
                        >
                            <i class="pi pi-check"></i>
                        </div>

                        <div
                            :class="selectedGroup && selectedGroup.name === group.name
                                ? 'bg-primary text-white'
                                : 'bg-lightprimary text-primary border border-primary/20'"
                            class="w-10 h-10 rounded-md flex items-center justify-center text-base shrink-0 transition-colors mt-1"
                        >
                            <i :class="getGroupIcon(group.name)"></i>
                        </div>

                        <span class="text-xs font-bold leading-tight truncate max-w-full" x-text="group.title || group.name"></span>
                        <span class="font-mono text-xs text-muted truncate max-w-full" x-text="'@' + group.name"></span>
                        <div class="flex items-center gap-1 mt-0.5">
                            <button
                                type="button"
                                @click.stop="openGroupMembersModal(group)"
                                :disabled="!canViewDetails"
                                :title="canViewDetails ? '<?= esc(lang('RoleMng.view_members_hint'), 'js') ?>' : '<?= esc(lang('RoleMng.view_details_restricted'), 'js') ?>'"
                                class="badge-success font-mono hover:ring-1 hover:ring-success/50 transition-all cursor-pointer inline-flex items-center gap-1 disabled:opacity-60 disabled:cursor-not-allowed"
                            >
                                <span x-text="(group.user_count || 0) + ' <?= esc(lang('RoleMng.person_sfx'), 'js') ?>'"></span>
                                <i class="pi pi-external-link text-xs"></i>
                            </button>
                            <span class="badge-secondary font-mono" x-text="((groupMatrix[group.name] || []).length) + ' <?= esc(lang('RoleMng.permission_sfx'), 'js') ?>'"></span>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Permission Matrix Editor -->
        <div class="card card-body p-6 space-y-6" x-show="selectedGroup">
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 bg-lightgray dark:bg-darkgray/50 p-4 rounded-md border border-ld">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="section-icon-box-secondary text-base">
                        <i class="pi pi-key"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h4 class="text-sm font-bold text-ld shrink-0"><?= esc(lang('RoleMng.permission_matrix_heading')) ?></h4>
                            <span class="badge-primary font-mono shrink-0" x-text="selectedGroup ? `${selectedGroup.title || selectedGroup.name} (@${selectedGroup.name})` : ''"></span>
                            <span class="badge-success font-mono shrink-0" x-text="`${selectedPermissions.length} / ${totalPermissionsCount} <?= esc(lang('RoleMng.selected_sfx'), 'js') ?>`"></span>
                            <span x-show="isMatrixDirty && canEditSelectedGroup" x-cloak class="badge-warning shrink-0"><?= esc(lang('RoleMng.unsaved_badge')) ?></span>
                            <span x-show="!canEditSelectedGroup" x-cloak class="badge-neutral shrink-0"><i class="pi pi-lock text-xs"></i><span><?= esc(lang('RoleMng.readonly_badge')) ?></span></span>
                        </div>
                        <p class="text-xs text-muted mt-0.5 truncate" x-text="(selectedGroup && selectedGroup.description) || '<?= esc(lang('RoleMng.default_group_desc'), 'js') ?>'"></p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-2.5 shrink-0">
                    <div class="relative w-full sm:w-64">
                        <i class="pi pi-filter input-icon-left z-10"></i>
                        <input
                            x-model="permissionSearchQuery"
                            type="text"
                            maxlength="100"
                            aria-label="<?= esc(lang('RoleMng.search_perm_placeholder'), 'attr') ?>"
                            placeholder="<?= esc(lang('RoleMng.search_perm_placeholder'), 'attr') ?>"
                            class="form-control pl-9 pr-7 py-2 text-xs"
                        />
                        <button
                            x-show="permissionSearchQuery"
                            type="button"
                            @click="permissionSearchQuery = ''"
                            aria-label="<?= esc(lang('RoleMng.clear_all'), 'attr') ?>"
                            class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
                        >
                            <i class="pi pi-times"></i>
                        </button>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto flex-wrap">
                        <button
                            type="button"
                            @click="openGroupMembersModal(selectedGroup)"
                            :disabled="!canViewDetails"
                            :title="canViewDetails ? '<?= esc(lang('RoleMng.view_members_hint'), 'js') ?>' : '<?= esc(lang('RoleMng.view_details_restricted'), 'js') ?>'"
                            class="btn-outline-sm shrink-0"
                        >
                            <i class="pi pi-users text-xs"></i>
                            <span x-text="'<?= esc(lang('RoleMng.view_members_btn'), 'js') ?> (' + (selectedGroup ? (selectedGroup.user_count || 0) : 0) + ')'"></span>
                        </button>
                        <button
                            x-show="canEditSelectedGroup && isMatrixDirty"
                            x-cloak
                            type="button"
                            @click="resetSelectedPermissions()"
                            class="btn-outline-sm shrink-0"
                        >
                            <i class="pi pi-refresh text-xs"></i>
                            <span><?= esc(lang('RoleMng.reset_changes')) ?></span>
                        </button>
                        <button
                            x-show="canEditSelectedGroup"
                            type="button"
                            @click="selectAllPermissions()"
                            class="btn-outline-sm shrink-0"
                        >
                            <i class="pi pi-check-square text-xs"></i>
                            <span><?= esc(lang('RoleMng.select_all')) ?></span>
                        </button>
                        <button
                            x-show="canEditSelectedGroup"
                            type="button"
                            @click="clearAllPermissions()"
                            class="btn-outline-sm shrink-0"
                        >
                            <i class="pi pi-minus-circle text-xs"></i>
                            <span><?= esc(lang('RoleMng.clear_all')) ?></span>
                        </button>
                        <button
                            x-show="canEditSelectedGroup"
                            type="button"
                            @click="saveGroup()"
                            :disabled="saving"
                            class="btn-sm font-bold gap-2 shrink-0"
                        >
                            <i :class="saving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-save text-xs'"></i>
                            <span x-text="saving ? '<?= esc(lang('RoleMng.saving'), 'js') ?>' : '<?= esc(lang('RoleMng.save_matrix'), 'js') ?>'"></span>
                        </button>
                    </div>
                </div>
            </div>

            <div x-show="!canEditSelectedGroup && selectedGroup && selectedGroup.readonly_reason" x-cloak class="alert-info items-center text-xs">
                <i class="pi pi-info-circle text-sm shrink-0"></i>
                <span x-text="selectedGroup ? selectedGroup.readonly_reason : ''"></span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <div class="lg:col-span-4 rounded-md border border-ld bg-lightgray/60 dark:bg-darkgray/40 p-3 space-y-1.5">
                    <h5 class="text-xs font-bold text-muted uppercase tracking-wider px-2.5 py-1 flex items-center justify-between">
                        <span><?= esc(lang('RoleMng.module_categories_heading')) ?></span>
                        <span class="text-xs font-mono font-semibold text-primary" x-text="`${Object.keys(permissionGroups).length} <?= esc(lang('RoleMng.category_sfx'), 'js') ?>`"></span>
                    </h5>

                    <template x-for="(perms, catKey) in permissionGroups" :key="catKey">
                        <button
                            type="button"
                            @click="selectedCategory = catKey"
                            :class="selectedCategory === catKey
                                ? 'border-primary bg-lightprimary text-primary font-bold ring-1 ring-primary/30'
                                : 'border-transparent text-ld hover:bg-white dark:hover:bg-dark'"
                            class="w-full p-2.5 rounded-md border text-left text-xs transition-all flex items-center justify-between gap-2 cursor-pointer"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <div
                                    :class="selectedCategory === catKey ? 'bg-primary text-white' : 'bg-lightgray dark:bg-darkgray text-muted'"
                                    class="w-6 h-6 rounded-md flex items-center justify-center text-xs shrink-0 transition-colors"
                                >
                                    <i :class="getCategoryIcon(catKey)"></i>
                                </div>
                                <span class="truncate uppercase tracking-wider font-semibold" x-text="formatCategoryName(catKey)"></span>
                            </div>

                            <span
                                :class="getCategorySelectedCount(perms) > 0
                                    ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30'
                                    : 'bg-lightgray dark:bg-darkgray text-muted border-ld'"
                                class="px-2 py-0.5 rounded-full text-xs font-mono font-bold border shrink-0"
                                x-text="`${getCategorySelectedCount(perms)} / ${perms.length}`"
                            ></span>
                        </button>
                    </template>
                </div>

                <div class="lg:col-span-8 space-y-4">
                    <div class="card card-body p-4 space-y-3">
                        <div class="page-header gap-2 border-b border-ld pb-3">
                            <div class="flex items-center gap-2">
                                <div class="section-icon-box">
                                    <i :class="permissionSearchQuery.trim() !== '' ? 'pi pi-search' : getCategoryIcon(selectedCategory)"></i>
                                </div>
                                <div>
                                    <h4
                                        class="text-xs font-bold text-ld uppercase tracking-wider"
                                        x-text="permissionSearchQuery.trim() !== ''
                                            ? '<?= esc(lang('RoleMng.search_all_categories_heading'), 'js') ?>'
                                            : `${formatCategoryName(selectedCategory)} <?= esc(lang('RoleMng.module_permissions_sfx'), 'js') ?>`"
                                    ></h4>
                                    <p class="text-xs text-muted">
                                        <?= esc(lang('RoleMng.manifest_permissions_hint')) ?>
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <span
                                    x-show="permissionSearchQuery.trim() !== ''"
                                    class="badge-primary font-mono"
                                    x-text="`${displayedPermissions.length} <?= esc(lang('RoleMng.permission_sfx'), 'js') ?>`"
                                ></span>
                                <button
                                    x-show="canEditSelectedGroup && permissionSearchQuery.trim() === ''"
                                    type="button"
                                    @click="toggleCategoryPermissions(permissionGroups[selectedCategory] || [])"
                                    class="btn-outline-sm shrink-0"
                                >
                                    <i :class="isCategoryFullySelected(permissionGroups[selectedCategory] || []) ? 'pi pi-times-circle' : 'pi pi-check-circle'" class="text-xs"></i>
                                    <span x-text="isCategoryFullySelected(permissionGroups[selectedCategory] || []) ? '<?= esc(lang('RoleMng.deselect_all_in_category'), 'js') ?>' : '<?= esc(lang('RoleMng.select_all_in_category'), 'js') ?>'"></span>
                                </button>
                            </div>
                        </div>

                        <div x-show="displayedPermissions.length === 0" class="empty-state">
                            <?= esc(lang('App.no_records')) ?>
                        </div>
                        <div x-show="displayedPermissions.length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <template x-for="p in displayedPermissions" :key="p.name">
                                <label
                                    :class="[
                                        selectedPermissions.includes(p.name)
                                            ? 'border-primary/80 bg-lightprimary ring-1 ring-primary/30'
                                            : 'border-ld bg-white dark:bg-dark hover:border-primary/40',
                                        canEditSelectedGroup && !isPermissionLocked(p.name) && isPermissionInActorScope(p) ? 'cursor-pointer' : 'opacity-80 cursor-not-allowed'
                                    ]"
                                    class="flex items-start gap-3 p-3 rounded-md border transition-all"
                                >
                                    <input
                                        type="checkbox"
                                        :value="p.name"
                                        x-model="selectedPermissions"
                                        :disabled="!canEditSelectedGroup || isPermissionLocked(p.name) || !isPermissionInActorScope(p)"
                                        class="form-check-input mt-0.5 shrink-0 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="text-xs font-bold text-ld truncate" x-text="p.title || p.name"></div>
                                            <span
                                                x-show="isPermissionLocked(p.name)"
                                                x-cloak
                                                title="<?= esc(lang('RoleMng.locked_perm_hint'), 'attr') ?>"
                                                class="badge-neutral font-mono shrink-0"
                                            >
                                                <i class="pi pi-lock text-xs"></i>
                                                <span><?= esc(lang('RoleMng.locked_perm_badge')) ?></span>
                                            </span>
                                            <span
                                                x-show="!isPermissionLocked(p.name) && !isPermissionInActorScope(p)"
                                                x-cloak
                                                title="<?= esc(lang('RoleMng.out_of_scope_perm_hint'), 'attr') ?>"
                                                class="badge-neutral font-mono shrink-0"
                                            >
                                                <i class="pi pi-ban text-xs"></i>
                                                <span><?= esc(lang('RoleMng.out_of_scope_perm_badge')) ?></span>
                                            </span>
                                        </div>
                                        <div class="text-xs font-mono text-primary mt-0.5 truncate" x-text="p.name"></div>
                                        <p x-show="p.description" class="text-xs text-muted mt-1 line-clamp-1" x-text="p.description"></p>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </div>

        <?= $this->include('Modules\RoleMng\Views\usermng\groups\direct_and_modal') ?>
    </div>
    <?= $this->include('Modules\RoleMng\Views\usermng\groups\helpers_script') ?>
    <?= $this->include('Modules\RoleMng\Views\usermng\groups\script') ?>
<?php endif; ?>

<?= $this->endSection() ?>
