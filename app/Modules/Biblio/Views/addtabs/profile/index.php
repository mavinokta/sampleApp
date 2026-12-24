<?php
/**
 * Biblio Module — Reader Profile & UserMng AddTab View (HTML + Alpine.js)
 * Path: app/Modules/Biblio/Views/addtabs/profile/index.php
 *
 * Rendered via full PSR-4 view namespace (`Modules\Biblio\Views\addtabs\profile\index`)
 * inside `/profile` and `/usermng/edit/(:num)`.
 *
 * - Included By : `Modules\Biblio` host layout / tab container
 *
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed>   $mTab         Tab definition & resolved data from ModuleManager
 * @var array<string, mixed>   $tabData      Rich data returned by `Modules\Biblio\Controllers\BiblioTabProfileController::getData()`
 * @var string                 $scope        `'profile'` | `'usermng'`
 * @var int                    $targetUserId Target user ID
 */
$vals        = $tabData['values'] ?? ($mTab['values'] ?? []);
$categories  = $tabData['categories'] ?? [];
$authors     = $tabData['authors'] ?? [];
$recentLogs  = $tabData['recentLogs'] ?? [];
$stats       = $tabData['stats'] ?? [];
$isAdmin     = ($scope ?? 'profile') === 'usermng';
$uid         = (int) ($targetUserId ?? 0);
$actionUrl   = $isAdmin
    ? site_url('usermng/module-tab/' . $uid . '/' . ($mTab['key'] ?? 'biblio_reader'))
    : site_url('profile/module-tab/' . ($mTab['key'] ?? 'biblio_reader'));

$initMemberCardNo       = (string) ($vals['member_card_no'] ?? '');
$initFavoriteCategoryId = (string) ($vals['favorite_category_id'] ?? '');
$initFavoriteAuthorId   = (string) ($vals['favorite_author_id'] ?? '');
$initReadingGoalAnnual  = (string) ($vals['reading_goal_annual'] ?? '12');
$initCuratorNotes       = (string) ($vals['curator_notes'] ?? '');
$tabJsonFlags           = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<form
    action="<?= esc($actionUrl, 'attr') ?>"
    method="post"
    @submit="submitting = true"
    class="space-y-6"
    x-data="biblioProfileTab()"
