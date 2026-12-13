<?php
/**
 * ThemeMng — HTML + Alpine.js Engine Script (`dashboard/main/script.php`)
 *
 * - Included By : `app/Modules/ThemeMng/Views/dashboard/main/index.php`
 * - Provides    : Alpine.js reactive tab state and `?tab=` URL synchronization for `Dashboard`
 *
 * @var \CodeIgniter\View\View         $this
 * @var string|null                    $initialTab
 * @var list<array<string, mixed>>|null $moduleDashboardTabs
 */
$jsonFlags          = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;
$dashInitialTabJson = json_encode((string) ($initialTab ?? 'overview'), $jsonFlags);
$dashValidTabsJson  = json_encode(
    array_values(array_merge(['overview'], array_column($moduleDashboardTabs ?? [], 'key'))),
    $jsonFlags
);
?>
<script <?= csp_script_nonce() ?>>
/**
 * Alpine.js controller for the central Dashboard view.
 *
 * @returns {Object} Reactive dashboard tab state and URL synchronizer
 */
function dashboardPage() {
    return {
        activeDashTab: <?= $dashInitialTabJson ?>,
        validTabs: <?= $dashValidTabsJson ?>,
        showFlashError: true,
        showFlashSuccess: true,

        /**
         * Registers browser history synchronization (`popstate`) for dashboard tabs.
         *
         * @returns {void}
         */
        init() {
            window.addEventListener('popstate', () => {
                const qTab = new URLSearchParams(window.location.search).get('tab');
                const nextKey = qTab || <?= $dashInitialTabJson ?>;
                this.activeDashTab = this.validTabs.includes(nextKey) ? nextKey : 'overview';
            });
        },

        /**
         * Activates a dashboard tab and synchronizes the `?tab=` URL query parameter.
         *
         * @param {string} tabKey Target dashboard tab key
         * @returns {void}
         */
        setDashTab(tabKey) {
            const safeKey = this.validTabs.includes(tabKey) ? tabKey : 'overview';
            this.activeDashTab = safeKey;
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location.href);
                if (!safeKey || safeKey === 'overview') {
                    url.searchParams.delete('tab');
                } else {
                    url.searchParams.set('tab', safeKey);
                }
                window.history.replaceState({}, '', url.pathname + url.search + url.hash);
            }
        }
    };
}
</script>
