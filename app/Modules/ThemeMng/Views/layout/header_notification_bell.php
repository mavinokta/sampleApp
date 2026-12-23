<?php
/**
 * ThemeMng — View Template (`layout/header_notification_bell.php`)
 *
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View      $this
 * @var list<array<string, mixed>>    $userMenuTabs
 * @var int                           $userMenuTotalUnread
 */
declare(strict_types=1);

if (empty($userMenuTabs)) {
    return;
}

$defaultBellTabKey = (string) ($userMenuTabs[0]['key'] ?? '');
foreach ($userMenuTabs as $bTab) {
    if ((int) ($bTab['unreadCount'] ?? 0) > 0) {
        $defaultBellTabKey = (string) $bTab['key'];
        break;
    }
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;
?>
<!-- Modular Notification Bell Dropdown (AddTabs/UserMenuTab: NotifyMng, Support, etc.) -->
<div
    class="relative"
    x-data="headerNotificationBellController(<?= esc((string) json_encode($defaultBellTabKey, $jsonFlags), 'attr') ?>, <?= (int) ($userMenuTotalUnread ?? 0) ?>)"
    @click.outside="bellOpen = false"
    @keydown.escape.window="bellOpen = false"
    @html-notifications-updated.window="syncFromExternal($event.detail)"
>
    <button
        type="button"
        @click="bellOpen = !bellOpen"
        class="relative p-2 rounded-md text-muted hover:text-primary hover:bg-lightprimary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
        title="<?= esc(lang('App.header.notifications'), 'attr') ?>"
        aria-label="<?= esc(lang('App.header.notifications'), 'attr') ?>"
        :aria-expanded="bellOpen"
        aria-haspopup="true"
    >
        <span
            x-show="remainingTotalUnread() > 0"
            class="absolute -top-0.5 -right-0.5 z-10 min-w-4.5 h-4.5 px-1 rounded-full bg-error text-white text-xs font-bold flex items-center justify-center shadow ring-2 ring-white dark:ring-dark"
            <?= (int) ($userMenuTotalUnread ?? 0) <= 0 ? 'x-cloak' : '' ?>
        >
            <span x-text="remainingTotalUnread()"><?= (int) ($userMenuTotalUnread ?? 0) ?></span>
            <span class="absolute inline-flex w-full h-full rounded-full bg-error opacity-75 animate-ping -z-10"></span>
        </span>
        <i class="pi pi-bell text-base"></i>
    </button>

    <div
        x-show="bellOpen"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="transform opacity-0 scale-95"
        x-transition:enter-end="transform opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="transform opacity-100 scale-100"
        x-transition:leave-end="transform opacity-0 scale-95"
        class="modal-card absolute right-0 mt-2 w-80 sm:w-96 p-3 z-50 space-y-2.5 shadow-xl"
        x-cloak
    >
        <div class="flex items-center justify-between pb-2 border-b border-ld">
            <div class="flex items-center gap-2">
                <i class="pi pi-bell text-sm text-primary"></i>
                <h5 class="text-sm font-bold text-ld"><?= esc(lang('App.header.notifications')) ?></h5>
                <span
                    x-show="remainingTotalUnread() > 0"
                    x-text="remainingTotalUnread()"
                    class="px-2 py-0.5 rounded-full text-xs font-bold bg-error text-white"
                ><?= (int) ($userMenuTotalUnread ?? 0) ?></span>
            </div>
            <button
                type="button"
                @click="bellOpen = false"
                aria-label="<?= esc(lang('App.header.close'), 'attr') ?>"
                class="text-muted hover:text-ld p-1 rounded-md cursor-pointer"
            >
                <i class="pi pi-times text-xs"></i>
            </button>
        </div>

        <p x-show="errorMessage !== ''" x-text="errorMessage" class="form-error mt-0!"></p>

        <nav class="sub-tab-bar overflow-x-auto flex-nowrap" role="tablist" aria-label="<?= esc(lang('App.header.notifications'), 'attr') ?>">
            <?php foreach ($userMenuTabs as $umTab):
                $tKey    = (string) ($umTab['key'] ?? '');
                $tUnread = (int) ($umTab['unreadCount'] ?? 0);
            ?>
            <button
                type="button"
                role="tab"
                id="bell-tab-<?= esc($tKey, 'attr') ?>"
                aria-controls="bell-panel-<?= esc($tKey, 'attr') ?>"
                @click.stop="activeBellTab = '<?= esc($tKey, 'js') ?>'"
                :aria-selected="activeBellTab === '<?= esc($tKey, 'js') ?>'"
                :class="activeBellTab === '<?= esc($tKey, 'js') ?>' ? 'sub-tab-item-active' : ''"
                class="sub-tab-item shrink-0"
            >
                <i class="<?= esc((string) ($umTab['icon'] ?? 'pi pi-bell'), 'attr') ?> text-xs"></i>
                <span><?= esc((string) $umTab['title']) ?></span>
                <span
                    class="<?= $tUnread > 0 ? 'px-1.5 py-0.5 rounded-full text-xs font-bold bg-error text-white' : 'badge-pill-primary opacity-75' ?>"
                    x-text="remainingTabUnread('<?= esc($tKey, 'js') ?>', <?= (int) $tUnread ?>)"
                >
                    <?= (int) $tUnread ?>
                </span>
            </button>
            <?php endforeach; ?>
        </nav>

        <?php
        $sanitizeBellUrl = static function (string $raw, bool $allowExternal = true): string {
            $clean = trim($raw);
            if ($clean === '' || $clean === '#') {
                return '#';
            }
            if (preg_match('/[\x00-\x1f\x7f\\\\]/', $clean) || str_starts_with($clean, '//')) {
                return '#';
            }
            if (preg_match('#^https?://#i', $clean)) {
                return $allowExternal ? $clean : '#';
            }
            if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $clean)) {
                return '#';
            }
            if (str_starts_with($clean, '/') || preg_match('#^[a-z0-9][a-z0-9/_\-?&=.%]*$#i', $clean)) {
                return $clean;
            }

            return '#';
        };
        foreach ($userMenuTabs as $umTab):
            $tabKey        = (string) ($umTab['key'] ?? '');
            $tabUnread     = (int) ($umTab['unreadCount'] ?? 0);
            $rawMarkAll    = $sanitizeBellUrl((string) ($umTab['markAllUrl'] ?? ''), false);
            $markAllUrl    = ($rawMarkAll !== '#' && ! preg_match('#^https?://#i', $rawMarkAll)) ? $rawMarkAll : '';
            $rawViewAll    = $sanitizeBellUrl((string) ($umTab['viewAllUrl'] ?? ''), false);
            $viewAllUrl    = ($rawViewAll !== '#' && ! preg_match('#^https?://#i', $rawViewAll)) ? $rawViewAll : '';
        ?>
        <div
            role="tabpanel"
            id="bell-panel-<?= esc($tabKey, 'attr') ?>"
            aria-labelledby="bell-tab-<?= esc($tabKey, 'attr') ?>"
            x-show="activeBellTab === '<?= esc($tabKey, 'js') ?>'"
            class="space-y-1.5"
        >
            <?php if (! empty($umTab['items'])): ?>
            <div x-show="remainingTabUnread('<?= esc($tabKey, 'js') ?>', <?= (int) $tabUnread ?>) > 0" class="space-y-1.5 max-h-64 overflow-y-auto pr-0.5">
                <?php foreach ((array) $umTab['items'] as $idx => $alertItem):
                    $alertId        = (string) ($alertItem['id'] ?? $idx);
                    $alertUniqueKey = $tabKey . ':' . $alertId;
                    $safeReadApi    = $sanitizeBellUrl((string) ($alertItem['markReadApiUrl'] ?? ''), false);
                    $safeReadPost   = $sanitizeBellUrl((string) ($alertItem['readPostUrl'] ?? ''), false);
                    $safeDest       = $sanitizeBellUrl((string) ($alertItem['readUrl'] ?? $alertItem['url'] ?? '/dashboard'), true);
                    $isExternalDest = (bool) preg_match('#^https?://#i', $safeDest);
                    if ($isExternalDest) {
                        $resolvedHref = $safeDest;
                    } elseif ($safeDest === '#') {
                        $resolvedHref = '#';
                    } else {
                        $resolvedHref = site_url($safeDest);
                    }
                    $resolvedApiUrl  = $safeReadApi !== '#' ? site_url($safeReadApi) : '';
                    $resolvedPostUrl = $safeReadPost !== '#' ? site_url($safeReadPost) : '';
                ?>
                <?php if ($resolvedPostUrl !== ''): ?>
                <form
                    x-show="!isAlertDismissed('<?= esc($tabKey, 'js') ?>', '<?= esc($alertUniqueKey, 'js') ?>')"
                    method="post"
                    action="<?= esc($resolvedPostUrl, 'attr') ?>"
                    @submit="if (submittingPostKey === '<?= esc($alertUniqueKey, 'js') ?>') { $event.preventDefault(); return; } submittingPostKey = '<?= esc($alertUniqueKey, 'js') ?>'"
                    class="block"
                >
                    <?= csrf_field() ?>
                    <button
                        type="submit"
                        :disabled="submittingPostKey === '<?= esc($alertUniqueKey, 'js') ?>'"
                        class="w-full text-left block p-2.5 rounded-md bg-lightwarning/70 dark:bg-darkwarning/40 hover:bg-lightwarning dark:hover:bg-darkwarning border border-warning/30 transition cursor-pointer disabled:opacity-60"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <span class="text-xs font-bold text-ld leading-snug"><?= esc((string) ($alertItem['title'] ?? '')) ?></span>
                            <?php if (! empty($alertItem['badge'])): ?>
                            <span class="px-1.5 py-0.5 rounded text-xs font-semibold bg-warning/15 text-warningemphasis dark:text-warning shrink-0"><?= esc((string) $alertItem['badge']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (! empty($alertItem['subtitle'])): ?>
                        <p class="mt-0.5 text-xs text-muted line-clamp-2"><?= esc((string) $alertItem['subtitle']) ?></p>
                        <?php endif; ?>
                        <?php if (! empty($alertItem['time'])): ?>
                        <p class="mt-1 text-xs text-muted"><?= esc((string) $alertItem['time']) ?></p>
                        <?php endif; ?>
                    </button>
                </form>
                <?php elseif ($resolvedApiUrl !== ''): ?>
                <a
                    x-show="!isAlertDismissed('<?= esc($tabKey, 'js') ?>', '<?= esc($alertUniqueKey, 'js') ?>')"
                    href="<?= esc($resolvedHref, 'attr') ?>"
                    <?= $isExternalDest ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                    @click.prevent="clickMarkRead($event, '<?= esc($tabKey, 'js') ?>', '<?= esc($alertUniqueKey, 'js') ?>', <?= esc((string) json_encode($alertItem['id'] ?? $alertId, $jsonFlags), 'attr') ?>, '<?= esc($resolvedApiUrl, 'js') ?>', '<?= esc($resolvedHref, 'js') ?>', <?= $isExternalDest ? 'true' : 'false' ?>)"
                    class="block p-2.5 rounded-md bg-lightwarning/70 dark:bg-darkwarning/40 hover:bg-lightwarning dark:hover:bg-darkwarning border border-warning/30 transition cursor-pointer"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-xs font-bold text-ld leading-snug"><?= esc((string) ($alertItem['title'] ?? '')) ?></span>
                        <?php if (! empty($alertItem['badge'])): ?>
                        <span class="px-1.5 py-0.5 rounded text-xs font-semibold bg-warning/15 text-warningemphasis dark:text-warning shrink-0"><?= esc((string) $alertItem['badge']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (! empty($alertItem['subtitle'])): ?>
                    <p class="mt-0.5 text-xs text-muted line-clamp-2"><?= esc((string) $alertItem['subtitle']) ?></p>
                    <?php endif; ?>
                    <?php if (! empty($alertItem['time'])): ?>
                    <p class="mt-1 text-xs text-muted"><?= esc((string) $alertItem['time']) ?></p>
                    <?php endif; ?>
                </a>
                <?php else: ?>
                <a
                    x-show="!isAlertDismissed('<?= esc($tabKey, 'js') ?>', '<?= esc($alertUniqueKey, 'js') ?>')"
                    href="<?= esc($resolvedHref, 'attr') ?>"
                    <?= $isExternalDest ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                    class="block p-2.5 rounded-md bg-lightwarning/70 dark:bg-darkwarning/40 hover:bg-lightwarning dark:hover:bg-darkwarning border border-warning/30 transition"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-xs font-bold text-ld leading-snug"><?= esc((string) ($alertItem['title'] ?? '')) ?></span>
                        <?php if (! empty($alertItem['badge'])): ?>
                        <span class="px-1.5 py-0.5 rounded text-xs font-semibold bg-warning/15 text-warningemphasis dark:text-warning shrink-0"><?= esc((string) $alertItem['badge']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (! empty($alertItem['subtitle'])): ?>
                    <p class="mt-0.5 text-xs text-muted line-clamp-2"><?= esc((string) $alertItem['subtitle']) ?></p>
                    <?php endif; ?>
                    <?php if (! empty($alertItem['time'])): ?>
                    <p class="mt-1 text-xs text-muted"><?= esc((string) $alertItem['time']) ?></p>
                    <?php endif; ?>
                </a>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <div x-show="remainingTabUnread('<?= esc($tabKey, 'js') ?>', <?= (int) $tabUnread ?>) <= 0" x-cloak class="py-6 text-center text-muted">
                <p class="text-xs font-medium"><?= esc(lang('App.header.no_unread_notifications')) ?></p>
            </div>
            <?php else: ?>
            <div class="py-6 text-center text-muted">
                <p class="text-xs font-medium"><?= esc(lang('App.header.no_unread_notifications')) ?></p>
            </div>
            <?php endif; ?>

            <?php if ($markAllUrl !== '' || $viewAllUrl !== ''): ?>
            <div class="flex items-center gap-2 pt-1">
                <?php if ($markAllUrl !== '' && $tabUnread > 0): ?>
                <button
                    type="button"
                    x-show="remainingTabUnread('<?= esc($tabKey, 'js') ?>', <?= (int) $tabUnread ?>) > 0"
                    :disabled="markingAll"
                    @click="markAllTabRead('<?= esc($tabKey, 'js') ?>', <?= (int) $tabUnread ?>, '<?= esc(site_url($markAllUrl), 'js') ?>')"
                    class="btn-outline-sm flex-1 justify-center"
                >
                    <i class="pi pi-check-circle text-xs"></i>
                    <span><?= esc(lang('App.header.mark_all_read')) ?></span>
                </button>
                <?php endif; ?>
                <?php if ($viewAllUrl !== ''): ?>
                <a
                    href="<?= esc(site_url($viewAllUrl), 'attr') ?>"
                    class="flex-1 flex items-center justify-center gap-1.5 py-2 rounded-md text-xs font-semibold text-ld bg-lightgray dark:bg-darkgray hover:bg-lightprimary dark:hover:bg-darkprimary border border-ld transition"
                >
                    <span><?= esc(lang('App.header.view_all_notifications')) ?></span>
                    <i class="pi pi-arrow-right text-xs"></i>
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<script <?= csp_script_nonce() ?>>
/**
 * Builds the Alpine.js controller managing the modular HTML notification bell dropdown.
 *
 * @param {string} defaultTabKey Initial tab key with unread items
 * @param {number} initialTotalUnread Initial total unread notifications badge count
 * @returns {Object} Reactive bell state and POST read-marker handlers
 */
function headerNotificationBellController(defaultTabKey, initialTotalUnread) {
    return {
        bellOpen: false,
        activeBellTab: defaultTabKey || '',
        totalOffset: 0,
        tabOffsets: {},
        clearedTabs: {},
        dismissedKeys: {},
        serverTotalUnread: null,
        serverTabCounts: {},
        processingKey: '',
        submittingPostKey: '',
        markingAll: false,
        errorMessage: '',
        csrfUrl: <?= json_encode(site_url('/dashboard/csrf'), $jsonFlags) ?>,
        serverErrorLabel: <?= json_encode(lang('App.error.server_error'), $jsonFlags) ?>,

        /**
         * Returns the live remaining total unread notification count across all tabs.
         *
         * @returns {number}
         */
        remainingTotalUnread() {
            if (this.serverTotalUnread !== null) {
                return Math.max(0, Number(this.serverTotalUnread));
            }
            return Math.max(0, Number(initialTotalUnread || 0) - Number(this.totalOffset || 0));
        },

        /**
         * Returns the live remaining unread count for a single tab.
         *
         * @param {string} tabKey Tab identifier
         * @param {number} initialCount Initial server unread count
         * @returns {number}
         */
        remainingTabUnread(tabKey, initialCount) {
            if (this.clearedTabs[tabKey]) {
                return 0;
            }
            if (Object.prototype.hasOwnProperty.call(this.serverTabCounts, tabKey)) {
                return Math.max(0, Number(this.serverTabCounts[tabKey]));
            }
            return Math.max(0, Number(initialCount || 0) - Number(this.tabOffsets[tabKey] || 0));
        },

        /**
         * Synchronizes notification badge counts and dismissed items from sibling HTML banner/menu events.
         *
         * @param {Object|null} detail Custom event payload carrying updated tab metrics or dismissed IDs
         * @returns {void}
         */
        syncFromExternal(detail) {
            if (!detail || typeof detail !== 'object' || detail.source === 'bell') {
                return;
            }
            if (Array.isArray(detail.userMenuTabs)) {
                const nextCounts = {};
                let nextTotal = 0;
                const cleared = { ...this.clearedTabs };
                detail.userMenuTabs.forEach((t) => {
                    if (t && t.key) {
                        const cnt = Number(t.unreadCount || 0);
                        nextCounts[t.key] = cnt;
                        nextTotal += cnt;
                        if (cnt <= 0) {
                            cleared[t.key] = true;
                        }
                    }
                });
                this.serverTabCounts = nextCounts;
                this.serverTotalUnread = nextTotal;
                this.clearedTabs = cleared;
            }
            if (detail.dismissedAlertId !== undefined && detail.dismissedAlertId !== null) {
                const nextDismissed = { ...this.dismissedKeys };
                Object.keys(this.serverTabCounts).concat(['notify', 'notifymng']).forEach((k) => {
                    nextDismissed[k + ':' + String(detail.dismissedAlertId)] = true;
                });
                this.dismissedKeys = nextDismissed;
            }
        },

        /**
         * Checks whether an item or its entire tab has been marked read in the active view.
         *
         * @param {string} tabKey Tab identifier
         * @param {string} alertKey Unique item key
         * @returns {boolean}
         */
        isAlertDismissed(tabKey, alertKey) {
            return Boolean(this.clearedTabs[tabKey] || this.dismissedKeys[alertKey]);
        },

        /**
         * Resolves the active CSRF HTTP header name from site settings.
         *
         * @returns {string}
         */
        csrfHeaderName() {
            return (window.__SITE_SETTINGS__ && window.__SITE_SETTINGS__.csrfHeaderName) || 'X-CSRF-TOKEN';
        },

        /**
         * Validates that a notification navigation target uses a safe path or HTTP(S) scheme.
         *
         * @param {string|null|undefined} rawUrl Candidate destination URL
         * @returns {boolean}
         */
        isSafeNavUrl(rawUrl) {
            const clean = String(rawUrl || '').trim();
            return clean !== '' && clean !== '#' && (/^\/(?!\/)/.test(clean) || /^https?:\/\//i.test(clean));
        },

        /**
         * Returns true when an HTTP 403 JSON payload represents an RBAC or business denial rather than CSRF expiration.
         *
         * @param {Object|null} data Parsed JSON payload
         * @returns {boolean}
         */
        isPermissionOrBusiness403(data) {
            if (!data || typeof data !== 'object') {
                return false;
            }
            if (data.error_code === 'FORBIDDEN' || data.code === 'FORBIDDEN' || data.forbidden === true || data.permissionDenied === true) {
                return true;
            }
            if (data.success === false || data.status === 'error') {
                const msg = String(data.message || data.error || data.type || '');
                return !/csrf|disallowed|securityexception/i.test(msg);
            }
            return false;
        },

        /**
         * Redirects the browser when an API response returns 401 or redirects to login/pending action screens.
         *
         * @param {Response} res Fetch response
         * @param {Object|null} data Optional parsed JSON payload
         * @returns {boolean} True when browser navigation was triggered
         */
        handleAuthRedirect(res, data) {
            const target = data && typeof data.redirect === 'string' ? data.redirect.trim() : '';
            if (res.status === 401) {
                window.location.assign(target || '<?= esc(site_url('/login'), 'js') ?>');
                return true;
            }
            if (res.redirected && res.url) {
                try {
                    const rawPath = new URL(res.url, window.location.origin).pathname;
                    const bp = String((window.__SITE_SETTINGS__ && window.__SITE_SETTINGS__.basePath) || '');
                    const p = (bp && rawPath.startsWith(bp + '/')) ? rawPath.slice(bp.length) : rawPath;
                    if (p === '/login' || p.startsWith('/login/') || p.startsWith('/auth/a/')) {
                        window.location.assign(res.url);
                        return true;
                    }
                } catch (e) {
                    // Ignore malformed URL
                }
            }
            return false;
        },

        /**
         * Sends an authenticated POST request with `<meta>` CSRF synchronization and 403 retry.
         *
         * @param {string} url Target POST endpoint
         * @param {Object} payload JSON request body
         * @returns {Promise<Object>} Parsed JSON payload
         */
        async postWithCsrf(url, payload) {
            const csrfHeader = this.csrfHeaderName();
            const meta = document.querySelector('meta[name="' + csrfHeader + '"]') || document.querySelector('meta[name="X-CSRF-TOKEN"]');
            const sendReq = async (tok) => fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    [csrfHeader]: tok || ''
                },
                body: JSON.stringify(payload || {})
            });

            let res = await sendReq(meta ? meta.getAttribute('content') : '');
            if (res.status === 403) {
                const errData = await res.clone().json().catch(() => null);
                if (!this.isPermissionOrBusiness403(errData)) {
                    const csrfRes = await fetch(this.csrfUrl, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
                    });
                    if (this.handleAuthRedirect(csrfRes, null)) {
                        return { __authRedirected: true };
                    }
                    if (csrfRes.ok) {
                        const csrfJson = await csrfRes.json().catch(() => ({}));
                        if (csrfJson && csrfJson.csrfHash) {
                            if (typeof window.__syncCsrfTokenDom === 'function') {
                                window.__syncCsrfTokenDom(csrfJson.csrfHash);
                            } else if (meta) {
                                meta.setAttribute('content', csrfJson.csrfHash);
                            }
                            res = await sendReq(csrfJson.csrfHash);
                        }
                    }
                }
            }

            const hdrToken = res.headers.get(csrfHeader) || res.headers.get('X-CSRF-TOKEN') || res.headers.get('x-csrf-token');
            const json = await res.json().catch(() => ({}));
            const nextToken = hdrToken || (json && json.csrfHash) || '';
            if (nextToken) {
                if (typeof window.__syncCsrfTokenDom === 'function') {
                    window.__syncCsrfTokenDom(nextToken);
                } else if (meta) {
                    meta.setAttribute('content', nextToken);
                }
            }
            if (this.handleAuthRedirect(res, json)) {
                return { __authRedirected: true };
            }
            if (!res.ok || (json && json.status === 'error')) {
                throw new Error('Notification action failed');
            }
            return json;
        },

        /**
         * Emits cross-component HTML notification sync event for banners and user menu pills.
         *
         * @param {Object|null} json Server response JSON
         * @param {string} tabKey Affected tab identifier
         * @param {number|string|null} [alertId=null] Optional marked alert ID
         * @returns {void}
         */
        emitSyncEvent(json, tabKey, alertId = null) {
            if (json && Array.isArray(json.userMenuTabs)) {
                const nextCounts = {};
                let nextTotal = 0;
                json.userMenuTabs.forEach((t) => {
                    if (t && t.key) {
                        const cnt = Number(t.unreadCount || 0);
                        nextCounts[t.key] = cnt;
                        nextTotal += cnt;
                    }
                });
                this.serverTabCounts = nextCounts;
                this.serverTotalUnread = nextTotal;
            }
            window.dispatchEvent(new CustomEvent('html-notifications-updated', {
                detail: {
                    source: 'bell',
                    tabKey: tabKey,
                    dismissedAlertId: alertId,
                    tabCounts: { ...this.serverTabCounts },
                    userMenuTabs: json && Array.isArray(json.userMenuTabs) ? json.userMenuTabs : null,
                    bannerAnnouncements: json && Array.isArray(json.bannerAnnouncements) ? json.bannerAnnouncements : null
                }
            }));
        },

        /**
         * Marks an announcement notification as read via POST before navigating to its destination.
         *
         * @param {Event} event DOM click event
         * @param {string} tabKey Active tab identifier
         * @param {string} alertKey Unique alert identifier
         * @param {number|string} alertId Raw alert ID sent in payload
         * @param {string} apiUrl Server mark-read POST URL
         * @param {string} targetUrl Destination URL after marking read
         * @param {boolean} isExternal Whether destination opens in a new tab
         * @returns {Promise<void>}
         */
        async clickMarkRead(event, tabKey, alertKey, alertId, apiUrl, targetUrl, isExternal) {
            if (event) {
                event.preventDefault();
            }
            if (this.processingKey === alertKey) {
                return;
            }
            this.errorMessage = '';
            this.processingKey = alertKey;
            try {
                const json = await this.postWithCsrf(apiUrl, { alertId: alertId });
                if (json && json.__authRedirected) {
                    return;
                }
                this.dismissedKeys = { ...this.dismissedKeys, [alertKey]: true };
                this.tabOffsets = { ...this.tabOffsets, [tabKey]: Number(this.tabOffsets[tabKey] || 0) + 1 };
                this.totalOffset = Number(this.totalOffset || 0) + 1;
                this.emitSyncEvent(json, tabKey, alertId);
                this.bellOpen = false;
                if (this.isSafeNavUrl(targetUrl)) {
                    if (isExternal) {
                        window.open(targetUrl, '_blank', 'noopener,noreferrer');
                    } else {
                        window.location.href = targetUrl;
                    }
                }
            } catch (e) {
                this.errorMessage = this.serverErrorLabel;
            } finally {
                if (this.processingKey === alertKey) {
                    this.processingKey = '';
                }
            }
        },

        /**
         * Marks all notifications in the active tab as read via POST.
         *
         * @param {string} tabKey Active tab identifier
         * @param {number} initialCount Initial tab unread count
         * @param {string} markAllApiUrl Mark-all-read endpoint
         * @returns {Promise<void>}
         */
        async markAllTabRead(tabKey, initialCount, markAllApiUrl) {
            if (this.markingAll || !markAllApiUrl) {
                return;
            }
            this.errorMessage = '';
            this.markingAll = true;
            try {
                const json = await this.postWithCsrf(markAllApiUrl, {});
                if (json && json.__authRedirected) {
                    return;
                }
                const remaining = this.remainingTabUnread(tabKey, initialCount);
                this.clearedTabs = { ...this.clearedTabs, [tabKey]: true };
                this.totalOffset = Number(this.totalOffset || 0) + remaining;
                this.emitSyncEvent(json, tabKey, null);
            } catch (e) {
                this.errorMessage = this.serverErrorLabel;
            } finally {
                this.markingAll = false;
            }
        }
    };
}
</script>