>
    <?= csrf_field() ?>
    <input type="hidden" name="expected_updated_at" :value="updatedAt" value="<?= esc((string) ($vals['updated_at'] ?? ''), 'attr') ?>">

    <!-- Top Summary Banner: Digital Library Member Card -->
    <div class="rounded-md border border-primary/25 bg-lightprimary dark:bg-darkprimary p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-md bg-primary text-white flex items-center justify-center shadow-sm shrink-0">
                <i class="pi pi-book text-xl"></i>
            </div>
            <div class="space-y-1">
                <div class="flex items-center gap-2 flex-wrap">
                    <h3 class="text-sm font-bold text-ld"><?= esc(lang('BiblioAddTabs.profile_tab.card_title')) ?></h3>
                    <span class="px-2 py-0.5 rounded-md text-xs font-mono font-bold bg-white/80 dark:bg-dark/60 text-primary border border-primary/30" x-text="memberCardNo || <?= esc(json_encode((string) lang('BiblioAddTabs.profile_tab.card_unassigned'), $tabJsonFlags), 'attr') ?>"><?= esc($initMemberCardNo !== '' ? $initMemberCardNo : (string) lang('BiblioAddTabs.profile_tab.card_unassigned')) ?></span>
                </div>
                <p class="text-xs text-muted">
                    <?= esc(lang('BiblioAddTabs.profile_tab.card_desc')) ?>
                </p>
                <div class="flex flex-wrap items-center gap-3 pt-1 text-xs text-link dark:text-darklink">
                    <span class="inline-flex items-center gap-1">
                        <i class="pi pi-tag text-primary text-xs"></i>
                        <span><?= esc(lang('BiblioAddTabs.profile_tab.fav_category_lbl')) ?> <strong x-text="selectedCategoryName"><?= esc(lang('BiblioAddTabs.profile_tab.not_selected')) ?></strong></span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <i class="pi pi-pencil text-primary text-xs"></i>
                        <span><?= esc(lang('BiblioAddTabs.profile_tab.fav_author_lbl')) ?> <strong x-text="selectedAuthorName"><?= esc(lang('BiblioAddTabs.profile_tab.not_selected')) ?></strong></span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <i class="pi pi-flag text-success text-xs"></i>
                        <span><?= esc(lang('BiblioAddTabs.profile_tab.annual_goal_lbl')) ?> <strong x-text="(readingGoalAnnual || 0) + ' ' + <?= esc(json_encode((string) lang('BiblioAddTabs.profile_tab.book_unit'), $tabJsonFlags), 'attr') ?>"><?= esc(($initReadingGoalAnnual !== '' ? $initReadingGoalAnnual : '0') . ' ' . (string) lang('BiblioAddTabs.profile_tab.book_unit')) ?></strong></span>
                    </span>
                </div>
            </div>
        </div>

        <?php if ($tabData['canAccessBooks'] ?? false): ?>
            <div class="flex items-center gap-2 self-start lg:self-center shrink-0">
                <a
                    href="<?= esc(site_url('/bibliobook'), 'attr') ?>"
                    class="btn-outline text-xs gap-1.5"
                >
                    <i class="pi pi-external-link text-xs"></i>
                    <span><?= esc(lang('BiblioAddTabs.profile_tab.catalog_btn')) ?> (<?= (int) ($stats['totalBooks'] ?? 0) ?> <?= esc(lang('BiblioAddTabs.profile_tab.work_unit')) ?>)</span>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Main Form Card -->
    <div class="card card-body space-y-5">
        <div class="pb-3 border-b border-ld flex items-center justify-between">
            <div>
                <h4 class="text-xs font-bold uppercase tracking-wider text-ld"><?= esc(lang('BiblioAddTabs.profile_tab.prefs_title')) ?></h4>
                <p class="text-xs text-muted mt-0.5"><?= esc(lang('BiblioAddTabs.profile_tab.prefs_subtitle')) ?></p>
            </div>
            <span class="badge-md text-xs font-bold">
                <?= esc(lang('BiblioAddTabs.profile_tab.total_lbl')) ?> <?= (int) ($stats['userActionCount'] ?? 0) ?> <?= esc(lang('BiblioAddTabs.profile_tab.actions_unit')) ?>
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <!-- Member Card No -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="form-label mb-0"><?= esc(lang('BiblioAddTabs.profile_tab.member_card_label')) ?></label>
                    <button
                        type="button"
                        @click="generateCardNo()"
                        class="text-xs font-bold text-primary hover:underline cursor-pointer"
                    >
                        <?= esc(lang('BiblioAddTabs.profile_tab.generate_card_btn')) ?>
                    </button>
                </div>
                <input
                    type="text"
                    name="member_card_no"
                    maxlength="64"
                    value="<?= esc($initMemberCardNo, 'attr') ?>"
                    x-model="memberCardNo"
                    placeholder="<?= esc(lang('BiblioAddTabs.profile_tab.member_card_ph'), 'attr') ?>"
                    class="form-control font-mono"
                >
            </div>

            <!-- Annual Reading Goal -->
            <div>
                <label class="form-label text-xs"><?= esc(lang('BiblioAddTabs.profile_tab.reading_goal_label')) ?></label>
                <input
                    type="number"
                    min="0"
                    max="1000"
                    name="reading_goal_annual"
                    value="<?= esc($initReadingGoalAnnual, 'attr') ?>"
                    x-model="readingGoalAnnual"
                    placeholder="<?= esc(lang('BiblioAddTabs.profile_tab.reading_goal_ph'), 'attr') ?>"
                    class="form-control"
                >
            </div>

            <!-- Favorite Category (`biblio_categories`) -->
            <div>
                <label class="form-label text-xs"><?= esc(lang('BiblioAddTabs.profile_tab.fav_cat_select_lbl')) ?></label>
                <select
                    name="favorite_category_id"
                    x-model="favoriteCategoryId"
                    class="form-select"
                >
                    <option value=""><?= esc(lang('BiblioAddTabs.profile_tab.select_category_opt')) ?></option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= esc($cat['id'], 'attr') ?>" <?= $initFavoriteCategoryId === (string) $cat['id'] ? 'selected' : '' ?>><?= esc($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Favorite Author (`biblio_authors`) -->
            <div>
                <label class="form-label text-xs"><?= esc(lang('BiblioAddTabs.profile_tab.fav_aut_select_lbl')) ?></label>
                <select
                    name="favorite_author_id"
                    x-model="favoriteAuthorId"
                    class="form-select"
                >
                    <option value=""><?= esc(lang('BiblioAddTabs.profile_tab.select_author_opt')) ?></option>
                    <?php foreach ($authors as $aut): ?>
                        <option value="<?= esc($aut['id'], 'attr') ?>" <?= $initFavoriteAuthorId === (string) $aut['id'] ? 'selected' : '' ?>><?= esc($aut['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Curator / Reader Notes -->
            <div class="sm:col-span-2">
                <label class="form-label text-xs"><?= esc(lang('BiblioAddTabs.profile_tab.curator_notes_label')) ?></label>
                <textarea
                    name="curator_notes"
                    maxlength="2000"
                    rows="3"
                    x-model="curatorNotes"
                    placeholder="<?= esc(lang('BiblioAddTabs.profile_tab.curator_notes_ph'), 'attr') ?>"
                    class="form-control"
                ><?= esc($initCuratorNotes) ?></textarea>
            </div>
        </div>

        <div class="pt-3 border-t border-ld flex items-center justify-between">
            <div class="text-xs text-muted">
                <?php if (! empty($vals['updated_at'])): ?>
                    <span><?= esc(lang('BiblioAddTabs.profile_tab.last_updated')) ?> <span class="font-mono"><?= esc((string) $vals['updated_at']) ?></span></span>
                <?php endif; ?>
            </div>
            <button
                type="submit"
                :disabled="submitting"
                class="btn px-5 py-2.5 text-xs font-semibold disabled:opacity-50"
            >
                <i class="pi text-xs" :class="submitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                <span><?= esc(lang('BiblioAddTabs.profile_tab.save_btn')) ?></span>
            </button>
        </div>
    </div>

    <!-- Recent Biblio Audit Trail Activity Card -->
    <div class="card card-body space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-ld">
            <div class="flex items-center gap-2.5">
                <i class="pi pi-history text-info text-sm"></i>
                <h4 class="text-xs font-bold uppercase tracking-wider text-ld"><?= esc(lang('BiblioAddTabs.profile_tab.audit_title')) ?></h4>
            </div>
            <?php if (! empty($tabData['canViewLogs'])): ?>
                <a href="<?= esc(site_url('/bibliosystem/logs'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline"><?= esc(lang('BiblioAddTabs.profile_tab.all_logs_link')) ?> &rarr;</a>
            <?php endif; ?>
        </div>

        <?php if (! empty($recentLogs)): ?>
            <div class="divide-y divide-border dark:divide-darkborder text-xs">
                <?php foreach ($recentLogs as $log): ?>
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <span class="badge-info text-xs uppercase border border-info/20">
                                <?= esc($log['module']) ?> / <?= esc($log['action']) ?>
                            </span>
                            <span class="font-semibold text-ld"><?= esc($log['recordName']) ?></span>
                        </div>
                        <span class="text-xs font-mono text-muted"><?= esc($log['createdAt']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-xs text-muted italic py-2"><?= esc(lang('BiblioAddTabs.profile_tab.empty_logs')) ?></p>
        <?php endif; ?>
    </div>
</form>

<?= $this->include('Modules\Biblio\Views\addtabs\profile\script') ?>

