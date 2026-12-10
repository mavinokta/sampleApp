<?php
/**
 * ThemeMng — HTML + Alpine.js Engine Script (`dashboard/main/script.php`)
 *
 * - Included By : `app/Modules/ThemeMng/Views/dashboard/main/index.php`
 * - Provides    : Alpine.js reactive tab state and `?tab=` URL synchronization for `Dashboard`
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $initialTab
 */
$dashInitialTabJson = json_encode(
    (string) ($initialTab ?? 'overview'),
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE
);
?>
<script>
/**
 * Alpine.js controller for the central Dashboard view.
 *
 * @returns {Object} Reactive dashboard tab state and URL synchronizer
 */
function dashboardPage() {
    return {
        activeDashTab: <?= $dashInitialTabJson ?>,
        showFlashError: true,
        showFlashSuccess: true,

        /**
         * Activates a dashboard tab and synchronizes the `?tab=` URL query parameter.
         *
         * @param {string} tabKey Target dashboard tab key
         * @returns {void}
         */
        setDashTab(tabKey) {
            this.activeDashTab = tabKey;
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location.href);
                if (!tabKey || tabKey === 'overview') {
                    url.searchParams.delete('tab');
                } else {
                    url.searchParams.set('tab', tabKey);
                }
                window.history.replaceState({}, '', url.pathname + url.search + url.hash);
            }
        }
    };
}
</script>
