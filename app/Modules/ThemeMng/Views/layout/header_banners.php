<?php
/**
 * Main Layout — Top Announcement Banners & Mandatory Acknowledgment Modal (`layout/header_banners.php`)
 * - Included By : `Modules\ThemeMng\Views\layout\tailwind`
 *
 * Renders unread group-targeted pinned announcements supplied via the `layout.head_state`
 * CI4 event without hard coupling ThemeMng to any optional module.
 *
 * @var \CodeIgniter\View\View     $this
 * @var list<array<string, mixed>> $bannerAnnouncements
 */
$bannerList = is_array($bannerAnnouncements ?? null) ? $bannerAnnouncements : [];
if ($bannerList === []) {
    return;
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;
?>
<div
    data-banners="<?= esc((string) json_encode($bannerList, $jsonFlags), 'attr') ?>"
    x-data="headerBannersController($el)"
    x-show="banners.length > 0"
>
    <!-- Inline Rollback Feedback on Server Failure -->
    <div x-show="errorMessage !== ''" x-cloak class="alert-error justify-between items-center py-2.5 px-4 mb-3 text-xs">
        <div class="flex items-center gap-2">
            <i class="pi pi-exclamation-circle text-sm shrink-0"></i>
            <span x-text="errorMessage"></span>
        </div>
        <button
            type="button"
            @click="errorMessage = ''"
            class="p-1 rounded-md hover:opacity-75 cursor-pointer"
            aria-label="<?= esc(lang('App.header.close'), 'attr') ?>"
        >
            <i class="pi pi-times text-xs"></i>
        </button>
    </div>

    <!-- Top Dismissible Banner Strip -->
    <div x-show="regularBanners().length > 0" class="space-y-2 mb-4">
        <template x-for="b in regularBanners()" :key="b.id">
            <div :class="alertClass(b.type)" class="justify-between items-start sm:items-center py-3 px-4 text-xs shadow-2xs">
                <div class="flex items-start gap-2.5 min-w-0">
                    <i :class="iconClass(b.type)" class="text-sm shrink-0 mt-0.5"></i>
                    <div class="min-w-0">
                        <div class="font-bold" x-text="b.title"></div>
                        <p class="opacity-90 mt-0.5" x-text="b.message"></p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <template x-if="isSafeUrl(b.link)">
                        <a
                            :href="b.link"
                            :target="isExternalUrl(b.link) ? '_blank' : null"
                            :rel="isExternalUrl(b.link) ? 'noopener noreferrer' : null"
                            class="btn-outline-sm text-xs"
                        >
                            <i class="pi pi-external-link text-xs"></i>
                            <span x-text="b.linkLabel || b.link"></span>
                        </a>
                    </template>
                    <button
                        type="button"
                        :disabled="isDismissing(b.id)"
                        @click="dismissBanner(b)"
                        class="btn-outline-sm text-xs"
                    >
                        <i class="pi pi-check text-xs"></i>
                        <span x-text="b.dismissLabel || defaultOkLabel"></span>
                    </button>
                </div>
            </div>
        </template>
    </div>

    <!-- Blocking Mandatory Acknowledgment Modal -->
    <template x-if="activeAckBanner()">
        <template x-teleport="body">
            <div class="modal-backdrop">
                <div role="dialog" aria-modal="true" aria-labelledby="ack-banner-title" aria-describedby="ack-banner-desc" class="modal-card max-w-lg">
                    <div class="section-header">
                        <h3 id="ack-banner-title" class="text-sm font-bold text-ld flex items-center gap-2">
                            <i :class="iconClass(activeAckBanner().type)" class="text-primary"></i>
                            <span x-text="activeAckBanner().title"></span>
                        </h3>
                    </div>
                    <div id="ack-banner-desc" :class="alertClass(activeAckBanner().type)" class="text-xs leading-relaxed">
                        <span x-text="activeAckBanner().message"></span>
                    </div>
                    <p x-show="errorMessage !== ''" x-text="errorMessage" class="form-error"></p>
                    <div class="form-actions">
                        <template x-if="isSafeUrl(activeAckBanner().link)">
                            <a
                                :href="activeAckBanner().link"
                                :target="isExternalUrl(activeAckBanner().link) ? '_blank' : null"
                                :rel="isExternalUrl(activeAckBanner().link) ? 'noopener noreferrer' : null"
                                class="btn-outline-sm"
                            >
                                <i class="pi pi-external-link text-xs"></i>
                                <span x-text="activeAckBanner().linkLabel || activeAckBanner().link"></span>
                            </a>
                        </template>
                        <button
                            type="button"
                            :disabled="isDismissing(activeAckBanner().id)"
                            @click="dismissBanner(activeAckBanner())"
                            class="btn-sm font-bold"
                        >
                            <i class="pi pi-check text-xs"></i>
                            <span x-text="activeAckBanner().ackLabel || activeAckBanner().dismissLabel || defaultOkLabel"></span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </template>
</div>
<script <?= csp_script_nonce() ?>>
/**
 * Builds the Alpine.js controller managing top pinned banners and mandatory acknowledgment modals.
 *
 * @param {HTMLElement} rootEl Host element carrying serialized `data-banners`
 * @returns {Object} Reactive Alpine component state and handlers
 */
function headerBannersController(rootEl) {
    return {
        banners: [],
        dismissingIds: {},
        errorMessage: '',
        defaultOkLabel: <?= json_encode(lang('App.action.ok'), $jsonFlags) ?>,
        serverErrorLabel: <?= json_encode(lang('App.error.server_error'), $jsonFlags) ?>,
        csrfUrl: <?= json_encode(site_url('/dashboard/csrf'), $jsonFlags) ?>,

        /**
         * Parses initial serialized announcements from the host data attribute.
         *
         * @returns {void}
         */
        init() {
            try {
                this.banners = JSON.parse((rootEl && rootEl.dataset.banners) || '[]');
            } catch (e) {
                this.banners = [];
            }
            window.addEventListener('html-notifications-updated', (event) => {
                const detail = event && event.detail;
                if (!detail || typeof detail !== 'object' || detail.source === 'banner') {
                    return;
                }
                if (Array.isArray(detail.bannerAnnouncements)) {
                    this.banners = detail.bannerAnnouncements;
                } else if (detail.dismissedAlertId !== undefined && detail.dismissedAlertId !== null) {
                    const dismissedId = Number(detail.dismissedAlertId);
                    this.banners = (this.banners || []).filter((b) => Number(b.id) !== dismissedId);
                } else if (detail.tabKey === 'notify' || detail.tabKey === 'notifymng') {
                    this.banners = [];
                }
            });
        },

        /**
         * Returns non-blocking top strip banners.
         *
         * @returns {Array<Object>}
         */
        regularBanners() {
            return (this.banners || []).filter((b) => !b.requireAck);
        },

        /**
         * Returns the first active mandatory-acknowledgment banner, if any.
         *
         * @returns {Object|null}
         */
        activeAckBanner() {
            return (this.banners || []).find((b) => Boolean(b.requireAck)) || null;
        },

        /**
         * Resolves TailwindAdmin alert classes for a banner severity type.
         *
         * @param {string} type Banner severity key
         * @returns {string}
         */
        alertClass(type) {
            const map = {
                success: 'alert-success',
                warning: 'alert-warning',
                urgent: 'alert-error',
                info: 'alert-info'
            };
            return map[type] || 'alert-info';
        },

        /**
         * Resolves PrimeIcons classes for a banner severity type.
         *
         * @param {string} type Banner severity key
         * @returns {string}
         */
        iconClass(type) {
            const map = {
                success: 'pi pi-check-circle',
                warning: 'pi pi-exclamation-triangle',
                urgent: 'pi pi-megaphone',
                info: 'pi pi-info-circle'
            };
            return map[type] || 'pi pi-info-circle';
        },

        /**
         * Validates that a link target is a safe internal path or HTTP(S) URL.
         *
         * @param {string|null|undefined} rawUrl Candidate banner link
         * @returns {boolean}
         */
        isSafeUrl(rawUrl) {
            const clean = String(rawUrl || '').trim();
            return clean !== '' && (/^\/(?!\/)/.test(clean) || /^https?:\/\//i.test(clean));
        },

        /**
         * Checks whether a URL is an external HTTP(S) destination.
         *
         * @param {string|null|undefined} rawUrl Candidate URL
         * @returns {boolean}
         */
        isExternalUrl(rawUrl) {
            return /^https?:\/\//i.test(String(rawUrl || '').trim());
        },

        /**
         * Checks whether a banner dismissal request is currently running.
         *
         * @param {number|string} id Banner announcement ID
         * @returns {boolean}
         */
        isDismissing(id) {
            return Boolean(this.dismissingIds[String(id)]);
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
         * Reads the active CSRF hash from `<meta>`.
         *
         * @returns {string}
         */
        readMetaCsrf() {
            const headerName = this.csrfHeaderName();
            const meta = document.querySelector('meta[name="' + headerName + '"]') || document.querySelector('meta[name="X-CSRF-TOKEN"]');
            return (meta && meta.getAttribute('content')) || '';
        },

        /**
         * Writes a rotated CSRF token back into `<meta>`.
         *
         * @param {string} nextToken New CSRF hash
         * @returns {void}
         */
        writeMetaCsrf(nextToken) {
            if (!nextToken) {
                return;
            }
            if (typeof window.__syncCsrfTokenDom === 'function') {
                window.__syncCsrfTokenDom(nextToken);
                return;
            }
            const headerName = this.csrfHeaderName();
            const meta = document.querySelector('meta[name="' + headerName + '"]') || document.querySelector('meta[name="X-CSRF-TOKEN"]');
            if (meta) {
                meta.setAttribute('content', nextToken);
            }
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
         * Dismisses a banner or confirms a mandatory acknowledgment modal with rollback on failure.
         *
         * @param {Object|null} item Banner announcement descriptor
         * @returns {Promise<void>}
         */
        async dismissBanner(item) {
            if (!item) {
                return;
            }
            const idKey = String(item.id);
            if (this.dismissingIds[idKey]) {
                return;
            }

            this.errorMessage = '';
            const previousBanners = [...this.banners];
            if (!item.markReadUrl || !this.isSafeUrl(item.markReadUrl)) {
                this.banners = previousBanners.filter((b) => Number(b.id) !== Number(item.id));
                return;
            }

            this.dismissingIds = { ...this.dismissingIds, [idKey]: true };
            if (!item.requireAck) {
                this.banners = previousBanners.filter((b) => Number(b.id) !== Number(item.id));
            }

            try {
                const csrfHeader = this.csrfHeaderName();
                const postAck = async (tokenValue) => fetch(item.markReadUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        [csrfHeader]: tokenValue
                    },
                    body: JSON.stringify({})
                });

                let res = await postAck(this.readMetaCsrf());
                if (res.status === 403) {
                    const errData = await res.clone().json().catch(() => null);
                    if (!this.isPermissionOrBusiness403(errData)) {
                        const csrfRes = await fetch(this.csrfUrl, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
                        });
                        if (this.handleAuthRedirect(csrfRes, null)) {
                            return;
                        }
                        if (csrfRes.ok) {
                            const csrfJson = await csrfRes.json().catch(() => ({}));
                            if (csrfJson && csrfJson.csrfHash) {
                                this.writeMetaCsrf(csrfJson.csrfHash);
                                res = await postAck(csrfJson.csrfHash);
                            }
                        }
                    }
                }

                const hdr = res.headers.get(csrfHeader) || res.headers.get('X-CSRF-TOKEN') || res.headers.get('x-csrf-token');
                const d = await res.json().catch(() => ({}));
                this.writeMetaCsrf(hdr || (d && d.csrfHash) || '');

                if (this.handleAuthRedirect(res, d)) {
                    return;
                }

                if (!res.ok || (d && d.status === 'error')) {
                    throw new Error('Banner dismissal rejected');
                }

                if (d && Array.isArray(d.bannerAnnouncements)) {
                    this.banners = d.bannerAnnouncements;
                } else if (item.requireAck) {
                    this.banners = previousBanners.filter((b) => Number(b.id) !== Number(item.id));
                }

                window.dispatchEvent(new CustomEvent('html-notifications-updated', {
                    detail: {
                        source: 'banner',
                        dismissedAlertId: item.id,
                        userMenuTabs: d && Array.isArray(d.userMenuTabs) ? d.userMenuTabs : null,
                        bannerAnnouncements: d && Array.isArray(d.bannerAnnouncements) ? d.bannerAnnouncements : null
                    }
                }));
            } catch (e) {
                this.banners = previousBanners;
                this.errorMessage = this.serverErrorLabel;
            } finally {
                const nextIds = { ...this.dismissingIds };
                delete nextIds[idKey];
                this.dismissingIds = nextIds;
            }
        }
    };
}
</script>
