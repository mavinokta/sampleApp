<?php
/**
 * Main Layout — User Profile & Logout Dropdown (`layout/header_user_menu.php`)
 * - Included By : `Modules\ThemeMng\Views\layout\header`
 *
 * @var \CodeIgniter\View\View     $this
 * @var string                     $currentUsername
 * @var string                     $currentUserGroupTitle
 * @var list<array<string, mixed>> $userMenuTabs
 * @var bool|null                  $siteAllowEngineSwitch
 * @var list<string>|null          $siteSupportedEngines
 * @var string|null                $activeLang
 */
declare(strict_types=1);

$shortcutTabs = [];
foreach (($userMenuTabs ?? []) as $uTab) {
    if (is_array($uTab) && ! empty($uTab['viewAllUrl'])) {
        $shortcutTabs[] = $uTab;
    }
}
$canSwitchEngine = ! empty($siteAllowEngineSwitch) && count($siteSupportedEngines ?? []) > 1;
$rawDisplayUser  = (string) ($currentUsername ?: lang('App.header.system_admin'));
$firstCharRaw    = mb_substr($rawDisplayUser, 0, 1, 'UTF-8');
$activeLangKey   = strtolower((string) ($activeLang ?? 'tr'));
$firstCharFixed  = in_array($activeLangKey, ['tr', 'az'], true) ? str_replace(['i', 'ı'], ['İ', 'I'], $firstCharRaw) : $firstCharRaw;
$userInitial     = mb_strtoupper($firstCharFixed, 'UTF-8');
?>
<!-- User Profile Dropdown -->
<div
    class="relative"
    x-data="{
        profileOpen: false,
        tabCounts: {},
        syncTabCounts(detail) {
            if (!detail || typeof detail !== 'object') {
                return;
            }
            if (Array.isArray(detail.userMenuTabs)) {
                const next = {};
                detail.userMenuTabs.forEach((t) => {
                    if (t && t.key) {
                        next[t.key] = Number(t.unreadCount || 0);
                    }
                });
                this.tabCounts = next;
                return;
            }
            if (detail.tabCounts && typeof detail.tabCounts === 'object') {
                this.tabCounts = { ...this.tabCounts, ...detail.tabCounts };
                return;
            }
            if (detail.tabKey && detail.dismissedAlertId === null) {
                this.tabCounts = { ...this.tabCounts, [detail.tabKey]: 0 };
            }
        },
        resolveTabUnread(tabKey, initialCount) {
            if (Object.prototype.hasOwnProperty.call(this.tabCounts, tabKey)) {
                return Number(this.tabCounts[tabKey]);
            }
            return Number(initialCount || 0);
        }
    }"
    @click.outside="profileOpen = false"
    @keydown.escape.window="profileOpen = false"
    @html-notifications-updated.window="syncTabCounts($event.detail)"
>
    <button
        type="button"
        @click="profileOpen = !profileOpen"
        :aria-expanded="profileOpen"
        aria-haspopup="menu"
        aria-label="<?= esc(lang('App.nav.profile') . ' - ' . $rawDisplayUser, 'attr') ?>"
        class="flex items-center gap-3 p-1.5 rounded-md hover:bg-lightprimary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
    >
        <div class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center font-bold text-xs shadow-sm">
            <?= esc($userInitial) ?>
        </div>
        <div class="hidden sm:flex flex-col text-left">
            <span class="text-xs font-semibold text-ld leading-tight"><?= esc($rawDisplayUser) ?></span>
            <span class="text-xs text-muted"><?= esc($currentUserGroupTitle ?: lang('App.header.system_admin')) ?></span>
        </div>
        <i class="pi pi-chevron-down text-xs text-muted hidden sm:block"></i>
    </button>

    <!-- Profile Dropdown Menu -->
    <div
        x-show="profileOpen"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="transform opacity-0 scale-95"
        x-transition:enter-end="transform opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="transform opacity-100 scale-100"
        x-transition:leave-end="transform opacity-0 scale-95"
        role="menu"
        aria-label="<?= esc(lang('App.nav.profile'), 'attr') ?>"
        class="absolute right-0 mt-2 w-64 rounded-md bg-white dark:bg-dark border border-ld shadow-md dark:shadow-dark-md p-2 z-50 divide-y divide-border dark:divide-darkborder"
        x-cloak
    >
        <div class="p-3 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <p class="text-xs text-muted"><?= esc(lang('App.header.logged_in_user')) ?></p>
                <p class="text-sm font-bold text-ld truncate"><?= esc($rawDisplayUser) ?></p>
            </div>
            <span class="px-2 py-0.5 rounded-md bg-lightprimary dark:bg-darkprimary text-xs font-semibold text-primary shrink-0">
                <?= esc($currentUserGroupTitle ?: lang('App.header.system_admin')) ?>
            </span>
        </div>

        <div class="py-1.5 space-y-0.5">
            <a role="menuitem" href="<?= esc(site_url('/profile'), 'attr') ?>" class="flex items-center gap-3 px-3 py-2 rounded-md text-xs font-medium text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary transition">
                <i class="pi pi-user text-sm"></i>
                <span><?= esc(lang('App.nav.profile')) ?></span>
            </a>
            <?php foreach ($shortcutTabs as $sTab):
                $sKey    = (string) ($sTab['key'] ?? '');
                $sUnread = (int) ($sTab['unreadCount'] ?? 0);
                $sIcon   = (string) ($sTab['icon'] ?? 'pi pi-bell');
            ?>
            <a role="menuitem" href="<?= esc(site_url((string) $sTab['viewAllUrl']), 'attr') ?>" class="flex items-center justify-between gap-3 px-3 py-2 rounded-md text-xs font-medium text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary transition">
                <span class="flex items-center gap-3">
                    <i class="<?= esc($sIcon, 'attr') ?> text-sm"></i>
                    <span><?= esc((string) ($sTab['title'] ?? '')) ?></span>
                </span>
                <span
                    x-show="resolveTabUnread('<?= esc($sKey, 'js') ?>', <?= (int) $sUnread ?>) > 0"
                    x-text="resolveTabUnread('<?= esc($sKey, 'js') ?>', <?= (int) $sUnread ?>)"
                    <?= $sUnread <= 0 ? 'x-cloak' : '' ?>
                    class="badge-pill-primary"
                ><?= (int) $sUnread ?></span>
            </a>
            <?php endforeach; ?>
            <?php if ($canSwitchEngine): ?>
            <form method="post" action="<?= esc(site_url('/switch-engine/vue'), 'attr') ?>" class="sm:hidden">
                <?= csrf_field() ?>
                <button type="submit" role="menuitem" class="w-full text-left flex items-center gap-3 px-3 py-2 rounded-md text-xs font-medium text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary transition cursor-pointer">
                    <i class="pi pi-code text-sm"></i>
                    <span><?= esc(lang('App.dashboard_page.engine_switch_vue')) ?></span>
                </button>
            </form>
            <?php endif; ?>
        </div>
        <div class="pt-1.5">
            <a
                role="menuitem"
                href="<?= esc(site_url('/logout'), 'attr') ?>"
                data-clear-session-keys="ci4_flash_toast,modulemng_selected_key"
                class="flex items-center gap-3 px-3 py-2 rounded-md text-xs font-medium text-error hover:bg-lighterror dark:hover:bg-darkerror transition"
            >
                <i class="pi pi-sign-out text-sm"></i>
                <span><?= esc(lang('App.nav.logout')) ?></span>
            </a>
        </div>
    </div>
</div>
