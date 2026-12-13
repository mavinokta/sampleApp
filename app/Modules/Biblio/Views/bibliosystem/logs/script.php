<?php
/**
 * Activity Logs (HTML + Alpine.js Engine) Script (`bibliosystem/logs/script.php`)
 *
 * - Included By : `app/Modules/Biblio/Views/bibliosystem/logs/index.php`
 * - Provides    : `systemLogsPage()` Alpine.js state factory for the Activity Logs screen.
 *
 * @var \CodeIgniter\View\View $this
 */
$bLogsJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<script <?= csp_script_nonce() ?>>
/**
 * Alpine.js component factory for the Activity Logs screen (`bibliosystem/logs/index.php`).
 *
 * @returns {object} Reactive state and modal helpers for inspecting and purging audit logs
 */
function systemLogsPage() {
    return {
        detailModalOpen: false,
        selectedLog: null,
        autoPurgeModalOpen: false,
        /**
         * Opens the log inspection modal for the given audit log payload.
         *
         * @param {Record<string, any>} logData Serialized modal payload from `ActivityLog::$modalPayload`
         * @returns {void}
         */
        openLogModal(logData) {
            this.selectedLog = logData;
            this.detailModalOpen = true;
        },
        /**
         * Formats an audit diff value (`old` or `new`) into a human-readable string.
         *
         * @param {any} val Raw diff value
         * @returns {string} Formatted string representation
         */
        formatDiffVal(val) {
            if (val === null || val === undefined || val === '') {
                return <?= json_encode(lang('BiblioSystem.audit.empty_val'), $bLogsJsonFlags) ?>;
            }
            if (typeof val === 'boolean') {
                return val ? <?= json_encode(lang('Book.field.active'), $bLogsJsonFlags) ?> : <?= json_encode(lang('Book.field.inactive'), $bLogsJsonFlags) ?>;
            }
            if (typeof val === 'object') {
                if (val.date) {
                    return String(val.date).slice(0, 10);
                }
                return JSON.stringify(val);
            }
            return String(val);
        }
    };
}
</script>

