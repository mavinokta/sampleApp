<?php
/**
 * Sample List (HTML + Alpine.js Engine) Script (`sample/list/script.php`)
 *
 * - Included By : `app/Modules/Sample/Views/sample/list/index.php`
 * - Provides    : `sampleListPage(initData)` Alpine.js component state factory (live active/passive status toggle
 *                 `POST /sample/active/{id}`, live audit history updates, inline form toggle, and CSRF token sync).
 *
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed>   $item
 */
$sampleJsonFlags  = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
$sampleRecordId   = (int) ($item['id'] ?? 1);
$sampleInitActive = (int) ($item['is_active'] ?? 1) === 1;
$sampleInitName   = (string) ($item['name'] ?? 'Hello World!');
$sampleInitDesc   = (string) ($item['description'] ?? '');
$sampleUpdatedAt  = (string) ($item['updated_at'] ?? '');
?>
<script <?= csp_script_nonce() ?>>
const sampleListCsrf = <?= json_encode([
    'headerName' => csrf_header(),
    'tokenName'  => csrf_token(),
    'hash'       => csrf_hash(),
], $sampleJsonFlags) ?>;
const sampleActiveEndpoint = <?= json_encode(site_url('/sample/active/' . $sampleRecordId), $sampleJsonFlags) ?>;

/**
 * Creates the reactive Alpine.js state object for the Sample (Hello World) page.
 *
 * @param {Record<string, any>} [initData={}] Initial SSR flash messages and activity history
 * @returns {Record<string, any>} Alpine.js component state and action methods
 */
function sampleListPage(initData = {}) {
    const initialSuccess = String(initData.flashSuccess || '');
    const initialError = String(initData.flashError || '');
    const initialLogs = Array.isArray(initData.activityHistory) ? initData.activityHistory : [];

    return {
        editing: false,
        isActive: <?= $sampleInitActive ? 'true' : 'false' ?>,
        formActive: <?= $sampleInitActive ? 'true' : 'false' ?>,
        savedName: <?= json_encode($sampleInitName, $sampleJsonFlags) ?>,
        savedDesc: <?= json_encode($sampleInitDesc, $sampleJsonFlags) ?>,
        formName: <?= json_encode($sampleInitName, $sampleJsonFlags) ?>,
        formDesc: <?= json_encode($sampleInitDesc, $sampleJsonFlags) ?>,
        updatedAt: <?= json_encode($sampleUpdatedAt, $sampleJsonFlags) ?>,
        activityHistory: initialLogs,
        toggling: false,
        submitting: false,
        statusMsg: initialSuccess,
        errorMsg: initialError,
        /**
         * Auto-dismisses initial SSR success banners after 4 seconds for Vue parity.
         *
         * @returns {void}
         */
        init() {
            if (this.statusMsg) {
                setTimeout(() => {
                    this.statusMsg = '';
                }, 4000);
            }
        },
        /**
         * Toggles the inline SQL edit panel and restores saved values when closing.
         *
         * @returns {void}
         */
        toggleEdit() {
            this.editing = !this.editing;
            if (!this.editing) {
                this.formName = this.savedName;
                this.formDesc = this.savedDesc;
                this.formActive = this.isActive;
            }
        },
        /**
         * Synchronizes rotated CSRF token hash across DOM meta tags and hidden form inputs.
         *
         * @param {Record<string, any>|null} data Response payload containing `csrfName` and `csrfHash`
         * @returns {void}
         */
        syncCsrf(data) {
            if (!data || !data.csrfHash) {
                return;
            }
            sampleListCsrf.hash = data.csrfHash;
            if (typeof window.__syncCsrfTokenDom === 'function') {
                window.__syncCsrfTokenDom(data.csrfHash);
            }
            const csrfHeaderName = sampleListCsrf.headerName || 'X-CSRF-TOKEN';
            const meta = document.querySelector(`meta[name="${csrfHeaderName}"]`);
            if (meta) {
                meta.setAttribute('content', data.csrfHash);
            }
            const tokenName = data.csrfName || sampleListCsrf.tokenName;
            document.querySelectorAll(`input[name="${tokenName}"]`).forEach((el) => {
                el.value = data.csrfHash;
            });
        },
        /**
         * Sends an AJAX POST request to toggle `is_active` for the Sample SQL record.
         *
         * @returns {Promise<void>}
         */
        async toggleActive() {
            if (this.toggling) {
                return;
            }
            this.toggling = true;
            this.errorMsg = '';
            const csrfHeaderName = sampleListCsrf.headerName || 'X-CSRF-TOKEN';
            const csrfMetaEl = document.querySelector(`meta[name="${csrfHeaderName}"]`);
            const csrfHash = (csrfMetaEl && csrfMetaEl.getAttribute('content')) || sampleListCsrf.hash;

            try {
                const res = await fetch(sampleActiveEndpoint, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        [csrfHeaderName]: csrfHash,
                    },
                });
                const refreshed = res.headers && res.headers.get ? res.headers.get(csrfHeaderName) : null;
                if (refreshed) {
                    this.syncCsrf({ csrfHash: refreshed });
                }
                const rawText = await res.text();
                let data = null;
                try {
                    data = rawText ? JSON.parse(rawText) : null;
                } catch (parseErr) {
                    data = null;
                }
                this.syncCsrf(data);
                if (res.ok && data && data.success) {
                    this.isActive = Number(data.is_active) === 1;
                    this.formActive = this.isActive;
                    if (data.updated_at) {
                        this.updatedAt = data.updated_at;
                    }
                    if (Array.isArray(data.activityHistory)) {
                        this.activityHistory = data.activityHistory;
                    }
                    this.statusMsg = data.message || <?= json_encode(lang('Sample.view.status_updated_msg'), $sampleJsonFlags) ?>;
                    setTimeout(() => {
                        this.statusMsg = '';
                    }, 4000);
                } else {
                    this.errorMsg = (data && data.message) || <?= json_encode(lang('Sample.conn_error'), $sampleJsonFlags) ?>;
                }
            } catch (e) {
                this.errorMsg = <?= json_encode(lang('Sample.conn_error'), $sampleJsonFlags) ?>;
            } finally {
                this.toggling = false;
            }
        }
    };
}
window.sampleListPage = sampleListPage;
</script>
