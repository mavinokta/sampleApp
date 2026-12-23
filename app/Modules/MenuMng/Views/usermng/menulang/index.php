<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('MenuMng.langmng_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * MenuMng — Dual-Engine View Template (`usermng/menulang/index.php`)
 *
 * - Vue Mode  : Includes `usermng/menulang/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js view + `usermng/menulang/script.php`
 *
 * - Called By : `Modules\MenuMng\Controllers\MenuLangMngController`
 *
 * @var \CodeIgniter\View\View           $this
 * @var string|null                      $frontendEngine
 * @var string                           $viewFolder
 * @var string                           $subViewFolder
 * @var string|null                      $siteTitle
 * @var bool|null                        $canAction
 * @var string|null                      $activeLocale
 * @var string|null                      $defaultLanguage
 * @var string|null                      $snapshotHash
 * @var list<array<string, mixed>>|null  $menuTree
 * @var list<array<string, mixed>>|null  $allLanguages
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\MenuMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <!-- X-CSRF-TOKEN synchronized via usermng/menulang/script -->
    <div class="py-2 space-y-6 font-sans text-ld select-text" x-data="menuLangMngState()">
        <!-- Header & Actions -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-globe text-base"></i></div>
                    <span><?= esc(lang('MenuMng.langmng_title')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link inline-flex items-center gap-1.5"><i class="pi pi-home text-xs"></i><span><?= esc(lang('App.home')) ?></span></a></li>
                        <li class="text-muted">/</li>
                        <li><a href="<?= esc(site_url('/menumng'), 'attr') ?>" @click.prevent="goBackToMenuMng()" class="breadcrumb-link"><?= esc(lang('MenuMng.breadcrumb')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('MenuMng.langmng_breadcrumb')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <span x-show="!canAction" x-cloak class="badge-warning inline-flex items-center gap-1.5" title="<?= esc(lang('MenuMng.readonly_reason'), 'attr') ?>">
                    <i class="pi pi-lock text-xs"></i>
                    <span><?= esc(lang('MenuMng.readonly_badge')) ?></span>
                </span>
                <span x-show="canAction && isDirty" x-cloak class="badge-warning animate-pulse">
                    <span class="w-2 h-2 rounded-full bg-warning"></span>
                    <span><?= esc(lang('MenuMng.langmng_unsaved_changes')) ?></span>
                </span>
                <a href="<?= esc(site_url('/menumng'), 'attr') ?>" @click.prevent="goBackToMenuMng()" class="btn-outline">
                    <i class="pi pi-bars text-xs text-primary"></i>
                    <span><?= esc(lang('MenuMng.menu_hierarchy_btn')) ?></span>
                </a>
                <button x-show="canAction && isDirty" x-cloak type="button" @click="resetChanges()" class="btn-outline-sm">
                    <i class="pi pi-refresh text-xs"></i>
                    <span><?= esc(lang('MenuMng.btn_reset')) ?></span>
                </button>
                <button x-show="canAction" type="button" :disabled="isSubmitting" @click="saveAll()" class="btn">
                    <i class="pi text-xs" :class="isSubmitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                    <span x-text="isSubmitting ? '<?= esc(lang('MenuMng.btn_saving'), 'js') ?>' : '<?= esc(lang('MenuMng.langmng_save_btn'), 'js') ?>'"></span>
                </button>
            </div>
        </div>

        <!-- Read-Only Access Notice -->
        <div x-show="!canAction" x-cloak class="alert-info">
            <i class="pi pi-info-circle text-base shrink-0"></i>
            <span><?= esc(lang('MenuMng.readonly_reason')) ?></span>
        </div>

        <?php if (session()->getFlashdata('error')): ?>
            <div class="alert-error font-semibold">
                <i class="pi pi-exclamation-triangle text-base shrink-0"></i>
                <span><?= esc((string) session()->getFlashdata('error')) ?></span>
            </div>
        <?php endif; ?>
        <?php if (session()->getFlashdata('success')): ?>
            <div class="alert-success font-semibold">
                <i class="pi pi-check-circle text-base shrink-0"></i>
                <span><?= esc((string) session()->getFlashdata('success')) ?></span>
            </div>
        <?php endif; ?>

        <!-- Feedback Banner -->
        <div x-show="feedbackMsg" x-cloak :class="feedbackType === 'success' ? 'alert-success' : 'alert-error'" class="text-sm font-semibold items-center justify-between">
            <div class="flex items-center gap-2.5">
                <i :class="feedbackType === 'success' ? 'pi pi-check-circle' : 'pi pi-exclamation-triangle'" class="text-base"></i>
                <span x-text="feedbackMsg"></span>
            </div>
            <button type="button" @click="feedbackMsg = ''" aria-label="<?= esc(lang('MenuMng.btn_close'), 'attr') ?>" class="opacity-70 hover:opacity-100 cursor-pointer">
                <i class="pi pi-times text-xs"></i>
            </button>
        </div>

        <!-- Master-Detail Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- Left Sidebar Groups -->
            <div class="lg:col-span-4 card card-body p-4 space-y-4">
                <div>
                    <h3 class="text-sm font-bold text-ld mb-2 flex items-center gap-2">
                        <i class="pi pi-globe text-primary"></i>
                        <span><?= esc(lang('MenuMng.langmng_groups_title')) ?></span>
                    </h3>
                    <div class="relative">
                        <i class="pi pi-search input-icon-left"></i>
                        <input
                            type="text"
                            x-model="groupSearch"
                            placeholder="<?= esc(lang('MenuMng.langmng_search_group'), 'attr') ?>"
                            aria-label="<?= esc(lang('MenuMng.langmng_search_group'), 'attr') ?>"
                            class="form-control pl-8 pr-8 py-2 text-xs"
                        />
                        <button x-show="groupSearch" type="button" @click="groupSearch = ''" aria-label="<?= esc(lang('App.reset'), 'attr') ?>" class="input-icon-right hover:text-ld cursor-pointer">
                            <i class="pi pi-times text-xs"></i>
                        </button>
                    </div>
                </div>

                <div class="space-y-1.5 max-h-[calc(100vh-280px)] overflow-y-auto pr-1 custom-scrollbar">
                    <template x-for="grp in filteredGroups" :key="grp.key">
                        <button
                            type="button"
                            @click="selectGroup(grp.key)"
                            :class="activeGroupKey === grp.key ? 'bg-lightprimary border-primary/30 text-primary font-semibold' : 'border-transparent text-ld hover:bg-lightgray/60 dark:hover:bg-darkgray/50'"
                            class="w-full text-left p-3 rounded-md transition-all flex items-center justify-between border cursor-pointer"
                        >
                            <div class="flex items-center gap-2.5 min-w-0 pr-2">
                                <div :class="grp.key === 'languageOptions' ? 'bg-lightsecondary text-secondary' : 'bg-lightprimary text-primary'" class="w-8 h-8 rounded-md flex items-center justify-center shrink-0">
                                    <i :class="grp.icon" class="text-xs"></i>
                                </div>
                                <div class="min-w-0">
                                    <span class="block text-xs font-bold truncate" x-text="grp.title"></span>
                                    <span class="block text-xs font-mono opacity-60 truncate" x-text="grp.subtitle"></span>
                                </div>
                            </div>
                            <span :class="activeGroupKey === grp.key ? 'badge-pill-primary' : 'badge-neutral'" x-text="grp.count"></span>
                        </button>
                    </template>
                    <div x-show="filteredGroups.length === 0" x-cloak class="empty-state">
                        <i class="pi pi-inbox text-2xl opacity-50"></i>
                        <p><?= esc(lang('App.no_records')) ?></p>
                    </div>
                </div>
            </div>

            <!-- Right Detail Workspace -->
            <div class="lg:col-span-8 space-y-6">
                <div class="card card-body p-5 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="badge-primary font-mono" x-text="activeGroupMeta.subtitle"></span>
                            <span x-show="isDirty" x-cloak class="badge-warning"><?= esc(lang('MenuMng.editing_badge')) ?></span>
                        </div>
                        <h2 class="text-lg font-bold text-ld mt-1" x-text="activeGroupMeta.title"></h2>
                    </div>
                    <div class="flex items-center gap-2">
                        <button x-show="canAction && activeGroupKey === 'languageOptions'" type="button" @click="addLanguageRow()" class="btn-sm">
                            <i class="pi pi-plus text-xs"></i>
                            <span><?= esc(lang('MenuMng.langmng_add_lang_btn')) ?></span>
                        </button>
                        <span class="badge-neutral font-mono" x-text="activeGroupMeta.count"></span>
                    </div>
                </div>

                <!-- MODE A: Language Options Manager -->
                <template x-if="activeGroupKey === 'languageOptions'">
                    <div class="card overflow-hidden p-0">
                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm text-ld">
                                <thead>
                                    <tr class="table-header-row">
                                        <th class="w-12 px-4 py-3.5 text-center">#</th>
                                        <th class="w-36 px-4 py-3.5"><?= esc(lang('MenuMng.langmng_col_code')) ?></th>
                                        <th class="w-24 px-4 py-3.5 text-center"><?= esc(lang('MenuMng.langmng_col_order')) ?></th>
                                        <th class="w-28 px-4 py-3.5 text-center"><?= esc(lang('MenuMng.langmng_col_status')) ?></th>
                                        <th class="px-4 py-3.5"><?= esc(lang('MenuMng.langmng_col_translations')) ?></th>
                                        <th x-show="canAction" class="w-20 px-4 py-3.5 text-right"><?= esc(lang('MenuMng.langmng_col_action')) ?></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border dark:divide-darkborder">
                                    <template x-for="(lRow, lIdx) in allLanguages" :key="lIdx">
                                        <tr class="table-row align-top">
                                            <td class="px-4 py-4 text-center font-mono text-xs text-muted pt-5" x-text="lIdx + 1"></td>
                                            <td class="px-4 py-4 space-y-1.5">
                                                <input
                                                    type="text"
                                                    x-model="lRow.code"
                                                    :disabled="!canAction || isDefaultLanguageRow(lRow)"
                                                    maxlength="5"
                                                    placeholder="<?= esc(lang('MenuMng.langmng_placeholder_lang_code'), 'attr') ?>"
                                                    aria-label="<?= esc(lang('MenuMng.langmng_col_code'), 'attr') ?>"
                                                    :title="canAction ? '' : defaultLangLockedMsg(lRow)"
                                                    class="form-control w-full font-mono text-xs lowercase"
                                                />
                                                <span x-show="isDefaultLanguageRow(lRow)" class="badge-primary">
                                                    <i class="pi pi-lock text-xs"></i>
                                                    <span><?= esc(lang('MenuMng.langmng_default_badge')) ?></span>
                                                </span>
                                            </td>
                                            <td class="px-4 py-4 text-center">
                                                <input type="number" min="1" max="9999" x-model.number="lRow.order" :disabled="!canAction" aria-label="<?= esc(lang('MenuMng.langmng_col_order'), 'attr') ?>" :title="canAction ? '' : defaultLangLockedMsg(lRow)" class="form-control w-16 text-center font-mono mx-auto text-xs" />
                                            </td>
                                            <td class="px-4 py-4 text-center pt-4">
                                                <button
                                                    type="button"
                                                    role="switch"
                                                    :aria-checked="Number(lRow.status) === 1"
                                                    :aria-label="`${lRow.code} — <?= esc(lang('MenuMng.langmng_col_status'), 'js') ?>`"
                                                    :disabled="!canAction || isDefaultLanguageRow(lRow)"
                                                    :title="defaultLangLockedMsg(lRow)"
                                                    @click="toggleLanguageStatus(lRow)"
                                                    :class="[Number(lRow.status) === 1 ? 'badge-success' : 'badge-neutral', (canAction && !isDefaultLanguageRow(lRow)) ? 'cursor-pointer' : 'cursor-not-allowed opacity-80']"
                                                >
                                                    <span :class="Number(lRow.status) === 1 ? 'bg-success' : 'bg-darklink'" class="w-1.5 h-1.5 rounded-full"></span>
                                                    <span x-text="Number(lRow.status) === 1 ? '<?= esc(lang('App.active'), 'js') ?>' : '<?= esc(lang('App.passive'), 'js') ?>'"></span>
                                                </button>
                                            </td>
                                            <td class="px-4 py-4">
                                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <span class="w-10 text-xs font-mono font-bold text-muted uppercase">TR:</span>
                                                        <input type="text" x-model="lRow.name.tr" :disabled="!canAction" maxlength="100" placeholder="<?= esc(lang('MenuMng.langmng_placeholder_lang_name'), 'attr') ?>" class="form-control w-full text-xs" />
                                                    </div>
                                                    <div class="flex items-center gap-2">
                                                        <span class="w-10 text-xs font-mono font-bold text-muted uppercase">EN:</span>
                                                        <input type="text" x-model="lRow.name.en" :disabled="!canAction" maxlength="100" placeholder="<?= esc(lang('MenuMng.langmng_placeholder_lang_name'), 'attr') ?>" class="form-control w-full text-xs" />
                                                    </div>
                                                    <div class="flex items-center gap-2">
                                                        <span class="w-10 text-xs font-mono font-bold text-muted uppercase">DE:</span>
                                                        <input type="text" x-model="lRow.name.de" :disabled="!canAction" maxlength="100" placeholder="<?= esc(lang('MenuMng.langmng_placeholder_lang_name'), 'attr') ?>" class="form-control w-full text-xs" />
                                                    </div>
                                                </div>
                                            </td>
                                            <td x-show="canAction" class="px-4 py-4 text-right whitespace-nowrap">
                                                <div class="table-actions">
                                                    <button
                                                        x-show="allLanguages.length > 1 && !isDefaultLanguageRow(lRow)"
                                                        type="button"
                                                        @click="removeLanguageRow(lIdx)"
                                                        class="btn-action-delete"
                                                        title="<?= esc(lang('MenuMng.btn_delete'), 'attr') ?>"
                                                        :aria-label="`<?= esc(lang('MenuMng.btn_delete'), 'js') ?>: ${lRow.code}`"
                                                    >
                                                        <i class="pi pi-trash text-xs"></i>
                                                    </button>
                                                    <span x-show="isDefaultLanguageRow(lRow)" class="text-muted text-xs" :title="defaultLangLockedMsg(lRow)">
                                                        <i class="pi pi-lock text-xs"></i>
                                                    </span>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <div x-show="canAction" class="form-actions px-5 py-4 border-t border-ld bg-lightgray/50 dark:bg-darkgray/40">
                            <button x-show="isDirty" type="button" @click="resetChanges()" class="btn-outline-sm">
                                <i class="pi pi-refresh text-xs"></i>
                                <span><?= esc(lang('MenuMng.btn_reset')) ?></span>
                            </button>
                            <button type="button" :disabled="isSubmitting" @click="saveAll()" class="btn">
                                <i class="pi text-xs" :class="isSubmitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                                <span x-text="isSubmitting ? '<?= esc(lang('MenuMng.btn_saving'), 'js') ?>' : '<?= esc(lang('MenuMng.langmng_save_btn'), 'js') ?>'"></span>
                            </button>
                        </div>
                    </div>
                </template>

                <!-- MODE B: Translation Matrix -->
                <template x-if="activeGroupKey !== 'languageOptions'">
                    <div class="card overflow-hidden p-0">
                        <div x-show="displayedItems.length === 0" class="p-10 text-center text-xs text-muted">
                            <?= esc(lang('MenuMng.langmng_empty_group')) ?>
                        </div>
                        <div x-show="displayedItems.length > 0" class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm text-ld">
                                <thead>
                                    <tr class="table-header-row">
                                        <th class="w-12 px-4 py-3.5 text-center">#</th>
                                        <th class="w-64 px-4 py-3.5"><?= esc(lang('MenuMng.langmng_col_item')) ?></th>
                                        <th class="w-28 px-4 py-3.5 text-center"><?= esc(lang('MenuMng.langmng_col_type')) ?></th>
                                        <th class="w-24 px-4 py-3.5 text-center"><?= esc(lang('MenuMng.langmng_col_status')) ?></th>
                                        <th class="px-4 py-3.5"><?= esc(lang('MenuMng.langmng_col_titles')) ?></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border dark:divide-darkborder">
                                    <template x-for="(item, idx) in displayedItems" :key="item.id">
                                        <tr :class="['table-row align-top', Number(item.is_header) === 1 ? 'bg-lightprimary/30' : '']">
                                            <td class="px-4 py-4 text-center font-mono text-xs text-muted pt-5" x-text="idx + 1"></td>
                                            <td class="px-4 py-4">
                                                <div class="flex items-start gap-2.5" :class="Number(item.is_header) === 0 ? 'pl-4' : ''">
                                                    <div :class="Number(item.is_header) === 1 ? 'bg-lightprimary text-primary' : 'bg-lightgray dark:bg-darkgray text-muted'" class="w-8 h-8 rounded-md flex items-center justify-center shrink-0 mt-0.5">
                                                        <i :class="Number(item.is_header) === 1 ? 'pi pi-bars text-xs' : 'pi pi-link text-xs'"></i>
                                                    </div>
                                                    <div class="min-w-0">
                                                        <div class="font-bold text-xs text-ld truncate" x-text="(item.title_lang && (item.title_lang[activeLocale] || item.title_lang.tr || item.title_lang.en)) || item.title"></div>
                                                        <div class="text-xs font-mono text-muted truncate mt-0.5" x-text="item.route_path || '— (<?= esc(lang('MenuMng.level_main_header'), 'js') ?>)'"></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-4 text-center pt-5">
                                                <span :class="Number(item.is_header) === 1 ? 'badge-primary' : 'badge-neutral'" x-text="Number(item.is_header) === 1 ? '<?= esc(lang('MenuMng.level_main_header'), 'js') ?>' : '<?= esc(lang('MenuMng.level_sub_link'), 'js') ?>'"></span>
                                            </td>
                                            <td class="px-4 py-4 text-center pt-4">
                                                <button
                                                    type="button"
                                                    role="switch"
                                                    :aria-checked="Number(item.is_active) === 1"
                                                    :aria-label="`${item.title} — <?= esc(lang('MenuMng.langmng_col_status'), 'js') ?>`"
                                                    :disabled="!canAction"
                                                    :title="canAction ? '' : defaultLangLockedMsg(null)"
                                                    @click="toggleItemStatus(item)"
                                                    :class="[Number(item.is_active) === 1 ? 'badge-success' : 'badge-neutral', canAction ? 'cursor-pointer' : 'cursor-default']"
                                                >
                                                    <span :class="Number(item.is_active) === 1 ? 'bg-success' : 'bg-darklink'" class="w-1.5 h-1.5 rounded-full"></span>
                                                    <span x-text="Number(item.is_active) === 1 ? '<?= esc(lang('App.active'), 'js') ?>' : '<?= esc(lang('App.passive'), 'js') ?>'"></span>
                                                </button>
                                            </td>
                                            <td class="px-4 py-4">
                                                <div class="space-y-2">
                                                    <template x-for="lang in activeLanguages" :key="lang.code">
                                                        <div class="flex items-center gap-2">
                                                            <span class="w-14 px-2 py-1 rounded-md bg-lightgray dark:bg-darkgray text-xs font-mono font-bold uppercase text-center text-ld shrink-0" x-text="lang.code"></span>
                                                            <input
                                                                type="text"
                                                                x-model="item.title_lang[lang.code]"
                                                                :disabled="!canAction"
                                                                maxlength="255"
                                                                @input="onItemLangInput(item, lang.code)"
                                                                :placeholder="langInputPlaceholder(lang)"
                                                                class="form-control w-full text-xs"
                                                            />
                                                        </div>
                                                    </template>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <div x-show="canAction" class="form-actions px-5 py-4 border-t border-ld bg-lightgray/50 dark:bg-darkgray/40">
                            <button x-show="isDirty" type="button" @click="resetChanges()" class="btn-outline-sm">
                                <i class="pi pi-refresh text-xs"></i>
                                <span><?= esc(lang('MenuMng.btn_reset')) ?></span>
                            </button>
                            <button type="button" :disabled="isSubmitting" @click="saveAll()" class="btn">
                                <i class="pi text-xs" :class="isSubmitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                                <span x-text="isSubmitting ? '<?= esc(lang('MenuMng.btn_saving'), 'js') ?>' : '<?= esc(lang('MenuMng.langmng_save_btn'), 'js') ?>'"></span>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Floating Auto-Dismiss Toast Stack -->
        <template x-teleport="body">
            <div class="fixed bottom-4 right-4 z-[100] flex flex-col gap-2 max-w-sm w-full pointer-events-none">
                <template x-for="toast in toasts" :key="toast.id">
                    <div :class="toastAlertClass(toast.type)" class="pointer-events-auto shadow-lg justify-between">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <i :class="toastIconClass(toast.type)" class="text-base shrink-0 mt-0.5"></i>
                            <div class="min-w-0">
                                <div class="font-bold text-xs" x-text="toast.title"></div>
                                <div class="text-xs opacity-90 break-words" x-text="toast.message"></div>
                            </div>
                        </div>
                        <button type="button" @click="removeToast(toast.id)" aria-label="<?= esc(lang('MenuMng.btn_close'), 'attr') ?>" class="opacity-70 hover:opacity-100 cursor-pointer shrink-0">
                            <i class="pi pi-times text-xs"></i>
                        </button>
                    </div>
                </template>
            </div>
        </template>

        <!-- Unsaved Mode-Switch Confirmation Modal -->
        <template x-teleport="body">
            <div x-show="unsavedModalOpen" role="dialog" aria-modal="true" aria-label="<?= esc(lang('MenuMng.unsaved_changes_title'), 'attr') ?>" @click.self="cancelDiscardChanges()" class="modal-backdrop" x-cloak>
                <div class="modal-card max-w-md w-full p-6 space-y-5">
                    <div class="flex items-start gap-4">
                        <div class="section-icon-box-warning w-12 h-12 shrink-0"><i class="pi pi-exclamation-triangle text-xl"></i></div>
                        <div class="flex-1 min-w-0">
                            <h3 class="text-base font-bold text-ld"><?= esc(lang('MenuMng.unsaved_changes_title')) ?></h3>
                            <p class="mt-1.5 text-xs text-muted leading-relaxed"><?= esc(lang('MenuMng.unsaved_changes_desc')) ?></p>
                            <p x-show="unsavedDetail" class="mt-2 font-mono text-xs text-primary font-semibold truncate" x-text="unsavedDetail"></p>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="button" @click="cancelDiscardChanges()" class="btn-outline"><i class="pi pi-arrow-left text-xs"></i><span><?= esc(lang('MenuMng.stay_on_form')) ?></span></button>
                        <button type="button" @click="confirmDiscardChanges()" class="btn"><i class="pi pi-check text-xs"></i><span><?= esc(lang('MenuMng.discard_and_continue')) ?></span></button>
                    </div>
                </div>
            </div>
        </template>
    </div>
    <?= $this->include('Modules\MenuMng\Views\usermng\menulang\script') ?>
<?php endif; ?>

<?= $this->endSection() ?>
