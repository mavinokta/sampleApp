<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Sample.title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
/**
 * Sample List View (`sample/list/index.php`)
 *
 * - Rendered By : `Modules\Sample\Controllers\SampleController::index()`
 * - Includes    : `Modules\Sample\Views\sample\list\content` (Vue 3 mode), `Modules\Sample\Views\sample\list\script` (HTML mode)
 *
 * - Called By : `Modules\Sample\Controllers\*Controller`
 *
 * @var \CodeIgniter\View\View      $this
 * @var string                      $viewFolder
 * @var string                      $subViewFolder
 * @var string|null                 $frontendEngine
 * @var string|null                 $siteTitle
 * @var array<string, mixed>        $item
 * @var array<string, mixed>        $profileAddon
 * @var int                         $currentUserId
 * @var bool|null                   $canView
 * @var bool|null                   $canAction
 * @var bool                        $canManageUsers
 * @var bool|null                   $showDeveloperBanner
 * @var list<array<string, mixed>>  $activityHistory
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\Sample\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
        $recordId       = (int) ($item['id'] ?? 1);
        $helloTitle     = (string) ($item['name'] ?? 'Hello World!');
        $helloMsg       = (string) ($item['description'] ?? '');
        $updatedAt      = (string) ($item['updated_at'] ?? '');
        $isActive       = (int) ($item['is_active'] ?? 1) === 1;
        $uSig           = (string) ($profileAddon['signature'] ?? 'Hello World!');
        $uNote          = (string) ($profileAddon['note'] ?? '');
        $cUid           = (int) ($currentUserId ?? 0);
        $canAction      = (bool) ($canAction ?? false);
        $canView        = $canAction || (bool) ($canView ?? false);
        $showDevBanner  = (bool) ($showDeveloperBanner ?? true);
        $logs           = is_array($activityHistory ?? null) ? $activityHistory : [];
        $flashSuccess   = (string) (session()->getFlashdata('success') ?? session()->getFlashdata('message') ?? '');
        $flashError     = (string) (session()->getFlashdata('error') ?? '');
        $jsonFlags      = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    ?>
    <div
        class="py-4 space-y-6 select-text"
        data-payload="<?= esc((string) json_encode([
            'flashSuccess'    => $flashSuccess,
            'flashError'      => $flashError,
            'activityHistory' => $logs,
        ], $jsonFlags), 'attr') ?>"
        x-data="sampleListPage(JSON.parse($el.dataset.payload || '{}'))"
    >
        <!-- Breadcrumb & Header -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box-warning">
                        <i class="pi pi-sparkles text-base"></i>
                    </div>
                    <span><?= esc(lang('Sample.view.page_heading')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Sample.view.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('Sample.view.breadcrumb_title')) ?></li>
                    </ol>
                </nav>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="<?= esc(site_url('/landing?theme=sample'), 'attr') ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn-outline"
                >
                    <i class="pi pi-external-link text-xs"></i>
                    <span><?= esc(lang('Sample.view.preview_landing_btn')) ?></span>
                </a>
                <?php if ($canAction): ?>
                    <button
                        type="button"
                        @click="toggleEdit()"
                        class="btn"
                    >
                        <i class="pi text-xs" :class="editing ? 'pi-times' : 'pi-pencil'"></i>
                        <span x-text="editing ? <?= esc(json_encode(lang('Sample.view.close_edit_btn'), $jsonFlags), 'attr') ?> : <?= esc(json_encode(lang('Sample.view.edit_record_btn'), $jsonFlags), 'attr') ?>"><?= esc(lang('Sample.view.edit_record_btn')) ?></span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div
            x-show="statusMsg"
            x-cloak
            class="alert-success justify-between items-center text-xs font-medium"
        >
            <div class="flex items-center gap-2.5">
                <i class="pi pi-check-circle text-base text-success"></i>
                <span x-text="statusMsg"></span>
            </div>
            <button type="button" @click="statusMsg = ''" class="text-successemphasis dark:text-success hover:opacity-75 cursor-pointer">
                <i class="pi pi-times text-xs"></i>
            </button>
        </div>

        <div
            x-show="errorMsg"
            x-cloak
            class="alert-error justify-between items-center text-xs font-medium"
        >
            <div class="flex items-center gap-2.5">
                <i class="pi pi-exclamation-triangle text-base text-error"></i>
                <span x-text="errorMsg"></span>
            </div>
            <button type="button" @click="errorMsg = ''" class="text-erroremphasis dark:text-error hover:opacity-75 cursor-pointer">
                <i class="pi pi-times text-xs"></i>
            </button>
        </div>

        <!-- Main Hello World SQL Card -->
        <div class="card p-6 sm:p-8 relative overflow-hidden">
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-6 border-b border-ld">
                <div class="space-y-2">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-lightwarning dark:bg-darkwarning border border-warning/30 text-xs font-bold text-warningemphasis dark:text-warning">
                        <i class="pi pi-database text-xs"></i>
                        <span><?= esc(lang('Sample.view.mysql_table_badge')) ?> <code>sample_items</code> • <?= esc(lang('Sample.view.record_label')) ?> #<?= (int) $recordId ?></span>
                    </div>
                    <h2 class="text-3xl sm:text-4xl font-extrabold text-ld tracking-tight">
                        <?= esc($helloTitle) ?>
                    </h2>
                </div>

                <!-- Interactive Live Active/Passive Status Badge -->
                <div class="flex items-center gap-2 shrink-0">
                    <?php if ($canAction): ?>
                        <button
                            type="button"
                            @click="toggleActive()"
                            :disabled="toggling"
                            :class="isActive
                                ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30'
                                : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30'"
                            class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold border transition cursor-pointer"
                            title="<?= esc(lang('Sample.view.toggle_status_title'), 'attr') ?>"
                        >
                            <span class="w-2 h-2 rounded-full" :class="isActive ? 'bg-success' : 'bg-error'"></span>
                            <span x-text="isActive ? <?= esc(json_encode(lang('Sample.view.active'), $jsonFlags), 'attr') ?> : <?= esc(json_encode(lang('Sample.view.passive'), $jsonFlags), 'attr') ?>"><?= esc($isActive ? lang('Sample.view.active') : lang('Sample.view.passive')) ?></span>
                        </button>
                    <?php else: ?>
                        <span class="<?= $isActive ? 'badge-success' : 'badge-neutral' ?>">
                            <?= esc($isActive ? lang('Sample.view.active') : lang('Sample.view.passive')) ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mt-6 space-y-4">
                <?php if ($canView && $helloMsg !== ''): ?>
                    <p class="text-sm sm:text-base text-ld leading-relaxed">
                        <?= nl2br(esc($helloMsg)) ?>
                    </p>
                <?php endif; ?>

                <div class="pt-4 flex flex-wrap items-center justify-between gap-3 text-xs text-muted">
                    <span><?= esc(lang('Sample.view.module_dir_label')) ?> <code class="text-ld font-mono">app/Modules/Sample/</code></span>
                    <span><?= esc(lang('Sample.view.last_sql_update')) ?> <strong class="text-ld" x-text="updatedAt || '-'"><?= esc($updatedAt !== '' ? $updatedAt : '-') ?></strong></span>
                </div>
            </div>

            <!-- Edit SQL Record Form -->
            <?php if ($canAction): ?>
                <div x-show="editing" x-cloak class="mt-6 pt-6 border-t border-ld">
                    <form action="<?= esc(site_url('/sample/save'), 'attr') ?>" method="post" @submit="submitting = true" class="space-y-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="expected_updated_at" :value="updatedAt" value="<?= esc($updatedAt, 'attr') ?>">
                        <div class="grid grid-cols-1 gap-4">
                            <div>
                                <label class="form-label uppercase tracking-wider">
                                    <?= esc(lang('Sample.view.field_title_label')) ?> (<code>sample_items.name</code>)
                                </label>
                                <input
                                    type="text"
                                    name="name"
                                    x-model="formName"
                                    maxlength="191"
                                    value="<?= esc($helloTitle, 'attr') ?>"
                                    required
                                    class="form-control"
                                >
                            </div>
                            <div>
                                <label class="form-label uppercase tracking-wider">
                                    <?= esc(lang('Sample.view.field_desc_label')) ?> (<code>sample_items.description</code>)
                                </label>
                                <textarea
                                    name="description"
                                    x-model="formDesc"
                                    maxlength="5000"
                                    rows="3"
                                    class="form-control"
                                ><?= esc($helloMsg) ?></textarea>
                            </div>
                            <div class="surface-box flex items-center justify-between gap-4 cursor-pointer" @click="formActive = !formActive">
                                <input type="hidden" name="is_active" :value="formActive ? '1' : '0'">
                                <span class="text-xs font-bold text-ld"><?= esc(lang('Sample.view.field_active_label')) ?></span>
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="formActive"
                                    :class="formActive ? 'bg-primary' : 'bg-border dark:bg-darkborder'"
                                    class="toggle-track"
                                >
                                    <span
                                        :class="formActive ? 'ml-5' : 'ml-0'"
                                        class="toggle-thumb"
                                    ></span>
                                </button>
                            </div>

                            <div class="form-actions">
                                <button
                                    type="button"
                                    @click="toggleEdit()"
                                    class="btn-outline"
                                >
                                    <i class="pi pi-times text-xs"></i>
                                    <span><?= esc(lang('Sample.view.close_edit_btn')) ?></span>
                                </button>
                                <button
                                    type="submit"
                                    :disabled="submitting"
                                    class="btn"
                                >
                                    <i class="pi text-xs" :class="submitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                                    <span><?= esc(lang('Sample.view.save_sql_btn')) ?></span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <!-- Profile & User Management (UserMng) Tab Addon Info and Link Card -->
        <div class="rounded-md border border-secondary/30 bg-lightsecondary dark:bg-darksecondary/30 p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="flex items-start gap-4">
                <div class="w-11 h-11 rounded-md bg-secondary text-white flex items-center justify-center shrink-0">
                    <i class="pi pi-id-card text-lg"></i>
                </div>
                <div class="space-y-1.5">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-sm font-bold text-ld"><?= esc(lang('Sample.view.profile_addon_title')) ?></h3>
                        <span class="px-2 py-0.5 rounded-md text-xs font-bold bg-white/80 dark:bg-dark/60 text-secondary border border-secondary/30">
                            <?= esc(lang('Sample.view.profile_addon_badge')) ?>
                        </span>
                    </div>
                    <p class="text-xs text-muted leading-relaxed">
                        <?= esc(lang('Sample.view.profile_addon_desc')) ?>
                    </p>
                    <div class="flex flex-wrap items-center gap-3 pt-1 text-xs text-ld">
                        <span class="inline-flex items-center gap-1">
                            <i class="pi pi-sparkles text-warning text-xs"></i>
                            <span><?= esc(lang('Sample.view.saved_signature_lbl')) ?> <strong class="font-mono text-ld"><?= esc($uSig) ?></strong></span>
                        </span>
                        <?php if ($uNote !== ''): ?>
                            <span class="inline-flex items-center gap-1">
                                <i class="pi pi-comment text-secondary text-xs"></i>
                                <span><?= esc(lang('Sample.view.your_note_lbl')) ?> <strong><?= esc($uNote) ?></strong></span>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start lg:self-center shrink-0">
                <a
                    href="<?= esc(site_url('/profile?tab=sample_hello'), 'attr') ?>"
                    class="btn-secondary text-xs gap-1.5"
                >
                    <i class="pi pi-user text-xs"></i>
                    <span><?= esc(lang('Sample.view.view_in_profile_btn')) ?></span>
                    <i class="pi pi-arrow-right text-xs"></i>
                </a>
                <?php if ($cUid > 0 && ! empty($canManageUsers)): ?>
                    <a
                        href="<?= esc(site_url('/usermng/edit/' . $cUid . '?tab=sample_hello'), 'attr') ?>"
                        class="btn-outline text-xs gap-1.5"
                    >
                        <i class="pi pi-users text-xs"></i>
                        <span><?= esc(lang('Sample.view.view_in_usermng_btn')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Covered Architectural Components Summary -->
        <?php if ($showDevBanner): ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="card p-4 space-y-1.5">
                <div class="flex items-center gap-2 text-xs font-bold text-ld">
                    <i class="pi pi-database text-warning"></i>
                    <span><?= esc(lang('Sample.view.arch1_title')) ?></span>
                </div>
                <p class="text-xs text-muted"><?= esc(lang('Sample.view.arch1_desc')) ?></p>
            </div>

            <div class="card p-4 space-y-1.5">
                <div class="flex items-center gap-2 text-xs font-bold text-ld">
                    <i class="pi pi-id-card text-secondary"></i>
                    <span><?= esc(lang('Sample.view.arch2_title')) ?></span>
                </div>
                <p class="text-xs text-muted"><?= esc(lang('Sample.view.arch2_desc')) ?></p>
            </div>

            <div class="card p-4 space-y-1.5">
                <div class="flex items-center gap-2 text-xs font-bold text-ld">
                    <i class="pi pi-shield text-primary"></i>
                    <span><?= esc(lang('Sample.view.arch3_title')) ?></span>
                </div>
                <p class="text-xs text-muted"><?= esc(lang('Sample.view.arch3_desc')) ?></p>
            </div>

            <div class="card p-4 space-y-1.5">
                <div class="flex items-center gap-2 text-xs font-bold text-ld">
                    <i class="pi pi-window-maximize text-success"></i>
                    <span><?= esc(lang('Sample.view.arch4_title')) ?></span>
                </div>
                <p class="text-xs text-muted"><?= esc(lang('Sample.view.arch4_desc')) ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Sample Audit Trail / Activity History -->
        <?php if ($canView): ?>
        <div class="card p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-ld">
                <div class="flex items-center gap-2">
                    <i class="pi pi-history text-primary text-sm"></i>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-ld">
                        <?= esc(lang('Sample.view.audit_title')) ?> (<code>activity_logs</code>)
                    </h3>
                </div>
                <span class="badge-neutral">
                    <span x-text="activityHistory.length"><?= count($logs) ?></span> <?= esc(lang('Sample.view.records_count_unit')) ?>
                </span>
            </div>

            <p x-show="activityHistory.length === 0" <?= $logs === [] ? '' : 'x-cloak' ?> class="text-xs text-muted py-2">
                <?= esc(lang('Sample.view.empty_audit_msg')) ?>
            </p>

            <div x-show="activityHistory.length > 0" <?= $logs === [] ? 'x-cloak' : '' ?> class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                <template x-for="log in activityHistory" :key="log.id">
                    <div class="p-3 rounded-md border border-ld bg-lightgray/60 dark:bg-darkgray/50 text-xs space-y-1.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="badge-md text-xs uppercase" x-text="log.action || 'update'"></span>
                                <strong class="text-ld" x-text="log.username || <?= esc(json_encode(lang('Sample.view.system_user'), $jsonFlags), 'attr') ?>"></strong>
                            </div>
                            <span class="text-xs font-mono text-muted" x-text="log.created_at"></span>
                        </div>
                        <template x-if="log.details && log.details.changes && Object.keys(log.details.changes).length > 0">
                            <div class="flex flex-wrap gap-2 pt-1">
                                <template x-for="[field, diff] in Object.entries(log.details.changes)" :key="field">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white dark:bg-dark border border-ld text-xs">
                                        <code class="font-bold text-ld" x-text="field + ':'"></code>
                                        <span class="line-through text-error" x-text="diff.old ?? ''"></span>
                                        <span>→</span>
                                        <span class="font-semibold text-successemphasis dark:text-success" x-text="diff.new ?? ''"></span>
                                    </span>
                                </template>
                            </div>
                        </template>
                        <template x-if="(!log.details || !log.details.changes || Object.keys(log.details.changes).length === 0) && log.details && log.details.new && Object.keys(log.details.new).length > 0">
                            <div class="flex flex-wrap gap-2 pt-1">
                                <template x-for="[field, val] in Object.entries(log.details.new)" :key="field">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white dark:bg-dark border border-ld text-xs">
                                        <code class="font-bold text-ld" x-text="field + ':'"></code>
                                        <span class="font-semibold text-successemphasis dark:text-success" x-text="val !== null && typeof val !== 'object' ? String(val) : ''"></span>
                                    </span>
                                </template>
                            </div>
                        </template>
                        <template x-if="(!log.details || (!log.details.changes && !log.details.new)) && log.details && log.details.name">
                            <div class="flex flex-wrap gap-2 pt-1">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white dark:bg-dark border border-ld text-xs">
                                    <span class="line-through text-error" x-text="log.details.name"></span>
                                </span>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?= $this->include('Modules\Sample\Views\sample\list\script') ?>
<?php endif; ?>
<?= $this->endSection() ?>
