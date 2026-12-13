<?php
/**
 * UserMng — User List KPI Summary Strip & Search Filters View (`usermng/list/filters_strip.php`)
 *
 * - Included By : `Modules\UserMng\Views\usermng\list\index`
 * - State Owner : `userMngListApp` Alpine.js state factory (`usermng/list/script.php`)
 *
 * @var \CodeIgniter\View\View           $this
 * @var list<object|array<string, mixed>>|null $users
 * @var string|null                      $search
 * @var array<string, mixed>|null        $dataLike
 * @var array<string, mixed>|null        $dataWhere
 * @var list<array<string, mixed>>|null  $groups
 * @var array<string, int>|null          $summary
 * @var int|null                         $total
 * @var int                              $sumTotal
 * @var int                              $sumActive
 * @var int                              $sumInactive
 * @var int                              $sumDirectPerms
 * @var string                           $selectedGroupFilter
 * @var string                           $selectedStatusFilter
 * @var bool                             $onlyDirectPermsChecked
 * @var bool                             $isAllKpiActive
 * @var string                           $emailFilter
 */
?>
<!-- KPI Summary Strip -->
<form x-ref="kpiFilterForm" action="<?= esc(site_url('/usermng'), 'attr') ?>" method="post" class="hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="active" x-ref="kpiActiveInput" value="">
    <input type="hidden" name="has_direct_perms" x-ref="kpiDirectInput" value="">
</form>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <button type="button" @click="applyKpiFilter('all')" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-primary/40 transition-colors <?= $isAllKpiActive ? 'border-primary/60' : '' ?>">
        <div>
            <p class="text-xs text-muted font-medium"><?= esc(lang('UserMng.kpi_total_users')) ?></p>
            <p class="text-xl font-bold text-ld mt-0.5 font-mono"><?= esc((string) $sumTotal) ?></p>
        </div>
        <div class="section-icon-box"><i class="pi pi-users text-base"></i></div>
    </button>
    <button type="button" @click="applyKpiFilter('active')" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-success/40 transition-colors <?= $selectedStatusFilter === '1' ? 'border-success/60' : '' ?>">
        <div>
            <p class="text-xs text-muted font-medium"><?= esc(lang('UserMng.kpi_active_users')) ?></p>
            <p class="text-xl font-bold text-ld mt-0.5 font-mono" x-text="kpiActive"><?= esc((string) $sumActive) ?></p>
        </div>
        <div class="section-icon-box-success"><i class="pi pi-check-circle text-base"></i></div>
    </button>
    <button type="button" @click="applyKpiFilter('inactive')" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-secondary/40 transition-colors <?= $selectedStatusFilter === '0' ? 'border-secondary/60' : '' ?>">
        <div>
            <p class="text-xs text-muted font-medium"><?= esc(lang('UserMng.kpi_inactive_users')) ?></p>
            <p class="text-xl font-bold text-ld mt-0.5 font-mono" x-text="kpiInactive"><?= esc((string) $sumInactive) ?></p>
        </div>
        <div class="section-icon-box-secondary"><i class="pi pi-ban text-base"></i></div>
    </button>
    <button type="button" @click="applyKpiFilter('direct')" class="card p-4 flex items-center justify-between gap-3 text-left cursor-pointer hover:border-warning/40 transition-colors <?= $onlyDirectPermsChecked ? 'border-warning/60' : '' ?>">
        <div>
            <p class="text-xs text-muted font-medium"><?= esc(lang('UserMng.kpi_direct_perm_users')) ?></p>
            <p class="text-xl font-bold text-ld mt-0.5 font-mono"><?= esc((string) $sumDirectPerms) ?></p>
        </div>
        <div class="section-icon-box-warning"><i class="pi pi-key text-base"></i></div>
    </button>
</div>

<!-- Search Input Card -->
<form x-ref="sortForm" action="<?= esc(site_url('/usermng'), 'attr') ?>" method="post" class="hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="orderBy" x-ref="sortOrderInput" value="">
</form>
<form action="<?= esc(site_url('/usermng'), 'attr') ?>" method="post" class="card p-4 flex flex-col xl:flex-row xl:items-end justify-between gap-4">
    <?= csrf_field() ?>
    <div class="flex flex-col sm:flex-row sm:items-end flex-wrap gap-3 flex-1">
        <div class="flex flex-col flex-1 w-full min-w-44 max-w-xs">
            <label class="form-label text-xs"><?= esc(lang('UserMng.search')) ?></label>
            <div class="relative">
                <i class="pi pi-search input-icon-left z-10"></i>
                <input
                    type="text"
                    name="q"
                    value="<?= esc($search ?? ($dataLike['q'] ?? ''), 'attr') ?>"
                    x-model="search"
                    placeholder="<?= esc(lang('UserMng.search_placeholder'), 'attr') ?>"
                    class="form-control pl-9"
                >
            </div>
        </div>
        <div class="flex flex-col w-full sm:w-44">
            <label class="form-label text-xs"><?= esc(lang('UserMng.email')) ?></label>
            <input
                type="text"
                name="email"
                value="<?= esc($emailFilter, 'attr') ?>"
                placeholder="<?= esc(lang('UserMng.email_filter_placeholder'), 'attr') ?>"
                class="form-control"
            >
        </div>
        <div class="flex flex-col w-full sm:w-44">
            <label class="form-label text-xs"><?= esc(lang('UserMng.groups_section')) ?></label>
            <select name="group" class="form-select w-full">
                <option value=""><?= esc(lang('UserMng.all')) ?></option>
                <?php foreach (($groups ?? []) as $grp): ?>
                    <?php
                    $grpKey   = (string) ($grp['name'] ?? ($grp['key'] ?? ''));
                    $grpTitle = (string) ($grp['title'] ?? $grpKey);
                    ?>
                    <option value="<?= esc($grpKey, 'attr') ?>" <?= $selectedGroupFilter === $grpKey ? 'selected' : '' ?>>
                        <?= esc($grpTitle) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex flex-col w-full sm:w-36">
            <label class="form-label text-xs"><?= esc(lang('UserMng.status')) ?></label>
            <select name="active" class="form-select w-full">
                <option value=""><?= esc(lang('UserMng.all')) ?></option>
                <option value="1" <?= $selectedStatusFilter === '1' ? 'selected' : '' ?>><?= esc(lang('UserMng.active')) ?></option>
                <option value="0" <?= $selectedStatusFilter === '0' ? 'selected' : '' ?>><?= esc(lang('UserMng.inactive')) ?></option>
            </select>
        </div>
        <label class="inline-flex items-center gap-2 text-xs font-semibold text-ld cursor-pointer whitespace-nowrap pb-2">
            <input
                type="checkbox"
                name="has_direct_perms"
                value="1"
                <?= $onlyDirectPermsChecked ? 'checked' : '' ?>
                class="form-check-input"
            >
            <span><?= esc(lang('UserMng.filter_direct_perms_only')) ?></span>
        </label>
    </div>
    <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
        <a href="<?= esc(site_url('/usermng/reset'), 'attr') ?>" class="btn-outline"><?= esc(lang('App.action.reset')) ?></a>
        <button type="submit" class="btn"><?= esc(lang('UserMng.search')) ?></button>
    </div>
</form>
