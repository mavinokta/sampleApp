<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('UserMng.module_name')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * UserMng — Dual-Engine View Template (`usermng/list/index.php`)
 *
 * - Vue Mode  : Includes `usermng/list/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js view + `usermng/list/script.php`
 *
 * - Called By : `Modules\UserMng\Controllers\*Controller`
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $frontendEngine
 * @var string                 $viewFolder
 * @var string                 $subViewFolder
 * @var list<object|array<string, mixed>>|null $users
 * @var string|null            $search
 * @var array<string, mixed>|null $dataLike
 * @var array<string, mixed>|null $dataWhere
 * @var array<string, mixed>|null $dataOption
 * @var list<array<string, mixed>>|null $groups
 * @var array<string, int>|null     $summary
 * @var int|null                    $total
 * @var string|null            $pagerHtml
 * @var object|string|null     $pager
 * @var bool|null              $canAction
 * @var bool|null              $canView
 * @var bool|null              $canRoles
 * @var bool|null              $canManageRoles
 * @var string|null            $localeCode
 * @var string|null            $siteTitle
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\UserMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <?php
    $allowAction      = (bool) ($canAction ?? false);
    $allowView        = (bool) ($canView ?? false);
    $allowRoles       = (bool) ($canRoles ?? false);
    $allowManageRoles = (bool) ($canManageRoles ?? false);
    $emailFilter      = (string) ($dataLike['email'] ?? '');
    $listTotal        = (int) ($total ?? count($users ?? []));
    $isEnLocale       = ($localeCode ?? '') === 'en';
    $fmtTotal         = $isEnLocale ? number_format($listTotal, 0, '.', ',') : number_format($listTotal, 0, ',', '.');
    $rowCount         = count($users ?? []);
    $startRec         = $listTotal > 0 && $rowCount > 0 ? ((int) ($dataOption['start'] ?? 0) + 1) : 0;
    $endRec           = $listTotal > 0 && $rowCount > 0 ? min($startRec + $rowCount - 1, $listTotal) : 0;
    ?>

    <div class="py-4 space-y-6 text-ld select-text" x-data="userMngListApp()">
        <!-- Flash Notifications -->
        <?php if (session()->getFlashdata('status') || session()->getFlashdata('success')): ?>
            <div x-data="{ show: true }" x-show="show" class="alert-success justify-between shadow-xs">
                <div class="flex items-center gap-3">
                    <i class="pi pi-check-circle text-success"></i>
                    <span class="text-xs font-semibold"><?= esc(session()->getFlashdata('status') ?? session()->getFlashdata('success')) ?></span>
                </div>
                <button type="button" @click="show = false" class="text-muted hover:text-ld cursor-pointer" aria-label="<?= esc(lang('UserMng.camera.close'), 'attr') ?>"><i class="pi pi-times text-xs"></i></button>
            </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('error')): ?>
            <div x-data="{ show: true }" x-show="show" class="alert-error justify-between shadow-xs">
                <div class="flex items-center gap-3">
                    <i class="pi pi-exclamation-triangle text-error"></i>
                    <span class="text-xs font-semibold"><?= esc(session()->getFlashdata('error')) ?></span>
                </div>
                <button type="button" @click="show = false" class="text-muted hover:text-ld cursor-pointer" aria-label="<?= esc(lang('UserMng.camera.close'), 'attr') ?>"><i class="pi pi-times text-xs"></i></button>
            </div>
        <?php endif; ?>

        <div x-show="ajaxError" x-cloak class="alert-error justify-between shadow-xs">
            <div class="flex items-center gap-3">
                <i class="pi pi-exclamation-triangle text-error"></i>
                <span class="text-xs font-semibold" x-text="ajaxError"></span>
            </div>
            <button type="button" @click="ajaxError = ''" class="text-muted hover:text-ld cursor-pointer" aria-label="<?= esc(lang('UserMng.camera.close'), 'attr') ?>"><i class="pi pi-times text-xs"></i></button>
        </div>

        <!-- Page Header & Action Bar -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-users text-base"></i></div>
                    <span><?= esc(lang('UserMng.module_name')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('App.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li><a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('UserMng.module_name')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('UserMng.list_title')) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if ($allowView || $allowAction): ?>
                    <a href="<?= esc(site_url('/usermng/export'), 'attr') ?>" class="btn-outline" title="<?= esc(lang('UserMng.export_csv_excel'), 'attr') ?>">
                        <i class="pi pi-download text-xs"></i>
                        <span><?= esc(lang('UserMng.csv_excel')) ?></span>
                    </a>
                <?php endif; ?>
                <?php if ($allowRoles): ?>
                    <a href="<?= esc(site_url('/rolemng'), 'attr') ?>" class="btn-outline">
                        <i class="pi pi-shield text-xs"></i>
                        <span><?= esc(lang('UserMng.permission_title')) ?></span>
                    </a>
                <?php endif; ?>
                <?php if ($allowAction): ?>
                    <a href="<?= esc(site_url('/usermng/add'), 'attr') ?>" class="btn">
                        <i class="pi pi-user-plus text-xs"></i>
                        <span><?= esc(lang('UserMng.new_user')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- KPI Summary Strip & Search Filters -->
        <?php
        $sumTotal               = (int) ($summary['total'] ?? $total ?? count($users ?? []));
        $sumActive              = (int) ($summary['active'] ?? 0);
        $sumInactive            = (int) ($summary['inactive'] ?? 0);
        $sumDirectPerms         = (int) ($summary['direct_perms'] ?? 0);
        $selectedGroupFilter    = (string) ($dataWhere['group'] ?? '');
        $selectedStatusFilter   = isset($dataWhere['active']) ? (string) $dataWhere['active'] : '';
        $onlyDirectPermsChecked = ((string) ($dataWhere['has_direct_perms'] ?? '') === '1');
        $isAllKpiActive         = ($selectedStatusFilter === '' && ! $onlyDirectPermsChecked && $selectedGroupFilter === '' && (string) ($search ?? ($dataLike['q'] ?? '')) === '' && $emailFilter === '');
        $orderParts             = preg_split('/\s+/', trim((string) ($dataOption['orderBy'] ?? 'id ASC'))) ?: [];
        $currentSortCol         = strtolower((string) ($orderParts[0] ?? 'id'));
        $currentSortDir         = strtoupper((string) ($orderParts[1] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        ?>
        <?= $this->setData([
            'sumTotal'               => $sumTotal,
            'sumActive'              => $sumActive,
            'sumInactive'            => $sumInactive,
            'sumDirectPerms'         => $sumDirectPerms,
            'selectedGroupFilter'    => $selectedGroupFilter,
            'selectedStatusFilter'   => $selectedStatusFilter,
            'onlyDirectPermsChecked' => $onlyDirectPermsChecked,
            'isAllKpiActive'         => $isAllKpiActive,
            'emailFilter'            => $emailFilter,
        ])->include('Modules\UserMng\Views\usermng\list\filters_strip') ?>

        <!-- Top Pagination Bar -->
        <div class="card px-5 py-3 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-muted">
            <div class="flex items-center gap-3">
                <div class="flex items-center gap-1.5">
                    <span class="text-xs font-semibold"><?= esc(lang('App.pagination.per_page')) ?></span>
                    <form action="<?= esc(site_url('/usermng'), 'attr') ?>" method="post" class="inline">
                        <?= csrf_field() ?>
                        <select name="userLimit" data-auto-submit="1" class="rounded-md border border-ld bg-lightgray dark:bg-darkgray px-2 py-1 text-xs font-bold text-ld focus:outline-hidden cursor-pointer">
                            <option value="10" <?= ($dataOption['limit'] ?? 10) == 10 ? 'selected' : '' ?>>10</option>
                            <option value="20" <?= ($dataOption['limit'] ?? 10) == 20 ? 'selected' : '' ?>>20</option>
                            <option value="50" <?= ($dataOption['limit'] ?? 10) == 50 ? 'selected' : '' ?>>50</option>
                            <option value="100" <?= ($dataOption['limit'] ?? 10) == 100 ? 'selected' : '' ?>>100</option>
                        </select>
                    </form>
                </div>
                <span><?= esc(lang('UserMng.total_prefix')) ?> <span class="font-bold text-ld"><?= esc($fmtTotal) ?></span> <?= esc(lang('UserMng.records_from')) ?> <span class="font-bold text-ld"><?= esc((string) $startRec) ?> - <?= esc((string) $endRec) ?></span> <?= esc(lang('UserMng.showing_sfx')) ?></span>
            </div>
            <div><?= $pagerHtml ?? (is_object($pager) ? $pager->links('default', 'tailwind') : $pager) ?></div>
        </div>

        <!-- Users Data Table -->
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs font-sans">
                    <thead>
                        <tr class="table-header-row">
                            <?php
                            $sortableColumns = [
                                ['key' => 'id',          'label' => lang('UserMng.id'),              'cls' => 'p-3.5 w-16',             'center' => false],
                                ['key' => 'username',    'label' => lang('UserMng.username'),        'cls' => 'p-3.5',                  'center' => false],
                                ['key' => 'full_name',   'label' => lang('UserMng.name_surname'),    'cls' => 'p-3.5',                  'center' => false],
                                ['key' => 'email',       'label' => lang('UserMng.email'),           'cls' => 'p-3.5',                  'center' => false],
                                ['key' => '',            'label' => lang('UserMng.groups_section'),  'cls' => 'p-3.5',                  'center' => false],
                                ['key' => 'last_active', 'label' => lang('UserMng.last_active_col'), 'cls' => 'p-3.5 w-36',             'center' => false],
                                ['key' => 'active',      'label' => lang('UserMng.status'),          'cls' => 'p-3.5 text-center w-24', 'center' => true],
                            ];
                            foreach ($sortableColumns as $colMeta):
                                $colKey = $colMeta['key'];
                                if ($colKey === ''):
                            ?>
                                    <th class="<?= esc($colMeta['cls'], 'attr') ?>"><?= esc($colMeta['label']) ?></th>
                                <?php
                                else:
                                    $sortIcon = 'pi-sort-alt text-muted opacity-50';
                                    if ($currentSortCol === $colKey) {
                                        $sortIcon = $currentSortDir === 'ASC' ? 'pi-sort-amount-up text-primary' : 'pi-sort-amount-down text-primary';
                                    }
                                ?>
                                    <th
                                        tabindex="0"
                                        @click="submitSort('<?= esc($colKey, 'js') ?>', '<?= esc($currentSortCol, 'js') ?>', '<?= esc($currentSortDir, 'js') ?>')"
                                        @keydown.enter.prevent="submitSort('<?= esc($colKey, 'js') ?>', '<?= esc($currentSortCol, 'js') ?>', '<?= esc($currentSortDir, 'js') ?>')"
                                        @keydown.space.prevent="submitSort('<?= esc($colKey, 'js') ?>', '<?= esc($currentSortCol, 'js') ?>', '<?= esc($currentSortDir, 'js') ?>')"
                                        class="<?= esc($colMeta['cls'], 'attr') ?> cursor-pointer hover:text-ld transition-colors"
                                    >
                                        <div class="flex items-center <?= $colMeta['center'] ? 'justify-center ' : '' ?>gap-1">
                                            <span><?= esc($colMeta['label']) ?></span>
                                            <i class="pi text-xs <?= esc($sortIcon, 'attr') ?>"></i>
                                        </div>
                                    </th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <th class="p-3.5 text-right w-32"><?= esc(lang('UserMng.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border dark:divide-darkborder">
                        <?php if (isset($users) && count($users) > 0) : ?>
                            <?php foreach ($users as $user) : ?>
                                <?php
                                    $uArr         = is_object($user) ? (array) $user : (is_array($user) ? $user : []);
                                    $uId          = $uArr['id'] ?? '';
                                    $uName        = (string) ($uArr['username'] ?? '');
                                    $uEmail       = (string) ($uArr['email'] ?? '');
                                    $uFirstName   = (string) ($uArr['first_name'] ?? '');
                                    $uLastName    = (string) ($uArr['last_name'] ?? '');
                                    $uRawFull     = (string) ($uArr['full_name'] ?? '');
                                    $uFullName    = trim("{$uFirstName} {$uLastName}") ?: (trim($uRawFull) ?: '-');
                                    $uActive      = $uArr['active'] ?? 1;
                                    $uThumb       = $uArr['profileThumbUrl'] ?? ($uArr['profileImageUrl'] ?? null);
                                    $uIsSelf      = (bool) ($uArr['is_self'] ?? false);
                                    $uCanManage   = (bool) ($uArr['can_manage'] ?? true);
                                    $rowCanManage = $allowAction && $uCanManage;
                                    $uLastActive  = $uArr['last_active_display'] ?? null;

                                    $uGroups = $uArr['groups'] ?? [];
                                    if (empty($uGroups)) {
                                        $uGroupVal = (string) ($uArr['group'] ?? 'User');
                                        $uGroups   = [['key' => 'user', 'title' => ucfirst($uGroupVal)]];
                                    }
                                    $uInitial = mb_strtoupper(mb_substr($uName ?: 'U', 0, 1, 'UTF-8'), 'UTF-8');
                                ?>
                                <tr class="table-row">
                                    <td class="p-3.5 font-mono text-xs text-muted"><?= esc((string) $uId) ?></td>
                                    <td class="p-3.5 font-semibold text-ld">
                                        <div class="flex items-center gap-2">
                                            <?php if ($rowCanManage || $allowView): ?>
                                                <a href="<?= esc(site_url('/usermng/edit/' . $uId), 'attr') ?>" class="flex items-center gap-2 min-w-0 hover:text-primary transition-colors">
                                                    <div class="w-7 h-7 rounded-full overflow-hidden bg-lightprimary text-primary font-bold text-xs flex items-center justify-center border border-primary/25 shrink-0">
                                                        <?php if (! empty($uThumb)): ?>
                                                            <img src="<?= esc($uThumb, 'attr') ?>" alt="<?= esc($uName, 'attr') ?>" class="w-full h-full object-cover" />
                                                        <?php else: ?>
                                                            <?= esc($uInitial) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <span class="truncate" title="<?= esc($uName, 'attr') ?>"><?= esc($uName) ?></span>
                                                </a>
                                            <?php else: ?>
                                                <div class="w-7 h-7 rounded-full overflow-hidden bg-lightprimary text-primary font-bold text-xs flex items-center justify-center border border-primary/25 shrink-0">
                                                    <?php if (! empty($uThumb)): ?>
                                                        <img src="<?= esc($uThumb, 'attr') ?>" alt="<?= esc($uName, 'attr') ?>" class="w-full h-full object-cover" />
                                                    <?php else: ?>
                                                        <?= esc($uInitial) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="truncate" title="<?= esc($uName, 'attr') ?>"><?= esc($uName) ?></span>
                                            <?php endif; ?>
                                            <?php if ($uIsSelf): ?>
                                                <span class="badge-info shrink-0"><?= esc(lang('UserMng.you_badge')) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="p-3.5 text-ld font-medium">
                                        <span class="block truncate" title="<?= esc($uFullName, 'attr') ?>"><?= esc($uFullName) ?></span>
                                    </td>
                                    <td class="p-3.5 text-ld">
                                        <span class="block truncate font-mono text-xs" title="<?= esc($uEmail, 'attr') ?>"><?= esc($uEmail ?: '-') ?></span>
                                    </td>
                                    <td class="p-3.5">
                                        <?php
                                        $rawDirectPerms  = $uArr['direct_permissions'] ?? [];
                                        $directPerms     = is_array($rawDirectPerms) ? $rawDirectPerms : [];
                                        $directPermCount = (int) ($uArr['direct_permission_count'] ?? count($directPerms));
                                        $canClickPerms   = $rowCanManage && $allowManageRoles;
                                        $directPermTitle = ($canClickPerms ? lang('UserMng.direct_perms_tooltip') : lang('UserMng.direct_perms_readonly_tooltip')) . ' ' . implode(', ', $directPerms);
                                        ?>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <?php foreach ($uGroups as $g): ?>
                                                <?php
                                                if (is_array($g)) {
                                                    $gKey        = (string) ($g['key'] ?? $g['name'] ?? 'user');
                                                    $gTitle      = (string) ($g['title'] ?? $g['name'] ?? $g['key'] ?? 'User');
                                                    $gBadgeClass = (string) ($g['badge_class'] ?? 'badge-neutral');
                                                } elseif (is_object($g)) {
                                                    $gKey        = (string) ($g->key ?? $g->name ?? 'user');
                                                    $gTitle      = (string) ($g->title ?? $g->name ?? $g->key ?? 'User');
                                                    $gBadgeClass = (string) ($g->badge_class ?? 'badge-neutral');
                                                } else {
                                                    $gKey        = (string) $g;
                                                    $gTitle      = (string) $g;
                                                    $gBadgeClass = 'badge-neutral';
                                                }
                                                ?>
                                                <span class="<?= esc($gBadgeClass, 'attr') ?>">
                                                    <?php if (strtolower($gKey) === 'superadmin'): ?>
                                                        <i class="pi pi-shield text-xs"></i>
                                                    <?php endif; ?>
                                                    <span><?= esc($gTitle) ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                            <?php if ($directPermCount > 0): ?>
                                                <?php if ($canClickPerms): ?>
                                                    <a
                                                        href="<?= esc(site_url('/usermng/edit/' . $uId) . '?tab=permissions&cat=direct', 'attr') ?>"
                                                        class="badge-warning hover:opacity-85 transition-opacity"
                                                        title="<?= esc($directPermTitle, 'attr') ?>"
                                                    >
                                                        <i class="pi pi-key text-xs"></i>
                                                        <span>+<?= esc((string) $directPermCount) ?> <?= esc(lang('UserMng.direct_perms_sfx')) ?></span>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="badge-warning" title="<?= esc($directPermTitle, 'attr') ?>">
                                                        <i class="pi pi-key text-xs"></i>
                                                        <span>+<?= esc((string) $directPermCount) ?> <?= esc(lang('UserMng.direct_perms_sfx')) ?></span>
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="p-3.5 font-mono text-xs text-muted whitespace-nowrap">
                                        <?= esc($uLastActive ?: lang('UserMng.never_active')) ?>
                                    </td>
                                    <td class="p-3.5 text-center" x-data="{ uActive: <?= $uActive ? 1 : 0 ?> }" @usermng-active-updated.window="if ($event.detail.id === <?= (int) $uId ?>) { uActive = $event.detail.active }">
                                        <?php if ($uIsSelf || ! $rowCanManage): ?>
                                            <button
                                                type="button"
                                                disabled
                                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border opacity-60 cursor-not-allowed <?= $uActive ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld' ?>"
                                                title="<?= esc($uIsSelf ? lang('UserMng.self_status_locked_hint') : lang('UserMng.protected_account_hint'), 'attr') ?>"
                                            >
                                                <span class="w-1.5 h-1.5 rounded-full <?= $uActive ? 'bg-success' : 'bg-bodytext/60' ?>"></span>
                                                <span><?= esc($uActive ? lang('UserMng.active') : lang('UserMng.inactive')) ?></span>
                                            </button>
                                        <?php else: ?>
                                            <button
                                                type="button"
                                                :disabled="Boolean(togglingIds[<?= (int) $uId ?>])"
                                                @click="uActive = await toggleUserActive(<?= (int) $uId ?>, uActive)"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border cursor-pointer hover:scale-105 transition-transform disabled:opacity-60 disabled:cursor-wait"
                                                :class="uActive ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'"
                                                :title="uActive ? '<?= esc(lang('UserMng.inactive'), 'js') ?>' : '<?= esc(lang('UserMng.active'), 'js') ?>'"
                                            >
                                                <span class="w-1.5 h-1.5 rounded-full" :class="uActive ? 'bg-success' : 'bg-bodytext/60'"></span>
                                                <span x-text="uActive ? '<?= esc(lang('UserMng.active'), 'js') ?>' : '<?= esc(lang('UserMng.inactive'), 'js') ?>'"></span>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <div class="table-actions">
                                            <?php if (! $rowCanManage): ?>
                                                <?php if ($allowView): ?>
                                                    <a href="<?= esc(site_url('/usermng/edit/' . $uId), 'attr'); ?>" class="btn-action-view" title="<?= esc(lang('UserMng.view_only_hint'), 'attr') ?>" aria-label="<?= esc(lang('UserMng.view_only_hint'), 'attr') ?>">
                                                        <i class="pi pi-eye text-xs"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-lightgray dark:bg-darkgray text-muted cursor-not-allowed" title="<?= esc(lang('UserMng.protected_account_hint'), 'attr') ?>" aria-label="<?= esc(lang('UserMng.protected_account_hint'), 'attr') ?>">
                                                        <i class="pi pi-lock text-xs"></i>
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?php if ($allowManageRoles): ?>
                                                    <a href="<?= esc(site_url('/usermng/edit/' . $uId) . '?tab=permissions', 'attr') ?>" class="btn-action-view" title="<?= esc(lang('UserMng.quick_permissions_hint'), 'attr') ?>" aria-label="<?= esc(lang('UserMng.quick_permissions_hint'), 'attr') ?>">
                                                        <i class="pi pi-shield text-xs"></i>
                                                    </a>
                                                <?php endif; ?>
                                                <a href="<?= esc(site_url('/usermng/edit/' . $uId), 'attr'); ?>" class="btn-action-edit" title="<?= esc(lang('UserMng.edit'), 'attr') ?>" aria-label="<?= esc(lang('UserMng.edit'), 'attr') ?>">
                                                    <i class="pi pi-pencil text-xs"></i>
                                                </a>
                                                <?php if ($uIsSelf): ?>
                                                    <button
                                                        type="button"
                                                        disabled
                                                        class="btn-action-delete opacity-40 cursor-not-allowed"
                                                        title="<?= esc(lang('UserMng.self_delete_locked_hint'), 'attr') ?>"
                                                        aria-label="<?= esc(lang('UserMng.self_delete_locked_hint'), 'attr') ?>"
                                                    >
                                                        <i class="pi pi-trash text-xs"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button
                                                        type="button"
                                                        data-delete-url="<?= esc(site_url('/usermng/delete/' . $uId), 'attr') ?>"
                                                        data-delete-title="<?= esc($uName . ($uFullName !== '-' ? " ({$uFullName})" : ''), 'attr') ?>"
                                                        @click="openDeleteModal($el)"
                                                        class="btn-action-delete"
                                                        title="<?= esc(lang('UserMng.delete'), 'attr') ?>"
                                                        aria-label="<?= esc(lang('UserMng.delete'), 'attr') ?>"
                                                    >
                                                        <i class="pi pi-trash text-xs"></i>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <tr>
                                <td colspan="8" class="p-6">
                                    <div class="empty-state flex flex-col items-center justify-center gap-3">
                                        <i class="pi pi-users text-3xl text-muted"></i>
                                        <span><?= esc(lang('App.no_records')) ?></span>
                                        <?php if (! $isAllKpiActive): ?>
                                            <a href="<?= esc(site_url('/usermng/reset'), 'attr') ?>" class="btn-outline-sm text-xs">
                                                <i class="pi pi-refresh text-xs"></i>
                                                <span><?= esc(lang('App.action.reset')) ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Bottom Pagination Bar -->
            <?php if (isset($pagerHtml) || isset($pager)): ?>
                <div class="p-4 border-t border-ld bg-lightgray/50 dark:bg-darkgray/30 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs font-semibold text-muted">
                    <div class="flex items-center gap-3">
                        <span><?= esc(lang('UserMng.total_prefix')) ?> <span class="font-bold text-ld"><?= esc($fmtTotal) ?></span> <?= esc(lang('UserMng.records_from')) ?> <span class="font-bold text-ld"><?= esc((string) $startRec) ?> - <?= esc((string) $endRec) ?></span> <?= esc(lang('UserMng.showing_sfx')) ?></span>
                    </div>
                    <div class="flex items-center gap-4">
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-semibold"><?= esc(lang('App.pagination.per_page')) ?></span>
                            <form method="post" action="<?= esc(site_url('/usermng'), 'attr') ?>" class="inline">
                                <?= csrf_field() ?>
                                <select name="userLimit" data-auto-submit="1" class="rounded-md border border-ld bg-white dark:bg-dark px-2 py-1 text-xs font-bold text-ld focus:outline-hidden cursor-pointer">
                                    <option value="10" <?= ($dataOption['limit'] ?? 10) == 10 ? 'selected' : '' ?>>10</option>
                                    <option value="20" <?= ($dataOption['limit'] ?? 10) == 20 ? 'selected' : '' ?>>20</option>
                                    <option value="50" <?= ($dataOption['limit'] ?? 10) == 50 ? 'selected' : '' ?>>50</option>
                                    <option value="100" <?= ($dataOption['limit'] ?? 10) == 100 ? 'selected' : '' ?>>100</option>
                                </select>
                            </form>
                        </div>
                        <div>
                            <?= $pagerHtml ?? (is_object($pager) ? $pager->links('default', 'tailwind') : $pager) ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Delete Confirmation Modal -->
        <?= $this->include('Modules\UserMng\Views\usermng\list\delete_modal') ?>
    </div>
    <?= $this->include('Modules\UserMng\Views\usermng\list\script') ?>
<?php endif; ?>

<?= $this->endSection() ?>
