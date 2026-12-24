<?php
/**
 * Sample Module — Profile & UserMng AddTab View (HTML + Alpine.js)
 * Path: app/Modules/Sample/Views/addtabs/profile/index.php
 *
 * Rendered via full PSR-4 view namespace (`Modules\Sample\Views\addtabs\profile\index`)
 * inside `/profile` and `/usermng/edit/(:num)`.
 *
 * - Included By : `Modules\Profile` & `Modules\UserMng` profile/user tab containers (`ModuleUserTabsLibrary`)
 *
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed>   $mTab         Tab definition & resolved data from ModuleManager
 * @var array<string, mixed>   $tabData      Rich data returned by `Modules\Sample\Controllers\SampleTabProfileController::getData()`
 * @var string                 $scope        `'profile'` | `'usermng'`
 * @var int                    $targetUserId Target user ID
 */
$vals             = $tabData['values'] ?? ($mTab['values'] ?? []);
$sampleItem       = $tabData['sampleItem'] ?? null;
$canAccessSample  = (bool) ($tabData['canAccessSample'] ?? false);
$isAdmin          = ($scope ?? 'profile') === 'usermng';
$uid              = (int) ($targetUserId ?? 0);
$actionUrl        = $isAdmin
    ? site_url('usermng/module-tab/' . $uid . '/' . ($mTab['key'] ?? 'sample_hello'))
    : site_url('profile/module-tab/' . ($mTab['key'] ?? 'sample_hello'));
$initSignature    = (string) ($vals['signature'] ?? 'Hello World!');
$initNote         = (string) ($vals['note'] ?? '');
$initUpdatedAt    = (string) ($vals['updated_at'] ?? '');
?>
<form
    action="<?= esc($actionUrl, 'attr') ?>"
    method="post"
    class="space-y-6 select-text"
    x-data="sampleProfileTab()"
    @submit="saving = true"
>
    <?= csrf_field() ?>
    <input type="hidden" name="expected_updated_at" value="<?= esc($initUpdatedAt, 'attr') ?>">

    <!-- Top Starter Template Banner -->
    <div class="rounded-md border border-warning/30 bg-lightwarning dark:bg-darkwarning p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-md bg-warning text-white flex items-center justify-center shrink-0">
                <i class="pi pi-sparkles text-xl"></i>
            </div>
            <div class="space-y-1">
                <div class="flex items-center gap-2 flex-wrap">
                    <h3 class="text-sm font-bold text-ld"><?= esc(lang('SampleAddTabs.profile_tab.banner_title')) ?></h3>
                    <span class="px-2 py-0.5 rounded-md text-xs font-mono font-bold bg-white/80 dark:bg-dark/60 text-warningemphasis dark:text-warning border border-warning/30" x-text="signature || 'Hello World!'"><?= esc($initSignature !== '' ? $initSignature : 'Hello World!') ?></span>
                </div>
                <p class="text-xs text-muted">
                    <?= esc(lang('SampleAddTabs.profile_tab.banner_desc')) ?>
                </p>
                <?php if (! empty($sampleItem)): ?>
                    <div class="pt-1 text-xs text-ld flex items-center gap-2">
                        <i class="pi pi-database text-warning text-xs"></i>
                        <span><?= esc(lang('SampleAddTabs.profile_tab.active_record_lbl')) ?> <strong><?= esc($sampleItem['name'] ?? 'Hello World!') ?></strong></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canAccessSample): ?>
            <div class="flex items-center gap-2 self-start lg:self-center shrink-0">
                <a
                    href="<?= esc(site_url('/sample'), 'attr') ?>"
                    class="btn-outline text-xs gap-1.5"
                >
                    <i class="pi pi-external-link text-xs"></i>
                    <span><?= esc(lang('SampleAddTabs.profile_tab.open_sample_btn')) ?></span>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Form Card -->
    <div class="card p-6 space-y-5">
        <div class="pb-3 border-b border-ld">
            <h4 class="text-xs font-bold uppercase tracking-wider text-ld"><?= esc(lang('SampleAddTabs.profile_tab.card_title')) ?></h4>
            <p class="text-xs text-muted mt-0.5"><?= esc(lang('SampleAddTabs.profile_tab.card_subtitle')) ?></p>
        </div>

        <div class="grid grid-cols-1 gap-5">
            <div>
                <label class="form-label"><?= esc(lang('SampleAddTabs.profile_tab.signature_label')) ?></label>
                <input
                    type="text"
                    name="signature"
                    maxlength="191"
                    required
                    value="<?= esc($initSignature, 'attr') ?>"
                    x-model="signature"
                    placeholder="<?= esc(lang('SampleAddTabs.profile_tab.signature_ph'), 'attr') ?>"
                    class="form-control"
                >
            </div>

            <div>
                <label class="form-label"><?= esc(lang('SampleAddTabs.profile_tab.note_label')) ?></label>
                <textarea
                    name="note"
                    maxlength="5000"
                    rows="3"
                    x-model="note"
                    placeholder="<?= esc(lang('SampleAddTabs.profile_tab.note_ph'), 'attr') ?>"
                    class="form-control"
                ><?= esc($initNote) ?></textarea>
            </div>
        </div>

        <div class="pt-3 border-t border-ld flex items-center justify-between">
            <div class="text-xs text-muted">
                <?php if ($initUpdatedAt !== ''): ?>
                    <span><?= esc(lang('SampleAddTabs.profile_tab.last_updated')) ?> <span class="font-mono"><?= esc($initUpdatedAt) ?></span></span>
                <?php endif; ?>
            </div>
            <button
                type="submit"
                :disabled="saving"
                class="btn text-xs gap-2 cursor-pointer disabled:opacity-50"
            >
                <i class="pi text-xs" :class="saving ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                <span x-show="!saving"><?= esc(lang('SampleAddTabs.profile_tab.save_btn')) ?></span>
                <span x-show="saving" x-cloak><?= esc(lang('SampleAddTabs.profile_tab.saving_btn')) ?></span>
            </button>
        </div>
    </div>
</form>

<?= $this->include('Modules\Sample\Views\addtabs\profile\script') ?>
